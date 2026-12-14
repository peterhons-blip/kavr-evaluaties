@extends('layouts.platform')
@section('title','DKO3-import controleren')
@section('page-title','Personeelsleden')
@section('content')
<div class="page-header"><h1>DKO3-import controleren</h1><p>Controleer de aantallen zorgvuldig voordat je wijzigingen toepast op <strong>{{ $school->name }}</strong>.</p></div>
@if($errors->any())<div class="di-alert" style="margin-bottom:12px"><strong>Import nog niet uitgevoerd.</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="di-alert" style="margin-bottom:18px"><strong>Importmodus: {{ $mode === 'full' ? 'Volledige synchronisatie' : 'Toevoegen en bijwerken' }}</strong><p>{{ $mode === 'full' ? 'Ontbrekende personeelsleden worden gedeactiveerd bij bevestiging.' : 'Ontbrekende personeelsleden blijven ongewijzigd.' }} Er worden geen wachtwoordmails verstuurd.</p></div>
<div class="di-summary">
    <div><strong>{{ $stats['total'] }}</strong><span>Personeelsleden in bestand</span></div>
    <div><strong>{{ $stats['new'] }}</strong><span>Nieuwe accounts</span></div>
    <div><strong>{{ $stats['existing'] }}</strong><span>Bestaande accounts</span></div>
    <div class="danger"><strong>{{ $stats['deactivate'] }}</strong><span>Te archiveren en deactiveren</span></div>
</div>
<form method="POST" action="{{ route('platform.users.import.commit') }}" id="di-commit">@csrf
<input type="hidden" name="token" value="{{ $token }}">
@if($domain)
<div class="card di-card">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap"><h2>E-mailcontrole · {{ '@'.$domain }}</h2><strong>{{ $stats['review'] }} te controleren</strong></div>
    <p style="font-size:12px;color:#607588">Schooladressen krijgen voorrang, ook wanneer het DKO3-accountadres anders is. Bevestig alle onderstaande uitzonderingen. Een voorgesteld adres is geen bewijs dat de mailbox bestaat. Een correctie behoudt het account, wachtwoord en alle bestaande leskoppelingen.</p>
    @forelse($rows as $index=>$row)
        @if($row['review_required'])
        <div class="di-review">
            <div><strong>{{ $row['first_name'] }} {{ $row['last_name'] }}</strong><small>Rij {{ $row['line'] }} · {{ $row['account_reason'] }}</small>
            @if($row['old_email'])<small>Huidig loginadres: {{ $row['old_email'] }}</small>@endif
            @if($row['notice'])<small>{{ $row['notice'] }}</small>@endif
            @if($row['unavailable_emails'])<small>Niet beschikbaar: {{ implode(', ',$row['unavailable_emails']) }}</small>@endif
            </div>
            <div><label>Te gebruiken loginadres<select name="email_choices[{{ $index }}]" required><option value="">Maak een keuze…</option>
                @foreach($row['available_emails'] as $email)<option value="{{ $email }}" @selected(old('email_choices.'.$index,$row['default_email'])===$email)>{{ $email }}{{ $email===$row['suggested_email']?' (voorstel — mailbox controleren)':(str_ends_with($email,'@'.$domain)?' (schooladres)':' (ander domein)') }}</option>@endforeach
            </select></label><label class="di-check"><input type="checkbox" name="reviewed[{{ $index }}]" value="1" required @checked(old('reviewed.'.$index)==1)> Ik bevestig dit adres en de getoonde accountkoppeling.</label></div>
        </div>
        @endif
    @empty<p>Geen gegevens.</p>@endforelse
    @if(!$stats['review'])<p>Alle adressen en accountkoppelingen zijn eenduidig.</p>@endif
</div>
@else
    @if($stats['review'])
    <div class="card di-card"><h2>Accountcorrecties controleren</h2>
        @foreach($rows as $index=>$row)@if($row['review_required'])
        <div class="di-review"><div><strong>{{ $row['first_name'] }} {{ $row['last_name'] }}</strong><small>{{ $row['account_reason'] }} · huidig: {{ $row['old_email']?:'—' }}</small></div><div><select name="email_choices[{{ $index }}]" required>@foreach($row['available_emails'] as $email)<option value="{{ $email }}">{{ $email }}</option>@endforeach</select><label class="di-check"><input type="checkbox" name="reviewed[{{ $index }}]" value="1" required> Ik bevestig de accountcorrectie.</label></div></div>
        @endif @endforeach
    </div>@endif
@endif
<div class="card di-card">
    <h2>Nieuwe en bestaande personeelsleden</h2>
    <p style="font-size:12px;color:#728198">Alle personeelsleden uit het aangeleverde bestand; uitzonderingen worden hierboven bevestigd.</p>
    <div style="overflow-x:auto"><table class="di-table"><thead><tr><th>Voornaam</th><th>Familienaam</th><th>Voorgesteld loginadres</th><th>Stamboeknummer</th><th>Accountactie</th><th>Vakken (huidig schooljaar)</th><th>Vestigingen</th></tr></thead>
    <tbody>@foreach($rows as $row)<tr><td>{{ $row['first_name'] }}</td><td>{{ $row['last_name'] }}</td><td>{{ $row['default_email']?:'Keuze hierboven' }}@if($row['review_required'])<small style="display:block;color:#9a651b">Te bevestigen</small>@endif</td><td>{{ $row['staff_number']?:'—' }}</td><td>{{ $row['account_id']?'Bestaand':'Nieuw' }}</td><td>{{ $row['dko3_subjects'] ?? '—' }}</td><td>{{ $row['dko3_locations'] ?? '—' }}</td></tr>@endforeach</tbody></table></div>
</div>
<div class="card di-card">
    <h2>Niet meer in DKO3: {{ $stats['deactivate'] }}</h2>
    <p style="font-size:12px;color:#728198">Deze personeelsleden blijven zichtbaar bij Personeelsleden als 'Niet meer in DKO3 (gearchiveerd)' en hun schooltoegang wordt uitgeschakeld. Hun andere schoolkoppelingen blijven bewaard. Platformbeheerders en handmatig toegevoegde niet-personeelsaccounts buiten DKO3 worden niet automatisch gearchiveerd.</p>
    @if($missing->isNotEmpty())
    <div style="overflow-x:auto"><table class="di-table"><thead><tr><th>Personeelslid</th><th>E-mailadres</th><th>Schoolrol</th></tr></thead><tbody>
        @php $departureRoles=$school->roles()->pluck('name','slug'); @endphp
        @foreach($missing as $person)<tr><td>{{ $person->first_name }} {{ $person->last_name }}</td><td>{{ $person->email }}</td><td>{{ $departureRoles[$person->role]??$person->role }}</td></tr>@endforeach
    </tbody></table></div>
    @else <p>Geen personeelsleden om uit te schakelen.</p> @endif
</div>
<div class="di-alert"><strong>Definitieve import</strong><p>Deze actie werkt bestaande personeelsgegevens bij. Alleen bij volledige synchronisatie kunnen ontbrekende personeelsleden in de geselecteerde school worden gedeactiveerd. Controleer of de export volledig is. Er worden nu nog geen e-mails verzonden.</p></div>
<div class="di-actions">
<label><input type="checkbox" name="confirm" value="1" required> Ik bevestig dat dit de volledige en juiste DKO3-personeelslijst van {{ $school->name }} is.</label>
<a class="btn btn-secondary" href="{{ route('platform.users.import') }}">Annuleren</a>
<button type="submit" class="btn">Import definitief uitvoeren</button>
</div></form>
@endsection
@push('styles')<style>
.di-review{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:14px;padding:13px 0;border-top:1px solid #e4eaf0;font-size:13px}.di-review small{display:block;color:#607588;margin-top:5px;line-height:1.5;overflow-wrap:anywhere}.di-review select{display:block;width:100%;padding:8px;border:1px solid #ccdbe4;border-radius:7px;margin-top:5px}.di-check{display:flex;align-items:flex-start;gap:7px;font-size:12px;margin-top:9px}@media(max-width:700px){.di-review{grid-template-columns:1fr}}.di-summary{display:grid;grid-template-columns:repeat(4,1fr);gap:13px;margin:0 0 22px}.di-summary>div{background:#fff;border:1px solid #e4eaf0;padding:19px;border-radius:12px}.di-summary strong{font-size:30px;display:block}.di-summary span{font-size:11px;color:#718096}.di-summary .danger{border-color:#f0cecd;background:#fff8f8}.di-summary .danger strong{color:#af4b49}.di-card{margin:0 0 18px}.di-card h2{font-size:17px}.di-table{width:100%;border-collapse:collapse}.di-table th,.di-table td{text-align:left;border-bottom:1px solid #edf0f3;padding:11px 12px;font-size:12px}.di-table th{color:#718096;font-size:10px;text-transform:uppercase}.di-alert{background:#fff7e9;border:1px solid #f3deb6;padding:16px;border-radius:10px;font-size:12px;line-height:1.7}.di-actions{display:flex;justify-content:flex-end;align-items:center;gap:14px;margin:22px 0;flex-wrap:wrap}.di-actions label{margin-right:auto;display:flex;gap:9px;align-items:center;font-size:12px}@media(max-width:800px){.di-summary{grid-template-columns:repeat(2,1fr)}}@media(max-width:460px){.di-summary{grid-template-columns:1fr}}
</style>@endpush