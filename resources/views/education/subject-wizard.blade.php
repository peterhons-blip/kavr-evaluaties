@extends($layout)
@section('title','DKO3-lessenimport')
@section('page-title','DKO3-lessenimport')
@section('content')
<div class="page-header"><h1>DKO3-lessenimport</h1><p>{{ $school->name }} · Stapsgewijs controleren en koppelen</p></div>
@if(session('success'))<div class="wiz-notice wiz-green">{{ session('success') }}</div>@endif
@if($errors->any())<div class="wiz-notice wiz-red"><strong>Controle vereist</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach @foreach(session('import_errors',[]) as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(!$draft)
    @if($drafts->isNotEmpty())
    <section class="card wiz-card"><h2>Verdergaan met een import</h2>
        @foreach($drafts as $item)
        <div class="wiz-resume"><div><strong>{{ $item->school_year }} · {{ $steps[$item->stage] }}</strong><small>Bijgewerkt {{ $item->updated_at->format('d/m/Y H:i') }}</small></div><a class="btn" href="{{ route($routePrefix.'show',$params+['draft'=>$item->id]) }}">Verdergaan</a></div>
        @endforeach
        <p>Concepten blijven zeven dagen hervatbaar na de laatste wijziging.</p>
    </section>
    @endif
    <section class="card wiz-card">
        <h2>Nieuwe import starten</h2><p>Gebruik de DKO3-werklijst Artelynx – Lessen met één lijn per les. Importeer eerst de leerlingenwerklijst. De oude Alle vakken-export blijft ondersteund.</p>
        <form class="wiz-upload" method="POST" action="{{ route($routePrefix.'start',$params) }}" enctype="multipart/form-data">
            @csrf
            <label>Schooljaar<input name="school_year" required pattern="20[0-9]{2}-20[0-9]{2}" value="{{ old('school_year','2026-2027') }}"></label>
            <label>Excel- of CSV-bestand<input name="file" type="file" accept=".xlsx,.csv" required></label>
            <button type="submit" class="btn">Bestand controleren</button>
        </form>
    </section>
    <section class="card wiz-card" id="importhistoriek">
        <div class="wiz-head"><div><h2>Historiek DKO3-lessenimport</h2><p>Eerdere afgeronde, geannuleerde en verlopen imports voor {{ $school->name }}.</p></div><small>{{ $history->total() }} registraties</small></div>
        <div class="wiz-scroll"><table class="wiz-table"><thead><tr><th>Datum / tijd</th><th>Schooljaar</th><th>Uitgevoerd door</th><th>Status</th><th>Verwerkte regels</th><th>Nieuwe toewijzingen</th></tr></thead><tbody>
            @forelse($history as $item)
                @php $status=$item->status==='draft'?'expired':$item->status; $counts=$historyCounts[$item->id]??[]; @endphp
                <tr><td>{{ \Illuminate\Support\Carbon::parse($item->updated_at)->format('d/m/Y H:i') }}</td><td>{{ $item->school_year }}</td><td>{{ trim(($item->first_name??'').' '.($item->last_name??'')) ?: 'Onbekend' }}</td>
                <td><span class="{{ $status==='committed'?'wiz-green':($status==='cancelled'?'wiz-orange':'') }}">{{ ['committed'=>'Afgerond','cancelled'=>'Geannuleerd','expired'=>'Verlopen'][$status]??$status }}</span></td>
                <td>{{ isset($counts['rows'])?number_format($counts['rows'],0,',','.'):'—' }}</td><td>{{ isset($counts['new_assignments'])?number_format($counts['new_assignments'],0,',','.'):'—' }}</td></tr>
            @empty<tr><td colspan="6">Nog geen eerdere importregistraties.</td></tr>@endforelse
        </tbody></table></div>
        {{ $history->fragment('importhistoriek')->links('vendor.pagination.artelynx') }}
        <p>Deze historiek blijft behouden bij een lesgegevensreset. Aantallen zijn alleen zichtbaar wanneer ze in de bestaande auditlog beschikbaar zijn. Er worden geen oorspronkelijke bestanden of leerlinggegevens getoond.</p>
    </section>
    @if($platform || \App\Support\SchoolAccess::allows(auth()->user(),$school,'school.settings'))
    <section class="card wiz-card"><h2>Propere herimport</h2><p>Uitsluitend voor een bewuste reset van test- of lesgegevens per schooljaar. Controleer vooraf de back-up en de aantallen.</p><a class="btn btn-secondary" href="{{ route(($platform?'platform':'school').'.data-quality.reset',$params) }}">Lesgegevens resetten</a></section>
    @endif
    <section class="card wiz-card"><h2>Hoe werkt de wizard?</h2><div class="wiz-flow">@foreach($steps as $number=>$title)<span>{{ $number }}. {{ $title }}</span>@endforeach</div><p>Bevestigde nieuwe vestigingen, vakken en leerjaren worden per stap aangemaakt. Leerlinginschrijvingen en leerkrachttoewijzingen worden pas bij de eindbevestiging opgeslagen. Annuleren laat reeds aangemaakte stamgegevens behouden.</p><p>De nieuwe werklijst gebruikt stamnummer én persoon-ID, vakcode en les-ID. Lesmomenten en lokalen worden bewaard. Controleer eerst de bronlessen en daarna de voorgestelde groepskoppelingen. Alles wordt pas bij de eindbevestiging definitief gekoppeld.</p></section>
@else
    <section class="card wiz-card">
        <div class="wiz-head"><div><h2>Import {{ $draft->school_year }}</h2><p>{{ number_format($rowCount,0,',','.') }} exportregels · stap {{ $step }} van {{ count($steps) }}</p></div><a class="btn btn-secondary" href="{{ route($routePrefix.'index',$params) }}">Opslaan en later verder</a></div>
        <nav class="wiz-flow" aria-label="Importstappen">
            @foreach($steps as $number=>$title)
                @if($number<=$draft->stage)<a class="{{ $step===$number?'wiz-current':($number<$draft->stage?'wiz-done':'') }}" href="{{ route($routePrefix.'show',$params+['draft'=>$draft->id,'step'=>$number]) }}">{{ $number<$draft->stage?'✓':$number }}. {{ $title }}</a>
                @else<span>{{ $number }}. {{ $title }}</span>@endif
            @endforeach
        </nav>
        <div class="wiz-progress"><div style="width:{{ (($draft->stage-1)/(count($steps)-1))*100 }}%"></div></div>
    </section>
    @if($step<6)
    <section class="card wiz-card">
        <h2>{{ $steps[$step] }} controleren</h2>
        @php
            $matched = array_filter($groups,fn ($g)=>$g['target']!==null);
            $remembered = array_filter($matched,fn($g)=>!empty($g['remembered']));
            // All contextually recognized names must remain visible and correctable.
            $otherMatched = array_diff_key($matched,$remembered);
        @endphp
        <div class="wiz-stats">
            <div><small>Te controleren waarden</small><strong>{{ count($groups) }}</strong></div>
            <div><small>Herkend of bevestigd</small><strong class="wiz-green">{{ count($matched) }}</strong></div>
            <div><small>{{ $step===3?'Verouderde trajectkoppelingen':'Handmatig koppelen' }}</small><strong class="wiz-orange">{{ $pendingCount }}</strong></div>
            <div><small>Geblokkeerd</small><strong class="{{ count($blocked)?'wiz-red':'' }}">{{ count($blocked) }}</strong></div>
        </div>
        @if($step===1)<p>Gebruik bestaande vestigingen. Ontbrekende vestigingen kunnen met hun naam worden aangemaakt; adresgegevens vul je indien nodig later aan in Vestigingsplaatsen.</p>@endif
        @if($step===2)<p>Maak alleen ontbrekende vakken aan. Het domein komt uit de DKO3-werklijst. Artelynx stelt de evaluatievorm (ICJ/KCJ) voor op basis van de officiële DKO3-vaknaam: Instrument = ICJ, overige vakken = KCJ. Controleer deze; bestaande evaluatievormen worden niet stilzwijgend aangepast. Een ontbrekend domein kun je hieronder toevoegen of via Domeinen en vakken beheren.</p>
            @php
                $typeMismatches=collect($groups)->filter(fn($g)=>$g['typeMismatch']??false);
                $sourceSubjects=collect($groups)->filter(fn($g)=>isset($g['sourceMetadata']));
            @endphp
            @if($sourceSubjects->isNotEmpty())
                <details class="wiz-notice" open><summary>{{ $sourceSubjects->count() }} vakken uit DKO3 · officiële benaming en kenmerken</summary>
                    <p><strong>Vaknaam DKO3</strong> is de korte naam uit de export. <strong>Officiële DKO3-vaknaam</strong> is de volledige bronbenaming. Artelynx leidt categorie, muziekstijl en instrument daar alleen uit af als de naam voldoende duidelijk is. De eigen Artelynx-vaknaam en evaluatievorm blijven afzonderlijk; bestaande ingevulde kenmerken worden behouden. Bij opslaan wordt de broninformatie op vakniveau bijgehouden.</p>
                    <div class="wiz-scroll"><table class="wiz-table"><thead><tr><th>Vaknaam DKO3 / vakcode</th><th>Officiële DKO3-vaknaam</th><th>Vakcategorie</th><th>Muziekstijl</th><th>Instrument</th><th>Gekoppeld Artelynx-vak</th></tr></thead><tbody>
                    @foreach($sourceSubjects as $g)
                        @php $linked=$catalog['subjects']->get((int)$g['target']); @endphp
                        <tr><td><strong>{{ $g['name'] }}</strong><small>Bronvakcode: {{ $g['row']['subject_code'] }}</small></td><td>{{ $g['row']['official_subject'] }}</td>
                        @foreach(['subject_category','music_style','instrument_name'] as $field)
                            <td>{{ $g['sourceMetadata'][$field] ?? '—' }}@if($linked && filled($linked->$field) && $linked->$field!==$g['sourceMetadata'][$field])<small>Artelynx behoudt: {{ $linked->$field }}</small>@endif</td>
                        @endforeach
                        <td>{{ $linked?->name ?? 'Nog te koppelen' }}@if(!empty($g['sourceConflict']))<small class="wiz-orange">Andere eerder gekoppelde bronvakcode: metadata wordt niet overschreven.</small>@endif</td></tr>
                    @endforeach
                    </tbody></table></div>
                </details>
            @endif
        @endif
        @if($step===3)<p>Geldige leerjaarcodes uit DKO3 worden automatisch herkend. Je hoeft geen studierichting te kiezen. Controleer alleen ontbrekende of ongeldige graden en bevestig het overzicht om verder te gaan.</p>@endif
        @if($step===5 && isset($draft->payload['rows'][0]['number']))<p>Leerlingen worden uitsluitend gekoppeld op stamnummer én persoon-ID. Ontbrekende of afwijkende dossiers moet je eerst via de leerlingenwerklijst bijwerken.</p>@elseif(in_array($step,[4,5],true))<p>Exacte, unieke namen worden gekoppeld. Kies bij een onbekende naam het juiste bestaande dossier. Bij dubbele namen worden de exportregels afzonderlijk gecontroleerd. @if($step===5) Een unieke bestaande actieve koppeling voor hetzelfde vak, leerjaar, leerkracht, vestiging en schooljaar wordt herkend. Controleer deze hieronder; bij twijfel blijft een keuze verplicht. @endif Ontbrekende of inactieve dossiers moeten eerst via het gewone beheer worden gecontroleerd.</p>@endif
        @if($step===5 && $remembered)<p class="wiz-green">{{ count($remembered) }} eerder gekoppelde lescombinaties bij leerlingen met dezelfde naam herkend.</p>@endif
        @if($step===1)
            <a class="wiz-link" target="_blank" rel="noopener" href="{{ route($platform?'platform.schools.locations.index':'school.locations.index',$platform?['school'=>$school->id]:[]) }}">Vestigingsplaatsen beheren ↗</a>
        @elseif($step===2)
            <a class="wiz-link" target="_blank" rel="noopener" href="{{ route($platform?'platform.education.index':'school.education.index',$params) }}">Domeinen en vakken beheren ↗</a>
        @elseif($step===3)
            <a class="wiz-link" target="_blank" rel="noopener" href="{{ route($platform?'platform.education.programs':'school.education.programs',$params+['section'=>'grades']) }}">Graden beheren ↗</a>
            <a class="wiz-link" target="_blank" rel="noopener" href="{{ route($platform?'platform.education.programs':'school.education.programs',$params+['section'=>'subject-years']) }}">Leerjaren per vak ↗</a>
        @elseif($step===4)
            <a class="wiz-link" target="_blank" rel="noopener" href="{{ route($platform?'platform.schools.users.index':'school.members.index',$platform?['school'=>$school->id]:[]) }}">Personeelsleden beheren ↗</a>
        @else
            <a class="wiz-link" target="_blank" rel="noopener" href="{{ route($platform?'platform.students.index':'school.students.index',$params) }}">Leerlingen beheren ↗</a>
        @endif
        <a class="wiz-link" href="{{ route($routePrefix.'show',$params+['draft'=>$draft->id,'step'=>$step]) }}">Opnieuw controleren</a>
        @if($step===2)
            <details class="wiz-master"><summary>Ontbrekend domein toevoegen</summary>
                <form method="POST" class="wiz-fields" action="{{ route($routePrefix.'createMaster',$params+['draft'=>$draft->id]) }}">
                    @csrf<input type="hidden" name="revision" value="{{ $draft->revision }}"><input type="hidden" name="kind" value="domain">
                    <label>Naam<input name="name" required maxlength="150" placeholder="Naam domein"></label>
                    <label>DKO3-code (optioneel)<input name="code" maxlength="50" placeholder="Bijv. Mu"></label>
                    <button class="btn" type="submit">Domein aanmaken</button>
                </form>
            </details>
        @endif
        @if($step===3)
            @php
                $missingGrades=collect($blocked)->filter(fn ($g)=>$g['gradeConfigMissing']??false)->groupBy(fn ($g)=>$g['domainId'].'|'.$g['gradePart']);
            @endphp
            @foreach($missingGrades as $missing)
                @php
                    $first=$missing->first();
                @endphp
                <details class="wiz-master"><summary>{{ $first['domain'] }} · graad {{ $first['gradePart'] }} aanmaken</summary>
                    <p>Hoogste leerjaar in dit bestand: {{ $missing->max('neededYear') }}. Vul alleen bevestigde trajectlengtes in.</p>
                    <form method="POST" class="wiz-fields" action="{{ route($routePrefix.'createMaster',$params+['draft'=>$draft->id]) }}">
                        @csrf<input type="hidden" name="revision" value="{{ $draft->revision }}"><input type="hidden" name="kind" value="grade">
                        <input type="hidden" name="domain_id" value="{{ $first['domainId'] }}"><input type="hidden" name="grade_code" value="{{ $first['gradePart'] }}">
                        <label>Aantal jaren jongeren<input name="years_youth" type="number" min="1" max="9" placeholder="Niet van toepassing"></label>
                        <label>Aantal jaren volwassenen<input name="years_adult" type="number" min="1" max="9" placeholder="Niet van toepassing"></label>
                        <button class="btn" type="submit">Graad aanmaken</button>
                    </form>
                </details>
            @endforeach
        @endif
        @if($blocked)
        <div class="wiz-notice wiz-red"><strong>Los eerst de geblokkeerde waarden op.</strong>
            @foreach(array_slice($blocked,0,30) as $g)<p>{{ $g['name'] }}: {{ $g['blocked'] }}</p>@endforeach
            @if(count($blocked)>30)<p>En {{ count($blocked)-30 }} andere geblokkeerde waarden.</p>@endif
        </div>
        @endif
        <form method="POST" action="{{ route($routePrefix.'save',$params+['draft'=>$draft->id]) }}">
            @csrf
            <input type="hidden" name="step" value="{{ $step }}"><input type="hidden" name="revision" value="{{ $draft->revision }}">
            @if($step===2 && $typeMismatches->isNotEmpty())
                <div class="wiz-notice">
                    <div class="wiz-match-head"><strong>{{ $typeMismatches->count() }} bestaande vakken met afwijkende evaluatievorm</strong><button type="button" class="btn btn-secondary" id="wiz-apply-types">Alle mogelijke voorstellen overnemen</button></div>
                    <p>De DKO3-export bevat geen afzonderlijke ICJ/KCJ-keuze. Artelynx berekent het voorstel op basis van de officiële vaknaam in het importbestand. Kies of je de huidige instelling in Artelynx behoudt of het importvoorstel overneemt. Bij opslaan wordt de vakcatalogus meteen aangepast; bestaande lesgroepen worden niet verwijderd.</p>
                    <div class="wiz-scroll"><table class="wiz-table"><thead><tr><th>Vak / officiële DKO3-naam</th><th>Huidig in Artelynx</th><th>Voorstel op basis van DKO3-import</th><th>Jouw keuze</th></tr></thead><tbody>
                    @foreach($typeMismatches as $key=>$g)
                        @php $subject=$catalog['subjects']->get((int)$g['target']); @endphp
                        <tr><td><strong>{{ $subject->name }}</strong><small>{{ $g['row']['official_subject'] }}</small></td>
                            <td>{{ strtoupper($subject->evaluation_type) }}</td><td>{{ strtoupper($g['suggestedType']) }}</td>
                            <td><select class="wiz-type-choice" name="evaluation_choices[{{ $key }}]" aria-label="Evaluatievorm voor {{ $subject->name }}">
                                <option value="">Maak een keuze…</option>
                                <option value="keep:{{ $g['typeSignature'] }}" @selected(old('evaluation_choices.'.$key,$g['typeKept']?'keep:'.$g['typeSignature']:'')==='keep:'.$g['typeSignature'])>Artelynx behouden: {{ strtoupper($subject->evaluation_type) }}</option>
                                <option value="apply:{{ $g['typeSignature'] }}" @disabled($g['typeChangeBlocked']) @selected(old('evaluation_choices.'.$key)==='apply:'.$g['typeSignature'])>Importvoorstel overnemen: {{ strtoupper($g['suggestedType']) }}</option>
                            </select>
                            @if($g['typeChangeBlocked'])<small class="wiz-orange">Actieve KCJ-lesgroepen: eerst groepsindeling controleren. Wijzigen is hier geblokkeerd.</small>@endif</td>
                        </tr>
                    @endforeach
                    </tbody></table></div>
                </div>
            @endif
            @if($step===3)
                @if($pendingCount)
                    <p class="wiz-orange">{{ $pendingCount }} eerder gekozen trajectkoppelingen zijn niet meer geldig. Bij verdergaan worden die vervangen door de geldige leerjaarcode, zonder studierichting. Bestaande leerlinginschrijvingen worden niet verwijderd.</p>
                    <input type="hidden" name="grade_only_all" value="1">
                @endif
                @php
                    $gradeRows=collect($groups)->groupBy(fn($g)=>($g['subjectId']??'unknown').'|'.($g['subjectId']?'':$g['row']['subject']));
                @endphp
                <h3>Leerjaren per vak in dit bestand</h3>
                <p>{{ $gradeRows->count() }} vakken · {{ count($groups) }} vak-leerjaarcombinaties. Dit overzicht toont de importgegevens, niet het volledige toegestane vakaanbod.</p>
                <div class="wiz-grade-scroll"><table class="wiz-table wiz-grade-table">
                    <thead><tr><th>Vak</th><th>Domein</th><th>Herkende leerjaren</th><th>Te corrigeren</th><th>Regels</th></tr></thead>
                    <tbody>
                    @foreach($gradeRows->sortBy(fn($set)=>mb_strtolower(($set->first()['domain']??'').' '.$set->first()['subjectName'])) as $set)
                        @php
                            $first=$set->first();
                            $valid=$set->filter(fn($g)=>!$g['blocked'])->pluck('gradeCode')->unique()->sort()->values();
                            $invalid=$set->filter(fn($g)=>$g['blocked'])->pluck('gradeCode')->unique()->sort()->values();
                        @endphp
                        <tr><td><strong>{{ $first['subjectName']?:$first['row']['subject'] }}</strong></td><td>{{ $first['domain']??'Onbekend' }}</td>
                            <td>@forelse($valid as $code)<span class="wiz-grade-code">{{ $code }}</span>@empty<span class="wiz-muted">—</span>@endforelse</td>
                            <td>@forelse($invalid as $code)<span class="wiz-grade-code wiz-grade-invalid">{{ $code }}</span>@empty<span class="wiz-muted">—</span>@endforelse</td>
                            <td>{{ $set->sum(fn($g)=>count($g['lines'])) }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            @elseif($pending)
            <h3>Te bevestigen koppelingen</h3><p>De eerste {{ count($pending) }} van {{ $pendingCount }} openstaande waarden. Sla deze op en ga verder met de volgende reeks.</p>
            @if(in_array($step,[4,5],true))
                @php
                    $people = $catalog[$step===4?'teachers':'students'];
                @endphp
                <datalist id="wiz-people">
                    @foreach($people as $person)<option value="{{ $person->id }}">{{ $person->last_name }}, {{ $person->first_name }}{{ $step===5?' · stamnr '.$person->dko3_stamnummer:'' }}</option>@endforeach
                </datalist>
            @endif
            @foreach($pending as $key=>$g)
            <div class="wiz-match">
                <div class="wiz-match-head"><div><strong>{{ $g['name'] }}</strong><small>{{ count($g['lines']) }} {{ count($g['lines'])===1?'regel':'regels' }}{{ isset($g['domain'])?' · '.$g['domain']:'' }}</small></div><span class="wiz-tag wiz-orange">{{ $g['ambiguous']?'Meerdere overeenkomsten':'Te bevestigen' }}</span></div>
                @if($step===2 && isset($g['sourceMetadata']))
                    <p><strong>Officiële DKO3-vaknaam:</strong> {{ $g['row']['official_subject'] }} · <strong>Bronvakcode:</strong> {{ $g['row']['subject_code'] }}</p>
                    <p><strong>Vakcategorie:</strong> {{ $g['sourceMetadata']['subject_category']??'—' }} · <strong>Muziekstijl:</strong> {{ $g['sourceMetadata']['music_style']??'—' }} · <strong>Instrument:</strong> {{ $g['sourceMetadata']['instrument_name']??'—' }}</p>
                @endif
                @if(in_array($step,[4,5],true) && $g['ambiguous'])
                    <p class="wiz-row-context">Rij {{ $g['row']['line'] }} · {{ $g['row']['subject'] }} · {{ $g['row']['grade'] }} · {{ $g['row']['location'] }} · {{ $step===5?$g['row']['teacher']:$g['row']['student'] }}</p>
                @endif
                <div class="wiz-fields">
                    @if($step===1 || $step===2)
                        <label class="wiz-wide">Koppelen aan
                            <select name="answers[{{ $key }}][choice]" class="wiz-choice">
                                <option value="">Maak een keuze…</option>
                                @if($step===2 && !empty($g['suggestionIds']))
                                    <optgroup label="Voorgestelde bestaande vakken">
                                        @foreach($g['suggestionIds'] as $id)
                                            @php $suggestion=$catalog['subjects']->get((int)$id); @endphp
                                            <option value="{{ $id }}" @selected(old('answers.'.$key.'.choice')===$id)>{{ $suggestion->name }}{{ $suggestion->discipline?' · '.$suggestion->discipline:'' }} · {{ strtoupper($suggestion->evaluation_type) }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                @foreach($catalog[$step===1?'locations':'subjects'] as $model)
                                @continue(isset($g['candidateIds']) && !in_array((string)$model->id,$g['candidateIds'],true))
                                @continue($step===2 && in_array((string)$model->id,$g['suggestionIds']??[],true))
                                <option value="{{ $model->id }}" @selected(old('answers.'.$key.'.choice')==(string)$model->id)>{{ $step===2?$catalog['domains']->get($model->education_domain_id)->name.' · ':'' }}{{ $model->name }}{{ $step===2 && $model->discipline?' · '.$model->discipline:'' }}{{ $step===2?' · '.strtoupper($model->evaluation_type):'' }}</option>
                                @endforeach
                                @if($step===2 || $canCreateLocations)<option value="create" @selected(old('answers.'.$key.'.choice')==='create')>Nieuw {{ $step===1?'vestigingsplaats':'vak' }} aanmaken</option>@endif
                            </select>
                        </label>
                        <div class="wiz-create">
                            <label>Naam<input name="answers[{{ $key }}][name]" maxlength="{{ $step===1?150:200 }}" value="{{ old('answers.'.$key.'.name',$g['name']) }}"></label>
                            @if($step===2)
                            <label>Domein<select name="answers[{{ $key }}][domain]"><option value="">Kies domein</option>@foreach($catalog['domains'] as $domain)<option value="{{ $domain->id }}" @selected(old('answers.'.$key.'.domain',isset($g['row']['domain']) && \App\Support\Dko3SubjectImportWizard::norm($domain->name)===\App\Support\Dko3SubjectImportWizard::norm($g['row']['domain'])?$domain->id:null)==$domain->id)>{{ $domain->name }}</option>@endforeach</select></label>
                            <label>Evaluatievorm<select name="answers[{{ $key }}][type]"><option value="">Kies ICJ/KCJ</option><option value="icj" @selected(old('answers.'.$key.'.type',$g['suggestedType']??'')==='icj')>ICJ</option><option value="kcj" @selected(old('answers.'.$key.'.type',$g['suggestedType']??'')==='kcj')>KCJ</option></select></label>
                            <label>Discipline (optioneel)<input name="answers[{{ $key }}][discipline]" maxlength="120" value="{{ old('answers.'.$key.'.discipline') }}"></label>
                            @endif
                        </div>
                    @elseif($step===3)
                        <label class="wiz-wide">Leerjaar of traject
                            <select name="answers[{{ $key }}][choice]"><option value="">Maak een keuze…</option>
                                @foreach($g['choices'] as $value=>$label)<option value="{{ $value }}" @selected(old('answers.'.$key.'.choice')===$value)>{{ $label }}</option>@endforeach
                                @if($g['newYears'])<optgroup label="Nieuw leerjaar in bestaande studierichting">@foreach($g['newYears'] as $value=>$label)<option value="{{ $value }}" @selected(old('answers.'.$key.'.choice')===$value)>{{ $label }}</option>@endforeach</optgroup>@endif
                            </select>
                        </label>
                    @elseif(isset($g['candidateIds']))
                        <label class="wiz-wide">Kies de juiste persoon<select name="answers[{{ $key }}][choice]"><option value="">Maak een keuze…</option>@foreach($g['candidateIds'] as $id)
                            @php
                                $person = $people->get((int)$id);
                            @endphp
                            <option value="{{ $id }}" @selected(old('answers.'.$key.'.choice')===$id)>{{ $person->last_name }}, {{ $person->first_name }}{{ $step===5?' · stamnr '.$person->dko3_stamnummer:' · '.$person->email }}</option>
                        @endforeach</select></label>
                        @if(!$g['candidateIds'])<p class="wiz-red">Geen actief dossier beschikbaar. Controleer het beheer en vernieuw deze stap.</p>@endif
                    @else
                        <label class="wiz-wide">Zoek bestaande {{ $step===4?'leerkracht':'leerling' }} op naam of ID
                            <input name="answers[{{ $key }}][choice]" list="wiz-people" autocomplete="off" placeholder="Kies een dossier uit de lijst" value="{{ old('answers.'.$key.'.choice') }}">
                            <small>Kies het ID uit de suggesties. Controleer naam en eventueel stamnummer.</small>
                        </label>
                    @endif
                </div>
            </div>
            @endforeach
            @endif
            @if($step!==3 && $matched)
            <details class="wiz-matched" @if($remembered) open @endif><summary>Herkende of bevestigde koppelingen ({{ count($matched) }})</summary>
                <div class="wiz-scroll"><table class="wiz-table"><thead><tr><th>DKO3</th><th>Artelynx</th><th>Regels</th><th>Actie</th></tr></thead><tbody>
                @foreach($remembered+array_slice($otherMatched,0,100,true) as $g)<tr><td>{{ $g['name'] }}@if(!empty($g['remembered']))<small>{{ $g['row']['subject'] }} · {{ $g['row']['grade'] }} · {{ $g['row']['teacher'] }} · {{ $g['row']['location'] }}</small>@endif</td><td class="wiz-green">{{ $wizard->label($step,$g,$catalog) }}@if(!empty($g['remembered']))<small>Eerder gekoppeld</small>@endif</td><td>{{ count($g['lines']) }}</td><td><button class="wiz-link-button" type="submit" name="reset_key" value="{{ $g['key'] }}" formaction="{{ route($routePrefix.'resetChoice',$params+['draft'=>$draft->id]) }}" formnovalidate>Wijzigen</button></td></tr>@endforeach
                </tbody></table></div>
                @if(count($otherMatched)>100)<p>Alle eerder herkende dubbele namen en de eerste 100 overige gekoppelde waarden worden getoond.</p>@endif
            </details>
            @endif
            <div class="wiz-footer">
                @if($step>1)<a class="btn btn-secondary" href="{{ route($routePrefix.'show',$params+['draft'=>$draft->id,'step'=>$step-1]) }}">Vorige stap</a>@endif
                <button class="btn" type="submit" @disabled(($step===3 || !$pending) && count($blocked)>0)>{{ $step===3?($pendingCount?'Geldige leerjaarcodes gebruiken en verder':'Bevestigen en verder naar leerkrachten'):($pendingCount>25?'Koppelingen opslaan en volgende reeks':'Opslaan en volgende stap') }}</button>
            </div>
        </form>
        @if($step<$draft->stage)
        <form class="wiz-restart" method="POST" action="{{ route($routePrefix.'restart',$params+['draft'=>$draft->id]) }}" onsubmit="return confirm('Alle bevestigingen vanaf deze stap worden opnieuw gecontroleerd. Reeds aangemaakte stamgegevens blijven bestaan. Doorgaan?')">
            @csrf<input type="hidden" name="step" value="{{ $step }}"><input type="hidden" name="revision" value="{{ $draft->revision }}"><button class="btn btn-secondary" type="submit">Vanaf deze stap opnieuw controleren</button>
        </form>
        @endif
    </section>
    @elseif($step===6 || $step===7)
    <section class="card wiz-card">
        <h2>{{ $steps[$step] }} controleren</h2>
        @if($reviewError)
            <div class="wiz-notice wiz-red">{{ $reviewError }} Gebruik de vorige stappen om de koppelingen te herstellen.</div>
        @elseif($plan)
            @php
                $counts=$plan['counts'];
                $lessonReview=$plan['lessonReview'];
                $sourceRows=$reviewRowsAll->groupBy(fn($row)=>$row['source']['lesson_id']);
                $existingSources=collect($lessonReview['existingSources'])->keyBy('source_id');
                $existingGroups=collect($lessonReview['existingGroups'])->keyBy('id');
            @endphp
            @if(!$lessonReview['sources'])
                <div class="wiz-notice">Geen bruikbare les-ID's in deze import. Er worden geen lessen of lesgroepen afgeleid uit de oude export of overgeslagen regels. Je kunt deze controlestap bevestigen en doorgaan.</div>
            @elseif($step===6)
                <p>Elke DKO3-les-ID komt één keer voor, ook als meerdere vakken of leerjaren hetzelfde lesmoment delen. De oorspronkelijke roostertekst blijft behouden, ook bij meerdere tijdsblokken of eenmalige lessen.</p>
                <div class="wiz-stats">
                    <div><small>Bronlessen</small><strong>{{ count($lessonReview['sources']) }}</strong></div>
                    <div><small>Nieuw</small><strong>{{ $counts['lessons_new'] }}</strong></div>
                    <div><small>Gewijzigd</small><strong>{{ $counts['lessons_updated'] }}</strong></div>
                    <div><small>Ongewijzigd</small><strong>{{ count($lessonReview['sources'])-$counts['lessons_new']-$counts['lessons_updated'] }}</strong></div>
                </div>
                <div class="wiz-scroll"><table class="wiz-table"><thead><tr><th>Les-ID / benaming</th><th>Vak / leerjaren</th><th>Leerkracht</th><th>Vestiging / lokaal</th><th>Lesmoment</th><th>Leerlingen</th><th>Actie</th></tr></thead><tbody>
                @foreach($lessonReview['sources'] as $sourceId=>$meta)
                    @php
                        $set=$sourceRows->get($sourceId,collect());
                        $old=$existingSources->get($sourceId);
                        $changed=$old && collect($meta)->contains(fn($value,$key)=>(string)$old->$key!==(string)$value);
                        $teacher=$catalog['teachers']->get($meta['teacher_user_id']);
                        $location=$catalog['locations']->get($meta['school_location_id']);
                        $meeting=\App\Support\Dko3LessonSynchronizer::singleMeeting($meta['schedule']);
                    @endphp
                    <tr><td>{{ $sourceId }}<small>{{ $meta['name'] }}</small></td>
                    <td>{{ $set->pluck('subject_id')->unique()->map(fn($id)=>$catalog['subjects']->get($id)?->name)->implode(' · ') }}<small>{{ $set->pluck('grade_code')->unique()->sort()->implode(' · ') }}</small></td>
                    <td>{{ $teacher?->last_name }}, {{ $teacher?->first_name }}@if($meta['teachers_regular'])<small>Vast: {{ $meta['teachers_regular'] }}</small>@endif @if($meta['teachers_current'])<small>Actueel: {{ $meta['teachers_current'] }}</small>@endif</td>
                    <td>{{ $location?->name }}<small>{{ $meta['room'] ?: 'Geen lokaal vermeld' }}</small></td>
                    <td>{{ $meta['schedule'] ?: 'Geen lesmoment vermeld' }}@if($meeting['weekday']===null)<small>Originele tekst behouden</small>@endif @if($changed && $old->schedule!==$meta['schedule'])<small>Vorig: {{ $old->schedule }}</small>@endif</td>
                    <td>{{ $set->pluck('student_id')->unique()->count() }}</td><td>{{ !$old?'Nieuw':($changed?'Bijwerken':'Ongewijzigd') }}</td></tr>
                @endforeach
                </tbody></table></div>
            @else
                <p>Voor elk KCJ-vak binnen een bronles wordt een afzonderlijke evaluatiegroep voorgesteld. ICJ-inschrijvingen krijgen een bronleskoppeling zonder verplichte KCJ-groep. Controleer de voorgestelde koppelingen en de leerlingen per groep.</p>
                <div class="wiz-stats">
                    <div><small>Nieuwe groepen</small><strong>{{ $counts['lesson_groups_new'] }}</strong></div>
                    <div><small>Reeds gekoppeld</small><strong>{{ $counts['lesson_groups_existing'] }}</strong></div>
                    <div><small>Exacte bestaande groepen koppelen</small><strong>{{ $counts['lesson_groups_adopted'] }}</strong></div>
                    <div><small>Afwijkingen (niet koppelen)</small><strong>{{ $counts['lesson_groups_review'] }}</strong></div>
                    <div><small>Nieuwe groepsleden</small><strong>{{ $counts['lesson_members_new'] }}</strong></div>
                </div>
                @php $coTeaching=\App\Support\Dko3CoTeaching::fromImport($reviewRowsAll->all()); @endphp
                @if($coTeaching)
                    <div class="wiz-notice"><strong>Co-teaching herkend op basis van gelijktijdige lesmomenten</strong><p>{{ count($coTeaching) }} leerling-vakmomenten met meerdere leerkrachten op dezelfde locatie en hetzelfde lokaal. Bij identieke volledige leerlingengroepen wordt één gezamenlijke KCJ-groep voorgesteld. Elke leerkracht behoudt uitsluitend toegang via eigen actieve bronkoppelingen of expliciet verleende rechten. Afwijkende groepen blijven ter controle.</p></div>
                @endif
                @if($plan['lessonWarnings'])
                    <div class="wiz-notice wiz-orange"><strong>Afwijkende groepsindelingen</strong>@foreach($plan['lessonWarnings'] as $warning)<p>{{ $warning }}</p>@endforeach<p>Deze groepen worden niet automatisch verplaatst of overschreven. Controleer ze later via Lesgroepen; de bronles wordt wel bewaard.</p></div>
                @endif
                <div class="wiz-scroll"><table class="wiz-table"><thead><tr><th>Les-ID / vak</th><th>Leerjaren</th><th>Leerlingen uit export</th><th>Artelynx-lesgroep</th><th>Actie</th></tr></thead><tbody>
                @foreach($sourceRows as $sourceId=>$set)
                    @foreach($set->groupBy('subject_id') as $subjectId=>$members)
                        @php
                            $subject=$catalog['subjects']->get($subjectId);
                            $sourceKey=$sourceId.'|'.$subjectId;
                            $primaryKey=$lessonReview['groupAliases'][$sourceKey]??$sourceKey;
                            $action=$lessonReview['groups'][$primaryKey]??null;
                            $shared=$action && ($action['co_source_ids']??[]);
                            $group=$action?$existingGroups->get($action['group_id']):null;
                            $individual=$subject->evaluation_type!=='kcj';
                        @endphp
                        <tr><td>{{ $sourceId }} · {{ $subject->name }}<small>{{ strtoupper($subject->evaluation_type) }}</small></td>
                        <td>{{ $members->pluck('grade_code')->unique()->sort()->implode(' · ') }}</td>
                        <td><details><summary>{{ $members->pluck('student_id')->unique()->count() }} leerlingen</summary>@foreach($members->unique(fn($row)=>$row['student_id'].'|'.$row['grade_code']) as $row)@php $student=$catalog['students']->get($row['student_id']); @endphp<small>{{ $student?->last_name }}, {{ $student?->first_name }} · {{ $row['grade_code'] }}</small>@endforeach</details></td>
                        <td>{{ $group?->name ?? ($individual?'Niet vereist':($action?'Nieuwe groep':'Niet gekoppeld')) }}</td>
                        <td>{{ $individual?'ICJ · bronles':($shared?'Co-teaching · gezamenlijke groep':(['new'=>'Aanmaken','existing'=>'Bestaande groep aanvullen','adopted'=>'Exacte groep koppelen'][$action['action']??'']??'Afwijking · behouden')) }}</td></tr>
                    @endforeach
                @endforeach
                </tbody></table></div>
                <p>Niet-vermelde groepsleden blijven behouden ({{ $counts['lesson_members_preserved'] }}). Tijdelijke toegangsrechten worden niet automatisch toegekend.</p>
            @endif
            @if($plan['issues'])<div class="wiz-notice wiz-red">@foreach($plan['issues'] as $issue)<p>{{ $issue }}</p>@endforeach</div>@endif
            @if($step===7 && !$lessonsConfirmed)<div class="wiz-notice wiz-orange">Het importplan is gewijzigd. Bevestig stap 6 opnieuw.</div>@endif
            <form method="POST" action="{{ route($routePrefix.'save',$params+['draft'=>$draft->id]) }}">
                @csrf
                <input type="hidden" name="step" value="{{ $step }}">
                <input type="hidden" name="revision" value="{{ $draft->revision }}">
                <input type="hidden" name="plan_hash" value="{{ $plan['hash'] }}">
                <label class="wiz-check"><input type="checkbox" name="confirm_review" value="1" required> {{ $step===6?'Ik heb de bronlessen en lesmomenten gecontroleerd.':'Ik bevestig de voorgestelde veilige groepskoppelingen; afwijkingen blijven behouden.' }}</label>
                <div class="wiz-footer"><a class="btn btn-secondary" href="{{ route($routePrefix.'show',$params+['draft'=>$draft->id,'step'=>$step-1]) }}">Vorige stap</a><button type="submit" class="btn" @disabled(count($plan['issues'])>0 || ($step===7 && !$lessonsConfirmed))>Bevestigen en volgende stap</button></div>
            </form>
        @endif
    </section>
    @else
    <section class="card wiz-card">
        <h2>Eindcontrole</h2>
        @if($reviewError)<div class="wiz-notice wiz-red">{{ $reviewError }} Gebruik de vorige stappen om de koppelingen te herstellen.</div>
        @elseif($plan)
            @php
                $counts=$plan['counts'];
            @endphp
            <div class="wiz-stats">
                <div><small>Nieuwe vakinschrijvingen</small><strong>{{ $counts['subjects'] }}</strong></div>
                <div><small>Nieuwe les-/leerkrachttoewijzingen</small><strong>{{ $counts['assignments'] }}</strong></div>
                <div><small>Bestaande toewijzingen</small><strong class="wiz-green">{{ $counts['existing_assignments'] }}</strong></div>
                <div><small>Nieuwe domeininschrijvingen</small><strong>{{ $counts['domains'] }}</strong></div>
                <div><small>Nieuwe schooljaarinschrijvingen</small><strong>{{ $counts['school_years'] }}</strong></div>
                <div><small>Nieuwe trajectinschrijvingen</small><strong>{{ $counts['programs'] }}</strong></div>
            </div>
            @if(($counts['lessons_new']??0)+($counts['lessons_updated']??0)+($counts['lesson_groups_new']??0)+($counts['lesson_groups_existing']??0)+($counts['lesson_groups_adopted']??0)+($counts['lesson_groups_review']??0)>0)
                <div class="wiz-notice"><strong>DKO3-lessen en lesgroepen</strong>
                    <p>{{ $counts['lessons_new'] }} nieuwe lessen · {{ $counts['lessons_updated'] }} gewijzigde bronlessen · {{ $counts['lesson_groups_new'] }} nieuwe KCJ-groepen · {{ $counts['lesson_groups_existing'] }} bestaande gekoppelde groepen · {{ $counts['lesson_groups_adopted'] }} exact overeenkomende bestaande groepen · {{ $counts['lesson_members_new'] }} nieuwe groepsleden.</p>
                    <p>Les-ID, roostertekst, lokaal en leerkrachten worden bewaard. Een les met meerdere vakken krijgt afzonderlijke vakgebonden evaluatiegroepen. Ontbrekende groepsleden in de export worden niet automatisch verwijderd ({{ $counts['lesson_members_preserved'] }} behouden).</p>
                    @if($plan['lessonWarnings']??[])
                        <details open><summary>{{ count($plan['lessonWarnings']) }} groepsindelingen te controleren</summary>
                            @foreach($plan['lessonWarnings'] as $warning)<p class="wiz-orange">{{ $warning }}</p>@endforeach
                        </details>
                    @endif
                </div>
            @endif
            <div class="wiz-notice"><strong>Leerjaren per vak automatisch aanvullen</strong>
                <p>{{ $counts['subject_years_added'] }} nieuwe en {{ $counts['subject_years_reactivated'] }} eerder uitgevinkte leerjaarkoppelingen worden aangevinkt bij de definitieve import. Andere leerjaren blijven ongewijzigd. Overgeslagen beëindigde toewijzingen tellen niet mee.</p>
            </div>
            @if($counts['without_program'])<p>{{ $counts['without_program'] }} exportregels worden rechtstreeks met hun leerjaarcode gekoppeld, zonder verplichte studierichting.</p>@endif
            @if($counts['inactive_domains'] || $counts['inactive_programs'])<p class="wiz-orange">{{ $counts['inactive_domains'] }} domeininschrijvingen en {{ $counts['inactive_programs'] }} trajectinschrijvingen worden opnieuw actief gezet.</p>@endif
            @if($counts['ended_skipped'])<div class="wiz-notice wiz-orange"><strong>{{ $counts['ended_skipped'] }} beëindigde toewijzingen uit DKO3 worden overgeslagen.</strong><p>Herstel deze uitsluitend via Vaktoewijzingen als je ze opnieuw actief wilt maken.</p></div>@endif
            @if($counts['manual_conflicts'])<div class="wiz-notice wiz-orange"><strong>{{ $counts['manual_conflicts'] }} exportregels bevatten een nieuwe combinatie bij een leerling met manueel beheerde toewijzingen.</strong><p>Controleer de gemarkeerde regels. De bestaande toewijzingen worden niet beëindigd of vervangen.</p></div>@endif
            @if($counts['existing_not_in_file'])<div class="wiz-notice wiz-orange"><strong>{{ $counts['existing_not_in_file'] }} bestaande lesgegevens voor dit schooljaar staan niet in dit bestand.</strong><p>Ze blijven behouden. Controleer gewijzigde leerkrachttoewijzingen afzonderlijk vóór evaluaties worden vrijgegeven.</p></div>@endif
            @if($plan['issues'])<div class="wiz-notice wiz-red">@foreach($plan['issues'] as $issue)<p>{{ $issue }}</p>@endforeach</div>@endif
            @if(!$reviewValid)<div class="wiz-notice wiz-orange">De gegevens zijn gewijzigd sinds de vorige controle. <a href="{{ route($routePrefix.'show',$params+['draft'=>$draft->id,'step'=>6]) }}">Bevestig lessen en lesgroepen opnieuw.</a></div>@endif
            <h3>Gecontroleerde toewijzingen ({{ $reviewRows->total() }})</h3>
            <div class="wiz-scroll"><table class="wiz-table"><thead><tr><th>Excelrij</th><th>Leerling</th><th>Vak / domein</th><th>Graad / traject</th><th>Leerkracht</th><th>Vestiging</th><th>Actie</th></tr></thead><tbody>
                @foreach($reviewRows as $row)
                    @php
                        $student=$catalog['students']->get($row['student_id']);
                        $teacher=$catalog['teachers']->get($row['teacher_id']);
                        $subject=$catalog['subjects']->get($row['subject_id']);
                        $gradeYear=$catalog['years']->get($row['grade_year_id']);
                        $program=$gradeYear?$catalog['programs']->get($gradeYear->education_program_id):null;
                        $option=$gradeYear?$catalog['options']->get($gradeYear->education_option_id):null;
                        $state=$plan['rowStates'][$row['source_line']]??'existing';
                    @endphp
                    <tr><td>{{ $row['source_line'] }}</td><td>{{ $student->last_name }}, {{ $student->first_name }}<small>{{ $student->dko3_stamnummer }}</small></td>
                    <td>{{ $subject->name }}<small>{{ $catalog['domains']->get($row['domain_id'])->name }} · {{ strtoupper($subject->evaluation_type) }}</small>@if(isset($row['source']))<small>Les {{ $row['source']['lesson_id'] }} · {{ $row['source']['schedule'] }}{{ $row['source']['room']?' · '.$row['source']['room']:'' }}</small>@endif</td>
                    <td>{{ $row['grade_code'] }}<small>{{ $program?$program->name.($option?' · '.$option->name:''):'Rechtstreekse leerjaarkoppeling' }}</small></td>
                    <td>{{ $teacher->last_name }}, {{ $teacher->first_name }}</td><td>{{ $catalog['locations']->get($row['location_id'])->name }}</td>
                    <td class="{{ $state==='new'?'wiz-green':'' }}">{{ ['new'=>'Toevoegen','existing'=>'Bestaand','duplicate'=>'Dubbel in bestand','ended'=>'Beëindigd · overslaan','conflict'=>'Nieuwe combinatie · controleren'][$state] }}</td></tr>
                @endforeach
            </tbody></table></div>
            {{ $reviewRows->links('vendor.pagination.artelynx') }}
            <p>De definitieve import koppelt de leerlingen, domeinen, vakken, bevestigde trajecten, graadcodes, vestigingen en leerkrachten in één transactie. Eerdere jaren blijven behouden. Er worden geen lesgroepen afgeleid zonder groepsgegevens.</p>
            <form method="POST" action="{{ route($routePrefix.'commit',$params+['draft'=>$draft->id]) }}">
                @csrf<input type="hidden" name="revision" value="{{ $draft->revision }}"><input type="hidden" name="plan_hash" value="{{ $plan['hash'] }}">
                @if($counts['manual_conflicts'])<label class="wiz-check"><input type="checkbox" name="confirm_manual_conflicts" value="1" required> Ik bevestig ook de nieuwe combinaties bij manueel beheerde leerlingtoewijzingen.</label>@endif
                <label class="wiz-check"><input type="checkbox" name="confirm" value="1" required @disabled(count($plan['issues'])>0 || !$reviewValid)> Ik heb de koppelingen en wijzigingen gecontroleerd.</label>
                <div class="wiz-footer"><a class="btn btn-secondary" href="{{ route($routePrefix.'show',$params+['draft'=>$draft->id,'step'=>7]) }}">Vorige stap</a><button type="submit" class="btn" @disabled(count($plan['issues'])>0 || !$reviewValid)>Definitief importeren</button></div>
            </form>
        @endif
    </section>
    @endif
    <details class="card wiz-card wiz-cancel"><summary>Import annuleren</summary><p>Reeds aangemaakte stamgegevens en bevestigde vak-/vestigingsaliases blijven bestaan. Er worden geen leerlingtoewijzingen opgeslagen zolang de eindimport niet is bevestigd.</p>
        <form method="POST" action="{{ route($routePrefix.'cancel',$params+['draft'=>$draft->id]) }}">@csrf<input type="hidden" name="revision" value="{{ $draft->revision }}"><label class="wiz-check"><input type="checkbox" name="confirm_cancel" value="1" required> Ik wil dit importconcept verwijderen.</label><button type="submit" class="btn btn-secondary">Annuleren</button></form>
    </details>
@endif
@endsection
@push('styles')
<style>
.wiz-grade-scroll{overflow:auto;max-height:520px;border:1px solid #e3ecf0;border-radius:9px}.wiz-grade-table{margin:0!important}.wiz-grade-table thead th{position:sticky;top:0;background:#f1f6f7;z-index:1}.wiz-grade-code{display:inline-block;background:#e8f3f2;color:#176b70;font-size:11px;font-weight:650;border-radius:5px;padding:3px 7px;margin:2px}.wiz-grade-invalid{background:#fcecec;color:#b43b3b}.wiz-muted{color:#718496}.wiz-grade-table td{vertical-align:middle}.wiz-card{margin:0 0 16px;min-width:0}.wiz-card h2{font-size:18px;margin:0 0 10px}.wiz-card h3{font-size:15px;margin:16px 0 8px}.wiz-card p{color:#607588;font-size:12px;line-height:1.6;margin:8px 0}.wiz-card small{display:block;color:#607588;font-size:11px}.wiz-head,.wiz-resume,.wiz-match-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.wiz-resume{padding:10px 0;border-bottom:1px solid #e6eef3}.wiz-flow{display:flex;flex-wrap:wrap;gap:7px;margin:14px 0}.wiz-flow span,.wiz-flow a{padding:8px 10px;border:1px solid #d5e5ea;border-radius:8px;color:#607588;background:#f6fafb;font-size:11px;text-decoration:none}.wiz-flow a.wiz-current{background:#e2f1ef;border-color:#76b5af;color:#176b70;font-weight:800}.wiz-flow a.wiz-done{color:#17765a}.wiz-progress{height:5px;border-radius:8px;background:#edf3f6;overflow:hidden}.wiz-progress div{height:100%;background:#187f83}.wiz-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:14px 0}.wiz-stats>div{background:#f6fafb;border:1px solid #e3ecf0;border-radius:9px;padding:12px}.wiz-stats strong{display:block;font-size:22px;margin-top:5px}.wiz-green{color:#17765a!important}.wiz-orange{color:#a56c17!important}.wiz-red{color:#b43b3b!important}.wiz-notice{background:#f6fafb;border:1px solid #dce7ed;border-radius:9px;padding:12px;margin:12px 0;font-size:12px}.wiz-notice p{margin:5px 0;color:inherit}.wiz-match{border:1px solid #dce7ed;border-radius:10px;margin:12px 0;padding:13px}.wiz-match-head strong{font-size:13px;color:#17364a}.wiz-tag{background:#fff5e3;border-radius:6px;padding:4px 8px;font-size:11px}.wiz-fields,.wiz-create,.wiz-upload{display:flex;flex-wrap:wrap;align-items:end;gap:10px;margin-top:10px}.wiz-create{flex-basis:100%}.wiz-create[hidden]{display:none}.wiz-card label{display:flex;flex:1;min-width:150px;flex-direction:column;gap:5px;font-size:12px;font-weight:600;color:#475d73}.wiz-card .wiz-wide{flex-basis:100%}.wiz-card input:not([type=checkbox]),.wiz-card select{min-width:0;width:100%;box-sizing:border-box;padding:9px;border:1px solid #cddbe4;border-radius:8px;color:#17364a;background:#fff;font:inherit}.wiz-card .wiz-check{display:flex;flex-direction:row;align-items:center;gap:9px;margin:15px 0}.wiz-card .wiz-check input{width:16px;height:16px}.wiz-footer{display:flex;justify-content:flex-end;align-items:center;gap:9px;flex-wrap:wrap;margin-top:15px}.wiz-card .wiz-link{display:inline-block;font-size:12px;font-weight:700;color:#187f83;margin:5px 13px 10px 0}.wiz-matched summary,.wiz-cancel summary{cursor:pointer;font-size:13px;font-weight:700;color:#30586a}.wiz-matched{margin:15px 0}.wiz-scroll{overflow:auto;max-height:430px}.wiz-table{border-collapse:collapse;width:100%;font-size:12px;margin:8px 0}.wiz-table th,.wiz-table td{padding:7px 10px;border-bottom:1px solid #edf1f5;text-align:left}.wiz-table th{color:#607588;font-size:11px}.wiz-restart{margin-top:12px}.wiz-row-context{overflow-wrap:anywhere}.wiz-card button:disabled{opacity:.5;cursor:not-allowed}
.wiz-master{padding:10px 12px;border:1px solid #dce7ed;border-radius:8px;margin:9px 0}.wiz-master summary{cursor:pointer;color:#187f83;font-weight:700;font-size:12px}.wiz-link-button{border:0;background:transparent;color:#187f83;font:inherit;cursor:pointer;text-decoration:underline;padding:4px}.wiz-table td{vertical-align:top}.wiz-table td small{margin-top:3px}
</style>
@endpush
@push('scripts')
<script>
document.getElementById('wiz-apply-types')?.addEventListener('click',()=>{
    document.querySelectorAll('.wiz-type-choice').forEach(select=>{
        const option=Array.from(select.options).find(option=>option.value.startsWith('apply:')&&!option.disabled);
        if(option) select.value=option.value;
    });
});
document.querySelectorAll('.wiz-match .wiz-choice').forEach(select=>{
    const create=select.closest('.wiz-match').querySelector('.wiz-create');
    if(!create)return;
    const sync=()=>{create.hidden=select.value!=='create';};
    select.addEventListener('change',sync);sync();
});
</script>
@endpush
