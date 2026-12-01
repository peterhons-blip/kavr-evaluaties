@extends('layouts.platform')
@section('page-title','Back-ups')
@section('content')
<h1>Back-ups</h1>
<p>Overzicht van versleutelde databankback-ups. Deze pagina leest uitsluitend statusmetadata, geen back-upbestanden of sleutels.</p>
<style>.bk-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin:18px 0}.bk-card,.bk-section{background:white;border:1px solid #dce5eb;border-radius:12px;padding:18px;margin-bottom:16px}.bk-card small{color:#607588;display:block}.bk-card strong{display:block;font-size:22px;margin:10px 0}.bk-section h2{font-size:18px;margin-top:0}.bk-section p{font-size:13px;color:#607588}.bk-table{border-collapse:collapse;width:100%;font-size:13px}.bk-table th,.bk-table td{text-align:left;padding:10px;border-bottom:1px solid #e8edf1;white-space:nowrap}.bk-table th{color:#607588}.bk-scroll{overflow:auto}.bk-ok{color:#17765a}.bk-warn{color:#a56c17}.bk-error{color:#b43b3b}</style>
@php($labels=['ok'=>'Geslaagd','failed'=>'Mislukt','not_configured'=>'Niet ingesteld'])
<div class="bk-grid">
<div class="bk-card"><small>Lokale back-up</small><strong class="{{ ($backup['local']??null)==='ok' ? 'bk-ok' : 'bk-warn' }}">{{ $labels[$backup['local']??'']??'Geen status' }}</strong></div>
<div class="bk-card"><small>Externe opslag</small><strong class="{{ ($backup['external']??null)==='ok' ? 'bk-ok' : 'bk-warn' }}">{{ $labels[$backup['external']??'']??'Geen status' }}</strong></div>
<div class="bk-card"><small>Volledig geslaagde runs</small><strong>{{ $successful }}</strong></div>
<div class="bk-card"><small>Mislukte runs</small><strong>{{ $failed }}</strong></div>
</div>
<div class="bk-section"><h2>Laatste uitvoering</h2>
@if(!$backup)<p class="bk-warn">Nog geen status ontvangen. De geplande Windows-taak en externe opslag moeten worden ingesteld.</p>
@else
<p>Uitvoering: {{ $backup['timestamp'] }} · {{ number_format($backup['age']/3600,1) }} uur geleden</p>
<p>Bestand: {{ $backup['file']??'Onbekend' }} · {{ number_format($backup['bytes']/1048576,2) }} MB</p>
@if($backup['age'] > config('artelynx_operations.backup_max_age_hours')*3600)<p class="bk-error">De laatste status is te oud. Controleer Taakplanner en externe opslag.</p>@endif
@endif
<p>Een geslaagde upload is geen bewijs van een geslaagde hersteltest. Bewaar de private decryptiesleutel buiten de webserver. Bestanden en configuratie vereisen een afzonderlijke back-up.</p></div>
<div class="bk-section"><h2>Uitvoeringsgeschiedenis</h2><div class="bk-scroll"><table class="bk-table"><tr><th>Datum</th><th>Lokaal</th><th>Extern</th><th>Grootte</th><th>Bestand</th></tr>@forelse($history as $row)<tr><td>{{ $row['timestamp'] }}</td><td>{{ $labels[$row['local']] }}</td><td>{{ $labels[$row['external']] }}</td><td>{{ number_format($row['bytes']/1048576,2) }} MB</td><td>{{ $row['file']??'—' }}</td></tr>@empty<tr><td colspan="5">Nog geen uitvoeringsgeschiedenis.</td></tr>@endforelse</table></div></div>
@endsection
