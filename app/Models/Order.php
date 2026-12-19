<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'shipping_address_id',
        'coupon_id',
        'subtotal',
        'discount_amount',
        'total_amount',
        'idempotency_key',
        'status'
    ];

    public function sellers()
    {
        return $this->belongsToMany(Seller::class, 'order_seller')
            ->withPivot(['total_amount', 'status'])
            ->withTimestamps();
    }

    protected $casts = [
        'discount_amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'total_amount' => 'decimal:2'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // public function seller()
    // {
    //     return $this->belongsTo(Seller::class);
    // }

    public function shippingAddress()
    {
        return $this->belongsTo(Address::class, 'shipping_address_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function orderSellers()
    {
        return $this->hasMany(OrderSeller::class);
    }

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    public function shipment()
    {
        return $this->hasOne(Shipment::class);
    }
    public function coupon()
    {
        return $this->belongsTo(Coupon::class);
    }
}
