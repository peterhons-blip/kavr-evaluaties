@extends($layout)
@section('title','Lesgroep toevoegen')
@section('page-title','Lesgroepen')
@section('content')
<div class="page-header"><h1>Lesgroep toevoegen</h1><p>{{ $school->name }} · Maak een echte groep aan en bevestig daarna de leerlingen.</p></div>
@if($errors->any())<div class="card lg-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="card lg-card">
    <form method="POST" action="{{ route($prefix.'store',$params) }}">
        @csrf
        <div class="lg-fields">
            <label>Groepsnaam<input name="name" required maxlength="150" value="{{ old('name',request('name')) }}" placeholder="Bijv. Muziekatelier – groep A"></label>
            <label>Schooljaar<input name="school_year" required pattern="20[0-9]{2}-20[0-9]{2}" value="{{ old('school_year',request('school_year')?:$years->first()) }}" placeholder="2026-2027"></label>
            <label>Vak (KCJ)<select name="education_subject_id" required><option value="">Kies vak</option>@foreach($subjects as $v)<option value="{{ $v->id }}" @selected((string)old('education_subject_id',request('education_subject_id'))===(string)$v->id)>{{ $v->domain->name }} · {{ $v->name }}</option>@endforeach</select></label>
            <label>Leerkracht<select name="teacher_user_id" required><option value="">Kies leerkracht</option>@foreach($teachers as $v)<option value="{{ $v->id }}" @selected((string)old('teacher_user_id',request('teacher_user_id'))===(string)$v->id)>{{ $v->last_name }}, {{ $v->first_name }}</option>@endforeach</select></label>
            <label>Vestiging<select name="school_location_id" required><option value="">Kies vestiging</option>@foreach($locations as $v)<option value="{{ $v->id }}" @selected((string)old('school_location_id',request('school_location_id'))===(string)$v->id)>{{ $v->name }}</option>@endforeach</select></label>
            <label>Lesdag (optioneel)<select name="weekday"><option value="">Niet ingevuld</option>@foreach([1=>'Maandag',2=>'Dinsdag',3=>'Woensdag',4=>'Donderdag',5=>'Vrijdag',6=>'Zaterdag',7=>'Zondag'] as $value=>$label)<option value="{{ $value }}" @selected((string)old('weekday')===(string)$value)>{{ $label }}</option>@endforeach</select></label>
            <label>Van<input type="time" name="starts_at" value="{{ old('starts_at') }}"></label>
            <label>Tot<input type="time" name="ends_at" value="{{ old('ends_at') }}"></label>
        </div>
        <p>De groep wordt leeg aangemaakt. Alleen passende actieve vaktoewijzingen kunnen vervolgens worden geselecteerd. Een lesgroep kan meerdere graden bevatten.</p>
        <div class="lg-actions"><a class="btn btn-secondary" href="{{ route($prefix.'index',$params) }}">Terug</a><button class="btn" type="submit">Aanmaken en leerlingen kiezen</button></div>
    </form>
</div>
@include('students.lesson-group-styles')
@endsection
