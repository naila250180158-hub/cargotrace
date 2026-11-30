<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Services\DashboardService;
use App\Services\EtaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard) {}

    public function index(Request $request)
    {
        $user = $request->user();

        return view('dashboard', [
            'summary' => $this->dashboard->summary($user),
            'recent' => Shipment::query()->visibleTo($user)
                ->with(['carrier', 'origin', 'destination'])->latest()->limit(8)->get(),
            'openExceptions' => ShipmentException::query()->active()
                ->whereHas('shipment', fn ($q) => $q->visibleTo($user))
                ->with('shipment')->orderByDesc('detected_at')->limit(6)->get(),
        ]);
    }

    /** JSON for the charts (fetched by JavaScript, always live from the database). */
    public function data(Request $request): JsonResponse
    {
        return response()->json($this->dashboard->summary($request->user()));
    }

    /** Current positions of shipments in transit, for the dashboard map. */
    public function map(Request $request): JsonResponse
    {
        $shipments = Shipment::query()->visibleTo($request->user())
            ->where('current_status', \App\Enums\ShipmentStatus::InTransit->value)
            ->with(['origin', 'destination', 'carrier'])->limit(60)->get();

        $points = $shipments->map(function ($s) {
            $event = $s->currentLocationEvent();
            $lat = $event?->latitude ?? $s->origin->latitude;
            $lng = $event?->longitude ?? $s->origin->longitude;

            return [
                'id' => $s->id,
                'number' => $s->shipment_number,
                'route' => $s->origin->name.' → '.$s->destination->name,
                'place' => $event?->location_name ?? $s->origin->name,
                'lat' => (float) $lat,
                'lng' => (float) $lng,
                'delayed' => app(EtaService::class)->evaluate($s)['is_delayed'] ?? false,
                'carrier' => $s->carrier->name,
                'eta' => ($s->estimated_arrival_at ?? $s->expected_arrival_at)?->format('d M Y H:i'),
                'origin' => ['name' => $s->origin->name, 'lat' => (float) $s->origin->latitude, 'lng' => (float) $s->origin->longitude],
                'destination' => ['name' => $s->destination->name, 'lat' => (float) $s->destination->latitude, 'lng' => (float) $s->destination->longitude],
                'url' => route('shipments.show', $s),
            ];
        })->values();

        return response()->json(['points' => $points]);
    }
}
