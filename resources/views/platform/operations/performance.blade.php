@extends('layouts.platform')
@section('page-title','Systeemprestaties')
@section('content')
<h1>Systeemprestaties</h1>
<p>Technische monitoring van Artelynx. Verzoekduur is de gemeten Laravel-verwerkingstijd, niet de volledige browserlaadtijd.</p>
<style>
.ops-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin:18px 0}.ops-box,.ops-section{background:#fff;border:1px solid #dce5eb;border-radius:12px;padding:18px;margin-bottom:16px}.ops-box small{display:block;color:#607588}.ops-box strong{display:block;font-size:23px;margin:9px 0}.ops-box p,.ops-section p{color:#607588;font-size:13px}.ops-scroll{overflow:auto}.ops-table{width:100%;border-collapse:collapse;font-size:13px}.ops-table td,.ops-table th{text-align:left;padding:10px;border-bottom:1px solid #e8edf1;white-space:nowrap}.ops-table th{color:#607588}.ops-section h2{margin:0 0 12px;font-size:18px}.ops-section summary{cursor:pointer;font-weight:600}.ops-warn{color:#a56c17}.ops-ok{color:#17765a}
.ops-grid .ops-box{margin:0;min-width:0}.ops-grid .ops-box strong,.ops-grid .ops-box p{overflow-wrap:anywhere}
.ops-indicators{display:flex;flex-wrap:wrap;gap:12px;margin:12px 0}.ops-indicators>div{flex:1;min-width:120px;padding:12px;border:1px solid #dce5eb;border-radius:8px}.ops-indicators strong{display:block;font-size:20px}.ops-slow{color:#b43b3b;font-weight:700}.ops-chart-row{display:grid;grid-template-columns:130px minmax(0,1fr) 120px;gap:12px;align-items:center;margin:10px 0;font-size:12px}.ops-chart-track{height:12px;border-radius:6px;background:#edf2f6;overflow:hidden;display:flex}.ops-chart-sql{background:#527ca5}.ops-chart-other{background:#82c3bc}.ops-chart-legend{display:flex;gap:16px;flex-wrap:wrap;font-size:12px;color:#607588}.ops-chart-legend span:before{content:'';display:inline-block;width:10px;height:10px;margin-right:5px;border-radius:2px;background:#82c3bc}.ops-chart-legend span:first-child:before{background:#527ca5}.ops-controls{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.ops-controls select{padding:8px;border:1px solid #dce5eb;border-radius:7px;background:white}
</style>
@php
    $configCached = app()->configurationIsCached();
    $routesCached = app()->routesAreCached();
    $opcacheEnabled = filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN);
    $opcacheStatus = $opcacheEnabled && function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
    $opcacheActive = is_array($opcacheStatus) && !empty($opcacheStatus['opcache_enabled']);
@endphp
<div class="ops-grid">
<div class="ops-box"><small>Laravel-configuratiecache</small><strong class="{{ $configCached ? 'ops-ok' : 'ops-warn' }}">{{ $configCached ? 'Actief' : 'Uit' }}</strong><p>Sessie: {{ config('session.driver') }} · Cache: {{ config('cache.default') }}</p></div>
<div class="ops-box"><small>Laravel-routecache</small><strong class="{{ $routesCached ? 'ops-ok' : 'ops-warn' }}">{{ $routesCached ? 'Actief' : 'Uit' }}</strong><p>Gecompileerde routes</p></div>
<div class="ops-box"><small>PHP OPcache</small><strong class="{{ $opcacheActive ? 'ops-ok' : 'ops-warn' }}">{{ $opcacheActive ? 'Actief' : ($opcacheEnabled ? 'Niet bevestigd' : 'Uit') }}</strong><p>@if($opcacheActive){{ number_format(($opcacheStatus['memory_usage']['used_memory'] ?? 0)/1048576,1) }} MB gebruikt · {{ number_format(($opcacheStatus['memory_usage']['free_memory'] ?? 0)/1048576,1) }} MB vrij<br>{{ $opcacheStatus['opcache_statistics']['num_cached_scripts'] ?? 0 }} scripts · {{ number_format($opcacheStatus['opcache_statistics']['opcache_hit_rate'] ?? 0,1) }}% hitratio @elseif($opcacheEnabled)Ingeschakeld in configuratie; status niet beschikbaar @else PHP-bytecodecache niet actief @endif</p></div>
<div class="ops-box"><small>Monitoring</small><strong>{{ config('artelynx_operations.enabled') ? 'Actief' : 'Uit' }}</strong><p>Trage verzoeken en steekproef</p></div>
<div class="ops-box"><small>Databanklatentie</small><strong>{{ $latency!==null ? number_format($latency,1).' ms' : 'Onbekend' }}</strong><p>5 eenvoudige SQL-verzoeken</p></div>
<div class="ops-box"><small>Databankgrootte</small><strong>{{ $size!==null ? number_format($size/1048576,1).' MB' : 'Onbekend' }}</strong><p>Data en indexen, geschat</p></div>
<div class="ops-box"><small>Vrije schijfruimte</small><strong>{{ $disk!==false ? number_format($disk/1073741824,1).' GB' : 'Onbekend' }}</strong><p>Volume van Laravel-opslag</p></div>
<div class="ops-box"><small>CPU</small><strong>{{ $health && $health['age']<=180 ? $health['cpu_percent'].'%' : 'Onbekend' }}</strong><p>{{ $health ? 'Metingen: '.$health['age'].' sec oud' : 'Windows-monitoring niet verbonden' }}</p></div>
<div class="ops-box"><small>RAM</small><strong>{{ $health && $health['age']<=180 ? $health['ram_percent'].'%' : 'Onbekend' }}</strong><p>{{ $health ? number_format($health['ram_free_mb']/1024,1).' GB vrij bij laatste meting' : 'Geen meting' }}</p></div>
    <div class="ops-box"><small>PHP-versie</small><strong>{{ PHP_VERSION }}</strong><p>PHP {{ PHP_SAPI }}</p></div>
    <div class="ops-box"><small>Laravel-versie</small><strong>{{ app()->version() }}</strong><p>Applicatieframework</p></div>
    <div class="ops-box"><small>Databankserver</small><strong>{{ str_contains(strtolower((string)$version),'mariadb') ? 'MariaDB' : strtoupper($driver) }}</strong><p>{{ $version ?? 'Versie onbekend' }}</p></div>
    <div class="ops-box"><small>Databankverbinding</small><strong>{{ $local ? 'Lokaal' : 'Niet lokaal herkend' }}</strong><p>{{ $local ? 'Databank op lokale host' : 'Controleer verbindingsconfiguratie' }}</p></div>
</div>
@if($databaseError)<p class="ops-warn">Een deel van de databankdiagnostiek kon niet worden opgehaald.</p>@endif
<div class="ops-section"><h2>Serverhistoriek</h2>
<form method="GET" class="ops-controls">
<input type="hidden" name="period" value="{{ $period }}">
<label>Periode <select name="hardware_hours" onchange="this.form.submit()">@foreach([24=>'24 uur',168=>'7 dagen',720=>'30 dagen'] as $hours=>$label)<option value="{{ $hours }}" @selected($hardwareHours===$hours)>{{ $label }}</option>@endforeach</select></label>
</form>
<p>Gemiddelden per tijdvak. Ontbrekende metingen worden niet als nul getoond. Schijfruimte betreft het volume van de Windows-statusmap.</p>
@if(count($hardwareHistory))
@php
$chartEnd=time();
$chartStart=$chartEnd-$hardwareHours*3600;
$diskMax=max(1,collect($hardwareHistory)->max('disk') ?? 0);
@endphp
<div class="ops-scroll">
@foreach(['cpu'=>'CPU-belasting (%)','ram'=>'RAM-gebruik (%)','disk'=>'Vrije schijfruimte (GB)'] as $metric=>$label)
<h3 style="font-size:14px">{{ $label }}</h3>
@if(collect($hardwareHistory)->whereNotNull($metric)->count())
<svg viewBox="0 0 760 150" style="width:100%;min-width:380px;max-height:180px" role="img" aria-label="{{ $label }}">
@php($scale=$metric==='disk' ? $diskMax : 100)
@foreach([0,25,50,75,100] as $tick)
<line x1="52" x2="748" y1="{{ 122-$tick*1.1 }}" y2="{{ 122-$tick*1.1 }}" stroke="#dce5eb"/>
<text x="46" y="{{ 126-$tick*1.1 }}" text-anchor="end" font-size="10" fill="#607588">{{ round($scale*$tick/100,1) }}</text>
@endforeach
@foreach($hardwareHistory as $point)
@if($point[$metric]!==null)
@php($x=52+696*max(0,min(1,($point['at']-$chartStart)/($chartEnd-$chartStart))))
@php($y=122-110*min(1,$point[$metric]/$scale))
<circle cx="{{ $x }}" cy="{{ $y }}" r="2.8" fill="{{ $metric==='cpu' ? '#527ca5' : ($metric==='ram' ? '#17765a' : '#a56c17') }}"><title>{{ date('d/m H:i',$point['at']) }}: {{ $point[$metric] }} ({{ $point['count'] }} metingen)</title></circle>
@endif
@endforeach
<text x="52" y="144" font-size="11" fill="#607588">{{ date('d/m H:i',$chartStart) }}</text><text x="748" y="144" text-anchor="end" font-size="11" fill="#607588">{{ date('d/m H:i',$chartEnd) }}</text>
</svg>
@else<p>Geen metingen voor dit onderdeel.</p>@endif
@endforeach
</div>
@else<p>Nog geen historische gegevens. De Windows-meettaak bouwt de historiek automatisch op.</p>@endif
</div>
<div class="ops-section"><h2>Verzoekmetingen</h2>
<form method="GET" class="ops-controls"><input type="hidden" name="hardware_hours" value="{{ $hardwareHours }}"><label>Periode <select name="period" onchange="this.form.submit()">@foreach(['15'=>'15 minuten','60'=>'1 uur','1440'=>'24 uur','all'=>'Beschikbare metingen'] + ($baseline ? ['baseline'=>'Sinds nieuwe meting'] : []) as $key=>$label)<option value="{{ $key }}" @selected((string)$period===(string)$key)>{{ $label }}</option>@endforeach</select></label><button class="btn" type="submit">Vernieuwen</button><label><input id="ops-refresh" type="checkbox"> Automatisch vernieuwen (60 sec)</label></form>
<form method="POST" action="{{ route('platform.operations.baseline') }}" class="ops-controls" style="margin-top:12px">@csrf<button class="btn" type="submit">Nieuwe meetperiode starten</button><small>Oude logs blijven behouden.</small></form>
@if($baseline && $period==='baseline')<p>Meetperiode gestart op {{ $baseline }} (servertijd).</p>@endif
<p>{{ count($rows) }} gemeten verzoeken. @if((int)config('artelynx_operations.sample_percent')>=100) De huidige instelling registreert alle verzoeken; oudere metingen kunnen een steekproef zijn. @else Trage en mislukte verzoeken plus een steekproef van overige verzoeken. @endif Maximaal 2000 recente regels uit de logs van vandaag en gisteren.</p>
<div class="ops-indicators">
<div><small>HTTP 4xx geregistreerd</small><strong>{{ $errors['4xx'] }}</strong></div>
<div><small>HTTP 5xx geregistreerd</small><strong class="{{ $errors['5xx'] ? 'ops-slow' : 'ops-ok' }}">{{ $errors['5xx'] }}</strong></div>
<div><small>Status onbekend</small><strong>{{ $errors['unknown'] }}</strong></div>
</div>
<p>Indicatie gemiddelde verwerking: groen tot 200 ms, oranje vanaf 200 ms, rood vanaf 500 ms. Geen browsermeting.</p>
<div class="ops-scroll"><table class="ops-table"><thead><tr><th>Route</th><th>Metingen</th><th>Gem. ms</th><th>P95 ms</th><th>Max. ms</th><th>SQL-query's gem.</th><th>SQL ms gem.</th></tr></thead><tbody>
@forelse($summary as $row)<tr><td>{{ $row['route'] }}</td><td>{{ $row['count'] }}</td><td class="{{ $row['avg']>=500 ? 'ops-slow' : ($row['avg']>=200 ? 'ops-warn' : 'ops-ok') }}">{{ number_format($row['avg'],1) }}</td><td>{{ number_format($row['p95'],1) }}</td><td>{{ number_format($row['max'],1) }}</td><td>{{ number_format($row['queries'],1) }}</td><td>{{ number_format($row['sql'],1) }}</td></tr>@empty<tr><td colspan="7">Nog geen metingen.</td></tr>@endforelse
</tbody></table></div></div>
<div class="ops-section"><h2>Verwerkingstijd per uur</h2>
<p>Gemiddelde totale verwerkingstijd met het SQL-aandeel, in milliseconden.</p>
@php($chartMax = max(1,collect($hourly)->max('avg') ?? 0))
<div class="ops-chart-legend"><span>SQL-verwerking</span><span>Overige verwerking</span></div>
@forelse($hourly as $row)
<div class="ops-chart-row"><span>{{ $row['hour'] }}</span><div class="ops-chart-track" role="img" aria-label="Totaal {{ round($row['avg'],1) }} ms, SQL {{ round($row['sql'],1) }} ms"><span class="ops-chart-sql" style="width:{{ min($row['sql'],$row['avg'])/$chartMax*100 }}%"></span><span class="ops-chart-other" style="width:{{ max(0,$row['avg']-$row['sql'])/$chartMax*100 }}%"></span></div><span>{{ number_format($row['avg'],1) }} ms</span></div>
@empty<p>Nog geen meetgegevens.</p>@endforelse
</div>
<div class="ops-section"><details><summary>Herhaalde SQL-querypatronen ({{ count($repeated) }})</summary><p>Dezelfde geanonimiseerde SQL-vorm kan verschillende parameters hebben. Dit zijn onderzoekspunten, geen bewezen overbodige query's. Maximaal acht groepen per verzoek worden bewaard.</p><div class="ops-scroll"><table class="ops-table"><tr><th>Route</th><th>Fingerprint</th><th>Verzoeken</th><th>Uitvoeringen</th><th>Max. per verzoek</th><th>Totaal SQL ms</th></tr>@forelse($repeated as $row)<tr><td>{{ $row['route'] }}</td><td>{{ $row['hash'] }}</td><td>{{ $row['requests'] }}</td><td>{{ $row['calls'] }}</td><td>{{ $row['max_calls'] }}</td><td>{{ number_format($row['ms'],1) }}</td></tr>@empty<tr><td colspan="6">Nog geen herhaalde patronen geregistreerd.</td></tr>@endforelse</table></div></details></div>
<div class="ops-section"><details><summary>Verloop per uur</summary><div class="ops-scroll"><table class="ops-table"><tr><th>Uur</th><th>Metingen</th><th>Gem. ms</th></tr>@foreach($hourly as $row)<tr><td>{{ $row['hour'] }}</td><td>{{ $row['count'] }}</td><td>{{ number_format($row['avg'],1) }}</td></tr>@endforeach</table></div></details></div>
<div class="ops-section"><details><summary>Laatste 30 verzoeken</summary><div class="ops-scroll"><table class="ops-table"><tr><th>Tijd</th><th>Route</th><th>Status</th><th>ms</th><th>SQL</th><th>SQL ms</th><th>RAM MB</th></tr>@foreach($recent as $row)<tr><td>{{ $row['at'] }}</td><td>{{ $row['route'] }}</td><td>{{ $row['status'] ?? 'Onbekend' }}</td><td>{{ $row['duration_ms'] }}</td><td>{{ $row['sql_queries'] }}</td><td>{{ $row['sql_time_ms'] }}</td><td>{{ $row['memory'] }}</td></tr>@endforeach</table></div></details></div>
<div class="ops-section"><h2>Indexanalyse</h2><p>Alleen-lezen controle van mogelijke indexen. Een ontbrekende index is een onderzoekspunt, geen bewezen optimalisatie.</p><div class="ops-scroll"><table class="ops-table"><tr><th>Tabel</th><th>Kolommen</th><th>Beoordeling</th><th>Bestaande index</th></tr>@forelse($indexes as $row)<tr><td>{{ $row['table'] }}</td><td>{{ implode(', ',$row['columns']) }}</td><td class="{{ $row['status']==='covered' ? 'ops-ok' : 'ops-warn' }}">{{ ['covered'=>'Gedekt','review'=>'Onderzoeken','unavailable'=>'Niet beschikbaar'][$row['status']] }}</td><td>{{ $row['index'] ?? '—' }}</td></tr>@empty<tr><td colspan="4">Geen indexanalyse beschikbaar.</td></tr>@endforelse</table></div></div>
<div class="ops-section"><details><summary>Tabellen en opslag ({{ count($tableSizes) }})</summary><div class="ops-scroll"><table class="ops-table"><tr><th>Tabel</th><th>Geschat aantal rijen</th><th>Data MB</th><th>Index MB</th></tr>@foreach($tableSizes as $row)<tr><td>{{ $row->table_name }}</td><td>{{ $row->estimated_rows }}</td><td>{{ number_format($row->data_bytes/1048576,2) }}</td><td>{{ number_format($row->index_bytes/1048576,2) }}</td></tr>@endforeach</table></div></details></div>
<div class="ops-section"><details><summary>Volledige indexinventaris ({{ count($inventory) }})</summary><div class="ops-scroll"><table class="ops-table"><tr><th>Tabel</th><th>Index</th><th>Kolommen</th><th>Uniek</th><th>Type</th></tr>@foreach($inventory as $row)<tr><td>{{ $row['table'] }}</td><td>{{ $row['name'] }}</td><td>{{ implode(', ',$row['columns']) }}</td><td>{{ $row['unique'] ? 'Ja' : 'Nee' }}</td><td>{{ $row['type'] }}</td></tr>@endforeach</table></div></details></div>
<script>
(()=>{const box=document.getElementById('ops-refresh');if(!box)return;let timer;try{box.checked=sessionStorage.getItem('artelynx.ops.refresh')==='1';}catch(e){}const apply=()=>{clearInterval(timer);if(box.checked)timer=setInterval(()=>{if(!document.hidden)location.reload();},60000);};box.addEventListener('change',()=>{try{sessionStorage.setItem('artelynx.ops.refresh',box.checked?'1':'0');}catch(e){}apply();});apply();})();
</script>
@endsection
