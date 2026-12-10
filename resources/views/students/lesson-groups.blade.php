@extends($layout)
@section('title','Lesgroepen')
@section('page-title','Lesgroepen')
@section('content')
@php
    $sortUrl=fn($key)=>route($prefix.'index',array_merge(request()->except('page','sort','direction'),$params,['sort'=>$key,'direction'=>$sort===$key&&$direction==='asc'?'desc':'asc']));
@endphp
<div class="page-header"><h1>Lesgroepen</h1><p>Klassikale groepen (KCJ) · {{ $school->name }}</p></div>
<div class="card lg-card">
    <div class="lg-head"><div><h2>Bevestigde lesgroepen</h2><p>{{ $groups->total() }} groepen volgens de filters · {{ $unassigned }} nog niet ingedeelde vaktoewijzingen volgens de gekozen leerkracht, vak, vestiging en schooljaar</p></div>
    @if($school->is_active)<a class="btn" href="{{ route($prefix.'create',$params+['school_year'=>$year]) }}">+ Lesgroep toevoegen</a>@endif</div>
    <form method="GET" action="{{ route($prefix.'index') }}" class="lg-fields">
        <input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="direction" value="{{ $direction }}">
        @if($platform)<label>Academie<select id="lg-school" name="school_id">@foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($choice->id===$school->id)>{{ $choice->name }}{{ $choice->is_active?'':' (inactief)' }}</option>@endforeach</select></label>@endif
        <label>Schooljaar<select name="school_year">@forelse($years as $choice)<option value="{{ $choice }}" @selected($choice===$year)>{{ $choice }}</option>@empty<option value="">Nog geen schooljaar</option>@endforelse</select></label>
        <label>Zoeken<input name="q" value="{{ $search }}" placeholder="Groep, vak, leerkracht, vestiging"></label>
        <label>Leerkracht<select name="teacher_id"><option value="">Alle leerkrachten</option>@foreach($filterTeachers as $v)<option value="{{ $v->id }}" @selected((string)$teacherId===(string)$v->id)>{{ $v->full_name?:$v->name }}</option>@endforeach</select></label>
        <label>Vak<select name="subject_id"><option value="">Alle vakken</option>@foreach($filterSubjects as $v)<option value="{{ $v->id }}" @selected((string)$subjectId===(string)$v->id)>{{ $v->name }}</option>@endforeach</select></label>
        <label>Vestiging<select name="location_id"><option value="">Alle vestigingen</option>@foreach($filterLocations as $v)<option value="{{ $v->id }}" @selected((string)$locationId===(string)$v->id)>{{ $v->name }}</option>@endforeach</select></label>
        <label>Status<select name="status">@foreach(['active'=>'Actief','archived'=>'Gearchiveerd','all'=>'Alles'] as $value=>$label)<option value="{{ $value }}" @selected($status===$value)>{{ $label }}</option>@endforeach</select></label>
        <button class="btn btn-secondary" type="submit">Filteren</button>
    </form>
    <div class="lg-scroll"><table class="lg-table"><thead><tr>@foreach(['name'=>'Groep','subject'=>'Vak / domein','teacher'=>'Leerkracht','location'=>'Vestiging','moment'=>'Lesmoment','count'=>'Actuele toewijzingen','status'=>'Status'] as $key=>$label)
        <th scope="col" @if($sort===$key) aria-sort="{{ $direction==='asc'?'ascending':'descending' }}" @endif><a class="lg-sort {{ $sort===$key?'lg-sorted':'' }}" href="{{ $sortUrl($key) }}">{{ $label }} <span aria-hidden="true">{{ $sort===$key?($direction==='asc'?'↑':'↓'):'↕' }}</span></a></th>
    @endforeach</tr></thead><tbody>
    @forelse($groups as $g)
        @php $source=$sourceLessons->get($g->dko3_lesson_id); @endphp
        <tr><td><a href="{{ route($prefix.'show',$params+['group'=>$g->id]) }}">{{ $g->name }}</a><small>{{ $g->school_year }}@if($source) · DKO3 {{ $source->source_id }}@endif</small></td>
        <td>{{ $g->subject_name }}<small>{{ $g->domain_name }}</small></td><td>{{ $g->teacher_last?($g->teacher_last.', '.$g->teacher_first):'Niet beschikbaar' }}@foreach($groupTeachers->get($g->id,collect())->unique('teacher_user_id')->where('teacher_user_id','!=',$g->teacher_user_id) as $coTeacher)<small>+ {{ $coTeacher->last_name }}, {{ $coTeacher->first_name }}</small>@endforeach</td><td>{{ $g->location_name }}</td>
        <td>@if($source){{ $source->schedule }}@if($source->room)<small>{{ $source->room }}</small>@endif @else {{ [1=>'Maandag',2=>'Dinsdag',3=>'Woensdag',4=>'Donderdag',5=>'Vrijdag',6=>'Zaterdag',7=>'Zondag'][$g->weekday]??'Niet ingevuld' }}@if($g->starts_at)<small>{{ substr($g->starts_at,0,5) }} – {{ substr($g->ends_at,0,5) }}</small>@endif @endif</td>
        <td>{{ $g->archived_at?'—':$pupilCounts->get($g->id,0) }}@if(!$g->archived_at && $recorded->get($g->id,0)>$counts->get($g->id,0))<small class="lg-error">{{ $recorded->get($g->id,0)-$counts->get($g->id,0) }} te controleren</small>@endif</td><td>{{ $g->archived_at?'Gearchiveerd':'Actief' }}</td></tr>
    @empty<tr><td colspan="7" class="lg-empty">Nog geen bevestigde lesgroepen volgens deze filters.</td></tr>@endforelse
    </tbody></table></div>
    {{ $groups->links('vendor.pagination.artelynx') }}
</div>
<div class="card lg-card">
    <h2>Groepsvoorstellen uit vaktoewijzingen</h2>
    @if($blocked)<p class="lg-error">{{ $blocked }} nog niet correct ingedeelde vaktoewijzingen hebben een niet-passend bestaand groepslidmaatschap. Controleer en corrigeer eerst de oude groep; daarna worden ze beschikbaar als voorstel.</p>@endif
    <p>Deze {{ $proposals->count() }} combinaties zijn geen officiële DKO3-groepen. Bevestig zelf de samenstelling. Meerdere groepen per combinatie en gemengde graden zijn mogelijk.</p>
    <div class="lg-scroll"><table class="lg-table"><thead><tr>@foreach(['subject'=>'Vak / domein','teacher'=>'Leerkracht','location'=>'Vestiging','count'=>'Niet ingedeelde toewijzingen'] as $key=>$label)
        <th scope="col" @if($sort===$key) aria-sort="{{ $direction==='asc'?'ascending':'descending' }}" @endif><a class="lg-sort {{ $sort===$key?'lg-sorted':'' }}" href="{{ $sortUrl($key) }}">{{ $label }} <span aria-hidden="true">{{ $sort===$key?($direction==='asc'?'↑':'↓'):'↕' }}</span></a></th>
    @endforeach<th></th></tr></thead><tbody>
    @forelse($proposals as $p)
        <tr><td>{{ $p->subject_name }}<small>{{ $p->domain_name }} · {{ $p->school_year }}</small></td><td>{{ $p->teacher_last }}, {{ $p->teacher_first }}</td><td>{{ $p->location_name }}</td><td>{{ $p->n }}</td>
        <td>@if($school->is_active)<a href="{{ route($prefix.'create',$params+['school_year'=>$p->school_year,'education_subject_id'=>$p->subject_id,'teacher_user_id'=>$p->teacher_user_id,'school_location_id'=>$p->school_location_id,'name'=>$p->subject_name.' – '.$p->location_name]) }}">Groep voorbereiden</a>@endif</td></tr>
    @empty<tr><td colspan="5" class="lg-empty">Geen beschikbare KCJ-vaktoewijzingen. Importeer eerst vakken of controleer de bestaande indeling.</td></tr>@endforelse
    </tbody></table></div>
</div>
@include('students.lesson-group-styles')
@push('styles')
<style>.lg-table th .lg-sort{color:inherit;text-decoration:none;display:inline-flex;align-items:center;gap:5px}.lg-table th .lg-sort:hover,.lg-table th .lg-sorted{color:#187f83}.lg-sort span{font-size:12px;opacity:.65}.lg-sorted span{opacity:1}</style>
@endpush
@endsection
@push('scripts')
<script>
document.getElementById('lg-school')?.addEventListener('change',e=>{const url=new URL(e.target.form.action,location.origin);url.searchParams.set('school_id',e.target.value);location.assign(url.href);});
</script>
@endpush
