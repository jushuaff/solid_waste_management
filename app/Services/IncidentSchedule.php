<?php
namespace App\Services;

use App\Models\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Keep server-side incident/schedule validation consistent with the choices
 * displayed in the resident create and amendment forms.
 */
final class IncidentSchedule
{
    public static function validate(array $data, string $zoneId): void
    {
        $scheduleId = (string) ($data['schedule_id'] ?? '');
        if ($scheduleId === '') return;

        // Illegal dumping is not tied to a scheduled pickup.
        if (($data['incident_type'] ?? '') !== 'missed_collection') {
            throw ValidationException::withMessages([
                'schedule_id' => 'A collection schedule is only applicable to missed collection reports.',
            ]);
        }

        $schedule = Schedule::find($scheduleId);
        if (! $schedule || $schedule->publication_status !== 'published'
            || (string) $schedule->zone_id !== $zoneId
            || (string) $schedule->category_id !== (string) $data['category_id']) {
            throw ValidationException::withMessages([
                'schedule_id' => 'This schedule does not match your collection zone and waste category. Choose a matching schedule or leave it blank if unsure.',
            ]);
        }

        $date = Carbon::parse($data['incident_date']);
        if ((int) $schedule->weekday !== $date->dayOfWeek) {
            throw ValidationException::withMessages([
                'schedule_id' => 'The selected schedule does not run on the incident date. Check the scheduled collection day, or leave the schedule blank if unsure.',
            ]);
        }

        $day = $date->toDateString();
        if ((string) ($schedule->effective_from ?? '') > $day
            || ($schedule->effective_until && (string) $schedule->effective_until < $day)) {
            throw ValidationException::withMessages([
                'schedule_id' => 'The selected schedule was not effective on the incident date. Choose another schedule or leave it blank if unsure.',
            ]);
        }
    }
}
