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
            if (empty($cat->category_slug) && !empty($cat->name)) {
                $baseSlug = Str::slug($cat->name);
                $slug = $baseSlug;
                $counter = 1;

                // هنا كان الغلط - غيرتها لـ category_slug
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