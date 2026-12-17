<?php

namespace Tests\Unit;

use App\Exceptions\BookingDomainException;
use App\Services\BookingService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class BookingServiceTest extends TestCase
{
    private BookingService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new BookingService();
    }

    #[Test]
    public function it_allows_non_overlapping_schedule_in_empty_slot(): void
    {
        $existingStart = Carbon::parse('2026-11-18 08:00:00');
        $existingEnd   = Carbon::parse('2026-11-18 10:00:00');

        $newStart = Carbon::parse('2026-11-18 13:00:00');
        $newEnd   = Carbon::parse('2026-11-18 16:00:00');

        $this->assertFalse(
            $this->service->hasTimeOverlap($newStart, $newEnd, $existingStart, $existingEnd)
        );
    }

    #[Test]
    public function it_detects_full_schedule_overlap(): void
    {
        $existingStart = Carbon::parse('2026-11-18 10:00:00');
        $existingEnd   = Carbon::parse('2026-11-18 12:00:00');

        $this->assertTrue(
            $this->service->hasTimeOverlap(
                Carbon::parse('2026-11-18 10:00:00'),
                Carbon::parse('2026-11-18 12:00:00'),
                $existingStart,
                $existingEnd
            )
        );

        $this->assertTrue(
            $this->service->hasTimeOverlap(
                Carbon::parse('2026-11-18 09:00:00'),
                Carbon::parse('2026-11-18 14:00:00'),
                $existingStart,
                $existingEnd
            )
        );
    }

    #[Test]
    public function it_detects_partial_overlap_at_start_and_end(): void
    {
        $existingStart = Carbon::parse('2026-11-18 10:00:00');
        $existingEnd   = Carbon::parse('2026-11-18 12:00:00');

        $this->assertTrue(
            $this->service->hasTimeOverlap(
                Carbon::parse('2026-11-18 09:00:00'),
                Carbon::parse('2026-11-18 11:00:00'),
                $existingStart,
                $existingEnd
            )
        );

        $this->assertTrue(
            $this->service->hasTimeOverlap(
                Carbon::parse('2026-11-18 11:30:00'),
                Carbon::parse('2026-11-18 14:00:00'),
                $existingStart,
                $existingEnd
            )
        );
    }

    #[Test]
    public function it_allows_back_to_back_adjacent_schedules_at_exact_boundary(): void
    {
        $existingStart = Carbon::parse('2026-11-18 10:00:00');
        $existingEnd   = Carbon::parse('2026-11-18 12:00:00');

        $this->assertFalse(
            $this->service->hasTimeOverlap(
                Carbon::parse('2026-11-18 12:00:00'),
                Carbon::parse('2026-11-18 14:00:00'),
                $existingStart,
                $existingEnd
            )
        );

        $this->assertFalse(
            $this->service->hasTimeOverlap(
                Carbon::parse('2026-11-18 08:00:00'),
                Carbon::parse('2026-11-18 10:00:00'),
                $existingStart,
                $existingEnd
            )
        );
    }

    #[Test]
    public function it_rejects_schedule_when_end_time_is_less_than_or_equal_to_start_time(): void
    {
        $referenceNow = Carbon::parse('2026-11-17 08:00:00');

        try {
            $this->service->validateScheduleWindow(
                Carbon::parse('2026-11-18 10:00:00'),
                Carbon::parse('2026-11-18 10:00:00'),
                $referenceNow
            );
            $this->fail('Seharusnya melempar BookingDomainException untuk jam selesai == jam mulai.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('lebih akhir', $e->getMessage());
        }

        $this->expectException(BookingDomainException::class);
        $this->service->validateScheduleWindow(
            Carbon::parse('2026-11-18 14:00:00'),
            Carbon::parse('2026-11-18 11:00:00'),
            $referenceNow
        );
    }

    #[Test]
    public function it_calculates_vehicle_utilization_percentage_accurately(): void
    {
        $this->assertSame(0.0, $this->service->calculateUtilizationPercentage(0.0, 220.0));
        $this->assertSame(25.0, $this->service->calculateUtilizationPercentage(55.0, 220.0));
        $this->assertSame(2.27, $this->service->calculateUtilizationPercentage(5.0, 220.0));

        $this->expectException(BookingDomainException::class);
        $this->service->calculateUtilizationPercentage(-4.0, 220.0);
    }

    #[Test]
    public function it_enforces_second_level_precision_on_operational_hours(): void
    {
        $referenceNow = Carbon::parse('2026-11-17 06:00:00');

        // Exact opening and closing boundaries are allowed
        $this->service->validateScheduleWindow(
            Carbon::parse('2026-11-17 07:00:00'),
            Carbon::parse('2026-11-17 20:00:00'),
            $referenceNow
        );
        $this->addToAssertionCount(1);

        // 20:00:30 must be rejected despite minute === 0
        try {
            $this->service->validateScheduleWindow(
                Carbon::parse('2026-11-17 18:00:00'),
                Carbon::parse('2026-11-17 20:00:30'),
                $referenceNow
            );
            $this->fail('Seharusnya menolak waktu selesai 20:00:30.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('07:00 - 20:00', $e->getMessage());
        }

        // 06:59:59 must be rejected
        $this->expectException(BookingDomainException::class);
        $this->service->validateScheduleWindow(
            Carbon::parse('2026-11-17 06:59:59'),
            Carbon::parse('2026-11-17 09:00:00'),
            $referenceNow
        );
    }
}
