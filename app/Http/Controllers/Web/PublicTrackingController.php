<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\EtaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public tracking portal: anyone with a shipment number can see its progress.
 * Only non-sensitive data is exposed (no customer, no money, no notes, no staff names).
 */
class PublicTrackingController extends Controller
{
    public function index(Request $request, EtaService $eta)
    {
        $data = $request->validate(['number' => ['nullable', 'string', 'max:30']]);
        $number = strtoupper(trim($data['number'] ?? ''));

        $shipment = null;
        if ($number !== '') {
            $shipment = Shipment::with(['origin', 'destination', 'carrier'])->where('shipment_number', $number)->first();
        }

        return view('track.index', [
            'number' => $number,
            'shipment' => $shipment,
            'notFound' => $number !== '' && $shipment === null,
            'delay' => $shipment ? $eta->evaluate($shipment) : null,
            'events' => $shipment ? $shipment->trackingEvents()->orderBy('occurred_at')->get() : collect(),
        ]);
    }

    public function mapData(string $number): JsonResponse
    {
        $shipment = Shipment::with(['origin', 'destination'])->where('shipment_number', strtoupper(trim($number)))->first();
        if (! $shipment) {
            return response()->json(['success' => false, 'message' => 'Shipment not found.'], 404);
        }

        $points = $shipment->trackingEvents()->whereNotNull('latitude')->whereNotNull('longitude')->orderBy('occurred_at')->get()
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
}
