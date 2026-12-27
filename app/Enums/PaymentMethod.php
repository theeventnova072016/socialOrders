<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cod = 'cod';
    case BankTransfer = 'bank_transfer';
    case Easypaisa = 'easypaisa';
    case JazzCash = 'jazzcash';
    case Cash = 'cash';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cod => 'Cash on Delivery',
            self::BankTransfer => 'Bank Transfer',
            self::Easypaisa => 'Easypaisa',
            self::JazzCash => 'JazzCash',
            self::Cash => 'Cash',
            self::Other => 'Other',
        };
    }
}
