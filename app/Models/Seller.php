<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Seller extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'store_name',
        'store_slug',
        'description',
        'logo',
        'status',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function orderSellers()
    {
        return $this->hasMany(OrderSeller::class);
    }

    public function sharedOrders()
    {
        return $this->belongsToMany(Order::class, 'order_seller')
            ->withPivot(['total_amount', 'status']);
    }
    public function reviews()
    {
        return $this->hasManyThrough(Review::class, Product::class);
    }

    public function orderItems()
    {
        return $this->hasManyThrough(OrderItem::class, Product::class);
    }
}
