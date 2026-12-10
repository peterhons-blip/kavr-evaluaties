@extends($layout)
@section('title','Leerlingen')
@section('page-title','Leerlingen')
@section('content')
<div class="page-header"><h1>Leerlingen</h1><p>Leerlingen van {{ $school->name }}. Het DKO3-stamnummer is uniek binnen deze academie.</p></div>
@if(session('success'))<div class="st-notice">{{ session('success') }}</div>@endif
@if($errors->any())<div class="st-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="card">
    <div class="st-heading"><div><h2>Leerlingenoverzicht</h2><p id="st-total-count">{{ $students->total() }} leerlingen volgens de huidige filters</p></div>
        @if($canManage)<div class="st-actions">
            <a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.import' : 'school.students.import', $platform ? ['school_id' => $school->id] : []) }}">↓ Importeren uit DKO3</a>
            <a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id'=>$school->id] : []) + ['mode'=>'subjects']) }}">↓ Leerling-vakken importeren</a>
            <a class="btn" href="{{ route($platform ? 'platform.students.create' : 'school.students.create', $platform ? ['school_id' => $school->id] : []) }}">+ Leerling toevoegen</a>
        </div>@endif
    </div>
    <form method="GET" id="st-filter-form" class="st-filters" action="{{ route($platform ? 'platform.students.index' : 'school.students.index') }}">
        @if($platform)<label>Academie<select name="school_id" onchange="this.form.querySelectorAll('.st-domain-options input').forEach(box=>box.checked=false); this.form.elements.namedItem('location_id').value=''; this.form.elements.namedItem('school_year').value=''; this.form.submit()">@foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($choice->id === $school->id)>{{ $choice->name }}{{ $choice->is_active ? '' : ' (inactief)' }}</option>@endforeach</select></label>@endif
        <label>Zoeken<input type="search" name="q" value="{{ $search }}" placeholder="Naam, voornaam of stamnummer"></label>
        <label>Schooljaar<select name="school_year"><option value="">Alle schooljaren</option>@foreach($schoolYears as $year)<option value="{{ $year }}" @selected($schoolYearFilter===$year)>{{ $year }}</option>@endforeach</select></label>
        <div class="st-domain-filter">
            <span class="st-domain-label" id="st-domain-label">Domeinen</span>
            <details class="st-domain-picker">
                <summary aria-labelledby="st-domain-label st-domain-summary"><span id="st-domain-summary">{{ count($selectedDomains) ? count($selectedDomains).' geselecteerd' : 'Alle domeinen' }}</span><span aria-hidden="true">▾</span></summary>
                <div class="st-domain-options">
                    @foreach($domains as $domain)
                        <label><input type="checkbox" name="domain_ids[]" value="{{ $domain->id }}" @checked(in_array((string)$domain->id,$selectedDomains,true))><span>{{ $domain->name }}</span></label>
                    @endforeach
                    <label><input type="checkbox" name="domain_ids[]" value="none" @checked(in_array('none',$selectedDomains,true))><span>Nog geen domein</span></label>
                    <button type="button" class="st-domain-clear">Alle domeinen tonen</button>
                </div>
            </details>
        </div>
        <label>Vestigingsplaats<select name="location_id"><option value="">Alle vestigingen</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected((string)$locationId===(string)$location->id)>{{ $location->name }}</option>@endforeach</select></label>
        <label>Status leerling<select name="status"><option value="all" @selected($status==='all')>Alle leerlingen</option><option value="active" @selected($status==='active')>Actief</option><option value="inactive" @selected($status==='inactive')>Inactief</option><option value="deleted" @selected($status==='deleted')>Verwijderd (herstelbaar)</option></select></label>
        <label class="st-page-size">Per pagina<select name="per_page">@foreach([25,50,100] as $size)<option value="{{ $size }}" @selected($perPage===$size)>{{ $size }}</option>@endforeach</select></label>
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <button class="btn st-filter-apply" type="submit">Zoeken</button>
        <a class="btn btn-secondary st-clear-filters" href="{{ route($platform ? 'platform.students.index' : 'school.students.index', $platform ? ['school_id'=>$school->id] : []) }}">Filters wissen</a>
        <span class="st-filter-hint" id="st-filter-status" role="status" aria-live="polite">Filters worden automatisch toegepast</span>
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
        <p class="st-bulk-help">Vink leerlingen aan in de tabel. Je selecteert alleen leerlingen op deze pagina (maximaal 100).</p>
    </form>
    @endif
    <div id="st-student-results">
    <div class="st-scroll"><table class="st-table">
        <thead><tr>@if($canManage)<th><input type="checkbox" id="st-select-all" aria-label="Alle leerlingen op deze pagina selecteren"></th>@endif<th><button type="button" class="st-sort" data-sort="number" aria-label="Sorteer op number">Stamnummer <span class="st-arrow" aria-hidden="true">{{ $sort==='number' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="st-sort" data-sort="last_name" aria-label="Sorteer op last_name">Familienaam <span class="st-arrow" aria-hidden="true">{{ $sort==='last_name' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="st-sort" data-sort="first_name" aria-label="Sorteer op first_name">Voornaam <span class="st-arrow" aria-hidden="true">{{ $sort==='first_name' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="st-sort" data-sort="status" aria-label="Sorteer op status">Status <span class="st-arrow" aria-hidden="true">{{ $sort==='status' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="st-sort" data-sort="domain" aria-label="Sorteer op domein">Domeinen <span class="st-arrow" aria-hidden="true">{{ $sort==='domain' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th><button type="button" class="st-sort" data-sort="school_year" aria-label="Sorteer op schooljaar">Schooljaren <span class="st-arrow" aria-hidden="true">{{ $sort==='school_year' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th><th>Vestigingsplaatsen (per vak)</th>@if($canManage)<th>Acties</th>@endif</tr></thead>
        <tbody>@forelse($students as $student)<tr>
            @if($canManage)<td><input type="checkbox" class="st-select" name="student_ids[]" value="{{ $student->id }}" form="st-bulk" aria-label="Selecteer {{ $student->full_name }}"></td>@endif
            <td><strong>{{ $student->dko3_stamnummer }}</strong></td>
            @php $dossierUrl=(!$student->trashed())?route($platform?'platform.students.show':'school.students.show',($platform?['school_id'=>$school->id]:[])+['student'=>$student->id]+($schoolYearFilter?['school_year'=>$schoolYearFilter]:[])):null; @endphp
            <td>@if($dossierUrl)<a class="st-dossier-link" href="{{ $dossierUrl }}" title="Leerlingdossier raadplegen">{{ $student->last_name }}</a>@else{{ $student->last_name }}@endif</td><td>@if($dossierUrl)<a class="st-dossier-link st-dossier-first" href="{{ $dossierUrl }}">{{ $student->first_name }}</a>@else{{ $student->first_name }}@endif</td>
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
                        ->filter(fn ($assignment) => !$assignment->ended_at)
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
</div>
@endsection
@push('styles')
<style>.st-dossier-link{color:#176b70;text-decoration:none;font-weight:650}.st-dossier-first{font-weight:500}.st-dossier-link:hover,.st-dossier-link:focus-visible{text-decoration:underline;color:#12545a}</style>
<style>

.st-sort{font:inherit;font-weight:800;text-transform:uppercase;white-space:nowrap;cursor:pointer;border:0;background:transparent;color:inherit;padding:5px 2px}.st-sort:hover,.st-sort:focus-visible{color:#168b93}.st-arrow{color:#14999f;margin-left:4px;font-size:11px}.st-results-loading{opacity:.55;pointer-events:none}.st-bulk{display:flex;flex-direction:column;align-items:flex-start;gap:8px;padding:13px 17px;background:#eff8f8;border:1px solid #d5e7e9;border-radius:10px;margin-bottom:16px}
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
.st-filters{display:flex;align-items:end;gap:12px;flex-wrap:wrap;background:#f6fafb;padding:16px;border:1px solid #e3ecf0;border-radius:10px;margin-bottom:20px}.st-filters .st-clear-filters,.st-filters .st-filter-apply{height:41px;white-space:nowrap}.st-filter-hint{align-self:center;color:#718096;font-size:11px;white-space:nowrap;margin-top:16px}@media(max-width:700px){.st-filters label{flex:1 1 100%!important}.st-filters .st-clear-filters,.st-filters .st-filter-apply{width:100%}.st-filter-hint{margin:0}}
.st-filters label{display:flex;flex:1;min-width:170px;flex-direction:column;gap:6px;color:#475d73;font-size:11px;font-weight:700}
.st-filters input,.st-filters select{height:41px;border:1px solid #cddbe4;border-radius:8px;padding:0 12px;font:inherit;color:#142b45;background:white}
.st-scroll{overflow-x:auto}.st-table{border-collapse:collapse;width:100%}.st-table th,.st-table td{padding:6px 9px;vertical-align:middle;line-height:1.35;border-bottom:1px solid #edf1f5;text-align:left;font-size:12px}.st-table th{color:#718096;font-size:10px;text-transform:uppercase}.st-table tr:hover td{background:#f9fbfc}
.st-year{display:inline-block;margin:1px 3px 1px 0;font-size:10px;padding:2px 6px;background:#edf3f6;border-radius:9px}.st-muted{color:#718096}.st-pill{display:inline-block;font-size:10px;font-weight:800;border-radius:15px;padding:3px 7px}.st-on{background:#e6f4ed;color:#277653}.st-off{background:#fcecec;color:#ac4848}.st-empty{text-align:center;padding:30px!important;color:#718096}.st-pages{margin-top:19px}
.st-table td .btn{min-height:0;height:auto;padding:5px 9px;font-size:11px;line-height:1.3}.st-filters label.st-page-size{flex:0 1 95px;min-width:95px}.st-table th{padding-top:8px;padding-bottom:8px}.st-table .st-sort{padding:2px 0}
.st-domain-filter{flex:1;min-width:170px;display:flex;flex-direction:column;gap:6px}.st-domain-label{color:#475d73;font-size:11px;font-weight:700}.st-domain-picker{position:relative}.st-domain-picker summary{height:41px;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;gap:8px;list-style:none;padding:0 12px;border:1px solid #cddbe4;border-radius:8px;background:#fff;color:#142b45;font-size:12px;cursor:pointer}.st-domain-picker summary::-webkit-details-marker{display:none}.st-domain-options{position:absolute;top:calc(100% + 5px);left:0;min-width:100%;width:max-content;max-width:260px;max-height:300px;overflow:auto;z-index:20;background:#fff;border:1px solid #cddbe4;border-radius:8px;padding:8px;box-shadow:0 8px 22px #142b4520;box-sizing:border-box}.st-filters .st-domain-options label{display:flex;flex-direction:row;align-items:center;gap:8px;min-width:0;font-size:12px;padding:6px 5px;cursor:pointer}.st-filters .st-domain-options input{width:15px;height:15px;padding:0;margin:0;flex-shrink:0;accent-color:#187f83}.st-domain-clear{font:inherit;font-size:11px;color:#187f83;border:0;background:transparent;padding:7px 5px;cursor:pointer;text-align:left;width:100%;border-top:1px solid #edf1f5}.st-domain-options label:hover{background:#f6fafb}
</style>
@endpush

@push('scripts')<script>
(()=>{
const filter=document.getElementById('st-filter-form'),results=document.getElementById('st-student-results'),total=document.getElementById('st-total-count'),filterStatus=document.getElementById('st-filter-status');
const bulk=document.getElementById('st-bulk'),action=document.getElementById('st-bulk-action');
const confirmation=document.getElementById('st-confirm-delete'),confirmationBox=document.getElementById('st-confirm-box');
const counter=document.getElementById('st-selected-count');
const all=()=>document.getElementById('st-select-all'),checks=()=>[...document.querySelectorAll('#st-student-results .st-select')];
const refreshSelection=()=>{
  const items=checks(),n=items.filter(item=>item.checked).length;
  if(counter)counter.textContent=n+' '+(n===1?'leerling geselecteerd':'leerlingen geselecteerd');
  if(all()){all().checked=n>0&&n===items.length;all().indeterminate=n>0&&n<items.length;}
};
if(bulk){
  bulk.addEventListener('submit',event=>{
    const n=checks().filter(item=>item.checked).length;
    if(!n){event.preventDefault();alert('Selecteer minstens één leerling.');return;}
    if(!window.confirm(action.value==='delete'?'Wil je '+n+' '+(n===1?'leerling':'leerlingen')+' verwijderen? Dit kan later hersteld worden.':'Actie uitvoeren voor '+n+' '+(n===1?'leerling':'leerlingen')+'?'))event.preventDefault();
  });
  action.addEventListener('change',()=>{
    const removing=action.value==='delete';
    confirmationBox.hidden=!removing;confirmation.required=removing;
    if(!removing)confirmation.checked=false;
  });
}
if(!filter||!results)return;
let timeout=null,controller=null;
const buildUrl=()=>{const params=new URLSearchParams(new FormData(filter));params.delete('page');return filter.action+'?'+params.toString();};
const fetchResults=async(url,push=true)=>{
  controller?.abort();
  const current=new AbortController();controller=current;
  results.classList.add('st-results-loading');
  if(filterStatus)filterStatus.textContent='Zoeken…';
  try{
    const response=await fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'},credentials:'same-origin',signal:current.signal});
    if(!response.ok)throw Error('HTTP '+response.status);
    const markup=await response.text();
    const parsed=new DOMParser().parseFromString(markup,'text/html');
    const next=parsed.getElementById('st-student-results');
    if(!next)throw Error('Ontbrekende leerlingresultaten');
    if(current!==controller)return;
    results.innerHTML=next.innerHTML;
    const updated=parsed.getElementById('st-total-count');
    if(updated&&total)total.textContent=updated.textContent;
    const options=parsed.getElementById('st-bulk-action');
    if(options&&action){action.innerHTML=options.innerHTML;action.value='';confirmationBox.hidden=true;confirmation.required=false;confirmation.checked=false;}
    refreshSelection();
    if(filterStatus)filterStatus.textContent='Resultaten bijgewerkt';
    if(push)history.pushState({students:true},'',url);
  }catch(error){
    if(error.name!=='AbortError'){
      if(filterStatus)filterStatus.textContent='Automatisch zoeken lukt niet; gebruik Zoeken om de pagina te openen.';
      window.location.assign(url);
    }
  }finally{if(current===controller)results.classList.remove('st-results-loading');}
};
const schedule=()=>{clearTimeout(timeout);timeout=setTimeout(()=>fetchResults(buildUrl()),260);};
const domainBoxes=()=>[...filter.querySelectorAll('.st-domain-options input[type=checkbox]')];
const updateDomainSummary=()=>{
  const selected=domainBoxes().filter(box=>box.checked);
  const summary=document.getElementById('st-domain-summary');
  if(summary)summary.textContent=selected.length===0?'Alle domeinen':selected.length===1?selected[0].closest('label').innerText.trim():selected.length+' geselecteerd';
};
domainBoxes().forEach(box=>box.addEventListener('change',()=>{updateDomainSummary();schedule();}));
filter.querySelector('.st-domain-clear')?.addEventListener('click',()=>{domainBoxes().forEach(box=>box.checked=false);updateDomainSummary();schedule();});
const domainPicker=filter.querySelector('.st-domain-picker');
document.addEventListener('click',event=>{if(domainPicker&&!domainPicker.contains(event.target))domainPicker.open=false;});
domainPicker?.addEventListener('keydown',event=>{if(event.key==='Escape'){domainPicker.open=false;domainPicker.querySelector('summary').focus();}});
updateDomainSummary();
filter.addEventListener('submit',event=>{event.preventDefault();clearTimeout(timeout);fetchResults(buildUrl());});
filter.querySelector('input[name=q]')?.addEventListener('input',schedule);
filter.querySelector('.st-clear-filters')?.addEventListener('click',event=>{
  event.preventDefault();
  clearTimeout(timeout);
  for(const name of ['q','school_year','location_id']) filter.elements.namedItem(name).value='';
  domainBoxes().forEach(box=>box.checked=false);
  updateDomainSummary();
  filter.elements.namedItem('status').value='all';
  filter.elements.namedItem('per_page').value='50';
  filter.querySelector('input[name=sort]').value='last_name';
  filter.querySelector('input[name=direction]').value='asc';
  fetchResults(buildUrl());
});
filter.querySelectorAll('select:not([name=school_id])').forEach(element=>element.addEventListener('change',schedule));
results.addEventListener('click',event=>{
  const sort=event.target.closest('.st-sort');
  if(sort){event.preventDefault();
    const field=filter.querySelector('input[name=sort]'),direction=filter.querySelector('input[name=direction]');
    direction.value=field.value===sort.dataset.sort&&direction.value==='asc'?'desc':'asc';
    field.value=sort.dataset.sort;
    fetchResults(buildUrl());return;
  }
  const link=event.target.closest('.st-pages a[href]');
  if(link){event.preventDefault();fetchResults(link.href);}
});
results.addEventListener('change',event=>{
  if(event.target.id==='st-select-all'){checks().forEach(item=>item.checked=event.target.checked);}
  if(event.target.id==='st-select-all'||event.target.classList.contains('st-select'))refreshSelection();
});
window.addEventListener('popstate',()=>{
  const params=new URLSearchParams(location.search);
  for(const name of ['q','school_year','location_id','status','sort','direction','per_page']){
    const field=filter.elements.namedItem(name);
    if(field)field.value=params.get(name)??(name==='status'?'all':name==='sort'?'last_name':name==='direction'?'asc':name==='per_page'?'50':'');
  }
  const domainValues=[...params].filter(([key])=>/^domain_ids\[\d*\]$/.test(key)).map(([,value])=>value);
  if(!domainValues.length&&params.get('domain_id'))domainValues.push(params.get('domain_id'));
  domainBoxes().forEach(box=>box.checked=domainValues.includes(box.value));
  updateDomainSummary();
  fetchResults(location.href,false);
});
refreshSelection();
})();
</script>@endpush
