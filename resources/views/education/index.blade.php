@extends($layout)
@section('title','Domeinen en vakken')
@section('page-title','Domeinen en vakken')
@section('content')
<div class="page-header">
    <h1>Domeinen en vakken</h1>
    <p>Beheer de domeinen en de bijbehorende vakken van {{ $school->name }}. Alleen ongebruikte onderdelen kunnen definitief verwijderd worden; onderdelen met inschrijvingen of historiek zet je inactief.</p>
</div>
@if(session('success'))<div class="ec-message">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ec-errors"><strong>Controleer de ingevoerde gegevens:</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

<div class="ec-links">
    <a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.programs' : 'school.education.programs', $platform ? ['school_id'=>$school->id] : []) }}">Graden, studierichtingen en leerjaren</a>
    @if($canManage)
    <a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id'=>$school->id] : []) + ['mode'=>'subjects']) }}">Vakinschrijvingen koppelen vanuit DKO3</a>
    @endif
</div>
@if($platform)
<form method="GET" action="{{ route('platform.education.index') }}" class="card ec-school-switch">
    <label>Academie<select name="school_id" onchange="this.form.submit()">
    @foreach($schools as $choice)<option value="{{ $choice->id }}" @selected((int)$choice->id===(int)$school->id)>{{ $choice->name }}{{ $choice->is_active ? '' : ' (inactief)' }}</option>@endforeach
    </select></label><button class="btn" type="submit">Open academie</button>
</form>
@endif

<div class="card ec-panel">
    <div class="ec-header"><h2>1. Domeinen van de academie</h2><p>Een domein is het brede onderwijsgebied, bijvoorbeeld <strong>Beeld (Be), Muziek (Mu) of Woord (Wo)</strong> bij deze academie. Beheer hier de naam, DKO3-code en actieve status. Een ongebruikt domein kun je verwijderen; bij gekoppelde vakken, graden, studierichtingen of leerlingen gebruik je <strong>Inactief</strong>.</p></div>
    @if($canManage)
    <form class="ec-add" method="POST" action="{{ route($platform ? 'platform.education.domains.store' : 'school.education.domains.store', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
       <label>Naam<input name="name" required maxlength="150" placeholder="Bijv. Muziek" value="{{ old('name') }}"></label>
       <label>Code <small>(optioneel)</small><input name="code" maxlength="50" placeholder="Bijv. MUZ"></label>
       <button class="btn" type="submit">+ Domein toevoegen</button>
    </form>
    @endif

    <div class="ec-quickbar">
      <label>Zoek domein<input id="ec-domain-search" type="search" placeholder="Zoek op naam of code…" autocomplete="off"></label>
      <label>Sorteer domeinen<select id="ec-domain-sort"><option value="name">Naam A–Z</option><option value="name-desc">Naam Z–A</option><option value="count-desc">Meeste vakken eerst</option><option value="count-asc">Minste vakken eerst</option></select></label>
      <span class="ec-filter-count" id="ec-domain-count"></span>
    </div>
    <div class="ec-scroll"><table class="ec-table ec-domain-table" id="ec-domain-table">
      <thead><tr>
        <th>Domein</th><th>Aantal vakken</th>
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

<div class="card ec-panel">
    <div class="ec-header"><h2>2. Vakken binnen een domein</h2><p>Een vak hoort bij één domein en kan in verschillende studierichtingen of leerjaren worden aangeboden. De evaluatievorm is per vak instelbaar: <strong>KCJ</strong> (klassikaal) of <strong>ICJ</strong> (individueel). Bij KA-VR gebruikt Instrument doorgaans ICJ, de overige vakken KCJ. Verwijderen kan alleen als een vak nog geen aanbod of leerlinginschrijvingen heeft.</p></div>
    @if($canManage)
    <form class="ec-add" method="POST" action="{{ route($platform ? 'platform.education.subjects.store' : 'school.education.subjects.store', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
       <label>Domein<select name="education_domain_id" required><option value="">Kies domein</option>@foreach($domains->where('is_active',true) as $domain)<option value="{{ $domain->id }}">{{ $domain->name }}</option>@endforeach</select></label>
       <label>Vak<input name="name" required maxlength="200" placeholder="Bijv. Instrument: klassiek"></label>
       <label>Instrument / specialisatie<input name="discipline" maxlength="120" placeholder="Bijv. Piano"></label>
       <label>DKO3-code <small>(optioneel)</small><input name="code" maxlength="60" placeholder="Officiële code indien bekend"></label>
       <label>Evaluatiefiche<select name="evaluation_type"><option value="kcj">KCJ — klassikaal</option><option value="icj">ICJ — instrument (individueel)</option></select></label>
       <button class="btn" type="submit" @disabled($domains->where('is_active',true)->isEmpty())>+ Vak toevoegen</button>
    </form>
    @endif

    <form class="ec-quickbar" id="ec-subject-filter" method="GET" action="{{ route($platform ? 'platform.education.index' : 'school.education.index') }}">
      @if($platform)<input type="hidden" name="school_id" value="{{ $school->id }}">@endif
      <label>Zoek vak<input type="search" name="q" value="{{ $catalogFilters['search'] }}" placeholder="Vak, instrument of code…" autocomplete="off"></label>
      <label>Domein<select name="domain_id"><option value="">Alle domeinen</option>@foreach($domains as $domain)<option value="{{ $domain->id }}" @selected((string)$catalogFilters['selectedDomain']===(string)$domain->id)>{{ $domain->name }}</option>@endforeach</select></label>
      <label>Status<select name="status"><option value="all" @selected($catalogFilters['statusFilter']==='all')>Alle statussen</option><option value="active" @selected($catalogFilters['statusFilter']==='active')>Actief</option><option value="inactive" @selected($catalogFilters['statusFilter']==='inactive')>Inactief</option></select></label>
      <label>Sorteren<select name="sort"><option value="domain" @selected($catalogFilters['sort']==='domain')>Domein</option><option value="name" @selected($catalogFilters['sort']==='name')>Vaknaam</option><option value="status" @selected($catalogFilters['sort']==='status')>Status</option></select></label>
      <label>Volgorde<select name="direction"><option value="asc" @selected($catalogFilters['direction']==='asc')>Oplopend</option><option value="desc" @selected($catalogFilters['direction']==='desc')>Aflopend</option></select></label>
      <button class="btn" type="submit">Filteren</button>
      <a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.index' : 'school.education.index', $platform ? ['school_id'=>$school->id] : []) }}">Wissen</a>
      <span class="ec-filter-count">{{ $subjects->total() }} vakken gevonden</span>
    </form>
    <div class="ec-scroll"><table class="ec-table ec-subject-table">
      <thead><tr><th>Domein</th><th>Vaknaam</th><th>Instrument / specialisatie</th>
        @if($canManage)<th>DKO3-code</th><th>Evaluatievorm</th><th>Status wijzigen</th><th>Acties</th>
        @else<th>Evaluatievorm</th><th>Status</th>@endif
      </tr></thead>
      <tbody>
      @forelse($subjects as $subject)
      <tr>
        @if($canManage)
        <td>
          <form id="ec-subject-{{ $subject->id }}" method="POST" action="{{ route($platform ? 'platform.education.subjects.update' : 'school.education.subjects.update', ($platform ? ['school_id'=>$school->id] : []) + ['subject'=>$subject->id]) }}">@csrf @method('PUT')
            <select name="education_domain_id" aria-label="Domein voor {{ $subject->name }}">@foreach($domains as $domain)<option value="{{ $domain->id }}" @selected($domain->id===$subject->education_domain_id)>{{ $domain->name }}</option>@endforeach</select>
          </form>
        </td>
        <td><input form="ec-subject-{{ $subject->id }}" name="name" value="{{ $subject->name }}" required maxlength="200" aria-label="Vaknaam aanpassen"></td>
        <td><input form="ec-subject-{{ $subject->id }}" name="discipline" value="{{ $subject->discipline }}" maxlength="120" aria-label="Instrument of specialisatie" placeholder="Geen"></td>
        <td><input form="ec-subject-{{ $subject->id }}" name="code" value="{{ $subject->code }}" maxlength="60" aria-label="DKO3-code" placeholder="Optioneel"></td>
        <td><select form="ec-subject-{{ $subject->id }}" name="evaluation_type" aria-label="Evaluatievorm"><option value="kcj" @selected($subject->evaluation_type==='kcj')>KCJ — klassikaal</option><option value="icj" @selected($subject->evaluation_type==='icj')>ICJ — individueel</option></select></td>
        <td><select form="ec-subject-{{ $subject->id }}" name="is_active" aria-label="Status van {{ $subject->name }}"><option value="1" @selected($subject->is_active)>Actief</option><option value="0" @selected(! $subject->is_active)>Inactief</option></select></td>
        <td><div class="ec-row-actions">
          <button form="ec-subject-{{ $subject->id }}" class="btn btn-secondary" type="submit">Opslaan</button>
          <form method="POST" action="{{ route($platform ? 'platform.education.subjects.destroy' : 'school.education.subjects.destroy', ($platform ? ['school_id'=>$school->id] : []) + ['subject'=>$subject->id]) }}" onsubmit="return confirm('Vak {{ $subject->name }} verwijderen? Dit kan alleen als er geen gekoppelde inschrijvingen of vakkenaanbod zijn.')">@csrf @method('DELETE')
            <input type="hidden" name="confirm_delete" value="1"><button class="btn ec-delete-btn" type="submit">Verwijderen</button>
          </form>
        </div></td>
        @else
        <td>{{ $subject->domain?->name }}</td><td><strong>{{ $subject->name }}</strong><small>{{ $subject->code ?: '' }}</small></td><td>{{ $subject->discipline ?: '—' }}</td>
        <td>{{ strtoupper($subject->evaluation_type ?? 'kcj') }}</td>
        <td><span class="ec-pill {{ $subject->is_active ? 'ec-on' : 'ec-off' }}">{{ $subject->is_active ? 'Actief' : 'Inactief' }}</span></td>
        @endif
      </tr>
      @empty<tr><td colspan="{{ $canManage ? 7 : 5 }}">Nog geen vakken toegevoegd.</td></tr>
      @endforelse
      </tbody>
    </table></div>
    <div class="ec-pages">{{ $subjects->links('vendor.pagination.artelynx') }}</div>
</div>

<div class="card ec-panel"><h2>3. Leerlingen en vakken koppelen</h2><p>Nieuwe leerlingen en hun domeininschrijvingen importeer je onder <strong>Leerlingen → Importeren uit DKO3</strong> met de lijst <em>Alle inschrijvingen</em>. Hier in het onderwijsaanbod kun je de DKO3-lijst <em>Alle vakken</em> verwerken om bestaande leerlingen te koppelen aan vakken, leerkrachten en vestigingen. Verwijderen van domeinen of vakken wist nooit leerlinghistoriek.</p>
<a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.import' : 'school.students.import', $platform ? ['school_id'=>$school->id] : []) }}">Naar leerlingenimport</a>
</div>
@endsection
@push('styles')<style>
.ec-quickbar{display:flex;align-items:end;gap:10px;flex-wrap:wrap;background:#f6fafb;border:1px solid #e5edf2;border-radius:10px;padding:13px 15px;margin-bottom:15px}.ec-quickbar label{display:flex;flex-direction:column;gap:5px;font-weight:700;font-size:11px;color:#52677e;min-width:145px;flex:1}.ec-quickbar label:first-child{min-width:190px;flex:1.6}.ec-quickbar input,.ec-quickbar select{height:39px;border:1px solid #d5e0e8;background:#fff;border-radius:8px;padding:0 10px;font:inherit;font-size:12px;width:100%;color:#142b45}.ec-filter-count{font-size:11px;color:#70829c;white-space:nowrap;margin-bottom:11px}.ec-links{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px}.ec-panel{margin:0 0 21px}.ec-school-switch{margin-bottom:20px;display:flex;align-items:end;gap:15px}.ec-school-switch label{min-width:260px}
.ec-header{margin-bottom:20px}.ec-panel h2{font-size:18px;margin:0 0 7px}.ec-header p,.ec-panel>p{font-size:12px;line-height:1.8;color:#718096;margin:0 0 16px}
.ec-add{display:flex;align-items:end;gap:11px;flex-wrap:wrap;background:#f6fafb;border:1px solid #e5edf2;padding:16px;border-radius:10px;margin-bottom:16px}
.ec-add label,.ec-school-switch label{display:flex;flex-direction:column;gap:6px;font-size:11px;font-weight:750;color:#52677e;flex:1;min-width:150px}.ec-add small{font-weight:400}
.ec-add input,.ec-add select,.ec-inline input,.ec-inline select,.ec-school-switch select{height:39px;min-width:0;width:100%;border:1px solid #d5e0e8;border-radius:8px;background:#fff;padding:0 10px;font:inherit;font-size:12px;color:#142b45}
.ec-scroll{overflow-x:auto}.ec-table{width:100%;border-collapse:collapse}.ec-table th,.ec-table td{padding:13px 10px;border-bottom:1px solid #e9eef2;font-size:12px;text-align:left;vertical-align:middle}
.ec-table th{font-size:10px;text-transform:uppercase;color:#718096}.ec-table small{display:block;color:#8090a0;margin-top:4px}
.ec-table input,.ec-table select{height:39px;min-width:0;width:100%;border:1px solid #d5e0e8;border-radius:8px;background:#fff;padding:0 10px;font:inherit;font-size:12px;color:#142b45}.ec-table form{margin:0}.ec-table .btn{white-space:nowrap}.ec-row-actions{display:flex;gap:8px;align-items:center;flex-wrap:nowrap}.ec-row-actions .btn{min-height:39px}.ec-domain-table{min-width:940px}.ec-subject-table{min-width:1250px}.ec-domain-table th:nth-child(1){min-width:150px}.ec-domain-table th:nth-child(2){min-width:105px}.ec-domain-table th:nth-child(3){min-width:180px}.ec-domain-table th:nth-child(4){min-width:130px}.ec-domain-table th:nth-child(5){min-width:130px}.ec-domain-table th:nth-child(6){min-width:210px}.ec-subject-table th:nth-child(1){min-width:125px}.ec-subject-table th:nth-child(2){min-width:195px}.ec-subject-table th:nth-child(3){min-width:175px}.ec-subject-table th:nth-child(4){min-width:120px}.ec-subject-table th:nth-child(5){min-width:155px}.ec-subject-table th:nth-child(6){min-width:125px}.ec-subject-table th:nth-child(7){min-width:215px}.ec-delete-btn{background:transparent!important;color:#a33c46!important;border:1px solid #e8c9cd!important;font-size:11px!important;padding:9px 12px!important}.ec-delete-btn:hover{background:#fff0f1!important}
.ec-pill{font-size:10px;font-weight:700;padding:5px 9px;border-radius:15px}.ec-on{background:#e6f5ef;color:#277653}.ec-off{background:#fcecec;color:#ac4848}
.ec-message,.ec-errors{padding:14px;border-radius:9px;margin-bottom:17px;background:#eaf7ef;color:#256c50}.ec-errors{background:#fff0f0;color:#9f3540}.ec-pages{margin-top:16px}
@media(max-width:650px){.ec-school-switch{flex-direction:column;align-items:stretch}.ec-inline{min-width:400px}}
</style>@endpush

@push('scripts')
<script>
(()=>{
const table=document.getElementById('ec-domain-table'),search=document.getElementById('ec-domain-search'),sort=document.getElementById('ec-domain-sort'),count=document.getElementById('ec-domain-count');
if(table && search && sort){
const body=table.querySelector('tbody'),rows=[...body.querySelectorAll('tr[data-name]')];
const update=()=>{const q=search.value.toLocaleLowerCase().trim();const filtered=rows.filter(r=>r.dataset.name.includes(q)||r.dataset.code.includes(q));const mode=sort.value;
filtered.sort((a,b)=>mode==='count-desc' ? Number(b.dataset.count)-Number(a.dataset.count) : mode==='count-asc' ? Number(a.dataset.count)-Number(b.dataset.count) : mode==='name-desc' ? b.dataset.name.localeCompare(a.dataset.name,'nl') : a.dataset.name.localeCompare(b.dataset.name,'nl'));
rows.forEach(r=>r.hidden=true);filtered.forEach(r=>{r.hidden=false;body.appendChild(r);});count.textContent=filtered.length+' domeinen zichtbaar';};
search.addEventListener('input',update);sort.addEventListener('change',update);update();
}
})();
</script>
@endpush
