<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCarrierRequest;
use App\Http\Resources\CarrierResource;
use App\Models\Carrier;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CarrierController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    /** GET /api/carriers (staff only) */
    public function index()
    {
        Gate::authorize('viewAny', Carrier::class);

        return CarrierResource::collection(Carrier::query()->orderBy('name')->paginate(50));
    }

    /** GET /api/carriers/{id} */
    public function show(Carrier $carrier): CarrierResource
    {
        Gate::authorize('view', $carrier);

        return new CarrierResource($carrier);
    }

    /** POST /api/carriers (administrator only) -> 201 */
    public function store(StoreCarrierRequest $request): JsonResponse
    {
        $model = Carrier::create($request->validated());
        $this->audit->log('carrier.created', $model, $request->user(), null, $model->only(['name', 'code']));

        return (new CarrierResource($model))->response()->setStatusCode(201);
    }
}
