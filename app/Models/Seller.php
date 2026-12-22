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
                $cleaned = preg_replace('/\p{M}+/u', '', $seller->store_name) ?? '';
                $baseSlug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $cleaned) ?? '';
                $baseSlug = mb_strtolower(trim($baseSlug, '-'), 'UTF-8');

                if ($baseSlug === '') {
                    $baseSlug = Str::lower(Str::random(8));
                }

                $baseSlug = rtrim(mb_substr($baseSlug, 0, 150, 'UTF-8'), '-');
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
