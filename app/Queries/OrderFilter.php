<?php

namespace App\Queries;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;

class OrderFilter
{
    public function __construct(
        public ?string $search = null,
        public ?string $orderStatus = null,
        public ?string $paymentStatus = null,
        public ?string $source = null,
        public ?string $from = null,
        public ?string $to = null,
    ) {}

    public function apply(Builder $query): Builder
    {
        if ($this->search) {
            $search = trim($this->search);
            $digits = preg_replace('/\D+/', '', $search) ?? '';

            $query->where(function (Builder $inner) use ($search, $digits): void {
                $inner->where('order_number', 'like', '%'.$search.'%')
                    ->orWhereHas('customer', function (Builder $customer) use ($search, $digits): void {
                        $customer->where('name', 'like', '%'.$search.'%')
                            ->orWhere('phone', 'like', '%'.$search.'%');

                        if ($digits !== '') {
                            try {
                                $normalized = app(PhoneNormalizer::class)->normalize($digits);
                                $customer->orWhere('normalized_phone', $normalized);
                            } catch (\Throwable) {
                                $customer->orWhere('normalized_phone', 'like', '%'.$digits.'%');
                            }
                        }
                    });
            });
        }

        if ($this->orderStatus) {
            $query->where('order_status', $this->orderStatus);
        }

        if ($this->paymentStatus) {
            $query->where('payment_status', $this->paymentStatus);
        }

        if ($this->source) {
            $query->where('order_source', $this->source);
        }

        if ($this->from) {
            $query->whereDate('order_date', '>=', $this->from);
        }

        if ($this->to) {
            $query->whereDate('order_date', '<=', $this->to);
        }

        return $query->orderByDesc('order_date')->orderByDesc('id');
    }
}
