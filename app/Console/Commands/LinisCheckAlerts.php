<?php
namespace App\Console\Commands;

use App\Models\{Notice, PickupInspection, Report, Role, Schedule, ScheduleException, User, Zone};
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use App\Support\MongoErrors;

/**
 * FR-06 automated LINIS alerts. Each alert has a stable alert_key per
 * condition, period and recipient, so reruns (hourly schedule or the admin
 * "Run checks" button) never duplicate a notification.
 */
class LinisCheckAlerts extends Command
{
    protected $signature='linis:check-alerts {--dry-run : Calculate alerts without storing notifications}';
    protected $description='Issue LINIS alerts: red puroks (2 weeks below threshold), missed scheduled collections, and unresolved reports escalated after 48 hours.';

    /** How many past days of published schedule slots are checked for a missed pickup. */
    public const MISSED_LOOKBACK_DAYS=7;
    public const ESCALATION_HOURS=48;
    public const ESCALATED_TO='BESWMC Chair';

    /** @var array<string,int> */
    public array $counts=['unresolved'=>0,'red_purok'=>0,'missed_collection'=>0];

    public function handle(): int
    {
        $dry=(bool)$this->option('dry-run');
        $this->unresolvedReports($dry);
        $this->redPuroks($dry);
        $this->missedCollections($dry);
        $total=array_sum($this->counts);
        $this->info(($dry?'Potential':'New').' notifications: '.$total.
            ' (unresolved reports: '.$this->counts['unresolved'].
            ', red puroks: '.$this->counts['red_purok'].
            ', missed collections: '.$this->counts['missed_collection'].')');
        return self::SUCCESS;
    }

    /** c. Reports still open 48 hours after submission: notify staff and mark escalated to the BESWMC chair. */
    private function unresolvedReports(bool $dry): void
    {
        $cutoff=now()->subHours(self::ESCALATION_HOURS);
        $open=['Submitted','Under Review','Verified','Assigned','In Progress','Exception'];
        $unresolved=Report::whereIn('current_status',$open)->whereNull('archived_at')
            ->where('submitted_at','<=',$cutoff)->limit(2000)->get();

        foreach($unresolved as $report){
            if(!$dry && !$report->escalated_at){
                $report->escalated_at=now();
                $report->escalated_to=self::ESCALATED_TO;
                $report->save();
            }
            // Key kept from the earlier version so already-notified staff are not alerted twice.
            $key='linis:overdue:'.(string)$report->id;
            foreach($this->staffForZone((string)$report->zone_id) as $recipient){
                $this->counts['unresolved']+=$this->noticeOnce($key.':'.(string)$recipient->id,$recipient,
                    'Unresolved report escalated to '.self::ESCALATED_TO,
                    'Report '.$report->tracking_id.' ('.$report->current_status.') is still not resolved '.
                    self::ESCALATION_HOURS.' hours after submission and has been escalated to the '.self::ESCALATED_TO.'.',
                    (string)$report->id,null,$dry);
            }
        }
    }

    /** a. Red purok: compliance below the red threshold in both of the last two completed Monday–Sunday weeks. */
    private function redPuroks(bool $dry): void
    {
        $red=(float)config('swm.compliance.amber_min',60);
        $thisWeek=now()->startOfWeek(Carbon::MONDAY);
        $w2start=$thisWeek->copy()->subWeek();
        $w1start=$thisWeek->copy()->subWeeks(2);
        foreach(Zone::where('is_active',true)->get() as $zone){
            $id=(string)$zone->id;
            $rates=[];
            foreach([$w1start,$w2start] as $from){
                $until=$from->copy()->addWeek();
                $logs=PickupInspection::where('zone_id',$id)->whereNull('archived_at')
                    ->where('inspected_at','>=',$from)->where('inspected_at','<',$until)->get();
                $total=$logs->count();
                $passed=$logs->filter(fn($entry)=>(bool)$entry->segregated)->count();
                $rates[]=$total>0?100*$passed/$total:null;
            }
            if($rates[0]===null || $rates[1]===null || $rates[0]>=$red || $rates[1]>=$red) continue;
            $key='linis:red-two-weeks:'.$id.':'.$w2start->toDateString();
            foreach($this->staffForZone($id) as $recipient){
                $this->counts['red_purok']+=$this->noticeOnce($key.':'.(string)$recipient->id,$recipient,
                    'Red purok: '.$zone->name.' below '.rtrim(rtrim(number_format($red,2),'0'),'.').'% for 2 weeks',
                    $zone->name.' recorded '.number_format($rates[0],1).'% (week of '.$w1start->format('M j').') and '.
                    number_format($rates[1],1).'% (week of '.$w2start->format('M j').') segregation compliance. Review the underlying inspections.',
                    null,$id,$dry);
            }
        }
    }

    /**
     * b. Missed collection: a published schedule slot whose time window has ended
     * with no pickup inspection logged for that zone on that date. Published
     * cancellations skip the date; replacement pickups move it to the replacement date.
     */
    private function missedCollections(bool $dry): void
    {
        $today=now()->startOfDay();
        $first=$today->copy()->subDays(self::MISSED_LOOKBACK_DAYS);
        $days=config('swm.days');
        $schedules=Schedule::where('publication_status','published')->get();
        if($schedules->isEmpty())return;
        $exceptions=ScheduleException::whereIn('schedule_id',$schedules->map(fn($s)=>(string)$s->id)->all())
            ->where('publication_status','published')->get()
            ->groupBy(fn($e)=>(string)$e->schedule_id);
        $zones=Zone::where('is_active',true)->get()->keyBy(fn($z)=>(string)$z->id);

        foreach($schedules as $schedule){
            $zone=$zones->get((string)$schedule->zone_id);
            if(!$zone)continue;
            $scheduleExceptions=$exceptions->get((string)$schedule->id,collect());
            $slots=[];
            for($date=$first->copy();$date->lte($today);$date->addDay()){
                if((int)$date->dayOfWeek!==(int)$schedule->weekday)continue;
                $ymd=$date->toDateString();
                if($schedule->effective_from && (string)$schedule->effective_from>$ymd)continue;
                if($schedule->effective_until && (string)$schedule->effective_until<$ymd)continue;
                $exception=$scheduleExceptions->first(fn($e)=>(string)$e->affected_date===$ymd);
                if($exception && in_array($exception->action,['cancel','replacement'],true))continue;
                $end=$exception && $exception->action==='time_change' && $exception->replacement_end_time
                    ?$exception->replacement_end_time:$schedule->end_time;
                $slots[]=[$ymd,(string)$end];
            }
            // Replacement pickups count on their replacement date.
            foreach($scheduleExceptions as $exception){
                if($exception->action!=='replacement' || !$exception->replacement_date)continue;
                $ymd=(string)$exception->replacement_date;
                if($ymd<$first->toDateString() || $ymd>$today->toDateString())continue;
                $slots[]=[$ymd,(string)($exception->replacement_end_time?:$schedule->end_time)];
            }

            foreach($slots as [$ymd,$end]){
                $slotEnd=Carbon::parse($ymd.' '.($end!==''?$end:'23:59'));
                if($slotEnd->isFuture())continue;
                $dayStart=Carbon::parse($ymd)->startOfDay();
                $logged=PickupInspection::where('zone_id',(string)$zone->id)->whereNull('archived_at')
                    ->where('inspected_at','>=',$dayStart)->where('inspected_at','<',$dayStart->copy()->addDay())
                    ->exists();
                if($logged)continue;
                $label=($schedule->category?->local_label??'Collection').' · '.
                    ($days[(int)$schedule->weekday]??'').' '.$schedule->start_time.'–'.$end;
                $key='linis:missed:'.(string)$schedule->id.':'.$ymd;
                foreach($this->staffForZone((string)$zone->id) as $recipient){
                    $this->counts['missed_collection']+=$this->noticeOnce($key.':'.(string)$recipient->id,$recipient,
                        'Missed collection: '.$zone->name.' on '.Carbon::parse($ymd)->format('M j'),
                        'No pickup inspection was logged for the published slot '.$label.' in '.$zone->name.
                        ' on '.Carbon::parse($ymd)->format('l, F j, Y').'. Confirm whether the collection took place.',
                        null,(string)$zone->id,$dry);
                }
            }
        }
    }

    private function staffForZone(string $zoneId)
    {
        $roles=Role::whereIn('code',['superadmin','admin','coordinator'])->get()
            ->map(fn($role)=>(string)$role->id)->all();
        if(!$roles)return collect();
        return User::where('is_active',true)->whereIn('role_id',$roles)->get()
            ->filter(fn($user)=>in_array($user->role_code,['superadmin','admin'],true)
                || (string)$user->zone_id===$zoneId);
    }

    private function noticeOnce(string $key,User $recipient,string $title,string $message,?string $reportId,?string $zoneId,bool $dry):int
    {
        if(Notice::where('alert_key',$key)->exists())return 0;
        if(!$dry){
            try{
                Notice::create(['alert_key'=>$key,'recipient_user_id'=>(string)$recipient->id,
                    'report_id'=>$reportId,'zone_id'=>$zoneId,'title'=>$title,'message'=>$message,
                    'is_read'=>false,'created_at'=>now()]);
            }catch(\Throwable $e){
                // A concurrent run inserted the same alert first (unique alert_key index).
                if(MongoErrors::isDuplicateKey($e))return 0;
                throw $e;
            }
        }
        return 1;
    }
}
