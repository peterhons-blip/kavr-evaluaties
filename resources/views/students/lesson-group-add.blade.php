<details class="lg-add-panel" id="lg-add-student" @if($addOpen) open @endif>
    <summary><span class="lg-add-plus" aria-hidden="true">+</span> Leerling toevoegen <span class="lg-add-hint">Zoeken in de volledige academie</span><svg class="lg-add-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></summary>
    <div class="lg-add-body">
    <p>Zoek op naam of stamnummer. Selecteer een leerling om de mogelijke groepskoppeling te bekijken.</p>
    <form method="GET" action="{{ route($prefix.'show',['group'=>$g->id]) }}#lg-add-student" class="lg-add-search">
        <input type="hidden" name="add_student" value="1">
        @foreach($params as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <input name="q" type="search" minlength="2" maxlength="120" required value="{{ $search }}" placeholder="Naam of stamnummer" aria-label="Zoek leerling"><button class="btn">Zoeken</button>
    </form>
    @if(mb_strlen($search)>=2)
    <div class="lg-scroll"><table class="lg-table"><thead><tr><th>Leerling</th><th>Stamnummer</th><th></th></tr></thead><tbody>
    @forelse($pupils as $pupil)<tr><td>{{ $pupil->full_name }}</td><td>{{ $pupil->dko3_stamnummer }}</td><td><a class="btn btn-secondary" href="{{ route($prefix.'show',$params+['group'=>$g->id,'add_student'=>1,'q'=>$search,'student_id'=>$pupil->id]).'#lg-add-student' }}">Selecteren</a></td></tr>
    @empty<tr><td colspan="3">Geen actieve leerlingen gevonden.</td></tr>@endforelse
    </tbody></table></div><p>Maximaal 50 resultaten. Verfijn zo nodig je zoekopdracht.</p>
    @endif
@if($plan)
<div class="lg-add-selection">
    <div class="lg-head"><h3>{{ $plan['student']->full_name }}</h3><a href="{{ route($prefix.'show',$params+['group'=>$g->id,'add_student'=>1,'q'=>$search]).'#lg-add-student' }}">Andere leerling kiezen</a></div>
    @if(!$plan['year'] || $plan['year']->status!=='enrolled')
        <p>Deze leerling heeft geen actieve inschrijving voor {{ $g->school_year }}. Controleer eerst het leerlingdossier.</p>
    @elseif($plan['matches']->isNotEmpty())
        <p>Kies een passende vaktoewijzing. De bestaande DKO3-bronles en het bronrooster worden niet gewijzigd.</p>
        @foreach($plan['matches'] as $assignment)
            @php $existing=$plan['members']->where('student_subject_assignment_id',$assignment->id);$other=$existing->where('group_id','!=',$g->id); @endphp
            <div style="border-top:1px solid #e3ecf0;padding:12px 0"><strong>{{ $assignment->grade_code }} · {{ $assignment->first_name }} {{ $assignment->last_name }}</strong>
            @if($existing->contains('group_id',$g->id) && $other->isEmpty())<p>Al in deze lesgroep.</p>
            @else
                <form method="POST" action="{{ route($prefix.'students.store',$params+['group'=>$g->id]) }}">@csrf
                    <input type="hidden" name="student_id" value="{{ $plan['student']->id }}"><input type="hidden" name="hash" value="{{ $plan['hash'] }}"><input type="hidden" name="assignment_id" value="{{ $assignment->id }}">
                    @if($other->isNotEmpty())<p>Huidige groep(en): {{ $other->pluck('name')->implode(', ') }}.</p><label><input type="checkbox" name="move" value="1" required> Verplaats deze toewijzing uit de genoemde groep(en).</label>@endif
                    <label class="lg-confirm"><input type="checkbox" name="confirm" value="1" required> Ik bevestig de groepskoppeling.</label><button class="btn">{{ $other->isNotEmpty()?'Leerling verplaatsen':'Leerling toevoegen' }}</button>
                </form>
            @endif</div>
        @endforeach
    @else
        <p>Geen passende actieve vaktoewijzing. Maak indien nodig een nieuwe aan voor dit vak, deze vestiging en de primaire leerkracht. Andere vaktoewijzingen blijven behouden. Een eerder beëindigde toewijzing moet je eerst bewust herstellen in Vaktoewijzingen.</p>
        <form method="POST" action="{{ route($prefix.'students.store',$params+['group'=>$g->id]) }}">@csrf
            <input type="hidden" name="student_id" value="{{ $plan['student']->id }}"><input type="hidden" name="hash" value="{{ $plan['hash'] }}">
            <div class="lg-fields"><label>Leerjaar<input name="grade_code" required maxlength="3" pattern="[1-4CcSs]\.[1-9]" placeholder="bv. 2.1" value="{{ old('grade_code') }}"></label></div>
            <label class="lg-confirm"><input type="checkbox" name="create_assignment" value="1" required> Nieuwe vaktoewijzing aanmaken (en vak-/domeininschrijving indien nodig).</label>
            <label class="lg-confirm"><input type="checkbox" name="confirm" value="1" required> Leerling toevoegen aan de groep.</label><button class="btn">Aanmaken en toevoegen</button>
        </form>
        <p>Bij co-teaching worden geen bijkomende leerkrachttoewijzingen of bronleskoppelingen automatisch aangemaakt.</p>
    @endif
</div>
@endif
    </div>
</details>
