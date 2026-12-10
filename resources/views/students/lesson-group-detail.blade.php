@extends($layout)
@section('title','Lesgroep')
@section('page-title','Lesgroepen')
@section('content')
<div class="page-header"><h1>{{ $g->name }}</h1><p>{{ $g->school_year }} · {{ $subject->name }} · {{ $shared?$coTeachers->map(fn($t)=>trim($t->first_name.' '.$t->last_name))->implode(' + '):($teacher?->full_name??'Leerkracht niet beschikbaar') }} · {{ $location->name }}</p></div>
@if(session('success'))<div class="card lg-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="card lg-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if($sourceLesson)
<div class="card lg-card">
    <h2>DKO3-bronles</h2>
    <p>Les-ID {{ $sourceLesson->source_id }}@if($sourceLesson->name) · {{ $sourceLesson->name }}@endif</p>
    <p><strong>Lesmomenten:</strong> {{ $sourceLesson->schedule }} @if($sourceLesson->room) · <strong>Lokaal:</strong> {{ $sourceLesson->room }} @endif</p>
    @if($sourceLesson->teachers_regular)<p><strong>Leerkrachten zonder interims:</strong> {{ $sourceLesson->teachers_regular }}</p>@endif
    @if($sourceLesson->teachers_current)<p><strong>Leerkrachten met interims:</strong> {{ $sourceLesson->teachers_current }}</p>@endif
    <p>Het originele rooster wordt bij een nieuwe import bijgewerkt. De lokale groepsgegevens hieronder blijven afzonderlijk bewerkbaar.</p>
</div>
@endif
<div class="card lg-card">
    <div class="lg-head"><h2>Groepsgegevens</h2><a class="btn btn-secondary" href="{{ route($prefix.'index',$params+['school_year'=>$g->school_year]) }}">Terug naar overzicht</a></div>
    @if($g->archived_at || !$school->is_active)
        <p>{{ $g->archived_at?'Deze groep is gearchiveerd.':'Deze academie is inactief.' }} Wijzigen is niet mogelijk.</p>
    @else
        <form method="POST" action="{{ route($prefix.'update',$params+['group'=>$g->id]) }}">
            @csrf
            @method('PUT')
            <div class="lg-fields">
                <label>Groepsnaam<input required name="name" maxlength="150" value="{{ old('name',$g->name) }}"></label>
                <label>Lesdag<select name="weekday"><option value="">Niet ingevuld</option>@foreach([1=>'Maandag',2=>'Dinsdag',3=>'Woensdag',4=>'Donderdag',5=>'Vrijdag',6=>'Zaterdag',7=>'Zondag'] as $value=>$label)<option value="{{ $value }}" @selected((string)old('weekday',$g->weekday)===(string)$value)>{{ $label }}</option>@endforeach</select></label>
                <label>Van<input type="time" name="starts_at" value="{{ old('starts_at',$g->starts_at?substr($g->starts_at,0,5):'') }}"></label>
                <label>Tot<input type="time" name="ends_at" value="{{ old('ends_at',$g->ends_at?substr($g->ends_at,0,5):'') }}"></label>
                <button class="btn" type="submit">Opslaan</button>
            </div>
        </form>
        <p>Vak, leerkracht, schooljaar en vestiging bepalen welke vaktoewijzingen passen. Voor een andere combinatie maak je een nieuwe groep aan; oude gegevens blijven behouden.</p>
    @endif
</div>
@if(\App\Support\TeachingDelegations::canManage(auth()->user(),$school,$platform))
<div class="card lg-card">
    <div class="lg-head"><h2>Vervangingen en co-teaching</h2><div class="lg-head">
        @if(!$g->archived_at && \App\Support\TeachingDelegations::groups($school)->where('lg.id',$g->id)->exists())
            <a class="btn" href="{{ route(($platform?'platform':'school').'.delegations.create',$params+['school_year'=>$g->school_year,'group_id'=>$g->id]) }}">Extra leerkracht koppelen</a>
        @endif
        <a class="btn btn-secondary" href="{{ route(($platform?'platform':'school').'.delegations.index',$params+['school_year'=>$g->school_year,'group_id'=>$g->id]) }}">Koppelingen bekijken</a>
    </div></div>
    <p>Extra leerkrachten krijgen binnen hun periode toegang tot de actuele, passende leerlingen van deze lesgroep. De oorspronkelijke leerkracht blijft behouden.</p>
</div>
@endif
<div class="card lg-card">
    <div class="lg-head"><h2>Leerlingen in deze groep</h2>@if(!$g->archived_at && $school->is_active)<a class="btn" href="{{ route($prefix.'students.add',$params+['group'=>$g->id]) }}">+ Leerling toevoegen</a>@endif</div>
    @if($shared)<p>Co-teaching · per leerling worden de actieve leerkrachttoewijzingen afzonderlijk bewaard. Een leerkracht ziet uitsluitend de eigen leerlingen.</p>@endif
    @php
        $eligibleIds=$eligible->pluck('id')->map(fn($id)=>(int)$id)->all();
        $invalid=$members->whereNull('ended_at')->filter(fn($m)=>!in_array((int)$m->student_subject_assignment_id,$eligibleIds,true));
    @endphp
    @if($g->archived_at || !$school->is_active)
        <p>Historische samenstelling; geen actieve groepsrechten.</p>
    @else
        <p>Vink huidige groepsleden uit om ze te verwijderen. Gebruik Leerling toevoegen om alle actieve leerlingen van de academie te doorzoeken. De vaktoewijzing blijft behouden.</p>
        @if($invalid->isNotEmpty())<p class="lg-error">{{ $invalid->count() }} eerdere groepsleden hebben geen passende actieve vaktoewijzing meer. Ze staan onder historiek en worden bij opslaan uit de actuele samenstelling gehaald.</p>@endif
        <form method="POST" action="{{ route($prefix.'roster',$params+['group'=>$g->id]) }}" id="lg-roster">
            @csrf
            <input type="hidden" name="roster_hash" value="{{ $rosterHash }}">
            <div class="lg-head"><label><input id="lg-select-all" type="checkbox"> Alle huidige regels selecteren</label><span id="lg-selection"></span><input id="lg-search" type="search" placeholder="Zoek in huidige groepsleden"></div>
            <div class="lg-scroll"><table class="lg-table"><thead><tr><th></th><th>Leerling</th><th>Stamnummer</th><th>Graad</th><th>Status</th></tr></thead><tbody>
            @forelse($eligible->filter(fn($v)=>in_array((int)$v->id,$selected,true))->groupBy(fn($v)=>$shared?$v->student_id.'|'.$v->grade_code:$v->id) as $set)
                @php $v=$set->first(); @endphp
                <tr class="lg-candidate"><td>@foreach($set as $assignment)<label style="display:block"><input type="checkbox" class="lg-check" name="assignment_ids[]" value="{{ $assignment->id }}" @checked(in_array((int)$assignment->id,$selected,true)) aria-label="Selecteer {{ $v->last_name }}, {{ $v->first_name }} {{ $v->grade_code }} {{ $assignment->teacher_last }}">@if($shared) {{ $assignment->teacher_first }} {{ $assignment->teacher_last }} @endif</label>@endforeach</td><td>@if($platform || \App\Support\SchoolAccess::allows(auth()->user(),$school,'students.view'))<a href="{{ route(($platform?'platform':'school').'.students.show',$params+['student'=>$v->student_id,'school_year'=>$g->school_year]) }}">{{ $v->last_name }}, {{ $v->first_name }}</a>@else{{ $v->last_name }}, {{ $v->first_name }}@endif</td><td>{{ $v->dko3_stamnummer }}</td><td>{{ $v->grade_code }}</td><td>{{ $set->every(fn($row)=>in_array((int)$row->id,$selected,true))?'In deze groep':($set->contains(fn($row)=>in_array((int)$row->id,$selected,true))?'Deels gekoppeld':'Beschikbaar') }}</td></tr>
            @empty<tr><td colspan="5" class="lg-empty">Nog geen passende huidige groepsleden. Gebruik Leerling toevoegen.</td></tr>@endforelse
            </tbody></table></div>
            <label class="lg-confirm"><input type="checkbox" name="confirm" required value="1"> Ik bevestig de samenstelling van deze lesgroep.</label>
            <button class="btn" type="submit">Samenstelling opslaan</button>
        </form>
    @endif
</div>
<div class="card lg-card">
    <h2>Groepshistoriek</h2>
    <div class="lg-scroll"><table class="lg-table"><thead><tr><th>Leerling</th><th>Graad</th><th>Toegevoegd</th><th>Status</th></tr></thead><tbody>
    @forelse($members as $m)<tr><td>@if(!$m->student_deleted && ($platform || \App\Support\SchoolAccess::allows(auth()->user(),$school,'students.view')))<a href="{{ route(($platform?'platform':'school').'.students.show',$params+['student'=>$m->student_id,'school_year'=>$g->school_year]) }}">{{ $m->last_name }}, {{ $m->first_name }}</a>@else{{ $m->last_name }}, {{ $m->first_name }}@endif</td><td>{{ $m->grade_code }}</td><td>{{ $m->created_at }}</td><td>{{ $m->ended_at?'Beëindigd '.$m->ended_at:($g->archived_at?'Gearchiveerd':(in_array((int)$m->student_subject_assignment_id,$eligibleIds,true)?'Actief':'Toewijzing niet meer beschikbaar')) }}</td></tr>
    @empty<tr><td colspan="4" class="lg-empty">Nog geen groepsleden.</td></tr>@endforelse
    </tbody></table></div>
    @if(!$g->archived_at && $school->is_active)
    <form method="POST" action="{{ route($prefix.'archive',$params+['group'=>$g->id]) }}" onsubmit="return confirm('Lesgroep archiveren? Vaktoewijzingen blijven behouden.')">@csrf<input type="hidden" name="confirm" value="1"><button class="btn btn-secondary" type="submit">Lesgroep archiveren</button></form>
    @endif
</div>
@include('students.lesson-group-styles')
@endsection
@push('scripts')
<script>
const checks=[...document.querySelectorAll('.lg-check')],all=document.getElementById('lg-select-all'),selection=document.getElementById('lg-selection');
function sync(){let n=checks.filter(c=>c.checked).length;if(selection)selection.textContent=n+' geselecteerd';if(all){all.checked=n>0&&n===checks.length;all.indeterminate=n>0&&n<checks.length;}}
all?.addEventListener('change',()=>{checks.forEach(c=>c.checked=all.checked);sync();});checks.forEach(c=>c.addEventListener('change',sync));sync();
document.getElementById('lg-search')?.addEventListener('input',e=>{const s=e.target.value.toLowerCase();document.querySelectorAll('.lg-candidate').forEach(row=>row.hidden=!row.textContent.toLowerCase().includes(s));});
</script>
@endpush
