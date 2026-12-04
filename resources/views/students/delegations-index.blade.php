@extends($layout)
@section('title','Vervangingen en co-teaching')
@section('page-title','Vervangingen en co-teaching')
@section('content')
@php
    $labels=['active'=>'Actief','planned'=>'Gepland','expired'=>'Afgelopen','revoked'=>'Beëindigd','blocked'=>'Geblokkeerd'];
    $types=['replacement'=>'Vervanging','co_teaching'=>'Co-teaching'];
@endphp
<div class="page-header"><h1>Vervangingen en co-teaching</h1><p>Tijdelijke vervanging en gezamenlijke begeleiding, zonder de oorspronkelijke lesopdracht te wijzigen.</p></div>
<div class="ad-metrics">
    @foreach(['active'=>'Actieve koppelingen','planned'=>'Gepland','blocked'=>'Geblokkeerd','expired'=>'Afgelopen','revoked'=>'Beëindigd'] as $key=>$label)
        <a class="ad-metric" href="{{ route($prefix.'.delegations.index',$params+$scopeParams+['status'=>$key]) }}"><small>{{ $label }}</small><strong class="{{ $key==='blocked'&&$counts->get($key,0)?'ad-warn':'' }}">{{ $counts->get($key,0) }}</strong></a>
    @endforeach
</div>
<div class="card td-card">
    <div class="ad-head"><div><h2>{{ $school?->name??'Geen academie' }}</h2><p>{{ $year?:'Nog geen schooljaar' }} · {{ $rows->total() }} koppelingen</p></div>
        @if($school && $year)<a class="btn" href="{{ route($prefix.'.delegations.create',$params) }}">+ Nieuwe koppeling</a>@endif
    </div>
    <form class="td-filters" method="GET" action="{{ route($prefix.'.delegations.index') }}">
        @if($platform)<label>Academie<select name="school_id" id="td-school">@foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($school?->id===$choice->id)>{{ $choice->name }}</option>@endforeach</select></label>@endif
        @foreach($scopeParams as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <label>Schooljaar<select name="school_year">@forelse($years as $choice)<option value="{{ $choice }}" @selected($choice===$year)>{{ $choice }}</option>@empty<option value="">Nog geen schooljaar</option>@endforelse</select></label>
        <label>Zoeken<input type="search" name="q" value="{{ $search }}" placeholder="Naam, vak, groep of vestiging"></label>
        <label>Type<select name="kind"><option value="">Alle types</option>@foreach($types as $key=>$label)<option value="{{ $key }}" @selected($kind===$key)>{{ $label }}</option>@endforeach</select></label>
        <label>Status<select name="status"><option value="all">Alle statussen</option>@foreach($labels as $key=>$label)<option value="{{ $key }}" @selected($status===$key)>{{ $label }}</option>@endforeach</select></label>
        <div class="td-actions"><button class="btn" type="submit">Filteren</button><a class="btn btn-secondary" href="{{ route($prefix.'.delegations.index',$params) }}">Wissen</a></div>
    </form>
    @if(session('success'))<p class="ad-good">{{ session('success') }}</p>@endif
    @if($errors->any())<div class="ad-bad">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @if($scopeParams)<p>Beperkt tot het gekozen personeelslid of de gekozen les. <a class="td-link" href="{{ route($prefix.'.delegations.index',$params) }}">Alle koppelingen tonen</a></p>@endif
    <div class="ad-scroll"><table class="ad-table"><thead><tr><th>Type</th><th>Oorspronkelijke leerkracht</th><th>Extra leerkracht</th><th>Les / groep</th><th>Periode</th><th>Status</th><th>Acties</th></tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td><strong>{{ $types[$row->kind]??$row->kind }}</strong></td>
            <td>{{ $row->original?->full_name??'Niet meer gekoppeld' }}</td><td>{{ $row->delegate?->full_name??'Niet meer gekoppeld' }}</td>
            <td><a class="td-link" href="{{ route($prefix.'.'.($row->group_id?'lesson-groups.show':'assignments.edit'),($platform?['school_id'=>$school->id]:[])+($row->group_id?['group'=>$row->group_id]:['assignment'=>$row->assignment_id])) }}">{{ $row->scope_label }}</a><small>{{ $row->scope?->subject_name }} · {{ $row->scope?->location_name }}</small></td>
            <td>{{ \Illuminate\Support\Carbon::parse($row->starts_on)->format('d/m/Y') }}<small>t/m {{ \Illuminate\Support\Carbon::parse($row->ends_on)->format('d/m/Y') }}</small></td>
            <td class="{{ $row->state==='active'?'ad-good':($row->state==='blocked'?'ad-warn':'') }}">{{ $labels[$row->state] }}@if($row->state==='blocked')<small>Controleer bronles en rechten</small>@endif</td>
            <td>@if(!$row->revoked_at && $row->state!=='expired')<form method="POST" action="{{ route($prefix.'.delegations.revoke',($platform?['school_id'=>$school->id]:[])+['delegation'=>$row->id]) }}" onsubmit="return confirm('Deze leskoppeling onmiddellijk beëindigen?')">@csrf<input type="hidden" name="confirm" value="1"><button class="btn btn-secondary" type="submit">Beëindigen</button></form>@else<small>{{ $row->revoked_at?'Historiek':'Einddatum verstreken' }}</small>@endif</td>
        </tr>
    @empty<tr><td colspan="7" class="ad-empty">Geen vervangingen of co-teachingkoppelingen volgens deze filters.</td></tr>@endforelse
    </tbody></table></div>
    {{ $rows->links('vendor.pagination.artelynx') }}
    <p class="ad-muted">Een koppeling geeft uitsluitend toegang tot de gekozen actieve individuele lessen of de actuele leerlingen van de gekozen groep, binnen de periode. De oorspronkelijke leerkracht behoudt inzage. Geen account- of rolwijziging. Evaluatierechten worden pas bij de evaluatiemodule uitgewerkt.</p>
</div>
@endsection
@push('styles')
@include('partials.admin-dashboard-styles')
@include('students.delegations-styles')
@endpush
@push('scripts')
<script>
document.getElementById('td-school')?.addEventListener('change',e=>{const url=new URL(e.target.form.action,location.origin);url.searchParams.set('school_id',e.target.value);location.assign(url.href);});
</script>
@endpush
