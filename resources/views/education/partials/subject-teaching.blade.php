@php
    $teachingRows=$subjectLocations->get($subject->id,collect());
    $byLocation=$teachingRows->groupBy('location_id');
    $teacherCount=$teachingRows->pluck('teacher_id')->unique()->count();
    $assignmentRoute=$platform?'platform.assignments.index':'school.assignments.index';
    $assignmentParams=($platform?['school_id'=>$school->id]:[])+['subject_id'=>$subject->id,'school_year'=>$locationYear,'status'=>'active'];
@endphp
<td class="ec-subject-locations" data-label="Vestigingsplaatsen en leerkrachten">
    @if($teachingRows->isEmpty())
        <span class="ec-muted">Nog niet gekend</span>
    @else
        <div class="ec-teaching-summary">
            @if($canViewAssignments)
                <a href="{{ route($assignmentRoute,$assignmentParams) }}">{{ $byLocation->count() }} {{ $byLocation->count()===1?'vestiging':'vestigingen' }} · {{ $teacherCount }} {{ $teacherCount===1?'leerkracht':'leerkrachten' }}</a>
            @else
                {{ $byLocation->count() }} {{ $byLocation->count()===1?'vestiging':'vestigingen' }} · {{ $teacherCount }} {{ $teacherCount===1?'leerkracht':'leerkrachten' }}
            @endif
        </div>
        @if($teachingRows->count()>1)
            <details class="ec-teaching-details"><summary>Bekijk alle combinaties</summary>
        @endif
        @foreach($byLocation as $locationId=>$rows)
            <div class="ec-teaching-group">
                <span class="ec-teaching-place">
                    @if($canViewAssignments)<a href="{{ route($assignmentRoute,$assignmentParams+['location_id'=>$locationId]) }}">{{ $rows->first()->name }}</a>
                    @else{{ $rows->first()->name }}@endif
                </span>
                @foreach($rows as $teachingRow)
                    <div>
                        @if($canViewAssignments)
                            <a class="ec-teacher-link" href="{{ route($assignmentRoute,$assignmentParams+['location_id'=>$locationId,'teacher_id'=>$teachingRow->teacher_id]) }}">{{ trim($teachingRow->last_name.', '.$teachingRow->first_name,', ') }}</a>
                            <span class="ec-teacher-count">({{ $teachingRow->assignments }})</span>
                        @else
                            <span class="ec-teacher-name">{{ trim($teachingRow->last_name.', '.$teachingRow->first_name,', ') }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
        @if($teachingRows->count()>1)</details>@endif
    @endif
</td>
