@extends($layout)
@section('title','Controle DKO3-import')
@section('page-title','DKO3 onderwijsimports')
@section('content')
@if(session('success'))<div class="dp-ok">{{ session('success') }}</div>@endif
<div class="page-header"><h1>Controleer {{ $type === 'domains' ? 'domeininschrijvingen' : 'vakinschrijvingen' }}</h1>
<p>{{ $school->name }} · {{ $schoolYear }} · {{ $total }} regels. Nog niets gewijzigd.</p>
@if($type === 'domains')<p><strong>{{ $newStudents }} nieuwe leerlingdossiers</strong> worden toegevoegd als je bevestigt. De domeininschrijvingen worden daarnaast per schooljaar gekoppeld. Bestaande leerlingdossiers worden niet overschreven.</p>@endif
</div>
@if($errors)<div class="dp-error"><strong>{{ $blocked }} regels vragen aandacht.</strong>
<p>@if($canRestoreDeleted)Alle problemen in dit voorbeeld komen door eerder verwijderde leerlingen. Herstel alleen deze leerlingen hieronder en bekijk de import daarna opnieuw.@elseif($type === 'domains')De import is geblokkeerd omdat één of meer leerling- of domeinkoppelingen aandacht vragen. Controleer de meldingen en corrigeer ze eerst.@elseif($canResolve)Kies bij de dubbelzinnige leerlingnamen het juiste stamnummer. Pas na jouw keuze kan de import worden uitgevoerd.@else De import is geblokkeerd zolang koppelingen niet eenduidig zijn. Maak ontbrekende vakken, vestigingen of personeelsleden eerst aan of corrigeer het Excel-bestand.@endif</p>
@if($canRestoreDeleted)
<form method="POST" class="dp-restore" action="{{ route($platform ? 'platform.education.imports.restore' : 'school.education.imports.restore', $platform ? ['school_id'=>$school->id] : []) }}">
@csrf
<input type="hidden" name="token" value="{{ $token }}">
<label><input name="confirm_restore" type="checkbox" value="1" required> Ik wil de {{ $deletedStudentCount }} verwijderde leerlingen uit deze import herstellen.</label>
<button class="btn" type="submit">Deze {{ $deletedStudentCount }} leerlingen herstellen</button>
</form>
@endif
@foreach($errors as $error)<p>{{ $error }}</p>@endforeach
@if($blocked > count($errors))<p>En nog {{ $blocked - count($errors) }} andere regels met problemen.</p>@endif
</div>@else
<div class="dp-ok">Alle {{ $total }} regels konden eenduidig gekoppeld worden. Je kunt de import bevestigen.</div>
@endif
<div class="card"><h2>Voorbeeld — eerste 30 regels en maximaal 40 extra aandachtspunten</h2>
<div class="dp-scroll"><table><thead><tr><th>Rij</th><th>Leerling</th><th>{{ $type === 'domains' ? 'Domein' : 'Vak' }}</th>@if($type === 'subjects')<th>Graad</th><th>Vestiging</th><th>Leerkracht</th>@endif<th>Controle</th></tr></thead><tbody>
@foreach($rows as $row)
<tr><td>{{ $row['source']['line'] }}</td><td>{{ $type === 'domains' ? $row['source']['number'] : $row['source']['student'] }}</td>
<td>{{ $type === 'domains' ? $row['source']['domain'] : $row['source']['subject'] }}</td>
@if($type==='subjects')<td>{{ $row['source']['grade'] }}</td><td>{{ $row['source']['location'] }}</td><td>{{ $row['source']['teacher'] }}</td>@endif
<td>
@if($canResolve && count($row['ids']['student_candidates'] ?? []) > 1)
<label>Selecteer stamnummer
<select form="education-commit" name="student_overrides[{{ $row['source']['line'] }}]" required>
<option value="">Kies leerling</option>
@foreach($row['ids']['student_candidates'] as $candidate)
<option value="{{ $candidate['id'] }}">{{ $candidate['number'] }} — {{ $candidate['name'] }}</option>
@endforeach
</select></label>
@else
{{ $row['issues'] ? implode('; ', $row['issues']) : (isset($row['ids']['new_student']) ? 'Nieuw leerlingdossier + domein' : 'OK') }}
@endif
</td></tr>
@endforeach
</tbody></table></div>
</div>
<div class="dp-actions"><a class="btn btn-secondary" href="{{ route($platform ? 'platform.education.imports' : 'school.education.imports', $platform ? ['school_id'=>$school->id] : []) }}">Terug / corrigeren</a>
@if($blocked === 0 || $canResolve)<form id="education-commit" method="POST" action="{{ route($platform ? 'platform.education.imports.commit' : 'school.education.imports.commit', $platform ? ['school_id'=>$school->id] : []) }}">@csrf
<input type="hidden" name="token" value="{{ $token }}"><label><input type="checkbox" name="confirm" value="1" required> Ik bevestig deze import voor {{ $schoolYear }}.</label><button class="btn" type="submit">Definitief importeren</button></form>@endif
</div>
@endsection
@push('styles')<style>.dp-error,.dp-ok{padding:16px;background:#fff0f0;border:1px solid #ecc6cb;border-radius:10px;margin-bottom:18px;font-size:12px;line-height:1.6}.dp-ok{background:#eaf7ef;border-color:#c4e8d4}.dp-error p{margin:5px 0}.dp-scroll{overflow-x:auto}.dp-scroll select{display:block;max-width:230px;padding:8px;border:1px solid #d2dfe8;border-radius:7px;background:#fff}.dp-scroll label{font-size:11px;color:#566e82}table{width:100%;border-collapse:collapse}th,td{font-size:12px;padding:10px;border-bottom:1px solid #e9eef2;text-align:left}th{color:#64778d}.dp-restore{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:15px 0}.dp-restore label{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:600}.dp-actions{display:flex;justify-content:flex-end;align-items:center;gap:12px;flex-wrap:wrap;margin-top:20px}.dp-actions form{display:flex;align-items:center;gap:14px;flex-wrap:wrap}.dp-actions label{font-size:12px}</style>@endpush
