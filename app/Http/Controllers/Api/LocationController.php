<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLocationRequest;
use App\Http\Resources\LocationResource;
use App\Models\Location;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class LocationController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    /** GET /api/locations (staff only) */
    public function index()
    {
        Gate::authorize('viewAny', Location::class);

        return LocationResource::collection(Location::query()->orderBy('name')->paginate(50));
    }

    /** GET /api/locations/{id} */
    public function show(Location $location): LocationResource
    {
        Gate::authorize('view', $location);

        return new LocationResource($location);
    }

    /** POST /api/locations (administrator only) -> 201 */
    public function store(StoreLocationRequest $request): JsonResponse
    {
        $model = Location::create($request->validated());
        $this->audit->log('location.created', $model, $request->user(), null, $model->only(['name', 'code']));

        return (new LocationResource($model))->response()->setStatusCode(201);
    }
}
