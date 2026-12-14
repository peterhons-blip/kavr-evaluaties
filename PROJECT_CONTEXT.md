# Artelynx - PROJECT_CONTEXT.md

**Bijgewerkt:** 24 november 2026 (leerlingenmodule)  
**Product:** Artelynx - *Elk talent in ontwikkeling.*  
**Eerste school:** Kunstacademie Voeren-Riemst (KA-VR)  
**Repository:** `peterhons-blip/kavr-evaluaties`; actieve integratiebranch `main`  
**Status:** actieve ontwikkeling; platform- en gebruikersbasis plus een eerste schoolgebonden leerlingenadministratie met DKO3-import bestaan. Vakken, lesgroepen, inschrijvingen en evaluaties volgen nog.

> Dit document beschrijft de huidige, in de repository nagekeken stand; het vervangt de verouderde planning uit 13-19 november. Raadpleeg daarnaast `AGENTS.md` en `docs/GEBRUIKERS_EN_RECHTEN.md`. Laat in twijfelgevallen de bestaande code en tests beslissen, niet oudere statusnotities.

## 1. Doel en functionele grenzen

Artelynx vervangt de Excel-gebaseerde ICJ- (individueel competentiegericht jaarplan) en KCJ-fiches (klassikaal competentiegericht jaarplan) in het deeltijds kunstonderwijs. Eén platform bedient meerdere academies, met strikt gescheiden schoolgegevens. Personeel kan bij meerdere scholen horen, telkens met een afzonderlijke rol en actieve koppeling.

Beoogde onderwijsmodules: vakken en instrumenten, opleidingen/graden, leerlingen, inschrijvingen, lesgroepen, competenties en leerdoelen, ICJ/KCJ-evaluaties, feedback, periode-/jaaroverzichten en PDF-rapporten geschikt voor DKO3. Deze modules zijn niet automatisch aanwezig omdat er al rechten voor bestaan.

## 2. Stack en werkomgevingen

- Laravel 13, PHP **8.4.1 of hoger** (let op: XAMPP heeft op sommige ontwikkellaptops nog PHP 8.2 op het PATH), Composer, MySQL/MariaDB.
- Blade, HTML/CSS en beperkt JavaScript; geen Node/NPM-vereiste in het huidige traject.
- Windows/XAMPP voor ontwikkeling; Windows-webserver voor live. Gebruik PHP 8.4+ voor **zowel** CLI/Composer **als** de webserver.
- Lokale werkmap: `C:\xampp\htdocs\kavr-evaluaties`; doorgaans `http://localhost:8001`; ontwikkel-DB `kavr_evaluaties_dev`.
- GitHub `main` bevat de geïntegreerde actuele wijzigingen. `.env` en lokale databanken zijn niet onderdeel van Git.
- Branding: Artelynx, logo `public/images/artelynx-logo.webp` waar aanwezig, favicon `public/favicon.ico`. Kleuren: donkerblauw `#142b45`, turquoise `#59aaa5`, goud `#e5a65b`, roze `#c97f9a`.

## 3. Reeds geïmplementeerd - platformbasis

- Centrale authenticatie, login, wachtwoordreset/instellinks, sessies, accountstatus en eigen profiel/wachtwoordwijziging.
- Multischoolbeheer, schoolselectie, actieve school in sessie, schoolinstellingen, vestigingsplaatsen en configureerbare standaard-/schoolspecifieke loginlinks.
- Centrale personeelspagina met aanmaken/bewerken, schoolkoppelingen, actieve status, rolinformatie, zoeken/filteren/sorteren, bulkacties en Nederlandstalige paginering.
- Leerlingenadministratie per school: toevoegen/bewerken, zoeken/status/paginering, CSV/XLSX-DKO3-import met eenmalig voorbeeld en expliciete bevestiging. DKO3-stamnummer is schoolgebonden uniek en blijft tekst (voorloopnullen). Import voegt toe / werkt namen bij; ontbrekende leerlingen en inactieve status blijven behouden.
- DKO3-personeelsimport met preview, veilige gedeeltelijke import als standaard, schoolgebonden metadata, rollen en bescherming tegen ongewenste deactivering van platformbeheerders bij volledige sync. Dit is **personeelsimport**, geen reeds voltooid leerlingenimportproces.
- Platformrollen- en rechtenmatrix, per-school rolbeheer, individuele toelaten/weigeren/overnemen-afwijkingen en beheerhistoriek.
- Platforminstellingen, SMTP-testfunctie en uitgaande e-maillog met onderwerp voor nieuw geregistreerde mails. Het onderwerp kan privacygevoelig zijn; geen mailinhoud, wachtwoorden of resetlinks loggen.
- GitHub Actions-workflow `.github/workflows/artelynx-tests.yml` voor syntax-, Blade-, route- en featuretests bij push naar `main` en pull requests.

## 4. Huidige gegevens- en rechtenarchitectuur

- `users`: één globaal account per persoon; `is_platform_admin` is een afzonderlijk platformrecht.
- `schools`: school/tenant; `school_user`: gebruikerskoppeling met `role`, `is_active` en DKO3-schoolmetadata.
- `school_roles`: schoolgebonden roldefinities en functierechten.
- `school_user_permissions`: expliciete individuele uitzonderingen `allowed` (toestaan/weigeren) per school, gebruiker en recht.
- `students` bevat één leerlingrecord per school en stamnummer, naamvelden en actieve status. Exports bevatten nog geen vak-/inschrijvingskoppelingen.
- `school_settings`, schoollocaties, `school_years`, `evaluation_periods`, `access_audit_events` en de gebruikelijke Laravel-tabellen zijn aanwezig. Verifieer de actuele migraties voordat nieuwe tabellen worden gemaakt.
- Standaardrolcodes: `school_admin`, `director`, `administration`, `coordinator`, `teacher`, `jury`, `viewer`; daarnaast maatwerkrollen.
- Catalogus: `App\Support\SchoolRoleCatalog`. Rechtencontrole: `App\Support\SchoolAccess::allows($user, $school, $permission)`.
- Rechten in de matrix voor `students.*`, `groups.*`, `goals.manage`, `evaluations.*`, `reports.*` en deels `school.settings` zijn vooruitlopende autorisatiecodes, geen bewijs van werkende modules.

**Verplichte autorisatievolgorde:** actief account, actieve school, actieve en niet via DKO3 verborgen schoolkoppeling, bestaande schoolrol, eventuele individuele uitzondering, anders rolrecht. Platformbeheer geeft **niet automatisch** inzage in schoolinhoud. Een `evaluations.view`-recht alleen mag toekomstige leerkrachten niet alle evaluaties van een school tonen: dwing ook leerling-/lesgroeptoewijzing of expliciete directiebevoegdheid af.

## 5. Beveiligingscontrole van 24 november 2026

Gerichte **broncodecontrole** uitgevoerd op `SchoolAccess`, platformmiddleware, actieve-schoolmiddleware, schoolselectie, rollen-/personeelscontrollers, rechtenmatrix, User-model en bestaande autorisatietests. Dit is **geen volledige penetratietest** en geen bewijs dat alle routes of productieconfiguratie veilig zijn.

- Bevestigd in code: platformroutes vereisen `platform.admin`; schoolrollen zijn gebonden aan schoolcontext; individuele overrides hebben enkel effect bij een geldige, actieve schoolkoppeling; wijzigacties controleren server-side bevoegdheid.
- Afwijking gevonden: schoolselectie en `EnsureActiveSchool` hielden geen rekening met `dko3_hidden_at`, terwijl `SchoolAccess` verborgen koppelingen al weigerde.
- Correctie op `main`: schoolselectie (lijst én POST) en dashboardmiddleware gebruiken nu `wherePivotNull('dko3_hidden_at')`. Twee regressietests toegevoegd in `tests/Feature/PermissionsAndProfileTest.php`.
- Nog te **verifiëren door de testworkflow of lokaal**: alle tests na deze wijziging. Een GitHub-commit op zichzelf is geen geslaagde testrun.
- Verdere controles bij toekomstige onderwijsmodules: cross-school toegang met URL-ID's, objecttoewijzing per docent/jury, directe POST/PUT/DELETE-requests, rolwisseling tijdens actieve sessie en individuele toestaan/weigeren/overnemen-afwijkingen.
- Opvallend: de tekst in `docs/GEBRUIKERS_EN_RECHTEN.md` bevat nog een instructie voor een oude featurebranch; gebruik `main` en deze bijgewerkte projectcontext.

## 6. Nog te bouwen - inhoudelijke kern

1. Onderwijsdatamodel: opleidingen, graden, vakken/instrumenten, leerjaren, inschrijvingen en lesgroepen; leerlingenbasis is al gestart. Leg schoolscoping en eigenaarstoewijzing vóór de bouw vast.
2. Leerlingenimport op basis van `alleleerlingen_2026-2027.xlsx` is beschikbaar (stamnummer, naam, voornaam); vakken-/inschrijvingenimport uit `werklijst_allevakken.xlsx` volgt later. Koppeling op naam vereist een controle bij dubbelzinnige namen.
3. Competentie-/leerdoelenbibliotheek (o.a. gedrevenheid, creëren, vakdeskundigheid, onderzoeken, samenwerken, presenteren) met historische snapshots/versies.
4. Gemeenschappelijke evaluatiekern voor ICJ en KCJ: periodes, feedback, rubrics, eventuele punten en afscherming per lesgroep/leerling.
5. PDF-rapportering per leerling, groep en periode en DKO3-geschikte output; concrete DKO3-exportvereisten nog te bevestigen.

## 7. Werkafspraken

- Lees vóór programmeren `AGENTS.md`, dit bestand en `docs/GEBRUIKERS_EN_RECHTEN.md`; inspecteer bestaande routes, modellen, migraties, controllers en tests.
- Wijzig geen bestaande uitgevoerde migraties; maak nieuwe migraties. Geen destructieve commando's (`migrate:fresh`, `migrate:reset`) tegen bestaande gegevens.
- Elke schoolgebonden query moet expliciet aan de school gekoppeld zijn; controleer **ook** rechten en individuele leerling-/lesgroeptoewijzingen. Nooit uitsluitend op verborgen knoppen vertrouwen.
- Wachtwoorden, tokens, resetlinks, mailinhoud en vertrouwelijke evaluatiegegevens nooit naar Git/auditlogs schrijven.
- Schrijf tests voor positieve én negatieve autorisatiecases, inclusief twee scholen en directe object-URL's.
- Respecteer bestaande data en API's; geen automatische productie-uitrol bij een Git-push.

## 8. Synchroniseren en controleren

PowerShell op ontwikkellaptop (zorg dat PHP >= 8.4.1 actief is):

```powershell
cd C:\xampp\htdocs\kavr-evaluaties
git status
git pull origin main
composer install
php artisan migrate
php artisan optimize:clear
php artisan test
```

Live: eerst bestaande configuratie, lopende transacties en databank beschermen; daarna vanuit de bestaande projectmap:

```powershell
git status
git pull origin main
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
```

Gebruik op productie nooit een testcommando dat de echte databank wijzigt. Deze documentatie-update vereist op zich geen migratie. De aanvullende beveiligingswijziging evenmin.

**Volgende inhoudelijke ontwikkelfase:** onderwijsstructuur. De andere infrastructuuracties zijn geen onderdeel van de huidige opdracht.

## 9. Productieadres en huidige leerlingstap

- Officieel productieadres: **https://www.artelynx.be/**. Het oudere `kunstonderwijs.atheneumsinttruiden.be` is niet langer het primaire adres.
- Invoer: de DKO3-leerlingenexport heeft de kolommen `stamnummer`, `naam`, `voornaam`. Andere velden mogen niet uit deze export worden afgeleid.
- Platformbeheer: `/platform/leerlingen?school_id=...` (alleen platformadministrator).
- Schoolbeheer: `/school/leerlingen` (actieve school, `students.view` of `students.manage`, voor wijzigen/importeren `students.manage`).
- Preview-bestanden staan tijdelijk op de private lokale storage, gekoppeld aan gebruikerssessie en school, met vervaltijd; nooit uploaden naar Git.
- Alleen voorloopnullen, schoolgebonden uniekheid en persoonsnamen importeren; geen automatische uitschakeling wegens afwezigheid in export.
- De tests in `tests/Feature/Dko3StudentAdministrationTest.php` zijn toegevoegd. **Draai ze lokaal/CI voordat je productie bijwerkt.**

## Schoolomgeving en beheer (24 november 2026)

- Platformbeheer is voor het platform als geheel: scholen, globale instellingen, toezicht en ondersteuning.
- De **eigen schoolomgeving** is de operationele werkplek van leerkrachten, administratie en directie.
- Het schooldashboard toont uitsluitend toegestane modules en schoolgebonden tellingen. Schoolgebruikers kunnen leerlingen, personeelsleden, rollen/rechten, vestigingsplaatsen en schoolinstellingen openen volgens de bestaande schoolrollen.
- Nieuwe routes `/school/instellingen` en `/school/vestigingen` controleren server-side `school.settings` en gebruiken uitsluitend `active_school_id`; records uit een andere academie leveren 404 op.
- Schoolinstellingen passen alleen de schoolspecifieke loginteksten, kleuren, taal en tijdzone aan. Platformbrede instellingen en technisch systeembeheer blijven centraal.
- Het dashboard gebruikt expliciet schoolgebonden tellingen en gekwalificeerde pivot-query's om SQL-ambiguïteit te vermijden. Regressietests: `SchoolDashboardAccessTest` en `SchoolScopedManagementTest`.
- Voor deze aanpassingen zijn geen nieuwe migraties nodig. Voer lokaal `php artisan test` uit vóór live-uitrol.

## Schoollayout en aanmeldgeschiedenis (24 november 2026)

- Alle operationele schoolpagina's gebruiken nu de gedeelde Blade-layout `resources/views/layouts/school.blade.php`; dashboard, leerlingen, personeelsleden, rollen, vestigingsplaatsen en schoolinstellingen hebben dezelfde navigatie, schoolgebonden rechten en platformstijl-topbalk.
- Linksboven Artelynx; het schoollogo staat als afzonderlijke academie-identiteit bij de naam van de actieve school in de sidebar. Het schoolkeuzescherm toont geen redundant label 'Huidige school' meer en heeft een verbeterde profiel/afmeldnavigatie.
- Platformbeheer heeft **Aanmeldgeschiedenis** op `/platform/audit/logins`, uitsluitend voor platformadmins. Login-, logout-, mislukte login- en schoolkeuze-events staan in `login_events`, met IP, browser en timestamp; school is uitsluitend bekend wanneer expliciet gekozen.
- Mislukte loginpogingen bewaren alleen een gemaskeerde e-mailhint en geen password of token. Behandel toegang tot IP-/aanmeldgegevens als vertrouwelijke platformbeheerdersinformatie. Retentiebeleid nog te bepalen.
- **Nieuwe migratie noodzakelijk**: `2026_11_24_235959_create_login_events_table.php` via `php artisan migrate`. Regressietest `tests/Feature/LoginAuditTest.php` toegevoegd; voer lokaal `php artisan test` uit.

## Uitgebreid schoolbeheer (24 november 2026)

- Schoolbeheer is functioneel en visueel dichter bij Platformbeheer gebracht: personeelslijst met rol-/statusfilters en zoekfunctie, schoolrollen met volledige rechtenmatrix en bewerkknoppen, vestigingsplaatsen met statusoverzicht, en uitgebreide schoolinstellingen met academielogo-upload en kleurenvoorbeeld.
- De schoolpagina's gebruiken consequent `layouts.school`, met in de bovenbalk het **academielogo naast de actieve schoolnaam**. Het Artelynx-logo linksboven blijft de platformidentiteit.
- Alle schoolbeheercontrollers controleren `active_school_id` en `SchoolAccess::allows()`. Een schooladmin kan geen platformbrede SMTP-/systeeminstellingen, globale accountstatussen of gegevens van andere academies wijzigen.
- Toegevoegd: regressietests voor eigen academielogo en personeelsscope in `SchoolScopedManagementTest.php`. Geen nieuwe migratie voor deze uitbreiding. Draai `php artisan test` en `php artisan view:cache` vóór uitrol.

## Personeelsbeheer: wachtwoordstatus en resetlink (november 2026)

- Schoolpersoneelslijst: aparte uitgelijnde kolommen schoolrol, schoolstatus (pivot), globale accountstatus en wachtwoordstatus; wachtwoordstatus `Nog in te stellen` (`must_change_password`), `Ingesteld` (`password_set_at` aanwezig), anders `Onbekend`.
- Schoolfilters: naam/mail, rol, schoolstatus, wachtwoordstatus, 20/50/100 rijen. Bestaande schooladmin-wijzigingen lopen via één eigen schoolkoppeling per gebruiker; andere academies blijven onaangeraakt.
- Knop `Instellink mailen`/`Resetlink mailen` roept beveiligde, gelimiteerde POST `school.members.setup-link` aan en hergebruikt Laravel's wachtwoordbroker. Geen token of ruwe reset-URL tonen aan beheerders. Alleen `users.manage`, actieve accounts/koppelingen, schoolgebonden gebruikers; audit op `school.member.setup_link_sent`.
- Nieuwe tests staan in `SchoolScopedManagementTest.php`; voer deze lokaal uit. Geen migratie vereist.

## Schoolpersoneel: volledige bewerkpagina en compact overzicht

- Schoolpersoneelsbeheer heeft een aparte detailpagina `/school/gebruikers/{user}/bewerken` met voornaam, familienaam, e-mail, telefoon, eigen schoolrol en schoolactivering.
- Gedeelde profielvelden zijn accountbreed; voor medewerkers aan meerdere scholen vergt een wijziging expliciete bevestiging. Platformadministrators moeten voor hun accountprofiel naar Platformbeheer. Eigen schoolkoppeling mag via het overzicht worden gewijzigd.
- Wachtwoorden kunnen uitsluitend via een beveiligde reset-/instellink worden gewijzigd; geen leesbaar wachtwoord of token in schoolbeheer.
- De drie samenvattingstegels boven het personeelsledenoverzicht zijn verwijderd op verzoek. De lijst heeft nu ook een knop 'Bewerken' per rij.
- Toegangschecks (schoolgebonden en schoolbeheerrechten) zijn opgenomen in `SchoolScopedManagementTest.php`. Geen migratie nodig.

## Onderwijsstructuur en schooljaarinschrijvingen (25 november 2026)

- Nieuwe schoolgebonden tabellen via migratie `2026_11_25_220000_create_dko_education_structure_tables.php`: `education_domains`, `education_subjects`, `student_school_years`, `student_subject_enrollments`. Data wordt nooit stilzwijgend verwijderd; domeinen/vakken krijgen een actieve status. Een leerling blijft één leerlingdossier per school/stamnummer houden, met inschrijvingen per jaar en vak.
- `/school/onderwijsaanbod` en `/platform/onderwijsaanbod?school_id=...`: domeinen en vakken toevoegen, bewerken en inactief zetten. Platformbeheer kan een academie kiezen; de schoolomgeving vereist `groups.view` of `school.settings` voor lezen en `groups.manage` of `school.settings` voor wijzigen. Alle URL-objecten op school_id gecontroleerd. Regressietests: `EducationCatalogTest`.
- De leerlingenidentiteitsimport heeft een expliciete schooljaarkeuze (bv. `2026-2027`) en schrijft records in `student_school_years` zonder andere jaren te verwijderen of te deactiveren. Historisch oudere clients zonder schooljaar blijven technisch ondersteund; de browserform is verplicht. Het leerlingenoverzicht toont en filtert schooljaren; `students.is_active` is nu duidelijk als *dossierstatus* gelabeld, niet als loginstatus. Leerlingen kunnen niet inloggen.
- De import van domeinen/opleidingen en de lijst van vakinschrijvingen per leerling staan nog open: inspecteer eerst de echte XLSX/CSV-headers. Niet op naam matchen wanneer er een stamnummer beschikbaar is. Lege of afwezige rijen mogen niet automatisch historische inschrijvingen beëindigen. Voor een latere volledige jaarsynchronisatie aparte preview met expliciete toestemming en waarschuwingen implementeren.
- Het schema omvat `grade` en `study_year` op vakinschrijvingen, maar koppelingen via werkelijke DKO3-bestanden zijn **nog niet geïmplementeerd**. Leerkrachttoewijzingen/lesgroepen, opleidingen, ICJ/KCJ, competenties, historische schooljaarafsluitingen en PDF/DKO3-export volgen nog.
- **Verplichte uitrol:** eerst `php artisan migrate`, dan cache wissen en tests uitvoeren, lokaal én bij productie-uitrol (op productie `migrate --force` na backup). Geen `migrate:fresh` op dataomgevingen.

## Analyse echte DKO3-exports: schooljaar 2026-2027 (25 november 2026)

Drie door de opdrachtgever aangeleverde (niet in Git opnemen) XLSX-exports gecontroleerd:
- `alleleerlingen_2026-2027(1).xlsx`: 600 regels/600 unieke stamnummers; kolommen `stamnummer, naam, voornaam`; geen ontbrekende waarden of dubbele stamnummers.
- `alle_inschrijvingen_2026-2027.xlsx`: 647 regels, exact dezelfde 600 leerlingen, kolommen `stamnummer, naam, voornaam, domein, straatnaam, huisnummer, busnummer, postcode, gemeente`; domeinverdeling Muziek (Mu) 378, Beeld (Be) 198, Woord (Wo) 71. 46 leerlingen met meerdere domeinen, één met drie. Persoonsadres is geen vereiste voor evaluaties; importeer niet zomaar adresdetails.
- `werklijst_allevakken(1).xlsx`: 1119 regels, kolommen `leerling, vak, graad, vestigingsplaats, leerkracht`. 54 unieke vakbenamingen, 35 namen van leerkrachten, 8 vestigingsplaatsen, 19 graad-/jaarwaardes inclusief tekst zoals `C.1` en `S.2`. **Geen stamnummer of leraren-ID in deze export**. Er zijn 599 unieke weergavenamen, waarvan 598 uniek aan leerlingstamnummer kunnen worden gekoppeld en 1 dubbelzinnige naam bij 2 stamnummers (6 vakregels). Geen volledig identieke vakregels; 16 vakregels delen leerling+vak+graad+vestigingsplaats met minstens een afwijking, en 21 leerling+vak+graad-combinaties hebben meer dan één lerarennaam. Dit mag geen automatische deduplicatie of overschrijving worden.

**Besluit voor importontwerp:**
1. Bouw één jaarlijkse DKO3-importwizard die drie logisch onafhankelijke bestanden **in volgorde** accepteert: (1) leerlingenidentiteit, (2) domeininschrijvingen per gekozen schooljaar, (3) vak-/leerkracht-/vestigingsregels. Ondersteun herimport van één deelbestand zonder andere delen te verwijderen. Laat later een uniform DKO3-template met stamnummer ook in vaklijst of directe koppeling uit DKO3 toe.
2. Koppel (1) en (2) strikt op `school_id + stamnummer`; koppel (3) via een voorvertoning met exacte unieke naammatch binnen de geselecteerde school en schooljaar, en blokkering/handmatige keuze bij dubbels. Map leraren en vestigingen expliciet naar lokale records, nooit stilzwijgend op fuzzy match.
3. Domeininschrijvingen verschillen van vakinschrijvingen en van het algemene leerlingdossier. Een leerling kan in meerdere domeinen tegelijk ingeschreven zijn. Het jaar en de context blijven bij inschrijving en evaluatie horen; `students.is_active` alleen dossierstatus.
4. Voor schooljaarafsluiting, opleidingsgraad/-leerjaar, officiële lesgroepidentiteit, vakleerkracht-relaties en historische docenttoewijzingen zijn aanvullende modellen nodig. `student_subject_enrollments` heeft voorlopig `unique(student_school_year_id,education_subject_id)`; dat is mogelijk te restrictief voor meerdere leerkrachten/groepen voor hetzelfde vak. Herzie schema met afzonderlijke lesgroep-/lerarenkoppeling voordat vakkenimport productierijp is. Deel niet blind vakregels in via vak+graad+locatie: dit identificeert geen echte klas.
5. Elke stap: preflight op bestandsformaat, schooljaar, duplicaten en conflicts; preview van nieuw/bijwerken/ongewijzigd/niet te matchen; transactie + expliciete bevestiging; geen automatische verwijdering of deactivering bij afwezigheid in een deelbestand; idempotente herimport; audit van aantallen zonder persoonsgegevens.
6. Zowel /school als /platform ondersteunen dezelfde importstappen met schoolscoping; platformselectie expliciet. Zorg dat onduidelijke matches niet stilzwijgend gekozen worden en maak een rapport met te controleren regels.


## Officiële onderwijsstructuur KA-VR — bron-PDF 2021-2022 (25 november 2026)

Bron: door opdrachtgever aangeleverd document `KAVR  structuur 3 domeinen.pdf` (15 pagina's, **aanbod 2021-2022**). Dit document is belangrijk als historisch/inhoudelijk referentiekader voor de evaluatiemodule. **Niet automatisch aannemen dat het volledige aanbod in schooljaar 2026-2027 ongewijzigd is**; leg actuele opleidingen, uren, opties en vestigingen naast DKO3.

### Kernregel evaluatietype (expliciet bevestigd door opdrachtgever)
- **Instrument (INS) = ICJ, individuele competentiegerichte evaluatiefiche.**
- **Alle andere vakken = KCJ, klassikale competentiegerichte evaluatiefiche.** Dit betreft de afspraak voor KA-VR in deze ontwikkelfase, ook voor klassikaal Muziekleer, Groepsmusiceren, Muzikale en culturele vorming, Woordatelier, Storytelling, Dramastudio, Theater, Regie, Creatief Schrijven en Beeldatelier. Niet veralgemenen naar alle toekomstige academies zonder schoolspecifieke configuratiemogelijkheid.
- In database `education_subjects.evaluation_type` toegevoegd via migratie `2026_11_25_230000_add_evaluation_type_to_education_subjects.php` (default `kcj`). Op onderwerp-aanmaak/wijziging classificeert `DkoEvaluationType::forSubjectName` vaknamen die met 'Instrument' beginnen als `icj`; anders `kcj`. Let op: bestaande subjectrecords uit eerdere imports zijn na migratie standaard KCJ: controleer bestaande instrumentvakken en maak later een controle-/reclassificatiemogelijkheid die historische resultaten ongemoeid laat.
- ICJ/KCJ zijn typen **evaluatie**. Het bepaalt niet of een vak als les individueel of in groep georganiseerd wordt; die rooster-/lesgroepsstructuur staat apart. Instrument kan door één of meer leerkrachten gegeven worden. Bouw dus één evaluatiekern met twee verschillende invul-/weergavevormen en passende autorisatie.

### Domein Muziek (bron pagina's 1-8)
- Graad 1 (2 leerjaren): Kids-Academie (KA1 6 jaar; KA2 7 jaar), 1 uur; kleine groepjes kunnen gecombineerde graadsklassen vormen.
- Graad 2: jongeren **4** leerjaren, volwassenen **3**; elk leerjaar Instrument (INS, 1u) en Muziekleer (ML, 2u); de brochure noemt jongeren vanaf 8 jaar, volwassenen vanaf 15.
- Graad 3 (3 leerjaren), optie **Klassiek** of **Jazz-Pop-Rock**: Instrument, Groepsmusiceren (instrumentaal/vocaal/begeleidingspraktijk), Muzikale en culturele vorming (MCV). Keuzevakken vanaf bepaalde jaren: Muziektheorie (MT), Singer-songwriter (SSW); alternatieve leercontext voor groepsmusiceren onder voorwaarden.
- Graad 4 (3 leerjaren), studierichtingen **Vertolkend muzikant** en **Creërend muzikant**, opties Klassiek/Jazz-Pop-Rock. Instrument (of in creërend Compositie), Groepsmusiceren en keuzevakken Muziektheorie, Singer-songwriter, Compositie of Instrument; precieze keuze afhankelijk van optie en studierichting.
- **Specialisatie Muziek**: kortlopende studierichting na graad 4, 2 leerjaren, selectieve toelating; kan onder voorwaarden samengaan met 4e graad. Keuzevakken en alternatieve leercontext mogen niet als automatisch verplichte vakken worden geïnterpreteerd.
- Pagina 8: alternatieve leercontext in socioculturele vereniging; voorwaarden volgens academiereglement.

### Domein Theater / Woordkunst-drama (bron pagina's 9-13)
- Graad 2: 4 leerjaren, optie Woordkunst-drama, vak Woordatelier (WA).
- Graad 3: 3 leerjaren, optie Verteltheater, Storytelling (ST) en Dramastudio (DS).
- Graad 4: 3 leerjaren, studierichting **Vertolkend acteur**, optie Speltheater: Kunst- en cultuuratelier (KCA) plus Theater (TT) of Verteltheater Stemregie; Stemregie volgens bron enkel Voeren.
- Graad 4: studierichting **Theaterregisseur**, unieke optie Regie: Kunst- en cultuuratelier plus Regie; volgens bron enkel Voeren.
- Kortlopende studierichting **Schrijver**: 3 leerjaren C.1/C.2/C.3 Creatief Schrijven, volgens bron vanaf 15 jaar, enkel Zichen.

### Domein Beeld (bron pagina's 14-15)
- Graad 1: 2 leerjaren, Beeldatelier (6-7 jaar in brochure).
- Graad 2: 4 leerjaren, Beeldatelier (8-11 jaar).
- Graad 3: **6** leerjaren, Beeldatelier (12-17 jaar). Een 'graad' kan dus per domein verschillende aantallen leerjaren hebben.

### Noodzakelijke ontwerpeffecten / vervolg
1. Bouw schoolgebonden hiërarchie `domein → studierichting/opleiding → optie → graad → leerjaar → vakaanbod` en aparte jaarlijkse leerlinginschrijving; denk aan jongeren/volwassenen, kortlopende studierichting en specialisatie, keuzevakken en alternatieve leercontext. Niet elk traject doorloopt dezelfde graden.
2. Behoud onderscheid *vakcatalogus* versus *vakaanbod per schooljaar/graad/optie* versus *leerlingvakinschrijving* versus *lesgroep/docenttoewijzing*. KCJ hoort bij een lesgroep/klassikale beoordeling; ICJ bij leerling-instrumentvak, met schooljaar en leerkracht.
3. Bewaar tekstcodes zoals `2.1`, `3.3`, `4.1`, `C.1` en de speciale `S.1` als **tekst**, geen decimale getallen. Jaarprogressie verschilt per domein en jongeren/volwassenen.
4. Importeer vakken uit `werklijst_allevakken` pas nadat de leerlingkoppeling, leerjaarcodes, vaknormalisatie en meerdere docenten correct zijn gemodelleerd. Laat 2021-2022-bron geen onbekende actuele DKO3-waarden vervangen.
5. Schoollijsten in Platformbeheer staan voortaan gesorteerd: actieve scholen eerst, inactieve achteraan en expliciet als inactief gelabeld. Toegepast op onderwijsaanbod, leerlingen en personeelsselectie.

## Vestigingsplaatsen gekoppeld aan DKO3-vakinschrijvingen (26 november 2026)

- De export `alleleerlingen_2026-2027` heeft geen vestigingsplaats. Ook `alle_inschrijvingen_2026-2027` bevat alleen domein en persoonsadres (straat, postcode, gemeente), **geen lesvestiging**. Alleen `werklijst_allevakken` bevat de kolom `vestigingsplaats`.
- Waarden uit het laatst aangeleverde vakkenbestand (1119 rijen): Voeren 408, Zichen 280, Zichen (Jeugdhuis) 170, GBS De Klinker Riemst 111, Val-Meer (De Bond) 107, Herderen 23, Kanne 11 en Vlijtingen 9.
- **Geen primaire vestigingsplaats op `students`**. Een leerling kan binnen één jaar verschillende vakken op verschillende vestigingen volgen. De genormaliseerde locatiekoppeling zit in `student_subject_assignments.school_location_id` naast de individuele vakinschrijving, betrokken leerkracht en leerjaarcode.
- De DKO3-vakkenimport koppelt de locatie uitsluitend aan `school_locations` van de geselecteerde school (exact genormaliseerde naam). Geen fuzzy matches en geen automatisch aangemaakte dubbellocaties: ontbrekende/ambigue vestigingen blokkeren de import met rijmelding en moeten eerst worden gecontroleerd of gecorrigeerd in Vestigingsplaatsen.
- In het gedeelde leerlingenoverzicht (Schoolbeheer én Platformbeheer) worden de lesvestigingen nu per leerling getoond, samen met een schooljaarfilter en een schoolgebonden vestigingsplaatsfilter. De locaties worden via jaar -> vakinschrijving -> toewijzing opgevraagd; nooit via adres of domeininschrijving.
- Let op: wanneer een school twee naamvarianten voor dezelfde echte locatie gebruikt, maak dan op termijn expliciete DKO3-vestigingsaliassen (met handmatige goedkeuring), niet een extra fysieke vestiging zonder controle.

## ToDo schoolstructuur en beheer (30 november 2026)

- **Onderwijsstructuur vernieuwd:** `education_domain_grades` met `school_id`, `education_domain_id`, graad/trajectcode, label, aantal leerjaren voor jongeren en volwassenen, `can_combine_with_fourth`. Nieuwe migraties `2026_11_30_230000_create_education_domain_grades.php` en `2026_11_30_231000_seed_kavr_domain_grade_defaults.php`. Voor KA-VR: Beeld graad 1=2, 2=4, 3=6; Muziek graad 1=2, 2 jongeren=4/volwassenen=3, 3=3, 4=3, S-specialisatie=2 (mag gecombineerd worden met vierde graad); Woord graad 2=4, 3=3, 4=3, C Schrijver=3. Deze initiële waarden zijn gebaseerd op de historische 2021-2022-brochure en kunnen door de school aangepast worden; andere academies krijgen geen automatische KA-VR-structuur.
- **Gedeelde beheerpagina vernieuwd:** `resources/views/education/programs.blade.php`, gebruikt door `/school/onderwijsaanbod/opleidingen` en `/platform/onderwijsaanbod/opleidingen`. Eerst domein > graad/leerjarenaantal; dan uitklapbare opleidingen > opties > specifieke leerjaarcodes > vakaanbod. Bij concrete leerjaarcode zoals `3.2`, `C.1`, `S.2` leidt het systeem graad en volgnummer zelf af en valideert bij bestaande graadinstellingen het maximum.
- **Personeelsleden Schoolbeheer:** `POST /school/gebruikers/bulk`; selectievakjes en acties schoolkoppeling activeren/deactiveren, schoolrol instellen, instellinks mailen. Geen globale `users.is_active`-mutatie. School A/B-scoping; gearchiveerden uitgesloten, geen eigen schoolbeheertoegang kunnen verwijderen.
- **Domeinen/vakken** op school én platform alphabetisch domein -> vak via subquery. Voor KA-VR DKO3 exact drie domeinen Beeld/Be, Muziek/Mu, Woord/Wo.
- **Eén DKO3-inschrijvingenexport mag volstaan:** `alle_inschrijvingen_2026-2027.xlsx` met stamnummer, naam, voornaam en domein. In de domeinimport worden ontbrekende leerlingdossiers op stamnummer veilig aangemaakt en domeininschrijvingen per schooljaar gekoppeld. Preview toont uniek aantal nieuwe leerlingen. Bestaande leerlingnamen niet overschrijven; geen adressen importeren en geen data stilzwijgend verwijderen. Herhalen is idempotent. De aparte basisleerlingenimport blijft bestaan; vakkenimport blijft apart.
- Uitvoeren: `git pull origin main`, `php artisan migrate`, `php artisan optimize:clear`, `php artisan test`. De GitHub-commits zijn **geen bewijs dat PHP-/Blade-tests reeds geslaagd zijn**; beide pagina's en alle bulkacties handmatig controleren op lokale Windows-omgeving. Tests in `tests/Feature/Dko3SchoolEducationAdminTest.php`.
- **Nog open voor evaluatiekern:** inschrijvingen van dezelfde leerling in 4e graad én specialisatie van hetzelfde domein als afzonderlijke leertrajecten registreren (zonder ICJ-evaluaties te vermengen). De domeingraadconfig ondersteunt de combinatie, maar de volledige jaartraject-/evaluatiekoppeling vereist nog expliciete student-programma-entiteiten en UI. Niet afleiden uit domeinexport alleen.

## Aanvulling eind november 2026: gelijktijdige studietrajecten

- Nieuwe additieve migratie `2026_11_30_232000_create_student_program_enrollments.php` en model `StudentProgramEnrollment`. Eén leerling kan nu binnen hetzelfde schooljaar meerdere **verschillende opleiding+leerjaar**-inschrijvingen behouden, bijvoorbeeld `4.1` in Vertolkend muzikant en `S.1` in Specialisatie Muziek. Uniek per `student_school_year_id` + `education_grade_year_id`; geen verwijdering bij deactiveren.
- Schoolbeheer én Platformbeheer, via de bestaande leerling-bewerkpagina, kunnen jaarlijks meerdere trajecten toewijzen en afsluiten. De routes zijn `school.students.programs.store/update` en `platform.students.programs.store/update`; `StudentController` valideert academy scoping op leerling, schooljaar en leerjaar. Dit is een **expliciete manuele koppeling**, geen afleiding uit de huidige DKO3-domeinexport.
- `EducationProgramController` leest concrete leerjaarcodes zoals 2.4, 3.2, 4.1, C.1, S.2 zelf en berekent grade/study_year. Waar een `education_domain_grades`-configuratie bestaat, valideert hij de trajectlengte, inclusief jongere/volwassene. De beheerpagina vraagt dus niet langer graad en volgjaar dubbel.
- **Nog te doen** voor evaluatiemodule: dubbele instrumentvakken die in graad 4 én S kunnen voorkomen, op trajectniveau evalueren, niet exclusief op `student_subject_enrollments` (die tabel is historisch nog uniek per leerling-jaar-vak). ICJ/KCJ-registraties horen uiteindelijk expliciet aan jaar+traject+vak; niet samenvoegen over gelijktijdige trajecten. Studenttrajecten zijn nu wél afzonderlijk administratief registreerbaar.
- Tests: `tests/Feature/Dko3SchoolEducationAdminTest.php` bevat school-/platformpagina, schoolbulk, all-inschrijvingenimport en parallel graad4/S. De tests zijn toegevoegd maar niet lokaal uitgevoerd in de GitHub-workspace.

## Leerlingbulkbeheer en DKO-structuur (30 november 2026)

- Zowel Schoolbeheer als Platformbeheer: leerlingenlijst heeft aanvinkvakjes op huidige pagina, alles selecteren en bulkacties activeren, deactiveren, **verwijderen (herstelbaar)** en herstellen via filter **Verwijderd (herstelbaar)**. Route `school.students.bulk`/`platform.students.bulk`, maximaal 100 IDs, CSRF, expliciete verwijderbevestiging, `students.manage`/platformadmin én school_id-scoping, audit per student.
- Additieve migratie `2026_11_30_233000_add_soft_deletes_to_students.php` voegt `deleted_at` toe. Model `Student` gebruikt SoftDeletes. Dit is geen definitieve verwijdering: schooljaren, domeinen, vakken en bestaande historische records blijven behouden. Verwijderde stamnummers blokkeren expliciet in beide DKO3-importflows zodat niet onbedoeld een nieuw dossier verschijnt; herstel eerst in de leerlingenlijst.
- Beheerpagina Onderwijsstructuur (gedeeld school/platform): duidelijke kolomkoppen **Leerjaren jongeren**, **Leerjaren volwassenen**, **Combinatie met 4e graad?**, en ingebouwde legenda. Code 1–4 voor reguliere graden, C voor kortlopend, S voor specialisatie; '-' is niet een expliciet verbod voor volwassenen. De combinatie-indicatie is administratief en geen automatische toelating.
- **Regelgevingsnuance**: Vlaams DKO kent vier artistieke domeinen, vier graden in langlopende studierichtingen en daarnaast aparte kortlopende trajecten/specialisaties. Duur kan per domein EN specifieke studierichting/traject verschillen, bv. Beeld derde graad jongeren 6/7 en volwassenen 2. Bestaande `education_domain_grades` is voorlopige basisconfiguratie; later per studierichting variant-/trajectlengte en toelatingsregels modelleren. KAVR ICJ/KCJ is een schoolspecifieke evaluatieafspraak, niet Vlaams algemeen.
- Tests toegevoegd: `tests/Feature/StudentBulkManagementTest.php`. GitHub wijzigingen zijn niet lokaal uitgevoerd; na pull `php artisan migrate`, `php artisan optimize:clear`, `php artisan test`, en school/platform UI controleren. Geen `migrate:fresh` of harde deletes.

## Muziekopties bij vakken (1 december 2026)

De academie leverde een instrumentenlijst met de aanduidingen **klassiek**, **JPR (Jazz-Pop-Rock)** en **oude muziek**. Dit zijn opleidingsopties, niet automatisch afzonderlijke studierichtingen. Opties worden centraal als `education_options` aan een `education_program` beheerd. Via de nullable relatie `education_subjects.education_option_id` kan het vak aan een bestaande optie van een studierichting in hetzelfde domein en dezelfde academie gekoppeld worden. Een vak heeft daarnaast nog altijd de eigen `name` (behoud de DKO3-vakbenaming) en `discipline` (instrument, bv. Piano). School- en platformpagina voor domeinen/vakken delen dezelfde weergave en controller. Opties filteren en sorteren in dit overzicht. Alle bestaande vakken blijven zonder optie geldig.

Migratie `2026_12_01_080000_add_education_option_to_subjects.php` voegt de FK toe en maakt bij Kunstacademie Voeren-Riemst voor **bestaande reguliere muziekstudierichtingen** de drie opties aan, voor zover ze nog ontbreken. Er worden geen nieuwe studierichtingen aangemaakt. Is er nog geen reguliere muziekstudierichting, dan worden de opties later onder Onderwijsstructuur → Opties binnen een studierichting aangemaakt; zij worden niet schoolbreed als losse studierichting opgevat. Voor volgende iteraties: DKO3-vakkenimport matcht nog op vaknaam; voorkom dubbelzinnige gelijknamige vakken bij verschillende opties of breid matching expliciet uit. Een vak kan bij meerdere grade-year offerings worden gebruikt: een toekomstige many-to-many optie-koppeling kan nodig zijn als één vak echt in meerdere programma-opties wordt aangeboden.

## Vakopties zonder dubbele studierichtingsnamen (1 december 2026)

Het scherm **Domeinen en vakken** toont bij de optie-selectie per domein unieke labels (Klassiek, Jazz-Pop-Rock, Oude muziek) zonder '— Creërend muzikant / Vertolkend muzikant'. De programma-specifieke `education_options` blijven onder de onderwijsstructuur bestaan. Een vak koppelt de algemene labelwaarde via `education_subjects.option_name` (migratie `2026_12_01_103000_add_option_name_to_education_subjects.php`), zodat niet arbitrair een studierichting wordt gekozen wanneer enkel een instrument/vakoptie bedoeld is. De eerdere optionele `education_option_id` blijft leesbaar voor historische koppelingen; de migratie vult `option_name` vanuit die koppeling. Nieuwe vakselecties schrijven de algemene `option_name` en laten `education_option_id` leeg. Per domein/school wordt gevalideerd dat een optie in het onderwijsaanbod bestaat. Houd deze scheiding tussen vakoptie en trajectoptie aan bij DKO3-import en evaluaties.

## Aparte schermen onderwijsaanbod en scrolpositie na opslaan (1 december 2026)

De linkerzijbalk heeft **zowel in Schoolbeheer als Platformbeheer** aparte knoppen voor Domeinen, Vakken, Graden en trajecten, Studierichtingen, Opties, Leerjaren, Vakken koppelen en Leerling-vakken importeren. Domeinen en Vakken delen voorlopig `EducationCatalogController::index` en de Blade-weergave `education/index.blade.php`, maar krijgen een apart scherm via de gevalideerde `view=domains|subjects` queryparameter (zonder parameter blijft de oude gecombineerde weergave bestaan). De vijf onderdelen van `EducationProgramController::index` gebruiken de gevalideerde `section=grades|programs|options|years|offerings` queryparameter; zonder parameter blijft de bestaande gecombineerde pagina. Alle bewerkingen scopen op de actieve school of de in Platformbeheer geselecteerde school. POST-acties sturen terug naar hun onderdeel met een sectieanker. Per tab wordt met tijdelijke `sessionStorage` de scrolpositie opgeslagen en na redirect hersteld; bij studierichtingen wordt ook het geopende bewerkformulier heropend. `Vakken koppelen` bij een studierichting opent de afzonderlijke vakkenaanbodpagina met voorselectie van de studierichting. Beide omgevingen moeten bij verdere wijzigingen functioneel gelijk blijven. Maak geen aparte tabellen of duplicaatbeheer aan voor de verschillende navigatieschermen.

## Vereenvoudiging onderwijsaanbod en DKO3-vakimport (1 december 2026)

- **Studierichtingen** toont per opleiding een knop **Vakken bekijken en koppelen**. Die opent een eigen inline paneel met gekoppelde vakken per leerjaar, instelbare uren/keuzevak/status en een formulier voor nieuwe vakken. De aparte grote tabel voor vakkenaanbod is verwijderd. De oude `section=offerings`-URL wordt in de controller naar `section=programs` omgeleid, en opslaan van vakkenaanbod keert terug naar Studierichtingen. Historische relaties blijven behouden.
- **Opties** toont één bewerkbaar record per unieke optienaam; de eerdere dubbele bovenste chips en herhaalde rijen zijn weg. Achterliggend blijven opties per studierichting aanwezig. Naam- en statuswijzigingen via het unieke overzicht werken alle gelijknamige koppelingen binnen dezelfde school bij, plus vrije `education_subjects.option_name` labels; nooit gegevens van een andere academie.
- **Domeinen** en **Vakken** hebben geen bovenste cross-page-knoppen en geen extra leerlingen/vakkenblok onderaan. **Leerlingen en vakken koppelen** staat uitsluitend onderaan Studierichtingen.
- **DKO3-vakkenimport**: knoppen in Schoolbeheer, Platformbeheer en leerlingenschermen linken rechtstreeks naar het zichtbare uploadformulier via `mode=subjects#di-subject-import`; de overbodige tussen-uitleg op die importweergave is verwijderd. Platformimport kan ook zonder `school_id` worden geopend (valt dan terug op de eerst beschikbare actieve academie, net als de algemene onderwijsbeheerschermen), waarna de gebruiker de academienaam op het scherm controleert.
- Geen databasemigratie. Nieuwe regressietests voor de bereikbaarheid van de importweergave en het schoolgebonden gezamenlijk wijzigen van optienamen.

## Kerncompetenties en leerdoelen – nieuwe beheerbibliotheek (1 december 2026)

- Bronanalyse: zes aangeleverde ICJ/KCJ-werkboeken (Muziek graad 2/3/4; Woordatelier graad 2, Storytelling graad 3, Kunst- en cultuuratelier gemengde graden). **De zes kerncompetenties 1.0–6.0 zijn in alle zes bestanden dezelfde**, maar leerdoelteksten verschillen naar domein, graad en vorm; samen 341 vermeldingen en 318 unieke doelteksten. De bronnen zijn geen bewijs dat alle academies identieke leerdoelen gebruiken.
- Beheer via `/school/onderwijsaanbod/leerdoelen` en `/platform/onderwijsaanbod/leerdoelen?school_id=...`. Sidebar **Kerncompetenties en leerdoelen** onder Onderwijsaanbod. Controller `LearningGoalController`, gedeelde view `resources/views/education/goals.blade.php`, modellen `CoreCompetency` en `LearningGoal`, tabellen `core_competencies` en `learning_goals`.
- Datamodel: schoolgebonden `core_competencies` (code, naam, beschrijving, sorteerorde, actief) en `learning_goals` (tekst, competentie, actief, bron, sorteerorde; optionele `education_domain_id`, `grade_code`, `education_subject_id`, `evaluation_type`). NULL toepassingsveld = alle. Filters tonen tevens algemene doelen. Nieuwe scholen krijgen de zes gemeenschappelijke competenties automatisch, bestaande scholen via migratie.
- CSV-import van doelbibliotheek: UTF-8, kolommen `competency_code;competency_name;goal;domain;grade_code;evaluation_type;source`; maak eerst de bedoelde domeinen aan. Alle regels worden vooraf gevalideerd; insert in één transactie; bestaande identieke doelen+scope worden niet opnieuw toegevoegd. Bronbestand `artelynx_leerdoelen_broninventaris.csv` is uit zes xlsx-bestanden afgeleid; persoonsnamen zijn uit bronlabels verwijderd. De gemengde KCJ Kunst- en cultuuratelierlijst krijgt voorlopig geen domein-/graadbeperking om onjuiste automatisch afgeleide koppelingen te voorkomen.
- Later: leerkracht selecteert doelen die op zijn evaluatie van toepassing zijn; combineer algemene en beperkte doelen via toepassingsvelden. **Sla de tekst/versie van een gekozen doel als snapshot op in de evaluatie** zodat beheerwijzigingen bestaande rapporten niet herschrijven; nieuwe tabel voor evaluation_goal_entries met geselecteerde doel-ID en snapshot pas realiseren zodra evaluatie/rapportmodules bestaan. Beperk leraren tot schoolspecifieke actieve doelen.
- Beveiliging: wijzigacties vereisen `groups.manage` of `school.settings` in actieve school; platformbeheer vereist platformadmin en expliciete schoolcontext. Alle referenties naar competenties, domeinen en vakken worden schoolgebonden gevalideerd. Geen fysieke verwijderacties, enkel deactiveren.
- Deploy: migratie `2026_12_01_130000_create_competencies_and_learning_goals.php` uitvoeren; daarna doelbibliotheek importeren en tests `LearningGoalsAdministrationTest` uitvoeren.

## DKO3-vakkenwizard (3 december 2026)

De bestaande knop Leerling-vakken importeren opent in beide beheeromgevingen nu de gefaseerde wizard: bestand uploaden, vestigingen, vakken/domeinen, graden/leerjaren, leerkrachten, leerlingen en eindcontrole. De bronexport 'Alle vakken' heeft leerling, vak, graad, vestigingsplaats, leerkracht; de actuele gecontroleerde export bevat 1.119 regels, 599 verschillende leerlingnamen, 54 vaknamen, 35 leerkrachtnamen, 8 vestigingen en 19 graadcodes. Geen leerlinggegevens of bronexports in Git.

Nieuwe migratie 2026_12_03_210000_create_dko3_subject_import_drafts.php; Dko3SubjectWizardController, Dko3SubjectImportWizard, Dko3SubjectImportDraft en gedeelde education/subject-wizard.blade.php. Concepten zijn versleuteld, school- en eigenaargebonden, met revisiecontrole en 7 dagen hervatbaarheid vanaf de laatste wijziging. Afgeronde/geannuleerde concepten wissen de payload; oude concepten worden bij een nieuwe upload door die beheerder opgeschoond. Er is nog geen afzonderlijke periodieke purge-taak. Stamgegevens worden op bevestiging per stap gemaakt en blijven behouden bij annuleren. Leerlinginschrijvingen, domeinen, bevestigde studierichtingen, vakken en leerkracht-/vestigings-/graadkoppelingen worden pas in één eindtransactie opgeslagen, met server-side hercontrole van de planhash en expliciete bevestiging. Schooljaar, actieve school, account, rechten en alle target-ID's worden gecontroleerd. Voor schoolgebruik zijn students.manage en groups.manage of school.settings vereist; nieuwe vestiging vereist school.settings. Platformbeheer selecteert expliciet de academie.

Exacte unieke naamherkenning; vak- en vestigingsaliases worden per academie onthouden. Persoonsnaamkoppelingen zijn binnen het concept bewaard, niet hergebruikt over volgende imports zonder stabiele identifier; dubbele namen per bronregel oplossen en geen identieke bronregels verwijderen vóór identiteit is opgelost. Inactieve/verborgen/verwijderde personen niet automatisch koppelen. Leerjaarcode is niet hetzelfde als studierichting; valideer domeingraad, lengte en type programma; alleen expliciete bevestiging of unieke bestaande vakaanbieding koppelt een traject. Anders kan beheerder alleen de graadcode bevestigen, ook in bulk. Nieuwe domeingraad vraagt expliciete lengte, bestaande onjuiste instellingen wijzigen via het gewone beheer. Geen fictieve lesgroepen uit deze export afleiden.

Niet vermelde bestaande toewijzingen worden geteld en blijven behouden. Voor latere evaluatietoegang eerst gewijzigde leerkrachttoewijzingen expliciet verzoenen; geen automatisch wissen of deactiveren uit een mogelijk onvolledige export. De wizard toont een pagineerbare eindcontrole per bronregel, aantallen nieuwe/bestaande inschrijvingen en eventuele conflicten. Oudere directe preview/commit-routes blijven voor compatibiliteit; normale vakkenimport gaat via de wizard. Tests: Dko3SubjectImportWizardTest en Dko3SchoolEducationAdminTest. Test de werkelijke DKO3-export op een niet-productiedatabank of voer in productie alleen de gewenste gecontroleerde wizardstappen uit; nooit productietests draaien.

## Beheer vaktoewijzingen (4 december 2026)

Beide beheeromgevingen hebben een gedeeld overzicht, individuele formulieren en bulkacties in SubjectAssignmentController, SubjectAssignmentManager en students/assignments + assignment-form. Schoolbreed beheer vereist students.manage én groups.manage of school.settings; gewone leraren hebben geen toegang. CSV vereist daarnaast reports.export. Platformmutaties vereisen expliciete academiecontext en actieve school. Het overzicht filtert standaard niet-beëindigde toewijzingen; filter Beëindigd of Alle toewijzingen toont historische regels. Een wijziging maakt een nieuwe tuple of herstelt uitsluitend na expliciete toestemming een eerdere identieke tuple; de oude tuple wordt beëindigd, niet overschreven. De nieuwe migratie 2026_12_04_110000_add_assignment_lifecycle.php voegt ended_at, manually_managed en student_subject_assignment_events toe. Historiek bevat acties, uitvoerder, datum en eventuele gekoppelde vervanging. Bulk wijzigt leerkracht of vestiging of beëindigt maximaal 100 geselecteerde regels in één transactie; geen automatische samenvoeging van dubbele combinaties. Manueel toevoegen vereist een bestaande actieve schooljaarinschrijving, actief vak/domein/vestiging/personeelslid en geldige domeingraad. Geen traject afleiden; beëindigen van één vaktoewijzing beëindigt niet de administratieve vak-, domein- of trajectinschrijving.

Wizard-eindcontrole slaat exacte beëindigde combinaties over, inclusief hun inschrijvingsmutaties. Nieuwe combinaties bij leerlingen met minstens één manueel beheerde toewijzing in hetzelfde schooljaar worden gemarkeerd; aparte bevestiging vereist voordat deze als extra toewijzing worden toegevoegd. Er is geen impliciete vervanging, verwijdering of heractivering. De oude compatibiliteitsimport blokkeert beschermde combinaties en verwijst naar de wizard. Leerlingoverzicht telt beëindigde locaties niet mee; dossier toont beëindigde koppelingen met label. Gebruik bij toekomstige docentautorisatie altijd ended_at IS NULL én alle actieve dossier-/school-/rolchecks; beëindigde assignment-ID's mogen geen nieuwe evaluatietoegang verlenen. Historiek is vanaf deze migratie beschikbaar, niet retrospectief gereconstrueerd. Tests in SubjectAssignmentOverviewTest en Dko3SubjectImportWizardTest. Productie eerst back-up, migrate --force; geen tests op productie.

## Lesgroepen / klassikale groepen (4 december 2026)

De twee beschikbare originele DKO3 Alle vakken-exports werklijst_allevakken(2).xlsx en (3).xlsx zijn opnieuw rechtstreeks gecontroleerd: elk 1119 datarijen, vijf kolommen leerling/vak/graad/vestigingsplaats/leerkracht; 432 verschillende combinaties van vak + graad + vestigingsplaats + leerkracht (alle types). Geen groeps-ID, klasnaam of lesmoment; dit is geen bewijs van 432 echte groepen. Andere oudere exports waren niet beschikbaar voor hercontrole. Gebruik geen persoonsgegevens in Git.

Nieuwe migratie 2026_12_04_120000_create_lesson_groups.php, LessonGroupController, gedeelde students/lesson-group(s)-views, school.lesson-groups.* en platform.lesson-groups.*. Schoolbreed beheer vereist students.manage én groups.manage of school.settings, platformbeheer expliciete schoolcontext bij detail/mutaties. Alleen KCJ: actieve vaktoewijzingen die nog niet in een actieve groep zitten vormen voorstellen per schooljaar/vak/leerkracht/vestiging; een voorstel is geen groep. Beheerder geeft naam, optioneel lesdag en begin/einduur, en kiest expliciet de leden. Meerdere groepen met identieke combinatie en gemengde graden toegestaan. Elk lid verwijst naar de daadwerkelijke student_subject_assignment (niet alleen leerling-ID), één actieve groep per assignment. Alle mutaties schoolgescoped, schoollock en transacties, archiveren zonder verwijdering, auditlog bij groeps- en ledenwijzigingen. Groepcontext vast na aanmaak; bij wijziging vak/leraar/vestiging/schooljaar nieuwe groep en oude archiveren. Beëindiging via SubjectAssignmentManager beëindigt actieve lidmaatschappen; vervanging of herstel wordt niet automatisch in een groep gezet. Status van actieve dossiers wordt ook bij raadpleging gecontroleerd. De importwizard creëert of wijzigt geen groepen. Historiek bevat leden en eindstatus plus beheerhistoriek in access_audit_events; voor toekomstige evaluaties altijd school, actuele toewijzing, lidmaatschap, actieve groep en rechten controleren. Leerkracht ziet in deze fase geen schoolbreed groepsbeheer; eigen lesgroepen volgen bij Mijn leerlingen. Tests LessonGroupManagementTest. Geen productietests.

## Vakken – vestigingen en leerkrachten (4 december 2026)

Het gedeelde vakkenoverzicht toont één rij per catalogusvak met een compacte kolom Vestigingsplaatsen & leerkrachten. De combinaties zijn afgeleid uit actieve, schoolgebonden vaktoewijzingen in het gekozen schooljaar (standaard meest recente geregistreerde jaar), geen afzonderlijke vakrecords of fictieve geplande aanbiedingen. Groepeer per vestiging, tel unieke actieve leraren en toon bij meer dan vier combinaties uitklapbare details. Filters vestiging + leerkracht moeten op dezelfde toewijzing overeenkomen; de cel toont daarna alle combinaties voor het gevonden vak. Alleen bevoegde vaktoewijzingsbeheerders zien aantallen per combinatie en links naar de gefilterde lijst, met schooljaar en status=active. Geen nieuwe migratie. Tests in SubjectAssignmentOverviewTest.

Vakkenlijst: de optionele DKO3-vakcode is niet meer zichtbaar of invulbaar in de normale beheerinterface. Bestaande codes blijven opgeslagen en worden niet gewijzigd bij een gewone bewerking. De tabel gebruikt proportionele kolombreedtes, compacte ICJ/KCJ-velden en een verwijdericoon; bij een smalle beschikbare inhoudsbreedte schakelt ze over op responsieve kaarten. Domeinbeheer blijft ongewijzigd. Geen migratie.

## Lesopdracht en afstemming met lesgroepen (4 december 2026)

Gedeelde TeachingAssignments-query voor actuele vaktoewijzingen en passende KCJ-lidmaatschappen: schooljaar, vak, leerkracht, vestiging, school, niet-beëindigde toewijzing en lidmaatschap, actieve groep en gekoppelde dossiers. Vaktoewijzingen tonen gekoppelde groepsnaam of Nog in te delen; group_status=grouped/ungrouped filtert actieve KCJ-toewijzingen. Lesgroepen kunnen filteren op leerkracht, vak, vestiging; tellen alleen passende actieve leden, signaleren afwijkende leden, en tonen beschikbare voorstellen afzonderlijk van geblokkeerde toewijzingen met een oud niet-passend lidmaatschap. Corrigeer dat oude groepslidmaatschap expliciet. Personeelsleden hebben een Lesopdracht-link in beide beheeromgevingen, StaffTeachingController toont schooljaar, unieke leerlingen, ICJ/KCJ-aantallen, combinaties, groepen en controlewaarschuwingen. Schoolrechten: users.view én students.manage én (groups.manage of school.settings); platformbeheer bij meerdere gekoppelde scholen expliciete keuze. Vanuit lesopdracht links naar bestaande gefilterde beheerpagina's, geen dubbele gegevensopslag. Geen migratie. Nieuwe groepsindeling blijft een expliciete beheerhandeling na wijziging/beëindiging van een vaktoewijzing. Tests LessonGroupManagementTest.

## Mijn onderwijs en veilige leerkrachtpreview (4 december 2026)

MyTeachingController + TeachingAccess, gedeelde school/my-teaching.blade.php en school-layout in teachingMode. Standaard leraar/vakcoördinator of personeelslid met actieve toewijzing/groep kan eigen onderwijs zien mits actieve school/leden/account en effectieve students.view en/of groups.view (inclusief individuele overrides). Niet automatisch op basis van DKO3-naam/roltekst; DKO3-import behoudt reeds bestaande schoolrol, nieuwe rol normaliter teacher tenzij administratie. Persoonlijke query altijd op huidige school én doelgebruiker, actieve TeachingAssignments en exact passende memberships; leerlinglijst paginering/filters, groepen met lesmoment en actieve leden. students.view geeft persoonlijke inzage; schoolbrede leerlingenlijst vraagt daarnaast students.manage (oude URL redirect naar eigen lijst voor bevoegde niet-beheerders). Dashboard voor teaching-only gebruikers toont persoonlijke werkplek. Geen leerlingdossiers of evaluaties voor onbevoegden. Schoolbeheer preview vereist users.manage + students.manage + (groups.manage of school.settings); platformpreview platformadmin met expliciete gekoppelde actieve school. GET preview alleen-lezen met dezelfde teacher-view en diens rechten, geen impersonatie, geen auth/session- of rolwisseling, geen schrijfroutes, zichtbare banner en teruglink, audit teaching.preview.viewed met echte actor, doelgebruiker, school. No-store. Geen migratie. Voor toekomstige evaluaties afzonderlijke objectrechten en preview uitsluiten van writes. Tests LessonGroupManagementTest en Dko3StudentAdministrationTest.

## Sneltoegang lesopdrachten en preview (4 december 2026)

Rechtsboven Inloggen als opent de gedeelde doorzoekbare selector (TeachingPreviewSelectorController, school.teaching.choose / platform.teaching.choose); uitsluitend bevoegde beheerders, actieve bevoegde doelpersonen. Onder Personeelsleden in beide beheermenu's Lesopdrachten (staff-teaching.index), met dezelfde selector voor administratieve inzage, inclusief inactieve personeelsleden. Platform kiest expliciet een actieve academie; Schoolbeheer blijft beperkt tot de actuele academie. De bestaande preview blijft alleen-lezen, geen accountovername. Selectie en doelroutes controleren rechten en schoolbinding afzonderlijk. Geen databankmigratie. Tests LessonGroupManagementTest.

Inloggen als in de bovenbalk gebruikt nu een gedeelde doorzoekbare dropdown (partials/teaching-preview-dropdown + styles), met on-demand JSON via de bestaande beveiligde teaching.choose-route (Accept: application/json, private/no-store). In Platformbeheer eerst academie zoeken/kiezen, in Schoolbeheer de actieve academie. Klik op een leerkracht opent dezelfde geauditeerde alleen-lezen preview. Geen directorydata in andere pagina's; aparte selector blijft beschikbaar als fallback zonder JavaScript. Lesopdrachten-menu blijft een eigen beheerpagina. Tests LessonGroupManagementTest controleren JSON, bevoegdheid en schoolisolatie.

## Gegevenscontrole (4 december 2026)

SchoolDataQuality + SchoolDataQualityController en school/data-quality.blade.php, school.data-quality.index / platform.data-quality.index, beide menu's naast Lesgroepen. Live alleen-lezen controle per geregistreerd schooljaar. Schoolrechten students.manage én (groups.manage of school.settings), platformadmin met gekozen school. Geen wijzigingen, geen migratie. Tien controles: actieve ingeschreven leerlingen zonder bruikbare toewijzing; actieve KCJ zonder passende groep; niet-gearchiveerde lege groep; niet-beëindigde toewijzing met onbeschikbare docent of andere inactieve relaties; ongeldige actuele groepslidmaatschappen; meerdere passende groepen per assignment; actieve assignment met onbekende/ongeldige graadcode (actieve domeinconfig, maximale jeugd/volwassenlengte, geen leeftijdsafleiding); gebruikte vak+graad+evaluatievorm zonder actief passend leerdoel met actieve kerncompetentie (null-scope algemeen); meerdere actieve leskoppelingen per leerling+vak+volledige leerjaarcode als informatieve controle, geen automatische samenvoeging. Parallelle verschillende graden zijn toegestaan. Geen conclusie over volledigheid van doelen, alleen aanwezigheid; ongeldige graden apart gemeld en niet in doelcontrole. Leerlingen zonder ingeschreven schooljaar vallen buiten jaarcontrole; historische beëindigde assignments/groepen worden niet als actief geteld. Aantallen kunnen overlappen. Details doorzoekbaar, 50 per pagina, links naar bestaande beheerpagina's. No-store, actuele gegevens schoolgescoped, geen logs van leerlinginhoud. Test in LessonGroupManagementTest.

## Beheerdashboards (4 december 2026)

Gedeelde compacte responsive vormgeving in partials/admin-dashboard-styles.blade.php. Schooldashboard houdt persoonlijke leerkrachtweergave intact; SchoolDashboardSummary berekent alleen voor schoolbrede onderwijsbeheerders actuele schooljaarcijfers met TeachingAssignments (actieve toewijzingen, unieke leerlingen/leerkrachten, ICJ/KCJ, niet-gearchiveerde groepen, vier snelle controles, verdeling per domein en top zes vestigingen). Meest recent geregistreerde jaar uit leerlingen/lesgroepen; stamgegevens los daarvan. Domein- en vestigingsaantallen kunnen overlappen. Volledige SchoolDataQuality-inspectie blijft op eigen pagina; geen zware controles op ieder dashboard. Catalogus- en personeelstatistieken respecteren hun bestaande rechten. Platform DashboardController: actuele globale accounts, actieve schooldossiers en locaties, unieke succesvol aangemelde accounts en succesvolle logins laatste 7 dagen, maximaal acht academies met actieve dossier-/koppelingsaantallen, auditactiviteit en bestaande ArtelynxOperationsStatus voor laatste back-up/monitoring/taken met versheidscontrole. Geen live verificatie Azure, geen technische status voor schoolleden. Geen evaluatiecijfers zolang evaluatiemodule ontbreekt. Geen migratie. Tests LessonGroupManagementTest en SchoolDashboardAccessTest.

## Lesopdrachtenoverzicht (4 december 2026)

StaffTeachingController::index en students/staff-teaching-index.blade.php vervangen de oude personeelskeuzepagina in beide beheeromgevingen. Bestaande staff-teaching.index routes en teacher_id redirects blijven. Schoolgebonden, dezelfde autorisatie als de detailpagina; platform kiest academie, schoolbeheer blijft binnen actieve school. Per schooljaar verzamelde aggregaties uit TeachingAssignments (geen query per personeelslid): unieke leerlingen, ICJ/KCJ, niet-gearchiveerde groepen, nog in te delen KCJ en ongeldige actuele toewijzingen; vakken en vestigingen uit actieve combinaties. Status/zoek/sortering, vak+vestiging op dezelfde combinatie, paginering 50. Filters selecteren personeelsleden maar cijfers blijven de volledige lesopdracht; inactieven blijven zichtbaar voor administratieve controle. Samenvattende tellers gelden voor de hele gekozen academie en jaar, niet zoekresultaten. Volledige groepsconsistentiecontrole blijft op Gegevenscontrole/detailpagina. Teruglink naar lesopdrachten met behoud van school/jaar. Preview dropdown blijft ongewijzigd. Geen migratie. Tests LessonGroupManagementTest.

## Vervangingen en co-teaching (4 december 2026)

Migratie 2026_12_04_130000_create_teaching_delegations, TeachingDelegationController, TeachingDelegations en beheerweergaven students/delegations-*. Onder Vervangingen & co-teaching in beide beheermenu's, links vanuit lesopdracht, ICJ-vaktoewijzing en KCJ-lesgroep. Schoolgebonden extra bevoegdheid op precies één oorspronkelijke actieve ICJ-assignment of één bevestigde KCJ-lesgroep per record; bulkselectie maximaal 100 van hetzelfde type/oorspronkelijke docent. KCJ-groep volgt actuele passende leden, geen gekopieerde leerlingkoppelingen. Periode inclusief beide datums, binnen schooljaar 1 september–31 augustus; co-teaching eveneens einddatum, desgewenst heel schooljaar. Maximaal één vervanger tegelijk per scope, meerdere co-teachers toegestaan, geen overlappende grants voor dezelfde ontvanger/scope. Geen kettingdelegatie, geen wijziging oorspronkelijke leerkracht, behoud diens inzage. Bij beëindiging bronassignment/archivering groep worden niet-verstreken grants ingetrokken met audit; verlopen blijven historiek. Handmatig intrekken onmiddellijk, verlengen door nieuwe niet-overlappende koppeling (geen inline edit). Actieve bron/ontvanger/schoolkoppeling en effectieve rechten op elk verzoek; inactive/verborgen bron of ontvanger of ongeldige koppeling blokkeert toegang. Tijdelijke afwezigheid dus niet via uitschakelen oorspronkelijk account. Ontvanger students.view, voor groepen ook groups.view. Geen rechtenverhoging/rolwijziging. Schoolbeheer users.manage + students.manage + (groups.manage of school.settings); platformbeheer expliciete schoolcontext bij writes. MyTeachingController en preview gebruiken TeachingDelegations::personalAssignments/personalGroups/personalMemberships; labels en einddatum, bron niet gedupliceerd. Schoolbrede gegevenscontrole en lesopdracht-tellers blijven tellen op oorspronkelijke toewijzingen; aparte koppelingenlijst met status/filters en inkomende/uitgaande koppelingen. Geen evaluatieschrijven, overname van evaluatieverantwoordelijkheid of publicatie geïmplementeerd; toekomstige evaluatiemodule moet object- en tijdgebonden toegang plus evaluations.write en expliciete verantwoordelijkheid controleren. Tests LessonGroupManagementTest.

## Leerjaren per vak (8 december 2026)

Nieuwe migration 2026_12_08_100000_create_education_subject_grade_years, onafhankelijke schoolgebonden vak+leerjaarconfiguratie; geen verplichte studierichting. Beheer onder Onderwijsstructuur > Leerjaren per vak, met selectievakjes per actieve domeingraad, zoeken/filteren en optioneel bekende actuele vaktoewijzingscodes aanvinken, daarna expliciet opslaan. Bestaande programma's/opties/aanbod en leerlinginschrijvingen behouden. Inactiveren van codes bewaart record; geen automatische overname, geen wijziging bestaande vaktoewijzingen. Gegevenscontrole meldt geldige domeincodes buiten een eerder ingestelde vakconfiguratie; nog niet ingestelde vakken worden niet als fout aangemerkt. Import en manuele vaktoewijzingen worden voorlopig niet geblokkeerd door deze nieuwe configuratie; eerst met school afstemmen. Schoolbeheer bestaande groups.manage of school.settings, platform expliciete school bij schrijven, geen wijzigingen aan inactieve school. Tests EducationCatalogTest.

### Matrix leerjaren per vak (8 december 2026)

De uitklapbare vakkenlijst is vervangen door een matrix in dezelfde beheerpagina: domein- en graadselectie, zoek/statusfilter, vakken per rij en actieve domeincodes per kolom, rij-/kolomselectie uitsluitend voor zichtbare bewerkbare cellen, bekende codes uit actieve vaktoewijzingen visueel onderscheiden en met één knop aanvinken (additief). Wijzigingen blijven client-side behouden bij filterwissels, met waarschuwing bij verlaten, herstelknop en één opslagknop. Nieuwe POST education.subject-years.matrix in beide omgevingen, behoud legacy PUT voor compatibiliteit. JSON bevat alleen expliciet gewijzigde cellen (max. 10.000); transactioneel en schoolgescoped, actieve school/vak/domein en toegestane code vereist, inactiveren bewaart records, audit aantal wijzigingen. Geen wijzigingen aan verborgen/ongeselecteerde vakken of graden, import of leerlingtoewijzingen; geen migratie. Oude codes buiten domeininstellingen zichtbaar als waarschuwing, niet wijzigbaar via matrix. JavaScript vereist voor bewerken. Tests EducationCatalogTest.

### Vereenvoudigde DKO3-import, stap 3 (8 december 2026)

Geldige leerjaarcodes uit de export krijgen automatisch de keuze `only`, zonder verplichte studierichting. Een bestaande unieke passende vakaanbieding blijft bruikbaar als traject; eerder bevestigde geldige trajectkeuzes in concepten blijven behouden. Verouderde trajectkeuzes kunnen na expliciete bevestiging terugvallen op de geldige graadcode. Ongeldige domeingraden blijven blokkeren; ontbrekende graden expliciet aanmaken. Stap 3 toont een compacte tabel per vak met geldige en te corrigeren codes, geen individuele trajectkeuzekaarten. Geen automatische wijziging van leerjaren-per-vak of leerlinggegevens tijdens de stap. Finale import, rechten, conceptrevisies en eindcontrole blijven intact. Geen migratie. Tests Dko3SubjectImportWizardTest.

### Leerjaren per vak automatisch aanvullen bij import (8 december 2026)

De definitieve DKO3-vakkenwizard vult de matrix additief aan met unieke vak-leerjaarcombinaties uit daadwerkelijk verwerkte regels, binnen dezelfde transactie en schoollock. Nieuwe combinaties worden aangemaakt, eerder uitgevinkte opnieuw geactiveerd; niet-vermelde leerjaren blijven ongewijzigd. Overgeslagen beëindigde assignments tellen niet mee. Eindcontrole toont aantallen nieuwe/heractiveerde combinaties en neemt de wijzigingen op in de planhash. Conceptstappen veranderen de matrix niet. Geen migratie. Tests Dko3SubjectImportWizardTest.

### Leerlingendossier, dubbele namen en sortering (8 december 2026)

Vakken per schooljaar: rechtstreeks toevoegen, desgewenst met volledige lesgegevens via SubjectAssignmentManager; afsluiten beëindigt gekoppelde lessen en bewaart historie; heropenen herstelt lessen niet stilzwijgend. Expliciete DELETE voor foutieve vakinschrijving verwijdert alleen die inschrijving en de eigen toewijzingen, groepslidmaatschappen, delegaties en assignment-events in een schoolgelockte transactie. Andere vakken/groepen blijven intact. Cross-assignment historische verwijzingen blokkeren verwijdering; toekomstige evaluatiemodule moet expliciete guards en restrictieve foreign keys toevoegen. Technisch audit-event zonder leerlingidentiteit. Foutieve gegevens in een volgende DKO3-export kunnen opnieuw geïmporteerd worden. Beide beheeromgevingen, students.manage en voor lesgegevens/verwijderen ook groups.manage of school.settings. DKO3-wizard herkent dubbel voorkomende leerlingnamen uitsluitend via één unieke actuele bestaande lescombinatie (vak, leerjaar, vestiging, leerkracht, schooljaar), ook bij gewijzigde rijvolgorde; identieke bronregels, meerdere kandidaten, inactieve of beëindigde bronkoppelingen en nieuw schooljaar vereisen handmatige keuze. Geen persoonsalias op naam alleen. Herkende dubbele namen worden apart zichtbaar en corrigeerbaar getoond. Lesgroepen en groepsvoorstellen sorteerbaar via kolomtitels, standaard vak/domein oplopend, sortering vóór paginering, filters behouden. Geen migratie. Tests Dko3StudentAdministrationTest, Dko3SubjectImportWizardTest, LessonGroupManagementTest.

### DKO3-werklijsten (9 december 2026)

Werkelijke XLSX-bronnen lokaal volledig uitgelezen (geen leerlinggegevens in Git): 600 leerlingen, 1.107 lesinschrijvingen, 284 les-ID's, 54 vakcodes, acht vestigingen; 46 leerlingen in meerdere domeinen, 37 bronlessen met meerdere vakcodes en 177 met meerdere leerjaarcodes. Leerlingenwerklijst 1 lijn per leerling (stamnummer, naam, voornaam, roepnaam, persoonid), lessenwerklijst 1 lijn per lesinschrijving (stamnummer, persoonid, domein, vaknaam, vakofficilenaam, vakcode, graadleerjaar, lesid, vestigingsplaats, lesmomenten, klasleerkracht en optionele metadata). Beide bestanden bevatten dezelfde leerlingidentiteiten; domeinen volgen uit alle lesregels, niet uit de enkelvoudige domeinkolom van de leerlingenlijst. Oude importformaten blijven ondersteund. Nieuwe migration 2026_12_09_090000_create_dko3_lesson_sources: students.dko3_person_id uniek per school en preferred_name; dko3_lessons uniek per school/jaar/source_id; dko3_lesson_assignments als bronles-vaktoewijzingskoppeling met inschrijvingsmetadata; optionele bronles-FK op lesson_groups, uniek per bronles en vak. Leerlingenimport eerst opnieuw uitvoeren om persoon-ID te vullen; geen automatische persoonskoppeling bij conflicterende IDs. Vakken per officiële code mappen, code-alias per school; voorgestelde evaluatievorm via officiële vaknaam, bestaande vormen niet overschrijven. DKO3 bronles behoudt alle roostertekst, lokaal, vaste en actuele leerkrachtnamen; wekelijks enkelvoudig lesmoment kan veilig worden geprojecteerd op weekday/start/end; meerbloks en eenmalige momenten blijven tekst. KCJ: afzonderlijke evaluatiegroep per bronles+vak, gemengde graden toegestaan; ICJ krijgt bronleskoppeling zonder verplichte KCJ-groep. Exacte bestaande actieve groepsrooster kan worden gekoppeld, afwijkende/archived/overlappende groepen niet verplaatst en als waarschuwing getoond. Geen impliciete deletions, beëindigingen, heropening van historische groepsleden of nieuwe tijdelijke toegangsrechten. Brongegevens actualiseren bij eindtransactie; gewone lokale roosterwaarden alleen actualiseren indien nog gelijk aan vorige bronprojectie. Individuele inschrijvingsmetadata wordt opgeslagen, niet automatisch als studierichting/optie gematerialiseerd. Roosterweergave bij lesgroepen, leerlingendossier, lesopdracht en Mijn onderwijs vanuit geautoriseerde actieve vaktoewijzingen. Tests synthetische CSV met werkelijke kolommen, dubbele namen, gemengde vakken/graden, herhaalimport, complexe tijden en rechten. Werkelijke XLSX's niet in productie geïmporteerd; controleer de eindreview en bestaande catalogus/groepen lokaal. Geen automatische sync van ontbrekende bronregels of vervangingsrechten; daarvoor een expliciete reconciliatie ontwerpen.

### DKO3-lessenimport: afzonderlijke controlestappen

De gedeelde wizard heeft acht stappen. Stap 6 toont de unieke bronlessen, originele lesmomenten, leerkrachten, lokalen en nieuw/gewijzigd/ongewijzigd. Stap 7 toont per bronles en vak de groepsleden, leerjaren en veilige acties (aanmaken, bestaande koppeling aanvullen, exact overeenkomende groep koppelen, of afwijking behouden); ICJ blijft zonder verplichte KCJ-groep. Beide stappen vereisen een afzonderlijke bevestiging van de actuele planhash. Stap 8 is de eindcontrole; de server verifieert beide hashes opnieuw onder dezelfde schoollock voordat gegevens worden geïmporteerd. Bij gewijzigde koppelingen of plan moet opnieuw vanaf stap 6 worden bevestigd. Oude concepten in stap 6 kunnen rechtstreeks verder; oude exports zonder les-ID krijgen een expliciete melding. Geen schemawijziging en geen wijziging aan bestaande synchronisatieregels. Afwijkende groepen worden niet manueel herverdeeld in de wizard; ze blijven behouden voor controle via Lesgroepen. Tests Dko3SubjectImportWizardTest.

### Evaluatievormen en vakkoppelingen in stap 2

Afwijkende ICJ/KCJ-vormen zijn in de wizard expliciet te behouden of over te nemen; een bulkknop selecteert alle toegestane voorstellen, maar schrijft niets tot Opslaan. Wijzigingen gelden meteen voor de schoolgebonden vakcatalogus en worden geaudit. KCJ naar ICJ is in de wizard geblokkeerd bij actieve lesgroepen; bestaande groepen worden niet gewijzigd. Nieuw gekoppelde vakken met afwijkende vorm vragen een aparte bevestiging vóór verdergaan. Naamovereenkomsten (inclusief koppeltekens/spaties) worden maximaal drie suggesties binnen toegestane kandidaten; geen automatische fuzzy-koppelingen. Geen migratie.

### Officiële DKO3-vakgegevens op vakniveau

Nieuwe migratie voegt dko3_subject_code, dko3_official_name, subject_category, music_style en instrument_name toe aan education_subjects. De korte lokale vaknaam, bestaande code/discipline en evaluatievorm blijven ongewijzigd. Stap 2 toont de volledige bronbenaming, bronvakcode, afgeleide kenmerken en lokale koppeling; bij bevestiging vult import ontbrekende kenmerken aan en bewaart de volledige bronnaam. Bij een andere reeds opgeslagen bronvakcode wordt de metadata niet overschreven. Ook eindimport vult metadata in voor oudere concepten die stap 2 al voorbij zijn. Alleen herkenbare muzikale naamstructuren leiden tot stijl/instrument; onbekende waarden blijven leeg. De bronvelden zijn alleen-lezen in vakkenbeheer; categorie, stijl en instrument kunnen lokaal worden aangepast, gezocht en gefilterd. Geen automatische backfill van eerder definitief geïmporteerde data bij migratie; herimport vult aan. School- en platformbeheer gebruiken dezelfde weergave en rechten. Tests Dko3SubjectImportWizardTest en EducationCatalogTest.

### Raadpleegbaar leerlingdossier

Klikbare leerlingnaam in beide beheeromgevingen opent een apart alleen-lezen dossier (students.show), met schooljaarselectie, persoonsgegevens, domeinen/trajecten, vakinschrijvingen, actuele leskoppelingen, bevestigde KCJ-groepen en DKO3-rooster per unieke bronles; handmatige groepsroosters zonder bronles apart. Bewerkroute blijft bestaan. Zelfde autorisatie als schoolbrede leerlingenlijst (students.view én students.manage of platformadmin met expliciete school), schoolscoping op leerling, schooljaar en query's. Groepslinks alleen bij passende groepsbeheerrechten. Historische vakinschrijvingen zichtbaar, rooster/groepskoppelingen uitsluitend actief; gewone leerkrachten behouden Mijn onderwijs. Geen migratie. Tests Dko3StudentAdministrationTest en Dko3SubjectImportWizardTest.

### Lesgegevensreset en groepsgerichte herstelcontrole

Onder DKO3-lessenimport kan een bevoegd beheerder per schooljaar een preview van verwijderbare lesgegevens bekijken. Vereist expliciete RESET-bevestiging, gecontroleerde back-up door beheerder, planhash en schoollock. Alleen vakinschrijvingen, vaktoewijzingen, lesgroepen/leden, DKO3-bronlessen/koppelingen worden verwijderd; open concepten geannuleerd. Geen persoons- of vakstamgegevens, trajecten, domeininschrijvingen of leerdoelen verwijderd. Blokkering bij bestaande delegatiehistoriek, onverwachte relaties of toekomstige evaluatiemodule. Onder Gegevenscontrole > KCJ zonder passende lesgroep is een herstelwizard per bronles en vak met veilige additieve acties; geen bronles of conflicten blijven ter manuele controle. Herkenning van co-teaching bij expliciet gelijk eenduidig weekrooster, leerling/vak/leerjaar/vestiging/lokaal en verschillende docenten in import en gegevenscontrole; structurele gezamenlijke groepen en automatische bevoegdheden zijn nog niet geïmplementeerd, bestaande tijdelijke co-teaching blijft afzonderlijk. Tests LessonGroupManagementTest.

De expliciete reset omvat ook de aan de te verwijderen vaktoewijzingen gebonden technische toewijzingshistoriek (student_subject_assignment_events); aantallen worden in de preview vermeld. Algemene auditlog blijft behouden. Externe verwijzingen naar deze historiek blokkeren de reset.

### Structurele DKO3-co-teaching

Bij verschillende bronles-ID’s met verschillende docenten en identieke volledige leerling/leerjaarsets voor hetzelfde KCJ-vak, vestiging, lokaal en ondubbelzinnig wekelijks lesmoment ontstaat één gezamenlijke groep. De primaire bron-ID blijft op lesson_groups, extra bron-ID’s in lesson_group_source_aliases. Alle vaktoewijzingen blijven afzonderlijk; groepsaantallen tellen unieke leerlingen. Secundaire groepsinzage berust uitsluitend op passende actieve eigen assignment + bronkoppeling, niet op lesmoment alleen. Tijdelijke delegaties blijven afzonderlijk. Afwijkende of reeds afzonderlijk bestaande groepen blijven ter controle. Herstelwizard gebruikt dezelfde clustering; reset omvat de nieuwe aliaslinks. Leerlingrooster toont gelijktijdige bronlessen met identieke vak/leerjaarset samen, inclusief beide docenten. Eén bron-ID met tegenstrijdige primaire leerkrachtgegevens blijft een importconflict; complexe/niet-wekelijkse of deels overeenkomende groepen worden niet automatisch samengevoegd.

Regressietests controleren gezamenlijke groepsimport en herimport, secundaire leerkrachtinzage, verlies van toegang bij gewijzigd bronrooster, leerlingrooster, unieke leerlingaantallen, herstel en reset van bronaliases.

### Navigatie en leerlingdossier

Lesgroepen staat vóór Vaktoewijzingen in beide beheeromgevingen. Grijze Evaluaties-placeholder verwijderd uit schoolbeheer en Mijn onderwijs; toekomstige evaluatiemodule krijgt een afzonderlijke menusectie. Leerlingnamen bij vaktoewijzingen, gegevenscontrole, groepsdetail en herstelwizard linken naar raadpleegbaar leerlingdossier met schooljaar en schoolcontext waar toegestaan. Expliciete bewerk- en controleacties blijven afzonderlijk. Geen extra dossierrechten voor gewone leerkrachten.

### Evaluatiemenu, personeel en importhistoriek

Beide beheeromgevingen tonen de aparte secties EVALUATIES (uitsluitend inactieve roadmap-items) en PERSONEEL (Personeelsleden, Lesopdrachten). Mijn onderwijs toont enkel passende toekomstige evaluatie-items op basis van de bestaande rechten, zonder nieuwe routes of bevoegdheden. DKO3-lessenimport startpagina toont gepagineerde schoolgebonden afgeronde, geannuleerde en verlopen importregistraties met datum, uitvoerder, status en beschikbare aantallen uit auditlog. Geen payloads geladen; bestaande eigen hervatbare concepten blijven afzonderlijk. Geen migratie. Tests Dko3SubjectImportWizardTest.

De navigatie is verder gegroepeerd: LEERLINGEN (Leerlingen, Lesgroepen, Vaktoewijzingen, Gegevenscontrole, Leerling-vakken importeren), PERSONEEL (Personeelsleden, Lesopdrachten, Vervangingen & co-teaching) in Schoolbeheer en Platformbeheer. Bestaande rechten en routes ongewijzigd.

### Compacte navigatie en uitgebreid dashboard

Gedeelde Blade-component nav-section met native details/summary (naamgroep voor accordeon, actieve routes server-side open; geen JS of opslag). Behoud bestaande links/rechten; dashboard direct bereikbaar. Tablet en mobiel tonen categorielabels. Schooldashboard toont DKO3-bronlessen, dekking van ingevulde lesmomenten per toewijzing, ontbrekende bronkoppelingen, gezamenlijke bronlesgroepen, laatste import en weekdagverdeling; complexe momenten apart. Platformdashboard toont deze kerncijfers per actieve academie uit het bestaande overzicht (maximaal acht), schooljaar expliciet. Persoonlijk dashboard toont alleen eigen bronlessen. Geen migratie. Tests LessonGroupManagementTest.

Menuverfijning: normale schrijfwijze, gedeelde eenvoudige SVG-lijniconen voor hoofdcategorieën, compactere uitlijning en geen overbodige Algemeen-kop. Accordeon en rechten blijven ongewijzigd. Regressietest van open-attribuut controleert semantisch op de HTML-tag in plaats van exacte spaties.

Bij Lesopdrachten tonen de vaklabels ICJ/KCJ per vak. De gedeelde DKO3-roostertabel (personeelsdetail en Mijn onderwijs) toont Individueel (ICJ) en/of Klassikaal (KCJ), afgeleid uit de actieve vaktoewijzingen; gemengde bronlessen behouden beide types. Geen rechtenwijziging of migratie.

### Leerling toevoegen vanuit lesgroep en persoonlijk leerlingdossier

Beide beheerdersomgevingen: huidig groepsrooster afzonderlijk van zoekscherm voor actieve leerlingen van dezelfde school. Selecteer een passende toewijzing of bevestig aanmaak met leerjaar via SubjectAssignmentManager (actief schooljaar vereist). Expliciete verplaatsing sluit vorige passende groepslidmaatschappen af; bronroosters blijven ongewijzigd. Schoollock, planhash, audit, geen automatische secundaire co-teachingtoewijzing. Leerkrachten kunnen voor eigen actief gekoppelde leerlingen het volledige onderwijsdossier per bevoegd schooljaar raadplegen via Mijn onderwijs, ook in read-only preview. Geen bewerkknop of toegang tot andere leerlingen/evaluaties.

Leerling toevoegen gebeurt via een uitklapbaar paneel boven de groepsleden in hetzelfde groepsdetail, met zoek- en selectieparameters op de show-route. Oude toevoeg-URL verwijst door naar het paneel. Na bevestiging wordt de actuele groepssamenstelling opnieuw geladen; bestaande validatie, schoolscoping, audit en rechten blijven ongewijzigd.

### DKO3-personeel: schooladres en identiteit

KA-VR (schoolcode KA-VR) gebruikt altijd ka-vr.be als voorkeursdomein; andere academies kunnen bij upload een domein opgeven. Alle account-, transactionele en marketing-e-mailkolommen worden bekeken, zonder marketingtoestemming af te leiden. Bij ontbrekend schooladres of onduidelijke selectie expliciete keuze en bevestiging; gegenereerd adres is slechts voorstel. Schoolgebonden dko3_staff_number (nullable tekst, uniek per school) wordt meegenomen; bestaande account-ID en leskoppelingen blijven behouden bij bevestigde correctie. Identiteitsconflicten en globale adreswijzigingen van multischool-/platformaccounts blokkeren. Reset van e-mailverificatie en oude reset-/remembertokens bij correctie; geen mails. Preview versleuteld, actor-/sessiegebonden en herberekend onder schoollock. Geen privé-adressen, rijksregisternummers, bankgegevens of andere bronadressen permanent opgeslagen.

Personeelsarchivering: Verwijderen per academie in Schoolbeheer en Platformbeheer, met bevestiging en audit. Herstel behoudt het account en bestaande koppelingen; volgende DKO3-import kan teruggekeerde medewerker reactiveren. Bestaande dko3_hidden_at bewaakt toegang; staff_manually_archived_at onderscheidt manueel vertrek. Standaard huidige schoollijst sluit archief uit; inactief/alle statussen toont historiek. Geen globale verwijdering. Nieuwste exportheader account e-mail wordt ook herkend.

Volledige DKO3-personeelssync: uitstroom geldt voor teacher, administration, coordinator, director en elke eerder DKO3-beheerde koppeling, ongeacht huidige rol. Platformadmins en handmatig toegevoegde niet-personeelsaccounts (zoals jury/viewer/school_admin) beschermd. Preview bevat volledige lijst naam, e-mail, rol; commit archiveert exact de opnieuw gevalideerde preview-ID's. Globaal personeelsbeheer toont standaard geen accounts met uitsluitend gearchiveerde schoolkoppelingen, behoudt losse accounts en platformadmins. Inactief/alle statussen toont historiek.

Platformdashboard: accounttegel telt unieke actieve globale accounts met minstens één actieve, niet-gearchiveerde schoolkoppeling in een actieve academie óf platformbeheerrechten (ook vóór wachtwoordinstelling). Totaal geregistreerde accounts blijft afzonderlijk; link naar filter access=active gebruikt dezelfde User-scope. Schooldashboard telt al correct. Inactieve academie toont geen actieve schooltoegang in platformtabel. Tests Dko3TeacherImportTest.

### Leerplankaders en rapportzinnen

Nieuwe bibliotheek naast bestaande losse learning_goals: curriculum_versions per school/domein/kader/versie, curriculum_tracks per graad en eigen trajectnaam (CM/VM niet verwarren met muziekstijl), curriculum_objectives genummerd per traject, curriculum_sentences genummerd per competentie/traject, many-to-many pivot. Plak eerst genummerde officiële doelen en daarna rapportzinnen met verwijzingen aan het einde; server valideert alle koppelingen atomair, upsert alleen in concept. Publicatie blokkeert onvolledige koppelingen en afwijkende optionele verwachte doelnummerreeks; na publicatie onveranderlijk. Expliciete vaste versie per schooljaar/domein. Bestaande learning_goals blijven intact. Nieuwe bibliotheek nog niet gekoppeld aan evaluaties, leerlingtrajectselectie of gegevenscontrole; toekomstige evaluaties moeten versie/traject en individuele voortgang voor aangeboden/bereikte doelen afzonderlijk bewaren. Geen vooraf ingevulde GO!-teksten; beheerder plakt zelf. Regressietest LearningGoalsAdministrationTest.

Leerdoeleninterface: één bestaande pagina voor kerncompetenties, domein, graad, traject en gekoppelde evaluatiezinnen. Eerste gezamenlijke plakactie maakt automatisch een conceptversie en traject, atomair met de doelen en verwijzingen. Bestaande losse doelen behouden in uitklapbaar blok. Versie/publicatie optioneel in een uitklapbaar blok; oude GET-route verwijst naar de doelenpagina. Geen aparte leerplankaderpagina. Doelnummers zijn aanklikbaar en markeren het bijbehorende officiële doel.

Oude losse leerdoelen wissen: expliciete bevestiging, schoolinstellingenbeheer of platformbeheer met gekozen academie, snapshot-hash en schoollock. Verwijdert alleen learning_goals van de geselecteerde school (ook inactieve), behoudt kerncompetenties en curriculum-tabellen. Blokkeert bij toekomstige evaluatietabellen of FK naar learning_goals. Geen automatische productie-reset.

Menu: in Platformbeheer en Schoolbeheer heet de evaluatiesectie Leerlingvolgsysteem, met Overzicht, Evaluaties, Leerdoelopvolging, Evaluatierapporten en DKO3-export (voorlopig placeholders met bestaande rechten). Instellingen bevat Evaluatieperiodes en de bestaande actieve Kerncompetenties en leerdoelen. De laatste is verhuisd uit Onderwijsaanbod, zonder routewijziging. ICJ/KCJ worden later tabbladen binnen Evaluaties. In Mijn onderwijs geen beheerlink en geen nieuwe bevoegdheden.
