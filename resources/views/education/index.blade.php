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
    <div class="ec-scroll"><table class="ec-table"><thead><tr><th>Domein</th><th>Vakken</th><th>Status</th>@if($canManage)<th>Beheer</th>@endif</tr></thead><tbody>
    @forelse($domains as $domain)<tr>
       <td><strong>{{ $domain->name }}</strong><small>{{ $domain->code ?: 'Geen code' }}</small></td>
       <td>{{ $domain->subjects_count }}</td>
       <td><span class="ec-pill {{ $domain->is_active ? 'ec-on' : 'ec-off' }}">{{ $domain->is_active ? 'Actief' : 'Inactief' }}</span></td>
       @if($canManage)<td>
           <form class="ec-inline" method="POST" action="{{ route($platform ? 'platform.education.domains.update' : 'school.education.domains.update', ($platform ? ['school_id'=>$school->id] : []) + ['domain'=>$domain->id]) }}">@csrf @method('PUT')
             <input name="name" value="{{ $domain->name }}" required maxlength="150" aria-label="Domeinnaam">
             <input name="code" value="{{ $domain->code }}" maxlength="50" aria-label="Domeincode" placeholder="Code">
             <select name="is_active" aria-label="Domeinstatus"><option value="1" @selected($domain->is_active)>Actief</option><option value="0" @selected(! $domain->is_active)>Inactief</option></select>
             <button class="btn btn-secondary" type="submit">Opslaan</button>
           </form>
           <form class="ec-delete" method="POST" action="{{ route($platform ? 'platform.education.domains.destroy' : 'school.education.domains.destroy', ($platform ? ['school_id'=>$school->id] : []) + ['domain'=>$domain->id]) }}" onsubmit="return confirm('Domein {{ $domain->name }} verwijderen? Dit kan alleen als er geen gekoppelde gegevens zijn.')">@csrf @method('DELETE')
             <input type="hidden" name="confirm_delete" value="1"><button class="btn ec-delete-btn" type="submit">Verwijderen</button>
           </form>
       </td>@endif
    </tr>@empty<tr><td colspan="{{ $canManage ? 4 : 3 }}">Nog geen domeinen toegevoegd.</td></tr>@endforelse
    </tbody></table></div>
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
    <div class="ec-scroll"><table class="ec-table"><thead><tr><th>Domein</th><th>Vak</th><th>Specialisatie</th><th>Evaluatie</th><th>Status</th>@if($canManage)<th>Beheer</th>@endif</tr></thead><tbody>
    @forelse($subjects as $subject)<tr>
        <td>{{ $subject->domain?->name }}</td><td><strong>{{ $subject->name }}</strong><small>{{ $subject->code ?: '' }}</small></td>
        <td>{{ $subject->discipline ?: '—' }}</td>
        <td><span class="ec-pill {{ $subject->evaluation_type === 'icj' ? 'ec-on' : '' }}">{{ strtoupper($subject->evaluation_type ?? 'kcj') }}</span></td>
        <td><span class="ec-pill {{ $subject->is_active ? 'ec-on' : 'ec-off' }}">{{ $subject->is_active ? 'Actief' : 'Inactief' }}</span></td>
        @if($canManage)<td>
            <form class="ec-inline" method="POST" action="{{ route($platform ? 'platform.education.subjects.update' : 'school.education.subjects.update', ($platform ? ['school_id'=>$school->id] : []) + ['subject'=>$subject->id]) }}">@csrf @method('PUT')
                <select name="education_domain_id" aria-label="Domein">@foreach($domains as $domain)<option value="{{ $domain->id }}" @selected($domain->id===$subject->education_domain_id)>{{ $domain->name }}</option>@endforeach</select>
                <input name="name" value="{{ $subject->name }}" required maxlength="200" aria-label="Vaknaam">
                <input name="discipline" value="{{ $subject->discipline }}" maxlength="120" aria-label="Specialisatie" placeholder="Instrument">
                <input name="code" value="{{ $subject->code }}" maxlength="60" aria-label="Code" placeholder="Code">
                <select name="evaluation_type" aria-label="Evaluatiefiche"><option value="kcj" @selected($subject->evaluation_type==='kcj')>KCJ</option><option value="icj" @selected($subject->evaluation_type==='icj')>ICJ</option></select>
                <select name="is_active" aria-label="Vakstatus"><option value="1" @selected($subject->is_active)>Actief</option><option value="0" @selected(! $subject->is_active)>Inactief</option></select>
                <button class="btn btn-secondary" type="submit">Opslaan</button>
            </form>
            <form class="ec-delete" method="POST" action="{{ route($platform ? 'platform.education.subjects.destroy' : 'school.education.subjects.destroy', ($platform ? ['school_id'=>$school->id] : []) + ['subject'=>$subject->id]) }}" onsubmit="return confirm('Vak {{ $subject->name }} verwijderen? Dit kan alleen als er geen gekoppelde inschrijvingen of vakkenaanbod zijn.')">@csrf @method('DELETE')
                <input type="hidden" name="confirm_delete" value="1"><button class="btn ec-delete-btn" type="submit">Verwijderen</button>
            </form>
        </td>@endif
    </tr>@empty<tr><td colspan="{{ $canManage ? 6 : 5 }}">Nog geen vakken toegevoegd.</td></tr>@endforelse
    </tbody></table></div>
    <div class="ec-pages">{{ $subjects->links('vendor.pagination.artelynx') }}</div>
</div>

<div class="card ec-panel"><h2>3. Leerlingen en vakken koppelen</h2><p>Nieuwe leerlingen en hun domeininschrijvingen importeer je onder <strong>Leerlingen → Importeren uit DKO3</strong> met de lijst <em>Alle inschrijvingen</em>. Hier in het onderwijsaanbod kun je de DKO3-lijst <em>Alle vakken</em> verwerken om bestaande leerlingen te koppelen aan vakken, leerkrachten en vestigingen. Verwijderen van domeinen of vakken wist nooit leerlinghistoriek.</p>
<a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.import' : 'school.students.import', $platform ? ['school_id'=>$school->id] : []) }}">Naar leerlingenimport</a>
</div>
@endsection
@push('styles')<style>
.ec-links{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px}.ec-panel{margin:0 0 21px}.ec-school-switch{margin-bottom:20px;display:flex;align-items:end;gap:15px}.ec-school-switch label{min-width:260px}
.ec-header{margin-bottom:20px}.ec-panel h2{font-size:18px;margin:0 0 7px}.ec-header p,.ec-panel>p{font-size:12px;line-height:1.8;color:#718096;margin:0 0 16px}
.ec-add{display:flex;align-items:end;gap:11px;flex-wrap:wrap;background:#f6fafb;border:1px solid #e5edf2;padding:16px;border-radius:10px;margin-bottom:16px}
.ec-add label,.ec-school-switch label{display:flex;flex-direction:column;gap:6px;font-size:11px;font-weight:750;color:#52677e;flex:1;min-width:150px}.ec-add small{font-weight:400}
.ec-add input,.ec-add select,.ec-inline input,.ec-inline select,.ec-school-switch select{height:39px;min-width:0;width:100%;border:1px solid #d5e0e8;border-radius:8px;background:#fff;padding:0 10px;font:inherit;font-size:12px;color:#142b45}
.ec-scroll{overflow-x:auto}.ec-table{width:100%;border-collapse:collapse}.ec-table th,.ec-table td{padding:13px 10px;border-bottom:1px solid #e9eef2;font-size:12px;text-align:left;vertical-align:middle}
.ec-table th{font-size:10px;text-transform:uppercase;color:#718096}.ec-table small{display:block;color:#8090a0;margin-top:4px}
.ec-inline{display:flex;gap:6px;align-items:center;min-width:420px}.ec-inline input{min-width:90px}.ec-inline select{min-width:90px}.ec-inline .btn{white-space:nowrap}.ec-delete{margin-top:7px}.ec-delete-btn{background:transparent!important;color:#a33c46!important;border:1px solid #e8c9cd!important;font-size:11px!important;padding:7px 12px!important}.ec-delete-btn:hover{background:#fff0f1!important}
.ec-pill{font-size:10px;font-weight:700;padding:5px 9px;border-radius:15px}.ec-on{background:#e6f5ef;color:#277653}.ec-off{background:#fcecec;color:#ac4848}
.ec-message,.ec-errors{padding:14px;border-radius:9px;margin-bottom:17px;background:#eaf7ef;color:#256c50}.ec-errors{background:#fff0f0;color:#9f3540}.ec-pages{margin-top:16px}
@media(max-width:650px){.ec-school-switch{flex-direction:column;align-items:stretch}.ec-inline{min-width:400px}}
</style>@endpush
