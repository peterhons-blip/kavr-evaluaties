@extends($layout)
@section('title','Leerlingen importeren')
@section('page-title','Leerlingen')
@section('content')
<div class="page-header"><h1>Leerlingen importeren uit DKO3</h1><p>{{ $school->name }} · Eerst de leerlingendossiers, daarna de lessenwerklijst.</p></div>
@if($errors->any())<div class="si-errors"><strong>Er is niets geïmporteerd.</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
@if(session('import_errors'))<ul>@foreach(session('import_errors') as $line)<li>{{ $line }}</li>@endforeach</ul>@endif</div>@endif
<div class="card si-main" style="max-width:960px">
<h2>1. Leerlingenwerklijst</h2>
<p>Gebruik de opgeslagen DKO3-werklijst met <strong>één lijn per leerling</strong>. Leerlingen worden op stamnummer bijgewerkt, met persoon-ID als extra identificatiecontrole en roepnaam indien aanwezig. Er worden geen leerlingen verwijderd als ze niet in het bestand staan.</p>
<form method="POST" action="{{ route($platform ? 'platform.students.preview' : 'school.students.preview', $platform ? ['school_id'=>$school->id] : []) }}" enctype="multipart/form-data">
@csrf
<label class="si-year">Schooljaar<input type="text" name="school_year" pattern="20[0-9]{2}-20[0-9]{2}" value="{{ old('school_year','2026-2027') }}" required></label>
<label class="si-year">Leerlingenwerklijst (XLSX of CSV)<input type="file" name="file" accept=".xlsx,.csv" required></label>
<div class="si-info"><strong>Verwachte kolommen</strong><p>stamnummer, naam, voornaam, persoonid, roepnaam. Domeinen worden volledig gekoppeld via de lessenwerklijst; één leerling kan immers meerdere domeinen volgen.</p></div>
<div class="si-actions"><a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.index' : 'school.students.index', $platform ? ['school_id'=>$school->id] : []) }}">Terug naar leerlingen</a><button type="submit" class="btn">Bestand controleren</button></div>
</form>
</div>
<div class="card si-secondary" style="max-width:960px;margin-top:18px">
<h2>2. Lessen en vaktoewijzingen importeren</h2>
<p>Importeer daarna de DKO3-werklijst met <strong>één lijn per les</strong>. Deze koppelt domeinen, vakken, leerjaren, leerkrachten, vestigingen, les-ID's en lesmomenten aan bestaande leerlingendossiers. De groepsindeling wordt bij de eindcontrole voorbereid.</p>
<a class="btn" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id'=>$school->id] : []) + ['mode'=>'subjects']) }}">Lessenimport openen</a>
</div>
<details class="card si-secondary" style="max-width:960px;margin-top:18px">
<summary><strong>Oud formaat: leerlingen en domeinen importeren</strong></summary>
<div class="si-legacy">
<p>Optioneel voor oudere DKO3-exports met één regel per domein, in het formaat Muziek (Mu). Gebruik voor de nieuwe werklijsten bovenstaande twee stappen.</p>
<form method="POST" action="{{ route($platform ? 'platform.education.imports.preview' : 'school.education.imports.preview', $platform ? ['school_id'=>$school->id] : []) }}" enctype="multipart/form-data">@csrf
<input type="hidden" name="type" value="domains">
<label class="si-year">Schooljaar<input type="text" name="school_year" pattern="20[0-9]{2}-20[0-9]{2}" value="{{ old('school_year','2026-2027') }}" required></label>
<label class="si-year">DKO3-bestand (XLSX/CSV)<input type="file" name="file" accept=".xlsx,.csv" required></label>
<div class="si-actions"><button class="btn btn-secondary" type="submit">Domeinen controleren</button></div>
</form>
</div>
</details>
@endsection
@push('styles')<style>.si-errors{padding:16px;background:#fff0f0;color:#9b3232;border-radius:10px;margin-bottom:15px}.card p{line-height:1.8;color:#718096;font-size:12px}.card input[type=file]{display:block;width:100%;border:1px solid #d4dfe8;border-radius:9px;padding:13px;margin:16px 0 22px}.si-year{display:flex;flex-direction:column;gap:6px;font-size:12px;font-weight:700;margin-top:15px}.si-year input{max-width:260px;border:1px solid #d4dfe8;border-radius:9px;padding:11px}.si-year small{font-weight:400;color:#718096}.si-info{background:#edf8f7;border:1px solid #d5eae8;padding:17px;border-radius:10px;font-size:12px}.si-info p{margin:6px 0 0}.si-actions{display:flex;justify-content:flex-end;gap:12px;margin-top:20px}.si-main h2,.si-secondary h2{font-size:18px;margin:0 0 10px}.si-secondary summary{cursor:pointer;font-size:15px;list-style:disclosure-closed}.si-secondary[open] summary{list-style:disclosure-open}.si-legacy{padding-top:12px}</style>@endpush
