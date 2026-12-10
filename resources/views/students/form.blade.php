@extends($layout)
@section('title', $student->exists ? 'Leerling bewerken' : 'Leerling toevoegen')
@section('page-title','Leerlingen')
@section('content')
<div class="page-header"><h1>{{ $student->exists ? 'Leerling bewerken' : 'Leerling toevoegen' }}</h1><p>{{ $school->name }} · Het DKO3-stamnummer is uniek binnen de academie.</p></div>
@if($errors->any())<div class="sf-errors">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="card" style="max-width:780px"><form method="POST" action="{{ route($platform ? ($student->exists ? 'platform.students.update' : 'platform.students.store') : ($student->exists ? 'school.students.update' : 'school.students.store'), ($platform ? ['school_id' => $school->id] : []) + ($student->exists ? ['student' => $student->id] : [])) }}">
@csrf @if($student->exists)@method('PUT')@endif
<div class="sf-grid">
    <label>DKO3-stamnummer<input name="dko3_stamnummer" required maxlength="32" inputmode="numeric" value="{{ old('dko3_stamnummer', $student->dko3_stamnummer) }}"><small>Als tekst opgeslagen; voorloopnullen blijven behouden.</small></label>
    <label>Voornaam<input name="first_name" required maxlength="150" value="{{ old('first_name', $student->first_name) }}"></label>
    <label>Familienaam<input name="last_name" required maxlength="150" value="{{ old('last_name', $student->last_name) }}"></label>
    <label>Dossierstatus<select name="is_active"><option value="1" @selected((string)old('is_active', $student->exists ? (int)$student->is_active : 1)==='1')>Actief dossier</option><option value="0" @selected((string)old('is_active', $student->exists ? (int)$student->is_active : 1)==='0')>Inactief dossier</option></select><small>Geen loginstatus. Inschrijvingen horen afzonderlijk bij schooljaren.</small></label>
</div>
<div class="sf-actions"><a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.index' : 'school.students.index', $platform ? ['school_id' => $school->id] : []) }}">Annuleren</a><button class="btn" type="submit">Opslaan</button></div>
</form></div>
@if($student->exists)
<div class="sf-quick-links">
  <a class="btn btn-secondary" href="{{ route($platform?'platform.students.show':'school.students.show',($platform?['school_id'=>$school->id]:[])+['student'=>$student->id]) }}">Leerlingdossier raadplegen</a>
  <a class="btn btn-secondary" href="#sf-vakinschrijvingen">Vakken bekijken en beheren</a>
  <a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id'=>$school->id] : []) + ['mode'=>'subjects']) }}">Vakinschrijvingen importeren uit DKO3</a>
</div>
<div class="card sf-traject" id="sf-vakinschrijvingen">
    @php $pfx=$platform?'platform':'school';$scope=$platform?['school_id'=>$school->id]:[];$openYears=$student->schoolYears->where('status','enrolled'); @endphp
    <h2>Vakken en lesgegevens per schooljaar</h2>
    <p>Voeg vakken toe, sluit een inschrijving af wanneer de leerling stopt, of verwijder een foutief geïmporteerd vak definitief.</p>
    @if(session('success'))<p class="sf-success">{{ session('success') }}</p>@endif
    @foreach($student->schoolYears as $year)
    <div class="sf-school-year">
      <h3>{{ $year->school_year }} @if($year->status!=='enrolled')<small class="sf-muted">· Afgesloten schooljaar</small>@endif</h3>
      @forelse($year->subjects->sortByDesc('is_active') as $enrollment)
        <div class="sf-vak-row">
          <div class="sf-subject-info">
            <strong>{{ $enrollment->subject?->name ?: 'Onbekend vak' }}@if($enrollment->subject?->discipline) — {{ $enrollment->subject->discipline }}@endif
              @if(!$enrollment->is_active)<span class="sf-status-closed">Afgesloten</span>@endif
            </strong>
            <small>{{ $enrollment->subject?->domain?->name ?? 'Domein onbekend' }} · {{ strtoupper($enrollment->subject?->evaluation_type??'') }}</small>
            @forelse($enrollment->assignments->sortBy(fn($assignment)=>$assignment->ended_at?1:0) as $assignment)
                <div class="sf-lesson {{ $assignment->ended_at?'sf-muted':'' }}">
                    <span>{{ $assignment->grade_code?:'Leerjaar onbekend' }} · {{ $assignment->teacher?->full_name ?? 'Niet gekoppeld' }} · {{ $assignment->location?->name ?? 'Niet gekoppeld' }} @if($assignment->ended_at) · Beëindigd @endif</span>
                    @if($canManageAssignments && !$assignment->ended_at && $enrollment->is_active && $year->status==='enrolled')
                        <a class="sf-link" href="{{ route($pfx.'.assignments.edit',$scope+['assignment'=>$assignment->id]) }}">Bewerken</a>
                    @endif
                </div>
                @foreach($lessonSchedules->get($assignment->id,collect()) as $lesson)
                    <small>DKO3-les {{ $lesson->source_id }} · {{ $lesson->schedule }} @if($lesson->room) · {{ $lesson->room }} @endif</small>
                @endforeach
            @empty<small class="sf-muted">Nog geen lesgegevens gekoppeld.</small>@endforelse
          </div>
          <div class="sf-vak-actions">
            @if($school->is_active && ($canManageAssignments || $enrollment->assignments->isEmpty()))
                @if($enrollment->is_active || ($student->is_active && $year->status==='enrolled'))
                <form method="POST" action="{{ route($pfx.'.students.subjects.update',$scope+['enrollment'=>$enrollment->id]) }}" @if($enrollment->is_active) onsubmit="return confirm('Dit vak afsluiten? Actieve leskoppelingen eindigen. De historiek blijft behouden.')" @endif>
                    @csrf @method('PUT')
                    <input type="hidden" name="is_active" value="{{ $enrollment->is_active?0:1 }}">
                    <button class="btn btn-secondary" type="submit">{{ $enrollment->is_active?'Afsluiten':'Heropenen' }}</button>
                </form>
                @endif
            @endif
            @if($canManageAssignments)
                <form method="POST" action="{{ route($pfx.'.students.subjects.destroy',$scope+['enrollment'=>$enrollment->id]) }}" onsubmit="return confirm('Dit foutieve vak definitief verwijderen, inclusief de bijbehorende vaktoewijzingen en hun historiek? Dit kan niet ongedaan worden gemaakt.')">
                    @csrf @method('DELETE')<input type="hidden" name="confirm_delete" value="1">
                    <button type="submit" class="sf-delete" title="Foutief geïmporteerd vak definitief verwijderen">Verwijderen</button>
                </form>
            @endif
          </div>
        </div>
      @empty
      <p class="sf-muted">Nog geen vakken gekoppeld voor dit schooljaar.</p>
      @endforelse
    </div>
    @endforeach
    @if($student->is_active && $school->is_active && $openYears->isNotEmpty() && $subjects->isNotEmpty())
    <form class="sf-add-vak" method="POST" action="{{ route($pfx.'.students.subjects.store',$scope+['student'=>$student->id]) }}">
      @csrf
      <h3>Vak toevoegen</h3>
      <div class="sf-add-grid">
        <label>Schooljaar<select name="student_school_year_id" required>@foreach($openYears as $year)<option value="{{ $year->id }}" @selected((string)old('student_school_year_id')===(string)$year->id)>{{ $year->school_year }}</option>@endforeach</select></label>
        <label>Vak<select id="sf-add-subject" name="education_subject_id" required><option value="">Kies vak</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected((string)old('education_subject_id')===(string)$subject->id)>{{ $subject->name }}@if($subject->discipline) — {{ $subject->discipline }}@endif ({{ $subject->domain?->name }})</option>@endforeach</select></label>
      </div>
      @if($canManageAssignments)
        <p>Optioneel: koppel onmiddellijk ook het leerjaar, de leerkracht en de vestiging. Laat alle drie leeg als de lesgegevens nog niet bekend zijn.</p>
        <div class="sf-add-grid">
          <label>Leerjaar<select id="sf-add-grade" name="grade_code"><option value="">Nog niet bekend</option></select></label>
          <label>Leerkracht<select name="teacher_id"><option value="">Nog niet bekend</option>@foreach($teachers as $teacher)<option value="{{ $teacher->id }}" @selected((string)old('teacher_id')===(string)$teacher->id)>{{ $teacher->full_name }}</option>@endforeach</select></label>
          <label>Vestiging<select name="location_id"><option value="">Nog niet bekend</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected((string)old('location_id')===(string)$location->id)>{{ $location->name }}</option>@endforeach</select></label>
        </div>
        <label class="sf-restore"><input type="checkbox" name="restore_ended" value="1" @checked(old('restore_ended'))> Eerder beëindigde identieke leskoppeling bewust herstellen</label>
      @endif
      <div class="sf-actions"><button type="submit" class="btn">+ Vak toevoegen</button></div>
    </form>
    @elseif(!$student->is_active || !$school->is_active)<p class="sf-muted">Een inactief dossier of een inactieve academie kan geen nieuwe vakken krijgen.</p>
    @elseif($openYears->isEmpty())<p class="sf-muted">Er is geen open schooljaar voor deze leerling.</p>
    @else<p class="sf-muted">Maak eerst vakken aan onder Onderwijsstructuur.</p>@endif
    <p><a class="sf-link" href="{{ route($pfx.'.education.imports',$scope+['mode'=>'subjects']) }}">Vakinschrijvingen importeren uit DKO3</a></p>
</div>
<div class="card sf-traject">
    <h2>Opleidingen en leerjaren per schooljaar</h2>
    <p>Hier koppel je een leerling aan zijn concrete opleiding en leerjaar. Meerdere trajecten binnen hetzelfde schooljaar zijn mogelijk, bijvoorbeeld <strong>4e graad én specialisatie S</strong>. Historische inschrijvingen worden niet verwijderd.</p>
    @foreach($student->schoolYears as $year)
    <div class="sf-school-year">
        <h3>{{ $year->school_year }}</h3>
        @forelse($year->programs as $enrollment)
        <form class="sf-traject-line" method="POST" action="{{ route($platform ? 'platform.students.programs.update' : 'school.students.programs.update', ($platform ? ['school_id'=>$school->id] : []) + ['enrollment'=>$enrollment->id]) }}">
            @csrf @method('PUT')
            <strong>{{ $enrollment->gradeYear?->program?->domain?->name }} / {{ $enrollment->gradeYear?->program?->name }} / {{ $enrollment->gradeYear?->option?->name ?: 'Algemeen' }} / {{ $enrollment->gradeYear?->code }}</strong>
            <select name="is_active" aria-label="Status opleiding"><option value="1" @selected($enrollment->is_active)>Ingeschreven</option><option value="0" @selected(! $enrollment->is_active)>Afgesloten</option></select>
            <button type="submit" class="btn btn-secondary">Bewaren</button>
        </form>
        @empty
        <p class="sf-muted">Nog geen opleiding/leerjaar gekoppeld aan dit schooljaar.</p>
        @endforelse
    </div>
    @endforeach
    @if($student->schoolYears->isNotEmpty() && $gradeYears->isNotEmpty())
    <form class="sf-new-traject" method="POST" action="{{ route($platform ? 'platform.students.programs.store' : 'school.students.programs.store', ($platform ? ['school_id'=>$school->id] : []) + ['student'=>$student->id]) }}">
        @csrf
        <label>Schooljaar<select name="student_school_year_id" required>@foreach($student->schoolYears as $year)<option value="{{ $year->id }}">{{ $year->school_year }}</option>@endforeach</select></label>
        <label>Opleiding, optie en leerjaar<select name="education_grade_year_id" required>
            <option value="">Kies traject</option>
            @foreach($gradeYears as $grade)<option value="{{ $grade->id }}">{{ $grade->program?->domain?->name }} / {{ $grade->program?->name }} / {{ $grade->option?->name ?: 'Algemeen' }} / {{ $grade->code }}</option>@endforeach
        </select></label>
        <button type="submit" class="btn">+ Traject koppelen</button>
    </form>
    @elseif($student->schoolYears->isEmpty())
    <p class="sf-muted">Importeer eerst het schooljaar van deze leerling via DKO3.</p>
    @else
    <p class="sf-muted">Maak eerst opleidingen en leerjaren aan via Onderwijsstructuur.</p>
    @endif
</div>
@endif
@endsection
@push('styles')<style>.sf-vak-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;border-bottom:1px solid #e8edf2;flex-wrap:wrap}.sf-vak-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.sf-vak-actions form{margin:0}.sf-delete{background:#fff;border:1px solid #edc7cc;color:#a33c46;border-radius:8px;padding:9px 12px;font:inherit;font-size:12px;font-weight:650;cursor:pointer}.sf-delete:hover{background:#fff0f0}.sf-lesson{font-size:12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap}.sf-link{color:#187f83;font-weight:650;text-decoration:none}.sf-link:hover{text-decoration:underline}.sf-status-closed{font-size:10px;font-weight:500;color:#718096;margin-left:6px}.sf-add-vak{padding:14px;background:#f6fafb;border:1px solid #e1eaef;border-radius:9px;margin:12px 0}.sf-add-vak h3{margin:0 0 12px;font-size:15px}.sf-add-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:10px;margin-bottom:10px}.sf-add-grid label{display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:650;min-width:0}.sf-add-grid select{width:100%;box-sizing:border-box}.sf-restore{font-size:11px;display:flex;align-items:center;gap:6px;color:#607488}.sf-add-vak .sf-actions{margin-top:12px}.sf-success{color:#17765a!important}.sf-quick-links{display:flex;gap:10px;flex-wrap:wrap;margin:15px 0}.sf-subject-info{display:flex;flex-direction:column;gap:3px;flex:1;min-width:180px}.sf-subject-info small{color:#60748a;font-size:11px}.sf-traject{max-width:980px;margin-top:18px}.sf-traject h2{font-size:18px;margin:0 0 8px}.sf-traject p{color:#64778b;font-size:12px;line-height:1.6}.sf-school-year{padding:10px 0;border-top:1px solid #e8edf2}.sf-school-year h3{margin:4px 0 9px;font-size:15px}.sf-traject-line,.sf-new-traject{display:flex;align-items:end;gap:12px;flex-wrap:wrap;margin:8px 0}.sf-traject-line strong{font-size:12px;flex:1}.sf-traject select{padding:10px;border:1px solid #d6e0e7;border-radius:8px;max-width:100%;background:#fff;font-size:12px}.sf-new-traject label{display:flex;flex-direction:column;gap:5px;font-size:11px;min-width:180px;flex:1}.sf-muted{color:#718096}.sf-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:17px}.sf-grid label{display:flex;flex-direction:column;gap:7px;font-size:12px;font-weight:700}.sf-grid input,.sf-grid select{padding:12px;border:1px solid #d4dfe8;border-radius:8px;font:inherit}.sf-grid small{color:#718096;font-size:10px;font-weight:400}.sf-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:25px}.sf-errors{padding:15px;background:#fff0f0;color:#9b3232;border-radius:9px;margin-bottom:15px}@media(max-width:640px){.sf-grid{grid-template-columns:1fr}}</style>@endpush

@if($student->exists && $canManageAssignments)
@push('scripts')
<script>
(()=>{
const subject=document.getElementById('sf-add-subject'),grade=document.getElementById('sf-add-grade');if(!subject||!grade)return;
const codes=@json($subjectCodes);
function update(preferred){
const cfg=codes[subject.value]||{configured:[],available:[]};
const configured=cfg.configured.filter(code=>cfg.available.includes(code)).sort();
grade.replaceChildren(new Option('Nog niet bekend',''));
for(const code of configured)grade.add(new Option(code,code));
const other=cfg.available.filter(code=>!configured.includes(code)).sort();
if(other.length){const group=document.createElement('optgroup');group.label=configured.length?'Overige domeinleerjaren':'Leerjaren van het domein';for(const code of other)group.append(new Option(code,code));grade.append(group);}
if(preferred&&[...grade.options].some(o=>o.value===preferred))grade.value=preferred;
}
subject.addEventListener('change',()=>update(''));update(@json(old('grade_code','')));
})();
</script>
@endpush
@endif
