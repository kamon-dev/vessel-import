<?php

namespace Database\Seeders;

use App\Models\Part;
use App\Models\Port;
use App\Models\RouteTemplate;
use App\Models\RouteTemplateLeg;
use App\Models\Shipment;
use App\Models\ShipmentContainer;
use App\Models\ShipmentLeg;
use App\Models\ShipmentPart;
use App\Models\Vessel;
use App\Services\ShipmentAutomationService;
use App\Services\ShipmentLoggerService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $logger = app(ShipmentLoggerService::class);
        $automation = app(ShipmentAutomationService::class);

        // 1. MASTER PORTS (Asia - Indonesia Maritime Network)
        $portsData = [
            ['code' => 'JPYOK', 'name' => 'Yokohama Port', 'country' => 'Japan', 'port_type' => 'origin', 'latitude' => 35.4437, 'longitude' => 139.6380, 'timezone' => 'Asia/Tokyo'],
            ['code' => 'JPNGO', 'name' => 'Nagoya Port', 'country' => 'Japan', 'port_type' => 'origin', 'latitude' => 35.0833, 'longitude' => 136.8833, 'timezone' => 'Asia/Tokyo'],
            ['code' => 'KRPUS', 'name' => 'Busan New Port', 'country' => 'South Korea', 'port_type' => 'origin', 'latitude' => 35.0794, 'longitude' => 128.8315, 'timezone' => 'Asia/Seoul'],
            ['code' => 'CNSHA', 'name' => 'Shanghai Yangshan', 'country' => 'China', 'port_type' => 'origin', 'latitude' => 30.6265, 'longitude' => 122.0650, 'timezone' => 'Asia/Shanghai'],
            ['code' => 'CNNGB', 'name' => 'Ningbo Zhoushan', 'country' => 'China', 'port_type' => 'origin', 'latitude' => 29.8683, 'longitude' => 121.8440, 'timezone' => 'Asia/Shanghai'],
            ['code' => 'CNSZX', 'name' => 'Shenzhen Yantian', 'country' => 'China', 'port_type' => 'origin', 'latitude' => 22.5700, 'longitude' => 114.2700, 'timezone' => 'Asia/Shanghai'],
            ['code' => 'TWKHH', 'name' => 'Kaohsiung Port', 'country' => 'Taiwan', 'port_type' => 'origin', 'latitude' => 22.6163, 'longitude' => 120.2830, 'timezone' => 'Asia/Taipei'],
            ['code' => 'THLCH', 'name' => 'Laem Chabang', 'country' => 'Thailand', 'port_type' => 'origin', 'latitude' => 13.0827, 'longitude' => 100.8830, 'timezone' => 'Asia/Bangkok'],
            ['code' => 'SGSIN', 'name' => 'Singapore PSA Hub', 'country' => 'Singapore', 'port_type' => 'hub', 'latitude' => 1.2644, 'longitude' => 103.8220, 'timezone' => 'Asia/Singapore'],
            ['code' => 'MYPKG', 'name' => 'Port Klang Westports', 'country' => 'Malaysia', 'port_type' => 'hub', 'latitude' => 2.9510, 'longitude' => 101.3090, 'timezone' => 'Asia/Kuala_Lumpur'],
            ['code' => 'IDTPP', 'name' => 'Tanjung Priok (Jakarta)', 'country' => 'Indonesia', 'port_type' => 'destination', 'latitude' => -6.1025, 'longitude' => 106.8806, 'timezone' => 'Asia/Jakarta'],
            ['code' => 'IDSUB', 'name' => 'Tanjung Perak (Surabaya)', 'country' => 'Indonesia', 'port_type' => 'destination', 'latitude' => -7.2008, 'longitude' => 112.7330, 'timezone' => 'Asia/Jakarta'],
        ];

        $ports = [];
        foreach ($portsData as $p) {
            $ports[$p['code']] = Port::updateOrCreate(['code' => $p['code']], $p);
        }

        // 2. MASTER VESSELS
        $vesselsData = [
            ['name' => 'MV ONE Apus', 'imo_number' => 'IMO9806079', 'carrier' => 'ONE (Ocean Network Express)', 'flag' => 'Japan', 'capacity_teu' => 14052],
            ['name' => 'MV Ever Ace', 'imo_number' => 'IMO9893890', 'carrier' => 'Evergreen Line', 'flag' => 'Panama', 'capacity_teu' => 23992],
            ['name' => 'MV Maersk Essen', 'imo_number' => 'IMO9456783', 'carrier' => 'Maersk Line', 'flag' => 'Denmark', 'capacity_teu' => 13092],
            ['name' => 'MV COSCO Shipping Aries', 'imo_number' => 'IMO9783497', 'carrier' => 'COSCO Shipping', 'flag' => 'Hong Kong', 'capacity_teu' => 19273],
            ['name' => 'MV CMA CGM Marco Polo', 'imo_number' => 'IMO9454436', 'carrier' => 'CMA CGM', 'flag' => 'United Kingdom', 'capacity_teu' => 16020],
            ['name' => 'MV SITC Osaka', 'imo_number' => 'IMO9701451', 'carrier' => 'SITC Container Lines', 'flag' => 'Hong Kong', 'capacity_teu' => 1808],
            ['name' => 'MV Meratus Jayakarta', 'imo_number' => 'IMO9398216', 'carrier' => 'Meratus Line', 'flag' => 'Indonesia', 'capacity_teu' => 2556],
            ['name' => 'WAN HAI 352', 'imo_number' => 'IMO9553995', 'carrier' => 'Wan Hai Lines', 'flag' => 'Singapore', 'capacity_teu' => 3055],
        ];

        $vessels = [];
        foreach ($vesselsData as $v) {
            $vessels[$v['name']] = Vessel::updateOrCreate(['imo_number' => $v['imo_number']], $v);
        }

        // 3. MASTER ROUTE TEMPLATES (Untuk Auto-Penentuan Jalur & ETD/ETA)
        $templatesSpec = [
            [
                'code' => 'RT-JP-SG-JKT',
                'name' => 'Japan–Jakarta Express via Singapore',
                'origin' => 'JPYOK',
                'destination' => 'IDTPP',
                'carrier' => 'ONE (Ocean Network Express)',
                'legs' => [
                    ['from' => 'JPYOK', 'to' => 'SGSIN', 'transit_days' => 8, 'port_stay_days' => 2, 'leg_type' => 'main'],
                    ['from' => 'SGSIN', 'to' => 'IDTPP', 'transit_days' => 2, 'port_stay_days' => 0, 'leg_type' => 'feeder'],
                ],
            ],
            [
                'code' => 'RT-NGO-SG-SUB',
                'name' => 'Nagoya–Surabaya via Singapore Hub',
                'origin' => 'JPNGO',
                'destination' => 'IDSUB',
                'carrier' => 'ONE (Ocean Network Express)',
                'legs' => [
                    ['from' => 'JPNGO', 'to' => 'SGSIN', 'transit_days' => 9, 'port_stay_days' => 2, 'leg_type' => 'main'],
                    ['from' => 'SGSIN', 'to' => 'IDSUB', 'transit_days' => 3, 'port_stay_days' => 0, 'leg_type' => 'feeder'],
                ],
            ],
            [
                'code' => 'RT-SHA-SG-JKT',
                'name' => 'Shanghai–Jakarta via Singapore Hub',
                'origin' => 'CNSHA',
                'destination' => 'IDTPP',
                'carrier' => 'Evergreen Line',
                'legs' => [
                    ['from' => 'CNSHA', 'to' => 'SGSIN', 'transit_days' => 6, 'port_stay_days' => 2, 'leg_type' => 'main'],
                    ['from' => 'SGSIN', 'to' => 'IDTPP', 'transit_days' => 2, 'port_stay_days' => 0, 'leg_type' => 'feeder'],
                ],
            ],
            [
                'code' => 'RT-NGB-JKT-DIR',
                'name' => 'Ningbo–Jakarta Direct Service',
                'origin' => 'CNNGB',
                'destination' => 'IDTPP',
                'carrier' => 'CMA CGM',
                'legs' => [
                    ['from' => 'CNNGB', 'to' => 'IDTPP', 'transit_days' => 8, 'port_stay_days' => 0, 'leg_type' => 'main'],
                ],
            ],
            [
                'code' => 'RT-SZX-JKT-DIR',
                'name' => 'Shenzhen Yantian–Jakarta Direct',
                'origin' => 'CNSZX',
                'destination' => 'IDTPP',
                'carrier' => 'COSCO Shipping',
                'legs' => [
                    ['from' => 'CNSZX', 'to' => 'IDTPP', 'transit_days' => 6, 'port_stay_days' => 0, 'leg_type' => 'main'],
                ],
            ],
            [
                'code' => 'RT-PUS-PKG-JKT',
                'name' => 'Busan–Jakarta via Port Klang',
                'origin' => 'KRPUS',
                'destination' => 'IDTPP',
                'carrier' => 'Maersk Line',
                'legs' => [
                    ['from' => 'KRPUS', 'to' => 'MYPKG', 'transit_days' => 8, 'port_stay_days' => 2, 'leg_type' => 'main'],
                    ['from' => 'MYPKG', 'to' => 'IDTPP', 'transit_days' => 3, 'port_stay_days' => 0, 'leg_type' => 'feeder'],
                ],
            ],
            [
                'code' => 'RT-KHH-JKT-DIR',
                'name' => 'Kaohsiung–Jakarta Direct Express',
                'origin' => 'TWKHH',
                'destination' => 'IDTPP',
                'carrier' => 'Evergreen Line',
                'legs' => [
                    ['from' => 'TWKHH', 'to' => 'IDTPP', 'transit_days' => 7, 'port_stay_days' => 0, 'leg_type' => 'main'],
                ],
            ],
            [
                'code' => 'RT-LCH-SG-JKT',
                'name' => 'Laem Chabang–Jakarta via Singapore',
                'origin' => 'THLCH',
                'destination' => 'IDTPP',
                'carrier' => 'SITC Container Lines',
                'legs' => [
                    ['from' => 'THLCH', 'to' => 'SGSIN', 'transit_days' => 3, 'port_stay_days' => 1, 'leg_type' => 'feeder'],
                    ['from' => 'SGSIN', 'to' => 'IDTPP', 'transit_days' => 2, 'port_stay_days' => 0, 'leg_type' => 'feeder'],
                ],
            ],
        ];

        $templates = [];
        foreach ($templatesSpec as $spec) {
            $totalDays = collect($spec['legs'])->sum(fn ($l) => $l['transit_days'] + $l['port_stay_days']);
            $rt = RouteTemplate::updateOrCreate(
                ['code' => $spec['code']],
                [
                    'name' => $spec['name'],
                    'origin_port_id' => $ports[$spec['origin']]->id,
                    'destination_port_id' => $ports[$spec['destination']]->id,
                    'carrier' => $spec['carrier'],
                    'total_transit_days' => $totalDays,
                    'is_default' => true,
                    'is_active' => true,
                ]
            );
            $rt->legs()->delete();
            foreach ($spec['legs'] as $idx => $legSpec) {
                RouteTemplateLeg::create([
                    'route_template_id' => $rt->id,
                    'sequence' => $idx + 1,
                    'from_port_id' => $ports[$legSpec['from']]->id,
                    'to_port_id' => $ports[$legSpec['to']]->id,
                    'transit_days' => $legSpec['transit_days'],
                    'port_stay_days' => $legSpec['port_stay_days'],
                    'leg_type' => $legSpec['leg_type'],
                ]);
            }
            $templates[$spec['code']] = $rt;
        }

        // 4. MASTER PART NUMBERS / MATERIALS
        $partsData = [
            ['part_number' => 'PN-SRV-4500A', 'part_name' => 'AC Servo Motor 4.5kW Brushless', 'category' => 'Automation & Drive', 'supplier_name' => 'Yaskawa Electric Japan', 'origin_country' => 'Japan', 'hs_code' => '8501.52.20', 'unit' => 'UNIT', 'unit_weight_kg' => 14.5],
            ['part_number' => 'PN-BRG-6208Z', 'part_name' => 'Precision Ball Bearing 6208-2Z', 'category' => 'Mechanical', 'supplier_name' => 'NSK Bearings Co.', 'origin_country' => 'Japan', 'hs_code' => '8482.10.00', 'unit' => 'PCS', 'unit_weight_kg' => 0.36],
            ['part_number' => 'PN-HYD-772V', 'part_name' => 'Proportional Hydraulic Solenoid Valve', 'category' => 'Hydraulic', 'supplier_name' => 'Yuken Kogyo Co.', 'origin_country' => 'Japan', 'hs_code' => '8481.20.90', 'unit' => 'PCS', 'unit_weight_kg' => 4.2],
            ['part_number' => 'PN-PLC-FX5U', 'part_name' => 'PLC CPU Main Controller Module 64-I/O', 'category' => 'Electronics', 'supplier_name' => 'Mitsubishi Electric Corp.', 'origin_country' => 'Japan', 'hs_code' => '8537.10.20', 'unit' => 'SET', 'unit_weight_kg' => 1.15],
            ['part_number' => 'PN-STL-SUS304', 'part_name' => 'Cold Rolled Stainless Steel Coil 1.2mm', 'category' => 'Raw Material', 'supplier_name' => 'Baosteel Stainless Co.', 'origin_country' => 'China', 'hs_code' => '7219.33.00', 'unit' => 'ROLL', 'unit_weight_kg' => 1250.0],
            ['part_number' => 'PN-PCB-M880', 'part_name' => 'Industrial Inverter Control PCB Board', 'category' => 'Electronics', 'supplier_name' => 'Shenzhen Apex Circuits', 'origin_country' => 'China', 'hs_code' => '8534.00.10', 'unit' => 'PCS', 'unit_weight_kg' => 0.42],
            ['part_number' => 'PN-SEN-IND18', 'part_name' => 'Inductive Proximity Sensor M18 IP67', 'category' => 'Sensors', 'supplier_name' => 'Autonics Korea', 'origin_country' => 'South Korea', 'hs_code' => '8536.50.95', 'unit' => 'PCS', 'unit_weight_kg' => 0.12],
            ['part_number' => 'PN-GRX-910H', 'part_name' => 'Helical Precision Gear Shaft HRC60', 'category' => 'Powertrain', 'supplier_name' => 'Hyundai Wia Precision', 'origin_country' => 'South Korea', 'hs_code' => '8483.40.30', 'unit' => 'PCS', 'unit_weight_kg' => 8.75],
            ['part_number' => 'PN-PNU-CYL63', 'part_name' => 'Double-Acting Pneumatic Cylinder Ø63', 'category' => 'Pneumatic', 'supplier_name' => 'AirTAC Taiwan', 'origin_country' => 'Taiwan', 'hs_code' => '8412.31.00', 'unit' => 'PCS', 'unit_weight_kg' => 2.6],
            ['part_number' => 'PN-GSK-VIT90', 'part_name' => 'Viton High-Temp Oil Seal & Gasket Kit', 'category' => 'Sealing', 'supplier_name' => 'NOK Precision Thailand', 'origin_country' => 'Thailand', 'hs_code' => '4016.93.90', 'unit' => 'SET', 'unit_weight_kg' => 0.55],
            ['part_number' => 'PN-ALX-6061', 'part_name' => 'Extruded Aluminum Frame Profile 6061-T6', 'category' => 'Raw Material', 'supplier_name' => 'Ningbo Alutech Metals', 'origin_country' => 'China', 'hs_code' => '7604.29.10', 'unit' => 'BDL', 'unit_weight_kg' => 180.0],
            ['part_number' => 'PN-HMI-10TP', 'part_name' => '10.4" Industrial Touchscreen HMI Panel', 'category' => 'Electronics', 'supplier_name' => 'Delta Electronics Taiwan', 'origin_country' => 'Taiwan', 'hs_code' => '8528.59.10', 'unit' => 'UNIT', 'unit_weight_kg' => 2.1],
            ['part_number' => 'PN-PMP-VANE22', 'part_name' => 'Variable Displacement Hydraulic Pump', 'category' => 'Hydraulic', 'supplier_name' => 'Nachi Fujikoshi Japan', 'origin_country' => 'Japan', 'hs_code' => '8413.60.30', 'unit' => 'UNIT', 'unit_weight_kg' => 26.4],
            ['part_number' => 'PN-CBL-SHD4C', 'part_name' => 'Shielded Servo Power Cable 4x2.5mm²', 'category' => 'Electrical', 'supplier_name' => 'LS Cable & System', 'origin_country' => 'South Korea', 'hs_code' => '8544.49.41', 'unit' => 'DRUM', 'unit_weight_kg' => 64.0],
            ['part_number' => 'PN-FAN-EC250', 'part_name' => 'EC Centrifugal Cooling Fan 250mm', 'category' => 'Thermal', 'supplier_name' => 'Thai Cooling Systems', 'origin_country' => 'Thailand', 'hs_code' => '8414.59.49', 'unit' => 'PCS', 'unit_weight_kg' => 3.1],
        ];

        $parts = [];
        foreach ($partsData as $pt) {
            $parts[$pt['part_number']] = Part::updateOrCreate(['part_number' => $pt['part_number']], $pt);
        }

        // Prevent duplicate seeding if already populated
        if (Shipment::count() > 0) {
            return;
        }

        $now = now();

        // ------------------------------------------------------------------
        // SHIPMENT 1: IN TRANSIT — ON TIME (JPYOK -> SGSIN -> IDTPP)
        // ------------------------------------------------------------------
        $s1 = Shipment::create([
            'shipment_code' => 'SHP-2026-0001',
            'vessel_id' => $vessels['MV ONE Apus']->id,
            'vessel_name' => 'MV ONE Apus',
            'voyage_number' => 'V.2612S',
            'carrier' => 'ONE (Ocean Network Express)',
            'container_type' => '40HC',
            'container_count' => 2,
            'booking_number' => 'ONEYTYO64821900',
            'container_number' => 'ONEU5421980, ONEZ8841203',
            'bl_number' => 'BL-ONE-2612001',
            'origin_port_id' => $ports['JPYOK']->id,
            'destination_port_id' => $ports['IDTPP']->id,
            'route_template_id' => $templates['RT-JP-SG-JKT']->id,
            'route_summary' => 'JPYOK → SGSIN → IDTPP',
            'cutoff_doc_at' => $now->copy()->subDays(11)->setTime(17, 0),
            'cutoff_cy_at' => $now->copy()->subDays(10)->setTime(16, 0),
            'free_storage_start' => $now->copy()->addDays(4)->toDateString(),
            'free_storage_end' => $now->copy()->addDays(10)->toDateString(),
            'warehouse_name' => 'Cikarang Bonded Warehouse (KIIC)',
            'etd_origin' => $now->copy()->subDays(8)->setTime(18, 0),
            'atd_origin' => $now->copy()->subDays(8)->setTime(18, 30),
            'eta_destination' => $now->copy()->addDays(3)->setTime(14, 0),
            'status' => Shipment::STATUS_IN_TRANSIT,
            'auto_status_enabled' => true,
            'booking_confirmed_at' => $now->copy()->subDays(14),
            'part_confirmed_at' => $now->copy()->subDays(11),
            'notes' => 'Priority production line A servo & PLC material.',
            'created_by_name' => 'Rina Kartika (Exim)',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s1->id, 'sequence' => 1, 'from_port_id' => $ports['JPYOK']->id, 'to_port_id' => $ports['SGSIN']->id,
            'leg_type' => 'main', 'vessel_name' => 'MV ONE Apus', 'voyage_number' => 'V.2612S',
            'etd' => $now->copy()->subDays(8)->setTime(18, 0), 'atd' => $now->copy()->subDays(8)->setTime(18, 30),
            'eta' => $now->copy()->subDays(1)->setTime(10, 0), 'ata' => $now->copy()->subDays(1)->setTime(9, 45),
            'status' => ShipmentLeg::STATUS_ARRIVED, 'remarks' => 'Discharged at PSA Singapore tepat waktu.',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s1->id, 'sequence' => 2, 'from_port_id' => $ports['SGSIN']->id, 'to_port_id' => $ports['IDTPP']->id,
            'leg_type' => 'feeder', 'vessel_name' => 'MV Meratus Jayakarta', 'voyage_number' => 'F.089S',
            'etd' => $now->copy()->addHours(-8), 'atd' => $now->copy()->addHours(-7),
            'eta' => $now->copy()->addDays(3)->setTime(14, 0),
            'status' => ShipmentLeg::STATUS_IN_TRANSIT, 'remarks' => 'Feeder sedang berlayar menuju JICT Tanjung Priok.',
        ]);
        ShipmentPart::create(['shipment_id' => $s1->id, 'part_id' => $parts['PN-SRV-4500A']->id, 'po_number' => 'PO-IMP-2026-4401', 'invoice_number' => 'INV-YSK-9012', 'quantity' => 120, 'unit' => 'UNIT', 'package_count' => 24, 'package_type' => 'Pallet', 'gross_weight_kg' => 1820, 'cbm' => 16.4, 'confirmation_status' => 'loaded']);
        ShipmentPart::create(['shipment_id' => $s1->id, 'part_id' => $parts['PN-PLC-FX5U']->id, 'po_number' => 'PO-IMP-2026-4401', 'invoice_number' => 'INV-MEL-4420', 'quantity' => 250, 'unit' => 'SET', 'package_count' => 15, 'package_type' => 'Carton', 'gross_weight_kg' => 320, 'cbm' => 4.2, 'confirmation_status' => 'loaded']);
        ShipmentPart::create(['shipment_id' => $s1->id, 'part_id' => $parts['PN-BRG-6208Z']->id, 'po_number' => 'PO-IMP-2026-4405', 'invoice_number' => 'INV-NSK-1182', 'quantity' => 4000, 'unit' => 'PCS', 'package_count' => 40, 'package_type' => 'Carton', 'gross_weight_kg' => 1510, 'cbm' => 6.8, 'confirmation_status' => 'loaded']);
        $logger->log($s1, 'draft_created', 'Draft Booking Shipment Dibuat', 'Draft awal 2x40HC dari Yokohama ke Tanjung Priok.', null, 'draft', 'Yokohama Port', 'manual', 'Rina Kartika (Exim)', [], $now->copy()->subDays(16));
        $logger->log($s1, 'booking_confirmed', 'Konfirmasi Booking & Rute Otomatis', 'Booking No ONEYTYO64821900 dikonfirmasi dengan rute JPYOK → SGSIN → IDTPP.', 'draft', 'booking_confirmed', 'Yokohama Port', 'manual', 'Rina Kartika (Exim)', [], $now->copy()->subDays(14));
        $logger->log($s1, 'part_list_confirmed', 'Part List Dikonfirmasi (3 Part Number)', 'Total 3 item part number telah dikonfirmasi dan siap stuffing.', 'booking_confirmed', 'part_confirmed', 'Yokohama Port', 'manual', 'Budi Santoso (PPIC)', [], $now->copy()->subDays(11));
        $logger->log($s1, 'status_changed', 'Vessel Departed (ATD Recorded)', 'MV ONE Apus berangkat dari Yokohama Port (ATD tepat waktu).', 'part_confirmed', 'departed', 'Yokohama Port', 'auto_engine', 'System Auto-Tracker', [], $now->copy()->subDays(8));
        $logger->log($s1, 'status_changed', 'Connecting Feeder In Transit', 'Transshipment selesai di Singapore PSA Hub, kontainer lanjut ke Tanjung Priok.', 'transshipment', 'in_transit', 'Singapore PSA Hub', 'auto_engine', 'System Auto-Tracker', [], $now->copy()->subHours(7));

        // ------------------------------------------------------------------
        // SHIPMENT 2: IN TRANSIT — DELAYED +3 DAYS (CNSHA -> SGSIN -> IDTPP)
        // ------------------------------------------------------------------
        $s2 = Shipment::create([
            'shipment_code' => 'SHP-2026-0002',
            'vessel_id' => $vessels['MV Ever Ace']->id,
            'vessel_name' => 'MV Ever Ace',
            'voyage_number' => 'V.1422W',
            'carrier' => 'Evergreen Line',
            'container_type' => '40HC',
            'container_count' => 3,
            'booking_number' => 'EGLV14260098412',
            'container_number' => 'EGHU9341201, EGHU9341202, EGHU9341203',
            'bl_number' => 'BL-EGV-2612098',
            'origin_port_id' => $ports['CNSHA']->id,
            'destination_port_id' => $ports['IDTPP']->id,
            'route_template_id' => $templates['RT-SHA-SG-JKT']->id,
            'route_summary' => 'CNSHA → SGSIN → IDTPP',
            'cutoff_doc_at' => $now->copy()->subDays(10)->setTime(17, 0),
            'cutoff_cy_at' => $now->copy()->subDays(9)->setTime(16, 0),
            'free_storage_start' => $now->copy()->addDays(4)->toDateString(),
            'free_storage_end' => $now->copy()->addDays(11)->toDateString(),
            'warehouse_name' => 'MM2100 Raw Material Warehouse',
            'etd_origin' => $now->copy()->subDays(8)->setTime(14, 0),
            'atd_origin' => $now->copy()->subDays(6)->setTime(22, 0), // 2 days late departure
            'eta_destination' => $now->copy()->addDays(1)->setTime(12, 0),
            'revised_eta_destination' => $now->copy()->addDays(4)->setTime(18, 0), // +3 days delay!
            'status' => Shipment::STATUS_IN_TRANSIT,
            'auto_status_enabled' => true,
            'delay_reason' => 'Port congestion di Shanghai Yangshan & antrean sandar Singapore PSA Hub.',
            'booking_confirmed_at' => $now->copy()->subDays(13),
            'part_confirmed_at' => $now->copy()->subDays(10),
            'notes' => 'Bahan baku SUS304 Coil untuk jadwal produksi minggu depan — monitor ketat!',
            'created_by_name' => 'Rina Kartika (Exim)',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s2->id, 'sequence' => 1, 'from_port_id' => $ports['CNSHA']->id, 'to_port_id' => $ports['SGSIN']->id,
            'leg_type' => 'main', 'vessel_name' => 'MV Ever Ace', 'voyage_number' => 'V.1422W',
            'etd' => $now->copy()->subDays(8)->setTime(14, 0), 'atd' => $now->copy()->subDays(6)->setTime(22, 0),
            'eta' => $now->copy()->subDays(2)->setTime(14, 0), 'ata' => $now->copy()->subHours(18),
            'status' => ShipmentLeg::STATUS_ARRIVED, 'remarks' => 'Delayed +2 hari karena kongesti dermaga.',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s2->id, 'sequence' => 2, 'from_port_id' => $ports['SGSIN']->id, 'to_port_id' => $ports['IDTPP']->id,
            'leg_type' => 'feeder', 'vessel_name' => 'MV Ever Ace', 'voyage_number' => 'V.1422W',
            'etd' => $now->copy()->addDays(1)->setTime(8, 0),
            'eta' => $now->copy()->addDays(4)->setTime(18, 0),
            'status' => ShipmentLeg::STATUS_DELAYED, 'remarks' => 'Revised ETA mundur +3 hari dari rencana awal.',
        ]);
        ShipmentPart::create(['shipment_id' => $s2->id, 'part_id' => $parts['PN-STL-SUS304']->id, 'po_number' => 'PO-IMP-2026-4418', 'invoice_number' => 'INV-BAO-7741', 'quantity' => 36, 'unit' => 'ROLL', 'package_count' => 36, 'package_type' => 'Steel Coil', 'gross_weight_kg' => 45000, 'cbm' => 42.0, 'confirmation_status' => 'loaded']);
        ShipmentPart::create(['shipment_id' => $s2->id, 'part_id' => $parts['PN-PCB-M880']->id, 'po_number' => 'PO-IMP-2026-4419', 'invoice_number' => 'INV-APX-3109', 'quantity' => 1500, 'unit' => 'PCS', 'package_count' => 30, 'package_type' => 'Carton', 'gross_weight_kg' => 680, 'cbm' => 5.5, 'confirmation_status' => 'loaded']);
        $logger->log($s2, 'draft_created', 'Draft Booking Dibuat', 'Booking 1x20GP + 2x40HC raw material coil dari Shanghai.', null, 'draft', 'Shanghai Yangshan', 'manual', 'Rina Kartika (Exim)', [], $now->copy()->subDays(15));
        $logger->log($s2, 'booking_confirmed', 'Konfirmasi Booking Kontainer', 'Booking EGLV14260098412 dan 3 kontainer (1x20GP + 2x40HC) terkonfirmasi.', 'draft', 'booking_confirmed', 'Shanghai Yangshan', 'manual', 'Rina Kartika (Exim)', [], $now->copy()->subDays(13));
        $logger->log($s2, 'part_list_confirmed', 'Konfirmasi Part List', 'Part list 36 roll SUS304 + 1500 PCB dikonfirmasi.', 'booking_confirmed', 'part_confirmed', 'Shanghai Yangshan', 'manual', 'Budi Santoso (PPIC)', [], $now->copy()->subDays(10));
        $logger->log($s2, 'schedule_updated', 'Revisi ETA karena Port Congestion', 'Carrier menerbitkan notice revisi ETA Tanjung Priok mundur +3 hari.', 'in_transit', 'in_transit', 'Singapore PSA Hub', 'manual', 'Rina Kartika (Exim)', [], $now->copy()->subHours(16));

        // ------------------------------------------------------------------
        // SHIPMENT 3: AT TRANSSHIPMENT PORT (KRPUS -> MYPKG -> IDTPP)
        // ------------------------------------------------------------------
        $s3 = Shipment::create([
            'shipment_code' => 'SHP-2026-0003',
            'vessel_id' => $vessels['MV Maersk Essen']->id,
            'vessel_name' => 'MV Maersk Essen',
            'voyage_number' => 'V.648S',
            'carrier' => 'Maersk Line',
            'container_type' => '40GP',
            'container_count' => 1,
            'booking_number' => 'MAEU269918273',
            'container_number' => 'MSKU7719042',
            'bl_number' => 'BL-MAEU-269918',
            'origin_port_id' => $ports['KRPUS']->id,
            'destination_port_id' => $ports['IDTPP']->id,
            'route_template_id' => $templates['RT-PUS-PKG-JKT']->id,
            'route_summary' => 'KRPUS → MYPKG → IDTPP',
            'cutoff_doc_at' => $now->copy()->subDays(12)->setTime(17, 0),
            'cutoff_cy_at' => $now->copy()->subDays(11)->setTime(16, 0),
            'free_storage_start' => $now->copy()->addDays(5)->toDateString(),
            'free_storage_end' => $now->copy()->addDays(12)->toDateString(),
            'warehouse_name' => 'Cikarang Bonded Warehouse (KIIC)',
            'etd_origin' => $now->copy()->subDays(9)->setTime(12, 0),
            'atd_origin' => $now->copy()->subDays(9)->setTime(13, 15),
            'eta_destination' => $now->copy()->addDays(4)->setTime(10, 0),
            'status' => Shipment::STATUS_TRANSSHIPMENT,
            'auto_status_enabled' => true,
            'booking_confirmed_at' => $now->copy()->subDays(14),
            'part_confirmed_at' => $now->copy()->subDays(12),
            'notes' => 'Menunggu connecting feeder di Port Klang Westports.',
            'created_by_name' => 'Dewi Lestari (Exim)',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s3->id, 'sequence' => 1, 'from_port_id' => $ports['KRPUS']->id, 'to_port_id' => $ports['MYPKG']->id,
            'leg_type' => 'main', 'vessel_name' => 'MV Maersk Essen', 'voyage_number' => 'V.648S',
            'etd' => $now->copy()->subDays(9)->setTime(12, 0), 'atd' => $now->copy()->subDays(9)->setTime(13, 15),
            'eta' => $now->copy()->subHours(10), 'ata' => $now->copy()->subHours(9),
            'status' => ShipmentLeg::STATUS_ARRIVED, 'remarks' => 'Tiba di Port Klang untuk transshipment.',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s3->id, 'sequence' => 2, 'from_port_id' => $ports['MYPKG']->id, 'to_port_id' => $ports['IDTPP']->id,
            'leg_type' => 'feeder', 'vessel_name' => 'MV Maersk Bintulu', 'voyage_number' => 'F.210S',
            'etd' => $now->copy()->addDays(1)->setTime(10, 0),
            'eta' => $now->copy()->addDays(4)->setTime(10, 0),
            'status' => ShipmentLeg::STATUS_SCHEDULED, 'remarks' => 'Dijadwalkan muat ke feeder besok pagi.',
        ]);
        ShipmentPart::create(['shipment_id' => $s3->id, 'part_id' => $parts['PN-GRX-910H']->id, 'po_number' => 'PO-IMP-2026-4422', 'invoice_number' => 'INV-HYW-882', 'quantity' => 320, 'unit' => 'PCS', 'package_count' => 16, 'package_type' => 'Wooden Crate', 'gross_weight_kg' => 2950, 'cbm' => 12.1, 'confirmation_status' => 'loaded']);
        ShipmentPart::create(['shipment_id' => $s3->id, 'part_id' => $parts['PN-SEN-IND18']->id, 'po_number' => 'PO-IMP-2026-4423', 'invoice_number' => 'INV-AUT-1102', 'quantity' => 2500, 'unit' => 'PCS', 'package_count' => 10, 'package_type' => 'Carton', 'gross_weight_kg' => 315, 'cbm' => 2.4, 'confirmation_status' => 'loaded']);
        ShipmentPart::create(['shipment_id' => $s3->id, 'part_id' => $parts['PN-CBL-SHD4C']->id, 'po_number' => 'PO-IMP-2026-4425', 'invoice_number' => 'INV-LSC-509', 'quantity' => 25, 'unit' => 'DRUM', 'package_count' => 25, 'package_type' => 'Cable Drum', 'gross_weight_kg' => 1650, 'cbm' => 11.0, 'confirmation_status' => 'loaded']);
        $logger->log($s3, 'status_changed', 'Tiba di Port Transshipment (Port Klang)', 'Kontainer diturunkan di Port Klang Westports menunggu feeder ke Jakarta.', 'in_transit', 'transshipment', 'Port Klang Westports', 'auto_engine', 'System Auto-Tracker', [], $now->copy()->subHours(9));

        // ------------------------------------------------------------------
        // SHIPMENT 4: ARRIVED POD — FREE STORAGE WARNING (Sisa 1 Hari!)
        // ------------------------------------------------------------------
        $s4 = Shipment::create([
            'shipment_code' => 'SHP-2026-0004',
            'vessel_id' => $vessels['MV COSCO Shipping Aries']->id,
            'vessel_name' => 'MV COSCO Shipping Aries',
            'voyage_number' => 'V.074S',
            'carrier' => 'COSCO Shipping',
            'container_type' => '20GP',
            'container_count' => 2,
            'booking_number' => 'COSU6391204880',
            'container_number' => 'CSNU4102931, CSNU4102932',
            'bl_number' => 'BL-COSU-639120',
            'origin_port_id' => $ports['CNSZX']->id,
            'destination_port_id' => $ports['IDTPP']->id,
            'route_template_id' => $templates['RT-SZX-JKT-DIR']->id,
            'route_summary' => 'CNSZX → IDTPP',
            'cutoff_doc_at' => $now->copy()->subDays(14)->setTime(17, 0),
            'cutoff_cy_at' => $now->copy()->subDays(13)->setTime(16, 0),
            'free_storage_start' => $now->copy()->subDays(5)->toDateString(),
            'free_storage_end' => $now->copy()->addDays(1)->toDateString(), // H-1 Warning!
            'warehouse_name' => 'TPS JICT Tanjung Priok',
            'etd_origin' => $now->copy()->subDays(11)->setTime(20, 0),
            'atd_origin' => $now->copy()->subDays(11)->setTime(20, 15),
            'eta_destination' => $now->copy()->subDays(5)->setTime(15, 0),
            'ata_destination' => $now->copy()->subDays(5)->setTime(14, 20),
            'status' => Shipment::STATUS_ARRIVED_POD,
            'auto_status_enabled' => true,
            'booking_confirmed_at' => $now->copy()->subDays(17),
            'part_confirmed_at' => $now->copy()->subDays(14),
            'notes' => 'Menunggu rilis SPPB Bea Cukai, free storage berakhir besok!',
            'created_by_name' => 'Dewi Lestari (Exim)',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s4->id, 'sequence' => 1, 'from_port_id' => $ports['CNSZX']->id, 'to_port_id' => $ports['IDTPP']->id,
            'leg_type' => 'main', 'vessel_name' => 'MV COSCO Shipping Aries', 'voyage_number' => 'V.074S',
            'etd' => $now->copy()->subDays(11)->setTime(20, 0), 'atd' => $now->copy()->subDays(11)->setTime(20, 15),
            'eta' => $now->copy()->subDays(5)->setTime(15, 0), 'ata' => $now->copy()->subDays(5)->setTime(14, 20),
            'status' => ShipmentLeg::STATUS_ARRIVED, 'remarks' => 'Direct service tiba lebih cepat 40 menit.',
        ]);
        ShipmentPart::create(['shipment_id' => $s4->id, 'part_id' => $parts['PN-PCB-M880']->id, 'po_number' => 'PO-IMP-2026-4390', 'invoice_number' => 'INV-APX-2998', 'quantity' => 3000, 'unit' => 'PCS', 'package_count' => 60, 'package_type' => 'Carton', 'gross_weight_kg' => 1320, 'cbm' => 11.2, 'confirmation_status' => 'loaded']);
        ShipmentPart::create(['shipment_id' => $s4->id, 'part_id' => $parts['PN-ALX-6061']->id, 'po_number' => 'PO-IMP-2026-4392', 'invoice_number' => 'INV-ALU-512', 'quantity' => 45, 'unit' => 'BDL', 'package_count' => 45, 'package_type' => 'Bundle', 'gross_weight_kg' => 8100, 'cbm' => 18.5, 'confirmation_status' => 'loaded']);
        $logger->log($s4, 'status_changed', 'Tiba di Tanjung Priok (ATA Recorded)', 'Kapal sandar dan bongkar kontainer di JICT Tanjung Priok.', 'in_transit', 'arrived_pod', 'Tanjung Priok (Jakarta)', 'auto_engine', 'System Auto-Tracker', [], $now->copy()->subDays(5));

        // ------------------------------------------------------------------
        // SHIPMENT 5: CUSTOMS CLEARANCE — FREE STORAGE EXPIRED (+2 HARI!)
        // ------------------------------------------------------------------
        $s5 = Shipment::create([
            'shipment_code' => 'SHP-2026-0005',
            'vessel_id' => $vessels['MV SITC Osaka']->id,
            'vessel_name' => 'MV SITC Osaka',
            'voyage_number' => 'V.2649S',
            'carrier' => 'SITC Container Lines',
            'container_type' => '20GP',
            'container_count' => 1,
            'booking_number' => 'SITC2611900241',
            'container_number' => 'SITU2981140',
            'bl_number' => 'BL-SITC-261190',
            'origin_port_id' => $ports['THLCH']->id,
            'destination_port_id' => $ports['IDTPP']->id,
            'route_template_id' => $templates['RT-LCH-SG-JKT']->id,
            'route_summary' => 'THLCH → SGSIN → IDTPP',
            'cutoff_doc_at' => $now->copy()->subDays(18)->setTime(17, 0),
            'cutoff_cy_at' => $now->copy()->subDays(17)->setTime(16, 0),
            'free_storage_start' => $now->copy()->subDays(8)->toDateString(),
            'free_storage_end' => $now->copy()->subDays(2)->toDateString(), // EXPIRED 2 days ago!
            'warehouse_name' => 'TPS Koja Tanjung Priok',
            'etd_origin' => $now->copy()->subDays(15)->setTime(16, 0),
            'atd_origin' => $now->copy()->subDays(15)->setTime(16, 30),
            'eta_destination' => $now->copy()->subDays(9)->setTime(12, 0),
            'ata_destination' => $now->copy()->subDays(9)->setTime(11, 50),
            'status' => Shipment::STATUS_CUSTOMS_CLEARANCE,
            'auto_status_enabled' => true,
            'delay_reason' => 'Jalur Merah Bea Cukai (Pemeriksaan Fisik) menyebabkan free storage terlewati.',
            'booking_confirmed_at' => $now->copy()->subDays(20),
            'part_confirmed_at' => $now->copy()->subDays(18),
            'notes' => 'Prioritas koordinasi PPJK untuk release hari ini.',
            'created_by_name' => 'Rina Kartika (Exim)',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s5->id, 'sequence' => 1, 'from_port_id' => $ports['THLCH']->id, 'to_port_id' => $ports['SGSIN']->id,
            'leg_type' => 'feeder', 'vessel_name' => 'MV SITC Osaka', 'voyage_number' => 'V.2649S',
            'etd' => $now->copy()->subDays(15)->setTime(16, 0), 'atd' => $now->copy()->subDays(15)->setTime(16, 30),
            'eta' => $now->copy()->subDays(12)->setTime(16, 0), 'ata' => $now->copy()->subDays(12)->setTime(15, 0),
            'status' => ShipmentLeg::STATUS_ARRIVED,
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s5->id, 'sequence' => 2, 'from_port_id' => $ports['SGSIN']->id, 'to_port_id' => $ports['IDTPP']->id,
            'leg_type' => 'feeder', 'vessel_name' => 'MV SITC Osaka', 'voyage_number' => 'V.2649S',
            'etd' => $now->copy()->subDays(11)->setTime(12, 0), 'atd' => $now->copy()->subDays(11)->setTime(12, 0),
            'eta' => $now->copy()->subDays(9)->setTime(12, 0), 'ata' => $now->copy()->subDays(9)->setTime(11, 50),
            'status' => ShipmentLeg::STATUS_ARRIVED,
        ]);
        ShipmentPart::create(['shipment_id' => $s5->id, 'part_id' => $parts['PN-GSK-VIT90']->id, 'po_number' => 'PO-IMP-2026-4355', 'invoice_number' => 'INV-NOK-3310', 'quantity' => 1800, 'unit' => 'SET', 'package_count' => 36, 'package_type' => 'Carton', 'gross_weight_kg' => 1050, 'cbm' => 7.2, 'confirmation_status' => 'loaded']);
        ShipmentPart::create(['shipment_id' => $s5->id, 'part_id' => $parts['PN-FAN-EC250']->id, 'po_number' => 'PO-IMP-2026-4356', 'invoice_number' => 'INV-TCS-902', 'quantity' => 400, 'unit' => 'PCS', 'package_count' => 20, 'package_type' => 'Pallet', 'gross_weight_kg' => 1320, 'cbm' => 9.8, 'confirmation_status' => 'loaded']);
        $logger->log($s5, 'status_changed', 'Masuk Proses Customs Clearance (Jalur Merah)', 'PIB submit & penunjukan jalur merah oleh Bea Cukai Tanjung Priok.', 'arrived_pod', 'customs_clearance', 'Tanjung Priok (Jakarta)', 'manual', 'Agus Wijaya (PPJK)', [], $now->copy()->subDays(4));

        // ------------------------------------------------------------------
        // SHIPMENT 6: PART LIST CONFIRMED — READY FOR ETD BESOK (CNNGB -> IDTPP)
        // ------------------------------------------------------------------
        $s6 = Shipment::create([
            'shipment_code' => 'SHP-2026-0006',
            'vessel_id' => $vessels['MV CMA CGM Marco Polo']->id,
            'vessel_name' => 'MV CMA CGM Marco Polo',
            'voyage_number' => 'V.088S',
            'carrier' => 'CMA CGM',
            'container_type' => '40HC',
            'container_count' => 1,
            'booking_number' => 'CMACGM88210491',
            'container_number' => 'CMAU6610294',
            'bl_number' => 'BL-CMA-882104',
            'origin_port_id' => $ports['CNNGB']->id,
            'destination_port_id' => $ports['IDTPP']->id,
            'route_template_id' => $templates['RT-NGB-JKT-DIR']->id,
            'route_summary' => 'CNNGB → IDTPP',
            'cutoff_doc_at' => $now->copy()->subDays(1)->setTime(17, 0),
            'cutoff_cy_at' => $now->copy()->subHours(4),
            'free_storage_start' => $now->copy()->addDays(10)->toDateString(),
            'free_storage_end' => $now->copy()->addDays(16)->toDateString(),
            'warehouse_name' => 'Cikarang Bonded Warehouse (KIIC)',
            'etd_origin' => $now->copy()->addDays(1)->setTime(22, 0),
            'eta_destination' => $now->copy()->addDays(9)->setTime(22, 0),
            'status' => Shipment::STATUS_PART_CONFIRMED,
            'auto_status_enabled' => true,
            'booking_confirmed_at' => $now->copy()->subDays(4),
            'part_confirmed_at' => $now->copy()->subDays(2),
            'notes' => 'Stuffing selesai, kontainer sudah gate-in CY Ningbo.',
            'created_by_name' => 'Rina Kartika (Exim)',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s6->id, 'sequence' => 1, 'from_port_id' => $ports['CNNGB']->id, 'to_port_id' => $ports['IDTPP']->id,
            'leg_type' => 'main', 'vessel_name' => 'MV CMA CGM Marco Polo', 'voyage_number' => 'V.088S',
            'etd' => $now->copy()->addDays(1)->setTime(22, 0),
            'eta' => $now->copy()->addDays(9)->setTime(22, 0),
            'status' => ShipmentLeg::STATUS_SCHEDULED,
        ]);
        ShipmentPart::create(['shipment_id' => $s6->id, 'part_id' => $parts['PN-ALX-6061']->id, 'po_number' => 'PO-IMP-2026-4450', 'invoice_number' => 'INV-ALU-611', 'quantity' => 80, 'unit' => 'BDL', 'package_count' => 80, 'package_type' => 'Bundle', 'gross_weight_kg' => 14400, 'cbm' => 33.0, 'confirmation_status' => 'confirmed']);
        $logger->log($s6, 'part_list_confirmed', 'Part List Dikonfirmasi', '80 Bundle Aluminum Profile siap muat kapal.', 'booking_confirmed', 'part_confirmed', 'Ningbo Zhoushan', 'manual', 'Budi Santoso (PPIC)', [], $now->copy()->subDays(2));

        // ------------------------------------------------------------------
        // SHIPMENT 7: BOOKING CONFIRMED — CUT-OFF WARNING (Part Belum Konfirmasi!)
        // ------------------------------------------------------------------
        $s7 = Shipment::create([
            'shipment_code' => 'SHP-2026-0007',
            'vessel_id' => $vessels['MV Ever Ace']->id,
            'vessel_name' => 'MV Ever Ace',
            'voyage_number' => 'V.1425S',
            'carrier' => 'Evergreen Line',
            'container_type' => '40GP',
            'container_count' => 1,
            'booking_number' => 'EGLV2209184421',
            'container_number' => 'EGHU7740199',
            'origin_port_id' => $ports['TWKHH']->id,
            'destination_port_id' => $ports['IDTPP']->id,
            'route_template_id' => $templates['RT-KHH-JKT-DIR']->id,
            'route_summary' => 'TWKHH → IDTPP',
            'cutoff_doc_at' => $now->copy()->addHours(14),
            'cutoff_cy_at' => $now->copy()->addHours(26), // Cut-off warning < 48h!
            'free_storage_start' => $now->copy()->addDays(11)->toDateString(),
            'free_storage_end' => $now->copy()->addDays(17)->toDateString(),
            'warehouse_name' => 'Cikarang Bonded Warehouse (KIIC)',
            'etd_origin' => $now->copy()->addDays(3)->setTime(16, 0),
            'eta_destination' => $now->copy()->addDays(10)->setTime(16, 0),
            'status' => Shipment::STATUS_BOOKING_CONFIRMED,
            'auto_status_enabled' => true,
            'booking_confirmed_at' => $now->copy()->subDays(2),
            'notes' => 'Menunggu finalisasi packing list & konfirmasi part dari PPIC sebelum CY cut-off.',
            'created_by_name' => 'Dewi Lestari (Exim)',
        ]);
        ShipmentLeg::create([
            'shipment_id' => $s7->id, 'sequence' => 1, 'from_port_id' => $ports['TWKHH']->id, 'to_port_id' => $ports['IDTPP']->id,
            'leg_type' => 'main', 'vessel_name' => 'MV Ever Ace', 'voyage_number' => 'V.1425S',
            'etd' => $now->copy()->addDays(3)->setTime(16, 0),
            'eta' => $now->copy()->addDays(10)->setTime(16, 0),
            'status' => ShipmentLeg::STATUS_SCHEDULED,
        ]);
        ShipmentPart::create(['shipment_id' => $s7->id, 'part_id' => $parts['PN-PNU-CYL63']->id, 'po_number' => 'PO-IMP-2026-4470', 'quantity' => 600, 'unit' => 'PCS', 'package_count' => 30, 'package_type' => 'Carton', 'gross_weight_kg' => 1620, 'cbm' => 9.6, 'confirmation_status' => 'draft']);
        ShipmentPart::create(['shipment_id' => $s7->id, 'part_id' => $parts['PN-HMI-10TP']->id, 'po_number' => 'PO-IMP-2026-4471', 'quantity' => 180, 'unit' => 'UNIT', 'package_count' => 18, 'package_type' => 'Carton', 'gross_weight_kg' => 410, 'cbm' => 3.9, 'confirmation_status' => 'draft']);
        $logger->log($s7, 'booking_confirmed', 'Konfirmasi Booking Kontainer', 'Booking EGLV2209184421 siap, menunggu konfirmasi final part list.', 'draft', 'booking_confirmed', 'Kaohsiung Port', 'manual', 'Dewi Lestari (Exim)', [], $now->copy()->subDays(2));

        // ------------------------------------------------------------------
        // SHIPMENT 8: DRAFT BOOKING (Tahap 1 — Siap di-Konfirmasi Booking!)
        // ------------------------------------------------------------------
        $s8 = Shipment::create([
            'shipment_code' => 'SHP-2026-0008',
            'vessel_id' => $vessels['MV ONE Apus']->id,
            'vessel_name' => 'MV ONE Apus',
            'voyage_number' => 'V.2615S',
            'carrier' => 'ONE (Ocean Network Express)',
            'container_type' => '20GP',
            'container_count' => 3,
            'origin_port_id' => $ports['JPNGO']->id,
            'destination_port_id' => $ports['IDSUB']->id,
            'route_summary' => 'JPNGO → IDSUB (Draft)',
            'etd_origin' => $now->copy()->addDays(7)->setTime(18, 0),
            'status' => Shipment::STATUS_DRAFT,
            'auto_status_enabled' => true,
            'notes' => 'Rencana import pompa hidrolik & valve untuk Plant Surabaya (1x20GP + 2x40HC). Menunggu nomor booking dari forwarder.',
            'created_by_name' => 'Rina Kartika (Exim)',
        ]);
        $logger->log($s8, 'draft_created', 'Draft Booking Shipment Dibuat', 'Rencana booking 1x20GP + 2x40HC Nagoya ke Surabaya dibuat, menunggu konfirmasi forwarder.', null, 'draft', 'Nagoya Port', 'manual', 'Rina Kartika (Exim)', [], $now->copy()->subHours(5));

        // ------------------------------------------------------------------
        // SHIPMENT 9: COMPLETED (Riwayat Lengkap Selesai)
        // ------------------------------------------------------------------
        $s9 = Shipment::create([
            'shipment_code' => 'SHP-2026-0009',
            'vessel_id' => $vessels['MV ONE Apus']->id,
            'vessel_name' => 'MV ONE Apus',
            'voyage_number' => 'V.2608S',
            'carrier' => 'ONE (Ocean Network Express)',
            'container_type' => '40GP',
            'container_count' => 1,
            'booking_number' => 'ONEYTYO64011220',
            'container_number' => 'ONEU4108876',
            'bl_number' => 'BL-ONE-2608011',
            'origin_port_id' => $ports['JPYOK']->id,
            'destination_port_id' => $ports['IDTPP']->id,
            'route_template_id' => $templates['RT-JP-SG-JKT']->id,
            'route_summary' => 'JPYOK → SGSIN → IDTPP',
            'cutoff_doc_at' => $now->copy()->subDays(28)->setTime(17, 0),
            'cutoff_cy_at' => $now->copy()->subDays(27)->setTime(16, 0),
            'free_storage_start' => $now->copy()->subDays(12)->toDateString(),
            'free_storage_end' => $now->copy()->subDays(6)->toDateString(),
            'warehouse_name' => 'Cikarang Bonded Warehouse (KIIC)',
            'etd_origin' => $now->copy()->subDays(25)->setTime(18, 0),
            'atd_origin' => $now->copy()->subDays(25)->setTime(18, 10),
            'eta_destination' => $now->copy()->subDays(13)->setTime(18, 0),
            'ata_destination' => $now->copy()->subDays(13)->setTime(16, 30),
            'status' => Shipment::STATUS_COMPLETED,
            'auto_status_enabled' => true,
            'booking_confirmed_at' => $now->copy()->subDays(30),
            'part_confirmed_at' => $now->copy()->subDays(28),
            'completed_at' => $now->copy()->subDays(8),
            'notes' => 'Diterima lengkap di gudang Cikarang 2 hari sebelum batas free storage.',
            'created_by_name' => 'Rina Kartika (Exim)',
        ]);
        ShipmentPart::create(['shipment_id' => $s9->id, 'part_id' => $parts['PN-PMP-VANE22']->id, 'po_number' => 'PO-IMP-2026-4210', 'invoice_number' => 'INV-NCH-2091', 'quantity' => 85, 'unit' => 'UNIT', 'package_count' => 17, 'package_type' => 'Wooden Crate', 'gross_weight_kg' => 2350, 'cbm' => 14.5, 'confirmation_status' => 'received']);
        ShipmentPart::create(['shipment_id' => $s9->id, 'part_id' => $parts['PN-HYD-772V']->id, 'po_number' => 'PO-IMP-2026-4211', 'invoice_number' => 'INV-YUK-881', 'quantity' => 220, 'unit' => 'PCS', 'package_count' => 11, 'package_type' => 'Carton', 'gross_weight_kg' => 980, 'cbm' => 5.1, 'confirmation_status' => 'received']);
        $logger->log($s9, 'status_changed', 'Material Diterima di Warehouse (Completed)', 'Seluruh part number telah diverifikasi & masuk stok gudang Cikarang.', 'warehouse_delivery', 'completed', 'Cikarang Bonded Warehouse (KIIC)', 'manual', 'Hendra (Warehouse)', [], $now->copy()->subDays(8));

        // ------------------------------------------------------------------
        // MULTI-CONTAINER DETAILS (Supporting Mixed Container Types per B/L)
        // ------------------------------------------------------------------
        $seededContainers = [
            $s1->id => [
                ['container_number' => 'ONEU5421980', 'container_type' => '40HC', 'size_code' => '40SD96', 'seal_number' => 'ONEA881201'],
                ['container_number' => 'ONEZ8841203', 'container_type' => '40HC', 'size_code' => '40SD96', 'seal_number' => 'ONEA881202'],
            ],
            // Mixed container spec: 1x20GP + 2x40HC (3 CTRS in 1 Shipment)
            $s2->id => [
                ['container_number' => 'EGHU9341201', 'container_type' => '20GP', 'size_code' => '20SD86', 'seal_number' => 'EGV774101'],
                ['container_number' => 'EGHU9341202', 'container_type' => '40HC', 'size_code' => '40SD96', 'seal_number' => 'EGV774102'],
                ['container_number' => 'EGHU9341203', 'container_type' => '40HC', 'size_code' => '40SD96', 'seal_number' => 'EGV774103'],
            ],
            $s3->id => [
                ['container_number' => 'MSKU7719042', 'container_type' => '40GP', 'size_code' => '40SD86', 'seal_number' => 'MLKR441092'],
            ],
            $s4->id => [
                ['container_number' => 'CSNU4102931', 'container_type' => '20GP', 'size_code' => '20SD86', 'seal_number' => 'COS883101'],
                ['container_number' => 'CSNU4102932', 'container_type' => '20GP', 'size_code' => '20SD86', 'seal_number' => 'COS883102'],
            ],
            $s5->id => [
                ['container_number' => 'SITU2981140', 'container_type' => '20GP', 'size_code' => '20SD86', 'seal_number' => 'STC550912'],
            ],
            $s6->id => [
                ['container_number' => 'CMAU6610294', 'container_type' => '40HC', 'size_code' => '40SD96', 'seal_number' => 'CMA990421'],
            ],
            $s7->id => [
                ['container_number' => 'EGHU7740199', 'container_type' => '40GP', 'size_code' => '40SD86', 'seal_number' => 'EGV332910'],
            ],
            // Draft Booking with planned mixed container slots (ready for Stage 2 input)
            $s8->id => [
                ['container_number' => null, 'container_type' => '20GP', 'size_code' => null, 'seal_number' => null],
                ['container_number' => null, 'container_type' => '40HC', 'size_code' => null, 'seal_number' => null],
                ['container_number' => null, 'container_type' => '40HC', 'size_code' => null, 'seal_number' => null],
            ],
            $s9->id => [
                ['container_number' => 'ONEU4108876', 'container_type' => '40GP', 'size_code' => '40SD86', 'seal_number' => 'ONEA640811'],
            ],
        ];

        foreach ($seededContainers as $shipmentId => $rows) {
            foreach ($rows as $idx => $row) {
                ShipmentContainer::create([
                    'shipment_id' => $shipmentId,
                    'sequence' => $idx + 1,
                    'container_number' => $row['container_number'],
                    'container_type' => $row['container_type'],
                    'size_code' => $row['size_code'],
                    'seal_number' => $row['seal_number'],
                ]);
            }
        }

        // Run automation engine once to generate realistic initial alerts!
        $automation->syncAllActive('seeder_init');
    }
}
