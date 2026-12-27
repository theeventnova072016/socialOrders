<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function record(Order $order, array $data): Payment
    {
        return DB::transaction(function () use ($order, $data): Payment {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $amount = Money::of($data['amount'] ?? null);
            $status = $data['status'] ?? 'successful';

            if (! in_array($status, ['successful', 'refunded'], true)) {
                throw new DomainException('A payment is either collected or refunded.');
            }

            if (! PaymentMethod::tryFrom((string) ($data['payment_method'] ?? ''))) {
                throw new DomainException('Choose a valid payment method.');
            }

            if ($status === 'successful' && in_array($order->order_status, [OrderStatus::Cancelled, OrderStatus::Returned], true)) {
                throw new DomainException('A payment cannot be recorded against a cancelled or returned order.');
            }

            if (Money::compare($amount, '0') !== 1) {
                throw new DomainException('Enter a payment amount greater than zero.');
            }

            if ($status === 'successful' && Money::compare($amount, $order->outstanding()) === 1) {
                throw new DomainException('Payment cannot exceed the outstanding balance of '.$order->outstanding().'.');
            }

            if ($status === 'refunded' && Money::compare($amount, (string) $order->amount_paid) !== 0) {
                throw new DomainException('A refund must equal the full amount already collected.');
            }

            $payment = $order->payments()->create([
                'amount' => $amount,
                'payment_method' => $data['payment_method'],
                'payment_reference' => ($data['payment_reference'] ?? '') ?: null,
                'payment_date' => $data['payment_date'],
                'status' => $status,
                'notes' => ($data['notes'] ?? '') ?: null,
            ]);

            $this->syncStatus($order->fresh());

            return $payment;
        });
    }

    public function syncStatus(Order $order): void
    {
        $collected = $this->sum($order, 'successful');
        $refunded = $this->sum($order, 'refunded');
        $net = Money::sub($collected, $refunded);

        if (str_starts_with($net, '-')) {
            $net = '0.00';
        }

        $order->amount_paid = $net;

        if (Money::compare($net, '0') === 0) {
            $order->payment_status = $order->payments()->where('status', 'refunded')->exists()
                ? PaymentStatus::Refunded
                : PaymentStatus::Unpaid;
        } elseif (Money::compare($net, (string) $order->total) >= 0) {
            $order->payment_status = PaymentStatus::Paid;
        } else {
            $order->payment_status = PaymentStatus::PartiallyPaid;
        }

        $order->save();
    }

    private function sum(Order $order, string $status): string
    {
        $total = '0.00';

        foreach ($order->payments()->where('status', $status)->pluck('amount') as $amount) {
            $total = Money::add($total, (string) $amount);
        }

        return $total;
    }
}
