@extends('layouts.school')
@section('title','Dashboard')
@section('page-title','Schooldashboard')
@section('content')
@php
    $fmt=fn($n)=>number_format((int)$n,0,',','.');
    $year=$education['year']??'';
    $yearParams=$year?['school_year'=>$year]:[];
    $canOpenPupils=$canViewStudents && \App\Support\SchoolAccess::allows(auth()->user(),$school,'students.view');
@endphp
<div class="ad-hero">
    <img src="{{ asset('images/branding/artelynx-lynx.webp') }}" alt="" aria-hidden="true">
    <div><div class="ad-eyebrow">Schoolbeheer · {{ $school->name }}</div>
        <h1>Welkom, {{ auth()->user()->first_name ?: auth()->user()->name }}!</h1>
        <p>Een overzicht van je academie, het onderwijsaanbod en de gegevens die nog aandacht vragen.</p>
    </div>
    @if($canManageEducation)<a class="ad-link" href="{{ route('school.data-quality.index',$yearParams) }}">✓ Gegevenscontrole openen</a>@endif
</div>
<div class="ad-section"><h2>Jouw academie in cijfers</h2><small>Actuele stamgegevens</small></div>
<div class="ad-metrics">
    @if($canViewStudents)<a class="ad-metric" @if($canOpenPupils) href="{{ route('school.students.index',['status'=>'active']) }}" @endif><small>Leerlingendossiers</small><strong>{{ $fmt($school->students_count) }}</strong><span>Actieve leerlingen</span><small>Alle geregistreerde dossiers</small></a>@endif
    @if($canViewUsers)<a class="ad-metric" href="{{ route('school.members.index') }}"><small>Personeel</small><strong>{{ $fmt($activeMembers) }}</strong><span>Actieve personeelsleden</span><small>{{ $fmt($school->users_count) }} zichtbare schoolkoppelingen</small></a>@endif
    <a class="ad-metric" @if($canManageSettings) href="{{ route('school.locations.index') }}" @endif><small>Locaties</small><strong>{{ $fmt($school->locations_count) }}</strong><span>Vestigingsplaatsen</span><small>Alle geregistreerde locaties</small></a>
    @if($catalog)
        <a class="ad-metric" href="{{ route('school.education.index',['view'=>'subjects','status'=>'active']) }}"><small>Onderwijsaanbod</small><strong>{{ $fmt($catalog['subjects']) }}</strong><span>Actieve vakken</span><small>Unieke catalogusvakken</small></a>
        <a class="ad-metric" href="{{ route('school.education.goals',['status'=>'active']) }}"><small>Doelenbibliotheek</small><strong>{{ $fmt($catalog['goals']) }}</strong><span>Actieve leerdoelen</span><small>Met actieve kerncompetentie</small></a>
    @endif
</div>
@if($education)
<div class="ad-section"><h2>Onderwijs in {{ $year?:'het schooljaar' }}</h2><small>{{ $year?'Meest recent geregistreerde schooljaar':'Nog geen schooljaargegevens' }}</small></div>
@if($year)
<div class="ad-metrics">
    <a class="ad-metric" href="{{ route('school.data-quality.index',$yearParams) }}"><small>Ingeschreven</small><strong>{{ $fmt($education['enrolled']) }}</strong><span>Actieve leerlingen</span><small>{{ $fmt($education['students']) }} met actieve toewijzing</small></a>
    <a class="ad-metric" href="{{ route('school.assignments.index',$yearParams+['status'=>'active']) }}"><small>Lesgegevens</small><strong>{{ $fmt($education['assignments']) }}</strong><span>Actieve vaktoewijzingen</span><small>ICJ en KCJ</small></a>
    <a class="ad-metric" href="{{ route('school.assignments.index',$yearParams+['status'=>'active']) }}"><small>Lesopdrachten</small><strong>{{ $fmt($education['teachers']) }}</strong><span>Lesgevende personeelsleden</span><small>Met actieve vaktoewijzing</small></a>
    <a class="ad-metric" href="{{ route('school.lesson-groups.index',$yearParams) }}"><small>Klassikaal</small><strong>{{ $fmt($education['groups']) }}</strong><span>Lesgroepen</span><small>Niet-gearchiveerd</small></a>
</div>
<div class="ad-grid">
    <section class="ad-panel">
        <div class="ad-head"><h2>DKO3-lessen en roosters</h2><a class="ad-link" href="{{ route('school.education.wizard.index') }}">Importhistoriek ›</a></div>
        <div class="ad-row"><div>Unieke actieve DKO3-bronlessen<small>Bron-ID's blijven afzonderlijk bij co-teaching</small></div><strong>{{ $fmt($education['source_lessons']) }}</strong></div>
        <div class="ad-row"><div>Vaktoewijzingen met vermeld lesmoment</div><strong>{{ $fmt($education['scheduled_assignments']) }} / {{ $fmt($education['assignments']) }}</strong></div>
        <div class="ad-bar"><span style="width:{{ 100*$education['scheduled_assignments']/max(1,$education['assignments']) }}%"></span></div>
        <div class="ad-row"><div>Actieve vaktoewijzingen zonder bronles</div><strong>{{ $fmt($education['assignments']-$education['source_assignments']) }}</strong></div>
        <div class="ad-row"><div>Lesgroepen met gezamenlijke bronlessen</div><strong>{{ $fmt($education['co_teaching_groups']) }}</strong></div>
        <div class="ad-row"><div>Laatste afgeronde lessenimport</div><strong>{{ $education['last_import']?\Illuminate\Support\Carbon::parse($education['last_import'])->format('d/m/Y H:i'):'Nog geen' }}</strong></div>
        <p>Een gekoppelde bronles kan een complex of niet-wekelijks lesmoment bevatten.</p>
    </section>
    <section class="ad-panel">
        <div class="ad-head"><h2>Lesmomenten per weekdag</h2></div>
        @foreach(['Maandag','Dinsdag','Woensdag','Donderdag','Vrijdag','Zaterdag','Zondag'] as $index=>$day)
            <div class="ad-row"><div>{{ $day }}</div><strong>{{ $fmt($education['weekdays'][$index+1]) }}</strong></div>
            <div class="ad-bar"><span style="width:{{ 100*$education['weekdays'][$index+1]/max(1,max($education['weekdays'])) }}%"></span></div>
        @endforeach
        <p>{{ $fmt($education['other_lessons']) }} bronlessen met een complex, onbekend of niet-wekelijks moment. Grafiek telt bronles-ID's, niet leerlingen of lesuren.</p>
    </section>
    <section class="ad-panel">
        <div class="ad-head"><h2>Snelle gegevenscontrole</h2><a class="ad-link" href="{{ route('school.data-quality.index',$yearParams) }}">Alle controles ›</a></div>
        @foreach([
            ['no_assignment','Leerlingen zonder actieve vaktoewijzing','warning'],
            ['ungrouped','KCJ-toewijzingen nog in te delen','warning'],
            ['empty_groups','Lesgroepen zonder actieve leden','warning'],
            ['attention','Vaktoewijzingen met ongeldige koppelingen','error']
        ] as [$key,$label,$level])
            <a class="ad-row" href="{{ $key==='attention'?route('school.assignments.index',$yearParams+['status'=>'attention']):route('school.data-quality.index',$yearParams+['check'=>$key]).'#dq-details' }}">
                <div>{{ $label }}</div><strong class="{{ !$education[$key]?'ad-good':($level==='error'?'ad-bad':'ad-warn') }}">{{ $fmt($education[$key]) }} ›</strong>
            </a>
        @endforeach
        <p>Vier snelle controles. Voor graden, leerdoelen en groepslidmaatschappen open je de volledige gegevenscontrole.</p>
    </section>
    <section class="ad-panel">
        <div class="ad-head"><h2>Individueel en klassikaal</h2><a class="ad-link" href="{{ route('school.assignments.index',$yearParams+['status'=>'active']) }}">Vaktoewijzingen ›</a></div>
        @php $total=max(1,$education['icj']+$education['kcj']); @endphp
        <div class="ad-split" aria-hidden="true"><span style="width:{{ 100*$education['icj']/$total }}%"></span><span style="width:{{ 100*$education['kcj']/$total }}%"></span></div>
        <a class="ad-row" href="{{ route('school.assignments.index',$yearParams+['type'=>'icj','status'=>'active']) }}"><div>ICJ · Individueel</div><strong>{{ $fmt($education['icj']) }}</strong></a>
        <a class="ad-row" href="{{ route('school.assignments.index',$yearParams+['type'=>'kcj','status'=>'active']) }}"><div>KCJ · Klassikaal</div><strong>{{ $fmt($education['kcj']) }}</strong></a>
        <p>Aantal actieve vaktoewijzingen, niet het aantal unieke leerlingen.</p>
    </section>
    <section class="ad-panel">
        <div class="ad-head"><h2>Leerlingen per domein</h2></div>
        <div class="ad-bars">
            @forelse($education['domains'] as $d)
                <a class="ad-row" href="{{ route('school.assignments.index',$yearParams+['domain_id'=>$d->id,'status'=>'active']) }}"><div>{{ $d->name }}<small>{{ $fmt($d->assignments) }} toewijzingen</small></div><strong>{{ $fmt($d->students) }}</strong></a>
                <div class="ad-bar" aria-hidden="true"><span style="width:{{ 100*$d->students/max(1,$education['students']) }}%"></span></div>
            @empty<p class="ad-empty">Nog geen actieve vaktoewijzingen.</p>@endforelse
        </div><p>Unieke leerlingen met actieve toewijzing per domein. Leerlingen kunnen in meerdere domeinen voorkomen.</p>
    </section>
    <section class="ad-panel">
        <div class="ad-head"><h2>Leerlingen per vestiging</h2>@if($canManageSettings)<a class="ad-link" href="{{ route('school.locations.index') }}">Vestigingen ›</a>@endif</div>
        <div class="ad-bars">
            @forelse($education['locations'] as $l)
                <a class="ad-row" href="{{ route('school.assignments.index',$yearParams+['location_id'=>$l->id,'status'=>'active']) }}"><div>{{ $l->name }}<small>{{ $fmt($l->assignments) }} toewijzingen</small></div><strong>{{ $fmt($l->students) }}</strong></a>
                <div class="ad-bar" aria-hidden="true"><span style="width:{{ 100*$l->students/max(1,$education['students']) }}%"></span></div>
            @empty<p class="ad-empty">Nog geen actieve vaktoewijzingen.</p>@endforelse
        </div><p>Maximaal zes vestigingen met de meeste unieke leerlingen met actieve toewijzing. Aantallen kunnen overlappen.</p>
    </section>
</div>
@else
<div class="ad-panel"><p>Importeer eerst leerlingen en vaktoewijzingen om de schooljaarcijfers te zien.</p><a class="ad-link" href="{{ route('school.education.imports',['mode'=>'subjects']) }}">Leerling-vakken importeren ›</a></div>
@endif
@endif
<div class="ad-section"><h2>Snel naar</h2><small>Beschikbare beheerfuncties</small></div>
<div class="ad-panel ad-actions">
    @if($canOpenPupils)<a class="ad-action" href="{{ route('school.students.index') }}">Leerlingen<small>Leerlingendossiers</small></a>@endif
    @if($canViewUsers)<a class="ad-action" href="{{ route('school.members.index') }}">Personeelsleden beheren<small>Accounts en rollen</small></a>@endif
    @if($canManageEducation)
        <a class="ad-action" href="{{ route('school.assignments.index',$yearParams) }}">Vaktoewijzingen<small>Leerlingen, vakken en leerkrachten</small></a>
        <a class="ad-action" href="{{ route('school.lesson-groups.index',$yearParams) }}">Lesgroepen<small>Klassikale groepen</small></a>
        @if(\App\Support\SchoolAccess::allows(auth()->user(),$school,'users.view'))<a class="ad-action" href="{{ route('school.staff-teaching.index') }}">Lesopdrachten<small>Per personeelslid</small></a>@endif
        <a class="ad-action" href="{{ route('school.education.imports',['mode'=>'subjects']) }}">DKO3-import<small>Leerling-vakken importeren</small></a>
    @endif
    @if($canViewCatalog)<a class="ad-action" href="{{ route('school.education.goals') }}">Kerncompetenties en leerdoelen<small>Doelenbibliotheek</small></a>@endif
    @if($canManageSettings)<a class="ad-action" href="{{ route('school.settings.edit') }}">Schoolinstellingen<small>Huisstijl en instellingen</small></a>@endif
    @if($canManageRoles)<a class="ad-action" href="{{ route('school.roles.index') }}">Rollen en rechten<small>Toegangsbeheer</small></a>@endif
    <a class="ad-action" href="{{ route('schools.select') }}">Wissel omgeving<small>Andere school of platform</small></a>
</div>
<div class="ad-section"><h2>Recente activiteiten</h2></div>
<div class="ad-grid">
    @if($canManageRoles)
    <section class="ad-panel">
        <div class="ad-head"><h2>Beheerhistoriek</h2></div>
        @forelse($recentEvents as $event)
            <div class="ad-row"><div>{{ match($event->action){'school.member.added'=>'Gebruiker toegevoegd','school.member.updated'=>'Schoolkoppeling gewijzigd','school.user.created'=>'Account aangemaakt','school.role.updated'=>'Rechten aangepast','teaching.preview.viewed'=>'Leerkrachtweergave bekeken','dko3.teachers.imported'=>'Personeelsimport','education.goal.created'=>'Leerdoel toegevoegd',default=>'Beheeractie uitgevoerd'} }}</div><small>{{ \Illuminate\Support\Carbon::parse($event->created_at)->format('d/m/Y H:i') }}</small></div>
        @empty<p class="ad-empty">Nog geen beheeractiviteiten.</p>@endforelse
    </section>
    @endif
    @if($canViewUsers)
    <section class="ad-panel">
        <div class="ad-head"><h2>Recent gekoppeld personeel</h2><a class="ad-link" href="{{ route('school.members.index') }}">Personeelsleden ›</a></div>
        @forelse($recentMembers as $member)
            <div class="ad-row"><div><strong>{{ $member->full_name ?: $member->name }}</strong><small>{{ $member->email }}</small></div></div>
        @empty<p class="ad-empty">Nog geen personeelsleden gekoppeld.</p>@endforelse
    </section>
    @endif
    @if(!$canManageRoles && !$canViewUsers)<div class="ad-panel"><p>Geen beheerhistoriek beschikbaar voor jouw rechten.</p></div>@endif
</div>
<footer class="ad-footer">Artelynx · Elk talent in ontwikkeling.</footer>
@endsection
@push('styles')
@include('partials.admin-dashboard-styles')
@endpush
