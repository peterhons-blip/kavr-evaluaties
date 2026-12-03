@extends('layouts.platform')
@section('page-title','Geplande taken')
@section('content')
@php
    $fresh=$snapshot && $snapshot['age']<=900;
    $formatDate=fn ($value)=>$value ? \Illuminate\Support\Carbon::parse($value)->timezone(config('app.timezone'))->format('d/m/Y H:i:s') : '—';
@endphp
<div class="page-header"><h1>Geplande taken</h1><p>Windows Taakplanner · Artelynx-monitoring en databankback-up</p></div>
<style>
.tasks-card{background:white;border:1px solid #dce5eb;border-radius:12px;padding:17px;margin:14px 0}.tasks-card h2{font-size:17px;margin:0 0 10px}.tasks-scroll{overflow:auto}.tasks-table{width:100%;border-collapse:collapse;font-size:12px}.tasks-table td,.tasks-table th{text-align:left;padding:9px 10px;border-bottom:1px solid #e8edf1;white-space:nowrap;vertical-align:middle}.tasks-table th{color:#607588;font-size:11px}.tasks-ok{color:#17765a!important}.tasks-warn{color:#a56c17!important}.tasks-fail{color:#b43b3b!important}.tasks-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.tasks-card p{color:#607588;font-size:12px;line-height:1.55}.tasks-tag{display:inline-block;padding:3px 7px;background:#f1f5f7;border-radius:6px;font-weight:700}.tasks-sub{font-size:11px;color:#607588;display:block;margin-top:3px}.tasks-card details summary{font-size:12px;color:#30586a;cursor:pointer;margin-top:12px}
</style>
<div class="tasks-card">
<div class="tasks-head"><h2>Taakoverzicht</h2><a href="{{ route('platform.operations.tasks') }}" class="btn btn-secondary">Vernieuwen</a></div>
@if(!$snapshot)
<p class="tasks-warn">Nog geen taakstatus ontvangen van Windows Taakplanner.</p>
@else
<p class="{{ $fresh?'tasks-ok':'tasks-warn' }}">Laatste meting: {{ $snapshot['age']<60 ? $snapshot['age'].' sec' : floor($snapshot['age']/60).' min' }} geleden. {{ $fresh?'':'Verouderde status; controleer monitoring.' }}</p>
<div class="tasks-scroll"><table class="tasks-table"><thead><tr><th>Taak</th><th>Werkelijke frequentie</th><th>Status</th><th>Laatste uitvoering</th><th>Volgende uitvoering</th><th>Resultaat</th><th>Gemist</th></tr></thead><tbody>
@foreach($snapshot['tasks'] as $task)
@php
    $monitor=$task['name']==='Artelynx - Systeemprestaties';
    $expectedMinutes=$monitor?5:max(1,(int)config('artelynx_operations.backup_interval_hours',24))*60;
    $expectedLabel=$expectedMinutes===1440?'Dagelijks':\App\Services\ArtelynxOperationsStatus::frequencyLabel($expectedMinutes,'continuous');
    $scheduleOk=$fresh && in_array($task['schedule_kind'],['continuous','daily'],true) && $task['interval_minutes']===$expectedMinutes;
    $active=$monitor && $fresh && in_array($task['state'],['Ready','Running'],true) && in_array($task['result'],[0,0x00041301],true);
    $taskLabel=$active?'Actief':(['Ready'=>'Gereed','Running'=>'Bezig','Disabled'=>'Uitgeschakeld','Queued'=>'In wachtrij','Unknown'=>'Onbekend','NotConfigured'=>'Niet ingesteld'][$task['state']]);
    if (!$fresh) $taskLabel='Verouderd';
    $stateOk=$fresh && ($active || (!$monitor && in_array($task['state'],['Ready','Running'],true)));
    $resultLabel=match($task['result']) { null=>'Onbekend',0=>'Geslaagd',0x00041301=>'In uitvoering',default=>'Controleer' };
@endphp
<tr>
<td><strong>{{ $monitor?'Systeemprestaties':'Databankback-up' }}</strong><small class="tasks-sub">{{ $task['name'] }}</small></td>
<td><strong class="{{ $scheduleOk?'tasks-ok':'tasks-warn' }}">{{ $fresh?$task['frequency_label']:'Onbekend' }}</strong><small class="tasks-sub">Beoogd: {{ $expectedLabel }}</small></td>
<td><span class="tasks-tag {{ $stateOk?'tasks-ok':'tasks-warn' }}">{{ $taskLabel }}</span></td>
<td>{{ $formatDate($task['last']) }}</td>
<td>{{ $fresh?$formatDate($task['next']):'—' }}</td>
<td><span class="{{ $fresh && in_array($task['result'],[0,0x00041301],true)?'tasks-ok':'tasks-warn' }}">{{ $resultLabel }}</span><small class="tasks-sub">{{ $task['result']===null?'—':sprintf('0x%08X',$task['result'] & 0xFFFFFFFF) }}</small></td>
<td>{{ $task['missed']??'—' }}</td>
</tr>
@endforeach
</tbody></table></div>
<details><summary>Toelichting bij de taakstatus</summary><p>De frequentie is afkomstig uit de laatst gemeten Windows-trigger. Een onbekend of afwijkend schema vraagt controle. De monitoringtaak registreert haar eigen status tijdens uitvoering. Resultaatcode 0x00041301 betekent dat de taak liep, niet dat de vorige uitvoering is geslaagd. Een geslaagde taakplanneruitvoering is geen onafhankelijk bewijs van een bruikbare back-up.</p></details>
@endif
</div>
<div class="tasks-card"><div class="tasks-head"><h2>Recente databankback-ups</h2><a class="btn btn-secondary" href="{{ route('platform.operations.backups') }}">Alle back-ups</a></div>
<div class="tasks-scroll"><table class="tasks-table"><thead><tr><th>Tijdstip</th><th>Lokaal</th><th>Azure</th><th>Grootte</th><th>Duur</th></tr></thead><tbody>
@forelse($history as $row)
<tr><td>{{ $formatDate($row['timestamp']) }}</td><td class="{{ $row['local']==='ok'?'tasks-ok':'tasks-fail' }}">{{ $row['local']==='ok'?'Geslaagd':'Mislukt' }}</td><td class="{{ $row['external']==='ok'?'tasks-ok':($row['external']==='failed'?'tasks-fail':'tasks-warn') }}">{{ ['ok'=>'Geslaagd','failed'=>'Mislukt','not_configured'=>'Niet ingesteld'][$row['external']] }}</td><td>{{ number_format($row['bytes']/1024,1) }} KiB</td><td>{{ isset($row['duration_seconds'])?number_format($row['duration_seconds'],2).' s':'—' }}</td></tr>
@empty<tr><td colspan="5">Nog geen back-upuitvoeringen geregistreerd.</td></tr>@endforelse
</tbody></table></div><p>Laatste 10 uitvoeringen. De volledige beschikbare historiek staat bij Back-ups.</p>
</div>
@endsection
