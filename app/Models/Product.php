<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id',
        'category_id',
        'name',
        'product_slug',
        'description',
        'price',
        'stock',
        'image',
        'status',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'stock' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->product_slug) && ! empty($product->name)) {
                $cleaned = preg_replace('/\p{M}+/u', '', $product->name) ?? '';
                $baseSlug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $cleaned) ?? '';
                $baseSlug = mb_strtolower(trim($baseSlug, '-'), 'UTF-8');

                if ($baseSlug === '') {
                    $baseSlug = Str::lower(Str::random(8));
                }

                $baseSlug = rtrim(mb_substr($baseSlug, 0, 190, 'UTF-8'), '-');
                $slug = $baseSlug;
                $counter = 1;

                while (static::where('product_slug', $slug)->exists()) {
                    $slug = "{$baseSlug}-{$counter}";
                    $counter++;
                }

                $product->product_slug = $slug;
            }
        });
    }

    public function seller()
    {
        return $this->belongsTo(Seller::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }
}
