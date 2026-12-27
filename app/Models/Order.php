<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToBusiness;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'fulfillment_warehouse_id',
        'customer_id',
        'order_number',
        'order_source',
        'order_date',
        'subtotal',
        'discount',
        'delivery_charges',
        'total',
        'amount_paid',
        'payment_method',
        'payment_status',
        'order_status',
        'delivery_address',
        'original_customer_message',
        'notes',
        'stock_deducted_at',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'delivery_charges' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'stock_deducted_at' => 'datetime',
            'order_status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    public function outstanding(): string
    {
        $outstanding = Money::sub((string) $this->total, (string) $this->amount_paid);

        return str_starts_with($outstanding, '-') ? '0.00' : $outstanding;
    }

    public function itemsAreEditable(): bool
    {
        return $this->order_status === OrderStatus::Pending;
    }

    public function detailsAreEditable(): bool
    {
        return ! in_array($this->order_status, [OrderStatus::Cancelled, OrderStatus::Returned], true);
    }

    public function stockIsDeducted(): bool
    {
        return $this->stock_deducted_at !== null;
    }
}
