<?php

namespace Tests\Unit;

use App\Exceptions\BookingDomainException;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Services\BookingService;
use App\Services\ReportingService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EnterpriseFleetServiceTest extends TestCase
{
    private BookingService $bookingService;
    private ReportingService $reportingService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reportingService = new ReportingService();
        $this->bookingService = new BookingService($this->reportingService);
    }

    #[Test]
    public function it_requires_single_stage_approval_for_same_day_booking_up_to_six_hours(): void
    {
        $this->assertFalse(
            $this->bookingService->requiresDivisionHeadApproval(
                Carbon::parse('2026-12-10 08:00:00'),
                Carbon::parse('2026-12-10 14:00:00')
            )
        );

        $this->assertFalse(
            $this->bookingService->requiresDivisionHeadApproval(
                Carbon::parse('2026-12-10 09:00:00'),
                Carbon::parse('2026-12-10 12:30:00')
            )
        );
    }

    #[Test]
    public function it_requires_division_head_approval_when_duration_exceeds_six_hours_or_spans_multiple_days(): void
    {
        $this->assertTrue(
            $this->bookingService->requiresDivisionHeadApproval(
                Carbon::parse('2026-12-10 08:00:00'),
                Carbon::parse('2026-12-10 14:01:00')
            )
        );

        $this->assertTrue(
            $this->bookingService->requiresDivisionHeadApproval(
                Carbon::parse('2026-12-10 17:00:00'),
                Carbon::parse('2026-12-11 09:00:00')
            )
        );
    }

    #[Test]
    public function it_validates_driver_license_hierarchy_against_vehicle_types(): void
    {
        $this->assertTrue(
            $this->bookingService->isDriverLicenseCompatible(Driver::LICENSE_SIM_A, Vehicle::TYPE_MOBIL_DINAS)
        );
        $this->assertFalse(
            $this->bookingService->isDriverLicenseCompatible(Driver::LICENSE_SIM_A, Vehicle::TYPE_VAN_LOGISTIK)
        );
        $this->assertTrue(
            $this->bookingService->isDriverLicenseCompatible(Driver::LICENSE_SIM_B1, Vehicle::TYPE_VAN_LOGISTIK)
        );
        $this->assertTrue(
            $this->bookingService->isDriverLicenseCompatible(Driver::LICENSE_SIM_B2, Vehicle::TYPE_VAN_LOGISTIK)
        );
    }

    #[Test]
    public function it_calculates_cost_per_km_and_handles_zero_distance_and_negative_inputs_safely(): void
    {
        $this->assertSame(0.0, $this->bookingService->calculateCostPerKm(500000.0, 0));
        $this->assertSame(3500.0, $this->bookingService->calculateCostPerKm(350000.0, 100));
        $this->assertSame(2727.27, $this->bookingService->calculateCostPerKm(300000.0, 110));

        $this->expectException(BookingDomainException::class);
        $this->bookingService->calculateCostPerKm(-1000.0, 50);
    }

    #[Test]
    public function it_classifies_utilization_recommendation_badges_at_exact_boundaries(): void
    {
        $this->assertSame(
            ReportingService::RECOMMENDATION_RELOCATE,
            $this->bookingService->getUtilizationRecommendation(0.0)
        );
        $this->assertSame(
            ReportingService::RECOMMENDATION_RELOCATE,
            $this->bookingService->getUtilizationRecommendation(24.99)
        );
        $this->assertSame(
            ReportingService::RECOMMENDATION_OPTIMAL,
            $this->bookingService->getUtilizationRecommendation(25.0)
        );
        $this->assertSame(
            ReportingService::RECOMMENDATION_OPTIMAL,
            $this->bookingService->getUtilizationRecommendation(85.0)
        );
        $this->assertSame(
            ReportingService::RECOMMENDATION_ADD_UNIT,
            $this->bookingService->getUtilizationRecommendation(85.01)
        );
    }

    #[Test]
    public function it_sanitizes_csv_formula_injection_payloads(): void
    {
        $this->assertSame("'=SUM(A1:A5)", $this->reportingService->sanitizeCsvCell('=SUM(A1:A5)'));
        $this->assertSame("'+cmd|' /C calc'!A0", $this->reportingService->sanitizeCsvCell("+cmd|' /C calc'!A0"));
        $this->assertSame("'-10+20", $this->reportingService->sanitizeCsvCell('-10+20'));
        $this->assertSame("'@IMPORTXML()", $this->reportingService->sanitizeCsvCell('@IMPORTXML()'));
        $this->assertSame('B 1021 NLG', $this->reportingService->sanitizeCsvCell('B 1021 NLG'));
        $this->assertSame("' =1+1", $this->reportingService->sanitizeCsvCell(' =1+1'));
        $this->assertSame("'\n=1+1", $this->reportingService->sanitizeCsvCell("\n=1+1"));
        $this->assertSame("'\t+1", $this->reportingService->sanitizeCsvCell("\t+1"));
        $this->assertSame("'\r-1", $this->reportingService->sanitizeCsvCell("\r-1"));
        $this->assertSame("'\t=cmd|' /C calc'!A0", $this->reportingService->sanitizeCsvCell("\t=cmd|' /C calc'!A0"));
    }
}
