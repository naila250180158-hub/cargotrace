<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCarrierRequest;
use App\Models\Carrier;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Administrator-only master data (routes are also protected by role middleware). */
class CarrierController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index()
    {
        Gate::authorize('viewAny', Carrier::class);

        return view('carriers.index', ['items' => Carrier::query()->orderBy('name')->paginate(15)]);
    }

    public function store(StoreCarrierRequest $request): RedirectResponse
    {
        $model = Carrier::create($request->validated());
        $this->audit->log('carrier.created', $model, $request->user(), null, $model->only(['name', 'code']));

        return redirect()->route('carriers.index')->with('status', __('Pengangkut dibuat.'));
    }

    public function edit(Carrier $carrier)
    {
        Gate::authorize('update', $carrier);

        return view('carriers.edit', ['item' => $carrier]);
    }

    public function update(StoreCarrierRequest $request, Carrier $carrier): RedirectResponse
    {
        $old = $carrier->only(array_keys($request->validated()));
        $carrier->update($request->validated());
        $this->audit->log('carrier.updated', $carrier, $request->user(), $old, $carrier->only(array_keys($old)));

        return redirect()->route('carriers.index')->with('status', __('Pengangkut diperbarui.'));
    }

    public function destroy(Request $request, Carrier $carrier): RedirectResponse
    {
        Gate::authorize('delete', $carrier);

        if ($carrier->shipments()->exists()) {
            return back()->withErrors(['delete' => __('Pengangkut ini dipakai oleh pengiriman. Nonaktifkan saja, jangan dihapus.')]);
        }

        $this->audit->log('carrier.deleted', $carrier, $request->user(), $carrier->only(['name', 'code']), null);
        $carrier->delete();

        return redirect()->route('carriers.index')->with('status', __('Pengangkut dihapus.'));
    }
}
