@extends($layout)
@section('title','DKO3 onderwijsimports')
@section('page-title','DKO3 onderwijsimports')
@section('content')
<div class="page-header"><h1>{{ request('mode') === 'subjects' ? 'Vakinschrijvingen koppelen vanuit DKO3' : 'DKO3-imports' }}</h1>
<p>{{ $school->name }} · {{ request('mode') === 'subjects' ? 'Koppel bestaande leerlingen aan hun vakken, leerkrachten, graden en vestigingsplaatsen.' : 'Importeer leerling- en domeingegevens bij Leerlingen; koppel vervolgens vakken vanuit DKO3.' }}</p>
</div>
@if(request('mode') !== 'subjects')
<div class="card di-panel di-explain">
<h2>Welke lijst uit DKO3 gebruik je?</h2>
<div class="di-list-examples">
<div><strong>Lijsten → Alle leerlingen</strong><small>600 regels in je voorbeeld · één regel per leerling</small><p>Kolommen: <code>stamnummer</code>, <code>naam</code>, <code>voornaam</code>. Dit zijn unieke leerlingdossiers.</p></div>
<div><strong>Lijsten → Alle inschrijvingen</strong><small>647 regels in je voorbeeld · één regel per leerling én domein</small><p>Kolommen: <code>stamnummer</code>, <code>naam</code>, <code>voornaam</code>, <code>domein</code>. <strong>Gebruik deze lijst bij stap 1.</strong> Eén leerling kan tweemaal voorkomen, bijvoorbeeld voor Beeld én Muziek.</p></div>
<div><strong>Lijsten → Alle vakken</strong><small>1.119 regels in je voorbeeld · één regel per vaktoewijzing</small><p>Kolommen: <code>leerling</code>, <code>vak</code>, <code>leerkracht</code>, <code>vestigingsplaats</code>, <code>graad</code>. <strong>Gebruik deze lijst bij stap 2.</strong></p></div>
</div>
<p class="di-note"><strong>Waarom 600 versus 647?</strong> Dat zijn 600 leerlingen tegenover 647 domeininschrijvingen, dus 47 extra inschrijvingsregels. Of precies dezelfde 600 leerlingen in beide bestanden zitten, controleren we op het unieke stamnummer. Het aantal regels alleen bewijst dat niet. De eerste twee lijsten hoef je dus niet standaard allebei te importeren.</p>
</div>
@endif
@if(session('success'))<div class="di-ok">{{ session('success') }}</div>@endif
@if($errors->any())<div class="di-error"><strong>Import niet uitgevoerd.</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach@if(session('import_errors'))@foreach(session('import_errors') as $err)<p>{{ $err }}</p>@endforeach@endif</div>@endif
<div class="di-grid {{ request('mode')==='subjects' ? 'di-single-import' : '' }}">
@foreach([
 ['type'=>'domains','title'=>'Stap 1 — Leerlingen en domeininschrijvingen','filename'=>'alle_inschrijvingen_2026-2027.xlsx',
  'columns'=>'stamnummer, naam, voornaam, domein', 'explanation'=>'Kies in DKO3 Lijsten → Alle inschrijvingen. Artelynx maakt ontbrekende leerlingen aan op basis van het unieke stamnummer en koppelt de domeinen voor dit schooljaar. Een leerling die in twee domeinen zit, krijgt één dossier met twee inschrijvingen. Adressen worden niet geïmporteerd. De controle toont het aantal verschillende stamnummers.'],
 ['type'=>'subjects','title'=>'Stap 2 — Vakken en lesgegevens per leerling','filename'=>'werklijst_allevakken.xlsx',
  'columns'=>'leerling, vak, graad, vestigingsplaats, leerkracht',
  'explanation'=>'Kies in DKO3 Lijsten → Alle vakken. Artelynx koppelt per leerling het vak, de graad-/leerjaarcode, leerkracht en vestigingsplaats. Leerlingen, vakken, personeel en vestigingen moeten al bestaan. Onduidelijke koppelingen blokkeren de import.'],
] as $step)
@if(request('mode') !== 'subjects' || $step['type'] === 'subjects')
<div class="card di-panel" @if($step['type']==='subjects') id="di-subject-import" @endif>
<h2>{{ request('mode')==='subjects' ? 'DKO3-bestand Alle vakken importeren' : $step['title'] }}</h2>
<p>{{ $step['explanation'] }}</p>
<p><strong>Export:</strong> {{ $step['filename'] }}<br><strong>Kolommen:</strong> {{ $step['columns'] }}</p>
<form method="POST" enctype="multipart/form-data" action="{{ route($platform ? 'platform.education.imports.preview' : 'school.education.imports.preview', $platform ? ['school_id'=>$school->id] : []) }}">
@csrf
<input type="hidden" name="type" value="{{ $step['type'] }}">
<label>Schooljaar<input type="text" name="school_year" required pattern="20[0-9]{2}-20[0-9]{2}" value="{{ old('school_year', '2026-2027') }}" placeholder="2026-2027"></label>
<label>DKO3-bestand (XLSX/CSV)<input type="file" name="file" accept=".xlsx,.csv" required></label>
<button class="btn" type="submit">Bestand controleren</button>
</form>
</div>
@endif
@endforeach
</div>
@if(request('mode') !== 'subjects')
<div class="card di-panel">
<h2>Vestigingsplaatsen uit het DKO3-bestand</h2>
<p>De vakkenexport vermeldt acht leslocaties: Voeren, Zichen, Zichen (Jeugdhuis), GBS De Klinker Riemst, Val-Meer (De Bond), Herderen, Kanne en Vlijtingen.</p>
<p>De import probeert deze namen uitsluitend binnen de geselecteerde academie te koppelen aan <strong>Vestigingsplaatsen</strong>. Als een vestigingsplaats nog niet bestaat of een andere benaming heeft, wordt dat in het voorbeeld gemeld en worden geen gegevens opgeslagen. Maak of corrigeer de vestiging eerst in Schoolbeheer. Leerlingdossiers zelf krijgen geen vaste vestigingsplaats: die volgt uit hun vakinschrijvingen.</p>
</div>

@endif
@if(request('mode') !== 'subjects')
<div class="card di-panel"><h2>Wanneer toch ‘Alle leerlingen’ apart importeren?</h2><p>Als de lijst Alle leerlingen stamnummers bevat die niet voorkomen in Alle inschrijvingen, kun je die ontbrekende leerlingdossiers met de aparte leerlingenimport aanvullen. Vergelijk daarvoor de unieke stamnummers, niet het aantal rijen. Een leerling zonder domeininschrijving kan anders ontbreken in Artelynx.</p><a class="btn btn-secondary" href="{{ route($platform ? 'platform.students.import' : 'school.students.import', $platform ? ['school_id'=>$school->id] : []) }}">Aparte leerlingenimport openen</a></div>
@endif
<div class="card di-panel"><h2>Veilige import</h2><p>Beide imports zijn afzonderlijk opnieuw uitvoerbaar. Afwezigheid in een export verwijdert of deactiveert niemand. Er worden geen wijzigingen doorgevoerd zonder voorbeeldscherm en bevestiging. De vakkenimport maakt bij onbekende of dubbelzinnige koppelingen geen gok.</p>
<a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.index' : 'school.education.index', $platform ? ['school_id'=>$school->id] : []) }}">Terug naar domeinen en vakken</a></div>
@endsection
@push('styles')<style> .di-explain{margin-bottom:18px}.di-list-examples{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.di-list-examples>div{border:1px solid #dfeaf0;border-radius:10px;padding:14px;background:#f8fbfc}.di-list-examples strong,.di-list-examples small{display:block}.di-list-examples strong{font-size:13px}.di-list-examples small{color:#60748a;font-size:11px;margin:6px 0}.di-list-examples p{margin:8px 0 0}.di-list-examples code{font-size:11px}.di-note{background:#edf7f8;border-radius:8px;padding:12px;margin:16px 0 0!important}.di-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:18px}.di-grid.di-single-import{grid-template-columns:minmax(0,1fr);width:100%;max-width:980px;margin-left:0;margin-right:auto}.di-single-import>.di-panel{min-width:0;max-width:100%}.di-panel{min-width:0;max-width:100%;overflow-wrap:anywhere}.di-panel h2{font-size:18px}.di-panel p{line-height:1.7;color:#52657b;font-size:12px}.di-panel label{display:flex;flex-direction:column;gap:7px;font-weight:700;font-size:12px;margin:12px 0}.di-panel input{height:40px;max-width:100%;min-width:0;width:100%;border:1px solid #d0e0e7;border-radius:8px;padding:8px}.di-panel input[type=file]{height:auto}.di-error,.di-ok{padding:14px;border-radius:8px;margin-bottom:14px;background:#fff0f0;color:#94333f}.di-ok{background:#e9f7ee;color:#216d48}@media(max-width:760px){.di-grid,.di-list-examples{grid-template-columns:1fr}}</style>@endpush
