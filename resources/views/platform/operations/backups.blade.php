@extends('layouts.platform')
@section('page-title','Back-ups')
@section('content')
<h1>Back-ups</h1>
<p>Overzicht van versleutelde databankback-ups. Deze pagina leest uitsluitend statusmetadata, geen back-upbestanden of sleutels.</p>
<style>.bk-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin:18px 0}.bk-card,.bk-section{background:white;border:1px solid #dce5eb;border-radius:12px;padding:18px;margin-bottom:16px}.bk-card small{color:#607588;display:block}.bk-card strong{display:block;font-size:22px;margin:10px 0}.bk-section h2{font-size:18px;margin-top:0}.bk-section p{font-size:13px;color:#607588}.bk-table{border-collapse:collapse;width:100%;font-size:13px}.bk-table th,.bk-table td{text-align:left;padding:10px;border-bottom:1px solid #e8edf1;white-space:nowrap}.bk-table th{color:#607588}.bk-scroll{overflow:auto}.bk-ok{color:#17765a}.bk-warn{color:#a56c17}.bk-error{color:#b43b3b}</style>
@php($labels=['ok'=>'Geslaagd','failed'=>'Mislukt','not_configured'=>'Niet ingesteld'])
<div class="bk-section"><h2>Back-upschema en bewaartermijnen</h2>
@php($interval = max(1, (int) config('artelynx_operations.backup_interval_hours',24)))
<div class="bk-scroll"><table class="bk-table">
<tr><th>Onderdeel</th><th>Instelling</th></tr>
<tr><td>Geplande frequentie</td><td>{{ $interval===1 ? 'Elk uur' : ($interval===24 ? 'Dagelijks' : 'Elke '.$interval.' uur') }} (beoogd)</td></tr>
<tr><td>Volgende uitvoering (Windows Taakplanner)</td><td>{{ !empty($backupTask['next']) ? \Illuminate\Support\Carbon::parse($backupTask['next'])->timezone(config('app.timezone'))->format('d/m/Y H:i:s') : 'Onbekend' }} @if(!$taskSnapshot || $taskSnapshot['age']>900)<span class="bk-warn">· Geen actuele taakstatus</span>@endif</td></tr>
<tr><td>Lokale opslag</td><td>Versleutelde databankback-ups · 14 dagen, opruiming na geslaagde externe upload</td></tr>
<tr><td>Externe opslag</td><td>Azure Blob Storage · 30 dagen (ingestelde bewaartermijn, niet live gecontroleerd)</td></tr>
<tr><td>Versleuteling</td><td>GPG vóór externe upload</td></tr>
<tr><td>Waarschuwing</td><td>Na {{ config('artelynx_operations.backup_max_age_hours') }} uur zonder volledig geslaagde back-up</td></tr>
<tr><td>Bestanden en configuratie</td><td>Geen automatische bestandsback-up; afzonderlijk bewaren</td></tr>
</table></div><p>Elke uitvoering maakt een volledige databankdump, versleutelt die lokaal en uploadt dezelfde versleutelde back-up naar Azure. De werkelijke frequentie wordt ingesteld in Windows Taakplanner.</p></div>
<div class="bk-grid">
<div class="bk-card"><small>Lokale back-up</small><strong class="{{ ($backup['local']??null)==='ok' ? 'bk-ok' : 'bk-warn' }}">{{ $labels[$backup['local']??'']??'Geen status' }}</strong></div>
<div class="bk-card"><small>Externe opslag</small><strong class="{{ ($backup['external']??null)==='ok' ? 'bk-ok' : 'bk-warn' }}">{{ $labels[$backup['external']??'']??'Geen status' }}</strong></div>
<div class="bk-card"><small>Volledig geslaagde runs</small><strong>{{ $successful }}</strong></div>
<div class="bk-card"><small>Mislukte runs</small><strong>{{ $failed }}</strong></div>
</div>
<div class="bk-section"><h2>Laatste succesvolle externe back-up</h2>
@if(!$lastSuccess || $lastSuccess['age'] > config('artelynx_operations.backup_max_age_hours')*3600)
<p class="bk-error"><strong>Waarschuwing:</strong> Geen volledig geslaagde back-up in de afgelopen {{ config('artelynx_operations.backup_max_age_hours') }} uur.</p>
@endif
@if($lastSuccess)<p>{{ \Illuminate\Support\Carbon::parse($lastSuccess['timestamp'])->timezone(config('app.timezone'))->format('d/m/Y H:i:s') }} · {{ number_format($lastSuccess['age']/3600,1) }} uur geleden</p>@endif
@if($backup && ($backup['local']!=='ok' || $backup['external']!=='ok'))<p class="bk-error">De laatste uitvoering was niet volledig succesvol. Controleer de databanktaak en Azure-upload.</p>@endif
</div>
<div class="bk-section"><h2>Laatste uitvoering</h2>
@if(!$backup)<p class="bk-warn">Nog geen status ontvangen. De geplande Windows-taak en externe opslag moeten worden ingesteld.</p>
@else
<p>Uitvoering: {{ \Illuminate\Support\Carbon::parse($backup['timestamp'])->timezone(config('app.timezone'))->format('d/m/Y H:i:s') }} · {{ number_format($backup['age']/3600,1) }} uur geleden</p>
<p>Bestand: {{ $backup['file']??'Onbekend' }} · {{ number_format($backup['bytes']/1024,1) }} KiB · Duur: {{ isset($backup['duration_seconds']) ? number_format($backup['duration_seconds'],2).' s' : '—' }}</p>
@if($backup['age'] > config('artelynx_operations.backup_max_age_hours')*3600)<p class="bk-error">De laatste status is te oud. Controleer Taakplanner en externe opslag.</p>@endif
@endif
<p>Een geslaagde upload is geen bewijs van een geslaagde hersteltest. Bewaar de private decryptiesleutel buiten de webserver. Bestanden en configuratie vereisen een afzonderlijke back-up.</p></div>
<div class="bk-section"><h2>Uitvoeringsgeschiedenis</h2><div class="bk-scroll"><table class="bk-table"><tr><th>Datum</th><th>Lokaal</th><th>Extern</th><th>Grootte</th><th>Duur</th><th>Bestand</th></tr>@forelse($history as $row)<tr><td>{{ \Illuminate\Support\Carbon::parse($row['timestamp'])->timezone(config('app.timezone'))->format('d/m/Y H:i:s') }}</td><td class="{{ $row['local']==='ok' ? 'bk-ok' : 'bk-error' }}">{{ $labels[$row['local']] }}</td><td class="{{ $row['external']==='ok' ? 'bk-ok' : ($row['external']==='failed' ? 'bk-error' : 'bk-warn') }}">{{ $labels[$row['external']] }}</td><td>{{ number_format($row['bytes']/1024,1) }} KiB</td><td>{{ isset($row['duration_seconds']) ? number_format($row['duration_seconds'],2).' s' : '—' }}</td><td>{{ $row['file']??'—' }}</td></tr>@empty<tr><td colspan="6">Nog geen uitvoeringsgeschiedenis.</td></tr>@endforelse</table></div></div>
@endsection
