@extends('layouts.school')
@section('title','Personeelsleden')
@section('page-title','Personeelsleden')
@section('content')
<div class="page-header">
    <h1>Personeelsleden</h1>
    <p>Gebruikers en schoolrollen van {{ $school->name }}. Wijzigingen gelden uitsluitend voor deze academie.</p>
</div>
@if(session('success'))<div class="sm-alert sm-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="sm-alert sm-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

<div class="card sm-panel">
    <div class="sm-head">
        <div><h2>Personeelsledenoverzicht</h2><p>Zoek, filter, controleer wachtwoordinstellingen en beheer schoolgebonden rollen.</p></div>
        @if($canManage)<a class="btn btn-secondary" href="#school-add-member">+ Personeelslid koppelen</a>@endif
    </div>
    <form method="GET" action="{{ route('school.members.index') }}" class="sm-filter" id="sm-filter-form">
        <label class="sm-wide">Zoeken<input name="q" type="search" value="{{ $search }}" placeholder="Naam of e-mailadres"></label>
        <label>Schoolrol<select name="role"><option value="">Alle rollen</option>@foreach($roles as $role)<option value="{{ $role->slug }}" @selected($roleFilter===$role->slug)>{{ $role->name }}</option>@endforeach</select></label>
        <label>Schoolstatus<select name="status"><option value="current" @selected($status==='current')>Huidige personeelsleden</option><option value="all" @selected($status==='all')>Alle statussen</option><option value="active" @selected($status==='active')>Actief</option><option value="inactive" @selected($status==='inactive')>Inactief</option></select></label>
        <label>Wachtwoord<select name="password"><option value="all" @selected($passwordFilter==='all')>Alle wachtwoordstatussen</option><option value="not_set" @selected($passwordFilter==='not_set')>Nog in te stellen</option><option value="set" @selected($passwordFilter==='set')>Ingesteld</option><option value="unknown" @selected($passwordFilter==='unknown')>Onbekend</option></select></label>
        <label>Aantal per pagina<select name="per_page"><option value="20" @selected($perPage===20)>20</option><option value="50" @selected($perPage===50)>50</option><option value="100" @selected($perPage===100)>100</option></select></label>
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <button class="btn sm-filter-apply" type="submit">Zoeken</button>
        <a href="{{ route('school.members.index') }}" class="btn btn-secondary sm-clear-filters">Filters wissen</a>
    </form>
    @if($canManage)
    <form id="sm-bulk" class="sm-bulk" method="POST" action="{{ route('school.members.bulk') }}" onsubmit="return confirm('Bulkactie uitvoeren voor de geselecteerde personeelsleden van deze academie?');">
        @csrf
        <strong>Bulkacties</strong>
        <label>Actie<select name="action" id="sm-bulk-action" required>
            <option value="">Kies actie</option>
            <option value="activate">Schooltoegang activeren</option>
            <option value="deactivate">Schooltoegang deactiveren</option>
            <option value="set_role">Schoolrol wijzigen</option>
            <option value="send_setup_links">Wachtwoordinstellink mailen</option>
        </select></label>
        <label id="sm-bulk-role-label" hidden>Nieuwe schoolrol<select name="role" id="sm-bulk-role">
            <option value="">Kies rol</option>@foreach($roles as $role)<option value="{{ $role->slug }}">{{ $role->name }}</option>@endforeach
        </select></label>
        <button class="btn" type="submit">Toepassen op selectie</button>
        <small>Alleen aangevinkte personeelsleden op deze pagina; maximaal 100. Geen globale accountwijzigingen.</small>
    </form>
    @endif
    <div id="sm-results">
    <div class="sm-scroll">
      <table class="sm-table">
        <thead><tr>
            @if($canManage)<th><input type="checkbox" id="sm-select-all" aria-label="Alle bewerkbare personeelsleden op deze pagina selecteren"></th>@endif
            <th><button type="button" class="sm-sort" data-sort="name" aria-label="Sorteer op Personeelslid">Personeelslid <span class="sm-arrow" aria-hidden="true">{{ $sort==='name' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th>
            <th><button type="button" class="sm-sort" data-sort="role" aria-label="Sorteer op Schoolrol">Schoolrol <span class="sm-arrow" aria-hidden="true">{{ $sort==='role' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th>
            <th><button type="button" class="sm-sort" data-sort="status" aria-label="Sorteer op Schoolstatus">Schoolstatus <span class="sm-arrow" aria-hidden="true">{{ $sort==='status' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th>
            <th><button type="button" class="sm-sort" data-sort="account" aria-label="Sorteer op Accountstatus">Accountstatus <span class="sm-arrow" aria-hidden="true">{{ $sort==='account' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th>
            <th><button type="button" class="sm-sort" data-sort="password" aria-label="Sorteer op Wachtwoord">Wachtwoord <span class="sm-arrow" aria-hidden="true">{{ $sort==='password' ? ($direction==='asc' ? '▲' : '▼') : '↕' }}</span></button></th>
            @if($canManage)<th>Acties</th>@endif
        </tr></thead>
        <tbody>
        @forelse($members as $member)
          @php
             $passwordState = $member->must_change_password ? 'not_set' : ($member->password_set_at ? 'set' : 'unknown');
             $isLinkedActive = (bool) $member->pivot->is_active;
             $isFormerDko3 = $member->pivot->dko3_hidden_at !== null;
             $isAllowedToSend = (bool) $member->is_active && $isLinkedActive && ! $isFormerDko3;
          @endphp
          <tr>
            @if($canManage)<td><input type="checkbox" class="sm-check" name="user_ids[]" value="{{ $member->id }}" form="sm-bulk" @disabled($isFormerDko3) aria-label="Selecteer {{ $member->full_name ?: $member->name }}"></td>@endif
            <td>
                <div class="sm-person">
                    <span class="sm-avatar">{{ mb_strtoupper(mb_substr($member->first_name ?: $member->name ?: 'G',0,1)) }}</span>
                    <div><strong>{{ $member->full_name ?: $member->name }}</strong><small>{{ $member->email }}</small>@if($isFormerDko3)<small class="sm-exited">{{ $member->pivot->staff_manually_archived_at?'Manueel verwijderd (gearchiveerd)':'Niet meer in DKO3 (gearchiveerd)' }}</small>@endif
                        @if(\App\Support\SchoolAccess::allows(auth()->user(),$school,'students.manage') && (\App\Support\SchoolAccess::allows(auth()->user(),$school,'groups.manage') || \App\Support\SchoolAccess::allows(auth()->user(),$school,'school.settings')))
                            <a class="sm-link" style="display:inline-block;margin-top:4px;text-decoration:none" href="{{ route('school.staff-teaching.show',['user'=>$member->id]) }}">Lesopdracht</a>
                        @endif
                    </div>
                </div>
            </td>
            @if($canManage && ! $isFormerDko3)
              <td>
                <select name="role" form="sm-edit-{{ $member->id }}" aria-label="Schoolrol van {{ $member->full_name ?: $member->name }}">
                    @foreach($roles as $role)<option value="{{ $role->slug }}" @selected($member->pivot->role===$role->slug)>{{ $role->name }}</option>@endforeach
                </select>
              </td>
              <td>
                <select name="is_active" form="sm-edit-{{ $member->id }}" aria-label="Schoolstatus van {{ $member->full_name ?: $member->name }}">
                    <option value="1" @selected($isLinkedActive)>Actief</option>
                    <option value="0" @selected(! $isLinkedActive)>Inactief</option>
                </select>
              </td>
            @else
              <td>{{ $roles->firstWhere('slug',$member->pivot->role)?->name ?? $member->pivot->role }}</td>
              <td><span class="sm-pill {{ $isLinkedActive ? 'sm-on' : 'sm-off' }}">{{ $isLinkedActive ? 'Actief' : 'Inactief' }}</span></td>
            @endif
            <td><span class="sm-pill {{ $member->is_active?'sm-on':'sm-off' }}">{{ $member->is_active?'Actief':'Globaal inactief' }}</span></td>
            <td>
                @if($passwordState==='not_set')
                    <span class="sm-pill sm-pending">Nog in te stellen</span>
                @elseif($passwordState==='set')
                    <span class="sm-pill sm-on">Ingesteld</span>
                    <small class="sm-date">{{ $member->password_set_at->format('d/m/Y') }}</small>
                @else
                    <span class="sm-pill sm-unknown">Onbekend</span>
                @endif
            </td>
            @if($canManage)
              <td>
                  <div class="sm-actions">
                    <form method="POST" action="{{ route('school.members.update',$member) }}" id="sm-edit-{{ $member->id }}">@csrf @method('PUT')</form>
                    @unless($isFormerDko3)
                    <a class="btn btn-secondary" href="{{ route('school.members.edit',$member) }}">Bewerken</a>
                    <button class="btn btn-secondary" type="submit" form="sm-edit-{{ $member->id }}">Opslaan</button>
                    @else
                    <span class="sm-pill sm-off" title="Wordt bij een volgende DKO3-import opnieuw geactiveerd als de medewerker terug in het bestand staat.">Gearchiveerd</span>
                    @endunless
                    @if(!$member->is(auth()->user()) && !$member->is_platform_admin)
                        @include('partials.staff-archive-action',['person'=>$member,'academy'=>$school,'archived'=>$isFormerDko3,'platformArchive'=>false])
                    @endif
                    <form method="POST" action="{{ route('school.members.setup-link',$member) }}" onsubmit="return confirm('Een beveiligde wachtwoordlink naar het e-mailadres van dit personeelslid sturen?');">
                        @csrf
                        <button class="sm-link" type="submit" @disabled(! $isAllowedToSend) title="{{ $isAllowedToSend ? 'Verstuur een beveiligde wachtwoordinstel- of resetlink' : 'Account of schoolkoppeling is inactief' }}">
                            {{ $passwordState==='not_set' ? 'Instellink mailen' : 'Resetlink mailen' }}
                        </button>
                    </form>
                  </div>
              </td>
            @endif
          </tr>
        @empty<tr><td colspan="{{ $canManage ? 7 : 5 }}" class="sm-empty">Geen personeelsleden gevonden.</td></tr>@endforelse
        </tbody>
      </table>
    </div>
    <div class="sm-pages">{{ $members->links('vendor.pagination.artelynx') }}</div>
    </div>
</div>

@if($canManage)
<div class="card sm-panel" id="school-add-member">
    <div class="sm-head"><div><h2>Personeelslid toevoegen of koppelen</h2><p>Een bestaand account blijft hetzelfde; alleen de koppeling met {{ $school->name }} wordt toegevoegd.</p></div></div>
    <form method="POST" action="{{ route('school.members.store') }}" class="sm-add">@csrf
        <label>Voornaam <small>(bij nieuw account)</small><input name="first_name" value="{{ old('first_name') }}" maxlength="100" placeholder="Voornaam"></label>
        <label>Familienaam <small>(bij nieuw account)</small><input name="last_name" value="{{ old('last_name') }}" maxlength="100" placeholder="Familienaam"></label>
        <label>E-mailadres<input name="email" type="email" value="{{ old('email') }}" required maxlength="255" placeholder="naam@academie.be"></label>
        <label>Schoolrol<select name="role" required><option value="">Kies een rol</option>@foreach($roles as $role)<option value="{{ $role->slug }}" @selected(old('role')===$role->slug)>{{ $role->name }}</option>@endforeach</select></label>
        <button type="submit" class="btn">Account koppelen</button>
    </form>
    <p class="sm-help">Voor een nieuw account zijn voor- en familienaam verplicht. Er wordt een wachtwoordinstellink verzonden. De globale accountstatus en rechten van andere academies worden hier niet gewijzigd. Wachtwoordlinks worden rechtstreeks naar het personeelslid gemaild: de beheerder kan deze niet bekijken of kopiëren.</p>
</div>
@endif
@endsection
@push('styles')
<style>
.sm-bulk{display:flex;align-items:end;gap:12px;flex-wrap:wrap;background:#f0f7f8;padding:14px;border:1px solid #d5e6e9;border-radius:10px;margin-bottom:16px}.sm-bulk label{display:flex;flex-direction:column;gap:5px;font-size:11px;font-weight:700;color:#50677c}.sm-bulk select{height:40px;padding:0 10px;border:1px solid #cddfe6;border-radius:8px}.sm-bulk small{font-size:11px;color:#62788a}.sm-check,#sm-select-all{width:16px;height:16px}.sm-panel{margin-bottom:22px}.sm-head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:15px;margin-bottom:20px}
.sm-head h2{font-size:18px;margin:0 0 5px}.sm-head p,.sm-help{color:#718096;font-size:12px;line-height:1.7;margin:0}
.sm-filter{display:flex;align-items:end;gap:12px;flex-wrap:wrap;background:#f6fafb;border-radius:10px;padding:16px;margin-bottom:20px;border:1px solid #e6edf0}.sm-filter .sm-clear-filters,.sm-filter .sm-filter-apply{height:40px;white-space:nowrap}.sm-results-loading{opacity:.55;pointer-events:none}.sm-sort{border:0;background:transparent;color:inherit;font:inherit;font-weight:800;text-transform:uppercase;white-space:nowrap;padding:5px 2px;cursor:pointer}.sm-sort:hover,.sm-sort:focus-visible{color:#168b93}.sm-arrow{font-size:11px;color:#0b8d93;margin-left:4px}@media(max-width:730px){.sm-filter label{flex:1 1 100%;min-width:0}.sm-filter .sm-clear-filters,.sm-filter .sm-filter-apply{width:100%}}
.sm-filter label,.sm-add label{display:flex;flex-direction:column;gap:6px;font-size:11px;font-weight:700;color:#50677c;flex:1;min-width:145px}
.sm-filter .sm-wide{flex:2;min-width:210px}.sm-filter input,.sm-filter select,.sm-add input,.sm-add select,.sm-inline select{height:40px;border:1px solid #d1dfe6;border-radius:8px;padding:0 10px;background:#fff;color:#142b45;font:inherit;font-size:12px}
.sm-scroll{overflow-x:auto}.sm-table{border-collapse:collapse;width:100%}.sm-table td,.sm-table th{text-align:left;padding:14px 10px;border-bottom:1px solid #e7edf2;font-size:12px;vertical-align:middle}
.sm-table th{font-size:10px;color:#718096;text-transform:uppercase;white-space:nowrap}.sm-person{display:flex;align-items:center;gap:10px}.sm-person strong{display:block}.sm-person small{display:block;color:#718096;font-size:11px;margin-top:4px}.sm-avatar{display:grid;place-items:center;width:36px;height:36px;flex:0 0 36px;background:#e4f4f1;color:#2b7773;border-radius:50%;font-weight:800}
.sm-table select{height:40px;min-width:120px;max-width:190px;border:1px solid #d1dfe6;border-radius:8px;padding:0 9px;background:#fff;color:#142b45;font:inherit;font-size:12px}
.sm-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.sm-actions form{margin:0}
.sm-link{background:#fff;border:1px solid #bfdad6;color:#237a73;padding:10px 12px;border-radius:8px;font:inherit;font-size:11px;font-weight:700;cursor:pointer;white-space:nowrap}.sm-link:hover{background:#eaf7f4}.sm-link:disabled{cursor:not-allowed;opacity:.45}
.sm-exited{color:#9a5d2e!important;font-weight:700}.sm-date{display:block;margin-top:6px;font-size:10px;color:#718096;white-space:nowrap}.sm-pending{background:#fff4e8;color:#966224}.sm-unknown{background:#eff1f5;color:#667488}.sm-pill{display:inline-block;border-radius:16px;padding:5px 9px;font-size:10px;font-weight:700;white-space:nowrap}.sm-on{color:#267450;background:#e8f7ef}.sm-off{color:#a64949;background:#fff0f0}.sm-empty{text-align:center;color:#718096;padding:28px!important}.sm-pages{margin-top:16px}
.sm-add{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;align-items:end}.sm-add label{min-width:0}.sm-add button{justify-self:start}.sm-add small{font-weight:400}.sm-help{margin-top:16px}.sm-alert{border-radius:9px;padding:15px;margin-bottom:16px}.sm-success{background:#eaf7ef;color:#267450}.sm-error{background:#fff0f0;color:#a64949}.sm-error p{margin:4px 0}
@media(max-width:850px){.sm-summary{grid-template-columns:1fr}.sm-add{grid-template-columns:1fr}}
</style>
@endpush
@push('scripts')
<script>
(()=>{
const filter=document.getElementById('sm-filter-form'),results=document.getElementById('sm-results');
const action=document.getElementById('sm-bulk-action'),box=document.getElementById('sm-bulk-role-label'),role=document.getElementById('sm-bulk-role');
const all=()=>document.getElementById('sm-select-all');
const checks=()=>[...document.querySelectorAll('#sm-results .sm-check:not(:disabled)')];
if(action&&box&&role){
  const showRole=()=>{box.hidden=action.value!=='set_role';role.required=action.value==='set_role';};
  action.addEventListener('change',showRole);showRole();
}
if(!filter||!results)return;
let timer=null,controller=null;
const buildUrl=()=>{
  const params=new URLSearchParams(new FormData(filter));
  params.delete('page');
  return filter.action+'?'+params.toString();
};
const load=async(url,push=true)=>{
  controller?.abort();
  const current=new AbortController();controller=current;
  results.classList.add('sm-results-loading');
  try{
    const response=await fetch(url,{
      headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'},
      credentials:'same-origin',signal:current.signal
    });
    if(!response.ok)throw Error('HTTP '+response.status);
    const markup=await response.text();
    const parsed=new DOMParser().parseFromString(markup,'text/html');
    const next=parsed.getElementById('sm-results');
    if(!next)throw Error('Personeelsgegevens ontbreken');
    if(current!==controller)return;
    results.innerHTML=next.innerHTML;
    if(all())all().checked=false;
    // Selecties gelden uitsluitend voor de zichtbare pagina; wis ze bij filteren.
    if(action)action.value='';
    if(box&&role){box.hidden=true;role.required=false;role.value='';}
    if(push)history.pushState({members:true},'',url);
  }catch(error){
    if(error.name!=='AbortError')window.location.assign(url);
  }finally{
    if(controller===current)results.classList.remove('sm-results-loading');
  }
};
const schedule=()=>{clearTimeout(timer);timer=setTimeout(()=>load(buildUrl()),280);};
filter.addEventListener('submit',event=>{
  event.preventDefault();clearTimeout(timer);load(buildUrl());
});
filter.querySelector('input[name=q]')?.addEventListener('input',schedule);
filter.querySelectorAll('select').forEach(select=>select.addEventListener('change',schedule));
filter.querySelector('.sm-clear-filters')?.addEventListener('click',event=>{
  event.preventDefault();clearTimeout(timer);filter.reset();
  filter.querySelector('input[name=sort]').value='name';
  filter.querySelector('input[name=direction]').value='asc';
  load(buildUrl());
});
results.addEventListener('click',event=>{
  const button=event.target.closest('.sm-sort');
  if(button){
    event.preventDefault();
    const sort=filter.querySelector('input[name=sort]'),direction=filter.querySelector('input[name=direction]');
    direction.value=sort.value===button.dataset.sort&&direction.value==='asc'?'desc':'asc';
    sort.value=button.dataset.sort;
    load(buildUrl());return;
  }
  const link=event.target.closest('.sm-pages a[href]');
  if(link){event.preventDefault();load(link.href);}
});
results.addEventListener('change',event=>{
  if(event.target.id==='sm-select-all'){
    checks().forEach(item=>item.checked=event.target.checked);
  } else if(event.target.classList.contains('sm-check')&&all()){
    const current=checks(),n=current.filter(item=>item.checked).length;
    all().checked=n>0&&n===current.length;
    all().indeterminate=n>0&&n<current.length;
  }
});
window.addEventListener('popstate',()=>{
  const params=new URLSearchParams(location.search);
  const defaults={q:'',role:'',status:'current',password:'all',per_page:'20',sort:'name',direction:'asc'};
  for(const [name,value] of Object.entries(defaults)){
    const field=filter.elements.namedItem(name);
    if(field)field.value=params.get(name)??value;
  }
  load(location.href,false);
});
})();
</script>
@endpush
