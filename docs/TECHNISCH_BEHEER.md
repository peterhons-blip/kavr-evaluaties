# Artelynx – technisch beheer op Windows

## Monitoring
Uitsluitend actieve platformbeheerders zien Systeemprestaties en Back-ups. Geen schoolgegevens, SQL-tekst, bindings, URL-parameters, tokens, wachtwoorden of individuele gebruikers worden gelogd door de meetlaag. De aparte daglogs hebben 14 dagen rotatie; dashboard leest maximaal 4 MiB per daglog en 2000 recente regels. Alleen trage/mislukte verzoeken plus steekproef; tijden zijn Laravel-verwerkingstijd, geen browser-TTFB. Standaard uit. Voor een tijdelijke volledige nulmeting kan sample_percent op 100; daarna terug naar 10 of uit. De middleware is bedoeld voor traditionele PHP/Apache request lifecycle; niet zonder herziening gebruiken bij Octane/long-running workers.

Instellingen in .env (niet committen):
    ARTELYNX_PERFORMANCE_ENABLED=true
    ARTELYNX_PERFORMANCE_SLOW_MS=500
    ARTELYNX_PERFORMANCE_SAMPLE_PERCENT=10
    ARTELYNX_STATUS_DIRECTORY=C:/Artelynx-Status
    ARTELYNX_BACKUP_INTERVAL_HOURS=24
    ARTELYNX_BACKUP_MAX_AGE_HOURS=26

Gebruik PHP 8.4.1+; php artisan config:cache; php artisan route:cache; php artisan view:cache. Controleer in de browser de werkelijk gebruikte PHP-versie, configuratiecache en OPcache. Meet vóór en na optimalisatie dezelfde pagina's met vergelijkbare dataset. Indexanalyse is uitsluitend adviserend; controleer EXPLAIN, omvang en bestaande indexen vóór DDL. Geen automatische indexwijzigingen.

## Windows-status
Maak C:\Artelynx-Status buiten Git/webroot. Alleen taakaccount en ICT mogen schrijven; webserver uitsluitend lezen. Start ops/windows/Measure-ArtelynxServer.ps1 met PowerShell -NoProfile; plan elke 5 minuten, geen overlappende instanties. Status ouder dan 15 minuten geldt niet als actueel. De taak registreert haar eigen status tijdens uitvoering; Actief duidt op een recente momentopname, niet op continu draaien. De webserver hoeft geen PowerShell uit te voeren.

## Back-up
Maak aparte mappen C:\Artelynx-Backup\private, C:\Artelynx-Backup\encrypted en C:\Artelynx-Status met beperkte NTFS-rechten. Webserver mag uitsluitend statusmap lezen; nooit toegang tot dumps, credentials of sleutels. Gebruik een versleuteld volume voor staging. Gebruik expliciet de werkelijke Artelynx-productiedatabank (niet de LVS-databank), afzonderlijk database-back-upaccount met noodzakelijke lees-/metadatarechten, en een private mysql-backup.cnf met [client], host, port, user, password. Geen geheimen in Git of opdrachtargumenten.

Installeer/verifieer mysqldump, GnuPG en AzCopy. Maak een afzonderlijke encryptiesleutel op een vertrouwd toestel, bewaar private sleutel offline, importeer uitsluitend publieke sleutel in C:\Artelynx-Backup\private\gnupg onder het taakaccount. Controleer volledige fingerprint. Voor Azure: afzonderlijke private container en bij voorkeur aparte service principal met certificaat en minimale rechten; bescherm tegen wissen en stel retentie vast. Gebruik DPAPI-bestand voor certificaatwachtwoord onder precies hetzelfde Windows-account als de geplande taak. Geen SAS of wachtwoord in opdrachtregel.

Script: ops/windows/Backup-ArtelynxDatabase.ps1. Vereiste parameters -Database en -Recipient; geef zo nodig expliciete -GpgExe, -DumpExe en -AzCopyExe. Extern: -BlobContainer, -AzureApplicationId, -AzureTenantId, -AzureCertificatePath, -AzurePasswordFile. Test eerst lokaal, daarna externe kopie. Verifieer externe aanwezigheid onafhankelijk. Plan bijvoorbeeld dagelijks, of vaker volgens overeengekomen maximaal dataverlies; pas ARTELYNX_BACKUP_INTERVAL_HOURS en ARTELYNX_BACKUP_MAX_AGE_HOURS aan. Bij uurlijkse back-ups: interval 1, waarschuwing na 2 uur. De intervalinstelling is alleen dashboardinformatie; wijzig de Windows-trigger afzonderlijk. Geen overlappende runs. Lokale retentie 14 dagen, alleen na geslaagde externe upload; statusgeschiedenis 31 dagen. Azure-retentie afzonderlijk configureren. Status is geen onafhankelijk bewijs van externe duurzaamheid. Bewaak ook buiten de applicatie (bij totale serveruitval is het dashboard onbereikbaar).

Single-transaction dump is consistent voor transactionele tabellen zonder gelijktijdige DDL. Controleer routines/triggers/events en compatibiliteit met de gebruikte MySQL/MariaDB-server. Het script maakt uitsluitend een databankback-up; bewaar storage (inclusief uploads), APP_KEY, .env, serverconfiguratie en taakconfiguratie afzonderlijk versleuteld. Plan en documenteer een hersteltest in een geïsoleerde omgeving: download, decryptie, import naar nieuwe databank, aantallen/functionele controle, herstel bestanden, registreer RPO/RTO. Schakel mail en taken in testherstel uit. Nooit over live importeren.

## Status bij oplevering
Op 1 december 2026 bevestigde ICT lokale versleuteling, upload naar aparte Artelynx-container, download, ontsleuteling en databankherstel. De Windows-taak is dagelijks om 01.00 uur ingesteld en manueel succesvol gestart. Lokale retentie 14 dagen na succesvolle upload, Azure-retentie 30 dagen volgens ICT. Bij Git-GnuPG gebruik -GpgMsysPaths met expliciete -GpgExe; Gpg4win gebruikt normale Windows-paden. Private sleutel staat op twee beheertoestellen, ontsleuteling op tweede toestel nog controleren. Automatische bestandsback-up bewust niet voorzien; Git bevat geen productiegeheimen of noodzakelijkerwijs uploads. Bewaar deze afzonderlijk. Dashboard toont waarschuwing bij laatste mislukte run en als laatste succesvolle externe run ouder dan 26 uur is; nieuwe runs registreren duur. Live test van nieuwe dashboardwijzigingen nog open. Certificaat jaarlijks vernieuwen; externe waarschuwingen nog niet ingesteld.
