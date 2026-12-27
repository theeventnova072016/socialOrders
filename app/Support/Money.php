<?php

namespace App\Support;

use App\Exceptions\DomainException;

class Money
{
    public static function of(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }

        $string = trim((string) $value);

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $string)) {
            throw new DomainException('Enter a valid amount with up to two decimal places.');
        }

        if (bccomp($string, '9999999999.99', 2) === 1) {
            throw new DomainException('The amount is larger than the supported maximum.');
        }

        return bcadd($string, '0', 2);
    }

    public static function add(string $left, string $right): string
    {
        return bcadd(self::of($left), self::of($right), 2);
    }

    public static function sub(string $left, string $right): string
    {
        return bcsub(self::of($left), self::of($right), 2);
    }

    public static function mul(string $left, string $right): string
    {
        if (! preg_match('/^\d+$/', (string) $right)) {
            throw new DomainException('Quantity must be a whole number.');
        }

        return bcmul(self::of($left), (string) $right, 2);
    }

    public static function compare(string $left, string $right): int
    {
        return bccomp(self::of($left), self::of($right), 2);
    }

    public static function format(string $amount, string $currency = 'PKR'): string
    {
        $normalized = self::of($amount);
        [$whole, $decimal] = array_pad(explode('.', $normalized, 2), 2, '00');

        return $currency.' '.number_format((int) $whole, 0, '.', ',').'.'.$decimal;
    }
}
