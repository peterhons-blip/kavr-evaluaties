<div class="card ed-section" id="subject-years">
    <h2>Leerjaren per vak</h2>
    <p class="ed-help">Kies per vak de leerjaren waarin het aangeboden wordt. Een studierichting is hiervoor niet nodig. De actieve graden van het domein bepalen welke codes beschikbaar zijn. Deze instellingen staan los van de feitelijke vaktoewijzingen.</p>
    @if($subjectYears['observedYear'])<p class="ed-help">Ter vergelijking: leerjaren die voorkomen in actieve vaktoewijzingen van {{ $subjectYears['observedYear'] }}. Deze worden niet automatisch als toegestaan ingesteld.</p>@endif
    <div class="sy-tools">
        <label>Zoeken<input type="search" id="sy-search" placeholder="Vak, instrument of optie"></label>
        <label>Domein<select id="sy-domain"><option value="">Alle domeinen</option>@foreach($domains as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></label>
        <label>Status<select id="sy-status"><option value="">Alle vakken</option><option value="missing">Nog niet ingesteld</option><option value="configured">Ingesteld</option><option value="inactive">Inactief vak</option></select></label>
        <span id="sy-count" role="status"></span>
    </div>
    <div class="sy-list">
    @forelse($subjectYears['subjects'] as $subject)
        @php
            $records=$subjectYears['configured']->get($subject->id,collect());
            $selected=$records->where('is_active',true)->pluck('grade_code')->all();
            $available=\App\Support\SubjectGradeYears::codes($subjectYears['gradeConfigs']->get($subject->education_domain_id,collect()));
            $observed=$subjectYears['observed']->get($subject->id,collect())->pluck('grade_code')->sort()->values();
            $outside=array_diff($selected,$available);
        @endphp
        <details class="sy-row" id="subject-year-{{ $subject->id }}" data-domain="{{ $subject->education_domain_id }}" data-search="{{ $subject->name }} {{ $subject->discipline }} {{ $subject->option_name }} {{ $subject->domain?->name }}" data-status="{{ !$subject->is_active?'inactive':($records->isEmpty()?'missing':'configured') }}">
            <summary>
                <div class="sy-name"><strong>{{ $subject->name }}{{ $subject->discipline?' · '.$subject->discipline:'' }}</strong><small>{{ $subject->domain?->name }}{{ $subject->option_name?' · '.$subject->option_name:'' }} · {{ strtoupper($subject->evaluation_type??'kcj') }}{{ !$subject->is_active?' · Inactief':'' }}</small></div>
                <div class="sy-summary">
                    @forelse($selected as $code)<span class="sy-code">{{ $code }}</span>@empty<span class="sy-muted">{{ $records->isEmpty()?'Nog niet ingesteld':'Geen actieve leerjaren' }}</span>@endforelse
                    @if($outside)<small class="sy-warn">Controleer de domeingraden</small>@endif
                </div>
                <span class="sy-open">{{ $canManage?'Bewerken':'Bekijken' }} ⌄</span>
            </summary>
            <div class="sy-detail">
                @if($subjectYears['observedYear'])<p>In actieve vaktoewijzingen: {{ $observed->isEmpty()?'Geen':$observed->implode(', ') }}</p>@endif
                @if($outside)<p class="sy-warn">Eerder ingestelde codes buiten de huidige domeinstructuur: {{ implode(', ',$outside) }}. Bij opslaan blijven deze historisch bewaard als inactief.</p>@endif
                @if($canManage && $school->is_active)
                    <form method="POST" action="{{ route($platform?'platform.education.subject-years.save':'school.education.subject-years.save',($platform?['school_id'=>$school->id]:[])+['subject'=>$subject->id]) }}">
                        @csrf @method('PUT')
                        <div class="sy-grid">
                        @forelse(collect($available)->groupBy(fn($code)=>explode('.',$code)[0]) as $grade=>$codes)
                            <fieldset><legend>{{ $grade==='S'?'Specialisatie':($grade==='C'?'Kortlopend':'Graad '.$grade) }}</legend>
                            @foreach($codes as $code)<label><input type="checkbox" name="codes[]" value="{{ $code }}" @checked(in_array($code,$selected,true))> {{ $code }}</label>@endforeach
                            </fieldset>
                        @empty<p>Geen actieve graden ingesteld voor dit domein. Stel eerst de graden in.</p>@endforelse
                        </div>
                        <input type="hidden" name="confirm" value="1">
                        @if($observed->intersect($available)->isNotEmpty())<button type="button" class="btn btn-secondary sy-copy" data-codes="{{ $observed->intersect($available)->implode(',') }}">Gekende leerjaren aanvinken</button>@endif
                        <button class="btn btn-secondary" type="submit">Leerjaren opslaan</button>
                    </form>
                @else<p>De ingestelde leerjaren staan hierboven. Je kunt ze niet wijzigen.</p>@endif
            </div>
        </details>
    @empty<p>Nog geen vakken beschikbaar.</p>@endforelse
    </div>
    <p class="ed-help">Bestaande vaktoewijzingen worden niet gewijzigd. <a href="{{ route($platform?'platform.education.programs':'school.education.programs',($platform?['school_id'=>$school->id]:[])+['section'=>'programs']) }}">Studierichtingen (optioneel)</a> · <a href="{{ route($platform?'platform.education.programs':'school.education.programs',($platform?['school_id'=>$school->id]:[])+['section'=>'years']) }}">Leerjaren per studierichting (optioneel)</a></p>
</div>
@push('styles')
<style>
.sy-tools{display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:15px 0}.sy-tools label{display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:650;flex:1;min-width:145px}.sy-tools input,.sy-tools select{box-sizing:border-box;width:100%;padding:9px;border:1px solid #d5e0e8;border-radius:8px;background:#fff;color:#17364a;font:inherit}.sy-tools span,.sy-muted{font-size:12px;color:#718496}.sy-row{border:1px solid #e1eaef;border-radius:9px;margin:8px 0;overflow:hidden}.sy-row[hidden]{display:none!important}.sy-row summary{display:flex;align-items:center;gap:12px;padding:12px;cursor:pointer;list-style:none}.sy-row summary::-webkit-details-marker{display:none}.sy-row[open] summary{background:#f6fafb}.sy-name{flex:1;min-width:0;font-size:13px}.sy-name small,.sy-summary small{display:block;color:#607588;font-size:11px;margin-top:3px}.sy-summary{flex:2;display:flex;flex-wrap:wrap;gap:4px;align-items:center}.sy-code{display:inline-block;background:#e8f3f2;color:#256a6e;font-size:11px;font-weight:650;border-radius:5px;padding:4px 7px}.sy-open{font-size:11px;font-weight:700;color:#187f83;white-space:nowrap}.sy-detail{border-top:1px solid #e1eaef;padding:14px}.sy-detail p{font-size:12px;color:#607588}.sy-grid{display:flex;flex-wrap:wrap;gap:10px;margin:10px 0}.sy-grid fieldset{border:1px solid #e1eaef;border-radius:8px;padding:9px;min-width:0}.sy-grid legend{font-weight:650;font-size:12px}.sy-grid label{display:inline-flex;align-items:center;gap:4px;font-size:12px;margin:5px 8px 5px 0}.sy-confirm{display:flex;align-items:center;gap:8px;font-size:12px;margin:12px 0}.sy-warn{color:#a56c17!important}@media(max-width:600px){.sy-row summary{flex-wrap:wrap}.sy-name{flex:1 1 100%}}
</style>
@endpush
@push('scripts')
<script>
(()=>{
const search=document.getElementById('sy-search'),domain=document.getElementById('sy-domain'),status=document.getElementById('sy-status'),count=document.getElementById('sy-count');
if(!search)return;
const rows=[...document.querySelectorAll('.sy-row')];
function filter(){let n=0;const terms=search.value.toLowerCase().trim().split(/\s+/);for(const row of rows){row.hidden=!(terms.every(t=>row.dataset.search.toLowerCase().includes(t))&&(!domain.value||row.dataset.domain===domain.value)&&(!status.value||row.dataset.status===status.value));if(!row.hidden)n++;}count.textContent=n+' vakken';}
search.addEventListener('input',filter);domain.addEventListener('change',filter);status.addEventListener('change',filter);filter();
document.querySelectorAll('.sy-copy').forEach(button=>button.addEventListener('click',()=>{const codes=button.dataset.codes.split(',');button.form.querySelectorAll('input[name="codes[]"]').forEach(input=>{if(codes.includes(input.value))input.checked=true;});}));
const hash=location.hash;if(hash.startsWith('#subject-year-')){const row=document.getElementById(hash.slice(1));if(row)row.open=true;}
})();
</script>
@endpush
