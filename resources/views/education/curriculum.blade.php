@extends($layout)
@section('title','Leerplankaders en rapportzinnen')
@section('page-title','Leerplankaders en rapportzinnen')
@section('content')
@php
    $prefix=($platform?'platform':'school').'.education.goals';
    $scope=$platform?['school_id'=>$school->id]:[];
    $base=$scope+($version?['version_id'=>$version->id]:[]);
    $context=$base+($track?['track_id'=>$track->id]:[]);
    $draft=$canWrite && $version && !$version->published_at;
    $byId=$objectives->keyBy('id');
    $covered=$links->flatten(1)->pluck('curriculum_objective_id')->unique();
@endphp
<div class="page-header"><h1>Leerplankaders en rapportzinnen</h1><p>{{ $school->name }} · Beheer officiële doelen en begrijpelijke evaluatiezinnen per leerplanversie.</p><a class="btn btn-secondary" href="{{ route($prefix,$scope) }}">Terug naar kerncompetenties en leerdoelen</a></div>
@if(session('success'))<div class="cu-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="cu-error"><strong>Niet opgeslagen.</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="card cu-card">
    <h2>1. Leerplanversie</h2>
    @if($platform)<form method="GET" action="{{ route($prefix.'.curriculum') }}" class="cu-form"><label>Academie<select name="school_id">@foreach(\App\Models\School::orderBy('name')->get() as $academy)<option value="{{ $academy->id }}" @selected($academy->id===$school->id)>{{ $academy->name }}</option>@endforeach</select></label><button class="btn btn-secondary">Kiezen</button></form>@endif
    @if($versions->isNotEmpty())
    <form method="GET" action="{{ route($prefix.'.curriculum') }}" class="cu-form">
        @if($platform)<input type="hidden" name="school_id" value="{{ $school->id }}">@endif
        <label>Versie<select name="version_id">@foreach($versions as $option)<option value="{{ $option->id }}" @selected($version?->id===$option->id)>{{ $domains->firstWhere('id',$option->education_domain_id)?->name }} · {{ $option->framework }} · {{ $option->version_label }} ({{ $option->published_at?'Gepubliceerd':'Concept' }})</option>@endforeach</select></label><button class="btn btn-secondary">Openen</button>
    </form>
    @else<p>Er zijn nog geen leerplanversies voor deze academie.</p>@endif
    @if($canWrite)
    <details class="cu-detail" @if(!$version || old('_form')==='version') open @endif><summary>+ Nieuwe leerplanversie</summary>
        <form class="cu-form" method="POST" action="{{ route($prefix.'.curriculum.store',$scope) }}">@csrf<input type="hidden" name="_form" value="version">
            <label>Domein<select name="education_domain_id" required>@foreach($domains as $domain)<option value="{{ $domain->id }}" @selected(old('education_domain_id')==$domain->id)>{{ $domain->name }}</option>@endforeach</select></label>
            <label>Leerplankader<input name="framework" required maxlength="100" placeholder="GO! of OVSG" value="{{ old('framework') }}"></label>
            <label>Versie<input name="version_label" required maxlength="80" placeholder="2026" value="{{ old('version_label') }}"></label>
            <label class="cu-wide">Bron / toelichting<textarea name="source" rows="2" maxlength="5000">{{ old('source') }}</textarea></label>
            <button class="btn">Concept aanmaken</button>
        </form>
    </details>
    @endif
</div>
@if($version)
<div class="card cu-card">
    <div class="cu-head"><h2>2. Graad en traject</h2><span class="cu-tag">{{ $version->published_at?'Gepubliceerd · alleen lezen':'Concept · bewerkbaar' }}</span></div>
    @if($version->source)<p>{{ $version->source }}</p>@endif
    <div class="cu-tabs">@foreach($tracks as $item)
        <a class="{{ $track?->id===$item->id?'cu-selected':'' }}" href="{{ route($prefix.'.curriculum',$base+['track_id'=>$item->id]) }}">{{ $gradeLabels[$item->grade_code] }}@if($item->name!=='Algemeen') · {{ $item->name }}@endif <small>{{ $counts->get($item->id,0) }}{{ $item->expected_objectives?'/'.$item->expected_objectives:'' }}</small></a>
    @endforeach</div>
    @if($draft)
    <details class="cu-detail" @if(!$track || old('_form')==='track') open @endif><summary>+ Graadtraject toevoegen</summary>
        <form class="cu-form" method="POST" action="{{ route($prefix.'.curriculum.tracks',$scope+['version'=>$version->id]) }}">@csrf<input type="hidden" name="_form" value="track">
            <label>Graad<select name="grade_code">@foreach($gradeLabels as $key=>$label)<option value="{{ $key }}" @selected(old('grade_code')==(string)$key)>{{ $label }}</option>@endforeach</select></label>
            <label>Trajectnaam<input name="name" maxlength="120" placeholder="Algemeen, Creërend Muzikant, Vertolkend Muzikant" value="{{ old('name') }}"></label>
            <label>Verwacht aantal officiële doelen<input type="number" name="expected_objectives" min="1" max="9999" value="{{ old('expected_objectives') }}" placeholder="Optioneel"></label><button class="btn">Toevoegen</button>
        </form>
    </details>
    @endif
    <p>Trajecten zijn leerplankaders binnen een graad; niet de muziekstijlen of DKO3-vakopties. Een doelnummer is uniek binnen een traject, een rapportzinnummer binnen een kerncompetentie.</p>
</div>
@if($track)
<div class="card cu-card">
    <div class="cu-head"><h2>3. Officiële doelen en rapportzinnen</h2><span class="cu-tag">{{ $objectives->count() }} doelen · {{ $sentences->count() }} rapportzinnen · {{ $covered->count() }} doelen gekoppeld</span></div>
    <p>Kies de kerncompetentie. Plak eerst de linkerkolom van het document, daarna de rechterkolom met verwijzingen. Herhaald plakken van hetzelfde nummer werkt de bestaande tekst in het concept bij; andere nummers blijven behouden.</p>
    <div class="cu-tabs"><a class="{{ !$competency?'cu-selected':'' }}" href="{{ route($prefix.'.curriculum',$context) }}">Alle competenties</a>@foreach($competencies as $comp)<a class="{{ $competency?->id===$comp->id?'cu-selected':'' }}" href="{{ route($prefix.'.curriculum',$context+['competency'=>$comp->id]) }}">{{ $comp->name }}</a>@endforeach</div>
    @if($draft && $competencies->where('is_active',true)->isNotEmpty())
    <div class="cu-grid">
        @foreach(['objectives'=>'Officiële leerplandoelen','sentences'=>'Rapportzinnen'] as $kind=>$label)
        <details class="cu-detail" @if(old('_form')===$kind || $competency) open @endif><summary>+ {{ $label }} plakken</summary>
            <form method="POST" class="cu-form" action="{{ route($prefix.'.curriculum.paste',$scope+['version'=>$version->id,'track'=>$track->id]) }}">@csrf
                <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="_form" value="{{ $kind }}">
                <label class="cu-wide">Kerncompetentie<select name="core_competency_id" required>@foreach($competencies->where('is_active',true) as $comp)<option value="{{ $comp->id }}" @selected((old('_form')===$kind?old('core_competency_id'):$competency?->id)==$comp->id)>{{ $comp->name }}</option>@endforeach</select></label>
                <label class="cu-wide">Genummerde tekst<textarea name="text" rows="7" required maxlength="300000" placeholder="{{ $kind==='objectives'?'1 toont aandacht.&#10;2 toont nieuwsgierigheid.':'1. Je luistert met aandacht. (1, 2)' }}">{{ old('_form')===$kind?old('text'):'' }}</textarea></label>
                @if($kind==='sentences')<label>Evaluatievorm<select name="evaluation_type"><option value="">ICJ en KCJ</option><option value="icj" @selected(old('evaluation_type')==='icj')>ICJ</option><option value="kcj" @selected(old('evaluation_type')==='kcj')>KCJ</option></select></label>@endif
                <button class="btn">Opslaan</button>
            </form>
        </details>
        @endforeach
    </div>
    @endif
    @foreach($competencies as $comp)
        @continue($competency && $competency->id!==$comp->id)
        @php($official=$objectives->where('core_competency_id',$comp->id))
        @php($report=$sentences->where('core_competency_id',$comp->id))
        @continue($official->isEmpty() && $report->isEmpty())
        <section class="cu-group"><h3>{{ $official->first()?->competency_label ?? $report->first()?->competency_label ?? $comp->name }}</h3>
            <div class="cu-grid"><div><h4>Officiële doelen ({{ $official->count() }})</h4>
                @foreach($official as $obj)<div class="cu-line"><strong>{{ $obj->number }}</strong><div>{{ $obj->description }}@unless($covered->contains($obj->id))<small class="cu-warning">Nog niet gekoppeld</small>@endunless</div></div>@endforeach
            </div><div><h4>Rapportzinnen ({{ $report->count() }})</h4>
                @foreach($report as $sentence)<div class="cu-line"><strong>{{ $sentence->number }}.</strong><div>{{ $sentence->description }}<small>Doelen: {{ $links->get($sentence->id,collect())->map(fn($link)=>$byId->get($link->curriculum_objective_id)?->number)->filter()->sort()->implode(', ') }} · {{ strtoupper($sentence->evaluation_type??'ICJ/KCJ') }}</small></div></div>@endforeach
            </div></div>
        </section>
    @endforeach
    @if($objectives->isEmpty() && $sentences->isEmpty())<p>Nog geen doelen of rapportzinnen in dit traject.</p>@endif
</div>
@endif
<div class="card cu-card">
    <h2>4. Publicatie en schooljaar</h2>
    @if($version->published_at)
        <p>Deze versie is vastgezet op {{ \Illuminate\Support\Carbon::parse($version->published_at)->format('d/m/Y H:i') }}. Maak voor gewijzigde formuleringen een nieuwe versie.</p>
        <p>Schooljaren: {{ $years->pluck('school_year')->implode(', ')?:'Nog niet toegewezen' }}.</p>
        @if($canWrite)<form method="POST" class="cu-form" action="{{ route($prefix.'.curriculum.year',$scope+['version'=>$version->id]) }}">@csrf
            <label>Schooljaar<input name="school_year" placeholder="2026-2027" required maxlength="9" value="{{ old('school_year') }}"></label>
            <label class="cu-check"><input name="confirm" type="checkbox" value="1" required> Ik leg deze versie vast voor dit domein en schooljaar.</label><button class="btn">Vastleggen</button>
        </form>@endif
    @elseif($draft)
        <p>Publiceren maakt alle trajecten, doelen, rapportzinnen en koppelingen onveranderlijk. Alle doelen moeten gekoppeld zijn en ingestelde aantallen moeten kloppen. Controleer ook zelf dat alle gewenste trajecten aanwezig zijn.</p>
        <form method="POST" class="cu-form" action="{{ route($prefix.'.curriculum.publish',$scope+['version'=>$version->id]) }}">@csrf<label class="cu-check"><input type="checkbox" name="confirm" value="1" required> Ik heb de inhoud gecontroleerd en wil deze versie vastzetten.</label><button class="btn">Publiceren</button></form>
    @endif
    <p>De evaluatiemodule en individuele voortgangsregistratie worden later gekoppeld aan deze versies. Publicatie maakt nog geen evaluaties of rapporten aan.</p>
</div>
@endif
@endsection
@push('styles')
<style>
.cu-card{margin-bottom:18px;min-width:0}.cu-card h2{font-size:17px;margin:0 0 10px}.cu-card p{color:#607588;font-size:13px;line-height:1.55}.cu-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.cu-tag{color:#176b70;background:#e6f4f3;padding:6px 9px;border-radius:6px;font-size:12px}.cu-form{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;padding:12px 0}.cu-form label{flex:1;min-width:150px;display:flex;flex-direction:column;gap:6px;font-size:12px;font-weight:600;color:#436079}.cu-form input:not([type=checkbox]),.cu-form select,.cu-form textarea{width:100%;padding:9px;border:1px solid #d2e0e8;border-radius:7px;box-sizing:border-box;font:inherit;color:#17364a;background:white}.cu-form textarea{resize:vertical}.cu-form .cu-wide{flex-basis:100%}.cu-form .cu-check{flex-direction:row;align-items:center}.cu-detail{border:1px solid #d8e6eb;border-radius:8px;margin:8px 0;padding:10px 12px}.cu-detail summary{font-weight:650;font-size:13px;color:#176b70;cursor:pointer}.cu-tabs{display:flex;gap:7px;flex-wrap:wrap;margin:12px 0}.cu-tabs a{padding:8px 10px;border:1px solid #d8e6eb;border-radius:7px;color:#36596e;text-decoration:none;font-size:12px}.cu-tabs .cu-selected{background:#e2f1ef;border-color:#76b5af;color:#176b70}.cu-tabs small{margin-left:5px}.cu-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.cu-group{border:1px solid #dbe6ec;border-radius:8px;margin:14px 0;overflow:hidden}.cu-group h3{margin:0;padding:12px;background:#e6f4f3;font-size:14px;color:#176b70}.cu-group>.cu-grid{padding:12px}.cu-group h4{margin:0 0 8px;font-size:12px;color:#607588}.cu-line{display:flex;gap:8px;border-top:1px solid #e6eef3;padding:9px 0;font-size:13px;line-height:1.5}.cu-line>strong{min-width:24px;color:#176b70}.cu-line small{display:block;color:#607588;font-size:11px;margin-top:3px}.cu-line .cu-warning{color:#98651b}.cu-success,.cu-error{padding:12px;background:#eaf7ed;color:#216d48;border-radius:8px;margin-bottom:12px}.cu-error{background:#fff0f0;color:#94333f}@media(max-width:850px){.cu-grid{grid-template-columns:1fr}}
</style>
@endpush
