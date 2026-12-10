@extends($layout)
@section('title','Lesgroepen herstellen')
@section('page-title','Gegevenscontrole')
@section('content')
<div class="page-header"><h1>Lesgroepen herstellen</h1><p>{{ $school->name }} · Groepsvoorstellen vanuit de opgeslagen DKO3-lessen</p></div>
<div class="card lr-card">
    <a class="btn btn-secondary" href="{{ route($prefix.'.data-quality.index',$params+['check'=>'ungrouped']) }}">Terug naar Gegevenscontrole</a>
    <form method="GET" class="lr-form" action="{{ route($prefix.'.data-quality.repair',$scope) }}">@foreach($scope as $field=>$value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach<label>Schooljaar<select name="school_year">@foreach($years as $choice)<option @selected($choice===$year)>{{ $choice }}</option>@endforeach</select></label><button class="btn btn-secondary">Tonen</button></form>
    @if(session('success'))<p class="lr-success">{{ session('success') }}</p>@endif
    @foreach($errors->all() as $error)<p class="lr-warning">{{ $error }}</p>@endforeach
    @if($plan)
    <div class="lr-grid"><div><small>KCJ zonder passende groep</small><strong>{{ $plan['missingCount'] }}</strong></div><div><small>Veilig te koppelen</small><strong>{{ $plan['safeCount'] }}</strong></div><div><small>Handmatig controleren</small><strong>{{ $plan['missingCount']-$plan['safeCount'] }}</strong></div></div>
    <p>Alleen bronlessen met een ondubbelzinnige groepsindeling worden automatisch gekoppeld. Er wordt niets verwijderd, beëindigd of heropend. De herstelactie verleent geen extra leerkrachtrechten.</p>
    @if($plan['safeCount'])
    <form method="POST" class="lr-form" action="{{ route($prefix.'.data-quality.repair.apply',$scope) }}">@csrf
        @foreach($params as $field=>$value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
        <input type="hidden" name="hash" value="{{ $plan['hash'] }}"><label class="lr-check"><input type="checkbox" name="confirm" value="1" required> Ik bevestig alle veilige voorstellen.</label><button class="btn">Alle veilige koppelingen uitvoeren</button>
    </form>
    @endif
    @else<p>Geen schooljaar beschikbaar.</p>@endif
</div>
@if($plan)
@foreach($plan['items'] as $item)
<div class="card lr-card">
    <div class="lr-head"><div><h2>{{ $item['subject'] }} · les {{ $item['lesson']->source_id }}</h2><p>{{ collect($item['rows'])->map(fn($r)=>trim($r->teacher_first.' '.$r->teacher_last))->unique()->implode(' + ') }} · {{ $item['rows'][0]->location_name }} · {{ $item['lesson']->schedule }} @if($item['co_sources']) · Co-teaching @endif @if($item['lesson']->room) · {{ $item['lesson']->room }}@endif</p></div><span class="{{ $item['action']==='review'?'lr-warning':'lr-success' }}">{{ ['review'=>'Controle vereist','create'=>'Nieuwe groep','add'=>'Bestaande groep aanvullen','adopt'=>'Lege bestaande groep koppelen'][$item['action']] }}</span></div>
    <p>{{ count($item['missing']) }} te koppelen van {{ count($item['rows']) }} toewijzingen. @if($item['group'])Groep: <a href="{{ route($prefix.'.lesson-groups.show',$scope+['group'=>$item['group']->id]) }}">{{ $item['group']->name }}</a>.@endif</p>
    @if($item['reason'])<p class="lr-warning">{{ $item['reason'] }}</p>@endif
    <details><summary>Leerlingen en leerjaren bekijken</summary><div class="lr-members">@foreach($item['rows'] as $row)<div>@if($platform || \App\Support\SchoolAccess::allows(auth()->user(),$school,'students.view'))<a href="{{ route($prefix.'.students.show',$params+['student'=>$row->student_id]) }}">{{ $row->last_name }}, {{ $row->first_name }}</a>@else{{ $row->last_name }}, {{ $row->first_name }}@endif · {{ $row->grade_code }} @if(collect($item['missing'])->contains('id',$row->id))<small>Te koppelen</small>@else<small>Reeds gekoppeld</small>@endif</div>@endforeach</div></details>
    @if($item['action']==='review')
        @if($item['candidates'])<p>Groepen in dezelfde combinatie: @foreach($item['candidates'] as $group)<a href="{{ route($prefix.'.lesson-groups.show',$scope+['group'=>$group->id]) }}">{{ $group->name }}</a>@if(!$loop->last) · @endif @endforeach</p>@endif
        <a class="btn btn-secondary" href="{{ route($prefix.'.lesson-groups.index',$params+['subject_id'=>$item['rows'][0]->subject_id,'teacher_id'=>$item['rows'][0]->teacher_user_id,'location_id'=>$item['rows'][0]->school_location_id]) }}">Groepsbeheer openen</a>
    @else
        <form method="POST" class="lr-form" action="{{ route($prefix.'.data-quality.repair.apply',$scope) }}">@csrf @foreach($params as $field=>$value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
            <input type="hidden" name="hash" value="{{ $plan['hash'] }}"><input type="hidden" name="key" value="{{ $item['key'] }}"><label class="lr-check"><input type="checkbox" name="confirm" value="1" required> Koppeling bevestigen</label><button class="btn">Deze groep herstellen</button>
        </form>
    @endif
</div>
@endforeach
@foreach($plan['unresolved'] as $item)
<div class="card lr-card"><h2>{{ $item['rows'][0]->subject_name }}</h2><p>{{ $item['rows'][0]->teacher_first }} {{ $item['rows'][0]->teacher_last }} · {{ $item['rows'][0]->location_name }}</p><p class="lr-warning">{{ $item['reason'] }}</p>
    <details><summary>{{ count($item['rows']) }} toewijzingen zonder passende bronles</summary><div class="lr-members">@foreach($item['rows'] as $row)<div>@if($platform || \App\Support\SchoolAccess::allows(auth()->user(),$school,'students.view'))<a href="{{ route($prefix.'.students.show',$params+['student'=>$row->student_id]) }}">{{ $row->last_name }}, {{ $row->first_name }}</a>@else{{ $row->last_name }}, {{ $row->first_name }}@endif · {{ $row->grade_code }} <a href="{{ route($prefix.'.assignments.edit',$scope+['assignment'=>$row->id]) }}">Controleren</a></div>@endforeach</div></details>
</div>
@endforeach
@if($plan['coTeaching'])
<div class="card lr-card"><h2>Co-teaching herkend</h2><p>Dezelfde leerling, hetzelfde vak en leerjaar, dezelfde vestiging, hetzelfde lokaal en hetzelfde eenduidige wekelijkse lesmoment bij meerdere leerkrachten. Bij identieke volledige leerlingengroepen kan één gezamenlijke KCJ-groep veilig worden aangemaakt of aangevuld; afzonderlijke bestaande groepen worden niet samengevoegd. Elke leerkracht ziet uitsluitend eigen actieve toewijzingen of expliciet verleende rechten.</p>
@foreach($plan['coTeaching'] as $item)<div class="lr-member">@if($platform || \App\Support\SchoolAccess::allows(auth()->user(),$school,'students.view'))<a href="{{ route($prefix.'.students.show',$params+['student'=>$item['student_id']]) }}">{{ $item['student'] }}</a>@else{{ $item['student'] }}@endif · {{ $item['subject'] }}<small>{{ implode(' + ',$item['teacher_ids']) }} · {{ $item['location'] }} · {{ $item['schedule'] }}</small></div>@endforeach
</div>
@endif
@endif
@endsection
@push('styles')
<style>
.lr-card{margin-bottom:14px}.lr-card h2{font-size:16px;margin:0 0 7px}.lr-card p,.lr-member small{font-size:12px;line-height:1.55;color:#607588}.lr-head,.lr-form{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.lr-form{justify-content:flex-start;margin:12px 0}.lr-form label{font-size:12px}.lr-form select{padding:8px;border:1px solid #d5e0e8;border-radius:8px;background:#fff}.lr-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:12px 0}.lr-grid div{background:#f5f8fa;border:1px solid #e3ecf0;border-radius:9px;padding:12px}.lr-grid small,.lr-member small{display:block}.lr-grid strong{font-size:23px;display:block;margin-top:4px}.lr-warning{color:#94641b!important}.lr-success{color:#18765a!important}.lr-card details{margin:8px 0}.lr-card summary{cursor:pointer;color:#187f83;font-weight:650;font-size:13px}.lr-members{display:grid;gap:4px;margin:8px 0;font-size:12px}.lr-members small{color:#607588}.lr-member{padding:7px 0;border-bottom:1px solid #e3ecf0;font-size:13px}.lr-check{display:flex;align-items:center;gap:6px}
</style>
@endpush
