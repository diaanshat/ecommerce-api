<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'category_slug',
        'parent_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (Category $cat) {
            if (empty($cat->category_slug) && ! empty($cat->name)) {
                $cleaned = preg_replace('/\p{M}+/u', '', $cat->name) ?? '';
                $baseSlug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $cleaned) ?? '';
                $baseSlug = mb_strtolower(trim($baseSlug, '-'), 'UTF-8');

                if ($baseSlug === '') {
                    $baseSlug = Str::lower(Str::random(8));
                }

                $baseSlug = rtrim(mb_substr($baseSlug, 0, 150, 'UTF-8'), '-');
                $slug = $baseSlug;
                $counter = 1;

                while (static::where('category_slug', $slug)->exists()) {
                    $slug = "{$baseSlug}-{$counter}";
                    $counter++;
                }

                $cat->category_slug = $slug;
            }
        });
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }
}
