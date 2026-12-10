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
            $table->string('shipment_code', 40)->unique();
            $table->foreignId('vessel_id')->nullable()->constrained('vessels')->nullOnDelete();
            $table->string('vessel_name')->nullable();
            $table->string('voyage_number', 60)->nullable();
            $table->string('carrier', 120)->nullable();

            $table->string('container_type', 20)->default('40HC'); // 20GP, 40GP, 40HC, 40RF, LCL
            $table->unsignedSmallInteger('container_count')->default(1);
            $table->string('booking_number', 80)->nullable()->index();
            $table->string('container_number', 160)->nullable()->index();
            $table->string('bl_number', 80)->nullable();

            $table->foreignId('origin_port_id')->constrained('ports');
            $table->foreignId('destination_port_id')->constrained('ports');
            $table->foreignId('route_template_id')->nullable()->constrained('route_templates')->nullOnDelete();
            $table->string('route_summary')->nullable();

            $table->dateTime('cutoff_doc_at')->nullable();
            $table->dateTime('cutoff_cy_at')->nullable();
            $table->date('free_storage_start')->nullable();
            $table->date('free_storage_end')->nullable();
            $table->string('warehouse_name', 150)->nullable();

            $table->dateTime('etd_origin')->nullable();
            $table->dateTime('atd_origin')->nullable();
            $table->dateTime('eta_destination')->nullable();
            $table->dateTime('revised_eta_destination')->nullable();
            $table->dateTime('ata_destination')->nullable();

            $table->string('status', 40)->default('draft')->index();
            $table->boolean('auto_status_enabled')->default(true);
            $table->boolean('is_delayed')->default(false)->index();
            $table->integer('delay_days')->default(0);
            $table->text('delay_reason')->nullable();

            $table->dateTime('booking_confirmed_at')->nullable();
            $table->dateTime('part_confirmed_at')->nullable();
            $table->dateTime('completed_at')->nullable();

            $table->text('notes')->nullable();
            $table->string('created_by_name', 100)->default('Exim Planner');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
