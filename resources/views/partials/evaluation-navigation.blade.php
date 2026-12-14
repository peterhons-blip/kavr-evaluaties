{{-- Evaluation roadmap: only the existing goals library is live. --}}
@php
    $evaluationNavPlatform=$evaluationNavPlatform??false;
    $evaluationNavTeaching=$evaluationNavTeaching??false;
    $evaluationNavItems=[];
    $evaluationNavSettings=[];
    $evaluationNavCanGoals=false;
    $evaluationNavPrefix=$evaluationNavPlatform?'platform':'school';
    if($evaluationNavPlatform){
        $evaluationNavItems=['Overzicht'=>'▤','Evaluaties'=>'✧','Leerdoelopvolging'=>'✓','Evaluatierapporten'=>'▧','DKO3-export'=>'⇩'];
        $evaluationNavSettings=['Evaluatieperiodes'=>'▦'];
        $evaluationNavCanGoals=true;
    } else {
        $evaluationNavPerson=$evaluationNavTeaching?$displayUser:auth()->user();
        $evaluationNavCanView=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'evaluations.view');
        $evaluationNavCanWrite=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'evaluations.write');
        $evaluationNavCanPublish=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'evaluations.publish');
        $evaluationNavCanReport=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'reports.view');
        $evaluationNavCanExport=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'reports.export');
        $evaluationNavAdmin=!$evaluationNavTeaching && ($schoolCanManageSettings || $evaluationNavCanPublish);
        $evaluationNavCanGoals=!$evaluationNavTeaching && (\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'groups.view') || \App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'school.settings'));
        if($evaluationNavCanView)$evaluationNavItems['Overzicht']='▤';
        if($evaluationNavCanView || $evaluationNavCanWrite)$evaluationNavItems[$evaluationNavTeaching?'Mijn evaluaties':'Evaluaties']='✧';
        if($evaluationNavAdmin || $evaluationNavCanWrite || $evaluationNavCanView)$evaluationNavItems['Leerdoelopvolging']='✓';
        if($evaluationNavCanReport)$evaluationNavItems['Evaluatierapporten']='▧';
        if(!$evaluationNavTeaching && $evaluationNavCanExport)$evaluationNavItems['DKO3-export']='⇩';
        if($evaluationNavAdmin)$evaluationNavSettings['Evaluatieperiodes']='▦';
    }
    $evaluationNavActive=$evaluationNavCanGoals && request()->routeIs($evaluationNavPrefix.'.education.goals*',$evaluationNavPrefix.'.education.competencies.*');
    $evaluationNavDisabledClass=$evaluationNavPlatform?'nav-item disabled':'nav-disabled';
@endphp
@if($evaluationNavItems || $evaluationNavSettings || $evaluationNavCanGoals)
    <x-nav-section label="Leerlingvolgsysteem" icon="✧" section="evaluations" :active="$evaluationNavActive">
    @foreach($evaluationNavItems as $evaluationLabel=>$evaluationIcon)
        <span class="{{ $evaluationNavDisabledClass }}" aria-disabled="true" title="{{ $evaluationLabel }} — Nog niet beschikbaar"><span class="nav-icon" aria-hidden="true">{{ $evaluationIcon }}</span><span class="nav-text">{{ $evaluationLabel }}</span></span>
    @endforeach
    @if($evaluationNavSettings || $evaluationNavCanGoals)
        <div class="nav-subheading">Instellingen</div>
        @foreach($evaluationNavSettings as $evaluationLabel=>$evaluationIcon)
            <span class="{{ $evaluationNavDisabledClass }}" aria-disabled="true" title="{{ $evaluationLabel }} — Nog niet beschikbaar"><span class="nav-icon" aria-hidden="true">{{ $evaluationIcon }}</span><span class="nav-text">{{ $evaluationLabel }}</span></span>
        @endforeach
        @if($evaluationNavCanGoals)
            <a href="{{ route($evaluationNavPrefix.'.education.goals',$evaluationNavPlatform?['school_id'=>request('school_id')]:[]) }}"
               class="{{ $evaluationNavPlatform?'nav-item':'nav-link' }} {{ $evaluationNavActive?'active':'' }}" @if($evaluationNavActive) aria-current="page" @endif>
                <span class="nav-icon" aria-hidden="true">◎</span><span class="nav-text">Kerncompetenties en leerdoelen</span>
            </a>
        @endif
    @endif
    </x-nav-section>
@endif
