@extends($layout)
@section('title', 'DKO3-imports')
@section('page-title', 'DKO3-imports')

@section('content')
<div class="page-header">
    <h1>{{ request('mode') === 'subjects' ? 'Leerling-vakken importeren' : 'Onderwijsgegevens importeren uit DKO3' }}</h1>
    <p>{{ $school->name }} · Controleer eerst het bestand voordat je de gegevens importeert.</p>
</div>

@if(session('success'))
    <div class="di-feedback di-success">{{ session('success') }}</div>
@endif

@if($errors->any())
    <div class="di-feedback di-error">
        <strong>De import is niet uitgevoerd.</strong>
        @foreach($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
        @if(session('import_errors'))
            @foreach(session('import_errors') as $error)
                <p>{{ $error }}</p>
            @endforeach
        @endif
    </div>
@endif

@if(request('mode') === 'subjects')
    <section class="card di-upload" id="di-subject-import">
        <h2>DKO3-bestand Alle vakken importeren</h2>
        <p>Exporteer in DKO3 <strong>Lijsten → Alle vakken</strong>. Artelynx koppelt bestaande leerlingen aan hun vakken, leerkrachten, graden en vestigingsplaatsen.</p>
        <p><strong>Kolommen:</strong> leerling, vak, graad, vestigingsplaats, leerkracht.</p>
        <form method="POST" enctype="multipart/form-data" action="{{ route($platform ? 'platform.education.imports.preview' : 'school.education.imports.preview', $platform ? ['school_id' => $school->id] : []) }}">
            @csrf
            <input type="hidden" name="type" value="subjects">
            <label for="dko-subject-year">Schooljaar</label>
            <input id="dko-subject-year" type="text" name="school_year" required pattern="20[0-9]{2}-20[0-9]{2}" value="{{ old('school_year', '2026-2027') }}">
            <label for="dko-subject-file">DKO3-bestand (XLSX/CSV)</label>
            <input id="dko-subject-file" type="file" name="file" accept=".xlsx,.csv" required>
            <button type="submit" class="btn">Bestand controleren</button>
        </form>
    </section>
@else
    <section class="card di-upload">
        <h2>Stap 1 — Leerlingen en domeininschrijvingen</h2>
        <p>Gebruik DKO3 <strong>Lijsten → Alle inschrijvingen</strong>. Artelynx koppelt de leerlingen op stamnummer aan hun domeinen voor het gekozen schooljaar.</p>
        <p><strong>Kolommen:</strong> stamnummer, naam, voornaam, domein.</p>
        <form method="POST" enctype="multipart/form-data" action="{{ route($platform ? 'platform.education.imports.preview' : 'school.education.imports.preview', $platform ? ['school_id' => $school->id] : []) }}">
            @csrf
            <input type="hidden" name="type" value="domains">
            <label for="dko-domain-year">Schooljaar</label>
            <input id="dko-domain-year" type="text" name="school_year" required pattern="20[0-9]{2}-20[0-9]{2}" value="{{ old('school_year', '2026-2027') }}">
            <label for="dko-domain-file">DKO3-bestand (XLSX/CSV)</label>
            <input id="dko-domain-file" type="file" name="file" accept=".xlsx,.csv" required>
            <button type="submit" class="btn">Bestand controleren</button>
        </form>
    </section>
    <section class="card di-info">
        <h2>Stap 2 — Vakken en lesgegevens</h2>
        <p>Na de leerlingenimport kun je de DKO3-lijst <strong>Alle vakken</strong> inlezen om leerlingen aan hun vakken, leerkrachten en vestigingen te koppelen.</p>
        <a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', ($platform ? ['school_id' => $school->id] : []) + ['mode' => 'subjects']) }}">Open de vakkenimport</a>
    </section>
@endif

<section class="card di-info">
    <h2>Veilige import</h2>
    <p>Er worden pas gegevens opgeslagen nadat je het voorbeeld hebt gecontroleerd en de import hebt bevestigd. Onduidelijke koppelingen blokkeren de import. Ontbrekende leerlingen worden niet zomaar verwijderd of gedeactiveerd.</p>
</section>
@endsection

@push('styles')
<style>
.di-upload,.di-info{width:100%;max-width:950px;min-width:0;margin:0 0 18px;box-sizing:border-box}
.di-upload h2,.di-info h2{margin:0 0 14px;font-size:18px}
.di-upload p,.di-info p{font-size:12px;line-height:1.75;color:#52657b;overflow-wrap:anywhere}
.di-upload form{display:flex;flex-direction:column;align-items:flex-start;gap:8px;margin-top:18px;max-width:100%}
.di-upload label{font-size:12px;font-weight:700;margin-top:9px}
.di-upload input{width:100%;max-width:100%;min-width:0;box-sizing:border-box;border:1px solid #d0e0e7;border-radius:8px;padding:10px;font:inherit;font-size:12px;background:#fff;color:#152f45}
.di-upload input[type=file]{min-height:44px}
.di-upload button{margin-top:12px}
.di-feedback{padding:14px;border-radius:9px;margin:0 0 18px;max-width:950px}
.di-error{background:#fff0f0;color:#94333f}.di-success{background:#e9f7ee;color:#216d48}
</style>
@endpush
