<?php
namespace Tests\Feature;

use App\Models\{Notice, PickupInspection, Report, Schedule, ScheduleException};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

/** FR-06 / TC-06 */
final class LinisAlertsTest extends LinisTestCase
{
    private function alerts(string $type): int
    {
        return Notice::where('alert_key', 'regex', new \MongoDB\BSON\Regex('^linis:'.$type.':'))->count();
    }

    private function inspect($zone, Carbon $at, bool $segregated): void
    {
        PickupInspection::create(['zone_id' => (string) $zone->id, 'inspected_at' => $at, 'segregated' => $segregated, 'change_history' => []]);
    }

    public function test_red_purok_after_two_consecutive_weeks_below_60_percent(): void
    {
        $red = $this->zone('Purok Red'); $ok = $this->zone('Purok Fine');
        $admin = $this->user('admin');
        $thisWeek = now()->startOfWeek(Carbon::MONDAY);
        foreach ([2, 1] as $weeksAgo) {
            $day = $thisWeek->copy()->subWeeks($weeksAgo)->addDay()->setTime(9, 0);
            foreach ([true, false, false, false, false] as $i => $seg) $this->inspect($red, $day->copy()->addMinutes($i), $seg); // 20%
            foreach ([true, true, true, true, false] as $i => $seg) $this->inspect($ok, $day->copy()->addMinutes($i), $seg);  // 80%
        }
        Artisan::call('linis:check-alerts');
        $notices = Notice::where('alert_key', 'regex', new \MongoDB\BSON\Regex('^linis:red-two-weeks:'))->get();
        $this->assertCount(1, $notices, 'only the red purok alerts, once for the single admin');
        $this->assertSame((string) $admin->id, $notices[0]->recipient_user_id);
        $this->assertSame((string) $red->id, $notices[0]->zone_id);
        $this->assertStringContainsString('Purok Red', $notices[0]->title);
    }

    public function test_one_low_week_is_not_a_red_purok(): void
    {
        $zone = $this->zone(); $this->user('admin');
        $thisWeek = now()->startOfWeek(Carbon::MONDAY);
        $this->inspect($zone, $thisWeek->copy()->subWeeks(2)->addDay()->setTime(9, 0), false); // 0%
        $this->inspect($zone, $thisWeek->copy()->subWeek()->addDay()->setTime(9, 0), true);    // 100%
        Artisan::call('linis:check-alerts');
        $this->assertSame(0, $this->alerts('red-two-weeks'));
    }

    public function test_missed_collection_for_published_slot_without_inspection(): void
    {
        $zone = $this->zone(); $this->user('admin');
        $missedDay = now()->subDays(2)->startOfDay();
        $loggedDay = now()->subDays(3)->startOfDay();
        $cancelledDay = now()->subDays(4)->startOfDay();
        $make = fn (Carbon $d) => Schedule::create(['zone_id' => (string) $zone->id, 'category_id' => (string) $this->category()->id,
            'weekday' => $d->dayOfWeek, 'start_time' => '07:00', 'end_time' => '09:00', 'collection_method' => 'curbside',
            'effective_from' => now()->subMonth()->toDateString(), 'effective_until' => null, 'publication_status' => 'published']);
        $missed = $make($missedDay);
        $make($loggedDay);
        $cancelled = $make($cancelledDay);
        $this->inspect($zone, $loggedDay->copy()->setTime(8, 0), true);
        ScheduleException::create(['schedule_id' => (string) $cancelled->id, 'affected_date' => $cancelledDay->toDateString(),
            'action' => 'cancel', 'reason' => 'Holiday', 'publication_status' => 'published']);
        // Unpublished schedules never alert.
        Schedule::create(['zone_id' => (string) $zone->id, 'category_id' => (string) $this->category()->id, 'weekday' => now()->subDays(5)->dayOfWeek,
            'start_time' => '07:00', 'end_time' => '09:00', 'effective_from' => now()->subMonth()->toDateString(), 'publication_status' => 'draft']);

        Artisan::call('linis:check-alerts');
        $keys = Notice::where('alert_key', 'regex', new \MongoDB\BSON\Regex('^linis:missed:'))->pluck('alert_key')->all();
        $this->assertCount(1, $keys, implode(', ', $keys));
        $this->assertStringContainsString((string) $missed->id.':'.$missedDay->toDateString(), $keys[0]);
    }

    public function test_unresolved_report_after_48_hours_is_escalated_and_notifies_admin(): void
    {
        $zone = $this->zone(); $admin = $this->user('admin'); $resident = $this->user('resident', $zone);
        $base = ['resident_id' => (string) $resident->id, 'zone_id' => (string) $zone->id, 'category_id' => (string) $this->category()->id,
            'incident_type' => 'missed_collection', 'incident_date' => now()->subDays(3)->toDateString(), 'location' => 'x', 'description' => 'x'];
        $old = Report::create($base + ['tracking_id' => 'T-OLD', 'current_status' => 'Under Review', 'submitted_at' => now()->subHours(49)]);
        $fresh = Report::create($base + ['tracking_id' => 'T-NEW', 'current_status' => 'Under Review', 'submitted_at' => now()->subHours(47)]);
        $done = Report::create($base + ['tracking_id' => 'T-DONE', 'current_status' => 'Resolved', 'submitted_at' => now()->subHours(90)]);

        Artisan::call('linis:check-alerts');

        $this->assertNotNull($old->fresh()->escalated_at);
        $this->assertSame('BESWMC Chair', $old->fresh()->escalated_to);
        $this->assertNull($fresh->fresh()->escalated_at);
        $this->assertNull($done->fresh()->escalated_at);
        $notice = Notice::where('recipient_user_id', (string) $admin->id)->where('report_id', (string) $old->id)->first();
        $this->assertNotNull($notice);
        $this->assertStringContainsString('BESWMC', $notice->title);
        $this->assertSame(0, Notice::where('report_id', (string) $old->id)->where('recipient_user_id', (string) $resident->id)
            ->where('alert_key', 'exists', true)->count(), 'residents do not receive staff escalation alerts');
    }

    public function test_reruns_never_duplicate_alerts(): void
    {
        $this->test_missed_collection_for_published_slot_without_inspection();
        $before = Notice::count();
        Artisan::call('linis:check-alerts');
        Artisan::call('linis:check-alerts');
        $this->assertSame($before, Notice::count());
    }

    public function test_run_checks_button_is_admin_only(): void
    {
        $zone = $this->zone();
        $this->actingAs($this->user('admin'))->post('/linis/alerts/run')->assertRedirect('/notifications');
        $this->actingAs($this->user('eco_aide', $zone))->post('/linis/alerts/run')->assertForbidden();
        $this->actingAs($this->user('resident', $zone))->post('/linis/alerts/run')->assertForbidden();
    }
}
