@extends($layout)
@section('title','Gegevenscontrole')
@section('page-title','Gegevenscontrole')
@section('content')
<div class="page-header"><h1>Gegevenscontrole</h1><p>Controleer de onderwijsgegevens voordat de evaluaties starten.</p></div>
<div class="card dq-card">
    <div class="dq-head"><div><h2>{{ $school?->name ?? 'Geen academie beschikbaar' }}</h2><p>Actuele controle · {{ $year?:'Nog geen schooljaar' }}</p></div>
        <a class="btn btn-secondary" href="{{ route($routeName,$params) }}">↻ Opnieuw controleren</a>
    </div>
    <form class="dq-filters" method="GET" action="{{ route($routeName) }}">
        @if($platform)<label>Academie<select name="school_id" id="dq-school">@foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($school?->id===$choice->id)>{{ $choice->name }}{{ $choice->is_active?'':' (inactief)' }}</option>@endforeach</select></label>@endif
        <label>Schooljaar<select name="school_year">@forelse($years as $choice)<option value="{{ $choice }}" @selected($choice===$year)>{{ $choice }}</option>@empty<option value="">Nog geen schooljaar</option>@endforelse</select></label>
        <button type="submit" class="btn btn-secondary">Tonen</button>
    </form>
    @if(!$school || !$year)
        <p class="dq-note">Er zijn nog geen schooljaargegevens beschikbaar. Importeer eerst leerlingen en vaktoewijzingen om de controles te kunnen uitvoeren.</p>
    @else
        @if(!$school->is_active)<p class="dq-note">Deze academie is inactief. Het overzicht is uitsluitend bedoeld voor raadpleging.</p>@endif
        <div class="dq-stats">
            <div><small>Actieve ingeschreven leerlingen</small><strong>{{ $report['students'] }}</strong></div>
            <div><small>Actieve vaktoewijzingen</small><strong>{{ $report['assignments'] }}</strong></div>
            <div><small>Niet-gearchiveerde lesgroepen</small><strong>{{ $report['groups'] }}</strong></div>
        </div>
        <p class="dq-note">Alle controles zijn alleen-lezen. Aantallen kunnen overlappen en betreffen verschillende eenheden. Een waarschuwing is niet noodzakelijk een fout. Leerlingen zonder inschrijving in het gekozen schooljaar worden niet meegeteld.</p>
    @endif
</div>
@if($school && $year)
<div class="card dq-card">
    <div class="dq-head"><div><h2>Controleoverzicht</h2><p>Klik op een regel om de betrokken gegevens te bekijken.</p></div></div>
    @foreach(['error'=>'Inconsistenties','warning'=>'Aan te vullen of na te kijken','info'=>'Ter beoordeling'] as $severity=>$heading)
        <h3 class="dq-section">{{ $heading }}</h3>
        <div class="dq-list">
            @foreach($checks as $key=>[$label,$level,$unit,$description])
                @continue($severity!==$level)
                @php $n=count($report['results'][$key]); @endphp
                <a class="dq-check {{ $check===$key?'dq-selected':'' }}" href="{{ route($routeName,$params+['check'=>$key]) }}#dq-details" @if($check===$key) aria-current="true" @endif>
                    <span class="dq-icon {{ $n?'dq-'.$level:'dq-ok' }}" aria-hidden="true">{{ !$n?'✓':($level==='info'?'i':'!') }}</span>
                    <div class="dq-copy"><strong>{{ $label }}</strong><small>{{ $description }}</small></div>
                    <span class="dq-number {{ $n?'dq-'.$level:'dq-ok' }}">{{ $n }}<small>{{ $unit }}</small></span><span class="dq-chevron" aria-hidden="true">›</span>
                </a>
            @endforeach
        </div>
    @endforeach
</div>
@if($check)
<div class="card dq-card" id="dq-details">
    <div class="dq-head">
        <div><h2>{{ $checks[$check][0] }}</h2><p>{{ $details->total() }} {{ $checks[$check][2] }} volgens de zoekfilter.</p></div>
        <a class="btn btn-secondary" href="{{ route($routeName,$params) }}">Details sluiten</a>
    </div>
    @if($check==='ungrouped' && $school->is_active)<p><a class="btn" href="{{ route($prefix.'.data-quality.repair',$params) }}">Groepsgerichte herstelwizard openen</a></p>@endif
    <form class="dq-filters" method="GET" action="{{ route($routeName) }}#dq-details">
        @foreach($params as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <input type="hidden" name="check" value="{{ $check }}">
        <label>Zoeken<input name="q" type="search" value="{{ $search }}" placeholder="Naam, vak of vestiging"></label><button class="btn btn-secondary" type="submit">Zoeken</button>
        @if($search!=='')<a class="btn btn-secondary" href="{{ route($routeName,$params+['check'=>$check]) }}#dq-details">Wissen</a>@endif
    </form>
    <div class="dq-details">
        @forelse($details as $item)
            <div class="dq-detail">
                <div><strong>@if($item['studentId'] && ($platform || \App\Support\SchoolAccess::allows(auth()->user(),$school,'students.view')))<a class="dq-student" href="{{ route($prefix.'.students.show',$params+['student'=>$item['studentId']]) }}">{{ $item['label'] }}</a>@else{{ $item['label'] }}@endif</strong><small>{{ $item['detail'] }}</small></div>
                @if(($school->is_active || $item['route']!=='assignments.edit') && ($item['route']!=='students.show' || $platform || \App\Support\SchoolAccess::allows(auth()->user(),$school,'students.view')))
                    <a class="btn btn-secondary" href="{{ route($prefix.'.'.$item['route'],($platform?['school_id'=>$school->id]:[])+$item['params']) }}">Openen</a>
                @endif
            </div>
        @empty<p class="dq-empty">{{ $search!==''?'Geen resultaten voor deze zoekterm.':'Geen aandachtspunten gevonden bij deze controle.' }}</p>@endforelse
    </div>
    {{ $details->fragment('dq-details')->links('vendor.pagination.artelynx') }}
</div>
@endif
@endif
@endsection
@push('styles')
<style>
.dq-card{margin-bottom:16px;min-width:0}.dq-head,.dq-filters{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.dq-head h2{font-size:17px;margin:0 0 5px}.dq-head p,.dq-card p{color:#607588;font-size:12px;line-height:1.55}.dq-filters{justify-content:flex-start;align-items:end;margin:12px 0}.dq-filters label{display:flex;flex-direction:column;gap:5px;font-weight:650;font-size:12px}.dq-filters input,.dq-filters select{border:1px solid #cddbe4;border-radius:8px;padding:9px;color:#17364a;background:#fff;font:inherit;max-width:100%}.dq-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:10px;margin:14px 0}.dq-stats div{padding:13px;border:1px solid #e3ecf0;border-radius:9px;background:#f6fafb}.dq-stats small{font-size:11px;color:#607588}.dq-stats strong{display:block;color:#17364a;font-size:25px;margin-top:5px}.dq-note{background:#f6fafb;border:1px solid #e3ecf0;border-radius:8px;padding:10px}.dq-section{font-size:12px;text-transform:uppercase;letter-spacing:.5px;color:#607588;margin:20px 0 8px}.dq-list{border:1px solid #e5edf2;border-radius:9px;overflow:hidden}.dq-check{display:flex;align-items:center;gap:12px;padding:12px;text-decoration:none;color:#142b45;border-bottom:1px solid #e5edf2}.dq-check:last-child{border-bottom:0}.dq-check:hover,.dq-selected{background:#f0f7f7}.dq-icon{width:26px;height:26px;flex-shrink:0;display:grid;place-items:center;border-radius:50%;font-weight:800;background:#eef5f5}.dq-copy{flex:1;min-width:0;overflow-wrap:anywhere}.dq-copy strong,.dq-detail strong{font-size:13px}.dq-copy small,.dq-detail small{display:block;color:#607588;font-size:11px;line-height:1.5;margin-top:4px}.dq-number{font-size:20px;text-align:right;font-weight:750;min-width:66px}.dq-number small{display:block;font-size:10px;font-weight:400;color:#607588}.dq-ok{color:#17765a}.dq-error{color:#a33c46}.dq-warning{color:#a56c17}.dq-info{color:#286e86}.dq-chevron{font-size:22px;color:#8296a7}.dq-details{margin:12px 0}.dq-detail{display:flex;align-items:center;justify-content:space-between;gap:12px;border-bottom:1px solid #e5edf2;padding:12px 0} .dq-student{color:#176b70;text-decoration:none}.dq-student:hover{text-decoration:underline}.dq-detail>div{min-width:0;overflow-wrap:anywhere}.dq-empty{text-align:center;padding:20px}@media(max-width:500px){.dq-check{gap:7px;padding:9px}.dq-detail{flex-wrap:wrap}.dq-copy small{font-size:10px}.dq-number{min-width:45px}}
</style>
@endpush
@push('scripts')
<script>
document.getElementById('dq-school')?.addEventListener('change',e=>{
    const url=new URL(e.target.form.action,location.origin);
    url.searchParams.set('school_id',e.target.value);
    location.assign(url.href);
});
</script>
@endpush
