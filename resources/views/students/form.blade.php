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
  <a class="btn btn-secondary" href="#sf-vakinschrijvingen">Vakken bekijken en beheren</a>
  <a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id'=>$school->id] : []) + ['mode'=>'subjects']) }}">Vakinschrijvingen importeren uit DKO3</a>
</div>
<div class="card sf-traject" id="sf-vakinschrijvingen">
    <h2>Vakken en lesgegevens per schooljaar</h2>
    <p>Hier zie je welke vakken de leerling volgt en welke leerkracht of vestigingsplaats via DKO3 gekoppeld is. Een vak kun je handmatig toevoegen of afsluiten zonder de historische inschrijving te verwijderen.</p>
    @foreach($student->schoolYears as $year)
    <div class="sf-school-year">
      <h3>{{ $year->school_year }}</h3>
      @forelse($year->subjects as $enrollment)
      <form class="sf-traject-line" method="POST" action="{{ route($platform ? 'platform.students.subjects.update' : 'school.students.subjects.update', ($platform ? ['school_id'=>$school->id] : []) + ['enrollment'=>$enrollment->id]) }}">
        @csrf @method('PUT')
        <div class="sf-subject-info">
          <strong>{{ $enrollment->subject?->name ?: 'Onbekend vak' }}@if($enrollment->subject?->discipline) — {{ $enrollment->subject->discipline }}@endif</strong>
          <small>{{ $enrollment->subject?->domain?->name ?? 'Domein onbekend' }}@if($enrollment->grade) · {{ $enrollment->grade }}@endif</small>
          @foreach($enrollment->assignments as $assignment)
            <small>Leerkracht: {{ $assignment->teacher?->full_name ?? 'Niet gekoppeld' }} · Vestiging: {{ $assignment->location?->name ?? 'Niet gekoppeld' }} · {{ $assignment->grade_code }} @if($assignment->ended_at) · Beëindigd @endif</small>
          @endforeach
        </div>
        <select name="is_active" aria-label="Status van vakinschrijving"><option value="1" @selected($enrollment->is_active)>Ingeschreven</option><option value="0" @selected(! $enrollment->is_active)>Afgesloten</option></select>
        <button type="submit" class="btn btn-secondary">Bewaren</button>
      </form>
      @empty
      <p class="sf-muted">Nog geen vakinschrijvingen gekoppeld voor dit schooljaar.</p>
      @endforelse
    </div>
    @endforeach
    @if($student->schoolYears->isNotEmpty() && $subjects->isNotEmpty())
    <form class="sf-new-traject" method="POST" action="{{ route($platform ? 'platform.students.subjects.store' : 'school.students.subjects.store', ($platform ? ['school_id'=>$school->id] : []) + ['student'=>$student->id]) }}">
      @csrf
      <label>Schooljaar<select name="student_school_year_id" required>@foreach($student->schoolYears as $year)<option value="{{ $year->id }}">{{ $year->school_year }}</option>@endforeach</select></label>
      <label>Vak<select name="education_subject_id" required><option value="">Kies vak</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }}@if($subject->discipline) — {{ $subject->discipline }}@endif ({{ $subject->domain?->name }})</option>@endforeach</select></label>
      <button type="submit" class="btn">+ Vak koppelen</button>
    </form>
    @elseif($student->schoolYears->isEmpty())
    <p class="sf-muted">Importeer eerst een schooljaar via Leerlingen → Importeren uit DKO3.</p>
    @else
    <p class="sf-muted">Maak eerst vakken aan onder Domeinen en vakken.</p>
    @endif
    <p><a href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id'=>$school->id] : []) + ['mode'=>'subjects']) }}">Meerdere vakinschrijvingen, leerkrachten en vestigingen importeren uit DKO3</a></p>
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
@push('styles')<style>.sf-quick-links{display:flex;gap:10px;flex-wrap:wrap;margin:15px 0}.sf-subject-info{display:flex;flex-direction:column;gap:3px;flex:1;min-width:180px}.sf-subject-info small{color:#60748a;font-size:11px}.sf-traject{max-width:980px;margin-top:18px}.sf-traject h2{font-size:18px;margin:0 0 8px}.sf-traject p{color:#64778b;font-size:12px;line-height:1.6}.sf-school-year{padding:10px 0;border-top:1px solid #e8edf2}.sf-school-year h3{margin:4px 0 9px;font-size:15px}.sf-traject-line,.sf-new-traject{display:flex;align-items:end;gap:12px;flex-wrap:wrap;margin:8px 0}.sf-traject-line strong{font-size:12px;flex:1}.sf-traject select{padding:10px;border:1px solid #d6e0e7;border-radius:8px;max-width:100%;background:#fff;font-size:12px}.sf-new-traject label{display:flex;flex-direction:column;gap:5px;font-size:11px;min-width:180px;flex:1}.sf-muted{color:#718096}.sf-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:17px}.sf-grid label{display:flex;flex-direction:column;gap:7px;font-size:12px;font-weight:700}.sf-grid input,.sf-grid select{padding:12px;border:1px solid #d4dfe8;border-radius:8px;font:inherit}.sf-grid small{color:#718096;font-size:10px;font-weight:400}.sf-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:25px}.sf-errors{padding:15px;background:#fff0f0;color:#9b3232;border-radius:9px;margin-bottom:15px}@media(max-width:640px){.sf-grid{grid-template-columns:1fr}}</style>@endpush
