<?php

namespace App\Support;

use Carbon\CarbonInterface;

class LetterNumberFormat
{
    private const TOKENS = ['number', 'month', 'month_roman', 'year'];

    public static function error(mixed $format): ?string
    {
        if (!is_string($format) || trim($format) === '' || !str_contains($format, '{number}')) {
            return 'Format nomor surat wajib berupa teks dan memuat placeholder {number}.';
        }

        preg_match_all('/\{([^{}]+)\}/', $format, $matches);
        foreach ($matches[1] as $placeholder) {
            if (!in_array($placeholder, self::TOKENS, true)) {
                return "Placeholder {{$placeholder}} tidak didukung.";
            }
        }

        return null;
    }

    public static function format(string $format, int $sequence, CarbonInterface $date): string
    {
        $values = [
            'number' => str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
            'month' => (string) $date->month,
            'month_roman' => self::romanMonth($date->month),
            'year' => $date->format('Y'),
        ];

        return preg_replace_callback(
            '/\{([^{}]+)\}/',
            fn (array $matches): string => $values[$matches[1]],
            $format
        );
    }

    private static function romanMonth(int $month): string
    {
        return [
            1 => 'I',
            2 => 'II',
            3 => 'III',
            4 => 'IV',
            5 => 'V',
            6 => 'VI',
            7 => 'VII',
            8 => 'VIII',
            9 => 'IX',
            10 => 'X',
            11 => 'XI',
            12 => 'XII',
        ][$month];
    }
}
