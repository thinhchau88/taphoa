<?php

namespace Tests\Unit\Shared;

use App\Shared\Support\BusinessTime;
use Tests\TestCase;

class BusinessTimeTest extends TestCase
{
    private BusinessTime $time;

    protected function setUp(): void
    {
        parent::setUp();

        $this->time = new BusinessTime('Asia/Ho_Chi_Minh');
    }

    public function test_application_time_zone_is_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('UTC', $this->time->now()->timezoneName);
        $this->assertSame('Asia/Ho_Chi_Minh', app(BusinessTime::class)->displayTimezone());
    }

    public function test_a_late_evening_utc_time_belongs_to_the_next_business_day(): void
    {
        // 18:30 UTC on 5 Dec is 01:30 on 6 Dec in Vietnam.
        $this->assertSame('2026-12-06', $this->time->businessDate('2026-12-05 18:30:00'));
        $this->assertSame('2026-12-05', $this->time->businessDate('2026-12-05 16:59:59'));
    }

    public function test_it_formats_for_display(): void
    {
        $this->assertSame('06/12/2026 01:30', $this->time->formatDateTime('2026-12-05 18:30:00'));
        $this->assertSame('06/12/2026', $this->time->formatDate('2026-12-05 18:30:00'));
        $this->assertSame('', $this->time->formatDateTime(null));
    }

    public function test_it_gives_the_utc_range_of_local_days(): void
    {
        [$from, $to] = $this->time->utcRangeForDates('2026-12-05', '2026-12-06');

        $this->assertSame('2026-12-04 17:00:00', $from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-06 17:00:00', $to->format('Y-m-d H:i:s'));
    }
}
