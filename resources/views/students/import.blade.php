@extends($layout)
@section('title','Leerlingen importeren')
@section('page-title','Leerlingen')
@section('content')
<div class="page-header"><h1>Leerlingen importeren uit DKO3</h1><p>{{ $school->name }} · Voeg leerlingen en hun domeininschrijvingen in één keer toe, op basis van het DKO3-stamnummer. Controleer eerst het voorbeeld voordat je importeert.</p></div>
@if($errors->any())<div class="si-errors"><strong>Er is niets geïmporteerd.</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
@if(session('import_errors'))<ul>@foreach(session('import_errors') as $line)<li>{{ $line }}</li>@endforeach</ul>@endif</div>@endif
<div class="card si-main" style="max-width:960px">
<h2>1. Leerlingen en hun domeinen importeren</h2>
<p>Ga in DKO3 naar <strong>Lijsten → Alle inschrijvingen</strong>. Exporteer het bestand voor het gekozen schooljaar met de kolommen <code>stamnummer</code>, <code>naam</code>, <code>voornaam</code> en <code>domein</code>.</p>
<p>Artelynx maakt <strong>één leerling per stamnummer</strong> aan en koppelt de bijbehorende domeinen (Beeld, Muziek of Woord). Een leerling in meerdere domeinen wordt niet dubbel aangemaakt.</p>
<form method="POST" action="{{ route($platform ? 'platform.education.imports.preview' : 'school.education.imports.preview', $platform ? ['school_id'=>$school->id] : []) }}" enctype="multipart/form-data">
@csrf
<input type="hidden" name="type" value="domains">
<label class="si-year">Schooljaar<input type="text" name="school_year" pattern="20[0-9]{2}-20[0-9]{2}" value="{{ old('school_year','2026-2027') }}" required><small>Bijvoorbeeld 2026-2027.</small></label>
<label class="si-year">DKO3-export ‘Alle inschrijvingen’ (XLSX of CSV)<input type="file" name="file" accept=".xlsx,.csv" required></label>
<div class="si-info"><strong>Waarom zijn er meer inschrijvingen dan leerlingen?</strong><p>In je DKO3-voorbeeld zijn er 600 leerlingen en 647 domeininschrijvingen. Een leerling kan bijvoorbeeld zowel Muziek als Beeld volgen. De aantallen bewijzen niet automatisch dat beide lijsten exact dezelfde stamnummers bevatten.</p></div>
<div class="si-actions"><a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.index' : 'school.students.index', $platform ? ['school_id'=>$school->id] : []) }}">Terug naar leerlingen</a><button type="submit" class="btn">Bestand controleren</button></div>
</form>
</div>
<div class="card si-secondary" style="max-width:960px;margin-top:18px">
<h2>2. Daarna: vakken koppelen aan leerlingen</h2>
<p>Wanneer de leerlingen en domeinen geïmporteerd zijn, kun je de DKO3-lijst <strong>Alle vakken</strong> importeren. Hiermee koppel je vakken, leerkrachten, graden en vestigingsplaatsen aan bestaande leerlingen.</p>
<a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id'=>$school->id] : []) + ['mode'=>'subjects']) }}#di-subject-import">Vakken en leerkrachten koppelen</a>
</div>
<details class="card si-secondary" style="max-width:960px;margin-top:18px">
<summary><strong>Alleen leerlingen importeren (zonder domeinen)</strong></summary>
<div class="si-legacy">
<p>Gebruik dit uitsluitend als je extra leerlingen wilt toevoegen die niet in <strong>Alle inschrijvingen</strong> voorkomen. Deze import koppelt geen domeinen of vakken.</p>
<form method="POST" action="{{ route($platform ? 'platform.students.preview' : 'school.students.preview', $platform ? ['school_id'=>$school->id] : []) }}" enctype="multipart/form-data">@csrf
<p>DKO3-lijst <strong>Alle leerlingen</strong>: <code>stamnummer</code>, <code>naam</code>, <code>voornaam</code>.</p>
<label class="si-year">Schooljaar<input type="text" name="school_year" pattern="20[0-9]{2}-20[0-9]{2}" value="{{ old('school_year','2026-2027') }}" required></label>
<label class="si-year">DKO3-bestand (XLSX/CSV)<input type="file" name="file" accept=".xlsx,.csv" required></label>
<div class="si-actions"><button class="btn btn-secondary" type="submit">Alleen leerlingen controleren</button></div>
</form>
</div>
</details>
@endsection
@push('styles')<style>.si-errors{padding:16px;background:#fff0f0;color:#9b3232;border-radius:10px;margin-bottom:15px}.card p{line-height:1.8;color:#718096;font-size:12px}.card input[type=file]{display:block;width:100%;border:1px solid #d4dfe8;border-radius:9px;padding:13px;margin:16px 0 22px}.si-year{display:flex;flex-direction:column;gap:6px;font-size:12px;font-weight:700;margin-top:15px}.si-year input{max-width:260px;border:1px solid #d4dfe8;border-radius:9px;padding:11px}.si-year small{font-weight:400;color:#718096}.si-info{background:#edf8f7;border:1px solid #d5eae8;padding:17px;border-radius:10px;font-size:12px}.si-info p{margin:6px 0 0}.si-actions{display:flex;justify-content:flex-end;gap:12px;margin-top:20px}.si-main h2,.si-secondary h2{font-size:18px;margin:0 0 10px}.si-secondary summary{cursor:pointer;font-size:15px;list-style:disclosure-closed}.si-secondary[open] summary{list-style:disclosure-open}.si-legacy{padding-top:12px}</style>@endpush
