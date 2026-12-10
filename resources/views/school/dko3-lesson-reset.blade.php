@extends($layout)
@section('title','Lesgegevens resetten')
@section('page-title','DKO3-import')
@section('content')
<div class="page-header"><h1>Lesgegevens resetten</h1><p>{{ $school->name }} · Alleen voor een bewuste propere herimport</p></div>
<div class="card" style="max-width:900px">
    <a class="btn btn-secondary" href="{{ route($prefix.'.education.wizard.index',$scope) }}">Terug naar DKO3-lessenimport</a>
    <form method="GET" action="{{ route($prefix.'.data-quality.reset',$scope) }}" style="display:flex;gap:12px;align-items:end;margin:16px 0;flex-wrap:wrap">
        @foreach($scope as $field=>$value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
        <label>Schooljaar<select name="school_year">@foreach($years as $choice)<option @selected($choice===$year)>{{ $choice }}</option>@endforeach</select></label><button class="btn btn-secondary">Controleren</button>
    </form>
    @foreach($errors->all() as $error)<p style="color:#a33c46">{{ $error }}</p>@endforeach
    @if($preview)
    <p>Deze actie verwijdert uitsluitend de onderstaande lesgegevens voor <strong>{{ $school->name }} · {{ $year }}</strong>. Leerlingen, personeelsleden, domeinen, schooljaar- en domeininschrijvingen, trajecten, vakken, leerjaren, locaties, evaluatievormen en leerdoelen blijven behouden.</p>
    <table style="width:100%;border-collapse:collapse;font-size:13px">
    @foreach(['student_subject_enrollments'=>'Vakinschrijvingen','student_subject_assignments'=>'Vaktoewijzingen','student_subject_assignment_events'=>'Historiek van deze vaktoewijzingen','lesson_groups'=>'Lesgroepen','lesson_group_members'=>'Groepsleden','dko3_lessons'=>'DKO3-lessen / roosters','dko3_lesson_assignments'=>'DKO3-leskoppelingen','lesson_group_source_aliases'=>'Gezamenlijke bronleskoppelingen','drafts'=>'Open importconcepten (annuleren)'] as $field=>$label)
        <tr><td style="padding:9px;border-bottom:1px solid #e5edf2">{{ $label }}</td><td style="padding:9px;border-bottom:1px solid #e5edf2;text-align:right;font-weight:650">{{ $preview['counts'][$field] }}</td></tr>
    @endforeach
    </table>
    @foreach($preview['blockers'] as $blocker)<p style="color:#a33c46">{{ $blocker }}</p>@endforeach
    @if(!$preview['blockers'])
    <form method="POST" action="{{ route($prefix.'.data-quality.reset.execute',$scope) }}" style="display:grid;gap:12px;margin-top:16px">
        @csrf @foreach($params as $field=>$value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
        <input type="hidden" name="hash" value="{{ $preview['hash'] }}">
        <p style="color:#a33c46"><strong>Onomkeerbare actie.</strong> Maak eerst een gecontroleerde databankback-up. Dit scherm maakt zelf geen back-up.</p>
        <label><input type="checkbox" name="backup" value="1" required> Ik heb een actuele, herstelbare back-up gecontroleerd.</label>
        <label>Typ RESET ter bevestiging<input name="confirm" required pattern="RESET" autocomplete="off"></label>
        <button class="btn" type="submit" style="background:#a33c46;color:white;justify-self:start">Lesgegevens definitief resetten</button>
    </form>
    @endif
    @else<p>Geen schooljaargegevens beschikbaar.</p>@endif
</div>
@endsection
