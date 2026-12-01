<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Seller extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'store_name',
        'store_slug',
        'logo',
        'description',
    ];

    protected static function booted(): void
    {
        static::creating(function (Seller $seller) {
            if (empty($seller->store_slug) && ! empty($seller->store_name)) {
                $baseSlug = Str::slug($seller->store_name);
                $slug = $baseSlug;
                $counter = 1;

                while (static::where('store_slug', $slug)->exists()) {
                    $slug = "{$baseSlug}-{$counter}";
                    $counter++;
                }

                $seller->store_slug = $slug;
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function sharedOrders()
    {
        return $this->belongsToMany(Order::class, 'order_seller')
            ->withPivot(['total_amount', 'status'])
            ->withTimestamps();
    }
    public function coupons()
    {
        return $this->hasMany(Coupon::class);
    }
}
