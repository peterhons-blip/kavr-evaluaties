@extends($layout)
@section('title','Onderwijsstructuur')
@section('page-title','Onderwijsstructuur')
@section('content')
<div class="page-header"><h1>Onderwijsstructuur</h1>
<p>Beheer het onderwijsaanbod van {{ $school->name }}. Gebruik de aparte knoppen in het linkermenu voor graden, studierichtingen, opties, leerjaren en vakkenaanbod.</p></div>
@if(session('success'))<div class="ed-alert">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ed-alert ed-error"><strong>Niet opgeslagen:</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="ed-links">
<a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.index' : 'school.education.index', $platform ? ['school_id'=>$school->id] : []) }}">Domeinen en vakken</a>
<a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id'=>$school->id] : []) + ['mode'=>'subjects']) }}">Vakinschrijvingen koppelen vanuit DKO3</a>
</div>
<div class="ed-import-help"><strong>Onderwijsstructuur = aanbodbeheer.</strong> Hier bepaal je de domeinen, graden, studierichtingen, opties, leerjaren en aangeboden vakken. Nieuwe leerlingen en hun domeininschrijvingen importeer je via <a href="{{ route($platform ? 'platform.students.import' : 'school.students.import', $platform ? ['school_id'=>$school->id] : []) }}"><strong>Leerlingen → Importeren uit DKO3</strong></a>. De knop hierboven dient alleen om <strong>vakken, leerkrachten en vestigingen</strong> aan leerlingen te koppelen.</div>
@if($platform)
<form method="GET" action="{{ route('platform.education.programs') }}" class="card ed-switch">
<input type="hidden" name="section" value="{{ $section }}"><label>Academie<select name="school_id">@foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($choice->id===$school->id)>{{ $choice->name }}{{ $choice->is_active ? '' : ' (inactief)' }}</option>@endforeach</select></label>
<button class="btn" type="submit">Academie openen</button>
</form>
@endif

@if(in_array($section, ['all','grades'], true))
<div class="card ed-section" id="ed-grades">
<h2>Graden en trajecten</h2>
<p class="ed-help">Hier zie je de basisstructuur per domein. Bijvoorbeeld: Muziek, 2e graad heeft in het gewone traject vier leerjaren voor jongeren en drie voor volwassenen. Dit zijn <strong>instelbare richtwaarden</strong>: de officiële duur kan ook van de studierichting of het gekozen traject afhangen. Controleer het actuele aanbod van de academie.</p>
<div class="ed-legend"><strong>Betekenis van de kolommen</strong><p><strong>Graad / traject</strong> is de naam. <strong>Code</strong>: 1 t/m 4 voor graden, C voor kortlopend en S voor specialisatie. <strong>Leerjaren jongeren / volwassenen</strong> geven de duur voor de betrokken doelgroep; een streepje betekent dat geen afzonderlijke duur is opgegeven, niet dat die doelgroep verboden is. <strong>Combinatie met 4e graad?</strong> is een administratieve indicatie, geen automatische toelating. Kortlopende opleidingen en specialisaties staan juridisch buiten de vier graden.</p></div>
@forelse($domains as $domain)
<div class="ed-domain">
<div class="ed-domain-title"><h3>{{ $domain->name }} <small>({{ $domain->code }})</small></h3><span>{{ ($domainGrades[$domain->id] ?? collect())->count() }} graden/trajecten</span></div>
<div class="ed-scroll"><table class="ed-table">
<thead><tr><th>Graad / traject</th><th>Code</th><th>Leerjaren jongeren</th><th>Leerjaren volwassenen</th><th>Combinatie met 4e graad?</th><th>Status</th>@if($canManage)<th>Acties</th>@endif</tr></thead>
<tbody>
@forelse(($domainGrades[$domain->id] ?? collect()) as $grade)
@if($canManage)
<tr>
<td>
<form id="ed-grade-{{ $grade->id }}" method="POST" action="{{ route($platform ? 'platform.education.grades.save' : 'school.education.grades.save', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
<input type="hidden" name="education_domain_id" value="{{ $domain->id }}">
<input class="ed-cell-input" name="label" value="{{ $grade->label }}" required maxlength="100" aria-label="Graadnaam">
</form>
</td>
<td><input class="ed-cell-input" form="ed-grade-{{ $grade->id }}" name="grade_code" value="{{ $grade->grade_code }}" required maxlength="12" aria-label="Graadcode" readonly></td>
<td><input class="ed-cell-input" form="ed-grade-{{ $grade->id }}" name="years_youth" value="{{ $grade->years_youth }}" type="number" min="1" max="9" placeholder="—" aria-label="Aantal leerjaren voor jongeren"></td>
<td><input class="ed-cell-input" form="ed-grade-{{ $grade->id }}" name="years_adult" value="{{ $grade->years_adult }}" type="number" min="1" max="9" placeholder="—" aria-label="Aantal leerjaren voor volwassenen"></td>
<td><label class="ed-check"><input form="ed-grade-{{ $grade->id }}" name="can_combine_with_fourth" value="1" type="checkbox" @checked($grade->can_combine_with_fourth)> Ja</label></td>
<td><select class="ed-cell-input" form="ed-grade-{{ $grade->id }}" name="is_active" aria-label="Status"><option value="1" @selected($grade->is_active)>Actief</option><option value="0" @selected(! $grade->is_active)>Inactief</option></select></td>
<td><button class="btn btn-secondary" form="ed-grade-{{ $grade->id }}" type="submit">Opslaan</button></td>
</tr>
@else
<tr><td>{{ $grade->label }}</td><td>{{ $grade->grade_code }}</td><td>{{ $grade->years_youth ?? '—' }}</td><td>{{ $grade->years_adult ?? '—' }}</td><td>{{ $grade->can_combine_with_fourth ? 'Ja' : 'Nee' }}</td><td>{{ $grade->is_active ? 'Actief' : 'Inactief' }}</td></tr>
@endif
@empty<tr><td colspan="7" class="ed-muted">Nog geen graden ingesteld.</td></tr>@endforelse
</tbody></table></div>
@if($canManage)
<details class="ed-add-grade"><summary>+ Graad of traject toevoegen aan {{ $domain->name }}</summary>
<form method="POST" class="ed-form" action="{{ route($platform ? 'platform.education.grades.save' : 'school.education.grades.save', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
<input type="hidden" name="education_domain_id" value="{{ $domain->id }}">
<label>Graadcode<select name="grade_code"><option value="1">1 — 1e graad</option><option value="2">2 — 2e graad</option><option value="3">3 — 3e graad</option><option value="4">4 — 4e graad</option><option value="S">S — Specialisatie</option><option value="C">C — Kortlopend</option></select></label>
<label>Naam<input name="label" required placeholder="Bijv. 3e graad" maxlength="100"></label>
<label>Leerjaren jongeren<input name="years_youth" type="number" min="1" max="9" placeholder="Bijv. 3"></label>
<label>Leerjaren volwassenen<input name="years_adult" type="number" min="1" max="9" placeholder="Indien anders"></label>
<label class="ed-check"><input type="checkbox" name="can_combine_with_fourth" value="1"> Combinatie met 4e graad mogelijk (na toelatingscontrole)</label>
<button class="btn">Graad toevoegen</button>
</form></details>
@endif
</div>
@empty<p>Er zijn nog geen domeinen. Voeg eerst een domein toe via <strong>Domeinen en vakken</strong>.</p>@endforelse
</div>
@endif

@if(in_array($section, ['all','programs'], true))
<details class="card ed-section" id="opleidingen" @if($section==='programs') open @endif><summary><span class="ed-summary"><strong>Studierichtingen en opleidingen</strong><small>Welke opleidingen biedt de academie binnen elk domein aan? Bijvoorbeeld Vertolkend muzikant, Creërend muzikant of Schrijver.</small></span><span class="ed-chevron" aria-hidden="true">⌄</span></summary>
<div class="ed-inner"><p class="ed-help"><strong>Waarvoor dient dit?</strong> Bepaal per domein welke studierichtingen of opleidingen bestaan. Het domein Muziek is bijvoorbeeld niet hetzelfde als de studierichting Vertolkend muzikant. Maak alleen afzonderlijke studierichtingen aan als ze inhoudelijk een ander traject vormen. Dit is aanbodbeheer; hier worden nog geen leerlingen ingeschreven.</p>
@if($canManage)
<form class="ed-form" method="POST" action="{{ route($platform ? 'platform.education.programs.store' : 'school.education.programs.store', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
<label>Domein<select name="education_domain_id" required>@foreach($domains as $domain)<option value="{{ $domain->id }}">{{ $domain->name }}</option>@endforeach</select></label>
<label>Opleiding / studierichting<input name="name" required placeholder="Bijv. Vertolkend muzikant"></label>
<label>Type<select name="kind"><option value="regular">Reguliere opleiding</option><option value="short">Kortlopend traject</option><option value="specialization">Specialisatie</option></select></label>
<label>Doelgroep<select name="audience"><option value="">Niet gespecificeerd</option><option value="youth">Jongeren</option><option value="adult">Volwassenen</option><option value="both">Beide</option></select></label>
<button class="btn">Opleiding toevoegen</button></form>
@endif
<div class="ed-program-tools">
  <label for="ed-program-search">Zoek studierichting<input id="ed-program-search" type="search" placeholder="Zoek op naam of domein…" autocomplete="off"></label>
  <label for="ed-program-domain">Domein<select id="ed-program-domain"><option value="">Alle domeinen</option>@foreach($domains as $domain)<option value="{{ $domain->name }}">{{ $domain->name }}</option>@endforeach</select></label>
  <span id="ed-program-count" role="status" aria-live="polite">{{ $programs->count() }} studierichtingen</span>
</div>
<div class="ed-program-list">
@forelse($programs as $program)
<div class="ed-program-card" data-program-id="{{ $program->id }}" data-name="{{ mb_strtolower($program->name) }}" data-domain="{{ $program->domain?->name }}">
  <div class="ed-program-main">
    <div class="ed-program-title"><strong>{{ $program->name }}</strong><small>{{ $program->domain?->name }}</small></div>
    <div class="ed-program-meta">
      <span>{{ ['regular'=>'Regulier','short'=>'Kortlopend','specialization'=>'Specialisatie'][$program->kind] ?? $program->kind }}</span>
      <span>{{ ['youth'=>'Jongeren','adult'=>'Volwassenen','both'=>'Beide'][$program->audience] ?? 'Doelgroep niet opgegeven' }}</span>
      <span class="{{ $program->is_active ? 'ed-active' : 'ed-inactive' }}">{{ $program->is_active ? 'Actief' : 'Inactief' }}</span>
    </div>
    <div class="ed-program-actions">
      @if($canManage)
      <a class="btn btn-secondary ed-link-vakken" href="#vakken" data-program="{{ $program->id }}">Vakken koppelen</a>
      <button type="button" class="btn btn-secondary ed-edit-program" aria-controls="ed-program-edit-{{ $program->id }}" aria-expanded="false">Bewerken</button>
      @endif
    </div>
  </div>
  @if($canManage)
  <div class="ed-program-edit" id="ed-program-edit-{{ $program->id }}" hidden>
    <form class="ed-form" method="POST" action="{{ route($platform ? 'platform.education.programs.update' : 'school.education.programs.update', ($platform ? ['school_id'=>$school->id] : []) + ['program'=>$program->id]) }}">@csrf @method('PUT')
      <label>Domein<select name="education_domain_id">@foreach($domains as $domain)<option value="{{ $domain->id }}" @selected($domain->id===$program->education_domain_id)>{{ $domain->name }}</option>@endforeach</select></label>
      <label>Studierichting<input name="name" value="{{ $program->name }}" required></label>
      <label>Type<select name="kind">@foreach(['regular'=>'Regulier','short'=>'Kortlopend','specialization'=>'Specialisatie'] as $k=>$label)<option value="{{ $k }}" @selected($program->kind===$k)>{{ $label }}</option>@endforeach</select></label>
      <label>Doelgroep<select name="audience"><option value="">Onbekend</option>@foreach(['youth'=>'Jongeren','adult'=>'Volwassenen','both'=>'Beide'] as $k=>$label)<option value="{{ $k }}" @selected($program->audience===$k)>{{ $label }}</option>@endforeach</select></label>
      <label>Status<select name="is_active"><option value="1" @selected($program->is_active)>Actief</option><option value="0" @selected(! $program->is_active)>Inactief</option></select></label>
      <button class="btn">Wijzigingen opslaan</button>
    </form>
  </div>
  @endif
</div>
@empty
<p class="ed-muted">Nog geen studierichtingen toegevoegd.</p>
@endforelse
</div>
</div></details>
@endif

@if(in_array($section, ['all','options'], true))
<details class="card ed-section" id="opties" @if($section==='options') open @endif><summary><span class="ed-summary"><strong>Opties binnen een studierichting</strong><small>Optionele onderverdeling van een studierichting, bijvoorbeeld Klassiek of Jazz-Pop-Rock.</small></span><span class="ed-chevron" aria-hidden="true">⌄</span></summary>
<div class="ed-inner">
<p class="ed-help">Dit is de lijst van beschikbare opties. Eenzelfde optie wordt maar één keer getoond, ook wanneer ze bij meerdere studierichtingen gebruikt wordt.</p>
<div class="ed-option-list">
@forelse($programs->flatMap(fn ($program) => $program->options)->unique(fn ($option) => mb_strtolower(trim($option->name)))->sortBy('name') as $option)
  <div class="ed-option-entry">
    <strong>{{ $option->name }}</strong>
    <span class="{{ $option->is_active ? 'ed-active' : 'ed-inactive' }}">{{ $option->is_active ? 'Actief' : 'Inactief' }}</span>
  </div>
@empty
  <p class="ed-help">Nog geen opties toegevoegd.</p>
@endforelse
</div>
@if($canManage)
<details class="ed-option-advanced">
<summary>Opties toevoegen of hun koppelingen beheren</summary>
<p class="ed-help">Dezelfde optie kan achterliggend bij meer dan één studierichting horen. Die koppelingen blijven behouden en kun je hier afzonderlijk aanpassen.</p>
<form class="ed-form" method="POST" action="{{ route($platform ? 'platform.education.options.store' : 'school.education.options.store', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
<label>Studierichting<select name="education_program_id" required>@foreach($programs as $program)<option value="{{ $program->id }}">{{ $program->domain?->name }} — {{ $program->name }}</option>@endforeach</select></label>
<label>Optie<input name="name" required placeholder="Bijv. Klassiek"></label><button class="btn">Optie toevoegen</button></form>
@foreach($programs as $program)@foreach($program->options as $option)
<div class="ed-item"><strong>{{ $option->name }}</strong>
<form class="ed-form" method="POST" action="{{ route($platform ? 'platform.education.options.update' : 'school.education.options.update', ($platform ? ['school_id'=>$school->id] : []) + ['option'=>$option->id]) }}">@csrf @method('PUT')
<input name="name" value="{{ $option->name }}" required><select name="is_active"><option value="1" @selected($option->is_active)>Actief</option><option value="0" @selected(! $option->is_active)>Inactief</option></select><button class="btn btn-secondary">Bewaren</button></form>
</div>@endforeach @endforeach
</details>
@endif
</div></details>
@endif

@if(in_array($section, ['all','years'], true))
<details class="card ed-section" id="leerjaren" @if($section==='years') open @endif><summary><span class="ed-summary"><strong>Leerjaren per studierichting</strong><small>Leg vast welke leerjaren bij een studierichting of optie horen, bijvoorbeeld 3.2, 4.1, C.1 of S.2.</small></span><span class="ed-chevron" aria-hidden="true">⌄</span></summary>
<div class="ed-inner"><p class="ed-help"><strong>Waarvoor dient dit?</strong> Koppel een graad en leerjaar aan de juiste studierichting. De code <strong>3.2</strong> betekent derde graad, tweede leerjaar; <strong>S.1</strong> is het eerste jaar van een specialisatietraject. De bovenliggende domeininstellingen bepalen voorlopig de toegelaten aantallen leerjaren; die kunnen later per studierichting verfijnd worden.</p>
@if($canManage)<form class="ed-form" method="POST" action="{{ route($platform ? 'platform.education.years.store' : 'school.education.years.store', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
<label>Opleiding<select name="education_program_id" id="ep-year-program" required><option value="">Kies opleiding</option>@foreach($programs as $program)<option value="{{ $program->id }}">{{ $program->name }}</option>@endforeach</select></label>
<label>Optie<select name="education_option_id" id="ep-year-option"><option value="">Geen optie</option>@foreach($programs as $program)@foreach($program->options as $option)<option value="{{ $option->id }}" data-program="{{ $program->id }}">{{ $option->name }}</option>@endforeach @endforeach</select></label>
<label>Leerjaarcode<input name="code" required placeholder="Bijv. 3.2"></label>


<button class="btn">Leerjaar toevoegen</button></form>@endif
@foreach($programs as $program)@foreach($program->gradeYears as $year)
<div class="ed-item"><strong>{{ $program->name }} / {{ $year->option?->name ?: 'Algemeen' }} / {{ $year->code }}</strong>
@if($canManage)<form class="ed-form" method="POST" action="{{ route($platform ? 'platform.education.years.update' : 'school.education.years.update', ($platform ? ['school_id'=>$school->id] : []) + ['gradeYear'=>$year->id]) }}">@csrf @method('PUT')
<input name="code" value="{{ $year->code }}" required>
<select name="is_active"><option value="1" @selected($year->is_active)>Actief</option><option value="0" @selected(! $year->is_active)>Inactief</option></select>
<button class="btn btn-secondary">Bewaren</button></form>@endif
</div>@endforeach @endforeach</div></details>
@endif

@if(in_array($section, ['all','programs','offerings'], true))
<details class="card ed-section" id="vakken" @if(in_array($section,['programs','offerings'],true)) open @endif><summary><span class="ed-summary"><strong>Vakken koppelen aan studierichtingen</strong><small>Bepaal welke vakken je aanbiedt, of ze verplicht of keuze zijn en hoeveel lesuren ze tellen.</small></span><span class="ed-chevron" aria-hidden="true">⌄</span></summary>
<div class="ed-inner"><p class="ed-help"><strong>Waarvoor dient dit?</strong> Stel per studierichting, leerjaar en schooljaar het aangeboden vakkenpakket samen, inclusief keuzevak of verplicht vak, lesuren en eventuele alternatieve leercontext. <strong>Dit schrijft geen leerlingen in.</strong> Hun concrete vakinschrijvingen komen uit de tweede DKO3-import: <em>Alle vakken</em>.</p><p id="ed-offering-hint" class="ed-help">Kies een opleiding en leerjaar; je kunt alleen vakken uit hetzelfde domein en dezelfde optie selecteren.</p>
@if($canManage)<form class="ed-form" method="POST" action="{{ route($platform ? 'platform.education.offerings.store' : 'school.education.offerings.store', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
<label>Opleiding / leerjaar<select name="education_grade_year_id" id="ed-offering-year" required>@foreach($programs as $program)@foreach($program->gradeYears as $year)<option value="{{ $year->id }}" data-program="{{ $program->id }}" data-domain="{{ $program->education_domain_id }}" data-option="{{ $year->option?->name }}">{{ $program->name }} / {{ $year->option?->name ?: 'Algemeen' }} / {{ $year->code }}</option>@endforeach @endforeach</select></label>
<label>Vak<select name="education_subject_id" id="ed-offering-subject" required>
@foreach($subjects as $subject)
<option value="{{ $subject->id }}" data-domain="{{ $subject->education_domain_id }}" data-option="{{ $subject->option_name ?: $subject->option?->name }}">
{{ $subject->name }}
@if($subject->discipline)
 — {{ $subject->discipline }}
@endif
@if($subject->option_name || $subject->option)
 ({{ $subject->option_name ?: $subject->option?->name }})
@endif
</option>
@endforeach
</select></label>
<label>Schooljaar<input name="school_year" required pattern="20[0-9]{2}-20[0-9]{2}" value="2026-2027"></label>
<label>Uren/week<input name="hours_per_week" type="number" step=".5" min=".5" max="40"></label>
<label class="ed-check"><input type="checkbox" name="is_elective" value="1"> Keuzevak</label>
<label class="ed-check"><input type="checkbox" name="allow_alternative_context" value="1"> Alternatieve context</label>
<button class="btn">Vak toevoegen</button></form>@endif
@foreach($programs as $program)@foreach($program->gradeYears as $year)@foreach($year->offerings as $offering)
<div class="ed-item"><strong>{{ $program->name }} / {{ $year->code }} / {{ $offering->subject?->name }}</strong> <small>{{ $offering->school_year }} · {{ strtoupper($offering->subject?->evaluation_type ?? 'kcj') }}</small>
@if($canManage)<form class="ed-form" method="POST" action="{{ route($platform ? 'platform.education.offerings.update' : 'school.education.offerings.update', ($platform ? ['school_id'=>$school->id] : []) + ['offering'=>$offering->id]) }}">@csrf @method('PUT')
<input name="hours_per_week" value="{{ $offering->hours_per_week }}" type="number" min=".5" max="40" step=".5" placeholder="Uren/week">
<select name="is_elective"><option value="0" @selected(! $offering->is_elective)>Verplicht</option><option value="1" @selected($offering->is_elective)>Keuzevak</option></select>
<select name="allow_alternative_context"><option value="0" @selected(! $offering->allow_alternative_context)>Geen alternatieve context</option><option value="1" @selected($offering->allow_alternative_context)>Alternatieve context mogelijk</option></select>
<select name="is_active"><option value="1" @selected($offering->is_active)>Actief</option><option value="0" @selected(! $offering->is_active)>Inactief</option></select>
<button class="btn btn-secondary">Bewaren</button></form>@endif</div>
@endforeach @endforeach @endforeach</div></details>
@endif

@if(in_array($section,['all','programs','offerings'],true))
<div class="card ed-student-link" id="leerling-vakken">
  <h2>Leerlingen en vakken koppelen</h2>
  <p>Via de DKO3-lijst <strong>Alle vakken</strong> importeer je welke leerling welk vak volgt, met leerkracht, vestigingsplaats en graad. Dit is iets anders dan het vakkenaanbod per studierichting hierboven.</p>
  <a class="btn" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id'=>$school->id] : []) + ['mode'=>'subjects']) }}">Leerling-vakken importeren uit DKO3</a>
  <a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.index' : 'school.students.index', $platform ? ['school_id'=>$school->id] : []) }}">Leerlingen bekijken en handmatig koppelen</a>
</div>
@endif

@push('styles')<style>
.ed-option-list{display:flex;flex-wrap:wrap;gap:12px;margin:12px 0}.ed-option-entry{display:flex;align-items:center;gap:12px;background:#f6fafb;border:1px solid #dfe9ee;border-radius:10px;padding:12px 16px}.ed-option-entry strong{font-size:14px}.ed-option-entry span{font-size:11px;padding:4px 8px;border-radius:7px}.ed-option-advanced{margin:20px 0 0;padding:14px;border:1px solid #e2eaf0;border-radius:9px}.ed-option-advanced>summary{cursor:pointer;font-size:12px;font-weight:700;color:#2d6779;margin-bottom:8px}.ed-student-link{margin:18px 0;padding:20px}.ed-student-link h2{font-size:17px;margin:0 0 8px}.ed-student-link p{font-size:12px;color:#62758a;line-height:1.75}.ed-student-link .btn{margin:6px 6px 0 0}.ed-link-vakken{margin-left:10px;padding:7px 12px}.ed-program-tools{display:flex;align-items:end;flex-wrap:wrap;gap:12px;margin:18px 0 12px}.ed-program-tools label{display:flex;flex-direction:column;gap:5px;flex:1;min-width:190px;font-size:11px;font-weight:700;color:#5a7187}.ed-program-tools input,.ed-program-tools select{height:39px;border:1px solid #d2e0e8;border-radius:8px;padding:8px 10px;background:#fff;color:#152f45;font:inherit;font-size:12px}.ed-program-tools #ed-program-count{font-size:12px;color:#62758a;padding:0 6px 12px}.ed-program-list{display:grid;gap:10px}.ed-program-card{border:1px solid #dce7ed;border-radius:10px;padding:14px;background:#fff}.ed-program-main{display:flex;align-items:center;gap:14px;flex-wrap:wrap}.ed-program-title{display:flex;flex-direction:column;gap:5px;min-width:175px;flex:1}.ed-program-title strong{font-size:13px}.ed-program-title small{color:#697f92}.ed-program-meta{display:flex;gap:7px;flex:2;flex-wrap:wrap}.ed-program-meta span{padding:5px 8px;border-radius:7px;background:#f2f7f9;font-size:11px;color:#4f6478}.ed-program-meta span.ed-active{color:#227357;background:#e8f6ef}.ed-program-meta span.ed-inactive{color:#a34848;background:#fcecec}.ed-program-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.ed-program-edit{border-top:1px solid #e6eef2;margin-top:12px;padding-top:12px}.ed-program-edit[hidden],.ed-program-card[hidden]{display:none!important}.ed-program-edit .ed-form{margin:0}.ed-program-edit .ed-form label{min-width:145px}.ed-program-edit .ed-form>.btn{align-self:end}@media(max-width:700px){.ed-program-main{align-items:flex-start}.ed-program-meta{flex:1 1 100%}.ed-program-actions{width:100%}.ed-program-tools label{flex:1 1 100%}}.ed-links{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}.ed-import-help{font-size:12px;line-height:1.75;color:#34546a;background:#edf8f7;border:1px solid #d5eae8;border-radius:10px;padding:14px 17px;margin-bottom:18px}.ed-section{margin-bottom:16px}.ed-section>summary{display:flex;justify-content:space-between;align-items:center;gap:16px;cursor:pointer;list-style:none!important;font-size:16px;padding:5px 0}.ed-section>summary::-webkit-details-marker{display:none}.ed-section>summary::marker{content:""}.ed-section>summary .ed-summary{display:block;min-width:0}.ed-section>summary strong{font-size:16px}.ed-section>summary small{display:block;color:#708395;font-size:12px;font-weight:400;margin:7px 0 0;line-height:1.5}.ed-chevron{font-size:21px;color:#57798c;transition:transform .15s ease}.ed-section[open] .ed-chevron{transform:rotate(180deg)}
.ed-legend{background:#f2f8f9;border:1px solid #dcecef;border-radius:10px;padding:12px 15px;margin-bottom:16px;font-size:12px;color:#405d70;line-height:1.75}.ed-legend p{margin:4px 0 0}.ed-section h2{margin:0 0 8px;font-size:18px}.ed-help{font-size:12px;color:#62758a;line-height:1.75;margin:8px 0 18px}.ed-domain{padding:16px 0;border-top:1px solid #e8eff3}.ed-domain-title{display:flex;justify-content:space-between;align-items:center;gap:12px}.ed-domain h3{margin:0 0 10px;font-size:16px}.ed-domain-title span,.ed-domain-title small{font-size:11px;color:#73869b}.ed-scroll{overflow-x:auto}.ed-table{width:100%;border-collapse:collapse}.ed-table th,.ed-table td{padding:9px 5px;text-align:left;border-bottom:1px solid #e7eef3;font-size:11px}.ed-table{table-layout:fixed;min-width:1110px}.ed-table th{color:#60748a;white-space:nowrap}.ed-table th:nth-child(1){width:27%}.ed-table th:nth-child(2){width:6%}.ed-table th:nth-child(3),.ed-table th:nth-child(4){width:12%}.ed-table th:nth-child(5){width:20%}.ed-table th:nth-child(6){width:11%}.ed-table th:nth-child(7){width:12%}.ed-cell-input,.ed-form input,.ed-form select,.ed-switch select{border:1px solid #d2e0e8;border-radius:8px;min-width:0;width:100%;height:37px;padding:6px 9px;background:#fff;color:#152f45;font:inherit;font-size:12px}.ed-cell-input{box-sizing:border-box}.ed-table td form{margin:0}.ed-table td .btn{white-space:nowrap}.ed-check{display:flex!important;align-items:center;flex-direction:row!important;gap:7px;min-width:0;font-size:11px}.ed-check input{width:auto;height:auto}.ed-add-grade{padding:10px 0}.ed-add-grade>summary{cursor:pointer;font-size:12px;color:#197a84;font-weight:700}.ed-form{display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin:12px 0}.ed-form label,.ed-switch label{display:flex;flex:1;flex-direction:column;gap:5px;min-width:155px;font-size:11px;font-weight:700;color:#5a7187}.ed-form>input,.ed-form>select{flex:1;min-width:110px;max-width:220px}.ed-inner{padding:16px 0 3px}.ed-item{border-top:1px solid #e8eff3;padding:13px 0;font-size:12px}.ed-item span,.ed-item small{color:#718096;font-size:11px}.ed-alert{padding:14px;background:#e7f6ec;color:#236c49;border-radius:8px;margin-bottom:14px}.ed-error{background:#fff0f0;color:#a52e40}.ed-error p{margin:5px 0}.ed-switch{display:flex;gap:10px;align-items:end;margin-bottom:16px}.ed-muted{color:#7a8a99}@media(max-width:850px){.ed-form>input,.ed-form>select{max-width:none}.ed-switch{flex-wrap:wrap}}
</style>@endpush
@push('scripts')<script>
(()=>{let p=document.getElementById('ep-year-program'),o=document.getElementById('ep-year-option');if(!p||!o)return;function update(){for(let option of o.options){if(!option.dataset.program)continue;option.disabled=option.dataset.program!==p.value;option.hidden=option.disabled;}if(o.selectedOptions[0]?.disabled)o.value='';}p.addEventListener('change',update);update()})();
const programSearch=document.getElementById('ed-program-search'),programDomain=document.getElementById('ed-program-domain'),programCount=document.getElementById('ed-program-count');
const programCards=[...document.querySelectorAll('.ed-program-card')];
const filterPrograms=()=>{
 const q=(programSearch?.value||'').trim().toLocaleLowerCase('nl');
 const domain=programDomain?.value||'';
 let visible=0;
 for(const card of programCards){
   const match=(!q||(card.dataset.name||'').includes(q)||(card.dataset.domain||'').toLocaleLowerCase('nl').includes(q))&&(!domain||card.dataset.domain===domain);
   card.hidden=!match;if(match)visible++;
 }
 if(programCount)programCount.textContent=visible+' van '+programCards.length+' studierichtingen';
};
programSearch?.addEventListener('input',filterPrograms);
programDomain?.addEventListener('change',filterPrograms);
document.querySelectorAll('.ed-edit-program').forEach(button=>button.addEventListener('click',()=>{
 const panel=document.getElementById(button.getAttribute('aria-controls'));
 if(!panel)return;
 panel.hidden=!panel.hidden;
 button.setAttribute('aria-expanded',String(!panel.hidden));
 button.textContent=panel.hidden?'Bewerken':'Sluiten';
}));
filterPrograms();
const yearSelect=document.getElementById('ed-offering-year'),subjectSelect=document.getElementById('ed-offering-subject'),hint=document.getElementById('ed-offering-hint');
const updateSubjects=()=>{
 if(!yearSelect||!subjectSelect)return;
 const year=yearSelect.selectedOptions[0],domain=year?.dataset.domain,optionName=year?.dataset.option||'';
 for(const item of subjectSelect.options){
  const valid=item.dataset.domain===domain && (!item.dataset.option || !optionName || item.dataset.option.toLowerCase()===optionName.toLowerCase());
  item.disabled=!valid;item.hidden=!valid;
 }
 if(subjectSelect.selectedOptions[0]?.disabled)subjectSelect.value=[...subjectSelect.options].find(item=>!item.disabled)?.value||'';
 if(hint)hint.textContent=subjectSelect.value?'Vakken gefilterd op domein en optie van het gekozen leerjaar.':'Geen passend vak gevonden. Voeg eerst het vak toe onder Domeinen en vakken.';
};
yearSelect?.addEventListener('change',updateSubjects);updateSubjects();
// Als iemand bij een studierichting op 'Vakken koppelen' klikte,
 // kies die studierichting automatisch op de aparte vakkenaanbodpagina.
document.querySelectorAll('.ed-link-vakken').forEach(button=>button.addEventListener('click',()=>{
  const year=[...(yearSelect?.options||[])].find(option=>option.dataset.program===button.dataset.program);
  const section=document.getElementById('vakken');
  if(section)section.open=true;
  if(year&&yearSelect){yearSelect.value=year.value;updateSubjects();}
  else if(hint)hint.textContent='Voor deze studierichting zijn nog geen leerjaren aangemaakt. Maak die eerst aan via Leerjaren.';
}));
const linkedProgram=new URLSearchParams(location.search).get('program_id');
if(linkedProgram&&yearSelect){
 const year=[...yearSelect.options].find(option=>option.dataset.program===linkedProgram);
 if(year){yearSelect.value=year.value;updateSubjects();}
 else if(hint)hint.textContent='Deze studierichting heeft nog geen leerjaren. Maak eerst een leerjaar aan via het linkermenu.';
}

// Behoud de positie en een geopend bewerkformulier na een gewone POST + redirect.
const restoreKey='artelynx.education.savePosition';
document.querySelectorAll('form[method="POST"]').forEach(form=>{
 form.addEventListener('submit',()=>{
  try{
   const card=form.closest('.ed-program-card');
   sessionStorage.setItem(restoreKey,JSON.stringify({
    school:'{{ $school->id }}', section:'{{ $section }}',
    y:window.scrollY,card:card?.dataset.programId||null,
    time:Date.now()
   }));
  }catch(error){}
 });
});
try{
 const saved=JSON.parse(sessionStorage.getItem(restoreKey)||'null');
 if(saved&&saved.school==='{{ $school->id }}'&&
    (saved.section==='{{ $section }}'||saved.section==='all')&&
    Date.now()-saved.time<120000){
   sessionStorage.removeItem(restoreKey);
   if(saved.card){
    const card=document.querySelector('.ed-program-card[data-program-id="'+saved.card+'"]');
    const edit=card?.querySelector('.ed-program-edit');
    const button=card?.querySelector('.ed-edit-program');
    if(edit&&button){edit.hidden=false;button.setAttribute('aria-expanded','true');button.textContent='Sluiten';}
   }
   requestAnimationFrame(()=>requestAnimationFrame(()=>{
    window.scrollTo({top:saved.y,behavior:'instant'});
   }));
 }
}catch(error){}
</script>@endpush
@endsection
