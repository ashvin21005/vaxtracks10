import unittest

import pandas as pd

from scripts.forecast_vaccines import forecast_series


class VaccineForecastTests(unittest.TestCase):
    def test_holt_winters_forecast_blends_confirmed_schedules_and_stock(self):
        periods = pd.period_range("2023-01", periods=36, freq="M")
        history = []
        for index, period in enumerate(periods):
            seasonal = (period.month % 4) * 2
            doses = 20 + index * 0.4 + seasonal
            history.append(
                {
                    "month": str(period),
                    "consumption": doses,
                    "stockout_adjusted_demand": doses,
                }
            )

        result = forecast_series(
            {
                "health_station_id": 1,
                "vaccine_id": 2,
                "monthly_history": history,
                "history_months_available": 36,
                "current_unexpired_stock": 3,
                "forecast_start": "2026-01",
                "pending_schedule": [{"month": "2026-02", "doses": 80}],
            }
        )

        self.assertEqual("holt_winters", result["model_used"])
        self.assertEqual(6, len(result["forecast_months"]))
        self.assertGreaterEqual(result["forecast_months"][1]["forecast_demand"], 80)
        self.assertGreaterEqual(result["forecast_months"][0]["lower_bound"], 0)
        self.assertGreater(result["recommended_order_qty"], 0)

    def test_ridge_regression_handles_short_history_and_schedule_baseline(self):
        periods = pd.period_range("2025-01", periods=12, freq="M")
        result = forecast_series(
            {
                "health_station_id": 1,
                "vaccine_id": 3,
                "monthly_history": [
                    {
                        "month": str(period),
                        "consumption": 4,
                        "stockout_adjusted_demand": 5,
                    }
                    for period in periods
                ],
                "history_months_available": 12,
                "current_unexpired_stock": 0,
                "forecast_start": "2026-01",
                "pending_schedule": [{"month": "2026-01", "doses": 9}],
            }
        )

        self.assertEqual("ridge_regression", result["model_used"])
        self.assertGreaterEqual(result["forecast_months"][0]["forecast_demand"], 9)
        self.assertIsNotNone(result["backtest_accuracy"])

    def test_no_history_uses_confirmed_schedule_as_the_minimum(self):
        result = forecast_series(
            {
                "health_station_id": 1,
                "vaccine_id": 4,
                "monthly_history": [],
                "history_months_available": 0,
                "current_unexpired_stock": 0,
                "forecast_start": "2026-01",
                "pending_schedule": [{"month": "2026-01", "doses": 4}],
            }
        )

        self.assertEqual("no_history", result["model_used"])
        self.assertEqual(4, result["forecast_months"][0]["forecast_demand"])

    def test_padded_zero_history_is_not_treated_as_observed_data(self):
        periods = pd.period_range("2023-01", periods=36, freq="M")
        result = forecast_series(
            {
                "health_station_id": 1,
                "vaccine_id": 5,
                "monthly_history": [
                    {
                        "month": str(period),
                        "consumption": 0,
                        "stockout_adjusted_demand": 0,
                    }
                    for period in periods
                ],
                "history_months_available": 0,
                "current_unexpired_stock": 0,
                "forecast_start": "2026-01",
                "pending_schedule": [],
            }
        )

        self.assertEqual("no_history", result["model_used"])


if __name__ == "__main__":
    unittest.main()
