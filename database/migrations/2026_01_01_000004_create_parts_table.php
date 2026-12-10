<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parts', function (Blueprint $table) {
            $table->id();
            $table->string('part_number', 60)->unique();
            $table->string('part_name');
            $table->string('category', 80)->default('General Component');
            $table->string('supplier_name', 150)->nullable();
            $table->string('origin_country', 80)->nullable();
            $table->string('hs_code', 30)->nullable();
            $table->string('unit', 20)->default('PCS');
            $table->decimal('unit_weight_kg', 10, 3)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parts');
    }
};
