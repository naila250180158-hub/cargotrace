<?php

namespace App\Services;

use App\Enums\Severity;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use Carbon\CarbonInterface;

/**
 * ETA / delay rule - deterministic, no AI.
 *
 *  delay = (reference arrival) - (expected arrival), in hours
 *    reference arrival:
 *      DELIVERED  -> delivered_at                       (basis "delivered")
 *      otherwise  -> estimated_arrival_at; if the expected time has already
 *                    passed and the shipment is not there yet, "now"
 *                    (basis "estimated" / "overdue")
 *  severity (thresholds from config/cargotrace.php, i.e. .env):
 *      delay <= 0                -> not delayed
 *      0 < delay <= low_max      -> LOW
 *      low_max < delay <= high   -> MEDIUM
 *      delay > high              -> HIGH
 */
class EtaService
{
    public function __construct(
        private ?float $lowMaxHours = null,
        private ?float $highThresholdHours = null,
    ) {
        $this->lowMaxHours ??= (float) config('cargotrace.delay.low_max_hours');
        $this->highThresholdHours ??= (float) config('cargotrace.delay.high_threshold_hours');
    }

    /**
     * @return array{
     *   is_delayed: bool, delay_minutes: int, delay_hours: float, severity: ?Severity,
     *   basis: string, reason: string, values: array<string, mixed>
     * }
     */
    public function evaluate(Shipment $shipment, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $expected = $shipment->expected_arrival_at;
        $status = $shipment->current_status;

        if ($status === ShipmentStatus::Cancelled) {
            return $this->result(false, 0, null, 'cancelled', 'Shipment is cancelled; no delay applies.', $expected, $expected);
        }

        if ($status === ShipmentStatus::Delivered && $shipment->delivered_at) {
            $reference = $shipment->delivered_at;
            $basis = 'delivered';
        } else {
            $reference = $shipment->estimated_arrival_at ?? $expected;
            $basis = 'estimated';
            if ($now->getTimestamp() > $expected->getTimestamp() && $now->getTimestamp() > $reference->getTimestamp()) {
                $reference = $now;
                $basis = 'overdue';
            }
        }

        $minutes = max(0, (int) floor(($reference->getTimestamp() - $expected->getTimestamp()) / 60));
        $severity = $this->severityForMinutes($minutes);

        return $this->result($minutes > 0, $minutes, $severity, $basis, $this->reason($minutes, $severity, $basis), $expected, $reference);
    }

    public function severityForMinutes(int $minutes): ?Severity
    {
        if ($minutes <= 0) {
            return null;
        }
        $hours = $minutes / 60;

        return match (true) {
            $hours <= $this->lowMaxHours => Severity::Low,
            $hours <= $this->highThresholdHours => Severity::Medium,
            default => Severity::High,
        };
    }

    /** Delivered on or before the expected arrival? (null if not delivered yet) */
    public function deliveredOnTime(Shipment $shipment): ?bool
    {
        if ($shipment->current_status !== ShipmentStatus::Delivered || ! $shipment->delivered_at) {
            return null;
        }

        return $shipment->delivered_at->getTimestamp() <= $shipment->expected_arrival_at->getTimestamp();
    }

    private function reason(int $minutes, ?Severity $severity, string $basis): string
    {
        if ($minutes <= 0) {
            return $basis === 'delivered'
                ? __('Terkirim tepat waktu atau lebih cepat dari estimasi tiba.')
                : __('Perkiraan tiba tidak melewati estimasi tiba.');
        }

        $source = match ($basis) {
            'delivered' => __('terkirim'),
            'overdue' => __('belum tiba dan sudah melewati estimasi tiba selama'),
            default => __('diperkirakan tiba'),
        };

        return __('Pengiriman :source :h jam lebih lambat dari estimasi → :sev (LOW ≤ :low jam, MEDIUM ≤ :high jam, HIGH di atasnya).', [
            'source' => $source,
            'h' => round($minutes / 60, 1),
            'sev' => $severity?->value,
            'low' => $this->lowMaxHours,
            'high' => $this->highThresholdHours,
        ]);
    }

    private function result(bool $delayed, int $minutes, ?Severity $severity, string $basis, string $reason, CarbonInterface $expected, CarbonInterface $reference): array
    {
        return [
            'is_delayed' => $delayed,
            'delay_minutes' => $minutes,
            'delay_hours' => round($minutes / 60, 1),
            'severity' => $severity,
            'basis' => $basis,
            'reason' => $reason,
            'values' => [
                'expected_arrival_at' => $expected->toIso8601String(),
                'reference_arrival_at' => $reference->toIso8601String(),
                'low_max_hours' => $this->lowMaxHours,
                'high_threshold_hours' => $this->highThresholdHours,
            ],
        ];
    }
}
