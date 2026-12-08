@php
    $editable=$canManage && $school->is_active;
    $matrixDomains=$domains->filter(fn($domain)=>$subjectYears['subjects']->contains('education_domain_id',$domain->id))->values();
@endphp
<div class="card ed-section" id="subject-years">
    <h2>Leerjaren per vak</h2>
    <p class="ed-help">Kies een domein en graad, vink de leerjaren per vak aan en sla alle wijzigingen samen op. Een studierichting is niet nodig.</p>
    <form id="sy-matrix" method="POST" action="{{ route($platform?'platform.education.subject-years.matrix':'school.education.subject-years.matrix',$platform?['school_id'=>$school->id]:[]) }}">
        @csrf
        <input type="hidden" name="changes" id="sy-changes" value="">
        <div class="sy-tools">
            <label>Domein<select id="sy-domain" name="matrix_domain">@foreach($matrixDomains as $d)<option value="{{ $d->id }}" @selected((string)old('matrix_domain',request('matrix_domain'))===(string)$d->id)>{{ $d->name }}{{ $d->is_active?'':' (inactief)' }}</option>@endforeach</select></label>
            <label>Graad<select id="sy-grade" name="matrix_grade"><option value="">Alle graden</option></select></label>
            <label>Zoeken<input type="search" id="sy-search" placeholder="Vak, instrument of optie"></label>
            <label>Status<select id="sy-status"><option value="active">Actieve vakken</option><option value="all">Alle vakken</option><option value="missing">Nog niet ingesteld</option><option value="configured">Ingesteld</option><option value="inactive">Inactieve vakken</option></select></label>
        </div>
        <div class="sy-toolbar">
            <span id="sy-count" role="status" aria-live="polite"></span>
            @if($editable && $subjectYears['observedYear'])
                <button class="btn btn-secondary" type="button" id="sy-observed" disabled>Gekende leerjaren aanvinken</button>
            @endif
            @if($editable)<button class="btn btn-secondary" type="button" id="sy-reset" disabled>Wijzigingen ongedaan maken</button>@endif
        </div>
        @if($subjectYears['observedYear'])<p class="sy-note"><span class="sy-observed-dot"></span> Komt voor in actieve vaktoewijzingen ({{ $subjectYears['observedYear'] }}). Overnemen vinkt alleen gekende leerjaren aan bij zichtbare vakken en leerjaren; bestaande selecties blijven staan.</p>@endif
        <noscript><p class="sy-warn">Schakel JavaScript in om de matrix te bewerken en op te slaan.</p></noscript>
        @forelse($matrixDomains as $domain)
            @php
                $codes=\App\Support\SubjectGradeYears::codes($subjectYears['gradeConfigs']->get($domain->id,collect()));
                $codes=collect($codes)->sortBy(fn($code)=>(array_search($code[0],['1','2','3','4','C','S'],true)*10)+(int)substr($code,2))->values()->all();
                $domainSubjects=$subjectYears['subjects']->where('education_domain_id',$domain->id);
            @endphp
            <section class="sy-matrix-domain" data-domain="{{ $domain->id }}" data-codes="{{ implode(',',$codes) }}" hidden>
            @if(!$codes)
                <p class="sy-warn">Geen actieve leerjaren ingesteld voor {{ $domain->name }}. Stel eerst de graden in.</p>
            @else
                <div class="sy-scroll" tabindex="0" aria-label="Leerjarenmatrix {{ $domain->name }}">
                    <table class="sy-table">
                        <thead><tr><th scope="col" class="sy-subject">Vak</th>
                            @foreach($codes as $code)
                                <th scope="col" data-year="{{ $code }}"><span>{{ $code }}</span>
                                    @if($editable && $domain->is_active)<input type="checkbox" class="sy-column-toggle" data-code="{{ $code }}" aria-label="Alle zichtbare vakken voor {{ $code }} aanvinken" disabled>@endif
                                </th>
                            @endforeach
                            @if($editable)<th scope="col">Alle<small>Zichtbaar</small></th>@endif
                        </tr></thead>
                        <tbody>
                        @foreach($domainSubjects as $subject)
                            @php
                                $records=$subjectYears['configured']->get($subject->id,collect());
                                $selected=$records->where('is_active',true)->pluck('grade_code')->all();
                                $observed=$subjectYears['observed']->get($subject->id,collect())->pluck('grade_code')->all();
                                $outside=array_diff($selected,$codes);
                                $canEditRow=$editable && $subject->is_active && $domain->is_active;
                                $name=$subject->name.($subject->discipline?' · '.$subject->discipline:'');
                            @endphp
                            <tr class="sy-row" data-subject="{{ $subject->id }}" data-search="{{ $name }} {{ $subject->option_name }}" data-status="{{ !$subject->is_active?'inactive':($records->isEmpty()?'missing':'configured') }}">
                                <th scope="row" class="sy-subject">
                                    <strong>{{ $name }}</strong>
                                    <small>{{ strtoupper($subject->evaluation_type??'kcj') }}{{ $subject->option_name?' · '.$subject->option_name:'' }}{{ !$subject->is_active?' · Inactief':'' }}</small>
                                    @if($outside)<small class="sy-warn">Buiten actieve domeingraden: {{ implode(', ',$outside) }}</small>@endif
                                </th>
                                @foreach($codes as $code)
                                    @php $checked=in_array($code,$selected,true);$known=in_array($code,$observed,true); @endphp
                                    <td data-year="{{ $code }}" class="{{ $known?'sy-known':'' }}">
                                        <input type="checkbox" class="sy-cell" data-code="{{ $code }}" data-subject="{{ $subject->id }}" data-original="{{ $checked?'1':'0' }}" data-observed="{{ $known?'1':'0' }}" data-editable="{{ $canEditRow?'1':'0' }}" @checked($checked) disabled aria-label="{{ $name }} — {{ $code }}{{ $known?' (gekend uit vaktoewijzingen)':'' }}">
                                    </td>
                                @endforeach
                                @if($editable)<td><input type="checkbox" class="sy-row-toggle" aria-label="Alle zichtbare leerjaren van {{ $name }} aanvinken" disabled></td>@endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="sy-no-match" hidden>Geen vakken gevonden volgens de filters.</p>
            @endif
            </section>
        @empty<p>Nog geen vakken beschikbaar.</p>@endforelse
        @if($editable)
            <div class="sy-savebar"><span id="sy-dirty" role="status" aria-live="polite">Geen wijzigingen</span><button type="submit" class="btn" id="sy-save" disabled>Wijzigingen opslaan</button></div>
        @else<p class="sy-note">Alleen-lezen overzicht.</p>@endif
    </form>
    <p class="ed-help">Bestaande vaktoewijzingen worden niet gewijzigd. De import blijft werken zoals voordien.</p>
</div>
@push('styles')
<style>
.sy-tools{display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:15px 0}.sy-tools label{display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:650;flex:1;min-width:145px}.sy-tools input,.sy-tools select{box-sizing:border-box;width:100%;padding:9px;border:1px solid #d5e0e8;border-radius:8px;background:#fff;color:#17364a;font:inherit}.sy-toolbar,.sy-savebar{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:12px 0}.sy-toolbar>span,.sy-savebar>span{flex:1;color:#607588;font-size:12px}.sy-scroll{overflow:auto;max-height:65vh;max-width:100%;border:1px solid #e1eaef;border-radius:9px}.sy-table{border-collapse:separate;border-spacing:0;width:100%;font-size:12px}.sy-table th,.sy-table td{padding:9px 10px;border-bottom:1px solid #e5edf1;text-align:center;min-width:48px;vertical-align:middle}.sy-table thead th{position:sticky;top:0;z-index:2;background:#f1f6f7;color:#17364a;font-weight:750}.sy-table th input{display:block;margin:6px auto 0}.sy-table th small{display:block;font-size:10px;font-weight:400;color:#607588}.sy-table .sy-subject{text-align:left;position:sticky;left:0;z-index:1;min-width:180px;width:100%;background:#fff;box-shadow:1px 0 #e1eaef}.sy-table thead .sy-subject{z-index:3;background:#f1f6f7}.sy-subject strong{font-size:12px;font-weight:650}.sy-subject small{margin-top:3px}.sy-table input[type=checkbox]{width:17px;height:17px;accent-color:#187f83;cursor:pointer;vertical-align:middle}.sy-table input:disabled{cursor:default}.sy-known{background:#eff7f7}.sy-known input:not(:checked){outline:1px solid #86bcb8;outline-offset:2px;border-radius:2px}.sy-table td.sy-changed{background:#fff4d9}.sy-row:hover .sy-subject{background:#f6fafb}.sy-note,.sy-no-match{font-size:12px;color:#607588;line-height:1.55}.sy-observed-dot{display:inline-block;width:10px;height:10px;background:#eff7f7;border:1px solid #86bcb8;border-radius:2px;margin-right:4px}.sy-warn{color:#a56c17!important}.sy-savebar{position:sticky;bottom:0;background:#fff;padding:12px 0;border-top:1px solid #e1eaef;z-index:4}.sy-matrix-domain[hidden],.sy-table [hidden],.sy-no-match[hidden]{display:none!important}@media(max-width:600px){.sy-table .sy-subject{min-width:140px}.sy-table th,.sy-table td{padding:8px 7px;min-width:38px}.sy-toolbar .btn{font-size:11px}}
</style>
@endpush
@push('scripts')
<script>
(()=>{
const form=document.getElementById('sy-matrix');if(!form)return;
const domain=document.getElementById('sy-domain'),grade=document.getElementById('sy-grade'),search=document.getElementById('sy-search'),status=document.getElementById('sy-status'),count=document.getElementById('sy-count');
const save=document.getElementById('sy-save'),reset=document.getElementById('sy-reset'),observed=document.getElementById('sy-observed'),dirty=document.getElementById('sy-dirty');
const panels=[...form.querySelectorAll('.sy-matrix-domain')],cells=[...form.querySelectorAll('.sy-cell')],changes=new Map();
const key=c=>c.dataset.subject+'|'+c.dataset.code;
let submitting=false;
function current(){return panels.find(p=>p.dataset.domain===domain.value);}
function visibleCells(){const p=current();return p?[...p.querySelectorAll('.sy-cell')].filter(c=>c.dataset.editable==='1'&&!c.closest('tr').hidden&&!c.closest('td').hidden):[];}
function mark(cell,value){
    if(cell.dataset.editable!=='1')return;
    cell.checked=value;
    const before=cell.dataset.original==='1',k=key(cell);
    if(before===value)changes.delete(k);else changes.set(k,{subject_id:Number(cell.dataset.subject),code:cell.dataset.code,before,active:value});
    cell.closest('td').classList.toggle('sy-changed',before!==value);
}
function setToggle(toggle,list){
    const checked=list.filter(c=>c.checked).length;
    toggle.checked=list.length>0&&checked===list.length;
    toggle.indeterminate=checked>0&&checked<list.length;
    toggle.disabled=!list.length;
}
function sync(){
    const p=current(),visible=visibleCells();
    if(p){
        p.querySelectorAll('.sy-column-toggle').forEach(t=>setToggle(t,visible.filter(c=>c.dataset.code===t.dataset.code)));
        p.querySelectorAll('.sy-row-toggle').forEach(t=>setToggle(t,visible.filter(c=>c.closest('tr')===t.closest('tr'))));
    }
    if(save)save.disabled=!changes.size;
    if(reset)reset.disabled=!changes.size;
    if(observed)observed.disabled=!visible.some(c=>c.dataset.observed==='1'&&!c.checked);
    if(dirty)dirty.textContent=changes.size?changes.size+' niet-opgeslagen wijzigingen':'Geen wijzigingen';
}
function filter(){
    const p=current(),terms=search.value.toLowerCase().trim().split(/\s+/);
    panels.forEach(panel=>panel.hidden=panel!==p);
    if(!p){count.textContent='Geen vakken';sync();return;}
    p.querySelectorAll('[data-year]').forEach(el=>el.hidden=!!grade.value&&!el.dataset.year.startsWith(grade.value+'.'));
    let n=0;
    p.querySelectorAll('.sy-row').forEach(row=>{
        const state=row.dataset.status;
        row.hidden=!(terms.every(t=>row.dataset.search.toLowerCase().includes(t))&&(status.value==='all'||(status.value==='active'?state!=='inactive':state===status.value)));
        if(!row.hidden)n++;
    });
    const empty=p.querySelector('.sy-no-match');if(empty)empty.hidden=!!n;
    count.textContent=n+' vakken';sync();
}
function updateGrades(preferred){
    const codes=(current()?.dataset.codes||'').split(',').filter(Boolean),grades=[...new Set(codes.map(c=>c[0]))];
    grade.replaceChildren();
    for(const g of grades){const opt=document.createElement('option');opt.value=g;opt.textContent=g==='S'?'Specialisatie':g==='C'?'Kortlopend':'Graad '+g;grade.append(opt);}
    const all=document.createElement('option');all.value='';all.textContent='Alle graden';grade.append(all);
    grade.value=grades.includes(preferred)?preferred:(preferred===''?'':(grades[0]||''));
    filter();
}
cells.forEach(c=>c.disabled=c.dataset.editable!=='1');
form.addEventListener('change',e=>{
    const t=e.target;
    if(t===domain)updateGrades(grade.value);
    else if(t===grade||t===status)filter();
    else if(t.classList.contains('sy-cell')){mark(t,t.checked);sync();}
    else if(t.classList.contains('sy-column-toggle')){visibleCells().filter(c=>c.dataset.code===t.dataset.code).forEach(c=>mark(c,t.checked));sync();}
    else if(t.classList.contains('sy-row-toggle')){visibleCells().filter(c=>c.closest('tr')===t.closest('tr')).forEach(c=>mark(c,t.checked));sync();}
});
search.addEventListener('input',filter);
observed?.addEventListener('click',()=>{visibleCells().filter(c=>c.dataset.observed==='1').forEach(c=>mark(c,true));sync();});
reset?.addEventListener('click',()=>{cells.forEach(c=>mark(c,c.dataset.original==='1'));sync();});
form.addEventListener('submit',e=>{
    if(!changes.size||submitting){e.preventDefault();return;}
    if(changes.size>10000){e.preventDefault();alert('Sla maximaal 10.000 wijzigingen tegelijk op.');return;}
    document.getElementById('sy-changes').value=JSON.stringify([...changes.values()]);submitting=true;if(save)save.disabled=true;
});
window.addEventListener('beforeunload',e=>{if(changes.size&&!submitting){e.preventDefault();e.returnValue='';}});
const preferred=@json(old('matrix_grade',request('matrix_grade')));
updateGrades(preferred===null?undefined:preferred);
const previous=@json(old('changes',''));
if(typeof previous==='string'&&previous){
    try{
        const list=JSON.parse(previous),byKey=new Map(cells.map(c=>[key(c),c]));
        if(Array.isArray(list))for(const item of list){const cell=byKey.get(item.subject_id+'|'+item.code);if(cell&&typeof item.active==='boolean'&&item.before===(cell.dataset.original==='1'))mark(cell,item.active);}
    }catch(e){}
}
sync();
})();
</script>
@endpush
