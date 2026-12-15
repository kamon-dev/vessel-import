<?php

namespace Tests\Feature;

use App\Models\ContractLiner;
use App\Models\Part;
use App\Models\Port;
use App\Models\RouteTemplate;
use App\Models\Shipment;
use App\Models\ShipmentAlert;
use App\Models\ShipmentContainer;
use App\Models\ShipmentLeg;
use App\Models\ShipmentLog;
use App\Models\ShipmentPart;
use App\Models\Vessel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VesselImportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_initial_seeder_populates_master_data_without_dummy_shipments(): void
    {
        $this->assertGreaterThan(0, Port::count());
        $this->assertGreaterThan(0, Vessel::count());
        $this->assertGreaterThan(0, RouteTemplate::count());
        $this->assertGreaterThan(0, Part::count());

        $this->assertSame(0, Shipment::count());
        $this->assertSame(0, ShipmentContainer::count());
        $this->assertSame(0, ShipmentLeg::count());
        $this->assertSame(0, ShipmentPart::count());
        $this->assertSame(0, ShipmentLog::count());
        $this->assertSame(0, ShipmentAlert::count());

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Vessel Import Control Center')
            ->assertSee('Belum ada shipment aktif');
        $this->get(route('shipments.index'))
            ->assertOk()
            ->assertSee('Tidak ada data shipment yang cocok');
        $this->get(route('alerts.index'))->assertOk()->assertSee('Pusat Notifikasi');
        $this->get(route('logs.index'))->assertOk()->assertSee('Log Histori Perjalanan');
        $this->getJson(route('api.monitoring.feed'))
            ->assertOk()
            ->assertJsonPath('kpis.active_vessels', 0)
            ->assertJsonCount(0, 'shipments')
            ->assertJsonCount(0, 'alerts');
    }

    public function test_all_primary_pages_render_successfully(): void
    {
        $origin = Port::where('code', 'JPNGO')->firstOrFail();
        $dest = Port::where('code', 'IDSUB')->firstOrFail();
        $vessel = Vessel::firstOrFail();

        $draft = Shipment::create([
            'shipment_code' => Shipment::generateCode(),
            'vessel_id' => $vessel->id,
            'vessel_name' => $vessel->name,
            'vessel_imo' => $vessel->imo_number,
            'voyage_number' => 'V.TEST00',
            'carrier' => $vessel->carrier,
            'container_type' => '40HC',
            'container_count' => 1,
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'route_summary' => 'JPNGO → IDSUB',
            'etd_origin' => now()->addDays(5),
            'eta_destination' => now()->addDays(15),
            'status' => Shipment::STATUS_DRAFT,
        ]);

        $this->get(route('dashboard'))->assertOk()->assertSee('Vessel Import Control Center');
        $this->get(route('shipments.index'))->assertOk()->assertSee($draft->shipment_code);
        $this->get(route('shipments.create'))->assertOk()->assertSee('Draft Booking Shipment');
        $this->get(route('shipments.confirm-booking.form', $draft))->assertOk()->assertSee('Auto-Tentukan Rute');
        $this->get(route('shipments.show', $draft))->assertOk()->assertSee($draft->shipment_code);
        $this->get(route('alerts.index'))->assertOk()->assertSee('Pusat Notifikasi');
        $this->get(route('logs.index'))->assertOk()->assertSee('Log Histori Perjalanan');
        $this->get(route('monitoring.display'))
            ->assertOk()
            ->assertSee('VESSEL IMPORT MONITORING DISPLAY')
            ->assertSee('leaflet@1.9.4')
            ->assertSee('World_Dark_Gray_Base')
            ->assertSee('id="maritimeMap"', false);
        $this->get(route('master.parts'))->assertOk()->assertSee('PN-SRV-4500A');
        $this->get(route('master.vessels-routes'))->assertOk()->assertSee('MV ONE Apus');
    }

    public function test_auto_route_suggestion_api_returns_multi_leg_etd_eta(): void
    {
        $origin = Port::where('code', 'JPYOK')->firstOrFail();
        $dest = Port::where('code', 'IDTPP')->firstOrFail();

        $response = $this->getJson(route('api.routes.suggest', [
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'etd_origin' => now()->addDays(5)->setTime(18, 0)->format('Y-m-d\TH:i'),
        ]));

        $response->assertOk()
            ->assertJsonPath('route_summary', 'JPYOK → SGSIN → IDTPP')
            ->assertJsonCount(2, 'legs')
            ->assertJsonStructure([
                'route_name',
                'route_summary',
                'total_transit_days',
                'etd_origin',
                'eta_destination',
                'suggested_cutoff_doc_at',
                'suggested_cutoff_cy_at',
                'suggested_free_storage_start',
                'suggested_free_storage_end',
                'legs',
            ]);
    }

    public function test_complete_end_to_end_workflow_from_draft_to_delay_alert_and_auto_status(): void
    {
        $origin = Port::where('code', 'JPYOK')->firstOrFail();
        $hub = Port::where('code', 'SGSIN')->firstOrFail();
        $dest = Port::where('code', 'IDTPP')->firstOrFail();
        $vessel = Vessel::firstOrFail();
        $part = Part::firstOrFail();

        // STEP 1: Create Draft Booking
        $this->post(route('shipments.store'), [
            'vessel_id' => $vessel->id,
            'vessel_name' => $vessel->name,
            'voyage_number' => 'V.TEST01',
            'carrier' => $vessel->carrier,
            'container_type' => '40HC',
            'container_count' => 2,
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'etd_origin' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'warehouse_name' => 'Cikarang Plant Warehouse',
            'auto_status_enabled' => true,
        ])->assertRedirect();

        $shipment = Shipment::where('voyage_number', 'V.TEST01')->firstOrFail();
        $this->assertEquals(Shipment::STATUS_DRAFT, $shipment->status);
        $this->assertDatabaseHas('shipment_logs', [
            'shipment_id' => $shipment->id,
            'event_type' => 'draft_created',
        ]);

        // STEP 2: Confirm Booking with Container No, Cut-Off, Free Storage, Multi-Leg Route
        $leg1Etd = now()->subDay()->setTime(10, 0); // Past ETD to verify auto-status progression later
        $leg1Eta = now()->addDays(6)->setTime(10, 0);
        $leg2Etd = now()->addDays(7)->setTime(10, 0);
        $leg2Eta = now()->addDays(9)->setTime(14, 0);

        $this->post(route('shipments.confirm-booking.store', $shipment), [
            'booking_number' => 'BKG-TEST-9988',
            'container_number' => 'ONEU1122334, ONEU1122335',
            'bl_number' => 'BL-TEST-001',
            'vessel_id' => $vessel->id,
            'vessel_name' => $vessel->name,
            'voyage_number' => 'V.TEST01',
            'carrier' => $vessel->carrier,
            'container_type' => '40HC',
            'container_count' => 2,
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'cutoff_doc_at' => now()->subDays(4)->format('Y-m-d\TH:i'),
            'cutoff_cy_at' => now()->subDays(3)->format('Y-m-d\TH:i'),
            'free_storage_start' => now()->addDays(10)->format('Y-m-d'),
            'free_storage_end' => now()->addDays(16)->format('Y-m-d'),
            'warehouse_name' => 'Cikarang Plant Warehouse',
            'etd_origin' => $leg1Etd->format('Y-m-d\TH:i'),
            'eta_destination' => $leg2Eta->format('Y-m-d\TH:i'),
            'auto_status_enabled' => true,
            'legs' => [
                [
                    'from_port_id' => $origin->id,
                    'to_port_id' => $hub->id,
                    'leg_type' => 'main',
                    'etd' => $leg1Etd->format('Y-m-d\TH:i'),
                    'eta' => $leg1Eta->format('Y-m-d\TH:i'),
                ],
                [
                    'from_port_id' => $hub->id,
                    'to_port_id' => $dest->id,
                    'leg_type' => 'feeder',
                    'etd' => $leg2Etd->format('Y-m-d\TH:i'),
                    'eta' => $leg2Eta->format('Y-m-d\TH:i'),
                ],
            ],
        ])->assertRedirect();

        $shipment->refresh();
        $this->assertEquals(Shipment::STATUS_BOOKING_CONFIRMED, $shipment->status);
        $this->assertEquals('BKG-TEST-9988', $shipment->booking_number);
        $this->assertEquals('JPYOK → SGSIN → IDTPP', $shipment->route_summary);
        $this->assertCount(2, $shipment->legs);

        // STEP 3: Add Part & Confirm Part List
        $this->post(route('shipments.parts.add', $shipment), [
            'part_id' => $part->id,
            'po_number' => 'PO-TEST-5500',
            'quantity' => 50,
            'unit' => 'UNIT',
            'package_count' => 10,
            'package_type' => 'Pallet',
            'gross_weight_kg' => 750,
            'cbm' => 8.5,
        ])->assertRedirect();

        $this->post(route('shipments.parts.confirm', $shipment))->assertRedirect();

        $shipment->refresh();
        // Because ETD was 1 day ago and auto_status_enabled = true, evaluating immediately auto-advances from part_confirmed -> in_transit!
        $this->assertEquals(Shipment::STATUS_IN_TRANSIT, $shipment->status);
        $this->assertNotNull($shipment->part_confirmed_at);
        $this->assertDatabaseHas('shipment_logs', [
            'shipment_id' => $shipment->id,
            'event_type' => 'part_list_confirmed',
        ]);

        // STEP 4 & 6: Update Revised ETA (+3 days delay) -> Triggers Delay Flag & Alert
        $this->post(route('shipments.status.update', $shipment), [
            'status' => Shipment::STATUS_IN_TRANSIT,
            'revised_eta_destination' => $leg2Eta->copy()->addDays(3)->format('Y-m-d\TH:i'),
            'delay_reason' => 'Cuaca buruk di Laut Cina Selatan',
            'auto_status_enabled' => true,
        ])->assertRedirect();

        $shipment->refresh();
        $this->assertTrue($shipment->is_delayed);
        $this->assertGreaterThanOrEqual(3, $shipment->delay_days);
        $this->assertDatabaseHas('shipment_alerts', [
            'shipment_id' => $shipment->id,
            'alert_type' => 'eta_delay',
            'status' => ShipmentAlert::STATUS_UNREAD,
        ]);

        // STEP 7: Monitoring JSON Feed reflects the delayed shipment
        $feed = $this->getJson(route('api.monitoring.feed', ['filter' => 'delayed']));
        $feed->assertOk()
            ->assertJsonFragment(['shipment_code' => $shipment->shipment_code]);
    }

    public function test_artisan_sync_command_runs_cleanly(): void
    {
        $this->artisan('shipments:sync-status --source=test')
            ->assertExitCode(0);
    }

    public function test_master_port_can_be_created_via_form_and_quick_add_json(): void
    {
        // 1. Standard form submit from Master Data page
        $this->post(route('master.ports.store'), [
            'code' => 'jposa',
            'name' => 'Osaka Port',
            'country' => 'Japan',
            'port_type' => 'origin',
            'latitude' => 34.6512,
            'longitude' => 135.4290,
        ])->assertRedirect();

        $osaka = Port::where('code', 'JPOSA')->firstOrFail();
        $this->assertEquals('Osaka Port', $osaka->name);
        $this->assertEquals('Asia/Tokyo', $osaka->timezone);

        // New POL appears in Draft Booking form and Master Data page
        $this->get(route('shipments.create'))
            ->assertOk()
            ->assertSee('JPOSA')
            ->assertSee('+ Tambah POL Baru');

        $this->get(route('master.vessels-routes'))
            ->assertOk()
            ->assertSee('JPOSA')
            ->assertSee('Osaka Port');

        // Auto-Route fallback works for the newly added POL
        $dest = Port::where('code', 'IDTPP')->firstOrFail();
        $this->getJson(route('api.routes.suggest', [
            'origin_port_id' => $osaka->id,
            'destination_port_id' => $dest->id,
        ]))->assertOk()
            ->assertJsonPath('route_summary', 'JPOSA → SGSIN → IDTPP');

        // 2. AJAX JSON Quick-Add submit from Draft/Confirm Booking modal
        $this->postJson(route('master.ports.store'), [
            'code' => 'cntao',
            'name' => 'Qingdao Port',
            'country' => 'China',
            'port_type' => 'origin',
            'latitude' => 36.0671,
            'longitude' => 120.3150,
        ])->assertCreated()
            ->assertJsonPath('port.code', 'CNTAO')
            ->assertJsonPath('port.timezone', 'Asia/Shanghai');

        // 3. Rejects duplicate code and out-of-range coordinates
        $this->postJson(route('master.ports.store'), [
            'code' => 'JPOSA',
            'name' => 'Duplicate Osaka',
            'country' => 'Japan',
            'port_type' => 'origin',
            'latitude' => 95,
            'longitude' => 135.4290,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'latitude']);
    }

    public function test_shipment_supports_multiple_mixed_container_types_and_seals(): void
    {
        $origin = Port::where('code', 'CNSZX')->firstOrFail();
        $dest = Port::where('code', 'IDSUB')->firstOrFail();

        // 1. Draft Booking with mixed container specs (1x20GP + 2x40HC = 3 planned containers)
        $this->post(route('shipments.store'), [
            'vessel_name' => 'WAN HAI 352',
            'voyage_number' => 'S049',
            'carrier' => 'Wan Hai Lines',
            'container_specs' => [
                ['container_type' => '20GP', 'quantity' => 1],
                ['container_type' => '40HC', 'quantity' => 2],
            ],
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'etd_origin' => now()->addDays(4)->format('Y-m-d\TH:i'),
            'warehouse_name' => 'Surabaya Bonded Warehouse',
            'auto_status_enabled' => true,
        ])->assertRedirect();

        $shipment = Shipment::with('containers')->where('voyage_number', 'S049')->firstOrFail();
        $this->assertEquals(3, $shipment->container_count);
        $this->assertCount(3, $shipment->containers);
        $this->assertEquals('1x20GP + 2x40HC', $shipment->container_summary);

        // Confirm Booking form shows pre-populated planned summary
        $this->get(route('shipments.confirm-booking.form', $shipment))
            ->assertOk()
            ->assertSee('1x20GP + 2x40HC')
            ->assertSee('Daftar Kontainer');

        // 2. Confirm Booking with 3 individual containers, ISO codes & seal numbers (modeled on B/L 022G553926)
        $etd = now()->addDays(4)->setTime(18, 0);
        $eta = now()->addDays(11)->setTime(12, 0);

        $this->post(route('shipments.confirm-booking.store', $shipment), [
            'booking_number' => 'WHL022G553926',
            'bl_number' => '022G553926',
            'vessel_name' => 'WAN HAI 352',
            'voyage_number' => 'S049',
            'carrier' => 'Wan Hai Lines',
            'containers' => [
                [
                    'container_number' => 'whsu0246114',
                    'container_type' => '20GP',
                    'size_code' => '20sd86',
                    'seal_number' => 'wha3377121',
                ],
                [
                    'container_number' => 'WHSU5729985',
                    'container_type' => '40HC',
                    'size_code' => '40SD96',
                    'seal_number' => 'WHA3379600',
                ],
                [
                    'container_number' => 'WHSU8245238',
                    'container_type' => '40HC',
                    'size_code' => '40SD96',
                    'seal_number' => 'WHA3379570',
                ],
            ],
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'cutoff_doc_at' => now()->addDays(1)->format('Y-m-d\TH:i'),
            'cutoff_cy_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'free_storage_start' => now()->addDays(12)->format('Y-m-d'),
            'free_storage_end' => now()->addDays(18)->format('Y-m-d'),
            'warehouse_name' => 'Surabaya Bonded Warehouse',
            'etd_origin' => $etd->format('Y-m-d\TH:i'),
            'eta_destination' => $eta->format('Y-m-d\TH:i'),
            'auto_status_enabled' => true,
            'legs' => [
                [
                    'from_port_id' => $origin->id,
                    'to_port_id' => $dest->id,
                    'leg_type' => 'main',
                    'etd' => $etd->format('Y-m-d\TH:i'),
                    'eta' => $eta->format('Y-m-d\TH:i'),
                ],
            ],
        ])->assertRedirect();

        $shipment->refresh()->load('containers');
        $this->assertEquals(3, $shipment->container_count);
        $this->assertEquals('1x20GP + 2x40HC', $shipment->container_summary);
        $this->assertEquals('WHSU0246114, WHSU5729985, WHSU8245238', $shipment->container_numbers_display);
        $this->assertDatabaseHas('shipment_containers', [
            'shipment_id' => $shipment->id,
            'container_number' => 'WHSU0246114',
            'container_type' => '20GP',
            'size_code' => '20SD86',
            'seal_number' => 'WHA3377121',
        ]);
        $this->assertDatabaseHas('shipment_containers', [
            'shipment_id' => $shipment->id,
            'container_number' => 'WHSU8245238',
            'container_type' => '40HC',
            'size_code' => '40SD96',
            'seal_number' => 'WHA3379570',
        ]);

        // 3. Detail view displays all 3 containers, ISO sizes & seals
        $this->get(route('shipments.show', $shipment))
            ->assertOk()
            ->assertSee('1x20GP + 2x40HC')
            ->assertSee('WHSU0246114')
            ->assertSee('WHSU5729985')
            ->assertSee('WHSU8245238')
            ->assertSee('20SD86')
            ->assertSee('40SD96')
            ->assertSee('WHA3377121')
            ->assertSee('WHA3379600')
            ->assertSee('WHA3379570');

        // 4. Index search finds shipment by container number, seal number, or B/L number
        $this->get(route('shipments.index', ['q' => 'WHSU5729985']))
            ->assertOk()
            ->assertSee($shipment->shipment_code)
            ->assertSee('1x20GP + 2x40HC');

        $this->get(route('shipments.index', ['q' => 'WHA3379570']))
            ->assertOk()
            ->assertSee($shipment->shipment_code);

        $this->get(route('shipments.index', ['q' => '022G553926']))
            ->assertOk()
            ->assertSee($shipment->shipment_code);

        // 5. Monitoring JSON feed reports mixed spec & individual container list
        $this->getJson(route('api.monitoring.feed'))
            ->assertOk()
            ->assertJsonFragment([
                'shipment_code' => $shipment->shipment_code,
                'container_spec' => '1x20GP + 2x40HC',
                'containers_count' => 3,
            ]);
    }

    public function test_vesselapi_ais_single_and_batch_sync_updates_live_positions(): void
    {
        $origin = Port::where('code', 'CNSZX')->firstOrFail();
        $dest = Port::where('code', 'IDSUB')->firstOrFail();
        $whVessel = Vessel::where('imo_number', 'IMO9553995')->firstOrFail();

        $shipment = Shipment::create([
            'shipment_code' => 'SHP-2026-9553',
            'vessel_id' => $whVessel->id,
            'vessel_name' => 'WAN HAI 352',
            'vessel_imo' => 'IMO9553995',
            'voyage_number' => 'S049',
            'carrier' => 'Wan Hai Lines',
            'container_type' => '40HC',
            'container_count' => 3,
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'route_summary' => 'CNSZX → IDSUB',
            'etd_origin' => now()->subDays(2),
            'eta_destination' => now()->addDays(4),
            'status' => Shipment::STATUS_IN_TRANSIT,
        ]);

        // 1. Gracefully reports missing VESSELAPI_KEY when not configured
        config(['services.vesselapi.key' => '']);
        $this->postJson(route('shipments.sync-ais', $shipment))
            ->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('status', 'not_configured');

        // 2. Single-vessel sync with mocked VesselAPI /v1/vessel/9553995/position response
        config(['services.vesselapi.key' => 'test-vesselapi-free-key']);

        Http::fake([
            'https://api.vesselapi.com/v1/vessel/9553995/position*' => Http::response([
                'vesselPosition' => [
                    'mmsi' => 563123456,
                    'imo' => 9553995,
                    'vessel_name' => 'WAN HAI 352',
                    'latitude' => 5.4215,
                    'longitude' => 108.9120,
                    'timestamp' => now()->subMinutes(8)->utc()->toIso8601String(),
                    'processed_timestamp' => now()->subMinutes(7)->utc()->toIso8601String(),
                    'suspected_glitch' => false,
                    'cog' => 176.4,
                    'sog' => 16.8,
                    'heading' => 175,
                    'nav_status' => 0,
                ],
                'vessel' => [
                    'imo' => 9553995,
                    'mmsi' => 563123456,
                    'name' => 'WAN HAI 352',
                ],
                'vesselEta' => [
                    'destination' => 'IDSUB',
                    'destination_port' => 'IDSUB',
                    'eta' => now()->addDays(3)->utc()->toIso8601String(),
                ],
            ], 200, ['X-RateLimit-Remaining' => '149']),
            'https://api.vesselapi.com/v1/vessels/positions*' => Http::response([
                'vesselPositions' => [
                    [
                        'mmsi' => 431999111,
                        'imo' => 9806079,
                        'vessel_name' => 'MV ONE APUS',
                        'latitude' => 1.3125,
                        'longitude' => 104.2210,
                        'timestamp' => now()->subMinutes(5)->utc()->toIso8601String(),
                        'suspected_glitch' => false,
                        'cog' => 142.0,
                        'sog' => 13.5,
                        'heading' => 141,
                        'nav_status' => 0,
                    ],
                    [
                        // Glitch position should be safely ignored
                        'mmsi' => 563123456,
                        'imo' => 9553995,
                        'latitude' => 89.0,
                        'longitude' => 0.0,
                        'timestamp' => now()->utc()->toIso8601String(),
                        'suspected_glitch' => true,
                    ],
                ],
            ], 200, ['X-RateLimit-Remaining' => '148']),
        ]);

        $this->postJson(route('shipments.sync-ais', $shipment))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('remaining_quota', '149')
            ->assertJsonPath('position.lat', 5.4215)
            ->assertJsonPath('position.lng', 108.912)
            ->assertJsonPath('position.cog', 176.4)
            ->assertJsonPath('position.sog', 16.8);

        $shipment->refresh();
        $whVessel->refresh();

        $this->assertEquals(5.4215, $shipment->ais_lat);
        $this->assertEquals(108.912, $shipment->ais_lng);
        $this->assertEquals('563123456', $shipment->vessel_mmsi);
        $this->assertEquals('IDSUB', $shipment->ais_destination);
        $this->assertEquals(5.4215, $whVessel->last_lat);
        $this->assertDatabaseHas('shipment_logs', [
            'shipment_id' => $shipment->id,
            'event_type' => 'ais_synced',
        ]);

        // Detail page & Monitoring JSON feed reflect LIVE AIS coordinates
        $this->get(route('shipments.show', $shipment))
            ->assertOk()
            ->assertSee('LIVE AIS')
            ->assertSee('5.42150')
            ->assertSee('149 call');

        $this->getJson(route('api.monitoring.feed'))
            ->assertOk()
            ->assertJsonFragment([
                'shipment_code' => 'SHP-2026-9553',
                'position_mode' => 'ais',
                'vessel_imo' => '9553995',
            ]);

        // 3. Batch sync updates other active vessels in 1 call and ignores suspected_glitch
        $oneApusVessel = Vessel::where('imo_number', 'IMO9806079')->firstOrFail();
        $jpyok = Port::where('code', 'JPYOK')->firstOrFail();
        $idtpp = Port::where('code', 'IDTPP')->firstOrFail();

        $oneApus = Shipment::create([
            'shipment_code' => 'SHP-2026-9806',
            'vessel_id' => $oneApusVessel->id,
            'vessel_name' => 'MV ONE Apus',
            'vessel_imo' => 'IMO9806079',
            'voyage_number' => 'V.2612S',
            'carrier' => $oneApusVessel->carrier,
            'container_type' => '40HC',
            'container_count' => 2,
            'origin_port_id' => $jpyok->id,
            'destination_port_id' => $idtpp->id,
            'route_summary' => 'JPYOK → IDTPP',
            'etd_origin' => now()->subDays(5),
            'eta_destination' => now()->addDays(4),
            'status' => Shipment::STATUS_IN_TRANSIT,
        ]);

        $this->postJson(route('monitoring.sync-ais'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('api_calls', 1)
            ->assertJsonPath('remaining_quota', '148');

        $oneApus->refresh();
        $this->assertEquals(1.3125, $oneApus->ais_lat);
        $this->assertEquals(104.221, $oneApus->ais_lng);

        // WAN HAI 352 coordinate was NOT corrupted by the suspected_glitch entry
        $this->assertEquals(5.4215, $shipment->fresh()->ais_lat);

        // 4. Artisan command runs cleanly for a single IMO
        $this->artisan('vessels:sync-ais --imo=9553995 --force')
            ->assertExitCode(0);

        // 5. Voyage progress reflects actual AIS location near origin instead of elapsed time schedule_progress
        $hkhkg = Port::firstOrCreate(['code' => 'HKHKG'], [
            'name' => 'Hong Kong Port',
            'country' => 'Hong Kong',
            'port_type' => 'origin',
            'latitude' => 22.3193,
            'longitude' => 114.1694,
            'timezone' => 'Asia/Hong_Kong',
            'is_active' => true,
        ]);

        $anchoredShip = Shipment::create([
            'shipment_code' => 'SHP-2026-0011',
            'vessel_name' => 'WAN HAI 352',
            'vessel_imo' => 'IMO9553995',
            'voyage_number' => 'S049',
            'carrier' => 'Wan Hai Lines',
            'container_type' => '40HC',
            'container_count' => 3,
            'origin_port_id' => $hkhkg->id,
            'destination_port_id' => $dest->id,
            'route_summary' => 'HKHKG → IDSUB',
            'etd_origin' => now()->subDays(8),
            'atd_origin' => now()->subDays(8),
            'eta_destination' => now()->addDays(2),
            'status' => Shipment::STATUS_IN_TRANSIT,
            'ais_lat' => 22.0821,
            'ais_lng' => 113.9133,
            'ais_cog' => 173.3,
            'ais_sog' => 0.1,
            'ais_position_at' => now()->subMinutes(10),
            'ais_synced_at' => now(),
            'ais_source' => 'vesselapi',
        ]);

        $this->assertGreaterThanOrEqual(75, $anchoredShip->schedule_progress);
        $this->assertLessThanOrEqual(5, $anchoredShip->voyage_progress);

        $feed = $this->getJson(route('api.monitoring.feed'))->assertOk();
        $anchoredPayload = collect($feed->json('shipments'))->firstWhere('shipment_code', 'SHP-2026-0011');
        $this->assertNotNull($anchoredPayload);
        $this->assertLessThanOrEqual(5, $anchoredPayload['progress']);
        $this->assertGreaterThanOrEqual(75, $anchoredPayload['schedule_progress']);
    }

    public function test_monitoring_map_port_visibility_rules_by_shipment_status(): void
    {
        $jpyok = Port::where('code', 'JPYOK')->firstOrFail();
        $krpus = Port::where('code', 'KRPUS')->firstOrFail();
        $mypkg = Port::where('code', 'MYPKG')->firstOrFail();
        $cnszx = Port::where('code', 'CNSZX')->firstOrFail();
        $idtpp = Port::where('code', 'IDTPP')->firstOrFail();
        $idsub = Port::where('code', 'IDSUB')->firstOrFail();

        // 0. Empty state: 0 shipments -> 0 port markers to render
        $this->getJson(route('api.monitoring.feed'))
            ->assertOk()
            ->assertJsonCount(0, 'shipments');

        // 1. Pre-departure (draft): origin port only (JPYOK)
        Shipment::create([
            'shipment_code' => 'SHP-MAP-DRAFT',
            'vessel_name' => 'MV Pre Departure',
            'origin_port_id' => $jpyok->id,
            'destination_port_id' => $idtpp->id,
            'etd_origin' => now()->addDays(4),
            'eta_destination' => now()->addDays(14),
            'status' => Shipment::STATUS_DRAFT,
        ]);

        // 2. Sailing (in_transit): neither origin nor destination port dot shown
        Shipment::create([
            'shipment_code' => 'SHP-MAP-SAIL',
            'vessel_name' => 'MV Sailing Now',
            'origin_port_id' => $cnszx->id,
            'destination_port_id' => $idsub->id,
            'etd_origin' => now()->subDays(3),
            'atd_origin' => now()->subDays(3),
            'eta_destination' => now()->addDays(4),
            'status' => Shipment::STATUS_IN_TRANSIT,
        ]);

        // 3. Transshipment (KRPUS -> MYPKG -> IDTPP): transit hub port only (MYPKG)
        $transit = Shipment::create([
            'shipment_code' => 'SHP-MAP-TRANSIT',
            'vessel_name' => 'MV Transit Hub',
            'origin_port_id' => $krpus->id,
            'destination_port_id' => $idtpp->id,
            'route_summary' => 'KRPUS → MYPKG → IDTPP',
            'etd_origin' => now()->subDays(8),
            'atd_origin' => now()->subDays(8),
            'eta_destination' => now()->addDays(3),
            'status' => Shipment::STATUS_TRANSSHIPMENT,
        ]);
        ShipmentLeg::create([
            'shipment_id' => $transit->id,
            'sequence' => 1,
            'from_port_id' => $krpus->id,
            'to_port_id' => $mypkg->id,
            'leg_type' => 'main',
            'etd' => now()->subDays(8),
            'atd' => now()->subDays(8),
            'eta' => now()->subDay(),
            'ata' => now()->subDay(),
            'status' => 'arrived',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $transit->id,
            'sequence' => 2,
            'from_port_id' => $mypkg->id,
            'to_port_id' => $idtpp->id,
            'leg_type' => 'feeder',
            'etd' => now()->addDay(),
            'eta' => now()->addDays(3),
            'status' => 'scheduled',
        ]);

        // 4. Arrived POD: destination port only (IDTPP)
        Shipment::create([
            'shipment_code' => 'SHP-MAP-ARRIVED',
            'vessel_name' => 'MV Arrived POD',
            'origin_port_id' => $cnszx->id,
            'destination_port_id' => $idtpp->id,
            'etd_origin' => now()->subDays(10),
            'atd_origin' => now()->subDays(10),
            'eta_destination' => now()->subDay(),
            'ata_destination' => now()->subDay(),
            'status' => Shipment::STATUS_ARRIVED_POD,
        ]);

        $feed = $this->getJson(route('api.monitoring.feed'))->assertOk();
        $byCode = collect($feed->json('shipments'))->keyBy('shipment_code');

        $this->assertSame('JPYOK', $byCode['SHP-MAP-DRAFT']['map_port_code']);
        $this->assertSame('origin', $byCode['SHP-MAP-DRAFT']['map_port_role']);

        $this->assertNull($byCode['SHP-MAP-SAIL']['map_port_code']);
        $this->assertNull($byCode['SHP-MAP-SAIL']['map_port_role']);

        $this->assertSame('MYPKG', $byCode['SHP-MAP-TRANSIT']['transit_port_code']);
        $this->assertSame('MYPKG', $byCode['SHP-MAP-TRANSIT']['map_port_code']);
        $this->assertSame('transit', $byCode['SHP-MAP-TRANSIT']['map_port_role']);

        $this->assertSame('IDTPP', $byCode['SHP-MAP-ARRIVED']['map_port_code']);
        $this->assertSame('destination', $byCode['SHP-MAP-ARRIVED']['map_port_role']);
    }

    public function test_simplified_draft_booking_requires_only_ports_and_saves_optional_etd_eta_liner(): void
    {
        $origin = Port::where('code', 'JPYOK')->firstOrFail();
        $dest = Port::where('code', 'IDTPP')->firstOrFail();

        $this->get(route('shipments.create'))
            ->assertOk()
            ->assertSee('name="origin_port_id"', false)
            ->assertSee('name="destination_port_id"', false)
            ->assertSee('name="etd_origin"', false)
            ->assertSee('name="eta_destination"', false)
            ->assertSee('name="carrier"', false)
            ->assertDontSee('name="vessel_id"', false)
            ->assertDontSee('name="voyage_number"', false)
            ->assertDontSee('id="containerSpecsList"', false);

        // 1. Minimal submit: only origin & destination ports
        $this->post(route('shipments.store'), [
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
        ])->assertRedirect();

        $minimal = Shipment::with('containers')->latest('id')->firstOrFail();
        $this->assertSame(Shipment::STATUS_DRAFT, $minimal->status);
        $this->assertSame($origin->id, $minimal->origin_port_id);
        $this->assertSame($dest->id, $minimal->destination_port_id);
        $this->assertNull($minimal->etd_origin);
        $this->assertNull($minimal->eta_destination);
        $this->assertNull($minimal->carrier);
        $this->assertTrue($minimal->auto_status_enabled);
        $this->assertCount(1, $minimal->containers);

        // 2. With optional ETD, ETA, and Liner
        $etd = now()->addDays(5)->setTime(18, 0);
        $eta = now()->addDays(14)->setTime(10, 0);

        $this->post(route('shipments.store'), [
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'etd_origin' => $etd->format('Y-m-d\TH:i'),
            'eta_destination' => $eta->format('Y-m-d\TH:i'),
            'carrier' => '  Wan Hai Lines  ',
        ])->assertRedirect();

        $withOptionals = Shipment::latest('id')->firstOrFail();
        $this->assertSame($etd->format('Y-m-d H:i'), $withOptionals->etd_origin?->format('Y-m-d H:i'));
        $this->assertSame($eta->format('Y-m-d H:i'), $withOptionals->eta_destination?->format('Y-m-d H:i'));
        $this->assertSame('Wan Hai Lines', $withOptionals->carrier);

        $this->get(route('shipments.confirm-booking.form', $withOptionals))
            ->assertOk()
            ->assertSee('Wan Hai Lines')
            ->assertSee($eta->format('Y-m-d\TH:i'));

        // 3. Rejects ETA earlier than ETD when both are given
        $this->post(route('shipments.store'), [
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'etd_origin' => $eta->format('Y-m-d\TH:i'),
            'eta_destination' => $etd->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('eta_destination');

        // 4. Allows ETA alone without ETD
        $this->post(route('shipments.store'), [
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'eta_destination' => $eta->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $etaOnly = Shipment::latest('id')->firstOrFail();
        $this->assertNull($etaOnly->etd_origin);
        $this->assertSame($eta->format('Y-m-d H:i'), $etaOnly->eta_destination?->format('Y-m-d H:i'));
    }

    public function test_contract_liners_seed_suggestions_order_and_master_crud(): void
    {
        $this->assertSame(15, ContractLiner::count());
        $this->assertSame(7, ContractLiner::where('nomination', ContractLiner::NOMINATION_MAIN)->count());
        $this->assertSame(8, ContractLiner::where('nomination', ContractLiner::NOMINATION_SUB)->count());

        $response = $this->get(route('shipments.create'))
            ->assertOk()
            ->assertSee('Saran Shipment (Contract Liner)')
            ->assertSee('Main Contract')
            ->assertSee('Sub Contract')
            ->assertSee('Non-Contract');

        $suggestions = $response->viewData('shipmentSuggestions');
        $this->assertNotEmpty($suggestions);

        // Verify strict ordering: all main (0) -> all sub (1) -> all non_contract (2)
        $ranks = array_column($suggestions, 'tier_rank');
        $sortedRanks = $ranks;
        sort($sortedRanks);
        $this->assertSame($sortedRanks, $ranks);
        $this->assertContains(0, $ranks);
        $this->assertContains(1, $ranks);
        $this->assertContains(2, $ranks);

        // Verify Master Data CRUD for Contract Liner
        $origin = Port::where('code', 'JPYOK')->firstOrFail();
        $dest = Port::where('code', 'IDSUB')->firstOrFail();
        $hub = Port::where('code', 'SGSIN')->firstOrFail();

        $this->post(route('master.contract-liners.store'), [
            'origin_port_id' => $origin->id,
            'transship_port_id' => $hub->id,
            'destination_port_id' => $dest->id,
            'carrier' => 'Maersk',
            'service_name' => 'IA1',
            'nomination' => 'main',
            'shipper' => 'Test Shipper',
            'consignee' => 'YEMI',
        ])->assertRedirect();

        $created = ContractLiner::where('carrier', 'Maersk')->where('service_name', 'IA1')->firstOrFail();
        $this->assertSame('JPYOK → SGSIN → IDSUB', $created->route_chain);

        $this->get(route('master.vessels-routes'))
            ->assertOk()
            ->assertSee('Daftar Contract Liner')
            ->assertSee('IA1');

        $this->delete(route('master.contract-liners.destroy', $created))->assertRedirect();
        $this->assertDatabaseMissing('contract_liners', ['id' => $created->id]);
    }

    public function test_monitoring2_renders_fullscreen_map_overlay_and_eta_date_format(): void
    {
        $origin = Port::where('code', 'HKHKG')->firstOrFail();
        $dest = Port::where('code', 'IDSUB')->firstOrFail();

        Shipment::create([
            'shipment_code' => 'SHP-MON2-0001',
            'vessel_name' => 'WAN HAI 352',
            'voyage_number' => 'S049',
            'carrier' => 'Wan Hai',
            'origin_port_id' => $origin->id,
            'destination_port_id' => $dest->id,
            'route_summary' => 'HKHKG → IDSUB',
            'etd_origin' => '2026-12-07 16:09:00',
            'eta_destination' => '2026-12-12 18:00:00',
            'status' => Shipment::STATUS_IN_TRANSIT,
        ]);

        // Legacy monitoring still works unchanged
        $this->get(route('monitoring.display'))
            ->assertOk()
            ->assertSee('Inspeksi Vessel Terpilih')
            ->assertSee('Live Vessel Import Schedule Board');

        // New Monitoring 2 renders full-screen map, top-right overlay, alert footer, and omits right inspector panel
        $this->get(route('monitoring.display2'))
            ->assertOk()
            ->assertSee('VESSTRACK MONITORING 2')
            ->assertSee('id="maritimeMap"', false)
            ->assertSee('id="mapOverlayCard"', false)
            ->assertSee('class="tv-ticker"', false)
            ->assertDontSee('Inspeksi Vessel Terpilih')
            ->assertDontSee('Live Vessel Import Schedule Board');

        // Navigation includes link to Monitoring 2
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('monitoring.display2'), false);

        // Feed includes DD-MMM-YYYY ETA Port Tujuan
        $this->getJson(route('api.monitoring.feed'))
            ->assertOk()
            ->assertJsonFragment([
                'shipment_code' => 'SHP-MON2-0001',
                'eta_date_formatted' => '12-Dec-2026',
                'eta_date_prefix' => 'ETA',
            ]);
    }
}
