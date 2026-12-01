@extends('layouts.platform')
@section('page-title','Beveiliging')
@section('content')
<h1>Beveiliging</h1>
<p>Technische controle van de actuele applicatieconfiguratie. Alleen beschikbaar voor actieve platformbeheerders.</p>
<style>
.sec-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;margin:18px 0}.sec-card{background:#fff;border:1px solid #dce5eb;border-radius:12px;padding:18px;min-width:0}.sec-card small,.sec-card p{color:#607588;font-size:13px;overflow-wrap:anywhere}.sec-card strong{display:block;font-size:21px;margin:9px 0}.sec-ok{color:#17765a}.sec-warn{color:#a56c17}.sec-manual li{margin:8px 0}
</style>
<div class="sec-grid">
@foreach($checks as [$label,$ok,$hint])
<div class="sec-card"><small>{{ $label }}</small><strong class="{{ $ok ? 'sec-ok' : 'sec-warn' }}">{{ $ok ? 'In orde' : 'Aandachtspunt' }}</strong><p>{{ $hint }}</p></div>
@endforeach
</div>
<div class="sec-card sec-manual">
<h2>Handmatig te verifiëren</h2>
<p>Deze controles kunnen niet betrouwbaar worden afgeleid uit de Laravel-configuratie. Een groen overzicht is geen volledige beveiligingsaudit.</p>
<ul>
<li>TLS-certificaat, HTTPS-omleiding, HSTS en externe responseheaders.</li>
<li>Apache DocumentRoot uitsluitend op public; geen toegang tot .env, logs, Git of private uploads.</li>
<li>NTFS-rechten op configuratie, sessies, logs, uploads en back-ups.</li>
<li>Databankaccount met minimale rechten; afhankelijkheden controleren met composer audit.</li>
<li>Tenantisolatie, objectautorisatie, MFA, privacy en bewaartermijnen.</li>
<li>Versleutelde externe back-ups en een geteste herstelprocedure.</li>
</ul>
</div>
@endsection
