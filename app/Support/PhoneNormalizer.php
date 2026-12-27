<?php

namespace App\Support;

use App\Exceptions\DomainException;

class PhoneNormalizer
{
    public function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '0')) {
            $digits = '92'.substr($digits, 1);
        }

        if (! preg_match('/^923\d{9}$/', $digits)) {
            throw new DomainException('Enter a Pakistani mobile number, such as 03XXXXXXXXX or +923XXXXXXXXX.');
        }

        return $digits;
    }

    public function display(string $normalized): string
    {
        if (preg_match('/^923(\d{9})$/', $normalized, $matches)) {
            return '03'.$matches[1];
        }

        return $normalized;
    }
}
