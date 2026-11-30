<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTrackingEventRequest;
use App\Http\Resources\TrackingEventResource;
use App\Models\Shipment;
use App\Services\EtaService;
use App\Services\TrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TrackingController extends Controller
{
    public function __construct(private TrackingService $tracking, private EtaService $eta) {}

    /** GET /api/shipments/{id}/tracking - chronological timeline + current location + delay info */
    public function index(Shipment $shipment): JsonResponse
    {
        Gate::authorize('view', $shipment);

        $events = $shipment->trackingEvents()->with('creator')->get();
        $current = $shipment->currentLocationEvent();
        $delay = $this->eta->evaluate($shipment);

        return response()->json([
            'shipment_number' => $shipment->shipment_number,
            'status' => $shipment->current_status->value,
            'current_location' => $current ? [
                'name' => $current->location_name, 'latitude' => $current->latitude,
                'longitude' => $current->longitude, 'as_of' => $current->occurred_at->toIso8601String(),
            ] : null,
            'delay' => [
                'is_delayed' => $delay['is_delayed'], 'delay_hours' => $delay['delay_hours'],
                'severity' => $delay['severity']?->value, 'reason' => $delay['reason'],
            ],
            'data' => TrackingEventResource::collection($events),
        ]);
    }

    /** POST /api/shipments/{id}/tracking -> 201 (the transition is validated in TrackingService) */
    public function store(StoreTrackingEventRequest $request, Shipment $shipment): JsonResponse
    {
        $event = $this->tracking->addEvent($shipment, $request->validated(), $request->user());

        return (new TrackingEventResource($event))->response()->setStatusCode(201);
    }
}
