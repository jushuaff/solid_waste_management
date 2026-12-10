<?php
namespace App\Support;

/**
 * FR-05 segregation-compliance bands. The single source of truth for the
 * LINIS dashboard badges, the red-purok alert and the monthly PDF.
 * Thresholds live in config/swm.php ('compliance').
 */
final class Compliance
{
    public static function greenMin(): float { return (float) config('swm.compliance.green_min', 80); }
    public static function amberMin(): float { return (float) config('swm.compliance.amber_min', 60); }

    /** 'green' (≥ green_min), 'amber' (amber_min to < green_min), 'red' (< amber_min) or 'grey' (no inspections). */
    public static function band(?float $percent): string
    {
        if ($percent === null) return 'grey';
        if ($percent >= self::greenMin()) return 'green';
        if ($percent >= self::amberMin()) return 'amber';
        return 'red';
    }

    public static function label(string $band): string
    {
        return match ($band) {
            'green' => 'Good',
            'amber' => 'Needs improvement',
            'red' => 'Red',
            default => 'No data',
        };
    }

    /** Human-readable legend, e.g. "Green ≥ 80% · Amber 60–79.99% · Red < 60%". */
    public static function legend(): string
    {
        $fmt = fn (float $n) => rtrim(rtrim(number_format($n, 2), '0'), '.');
        return 'Green ≥ '.$fmt(self::greenMin()).'% · Amber '.$fmt(self::amberMin()).'–'.
            number_format(self::greenMin() - 0.01, 2).'% · Red < '.$fmt(self::amberMin()).'% · Grey = no inspections';
    }
}
