@extends('layouts.school')
@section('title','Mijn onderwijs')
@section('page-title', $view==='students'?'Mijn leerlingen':($view==='groups'?'Mijn lesgroepen':'Mijn onderwijs'))
@section('content')
@php
    $url=fn($params=[])=>route($teachingRoute,$teachingParams+(['school_year'=>$year]+$params));
    $formUrl=route($teachingRoute,$teachingParams);
    $days=[1=>'Maandag',2=>'Dinsdag',3=>'Woensdag',4=>'Donderdag',5=>'Vrijdag',6=>'Zaterdag',7=>'Zondag'];
@endphp
@if($view==='overview')
<section class="welcome"><div class="welcome-copy">
    <div class="welcome-eyebrow">{{ $school->name }}</div>
    <h1>Welkom, {{ $person->first_name ?: $person->name }}!</h1>
    <p>Hier vind je jouw leerlingen en lesgroepen. Later bereid je hier ook de evaluaties voor.</p>
</div></section>
@else
<div class="page-header"><h1>{{ $view==='students'?'Mijn leerlingen':($group?$group->name:'Mijn lesgroepen') }}</h1><p>{{ $school->name }} · {{ $year?:'Nog geen schooljaar' }}</p></div>
@endif
<div class="card mt-card">
    <div class="mt-head">
        <h2>{{ $view==='overview'?'Mijn onderwijs':($view==='students'?'Mijn vaktoewijzingen':($group?'Groepsgegevens':'Klassikale lessen')) }}</h2>
        <form method="GET" action="{{ $formUrl }}" class="mt-filter">
            @if(isset($teachingParams['school_id']))<input type="hidden" name="school_id" value="{{ $teachingParams['school_id'] }}">@endif
            <input type="hidden" name="view" value="{{ $view }}">
            <label>Schooljaar<select name="school_year"><option value="">Meest recent</option>@foreach($years as $choice)<option value="{{ $choice }}" @selected($year===$choice)>{{ $choice }}</option>@endforeach</select></label>
            <button type="submit" class="btn btn-secondary">Tonen</button>
        </form>
    </div>
    @if($view==='overview')
        <div class="mt-stats">
            @if($canStudents)
            <a href="{{ $url(['view'=>'students']) }}"><small>Unieke leerlingen</small><strong>{{ $counts['students'] }}</strong></a>
            <a href="{{ $url(['view'=>'students','type'=>'icj']) }}"><small>Individuele toewijzingen (ICJ)</small><strong>{{ $counts['icj'] }}</strong></a>
            <a href="{{ $url(['view'=>'students','type'=>'kcj']) }}"><small>Klassikale toewijzingen (KCJ)</small><strong>{{ $counts['kcj'] }}</strong></a>
            <a href="#mt-rooster"><small>DKO3-bronlessen in mijn rooster</small><strong>{{ $lessonSchedule->count() }}</strong></a>
            @endif
            @if($canGroups)<a href="{{ $url(['view'=>'groups']) }}"><small>Mijn lesgroepen</small><strong>{{ $counts['groups'] }}</strong></a>@endif
        </div>
        @if($counts['ungrouped'])<p class="mt-notice">{{ $counts['ungrouped'] }} klassikale vaktoewijzingen zijn nog niet in een lesgroep ingedeeld. Je ziet ze wel bij Mijn leerlingen. Vraag het schoolbeheer om de groepsindeling te bevestigen.</p>@endif
        @if($canStudents && !$counts['students'])<p>Er zijn nog geen actieve vaktoewijzingen voor jou in dit schooljaar. Neem bij vragen contact op met het schoolbeheer.</p>@endif
    @elseif($view==='students')
        <form method="GET" action="{{ $formUrl }}" class="mt-filter mt-search">
            @if(isset($teachingParams['school_id']))<input type="hidden" name="school_id" value="{{ $teachingParams['school_id'] }}">@endif
            <input type="hidden" name="view" value="students"><input type="hidden" name="school_year" value="{{ $year }}">
            <label>Zoek leerling<input name="q" type="search" value="{{ $filters['q']??'' }}" placeholder="Naam of vak"></label>
            <label>Vak<select name="subject_id"><option value="">Alle vakken</option>@foreach($subjects as $v)<option value="{{ $v->id }}" @selected((string)($filters['subject_id']??'')===(string)$v->id)>{{ $v->name }}{{ $v->discipline?' · '.$v->discipline:'' }}</option>@endforeach</select></label>
            <label>Vestiging<select name="location_id"><option value="">Alle vestigingen</option>@foreach($locations as $l)<option value="{{ $l->id }}" @selected((string)($filters['location_id']??'')===(string)$l->id)>{{ $l->name }}</option>@endforeach</select></label>
            <label>Evaluatievorm<select name="type"><option value="">Alles</option><option value="icj" @selected(($filters['type']??'')==='icj')>ICJ</option><option value="kcj" @selected(($filters['type']??'')==='kcj')>KCJ</option></select></label>
            <button class="btn" type="submit">Filteren</button><a class="btn btn-secondary" href="{{ $url(['view'=>'students']) }}">Wissen</a>
        </form>
        <p>{{ $students->total() }} vaktoewijzingen · Een leerling kan meerdere vakken of graden volgen.</p>
        <div class="mt-scroll"><table class="mt-table"><thead><tr><th>Leerling</th><th>Vak / domein</th><th>Graad</th><th>Vestiging</th><th>Lesmoment</th><th>Type</th>@if($canGroups)<th>Lesgroep</th>@endif</tr></thead><tbody>
        @forelse($students as $row)
            <tr><td><a href="{{ $url(['view'=>'students','student_id'=>$row->student_id]) }}"><strong>{{ $row->last_name }}, {{ $row->first_name }}</strong></a>
            @if((int)$row->teacher_user_id!==(int)$person->id)
                @php $grant=$individualGrants->get($row->id); @endphp
                @if($grant)<small class="mt-warn">{{ $grant->kind==='replacement'?'Vervanging':'Co-teaching' }} · t/m {{ \Illuminate\Support\Carbon::parse($grant->ends_on)->format('d/m/Y') }}</small>
                @else<small class="mt-warn">Gedeelde lesgroep</small>@endif
            @endif</td><td>{{ $row->subject_name }}{{ $row->discipline?' · '.$row->discipline:'' }}<small>{{ $row->domain_name }}</small></td>
            <td>{{ $row->grade_code }}</td><td>{{ $row->location_name }}</td><td>@forelse($lessonSchedules->get($row->id,collect()) as $lesson)<div>{{ $lesson->schedule }}@if($lesson->room)<small>{{ $lesson->room }}</small>@endif</div>@empty—@endforelse</td><td>{{ strtoupper($row->evaluation_type) }}</td>
            @if($canGroups)<td>@if($row->evaluation_type==='icj')Individueel @else
                @forelse($groupLinks->get($row->id,collect()) as $link)<a href="{{ $url(['view'=>'groups','group_id'=>$link->group_id]) }}">{{ $link->group_name }}</a>@if(!$loop->last)<small>Meerdere groepen · controle nodig</small>@endif
                @empty<span class="mt-warn">Nog in te delen</span>@endforelse
            @endif</td>@endif</tr>
        @empty<tr><td colspan="{{ $canGroups?7:6 }}" class="mt-empty">Geen leerlingen volgens deze filters.</td></tr>@endforelse
        </tbody></table></div>
        {{ $students->links('vendor.pagination.artelynx') }}
    @elseif($group)
        @php $source=$sourceLessons->get($group->dko3_lesson_id); @endphp
        <p>{{ $group->subject_name }}{{ $group->discipline?' · '.$group->discipline:'' }} · {{ $group->location_name }} · @if($source){{ $source->schedule }}@if($source->room) · {{ $source->room }}@endif @else {{ $days[$group->weekday]??'Geen lesdag ingevuld' }} @if($group->starts_at){{ substr($group->starts_at,0,5) }} – {{ substr($group->ends_at,0,5) }}@endif @endif</p>
        <a class="btn btn-secondary" href="{{ $url(['view'=>'groups']) }}">Terug naar mijn lesgroepen</a>
        @if($canStudents)
            <h3 class="mt-subhead">Leerlingen ({{ $groupMembers->count() }} toewijzingen)</h3>
            <div class="mt-scroll"><table class="mt-table"><thead><tr><th>Leerling</th><th>Graad</th></tr></thead><tbody>
            @forelse($groupMembers as $row)<tr><td><a href="{{ $url(['view'=>'students','student_id'=>$row->student_id]) }}">{{ $row->last_name }}, {{ $row->first_name }}</a></td><td>{{ $row->grade_code }}</td></tr>
            @empty<tr><td colspan="2" class="mt-empty">Geen passende actieve leerlingen in deze groep.</td></tr>@endforelse
            </tbody></table></div>
        @else<p>Je hebt geen recht om leerlinggegevens te bekijken.</p>@endif
    @endif
</div>
@if($view==='overview' && $canStudents)<div id="mt-rooster">@include('students.partials.dko3-timetable')</div>@endif
@if($canGroups && ($view==='overview'||($view==='groups'&&!$group)))
<div class="card mt-card">
    <div class="mt-head"><h2>Mijn lesgroepen</h2>@if($view==='overview')<a class="btn btn-secondary" href="{{ $url(['view'=>'groups']) }}">Alle lesgroepen</a>@endif</div>
    <div class="mt-groups">
        @forelse($groups as $g)
        <a class="mt-group" href="{{ $url(['view'=>'groups','group_id'=>$g->id]) }}">
            <strong>{{ $g->name }}</strong>
            @if($grant=$groupGrants->get($g->id))<small class="mt-warn">{{ $grant->kind==='replacement'?'Vervanging':'Co-teaching' }} · t/m {{ \Illuminate\Support\Carbon::parse($grant->ends_on)->format('d/m/Y') }}</small>@endif
            <span>{{ $g->subject_name }}{{ $g->discipline?' · '.$g->discipline:'' }}</span>
            @php $source=$sourceLessons->get($g->dko3_lesson_id); @endphp
            <small>{{ $g->location_name }} · @if($source){{ $source->schedule }}@if($source->room) · {{ $source->room }}@endif @else {{ $days[$g->weekday]??'Lesdag niet ingesteld' }} @if($g->starts_at){{ substr($g->starts_at,0,5) }}–{{ substr($g->ends_at,0,5) }}@endif @endif</small>
            @if($canStudents)<small>{{ $groupCounts->get($g->id,0) }} actieve vaktoewijzingen</small>@endif
        </a>
        @empty<p>Nog geen bevestigde lesgroepen voor jou in dit schooljaar.</p>@endforelse
    </div>
</div>
@endif
@endsection
@push('styles')
<style>
.mt-card{margin:0 0 16px;min-width:0}.mt-card h2{font-size:17px;margin:0 0 6px}.mt-card p,.mt-card small{font-size:12px;color:#607588;line-height:1.55}.mt-head,.mt-filter{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.mt-filter{align-items:end;justify-content:flex-start}.mt-filter label{display:flex;flex-direction:column;gap:5px;font-size:11px;font-weight:600;min-width:125px}.mt-filter input,.mt-filter select{box-sizing:border-box;max-width:100%;padding:9px;border:1px solid #cddbe4;border-radius:8px;background:#fff;color:#17364a;font:inherit}.mt-search{padding:10px 0;margin-top:8px}.mt-stats,.mt-groups{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:12px;margin:12px 0}.mt-stats a,.mt-group{border:1px solid #e3ecf0;border-radius:10px;background:#f6fafb;padding:15px;text-decoration:none;color:#17364a;min-width:0;overflow-wrap:anywhere}.mt-stats a:hover,.mt-group:hover{border-color:#82b5b5;background:#edf5f5}.mt-stats strong{display:block;font-size:27px;margin-top:5px}.mt-group{display:flex;flex-direction:column;gap:5px;font-size:13px}.mt-group strong{color:#187f83;font-size:15px}.mt-notice{background:#fff8e9;border:1px solid #f1e0b8;padding:10px 12px;border-radius:8px;color:#795819!important}.mt-scroll{overflow:auto}.mt-table{width:100%;border-collapse:collapse;font-size:12px}.mt-table th,.mt-table td{padding:10px;text-align:left;border-bottom:1px solid #e8edf1;vertical-align:top}.mt-table th{background:#f6fafb;color:#475d73;font-size:11px}.mt-table small,.mt-table a{display:block}.mt-table a{color:#187f83;text-decoration:none;font-weight:600}.mt-warn{color:#a56c17}.mt-empty{text-align:center!important;padding:25px!important;color:#607588}.mt-subhead{font-size:14px;margin:18px 0 10px}
</style>
@endpush
