{{-- Visual roadmap only; no evaluation routes or access to evaluation data. --}}
@php
    $evaluationNavPlatform=$evaluationNavPlatform??false;
    $evaluationNavTeaching=$evaluationNavTeaching??false;
    $evaluationNavItems=[];
    if($evaluationNavPlatform){
        $evaluationNavItems=['Evaluatieperiodes'=>'▦','Evaluatieoverzicht'=>'▤','Individuele evaluaties (ICJ)'=>'♙','Klassikale evaluaties (KCJ)'=>'▦','Opvolging en status'=>'✓','Rapporten'=>'▧','DKO3-export'=>'⇩'];
    } else {
        $evaluationNavPerson=$evaluationNavTeaching?$displayUser:auth()->user();
        $evaluationNavCanView=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'evaluations.view');
        $evaluationNavCanWrite=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'evaluations.write');
        $evaluationNavCanPublish=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'evaluations.publish');
        $evaluationNavCanReport=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'reports.view');
        $evaluationNavCanExport=\App\Support\SchoolAccess::allows($evaluationNavPerson,$school,'reports.export');
        $evaluationNavAdmin=!$evaluationNavTeaching && ($schoolCanManageSettings || $evaluationNavCanPublish);
        if($evaluationNavAdmin)$evaluationNavItems['Evaluatieperiodes']='▦';
        if($evaluationNavCanView)$evaluationNavItems[$evaluationNavAdmin?'Evaluatieoverzicht':'Mijn evaluaties']='▤';
        if($evaluationNavCanWrite){
            $evaluationNavItems['Individuele evaluaties (ICJ)']='♙';
            $evaluationNavItems['Klassikale evaluaties (KCJ)']='▦';
        }
        if($evaluationNavAdmin || $evaluationNavCanWrite)$evaluationNavItems[$evaluationNavAdmin?'Opvolging en status':'In te dienen evaluaties']='✓';
        if($evaluationNavCanReport)$evaluationNavItems['Rapporten']='▧';
        if(!$evaluationNavTeaching && $evaluationNavCanExport)$evaluationNavItems['DKO3-export']='⇩';
    }
@endphp
@if($evaluationNavItems)
    <x-nav-section label="Evaluaties" icon="✧" section="evaluations">
    @foreach($evaluationNavItems as $evaluationLabel=>$evaluationIcon)
        @if($evaluationNavPlatform)
            <span class="nav-item disabled" aria-disabled="true" title="{{ $evaluationLabel }} — Nog niet beschikbaar"><span class="nav-icon" aria-hidden="true">{{ $evaluationIcon }}</span><span class="nav-text">{{ $evaluationLabel }}</span></span>
        @else
            <span class="nav-disabled" aria-disabled="true" title="{{ $evaluationLabel }} — Nog niet beschikbaar"><span class="nav-icon" aria-hidden="true">{{ $evaluationIcon }}</span> {{ $evaluationLabel }}</span>
        @endif
    @endforeach
    </x-nav-section>
@endif
