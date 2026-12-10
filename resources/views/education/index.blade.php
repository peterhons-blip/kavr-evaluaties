@extends($layout)
@section('title','Domeinen en vakken')
@section('page-title','Domeinen en vakken')
@section('content')
<div class="page-header">
    <h1>{{ $catalogView === 'domains' ? 'Domeinen' : ($catalogView === 'subjects' ? 'Vakken' : 'Domeinen en vakken') }}</h1>
    <p>Beheer de domeinen en de bijbehorende vakken van {{ $school->name }}. Alleen ongebruikte onderdelen kunnen definitief verwijderd worden; onderdelen met inschrijvingen of historiek zet je inactief.</p>
</div>
@if(session('success'))<div class="ec-message">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ec-errors"><strong>Controleer de ingevoerde gegevens:</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

@if($platform)
<form method="GET" action="{{ route('platform.education.index') }}" class="card ec-school-switch"><input type="hidden" name="view" value="{{ $catalogView }}">
    <label>Academie<select name="school_id" onchange="this.form.submit()">
    @foreach($schools as $choice)<option value="{{ $choice->id }}" @selected((int)$choice->id===(int)$school->id)>{{ $choice->name }}{{ $choice->is_active ? '' : ' (inactief)' }}</option>@endforeach
    </select></label><button class="btn" type="submit">Open academie</button>
</form>
@endif

@if(in_array($catalogView,['all','domains'],true))
<div class="card ec-panel" id="ed-domains">
    <div class="ec-header"><h2>Domeinen van de academie</h2><p>Een domein is het brede onderwijsgebied, bijvoorbeeld <strong>Beeld (Be), Muziek (Mu) of Woord (Wo)</strong> bij deze academie. Beheer hier de naam, DKO3-code en actieve status. Een ongebruikt domein kun je verwijderen; bij gekoppelde vakken, graden, studierichtingen of leerlingen gebruik je <strong>Inactief</strong>.</p></div>
    @if($canManage)
    <form class="ec-add" method="POST" action="{{ route($platform ? 'platform.education.domains.store' : 'school.education.domains.store', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
       <label>Naam<input name="name" required maxlength="150" placeholder="Bijv. Muziek" value="{{ old('name') }}"></label>
       <label>Code <small>(optioneel)</small><input name="code" maxlength="50" placeholder="Bijv. MUZ"></label>
       <button class="btn" type="submit">+ Domein toevoegen</button>
    </form>
    @endif

    <div class="ec-quickbar">
      <label>Zoek domein<input id="ec-domain-search" type="search" placeholder="Zoek op naam of code…" autocomplete="off"></label>
      <span class="ec-sort-help">Klik op de pijltjes in de kolomtitels om te sorteren.</span>
      <span class="ec-filter-count" id="ec-domain-count"></span>
    </div>
    <div class="ec-scroll"><table class="ec-table ec-domain-table" id="ec-domain-table">
      <thead><tr>
        <th><button type="button" class="ec-sort ec-domain-sort" data-sort="name" aria-label="Sorteer domeinen op naam">Domein <span class="ec-arrow" aria-hidden="true">▲</span></button></th><th><button type="button" class="ec-sort ec-domain-sort" data-sort="count" aria-label="Sorteer op aantal vakken">Aantal vakken <span class="ec-arrow" aria-hidden="true">↕</span></button></th>
        @if($canManage)<th>Naam aanpassen</th><th>Domeincode</th><th>Status wijzigen</th><th>Acties</th>
        @else<th>Status</th>@endif
      </tr></thead>
      <tbody>
      @forelse($domains as $domain)
      <tr data-name="{{ mb_strtolower($domain->name) }}" data-code="{{ mb_strtolower($domain->code ?? '') }}" data-count="{{ $domain->subjects_count }}">
        <td><strong>{{ $domain->name }}</strong><small>Code: {{ $domain->code ?: 'niet ingesteld' }}</small></td>
        <td>{{ $domain->subjects_count }}</td>
        @if($canManage)
        <td>
          <form id="ec-domain-{{ $domain->id }}" method="POST" action="{{ route($platform ? 'platform.education.domains.update' : 'school.education.domains.update', ($platform ? ['school_id'=>$school->id] : []) + ['domain'=>$domain->id]) }}">@csrf @method('PUT')
            <input name="name" value="{{ $domain->name }}" required maxlength="150" aria-label="Naam van {{ $domain->name }} aanpassen">
          </form>
        </td>
        <td><input form="ec-domain-{{ $domain->id }}" name="code" value="{{ $domain->code }}" maxlength="50" aria-label="Code van {{ $domain->name }}" placeholder="Bijv. Mu"></td>
        <td><select form="ec-domain-{{ $domain->id }}" name="is_active" aria-label="Status van {{ $domain->name }}"><option value="1" @selected($domain->is_active)>Actief</option><option value="0" @selected(! $domain->is_active)>Inactief</option></select></td>
        <td>
          <div class="ec-row-actions">
            <button form="ec-domain-{{ $domain->id }}" class="btn btn-secondary" type="submit">Opslaan</button>
            <form method="POST" action="{{ route($platform ? 'platform.education.domains.destroy' : 'school.education.domains.destroy', ($platform ? ['school_id'=>$school->id] : []) + ['domain'=>$domain->id]) }}" onsubmit="return confirm('Domein {{ $domain->name }} verwijderen? Dit kan alleen als er geen gekoppelde gegevens zijn.')">@csrf @method('DELETE')
              <input type="hidden" name="confirm_delete" value="1"><button class="btn ec-delete-btn" type="submit">Verwijderen</button>
            </form>
          </div>
        </td>
        @else
        <td><span class="ec-pill {{ $domain->is_active ? 'ec-on' : 'ec-off' }}">{{ $domain->is_active ? 'Actief' : 'Inactief' }}</span></td>
        @endif
      </tr>
      @empty<tr><td colspan="{{ $canManage ? 6 : 3 }}">Nog geen domeinen toegevoegd.</td></tr>
      @endforelse
      </tbody>
    </table></div>
</div>
@endif

@if(in_array($catalogView,['all','subjects'],true))
<div class="card ec-panel" id="ed-subjects">
    <div class="ec-header"><h2>Vakken binnen een domein</h2><p>Een vak hoort bij één domein en kan in verschillende studierichtingen of leerjaren worden aangeboden. De evaluatievorm is per vak instelbaar: <strong>KCJ</strong> (klassikaal) of <strong>ICJ</strong> (individueel). Bij KA-VR gebruikt Instrument doorgaans ICJ, de overige vakken KCJ. Verwijderen kan alleen als een vak nog geen aanbod of leerlinginschrijvingen heeft.</p></div>
    @if($canManage)
    <form class="ec-add" method="POST" action="{{ route($platform ? 'platform.education.subjects.store' : 'school.education.subjects.store', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
       <label>Domein<select name="education_domain_id" id="ec-new-domain" required><option value="">Kies domein</option>@foreach($domains->where('is_active',true) as $domain)<option value="{{ $domain->id }}">{{ $domain->name }}</option>@endforeach</select></label>
       <label>Vak<input name="name" required maxlength="200" placeholder="Bijv. Instrument: klassiek"></label>
       <label>Optie <small>(indien van toepassing)</small><select name="option_name" id="ec-new-option">
         <option value="">Geen optie</option>
         @foreach($optionChoices as $option)<option value="{{ $option->name }}" data-domain="{{ $option->program?->education_domain_id }}">{{ $option->name }}</option>@endforeach
       </select></label>
       <label>Instrument / specialisatie<input name="discipline" maxlength="120" placeholder="Bijv. Piano"></label>
       <label>Vakcategorie<input name="subject_category" maxlength="150" placeholder="Optioneel"></label>
       <label>Muziekstijl<input name="music_style" maxlength="150" placeholder="Optioneel"></label>
       <label>Instrument (classificatie)<input name="instrument_name" maxlength="150" placeholder="Optioneel"></label>
       <label>Evaluatiefiche<select name="evaluation_type"><option value="kcj">KCJ — klassikaal</option><option value="icj">ICJ — instrument (individueel)</option></select></label>
       <button class="btn" type="submit" @disabled($domains->where('is_active',true)->isEmpty())>+ Vak toevoegen</button>
    </form>
    @endif

    <form class="ec-quickbar" id="ec-subject-filter" method="GET" action="{{ route($platform ? 'platform.education.index' : 'school.education.index') }}">
      @if($platform)<input type="hidden" name="school_id" value="{{ $school->id }}">@endif
      <input type="hidden" name="view" value="subjects">
      <label>Zoek vak<input type="search" name="q" value="{{ $catalogFilters['search'] }}" placeholder="Vak of instrument…" autocomplete="off"></label>
      <label>Domein<select name="domain_id"><option value="">Alle domeinen</option>@foreach($domains as $domain)<option value="{{ $domain->id }}" @selected((string)$catalogFilters['selectedDomain']===(string)$domain->id)>{{ $domain->name }}</option>@endforeach</select></label>
      <label>Instrument / specialisatie<select name="discipline"><option value="">Alle instrumenten</option>@foreach($disciplines as $discipline)<option value="{{ $discipline }}" @selected($catalogFilters['selectedDiscipline']===$discipline)>{{ $discipline }}</option>@endforeach</select></label>
      @foreach(['subject_category'=>'Vakcategorie','music_style'=>'Muziekstijl','instrument_name'=>'Instrument (classificatie)'] as $field=>$label)
      <label>{{ $label }}<select name="{{ $field }}"><option value="">Alle</option>@foreach($metadataChoices[$field] as $choice)<option value="{{ $choice }}" @selected(($metadataFilters[$field]??'')===$choice)>{{ $choice }}</option>@endforeach</select></label>
      @endforeach
      <label>Optie<select name="option_name"><option value="">Alle opties</option>@foreach($options->pluck('name')->unique()->sort()->values() as $optionName)<option value="{{ $optionName }}" @selected($catalogFilters['selectedOption']===$optionName)>{{ $optionName }}</option>@endforeach</select></label>
      <label>Evaluatievorm<select name="evaluation_type"><option value="">Alle evaluatievormen</option><option value="icj" @selected($catalogFilters['selectedEvaluationType']==='icj')>ICJ — individueel</option><option value="kcj" @selected($catalogFilters['selectedEvaluationType']==='kcj')>KCJ — klassikaal</option></select></label>
      <label>Schooljaar<select name="school_year"><option value="">Meest recente schooljaar</option>@foreach($years as $year)<option value="{{ $year }}" @selected($locationYear===$year)>{{ $year }}</option>@endforeach</select></label>
      <label>Vestiging<select name="location_id"><option value="">Alle vestigingen</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected((string)$catalogFilters['selectedLocation']===(string)$location->id)>{{ $location->name }}</option>@endforeach</select></label>
      <label>Leerkracht<select name="teacher_id"><option value="">Alle leerkrachten</option>@foreach($teachers as $teacher)<option value="{{ $teacher->id }}" @selected((string)$catalogFilters['selectedTeacher']===(string)$teacher->id)>{{ trim($teacher->last_name.', '.$teacher->first_name,', ') }}</option>@endforeach</select></label>
      <label>Status<select name="status"><option value="all" @selected($catalogFilters['statusFilter']==='all')>Alle statussen</option><option value="active" @selected($catalogFilters['statusFilter']==='active')>Actief</option><option value="inactive" @selected($catalogFilters['statusFilter']==='inactive')>Inactief</option></select></label>
      <input type="hidden" name="sort" value="{{ $catalogFilters['sort'] }}">
      <input type="hidden" name="direction" value="{{ $catalogFilters['direction'] }}">
      <a class="btn btn-secondary ec-clear-filter" href="{{ route($platform ? 'platform.education.index' : 'school.education.index', ($platform ? ['school_id'=>$school->id] : []) + ['view'=>'subjects']) }}">Filters wissen</a>
      <span class="ec-filter-count" id="ec-subject-count" aria-live="polite">{{ $subjects->total() }} vakken gevonden</span>
    </form>
    <div id="ec-subject-results">
    <p class="ec-scroll-hint">Vestigingen en leerkrachten worden afgeleid uit actieve vaktoewijzingen{{ $locationYear ? ' voor '.$locationYear : '' }}. Elk vak blijft één regel. Filters selecteren vakken met de gekozen combinatie; bij elk vak blijft de volledige indeling zichtbaar. Nog niet gekend betekent dat er geen actieve koppelingen zijn gevonden.</p>
    <div class="ec-scroll ec-subject-scroll" tabindex="0" role="region" aria-label="Vakkenoverzicht"><table class="ec-table ec-subject-table {{ $canManage?'ec-subject-manage':'ec-subject-readonly' }}">
      <thead><tr><th><button type="button" class="ec-sort ec-subject-sort" data-sort="name" data-direction="{{ $catalogFilters['sort']==='name' ? $catalogFilters['direction'] : '' }}">Vaknaam <span class="ec-arrow" aria-hidden="true">{{ $catalogFilters['sort']==='name' ? ($catalogFilters['direction']==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="ec-sort ec-subject-sort" data-sort="discipline" data-direction="{{ $catalogFilters['sort']==='discipline' ? $catalogFilters['direction'] : '' }}">Instrument / specialisatie <span class="ec-arrow" aria-hidden="true">{{ $catalogFilters['sort']==='discipline' ? ($catalogFilters['direction']==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="ec-sort ec-subject-sort" data-sort="option">Optie <span class="ec-arrow" aria-hidden="true">{{ $catalogFilters['sort']==='option' ? ($catalogFilters['direction']==='asc' ? '▲' : '▼') : '↕' }}</span></button></th>
        @if($canManage)<th><button type="button" class="ec-sort ec-subject-sort" data-sort="domain" data-direction="{{ $catalogFilters['sort']==='domain' ? $catalogFilters['direction'] : '' }}">Domein <span class="ec-arrow" aria-hidden="true">{{ $catalogFilters['sort']==='domain' ? ($catalogFilters['direction']==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="ec-sort ec-subject-sort" data-sort="evaluation_type" data-direction="{{ $catalogFilters['sort']==='evaluation_type' ? $catalogFilters['direction'] : '' }}">Evaluatievorm <span class="ec-arrow" aria-hidden="true">{{ $catalogFilters['sort']==='evaluation_type' ? ($catalogFilters['direction']==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="ec-sort ec-subject-sort" data-sort="status" data-direction="{{ $catalogFilters['sort']==='status' ? $catalogFilters['direction'] : '' }}">Status <span class="ec-arrow" aria-hidden="true">{{ $catalogFilters['sort']==='status' ? ($catalogFilters['direction']==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th class="ec-teaching-head">Vestigingsplaatsen &amp; leerkrachten @if($locationYear)<small class="ec-location-year">{{ $locationYear }}</small>@endif</th><th>Acties</th>
        @else<th><button type="button" class="ec-sort ec-subject-sort" data-sort="domain" data-direction="{{ $catalogFilters['sort']==='domain' ? $catalogFilters['direction'] : '' }}">Domein <span class="ec-arrow" aria-hidden="true">{{ $catalogFilters['sort']==='domain' ? ($catalogFilters['direction']==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="ec-sort ec-subject-sort" data-sort="evaluation_type" data-direction="{{ $catalogFilters['sort']==='evaluation_type' ? $catalogFilters['direction'] : '' }}">Evaluatievorm <span class="ec-arrow" aria-hidden="true">{{ $catalogFilters['sort']==='evaluation_type' ? ($catalogFilters['direction']==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="ec-sort ec-subject-sort" data-sort="status" data-direction="{{ $catalogFilters['sort']==='status' ? $catalogFilters['direction'] : '' }}">Status <span class="ec-arrow" aria-hidden="true">{{ $catalogFilters['sort']==='status' ? ($catalogFilters['direction']==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th class="ec-teaching-head">Vestigingsplaatsen &amp; leerkrachten @if($locationYear)<small class="ec-location-year">{{ $locationYear }}</small>@endif</th>@endif
      </tr></thead>
      <tbody>
      @forelse($subjects as $subject)
      <tr>
        @if($canManage)
        <td data-label="Vaknaam"><div class="ec-subject-name"><input form="ec-subject-{{ $subject->id }}" name="name" value="{{ $subject->name }}" required maxlength="200" aria-label="Vaknaam aanpassen">@include('education.partials.subject-source-dialog')</div></td>
        <td data-label="Instrument / specialisatie"><input form="ec-subject-{{ $subject->id }}" name="discipline" value="{{ $subject->discipline }}" maxlength="120" aria-label="Instrument of specialisatie" placeholder="Geen"></td>
        <td data-label="Optie"><select form="ec-subject-{{ $subject->id }}" name="option_name" class="ec-subject-option" aria-label="Optie voor {{ $subject->name }}"><option value="">Geen optie</option>@foreach($optionChoices as $option)<option value="{{ $option->name }}" data-domain="{{ $option->program?->education_domain_id }}" @selected(($subject->option_name ?: $subject->option?->name) === $option->name)>{{ $option->name }}</option>@endforeach</select></td>
        <td data-label="Domein">
          <form id="ec-subject-{{ $subject->id }}" method="POST" action="{{ route($platform ? 'platform.education.subjects.update' : 'school.education.subjects.update', ($platform ? ['school_id'=>$school->id] : []) + ['subject'=>$subject->id]) }}">@csrf @method('PUT')
            <select name="education_domain_id" aria-label="Domein voor {{ $subject->name }}">@foreach($domains as $domain)<option value="{{ $domain->id }}" @selected($domain->id===$subject->education_domain_id)>{{ $domain->name }}</option>@endforeach</select>
          </form>
        </td>
        <td data-label="Evaluatievorm"><select form="ec-subject-{{ $subject->id }}" name="evaluation_type" aria-label="Evaluatievorm"><option value="kcj" @selected($subject->evaluation_type==='kcj')>KCJ</option><option value="icj" @selected($subject->evaluation_type==='icj')>ICJ</option></select></td>
        <td data-label="Status"><select form="ec-subject-{{ $subject->id }}" name="is_active" aria-label="Status van {{ $subject->name }}"><option value="1" @selected($subject->is_active)>Actief</option><option value="0" @selected(! $subject->is_active)>Inactief</option></select></td>
        @include('education.partials.subject-teaching')
        <td data-label="Acties"><div class="ec-row-actions">
          <button form="ec-subject-{{ $subject->id }}" class="btn btn-secondary" type="submit">Opslaan</button>
          <form method="POST" action="{{ route($platform ? 'platform.education.subjects.destroy' : 'school.education.subjects.destroy', ($platform ? ['school_id'=>$school->id] : []) + ['subject'=>$subject->id]) }}" onsubmit="return confirm('Dit vak verwijderen? Dit kan alleen als er geen gekoppelde inschrijvingen of vakkenaanbod zijn.')">@csrf @method('DELETE')
            <input type="hidden" name="confirm_delete" value="1"><button class="btn ec-delete-btn ec-subject-delete" type="submit" title="Vak verwijderen" aria-label="Vak {{ $subject->name }} verwijderen"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V3h8v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/></svg></button>
          </form>
        </div></td>
        @else
        <td data-label="Vaknaam"><div class="ec-subject-name"><strong>{{ $subject->name }}</strong>@if($subject->dko3_official_name || $subject->subject_category || $subject->music_style || $subject->instrument_name)@include('education.partials.subject-source-dialog')@endif</div></td><td data-label="Instrument / specialisatie">{{ $subject->discipline ?: '—' }}</td><td data-label="Optie">{{ $subject->option_name ?: ($subject->option?->name ?: '—') }}</td><td data-label="Domein">{{ $subject->domain?->name }}</td>
        <td data-label="Evaluatievorm">{{ strtoupper($subject->evaluation_type ?? 'kcj') }}</td>
        <td data-label="Status"><span class="ec-pill {{ $subject->is_active ? 'ec-on' : 'ec-off' }}">{{ $subject->is_active ? 'Actief' : 'Inactief' }}</span></td>
        @include('education.partials.subject-teaching')
        @endif
      </tr>
      @empty<tr><td colspan="{{ $canManage ? 8 : 7 }}">Nog geen vakken toegevoegd.</td></tr>
      @endforelse
      </tbody>
    </table></div>
    <div class="ec-pages">{{ $subjects->links('vendor.pagination.artelynx') }}</div>
    </div>
</div>
@endif

@endsection
@push('styles')<style>
.ec-sort{border:0;background:transparent;color:inherit;font:inherit;font-weight:800;text-transform:uppercase;cursor:pointer;padding:7px 4px;white-space:nowrap}.ec-sort:hover,.ec-sort:focus-visible{color:#167f88}.ec-arrow{font-size:11px;margin-left:4px;color:#0b8d93}.ec-sort-help{font-size:11px;color:#6b8192;align-self:center}.ec-loading{opacity:.55;pointer-events:none}.ec-quickbar{display:flex;align-items:end;gap:12px;flex-wrap:wrap;background:#f6fafb;border:1px solid #e5edf2;border-radius:10px;padding:16px;margin-bottom:15px}.ec-quickbar label{display:flex;flex-direction:column;justify-content:flex-end;gap:6px;font-weight:700;font-size:11px;line-height:1.4;color:#52677e;min-width:170px;flex:1 1 190px}.ec-quickbar label:first-child{min-width:215px;flex:2 1 260px}.ec-quickbar input,.ec-quickbar select{height:40px;border:1px solid #d5e0e8;background:#fff;border-radius:8px;padding:0 11px;font:inherit;font-size:12px;width:100%;color:#142b45}.ec-quickbar .ec-clear-filter{height:40px;white-space:nowrap;align-self:flex-end}.ec-filter-count{font-size:12px;font-weight:700;color:#52677e;white-space:nowrap;align-self:center;margin:15px 0 0}.ec-quickbar .ec-sort-help{font-size:11px;color:#52677e;align-self:center}.ec-quickbar:not(form) .ec-filter-count{margin-top:0}@media(max-width:730px){.ec-quickbar label,.ec-quickbar label:first-child{flex:1 1 100%;min-width:0}.ec-filter-count{margin:0}.ec-quickbar .ec-clear-filter{width:100%}}.ec-links{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px}.ec-panel{margin:0 0 21px}.ec-school-switch{margin-bottom:20px;display:flex;align-items:end;gap:15px}.ec-school-switch label{min-width:260px}
.ec-header{margin-bottom:20px}.ec-panel h2{font-size:18px;margin:0 0 7px}.ec-header p,.ec-panel>p{font-size:12px;line-height:1.8;color:#718096;margin:0 0 16px}
.ec-add{display:flex;align-items:end;gap:11px;flex-wrap:wrap;background:#f6fafb;border:1px solid #e5edf2;padding:16px;border-radius:10px;margin-bottom:16px}
.ec-add label,.ec-school-switch label{display:flex;flex-direction:column;gap:6px;font-size:11px;font-weight:750;color:#52677e;flex:1;min-width:150px}.ec-add small{font-weight:400}
.ec-add input,.ec-add select,.ec-inline input,.ec-inline select,.ec-school-switch select{height:39px;min-width:0;width:100%;border:1px solid #d5e0e8;border-radius:8px;background:#fff;padding:0 10px;font:inherit;font-size:12px;color:#142b45}
.ec-subject-name{display:flex;align-items:center;gap:6px;min-width:0}.ec-subject-name>input{flex:1;min-width:0}.ec-subject-name>strong{flex:1;min-width:0;overflow-wrap:anywhere}.ec-source-trigger{flex:0 0 30px;width:30px;height:30px;display:inline-flex;align-items:center;justify-content:center;border:1px solid #dce7ed;border-radius:7px;background:#fff;color:#187f83;cursor:pointer;padding:0}.ec-source-trigger:hover,.ec-source-trigger:focus-visible{background:#e8f4f3;border-color:#80b5b3}.ec-source-dialog:not([open]){display:none!important}.ec-source-dialog{position:fixed;inset:0;margin:auto;width:min(560px,calc(100vw - 32px));max-height:calc(100dvh - 32px);overflow:auto;box-sizing:border-box;border:1px solid #dce7ed;border-radius:14px;background:#fff;color:#17364a;padding:0;box-shadow:0 20px 70px #142b4533;text-align:left;white-space:normal}.ec-source-dialog::backdrop{background:#142b4566}.ec-source-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;padding:20px 22px 15px;border-bottom:1px solid #e6edf2}.ec-source-head h3{margin:0 0 4px;font-size:18px}.ec-source-head p,.ec-source-body p{margin:0;color:#607588;font-size:12px;line-height:1.5}.ec-source-close{border:0;background:transparent;font-size:24px;color:#607588;cursor:pointer;line-height:1}.ec-source-body{padding:18px 22px;display:grid;gap:16px}.ec-source-original{background:#f5f8fa;border:1px solid #e5edf2;border-radius:9px;padding:13px;display:grid;gap:5px;overflow-wrap:anywhere}.ec-source-original span,.ec-source-fields label{font-size:12px;color:#52677e;font-weight:650}.ec-source-original strong{font-size:14px;font-weight:650;color:#17364a}.ec-source-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.ec-source-fields label{display:flex;flex-direction:column;gap:5px;min-width:0}.ec-source-fields label:first-child{grid-column:1/-1}.ec-source-dialog .ec-source-fields input{height:39px;padding:0 10px;width:100%;box-sizing:border-box}.ec-source-footer{border-top:1px solid #e6edf2;padding:14px 22px;display:flex;justify-content:flex-end;gap:9px}.ec-source-footer .btn{min-height:36px}@media(max-width:480px){.ec-source-fields{grid-template-columns:1fr}}
.ec-scroll{overflow-x:auto;max-width:100%;min-width:0;overscroll-behavior-x:contain;scrollbar-width:thin;scrollbar-color:#98aebd #edf3f6}.ec-scroll:focus-visible{outline:2px solid #148c93;outline-offset:2px}.ec-subject-scroll{overflow-x:visible;container-type:inline-size;padding-bottom:0}.ec-scroll-hint{margin:2px 0 7px!important;font-size:11px!important;color:#657b90!important}.ec-panel{min-width:0;max-width:100%;box-sizing:border-box}.ec-table{width:100%;border-collapse:collapse}.ec-table th,.ec-table td{padding:13px 10px;border-bottom:1px solid #e9eef2;font-size:12px;text-align:left;vertical-align:middle}
.ec-table th{font-size:10px;text-transform:uppercase;color:#718096}.ec-table small{display:block;color:#8090a0;margin-top:4px}
.ec-table input,.ec-table select{height:39px;min-width:0;width:100%;border:1px solid #d5e0e8;border-radius:8px;background:#fff;padding:0 10px;font:inherit;font-size:12px;color:#142b45}.ec-table form{margin:0}.ec-table .btn{white-space:nowrap}.ec-row-actions{display:flex;gap:8px;align-items:center;flex-wrap:nowrap}.ec-row-actions .btn{min-height:39px}.ec-domain-table{min-width:940px}.ec-subject-table{min-width:0;width:100%;table-layout:fixed}.ec-domain-table th:nth-child(1){min-width:150px}.ec-domain-table th:nth-child(2){min-width:105px}.ec-domain-table th:nth-child(3){min-width:180px}.ec-domain-table th:nth-child(4){min-width:130px}.ec-domain-table th:nth-child(5){min-width:130px}.ec-domain-table th:nth-child(6){min-width:210px}.ec-subject-table th:nth-child(1){width:15%}.ec-subject-table th:nth-child(2){width:16%}.ec-subject-table th:nth-child(3){width:11%}.ec-subject-table th:nth-child(4){width:10%}.ec-subject-table th:nth-child(5){width:8%}.ec-subject-table th:nth-child(6){width:8%}.ec-subject-table th.ec-teaching-head{width:22%}.ec-subject-manage th:last-child{width:10%}.ec-subject-readonly th.ec-teaching-head{width:32%}.ec-subject-table th,.ec-subject-table td{box-sizing:border-box;overflow-wrap:anywhere;min-width:0}.ec-subject-table .ec-sort{white-space:normal;text-align:left;line-height:1.35;padding:3px 0}.ec-subject-table input,.ec-subject-table select{box-sizing:border-box;max-width:100%;height:34px}.ec-subject-table .ec-row-actions{flex-wrap:wrap;gap:4px}.ec-subject-table .ec-row-actions .btn{min-height:34px}.ec-subject-table .ec-subject-delete{display:inline-flex;align-items:center;justify-content:center;width:34px;padding:0!important}.ec-subject-table .ec-teacher-link,.ec-subject-table .ec-teacher-name{max-width:100%;overflow-wrap:anywhere}.ec-subject-locations{line-height:1.55}.ec-location-tag{display:inline-block;background:#eef5f5;color:#365b62;border-radius:5px;padding:2px 6px;margin:2px 3px 2px 0;font-size:11px;overflow-wrap:anywhere;max-width:100%}.ec-location-year{display:block;color:#6b8192;font-size:10px;font-weight:400}.ec-subject-locations .ec-muted{color:#718496;font-size:11px}.ec-teaching-summary{display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:11px;color:#52677e;font-weight:600;margin-bottom:5px}.ec-teaching-summary a,.ec-teacher-link{color:#187f83;text-decoration:none}.ec-teaching-summary a:hover,.ec-teacher-link:hover{text-decoration:underline}.ec-teaching-group{padding:5px 0;border-top:1px solid #e8edf1}.ec-teaching-place{display:block;color:#365b62;font-size:11px;font-weight:700;margin-bottom:2px}.ec-teaching-place a{color:inherit;text-decoration:none}.ec-teaching-place a:hover{text-decoration:underline}.ec-teacher-link,.ec-teacher-name{display:inline-block;font-size:11px;line-height:1.55}.ec-teacher-count{font-size:10px;color:#718496}.ec-teaching-details summary{cursor:pointer;color:#187f83;font-size:11px;font-weight:600;margin:5px 0}.ec-teaching-details{margin-top:5px}.ec-subject-table th,.ec-subject-table td{padding:10px 6px}.ec-subject-table input,.ec-subject-table select{padding:0 6px}.ec-subject-table .ec-row-actions{gap:5px}.ec-subject-table .ec-row-actions .btn{padding:7px 8px;font-size:11px}.ec-delete-btn{background:transparent!important;color:#a33c46!important;border:1px solid #e8c9cd!important;font-size:11px!important;padding:9px 12px!important}.ec-delete-btn:hover{background:#fff0f1!important}
.ec-pill{font-size:10px;font-weight:700;padding:5px 9px;border-radius:15px}.ec-on{background:#e6f5ef;color:#277653}.ec-off{background:#fcecec;color:#ac4848}
.ec-message,.ec-errors{padding:14px;border-radius:9px;margin-bottom:17px;background:#eaf7ef;color:#256c50}.ec-errors{background:#fff0f0;color:#9f3540}.ec-pages{margin-top:16px}
@media(max-width:650px){.ec-school-switch{flex-direction:column;align-items:stretch}.ec-inline{min-width:400px}}
.ec-subject-table tbody>tr>td{padding:8px 6px!important;vertical-align:middle}.ec-subject-table tbody>tr{height:auto!important;min-height:0!important}.ec-subject-table tbody>tr>td>.ec-row-actions{align-items:center}.ec-subject-table .ec-teaching-summary{margin:0}.ec-subject-table .ec-teaching-details{margin:3px 0 0}.ec-subject-table .ec-teaching-details summary{margin:0}.ec-subject-table .ec-teaching-details:not([open]) .ec-teaching-group{display:none}
/* Compact cards when the actual content area is too narrow for inline columns. */
@container (max-width:850px){
  .ec-subject-table,.ec-subject-table tbody{display:block;width:100%}
  .ec-subject-table thead{display:none}
  .ec-subject-table tbody tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 12px;border:1px solid #e5edf2;border-radius:9px;padding:10px;margin-bottom:10px}
  .ec-subject-table tbody td{display:block;border:0;padding:0;min-width:0;width:auto}
  .ec-subject-table tbody td[data-label]::before{content:attr(data-label);display:block;font-size:10px;font-weight:700;color:#718096;margin-bottom:4px}
  .ec-subject-table tbody td.ec-subject-locations,.ec-subject-table tbody td[data-label="Acties"],.ec-subject-table tbody td[colspan]{grid-column:1/-1}
  .ec-subject-table tbody td[data-label="Acties"] .ec-row-actions{justify-content:flex-end}
}
@container (max-width:420px){.ec-subject-table tbody tr{grid-template-columns:minmax(0,1fr)}}
</style>@endpush

@push('scripts')
<script>
(()=>{
const table=document.getElementById('ec-domain-table'),search=document.getElementById('ec-domain-search'),count=document.getElementById('ec-domain-count');
if(table && search){
  const body=table.querySelector('tbody'),rows=[...body.querySelectorAll('tr[data-name]')];
  let field='name',direction='asc';
  const update=()=>{
    const query=search.value.toLocaleLowerCase().trim();
    const filtered=rows.filter(row=>row.dataset.name.includes(query)||row.dataset.code.includes(query));
    filtered.sort((a,b)=>{
      let comparison=field==='count' ? Number(a.dataset.count)-Number(b.dataset.count) : a.dataset.name.localeCompare(b.dataset.name,'nl');
      return direction==='desc'?-comparison:comparison;
    });
    rows.forEach(row=>row.hidden=true);
    filtered.forEach(row=>{row.hidden=false;body.appendChild(row);});
    count.textContent=filtered.length+' domeinen zichtbaar';
    table.querySelectorAll('.ec-domain-sort').forEach(button=>{
      button.querySelector('.ec-arrow').textContent=button.dataset.sort===field?(direction==='asc'?'▲':'▼'):'↕';
    });
  };
  search.addEventListener('input',update);
  table.querySelectorAll('.ec-domain-sort').forEach(button=>button.addEventListener('click',()=>{
    const next=button.dataset.sort;direction=next===field?(direction==='asc'?'desc':'asc'):'asc';field=next;update();
  }));
  update();
}
const newDomain=document.getElementById('ec-new-domain'),newOption=document.getElementById('ec-new-option');
const constrainOptions=(optionSelect,domainId)=>{
  if(!optionSelect)return;
  [...optionSelect.options].forEach(option=>{
    if(!option.value)return;
    const valid=String(option.dataset.domain)===String(domainId);
    option.hidden=!valid;
    option.disabled=!valid;
  });
  if(optionSelect.selectedOptions[0]?.disabled)optionSelect.value='';
};
if(newDomain&&newOption){
  const refreshNew=()=>constrainOptions(newOption,newDomain.value);
  newDomain.addEventListener('change',refreshNew);refreshNew();
}
const refreshSubjectOptions=()=>{
  document.querySelectorAll('.ec-subject-option').forEach(select=>{
    const domain=document.querySelector('select[form="'+select.getAttribute('form')+'"][name="education_domain_id"]');
    if(domain)constrainOptions(select,domain.value);
  });
};
document.addEventListener('change',event=>{
  if(event.target.matches('select[name="education_domain_id"][form^="ec-subject-"]')){
    const select=document.querySelector('.ec-subject-option[form="'+event.target.getAttribute('form')+'"]');
    if(select)constrainOptions(select,event.target.value);
  }
});
refreshSubjectOptions();
// Bewaar de scrolpositie bij het opslaan van vakken of domeinen.
const catalogRestoreKey='artelynx.education.catalogSavePosition';
document.querySelectorAll('form[method="POST"]').forEach(postForm=>{
  postForm.addEventListener('submit',()=>{
    try{sessionStorage.setItem(catalogRestoreKey,JSON.stringify({
      school:'{{ $school->id }}',y:window.scrollY,time:Date.now()
    }));}catch(error){}
  });
});
try{
  const saved=JSON.parse(sessionStorage.getItem(catalogRestoreKey)||'null');
  if(saved&&saved.school==='{{ $school->id }}'&&Date.now()-saved.time<120000){
    sessionStorage.removeItem(catalogRestoreKey);
    requestAnimationFrame(()=>requestAnimationFrame(()=>{
      window.scrollTo({top:saved.y,behavior:'instant'});
    }));
  }
}catch(error){}
const form=document.getElementById('ec-subject-filter'),results=document.getElementById('ec-subject-results'),countText=document.getElementById('ec-subject-count');
if(!form||!results)return;
let pending=null,controller=null;
const refresh=async(url,push=true)=>{
  if(controller)controller.abort();
  controller=new AbortController();
  results.classList.add('ec-loading');
  try{
    const response=await fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'},signal:controller.signal,credentials:'same-origin'});
    if(!response.ok)throw Error('HTTP '+response.status);
    const html=await response.text();
    const documentResult=new DOMParser().parseFromString(html,'text/html');
    const next=documentResult.getElementById('ec-subject-results');
    if(!next)throw Error('Geen resultaten ontvangen');
    results.innerHTML=next.innerHTML;
    refreshSubjectOptions();
    const nextForm=documentResult.getElementById('ec-subject-filter');
    if(nextForm){
      for(const field of ['school_year','location_id','teacher_id']){
        const current=form.elements.namedItem(field),updated=nextForm.elements.namedItem(field);
        if(current&&updated){current.innerHTML=updated.innerHTML;current.value=updated.value;}
      }
    }
    const updatedCount=documentResult.getElementById('ec-subject-count');
    if(updatedCount&&countText)countText.textContent=updatedCount.textContent;
    if(push)history.pushState({catalog:true},'',url);
  }catch(error){
    if(error.name!=='AbortError')window.location.assign(url);
  }finally{results.classList.remove('ec-loading');}
};
const link=()=>{const params=new URLSearchParams(new FormData(form));params.delete('page');return form.action+'?'+params.toString();};
const schedule=()=>{clearTimeout(pending);pending=setTimeout(()=>refresh(link()),250);};
form.addEventListener('submit',event=>{event.preventDefault();clearTimeout(pending);refresh(link());});
form.querySelectorAll('select').forEach(element=>element.addEventListener('change',()=>{
  if(element.name==='school_year'){
    form.elements.namedItem('location_id').value='';
    form.elements.namedItem('teacher_id').value='';
  }
  schedule();
}));
form.querySelector('input[name=q]').addEventListener('input',schedule);
form.querySelector('a.btn-secondary')?.addEventListener('click',event=>{event.preventDefault();clearTimeout(pending);window.location.assign(event.currentTarget.href);});
results.addEventListener('click',event=>{
  const sourceTrigger=event.target.closest('[data-source-dialog]');
  if(sourceTrigger){
    const dialog=document.getElementById(sourceTrigger.dataset.sourceDialog);
    if(dialog&&!dialog.open){
      dialog.querySelectorAll('input').forEach(input=>input.dataset.beforeOpen=input.value);
      dialog.addEventListener('cancel',()=>dialog.querySelectorAll('input').forEach(input=>input.value=input.dataset.beforeOpen??input.value),{once:true});
      dialog.showModal();
    }
    return;
  }
  const sourceClose=event.target.closest('[data-source-close]');
  if(sourceClose){
    const dialog=sourceClose.closest('dialog');
    dialog.querySelectorAll('input').forEach(input=>input.value=input.dataset.beforeOpen??input.value);
    dialog.close();return;
  }
  const sourceSave=event.target.closest('[data-source-save]');
  if(sourceSave){
    const dialog=sourceSave.closest('dialog');
    const invalid=Array.from(dialog.querySelectorAll('input')).find(input=>!input.checkValidity());
    if(invalid){invalid.reportValidity();return;}
    dialog.close();document.getElementById(sourceSave.dataset.sourceSave)?.requestSubmit();return;
  }
  const sortButton=event.target.closest('.ec-subject-sort');
  if(sortButton){event.preventDefault();const sort=form.querySelector('input[name=sort]'),direction=form.querySelector('input[name=direction]');
    direction.value=sort.value===sortButton.dataset.sort&&direction.value==='asc'?'desc':'asc';
    sort.value=sortButton.dataset.sort;refresh(link());return;
  }
  const linkElement=event.target.closest('.ec-pages a[href]');
  if(linkElement){event.preventDefault();refresh(linkElement.href);}
});
window.addEventListener('popstate',()=>{
  const params=new URLSearchParams(location.search);
  for(const name of ['q','view','domain_id','discipline','subject_category','music_style','instrument_name','option_name','evaluation_type','school_year','location_id','teacher_id','status','sort','direction']){
    const field=form.elements.namedItem(name);
    if(field)field.value=params.get(name)??(name==='status'?'all':name==='sort'?'domain':name==='direction'?'asc':'');
  }
  clearTimeout(pending);
  refresh(location.href,false);
});
})();
</script>
@endpush
