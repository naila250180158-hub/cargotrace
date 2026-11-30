<?php

namespace App\Http\Controllers\Web;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShipmentFilterRequest;
use App\Http\Requests\StoreShipmentRequest;
use App\Http\Requests\UpdateShipmentRequest;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\User;
use App\Services\EtaService;
use App\Services\ShipmentService;
use App\Services\WeatherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ShipmentController extends Controller
{
    public function __construct(private ShipmentService $shipments, private EtaService $eta) {}

    public function index(ShipmentFilterRequest $request)
    {
        Gate::authorize('viewAny', Shipment::class);

        return view('shipments.index', [
            'shipments' => Shipment::query()
                ->visibleTo($request->user())
                ->with(['customer', 'carrier', 'origin', 'destination'])
                ->filter($request->validated())
                ->paginate(10)
                ->withQueryString(),
            'eta' => $this->eta,
            'carriers' => Carrier::orderBy('name')->get(),
            'locations' => Location::orderBy('name')->get(),
            'filters' => $request->validated(),
        ]);
    }

    public function create()
    {
        Gate::authorize('create', Shipment::class);

        return view('shipments.form', ['shipment' => new Shipment] + $this->formData());
    }

    public function store(StoreShipmentRequest $request): RedirectResponse
    {
        $shipment = $this->shipments->create($request->validated(), $request->user());

        return redirect()->route('shipments.show', $shipment)->with('status', __('Pengiriman :n dibuat.', ['n' => $shipment->shipment_number]));
    }

    public function show(Request $request, Shipment $shipment)
    {
        Gate::authorize('view', $shipment);

        $shipment->load(['customer', 'carrier', 'origin', 'destination', 'items', 'assignedOperator']);

        return view('shipments.show', [
            'shipment' => $shipment,
            'events' => $shipment->trackingEvents()->with(['creator', 'location'])->get(),
            'exceptions' => $shipment->exceptions()->with(['reporter', 'resolver'])->orderByDesc('detected_at')->get(),
            'delay' => $this->eta->evaluate($shipment),
            'currentEvent' => $shipment->currentLocationEvent(),
            'canManage' => $request->user()->can('update', $shipment),
            'locations' => Location::orderBy('name')->get(),
        ]);
    }

    public function edit(Shipment $shipment)
    {
        Gate::authorize('update', $shipment);

        return view('shipments.form', ['shipment' => $shipment->load('items')] + $this->formData());
    }

    public function update(UpdateShipmentRequest $request, Shipment $shipment): RedirectResponse
    {
        $this->shipments->update($shipment, $request->validated(), $request->user());

        return redirect()->route('shipments.show', $shipment)->with('status', __('Pengiriman diperbarui.'));
    }

    public function destroy(Request $request, Shipment $shipment): RedirectResponse
    {
        Gate::authorize('delete', $shipment);
        $this->shipments->delete($shipment, $request->user());

        return redirect()->route('shipments.index')->with('status', __('Pengiriman dihapus.'));
    }

    /** JSON for the Leaflet map: origin, destination and every tracking point. */
    public function mapData(Shipment $shipment): JsonResponse
    {
        Gate::authorize('view', $shipment);
        $shipment->load(['origin', 'destination']);

        $points = $shipment->trackingEvents()
            ->whereNotNull('latitude')->whereNotNull('longitude')->get()
            ->map(fn ($e) => [
                'lat' => $e->latitude, 'lng' => $e->longitude,
                'status' => $e->status->label(), 'type' => $e->event_type->label(),
                'is_exception' => $e->is_exception,
                'time' => $e->occurred_at->format('d M Y H:i'),
                'location' => $e->location_name ?? '-',
            ])->values();

        return response()->json([
            'origin' => ['lat' => $shipment->origin->latitude, 'lng' => $shipment->origin->longitude, 'name' => $shipment->origin->name],
            'destination' => ['lat' => $shipment->destination->latitude, 'lng' => $shipment->destination->longitude, 'name' => $shipment->destination->name],
            'points' => $points,
            'status' => $shipment->current_status->label(),
        ]);
    }

    /** Weather at the last known position (informational only; fails gracefully). */
    public function weather(Shipment $shipment, WeatherService $weather): JsonResponse
    {
        Gate::authorize('view', $shipment);

        $event = $shipment->currentLocationEvent();
        $shipment->loadMissing('origin');
        $lat = $event?->latitude ?? $shipment->origin->latitude;
        $lng = $event?->longitude ?? $shipment->origin->longitude;
        $place = $event?->location_name ?? $shipment->origin->name;

        return response()->json($weather->current((float) $lat, (float) $lng) + ['place' => $place]);
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        return [
            'customers' => User::where('role', UserRole::Customer->value)->orderBy('name')->get(),
            'operators' => User::whereIn('role', [UserRole::Admin->value, UserRole::Operator->value])->orderBy('name')->get(),
            'carriers' => Carrier::where('is_active', true)->orderBy('name')->get(),
            'locations' => Location::orderBy('name')->get(),
        ];
    }
}
