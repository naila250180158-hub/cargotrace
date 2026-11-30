<?php

namespace Tests\Unit;

use App\Enums\Severity;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Services\EtaService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The delay rule, tested without a database (shipments are built in memory). */
class EtaServiceTest extends TestCase
{
    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = CarbonImmutable::parse('2026-06-01 12:00:00');
    }

    private function inTransit(float $etaLateHours, ?CarbonImmutable $expected = null): Shipment
    {
        $expected ??= $this->now->addDays(5);

        return (new Shipment)->forceFill([
            'current_status' => ShipmentStatus::InTransit,
            'expected_arrival_at' => $expected,
            'estimated_arrival_at' => $expected->addMinutes((int) round($etaLateHours * 60)),
        ]);
    }

    public function test_on_time_when_eta_equals_expected(): void
    {
        $r = (new EtaService(6, 12))->evaluate($this->inTransit(0), $this->now);

        $this->assertFalse($r['is_delayed']);
        $this->assertNull($r['severity']);
        $this->assertSame(0, $r['delay_minutes']);
    }

    public function test_early_eta_is_not_a_delay(): void
    {
        $r = (new EtaService(6, 12))->evaluate($this->inTransit(-3), $this->now);

        $this->assertFalse($r['is_delayed']);
    }

    #[DataProvider('boundaries')]
    public function test_severity_boundaries(float $lateHours, ?Severity $expected): void
    {
        $r = (new EtaService(6, 12))->evaluate($this->inTransit($lateHours), $this->now);

        $this->assertSame($expected, $r['severity']);
        $this->assertSame($expected !== null, $r['is_delayed']);
    }

    public static function boundaries(): array
    {
        return [
            '1 minute late is LOW' => [1 / 60, Severity::Low],
            '3 h is LOW' => [3, Severity::Low],
            'exactly 6 h is still LOW' => [6, Severity::Low],
            '6 h 1 min is MEDIUM' => [6 + 1 / 60, Severity::Medium],
            'exactly 12 h is still MEDIUM' => [12, Severity::Medium],
            '12 h 1 min is HIGH' => [12 + 1 / 60, Severity::High],
            '48 h is HIGH' => [48, Severity::High],
        ];
    }

    public function test_threshold_is_configurable_per_group(): void
    {
        $groupB = new EtaService(6, 18);   // Group B: 18 hours
        $groupC = new EtaService(12, 24);  // Group C: 24 hours

        $this->assertSame(Severity::Medium, $groupB->evaluate($this->inTransit(15), $this->now)['severity']);
        $this->assertSame(Severity::High, (new EtaService(6, 12))->evaluate($this->inTransit(15), $this->now)['severity']);
        $this->assertSame(Severity::Low, $groupC->evaluate($this->inTransit(10), $this->now)['severity']);
    }

    public function test_thresholds_follow_the_env_configuration_by_default(): void
    {
        config(['cargotrace.delay.low_max_hours' => 2, 'cargotrace.delay.high_threshold_hours' => 4]);

        $r = app(EtaService::class)->evaluate($this->inTransit(5), $this->now);

        $this->assertSame(Severity::High, $r['severity']);
        $this->assertSame(2.0, $r['values']['low_max_hours']);
        $this->assertSame(4.0, $r['values']['high_threshold_hours']);
    }

    public function test_result_explains_reason_and_values(): void
    {
        $r = (new EtaService(6, 12))->evaluate($this->inTransit(9), $this->now);

        $this->assertSame(9.0, $r['delay_hours']);
        $this->assertStringContainsString('MEDIUM', $r['reason']);
        $this->assertStringContainsString('9', $r['reason']);
        $this->assertSame('estimated', $r['basis']);
    }

    public function test_overdue_shipment_counts_time_since_the_expected_arrival(): void
    {
        $expected = $this->now->subHours(26);                       // promise passed 26 h ago
        $r = (new EtaService(6, 12))->evaluate($this->inTransit(0, $expected), $this->now);

        $this->assertTrue($r['is_delayed']);
        $this->assertSame('overdue', $r['basis']);
        $this->assertSame(26.0, $r['delay_hours']);
        $this->assertSame(Severity::High, $r['severity']);
    }

    public function test_delivered_late_uses_the_delivery_time(): void
    {
        $expected = $this->now->subDays(3);
        $s = (new Shipment)->forceFill([
            'current_status' => ShipmentStatus::Delivered,
            'expected_arrival_at' => $expected,
            'estimated_arrival_at' => $expected,
            'delivered_at' => $expected->addHours(8),
        ]);

        $r = (new EtaService(6, 12))->evaluate($s, $this->now);

        $this->assertSame('delivered', $r['basis']);
        $this->assertSame(Severity::Medium, $r['severity']);
        $this->assertFalse((new EtaService)->deliveredOnTime($s));
    }

    public function test_delivered_early_is_on_time(): void
    {
        $expected = $this->now->subDays(3);
        $s = (new Shipment)->forceFill([
            'current_status' => ShipmentStatus::Delivered,
            'expected_arrival_at' => $expected,
            'estimated_arrival_at' => $expected,
            'delivered_at' => $expected->subHours(5),
        ]);

        $this->assertFalse((new EtaService(6, 12))->evaluate($s, $this->now)['is_delayed']);
        $this->assertTrue((new EtaService)->deliveredOnTime($s));
    }

    public function test_cancelled_shipments_are_never_delayed(): void
    {
        $s = $this->inTransit(40)->forceFill(['current_status' => ShipmentStatus::Cancelled]);

        $r = (new EtaService(6, 12))->evaluate($s, $this->now);

        $this->assertFalse($r['is_delayed']);
        $this->assertSame('cancelled', $r['basis']);
    }
}
