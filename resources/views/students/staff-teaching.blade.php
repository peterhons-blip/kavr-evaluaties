@extends($layout)
@section('title','Lesopdracht')
@section('page-title','Lesopdracht')
@section('content')
@php
    $assignmentParams=$params+['teacher_id'=>$person->id,'school_year'=>$year,'status'=>'active'];
    $groupParams=$params+['teacher_id'=>$person->id,'school_year'=>$year];
    $back=route($prefix.'.staff-teaching.index',$params+($year?['school_year'=>$year]:[]));
@endphp
<div class="page-header"><h1>Lesopdracht</h1><p>{{ $person->full_name ?: $person->name }} · {{ $school->name }}</p></div>
<div class="card stt-card">
    <div class="stt-head">
        <div><h2>{{ $person->full_name ?: $person->name }}</h2><p>{{ $school->name }} · {{ $year?:'Nog geen schooljaar' }}</p></div>
        <div class="stt-head">
            @if(\App\Support\TeachingAccess::canPreview(auth()->user(),$school,$platform) && \App\Support\TeachingAccess::eligible($person,$school))
                <a class="btn" href="{{ route($prefix.'.teaching.preview',$params+['user'=>$person->id,'school_year'=>$year]) }}">Bekijken als leerkracht</a>
            @endif
            @if($year && \App\Support\TeachingDelegations::canManage(auth()->user(),$school,$platform) && ($counts['icj'] || $counts['groups']))
                <a class="btn btn-secondary" href="{{ route($prefix.'.delegations.create',$params+['school_year'=>$year,'original_user_id'=>$person->id]) }}">Vervanging / co-teaching</a>
            @endif
            <a class="btn btn-secondary" href="{{ $back }}">Terug naar lesopdrachten</a>
        </div>
    </div>
    @if(!$school->is_active || !$person->is_active || !$person->pivot->is_active || $person->pivot->dko3_hidden_at)
        <p class="stt-alert">De academie, het account of de schoolkoppeling is inactief. Dit overzicht dient ter administratieve controle; het verleent geen leerkrachttoegang.</p>
    @endif
    <form method="GET" action="{{ route($prefix.'.staff-teaching.show',['user'=>$person->id]) }}" class="stt-filters">
        @if($platform)
            <label>Academie<select name="school_id">@foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($choice->id===$school->id)>{{ $choice->name }}</option>@endforeach</select></label>
        @endif
        <label>Schooljaar<select name="school_year"><option value="">Meest recent</option>@foreach($years as $choice)<option value="{{ $choice }}" @selected($choice===$year)>{{ $choice }}</option>@endforeach</select></label>
        <button class="btn btn-secondary" type="submit">Tonen</button>
    </form>
    <div class="stt-stats">
        <a href="{{ route($prefix.'.assignments.index',$assignmentParams) }}"><small>Unieke leerlingen</small><strong>{{ $counts['students'] }}</strong></a>
        <a href="{{ route($prefix.'.assignments.index',$assignmentParams+['type'=>'icj']) }}"><small>Individuele toewijzingen (ICJ)</small><strong>{{ $counts['icj'] }}</strong></a>
        <a href="{{ route($prefix.'.assignments.index',$assignmentParams+['type'=>'kcj']) }}"><small>Klassikale toewijzingen (KCJ)</small><strong>{{ $counts['kcj'] }}</strong></a>
        <a href="{{ route($prefix.'.lesson-groups.index',$groupParams) }}"><small>Lesgroepen</small><strong>{{ $counts['groups'] }}</strong></a>
    </div>
    @if($year && \App\Support\TeachingDelegations::canManage(auth()->user(),$school,$platform))
    <div class="stt-check" style="margin-bottom:12px"><h3>Vervangingen en co-teaching</h3><p>De bovenstaande cijfers tellen de oorspronkelijke lesopdracht. Extra, tijdsgebonden lesbevoegdheden staan afzonderlijk in het overzicht.</p><a class="btn btn-secondary" href="{{ route($prefix.'.delegations.index',$params+['school_year'=>$year,'person_id'=>$person->id]) }}">Inkomende en uitgaande leskoppelingen</a></div>
    @endif
    <div class="stt-check">
        <h3>Controle vaktoewijzingen en lesgroepen</h3>
        @if($counts['ungrouped'] || $counts['attention'] || $counts['invalid_memberships'] || $counts['multiple_groups'])
            @if($counts['ungrouped'])<p><a href="{{ route($prefix.'.assignments.index',$assignmentParams+['group_status'=>'ungrouped']) }}">{{ $counts['ungrouped'] }} KCJ-toewijzingen nog in te delen</a> · <a href="{{ route($prefix.'.lesson-groups.index',$groupParams) }}">Groepsvoorstellen bekijken</a></p>@endif
            @if($counts['attention'])<p><a href="{{ route($prefix.'.assignments.index',array_replace($assignmentParams,['status'=>'attention'])) }}">{{ $counts['attention'] }} vaktoewijzingen met inactieve of ontbrekende koppelingen</a></p>@endif
            @if($counts['invalid_memberships'])<p>{{ $counts['invalid_memberships'] }} groepslidmaatschappen passen niet meer bij een actieve vaktoewijzing. Controleer de betreffende groep hieronder.</p>@endif
            @if($counts['multiple_groups'])<p>{{ $counts['multiple_groups'] }} actieve toewijzingen zitten in meerdere passende groepen. Controleer de groepsindeling.</p>@endif
        @else
            <p class="stt-ok">Geen afwijkingen gevonden bij de actuele koppelingen.</p>
        @endif
        <p class="stt-muted">ICJ-leerlingen hebben geen lesgroep nodig. KCJ-toewijzingen mogen tijdelijk nog niet ingedeeld zijn; bevestig de echte groepen voordat klassikaal geëvalueerd wordt.</p>
    </div>
</div>
@include('students.partials.dko3-timetable')
<div class="card stt-card">
    <div class="stt-head"><h2>Vakken en vestigingen</h2><a class="btn btn-secondary" href="{{ route($prefix.'.assignments.index',$assignmentParams) }}">Alle actieve vaktoewijzingen</a></div>
    <div class="stt-scroll"><table class="stt-table"><thead><tr><th>Vak / domein</th><th>Vestiging</th><th>Type</th><th>Leerlingen</th><th>Toewijzingen</th><th>Groepsindeling</th></tr></thead><tbody>
    @forelse($combinations as $c)
        @php
            $specific=$assignmentParams+['subject_id'=>$c->subject_id,'location_id'=>$c->location_id];
            $n=$pending->get($c->subject_id.'|'.$c->location_id)?->n??0;
        @endphp
        <tr><td><a href="{{ route($prefix.'.assignments.index',$specific) }}">{{ $c->subject_name }}{{ $c->discipline?' · '.$c->discipline:'' }}</a><small>{{ $c->domain_name }}</small></td>
        <td>{{ $c->location_name }}</td><td>{{ $c->evaluation_type==='icj'?'Individueel (ICJ)':($c->evaluation_type==='kcj'?'Klassikaal (KCJ)':'Niet bekend') }}</td><td>{{ $c->students }}</td><td>{{ $c->assignments }}</td>
        <td>@if($c->evaluation_type==='icj')Individueel @elseif($n)<a class="stt-warn" href="{{ route($prefix.'.assignments.index',$specific+['group_status'=>'ungrouped']) }}">{{ $n }} nog in te delen</a>@else<span class="stt-ok">Ingedeeld</span>@endif</td></tr>
    @empty<tr><td colspan="6" class="stt-empty">Geen actieve vaktoewijzingen voor dit personeelslid in dit schooljaar.</td></tr>@endforelse
    </tbody></table></div>
</div>
<div class="card stt-card">
    <div class="stt-head"><h2>Klassikale lesgroepen</h2><a class="btn btn-secondary" href="{{ route($prefix.'.lesson-groups.index',$groupParams) }}">Lesgroepen beheren</a></div>
    <div class="stt-scroll"><table class="stt-table"><thead><tr><th>Groep</th><th>Vak</th><th>Vestiging</th><th>Lesmoment</th><th>Actuele toewijzingen</th></tr></thead><tbody>
    @forelse($groups as $g)
        <tr><td><a href="{{ route($prefix.'.lesson-groups.show',$params+['group'=>$g->id]) }}">{{ $g->name }}</a></td><td>{{ $g->subject_name }}</td><td>{{ $g->location_name }}</td>
        <td>{{ [1=>'Maandag',2=>'Dinsdag',3=>'Woensdag',4=>'Donderdag',5=>'Vrijdag',6=>'Zaterdag',7=>'Zondag'][$g->weekday]??'Niet ingevuld' }}@if($g->starts_at)<small>{{ substr($g->starts_at,0,5) }} – {{ substr($g->ends_at,0,5) }}</small>@endif</td>
        <td>{{ $members->get($g->id,0) }}@if($recorded->get($g->id,0)>$members->get($g->id,0))<small class="stt-warn">{{ $recorded->get($g->id,0)-$members->get($g->id,0) }} te controleren</small>@endif</td></tr>
    @empty<tr><td colspan="5" class="stt-empty">Nog geen bevestigde lesgroepen voor dit personeelslid.</td></tr>@endforelse
    </tbody></table></div>
</div>
@endsection
@push('styles')
<style>
.stt-card{margin-bottom:16px;min-width:0}.stt-card h2{font-size:17px;margin:0 0 6px}.stt-card h3{font-size:13px;margin:0 0 7px}.stt-card p,.stt-card small{font-size:12px;color:#607588;line-height:1.55}.stt-head,.stt-filters{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.stt-filters{justify-content:flex-start;align-items:end;margin:12px 0}.stt-filters label{display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:600}.stt-filters select{padding:9px;border:1px solid #cddbe4;border-radius:8px;background:#fff;color:#17364a;font:inherit}.stt-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:14px 0}.stt-stats a{border:1px solid #e3ecf0;border-radius:9px;background:#f6fafb;padding:12px;text-decoration:none;color:#17364a}.stt-stats a:hover{border-color:#82b5b5}.stt-stats strong{display:block;font-size:23px;margin-top:5px}.stt-check{border:1px solid #e5edf2;border-radius:9px;padding:13px}.stt-check p{margin:5px 0}.stt-check a,.stt-table a{color:#187f83;text-decoration:none;font-weight:600}.stt-check a:hover,.stt-table a:hover{text-decoration:underline}.stt-alert,.stt-warn{color:#a56c17!important}.stt-ok{color:#17765a!important}.stt-muted{font-size:11px!important}.stt-scroll{overflow:auto}.stt-table{width:100%;border-collapse:collapse;font-size:12px}.stt-table th,.stt-table td{padding:9px;text-align:left;border-bottom:1px solid #e8edf1;vertical-align:top}.stt-table th{background:#f6fafb;font-size:11px;color:#475d73}.stt-table small{display:block;font-size:10px;margin-top:3px}.stt-empty{text-align:center!important;padding:25px!important;color:#607588}
</style>
@endpush
