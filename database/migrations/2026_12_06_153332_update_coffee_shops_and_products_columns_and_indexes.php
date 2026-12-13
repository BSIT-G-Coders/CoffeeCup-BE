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
        Schema::table('coffee_shops', function (Blueprint $table): void {
            $table->text('description')->change();
            $table->index('user_id');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->text('image_url')->nullable()->change();
            $table->index('coffee_shop_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('coffee_shops', function (Blueprint $table): void {
            $table->dropIndex(['user_id']);
            $table->string('description')->change();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['coffee_shop_id']);
            $table->string('image_url')->nullable()->change();
        });
    }
};
