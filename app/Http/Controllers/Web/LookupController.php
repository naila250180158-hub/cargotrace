<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\GeocodingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    /** GET /geocode?q=Rotterdam - used by the location form (fetch API). */
    public function geocode(Request $request, GeocodingService $geocoding): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'min:3', 'max:150']]);

        return response()->json($geocoding->search($request->string('q')->toString()));
    }
}
