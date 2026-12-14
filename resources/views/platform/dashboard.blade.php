@extends('layouts.platform')
@section('title','Dashboard')
@section('page-title','Platformoverzicht')
@section('content')
@php
    $fmt=fn($n)=>number_format((int)$n,0,',','.');
    $backupOk=$backupFresh && $backup['local']==='ok' && $backup['external']==='ok';
    $ageLabel=fn($seconds)=>$seconds<3600?floor($seconds/60).' min':number_format($seconds/3600,1,',','.').' uur';
@endphp
<div class="ad-hero">
    <img src="{{ asset('images/branding/artelynx-lynx.webp') }}" alt="" aria-hidden="true">
    <div><div class="ad-eyebrow">Artelynx · Platformbeheer</div><h1>Welkom, {{ auth()->user()->first_name ?: auth()->user()->name }}!</h1>
    <p>Volg de aangesloten academies, accounts en technische werking op vanuit één centrale omgeving.</p></div>
    <a class="ad-link" href="{{ route('platform.schools.index') }}">Academies beheren ›</a>
</div>
<div class="ad-section"><h2>Artelynx in cijfers</h2><small>Actuele stamgegevens</small></div>
<div class="ad-metrics">
    <a class="ad-metric" href="{{ route('platform.schools.index') }}"><small>Academies</small><strong>{{ $fmt($stats['schools_active']) }}</strong><span>Actieve scholen</span><small>{{ $fmt($stats['schools_total']) }} geregistreerd · {{ $fmt($stats['schools_total']-$stats['schools_active']) }} inactief</small></a>
    <a class="ad-metric" href="{{ route('platform.users.index',['access'=>'active']) }}"><small>Accounts</small><strong>{{ $fmt($stats['users_active']) }}</strong><span>Gebruikers met actieve toegang</span><small>{{ $fmt($stats['users_total']) }} geregistreerd · {{ $fmt($stats['users_total']-$stats['users_active']) }} zonder actieve toegang</small></a>
    <a class="ad-metric" href="{{ route('platform.students.index') }}"><small>Leerlingen</small><strong>{{ $fmt($stats['students_active']) }}</strong><span>Actieve leerlingendossiers</span><small>In actieve academies, niet ontdubbeld tussen scholen</small></a>
    <div class="ad-metric"><small>Locaties</small><strong>{{ $fmt($stats['locations_total']) }}</strong><span>Actieve vestigingsplaatsen</span><small>In actieve academies</small></div>
    <a class="ad-metric" href="{{ route('platform.audit.logins') }}"><small>Gebruik · laatste 7 dagen</small><strong>{{ $fmt($stats['users_7d']) }}</strong><span>Aangemelde gebruikers</span><small>{{ $fmt($stats['logins_7d']) }} geslaagde aanmeldingen</small></a>
</div>
<div class="ad-grid">
    <section class="ad-panel ad-wide">
        <div class="ad-head"><div><h2>Academies</h2><p>Maximaal acht academies · actieve eerst</p></div><a class="ad-link" href="{{ route('platform.schools.index') }}">Alle academies ›</a></div>
        <div class="ad-scroll"><table class="ad-table"><thead><tr><th>Academie</th><th>Status</th><th>Actieve dossiers</th><th>Actieve personeelsleden</th><th>Actieve vestigingen</th><th></th></tr></thead><tbody>
            @forelse($recentSchools as $school)
                <tr><td><strong>{{ $school->name }}</strong><small>{{ $school->code }}</small></td>
                    <td class="{{ $school->is_active?'ad-good':'ad-warn' }}">{{ $school->is_active?'Actief':'Inactief' }}</td>
                    <td>{{ $fmt($school->active_students_count) }}</td><td>{{ $school->is_active?$fmt($school->active_members_count):'—' }}</td><td>{{ $fmt($school->active_locations_count) }}</td>
                    <td><a class="ad-link" href="{{ route('platform.schools.edit',$school) }}">Beheren</a> <a class="ad-link" href="{{ route('platform.data-quality.index',['school_id'=>$school->id]) }}">Gegevenscontrole</a></td></tr>
            @empty<tr><td colspan="6" class="ad-empty">Nog geen academies geregistreerd.</td></tr>@endforelse
        </tbody></table></div>
        <p>De aantallen per academie zijn actuele dossier- en schoolkoppelingstatistieken, niet beperkt tot één schooljaar. Een inactieve academie verleent geen schooltoegang. De accounttegel telt unieke gebruikers met toegang tot een actieve academie of Platformbeheer, ook als zij hun wachtwoord nog moeten instellen.</p>
    </section>
    <section class="ad-panel ad-wide">
        <div class="ad-head"><div><h2>Onderwijsgegevens per academie</h2><p>Meest recente geregistreerde schooljaar per actieve academie uit het overzicht hierboven.</p></div></div>
        <div class="ad-scroll"><table class="ad-table"><thead><tr><th>Academie / schooljaar</th><th>Ingeschreven</th><th>Actieve toewijzingen</th><th>ICJ / KCJ</th><th>Lesgroepen</th><th>DKO3-bronlessen</th><th>Roosterdekking</th><th>KCJ zonder groep</th><th>Laatste import</th></tr></thead><tbody>
            @forelse($educationBySchool as $schoolId=>$data)
                @php $academy=$recentSchools->firstWhere('id',$schoolId);$params=['school_id'=>$schoolId]+($data['year']?['school_year'=>$data['year']]:[]); @endphp
                <tr><td><strong>{{ $academy->name }}</strong><small>{{ $data['year']?:'Geen schooljaar' }}</small></td>
                    <td>{{ $fmt($data['enrolled']) }}</td>
                    <td><a class="ad-link" href="{{ route('platform.assignments.index',$params+['status'=>'active']) }}">{{ $fmt($data['assignments']) }}</a></td>
                    <td>{{ $fmt($data['icj']) }} / {{ $fmt($data['kcj']) }}</td>
                    <td><a class="ad-link" href="{{ route('platform.lesson-groups.index',$params) }}">{{ $fmt($data['groups']) }}</a></td>
                    <td>{{ $fmt($data['source_lessons']) }}</td><td>{{ $data['assignments']?round(100*$data['scheduled_assignments']/$data['assignments']).'%':'—' }}</td>
                    <td><a class="ad-link {{ $data['ungrouped']?'ad-warn':'ad-good' }}" href="{{ route('platform.data-quality.index',$params+['check'=>'ungrouped']) }}">{{ $fmt($data['ungrouped']) }}</a></td>
                    <td><a class="ad-link" href="{{ route('platform.education.wizard.index',['school_id'=>$schoolId]) }}">{{ $data['last_import']?\Illuminate\Support\Carbon::parse($data['last_import'])->format('d/m/Y'):'Geen' }}</a></td></tr>
            @empty<tr><td colspan="9">Geen actieve academies.</td></tr>@endforelse
        </tbody></table></div>
        <p>Roosterdekking is het aandeel actieve toewijzingen met een ingevuld DKO3-lesmoment, niet de volledigheid van alle roosters.</p>
    </section>
    <section class="ad-panel">
        <div class="ad-head"><h2>Technische werking</h2><a class="ad-link" href="{{ route('platform.operations.performance') }}">Systeemprestaties ›</a></div>
        <a class="ad-row" href="{{ route('platform.operations.backups') }}"><div><strong>Laatste databankback-up</strong><small>{{ $backup ? $ageLabel($backup['age']).' geleden · lokaal '.$backup['local'].' / extern '.$backup['external'] : 'Nog geen status beschikbaar' }}</small></div><strong class="{{ $backupOk?'ad-good':'ad-warn' }}">{{ $backupOk?'Geslaagd':(!$backup?'Onbekend':(!$backupFresh?'Verouderd':'Controleren')) }} ›</strong></a>
        <a class="ad-row" href="{{ route('platform.operations.performance') }}"><div><strong>Servermonitoring</strong><small>{{ $health?$ageLabel($health['age']).' geleden':'Geen status beschikbaar' }}</small></div><strong class="{{ $healthFresh?'ad-good':'ad-warn' }}">{{ $healthFresh?'Actueel':($health?'Verouderd':'Onbekend') }} ›</strong></a>
        @if($healthFresh)
            @foreach(['cpu_percent'=>'CPU','ram_percent'=>'RAM'] as $key=>$label)
                <div class="ad-row"><div>{{ $label }}</div><strong>{{ number_format($health[$key],1,',','.') }}%</strong></div>
                <div class="ad-bar"><span style="width:{{ (float)$health[$key] }}%"></span></div>
            @endforeach
        @endif
        <a class="ad-row" href="{{ route('platform.operations.tasks') }}"><div><strong>Geplande taken</strong><small>{{ $tasksFresh?count($tasks['tasks']).' gemelde taken':'Geen actuele taakstatus' }}</small></div><strong class="{{ $tasksFresh?'ad-good':'ad-warn' }}">{{ $tasksFresh?'Actuele meting':'Controleren' }} ›</strong></a>
        <a class="ad-row" href="{{ route('platform.operations.security') }}"><div><strong>Beveiliging</strong><small>Configuratie en toegangscontrole</small></div><span>›</span></a>
        <p>De status is gebaseerd op de laatste beschikbare monitoringbestanden; geen rechtstreekse test van Azure of de Windows-taken.</p>
    </section>
    <section class="ad-panel">
        <div class="ad-head"><h2>Recente beheeractiviteiten</h2><a class="ad-link" href="{{ route('platform.audit.index') }}">Historiek ›</a></div>
        @forelse($recentEvents as $event)
            <div class="ad-row"><div><strong>{{ match($event->action){'school.member.added'=>'Gebruiker toegevoegd','school.member.updated'=>'Schoolkoppeling gewijzigd','school.user.created'=>'Account aangemaakt','school.role.updated'=>'Rechten aangepast','teaching.preview.viewed'=>'Leerkrachtweergave bekeken','dko3.teachers.imported'=>'Personeelsimport','education.goal.created'=>'Leerdoel toegevoegd',default=>'Beheeractie uitgevoerd'} }}</strong><small>{{ $event->school_name??'Platform' }}</small></div><small>{{ \Illuminate\Support\Carbon::parse($event->created_at)->format('d/m/Y H:i') }}</small></div>
        @empty<p class="ad-empty">Nog geen geregistreerde beheeractiviteiten.</p>@endforelse
    </section>
</div>
<div class="ad-section"><h2>Snel naar</h2><small>Centraal beheer</small></div>
<div class="ad-panel ad-actions">
    <a class="ad-action" href="{{ route('platform.schools.create') }}">+ Nieuwe academie<small>School registreren</small></a>
    <a class="ad-action" href="{{ route('platform.users.index') }}">Personeelsleden<small>Accounts en schoolkoppelingen</small></a>
    <a class="ad-action" href="{{ route('platform.staff-teaching.index') }}">Lesopdrachten<small>Per personeelslid</small></a>
    <a class="ad-action" href="{{ route('platform.data-quality.index') }}">Gegevenscontrole<small>Per academie en schooljaar</small></a>
    <a class="ad-action" href="{{ route('platform.education.imports',['mode'=>'subjects']) }}">DKO3-import<small>Onderwijsgegevens importeren</small></a>
    <a class="ad-action" href="{{ route('platform.permissions.index') }}">Rollen en rechten<small>Toegangsbeheer</small></a>
    <a class="ad-action" href="{{ route('platform.operations.backups') }}">Back-ups<small>Databank en externe kopie</small></a>
    <a class="ad-action" href="{{ route('schools.select') }}">Wissel omgeving<small>Open een schoolomgeving</small></a>
</div>
@endsection
@push('styles')
@include('partials.admin-dashboard-styles')
@endpush
