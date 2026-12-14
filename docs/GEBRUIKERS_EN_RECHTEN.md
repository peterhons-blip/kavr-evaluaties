# Artelynx – gebruikers- en rechtenbeheer

## Architectuur

- Eén globaal account per persoon in `users` (uniek e-mailadres).
- Eén koppeling per gebruiker en school in `school_user`, met een schoolgebonden rolcode en afzonderlijke actieve status.
- Per school eigen definities in `school_roles`, met een JSON-lijst van toegestane functierechten.
- `SchoolAccess::allows($user, $school, $permission)` controleert steeds accountstatus, schoolstatus, koppelingstatus, rol binnen diezelfde school en de toegewezen toestemming.
- `is_platform_admin` is een afzonderlijk globaal recht. Het verleent niet automatisch inzage in vertrouwelijke evaluaties.

## Standaardrollen

- `school_admin`: schoolbeheer
- `director`: directeur
- `administration`: administratie
- `coordinator`: vakcoördinator
- `teacher`: leerkracht
- `jury`: jurylid
- `viewer`: alleen lezen

Definities en rechten in `app/Support/SchoolRoleCatalog.php`. Rollen kunnen per school apart worden aangepast; er zijn ook maatwerkrollen mogelijk. Toegewezen rolcodes blijven ongewijzigd, omdat `school_user.role` hiernaar verwijst.

## Rechten

`users.view`, `users.manage`, `roles.manage` zijn al gekoppeld aan concrete routes en schermen. De rechten `school.settings`, `students.*`, `groups.*`, `goals.manage`, `evaluations.*` en `reports.*` zijn **vooruitgepland**; zij verlenen nog geen toegang tot niet-bestaande modules.

Wanneer lesgroepen en evaluaties worden gebouwd, MOET naast school_id en het rolrecht ook een lesgroep-/leerlingtoewijzing of expliciete directiebevoegdheid gecontroleerd worden. **Een leerkracht met `evaluations.view` mag niet alle evaluaties van een school zien.**

## Waar beheer je dit?

- Platform → Gebruikers: globaal overzicht, accounts aanmaken/bewerken, schoolrollen, status en instellinks.
- Platform → Scholen → Gebruikers: gebruikers van een specifieke school.
- Platform → Scholen → Rollen & rechten: afzonderlijke rolmatrix voor die school.
- Platform → Beheerhistoriek: wijzigingen aan accounts, koppelingen en rollen.
- Schooldashboard → Gebruikers beheren: gebruikers van eigen school, alleen met `users.view` of `users.manage`.
- Schooldashboard → Rollen & rechten: eigen schoolrollen, alleen met `roles.manage`.

Schoolbeheerders kunnen nieuwe accounts aanmaken, bestaande accounts koppelen en rollen wijzigen zonder toegang tot gebruikers van andere scholen.

## Wachtwoorden en e-mail

Voor een nieuw account kan een beheerder het wachtwoord leeg laten. Artelynx genereert dan een onbekend, willekeurig wachtwoord. Daarna kan een beveiligde instellink via de wachtwoordbroker van Laravel worden verstuurd. Op de loginpagina staat ook een herstelroute.

**Voor lokaal testen:**

```dotenv
MAIL_MAILER=log
```

In deze modus komt de resetlink in `storage/logs/laravel.log` terecht. Deel dit bestand of de link nooit via Git. Stel vóór echt gebruik betrouwbare SMTP-configuratie in, met een bestaand afzenderadres. Zet het account actief om aanmelden mogelijk te maken. Nieuwe accounts die vanuit de schoolomgeving worden gemaakt, worden actief aangemaakt maar hebben totdat de instellink is gebruikt een onbekend wachtwoord.

De applicatie heeft op dit moment nog geen verplichte MFA of geavanceerde uitnodigingsstatus-flow. Die worden vóór echte productie-ingebruikname apart beoordeeld.

## Beveiligingsregels

1. Een gedeactiveerd account kan niet aanmelden en verliest toegang via een bestaande schoolsessie.
2. Een gedeactiveerde school of schoolkoppeling verleent geen toegang.
3. Een schoolbeheerder kan geen gebruikers of rollen van andere scholen wijzigen.
4. Schoolbeheerders krijgen nooit via een schoolrol `is_platform_admin`.
5. Een beheerder kan zijn eigen effectieve beheertoegang niet eenvoudig uitschakelen in de schoolschermen.
6. Toegewezen schoolrollen kunnen niet worden verwijderd, en rolcodes van reeds toegewezen rollen blijven gelijk.
7. Wijzigingen worden geregistreerd in `access_audit_events` zonder wachtwoorden of tokens.
8. Er is bewust geen harde verwijderfunctie voor gebruikers: deactiveren bewaart historische relaties.

## Lokale installatie en controle

Maak eerst een back-up van de ontwikkelingsdatabank.

```powershell
git fetch origin
git switch --track origin/feature/school-users-roles
C:\php84\php.exe artisan migrate
C:\php84\php.exe artisan optimize:clear
C:\php84\php.exe artisan route:list
C:\php84\php.exe artisan test
```

Open `/platform/users`, `/platform/schools/{id}/roles`, en via een schoolomgeving `/school/gebruikers` en `/school/rollen`. Test met twee verschillende scholen en twee niet-beheerders. Laat voorlopig geen echte leerlingenevaluaties toe.

## Acceptatietests

- Maak een gebruiker aan zonder initieel wachtwoord; controleer dat geen wachtwoord wordt weergegeven.
- Geef dezelfde gebruiker verschillende rollen in twee scholen.
- Verwijder een schoollidmaatschap en verifieer dat de andere school werkt.
- Schakel een account uit en verifieer dat een bestaande sessie geen schooldashboard meer kan openen.
- Voeg een maatwerkrol toe in school A en controleer dat deze niet in school B verschijnt.
- Laat een schoolbeheerder een gebruiker in zijn eigen school koppelen, maar niet in school B.
- Verander een rolrecht in school A en verifieer dat de rol in school B niet mee verandert.
- Controleer de beheerhistoriek.
- Test instellinks met `MAIL_MAILER=log` en daarna met echte SMTP vóór productie.

Als de rolaudit onbekende oude rolcodes meldt, pas dan de schoolkoppelingen bewust aan. Met `php artisan artelynx:roles-audit --repair-defaults` kun je ontbrekende standaardrollen aanvullen; deze optie verandert geen bestaande rolrechten of gebruikerskoppelingen.

De testworkflow `.github/workflows/artelynx-tests.yml` voert PHP-syntaxcontrole, Blade-compilatie, routecontrole en Laravel-featuretests uit op pull requests.

## Persoonlijke leerkrachtenomgeving (4 december 2026)

`students.view` geeft een leerkracht inzage in eigen actieve vaktoewijzingen, niet alle leerlingen van de academie. De algemene leerlingenlijst vereist daarnaast `students.manage`; niet-beheerders met persoonlijke toegang worden naar Mijn leerlingen geleid. `groups.view` geeft binnen Mijn onderwijs toegang tot eigen passende actieve KCJ-groepen; leerlingnamen in een groep vereisen tevens `students.view`. TeachingAccess herkent de schoolrol teacher/coordinator of een werkelijke lesopdracht, met actieve account/school/schoolkoppeling en effectieve rechten. Beheerrollen en maatwerkrechten blijven schoolgebonden; een schoolbeheerder/directeur die lesgeeft kan ook eigen onderwijs hebben. De persoonsrol uit DKO3 is niet het enige criterium en bestaande rollen worden bij import behouden.

Personeelsleden > Lesopdracht > Bekijken als leerkracht: schoolbeheerder met users.manage + students.manage + (groups.manage of school.settings), of platformadmin met expliciete schoolcontext. Dit is een alleen-lezen preview van Mijn onderwijs, geen accountovername en geen toegang tot toekomstige vertrouwelijke evaluaties. De gekozen gebruiker moet actief en bevoegd zijn. Elke previewraadpleging is geregistreerd met de echte actor en gekozen persoon. De beheerder blijft aangemeld; geen wijzigingen namens de leerkracht mogelijk via preview. Directe URL-tests en individuele deny-overrides in LessonGroupManagementTest.

## Vervangingen en co-teaching (4 december 2026)

Schoolbeheer: users.manage én students.manage én (groups.manage of school.settings); platformbeheer alleen platformadmin met expliciete school bij wijzigingen. Extra leskoppeling geeft geen rolwijziging: ontvanger moet actief en schoolgebonden zijn met students.view, en bij KCJ ook groups.view. Tijdelijke inzage uitsluitend voor geselecteerde ICJ-assignment of passende actuele leden van geselecteerde KCJ-groep, binnen de inclusieve periode. Oorspronkelijke leerkracht behoudt inzage. Einddatum/intrekking/ongeldige bron of rechten stoppen toegang; beëindiging bronassignment of groep archiveert de bijbehorende nog lopende/geplande bevoegdheden. Alle aanmaak/intrekkingen geaudit; geen leerlingnamen in auditdetails. Inkomende/uitgaande koppelingen bij Lesopdracht. Preview toont dezelfde actuele scope maar kan niet schrijven. De evaluatiebevoegdheid en verantwoordelijkheid voor indiening moeten nog expliciet worden uitgewerkt in de evaluatiemodule.

## DKO3-bronlessen en roosters (9 december 2026)

De nieuwe lessenwerklijst gebruikt dezelfde importrechten: students.manage + (groups.manage of school.settings), of platformbeheerder met expliciete school. Leerlingenwerklijst vereist students.manage. Brongegevens en groepskoppelingen uitsluitend in bevestigde eindtransactie; tekstvelden met extra leerkrachten en interims verlenen geen extra bevoegdheden. Rooster in Mijn onderwijs volgt de bestaande persoonlijke actieve assignments en groepen, inclusief expliciet toegestane delegaties; geen inzage in andere academies of andere leerlingdossiers. Platformpreview blijft alleen-lezen.

## Lesgegevensreset en herstelwizard

Herstel vereist dezelfde rechten als Gegevenscontrole (students.manage en groups.manage of school.settings); reset vereist bovendien school.settings, of platformbeheerder met expliciete school. Actieve school, schooljaar, bevestiging en herberekende planhash onder schoollock verplicht. Co-teachingherkenning is informatief en kent geen extra inzagerechten toe.

## Structurele co-teaching uit DKO3

De extra bronles is gekoppeld aan één gezamenlijke KCJ-groep via schoolgebonden lesson_group_source_aliases. De secundaire leerkracht krijgt alleen groepsinzage bij een actieve eigen, passende groepslidtoewijzing met expliciete bronles, gelijk rooster/lokaal en schooljaar/vak/vestiging; studenten.view en groups.view blijven verplicht. Geen rechten voor andere leerlingen op basis van deze koppeling alleen. De bestaande expliciete tijdelijke delegaties blijven ongewijzigd.

Persoonlijk leerlingdossier: students.view + TeachingAccess en minstens één actieve persoonlijke toewijzing (inclusief geldige delegatie) voor die leerling en het gekozen schooljaar. Binnen dat schooljaar zijn alle onderwijsgegevens van de leerling raadpleegbaar, niet alleen het eigen vak. Geen groepsbeheerlinks of bewerkrechten, geen toegang tot toekomstige vertrouwelijke evaluaties. Preview gebruikt dezelfde scope. Toevoegen/verplaatsen vanuit groepsdetail blijft uitsluitend voor bestaande schoolbrede groepsbeheerrechten; schoollock, expliciete bevestiging, audit.

DKO3-personeelsimport blijft platformbeheer. Het stamboeknummer is schoolgebonden, optioneel en uniek binnen school; nooit afgeleid uit het rijksregisternummer. Adreswijziging vereist expliciete bevestiging en behoudt het bestaande account; globale adreswijzigingen voor multischoolaccounts of platformadmins worden geblokkeerd. Geen automatische mails of extra rechten.

Personeelsleden kunnen met users.manage of platformbeheer per expliciete school worden gearchiveerd en hersteld. Geen hard delete van account of lidmaatschap; bestaande schoolgegevens en andere academies blijven behouden. Eigen account en platformadmins geblokkeerd. Manuele archivering gebruikt dezelfde toegangsguard als DKO3-uitstroom; herstel en herimport kunnen toegang opnieuw activeren.

Volledige DKO3-uitstroom: teacher, administration, coordinator, director en eerder DKO3-beheerde schoolkoppelingen vallen in scope; platformadmins en overige handmatige niet-personeelskoppelingen niet. Preview en commit hanteren exact dezelfde lijst. Geen wijziging van globale accountstatus of andere academies.

Dashboardstatistiek actieve toegang: actief globaal account met platformbeheerrechten of minstens één actieve niet-gearchiveerde koppeling aan een actieve academie, één keer geteld per account. Dit is geen telling van daadwerkelijke aanmeldingen of ingestelde wachtwoorden. User::withEnvironmentAccess wordt ook in het platformoverzicht gebruikt.

Leerplankaders: dezelfde bestaande lees-/schrijfrechten als losse doelen (groups.view voor lezen, groups.manage of school.settings voor schrijven, platformbeheer met gekozen school). Alle objecten schoolgebonden; publicatie vergrendelt inhoud en schooljaarkoppeling kan niet overschreven worden. Geen nieuwe leerling- of evaluatierechten.
