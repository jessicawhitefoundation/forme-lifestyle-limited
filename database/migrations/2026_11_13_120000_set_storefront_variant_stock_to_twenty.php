<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('product_variants')
            ->where('is_active', true)
            ->whereIn('product_id', DB::table('products')->select('id')->where('is_active', true))
            ->where('stock_quantity', '!=', 20)
            ->update(['stock_quantity' => 20]);
    }

    public function down(): void
    {
        // Previous quantities cannot be restored without overwriting subsequent sales.
    }
};
