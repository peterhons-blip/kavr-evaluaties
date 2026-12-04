@extends($layout)
@section('title','Nieuwe leskoppeling')
@section('page-title','Vervangingen en co-teaching')
@section('content')
<div class="page-header"><h1>Nieuwe leskoppeling</h1><p>Kies de oorspronkelijke leerkracht, de lessen en de periode.</p></div>
<div class="card td-card">
    <div class="ad-head"><h2>1. Oorspronkelijke lesopdracht</h2><a class="btn btn-secondary" href="{{ route($prefix.'.delegations.index',$params) }}">Terug naar overzicht</a></div>
    <form method="GET" action="{{ route($prefix.'.delegations.create') }}" class="td-filters">
        @if($platform)<input type="hidden" name="school_id" value="{{ $school->id }}">@endif
        <label>Schooljaar<select name="school_year" id="td-year" required>@foreach($years as $choice)<option value="{{ $choice }}" @selected($year===$choice)>{{ $choice }}</option>@endforeach</select></label>
        <label>Leerkracht<select name="original_user_id" id="td-owner" required><option value="">Kies oorspronkelijke leerkracht</option>@foreach($owners as $p)<option value="{{ $p->id }}" @selected((int)$originalId===(int)$p->id)>{{ $p->full_name }}</option>@endforeach</select></label>
        <button class="btn btn-secondary" type="submit">Lessen tonen</button>
    </form>
    @if(!$owners->count())<p>Geen actieve ICJ-toewijzingen of KCJ-lesgroepen beschikbaar in dit schooljaar.</p>@endif
    @if($errors->any())<div class="td-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
</div>
@if($originalId)
<div class="card td-card">
    <h2>2. Extra leerkracht en lessen</h2>
    <form method="POST" action="{{ route($prefix.'.delegations.store') }}">
        @csrf
        @if($platform)<input type="hidden" name="school_id" value="{{ $school->id }}">@endif
        <input type="hidden" name="school_year" value="{{ $year }}"><input type="hidden" name="original_user_id" value="{{ $originalId }}">
        <div class="td-grid">
            <label class="td-field">Type<select name="kind"><option value="replacement" @selected(old('kind')==='replacement')>Vervanging</option><option value="co_teaching" @selected(old('kind')==='co_teaching')>Co-teaching</option></select></label>
            <label class="td-field">Extra leerkracht<select name="delegate_user_id" required><option value="">Kies leerkracht</option>@foreach($recipients as $p)<option value="{{ $p->id }}" @selected((string)old('delegate_user_id')===(string)$p->id)>{{ $p->full_name }}</option>@endforeach</select></label>
            <label class="td-field">Lessen<select name="scope" id="td-scope"><option value="groups" @selected(old('scope',isset($f['assignment_id'])?'assignments':'groups')==='groups')>KCJ — volledige lesgroepen</option><option value="assignments" @selected(old('scope',isset($f['assignment_id'])?'assignments':'groups')==='assignments')>ICJ — individuele vaktoewijzingen</option></select></label>
        </div>
        <p class="td-note">Bij co-teaching krijgen meerdere leerkrachten toegang tot dezelfde lessen. Bij vervanging is maximaal één vervanger tegelijk toegestaan per les. De oorspronkelijke leerkracht behoudt inzage. KCJ zonder bevestigde lesgroep moet eerst worden ingedeeld.</p>
        <div class="td-scopes" data-scope="groups">
            <label class="td-field">Lesgroepen zoeken<input type="search" class="td-search" placeholder="Groep, vak of vestiging"></label>
            <div class="td-choices">@forelse($groups as $g)
                <label class="td-choice"><input type="checkbox" name="group_ids[]" value="{{ $g->id }}" @checked(in_array((string)$g->id,array_map('strval',(array)old('group_ids',isset($f['group_id'])?[$f['group_id']]:[])),true))><span><strong>{{ $g->name }}</strong><small>{{ $g->subject_name }} · {{ $g->location_name }}</small></span></label>
            @empty<p>Geen actieve groepen.</p>@endforelse</div>
        </div>
        <div class="td-scopes" data-scope="assignments">
            <label class="td-field">Individuele lessen zoeken<input type="search" class="td-search" placeholder="Leerling, vak of vestiging"></label>
            <div class="td-choices">@forelse($assignments as $a)
                <label class="td-choice"><input type="checkbox" name="assignment_ids[]" value="{{ $a->id }}" @checked(in_array((string)$a->id,array_map('strval',(array)old('assignment_ids',isset($f['assignment_id'])?[$f['assignment_id']]:[])),true))><span><strong>{{ $a->last_name }}, {{ $a->first_name }}</strong><small>{{ $a->subject_name }}{{ $a->discipline?' · '.$a->discipline:'' }} · {{ $a->grade_code }} · {{ $a->location_name }}</small></span></label>
            @empty<p>Geen actieve individuele vaktoewijzingen.</p>@endforelse</div>
        </div>
        <h2>3. Periode en bevestiging</h2>
        <div class="td-grid">
            <label class="td-field">Begindatum<input type="date" name="starts_on" value="{{ old('starts_on',max(\App\Support\TeachingDelegations::today(),substr($year,0,4).'-09-01')) }}" required></label>
            <label class="td-field">Einddatum (inclusief)<input type="date" name="ends_on" value="{{ old('ends_on',substr($year,5).'-08-31') }}" required></label>
        </div>
        <label class="td-confirm"><input type="checkbox" name="confirm" value="1" required> Ik bevestig de toegang voor deze leerkracht tot de geselecteerde lessen gedurende deze periode.</label>
        <div class="td-actions"><button class="btn" type="submit">Leskoppelingen opslaan</button><a class="btn btn-secondary" href="{{ route($prefix.'.delegations.index',$params) }}">Annuleren</a></div>
    </form>
</div>
@endif
@endsection
@push('styles')
@include('partials.admin-dashboard-styles')
@include('students.delegations-styles')
@endpush
@push('scripts')
<script>
(()=>{
const owner=document.getElementById('td-owner'),year=document.getElementById('td-year'),scope=document.getElementById('td-scope');
owner?.addEventListener('change',()=>{if(owner.value)owner.form.submit();});
year?.addEventListener('change',()=>{owner.value='';year.form.submit();});
function toggle(){document.querySelectorAll('.td-scopes').forEach(section=>{section.hidden=section.dataset.scope!==scope.value;section.querySelectorAll('input[type=checkbox]').forEach(x=>x.disabled=section.hidden);});}
if(scope){scope.addEventListener('change',toggle);toggle();}
document.querySelectorAll('.td-search').forEach(input=>input.addEventListener('input',()=>{const q=input.value.toLowerCase().trim();input.closest('.td-scopes').querySelectorAll('.td-choice').forEach(row=>row.hidden=!row.textContent.toLowerCase().includes(q));}));
})();
</script>
@endpush
