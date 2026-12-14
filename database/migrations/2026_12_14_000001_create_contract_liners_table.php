<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_liners', function (Blueprint $table) {
            $table->id();
            $table->string('shipper_country', 80)->nullable();
            $table->string('shipper', 120)->nullable();
            $table->foreignId('origin_port_id')->constrained('ports');
            $table->string('consignee', 100)->nullable();
            $table->foreignId('transship_port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->string('transship_label', 80)->nullable();
            $table->foreignId('destination_port_id')->constrained('ports');
            $table->string('place_of_delivery', 120)->nullable();
            $table->string('destination_country', 80)->nullable();
            $table->string('carrier', 120);
            $table->string('service_name', 80)->nullable();
            $table->string('nomination', 20)->index(); // main | sub
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['origin_port_id', 'destination_port_id', 'nomination'], 'contract_liners_route_nomination_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_liners');
    }
};
