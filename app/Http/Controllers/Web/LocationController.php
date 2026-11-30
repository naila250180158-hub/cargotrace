<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLocationRequest;
use App\Models\Location;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Administrator-only master data (routes are also protected by role middleware). */
class LocationController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index()
    {
        Gate::authorize('viewAny', Location::class);

        return view('locations.index', ['items' => Location::query()->orderBy('name')->paginate(15)]);
    }

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        $model = Location::create($request->validated());
        $this->audit->log('location.created', $model, $request->user(), null, $model->only(['name', 'code']));

        return redirect()->route('locations.index')->with('status', __('Lokasi dibuat.'));
    }

    public function edit(Location $location)
    {
        Gate::authorize('update', $location);

        return view('locations.edit', ['item' => $location]);
    }

    public function update(StoreLocationRequest $request, Location $location): RedirectResponse
    {
        $old = $location->only(array_keys($request->validated()));
        $location->update($request->validated());
        $this->audit->log('location.updated', $location, $request->user(), $old, $location->only(array_keys($old)));

        return redirect()->route('locations.index')->with('status', __('Lokasi diperbarui.'));
    }

    public function destroy(Request $request, Location $location): RedirectResponse
    {
        Gate::authorize('delete', $location);

        if ($location->used()) {
            return back()->withErrors(['delete' => __('Lokasi ini dipakai oleh pengiriman atau riwayat pelacakan sehingga tidak bisa dihapus.')]);
        }

        $this->audit->log('location.deleted', $location, $request->user(), $location->only(['name', 'code']), null);
        $location->delete();

        return redirect()->route('locations.index')->with('status', __('Lokasi dihapus.'));
    }
}
