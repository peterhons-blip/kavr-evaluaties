@extends($layout)
@section('title','Vaktoewijzing')
@section('page-title','Vaktoewijzingen')
@section('content')
@php
    $params=$platform?['school_id'=>$school->id]:[];
    $creating=!$row || $duplicate || $row->ended_at;
    $title=$creating?($row?($row->ended_at?'Beëindigde toewijzing':'Vaktoewijzing dupliceren'):'Vaktoewijzing toevoegen'):'Vaktoewijzing bewerken';
@endphp
<div class="page-header"><h1>{{ $title }}</h1><p>{{ $school->name }} · Leerling, vak, leerkracht en vestiging</p></div>
@if($errors->any())<div class="card af-alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="card af-card">
    @if($row)
        <h2>{{ $row->student_last }}, {{ $row->student_first }}</h2>
        <p>{{ $row->school_year }} · {{ $row->domain_name }} · {{ $row->subject_name }} · {{ $row->grade_code }}</p>
        <p>{{ $row->teacher_last }}, {{ $row->teacher_first }} · {{ $row->location_name }}</p>
        @if($row->ended_at)<p class="af-warning">Beëindigd op {{ \Illuminate\Support\Carbon::parse($row->ended_at)->timezone(config('app.timezone'))->format('d/m/Y H:i') }}. De oorspronkelijke koppeling blijft bewaard.</p>@endif
    @endif
    @if($row && $row->evaluation_type==='icj' && \App\Support\TeachingDelegations::canManage(auth()->user(),$school,$platform))
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0">
            @if(!$creating && \App\Support\TeachingAssignments::active(\App\Support\TeachingAssignments::base($school))->where('a.id',$row->id)->exists())
                <a class="btn btn-secondary" href="{{ route(($platform?'platform':'school').'.delegations.create',$params+['school_year'=>$row->school_year,'assignment_id'=>$row->id]) }}">Vervanging / co-teaching</a>
            @endif
            <a class="btn btn-secondary" href="{{ route(($platform?'platform':'school').'.delegations.index',$params+['school_year'=>$row->school_year,'assignment_id'=>$row->id]) }}">Leskoppelingen bekijken</a>
        </div>
    @endif
    <form method="POST" action="{{ route($prefix.($creating?'store':'update'),$params+($creating?[]:['assignment'=>$row->id])) }}">
        @csrf
        @if(!$creating)@method('PUT')@endif
        <div class="af-fields">
            @if($creating)
            <label>Leerling en schooljaar
                <select required name="student_school_year_id"><option value="">Kies een leerling en schooljaar</option>
                    @foreach($students as $student)<option value="{{ $student->id }}" @selected((string)old('student_school_year_id',$row?->student_school_year_id)===(string)$student->id)>{{ $student->school_year }} · {{ $student->last_name }}, {{ $student->first_name }} ({{ $student->dko3_stamnummer }})</option>@endforeach
                </select>
            </label>
            @endif
            <label>Vak
                <select name="subject_id" required><option value="">Kies vak</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected((string)old('subject_id',$row?->subject_id)===(string)$subject->id)>{{ $subject->domain->name }} · {{ $subject->name }}{{ $subject->discipline?' · '.$subject->discipline:'' }} · {{ strtoupper($subject->evaluation_type) }}</option>@endforeach</select>
            </label>
            <label>Graad / leerjaar<input required name="grade_code" pattern="[1-4CS]\.[1-9]" maxlength="3" placeholder="Bijv. 2.1 of S.1" value="{{ old('grade_code',$row?->grade_code) }}"></label>
            <label>Leerkracht<select name="teacher_id" required><option value="">Kies leerkracht</option>@foreach($teachers as $teacher)<option value="{{ $teacher->id }}" @selected((string)old('teacher_id',$row?->teacher_user_id)===(string)$teacher->id)>{{ $teacher->last_name }}, {{ $teacher->first_name }}</option>@endforeach</select></label>
            <label>Vestiging<select name="location_id" required><option value="">Kies vestiging</option>@foreach($locations as $location)<option value="{{ $location->id }}" @selected((string)old('location_id',$row?->school_location_id)===(string)$location->id)>{{ $location->name }}</option>@endforeach</select></label>
        </div>
        <p>Alleen actieve stamgegevens worden aangeboden. Leerling en schooljaar kunnen bij een bestaande toewijzing niet gewijzigd worden; maak daarvoor een nieuwe aan.</p>
        @unless($creating)<p>Bij een wijziging wordt de oorspronkelijke toewijzing beëindigd en een nieuwe koppeling opgeslagen. Andere vaktoewijzingen van deze leerling worden niet aangepast. Bij een KCJ-wijziging wordt een eventueel oud groepslidmaatschap beëindigd; controleer daarna de groepsindeling van de nieuwe toewijzing.</p>@endunless
        <label class="af-check"><input type="checkbox" name="restore_ended" value="1" @checked(old('restore_ended'))> Als deze combinatie eerder beëindigd is, mag ze bewust opnieuw geactiveerd worden.</label>
        <label class="af-check"><input type="checkbox" name="confirm" value="1" required> Ik bevestig deze koppeling en de eventuele wijziging.</label>
        <div class="af-actions"><a class="btn btn-secondary" href="{{ route($prefix.'index',$params) }}">Terug</a><button type="submit" class="btn">{{ $creating?'Opslaan':'Wijzigingen opslaan' }}</button></div>
    </form>
    @if($row && !$row->ended_at && !$duplicate)
        <hr>
        <form method="POST" action="{{ route($prefix.'bulk',$params) }}" onsubmit="return confirm('Deze toewijzing beëindigen? De historiek blijft behouden.')">
            @csrf<input type="hidden" name="assignment_ids[]" value="{{ $row->id }}"><input type="hidden" name="action" value="end"><input type="hidden" name="confirm" value="1">
            <button type="submit" class="btn btn-secondary">Toewijzing beëindigen</button>
        </form>
    @endif
</div>
@if($row)
<div class="card af-card">
    <h2>Wijzigingshistoriek</h2>
    <p>Toewijzing #{{ $row->id }}. De historiek registreert de beheeracties vanaf de invoering van deze module.</p>
    @forelse($events as $event)
        <div class="af-event">
            <strong>{{ ['created'=>'Toegevoegd','replacement'=>'Nieuwe koppeling na wijziging','replaced'=>'Beëindigd door wijziging','ended'=>'Beëindigd','restored'=>'Opnieuw geactiveerd'][$event->action]??$event->action }}</strong>
            <small>{{ \Illuminate\Support\Carbon::parse($event->created_at)->timezone(config('app.timezone'))->format('d/m/Y H:i') }} · {{ $event->actor_name??'Onbekend' }}</small>
            @if($event->related_assignment_id)<a href="{{ route($prefix.'edit',$params+['assignment'=>$event->related_assignment_id]) }}">Gerelateerde toewijzing #{{ $event->related_assignment_id }}</a>@endif
        </div>
    @empty<p>Nog geen manuele wijzigingshistoriek.</p>@endforelse
</div>
@endif
@endsection
@push('styles')
<style>
.af-card{margin-bottom:15px;max-width:1000px}.af-card h2{font-size:17px;margin:0 0 9px}.af-card p,.af-card small{font-size:12px;color:#607588;line-height:1.55}.af-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;margin:16px 0}.af-fields label{display:flex;flex-direction:column;gap:6px;color:#475d73;font-size:12px;font-weight:600}.af-fields input,.af-fields select{box-sizing:border-box;width:100%;min-width:0;border:1px solid #cddbe4;border-radius:8px;padding:10px;font:inherit;background:#fff;color:#17364a}.af-check{display:flex;align-items:flex-start;gap:8px;font-size:12px;margin:12px 0;color:#475d73}.af-check input{flex-shrink:0}.af-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:16px}.af-card hr{border:0;border-top:1px solid #e0e9ed;margin:16px 0}.af-event{border-top:1px solid #e0e9ed;padding:10px 0;display:grid;gap:4px;font-size:12px}.af-event a{color:#187f83}.af-warning,.af-alert{color:#a56c17!important}
</style>
@endpush
