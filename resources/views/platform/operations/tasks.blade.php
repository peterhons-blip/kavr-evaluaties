@extends('layouts.platform')
@section('page-title','Geplande taken')
@section('content')
<h1>Geplande taken</h1>
<p>Windows Taakplanner · Alleen Artelynx-taken · Laatste bekende status</p>
<style>
.tasks-card{background:white;border:1px solid #dce5eb;border-radius:12px;padding:18px;margin:16px 0}.tasks-scroll{overflow:auto}.tasks-table{width:100%;border-collapse:collapse;font-size:13px}.tasks-table td,.tasks-table th{text-align:left;padding:12px;border-bottom:1px solid #e8edf1;white-space:nowrap}.tasks-ok{color:#17765a}.tasks-warn{color:#a56c17}.tasks-fail{color:#b43b3b}
</style>
<div class="tasks-card">
<h2>Taakoverzicht</h2>
@if(!$snapshot)
<p class="tasks-warn">Nog geen taakstatus ontvangen van Windows Taakplanner.</p>
@else
<p class="{{ $snapshot['age']>900 ? 'tasks-warn' : 'tasks-ok' }}">Laatste status: {{ $snapshot['age'] }} seconden geleden. @if($snapshot['age']>900) Verouderde meting. @endif</p>
<div class="tasks-scroll"><table class="tasks-table"><thead><tr><th>Taak</th><th>Geplande frequentie</th><th>Status</th><th>Laatste uitvoering</th><th>Volgende uitvoering</th><th>Resultaatcode</th><th>Gemiste uitvoeringen</th></tr></thead><tbody>
@foreach($snapshot['tasks'] as $task)
@php
    $monitor = $task['name']==='Artelynx - Systeemprestaties';
    $active = $monitor && $snapshot['age']<=900 && in_array($task['state'],['Ready','Running'],true) && in_array($task['result'],[0,0x00041301],true);
    $taskLabel = $active ? 'Actief' : (['Ready'=>'Gereed','Running'=>'Bezig','Disabled'=>'Uitgeschakeld','Queued'=>'In wachtrij','Unknown'=>'Onbekend','NotConfigured'=>'Niet ingesteld'][$task['state']]);
    if ($monitor && $snapshot['age']>900 && in_array($task['state'],['Ready','Running'],true)) $taskLabel = 'Verouderd';
@endphp
<tr><td>{{ $task['name'] }}</td><td>{{ $task['name']==='Artelynx - Systeemprestaties' ? 'Elke 5 minuten (beoogd)' : ((int)config('artelynx_operations.backup_interval_hours',24)===1 ? 'Elk uur (beoogd)' : ((int)config('artelynx_operations.backup_interval_hours',24)===24 ? 'Dagelijks (beoogd)' : 'Elke '.config('artelynx_operations.backup_interval_hours').' uur (beoogd)')) }}</td><td class="{{ $active || (!$monitor && $task['state']==='Ready') ? 'tasks-ok' : 'tasks-warn' }}">{{ $taskLabel }}</td><td>{{ $task['last'] ? \Illuminate\Support\Carbon::parse($task['last'])->timezone(config('app.timezone'))->format('d/m/Y H:i:s') : '—' }}</td><td>{{ $task['next'] ? \Illuminate\Support\Carbon::parse($task['next'])->timezone(config('app.timezone'))->format('d/m/Y H:i:s') : '—' }}</td><td>{{ $task['result']===null ? '—' : sprintf('0x%08X',$task['result'] & 0xFFFFFFFF) }}</td><td>{{ $task['missed'] ?? '—' }}</td></tr>
@endforeach
</tbody></table></div>
<p>Resultaatcode 0x00000000 betekent dat de taakplanner een succesvolle uitvoering meldde. Bij een lopende taak kan de code de vorige uitvoering betreffen. Systeemprestaties toont Actief bij een actuele momentopname van de eigen meettaak; 0x00041301 betekent dat de taak tijdens de meting liep. Back-upstatus wordt afzonderlijk gecontroleerd.</p>
@endif
<a href="{{ route('platform.operations.tasks') }}" class="btn">Vernieuwen</a>
</div>
<div class="tasks-card"><h2>Uitvoeringshistoriek databankback-up</h2>
<div class="tasks-scroll"><table class="tasks-table"><thead><tr><th>Tijdstip</th><th>Lokaal</th><th>Extern</th><th>Grootte</th><th>Duur</th></tr></thead><tbody>
@forelse($history as $row)
<tr><td>{{ \Illuminate\Support\Carbon::parse($row['timestamp'])->timezone(config('app.timezone'))->format('d/m/Y H:i:s') }}</td><td class="{{ $row['local']==='ok' ? 'tasks-ok' : 'tasks-fail' }}">{{ $row['local']==='ok' ? 'Geslaagd' : 'Mislukt' }}</td><td class="{{ $row['external']==='ok' ? 'tasks-ok' : ($row['external']==='failed' ? 'tasks-fail' : 'tasks-warn') }}">{{ ['ok'=>'Geslaagd','failed'=>'Mislukt','not_configured'=>'Niet ingesteld'][$row['external']] }}</td><td>{{ number_format($row['bytes']/1024,1) }} KiB</td><td>{{ isset($row['duration_seconds']) ? number_format($row['duration_seconds'],2).' s' : '—' }}</td></tr>
@empty<tr><td colspan="5">Nog geen back-upuitvoeringen geregistreerd.</td></tr>@endforelse
</tbody></table></div><p>Duur wordt geregistreerd bij nieuwe databankback-ups. Oudere runs tonen geen duur. Volledige Windows-taakplannerhistoriek is niet beschikbaar.</p>
</div>
@endsection
