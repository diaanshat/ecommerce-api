<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // كود الخصم (مثل RAMADAN25) ويجب أن يكون فريداً
            $table->enum('discount_type', ['percent', 'fixed']); // نوع الخصم: نسبة مئوية أو قيمة ثابتة
            $table->decimal('discount_value', 10, 2); // قيمة الخصم (نسبة مثل 20.00 أو مبلغ مثل 50.00)
            $table->integer('usage_limit')->nullable(); // الحد الأقصى الكلي لاستخدام الكوبون (nullable تعني غير محدود)
            $table->integer('used_count')->default(0); // عدد مرات الاستخدام الفعلية حتى الآن (تسهل الفحص)
            $table->timestamp('expires_at')->nullable(); // تاريخ انتهاء الصلاحية
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};
