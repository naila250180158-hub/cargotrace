<?php

namespace App\Services;

use App\Enums\ExceptionStatus;
use App\Enums\ShipmentStatus;
use App\Models\Carrier;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\User;

/**
 * All dashboard numbers come from the database (no static values).
 * Customers get the same structure computed over their own shipments only.
 */
class DashboardService
{
    public function __construct(private EtaService $eta) {}

    /** @return array<string, mixed> */
    public function summary(User $user): array
    {
        $base = fn () => Shipment::query()->visibleTo($user);
        $active = fn () => $base()->where('current_status', '!=', ShipmentStatus::Cancelled->value);

        $total = $active()->count();
        $delayed = $active()->delayed()->count();

        $openExceptions = ShipmentException::query()->active()
            ->whereHas('shipment', fn ($q) => $q->visibleTo($user))->count();
        $withException = $active()->whereHas('exceptions')->count();

        $byStatus = [];
        foreach (ShipmentStatus::cases() as $status) {
            $byStatus[$status->value] = $base()->where('current_status', $status->value)->count();
        }

        $byCarrier = Carrier::query()
            ->withCount(['shipments' => fn ($q) => $q->visibleTo($user)])
            ->orderByDesc('shipments_count')->get()
            ->filter(fn ($c) => $c->shipments_count > 0)
            ->mapWithKeys(fn ($c) => [$c->name => $c->shipments_count])->all();

        return [
            'total_shipments' => $total,
            'in_transit' => $base()->where('current_status', ShipmentStatus::InTransit->value)->count(),
            'delivered' => $base()->where('current_status', ShipmentStatus::Delivered->value)->count(),
            'delayed' => $delayed,
            'open_exceptions' => $openExceptions,
            'delay_rate' => $total > 0 ? round($delayed / $total * 100, 1) : 0.0,
            'exception_rate' => $total > 0 ? round($withException / $total * 100, 1) : 0.0,
            'by_status' => $byStatus,
            'by_carrier' => $byCarrier,
            'kpi' => $this->kpi($user),
            'group' => config('cargotrace.group'),
        ];
    }

    /**
     * The three example KPIs from the brief; the group's own KPI is highlighted in the UI.
     *
     * @return array<string, mixed>
     */
    public function kpi(User $user): array
    {
        $delivered = Shipment::query()->visibleTo($user)
            ->where('current_status', ShipmentStatus::Delivered->value)->get();

        $onTime = $delivered->filter(fn ($s) => $this->eta->deliveredOnTime($s) === true)->count();
        $lateHours = $delivered->filter(fn ($s) => $this->eta->deliveredOnTime($s) === false)
            ->map(fn ($s) => ($s->delivered_at->getTimestamp() - $s->expected_arrival_at->getTimestamp()) / 3600);

        $resolved = ShipmentException::query()
            ->whereHas('shipment', fn ($q) => $q->visibleTo($user))
            ->where('status', ExceptionStatus::Resolved->value)->get()
            ->map(fn ($e) => $e->resolutionHours())->filter(fn ($h) => $h !== null);

        return [
            'on_time_delivery_rate' => $delivered->count() > 0 ? round($onTime / $delivered->count() * 100, 1) : null,
            'average_delay_hours' => $lateHours->isNotEmpty() ? round($lateHours->avg(), 1) : null,
            'exception_resolution_hours' => $resolved->isNotEmpty() ? round($resolved->avg(), 1) : null,
        ];
    }
}
