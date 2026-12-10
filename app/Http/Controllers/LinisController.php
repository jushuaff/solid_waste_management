<?php
namespace App\Http\Controllers;

use App\Models\{Household, PickupInspection, MrfWeighIn, Zone, WasteCategory, User};
use App\Services\{LinisMetrics,ReportPdf,NoticeService};
use App\Support\{MongoErrors,TableSorting};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LinisController extends Controller
{
    private const MODEL = ['households'=>Household::class, 'inspections'=>PickupInspection::class, 'weigh-ins'=>MrfWeighIn::class];

    private function model(string $module):string
    {
        abort_unless(isset(self::MODEL[$module]),404);
        return self::MODEL[$module];
    }

    private function authorizeModule(Request $request,string $module,bool $write=false):void
    {
        $role=$request->user()->role_code;
        $permitted=match($module) {
            'households'=>$write?['superadmin','admin','coordinator']:['superadmin','admin','coordinator','eco_aide','crew'],
            'inspections'=>['superadmin','admin','coordinator','eco_aide','crew'],
            'weigh-ins'=>['superadmin','admin','coordinator','eco_aide'],
            default=>[]
        };
        abort_unless(in_array($role,$permitted,true),403);
    }

    private function zoneScope(Request $request,$query)
    {
        $role=$request->user()->role_code;
        if(in_array($role,['eco_aide','crew'],true) ||
          ($role==='coordinator' && $request->user()->zone_id)) {
            abort_unless($request->user()->zone_id,403,'Assign a working zone to this staff account first.');
            $query->where('zone_id',(string)$request->user()->zone_id);
        }
        return $query;
    }

    private function allowedZone(Request $request,string $zoneId):void
    {
        abort_unless(Zone::whereKey($zoneId)->where('is_active',true)->exists(),422,'Select an active zone.');
        $role=$request->user()->role_code;
        if(in_array($role,['eco_aide','crew'],true) || ($role==='coordinator' && $request->user()->zone_id)) {
            abort_unless($request->user()->zone_id && (string)$request->user()->zone_id===$zoneId,403,'Outside your assigned zone.');
        }
    }

    private function find(Request $request,string $module,string $id,bool $write=false)
    {
        $this->authorizeModule($request,$module,$write);
        $model=$this->model($module);
        return $this->zoneScope($request,$model::query())->findOrFail($id);
    }

    public function index(Request $request,string $module)
    {
        $this->authorizeModule($request,$module);
        $model=$this->model($module);
        $q=$this->zoneScope($request,$model::query())->whereNull('archived_at');
        if($request->filled('zone_id')){
            $this->allowedZone($request,(string)$request->query('zone_id'));
            $q->where('zone_id',$request->query('zone_id'));
        }
        if($request->filled('from') && $module!=='households')$q->where($module==='inspections'?'inspected_at':'measured_at','>=',\Carbon\Carbon::parse($request->query('from'))->startOfDay());
        if($request->filled('to') && $module!=='households')$q->where($module==='inspections'?'inspected_at':'measured_at','<=',\Carbon\Carbon::parse($request->query('to'))->endOfDay());
        $sortable=match($module){
            'households'=>[
                'zone'=>static fn($row)=>$row->zone?->name,
                'reference'=>'reference',
                'location'=>'location_description',
                'active'=>'is_active',
            ],
            'inspections'=>[
                'zone'=>static fn($row)=>$row->zone?->name,
                'inspection_date'=>'inspected_at',
                'household'=>static fn($row)=>$row->household?->reference,
                'segregation'=>'segregated',
                'evidence'=>static fn($row)=>$row->photo_path?1:0,
            ],
            'weigh-ins'=>[
                'zone'=>static fn($row)=>$row->zone?->name,
                'measurement_date'=>'measured_at',
                'category'=>static fn($row)=>$row->category?->local_label,
                'weight'=>'weight_kg',
                'diverted'=>'diverted_kg',
            ],
        };
        $relations=match($module){
            'households'=>['zone'],
            'inspections'=>['zone','household'],
            'weigh-ins'=>['zone','category'],
        };
        $records=TableSorting::paginate($q->with($relations),$request,$sortable,20);
        $zones=Zone::where('is_active',true)->orderBy('name')->get();
        return view('linis.index',compact('records','zones','module'));
    }

    public function create(Request $request,string $module)
    {
        $this->authorizeModule($request,$module,true);
        $this->model($module);
        $record=null;
        return $this->form($request,$module,$record);
    }

    public function edit(Request $request,string $module,string $id)
    {
        $record=$this->find($request,$module,$id,true);
        abort_if($record->archived_at,403,'Archived records cannot be edited.');
        return $this->form($request,$module,$record);
    }

    private function form(Request $request,string $module,$record)
    {
        $zones=Zone::where('is_active',true)->orderBy('name')->get();
        if(in_array($request->user()->role_code,['eco_aide','crew'],true) ||
          ($request->user()->role_code==='coordinator' && $request->user()->zone_id)){
            $zones=$zones->filter(fn($z)=>(string)$z->id===(string)$request->user()->zone_id);
        }
        $categories=WasteCategory::where('is_active',true)->get();
        $households=Household::where('is_active',true)->whereNull('archived_at')->get()->filter(
           fn($h)=>$zones->contains(fn($z)=>(string)$z->id===(string)$h->zone_id)
        );
        $residents=collect();
        if($module==='households' && in_array($request->user()->role_code,['superadmin','admin','coordinator'],true)){
            $zoneIds=$zones->map(fn($z)=>(string)$z->id)->all();
            $residentRole=\App\Models\Role::where('code','resident')->first();
            if($residentRole && $zoneIds){
                $residents=User::where('role_id',(string)$residentRole->id)->whereIn('zone_id',$zoneIds)
                    ->where('is_active',true)->orderBy('name')->get();
            }
        }
        return view('linis.form',compact('module','record','zones','categories','households','residents'));
    }

    private function validated(Request $request,string $module):array
    {
        if($module==='inspections'){
            // Eco-aide one-tap buttons send quick_segregated instead of the select value.
            if($request->filled('quick_segregated'))$request->merge(['segregated'=>$request->input('quick_segregated')]);
            // Offline/quick entries are stamped by the phone clock: allow a few minutes of clock drift.
            if($request->filled('client_uuid') && $request->filled('inspected_at')){
                try{
                    $at=\Carbon\Carbon::parse((string)$request->input('inspected_at'));
                    if($at->isFuture() && $at->lte(now()->addMinutes(10)))$request->merge(['inspected_at'=>now()->format('Y-m-d H:i:s')]);
                }catch(\Throwable){}
            }
        }
        $base=['zone_id'=>'required|string'];
        $rules=match($module){
            'households'=>[
                'reference'=>'required|string|max:100',
                'location_description'=>'required|string|max:250',
                'resident_user_id'=>'nullable|string',
                'is_active'=>'sometimes|boolean'],
            'inspections'=>[
                'household_id'=>'nullable|string',
                'inspected_at'=>'required|date|before_or_equal:now',
                'segregated'=>'required|boolean',
                'client_uuid'=>'nullable|uuid',
                'note'=>'nullable|string|max:2000',
                'photo'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:4096'],
            'weigh-ins'=>[
                'category_id'=>'required|string',
                'measured_at'=>'required|date|before_or_equal:now',
                'weight_kg'=>'required|numeric|gt:0|max:10000000',
                'diverted_kg'=>'required|numeric|min:0|max:10000000',
                'note'=>'nullable|string|max:2000'],
            default=>abort(404)
        };
        $data=$request->validate(array_merge($base,$rules));
        $this->allowedZone($request,(string)$data['zone_id']);
        if($module==='households'){
            $data['is_active']=$request->boolean('is_active');
            $residentId=(string)($data['resident_user_id']??'');
            if($residentId!==''){
                $resident=User::find($residentId);
                if(!$resident || !$resident->is_active || $resident->role_code!=='resident'
                    || (string)$resident->zone_id!==(string)$data['zone_id']){
                    throw ValidationException::withMessages(['resident_user_id'=>'Choose an active resident assigned to the same collection zone.']);
                }
            }
            $data['resident_user_id']=$residentId!==''?$residentId:null;
        } elseif($module==='inspections'){
            if(!empty($data['household_id'])){
                $h=Household::find($data['household_id']);
                if(!$h || (string)$h->zone_id!==(string)$data['zone_id'] || !$h->is_active || $h->archived_at)throw ValidationException::withMessages(['household_id'=>'Select an active household in the chosen zone.']);
            }
            $data['segregated']=$request->boolean('segregated');
            $data['inspected_at']=\Carbon\Carbon::parse($data['inspected_at']);
            if(!empty($data['client_uuid']))$data['client_uuid']=strtolower($data['client_uuid']);
            else unset($data['client_uuid']);
        } else {
            abort_unless(WasteCategory::whereKey($data['category_id'])->where('is_active',true)->exists(),422,'Invalid waste category.');
            if((float)$data['diverted_kg']>(float)$data['weight_kg'])throw ValidationException::withMessages(['diverted_kg'=>'Diverted weight cannot exceed the total weight.']);
            $data['weight_kg']=(float)$data['weight_kg'];
            $data['diverted_kg']=(float)$data['diverted_kg'];
            $data['measured_at']=\Carbon\Carbon::parse($data['measured_at']);
        }
        return $data;
    }

    public function store(Request $request,string $module,NoticeService $notices)
    {
        $this->authorizeModule($request,$module,true);
        $model=$this->model($module);
        // Idempotent offline sync: an entry already stored under this client UUID is reported as saved.
        if($module==='inspections' && Str::isUuid((string)$request->input('client_uuid'))){
            $existing=PickupInspection::where('client_uuid',strtolower((string)$request->input('client_uuid')))->first();
            if($existing)return $this->inspectionSaved($request,$existing,true);
        }
        $data=$this->validated($request,$module);
        if($module==='households'){
            $data['reference']=trim($data['reference']);
            if(Household::where('zone_id',$data['zone_id'])->where('reference',$data['reference'])->exists()){
                throw ValidationException::withMessages(['reference'=>'Household reference already exists in this zone.']);
            }
        } elseif($module==='inspections'){
            $data['inspector_user_id']=(string)$request->user()->id;
            if($request->hasFile('photo'))$data['photo_path']=$request->file('photo')->store('linis/violations','local');
            unset($data['photo']);
        } else $data['recorded_by']=(string)$request->user()->id;
        $data['change_history']=[];
        try {$record=$model::create($data);}
        catch(\Throwable $e){
            if(!empty($data['photo_path']))Storage::disk('local')->delete($data['photo_path']);
            // Two uploads of the same offline entry raced: the unique index kept exactly one.
            if(!empty($data['client_uuid']) && MongoErrors::isDuplicateKey($e)){
                $existing=PickupInspection::where('client_uuid',$data['client_uuid'])->first();
                if($existing)return $this->inspectionSaved($request,$existing,true);
            }
            throw $e;
        }
        if($module==='inspections' && !$record->segregated){
            $notices->segregationAlert((string)$record->zone_id,(string)$record->id);
        }
        if($module==='inspections')return $this->inspectionSaved($request,$record,false);
        return redirect()->route('linis.index',$module)->with('status','Record saved.');
    }

    /** Same outcome for a new and an already-synced entry, so retries are safe (TC-09). */
    private function inspectionSaved(Request $request,PickupInspection $record,bool $duplicate)
    {
        $message=$duplicate?'This inspection was already saved; no duplicate was created.'
            :($record->segregated?'Inspection saved: properly segregated.':'Inspection saved: not segregated.');
        if($request->expectsJson()){
            // Only interactive saves that navigate to the list need the flash message.
            if($request->header('X-LINIS-Flash')==='1')session()->flash('status',$message);
            return response()->json([
                'status'=>$duplicate?'duplicate':'created',
                'id'=>(string)$record->id,
                'client_uuid'=>$record->client_uuid,
                'message'=>$message,
                'redirect'=>route('linis.index','inspections'),
            ],$duplicate?200:201);
        }
        return redirect()->route('linis.index','inspections')->with('status',$message);
    }

    /** Fresh CSRF token for background sync from a page that may have been loaded from the offline cache. */
    public function syncToken(Request $request)
    {
        $this->authorizeModule($request,'inspections',true);
        return response()->json(['token'=>csrf_token()])->header('Cache-Control','no-store');
    }

    public function update(Request $request,string $module,string $id,NoticeService $notices)
    {
        $record=$this->find($request,$module,$id,true);
        abort_if($record->archived_at,403);
        $data=$this->validated($request,$module);
        unset($data['client_uuid']);
        if($module==='households'){
            $duplicate=Household::where('zone_id',$data['zone_id'])->where('reference',$data['reference'])->first();
            if($duplicate && (string)$duplicate->id!==(string)$record->id)throw ValidationException::withMessages(['reference'=>'Household reference already exists in this zone.']);
        }
        if($module==='inspections'){
            if($request->hasFile('photo'))$data['photo_path']=$request->file('photo')->store('linis/violations','local');
            unset($data['photo']);
        }
        $wasSegregated=(bool)($record->segregated??false);
        $previousZone=(string)$record->zone_id;
        $before=[];foreach(array_keys($data) as $key){if($key==='photo_path')continue;$before[$key]=$record->$key;}
        $changes=(array)($record->change_history??[]);
        $changes[]=['by'=>(string)$request->user()->id,'at'=>now()->toIso8601String(),'before'=>$before];
        $record->fill($data);$record->change_history=$changes;
        $businessChanged=$record->isDirty(array_keys($data));
        try{$record->save();}catch(\Throwable $e){if(isset($data['photo_path']))Storage::disk('local')->delete($data['photo_path']);throw $e;}
        if($businessChanged && $module==='inspections' && $wasSegregated && !$record->segregated){
            $notices->segregationAlert((string)$record->zone_id,(string)$record->id);
        }
        if($businessChanged && $module==='weigh-ins'){
            $notices->mrfAdjustment([$previousZone,(string)$record->zone_id]);
        }
        return redirect()->route('linis.index',$module)->with('status','Updated with revision history.');
    }

    public function destroy(Request $request,string $module,string $id,NoticeService $notices)
    {
        $record=$this->find($request,$module,$id,true);
        if(!$record->archived_at){
            $record->archived_at=now();
            $record->archived_by=(string)$request->user()->id;
            $record->save();
            if($module==='weigh-ins')$notices->mrfAdjustment((string)$record->zone_id);
        }
        return redirect()->route('linis.index',$module)->with('status','Record archived; historical data retained.');
    }

    public function evidence(Request $request,string $id)
    {
        $record=$this->find($request,'inspections',$id);
        abort_unless($record->photo_path && Storage::disk('local')->exists($record->photo_path),404);
        return Storage::disk('local')->download($record->photo_path);
    }

    public function dashboard(Request $request,LinisMetrics $metrics)
    {
        abort_unless(in_array($request->user()->role_code,['superadmin','admin','coordinator','eco_aide'],true),403);
        $month=(string)$request->query('month',now()->format('Y-m'));
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month),422,'Invalid month.');
        $from=\Carbon\Carbon::createFromFormat('!Y-m',$month)->startOfMonth();
        $to=$from->copy()->endOfMonth();
        $results=$metrics->forPeriod($request->user(),$from,$to);
        $sortable=[
            'zone'=>static fn($row)=>$row['zone']->name,
            'inspections'=>static fn($row)=>$row['inspections'],
            'segregated'=>static fn($row)=>$row['segregated'],
            'compliance'=>static fn($row)=>$row['compliance'],
            'mrf_weight'=>static fn($row)=>$row['mrf_kg'],
            'diverted'=>static fn($row)=>$row['diverted_kg'],
            'diversion'=>static fn($row)=>$row['diversion'],
        ];
        $results['zones']=TableSorting::rows($results['zones'],$request,$sortable);
        return view('linis.dashboard',compact('results','month','from','to'));
    }
    public function monthlyReport(Request $request,LinisMetrics $metrics,ReportPdf $pdf)
    {
        abort_unless(in_array($request->user()->role_code,['superadmin','admin','coordinator'],true),403);
        $month=(string)$request->query('month',now()->format('Y-m'));
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month),422,'Invalid month.');
        $from=\Carbon\Carbon::createFromFormat('!Y-m',$month)->startOfMonth();$to=$from->copy()->endOfMonth();
        $results=$metrics->forPeriod($request->user(),$from,$to);
        return $pdf->respond('linis.print-monthly',compact('results','month','from','to'),'linis-monthly-monitoring-'.$month.'.pdf',$request->boolean('download'),'landscape');
    }
}
