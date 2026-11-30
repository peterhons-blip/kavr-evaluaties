@extends($layout)
@section('title','Leerlingen')
@section('page-title','Leerlingen')
@section('content')
<div class="page-header"><h1>Leerlingen</h1><p>Leerlingen van {{ $school->name }}. Het DKO3-stamnummer is uniek binnen deze academie.</p></div>
@if(session('success'))<div class="st-notice">{{ session('success') }}</div>@endif
@if($errors->any())<div class="st-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="card">
    <div class="st-heading"><div><h2>Leerlingenoverzicht</h2><p>{{ $students->total() }} leerlingen volgens de huidige filters</p></div>
        @if($canManage)<div class="st-actions">
            <a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.import' : 'school.students.import', $platform ? ['school_id' => $school->id] : []) }}">↓ Importeren uit DKO3</a>
            <a class="btn" href="{{ route($platform ? 'platform.students.create' : 'school.students.create', $platform ? ['school_id' => $school->id] : []) }}">+ Leerling toevoegen</a>
        </div>@endif
    </div>
    <form method="GET" class="st-filters" action="{{ route($platform ? 'platform.students.index' : 'school.students.index') }}">
        @if($platform)<label>Academie<select name="school_id" onchange="this.form.submit()">@foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($choice->id === $school->id)>{{ $choice->name }}{{ $choice->is_active ? '' : ' (inactief)' }}</option>@endforeach</select></label>@endif
        <label>Zoeken<input type="search" name="q" value="{{ $search }}" placeholder="Naam, voornaam of stamnummer"></label>
        <label>Schooljaar<select name="school_year"><option value="">Alle schooljaren</option>@foreach($schoolYears as $year)<option value="{{ $year }}" @selected($schoolYearFilter===$year)>{{ $year }}</option>@endforeach</select></label>
        <label>Vestigingsplaats<select name="location_id"><option value="">Alle vestigingen</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected((string)$locationId===(string)$location->id)>{{ $location->name }}</option>@endforeach</select></label>
        <label>Status leerling<select name="status"><option value="all" @selected($status==='all')>Alle leerlingen</option><option value="active" @selected($status==='active')>Actief</option><option value="inactive" @selected($status==='inactive')>Inactief</option><option value="deleted" @selected($status==='deleted')>Verwijderd (herstelbaar)</option></select></label>
        <button class="btn" type="submit">Zoeken</button>
    </form>
    @if($canManage)
    <form method="POST" id="st-bulk" class="st-bulk" action="{{ route($platform ? 'platform.students.bulk' : 'school.students.bulk', $platform ? ['school_id'=>$school->id] : []) }}">
        @csrf
        <div class="st-bulk-main">
            <span class="st-bulk-count" id="st-selected-count" aria-live="polite">0 leerlingen geselecteerd</span>
            <label class="st-bulk-action">
                <select name="action" id="st-bulk-action" required aria-label="Actie voor geselecteerde leerlingen">
                    <option value="">Kies een actie…</option>
                    @if($status === 'deleted')
                        <option value="restore">Leerlingen herstellen</option>
                    @else
                        <option value="activate">Leerlingen activeren</option>
                        <option value="deactivate">Leerlingen deactiveren</option>
                        <option value="delete">Leerlingen verwijderen (herstelbaar)</option>
                    @endif
                </select>
            </label>
            <button type="submit" class="btn">Toepassen</button>
        </div>
        <label class="st-confirm" id="st-confirm-box" hidden><input type="checkbox" name="confirm_delete" value="1" id="st-confirm-delete"> Ik bevestig dat ik de geselecteerde leerlingen wil verwijderen. Ze blijven herstelbaar.</label>
        <p class="st-bulk-help">Vink leerlingen aan in de tabel. Je selecteert alleen leerlingen op deze pagina (maximaal 25).</p>
    </form>
    @endif
    <div class="st-scroll"><table class="st-table">
        <thead><tr>@if($canManage)<th><input type="checkbox" id="st-select-all" aria-label="Alle leerlingen op deze pagina selecteren"></th>@endif<th>Stamnummer</th><th>Familienaam</th><th>Voornaam</th><th>Status</th><th>Domeinen</th><th>Schooljaren</th><th>Vestigingsplaatsen (per vak)</th>@if($canManage)<th>Acties</th>@endif</tr></thead>
        <tbody>@forelse($students as $student)<tr>
            @if($canManage)<td><input type="checkbox" class="st-select" name="student_ids[]" value="{{ $student->id }}" form="st-bulk" aria-label="Selecteer {{ $student->full_name }}"></td>@endif
            <td><strong>{{ $student->dko3_stamnummer }}</strong></td>
            <td>{{ $student->last_name }}</td><td>{{ $student->first_name }}</td>
            <td><span class="st-pill {{ $student->is_active ? 'st-on' : 'st-off' }}">{{ $student->trashed() ? 'Verwijderd' : ($student->is_active ? 'Actief' : 'Inactief') }}</span></td>
            <td>
                @php
                    $domainNames = $student->schoolYears
                        ->filter(fn ($year) => ! $schoolYearFilter || $year->school_year === $schoolYearFilter)
                        ->flatMap(fn ($year) => $year->domainEnrollments)
                        ->filter(fn ($enrollment) => $enrollment->is_active)
                        ->map(fn ($enrollment) => $enrollment->domain?->name)
                        ->filter()->unique()->sort()->values();
                @endphp
                @forelse($domainNames as $domainName)<span class="st-year">{{ $domainName }}</span>@empty<span class="st-muted">Nog geen domein</span>@endforelse
            </td>
            <td>@forelse($student->schoolYears as $year)<span class="st-year">{{ $year->school_year }} ({{ $year->status === 'enrolled' ? 'ingeschreven' : 'afgesloten' }})</span>@empty<span class="st-muted">Nog niet gekoppeld</span>@endforelse</td>
            <td>
                @php
                    $locationNames = $student->schoolYears
                        ->filter(fn ($year) => ! $schoolYearFilter || $year->school_year === $schoolYearFilter)
                        ->flatMap(fn ($year) => $year->subjects)
                        ->flatMap(fn ($enrollment) => $enrollment->assignments)
                        ->map(fn ($assignment) => $assignment->location?->name)
                        ->filter()->unique()->sort()->values();
                @endphp
                @forelse($locationNames as $locationName)<span class="st-year">{{ $locationName }}</span>@empty<span class="st-muted">Nog geen vaklocatie</span>@endforelse
            </td>
            @if($canManage)<td>@if($student->trashed())<span class="st-muted">Selecteer om te herstellen</span>@else<a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.edit' : 'school.students.edit', ($platform ? ['school_id' => $school->id] : []) + ['student' => $student->id]) }}">Bewerken</a>@endif</td>@endif
        </tr>@empty<tr><td colspan="{{ $canManage ? 9 : 7 }}" class="st-empty">Geen leerlingen gevonden. Importeer een DKO3-export of pas je filters aan.</td></tr>@endforelse</tbody>
    </table></div>
    <div class="st-pages">{{ $students->links('vendor.pagination.artelynx') }}</div>
</div>
@endsection
@push('styles')
<style>

.st-bulk{display:flex;flex-direction:column;align-items:flex-start;gap:8px;padding:13px 17px;background:#eff8f8;border:1px solid #d5e7e9;border-radius:10px;margin-bottom:16px}
.st-bulk-main{display:flex;align-items:center;gap:12px;flex-wrap:wrap;width:100%}
.st-bulk-count{font-size:12px;font-weight:700;color:#284d60;min-width:170px}
.st-bulk-action{display:block!important;min-width:250px}
.st-bulk-action select{height:40px;width:100%;border:1px solid #cddbe4;border-radius:8px;background:#fff;padding:0 12px;color:#142b45;font-size:12px}
.st-bulk .st-confirm{display:flex;flex-direction:row;align-items:center;gap:9px;font-size:12px;font-weight:600;line-height:1.45;margin:4px 0}
.st-bulk .st-confirm[hidden]{display:none!important}
.st-bulk-help{font-size:11px;color:#62788a;margin:0}
.st-select,#st-select-all{width:16px;height:16px}
@media(max-width:600px){.st-bulk-main{align-items:stretch}.st-bulk-count{width:100%}.st-bulk-action{flex:1;min-width:180px}}
.st-notice,.st-error{border-radius:9px;padding:13px 17px;margin-bottom:17px;background:#eaf7ef;color:#236e4d}.st-error{background:#fff0f0;color:#a32d39}
.st-heading{display:flex;align-items:center;justify-content:space-between;gap:15px;flex-wrap:wrap;margin-bottom:20px}.st-heading h2{margin:0;font-size:18px}.st-heading p{margin:5px 0;color:#718096;font-size:12px}.st-actions{display:flex;gap:9px;flex-wrap:wrap}
.st-filters{display:flex;align-items:end;gap:12px;flex-wrap:wrap;background:#f6fafb;padding:17px;border:1px solid #e3ecf0;border-radius:10px;margin-bottom:20px}
.st-filters label{display:flex;flex:1;min-width:170px;flex-direction:column;gap:6px;color:#475d73;font-size:11px;font-weight:700}
.st-filters input,.st-filters select{height:41px;border:1px solid #cddbe4;border-radius:8px;padding:0 12px;font:inherit;color:#142b45;background:white}
.st-scroll{overflow-x:auto}.st-table{border-collapse:collapse;width:100%}.st-table th,.st-table td{padding:13px 11px;border-bottom:1px solid #edf1f5;text-align:left;font-size:12px}.st-table th{color:#718096;font-size:10px;text-transform:uppercase}.st-table tr:hover td{background:#f9fbfc}
.st-year{display:inline-block;margin:2px 4px 2px 0;font-size:10px;padding:4px 8px;background:#edf3f6;border-radius:9px}.st-muted{color:#718096}.st-pill{display:inline-block;font-size:10px;font-weight:800;border-radius:15px;padding:5px 9px}.st-on{background:#e6f4ed;color:#277653}.st-off{background:#fcecec;color:#ac4848}.st-empty{text-align:center;padding:30px!important;color:#718096}.st-pages{margin-top:19px}
</style>
@endpush

@push('scripts')<script>
(()=>{
const all=document.getElementById('st-select-all'), checks=()=>[...document.querySelectorAll('.st-select')];
const action=document.getElementById('st-bulk-action'),box=document.getElementById('st-confirm-box');
const confirmation=document.getElementById('st-confirm-delete'),form=document.getElementById('st-bulk');
const counter=document.getElementById('st-selected-count');
if(!form)return;
const refresh=()=>{const items=checks(),n=items.filter(x=>x.checked).length;counter.textContent=n+' '+(n===1?'leerling geselecteerd':'leerlingen geselecteerd');if(all){all.checked=items.length>0&&n===items.length;all.indeterminate=n>0&&n<items.length;}};
if(all)all.addEventListener('change',()=>{checks().forEach(x=>x.checked=all.checked);refresh();});
checks().forEach(x=>x.addEventListener('change',refresh));refresh();
if(action)action.addEventListener('change',()=>{const removing=action.value==='delete';box.hidden=!removing;confirmation.required=removing;if(!removing)confirmation.checked=false;});
form.addEventListener('submit',e=>{const n=checks().filter(x=>x.checked).length;if(!n){e.preventDefault();alert('Selecteer minstens één leerling.');return;}if(!window.confirm(action.value==='delete'?'Wil je '+n+' '+(n===1?'leerling':'leerlingen')+' verwijderen? Dit kan later hersteld worden.':'Actie uitvoeren voor '+n+' '+(n===1?'leerling':'leerlingen')+'?'))e.preventDefault();});
})();
</script>@endpush
