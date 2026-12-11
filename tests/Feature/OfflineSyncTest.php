<?php
namespace Tests\Feature;

use App\Models\PickupInspection;
use Illuminate\Support\Str;

/** NFR-01 / TC-09: offline entries sync exactly once. */
final class OfflineSyncTest extends LinisTestCase
{
    public function test_ten_offline_entries_sync_exactly_once_even_when_retried(): void
    {
        $zone = $this->zone();
        $eco = $this->user('eco_aide', $zone);
        $entries = [];
        for ($i = 0; $i < 10; $i++) {
            $entries[] = ['client_uuid' => (string) Str::uuid(), 'zone_id' => (string) $zone->id,
                'inspected_at' => now()->subMinutes(30 - $i)->format('Y-m-d\TH:i'), 'segregated' => $i % 3 ? '1' : '0',
                'note' => 'offline entry '.$i];
        }
        // First sync, then a retry of everything, then a second reconnect.
        foreach ([201, 200, 200] as $expected) {
            foreach ($entries as $entry) {
                $this->actingAs($eco)->postJson('/linis/inspections', $entry)
                    ->assertStatus($expected)
                    ->assertJson(['status' => $expected === 201 ? 'created' : 'duplicate', 'client_uuid' => $entry['client_uuid']]);
            }
        }
        $this->assertSame(10, PickupInspection::count());
        $this->assertSame(10, count(array_unique(PickupInspection::pluck('client_uuid')->all())));
    }

    public function test_unique_index_rejects_a_second_record_with_the_same_uuid(): void
    {
        $zone = $this->zone();
        $uuid = (string) Str::uuid();
        PickupInspection::create(['zone_id' => (string) $zone->id, 'inspected_at' => now(), 'segregated' => true, 'client_uuid' => $uuid]);
        $this->expectException(\Throwable::class);
        PickupInspection::create(['zone_id' => (string) $zone->id, 'inspected_at' => now(), 'segregated' => true, 'client_uuid' => $uuid]);
    }

    public function test_eco_aide_one_tap_buttons_save_immediately(): void
    {
        $zone = $this->zone();
        $eco = $this->user('eco_aide', $zone);
        $this->actingAs($eco)->get('/linis/inspections/create')->assertOk()
            ->assertSee('name="quick_segregated"', false)->assertSee('Not segregated');
        $this->actingAs($eco)->post('/linis/inspections', ['zone_id' => (string) $zone->id,
            'inspected_at' => now()->format('Y-m-d\TH:i'), 'segregated' => '1', 'quick_segregated' => '0'])
            ->assertRedirect('/linis/inspections');
        $this->assertFalse((bool) PickupInspection::first()->segregated, 'the tapped button wins');
        $this->actingAs($this->user('admin'))->get('/linis/inspections/create')->assertOk()
            ->assertDontSee('name="quick_segregated"', false);
    }
}
