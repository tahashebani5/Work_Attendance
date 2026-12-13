<?php

namespace Tests\Unit;

use App\Services\OfflineClock;
use App\Support\ServerClock;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class OfflineClockTest extends TestCase
{
    private const USER = 5;

    private CarbonImmutable $received;

    protected function setUp(): void
    {
        parent::setUp();
        $this->received = CarbonImmutable::parse('2026-12-14 09:10:00');
    }

    /** Captured at elapsed 1,000,000 ms and synced at 1,600,000 ms in the same boot: 10 minutes before receipt. */
    private function clock(array $overrides = []): array
    {
        return array_merge([
            'event_elapsed_ms' => 1_000_000,
            'event_boot_id' => '7',
            'sync_elapsed_ms' => 1_600_000,
            'sync_boot_id' => '7',
            'device_wall_time' => '2026-12-14 09:00:00',
            'auto_time_enabled' => true,
            'gps_fix_utc_ms' => null,
            'gps_fix_elapsed_ms' => null,
            'anchor' => null,
        ], $overrides);
    }

    private function anchor(string $serverTime, int $elapsed, string $bootId, ?string $token = null): array
    {
        $time = CarbonImmutable::parse($serverTime)->toIso8601String();

        return ['server_time' => $time, 'token' => $token ?? ServerClock::sign($time, self::USER), 'elapsed_ms' => $elapsed, 'boot_id' => $bootId];
    }

    /** A GPS fix taken $msBefore the event, whose satellite time was $utc. */
    private function gps(string $utc, int $msBefore = 60_000): array
    {
        return ['gps_fix_utc_ms' => CarbonImmutable::parse($utc)->getTimestampMs(), 'gps_fix_elapsed_ms' => 1_000_000 - $msBefore];
    }

    private function resolve(array $clock): array
    {
        return app(OfflineClock::class)->resolve($clock, $this->received, self::USER);
    }

    public function test_same_boot_uses_receipt_minus_elapsed(): void
    {
        $r = $this->resolve($this->clock());

        $this->assertSame('2026-12-14 09:00:00', $r['at']->toDateTimeString());
        $this->assertSame('same_boot', $r['source']);
        $this->assertSame([], $r['flags']);
        $this->assertSame([], $r['notes']);
    }

    public function test_phone_clock_change_does_not_move_the_time(): void
    {
        $r = $this->resolve($this->clock(['device_wall_time' => '2026-12-14 11:00:00']));

        $this->assertSame('2026-12-14 09:00:00', $r['at']->toDateTimeString());
        $this->assertSame(7200, $r['phone_offset']);
        $this->assertSame(['phone_clock_changed'], $r['notes']);
        $this->assertSame([], $r['flags']);
    }

    public function test_auto_time_off_is_a_note_only(): void
    {
        $r = $this->resolve($this->clock(['auto_time_enabled' => false]));

        $this->assertContains('auto_time_off', $r['notes']);
        $this->assertSame([], $r['flags']);
        $this->assertSame('2026-12-14 09:00:00', $r['at']->toDateTimeString());
    }

    public function test_gps_time_agrees(): void
    {
        $r = $this->resolve($this->clock($this->gps('2026-12-14 08:59:00')));

        $this->assertSame(0, $r['gps_offset']);
        $this->assertSame([], $r['flags']);
    }

    public function test_gps_time_mismatch_flags_for_review(): void
    {
        $r = $this->resolve($this->clock($this->gps('2026-12-14 08:49:00')));

        $this->assertSame(600, $r['gps_offset']);
        $this->assertContains('gps_time_mismatch', $r['flags']);
    }

    public function test_old_or_missing_gps_fix_is_ignored(): void
    {
        $old = $this->resolve($this->clock($this->gps('2026-12-14 08:00:00', 700_000)));
        $this->assertNull($old['gps_offset']);
        $this->assertNotContains('gps_time_mismatch', $old['flags']);

        $none = $this->resolve($this->clock());
        $this->assertNull($none['gps_offset']);
        $this->assertNull($none['gps_at']);
    }

    public function test_gps_time_suggested_when_time_unverified(): void
    {
        $r = $this->resolve($this->clock(['sync_boot_id' => '8'] + $this->gps('2026-12-14 08:59:00')));

        $this->assertNull($r['at']);
        $this->assertContains('time_unverified', $r['flags']);
        $this->assertSame('2026-12-14 09:00:00', $r['gps_at']->toDateTimeString());
    }

    public function test_reboot_with_valid_anchor_uses_anchor(): void
    {
        $r = $this->resolve($this->clock([
            'sync_boot_id' => '8',
            'event_elapsed_ms' => 2_300_000,
            'anchor' => $this->anchor('2026-12-14 08:30:00', 500_000, '7'),
        ]));

        $this->assertSame('2026-12-14 09:00:00', $r['at']->toDateTimeString());
        $this->assertSame('anchor', $r['source']);
        $this->assertSame([], $r['flags']);
    }

    public function test_reboot_without_anchor_is_unverified(): void
    {
        $r = $this->resolve($this->clock(['sync_boot_id' => '8']));

        $this->assertNull($r['at']);
        $this->assertContains('time_unverified', $r['flags']);
    }

    public function test_forged_anchor_is_ignored(): void
    {
        $r = $this->resolve($this->clock([
            'sync_boot_id' => '8',
            'event_elapsed_ms' => 2_300_000,
            'anchor' => $this->anchor('2026-12-14 08:30:00', 500_000, '7', token: str_repeat('0', 64)),
        ]));

        $this->assertNull($r['at']);
        $this->assertContains('anchor_invalid', $r['flags']);
        $this->assertContains('time_unverified', $r['flags']);
    }

    public function test_null_boot_ids_never_match(): void
    {
        $r = $this->resolve($this->clock(['event_boot_id' => null, 'sync_boot_id' => null]));

        $this->assertNull($r['at']);
        $this->assertContains('time_unverified', $r['flags']);
    }

    public function test_mismatch_and_range_flags(): void
    {
        // Same boot says 09:00:00; the anchor (08:56:40 + 500 s) says 09:05:00.
        $mismatch = $this->resolve($this->clock(['anchor' => $this->anchor('2026-12-14 08:56:40', 500_000, '7')]));
        $this->assertContains('clock_mismatch', $mismatch['flags']);
        $this->assertSame('same_boot', $mismatch['source']);

        // 80 hours before receipt: longer than offline_max_hours (72).
        $old = $this->resolve($this->clock(['sync_elapsed_ms' => 1_000_000 + 80 * 3_600_000]));
        $this->assertContains('time_out_of_range', $old['flags']);
    }
}
