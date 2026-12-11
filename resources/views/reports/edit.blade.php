@extends('layouts.app')
@section('title','Amend Report '.$report->tracking_id)
@section('content')
<div class="heading"><div><span class="eyebrow">REPORT AMENDMENT</span><h1>Edit {{ $report->tracking_id }}</h1><p>You can amend a report only before coordinator verification. Changes are retained in the report's amendment history.</p></div><a class="btn outline" href="{{route('reports.show',$report)}}">← Back</a></div>
<div class="card" style="max-width:830px"><form method="POST" action="{{route('reports.update',$report)}}" enctype="multipart/form-data" class="stack" data-incident-form>@csrf @method('PUT')
<div><label class="form-label">Concern type</label><select name="incident_type" class="form-control" id="edit_incident_type" required>
<option value="missed_collection" @selected(old('incident_type',$report->incident_type??'missed_collection')==='missed_collection')>Missed collection</option>
<option value="illegal_dumping" @selected(old('incident_type',$report->incident_type)==='illegal_dumping')>Illegal dumping</option>
</select></div>
<div><label class="form-label" data-incident-date-label>Incident date *</label><input type="date" name="incident_date" id="edit_incident_date" class="form-control" max="{{now()->toDateString()}}" value="{{old('incident_date',$report->incident_date)}}" required><p class="help" data-incident-date-hint>For missed collection, choose the date the pickup was scheduled.</p></div>
<div><label class="form-label">Waste category</label><select class="form-control" name="category_id" id="edit_incident_category_id" required>@foreach($categories as $c)<option value="{{$c->id}}" @selected((string)old('category_id',$report->category_id)===(string)$c->id)>{{$c->local_label}}</option>@endforeach</select></div>
<div data-incident-schedule-row><label class="form-label" for="edit_incident_schedule_id">Applicable collection schedule (optional)</label>
<select class="form-control" name="schedule_id" id="edit_incident_schedule_id">
<option value="">Not sure / no matching schedule</option>
@foreach($schedules as $s)<option value="{{$s->id}}"
    data-category-id="{{$s->category_id}}" data-weekday="{{$s->weekday}}"
    data-effective-from="{{$s->effective_from}}" data-effective-until="{{$s->effective_until}}"
    @selected((string)old('schedule_id',$report->schedule_id)===(string)$s->id)>{{config('swm.days')[$s->weekday]??'Day'}} {{$s->start_time}} · {{$s->category?->local_label}}</option>@endforeach
</select><p class="help" data-incident-schedule-hint aria-live="polite">Choose a waste category and incident date to see matching collection schedules.</p>
@error('schedule_id')<small class="form-error">{{ $message }}</small>@enderror</div>
<div><label class="form-label">Street, pickup point or landmark</label><input class="form-control" name="location" maxlength="250" value="{{old('location',$report->location)}}" required></div>
<div class="grid2"><div><label class="form-label">Latitude (required for dumping)</label><input class="form-control" type="number" step="any" min="-90" max="90" name="latitude" value="{{ old('latitude',$report->latitude) }}"></div>
<div><label class="form-label">Longitude (required for dumping)</label><input class="form-control" type="number" step="any" min="-180" max="180" name="longitude" value="{{ old('longitude',$report->longitude) }}"></div></div>
<div><label class="form-label">Description</label><textarea name="description" class="form-control" maxlength="4000" required>{{old('description',$report->description)}}</textarea></div>
@include('reports.partials.evidence-upload',['usage'=>$usage])
<p class="help">You can remove existing attachments from your incident details page while the report is awaiting review.</p>
<button class="btn primary">Save changes to incident</button></form></div>
@endsection
@section('scripts')
<script src="{{ asset('assets/incident-schedule.js') }}" defer></script>
@endsection
