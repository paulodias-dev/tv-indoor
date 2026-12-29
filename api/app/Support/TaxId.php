<?php

namespace App\Support;

final class TaxId
{
    public static function normalize(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    public static function valid(string $value): bool
    {
        $digits = self::normalize($value);
        if (! in_array(strlen($digits), [11, 14], true) || preg_match('/^(\d)\1+$/', $digits)) {
            return false;
        }

        $length = strlen($digits);
        $base = substr($digits, 0, $length - 2);
        $weights = $length === 11
            ? [[10, 9, 8, 7, 6, 5, 4, 3, 2], [11, 10, 9, 8, 7, 6, 5, 4, 3, 2]]
            : [[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]];
        foreach ($weights as $roundWeights) {
            $sum = 0;
            for ($i = 0; $i < count($roundWeights); $i++) {
                $sum += (int) $base[$i] * $roundWeights[$i];
            }
            $remainder = $sum % 11;
            $digit = $remainder < 2 ? 0 : 11 - $remainder;
            if ((int) $digits[strlen($base)] !== $digit) {
                return false;
            }
            $base .= (string) $digit;
        }

        return true;
    }
}
