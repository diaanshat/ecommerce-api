<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Coupon extends Model
{
    use HasFactory;

    // protected $fillable = [
    //     'code',
    //     'discount_type',
    //     'discount_value',
    //     'usage_limit',
    //     'used_count',
    //     'expires_at',
    // ];
    protected $fillable = [
        'seller_id',
        'code',
        'discount_type',
        'discount_value',
        'usage_limit',
        'used_count',
        'expires_at',
    ];

    public function seller()
    {
        return $this->belongsTo(Seller::class);
    }

    public function isPlatformCoupon(): bool
    {
        return is_null($this->seller_id);
    }
    // لضمان التعامل مع التواريخ كـ Carbon Instances بشكل تلقائي
    protected $casts = [
        'discount_value' => 'decimal:2',
        'usage_limit' => 'integer',
        'used_count' => 'integer',
        'expires_at' => 'datetime',
    ];

    /**
     * التحقق مما إذا كان الكوبون ساري الصلاحية حالياً
     */
    public function isValid(): bool
    {
        // 1. التأكد من تاريخ الانتهاء
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        // 2. التأكد من حد الاستخدام
        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return false;
        }

        return true;
    }

    /**
     * حساب قيمة الخصم بناءً على إجمالي السلة أو الأوردر
     */
    public function calculateDiscount(float $total): float
    {
        if ($this->discount_type === 'percent') {
            return ($total * ($this->discount_value / 100));
        }

        // لو كان خصم ثابت (Fixed) نرجع القيمة، مع ضمان ألا يتعدى الخصم قيمة الأوردر نفسه
        return min($this->discount_value, $total);
    }
}
