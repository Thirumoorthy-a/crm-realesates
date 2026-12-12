<?php

namespace App\Services;

class MobileNumber
{
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        if (preg_match('/^[6-9]\d{9}$/', $digits)) {
            $digits = '91'.$digits;
        }

        return strlen($digits) >= 7 && strlen($digits) <= 15 ? $digits : null;
    }

    public static function variants(string $normalized): array
    {
        if (preg_match('/^91([6-9]\d{9})$/', $normalized, $matches)) {
            return [$normalized, $matches[1], '0'.$matches[1], '00'.$normalized];
        }

        return [$normalized];
    }
}
