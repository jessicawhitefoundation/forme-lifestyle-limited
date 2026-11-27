<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['cart_items', 'order_items'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('selected_size', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['cart_items', 'order_items'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('selected_size');
            });
        }
    }
};
