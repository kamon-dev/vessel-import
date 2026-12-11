<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_containers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->string('container_number', 40)->nullable()->index();
            $table->string('container_type', 20)->default('40HC');
            $table->string('size_code', 20)->nullable();
            $table->string('seal_number', 60)->nullable()->index();
            $table->unsignedInteger('package_count')->nullable();
            $table->decimal('gross_weight_kg', 12, 2)->nullable();
            $table->decimal('cbm', 10, 3)->nullable();
            $table->string('remarks')->nullable();
            $table->timestamps();
        });

        // Backfill existing shipments into individual shipment_containers rows
        $now = now();
        $shipments = DB::table('shipments')->select(['id', 'container_type', 'container_count', 'container_number'])->get();

        foreach ($shipments as $shipment) {
            $rawNumbers = array_values(array_filter(array_map(
                static fn (string $value): string => strtoupper(trim($value)),
                preg_split('/[\s,;]+/', (string) ($shipment->container_number ?? '')) ?: []
            )));

            $count = max((int) ($shipment->container_count ?? 1), count($rawNumbers), 1);
            $type = $shipment->container_type ?: '40HC';

            for ($i = 0; $i < $count; $i++) {
                DB::table('shipment_containers')->insert([
                    'shipment_id' => $shipment->id,
                    'sequence' => $i + 1,
                    'container_number' => $rawNumbers[$i] ?? null,
                    'container_type' => $type,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_containers');
    }
};
