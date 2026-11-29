#!/usr/bin/env python3
"""Forecast monthly vaccine demand from Laravel-provided JSON."""

from __future__ import annotations

import json
import math
import sys
from pathlib import Path
from typing import Any

import numpy as np
import pandas as pd
from sklearn.linear_model import Ridge
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler
from statsmodels.tsa.holtwinters import ExponentialSmoothing


def _ridge_features(values: np.ndarray, periods: pd.PeriodIndex) -> np.ndarray:
    features: list[list[float]] = []
    for index, period in enumerate(periods):
        lags = [
            float(values[index - lag]) if index >= lag else 0.0
            for lag in (1, 2, 3)
        ]
        angle = 2.0 * math.pi * period.month / 12.0
        features.append(
            [
                float(index),
                math.sin(angle),
                math.cos(angle),
                *lags,
            ]
        )
    return np.asarray(features, dtype=float)


def _ridge_forecast(
    values: np.ndarray,
    history_periods: pd.PeriodIndex,
    future_periods: pd.PeriodIndex,
) -> tuple[np.ndarray, np.ndarray]:
    if values.size == 0:
        return np.zeros(len(future_periods), dtype=float), np.array([], dtype=float)

    training_periods = history_periods[-len(values) :]
    features = _ridge_features(values, training_periods)
    estimator = make_pipeline(StandardScaler(), Ridge(alpha=1.0))
    estimator.fit(features, values)

    residuals = values - estimator.predict(features)
    extended_values = values.astype(float).tolist()
    predictions: list[float] = []

    for future_period in future_periods:
        index = len(extended_values)
        lags = [
            extended_values[index - lag] if index >= lag else 0.0
            for lag in (1, 2, 3)
        ]
        angle = 2.0 * math.pi * future_period.month / 12.0
        features_for_period = np.asarray(
            [
                [
                    float(index),
                    math.sin(angle),
                    math.cos(angle),
                    *lags,
                ]
            ],
            dtype=float,
        )
        prediction = max(0.0, float(estimator.predict(features_for_period)[0]))
        predictions.append(prediction)
        extended_values.append(prediction)

    return np.asarray(predictions, dtype=float), residuals


def _holt_winters_forecast(
    values: np.ndarray,
    horizon: int,
) -> tuple[np.ndarray, np.ndarray]:
    fitted = ExponentialSmoothing(
        values,
        trend="add",
        seasonal="add",
        seasonal_periods=12,
        initialization_method="estimated",
    ).fit(optimized=True)
    prediction = np.asarray(fitted.forecast(horizon), dtype=float)
    residuals = np.asarray(fitted.resid, dtype=float)
    return np.maximum(prediction, 0.0), residuals


def _forecast_family(
    family: str,
    values: np.ndarray,
    history_periods: pd.PeriodIndex,
    future_periods: pd.PeriodIndex,
) -> tuple[np.ndarray, np.ndarray]:
    if family == "holt_winters":
        prediction, residuals = _holt_winters_forecast(values, len(future_periods))
        return prediction, residuals

    return _ridge_forecast(values, history_periods, future_periods)


def _backtest(
    family: str,
    values: np.ndarray,
    history_periods: pd.PeriodIndex,
) -> tuple[float | None, float | None, np.ndarray]:
    if family == "holt_winters":
        holdout = min(6, max(0, len(values) - 24))
    else:
        holdout = min(6, max(0, len(values) - 1))

    if holdout == 0:
        return None, None, np.array([], dtype=float)

    split = len(values) - holdout
    train_values = values[:split]
    train_periods = history_periods[:split]
    test_periods = history_periods[split:]

    try:
        predictions, _ = _forecast_family(
            family,
            train_values,
            train_periods,
            test_periods,
        )
    except (ValueError, RuntimeError, np.linalg.LinAlgError):
        return None, None, np.array([], dtype=float)

    actual = values[split:]
    errors = actual - predictions
    nonzero_actual = actual != 0
    mape = (
        float(np.mean(np.abs(errors[nonzero_actual] / actual[nonzero_actual])) * 100.0)
        if np.any(nonzero_actual)
        else None
    )
    denominator = np.abs(actual) + np.abs(predictions)
    smape_terms = np.divide(
        2.0 * np.abs(errors),
        denominator,
        out=np.zeros_like(errors),
        where=denominator != 0,
    )
    smape = float(np.mean(smape_terms) * 100.0)
    accuracy = max(0.0, 100.0 - smape)
    return mape, accuracy, errors


def _trend_direction(values: np.ndarray) -> str:
    if values.size < 2:
        return "stable"

    recent = values[-min(12, values.size) :]
    slope = float(np.polyfit(np.arange(recent.size), recent, 1)[0])
    scale = max(float(np.mean(np.abs(recent))), 1.0)
    if slope > scale * 0.02:
        return "increasing"
    if slope < -scale * 0.02:
        return "decreasing"
    return "stable"


def _normalize_history(series: dict[str, Any]) -> tuple[list[str], np.ndarray, int]:
    monthly_rows = series.get("monthly_history", [])
    by_month: dict[str, dict[str, float]] = {}
    for row in monthly_rows:
        month = str(row.get("month", ""))
        if len(month) != 7:
            continue
        by_month[month] = {
            "consumption": float(row.get("consumption", 0.0)),
            "stockout_adjusted_demand": float(
                row.get("stockout_adjusted_demand", row.get("consumption", 0.0))
            ),
        }

    if by_month:
        first = pd.Period(min(by_month), freq="M")
        last = pd.Period(max(by_month), freq="M")
        periods = pd.period_range(first, last, freq="M")
        months = [str(period) for period in periods]
        values = np.asarray(
            [
                max(
                    0.0,
                    by_month.get(month, {}).get(
                        "stockout_adjusted_demand",
                        by_month.get(month, {}).get("consumption", 0.0),
                    ),
                )
                for month in months
            ],
            dtype=float,
        )
    else:
        months = []
        values = np.array([], dtype=float)

    available = int(series.get("history_months_available", len(values)))
    available = max(0, min(available, len(values)))
    if available == 0:
        return [], np.array([], dtype=float), 0

    months = months[-available:]
    values = values[-available:]

    return months, values, available


def forecast_series(series: dict[str, Any], default_horizon: int = 6) -> dict[str, Any]:
    months, values, history_months = _normalize_history(series)
    horizon = max(1, min(int(series.get("horizon", default_horizon)), 6))
    forecast_start = pd.Period(
        str(series.get("forecast_start", "1970-01")),
        freq="M",
    )
    future_periods = pd.period_range(forecast_start, periods=horizon, freq="M")
    history_periods = (
        pd.period_range(months[0], periods=len(months), freq="M")
        if months
        else pd.period_range(forecast_start - max(history_months, 1), periods=max(history_months, 1), freq="M")
    )

    family = "holt_winters" if history_months >= 24 else "ridge_regression"
    model_used = family
    model_note: str | None = None
    residuals = np.array([], dtype=float)

    if values.size == 0:
        raw_forecast = np.zeros(horizon, dtype=float)
        model_used = "no_history"
        model_note = "No historical dose data; confirmed schedules set the minimum forecast."
    else:
        try:
            raw_forecast, residuals = _forecast_family(
                family,
                values,
                history_periods,
                future_periods,
            )
        except (ValueError, RuntimeError, np.linalg.LinAlgError) as error:
            model_used = "ridge_regression"
            model_note = f"Holt-Winters fitting failed; Ridge Regression was used ({type(error).__name__})."
            raw_forecast, residuals = _ridge_forecast(
                values,
                history_periods,
                future_periods,
            )

    mape, accuracy, backtest_errors = _backtest(
        model_used if model_used in {"holt_winters", "ridge_regression"} else family,
        values,
        history_periods,
    )
    interval_errors = backtest_errors if backtest_errors.size else residuals
    sigma = (
        float(np.std(interval_errors, ddof=1))
        if interval_errors.size > 1
        else float(np.std(interval_errors))
        if interval_errors.size
        else 0.0
    )

    scheduled_by_month = {
        str(row.get("month")): max(0, int(row.get("doses", 0)))
        for row in series.get("pending_schedule", [])
    }
    forecast_months: list[dict[str, Any]] = []
    for index, period in enumerate(future_periods):
        ml_forecast = max(0.0, float(raw_forecast[index]))
        scheduled = scheduled_by_month.get(str(period), 0)
        forecast_demand = max(ml_forecast, float(scheduled))
        interval = 1.96 * sigma * math.sqrt(index + 1)
        forecast_months.append(
            {
                "month": str(period),
                "ml_forecast": round(ml_forecast, 2),
                "lower_bound": round(max(0.0, ml_forecast - interval), 2),
                "upper_bound": round(ml_forecast + interval, 2),
                "scheduled_pending_doses": scheduled,
                "forecast_demand": round(forecast_demand, 2),
            }
        )

    current_stock = max(0, int(series.get("current_unexpired_stock", 0)))
    buffer_rate = max(0.0, float(series.get("buffer_rate", 0.15)))
    recommended_by_horizon: dict[str, int] = {}
    for order_horizon in (1, 3, 6):
        demand = sum(
            month["forecast_demand"]
            for month in forecast_months[: min(order_horizon, len(forecast_months))]
        )
        recommended_by_horizon[str(order_horizon)] = max(
            0,
            math.ceil(demand * (1.0 + buffer_rate) - current_stock),
        )

    actual_total = sum(
        float(row.get("consumption", 0.0))
        for row in series.get("monthly_history", [])
        if str(row.get("month", "")) in months
    )
    adjusted_total = float(np.sum(values)) if values.size else 0.0

    return {
        "health_station_id": int(series["health_station_id"]),
        "vaccine_id": int(series["vaccine_id"]),
        "model_used": model_used,
        "model_note": model_note,
        "history_months": history_months,
        "historical_consumption": round(actual_total, 2),
        "stockout_adjusted_demand": round(adjusted_total, 2),
        "mape": round(mape, 2) if mape is not None else None,
        "backtest_accuracy": round(accuracy, 2) if accuracy is not None else None,
        "backtest_metric": "sMAPE accuracy",
        "trend_direction": _trend_direction(values),
        "forecast_months": forecast_months,
        "current_unexpired_stock": current_stock,
        "recommended_order_qty_by_horizon": recommended_by_horizon,
        "recommended_order_qty": recommended_by_horizon[str(horizon)],
    }


def read_payload() -> dict[str, Any]:
    if len(sys.argv) > 1:
        payload_path = Path(sys.argv[1])
        with payload_path.open("r", encoding="utf-8") as payload_file:
            return json.load(payload_file)

    return json.load(sys.stdin)


def main() -> int:
    try:
        payload = read_payload()
        series_list = payload.get("series", [])
        forecasts = [forecast_series(series, 6) for series in series_list]
        print(
            json.dumps(
                {
                    "forecasts": forecasts,
                    "generated_at": pd.Timestamp.now(tz="UTC").isoformat(),
                },
                allow_nan=False,
            )
        )
        return 0
    except (OSError, json.JSONDecodeError, KeyError, TypeError, ValueError) as error:
        print(json.dumps({"error": str(error)}), file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
