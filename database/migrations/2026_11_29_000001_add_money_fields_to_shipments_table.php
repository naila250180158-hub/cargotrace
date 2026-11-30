<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->decimal('cargo_value', 15, 2)->nullable()->after('volume_cbm');
            $table->char('cargo_value_currency', 3)->nullable()->after('cargo_value');
            $table->decimal('shipping_cost', 15, 2)->nullable()->after('cargo_value_currency');
            $table->char('shipping_cost_currency', 3)->nullable()->after('shipping_cost');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn(['cargo_value', 'cargo_value_currency', 'shipping_cost', 'shipping_cost_currency']);
        });
    }
};
