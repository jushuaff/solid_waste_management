<?php
namespace Tests\Feature;

use App\Models\{Report,Schedule,WasteCategory};
use Illuminate\Support\Carbon;

/**
 * Incident form regression: a selected schedule is not valid merely because
 * it exists and is published. It must match zone, category, and incident day.
 */
final class IncidentScheduleValidationTest extends LinisTestCase
{
    private function scheduleFor($zone, $category, ?int $weekday=null, array $extra=[]): Schedule
    {
        return Schedule::create(array_merge([
            'zone_id'=>(string)$zone->id,
            'category_id'=>(string)$category->id,
            'weekday'=>$weekday ?? now()->dayOfWeek,
            'start_time'=>'07:00',
            'end_time'=>'09:00',
            'collection_method'=>'curbside',
            'effective_from'=>now()->subMonth()->toDateString(),
            'effective_until'=>null,
            'publication_status'=>'published',
        ],$extra));
    }

    private function incidentFields($zone, $category, ?Schedule $schedule=null): array
    {
        return [
            'zone_id'=>(string)$zone->id,
            'category_id'=>(string)$category->id,
            'schedule_id'=>$schedule?(string)$schedule->id:'',
            'incident_type'=>'missed_collection',
            'incident_date'=>now()->toDateString(),
            'location'=>'Near Barangay Hall',
            'description'=>'Collection did not arrive on the listed day.',
            'privacy'=>'1',
        ];
    }

    public function test_report_rejects_a_published_schedule_for_a_different_waste_category(): void
    {
        $zone=$this->zone('Purok Pine');
        $resident=$this->user('resident',$zone);
        $residual=WasteCategory::where('national_type','residual')->firstOrFail();
        $recyclable=WasteCategory::where('national_type','recyclable')->firstOrFail();
        $schedule=$this->scheduleFor($zone,$residual);
        $this->actingAs($resident)->post(route('reports.store'),$this->incidentFields($zone,$recyclable,$schedule))
            ->assertSessionHasErrors('schedule_id');
        $this->assertSame(0,Report::count());
    }

    public function test_report_rejects_a_schedule_on_the_wrong_weekday(): void
    {
        $zone=$this->zone();
        $resident=$this->user('resident',$zone);
        $category=$this->category();
        $wrongDay=(now()->dayOfWeek+1)%7;
        $schedule=$this->scheduleFor($zone,$category,$wrongDay);
        $this->actingAs($resident)->post(route('reports.store'),$this->incidentFields($zone,$category,$schedule))
            ->assertSessionHasErrors('schedule_id');
        $this->assertSame(0,Report::count());
    }

    public function test_report_rejects_a_schedule_not_effective_on_the_incident_date(): void
    {
        $zone=$this->zone();
        $resident=$this->user('resident',$zone);
        $category=$this->category();
        $schedule=$this->scheduleFor($zone,$category,null,['effective_from'=>now()->addDays(7)->toDateString()]);
        $this->actingAs($resident)->post(route('reports.store'),$this->incidentFields($zone,$category,$schedule))
            ->assertSessionHasErrors('schedule_id');
    }

    public function test_matching_schedule_is_accepted_and_saved(): void
    {
        $zone=$this->zone();
        $resident=$this->user('resident',$zone);
        $category=$this->category();
        $schedule=$this->scheduleFor($zone,$category);
        $this->actingAs($resident)->post(route('reports.store'),$this->incidentFields($zone,$category,$schedule))
            ->assertRedirect();
        $this->assertSame(1,Report::count());
        $this->assertSame((string)$schedule->id,(string)Report::first()->schedule_id);
    }

    public function test_resident_can_report_without_schedule_if_unsure(): void
    {
        $zone=$this->zone();
        $resident=$this->user('resident',$zone);
        $category=$this->category();
        $this->actingAs($resident)->post(route('reports.store'),$this->incidentFields($zone,$category))
            ->assertRedirect();
        $this->assertSame(1,Report::count());
    }

    public function test_illegal_dumping_cannot_reference_a_collection_schedule(): void
    {
        $zone=$this->zone();
        $resident=$this->user('resident',$zone);
        $category=$this->category();
        $schedule=$this->scheduleFor($zone,$category);
        $payload=$this->incidentFields($zone,$category,$schedule);
        $payload['incident_type']='illegal_dumping';
        $payload['latitude']='16.4123';
        $payload['longitude']='120.5944';
        $this->actingAs($resident)->post(route('reports.store'),$payload)
            ->assertSessionHasErrors('schedule_id');
    }
}
