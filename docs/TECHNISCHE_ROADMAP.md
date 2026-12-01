# Technische roadmap Artelynx

Stand 1 december 2026. Afgevinkt betekent geïmplementeerd; live-validatie staat afzonderlijk. Geen volledige securityaudit of benchmark geclaimd.

## Performance
- [x] OPcache, config- en routecache, file-sessie/cache live bevestigd.
- [x] Lokale MariaDB-latentie gemeten; drie extra indexen live (103 naar 106).
- [x] Rechtencontrole per GET, rol-initialisatie en onderwijsquery's geoptimaliseerd.
- [x] Resterende drie indexkandidaten voorlopig uitgesteld wegens onvoldoende meetbewijs.
- [ ] Herhaalde SQL-patronen, N+1, trage controllers, zuivere benchmark en grotere datasets.

## Monitoring
- [x] Tegels, SQL-timing, P95, indexinventaris, fouttellers, OPcache-statistieken, grafiek per uur.
- [x] Windows CPU/RAM-status live bevestigd.
- [x] Dashboard aangepast voor vijfminutenmetingen (verouderd na 15 minuten); Windows-taakinterval nog op server toepassen en verifiëren.
- [x] Optionele automatische refresh en niet-destructieve meetperiode.
- [x] Historische CPU/RAM en schijfruimte; 30 dagen bestandsretentie.
- [x] Geplande taken: Windows-statussnapshot en databankback-uphistoriek.
- [ ] Meetperiode, historische grafieken en taakstatus live testen; uitvoeringsduur en volledige taakhistoriek uitbreiden.

## Back-ups
- [x] Beheerpagina, statusgeschiedenis en versleuteld databankscript voorbereid.
- [x] Afzonderlijke Azure-container, sleutelbeheer, taakaccount, taakplanner, retentie en externe verificatie door ICT bevestigd op 1 december 2026.
- [x] Databankherstel getest door ICT. Automatische bestandsback-up bewust niet voorzien; uploads en configuratie apart veiligstellen.
- [x] Dashboardwaarschuwingen bij ontbrekende/te oude geslaagde externe back-up en mislukte laatste run; duur en kleurstatus in historiek toegevoegd (live test open).
- [ ] Actieve e-mailwaarschuwingen, certificaatvervalmelding en externe uptimebewaking.
- [x] Herstelprocedure in TECHNISCH_BEHEER.md; databankherstel bevestigd op 1 december 2026.

## Codekwaliteit
- [ ] Gerichte controller/service-review, ongebruikte code, dubbele code, foutafhandeling, assets en CSS/JS.
- [ ] Composer audit en PHP/MariaDB lifecycle beoordelen.
- [ ] Tests uitbreiden en uitvoeren; projectdocumenten onderhouden.

## Beveiliging
- [x] Eerste statische review: login/reset throttle, CSRF, sessieregeneratie, actieve school/leden en platformautorisatie.
- [x] auth.session op authentieke routes voor wachtwoordhashcontrole; regressietest toegevoegd.
- [x] Privacy-/securityheaders voor normale webresponses; regressietest toegevoegd.
- [x] Logo-validatie aangescherpt tot rasterafbeelding, maximaal 4096x4096 en 2 MB; opslagfouten afgevangen.
- [ ] Nieuwe tests uitvoeren; bestaande sessies zonder hashmarker gecontroleerd vernieuwen.
- [x] Alleen-lezen beveiligingsdashboard voor platformbeheerders; tests toegevoegd.
- [ ] Live HTTPS, cookieconfiguratie, Apache-webroot, statische headers, HSTS/CSP, uploadpaden en databaseprivileges controleren.
- [ ] Volledige tenant-/objectreview, MFA voor platformbeheerders, privacy/logretentie en GDPR-afspraken.

## Schaalbaarheid
- [ ] Multi-school- en parallelle belastingtests met synthetische data, queue, toekomstige evaluaties/PDF, Linux/VPS-portabiliteit.

Nooit productietests met RefreshDatabase uitvoeren. Geen geheimen of persoonsgegevens in Git. Zie AGENTS.md en TECHNISCH_BEHEER.md.
