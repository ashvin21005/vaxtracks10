<?php

namespace App\Support;

/**
 * Splits a vaccine's master-list description into clinical metadata.
 *
 * Expected shape (as entered by the CHO):
 *   Bacillus Calmette-Guérin (BCG):
 *   Target Disease: Tuberculosis
 *   Total Doses: 1 dose
 *   Dose 1: Minimum age of 6 weeks (42 days)
 *   Overdue Threshold: 14 days after each dose due date
 *
 * Free-form text that has none of the known labels comes back as prose.
 */
class VaccineDescription
{
    private const DETAIL_LABELS = [
        'recommended age', 'minimum age', 'minimum inter-dose interval', 'minimum interval',
    ];

    public static function parse(?string $description, string $vaccineName): array
    {
        $parts = [
            'clinical_name' => null,
            'target' => null,
            'doses' => null,
            'overdue' => null,
            'details' => [],
            'prose' => null,
        ];

        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/u', (string) $description)),
            fn ($line) => $line !== ''
        ));

        if ($lines === []) {
            return $parts;
        }

        // First line ending in ":" with nothing after it is the full clinical name.
        if (preg_match('/^(.+?):$/u', $lines[0], $heading) && ! self::isKnownLabel($heading[1])) {
            $parts['clinical_name'] = self::clinicalName($heading[1], $vaccineName);
            array_shift($lines);
        }

        $recognised = false;
        $other = [];

        foreach ($lines as $line) {
            if (! preg_match('/^([^:]{2,60}):\s*(.+)$/u', $line, $match)) {
                $other[] = $line;

                continue;
            }

            [$label, $value] = [trim($match[1]), trim($match[2])];
            $key = mb_strtolower($label);

            if (str_starts_with($key, 'target disease')) {
                $parts['target'] = $value;
                $recognised = true;
            } elseif ($key === 'total doses' || $key === 'total dose') {
                $parts['doses'] = self::doseLabel($value);
                $recognised = true;
            } elseif (str_starts_with($key, 'overdue threshold')) {
                $parts['overdue'] = $value;
                $recognised = true;
            } elseif (self::isKnownLabel($label)) {
                $parts['details'][] = ['label' => $label, 'value' => $value];
                $recognised = true;
            } else {
                $other[] = $line;
            }
        }

        if (! $recognised) {
            // Custom vaccine with free text: show it as clean prose instead.
            $parts['prose'] = $lines === [] ? null : implode("\n", $lines);

            return $parts;
        }

        if ($other !== []) {
            $parts['details'][] = ['label' => null, 'value' => implode(' ', $other)];
        }

        return $parts;
    }

    private static function isKnownLabel(string $label): bool
    {
        $key = mb_strtolower(trim($label));

        if (preg_match('/^dose\s*\d+\b/u', $key)
            || str_starts_with($key, 'target disease')
            || str_starts_with($key, 'total dose')
            || str_starts_with($key, 'overdue threshold')) {
            return true;
        }

        foreach (self::DETAIL_LABELS as $known) {
            if (str_starts_with($key, $known)) {
                return true;
            }
        }

        return false;
    }

    /** "Bacillus Calmette-Guérin (BCG)" for vaccine "BCG" becomes "Bacillus Calmette-Guérin". */
    private static function clinicalName(string $heading, string $vaccineName): string
    {
        $heading = trim($heading);

        if (preg_match('/^(.+?)\s*\(([^)]+)\)$/u', $heading, $match)
            && mb_strtolower(trim($match[2])) === mb_strtolower(trim($vaccineName))) {
            return trim($match[1]);
        }

        return $heading;
    }

    /** "3 doses" becomes "3 Doses", "1 dose" becomes "1 Dose"; anything else is kept as written. */
    private static function doseLabel(string $value): string
    {
        if (preg_match('/^(\d+)\s*doses?\b/iu', $value, $match)) {
            $count = (int) $match[1];

            return $count.' '.($count === 1 ? 'Dose' : 'Doses');
        }

        return $value;
    }
}
