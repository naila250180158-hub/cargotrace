<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShipmentFilterRequest;
use App\Http\Requests\StoreShipmentRequest;
use App\Http\Requests\UpdateShipmentRequest;
use App\Http\Resources\ShipmentResource;
use App\Models\Shipment;
use App\Services\ShipmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ShipmentController extends Controller
{
    public function __construct(private ShipmentService $shipments) {}

    /** GET /api/shipments?q=&status=&carrier_id=&delay=&date_from=&date_to=&sort=&direction=&per_page= */
    public function index(ShipmentFilterRequest $request)
    {
        Gate::authorize('viewAny', Shipment::class);

        $paginator = Shipment::query()
            ->visibleTo($request->user())          // customers only get their own rows
            ->with(['customer', 'carrier', 'origin', 'destination'])
            ->filter($request->validated())
            ->paginate((int) $request->input('per_page', 15))
            ->withQueryString();

        return ShipmentResource::collection($paginator);
    }

    /** POST /api/shipments -> 201 */
    public function store(StoreShipmentRequest $request): JsonResponse
    {
        $shipment = $this->shipments->create($request->validated(), $request->user());

        return (new ShipmentResource($shipment))->response()->setStatusCode(201);
    }

    /** GET /api/shipments/{id} */
    public function show(Shipment $shipment): ShipmentResource
    {
        Gate::authorize('view', $shipment);

        return new ShipmentResource($shipment->load(['customer', 'carrier', 'origin', 'destination', 'items']));
    }

    /** PUT|PATCH /api/shipments/{id} */
    public function update(UpdateShipmentRequest $request, Shipment $shipment): ShipmentResource
    {
        return new ShipmentResource($this->shipments->update($shipment, $request->validated(), $request->user()));
    }

    /** DELETE /api/shipments/{id} (administrator only, status CREATED only) */
    public function destroy(Request $request, Shipment $shipment): JsonResponse
    {
        Gate::authorize('delete', $shipment);
        $this->shipments->delete($shipment, $request->user());

        return response()->json(['success' => true, 'message' => 'Shipment deleted.']);
    }
}
