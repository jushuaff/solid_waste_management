<?php
namespace Tests\Feature;

use App\Models\Report;

/** NFR-03 / TC-11: a resident cannot open another resident's report by URL. */
final class ReportAccessTest extends LinisTestCase
{
    public function test_resident_cannot_open_another_residents_report(): void
    {
        $zone = $this->zone();
        $owner = $this->user('resident', $zone);
        $other = $this->user('resident', $zone);
        $report = Report::create(['tracking_id' => 'SWM-TEST-1', 'resident_id' => (string) $owner->id, 'zone_id' => (string) $zone->id,
            'category_id' => (string) $this->category()->id, 'incident_type' => 'missed_collection', 'incident_date' => now()->toDateString(),
            'location' => 'x', 'description' => 'x', 'current_status' => 'Under Review', 'submitted_at' => now()]);

        $this->actingAs($owner)->get('/reports/'.$report->id)->assertOk()->assertSee('SWM-TEST-1');
        foreach (['', '/print', '/edit', '/evidence'] as $suffix) {
            $status = $this->actingAs($other)->get('/reports/'.$report->id.$suffix)->getStatusCode();
            $this->assertContains($status, [403, 404], "/reports/{id}$suffix returned $status");
        }
        $this->actingAs($other)->get('/reports')->assertOk()->assertDontSee('SWM-TEST-1');
    }
}
