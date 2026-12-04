@extends($layout)
@section('title','Lesopdracht')
@section('page-title','Lesopdracht')
@section('content')
<div class="page-header"><h1>Lesopdracht</h1><p>{{ $person->full_name ?: $person->name }} · Kies een academie</p></div>
<div class="card">
    <p>Lesopdrachten zijn schoolgebonden. Kies de academie waarvan je de lesopdracht wilt raadplegen.</p>
    @foreach($schools as $school)
        <p><a class="btn btn-secondary" href="{{ route('platform.staff-teaching.show',['user'=>$person->id,'school_id'=>$school->id]) }}">{{ $school->name }}{{ $school->is_active?'':' (inactief)' }}</a></p>
    @endforeach
    <a class="btn btn-secondary" href="{{ route('platform.users.index') }}">Terug naar personeelsleden</a>
</div>
@endsection
