# AGENTS.md - Artelynx evaluatieplatform

**Bijgewerkt: 24 november 2026 (leerlingenbeheer).** Deze instructies zijn leidend voor Codex/AI-ontwikkelwerk in `peterhons-blip/kavr-evaluaties`. Lees ook `PROJECT_CONTEXT.md` en `docs/GEBRUIKERS_EN_RECHTEN.md`. De laatstgenoemde documentatie kan oudere featurebranch-commando's bevatten: **werk vanuit de actuele `main`**.

## Product, stack en bestaande code

- Publieke productnaam: **Artelynx**; slogan *Elk talent in ontwikkeling.* Niet teruggaan naar EvolvIT of de interne repositorynaam als UI-merk.
- Laravel 13, PHP **minimaal 8.4.1**, MySQL/MariaDB, Blade, CSS en JavaScript. Windows/XAMPP lokaal en Windows-server live.
- Geen onnodige extra dependencies of Node-build introduceren. Gebruik bestaande componenten/lay-outs en de Artelynx-huisstijl.
- Favicon: `public/favicon.ico`; logo doorgaans `public/images/artelynx-logo.webp`.
- Eén globaal account per persoon in `users`; meerdere scholen via `school_user`. Schoolrollen in `school_roles`; individuele uitzonderingen in `school_user_permissions`.
- Bestaande modules: platform-/schoolbeheer, accounts, DKO3-**personeels**import, rechtenmatrix, individueel rechtenbeheer, profiel/wachtwoord, e-mailinstellingen/-log, audit en **leerlingenadministratie met veilige DKO3-leerlingenimport**.
- Leerlingendossiers en import zijn beschikbaar; **vakken, lesgroepen, inschrijvingen, leerdoelen, ICJ/KCJ en PDF** zijn nog niet gerealiseerd. De DKO3-leerlingenexport bevat alleen stamnummer en namen.

## Autorisatie is verplicht bij elke wijziging

1. Gebruik `App\Support\SchoolAccess::allows($user, $school, $permission)` voor schoolgebonden functierechten; de rechtenlijst staat in `App\Support\SchoolRoleCatalog`.
2. Vereis: actief globaal account, actieve school, actieve **en niet via DKO3 verborgen** `school_user`-koppeling, juiste schoolrol, dan individuele uitzondering (`allow`/`deny`) bovenop het rolrecht. `inherit` betekent: geen override opgeslagen.
3. Gebruik voor het schooldashboard de bestaande `active.school`-middleware en de huidige actieve school uit de sessie; verifieer expliciet de school van elk via URL/modelbinding opgevraagd object.
4. Platformroutes zitten achter `auth` + `platform.admin`; `is_platform_admin` geeft geen automatisch leesrecht op vertrouwelijke school-/leerlingevaluaties.
5. `users.view`, `users.manage`, `roles.manage` zijn actief gebruikt. Rechten voor leerlingen, groepen, leerdoelen, evaluaties en rapporten zijn voorlopig deels vooruitgeplande **codes**, geen voldoende bescherming zonder concrete school- en objecttoewijzing.
6. Voor nieuwe evaluatieroutes is een rolrecht **niet genoeg**: controleer ook de specifieke lesgroep/leerling, docent-/jurytoewijzing, school en eventuele expliciete directiebevoegdheid.
7. Controleer bevoegdheid bij GET én bij POST/PUT/PATCH/DELETE. UI-elementen verbergen is geen toegangscontrole.
8. Vermijd cross-school lekken bij zoeken, exporteren, downloaden, achtergrondtaken en directe `/{id}`-routes.

## Bekende bevinding uit veiligheidsreview 24 november 2026

`SchoolAccess` weigerde verborgen DKO3-schoolkoppelingen al, maar `SchoolSelectionController` en `EnsureActiveSchool` controleerden `dko3_hidden_at` niet. Op `main` zijn beide schoolselectieroutes en de dashboardmiddleware aangescherpt met `wherePivotNull('dko3_hidden_at')`. Er staan twee nieuwe regressietests in `tests/Feature/PermissionsAndProfileTest.php`.

**Deze review was statische code-inspectie, geen volledige beveiligingsaudit.** Draai de tests en controleer CI voordat je een vrijgave als geverifieerd bestempelt. Voeg bij nieuwe objecttypen altijd cross-school en objecttoewijzingstests toe.

## Database- en privacyregels

- Gebruik uitsluitend nieuwe Laravel-migraties voor schemawijzigingen; wijzig geen reeds uitgevoerde migraties. Gebruik foreign keys, indexen en timestamps.
- Nooit `migrate:fresh` of `migrate:reset` tegen een bestaande dataomgeving zonder expliciete toestemming.
- Bewaar geheimen uitsluitend in veilige configuratie; commit geen `.env`, sleutels, tokens, wachtwoorden, resetlinks, leerlinggegevens of databaseexports.
- Auditeer gevoelige beheerhandelingen via bestaande `AccessAudit`; geen vertrouwelijke inhoud in auditvelden.
- E-maillog registreert nieuw verzonden mails met (beperkt) onderwerp, zonder links/mailinhoud. Onderwerpen kunnen persoonsgegevens bevatten; stel geen leerlinginformatie voor in onderwerpregels.
- Verwijder nooit stilzwijgend gebruikers, schoolkoppelingen of historische evaluaties.
- Scheid schooljaar- en periodegegevens en bewaak historische snapshots van leerdoelen/evaluatiecriteria.

## Ontwikkelprocedure voor Codex

1. Lees de drie projectdocumenten en controleer de huidige Git-branch/status.
2. Lees eerst de betrokken routes, middleware, controllers, modellen, migraties, views en tests. Ga niet uit van oude planbestanden.
3. Formuleer kort het doel en de impact; maak kleine, gerichte wijzigingen en behoud bestaande werking.
4. Voeg tests toe voor toegestaan/geweigerd, actieve/inactieve/verborgen schoolkoppelingen, school A versus B, en URL-objecten van andere scholen.
5. Controleer met PHP 8.4.1+: `composer install`, `php artisan optimize:clear`, `php artisan test`. Waar nodig `php artisan view:cache` en `php artisan route:list`.
6. De workflow `.github/workflows/artelynx-tests.yml` wordt getriggerd op push naar `main` en PR's. Een commit is **geen** bewijs van een geslaagde workflow.
7. Rapporteer welke bestanden gewijzigd zijn, welke tests daadwerkelijk liepen, wat niet getest kon worden, en welke handmatige stappen nodig zijn.
8. Bij expliciete instructie mag naar `main` worden geschreven; anders geen onverwachte pushes of productie-uitrol. De gebruiker voert live `git pull` zelf uit.
9. Na wezenlijke architectuurwijzigingen deze documenten bijwerken, zodat oude 'nog te bouwen'-teksten niet opnieuw als werkelijkheid worden gelezen.

## Huidige functionele planning (geen opdracht om nu uit te voeren)

Onderwijsstructuur (vakken/graden/leerlingen/lesgroepen/inschrijvingen), DKO3-leerlingimport, competentiebibliotheek, ICJ/KCJ-evaluaties, PDF-rapporten en DKO3-export. Bepaal beoordelingsschalen en technische exportvereisten pas met bevestigde input. Behoud de verplichte multischoolisolatie.

## Lokale en live werkomgeving

- Lokaal doorgaans `C:\xampp\htdocs\kavr-evaluaties`, `http://localhost:8001`, DB `kavr_evaluaties_dev`.
- PHP op PATH kan nog `C:\xampp\php\php.exe` (8.2) zijn; kies expliciet PHP 8.4+ voordat Composer of Artisan draait.
- Broncode via GitHub `main`, databanken en `.env` zijn omgevingsspecifiek.
- Geen productietests die bestaande databankrecords verwijderen of wijzigen.

## DKO3-leerlingenmodule (toegevoegd november 2026)

- `students`: uniek `(school_id, dko3_stamnummer)`, stamnummer altijd als tekst bewaren. Eenzelfde persoon kan in een andere academie een ander stamnummer hebben; nooit op naam samenvoegen.
- Schoolroutes `/school/leerlingen` vereisen `active.school` én server-side `students.view` of `students.manage`. Wijzigen en importeren uitsluitend `students.manage`. Platformroutes `/platform/leerlingen` zitten achter `platform.admin`.
- `App\Support\Dko3StudentSpreadsheet` leest `stamnummer`, `naam`, `voornaam` uit XLSX/CSV. Fouten/dubbels stoppen de volledige import; preview en bevestiging zijn verplicht.
- Preview-token is aan de sessie, uploader en school gekoppeld en verloopt na een uur. Geen ruwe export of leerlinggegevens committen naar GitHub of loggen in audits.
- Import voegt toe/bijwerkt namen en verwijdert/deactiveert nooit afwezige leerlingen. Manuele inactieve status blijft behouden.
- Regressietests: `tests/Feature/Dko3StudentAdministrationTest.php` en `tests/Feature/StudentModelTest.php`. Nieuwe koppelingen met vakken en lessen mogen geen naammatching zonder ambiguïteitscontrole uitvoeren.

## Schoolomgeving versus Platformbeheer

- Bouw dagelijkse schoolfunctionaliteit primair in de **actieve schoolomgeving**. Platformbeheer behoudt globale scholenconfiguratie en ondersteuning; maak geen gewone docentworkflow uitsluitend onder `/platform`.
- Beperk alle `/school/*`-routes met `auth`, `active.school`, `SchoolAccess::allows()` én een school_id-controle op elk benaderd model. Schoolgebonden gebruikers, vestigingen, leerlingen en instellingen zijn nooit globaal te doorzoeken.
- Schoolbeheerfuncties: personeelsleden `users.view/manage`, schoolrollen `roles.manage`, leerlingen `students.view/manage`, vestigingen en schoolinstellingen `school.settings`. De directie krijgt alleen mogelijkheden uit haar rolmatrix.
- De eigen schoolinstellingen mogen nooit SMTP, globale platformconfiguratie, andere scholen of accountrechten van een andere school wijzigen.
- Bekijk bij dashboardproblemen de query's in `School\\DashboardController`; zowel dashboardtests als toegangscontrole draaien na elke wijziging.

## Gedeelde schoolinterface en loginregistratie

- Gebruik voor elke operationele schoolpagina `@extends('layouts.school')` met `@section('content')`; vermijd eigen <html>/<body>/sidebar of oude `layouts.school-students` zodat het menu en schoollogo niet verdwijnen.
- `school` en `school.settings.logo_path` moeten altijd uitsluitend de actieve geautoriseerde school vertegenwoordigen. Wijzig geen globale platformrechten wanneer je een schoolspecifiek scherm maakt.
- Platformloginlog: `LoginAudit::record()` schrijft login_success, login_failed (alleen gemaskeerde e-mailhint), logout, school_selected naar `login_events`; nooit wachtwoord, token, ruwe mislukte login-e-mail of sessie-ID bewaren. Toegang uitsluitend via `platform.admin`.
- Nieuwe migratie vanaf 24 nov 2026: `create_login_events_table`; tests: `tests/Feature/LoginAuditTest.php` en bestaande schooldashboard- en schoolrechten-tests. Bij uitrol altijd eerst migreren en testen.

## Schoolgebonden beheerpagina's

- Maak schoolbeheer ongeveer even rijk en consistent als Platformbeheer, maar voer elke query en mutatie uit binnen de actieve school. Vermijd hergebruik van platformcontrollers zonder expliciete `SchoolAccess` en tenant-scope.
- Schoolpersoneel: zoeken, status en rol filteren; schoolrol en schoolspecifieke actieve koppeling wijzigen zonder globale accountstatus te veranderen. `dko3_hidden_at` blijft uitgesloten.
- Schoolrollen: schoolgebonden matrix via `SchoolRoleCatalog::CATEGORIES`, edits uitsluitend van rollen met dezelfde `school_id`.
- Schoolinstellingen: upload logo naar `school-logos/{school_id}` via public disk, behoud fallback, verwijder oud logo enkel na geldige opslag en met eigen school-prefix; nieuwe foto zichtbaar in schoolselectie, schoolsidebar en bovenbalk.
- Maak schoolinstellingen nooit platformbreed. Houd tests in `SchoolScopedManagementTest.php` groen; gebruik de bestaande schoollayout met bovenaan schoollogo.

## Schoolpersoneel: wachtwoordinstellingen

- Behoud afzonderlijke tabelkolommen voor schoolrol, pivot-schoolstatus, globale accountstatus, wachtwoordstatus. Verwar globale status nooit met een schoolspecifieke status.
- `must_change_password=true` => `Nog in te stellen`; anders `password_set_at` gevuld => `Ingesteld`; anders `Onbekend`. Interpreteer `Onbekend` niet automatisch als nooit aangemeld.
- Wachtwoord instel-/resetlinks worden alleen als beveiligde mail aan de gekoppelde gebruiker verzonden via Laravel Password broker; toon of log nooit raw token/URL. Controleer actieve school, schoollidmaatschap, gebruikerstatus en `users.manage`. POST met CSRF en throttle; registreer verzending in de schoolaudit.
- Test school-isolatie en wachtwoordstatus vanuit `SchoolScopedManagementTest.php`.

## Beheer schoolpersoneel: afzonderlijk bewerkscherm

- Schoolbeheerders kunnen voor een medewerker van hun school naam, e-mail, telefoon en hun eigen schoolrol/status bewerken via `school.members.edit` en `school.members.details.update`.
- Naam, e-mail en telefoon zijn globale accountvelden; bij personeel met meerdere scholen vereist wijzigen bevestiging zodat de beheerder de impact op andere schoolomgevingen begrijpt. Wijzig andere schoollidmaatschappen niet.
- Accounts met `is_platform_admin` zijn in de eigen schoolinterface niet wijzigbaar qua profielvelden: laat hiervoor Platformbeheer gebruiken. Wachtwoorden alleen via gethrottlede mailreset.
- De personeelspagina toont geen drie statistiektegels meer. Houd de kolomindeling en uitgebreide filters behouden.

## Onderwijsaanbod (25 november 2026)

- Vanaf 25-11-2026 bestaan `education_domains`, `education_subjects`, `student_school_years`, `student_subject_enrollments` via nieuwe migratie. Domeinen en vakken schoolgebonden; wijzig een domein/vak van een andere school nooit via ID. Routes en views voor platform én actieve school: `education.index`, `education.domains.store/update`, `education.subjects.store/update`.
- `students.is_active` betekent dossierstatus, niet ingeschreven of inloggerechtigd. Leerlingen hebben geen eigen gebruikersaccount. Inschrijvingen zijn jaarspecifiek via `student_school_years`; vaktoewijzingen via `student_subject_enrollments`. Ook bij opnieuw importeren oude jaren en handmatig afgesloten jaarinschrijvingen behouden.
- Jaar uit leerlingidentiteitsimport opslaan via schooljaarselectie; CSV/XLSX van domeinen/opleidingen en vakken per leerling eerst inspecteren voordat parser/mapping wordt gebouwd. Geen automatische verdwijning/deactivering omdat een rij niet in een deelbestand zit. Gebruik stamnummer, niet ambiguïteitsgevoelige naam.
- Nieuwe school-/platformbeheerpagina's hebben dezelfde UI; alle queries en mutaties schoolscopen. Test migraties, catalogusautorisatie en jaarlijkse import met `EducationCatalogTest` en `Dko3StudentAdministrationTest`.

## KA-VR-PDF als referentie voor later

De gebruiker leverde `KAVR  structuur 3 domeinen.pdf` aan (15 pagina's, aanbod 2021-2022). De volledige domein-, graad-, optie- en vakbeschrijving staat in `PROJECT_CONTEXT.md` onder 'Officiële onderwijsstructuur KA-VR'. **Verplicht meenemen** vóór bouw van lesgroepen, studieprogramma, ICJ/KCJ, DKO3-vakimport of evaluaties.

Expliciete KA-VR-afspraak: **Instrument = ICJ; alle andere vakken = KCJ**. Nieuwe catalogusvelden `education_subjects.evaluation_type` default `kcj`, classifier `App\\Support\\DkoEvaluationType`. Verifieer bestaande Instrument-records na migratie en map niet blind op naam bij import. Deze historische 2021-2022-brochure dient als inhoudelijke referentie en mag niet automatisch het actuele 2026-2027-aanbod overschrijven. Onderwijsaanbod moet graden, leerjaren, opties, studierichtingen, jongeren/volwassenen, specialisatie en kortlopende trajecten kunnen modelleren.

Bij academiekeuzelijsten in Platformbeheer: actief bovenaan, inactief onderaan met expliciet '(inactief)'.

## Lesvestigingen uit DKO3

De leerlingen- en domeininschrijvingsbestanden bevatten geen lesvestigingen; alleen `werklijst_allevakken` heeft de kolom `vestigingsplaats` (8 waarden). Koppel per leerlingvakinschrijving via `student_subject_assignments.school_location_id`, niet op de leerling zelf. Matching in DKO3-vakkenimport exact en schoolgebonden; niet automatisch ontbrekende fysieke locaties creëren. Leerlingenoverzicht in Schoolbeheer/Platformbeheer toont en filtert per schooljaar de lesvestigingen. Zie `PROJECT_CONTEXT.md` voor exacte bronwaarden.

## Beheer en DKO3-vervolgstap november 2026

Lees PROJECT_CONTEXT.md > 'ToDo schoolstructuur en beheer'. Gebruik nieuwe gedeelde onderwijsstructuurweergave en `education_domain_grades` voor graden, niet het oude handmatige vaste-leerjaar-denken. Kijk altijd de school- én platformroutes na en test tenant scoping. Schoolpersoneel-bulk verandert alleen school_user; nooit globaal users.is_active. DKO3-domainsimport mag ontbrekende leerlingen uit stamnummer + voornaam + achternaam aanmaken met preview, maar niet op basis van naam alleen koppelen. Specialisatie en graad 4 kunnen parallel bestaan: leerlingprogramma-inschrijvingen en evaluatietoewijzing volgen nog.

## Parallelle 4e graad en specialisatie (30 nov 2026)

Zie PROJECT_CONTEXT.md > 'Aanvulling eind november 2026'. `student_program_enrollments` laat verschillende opleidingsleerjaren in één schooljaar toe, ook 4.1 + S.1. De leerling-bewerkpagina voor school/platform biedt de manuele koppeling. Import leidt trajecten NIET af uit domeinexport. De latere ICJ/KCJ-entiteiten moeten altijd trajectgebonden zijn, want een leerling kan hetzelfde instrumentvak binnen 4e graad en specialisatie volgen. Behoud tenant checks en tests.

## Student bulk and DKO curriculum rules (Nov 30, 2026)

See PROJECT_CONTEXT.md > 'Leerlingbulkbeheer en DKO-structuur'. Students are soft-deleted only; do not cascade/delete enrollment history. School and platform bulk routes validate IDs and school_id. Restore removed pupils before DKO3 imports. Keep education grade lengths configurable; Flemish DKO duration sometimes depends on specific studierichting, and specialization/short curricula are outside standard four grades. Tests must run locally after pull.

## Gelijke functionaliteit in school- en platformbeheer (december 2026)

Wanneer een beheerfunctie op zowel een schoolgebonden pagina als in Platformbeheer bestaat (zoals Personeelsleden, Leerlingen, domeinen/vakken), voer UX- en functionele verbeteringen **steeds op beide plaatsen** door. Controleer expliciet beide controllers, views, routes, filters, tabelsortering, AJAX/paginering, schoolscoping en regressietests. Geef aan wanneer een pagina bewust afwijkende rechten of een andere scope heeft. Personeelsleden: schoolpagina `resources/views/school/members/index.blade.php`, platformpagina `resources/views/platform/users/index.blade.php` inclusief `partials/results.blade.php`.

## Competenties en leerdoelen (1 december 2026)

De beheerbibliotheek bestaat in beide omgevingen (platform/school): `LearningGoalController`, modellen `CoreCompetency`/`LearningGoal`, migratie `2026_12_01_130000_create_competencies_and_learning_goals.php`, routes `education.goals*`/`education.competencies.*`. De zes algemene kerncompetenties worden automatisch aangemaakt bij bestaande én nieuwe scholen; doelen uit ICJ/KCJ zijn **niet overal gelijk**. Leerdoelen zijn schoolgebonden met optionele domein-/graad-/vak-/ICJ-KCJ-toepassing (null betekent algemeen). De CSV-import is idempotent voor dezelfde tekst/scope, controleert het hele bestand vóór insert en voorkomt cross-school wijziging. Bij toekomstige evaluaties geselecteerde doeltekst snapshotten, niet bestaande rapporten wijzigen na een beheerwijziging. Zie PROJECT_CONTEXT.md voor de bronanalyse en tests. Houd school- en platformweergave functioneel identiek.

## DKO3-vakkenwizard (3 december 2026)

Zie PROJECT_CONTEXT.md > DKO3-vakkenwizard. Gebruik de gedeelde wizard in beide beheeromgevingen. Nieuwe stamgegevens per bevestigde stap; leerlingtoewijzingen uitsluitend in de eindtransactie. Concepten versleuteld en gebonden aan school/eigenaar, revisiecontrole, school- en objectscoping. Geen persoonsaliases tussen imports zonder stabiele ID, geen afgeleide studierichting zonder bevestiging of unieke passende vakaanbieding. Behoud parallelle graden en alle historische toewijzingen; vóór evaluatierechten gewijzigde leerkrachttoewijzingen verzoenen. Geen leerlingdata in Git. Tests: Dko3SubjectImportWizardTest.

## Vaktoewijzingen beheren (4 december 2026)

Zie PROJECT_CONTEXT.md > Beheer vaktoewijzingen. Bewaar oude assignment-tuples via ended_at en append-only events; nooit hard deleten of stilzwijgend herstellen via import. Nieuwe DKO3-combinaties bij manueel beheerde leerlingen alleen na extra bevestiging. Schoolbreed beheer vereist students.manage én groups.manage of school.settings. Latere docent- en evaluatietoegang moet ended_at IS NULL expliciet controleren. Test de lifecycle en tenantisolatie met SubjectAssignmentOverviewTest.

## Lesgroepen (4 december 2026)

Zie PROJECT_CONTEXT.md > Lesgroepen / klassikale groepen. KCJ-groepen zijn expliciete, schooljaar- en schoolgebonden entiteiten met lidmaatschap via assignment-ID. Nooit automatisch aanmaken uit DKO3-combinaties; beheerder bevestigt echte leden. Respecteer actieve status van groep, lidmaatschap en alle gekoppelde dossiers. Bij beëindiging assignment ook actief groepslidmaatschap beëindigen; geen automatische verplaatsing. Alleen beheerders hebben schoolbrede toegang; eigen groepen voor docenten volgen afzonderlijk. Tests LessonGroupManagementTest.

## Mijn onderwijs en preview (4 december 2026)

Zie PROJECT_CONTEXT.md > Mijn onderwijs en veilige leerkrachtpreview. `students.view` en `groups.view` respecteren individuele uitzonderingen en geven in de persoonlijke omgeving uitsluitend eigen actieve toewijzingen/groepen. Schoolbrede leerlingenlijst vereist ook students.manage. Gebruik TeachingAssignments en TeachingAccess, nooit role-string alleen als objectautorisatie. De preview is een apart geautoriseerd, geaudit alleen-lezen scherm met dezelfde persoonlijke weergave; nooit auth()->login() als andere gebruiker of sessie/rollen overnemen. Uitbreiding naar evaluaties vereist expliciete toegangscontrole; geen automatisch vertrouwelijke evaluatie-inzage voor platformadmin. Tests LessonGroupManagementTest.

## Gegevenscontrole (4 december 2026)

Zie PROJECT_CONTEXT.md > Gegevenscontrole. SchoolDataQuality gebruikt de canonieke TeachingAssignments-queries voor actieve koppelingen en passende groepsleden. Geen automatische herstel-, verwijder- of mergeacties. Controle per schooljaar, alleen bevoegd schoolbreed beheer of platformbeheer. Houd waarschuwingen, inconsistenties en informatieve bevindingen apart. Algemene actieve doelen tellen mee voor passende scope; aanwezigheid is geen pedagogische volledigheidscontrole. Parallelle graden niet als duplicaat markeren. Tests LessonGroupManagementTest.

## Vervangingen en co-teaching (4 december 2026)

Zie PROJECT_CONTEXT.md > Vervangingen en co-teaching. Gebruik TeachingDelegations::personalAssignments/personalGroups/personalMemberships voor persoonlijke onderwijsobjecten; altijd actuele bron, passende groepsleden, school, datums, ontvanger en effectieve rechten. Geen oorspronkelijke assignment-duplicaten, geen rolverhoging of kettingdelegatie. Schoollock in transacties bij grant/overlap/intrekken en bronbeëindiging. Gebruik extra bevoegdheid niet als automatisch recht op vertrouwelijke evaluaties; toekomstige evaluaties vereisen eigen autorisatie en expliciete verantwoordelijkheid/indiener. Vervanging behoudt voorlopig oorspronkelijke inzage. Preview blijft read-only. Tests LessonGroupManagementTest.

## Correctie foutieve vakimport (8 december 2026)

Expliciete, bevestigde definitieve verwijdering van een foutieve vakinschrijving is een uitzondering op de gewone lifecycle (afsluiten). Gebruik StudentController::destroySubjectEnrollment met schoollock, tenant-scoping en behoud van overige lesobjecten. Geen automatische deletions bij import. Toekomstige evaluatiegegevens moeten verwijdering blokkeren via expliciete guard en restrictieve FK. DKO3 dubbele namen: uitsluitend unieke actuele lescombinatie binnen hetzelfde schooljaar herkennen, nooit naam-only alias; meerdere identieke regels of kandidaten blijven handmatig. Zie PROJECT_CONTEXT.md.

## DKO3-werklijsten (9 december 2026)

Zie PROJECT_CONTEXT.md > DKO3-werklijsten. Twee exports na personeelsimport; nieuwe leslijst strikt stamnummer + persoon-ID, vakcode + school, bronles-ID + schooljaar. `Dko3LessonSynchronizer` houdt echte bronlessen apart van vakgebonden KCJ-evaluatiegroepen. Bij gemengde vakken bronles niet dupliceren; behoud individuele leerjaarcode. Geen impliciete verplaatsing/verwijdering van eerdere groepsleden of automatische toegang op basis van vrije tekst met leerkrachten/interims. Bewaar origineel lesmoment, projecteer alleen enkelvoudig wekelijks moment. Lesroosters lezen via actieve schoolgebonden en geautoriseerde assignmentquery; toekomstige evaluaties blijven assignmentgebonden. Geen persoonsgegevens in fixtures/Git. Tests Dko3SubjectImportWizardTest.

## Persoonlijk leerlingdossier en groepsadministratie (10 december 2026)

Expliciete nieuwe functionele regel: een leerkracht met students.view en minstens één geldige persoonlijke actieve toewijzing voor een leerling/schooljaar mag alle onderwijsgegevens van die leerling in dat schooljaar lezen, niet schoolbreed zoeken of bewerken. Gebruik TeachingDelegations::personalAssignments en hercontroleer elk gekozen jaar, ook preview. Geen automatische evaluatierechten. Leerling toevoegen vanuit groepsdetail alleen met bestaande groepsbeheerrechten; gebruik SubjectAssignmentManager voor nieuwe toewijzingen, actieve inschrijving, schoollock en expliciete bevestiging bij verplaatsing. Geen bronroosters of secundaire co-teachingrechten impliciet aanpassen.

## DKO3-personeelsidentiteit

KA-VR verplicht schooldomein ka-vr.be; andere scholen optioneel eigen voorkeursdomein. Raadpleeg alle e-mailkolommen, kies bij twijfel expliciet. Bewaar alleen gekozen loginadres en schoolgebonden stamboeknummer (nooit rijksregisternummer), geen privé-adressen/bankgegevens. Gebruik Dko3TeacherIdentityPlan voor preview en commit onder schoollock, behoud account-ID, blokkeer dubbelzinnige identiteit en globale adreswijzigingen bij meerdere scholen/platformadmin. Gegenereerde mailbox nooit als geverifieerd beschouwen.

## Leerplankaders en rapportzinnen

Gebruik curriculum_versions/tracks/objectives/sentences/pivot, schoolgebonden. Doelnummer uniek per traject; rapportzinnummer per competentie/traject. CM/VM is een leerplantraject, niet muziekstijl. Gepubliceerde inhoud en vastgelegde schooljaarkoppelingen nooit overschrijven; nieuwe versie maken. Leerlinggebonden doelopvolging en keuze van traject nog niet geïmplementeerd; toekomstige evaluaties moeten de juiste gepubliceerde versie/traject expliciet vastleggen en afzonderlijk aangeboden/bereikt registreren. Legacy learning_goals intact.

Leerdoelen-UX: één pagina, domein/graad/traject selecteren, officiële doelen en evaluatiezinnen in één formulier per kerncompetentie. Eerste invoer creëert versie/traject in dezelfde transactie. Geen aparte leerplankaderpagina of specifieke toekomstige leerplanleverancier in UI. Versiebeheer blijft optioneel zichtbaar.

Reset oude leerdoelen: uitsluitend expliciete actie resetLegacy, schoolgebonden, bevestiging en snapshot-hash; nooit curriculum-tabellen of competenties verwijderen. Herbeoordelen wanneer evaluatiemodule verschijnt.

Navigatie: Kerncompetenties en leerdoelen onder Leerlingvolgsysteem > Instellingen in beide beheermodi, bestaande routes en leesrechten behouden. Evaluaties/ICJ/KCJ en leerdoelopvolging nog placeholders, geen nieuwe toegang tot leerlinggegevens. Mijn onderwijs toont geen beheerlink.
