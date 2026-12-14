<?php

namespace Database\Seeders;

use App\Models\ContractLiner;
use App\Models\Part;
use App\Models\Port;
use App\Models\RouteTemplate;
use App\Models\RouteTemplateLeg;
use App\Models\Vessel;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. MASTER PORTS (Asia - Indonesia Maritime Network)
        $portsData = [
            ['code' => 'JPYOK', 'name' => 'Yokohama Port', 'country' => 'Japan', 'port_type' => 'origin', 'latitude' => 35.4437, 'longitude' => 139.6380, 'timezone' => 'Asia/Tokyo'],
            ['code' => 'JPNGO', 'name' => 'Nagoya Port', 'country' => 'Japan', 'port_type' => 'origin', 'latitude' => 35.0833, 'longitude' => 136.8833, 'timezone' => 'Asia/Tokyo'],
            ['code' => 'JPSMZ', 'name' => 'Shimizu Port', 'country' => 'Japan', 'port_type' => 'origin', 'latitude' => 35.0167, 'longitude' => 138.4980, 'timezone' => 'Asia/Tokyo'],
            ['code' => 'KRPUS', 'name' => 'Busan New Port', 'country' => 'South Korea', 'port_type' => 'origin', 'latitude' => 35.0794, 'longitude' => 128.8315, 'timezone' => 'Asia/Seoul'],
            ['code' => 'CNSHA', 'name' => 'Shanghai Yangshan', 'country' => 'China', 'port_type' => 'origin', 'latitude' => 30.6265, 'longitude' => 122.0650, 'timezone' => 'Asia/Shanghai'],
            ['code' => 'CNNGB', 'name' => 'Ningbo Zhoushan', 'country' => 'China', 'port_type' => 'origin', 'latitude' => 29.8683, 'longitude' => 121.8440, 'timezone' => 'Asia/Shanghai'],
            ['code' => 'CNSZX', 'name' => 'Shenzhen Yantian', 'country' => 'China', 'port_type' => 'origin', 'latitude' => 22.5700, 'longitude' => 114.2700, 'timezone' => 'Asia/Shanghai'],
            ['code' => 'CNSHK', 'name' => 'Shekou Port (Shenzhen)', 'country' => 'China', 'port_type' => 'origin', 'latitude' => 22.4783, 'longitude' => 113.9044, 'timezone' => 'Asia/Shanghai'],
            ['code' => 'HKHKG', 'name' => 'Hong Kong Port', 'country' => 'Hong Kong', 'port_type' => 'origin', 'latitude' => 22.3193, 'longitude' => 114.1694, 'timezone' => 'Asia/Hong_Kong'],
            ['code' => 'TWKHH', 'name' => 'Kaohsiung Port', 'country' => 'Taiwan', 'port_type' => 'origin', 'latitude' => 22.6163, 'longitude' => 120.2830, 'timezone' => 'Asia/Taipei'],
            ['code' => 'THLCH', 'name' => 'Laem Chabang', 'country' => 'Thailand', 'port_type' => 'origin', 'latitude' => 13.0827, 'longitude' => 100.8830, 'timezone' => 'Asia/Bangkok'],
            ['code' => 'MYPEN', 'name' => 'Penang Port', 'country' => 'Malaysia', 'port_type' => 'origin', 'latitude' => 5.4141, 'longitude' => 100.3458, 'timezone' => 'Asia/Kuala_Lumpur'],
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

        foreach ($vesselsData as $v) {
            Vessel::updateOrCreate(['imo_number' => $v['imo_number']], $v);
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

        foreach ($partsData as $pt) {
            Part::updateOrCreate(['part_number' => $pt['part_number']], $pt);
        }

        // 5. MASTER CONTRACT LINERS (Main & Sub Nomination per POL -> POD)
        $contractLinersData = [
            ['shipper_country' => 'CHINA', 'shipper' => 'Sankyu HK', 'origin' => 'HKHKG', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'Evergreen', 'service_name' => 'JPI', 'nomination' => ContractLiner::NOMINATION_SUB],
            ['shipper_country' => 'CHINA', 'shipper' => 'Sankyu HK', 'origin' => 'HKHKG', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'ONE', 'service_name' => 'CIM', 'nomination' => ContractLiner::NOMINATION_MAIN],
            ['shipper_country' => 'CHINA', 'shipper' => 'WBLZ', 'origin' => 'CNSHA', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'ONE', 'service_name' => 'CID', 'nomination' => ContractLiner::NOMINATION_MAIN],
            ['shipper_country' => 'CHINA', 'shipper' => 'WBLZ', 'origin' => 'CNSHA', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'OOCL', 'service_name' => 'CIS2', 'nomination' => ContractLiner::NOMINATION_SUB],
            ['shipper_country' => 'CHINA', 'shipper' => 'SILC', 'origin' => 'CNSHK', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'Evergreen', 'service_name' => 'CIT', 'nomination' => ContractLiner::NOMINATION_SUB],
            ['shipper_country' => 'CHINA', 'shipper' => 'SILC', 'origin' => 'CNSHK', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'ONE', 'service_name' => 'CIM', 'nomination' => ContractLiner::NOMINATION_MAIN],
            ['shipper_country' => 'JAPAN', 'shipper' => "YAMAHA'S VENDORS", 'origin' => 'JPSMZ', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'Evergreen', 'service_name' => 'JPI', 'nomination' => ContractLiner::NOMINATION_MAIN],
            ['shipper_country' => 'JAPAN', 'shipper' => "YAMAHA'S VENDORS", 'origin' => 'JPSMZ', 'consignee' => 'YEMI', 'transship' => 'SGSIN', 'transship_label' => 'SINGAPORE', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'ONE', 'service_name' => 'JID + SSX', 'nomination' => ContractLiner::NOMINATION_SUB],
            ['shipper_country' => 'MALAYSIA', 'shipper' => 'TASCO', 'origin' => 'MYPEN', 'consignee' => 'YEMI', 'transship' => 'SGSIN', 'transship_label' => 'SINGAPORE', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'ONE', 'service_name' => 'PF1 + SSX', 'nomination' => ContractLiner::NOMINATION_SUB],
            ['shipper_country' => 'MALAYSIA', 'shipper' => 'TASCO', 'origin' => 'MYPEN', 'consignee' => 'YEMI', 'transship' => 'SGSIN', 'transship_label' => 'SINGAPORE', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'OOCL', 'service_name' => 'PEN; SBY1', 'nomination' => ContractLiner::NOMINATION_MAIN],
            ['shipper_country' => 'MALAYSIA', 'shipper' => 'TASCO', 'origin' => 'MYPEN', 'consignee' => 'YEMI', 'transship' => 'MYPKG', 'transship_label' => 'MYPKG', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'Wan Hai', 'service_name' => 'MBS+SI8', 'nomination' => ContractLiner::NOMINATION_SUB],
            ['shipper_country' => 'MALAYSIA', 'shipper' => 'TASCO', 'origin' => 'MYPKG', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'OOCL', 'service_name' => 'ITS', 'nomination' => ContractLiner::NOMINATION_MAIN],
            ['shipper_country' => 'MALAYSIA', 'shipper' => 'TASCO', 'origin' => 'MYPKG', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'Wan Hai', 'service_name' => 'SI8', 'nomination' => ContractLiner::NOMINATION_SUB],
            ['shipper_country' => 'SINGAPORE', 'shipper' => 'Yusen Singapore', 'origin' => 'SGSIN', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'OOCL', 'service_name' => 'IVS', 'nomination' => ContractLiner::NOMINATION_SUB],
            ['shipper_country' => 'SINGAPORE', 'shipper' => 'Yusen Singapore', 'origin' => 'SGSIN', 'consignee' => 'YEMI', 'transship' => null, 'transship_label' => 'DIRECT', 'destination' => 'IDSUB', 'place_of_delivery' => 'SURABAYA', 'destination_country' => 'INDONESIA', 'carrier' => 'Wan Hai', 'service_name' => 'SI8', 'nomination' => ContractLiner::NOMINATION_MAIN],
        ];

        foreach ($contractLinersData as $cl) {
            ContractLiner::updateOrCreate(
                [
                    'origin_port_id' => $ports[$cl['origin']]->id,
                    'destination_port_id' => $ports[$cl['destination']]->id,
                    'carrier' => $cl['carrier'],
                    'service_name' => $cl['service_name'],
                ],
                [
                    'shipper_country' => $cl['shipper_country'],
                    'shipper' => $cl['shipper'],
                    'consignee' => $cl['consignee'],
                    'transship_port_id' => $cl['transship'] ? $ports[$cl['transship']]->id : null,
                    'transship_label' => $cl['transship_label'],
                    'place_of_delivery' => $cl['place_of_delivery'],
                    'destination_country' => $cl['destination_country'],
                    'nomination' => $cl['nomination'],
                    'is_active' => true,
                ]
            );
        }

        // Data operasional shipment (shipments, legs, containers, parts, logs, alerts)
        // sengaja tidak di-seed agar instalasi/deploy baru dimulai bersih tanpa data dummy.
    }
}
