<?php

namespace App\Services;

use InvalidArgumentException;

class Money
{
    public static function formatCents(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).'.'.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function cents(string $amount): int
    {
        if (! preg_match('/^\d{1,14}(?:\.\d{1,2})?$/', $amount)) {
            throw new InvalidArgumentException('Invalid decimal amount.');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
