<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vessels', function (Blueprint $table) {
            $table->string('mmsi', 20)->nullable()->index()->after('imo_number');
            $table->decimal('last_lat', 10, 6)->nullable()->after('is_active');
            $table->decimal('last_lng', 10, 6)->nullable()->after('last_lat');
            $table->decimal('last_cog', 5, 1)->nullable()->after('last_lng');
            $table->decimal('last_sog', 5, 1)->nullable()->after('last_cog');
            $table->unsignedSmallInteger('last_heading')->nullable()->after('last_sog');
            $table->unsignedTinyInteger('last_nav_status')->nullable()->after('last_heading');
            $table->string('ais_destination', 120)->nullable()->after('last_nav_status');
            $table->timestamp('ais_eta')->nullable()->after('ais_destination');
            $table->timestamp('last_position_at')->nullable()->after('ais_eta');
            $table->timestamp('ais_synced_at')->nullable()->after('last_position_at');
            $table->string('ais_source', 30)->nullable()->after('ais_synced_at');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->string('vessel_imo', 30)->nullable()->index()->after('vessel_name');
            $table->string('vessel_mmsi', 20)->nullable()->index()->after('vessel_imo');
            $table->decimal('ais_lat', 10, 6)->nullable()->after('ata_destination');
            $table->decimal('ais_lng', 10, 6)->nullable()->after('ais_lat');
            $table->decimal('ais_cog', 5, 1)->nullable()->after('ais_lng');
            $table->decimal('ais_sog', 5, 1)->nullable()->after('ais_cog');
            $table->unsignedSmallInteger('ais_heading')->nullable()->after('ais_sog');
            $table->unsignedTinyInteger('ais_nav_status')->nullable()->after('ais_heading');
            $table->string('ais_destination', 120)->nullable()->after('ais_nav_status');
            $table->timestamp('ais_eta')->nullable()->after('ais_destination');
            $table->timestamp('ais_position_at')->nullable()->after('ais_eta');
            $table->timestamp('ais_synced_at')->nullable()->after('ais_position_at');
            $table->string('ais_source', 30)->nullable()->after('ais_synced_at');
        });

        // Backfill vessel_imo on existing shipments linked to a Master Vessel
        $vesselImos = DB::table('vessels')
            ->whereNotNull('imo_number')
            ->pluck('imo_number', 'id');

        foreach ($vesselImos as $vesselId => $imoNumber) {
            DB::table('shipments')
                ->where('vessel_id', $vesselId)
                ->whereNull('vessel_imo')
                ->update(['vessel_imo' => $imoNumber]);
        }
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn([
                'vessel_imo',
                'vessel_mmsi',
                'ais_lat',
                'ais_lng',
                'ais_cog',
                'ais_sog',
                'ais_heading',
                'ais_nav_status',
                'ais_destination',
                'ais_eta',
                'ais_position_at',
                'ais_synced_at',
                'ais_source',
            ]);
        });

        Schema::table('vessels', function (Blueprint $table) {
            $table->dropColumn([
                'mmsi',
                'last_lat',
                'last_lng',
                'last_cog',
                'last_sog',
                'last_heading',
                'last_nav_status',
                'ais_destination',
                'ais_eta',
                'last_position_at',
                'ais_synced_at',
                'ais_source',
            ]);
        });
    }
};
