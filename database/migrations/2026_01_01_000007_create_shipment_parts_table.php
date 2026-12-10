<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->foreignId('part_id')->constrained('parts');
            $table->string('po_number', 80)->nullable()->index();
            $table->string('invoice_number', 80)->nullable();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('unit', 20)->default('PCS');
            $table->unsignedInteger('package_count')->default(1);
            $table->string('package_type', 40)->default('Carton');
            $table->decimal('gross_weight_kg', 10, 2)->default(0);
            $table->decimal('cbm', 8, 3)->default(0);
            $table->string('confirmation_status', 30)->default('draft'); // draft, confirmed, loaded, received
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_parts');
    }
};
