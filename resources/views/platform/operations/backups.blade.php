@extends('layouts.platform')
@section('page-title','Back-ups')
@section('content')
@php
    $labels=['ok'=>'Geslaagd','failed'=>'Mislukt','not_configured'=>'Niet ingesteld'];
    $interval=max(1,(int)config('artelynx_operations.backup_interval_hours',24));
    $maxAge=max(1,(int)config('artelynx_operations.backup_max_age_hours',26));
    $freshTask=$taskSnapshot && $taskSnapshot['age']<=900 && $backupTask;
    $scheduleOk=$freshTask && in_array($backupTask['schedule_kind'],['continuous','daily'],true) && $backupTask['interval_minutes']===$interval*60 && in_array($backupTask['state'],['Ready','Running','Queued'],true);
    $lastOk=$backup && $backup['local']==='ok' && $backup['external']==='ok';
    $freshBackup=$lastSuccess && $lastSuccess['age'] <= $maxAge*3600;
    $healthy=$freshBackup && $lastOk && $scheduleOk;
    $formatDate=fn ($value)=>$value ? \Illuminate\Support\Carbon::parse($value)->timezone(config('app.timezone'))->format('d/m/Y H:i:s') : '—';
    $expected=$interval===1?'Elk uur':($interval===24?'Dagelijks':'Elke '.$interval.' uur');
@endphp
<div class="page-header"><h1>Back-ups</h1><p>Databank · lokaal versleuteld · externe kopie in Azure</p></div>
<style>
.bk-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:14px 0}.bk-card,.bk-section{background:white;border:1px solid #dce5eb;border-radius:12px;padding:17px;margin-bottom:14px}.bk-grid .bk-card{margin:0}.bk-card small{color:#607588;display:block;font-size:12px}.bk-card strong{display:block;font-size:20px;margin:7px 0}.bk-card p,.bk-section p{font-size:12px;color:#607588;margin:6px 0;line-height:1.55}.bk-section h2{font-size:17px;margin:0 0 12px}.bk-table{border-collapse:collapse;width:100%;font-size:12px}.bk-table th,.bk-table td{text-align:left;padding:8px 10px;border-bottom:1px solid #e8edf1;white-space:nowrap}.bk-table th{color:#607588;font-size:11px}.bk-scroll{overflow:auto}.bk-ok{color:#17765a!important}.bk-warn{color:#a56c17!important}.bk-error{color:#b43b3b!important}.bk-status{border-left:4px solid #a56c17}.bk-status.good{border-left-color:#17765a}.bk-status.bad{border-left-color:#b43b3b}.bk-status h2{margin-bottom:5px}.bk-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.bk-pairs{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px}.bk-pairs div{border-top:1px solid #e8edf1;padding:9px 0}.bk-pairs small{display:block;color:#607588;font-size:11px;margin-bottom:4px}.bk-pairs strong{font-size:13px;font-weight:600;overflow-wrap:anywhere}.bk-pill{display:inline-block;padding:3px 7px;border-radius:6px;background:#f1f5f7;font-size:11px;font-weight:700}.bk-pages{margin-top:15px}.bk-section details summary{cursor:pointer;font-size:12px;color:#30586a;font-weight:700;margin:10px 0}
</style>
<div class="bk-section bk-status {{ $healthy?'good':(!$freshBackup || ($backup && !$lastOk)?'bad':'') }}">
    <div class="bk-head"><h2 class="{{ $healthy?'bk-ok':(!$freshBackup || ($backup && !$lastOk)?'bk-error':'bk-warn') }}">{{ $healthy?'Back-ups in orde':(!$freshBackup?'Back-up ontbreekt of is verouderd':(!$lastOk?'Laatste uitvoering niet volledig geslaagd':'Taakschema controleren')) }}</h2><a class="btn btn-secondary" href="{{ route('platform.operations.backups') }}">Vernieuwen</a></div>
    @if(!$backup)<p class="bk-warn">Nog geen status ontvangen van de databankback-up.</p>@endif
    @if(!$freshBackup)<p class="bk-error">Geen volledig geslaagde back-up in de afgelopen {{ $maxAge }} uur.</p>@endif
    @if($backup && !$lastOk)<p class="bk-error">De laatste uitvoering was niet volledig succesvol. Controleer de databanktaak en Azure-upload.</p>@endif
    @if(!$scheduleOk)<p class="bk-warn">{{ !$freshTask?'Geen actuele taakstatus beschikbaar.':($backupTask['schedule_kind']==='unknown'?'Herhalingsinterval nog niet bekend. Vernieuw de Windows-monitoring.':'Werkelijk taakschema of taakstatus komt niet overeen met het beoogde schema.') }}</p>@endif
    @if($healthy)<p>De laatste uitvoering is volledig geslaagd, de back-up is actueel en het gemeten taakinterval klopt.</p>@endif
</div>
<div class="bk-grid">
    <div class="bk-card"><small>Laatste volledig geslaagde back-up</small><strong class="{{ $freshBackup?'bk-ok':'bk-error' }}">{{ $lastSuccess ? ($lastSuccess['age']<3600?floor($lastSuccess['age']/60).' min':number_format($lastSuccess['age']/3600,1).' uur').' geleden' : 'Onbekend' }}</strong><p>{{ $formatDate($lastSuccess['timestamp']??null) }}</p></div>
    <div class="bk-card"><small>Volgende uitvoering</small><strong>{{ $freshTask && !empty($backupTask['next']) ? \Illuminate\Support\Carbon::parse($backupTask['next'])->timezone(config('app.timezone'))->format('H:i') : 'Onbekend' }}</strong><p>{{ $freshTask ? $formatDate($backupTask['next']??null) : 'Geen actuele taakstatus' }}</p></div>
    <div class="bk-card"><small>Werkelijk taakinterval</small><strong class="{{ $scheduleOk?'bk-ok':'bk-warn' }}">{{ $freshTask ? $backupTask['frequency_label'] : 'Onbekend' }}</strong><p>Beoogd: {{ $expected }}</p></div>
    <div class="bk-card"><small>Uitvoeringen afgelopen 24 uur</small><strong><span class="bk-ok">{{ $successful }}</span> / <span class="{{ $failed?'bk-error':'' }}">{{ $failed }}</span></strong><p>Geslaagd / mislukt · {{ $incomplete }} onvolledig</p></div>
</div>
<div class="bk-section"><h2>Laatste uitvoering</h2>
    <div class="bk-pairs">
        <div><small>Lokale back-up</small><strong class="{{ ($backup['local']??null)==='ok'?'bk-ok':'bk-warn' }}">{{ $labels[$backup['local']??'']??'Geen status' }}</strong></div>
        <div><small>Externe Azure-upload</small><strong class="{{ ($backup['external']??null)==='ok'?'bk-ok':'bk-warn' }}">{{ $labels[$backup['external']??'']??'Geen status' }}</strong></div>
        <div><small>Tijdstip</small><strong>{{ $formatDate($backup['timestamp']??null) }}</strong></div>
        <div><small>Grootte / duur</small><strong>{{ $backup ? number_format($backup['bytes']/1024,1).' KiB' : '—' }} / {{ isset($backup['duration_seconds']) ? number_format($backup['duration_seconds'],2).' s' : '—' }}</strong></div>
    </div>
    <details><summary>Technische details</summary><p>Bestand: {{ $backup['file']??'Onbekend' }}</p><p>Een geslaagde upload is geen bewijs van een geslaagde hersteltest. Bewaar de private decryptiesleutel buiten de webserver.</p></details>
</div>
<div class="bk-section"><h2>Back-upbeleid</h2>
    <div class="bk-pairs">
        <div><small>Lokale bewaartermijn</small><strong>14 dagen</strong><p>Opruiming na geslaagde externe upload.</p></div>
        <div><small>Externe bewaartermijn</small><strong>30 dagen</strong><p>Azure Blob Storage · beleid niet live gecontroleerd.</p></div>
        <div><small>Versleuteling</small><strong>GPG · volledige databankdump</strong><p>Dezelfde versleutelde kopie wordt extern opgeslagen.</p></div>
        <div><small>Waarschuwingsgrens</small><strong>{{ $maxAge }} uur</strong><p>Zonder volledig geslaagde back-up.</p></div>
    </div>
    <p>Bestanden, uploads en productieconfiguratie vallen niet onder deze automatische databankback-up en moeten afzonderlijk bewaard worden.</p>
</div>
<div class="bk-section"><div class="bk-head"><h2>Uitvoeringsgeschiedenis</h2><p>{{ $history->total() }} beschikbare registraties · 50 per pagina</p></div>
<div class="bk-scroll"><table class="bk-table"><thead><tr><th>Tijdstip</th><th>Lokaal</th><th>Azure</th><th>Grootte</th><th>Duur</th><th>Bestand</th></tr></thead><tbody>
@forelse($history as $row)
<tr><td>{{ $formatDate($row['timestamp']) }}</td><td><span class="bk-pill {{ $row['local']==='ok'?'bk-ok':'bk-error' }}">{{ $labels[$row['local']] }}</span></td><td><span class="bk-pill {{ $row['external']==='ok'?'bk-ok':($row['external']==='failed'?'bk-error':'bk-warn') }}">{{ $labels[$row['external']] }}</span></td><td>{{ number_format($row['bytes']/1024,1) }} KiB</td><td>{{ isset($row['duration_seconds'])?number_format($row['duration_seconds'],2).' s':'—' }}</td><td>{{ $row['file']??'—' }}</td></tr>
@empty<tr><td colspan="6">Nog geen uitvoeringsgeschiedenis.</td></tr>@endforelse
</tbody></table></div><div class="bk-pages">{{ $history->links('vendor.pagination.artelynx') }}</div></div>
@endsection
