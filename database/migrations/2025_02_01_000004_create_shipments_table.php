<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->string('shipment_number', 30)->unique();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('carrier_id')->constrained()->restrictOnDelete();
            $table->foreignId('origin_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('destination_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_operator_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('cargo_type', 100);
            $table->text('notes')->nullable();
            $table->decimal('weight_kg', 12, 2);
            $table->decimal('volume_cbm', 10, 2);

            $table->dateTime('expected_departure_at');
            $table->dateTime('expected_arrival_at');   // the promise made to the customer
            $table->dateTime('estimated_arrival_at');  // current ETA, may move later
            $table->dateTime('actual_departure_at')->nullable();
            $table->dateTime('delivered_at')->nullable();

            $table->string('current_status', 20)->default('CREATED');

            $table->timestamps();
            $table->softDeletes();

            $table->index('current_status');
            $table->index('expected_departure_at');
            $table->index('expected_arrival_at');
            $table->index(['customer_id', 'current_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
