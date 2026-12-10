@extends($layout)
@section('title',$student->full_name.' · Leerlingdossier')
@section('page-title','Leerlingen')
@section('content')
@php
    $prefix=$platform?'platform':'school';
    $scope=$platform?['school_id'=>$school->id]:[];
    $params=$scope+['student'=>$student->id];
    $personal=!$canEdit;
    $backUrl=$personal?route($teachingRoute,$teachingParams+['view'=>'students','school_year'=>$year]):route($prefix.'.students.index',$scope+($year?['school_year'=>$year]:[]));
    $dossierForm=$personal?route($teachingRoute,$teachingParams):route($prefix.'.students.show',$params);
    $days=[1=>'ma',2=>'di',3=>'wo',4=>'do',5=>'vr',6=>'za',7=>'zo'];
    $manualGroups=$groups->unique('id')->filter(fn($g)=>!$g->dko3_lesson_id || !$groups->where('id',$g->id)->contains(fn($member)=>$schedules->get($member->assignment_id,collect())->isNotEmpty()));
@endphp
<div class="page-header sd-header">
    <div><a class="sd-back" href="{{ $backUrl }}">← {{ $personal?'Mijn leerlingen':'Leerlingen' }}</a><h1>{{ $student->full_name }}</h1><p>{{ $school->name }} · Leerlingdossier</p></div>
    @if($canEdit)<a class="btn btn-secondary" href="{{ route($prefix.'.students.edit',$params) }}">Bewerken</a>@endif
</div>
<section class="card sd-card">
    <div class="sd-top">
        <div><small>Stamnummer</small><strong>{{ $student->dko3_stamnummer }}</strong></div>
        <div><small>Roepnaam</small><strong>{{ $student->preferred_name ?: '—' }}</strong></div>
        <div><small>Dossierstatus</small><strong class="{{ $student->is_active?'sd-active':'sd-muted' }}">{{ $student->is_active?'Actief':'Inactief' }}</strong></div>
        <div><small>Domeinen</small><strong>{{ $domains->pluck('domain.name')->unique()->implode(' · ') ?: '—' }}</strong></div>
        <form method="GET" action="{{ $dossierForm }}">
            @if($personal)<input type="hidden" name="student_id" value="{{ $student->id }}"><input type="hidden" name="view" value="students">@if(isset($teachingParams['school_id']))<input type="hidden" name="school_id" value="{{ $school->id }}">@endif
            @elseif($platform)<input type="hidden" name="school_id" value="{{ $school->id }}">@endif
            <label>Schooljaar<select name="school_year" onchange="this.form.submit()" @disabled($years->isEmpty())>@forelse($years as $item)<option value="{{ $item->school_year }}" @selected($year===$item->school_year)>{{ $item->school_year }}{{ $item->status!=='enrolled'?' · afgesloten':'' }}</option>@empty<option value="">Geen inschrijving</option>@endforelse</select></label><noscript><button class="btn" type="submit">Tonen</button></noscript>
        </form>
    </div>
    @if($selected && ($selected->status!=='enrolled' || !$student->is_active))<p class="sd-muted">Dit dossier of schooljaar is niet actief. Historische vakinschrijvingen blijven zichtbaar; het overzicht van actuele lessen en groepen is beperkt tot actieve koppelingen.</p>@endif
    @if($programs->isNotEmpty())<p class="sd-muted">Trajecten: {{ $programs->map(fn($p)=>trim(($p->gradeYear?->program?->name??'').' '.$p->gradeYear?->code.' '.($p->gradeYear?->option?->name??'')))->unique()->implode(' · ') }}</p>@endif
</section>
<nav class="sd-nav" aria-label="Onderdelen leerlingdossier"><a href="#sd-subjects">Vakken</a><a href="#sd-groups">Lesgroepen</a><a href="#sd-schedule">Lesrooster</a></nav>
<section id="sd-subjects" class="card sd-card">
    <div class="sd-section"><h2>Vakken en lesgegevens</h2><span>{{ $subjects->count() }} vakken</span></div>
    <div class="sd-scroll"><table class="sd-table"><thead><tr><th>Vak / domein</th><th>Leerjaar</th><th>Evaluatievorm</th><th>Leerkracht</th><th>Vestiging</th><th>Lesmoment / lokaal</th></tr></thead><tbody>
    @forelse($subjects as $enrollment)
        @php $linked=$assignments->where('enrollment_id',$enrollment->id); @endphp
        @forelse($linked as $assignment)
        <tr><td><strong>{{ $enrollment->subject?->name }}</strong><small>{{ $enrollment->subject?->domain?->name }}</small></td><td>{{ $assignment->grade_code ?: '—' }}</td><td>{{ strtoupper($assignment->evaluation_type) }}</td><td>{{ trim($assignment->first_name.' '.$assignment->last_name) }}</td><td>{{ $assignment->location_name ?: '—' }}</td>
            <td>@forelse($schedules->get($assignment->id,collect()) as $lesson)<div>{{ $lesson->schedule ?: 'Niet bekend' }}<small>{{ $lesson->room ?: 'Geen lokaal vermeld' }}</small></div>@empty<span class="sd-muted">Geen DKO3-lesmoment</span>@endforelse</td></tr>
        @empty
        <tr><td><strong>{{ $enrollment->subject?->name }}</strong><small>{{ $enrollment->subject?->domain?->name }} @if(!$enrollment->is_active) · Afgesloten @endif</small></td><td>{{ $enrollment->grade ?: '—' }}</td><td>{{ strtoupper($enrollment->subject?->evaluation_type??'') }}</td><td colspan="3" class="sd-muted">Geen actieve leskoppeling</td></tr>
        @endforelse
    @empty<tr><td colspan="6" class="sd-muted">Nog geen vakinschrijvingen voor dit schooljaar.</td></tr>@endforelse
    </tbody></table></div>
</section>
<section id="sd-groups" class="card sd-card">
    <div class="sd-section"><h2>Lesgroepen</h2><span>{{ $groups->unique('id')->count() }} groepen</span></div>
    <p class="sd-muted">Actieve, bevestigde KCJ-groepen. Individuele ICJ-lessen staan bij de vakken en in het lesrooster.</p>
    <div class="sd-scroll"><table class="sd-table"><thead><tr><th>Lesgroep</th><th>Vak</th><th>Leerkracht</th><th>Vestiging</th><th>Lesmoment / lokaal</th></tr></thead><tbody>
    @forelse($groups->unique('id') as $group)
        @php $source=$groups->where('id',$group->id)->flatMap(fn($member)=>$schedules->get($member->assignment_id,collect()))->first(); @endphp
        <tr><td>@if($canOpenGroups)<a class="sd-link" href="{{ route($prefix.'.lesson-groups.show',$scope+['group'=>$group->id]) }}">{{ $group->name }}</a>@else<strong>{{ $group->name }}</strong>@endif</td><td>{{ $group->subject_name }}</td><td>{{ $groups->where('id',$group->id)->map(fn($member)=>trim($member->first_name.' '.$member->last_name))->unique()->implode(' + ') }}</td><td>{{ $group->location_name }}</td>
        <td>@if($source){{ $source->schedule }}<small>{{ $source->room ?: 'Geen lokaal vermeld' }}</small>@elseif($group->weekday && $group->starts_at && $group->ends_at){{ $days[$group->weekday]??'' }} {{ substr($group->starts_at,0,5) }}–{{ substr($group->ends_at,0,5) }}<small>Groepsrooster</small>@else<span class="sd-muted">Niet bekend</span>@endif</td></tr>
    @empty<tr><td colspan="5" class="sd-muted">Geen actieve KCJ-lesgroepen gekoppeld.</td></tr>@endforelse
    </tbody></table></div>
</section>
<section id="sd-schedule" class="card sd-card">
    <div class="sd-section"><h2>Lesrooster</h2><span>{{ $timetable->count() }} DKO3-lessen</span></div>
    <p class="sd-muted">Per unieke DKO3-les één regel; bij herkenbare co-teaching met hetzelfde vak, leerjaar, rooster en locatie worden de leerkrachten samen vermeld. Complexe of eenmalige momenten blijven in de oorspronkelijke bronnotatie.</p>
    <div class="sd-scroll"><table class="sd-table"><thead><tr><th>Wanneer</th><th>Vak / les</th><th>Type</th><th>Leerkracht</th><th>Vestiging</th><th>Lokaal</th></tr></thead><tbody>
    @forelse($timetable as $lesson)
    <tr><td><strong>{{ $lesson['schedule'] ?: 'Niet bekend' }}</strong></td><td>{{ $lesson['subjects'] }}<small>{{ $lesson['name'] }} · Les-ID {{ $lesson['source_id'] }}@if($lesson['co_teaching']) · Co-teaching @endif</small></td><td>@forelse($lesson['evaluation_types'] as $type)<span class="sd-lesson-type">{{ $type==='kcj'?'Klassikaal (KCJ)':'Individueel (ICJ)' }}</span>@empty<span class="sd-muted">Niet bekend</span>@endforelse</td><td>{{ $lesson['teacher'] ?: '—' }}</td><td>{{ $lesson['location'] ?: '—' }}</td><td>{{ $lesson['room'] ?: '—' }}</td></tr>
    @empty<tr><td colspan="6" class="sd-muted">Geen DKO3-lesmomenten gekoppeld voor dit schooljaar.</td></tr>@endforelse
    </tbody></table></div>
    @if($manualGroups->isNotEmpty())
    <h3>Groepsroosters zonder gekoppeld DKO3-lesmoment</h3>
    <div class="sd-scroll"><table class="sd-table"><thead><tr><th>Wanneer</th><th>Lesgroep</th><th>Type</th><th>Leerkracht</th><th>Vestiging</th></tr></thead><tbody>
    @foreach($manualGroups as $group)<tr><td>@if($group->weekday && $group->starts_at && $group->ends_at){{ $days[$group->weekday]??'' }} {{ substr($group->starts_at,0,5) }}–{{ substr($group->ends_at,0,5) }}@else<span class="sd-muted">Niet bekend</span>@endif</td><td>{{ $group->name }}</td><td><span class="sd-lesson-type">Klassikaal (KCJ)</span></td><td>{{ trim($group->first_name.' '.$group->last_name) }}</td><td>{{ $group->location_name }}</td></tr>@endforeach
    </tbody></table></div>
    @endif
</section>
@endsection
@push('styles')
<style>
.sd-header{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.sd-back,.sd-link{color:#187f83;text-decoration:none;font-weight:650;font-size:13px}.sd-back:hover,.sd-link:hover{text-decoration:underline}.sd-card{margin-bottom:16px;min-width:0;scroll-margin-top:90px}.sd-top{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:16px;align-items:center}.sd-top small,.sd-top label{display:block;color:#607588;font-size:11px;font-weight:600;margin-bottom:5px}.sd-top strong{display:block;font-size:14px;overflow-wrap:anywhere}.sd-top select{display:block;width:100%;margin-top:5px;padding:8px;border:1px solid #d5e0e8;border-radius:8px;background:#fff;color:#17364a;font:inherit}.sd-active{color:#24785e}.sd-muted{font-size:12px;color:#607588;line-height:1.55}.sd-nav{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px}.sd-nav a{padding:8px 14px;background:#f4f8fa;border:1px solid #dce7ed;border-radius:8px;color:#176b70;text-decoration:none;font-size:13px;font-weight:650}.sd-nav a:hover{background:#e8f4f3}.sd-section{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px}.sd-section h2{margin:0;font-size:17px}.sd-section span{font-size:12px;color:#607588}.sd-card h3{margin:18px 0 8px;font-size:14px}.sd-scroll{overflow-x:auto}.sd-table{width:100%;border-collapse:collapse;min-width:600px;font-size:13px}.sd-table th{color:#607588;font-size:11px;text-align:left;background:#f5f8fa}.sd-table th,.sd-table td{padding:9px 10px;border-bottom:1px solid #e8eef2;vertical-align:top}.sd-table td small{display:block;font-size:11px;color:#607588;line-height:1.5;margin-top:3px}.sd-table td div+div{margin-top:5px}.sd-table tbody tr:last-child td{border-bottom:0}.sd-lesson-type{display:block;width:max-content;max-width:100%;margin-bottom:3px;padding:3px 7px;border-radius:5px;background:#eef5f5;color:#176b70;font-size:11px;font-weight:600}
</style>
@endpush
