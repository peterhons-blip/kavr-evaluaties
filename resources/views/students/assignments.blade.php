@extends($layout)
@section('title','Vaktoewijzingen')
@section('page-title','Vaktoewijzingen')
@section('content')
@php
    $params=$platform?['school_id'=>$school->id]:[];
    $filterParams=$params+$f;
    $choices=[
        'domain_id'=>['Domein',$domains->mapWithKeys(fn($v)=>[$v->id=>$v->name])],
        'subject_id'=>['Vak',$subjects->mapWithKeys(fn($v)=>[$v->id=>$v->name.($v->discipline?' · '.$v->discipline:'')])],
        'teacher_id'=>['Leerkracht',$teachers->mapWithKeys(fn($v)=>[$v->id=>$v->last_name.', '.$v->first_name])],
        'location_id'=>['Vestigingsplaats',$locations->mapWithKeys(fn($v)=>[$v->id=>$v->name])],
        'grade_code'=>['Graad / leerjaar',$grades->mapWithKeys(fn($v)=>[$v=>$v])],
        'type'=>['Evaluatievorm',['icj'=>'ICJ','kcj'=>'KCJ']],
        'group_status'=>['Lesgroep',['grouped'=>'In lesgroep (KCJ)','ungrouped'=>'Nog in te delen (KCJ)']],
        'status'=>['Controle',['current'=>'Niet beëindigd','all'=>'Alle toewijzingen','active'=>'Actieve gegevens','attention'=>'Te controleren','ended'=>'Beëindigd']],
    ];
@endphp
<div class="page-header"><h1>Vaktoewijzingen</h1><p>Leerlingen, vakken, leerkrachten en vestigingen van {{ $school->name }}.</p></div>
@if(session('success'))<div class="card va-ok">{{ session('success') }}</div>@endif
@if($errors->any())<div class="card va-warn">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="card va-card">
    <div class="va-head"><div><h2>Overzicht vaktoewijzingen</h2><p>{{ $f['school_year']?:'Alle schooljaren' }} · Eén regel per effectieve vaktoewijzing, geen lesgroep.</p></div>
        <div class="va-actions">
            @if($school->is_active)<a class="btn" href="{{ route($prefix.'create',$params) }}">+ Vaktoewijzing toevoegen</a>@endif
            @if($school->is_active)<a class="btn btn-secondary" href="{{ route($platform?'platform.education.wizard.index':'school.education.wizard.index',$params) }}">↓ DKO3-vakken importeren</a>@endif
            @if($canExport)<a class="btn btn-secondary" href="{{ route($prefix.'export',$filterParams) }}">↓ Exporteren (CSV voor Excel)</a>@endif
        </div>
    </div>
    <div class="va-stats">
        @foreach(['students'=>'Leerlingen','assignments'=>'Vaktoewijzingen','teachers'=>'Leerkrachten','locations'=>'Vestigingsplaatsen'] as $key=>$label)
            <div><small>{{ $label }}</small><strong>{{ number_format($stats[$key],0,',','.') }}</strong></div>
        @endforeach
    </div>
    <form method="GET" action="{{ route($prefix.'index') }}" class="va-filters" id="va-filters">
        @if($platform)
            <label>Academie<select name="school_id" id="va-school">@foreach($schools as $choice)<option value="{{ $choice->id }}" @selected($school->id===$choice->id)>{{ $choice->name }}{{ $choice->is_active?'':' (inactief)' }}</option>@endforeach</select></label>
        @endif
        <label class="va-search">Zoeken<input type="search" name="q" value="{{ $f['q'] }}" placeholder="Leerling, stamnummer, vak, leerkracht…"></label>
        <label>Schooljaar<select name="school_year"><option value="">Alle schooljaren</option>@foreach($years as $year)<option value="{{ $year }}" @selected($f['school_year']===$year)>{{ $year }}</option>@endforeach</select></label>
        @foreach($choices as $field=>[$label,$options])
            <label>{{ $label }}<select name="{{ $field }}">
                @if($field!=='status')<option value="">Alles</option>@endif
                @foreach($options as $value=>$name)<option value="{{ $value }}" @selected((string)$f[$field]===(string)$value)>{{ $name }}</option>@endforeach
            </select></label>
        @endforeach
        <label>Per pagina<select name="per_page">@foreach([25,50,100] as $size)<option value="{{ $size }}" @selected((int)$f['per_page']===$size)>{{ $size }}</option>@endforeach</select></label>
        <input type="hidden" name="sort" value="{{ $f['sort'] }}"><input type="hidden" name="direction" value="{{ $f['direction'] }}">
        <div class="va-actions"><button type="submit" class="btn">Filteren</button><a class="btn btn-secondary" href="{{ route($prefix.'index',$params) }}">Wissen</a></div>
    </form>
    <p class="va-hint">De aantallen volgen de filters. Klik op een kolom om te sorteren of op een leerling om het dossier te openen.</p>
    @if($school->is_active)
    <form method="POST" id="va-bulk" class="va-filters va-bulk" action="{{ route($prefix.'bulk',$params) }}">
        @csrf
        <strong id="va-selected">0 geselecteerd</strong>
        <label>Bulkactie<select name="action" id="va-action" required><option value="">Kies actie</option><option value="teacher">Leerkracht wijzigen</option><option value="location">Vestiging wijzigen</option><option value="end">Beëindigen</option></select></label>
        <label id="va-bulk-teacher" hidden>Nieuwe leerkracht<select name="teacher_id"><option value="">Kies leerkracht</option>@foreach($activeTeachers as $teacher)<option value="{{ $teacher->id }}">{{ $teacher->last_name }}, {{ $teacher->first_name }}</option>@endforeach</select></label>
        <label id="va-bulk-location" hidden>Nieuwe vestiging<select name="location_id"><option value="">Kies vestiging</option>@foreach($locations->where('is_active',true) as $location)<option value="{{ $location->id }}">{{ $location->name }}</option>@endforeach</select></label>
        <label class="va-confirm"><input type="checkbox" name="confirm" value="1" required> Ik bevestig de wijziging</label><button class="btn" type="submit">Toepassen</button>
    </form>
    @endif
    <div class="va-scroll"><table class="va-table"><thead><tr>
        @if($school->is_active)<th><input type="checkbox" id="va-all" aria-label="Alle huidige toewijzingen op deze pagina selecteren"></th>@endif
        @foreach(['student'=>'Leerling','domain'=>'Domein','subject'=>'Vak','grade'=>'Graad','teacher'=>'Leerkracht','location'=>'Vestiging','type'=>'Type','year'=>'Schooljaar'] as $key=>$label)
            <th><a href="{{ route($prefix.'index',array_replace($filterParams,['sort'=>$key,'direction'=>$f['sort']===$key && $f['direction']==='asc'?'desc':'asc'])) }}">{{ $label }} <span>{{ $f['sort']===$key?($f['direction']==='asc'?'▲':'▼'):'↕' }}</span></a></th>
        @endforeach
        <th>Controle</th>@if($school->is_active)<th>Acties</th>@endif
    </tr></thead><tbody>
        @forelse($rows as $row)
            @php
                $issue=\App\Http\Controllers\SubjectAssignmentController::issue($row);
            @endphp
            <tr>
                @if($school->is_active)<td>@unless($row->ended_at)<input type="checkbox" class="va-select" form="va-bulk" name="assignment_ids[]" value="{{ $row->id }}" aria-label="Selecteer toewijzing {{ $row->id }}">@endunless</td>@endif
                <td>@if(!$row->student_deleted && ($platform || \App\Support\SchoolAccess::allows(auth()->user(),$school,'students.view')))<a class="va-student" href="{{ route($platform?'platform.students.show':'school.students.show',$params+['student'=>$row->student_id,'school_year'=>$row->school_year]) }}">{{ $row->student_last }}, {{ $row->student_first }}</a>@else<strong>{{ $row->student_last }}, {{ $row->student_first }}</strong>@endif<small>{{ $row->dko3_stamnummer }}</small></td>
                <td>{{ $row->domain_name }}</td><td><strong>{{ $row->subject_name }}</strong>@if($row->discipline)<small>{{ $row->discipline }}</small>@endif</td>
                <td>{{ $row->grade_code?:'—' }}</td><td>{{ $row->teacher_last?($row->teacher_last.', '.$row->teacher_first):'Niet beschikbaar' }}</td><td>{{ $row->location_name??'Niet beschikbaar' }}</td>
                <td><span class="va-type">{{ strtoupper($row->evaluation_type) }}</span></td><td>{{ $row->school_year }}</td>
                <td>
                    @if($row->ended_at)<span class="va-warn">Beëindigd</span><small>{{ $row->ended_at }}</small>
                    @elseif($issue)<span class="va-warn" title="{{ $issue }}">Te controleren</span><small>{{ $issue }}</small>
                    @elseif($row->evaluation_type==='kcj')
                        @php
                            $linkedGroups=$groupMemberships->get($row->id,collect());
                        @endphp
                        @if($linkedGroups->isEmpty())
                            <a class="va-group-link va-warn" href="{{ route($platform?'platform.lesson-groups.index':'school.lesson-groups.index',$params+['school_year'=>$row->school_year,'teacher_id'=>$row->teacher_user_id,'subject_id'=>$row->subject_id,'location_id'=>$row->school_location_id]) }}">Nog in te delen</a>
                        @else
                            @if($linkedGroups->count()>1)<span class="va-warn">Meerdere groepen · controleren</span>@endif
                            @foreach($linkedGroups as $group)<small><a class="va-group-link" href="{{ route($platform?'platform.lesson-groups.show':'school.lesson-groups.show',$params+['group'=>$group->group_id]) }}">{{ $group->group_name }}</a></small>@endforeach
                        @endif
                    @else<span class="va-ok">In orde</span>@endif
                </td>
                @if($school->is_active)
                    <td class="va-row-actions">
                        <a class="va-edit" href="{{ route($prefix.'edit',$params+['assignment'=>$row->id]) }}">
                            @if($row->ended_at)
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 1 9 9"/><path d="M3 4v8h8"/></svg>
                                Herstellen
                            @else
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 3 5 5L8 21H3v-5L16 3Z"/><path d="m13 6 5 5"/></svg>
                                Bewerken
                            @endif
                        </a>
                    </td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $school->is_active?11:9 }}" class="va-empty"><strong>Geen vaktoewijzingen gevonden.</strong><p>Importeer eerst de vakken vanuit DKO3 of wijzig de filters.</p></td></tr>
        @endforelse
    </tbody></table></div>
    {{ $rows->links('vendor.pagination.artelynx') }}
    <p class="va-hint">De controle betreft de actieve status van gekoppelde dossiers. Dit overzicht bewijst niet dat een leerkrachttoewijzing nog actueel is in DKO3. Afwezige toewijzingen blijven na een nieuwe import behouden totdat ze afzonderlijk zijn gecontroleerd.</p>
</div>
@endsection
@push('styles')
<style>
.va-card{min-width:0}.va-head,.va-actions{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px}.va-head h2{margin:0 0 5px;font-size:18px}.va-head p,.va-hint{font-size:12px;color:#607588;margin:8px 0}.va-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:10px;margin:15px 0}.va-stats>div{background:#f6fafb;border:1px solid #e3ecf0;border-radius:9px;padding:12px}.va-stats strong{display:block;font-size:22px;margin-top:5px;color:#17364a}.va-stats small{font-size:11px;color:#607588}.va-filters{display:flex;flex-wrap:wrap;align-items:end;gap:9px;margin:15px 0}.va-filters label{display:flex;flex-direction:column;gap:4px;flex:1;min-width:130px;font-size:11px;font-weight:600;color:#475d73}.va-filters .va-search{flex:2;min-width:220px}.va-filters input,.va-filters select{width:100%;min-width:0;padding:8px;border:1px solid #cddbe4;border-radius:7px;box-sizing:border-box;font:inherit;font-size:12px;background:#fff;color:#17364a}.va-scroll{overflow:auto}.va-table{width:100%;border-collapse:collapse;font-size:12px}.va-table th,.va-table td{padding:7px 9px;border-bottom:1px solid #e8edf1;text-align:left;vertical-align:top}.va-table th{background:#f6fafb;white-space:nowrap;font-size:11px}.va-table th a{color:#475d73;text-decoration:none}.va-table th span{color:#78909c;font-size:10px}.va-table td small{display:block;font-size:10px;color:#607588;margin-top:3px}.va-table td strong{font-weight:600}.va-student{font-weight:600;color:#187f83;text-decoration:none}.va-student:hover{text-decoration:underline}.va-type{background:#edf4f6;padding:3px 6px;border-radius:5px;font-size:10px;font-weight:700;white-space:nowrap}.va-ok{color:#17765a;font-size:11px;font-weight:600;white-space:nowrap}.va-warn{color:#a56c17;font-size:11px;font-weight:600;white-space:nowrap}.va-table .va-empty{text-align:center;padding:35px;color:#607588}.va-empty p{margin:5px}
.va-bulk{padding:10px;background:#f6fafb;border:1px solid #e3ecf0;border-radius:8px}.va-bulk[hidden],.va-bulk label[hidden]{display:none}.va-bulk .va-confirm{display:flex;flex-direction:row;align-items:center;min-width:140px}.va-bulk input[type=checkbox]{width:auto}.va-row-actions .va-edit{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:6px 10px;border:1px solid #c9dfe0;border-radius:7px;background:#f0f7f7;color:#187f83;font-size:11px;font-weight:600;line-height:1.3;text-decoration:none;white-space:nowrap}.va-row-actions .va-edit:hover{background:#e2f0f0;border-color:#82b5b5}.va-row-actions .va-edit:focus-visible{outline:2px solid #187f83;outline-offset:2px}
.va-group-link{color:#187f83;text-decoration:none;font-weight:600}.va-group-link:hover{text-decoration:underline}.va-group-link.va-warn{color:#a56c17}
</style>
@endpush
@push('scripts')
<script>
document.getElementById('va-school')?.addEventListener('change',event=>{
    const url=new URL(event.target.form.action,window.location.origin);
    url.searchParams.set('school_id',event.target.value);
    window.location.assign(url.href);
});
document.querySelectorAll('#va-filters select:not(#va-school)').forEach(element=>element.addEventListener('change',()=>element.form.submit()));
const vaChecks=[...document.querySelectorAll('.va-select')],vaAll=document.getElementById('va-all'),vaSelected=document.getElementById('va-selected');
function vaSync(){const count=vaChecks.filter(c=>c.checked).length;if(vaSelected)vaSelected.textContent=count+' geselecteerd';if(vaAll){vaAll.checked=!!count&&count===vaChecks.length;vaAll.indeterminate=count>0&&count<vaChecks.length;}}
vaAll?.addEventListener('change',()=>{vaChecks.forEach(c=>c.checked=vaAll.checked);vaSync();});vaChecks.forEach(c=>c.addEventListener('change',vaSync));
const vaAction=document.getElementById('va-action');
function vaBulkSync(){['teacher','location'].forEach(kind=>{const box=document.getElementById('va-bulk-'+kind);if(box){box.hidden=vaAction.value!==kind;box.querySelector('select').disabled=box.hidden;box.querySelector('select').required=!box.hidden;}});}
vaAction?.addEventListener('change',vaBulkSync);if(vaAction)vaBulkSync();
document.getElementById('va-bulk')?.addEventListener('submit',event=>{if(!vaChecks.some(c=>c.checked)){event.preventDefault();alert('Selecteer minstens één toewijzing.');}});
</script>
@endpush
