<?php
namespace Tests\Feature;

use App\Support\Compliance;

/** FR-05 / TC-05 */
final class ComplianceBadgeTest extends LinisTestCase
{
    public function test_threshold_bands(): void
    {
        $this->assertSame('green', Compliance::band(100.0));
        $this->assertSame('green', Compliance::band(80.0));
        $this->assertSame('amber', Compliance::band(79.99));
        $this->assertSame('amber', Compliance::band(60.0));
        $this->assertSame('red', Compliance::band(59.99));
        $this->assertSame('red', Compliance::band(0.0));
        $this->assertSame('grey', Compliance::band(null));
    }

    public function test_dashboard_shows_a_badge_for_every_purok_including_80_percent(): void
    {
        $zones = ['Purok A' => [1, 1, 1, 1, 0], 'Purok B' => [1, 1, 1, 0, 0], 'Purok C' => [1, 0, 0, 0, 0], 'Purok D' => []];
        foreach ($zones as $name => $results) {
            $zone = $this->zone($name);
            foreach ($results as $i => $ok) {
                \App\Models\PickupInspection::create(['zone_id' => (string) $zone->id, 'inspected_at' => now()->startOfMonth()->addHours($i + 1), 'segregated' => (bool) $ok]);
            }
        }
        $this->actingAs($this->user('admin'))->get('/linis/dashboard')->assertOk()
            ->assertSee('badge compliance-badge green', false)->assertSee('80.00%')
            ->assertSee('badge compliance-badge amber', false)->assertSee('60.00%')
            ->assertSee('badge compliance-badge red', false)->assertSee('20.00%')
            ->assertSee('badge compliance-badge grey', false);
    }
}
