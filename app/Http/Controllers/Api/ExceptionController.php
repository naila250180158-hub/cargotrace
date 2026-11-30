<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExceptionRequest;
use App\Http\Requests\UpdateExceptionRequest;
use App\Http\Resources\ExceptionResource;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Services\ExceptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ExceptionController extends Controller
{
    public function __construct(private ExceptionService $exceptions) {}

    /** GET /api/shipments/{id}/exceptions */
    public function index(Shipment $shipment)
    {
        Gate::authorize('view', $shipment);

        return ExceptionResource::collection($shipment->exceptions()->orderByDesc('detected_at')->get());
    }

    /** POST /api/shipments/{id}/exceptions -> 201 */
    public function store(StoreExceptionRequest $request, Shipment $shipment): JsonResponse
    {
        $exception = $this->exceptions->report($shipment, $request->validated(), $request->user());

        return (new ExceptionResource($exception))->response()->setStatusCode(201);
    }

    /** PATCH /api/exceptions/{id} */
    public function update(UpdateExceptionRequest $request, ShipmentException $exception): ExceptionResource
    {
        return new ExceptionResource($this->exceptions->update($exception, $request->validated(), $request->user()));
    }
}
