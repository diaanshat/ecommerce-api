<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 1) shipments: شحنة لكل (أوردر + بائع) بدل شحنة واحدة للأوردر،
     *    لأن الأوردر ممكن يتقسّم على أكتر من بائع وكل بائع بيشحن نصيبه لوحده.
     * 2) reviews: تقييم واحد لكل (يوزر + منتج) بدل تقييم واحد لليوزر في السيستم كله،
     *    والتعليق يبقى اختياري.
     */
    public function up(): void
    {
        if (DB::table('shipments')->exists()) {
            throw new RuntimeException(
                'shipments table already has rows without seller_id. Empty it (or run migrate:fresh) first.'
            );
        }

        /* ------------------------- shipments ------------------------- */
        Schema::table('shipments', function (Blueprint $table) {
            $table->foreignId('seller_id')->after('order_id')->constrained()->cascadeOnDelete();
        });

        // الأول نضيف الـ unique المركّب (بيقدر يخدم الـ FK بتاع order_id) وبعدين نشيل القديم
        Schema::table('shipments', function (Blueprint $table) {
            $table->unique(['order_id', 'seller_id'], 'shipments_order_seller_unique');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropUnique('shipments_order_id_unique');
        });

        /* -------------------------- reviews -------------------------- */
        Schema::table('reviews', function (Blueprint $table) {
            $table->unique(['user_id', 'product_id'], 'reviews_user_product_unique');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique('reviews_user_id_unique');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->text('comment')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->unique('user_id', 'reviews_user_id_unique');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique('reviews_user_product_unique');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->text('comment')->nullable(false)->change();
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->unique('order_id', 'shipments_order_id_unique');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropUnique('shipments_order_seller_unique');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('seller_id');
        });
    }
};
