<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ExceptionService;
use App\Services\ShipmentService;
use App\Services\TrackingService;
use Illuminate\Database\Seeder;

/**
 * Demo data for "Group A" (Southeast Asia → Europe via the Suez route).
 * All carriers, companies and people are FICTIONAL. Positions are real
 * coordinates of ports / sea areas so the map looks realistic.
 *
 * Every shipment is created through the same services the application uses,
 * so statuses, timelines, delays and exceptions are consistent (no hand-made
 * rows that break the business rules).
 */
class DatabaseSeeder extends Seeder
{
    private User $admin;
    private User $op1;
    private User $op2;
    /** @var array<string, Location> */
    private array $loc = [];
    /** @var list<Carrier> */
    private array $carriers = [];
    /** @var list<User> */
    private array $customers = [];

    public function run(): void
    {
        $this->users();
        $this->masterData();
        $this->shipments();
    }

    private function user(string $name, string $email, string $password, UserRole $role, ?string $company = null): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => $password, 'company' => $company]);
        $user->role = $role; // role is not mass assignable
        $user->save();

        return $user;
    }

    private function users(): void
    {
        // Demo accounts (not real credentials). Change or remove them on a real deployment.
        $this->admin = $this->user('Naila Amelia', 'admin@cargotrace.com', 'admin12345', UserRole::Admin, 'CargoTrace HQ');
        $this->op1 = $this->user('Bima Operator', 'operator@cargotrace.com', 'operator12345', UserRole::Operator, 'CargoTrace Operations');
        $this->op2 = $this->user('Citra Operator', 'operator2@cargotrace.com', 'operator12345', UserRole::Operator, 'CargoTrace Operations');

        $this->customers = [
            $this->user('Dewi Customer', 'customer@cargotrace.com', 'customer12345', UserRole::Customer, 'PT Sumber Makmur'),
            $this->user('Eko Customer', 'customer2@cargotrace.com', 'customer12345', UserRole::Customer, 'CV Nusantara Export'),
            $this->user('Fajar Customer', 'customer3@cargotrace.com', 'customer12345', UserRole::Customer, 'PT Kopi Gayo Dunia'),
        ];
    }

    private function masterData(): void
    {
        foreach ([
            ['Samudra Nusantara Line', 'SNL'], ['Asia-Euro Freight', 'AEF'], ['Khatulistiwa Shipping', 'KHS'],
            ['Blue Strait Logistics', 'BSL'], ['Garuda Cargo Lines', 'GCL'],
        ] as [$name, $code]) {
            $this->carriers[] = Carrier::create(['name' => $name, 'code' => $code, 'contact_email' => strtolower($code).'@example.test', 'phone' => '+6221000'.rand(1000, 9999), 'is_active' => true]);
        }

        foreach ([
            // key, name, code, type, city, country, lat, lng
            ['jkt', 'Tanjung Priok', 'IDJKT', 'port', 'Jakarta', 'Indonesia', -6.1048, 106.8856],
            ['sub', 'Tanjung Perak', 'IDSUB', 'port', 'Surabaya', 'Indonesia', -7.2000, 112.7333],
            ['sin', 'Port of Singapore', 'SGSIN', 'port', 'Singapore', 'Singapore', 1.2644, 103.8222],
            ['pkg', 'Port Klang', 'MYPKG', 'port', 'Klang', 'Malaysia', 3.0006, 101.3925],
            ['cmb', 'Port of Colombo', 'LKCMB', 'port', 'Colombo', 'Sri Lanka', 6.9497, 79.8428],
            ['psd', 'Port Said', 'EGPSD', 'port', 'Port Said', 'Egypt', 31.2653, 32.3019],
            ['rtm', 'Port of Rotterdam', 'NLRTM', 'port', 'Rotterdam', 'Netherlands', 51.9490, 4.1420],
            ['ham', 'Port of Hamburg', 'DEHAM', 'port', 'Hamburg', 'Germany', 53.5461, 9.9661],
            ['fxt', 'Port of Felixstowe', 'GBFXT', 'port', 'Felixstowe', 'United Kingdom', 51.9614, 1.3513],
            ['anr', 'Port of Antwerp', 'BEANR', 'port', 'Antwerp', 'Belgium', 51.2194, 4.4025],
            // Southeast Asia (regional routes)
            ['bel', 'Belawan', 'IDBLW', 'port', 'Medan', 'Indonesia', 3.7833, 98.6833],
            ['pen', 'Penang Port', 'MYPEN', 'port', 'Penang', 'Malaysia', 5.4141, 100.3288],
            // worldwide network
            ['sha', 'Port of Shanghai', 'CNSHA', 'port', 'Shanghai', 'China', 31.2304, 121.4737],
            ['tyo', 'Port of Tokyo', 'JPTYO', 'port', 'Tokyo', 'Japan', 35.6200, 139.7900],
            ['syd', 'Port Botany', 'AUSYD', 'port', 'Sydney', 'Australia', -33.9650, 151.2150],
            ['dxb', 'Jebel Ali', 'AEJEA', 'port', 'Dubai', 'United Arab Emirates', 25.0110, 55.0610],
            ['dur', 'Port of Durban', 'ZADUR', 'port', 'Durban', 'South Africa', -29.8700, 31.0300],
            ['lax', 'Port of Los Angeles', 'USLAX', 'port', 'Los Angeles', 'United States', 33.7290, -118.2620],
            ['nyc', 'Port of New York', 'USNYC', 'port', 'New York', 'United States', 40.6680, -74.0450],
            ['pty', 'Balboa (Panama)', 'PAPTY', 'port', 'Panama City', 'Panama', 8.9500, -79.5700],
            ['ssz', 'Port of Santos', 'BRSSZ', 'port', 'Santos', 'Brazil', -23.9600, -46.3000],
            ['lgb', 'Port of Lagos', 'NGLOS', 'port', 'Lagos', 'Nigeria', 6.4500, 3.3900],
        ] as [$key, $name, $code, $type, $city, $country, $lat, $lng]) {
            $this->loc[$key] = Location::create(compact('name', 'code', 'type', 'city', 'country') + ['latitude' => $lat, 'longitude' => $lng]);
        }
    }

    /** Waypoints of the Asia → Europe route (real positions at sea / on the way). */
    private function way(string $key): array
    {
        return [
            'malacca' => ['Malacca Strait', 2.50, 101.00],
            'colombo' => ['Off Colombo', 6.90, 79.80],
            'aden' => ['Gulf of Aden', 12.70, 45.20],
            'redsea' => ['Red Sea', 20.50, 38.50],
            'suez' => ['Suez Canal', 30.50, 32.35],
            'med' => ['Mediterranean Sea', 35.20, 18.00],
            'biscay' => ['Bay of Biscay', 45.50, -6.00],
            'channel' => ['English Channel', 50.20, -1.20],
        ][$key];
    }

    /** Demo cargo value and shipping cost in a mix of world currencies (amount in major units). */
    private function money(): array
    {
        static $n = 0;
        $rows = [
            ['USD', 85000, 'USD', 4200], ['EUR', 64000, 'EUR', 3100], ['IDR', 950000000, 'IDR', 52000000],
            ['SGD', 120000, 'SGD', 5800], ['JPY', 9800000, 'JPY', 480000], ['CNY', 410000, 'CNY', 21000],
            ['GBP', 52000, 'GBP', 2900], ['AUD', 77000, 'AUD', 3600], ['AED', 230000, 'AED', 11000], ['BRL', 310000, 'BRL', 15500],
        ];
        [$vc, $v, $cc, $c] = $rows[$n++ % count($rows)];

        return ['cargo_value' => $v, 'cargo_value_currency' => $vc, 'shipping_cost' => $c, 'shipping_cost_currency' => $cc];
    }

    private function shipments(): void
    {
        $shipments = app(ShipmentService::class);
        $tracking = app(TrackingService::class);
        $exceptions = app(ExceptionService::class);

        $make = function (string $from, string $to, int $cust, int $carrier, string $cargo, array $items, float $depDays, float $arrDays, ?float $etaShiftHours = null, ?User $op = null) use ($shipments) {
            $arrival = now()->addMinutes((int) ($arrDays * 1440));

            return $shipments->create([
                'customer_id' => $this->customers[$cust]->id,
                'carrier_id' => $this->carriers[$carrier]->id,
                'origin_id' => $this->loc[$from]->id,
                'destination_id' => $this->loc[$to]->id,
                'assigned_operator_id' => ($op ?? $this->op1)->id,
                'cargo_type' => $cargo,
                'weight_kg' => rand(4000, 24000),
                'volume_cbm' => rand(20, 58),
                ...$this->money(),
                'expected_departure_at' => now()->addMinutes((int) ($depDays * 1440)),
                'expected_arrival_at' => $arrival,
                'estimated_arrival_at' => $arrival->copy()->addMinutes((int) (($etaShiftHours ?? 0) * 60)),
                'items' => $items,
            ], $op ?? $this->op1);
        };

        // one tracking step: [hours ago, type, status|null, location|[name,lat,lng], text]
        $step = function (Shipment $s, float $hoursAgo, string $type, ?string $status, string|array|null $where, string $text, ?User $by = null) use ($tracking) {
            $data = ['event_type' => $type, 'status' => $status, 'occurred_at' => now()->subMinutes((int) ($hoursAgo * 60)), 'description' => $text];
            if (is_string($where)) {
                $data['location_id'] = $this->loc[$where]->id;
            } elseif (is_array($where)) {
                [$data['location_name'], $data['latitude'], $data['longitude']] = $where;
            }
            $tracking->addEvent($s, $data, $by ?? $this->op1);
        };

        $S = 'STATUS_CHANGE'; $L = 'LOCATION_UPDATE'; $N = 'NOTE';

        // 1) Delivered ON TIME  (jkt → rtm)
        $s = $make('jkt', 'rtm', 0, 0, 'Coffee beans', [['description' => 'Arabica coffee, 60 kg bags', 'quantity' => 320]], -34, -3);
        $step($s, 24 * 33, $S, 'BOOKED', 'jkt', 'Booking confirmed');
        $step($s, 24 * 32, $S, 'PICKED_UP', 'jkt', 'Container picked up at Tanjung Priok');
        $step($s, 24 * 31, $S, 'IN_TRANSIT', 'jkt', 'Vessel departed');
        $step($s, 24 * 20, $L, null, $this->way('aden'), 'Passing the Gulf of Aden');
        $step($s, 24 * 10, $L, null, $this->way('suez'), 'Suez Canal transit');
        $step($s, 24 * 3.5, $S, 'DELIVERED', 'rtm', 'Delivered to consignee in Rotterdam');

        // 2) Delivered LATE by ~30 h  (sin → ham) - HIGH delay
        $s = $make('sin', 'ham', 1, 1, 'Electronics', [['description' => 'LED television panels', 'quantity' => 900, 'hs_code' => '8528']], -40, -9);
        $step($s, 24 * 39, $S, 'BOOKED', 'sin', 'Booked');
        $step($s, 24 * 38, $S, 'PICKED_UP', 'sin', 'Picked up');
        $step($s, 24 * 37, $S, 'IN_TRANSIT', 'sin', 'Departed Singapore');
        $step($s, 24 * 25, $L, null, $this->way('colombo'), 'Off Colombo');
        $step($s, 24 * 7.75, $S, 'DELIVERED', 'ham', 'Delivered (late)');

        // 3) In transit, ON TIME, map shows the full route so far  (pkg → rtm)
        $s = $make('pkg', 'rtm', 2, 2, 'Palm oil', [['description' => 'Refined palm oil, ISO tank', 'quantity' => 12]], -14, 9);
        $step($s, 24 * 13, $S, 'BOOKED', 'pkg', 'Booked');
        $step($s, 24 * 12.5, $S, 'PICKED_UP', 'pkg', 'Picked up at Port Klang');
        $step($s, 24 * 12, $S, 'IN_TRANSIT', 'pkg', 'Vessel departed');
        $step($s, 24 * 11, $L, null, $this->way('malacca'), 'Malacca Strait');
        $step($s, 24 * 8, $L, null, $this->way('colombo'), 'Off Colombo');
        $step($s, 24 * 4, $L, null, $this->way('aden'), 'Gulf of Aden');
        $step($s, 24 * 1.5, $L, null, $this->way('redsea'), 'Red Sea');

        // 4) In transit, ETA +9 h (MEDIUM) with a CUSTOMS_HOLD (group's main exception) still OPEN, HIGH severity
        $s = $make('jkt', 'ham', 0, 3, 'Textiles', [['description' => 'Cotton garments', 'quantity' => 1800, 'hs_code' => '6109']], -22, 2, 9, $this->op2);
        $step($s, 24 * 21, $S, 'BOOKED', 'jkt', 'Booked', $this->op2);
        $step($s, 24 * 20.5, $S, 'PICKED_UP', 'jkt', 'Picked up', $this->op2);
        $step($s, 24 * 20, $S, 'IN_TRANSIT', 'jkt', 'Departed', $this->op2);
        $step($s, 24 * 6, $L, null, $this->way('suez'), 'Waiting at Suez', $this->op2);
        $step($s, 24 * 2, $L, null, 'psd', 'Arrived Port Said', $this->op2);
        $exceptions->report($s, ['type' => 'CUSTOMS_HOLD', 'severity' => 'HIGH', 'description' => 'Customs requests additional origin certificates before release.', 'detected_at' => now()->subHours(20)], $this->op2);

        // 5) In transit, OVERDUE (expected arrival passed 26 h ago, still not delivered) - HIGH
        $s = $make('sub', 'rtm', 1, 4, 'Furniture', [['description' => 'Teak furniture sets', 'quantity' => 140]], -38, -1.1);
        $step($s, 24 * 37, $S, 'BOOKED', 'sub', 'Booked');
        $step($s, 24 * 36, $S, 'PICKED_UP', 'sub', 'Picked up');
        $step($s, 24 * 35, $S, 'IN_TRANSIT', 'sub', 'Departed Surabaya');
        $step($s, 24 * 3, $L, null, $this->way('med'), 'Mediterranean Sea');
        $step($s, 24 * 1.2, $L, null, $this->way('biscay'), 'Bay of Biscay');
        $exceptions->report($s, ['type' => 'PORT_CONGESTION', 'severity' => 'MEDIUM', 'description' => 'Berth at Rotterdam is occupied; vessel waits at anchorage.', 'detected_at' => now()->subHours(30)], $this->op1);

        // 6) In transit with a RESOLVED weather delay (resolution time feeds the KPI)
        $s = $make('sin', 'anr', 2, 0, 'Rubber gloves', [['description' => 'Nitrile gloves, boxed', 'quantity' => 2400]], -18, 4, 3);
        $step($s, 24 * 17, $S, 'BOOKED', 'sin', 'Booked');
        $step($s, 24 * 16.5, $S, 'PICKED_UP', 'sin', 'Picked up');
        $step($s, 24 * 16, $S, 'IN_TRANSIT', 'sin', 'Departed');
        $step($s, 24 * 5, $L, null, $this->way('med'), 'Mediterranean Sea');
        $step($s, 50, $L, null, $this->way('channel'), 'English Channel'); // before the exception: exception events are stamped "now"
        $ex = $exceptions->report($s, ['type' => 'WEATHER_DELAY', 'severity' => 'LOW', 'description' => 'Storm front in the Mediterranean; reduced speed.', 'detected_at' => now()->subHours(40)], $this->op1);
        $ex = $exceptions->update($ex, ['status' => 'INVESTIGATING'], $this->op1);
        $exceptions->update($ex, ['status' => 'RESOLVED', 'resolution_notes' => 'Storm passed, vessel back to normal speed.'], $this->op1);

        // 7) INVESTIGATING documentation issue, ETA slightly late (MEDIUM)
        $s = $make('pkg', 'fxt', 0, 1, 'Spare parts', [['description' => 'Industrial pump parts', 'quantity' => 75]], -9, 12, 8);
        $step($s, 24 * 8.5, $S, 'BOOKED', 'pkg', 'Booked');
        $step($s, 24 * 8, $S, 'PICKED_UP', 'pkg', 'Picked up');
        $step($s, 24 * 7.5, $S, 'IN_TRANSIT', 'pkg', 'Departed');
        $step($s, 24 * 5, $L, null, $this->way('colombo'), 'Off Colombo');
        $e = $exceptions->report($s, ['type' => 'DOCUMENTATION_ISSUE', 'severity' => 'MEDIUM', 'description' => 'Commercial invoice does not match the packing list.', 'detected_at' => now()->subHours(10)], $this->op1);
        $exceptions->update($e, ['status' => 'INVESTIGATING'], $this->op1);

        // 8) PICKED_UP only
        $s = $make('jkt', 'anr', 1, 2, 'Coffee beans', [['description' => 'Robusta green beans', 'quantity' => 250]], -1, 26);
        $step($s, 30, $S, 'BOOKED', 'jkt', 'Booked');
        $step($s, 6, $S, 'PICKED_UP', 'jkt', 'Picked up, waiting for vessel');

        // 9) BOOKED only
        $s = $make('sin', 'rtm', 2, 3, 'Electronics', [['description' => 'Smartphones, retail boxes', 'quantity' => 5000]], 2, 24);
        $step($s, 5, $S, 'BOOKED', 'sin', 'Booking confirmed');

        // 10) CREATED only (can still be deleted)
        $make('sub', 'ham', 0, 4, 'Handicrafts', [['description' => 'Rattan baskets', 'quantity' => 600]], 6, 30);

        // 11) CANCELLED
        $s = $make('jkt', 'fxt', 1, 0, 'Furniture', [['description' => 'Office chairs', 'quantity' => 300]], 3, 28);
        $step($s, 10, $S, 'CANCELLED', null, 'Cancelled at the customer request');

        // 12) extra in-transit shipments so lists/pagination have enough rows
        foreach ([['jkt', 'rtm', 12, 7], ['sin', 'anr', 10, 9], ['pkg', 'ham', 15, 6], ['sub', 'fxt', 8, 14]] as $i => [$from, $to, $dep, $arr]) {
            $s = $make($from, $to, $i % 3, $i % 5, 'Mixed general cargo', [['description' => 'Palletised goods', 'quantity' => 40 + $i * 10]], -$dep, $arr);
            $step($s, 24 * ($dep - 0.5), $S, 'BOOKED', $from, 'Booked');
            $step($s, 24 * ($dep - 1), $S, 'PICKED_UP', $from, 'Picked up');
            $step($s, 24 * ($dep - 1.5), $S, 'IN_TRANSIT', $from, 'Departed');
            $step($s, 24 * ($dep / 2), $L, null, $this->way($i % 2 ? 'aden' : 'colombo'), 'Position update');
        }

        // 13) worldwide routes (not only Asia -> Europe)
        foreach ([
            ['sha', 'lax', 'Electronics', 'Pacific Ocean', 38.0, -160.0, 9, 8],
            ['tyo', 'syd', 'Car parts', 'Coral Sea', -20.0, 155.0, 6, 5],
            ['dxb', 'dur', 'Machinery', 'Indian Ocean', -5.0, 55.0, 7, 6],
            ['ssz', 'nyc', 'Coffee beans', 'Caribbean Sea', 15.0, -70.0, 8, 7],
            ['lgb', 'rtm', 'Cocoa', 'Atlantic Ocean', 20.0, -20.0, 9, 8],
            ['pty', 'sha', 'Soybeans', 'Pacific Ocean', 20.0, -130.0, 12, 14],
        ] as $i => [$from, $to, $cargo, $sea, $lat, $lng, $dep, $arr]) {
            $s = $make($from, $to, $i % 3, $i % 5, $cargo, [['description' => $cargo.' (container)', 'quantity' => 20 + $i * 5]], -$dep, $arr);
            $step($s, 24 * ($dep - 0.5), $S, 'BOOKED', $from, 'Booked');
            $step($s, 24 * ($dep - 1), $S, 'PICKED_UP', $from, 'Picked up');
            $step($s, 24 * ($dep - 1.5), $S, 'IN_TRANSIT', $from, 'Departed');
            $step($s, 24 * ($dep / 2), $L, null, [$sea, $lat, $lng], 'Position update');
        }

        // 14) regional Southeast Asia routes (short, easy to read on the map)
        foreach ([
            ['jkt', 'pkg', 'Garments', 'Riau Islands sea', -0.6, 104.6, 3, 2],
            ['jkt', 'sin', 'Auto parts', 'Bangka Strait', -2.6, 106.1, 2, 1.5],
            ['bel', 'pkg', 'Palm kernel', 'Malacca Strait', 3.9, 99.2, 2, 1],
            ['pen', 'sin', 'Electronics', 'Malacca Strait', 3.3, 100.4, 3, 1.2],
            ['sub', 'pen', 'Furniture', 'Java Sea', -4.5, 110.0, 5, 3],
        ] as $i => [$from, $to, $cargo, $sea, $lat, $lng, $dep, $arr]) {
            $s = $make($from, $to, $i % 3, $i % 5, $cargo, [['description' => $cargo.' (container)', 'quantity' => 10 + $i * 5]], -$dep, $arr);
            $step($s, 24 * ($dep - 0.3), $S, 'BOOKED', $from, 'Booked');
            $step($s, 24 * ($dep - 0.6), $S, 'PICKED_UP', $from, 'Picked up');
            $step($s, 24 * ($dep - 0.9), $S, 'IN_TRANSIT', $from, 'Departed');
            $step($s, 12, $L, null, [$sea, $lat, $lng], 'Position update');
        }
    }
}
