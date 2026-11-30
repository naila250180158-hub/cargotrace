<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('view-audit-log');

        $logs = AuditLog::query()->with('actor')
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'like', $request->string('action')->limit(60)->toString().'%'))
            ->when($request->filled('entity_type'), fn ($q) => $q->where('entity_type', $request->string('entity_type')->limit(60)->toString()))
            ->latest('id')->paginate(25)->withQueryString();

        return view('audit.index', ['logs' => $logs]);
    }
}
