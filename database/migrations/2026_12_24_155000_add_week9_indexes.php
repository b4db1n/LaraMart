<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->index(['status', 'id'], 'products_status_id_idx');
            $table->index('name', 'products_name_idx');
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->index(['parent_id', 'sort'], 'categories_parent_sort_idx');
        });

        Schema::table('brands', function (Blueprint $table): void {
            $table->index('name', 'brands_name_idx');
        });

        Schema::table('banners', function (Blueprint $table): void {
            $table->index(['is_active', 'sort'], 'banners_active_sort_idx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['user_id', 'payment_status'], 'orders_user_payment_idx');
            $table->index(['payment_status', 'created_at'], 'orders_payment_created_idx');
        });

        Schema::table('returns', function (Blueprint $table): void {
            $table->index('status', 'returns_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('products_status_id_idx');
            $table->dropIndex('products_name_idx');
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->dropIndex('categories_parent_sort_idx');
        });

        Schema::table('brands', function (Blueprint $table): void {
            $table->dropIndex('brands_name_idx');
        });

        Schema::table('banners', function (Blueprint $table): void {
            $table->dropIndex('banners_active_sort_idx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_user_payment_idx');
            $table->dropIndex('orders_payment_created_idx');
        });

        Schema::table('returns', function (Blueprint $table): void {
            $table->dropIndex('returns_status_idx');
        });
    }
};
