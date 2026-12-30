# Project status

**Sidst opdateret:** 2026-11-22 (fase 55 er i gang, se "In progress"; resten af linjen er fra 2026-11-09) · **Seneste færdige fase:** 29 (fase 24 er ikke afsluttet; se ROADMAP.md) · **Aktuel fase:** 42 – Creatorens stamdata til afregning (ADR-104, ADR-105; uden admin-bekræftelse og med CPR-nummeret krypteret i stamdata, pkt. 11; udgivet i 1.8.0) og 41 – Egen login-skærm, logoer, favicon og app-ikon (ADR-103; udgivet i 1.8.0) og 40 – "Fyld/Tilpas", Prodigis forhåndsvisning, " - " i produktnavne og Prodigis katalog (plan godkendt 2026-11-08, ADR-102; reviewet; printfil-ruten rettet, kritisk; udgivet som 1.7.6; Prodigis mockups venter på Prodigi) og 39 – Prodigi med en rigtig nøgle (udgivet i 1.7.6) og 38 – Go-live uden overkategori og kategoriforslag før go-live (plan godkendt 2026-11-08, ADR-101; 38.1–38.7 gennemført 2026-11-08, reviewet, udgivet som 1.7.5) og 37 – Udskæring på en side og produkttags fra grundproduktet (plan godkendt 2026-11-08, ADR-099 og ADR-100; 37.1–37.11 gennemført 2026-11-08, reviewet og testet af projektejeren på staging, udgivet som 1.7.4) og 36 – "Send til godkendelse" som popup (plan godkendt 2026-11-08, ADR-098; 36.1–36.7 gennemført 2026-11-08, reviewet og testet af projektejeren på Local, udgivet som 1.7.3) og 35 – "Vises på forsiden" ved tilmeldingen (plan godkendt 2026-11-07, ADR-097; 35.1–35.5 gennemført 2026-11-08, reviewet og runtime-testet på Local, udgivet som 1.7.1; teksterne i 1.7.2) og 34 – Farvedesigns, produktbillede og "Kopiér design" (plan godkendt 2026-11-07, ADR-096; 34.1–34.13 gennemført 2026-11-07, reviewet og runtime-testet på Local, udgivet som 1.7.0) og 33 – Baggrundsfarve på AOP-produkter (plan godkendt 2026-11-07, ADR-095; 33.1–33.5 gennemført 2026-11-07, udgivet som 1.6.0) og 32 – Creators opretter sig selv, aftalepapir og "gå live" (plan godkendt 2026-11-06, ADR-091–094; 32.1–32.6 bygget 2026-11-06; review og runtime-test på Local gennemført i 32.7, udgivet som 1.6.0; se ROADMAP.md) og 31 – Alert-designer 2.0 (plan godkendt 2026-11-03, ADR-088–089; 31.1–31.8 bygget 2026-11-03, review og runtime-test gennemført med fase 30 i 30.15) og 30 – Produktdesigner (plan godkendt 2026-10-28, ADR-080–087; review, runtime-test og fuld suite i 30.15 gennemført 2026-11-04; udgives som 1.5.0; se ROADMAP.md) · **Schemaversion:** 48 (48 i 1.7.6, 1.7.5 og 1.7.4, 47 i 1.7.3, 1.7.2, 1.7.1 og 1.7.0, 46 i 1.6.0, 44 i 1.5.0, 34 i 1.4.0, 33 i 1.3.x, 31 i 1.2.0, 29 i 1.1.0, 17 i 1.0.1) · **Version:** 1.8.0 (fase 41 og 42: egen login-skærm med branding, favicon og app-ikon, creatorens egne stamdata uden bekræftelse, CPR-nummer krypteret i stamdata, "Udfyld fra CVR-nummer" og vejledning til indberetning; tag `v1.8.0` på `9d50bc0` 2026-11-09 efter projektejerens OK, testpakken installeret på staging, draft-release byte-identisk med testpakken, SHA-256 `eccfd56b…886d1b`; se DEVELOPMENT.md "Release 1.8.0") · 1.7.7 (designerprodukter holdes ude af Meta-kataloget; tag `v1.7.7` på `b2e7101` 2026-11-09, draft-release byte-identisk med testpakken, SHA-256 `eef8b909…692bf`; testet af projektejeren på live; se DEVELOPMENT.md "Release 1.7.7") · 1.7.6 (fase 39 og 40: printfiler til leverandørerne virker igen (kritisk; ruten matchede aldrig fra 1.7.0 til 1.7.5), Fyld/Tilpas, " - " i produktnavne og Prodigi med en rigtig nøgle; tag `v1.7.6` på `d6644e2` 2026-11-09, draft-release på GitHub, byte-identisk med den lokale pakke og testpakken, SHA-256 `3fcf0182…fa3b0b`; se DEVELOPMENT.md "Release 1.7.6") · 1.7.5 (fase 38: go-live uden overkategori (kritisk rettelse), kategoriforslag godkendt før go-live, én mail ved "Godkend alle" og bannerteksten uden beskæring; tag `v1.7.5` på `4131217` 2026-11-08, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `69be6f60…028b19b`; projektejeren installerer den på live; se DEVELOPMENT.md "Release 1.7.5") · 1.7.4 (fase 37: udskæring på en side, fx hoodiesnore foran designet, og WooCommerce-produkttags valgt på grundproduktet; schema-version 48; tag `v1.7.4` på `874da79` 2026-11-08, testet af projektejeren på staging, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `921b1650…7de6c1`; afventer projektejerens udgivelse; se DEVELOPMENT.md "Release 1.7.4") · 1.7.3 (fase 36: "Send til godkendelse" som popup med farvernes rækkefølge, det primære produktbillede i shoppen og bekræftelse ved fortjeneste 0, og produktfanen uden afskæring; tag `v1.7.3` på `4853677` 2026-11-08, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `fa2c2c7f…ed67a98`; afventer projektejerens test og udgivelse; se DEVELOPMENT.md "Release 1.7.3") · 1.7.2 (tekster på tilmeldingssiden: overskrift, navnefelt og "Hvad beskriver dig/jer bedst?"; tag `v1.7.2` på `b329416` 2026-11-08, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `3c8fc769…0483dda`; afventer projektejerens test og udgivelse; se DEVELOPMENT.md "Release 1.7.2") · 1.7.1 (fase 35: creatoren vælger "Vises på forsiden" ved tilmeldingen, skrevet som `ccm_front_group` på den primære kategori ved go-live; tag `v1.7.1` på `cbcd446` 2026-11-08, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `55a13d69…2a068df0`; afventer projektejerens test og udgivelse; se DEVELOPMENT.md "Release 1.7.1") · 1.7.0 (fase 34: farvedesigns med pris pr. farve, valgfrit produktbillede (også på live produkter), "Kopiér design", "Vælg alle" og størrelse i cm, samt CodeRabbit-rettelserne fra PR #11 og #13; tag `v1.7.0` på `7a442ca` 2026-11-07, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `76173799…26555b66`; afventer projektejerens test og udgivelse; se DEVELOPMENT.md "Release 1.7.0") · 1.6.0 (fase 32 og 33: selvoprettelse, aftalepapir, gå live, 14 dages prisvarsel og baggrundsfarve på AOP-produkter; tag `v1.6.0` på `ac61857` 2026-11-07, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `cdd65e76…8946b65`; afventer projektejerens test og udgivelse; se DEVELOPMENT.md "Release 1.6.0") · 1.5.0 (fase 30 og 31: produktdesigneren (eksperimentel, slået fra som standard), alert-designer 2.0, sletteanmodninger, salgsmails inkl. moms og ADR-090; tag `v1.5.0` på `701691b` 2026-11-04, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `7f205284…3735e86fb4`; afventer projektejerens test og udgivelse; se DEVELOPMENT.md "Release 1.5.0") · 1.4.0 (fase 29: notifikationer på mail og ved klokken, admin-siden Notifikationer og administrator-mails; tag `v1.4.0` på `17e3f3b` 2026-10-28, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `1df06c76…6ac1802`; afventer projektejerens test og udgivelse; se DEVELOPMENT.md "Release 1.4.0") · 1.3.1 (rettelse: foreslåede billeder i Profile blev blokeret af dashboardets CSP; tag `v1.3.1` på `6a3d585` 2026-10-26, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `9bb40365…8190ce3fd`; se DEVELOPMENT.md "Release 1.3.1") · 1.3.0 (fase 28: creatorens kategoriforslag med godkendelse og den plugin-styrede rabatkode; tag `v1.3.0` på `1083f18` 2026-10-26, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `a0d66b56…3df53c36`; afventer projektejerens test og udgivelse; se DEVELOPMENT.md "Release 1.3.0") · 1.2.0 (fase 27: importværktøjerne fjernet, "Se som creator" og sletning af creators; tag `v1.2.0` på `1af0371` 2026-10-25, draft-release på GitHub, byte-identisk med den lokale pakke, SHA-256 `41be603d…44fa3a`; afventer projektejerens test og udgivelse; se DEVELOPMENT.md "Release 1.2.0") · 1.1.0 (alerts og migreringen fra Product Vendors; installeret i produktion af projektejeren 2026-10-25, ikke verificeret af AI-agenter) · 1.0.1 (tag `v1.0.1` på `5822333`, draft-release på GitHub, SHA-256 `8dfa4488…24ad0`; creator-rabatkoder, ADR-068; installeret i produktion af projektejeren, som 2026-10-19 har oplyst, at den virker; ikke verificeret af AI-agenter) · 1.0.0 (tag `v1.0.0` på `f014e77`, udgivet 2026-10-18) · **Naming:** `Merch Dashboard` / `merchboard` / `MerchBoard\` (ADR-018)

## Completed

### Fase 1 – Project foundation ✅

- [x] Analyse af udgangspunkt (tomt repo). Se [reports/2026-09-24-initial-analysis.md](reports/2026-09-24-initial-analysis.md).
- [x] Repo-grundfiler: `.gitignore`, `.gitattributes` (LF), `.editorconfig`, `.nvmrc`.
- [x] Plugin-entry `merchboard.php` (kun header og ABSPATH-guard).
- [x] Composer (projekt-lokalt via `bin/composer.mjs`), PSR-4-autoload `MerchBoard\` → `src/`.
- [x] PHPCS + WordPress Coding Standards 3.4, PHPStan 2.2 level 8 med WordPress-stubs.
- [x] npm + `@wordpress/scripts` 35 (ESLint, Prettier, stylelint; build fra fase 13).
- [x] Lokal WordPress via WordPress Playground (`npm run wp:start`), WooCommerce via blueprint. Verificeret: WP 7.1.2, PHP 8.2, WooCommerce og Merch Dashboard er aktive.
- [x] GitHub Actions CI: PHP-syntaks 8.2, PHPCS, PHPStan og ESLint.
- [x] Dokumentation: arkitektur, moduler, database, API, frontend/design system, admin, WooCommerce, security, roller, test, udvikling, ADR 001-016 (ADR-017 tilføjet i fase 2), roadmap, feature-specs og AI-guidelines.
- [x] Project Isolation udvidet til eksterne services og connectors. **Dinero og Google Drive er ikke en del af projektets nuværende eller planlagte integrationsarkitektur** og må ikke bruges (ADR-016).

### Fase 2 – Plugin bootstrap ✅

- [x] Hovedfil: ABSPATH-guard, dobbelt-load-guard, `MERCHBOARD_VERSION`, versionstjek, autoloader og `Plugin`. Ingen logik i øvrigt.
- [x] `MerchBoard\Core\Requirements`: PHP ≥ 8.2 og WP ≥ 6.7. Ellers en escaped admin notice (kun for `activate_plugins`) og ingen fatal error. PHP 7.2-syntaks, tjekket med PHP 7.4 lokalt og 7.2 i CI.
- [x] `MerchBoard\Core\Autoloader`: egen PSR-4-autoloader med validering af klassenavne (ADR-017). `vendor/` bruges ikke ved runtime.
- [x] `MerchBoard\Plugin`: `plugins_loaded` → modul-boot via `merchboard_modules` (validering, idempotens) → `merchboard_loaded`. HPOS-erklæring på `before_woocommerce_init`.
- [x] `MerchBoard\Core\Container` (lazy, typesikker, cirkel-detektion) og `MerchBoard\Core\Module`.
- [x] `uninstall.php`-skelet (sletter intet, der er ingen data) og `.distignore`.
- [x] PHPUnit 11 + Brain Monkey: 38 unit-tests. `npm test` / `composer test`. CI: PHPUnit og PHP 7.2-syntaksjob.
- [x] Smoke test i Playground (WP 7.1.2, PHP 8.2, WooCommerce 11.1.2): aktiveret, deaktiveret og genaktiveret uden fatals, notices eller `debug.log`. Forside, wp-admin og REST svarer 200. WooCommerce markerer ikke pluginet som HPOS-inkompatibelt.

**Bevidst ikke i fase 2** (se [ARCHITECTURE.md §5](ARCHITECTURE.md#5-boot-flow)): activation hook (fase 3), deactivation hook (fase 4), text domain-loading (fase 15), roller/capabilities (fase 5), database (fase 3), admin-menuer og frontend (fase 9 og 12).

### Fase 3 – Database-fundament og creator-tabel ✅

- [x] Tabel `{prefix}merchboard_creators` (schema-version 1): `id`, `user_id` (nullable, UNIQUE), `display_name`, `status`, `created_at`, `updated_at` (UTC). Ingen kundedata. Ingen FK.
- [x] Migrationssystem (ADR-019): `Tables` (whitelist), `Schema::migrations()`, `Migration`, `Migrator` (option `merchboard_db_version`, gemt efter hver succes, `add_option`-lås).
- [x] `Installer`: activation hook (idempotent) og versionstjek på `plugins_loaded` før moduler. Fejl-backoff (5 min) og admin notice.
- [x] Creator-domænemodel (ADR-020): `Creator` (readonly), `CreatorStatus` (`active`/`inactive`), `CreatorRepository` (`find`, `find_by_user_id`, `create`; prepared queries, ID-validering, generiske fejl), `CreatorsModule`.
- [x] Uninstall-politik: data bevares. Sletning bliver opt-in i fase 9. Deaktivering rører aldrig data.
- [x] 113 unit-tests (209 assertions). Lint og PHPStan level 8 er grønne.
- [x] Playground-runtime (SQLite, WP 7.1.2, PHP 8.2, WooCommerce): schema installeret ved aktivering, repository create/find, UNIQUE afviser duplikat og tillader flere NULL, UTC-tidsstempler, idempotent genkørsel, opgradering 0 → 1, data bevaret ved deaktivering/genaktivering, ingen fatals/notices, REST og wp-admin svarer normalt.

**Bevidst ikke i fase 3:** creator-rolle/capabilities (5), CreatorService, update og lister (6), adgang/login (8), admin-UI (10), `/me`-API (14), `merchboard_creatormeta` (14), WooCommerce-data og ledger (17-18), slet-data-rutine (9).

**MySQL/MariaDB:** MariaDB 10.11.19 verificeret i fase 7. MySQL 8.0 verificeres i CI (senest 8.0.46, grøn). Se [DATABASE.md](DATABASE.md#mysqlmariadb-vs-playground-sqlite).

### Fase 4 – Logging og fejlhåndtering ✅

- [x] `Logger`-interface + `PluginLogger` i containeren (injected, ingen singleton/statiske kald). Niveauer: debug, info, warning, error (1:1 WooCommerce/PSR-3).
- [x] Backend: WooCommerce' logger (source `merchboard`) når WooCommerce er aktivt **og** initialiseret, ellers `error_log()`. WooCommerce er ikke et krav, og en fejlende WooCommerce-logger falder tilbage uden tab (ADR-021).
- [x] Tærskel: `debug` ved `WP_DEBUG`, ellers `warning`. Filter `merchboard_log_level`. Pluginet ændrer aldrig debug-indstillinger.
- [x] `LogContext`: maskering af følsomme nøgler, exceptions uden fremmede beskeder/traces, kontroltegn fjernet, længde- og dybdegrænser.
- [x] Migrationsfejl: `Migrator` lægger renset diagnostik i `DatabaseException::context()`, og `Installer` logger én gang som `error`. Semantikken er uændret (version gemmes ikke, 5-minutters pause, generisk admin notice).
- [x] Den eneste `error_log()`-forekomst i `Installer` er erstattet. `error_log()` findes nu kun i `ErrorLogWriter` (backenden).
- [x] 165 unit-tests (294 assertions). Lint og PHPStan level 8 er grønne.
- [x] Playground med **og** uden WooCommerce: logger virker, følsomme værdier er maskeret, fremtvunget migrationsfejl er logget, versionen er ikke opdateret, pausen er sat, låsen er frigivet, admin notice er generisk (kun for admins), ingen PHP-notices, deaktivering/genaktivering er OK, og REST og wp-admin svarer 200.
- [x] Fundet og rettet via Playground: WooCommerce-loggeren kaldt før `woocommerce_init` udløste en `_load_textdomain_just_in_time`-notice, og SQLite-driverens `last_error` indeholdt HTML/backtrace.

**Ændret plan:** ingen log-tabel, channels eller retention-cron (ADR-021 erstatter ADR-012). Audit trail → fase 6, audit-visning → fase 11, deactivation hook → fase 12.

### Fase 5 – Roller og capabilities ✅

- [x] `Capabilities`: konstanter og definitioner (single source of truth). Pluginet ejer `merchboard_*`.
- [x] Rolle `merchboard_creator` ("Merch Dashboard Creator") med **præcis** `read` + `merchboard_access_dashboard`.
- [x] Admin-capabilities `merchboard_manage`, `merchboard_manage_creators` og `merchboard_manage_settings` på `administrator`. Administratorens øvrige capabilities er uændrede.
- [x] `RoleManager`: deklarativ, idempotent sync via role-API. Creator-rollen holdes på præcis sit sæt (eskalering fjernes og logges), andre roller og brugere røres aldrig, og der er egen version `merchboard_roles_version` (ADR-022).
- [x] Integreret i `Installer`: aktivering og versionstjek på `plugins_loaded`. Deaktivering og uninstall bevarer rolle og caps.
- [x] 204 unit-tests (391 assertions). Lint og PHPStan level 8 er grønne.
- [x] Playground med **og** uden WooCommerce (identiske resultater): rolle og caps oprettet, administratoren fik kun de 3 plugin-caps (intet fjernet eller ændret), andre roller uændrede, rigtig `user_can()` (admin: plugin-admin ja og dashboard nej; creator og customer+creator: kun dashboard; subscriber: intet; ikke-definerede caps: ingen), eskaleringsforsøg fjernet og logget, anden sync ændrer intet, deaktivering/genaktivering bevarer rolle og caps, ingen fatals/notices, og forside, wp-admin og REST svarer 200.

**Bevidst ikke i fase 5:** creator-adgang (capability + aktiv record), meta-caps og wp-admin-blokering (fase 8), `merchboard_view_logs` (11), rolle-oprydning ved uninstall (9), admin-UI, REST, frontend og `/me`.

### Fase 6 – Creator-administration og audit trail ✅

- [x] Migration 2: `merchboard_audit_log` (append-only, actor nullable, UTC, minimal JSON-context). Schemaversion 2.
- [x] `AuditAction` (6 actions, lukket sæt), `AuditTrail` (server-side actor/tid, renset context) og `AuditRepository` (kun append/for_creator).
- [x] `Transaction`: ægte databasetransaktion. Creator-ændring og audit committes sammen eller slet ikke (ADR-023).
- [x] `CreatorRepository`: rename, set_status, link_user, unlink_user, paginate og linked_user_ids. Ingen delete.
- [x] `CreatorService`: capability-tjek, validering (navn, bruger findes, ikke koblet andetsteds), én audit-record pr. semantisk ændring, rolle `merchboard_creator` tildeles/fjernes efter commit.
- [x] Admin: "Merch Dashboard → Creators" (`WP_List_Table`, statusfilter, sortering), opret/rediger (default inaktiv), aktivér/deaktivér-links, tilknyt/frakobl bruger. `admin-post.php` med capability → nonce (bundet til ID) → input → PRG med whitelistede notices.
- [x] 278 unit-tests (661 assertions). Lint og PHPStan level 8 er grønne.
- [x] Playground via **det rigtige admin-UI**, med og uden WooCommerce: fuldt flow (opret, tilknyt, omdøb, deaktivér, aktivér, frakobl), 6 audit-records med actor 1 og UTC-tid, følsom testmarkør ikke i audit, rolle tildelt som ekstra rolle og fjernet igen, ugyldig/forfalsket/fremmed nonce → 403, subscriber og tilknyttet creator-bruger → 403, ukendt bruger/status/tomt navn → pæne fejl, deaktivering/genaktivering bevarer data, **ægte rollback i SQLite** (probe), ingen fatals/notices, og REST og wp-admin svarer 200.
- [x] Fundet og rettet via Playground: enum i `selected()` gav fatal på formularen (regressionstest tilføjet).

**Bevidst ikke i fase 6:** audit-visning og `merchboard_view_logs` (11), meta-capabilities, creator-adgang og `deleted_user`-hook (8), permanent sletning (9), dashboard, REST, `/me`, WooCommerce-data.

### Fase 7 – Database-hardening og MySQL/MariaDB-verifikation ✅

- [x] Revision af migrationer, `Migrator`, `Installer`, repositories, audit og `Transaction` mod MySQL/MariaDB-semantik. Schemaet var korrekt og uændret: ingen ny migration, schemaversion stadig 2.
- [x] **Migrationslås** omskrevet: `add_option()` var ikke en lås på MySQL/MariaDB (demonstreret). Nu atomisk `INSERT IGNORE`, compare-and-swap ved overtagelse og ejer-token ved frigivelse.
- [x] **Fail closed** uden transaktionel engine: `TransactionSupport` (`information_schema`) plus admin-notice (valgt af projektejeren, ADR-024).
- [x] **Audit-context** som ASCII-JSON. Malformed context fejler ikke længere skrivningen.
- [x] **Integrationstests** (`npm run test:integration`): rigtig WordPress 7.1.2 og **MariaDB 10.11.19** (portabel, SHA-256-verificeret, kun under testkørslen). 53 tests grønne. CI-job `PHP integration (MySQL)` tilføjet.
- [x] 299 unit-tests (715 assertions). Lint og PHPStan level 8 er grønne.
- [x] Playground (SQLite) med **og** uden WooCommerce: fuldt admin-flow uændret, 6 audit-records, 403 for uautoriserede og forkerte nonces, rollback-probe, engine-tjek (`sqlite` → tilgængelig), låsens SQL-semantik, migration 1 → 2 med ny lås, deaktivering/genaktivering bevarer data, og forside, wp-admin og REST svarer 200. Ingen notices fra pluginet. Én WooCommerce-textdomain-notice opstod i blueprintens WooCommerce-installationstrin, før Merch Dashboard blev aktiveret.
- [x] Verificeret med og uden rettelserne: de nye audit-integrationstests fejler med den gamle JSON-kodning.

**Bevidst ikke i fase 7:** REST, dashboard, nye admin-sider, sletning, audit-visning, `deleted_user`-hook og WooCommerce-logik.

### Fase 8 – Creator access og brugerrelation ✅

- [x] `Modules/Access/CreatorContext`: den eneste adgangspolitik. **Adgang = capability `merchboard_access_dashboard` + creator-record koblet til brugeren + `status = active`.** `current()`, `current_user_has_access()`, `for_user()` og `user_has_access()`. Creator'en findes altid ud fra brugerens ID, aldrig ud fra klient-data. Databasefejl logges og giver "ingen adgang".
- [x] `deleted_user`: WP-bruger slettes → creator bevares → `user_id = NULL` → `status = inactive` → audit-records (systemhandling, actor NULL). Én transaktion (fail closed), betinget frigivelse (race mod gen-kobling), kun for brugere der ikke længere findes. Fejl afbryder ikke WordPress' sletning, men logges.
- [x] `AuditTrail::record_system()` (actor NULL). Eksisterende actions genbruges med `reason: user_deleted`. Ingen ny action og ingen schemaændring.
- [x] 327 unit-tests (800 assertions) og 62 integrationstests mod MariaDB 10.11.19 (tre kørsler med forskellige seeds). Lint og PHPStan level 8 er grønne.
- [x] Playground med **og** uden WooCommerce, alle 15 trin: opret bruger og creator, kobl, rolle, capability, adgang, deaktivér (ingen adgang, rolle bevaret), aktivér, frakobl (ingen adgang, kun creator-rollen fjernet), kobl igen og `wp_delete_user()`. Derefter findes creator'en, er `inactive` med `user_id = NULL`, og der er to audit-records med actor NULL. Administrator har ikke creator-adgang, og creator har ingen admin-caps. Fase 6-UI-flowet er uændret, og forside, wp-admin og REST svarer 200. Ingen PHP-notices.

**Bevidst ikke i fase 8:** dashboard, REST, `/me`, login-redirect, wp-admin-blokering, admin bar, application passwords (fase 12), meta-capabilities (fase 14), WooCommerce, audit-visning og sletning.

### Fase 9 – Lifecycle, settings og permanent sletning ✅

- [x] Lifecycle dokumenteret og regressionstestet:

```text
Deaktivering
→ data bevares (tabeller, options, rolle og capabilities uændrede)

Afinstallation (slet plugin) uden eksplicit opt-in
→ data bevares

Afinstallation med eksplicit opt-in ("Delete all Merch Dashboard data when the plugin is deleted")
→ Merch Dashboards egne data slettes
→ WordPress- og WooCommerce-data bevares
```
- [x] Fuld inventory af plugin-ejet state (tabeller, options, transient, rolle, capabilities på roller og brugere). Se [DATABASE.md](DATABASE.md#afinstallation-og-datalivscyklus).
- [x] Merch Dashboard → Settings: opt-in (default fra, `merchboard_manage_settings`, nonce, skrevet `DELETE`, server-side tjek, audit `settings_updated`). Kun præcis `true` aktiverer.
- [x] `uninstall.php` → `Uninstaller`: brugere → roller → tabeller → options → settings sidst. Idempotent, ingen falsk transaktion, opt-in bevares ved fejl. Kun præcise plugin-navne (fundet og rettet: prefix-baseret oprydning ville fjerne fremmede `merchboard_*`-roller og -capabilities). Ingen audit under uninstall.
- [x] Multisite verificeret i WordPress' kildekode: kun det aktuelle sites data. Andre sites røres ikke.
- [x] 358 unit-tests (889 assertions), 69 integrationstests mod MariaDB 10.11.19 (to kørsler). Lint og PHPStan level 8 er grønne.
- [x] Playground med **og** uden WooCommerce, scenarier A-E via WordPress' egen `uninstall_plugin()` (filer slettes aldrig):
  - Deaktivering, genaktivering og uninstall uden opt-in ændrer intet.
  - Opt-in uden bekræftelse afvises.
  - Uninstall med opt-in fjerner tabeller, options, rolle og kun de 3 admin-caps (118 → 115 med WooCommerce, 64 → 61 uden).
  - Brugeren beholder subscriber og custom-rolle, og custom-rollen er urørt.
  - Posts og WooCommerce-produkt, -ordre og -kunde overlever.
  - Gentagen uninstall er sikker.
  - Settings-UI over HTTP: bekræftelse påkrævet, manglende/forfalsket nonce giver 403, creator og subscriber får 403, slå til/fra virker, og der skrives audit.
  - Ingen notices, og forside, wp-admin og REST svarer 200.

**Bevidst ikke i fase 9:** Overview (fase 10), settings-tabs uden indhold, multisite-oprydning på tværs af sites, dashboard, REST, login-redirect og WooCommerce-logik.

### Fase 10 – Admin creator management (rest) og Overview ✅

- [x] Topmenu "Merch Dashboard" (`merchboard`, `merchboard_manage`) i `Modules/Admin`. Creators og Settings er submenuer med egne capabilities. Hver side og handler tjekker selv.
- [x] Overview: creator-tal, dinglende links, schema, migrationsfejl, engine, rolle-sync, WooCommerce og sletning ved uninstall. Ingen opfundne tal, ingen personoplysninger.
- [x] Søgbart brugervalg: login-felt (server-side opslag) og AJAX-forslag (`merchboard_manage_creators` + nonce, kun login og display name, aldrig e-mail, maks. 20, koblede brugere udelades). 500-brugers-grænsen er fjernet.
- [x] Profil-link i formularen (`edit_user`) og infoboks på `user-edit.php`/`profile.php` (`merchboard_manage_creators`).
- [x] 374 unit-tests (961 assertions) og 76 integrationstests mod MariaDB 10.11.19. Lint (PHPCS, PHPStan level 8, ESLint) er grøn.
- [x] Playground over HTTP, med og uden WooCommerce: menu, Overview, direkte adgang (subscriber og creator får 403 overalt, kun-`manage_creators` får Creators 200 og Overview/Settings 403), søgning (nonce, 403 uden, ingen e-mail), gem via login, profilboks og forudfyldning, uændret settings-bekræftelse, ingen notices.

**Bevidst ikke i fase 10:** bulk actions (valgfrit), seneste audit-hændelser (fase 11), dashboard, REST, login-redirect og WooCommerce-logik.

### Fase 11 – Admin audit-log viewer ✅

- [x] Capability `merchboard_view_logs` (administrator, `RoleManager::VERSION` 2, eksisterende sites synkroniseres, fjernes ved opt-in-uninstall).
- [x] Merch Dashboard → Audit log: read-only `WP_List_Table`, 20 pr. side (`COUNT` og `LIMIT/OFFSET` i databasen), nyeste først. Filtre: hændelse, creator og periode (sitets tidszone → UTC). Ugyldige værdier ignoreres.
- [x] Context vises læsbart via whitelist (ingen rå JSON, ingen e-mail). "System" for NULL-actor, "#ID (no longer exists)"/"(not found)" for slettede brugere og creators. Profil- og redigeringslinks kun med de rette capabilities.
- [x] Tekniske logs vises ikke. Link til WooCommerce → Status → Logs eller note om PHP's fejllog. Ingen ny tabel (ADR-021).
- [x] Overview: seneste 5 hændelser kun med `merchboard_view_logs`.
- [x] 397 unit-tests (1056 assertions) og 81 integrationstests mod MariaDB 10.11.19. Lint (PHPCS, PHPStan level 8, ESLint) er grøn.
- [x] Playground over HTTP, med og uden WooCommerce:
  - 27 records, 2 sider, og alle tre filtre virker. Ugyldige filtre ignoreres med notice.
  - Escaping, ingen e-mail, ingen rå JSON, ingen POST-formularer eller bulk actions. Rækker er uændrede efter visning.
  - Subscriber, creator og creator-manager får 403. En rolle med kun `read` + `merchboard_view_logs` får 200 på Audit log og 403 på Overview og Creators (uden WooCommerce; med WooCommerce blokerer WooCommerce' egen wp-admin-regel roller uden `edit_posts`).
  - Ingen notices.

**Bevidst ikke i fase 11:** retention/sletning af records (åbent spørgsmål 10, senere lukket for v0.1.0 af ADR-029), eksport, tekniske logs i admin og alt fra fase 12+.

### Fase 12 – Creator dashboard: route og sikker shell ✅

- [x] Dashboard-URL `/creator-dashboard/` (åbent spørgsmål 8 lukket). Slug'en kan ændres under Merch Dashboard → Settings.
- [x] `Modules/Dashboard`: `DashboardRoute` (rewrite rule øverst, query vars `merchboard_dashboard` og `merchboard_dashboard_path`, deep links, `/?merchboard_dashboard=1` uden pretty permalinks), `ShellController` på `template_redirect` (prioritet 0) og `ShellResponse`.
- [x] Auth-gate kun via `CreatorContext`: logget ud → login med `redirect_to` til siden, uden creator-adgang → 403 "Your access is not active" med log ud-link (aldrig link til wp-admin, afslører ikke hvorfor), creator → shell. Creator'en tages aldrig fra URL'en.
- [x] `templates/dashboard/shell.php` og `no-access.php`: komplette HTML-sider uden theme, `wp_head()` og JavaScript. Alt escaped.
- [x] Headers: `nocache_headers()`, `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy`, `nosniff`, `X-Frame-Options: SAMEORIGIN` og CSP `default-src 'none'` (ingen scripts), `frame-ancestors 'self'`.
- [x] Rewrite rules: gemte regler slettes ved aktivering, deaktivering (ny `Deactivator`) og slug-ændring, så WordPress genopbygger dem ved næste request. Mangler den aktuelle regel (fx efter en plugin-opdatering), sker det samme automatisk.
- [x] Dashboard-slug i Settings: egen formular og nonce, `merchboard_manage_settings`, validering (format, reserverede WordPress/WooCommerce-stier, eksisterende indhold og rewrite-baser), audit `settings_updated` med gammel og ny værdi.
- [x] **Rene creators** (ADR-026: `merchboard_access_dashboard` uden `merchboard_manage`, `edit_posts` og `manage_woocommerce`, også inaktive): `LoginRedirect` (`login_redirect` og `woocommerce_login_redirect`, kun validerede dashboard-deep-links respekteres), `AdminAreaGuard` (`admin_init` prioritet 0 og `admin_page_access_denied`; AJAX, `admin-post.php`, `async-upload.php`, cron, REST og CLI undtaget), skjult admin bar og Application Passwords slået fra (både oprettelse og brug).
- [x] Fundet og rettet: `CreatorRepository::find_by_user_id()` behandlede en fejlet forespørgsel som "ingen creator". Adgangen blev nægtet, men fejlen blev ikke logget. Nu kastes `DatabaseException`, og `CreatorContext` logger den (stadig fail closed).
- [x] 510 unit-tests (1419 assertions) og 91 integrationstests mod MariaDB 10.11.19. Lint (PHPCS, PHPStan level 8 inkl. `templates/`, ESLint) er grøn.
- [x] Playground over HTTP, med og uden WooCommerce:
  - Logget ud: login-redirect med deep link. En ondsindet deep link giver startsiden.
  - Ren creator: login lander på dashboardet (også med `redirect_to` til wp-admin, en ekstern host eller `//evil`), gyldigt deep link respekteres, 200 med escaped navn, ingen script, ingen admin bar, alle headers. wp-admin, `profile.php`, `options-general.php`, `plugins.php` og pluginets Settings → dashboardet. AJAX og admin-post undtaget. Log ud virker.
  - Application Passwords: oprettelse via REST afvist (501 `application_passwords_disabled_for_user`), eksisterende password afvist (401), editor + creator accepteret (200).
  - Inaktiv creator og rolle uden record: 403-side, wp-admin → dashboardet. Subscriber og administrator uden creator: 403 på dashboardet, wp-admin uændret. Editor og shop manager, der er creators: dashboard 200, wp-admin 200 og admin bar.
  - WooCommerce "Min konto"-login sender rene creators til dashboardet og andre til "Min konto".
  - Slug: reserveret, eksisterende side og ugyldig afvist uden audit, forfalsket nonce og creator 403, gyldig ændring audit-logget, ny URL 200, gammel 404, redirects følger med.
  - Ingen notices og ingen secrets i logs.

**Bevidst ikke i fase 12:** frontend-build og React (fase 13), `/me`-API (14), branding, Access-settings (til/fra-knapper), rewrite-status på Overview, meta-capabilities og at logge sessioner ud ved deaktivering.

### Fase 13 – Dashboard frontend-fundament ✅

- [x] TypeScript besluttet (åbent spørgsmål 3 lukket, ADR-027): React via `@wordpress/element`, TypeScript strict, `@wordpress/scripts`, REST i `merchboard/v1`, ingen global state-library. Backend er autoritativ for adgang.
- [x] `tsconfig.json` (strict, `noImplicitAny`, `noUncheckedIndexedAccess`, `exactOptionalPropertyTypes`, `noUnused*`, `verbatimModuleSyntax`, `noEmit`), `jest.config.js` (kun `assets/src`), npm scripts `build`, `start`, `typecheck` og `test:js`. `npm run lint` omfatter nu stylelint og `tsc`, og `npm test` omfatter Jest.
- [x] `assets/src/dashboard`: entry og mount, bootstrap-validering, router (pretty og query-fallback, deep links, tilbage og refresh), layout (skip link, topbar, sidebar ≥ lg, mobil-nav med `Esc`), `OverviewSection` (placeholder), "Page not found", ErrorBoundary, API-klient med typed resultat og runtime-validering, `useApi`, komponenter og design tokens. Kun `.merchboard-*`-CSS.
- [x] PHP: `DashboardAssets` (validerer `build/dashboard.asset.php`, registrerer script og style med RTL, bootstrap inline med hex-escaping), `ShellController` renderer React-shellen, 503 uden build, CSP-nonce på alle scripts, 403-siden uden JavaScript. Bootstrap indeholder ingen creator-data.
- [x] Dev-dependencies: `typescript` 6.0.3, `@types/react`/`@types/react-dom` 19.3.0, `@wordpress/element` 8.8.0, `@wordpress/api-fetch` 7.56.0 og `@wordpress/i18n` 6.29.0. Ingen runtime-dependencies og intet ekstra testbibliotek.
- [x] 516 PHP unit-tests (1474 assertions), 90 Jest-tests og 93 integrationstests mod MariaDB 10.11.19. ESLint, stylelint, `tsc`, PHPCS og PHPStan level 8 er grønne. CI kører stylelint, typetjek, Jest og build.
- [x] Playground over HTTP og i en rigtig browser (lokal Chrome via `playwright-core` fra `@wordpress/scripts`, headless), med WooCommerce (pretty permalinks) og uden WooCommerce (plain permalinks, `?merchboard_dashboard=1`):
  - Logget ud: login med deep link. Aktiv creator: 200, React renderer "Overview", sidebar og aktivt menupunkt, deep link → "Page not found" → client-side tilbage til startsiden, tilbage-knap og refresh virker, mobil-menu (`aria-expanded`, `Esc`, fokus), skip link er første tab-stop, log ud virker.
  - Alle 12 script-tags har CSP-noncen. 0 CSP-brud, 0 konsolfejl, 0 JS-fejl, 0 fejlede requests, 0 requests til andre hosts, tom localStorage/sessionStorage. Bootstrap uden creator-navn og uden HTML-escaping. Bundle 7,5 KB, ingen source map.
  - Inaktiv creator, aktiv record uden capability, rolle uden record, subscriber og administrator uden creator: 403 uden scripts.
  - Admin-skærmene (Overview, Creators, Settings, Audit log) svarer 200. Ingen PHP-notices og ingen secrets i logs.
- [x] Fundet og rettet: Fase 12's docs-script havde ødelagt FRONTEND.md (`$` + backtick i en `String.replace`-erstatning indsatte filens start midt i rewrite-afsnittet). FRONTEND.md er skrevet om, og doc-scripts bruger nu `split/join`.

**Bevidst ikke i fase 13 (se fase 14 for REST):** `/me`-endpoint og `RestController` (fase 14, projektejerens beslutning), endpoint-funktioner i `api/`, sektion-registry og filter, oversættelser (fase 15), lazy-loading af sektioner, Table/Modal/Toast m.fl. og alle forretningsmoduler.

### Fase 14 – REST-fundament, `/me` og Profile ✅

- [x] Scope-konflikt afklaret med projektejeren før implementering: hele roadmap-fase 14. Skemaer: `GET /me` = `{ display_name, status }`, `GET`/`PATCH /me/profile` = `{ display_name, bio, social_links }` (nyt read-endpoint på samme ressource). Sociale links er faste platforme (website, instagram, tiktok, youtube, x, facebook) med https-URL'er (maks. 200 tegn). Bio er ren tekst (maks. 1000 tegn), og profilændringer audit-logges.
- [x] `Core\Http\RestController` (namespace `merchboard/v1`, `require_creator()` via `CreatorContext`: 401 `merchboard_unauthenticated` og 403 `merchboard_forbidden`, `require_capability()`, `run()`: uventede fejl logges og giver en generisk 500 `merchboard_internal_error`).
- [x] `Modules/Dashboard/Rest/MeController` på `rest_api_init`: tre endpoints, alle med permission callback. Creator'en genopslås i endpointet (ikke memoiseret). Ingen creator-ID i routes eller parametre. Kun whitelistede body-felter læses, aldrig query-parametre.
- [x] Migration 3 (schemaversion 3): `merchboard_creatormeta` i WordPress' meta-layout, `CreatorMetaStore` (metadata API, whitelistede nøgler `bio` og `social_links`, skrivninger verificeres, `wp_slash`), `SocialLinks`, `CreatorProfile`, `CreatorProfileException` (feltkoder) og `CreatorProfileService` (genkontrollerer aktiv creator for nuværende bruger, validerer alt før skrivning, ét `creator_updated` med `changed_fields` i samme transaktion). Tabellen er med i `Tables::all()` og dermed i engine-tjek og opt-in-uninstall.
- [x] Display name følger den eksisterende regel (1-191 tegn, `CreatorRepository::normalize_display_name`). Spørgsmålet i fase 14 sagde fejlagtigt 1-100.
- [x] Frontend: `api/creator.ts` (`getMe`, `getProfile`, `updateProfile` og runtime-validatorer), `types/creator.ts`, `app/creator-context.tsx` (`GET /me` én gang, indhold vises først efter svar, fejl erstatter indholdet, navnet i topbaren), `sections/profile` (formular, klientvalidering med serverens fejlkoder, kun ændrede felter sendes, toast, password-link), `components/Toast`. API-klienten har fået `invalid_request` (400) med sikre feltkoder, og `rest_cookie_invalid_nonce` behandles som udløbet session.
- [x] Bootstrap: sektionen `profile` og `password_url` (`wp_lostpassword_url()`, valideret som samme origin).
- [x] 544 PHP unit-tests (1574 assertions), 124 Jest-tests og 108 integrationstests mod MariaDB 10.11.19. ESLint, stylelint, `tsc`, PHPCS og PHPStan level 8 er grønne.
- [x] Playground over HTTP (cookie + `X-WP-Nonce`) og i Chrome, med WooCommerce (pretty permalinks) og uden WooCommerce (plain permalinks, `?rest_route=`):
  - Routes: kun `/me` og `/me/profile`. Logget ud og uden nonce: 401. Aktiv creator: 200 med præcis de tilladte felter.
  - PATCH gyldig: 200 og audit. Ugyldig: 400 med feltkoder, intet gemt. Ukendt platform: 400 (argument-skema). ID'er og `status` i query eller body ignoreres. POST: 404.
  - Inaktiv creator, aktiv record uden capability, rolle uden record, subscriber og administrator uden creator: 403.
  - Editorens creator er uændret. Audit log viser "Changed: display name, bio, social links".
  - Browser: navn i topbaren, Profile via navigation, klientvalidering, gem → toast og nyt navn, refresh bevarer værdier, mobil, mistet session under redigering → "Your session has expired" med login-link (ingen redirect-loop). 0 konsolfejl, 0 CSP-brud, 0 fremmede requests, tom storage. Inaktiv og subscriber: 403-side uden scripts.
  - Ingen PHP-notices fra pluginet og ingen secrets i logs. WooCommerce-noticen `_load_textdomain_just_in_time` blev set igen, men tidsstemplet ligger før Playground melder "Ready", dvs. under blueprint-opsætningen (WooCommerce-installation og setup-scripts), ikke under vores requests.
- [x] Fundet og rettet undervejs:
  - `update_metadata()` fjerner backslashes. Værdier slashes nu først.
  - WordPress' meta-cache overlevede mellem integrationstests, fordi ID'er genbruges efter drop af tabeller. Testbasen tømmer nu cachen.
  - En udløbet nonce gav "ingen adgang" i UI'et. Den behandles nu som en udløbet session.

**Bevidst ikke i fase 14:** avatar-upload, Overview med creator-info (fase 15), sektion-registry og oversættelser (15), lazy-loading og admin-scope REST-endpoints.

### Fase 15 – Dashboard overview → MVP ✅

- [x] Beslutninger før implementering (projektejeren): engelske kildestrenge + dansk oversættelse (åbent spørgsmål 7 lukket), `wp-cli/i18n-command` som værktøj, intet `/me/overview`-endpoint (Overview bruger `/me` og `/me/profile`; `/me/overview` flyttet til fase 20).
- [x] Overview: velkomst med creator-navn og status (badge med tekst), "Din profil" fra `GET /me/profile` (bio, links med `rel="noopener noreferrer"`, åbner i ny fane med skjult tekst, eller empty state med link til Profile) med egne loading/fejl/retry-tilstande, og tre KPI-kort (omsætning, ordrer, solgte produkter) med "Salgsdata kommer snart" uden tal og uden API-kald.
- [x] Sektion-registry: `Modules/Dashboard/DashboardSections` (standard `overview` og `profile`, filter `merchboard_dashboard_sections`, validering af id/label/sti/capability, dubletter og ugyldige poster droppes og logges, startsiden findes altid, capability tjekkes server-side og sendes ikke til browseren). Bootstrap-sektionerne kommer derfra.
- [x] i18n: `Plugin::load_textdomain()` på `init` (prioritet 0), `wp_set_script_translations()` for `merchboard-dashboard`. `languages/`: `merchboard.pot` (221 strenge), `merchboard-da_DK.po`/`.mo` og `merchboard-da_DK-<md5(build/dashboard.js)>.json` (57 JS-strenge). `npm run i18n` (build → make-pot → update-po → make-mo → make-json). Dev-dependencies `wp-cli/wp-cli` ^2.12 og `wp-cli/i18n-command` ^2.6 (indgår ikke i pluginet).
- [x] Dashboardet følger **sitets sprog** (`determine_locale()` på frontend = sitets sprog). Creators kan ikke vælge personligt sprog, fordi wp-admin er blokeret for dem (ADR-026). Admin følger brugerens sprog som normalt i WordPress.
- [x] 564 PHP unit-tests (2351 assertions, inkl. `DashboardSectionsTest` og `TranslationsTest`: alt oversat, pladsholdere bevaret, ingen markup, MO/JSON gyldige og matcher bundlen), 133 Jest-tests (inkl. `overview.test.tsx`) og 111 integrationstests mod MariaDB 10.11.19 (inkl. registry med rigtige capabilities, danske PHP-strenge og plural, danske script-oversættelser i shellen med CSP-nonce). ESLint, stylelint, `tsc`, PHPCS og PHPStan level 8 er grønne.
- [x] Playground (HTTP + Chrome):
  - **Engelsk site med WooCommerce og pretty permalinks:** MVP-flowet: admin opretter creator via admin-formularen, creatoren logger ind og lander på Overview, ser velkomst, status og tom profil med link, redigerer profilen, og bio/links vises på Overview efter refresh. Mobil, 0 konsolfejl, 0 CSP-brud, 0 fremmede requests, tom storage.
  - **Dansk site uden WooCommerce og plain permalinks:** samme flow helt på dansk ("Overblik", "Velkommen, …", "Salgsdata kommer snart", "Profilen er gemt."), 403-siden ("Din adgang er ikke aktiv"), admin-skærme og REST-fejlbeskeder på dansk. Phase 14-regression (REST og profilflow) grøn.
  - Dansk site simuleres ved at skrive `WPLANG` direkte, fordi `sanitize_option()` kun accepterer installerede core-sprogpakker, og Playground ikke har den danske. Ingen PHP-notices og ingen secrets i logs.

**Bevidst ikke i fase 15:** `/me/overview` og rigtige nøgletal (fase 20), ikoner i navigationen (intet ikonsæt endnu), lazy-loading af sektioner, oversættelse af WordPress' egne strenge (core-sprogpakke) og alt fra fase 16.

### MVP-checkpoint – distributionspakke ✅

- [x] `npm run package` → `dist/merchboard-mvp-0.1.0.zip` via `bin/package.mjs` (allowlist, deterministisk, fejler ved manglende eller forbudte filer og ved afvigelse fra `HEAD`). Se [DEVELOPMENT.md](DEVELOPMENT.md#distributionspakke).
- [x] Konflikt løst (projektejerens valg: allowlist): DEVELOPMENT.md manglede `assets/js/`, som bruges ved runtime, og `.distignore` udelukkede ikke fase 13's `assets/src/`, `tsconfig.json` og `jest.config.js`. Begge er nu i sync med allowlisten, ligesom `export-ignore` i `.gitattributes`. `vendor/` er bekræftet unødvendig (ADR-017).
- [x] Pakken er valideret: 91 filer i `merchboard/`, ingen forbudte filer, ingen secrets eller source maps, `php -l` af alle PHP-filer, PHP `ZipArchive` `CHECKCONS`, .NET-udpakning byte-identisk og Playground med den udpakkede pakke som plugin (MVP-flowet på dansk uden fejl). Manuel WordPress-installation udføres af projektejeren.

### Fase 16 – Release-pipeline og staging ✅ (2026-09-25)

- [x] `.github/workflows/release.yml` på tag `v*`: alle CI-jobs genbrugt via `workflow_call` (`ci.yml` er kun udvidet med triggeren), tagget commit skal ligge på `main`, `npm run package -- --tag`, uafhængig `unzip -t`-kontrol, `.sha256`, release notes fra CHANGELOG og **draft-release** via `gh release create --draft --verify-tag` (projektejerens valg). Permissions: `{}` som standard, `contents: write` kun i release-jobbet. Ingen tredjeparts actions og ingen secrets.
- [x] `bin/package.mjs`: `--tag vX.Y.Z` skal matche versionen og pege på `HEAD`, og header, `MERCHBOARD_VERSION` og `package.json` skal have samme SemVer-version. Uden `--tag` virker lokal pakning som før.
- [x] Procedurer for versions-bump, release og staging-deploy med MySQL-verifikation i [DEVELOPMENT.md](DEVELOPMENT.md#release). ADR-028.
- [x] Staging er `https://devpage.ccmerch.dk` med manuel upload (projektejerens valg). SFTP er fravalgt.
- [x] Afvigelser fra roadmap-planen: ingen `composer --no-dev` (ingen `vendor/`, ADR-017) og ingen zip efter `.distignore`. `bin/package.mjs` genbruges.
- [x] Verificeret lokalt: versions- og tag-regler i en midlertidig klon (gyldigt annoteret og letvægts-tag, forkert version, manglende tag, tag på anden commit, tag uden værdi, afvigende `package.json`, ikke-SemVer, ændret runtime-fil), workflowets shell-trin (ZIP-kontrol, udtræk af release notes inkl. `0.1.1` ≠ `0.1.10` og manglende eller tom sektion, main-kontrol) og YAML-parsing af begge workflows.
- [x] **GitHub:** CI #22 på `main` (`b4d04f2`) er grøn i alle jobs, inkl. `PHP integration (MySQL)` mod MySQL 8.0.46 (111 tests). Annoteret tag `v0.1.0` → `b4d04f2`. Release-workflowet (første kørsel) er grønt: alle genbrugte CI-jobs og "Package and draft release".
- [x] **Draft-release** "Merch Dashboard 0.1.0" med `merchboard-mvp-0.1.0.zip` (160801 bytes) og `merchboard-mvp-0.1.0.zip.sha256`. Hash verificeret med `sha256sum -c` (`bf540a86…0676`). ZIP'en er byte-identisk med den lokalt byggede pakke fra tagget (rodmappe `merchboard/`, 91 filer, version 0.1.0). Releasen er stadig en draft, og udgivelse sker ved projektejeren.
- [x] **Staging:** Release-ZIP'en er manuelt installeret og testet på `devpage.ccmerch.dk` af projektejeren. Testen er bestået. MySQL/MariaDB-versionen på staging er ikke noteret (åbent spørgsmål 2).
- [x] Audit-retention for v0.1.0 er afklaret: ubegrænset (ADR-029).

### Fase 17 – WooCommerce foundation ✅ (2026-09-28)

- **Lokalt testmiljø (2026-09-26):** LocalWP-sitet Merch Dashboard Local er oprettet, verificeret og udpeget som projektets lokale WordPress/WooCommerce-testmiljø (åbent spørgsmål 9 er lukket). Testdata: se fase 17 nedenfor.
- **Beslutninger:** D1-D6 er lukket i ADR-030 (D1 rettet fra 10.4 til 10.3, fordi 10.4 kræver WordPress 6.8).
- **Udført:** Trin 1 (undersøgelse af skriveveje i WooCommerce 10.3.8), trin 2 (modul-skelet, WooCommerce ≥ 10.3) trin 3 (`ProductCreatorLink`, den autoritative domæneservice) og trin 4 (produktkoblinger på creatorens redigeringsside) er færdige.
- **ADR-031 (2026-09-26, ændret af ADR-033):**
  - `_merchboard_creator_id` er den eneste ejerskabsrelation.
  - Kategori-mapping pr. creator og engangs-backfill med tørkørsel. **Erstattet af ADR-033:** mappingen ligger ikke i creator-meta, og backfill er ikke længere en selvstændig skrivevej.
- **Testdata (2026-09-26):** Syntetisk fixture-datasæt i Merch Dashboard Local (3 creators, 4 kategorier, 10 produkter). Klassifikationen efter ADR-031's model er verificeret med en tørkørsel, der intet skrev. Det var før ADR-033-implementeringen (trin 7-13); verifikationen af den implementerede afstemning på datasættet er udført i trin 12 (2026-09-28; en fuld tørkørsel gav 0 ændringer).
- **ADR-032 (2026-09-26):**
  - Produktkoblingen administreres i Merch Dashboard på creatorens redigeringsside (`admin-post.php`, `merchboard_manage_creators` + `edit_product`, `source: admin`).
  - WooCommerce-produktskærmen er ikke en skrivevej og viser ikke relationen.
  - Produktlistens kolonne og filter er skrivebeskyttede.
  - `product_screen` var forældet og blev fjernet i trin 4.
- **Trin 4:**
  - Afsnittet "Products" på creatorens redigeringsside (WooCommerce-modulet via `merchboard_creators_edit_sections`). Det viser koblede produkter og giver søgning på navn og varenummer via WooCommerce' egen søgning og på produktkategori (kun direkte tilknytning, opretter ingen kobling), valg af flere produkter, et eksplicit afkrydsningsfelt til overtagelse og resultat pr. produkt.
  - Skrivning sker kun gennem `ProductCreatorLink` (`source: admin`); `product_screen` er fjernet.
  - Verificeret mod WooCommerce 10.3.8 i Merch Dashboard Local: tilknytning, samme creator, afvist overtagelse, overtagelse, variant og fjernelse. Audit kommer fra servicen, og produkteditoren har ingen creator-UI. Koblingerne blev fjernet igen bagefter.
- **ADR-033 (2026-09-26; dokumenteret før implementering, implementeret i trin 6-14, se nedenfor):** Kategori-mapping som vedvarende automatisk kobling.
  - Tabellen `merchboard_creator_categories` (migration 4): én creator pr. kategori, teknisk flere kategorier pr. creator.
  - Oprindelse `_merchboard_creator_link_source` (`admin` | `category`); `backfill` udfases.
  - Tilstandsbaseret afstemning via Action Scheduler, udløst af term- og produkt-hooks. Kører som systemarbejde gennem en intern metode i `ProductCreatorLink`.
  - Manuel kobling vinder altid. Remove afvises for kategori-styrede produkter, og "Keep as manual" tilføjes. Tvetydige produkter får ingen kategori-kobling.
  - Ændrer ADR-030 D6, ADR-031 og ADR-032 pkt. 1 og 3. Roadmappen er omlagt til trin 5-15.
  - Kode fra den gamle model (`ProductLinkSource::Backfill`, kommentarer om engangs-backfill og `product_category_id`) er fjernet i trin 8.
- **Trin 5 (2026-09-26):** Skrivebeskyttet kolonne "Creator" og creator-filter i WooCommerce' produktliste (`ProductListCreators`, kun for `merchboard_manage_creators`; læser kun `_merchboard_creator_id`; ingen kategorier, ingen skrivning, ingen audit). `CreatorRepository::all()` er tilføjet til filterets creator-liste. Verificeret skrivebeskyttet mod WooCommerce 10.3.8 i Merch Dashboard Local (kolonne, filter, kombination med kategorifilter og paginering, varianter og uden capability); data var uændret bagefter.
- **Trin 6 (2026-09-26):** Vagter for skriveveje: `ProtectedProductMeta` afviser deny-by-default alle generiske skrivninger af `_merchboard_creator_id` og `_merchboard_creator_link_source` via metadata-API'ets pre-hooks; kun en eksplicit, scoped, engangs-`ProtectedMetaWrite` for ét produkt (brugt af `ProductCreatorLink`, senere af ADR-033's afstemning) slipper igennem. `ProtectedMetaEntryPoints` giver tydelige afvisninger i REST, `variations/generate` og CSV-import og holder felterne ude af duplicate. Verificeret mod WooCommerce 10.3.8 i Merch Dashboard Local i en transaktion, der blev rullet tilbage; data var identiske bagefter.
- **ADR-034 (2026-09-26):** Dokumenterer trin 6's beskyttelse af `_merchboard_creator_id` og `_merchboard_creator_link_source` og ændrer ADR-030 D6 (rå meta-API og WP-CLI er nu blokeret; direkte SQL og kode, der omgår hooks, er stadig udenfor). **Uafklaret:** (A) beskyttelse, når WooCommerce er deaktiveret eller for gammelt (vagten ligger i WooCommerce-modulet); (B) uninstall-mekanismen for de to nøgler, som skal besluttes før trin 13.
- **ADR-035 (2026-09-26, accepteret og implementeret):**
  - (A) er besluttet: mulighed B.
  - `ProtectedProductMeta`, `ProtectedMetaWrite` og `ProtectedMetaPurpose` ligger nu i `MerchBoard\Core\Security`. Core ejer nøglerne (`LINK_KEY`, `SOURCE_KEY`), og `ProductCreatorLink` henviser til dem.
  - `Plugin::register_hooks()` registrerer den ene instans uden om `merchboard_modules`. Loggeren slås først op ved brug (`LazyLogger`). `WooCommerceModule` genbruger instansen og registrerer kun `ProtectedMetaEntryPoints`.
  - Aktiv uden WooCommerce, med for gammel WooCommerce og med en tom `merchboard_modules`. Det er verificeret med unit-tests, integrationstest mod det bootede plugin og en skrivebeskyttet kontrol i Merch Dashboard Local (WooCommerce 10.3.8, én registrering pr. hook).
  - Uninstall (B) blev besluttet særskilt i ADR-036 og er implementeret. ADR-035 tilføjede, at `uninstall.php` ikke kender den registrerede vagt-instans.
- **ADR-036 (2026-09-26, accepteret):** Uninstall (B) er besluttet: mulighed D, et uninstall-vindue i vagten. Kun sletning af de to nøgler, kun når `WP_UNINSTALL_PLUGIN` er Merch Dashboards basename, og kun med opt-in; oprettelse, ændring og omdøbning afvises altid. Ingen adgang til den registrerede instans, ingen fjernelse af hooks, ingen direkte SQL; `Uninstaller` bruger WordPress' meta-API. Logges uden værdier, ingen audit. **Implementeret 2026-09-26:**
  - `Uninstaller` sletter nøglerne med `delete_post_meta_by_key()` før tabeller og opt-in.
  - Vagten tillader kun sletningen i vinduet og logger den på `info` uden værdier.
  - Verificeret med unit-tests og integrationstests: med pluginet indlæst, uden pluginet (separat proces) og under et andet plugins uninstall (separat proces).
  - `uninstall.php` er uændret.
- **Trin 7 (2026-09-26):**
  - Migration 4 opretter `merchboard_creator_categories` (`term_id` som primærnøgle, indeks på `creator_id`, InnoDB). Tabellen er med i `Tables::all()`, så engine-tjek og opt-in-uninstall dækker den.
  - `CreatorCategoryService` og `CreatorCategoryRepository` (WooCommerce-modulet) er den eneste skrivevej for mappingen, med audit (`creator_category_linked`/`creator_category_unlinked`) i samme transaktion.
  - Reglerne: kun eksisterende `product_cat`-terms, ikke standardkategorien; kun eksisterende, aktive creators; én kategori pr. creator i fase 17 (ADR-033); ingen stille flytning; no-ops uden audit.
  - Servicen skriver ingen produktmeta og afstemmer intet (trin 8-10).
  - Verificeret med unit-tests og integrationstests mod MariaDB: schema, opgradering fra version 3, primærnøgle, rigtige taksonomier og rollback.
- **Trin 8 (2026-09-26):**
  - Oprindelsen `_merchboard_creator_link_source` læses (`ProductRecord`) og skrives sammen med koblingen (`ProductStore::write_creator()`): `admin` ved manuelle koblinger, `category` kun fra afstemningen. En kobling uden eller med ukendt oprindelse er manuel.
  - `ProductCreatorLink::apply_category_link()` er den interne skrivevej for afstemningen: systemarbejde uden capability-tjek, kun for eksisterende parent-produkter (ikke trash/auto-draft), aldrig for manuelle eller ugyldige koblinger, kun aktive creators for nye koblinger. Skriver via `ProtectedMetaWrite::for_category_reconciliation()` for netop det produkt og audit (`product_creator_linked`/`unlinked`, `source: category`, `reason`, actor NULL) i samme transaktion.
  - `CreatorCategoryReconciler` afstemmer én kategori (sidevis, kun direkte tilknyttede parent-produkter) eller ét produkt ud fra ALLE produktets direkte kategorier: manuel vinder, tvetydig (flere creators) giver ingen kobling og fjerner en kategori-kobling, inaktiv creator får ingen ny kobling. Returnerer tællinger (`linked`, `moved`, `unlinked`, `unchanged`, `skipped_manual`, `ambiguous`, `skipped_inactive`, `errors`). En fejl i ét produkt logges og tælles; kørslen fortsætter.
  - Ingen hooks, Action Scheduler, cron eller UI; mappings og creators læses kun.
  - Verificeret med unit-tests og integrationstests mod MariaDB med den bootede core-vagt (rigtige transaktioner, audit og rollback).
- **Trin 9 (2026-09-27):**
  - `CategoryReconciliationBatch` afstemmer alle relevante produkter med `CreatorCategoryReconciler`'s regler: `preview()` (tørkørsel) og `execute()`. Ingen parallel ejerskabsmodel; skrivninger går stadig kun gennem `ProductCreatorLink::apply_category_link()`.
  - Kandidater (`ReconciliationCandidateRepository`, én skrivebeskyttet forespørgsel pr. side): parent-produkter (ikke trash/auto-draft) direkte i en mappet `product_cat` eller med en gemt `_merchboard_creator_link_source`. Dermed findes også produkter, der har forladt en kategori, eller hvis mapping er fjernet. Keyset-paginering på id (100 pr. side): intet produkt to gange, ingen uendelig løkke, stabil mens kørslen skriver.
  - Evalueringen er delt: `plan_product()` (`ReconciliationPlan`) bruges af tørkørslen, `reconcile_product()` anvender samme plan.
  - `ReconciliationRunId` (UUID v4, uforanderlig) genereres én gang pr. kørsel og står i hver produkt-audit og i `category_sync_completed`.
  - Tørkørsel: ingen produktmeta, ingen audit, ingen ændring af mappings eller creators; returnerer tællinger og de forventede ændringer (højst 500).
  - Fejlsemantik: et fejlende produkt rulles tilbage alene, logges med `run_id` og tælles under `errors`; kørslen fortsætter og afsluttes med `category_sync_completed` (inkl. fejlantal). Kan en side ikke læses, eller går pagineringen ikke frem, afbrydes kørslen, logges og kastes videre uden `category_sync_completed`; allerede afstemte produkter beholder deres (atomare) resultat, og en ny kørsel samler resten op.
  - Ny anledning `full_sync` (bruger de eksisterende reasons `category_added`/`category_removed`).
  - Verificeret med unit-tests og integrationstests mod MariaDB (rigtig kandidatforespørgsel, core-vagt, transaktioner, audit og rollback).
- **Trin 9b (2026-09-27):** Automatisk afstemning via Action Scheduler. Projektejerens beslutninger: påkrævet valg ved fjernelse af en mapping, begrænset auto-retry og systemet som actor ved sletning af en kategori.
  - `CategoryReconciliationHooks` (WooCommerce-modulet, registreret én gang pr. request): `set_object_terms`/`deleted_term_relationships` for `product_cat` på parent-produkter (kun ved faktisk ændring), `transition_post_status` (fra trash eller auto-draft), `pre_delete_term`/`delete_term` for mappede kategorier, mapping-events fra `CreatorCategoryService` og `merchboard_creator_status_changed` fra `CreatorService` (fyres efter commit). Handlerne skriver aldrig koblinger.
  - `CategoryReconciliationScheduler` sætter jobs i kø (`merchboard_reconcile_product`, `merchboard_reconcile_run`, gruppe `merchboard`). Identiske ventende jobs deduplikeres. Uden Action Scheduler sættes intet i kø, og det logges; der er ingen synkron eller cron-fallback.
  - `CategoryReconciliationJobs` kører et produkt eller én side (100) af en kørsel og sætter næste side i kø med samme `run_id`, markør og tællinger (`CategorySyncPage`). En fejlet side eller et fejlet produkt gentages højst 3 gange med samme payload; en opgivet kørsel skriver ingen `category_sync_completed`.
  - Scopes (`ReconciliationScope`): mapping oprettet og creator genaktiveret afstemmer kategorien; mapping fjernet (`remove_links`) afstemmer kategorien og alle creatorens kategori-koblinger, også på produkter der har forladt kategorien; en slettet kategori får sin mapping fjernet som systemarbejde (`reason: term_deleted`, actor NULL, `trigger_user_id`), og produkterne afstemmes med `term_deleted`.
  - `CreatorCategoryService::unlink()` kræver nu `MappingRemovalChoice`. (I trin 9b blev `keep_as_manual` afvist; trin 10 har leveret det.)
  - Verificeret med unit-tests og integrationstests mod MariaDB (rigtige WordPress-term- og post-API'er, core-vagten, transaktioner, audit og rollback; Action Scheduler er erstattet af en optagende kø, der kører jobs via `do_action_ref_array()`). LocalWP er ikke brugt.
  - **Kendt begrænsning (løst i trin 10):** slettes en mappet kategori, mens WooCommerce-modulet ikke er indlæst, bliver mappingen liggende uden term. Den gør ingen skade på koblinger, men blokerer creatorens ene kategori; oprydning hører til mapping-UI'et (trin 10).
- **Trin 10 (2026-09-27):** Mapping-UI på creatorens redigeringsside (sektionen "Produktkategori" over "Produkter", kun for `merchboard_manage_creators`). Projektejerens beslutninger: "Keep as manual" kører i admin-requesten, og oprydning af en orphaned mapping kræver samme valg som en almindelig fjernelse.
  - **Liste:** kategori, id, creator, mappet-dato og antal udgivne produkter direkte i kategorien (termens egen optælling, ingen N+1). En mapping, hvis kategori er slettet, vises som "Slettet kategori". Den skaber intet ejerskab, fordi intet produkt kan ligge i den.
  - **Oprettelse:** vælg kategori (standardkategorien udelades, kategorier mappet til andre creators er deaktiverede) → tørkørsel af den første afstemning med tællinger for alle otte udfald → eksplicit bekræftelse (`confirm`) → `CreatorCategoryService::link()`, som sætter afstemningen af kategorien i kø (trin 9b). Tørkørslen (`CategoryMappingPreview`) lægger den planlagte mapping oven på de gemte (`HypotheticalMappings` via `MappingLookup`) og bruger den eksisterende reconciler og batch uden at skrive noget. `CreatorCategoryService::check_link()` tjekker reglerne på forhånd.
  - **Fjernelse:** tørkørsel af begge valg (`remove_links`: kategorien og alle creatorens kategori-tilknytninger, også på produkter der har forladt kategorien; `keep_as_manual`: antal tilknytninger, der konverteres) → obligatorisk valg og bekræftelse. Uden valg eller bekræftelse ændres intet.
  - **Keep as manual:** `CategoryMappingRemoval` konverterer gennem `ProductCreatorLink::keep_as_manual()`, som kræver `merchboard_manage_creators` og `edit_product`, beholder creatoren og skriver oprindelsen `admin` via `ProtectedMetaWrite::for_manual_link()`. Audit er `product_creator_linked` med `previous_source: category`, én transaktion pr. produkt. Der konverteres højst 200 pr. kørsel. Mappingen fjernes først, når en frisk skanning ikke finder flere tilknytninger, og intet produkt fejlede; ellers bevares den, og admin ser status og kan køre igen. Det er idempotent.
  - **Orphaned mapping:** `CreatorCategoryService::remove_orphaned()` (admin, samme valg, `reason: term_deleted`) fjerner en mapping, hvis kategori ikke længere findes.
  - Verificeret med unit-tests og integrationstests mod MariaDB (rigtig vagt, transaktioner, audit og rollback). Ingen LocalWP.
- **Trin 11, kolonnen (2026-09-27):** Kolonnen "Produktkategorier" i Merch Dashboard → Creators (`CreatorListCategories`, WooCommerce-modulet).
  - Skrivebeskyttet og kun for `merchboard_manage_creators`, som selve siden.
  - Viser navnene på creatorens mappede kategorier, "—" uden mapping og "Slettet kategori (#id)" for en mapping, hvis kategori ikke findes. Sådan en mapping ryddes ikke op herfra.
  - Én hentning pr. side: alle mappings via `CreatorCategoryRepository::all()` og deres navne med ét `get_terms()`-kald. Antallet af forespørgsler vokser ikke med rækkerne (verificeret i integrationstest).
  - Creators-modulet kender stadig ikke WooCommerce. Listen har fået udvidelsespunkterne `merchboard_creators_list_columns`, `merchboard_creators_list_items` og `merchboard_creators_list_column`, i samme stil som `merchboard_creators_edit_sections`.
  - Ingen ny menu, capability, REST-route eller frontend.
- **Trin 12a (2026-09-27; i commits og tidligere noter kaldt trin 12):** Oprindelse og "Keep as manual" i creatorens produktafsnit.
  - Kolonnen "Oprindelse" viser "Manuel" (`admin`, eller uden eller med ukendt oprindelse) eller "Produktkategori".
  - Ved en kategori-tilknytning nævnes produktets kategorier, der er mappet til creatoren. `CategoryLinkStatus` bruger den eksisterende reconciler med forudindlæste mappings (`PreloadedMappings`, én forespørgsel) og ét `get_terms()` til at vise, om afstemningen vil fjerne eller flytte tilknytningen. UI'et afgør det ikke selv, og kategorien vises aldrig som ejer. Visningen skriver intet og sætter intet i kø.
  - "Keep as manual" findes kun på kategori-tilknytninger til creatoren. Handlingen er en admin-post-handling (`merchboard_keep_creator_product_manual`) med nonce bundet til creatoren, eksplicit bekræftelse (`confirm`) og kontrol af, at produktet er tilknyttet creatoren. Den kalder `ProductCreatorLink::keep_as_manual()`: `merchboard_manage_creators` + `edit_product`, samme creator, oprindelsen `admin`, audit `product_creator_linked` med `previous_source: category` og admin som actor, i én transaktion. Handlingen er idempotent.
  - Også en tilknytning, som afstemningen vil fjerne eller flytte, kan beholdes som manuel. Det er et eksplicit admin-valg (ADR-033 pkt. 4), og UI'et viser afstemningens vurdering først.
  - Ingen ny menu, capability, REST-route, AJAX-handling eller creator-adgang.
- **Trin 13a, Remove (2026-09-27; tidligere kaldt trin 13, Remove):** ADR-033 pkt. 5 håndhæves i servicen.
  - `ProductCreatorLink::unlink()` (den manuelle vej) afviser en kategori-styret tilknytning med `category_managed`, før noget skrives: ingen meta-, audit- eller jobændring.
  - Hvad requesten ellers indeholder, er ligegyldigt: den gemte oprindelse afgør det.
  - Produktafsnittet viser ingen Remove på kategori-styrede tilknytninger, men "Keep as manual" og en kort forklaring. Efter "Keep as manual" kan tilknytningen fjernes som før.
  - Manuelle tilknytninger (`admin`, uden eller med ukendt oprindelse) fjernes uændret.
  - Afstemningen (`apply_category_link()`), fjernelse af mappings og "Keep as manual" er separate veje og uændrede.
  - Takeover via "Link" (`replace_existing`) er fortsat tilladt og giver en manuel tilknytning (ADR-033 pkt. 3).
- **Trin 13, uninstall-verifikation (2026-09-27):** ADR-036 er verificeret med integrationstests mod det bootede plugin, uninstall.php og separate PHP-processer. Ingen produktionskode er ændret.
  - Opt-in: begge nøgler slettes i alle stavemåder på produkter og varianter, anden meta bevares.
  - Opt-out og en forfalsket opt-in-værdi: intet slettes.
  - Manglende `WP_UNINSTALL_PLUGIN` (ny, i egen proces) og et andet plugins uninstall: intet slettes, heller ikke med opt-in.
  - I vinduet afvises add, update og rename, og kun godkendte `ProtectedMetaWrite` (manuel og kategori) må skrive.
  - Uninstall sletter via meta-API'et (`delete_post_metadata` ses for begge nøgler), og ingen hook fjernes.
  - Efter uninstall er opt-in væk, så vinduet er lukket igen, selvom konstanten stadig er defineret: ingen permanent bypass.
  - Gentagelse uden nøgler giver ingen fejl eller blokeringer.
  - Kun beskyttede sletninger logges, med nøgle men uden værdi.
  - Samtidig er en rækkefølgeafhængig test i trin 11 rettet (`CreatorListCategoriesTest`: den første rendering i en proces laver engangsarbejde, så testen varmer nu op, før den måler).
- **ADR-033, værktøj til fuld afstemning (2026-09-27):** "Category reconciliation" på Creators-siden (`action=category-sync`, `CategorySyncScreen`/`CategorySyncActions`).
  - Kun `merchboard_manage_creators`; intet nyt menupunkt, ingen ny capability, kun `admin-post.php` med nonce (ingen AJAX, REST eller `nopriv`).
  - Tørkørsel via `CategoryReconciliationBatch::preview()` (tællinger, forventede ændringer og nu også "needs attention"-poster, højst 500) uden skrivninger, audit eller jobs.
  - Bekræftelse: afkrydsning + fingeraftryk (`CategorySyncReport::fingerprint()`). Handleren kører en ny tørkørsel; afviger den, starter intet (`preview_outdated`), og den nye tørkørsel vises.
  - Kørsel: `CategoryReconciliationScheduler::run()` med fuldt scope og `full_sync`, dvs. den eksisterende Action Scheduler-kæde med `run_page()`, dedup og begrænset retry. `execute()` (synkron) bruges ikke fra admin. `run_id` og resumé står i audit-posten `category_sync_completed`.
  - "Needs attention": tvetydige produkter, produkter hvis eneste mappede creator er inaktiv, og fejl, med de mappede kategorier. Beregnes pr. tørkørsel; ingen ny persistent tilstand.
  - Nye udvidelsespunkter på Creators-siden: `merchboard_creators_list_tools` og `merchboard_creators_view_<action>` (efter capability-tjekket).
- **ADR-033, manuelle afvigelser i "Needs attention" (2026-09-27):** ADR-033 pkt. 3 og 8 og scenarietabellens første række ("Konflikt vises, hvis den afviger") er nu implementeret.
  - En manuel kobling (`admin`, uden eller med ukendt oprindelse, eller ugyldig) afviger, når produktets direkte kategorier er mappet til: én anden, aktiv creator ("manual_other_creator"); én anden, inaktiv creator ("manual_inactive_creator"); eller to eller flere creators ("manual_ambiguous"). Ingen mappet creator, eller kun den manuelt koblede (også inaktiv), er ingen afvigelse.
  - `CreatorCategoryReconciler::plan_product()` (kun tørkørsel) klassificerer med de samme mappede creators som reglerne (`ManualLinkConflict` på `ReconciliationPlan`); `reconcile_product()` er uændret og laver ingen ekstra læsninger. Udfaldet er fortsat `skipped_manual`, og der planlægges ingen ændring.
  - `CategoryReconciliationBatch::preview()` lægger afvigelsen i den eksisterende `attention`-liste med `conflict`, `creator_id` og `mapped_creator_ids`; `CategorySyncReport::fingerprint()` omfatter den, så en ændret afvigelse gør en tørkørsel forældet.
  - Visningen har kolonnen "Current creator" ("Manual" ved en manuel afvigelse). Creatornavne læses højst én gang pr. visning.
  - Ingen skrivning, audit, job eller `ProtectedMetaWrite`.
- **Trin 14, audit-log-labels (2026-09-27):** `AuditLogFormatter` gør produkt- og kategori-hændelsernes context læsbar; `AuditLogListTable` slår produkter og produktkategorier op i én forespørgsel hver pr. side (`AuditContextLabels`), brugere inkl. `trigger_user_id` som før i én forespørgsel og creators pr. unik creator.
  - Produkt/kategori: "Navn (#ID)", "#ID" når de er slettet; produktlink kun med `edit_product`, ingen kategorilinks.
  - `run_id` vises forkortet (8 tegn) med fuldt id som `title`; optællingerne fra `category_sync_completed` som én linje i afstemningens rækkefølge.
  - Ukendte koder vises escaped som de er. Audit-context og -schema er uændrede, og siden er fortsat read-only.
- **Afslutning:** efter trin 14 manglede trin 15 (i18n/docs/slutverifikation) og trin 12 (Local-verifikation); begge er udført 2026-09-28 (nedenfor).
- **Trin 12, Local-verifikation (2026-09-28):** udført med projektejerens godkendelse mod Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) på plugin-versionen `983ceed`. Metode: WP-CLI i sitets eget miljø og HTTP mod webserveren, kun midlertidige, syntetiske objekter, Action Scheduler-jobs kørt med Action Schedulers egen behandling og fuld oprydning bagefter (snapshot før og efter var ens, bortset fra de append-only audit-records og Action Schedulers historik over færdige jobs).
  - Bestået: fixturens klassifikation (fuld tørkørsel med 0 ændringer), creator-login og dashboard, produktkoblinger og oprindelse, kategori-mapping og automatisk afstemning, manuel-vinder og `manual_other_creator`, Keep as manual og Remove-blokering, produktlistens kolonne og filter, klassisk produkteditor (også en gemning), quick og bulk edit, CSV-import, REST, duplicate, kategorisletning, vagten for beskyttet meta, `/me` uden vilkårligt creator-ID, ingen kunde-PII for creators og audit-log-labels.
  - Ikke manuelt verificeret: blok-produkteditorens UI (kun indirekte via WooCommerce REST, som blev verificeret) og "Pluginet virker stadig uden WooCommerce" (ikke kørt i Local; dækket af automatiske tests).
  - Observeret og dokumenteret (ADR-033-modellen, ingen fejl): efter Keep as manual og Remove forbliver produktet i den mappede kategori, så en senere kategori-trigger eller fuld afstemning kan give det en kategori-kobling igen.
- **Trin 15 (2026-09-28):** dokumentationen er gennemgået (15a, `983ceed`), i18n-kontrollen giver ingen diff, den fulde suite er grøn, og CI er grøn på `983ceed`. Den afsluttende dokumentation for trin 12 skal pushes med grøn CI.

### Fase 18 – Sales ledger ✅ (2026-10-01)

- **Trin 1 (2026-09-28):** beslutningsrunde. ADR-037 fastlægger forretningsreglerne (omsætning efter rabatter ekskl. moms, fragt og gebyrer fra WooCommerce CRUD; append-only ledger; fortegn; central, auditeret og kun fremadrettet statusindstilling; synkron registrering og asynkron backfill med dry-run; ingen fordeling af refunds uden ordrelinjer; papirkurv ændrer intet, permanent sletning modposterer; ingen audit pr. ledger-række; opt-in-uninstall; afstemning senere). DATABASE, WOOCOMMERCE, ROADMAP og ARCHITECTURE er opdateret. Kun dokumentation.
- **Trin 2 ✅ (2026-09-28), første runde:** read-only kildekodeanalyse af WooCommerce 10.3.8 (sitet kørte ikke; runtime-indstillinger ikke verificeret) og retningsbeslutningerne i ADR-038: ledger-invariant (balancen følger WooCommerce' netto efter refunds, når ordren er tællende, ellers 0), nye salgscyklusser med den resterende netto-balance, lukning uden 0/0-række, live-registrering af ordrer oprettet i tællende status, append-only korrektioner ved sletning af refunds og ændrede ordrelinjer, `date_paid` ved backfill (ikke `date_completed` universelt), refunds på ikke-tællende ordrer mod tidligere cyklusser, vedvarende fejlmarkør uden automatisk retry, `item_name`-snapshot med privacy-forbehold, og `merchboard_sale_recorded` udskudt. Intet er implementeret.
- **Trin 2, afklaring og verifikation (2026-09-28):** read-only discovery af WooCommerce 10.3.8 og verifikation på projektets MariaDB 10.11.19-testdatabase (`@@in_transaction`, `GET_LOCK()` og transaktioner, `wpdb`-genforbindelse) samt af hook-rækkefølgen ved sletning af ordrer og refunds og HPOS' gemning efter meta-ændringer. Besluttet i ADR-038's supplement: `correction` med `correction_reason` (positiv eller negativ, supplerer ADR-037's fortegn), tilstandsbaseret synkronisering pr. ordre, append-only `merchboard_sales_cycles`, cyklus 1 som brutto + refunds (bevidst asymmetri mod senere cyklusser med resterende netto), korrektionstyper, `event_key` med `UNIQUE`, lås + kort transaktion, `occurred_at`-regler, fejlmarkøren `_merchboard_ledger_failure` med re-entrancy-vagt, triggere og den accepterede HPOS/REST-begrænsning ved sletning af refunds. **Skemaet er design-låst** (ikke implementeret).
- **Resterende OPEN efter trin 2 (ikke kritiske for skemaet):** `@@in_transaction` på MySQL 8.0 og låsens timeout. Afklaret i trin 3: timeout 5 sekunder; `@@in_transaction` bruges ikke. Vagten mod en fremmed transaktion på samme forbindelse var derefter OPEN; den blev lukket 2026-09-28 som dokumenteret restrisiko uden vagt (ADR-038, B4).
- **Trin 3 ✅ (2026-09-28):** Migration 5 (schema-version 5) opretter `merchboard_sales` og `merchboard_sales_cycles` jf. DATABASE.md; begge er med i `Tables::all()` (engine-tjek og opt-in-uninstall). `SalesRepository` gemmer og læser ledger- og cyklusrækker under en navngiven ordrelås (`GET_LOCK()`, timeout 5 s) og i én transaktion pr. skrivning; en `event_key`- eller cyklus-dublet er en registreret no-op, andre fejl giver `DatabaseException`. Ingen recorder, hooks, fejlmarkør eller backfill endnu. Integrationstests grønne på MariaDB 10.11.19 (203 tests, heraf 18 for repositoryet, inkl. lås med ekstra forbindelse, samtidige processer og rollback). CI er grøn på MySQL 8.0.46 (commit `602cd50`).
- **Forbindelsessikkerhed (fund i trin 3):** `wpdb` genforbinder stille efter en tabt forbindelse (fejl 2006) og gentager sætningen i en ny session i autocommit. Låsen og transaktionen er da tabt, og uden beskyttelse ville en INSERT blive gemt uden for den oprindelige transaktion (påvist med `KILL` i en test). Repositoryet betinger derfor hver INSERT af låsens forbindelse (`INSERT … SELECT … WHERE CONNECTION_ID() = …`), så intet skrives i en ny session, og kontrollerer forbindelse og låsejer før og efter COMMIT (ADR-038 pkt. 18, fund B). `@@in_transaction` bruges ikke længere.
- **SQLite/Playground:** sales ledger understøttes ikke (se Technical debt).
- **Designbeslutninger for recorderen (2026-09-28):** B1 (1/10000-heltal), B2/B3 (creator-reglen), B4 (ingen vagt mod fremmed transaktion, dokumenteret restrisiko; `@@in_transaction` findes ikke på MySQL 8.0.46 ifølge en midlertidig CI-probe), B5 afvist (ingen `shutdown`-batching), B6 (sletning af refunds med et kendt slettet refund-ID, `deleted_post`), B7 (fejlkoder) og den midlertidige liste af tællende statusser (`processing`, `completed`). Se ADR-038.
- **Trin 4 ✅ (2026-09-29, commit `f1bf888`, CI grøn):** Ren planlægningslogik (`SalesPlanner`, input-snapshots, `SalesAmount`, `SalesPlanResult`) uden database, hooks eller fejlmarkør; 57 unit-tests grønne. To fortolkninger er normative for trin 5: en åben cyklus med balance 0 lukkes ikke af sig selv, og cyklus 1 kan åbnes ved balance 0 (ADR-038, statusnote 2026-09-29).
- **Trin 5, beslutninger (2026-09-29):** Q1–Q8 er dokumenteret i ADR-038 (refund-hooks, `SalesConnectionChangedException`, uninstall af markøren via CRUD, teststrategi med LocalWP i trin 8, sletningsvagt, ugyldige værdier, andre ordrer og papirkurv). Q7 er præciseret: et indlejret kald for en anden ordre, som repositoryets eller transaktionens beskyttelse afviser, giver fejlmarkør og log på den ordre; transaktionsarkitekturen ændres ikke. Intet implementeret.
- **Trin 5 ✅ (2026-09-29, commit `366714c`, CI grøn inkl. MySQL 8.0.46):** WooCommerce-synkronisering pr. ordre (`SalesSynchronizer`, `WooCommerceOrderSnapshotReader`, `WooCommerceAmount`, `CountedOrderStatuses`), hooks (`SalesLedgerHooks`: `woocommerce_after_order_object_save`, `woocommerce_before_delete_order`, `before_delete_post`, `deleted_post` for refunds og `woocommerce_refund_deleted`), fejlmarkøren `_merchboard_ledger_failure` via WooCommerce CRUD med undertrykt HPOS-gemning, `SalesConnectionChangedException` og uninstall af markøren (legacy via meta-API, HPOS via CRUD). Unit-tests og integrationstests på MariaDB grønne (215 integrationstests). Q4: runtime-verificeret 2026-09-29 i Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) med syntetiske data og scriptede WP-CLI-scenarier: 25/25 checks i HPOS og 25/25 i legacy. Verificeret: oprettelse i `processing`, statusskift, idempotens, delvis og fuld refund via `wc_create_refund()`, sletning af refunds (admin-vej, `deleted_post` i legacy, uden hook under HPOS med korrektion ved næste gemning), den forældede refund-cache i legacy, papirkurv, gendannelse og permanent sletning, fejlmarkøren uden rekursion og uninstall-oprydningen. Q7-begrænsningen er verificeret i integrationssuiten. Efter verifikationen er uninstall-forespørgslen rettet til `meta_key` + `meta_compare => EXISTS` (legacy ignorerer `meta_query`); valideret med unit-test og mutationstest. Sitet er tilbage i den oprindelige konfiguration (HPOS aktiv, kompatibilitetstilstand fra), og de syntetiske testdata er fjernet; tilbage er kun append-only audit-poster og den inaktive test-creator "MB-Q4 Test Creator" (creators kan ikke slettes). Seneste lokale resultater: PHPUnit 1092, Jest 136, integration på MariaDB 215. **MySQL 8 verificeres i CI efter push.**
- **Trin 6, beslutninger (2026-09-29):** S1–S14 i ADR-038 for indstillingen `counted_order_statuses`: i `merchboard_settings`, service og UI i WooCommerce-modulet via det nye udvidelsespunkt `merchboard_settings_sections`, capability `merchboard_manage_settings`, alle registrerede statusser undtagen `pending`, `failed`, `cancelled`, `refunded`, `checkout-draft` og `trash`, ingen tom liste, standard `processing` + `completed`, ikke-registrerede statusser bevares og markeres, afvisningsliste og fallback også ved læsning, og audit med lister. "Kun fremadrettet" betyder synkroniseringer efter ændringen (også af eksisterende ordrer), uden backfill. Ikke implementeret.
- **Trin 6, implementering (2026-09-30):** indstillingen er implementeret efter S1–S14 (`CountedOrderStatuses` læser indstillingen, `CountedOrderStatusSettings`, `SalesLedgerSettingsSection`/`SalesLedgerSettingsActions`, udvidelsespunktet `merchboard_settings_sections`, listevisning i audit-loggen). Lint, PHPUnit, Jest og integrationstests (MariaDB 10.11.19) er grønne. Statusreglen er præciseret 2026-09-30 (`[a-z0-9_-]`, højst 17 tegn uden `wc-`, registrerede nøgler kræver `wc-`, ikke-understøttede statusser vises med årsag; ADR-038).
- **Trin 6 ✅ (2026-09-30, commit `906dc51`, pushet, CI grøn inkl. MySQL 8.0.46, run `36754285160`):** runtime-verificeret i Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) med syntetiske data: 41/41 checks i HPOS og 41/41 i legacy (sektionens placering, standardvalg, afvisningsliste, underscore-status, "Not supported", gemning med præcis én audit, ingen falsk audit ved samme mængde, tom liste afvist, ingen genberegning eller backfill ved ændring, og at en ordre vurderes efter den nye liste ved sin næste synkronisering). Action Scheduler-job 164 (afstemning af det slettede testprodukt) er efterkontrolleret som `complete` uden nye audit- eller dataændringer, og ingen `merchboard`-jobs er efterladt. Tilbage er 8 append-only audit-records og Action Schedulers historik over færdige jobs (ADR-038, statusnote "trin 6 afsluttet"). Automatisk: PHPUnit 1183, Jest 136/136, integration 223, lint og `git diff --check` grønne.
- **Trin 7, beslutninger (2026-09-30):** D1–D6 i ADR-038 (statusnote "ROADMAP trin 7"): kun ordrer uden ledger-historik, udvælgelse via `wc_get_orders()` med offset-paginering, dry-run med kun tællinger og uden skrivninger, låse eller audit, en separat backfill-indgang (`SalesSync` uændret), audit-action `sales_backfill_completed` og WP-CLI som trigger for Action Scheduler med én kørsel ad gangen og uden automatisk retry. Præcisering af D6: en fejlet side genoptages eksplicit fra det bevarede `failed` job; en kørsel afbrudt ved deaktivering eller uninstall garanteres ikke at kunne genoptages efter Action Schedulers oprydning og startes i stedet forfra (idempotent).
- **Trin 7 ✅ (2026-09-30; commit `00fb066`, pushet, CI grøn inkl. MySQL 8.0.46, run `36887796803`):** backfill (`SalesBackfill`, `SalesBackfillRun`/`SalesBackfillTally`, `WooCommerceBackfillOrders`, `SalesBackfillScheduler`/`SalesBackfillJobs`, `SalesSynchronizer::backfill()`/`preview()` via `SalesBackfillSync`, WP-CLI `wp merchboard sales-backfill` med `dry-run`, `start`, `status`, `resume` og `--batch-size`, audit-action `sales_backfill_completed`, annullering af ventende backfill-jobs ved deaktivering og uninstall via `Core\Lifecycle\ScheduledJobs`). Lint, PHPUnit, Jest og integrationstests (MariaDB 10.11.19) er grønne. runtime-verificeret i Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) med syntetiske data i HPOS og legacy: dry-run uden skrivninger, første kørsel side for side (cyklus 1 med `date_paid` og refundens dato), ordren med historik uændret, ikke-tællende og creator-løse ordrer uden rækker, fejlmarkør og teknisk log ved en ordrefejl, en fejlet side genoptaget fra sin cursor, ét run ad gangen, resumé i audit-loggen, idempotent anden kørsel, annullering ved deaktivering med genstart forfra efter Action Schedulers oprydning og ingen efterladte backfill-jobs. Tilbage i sitet er append-only audit-records og Action Schedulers historik over færdige og fejlede testjobs.
- **Trin 8 ✅ (2026-10-01):** runtime-regression på `00fb066` i Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) med syntetiske data og projektejerens godkendelse, i HPOS og legacy: alle Q4-scenarier fra trin 5 (refunds via `wc_create_refund()`, refund-sletning via admin-vejen med og uden forudindlæst refund-liste og uden hook, papirkurv, gendannelse, permanent sletning, fejlmarkørens livscyklus og teknisk log) og et samspilsscenarie (en ordre registreret af backfillen, derefter live refund, ny backfill uden ændring, refund-sletning, papirkurv og gendannelse, permanent sletning) bestod. Afvigelser: refund-sletning via admin er verificeret som `delete()` + `woocommerce_refund_deleted` (som `WC_AJAX::delete_refund()`), ikke via HTTP-AJAX; den forældede refund-cache er en legacy-adfærd, som HPOS-kørslen ikke tester reelt. Oprydning: 0 ordrer, 0 ledger- og cyklusrækker, 0 markører, testprodukterne slettet, testcreatoren inaktiv, HPOS slået til igen; append-only audit-records og Action Schedulers historik er bevaret, og to ventende `merchboard_reconcile_product`-jobs for slettede testprodukter er harmløse no-ops (ADR-038, statusnote "trin 8 afsluttet").
- **Trin 9 ✅ (2026-10-01):** dokumentationen er gennemgået og konsistent med ADR-037 og ADR-038, i18n-kontrollen gav ingen utilsigtet diff, og den fulde suite er grøn; Done-kriteriet er opfyldt (ADR-038, statusnote "fase 18 afsluttet"). Commit, push og grøn CI afslutter trinnet.
- **Afsluttet:** trin 9 er committet og pushet som `aa7f8ca` med grøn CI; fase 19 fulgte efter projektejerens godkendelse.

### Fase 19 – Products og Orders i dashboard ✅ (2026-10-06)

- **Beslutninger (2026-10-01):** ADR-039 fastlægger P1–P12: Orders bygges på sales ledgeren med creator-filter i SQL, én række pr. ordrelinje med saldo, `refunded` og `counted` (P2), status og ordrenummer live fra WooCommerce med "Trashed" og "Deleted" (P4), kun produkter med status `publish` og `private` og den aktive pris med `tax: "store_setting"` (P7), billeder kun fra samme origin og ingen CSP-ændring (P8), ingen beløb og ingen caching. Privacy er bekræftet af virksomheden 2026-10-01: intet land og ingen øvrige kundeoplysninger; det aktuelle produktnavn, ellers `item_name` for et slettet produkt. Et muligt ekstra checkoutfelt er et åbent designpunkt uden for ADR-039.
- **Trin 1 ✅ (2026-10-01; commit `0f2f02c`, CI grøn):** REST-paginering: `RestController::pagination_args()` (`page` ≥ 1, standard 1; `per_page` 1-100, standard 20; ugyldige værdier giver 400 `rest_invalid_param`) og `paginated()` (rent JSON-array, `X-WP-Total`, `X-WP-TotalPages`, 0 sider ved total 0, 200 med `[]` efter sidste side) samt `Core\Http\Pagination`. Konventionen er dokumenteret i API.md. Lint, PHPUnit (1261), Jest (136) og integrationstests (246, MariaDB 10.11.19) er grønne, og `git diff --check` er ren.
- **Trin 2 ✅ (2026-10-01; commit `3c3bef6`, CI grøn):** `GET /me/products`: read-model `CreatorProducts` (publish og private, præcis én koblingsrække lig creator'ens ID, sorteret efter navn og ID) og `WooCommerceProductDetails` via CRUD (aktiv pris som strenge med `tax: "store_setting"`, lagerstatus, thumbnail med samme origin). Registreres kun med WooCommerce.
- **Trin 3 ✅ (2026-10-01; commit `98db3b5`, CI grøn):** read-model `SalesOrderLines` på sales ledgeren (creator-filter i SQL, én række pr. ordrelinje, saldo, `refunded` og `counted` efter P2, første salgsdato). Målt med `EXPLAIN` (O1): ingen indeks eller migration nødvendig.
- **Trin 4 ✅ (2026-10-01; commit `c4a7bd2`, CI grøn):** `GET /me/orders` med `WooCommerceOrderLineEnricher` (ét opslag pr. ordre og pr. produkt; status, ordrenummer, `trashed`/`deleted`, produktnavn med `item_name`-fallback). Rettet en testforurening i trin 3's unit-test.
- **Trin 5 ✅ (2026-10-01; commit `25e1a53`, CI grøn):** frontend-liste-fundament (`requestList()`, `usePagedApi`, `Table`, `Pagination`).
- **Trin 6 ✅ (2026-10-01; commit `c0b34af`, CI grøn):** Products-sektionen og server-registrering af sektionen (`DashboardSectionRegistration`).
- **Trin 7 ✅ (2026-10-01; commit `ac94f68`, CI grøn):** Orders-sektionen (tekstbadges for refunderet/tæller ikke, dato via `Intl.DateTimeFormat`).
- **Trin 8 ✅ (2026-10-06; commit `65e5540`, CI grøn):** runtime-verifikation i Merch Dashboard Local med HPOS og syntetiske data: 42 checks bestået. Begrænsninger: intet browserværktøj (UI'et er ikke klikket igennem; dækket af Jest og HTTP-tjek af shellen), legacy-ordrelager ikke testet (et skift ville kræve ændring af en eksisterende ordre), Local kører MariaDB 10.11.18.
- **Trin 9 ✅ (2026-10-06):** i18n (38 nye strenge oversat til dansk), opdaterede docs (FRONTEND, WOOCOMMERCE, SECURITY, TESTING, feature-doc, CHANGELOG, åbent spørgsmål 6 lukket), fuld suite grøn og en kort læsende sanity-check i Local. Commit, push og grøn CI afslutter fasen.

### Fase 20 – Sales & statistics ✅ (2026-10-07; performancekravet er åbent)

- **Trin 1 ✅ (2026-10-06, lokalt):** beslutninger i ADR-040 (KPI-semantik, perioder, valuta, caching, `/me/sales`, admin Sales, terminologi, ydelsesmål) og ADR-041 (grafer uden tredjeparts-bibliotek).
- **Trin 2 ✅ (2026-10-06, lokalt, reviewed):** `SalesStatistics` read-model på `merchboard_sales` (`LedgerSalesStatistics`, `SalesPeriods`); målt på fase 19-datasættet (et år dagligt + produkter: p95 ca. 27 ms på MariaDB 10.11), intet nyt indeks.
- **Trin 3 ✅ (2026-10-06, lokalt, reviewed):** `GET /me/sales` (`MeSalesController`, `SalesQuery`, `SalesReport`, `WooCommerceSalesProductNames`); kontrakten står i API.md.
- **Trin 4 ✅ (2026-10-06, lokalt, reviewed):** `SalesCache` (object cache, gruppe `merchboard_sales`, 15 minutter, generation pr. creator som tilfældigt token) og `CachedSalesReports` omkring `/me/sales`; invalidering i `SalesRepository::write()` efter COMMIT for creators med indsatte rækker. Ingen transients, ingen migration, ingen offentlig hook.
- **Trin 5 ✅ (2026-10-06, lokalt, reviewed):** Overview-KPI'erne "Nettosalg (ekskl. moms)", enheder og ordrer pr. valuta kommer fra `GET /me/sales` uden parametre (standardperioden: 30 kalenderdage inkl. i dag) gennem samme `CachedSalesReports`/`SalesReport` og cache-post; intet `/me/overview`, ingen separat KPI-forespørgsel. Projektejerens valg (2026-10-06): browseren kalder det eksisterende `/me/sales` (ADR-040 pkt. 12) frem for KPI-data i bootstrap.
- **Trin 6 ✅ (2026-10-07, lokalt, reviewed):** Sales-sektionen (`sales`, kun med WooCommerce): periode og interval, nøgletal, egen SVG-søjlegraf (BigInt-skalering, ingen chart-bibliotek) og altid en semantisk tabel pr. valuta, alt fra `GET /me/sales`. Produktopdelingen vises ikke endnu.
- **Trin 7 ✅ (2026-10-07, lokalt, reviewed):** admin-sektionen "Sales" på creatorens redigeringsside (`CreatorSalesSection`, WooCommerce-modulet): standardperioden på 30 dage med nettosalg, enheder og ordrer pr. valuta og den daglige serie som tabel, via samme `SalesReports`/cache som `/me/sales` (intet HTTP, intet admin-REST). Projektejerens beslutning 2026-10-07 (ADR-040 statusnote): ingen månedstotaler og ingen produktopdeling i trin 7.
- **Trin 8 ✅ (2026-10-07, lokalt; konklusion B):** benchmark på MariaDB 10.11.19 (MySQL 8.0 ikke lokalt verificeret) med et syntetisk datasæt på 176.735 rækker. ADR-040's p95 < 200 ms uden cache er opfyldt for den mellemstore (cirka 2.300 rækker/år: 15 ms) og den lille creator og for 30-dagesvisningen (38 ms), men ikke for den store creator (80.511 rækker/år) et år dagligt (392 ms) eller månedligt (348 ms). Et dækkende indeks gav i et eksperiment 213 ms. Beslutningsanalyse 8b (færre ledger-scans med `WITH ROLLUP`, byte-identiske rapporter): 320 ms med eksisterende indeks og 210–226 ms med dækkende indeks, altså stadig over kravet. Anbefaling: fastsæt en forventet produktionsvolumen (kravet holder op til cirka 40.000 rækker pr. creator pr. år) eller beslut et dagsaggregat. Ingen produktionskode, indeks eller migration er ændret; detaljer i ROADMAP. **Afklaring 8c:** repoet har intet dokumenteret volumenmål pr. creator (ADR-040 pkt. 15), så p95-kravet kan ikke erklæres opfyldt; det står åbent (åbent spørgsmål 11). Målt teknisk kapacitet: cirka 40.000 ledger-rækker pr. creator pr. år ved et års dagligt; 30-dagesvisningen er under 40 ms selv for den store creator. Benchmark og 8b-eksperiment er bevaret som opt-in fixtures.
- **Trin 9 ✅ (2026-10-07, lokalt, med projektejerens godkendelse):** runtime-verifikation i Merch Dashboard Local (WordPress 7.1.3, WooCommerce 11.1.2, PHP 8.2.29, MariaDB 10.11.18, HPOS til, sitets tidszone UTC, dansk): PASS, 53 checks (`/me/sales`, cache og invalidering, admin Sales, fase 18/19-integritet og shellen over HTTP), syntetiske MB-T20-data, fuld oprydning. Ingen browser; WooCommerce ikke deaktiveret på sitet. Detaljer i ROADMAP. Performancekravet er fortsat åbent (åbent spørgsmål 11).
- **Note (ikke en del af sales-beslutningen):** den lokale integrationssuite tog 269 sekunder uden Composer-timeout; med Composers standard-timeout på 300 sekunder blev en tidligere kørsel afbrudt ved test 386/395 uden testfejl. Ikke optimeret; kan sættes med `COMPOSER_PROCESS_TIMEOUT=0` lokalt.
- **Trin 10 ✅ (2026-10-07):** final review og dokumentation (CHANGELOG, MODULES, feature-doc, DEVELOPMENT); fuld suite grøn. Fase 20 committes, pushes og CI-verificeres samlet (alle trin 1–10 i ét commit, efter projektejerens anvisning).
- **Status:** fasen er funktionelt færdig og testet. ADR-040's krav om p95 < 200 ms uden cache er ikke erklæret opfyldt (intet repo-dokumenteret volumenmål; åbent spørgsmål 11). Benchmarkresultaterne fra trin 8/8b/8c står i ROADMAP og er ikke et bestået ydelseskrav. Ligger et fremtidigt volumenmål over den målte kapacitet (cirka 40.000 ledger-rækker pr. creator pr. år), kræves en særskilt arkitekturbeslutning.

## In progress

### Fase 55 – Samlinger af designs (ADR-120, udgivet i 2.5.0) ✅ lukket af projektejeren 2026-12-08

Projektejeren har lukket fasen som testet og færdig, og fase 24 som løst i senere faser (se [COMPLETED-PHASES.md](COMPLETED-PHASES.md)). Punkterne nedenfor er historik.

- [x] Trin 55.1–55.8: læser, regler i de eksisterende funktioner, gave og giveaway, schema 53, anmodninger, kladde og udgivelse, ruter, fane, notifikationer og dashboard.
- [x] Trin 55.8a: frit valg på en samling (schema 54), som gave og giveaway.
- [ ] Trin 55.9 (udsat af projektejeren 2026-11-22): andet uafhængigt review, runtime-test på Local og testpakke 2.4.0. Rettelserne og frit valg er derfor ikke reviewet, og fasen er ikke runtime-testet.
- [ ] Trin 55.10: projektejerens test på stg med det rigtige plugin. Kurv, kasse, tema og rigtige produktgem er ikke afprøvet før den.
- `v2.3.0` (fase 52–54) er tagget 2026-11-22 på d93bf6a. Rettelser til 2.3.x laves fra tagget.

### Fase 56 – Kliparts til udvalgte produkter med farvedele (ADR-121, version 2.5.0 foreslået)

- [x] Trin 56.1: plan godkendt 2026-11-22 og ADR-121.
- [x] Trin 56.2: bagningen (1668675), endnu ikke i brug.
- [x] Trin 56.3: farvning, gradient, lås og sammenligning (6d3b236), endnu ikke i brug og ikke set i en browser.
- [x] Trin 56.4: printfil og tråde låst med tests, og resolveren uden ændret adfærd (3af8769).
- [x] Trin 56.5: schema 55, bekræftet på Local (c435a82).
- [x] Trin 56.6: klipartens definition og repository (a924af5), endnu ikke i brug.
- [x] Trin 56.7: reglerne ved gem, kopi og filadgang (c60dc3b).
- [x] Trin 56.8: farvevalg, størrelse og lås på serveren (5ff649b).
- [x] Trin 56.9: bevarede kliparts i API og editor (109d15b).
- [x] Trin 56.10: kliparts fjernes i stedet for at slettes (b05df5e).
- [x] Trin 56.11: farvevælger, lås og bibliotek pr. produkt i designeren (0c50dfe).
- [x] Trin 56.12: kliparts på broderede sider med låste tråde (57f0b70).
- [x] Trin 56.13: upload af kliparts med dele fra PSD (c1a6061).
- [x] Trin 56.14: kliparts på indsendte design i godkendelsen (a003113).
- [x] Trin 56.15: review, runtime-test og version 2.5.0 (854ac7d); tag afventer projektejerens OK.

### Fase 57 – Fotos og printfelter fra Printify (ADR-122, version 2.5.1, tagget 2026-11-24)

- [x] Trin 57.1: ADR-122 og ROADMAP (a0df342).
- [x] Trin 57.2: afprøvning med projektejerens nøgle og butik; alle midlertidige produkter slettet.
- [x] Trin 57.3–57.4: API og butiks-id (8914520).
- [x] Trin 57.5–57.6: Printify som renderer med oprydning (3de0e46).
- [x] Trin 57.7: tekster (ec2e84d) og docs.
- [x] Trin 57.8: review (rettelser 789c703); stg-test fandt kamera-id pr. farve (03018c6) og to mangler, der gav trin 57.9–57.13.
- [x] Trin 57.9: plan og afprøvning 3 (rundt print).
- [x] Trin 57.10–57.11: rundt print på et ark og valget "Mockups fra Printify" (7536c02).
- [x] Trin 57.12: mockups fra Printify af indsendte designs (c81fc26).
- [x] Trin 57.13: tekster, docs, review og testpakke; stg-testen sker samlet i 57.18.
- [x] Trin 57.14–57.17: hjælpelinjer på et rundt print (70e4816) og "Se det færdige produkt" for Printify (661db81).
- [x] Trin 57.18: tekster og docs ✅, review ✅, stg-test af testpakken fra 7e0f7ad (sha256 `a7f16ac5…`) ✅ (projektejeren 2026-11-24: "det virker"). Tagget `v2.5.1` på 7e0f7ad 2026-11-24 efter projektejerens OK. Draft-releasens ZIP er byte-identisk med testpakken. Projektejeren udgiver.
- [x] Trin 57.19: stregtegninger under linjerne som i Printifys editor, bagsiden i begge ender (66742be, 6919860).
- [x] Trin 57.20: clipartens farver uden forsinkelse (projektejerens fund på stg 2026-11-24; a224994). stg ✅ 2026-11-24.
- [x] Trin 57.21: Printifys butiksbilleder som PNG uden baggrund (projektejerens ønske 2026-11-24; 96d7ef9). Afprøvning 5 viste, at Printify ikke selv kan; serveren skærer ud. stg ✅ 2026-11-24.
- [x] Trin 57.22: hovedbilledet vælges blandt leverandørens rigtige mockups, efter farve og visning (projektejerens ønske 2026-11-24). 6136c38, 7e0f7ad; stg ✅ 2026-11-24.

### Version 2.5.2 – kritisk rettelse af drejede elementer (tagget 2026-11-25 på 00c9398)

- [x] `uprightAngle()` i `readBack`. Tagget `v2.5.2` efter projektejerens OK; draft-releasens ZIP er byte-identisk med testpakken (sha256 `e38f09db…`). Projektejeren udgiver.

### Version 2.6.0 – fase 58, 59 og 60 (tagget 2026-11-25 på 7c8546f)

- [x] Review (rettelser ed70391), versions-bump 7c8546f, CI grøn, testpakke sha256 `969e055e…`, stg-test ✅ (projektejeren 2026-11-25: "det virker"). Tagget `v2.6.0` efter projektejerens OK. Projektejeren udgiver draft-releasen.

### Version 2.6.1 – fontvælgerens bredde (tagget 2026-11-27 på 8e121d5)

- [x] Fontvælgeren fylder hele rækken i egenskabspanelet (5ba18b6). Tagget `v2.6.1` efter projektejerens OK; draft-releasens ZIP er byte-identisk med testpakken (sha256 `2e9b0eab…`).

### Version 2.6.2 – fase 61: admin retter creatorens designerprodukter, og samme navn kan bekræftes (tagget 2026-11-27 på 8e4ebec)

- [x] 61.1–61.3 (3cef108, ADR-124), versions-bump 8e4ebec, CI grøn, testpakke sha256 `8468752d…`, test ✅ (projektejeren 2026-11-27: "det virker"). Tagget `v2.6.2` efter projektejerens OK; draft-releasens ZIP er byte-identisk med testpakken. Projektejeren udgiver draft-releasen.

### Version 2.7.0 – fase 62: Prodigis mockups via `fromConfig` og valg af scener (tagget 2026-11-28 på 25309a1)

- [x] `fromConfig` i stedet for det gemte produkt (f0a4a38). Ventetid på billedet efter `completed` (7e19e5f). Admins valg af scener på grundproduktet (5d4a9b0). Review-rettelser i f0a4a38 og 25309a1. Versions-bump 46b2beb, CI grøn, testpakke d sha256 `0285bf52…`, test ✅ (projektejeren 2026-11-28: "det virker"). Tagget `v2.7.0` efter projektejerens OK; draft-releasens ZIP er byte-identisk med testpakke d. Projektejeren udgiver draft-releasen.

### Version 2.8.0 – fase 63: Prodigis mockups uden baggrund (tagget 2026-12-01 på 7481837)

- [x] Fast form pr. scene (283d291, docs dc77641) og katalogimporten under cron (47d82c0). Versions-bump 7481837, CI grøn, testpakke sha256 `855e9756…`, test ✅ på stg (projektejeren: "Det virker, tag 2.8.0"). Tagget `v2.8.0` efter projektejerens OK; draft-releasens ZIP er byte-identisk med testpakken (runs/2026-12-01-release-2-8-0). Live kører 2.8.0.

### Version 2.9.0 – fase 64: tre hasteopdateringer (plan godkendt 2026-12-01)

- [x] 64.1 Prodigi: kald uden svar logges med årsag og prøves igen; 64.2 "Lav mockups igen"; 64.3 indsendelse i creatorens navn under "Se som creator" (281ceaf; uafhængigt review, fund rettet før commit).
- [x] 64.4 Versions-bump 9faace8, CI grøn, testpakke sha256 `eeb176c1…` testet ✅ på stg (projektejeren: "Det virker, tag 2.9.0"). Tagget `v2.9.0` på 9faace8 efter projektejerens OK; draft-releasens ZIP er byte-identisk med testpakken (runs/2026-12-01-release-2-9-0).

### Fase 83 – Ét design på tværs af former og Printifys skabeloner (ADR-145, version 2.19.0, projektejerens ønske 2026-12-22)

- [x] Formgrupper deler ét design (fyld som standard, eget design pr. form), valgfri skabeloner fra Printify over printfeltet og "Se det færdige produkt" pr. model.
- [x] Uafhængigt review: 4 fund rettet før commit f9e0c40d (ingen skabeloner under en import, valget "Model" kun hvor preview tager en størrelse, præfiks på flere ord, en kladde med baggrundsfarve på en form forbindes ikke). Versions-bump 2.19.0.
- [x] Upload af skabeloner rettet (4a4ace06), testpakke sha256 `8ab96438…`. stg-test af projektejeren 2026-12-22: skabelonerne har tekst, og kun 51 af 92 modeller har en. Beslutning: 2.19.0 tagges ikke; designet tænkes om pr. model i fase 84 (2.20.0).

### Fase 84 – Design og tjek pr. telefonmodel med egne figurer (version 2.20.0, projektejerens ønske 2026-12-22)

- [x] Måleprøve 2026-12-22 med projektejerens OK: Printifys "front"-billeder giver omrids og kamerahul inden for ca. ½ mm, også for modeller uden skabelon. Midlertidigt produkt slettet og uploads arkiveret.
- [x] Plan i ROADMAP.md (figurer som data, målingen i importen uden AI, trin 84.1–84.5, fire åbne spørgsmål).
- [x] Svar på de fire spørgsmål 2026-12-22: sælg med simpelt omrids, flyt designs fra fase 83, ingen genbrug på tværs i 2.20.0, målingen automatisk for nye modeller.
- [x] Projektejerens besked om at gå i gang med koden ("Du må gerne begynde nu").
- [x] 84.1–84.4 bygget (66db9280, ADR-146): modelside ved import, figurer målt uden AI, sporet fra ZIP eller tegnet af admin, modelvælger med ramme, zoom og flyt, printfil og Printify-placering pr. model, fletning af formsider fra fase 83.
- [x] 84.5: review (10 fund rettet), oversættelser, egne skabeloner pr. model (kun admin) og wrap around (projektejerens ønsker 2026-12-22) i f26ed7ab; bump til 2.20.0.
- [x] Testpakke på stg (sha256 `6c18646f…`, rettelser til og med 1b82cb42), CI grøn på main (86acf3c4), tagget `v2.20.0` på 1b82cb42 efter projektejerens OK; udkastets ZIP er identisk med den testede. Projektejeren udgiver udkastet.

### Fase 86 – Printfuls telefoncovers pr. model med Printfuls egne skabeloner (version 2.22.0, projektejerens ønske 2026-12-23)

- [x] Plan i ROADMAP.md; Printfuls skabeloner læst med GET (projektejerens nøgle i `PRINTFUL_TOKEN`, kun GET).
- [x] Projektejerens valg 2026-12-23: vi tegner ikke selv, Printfuls egen skabelon pr. model, labels ved stregerne, ingen tjek, dropdown i stedet for en liste.
- [x] 86.1–86.5 bygget (ADR-150): modelside ved import, jobbet `PrintfulGuides`, overlay med labels, mockups pr. model og sammenlægning af gamle covers.
- [x] Review: 6 fund rettet i 5c20e6d8 (et job afløst af et nyt sletter ikke de viste skabeloner, én fejlende fil stopper ikke resten, kun sidens placering, placeringen fra den første model med skabelon, rammens egen dpi, gamle printfiler sendes hele). To fund afvist: en import opretter altid et nyt grundprodukt, så gamle størrelsesnavne omdøbes aldrig; sammenlægningen sletter den første models skabelonlag, ligesom fase 84 sletter de andre siders lag, og shoppens produkter har deres egne filer. Versions-bump 2.22.0.
- [x] Testet på stg og bekræftet af projektejeren 2026-12-27; udgivet i `v3.0.0` (2.22.0 blev ikke tagget).

### Fase 87 – Kopiér designs mellem koblede covers (version 2.22.0, projektejerens ønske 2026-12-23)

- [x] Projektejerens valg: kun samme slags cover (gerne på tværs af udbydere), "Fyld", admin kobler covers med en covergruppe, med i 2.22.0.
- [x] 87.1–87.4 bygget (ADR-151): covergruppe i admin, kopiering via fase 74's knapper, tekster om covers, tests og docs.
- [x] Testet på stg og bekræftet af projektejeren 2026-12-27; udgivet i `v3.0.0` (2.22.0 blev ikke tagget).

### Fase 88 – Printful-mockups vælges på grundproduktet (version 2.22.0, projektejerens ønske 2026-12-23)

- [x] Stg-fund: Tough Case for Samsung afvist ("style_ids … not available for catalog variant"). Id vælges ud fra navnet (d71be180, a3364663), afprøvet på Printfuls rigtige svar for produkt 686.
- [x] 88.2–88.3 bygget (ADR-152): valg af mockups på grundproduktet, tests og docs.
- [x] Testet på stg og bekræftet af projektejeren 2026-12-27; udgivet i `v3.0.0` (2.22.0 blev ikke tagget).

### Fase 89 – Printful-billeder pr. telefonmodel (version 2.22.0, projektejerens ønske 2026-12-24)

- [x] Stg-fund: mockups af Printful-covers blev kun lavet af én model.
- [x] 89.1–89.3 bygget (ADR-153): billede pr. model i butikken og kataloget, tests og docs.
- [x] Testet på stg og bekræftet af projektejeren 2026-12-27; udgivet i `v3.0.0` (2.22.0 blev ikke tagget).

### Fase 90 – Et udseende som CCMerch.dk med Lys og Mørk (ADR-154, version 2.23.0, projektejerens ønske 2026-12-26)

- [x] Forslag og klikbar mockup; projektejeren godkendte hele fasen 2026-12-26 med to krav: priser i designeren er inkl. moms, og rabatkoden på forsiden skjules bag et øje.
- [x] 90.2–90.3 farver, Jost og temaerne Lys, Mørk og Følg enheden (1b595309).
- [x] 90.4–90.5 skallen og Overblik (c52dda95).
- [x] 90.6 produktdesigneren (0f253603) og pris og fortjeneste i "Send til godkendelse" efter projektejerens valg (213dc514).
- [x] 90.7 Produkter som kort og tilmeldingssiden (e7ba125f).
- [x] 90.8 oversættelser, docs, eget review (en ventende sletning lå over produktnavnet; rettet) og versions-bump 2.23.0.
- [x] Stg-test af 2.23.0 (2026-12-26): menugrupperne Alerts og Community Features kunne ikke lukkes; rettet i 1f6a28ba med en test, der sikrer, at `[hidden]` altid skjuler.
- [x] Udgivet i 3.0.0 sammen med fase 91 og 92; 2.23.0 og 2.24.0 blev ikke tagget. Koden fra 2.22.0 (fase 86–89) er også med i `v3.0.0` og er testet på stg.

### Fase 91 – Overlay-designerne som produktdesigneren (ADR-155, version 2.24.0, projektejerens ønske 2026-12-26)

- [x] Klikbar mockup af alertdesigneren og merch-reklamen; projektejeren godkendte hele fasen som 2.24.0.
- [x] 91.1 fælles skelet `StudioTools` (skinne, paneler, ark på telefon, fokusvisning).
- [x] 91.2 alertdesigneren: bar med status, Fortryd/Gentag, ⋯, Afspil og Test alert; værktøjer i skinnen; baggrundsvalg på lærredet; variationen over lærredet.
- [x] 91.3 merch-reklamen: bar med kontakt, Gemt/Ikke gemt, Vis nu og Gem; værktøjer i skinnen; forhåndsvisning på arbejdsbordet med OBS-linket under.
- [x] 91.4 tests, docs, oversættelser og versions-bump 2.24.0.
- [x] Udgivet i 3.0.0 sammen med fase 90 og 92.

### Fase 92 – Tag en creator af hjemmesiden (ADR-156, version 3.0.0, projektejerens ønske 2026-12-27)

- [x] Projektejeren godkendte planen: afvises ved åbne præmier, og 2.24.0 går op i 3.0.0.
- [x] 92.1–92.5 bygget: kernen, butikken, spærringerne, admin og creatorens boks og notifikation.
- [x] Tests, oversættelser, docs og versions-bump 3.0.0.
- [x] CI grøn; testpakken testet på stg; tagget `v3.0.0` på 05e7d861 (2026-12-27) efter projektejerens OK. Udkastets ZIP er identisk med den testede (sha256 `c1077f66…`). Projektejeren udgiver udkastet.

### Version 3.0.3 – mobilcovers har altid alle finish (ADR-157, projektejerens ønske 2026-12-28)

- [x] Reglen på serveren (nye, gemte, kopierede og indsendte designs), låst valg i designeren, tests, docs, oversættelse og versions-bump.
- [x] Alle telefonmodeller er altid med på et design (ADR-159, projektejerens ønske 2026-12-28).
- [x] Creatoren vælger telefonmodellen på hovedbilledet (ADR-160, projektejerens ønske 2026-12-28).
- [x] Clear covers importeres med Printfuls designområde pr. model (ADR-158, projektejerens ønske 2026-12-28). Alle 69 modeller af de tre clear covers er prøvet mod Printfuls rigtige skabeloner.
- [x] CI grøn; testpakke på stg (importér clear covers igen); tagget `v3.0.3` på 4917db8f.

### Version 3.2.0 – import fra Affinity-filer (projektejerens ønske 2026-12-30, ADR-163)

- [x] Læser til `.af`, import af farver, printområde, `mb_*`-lag og mockups; prøvet i Chrome med projektejerens forklæde (21 farver) og T-shirt (23 farver) og læst for JN756, JN794 og JN796.
- [x] Farvefotos på en gemt side måles mod skabelonen; tests, docs, oversættelse og versions-bump.
- [x] Tegneflader og farvefotos må afvige op til 5 px (eller 1 %); printområdet følger med (projektejerens ønske 2026-12-30).
- [x] Kladder, hvis navn er skrevet anderledes end grundproduktets: navnefeltet viser kun creatorens egen tilføjelse, og dobbelte navne rettes (projektejerens fund 2026-12-30).
- [x] Et navn godkendt som kategoriforslag når også ud på creatorens produkter, og et gammelt navn bliver aldrig til en tilføjelse (projektejerens krav 2026-12-30).
- [x] Engangsjob efter opdateringen giver alle gamle produkter de nuværende navne (projektejerens skærmbillede 2026-12-30: "CaileanTV" → "Cai_TV").
- [x] Nyt navn på et grundprodukt opdaterer automatisk produktnavnene (projektejerens ønske 2026-12-30, statusnote i ADR-131).
- [x] Lag som udskæringen tilpasses på samme måde ved gem (projektejerens JN756-maske er 1000 × 1001, tegnefladerne 1000 × 1000).
- [ ] CI grøn; projektejeren tester testpakken; tag efter OK.

### Version 3.1.1 – listen "Uden varenummer" og kontrol mod ens varenumre (projektejerens ønske 2026-12-30)

- [x] Visning i WooCommerces produktliste; egen kontrol af nye varenumre; tests, oversættelse og versions-bump.
- [x] CI grøn; projektejeren bekræftede 3.1.1 på live (2026-12-30); tagget `v3.1.1` på a50da693. Draft-releasens ZIP er identisk med den på live (`a70b44fb…`); projektejeren udgiver.

### Version 3.1.0 – kategoriens link følger creatorens navn, og automatiske varenumre (projektejerens ønsker 2026-12-30)

- [x] Ny slug ved godkendt navn, gamle links viderestiller (ADR-161); tests, docs og versions-bump.
- [x] Varenumre på designprodukter, varianter og samlinger efter Easy Auto SKU Generators indstillinger, også på dem fra før (ADR-162).
- [x] Projektejeren lagde 3.1.0 på live (2026-12-30). Den er ikke tagget; den indgår i 3.1.1.

### Version 3.0.6 – Printfuls telefoncovers inden for det præcise printfelt (live 2026-12-30)

- [x] 3.0.5-loggen på live: `POST /v2/mockup-tasks` HTTP 400 "Printfile width: 5.71 inches cannot exceed print area width: 5.7066666666667 inches". Rettet i 8c058ad8 (0,005" under katalogets værdi); CI-flakes fra 3.0.5 rettet i a8034554.
- [x] CI grøn; projektejeren lagde testpakken på live og bekræftede MagSafe Tough Case ("det virker nu"); tagget `v3.0.6` på 4ddfc84b (2026-12-30). Draft-releasens ZIP er identisk med den på live (`f6a1838a…`); projektejeren udgiver. 3.0.5 er ikke tagget; den indgår i 3.0.6.
- [ ] Spiralnotesbøgerne: Prodigi bliver aldrig færdig med mockups af NB-LINED og NB-GRAPH (live version 153 og egen prøve 2026-12-30, også med et dækkende ark). Afventer Prodigi.

### Version 3.0.5 – udbyderens svar i loggen, når et preview ikke kan startes (live 2026-12-30)

- [x] Preview af MagSafe Tough Case (Printful) fejlede på live med "printful_failed" uden detaljer; en anden Printful-model virker. Loggen skriver nu kaldet og udbyderens besked for alle udbydere (daaaf277); test og versions-bump.
- [x] Projektejeren lagde 3.0.5 på live og sendte loggen (se 3.0.6).

### Version 3.0.4 – Prodigis mockups venter længere og bruger de færdige scener (projektejerens test 2026-12-29)

- [x] Musemåttens mockups fejlede med årsagen "task". Prøver hos Prodigi med musemåtten: alle seks scener blev færdige på ca. 20 sekunder med et dækkende testark. Med et gennemsigtigt ark blev forhåndsbillederne ikke færdige på 12 minutter. Begge prøver blev slettet igen.
- [x] Jobbet venter op til 30 minutter, bruger de færdige scener og logger, hvad der hang; tests og versions-bump.
- [x] Testen på stg 2026-12-29 (version 147): printfilen var "ready" hos Prodigi, men forhåndsbillederne kom aldrig. Til mockups sendes nu en kopi på hvid baggrund, højst 3000 px (`look=mockup`); ordrernes printfil er uændret.
- [x] CI grøn; testpakken testet på stg ("Det virker nu"); tagget `v3.0.4` på a7f151da (2026-12-30) efter projektejerens OK.

### Version 3.0.2 – "Se som creator" uden tilknyttet bruger (projektejerens ønske 2026-12-27)

- [x] Kravet om en WordPress-bruger er fjernet (statusnote i ADR-075), tests, docs, oversættelse og versions-bump.
- [x] CI grøn; testpakken testet på stg; tagget `v3.0.2` på e8f502fa (2026-12-28) efter projektejerens OK. Udkastets ZIP er identisk med den testede (sha256 `c3b04700…`). Projektejeren udgiver udkastet.

### Version 3.0.1 – alt i produktdesigneren under "Se som creator" (projektejerens ønske 2026-12-27)

- [x] Fund på live: "Brug som produktbillede" blev afvist (`not_authorized`) under "Se som creator".
- [x] Spærringerne i produktdesigneren er fjernet (statusnote i ADR-075), tests, docs og versions-bump.
- [x] CI grøn; testpakken testet på stg; tagget `v3.0.1` på c83e5f67 (2026-12-27) efter projektejerens OK. Udkastets ZIP er identisk med den testede (sha256 `84e8b872…`).

### Version 2.21.1 – samme funktioner som 2.20.0 (projektejerens ønske 2026-12-23)

- [x] Koden er den samme som 2.20.0; testpakken 2.21.0 blev aldrig udgivet, og dens indhold er fjernet. Versions-bump 2.21.1, så stg med testpakken 2.21.0 kan opdateres.
- [ ] Testpakke på stg; CI grøn; tag `v2.21.1` efter projektejerens OK.

### Fase 82 – Printify-billeder pr. model (ADR-144, version 2.18.0, projektejerens ønske 2026-12-22)

- [x] Probe med projektejerens OK: et midlertidigt produkt med 92 modeller gav et billede pr. model; vinklerne afhænger af modellen. Produktet er slettet.
- [x] Kontakten "Billeder pr. model" med prioriterede vinkler, katalogets blanke billeder pr. model ("Se en model") og butikkens variationsbilleder pr. model.
- [x] Uafhængigt review: 11 fund rettet før commit 15f6c2fd (oprydning ved afbrudte runder og genstart, mediaimport i portioner, kun billeder pr. model uden valgte vinkler, afinstallation). Versions-bump 2.18.0.
- [x] 2.18.0 blev aldrig tagget; testet på stg og udgivet i 2.20.0 (tagget på 1b82cb42).

### Fase 81 – Et tredje valg på grundprodukter (ADR-143, version 2.17.0, projektejerens ønske 2026-12-22)

- [x] Migration 65, `BaseExtra`, admin-sektionen "Ekstra valg", forslaget ved Printify-importen, tredje egenskab i butikken med tillæg i priserne, creatorens afkrydsning og tests.
- [x] Uafhængigt review: seks fund rettet (variationer matches på værdiens nøgle, ny række uden "Alle størrelser", standardværdien uden tillæg, ukendt variation får aldrig tillægget, grænsen for varianter, "Med" kun i størrelser, alle valgte farver har). Versions-bump 2.17.0.
- [x] Projektejerens valg 2026-12-22: et højere tillæg venter 14 dage med besked til creatorerne, som grundpriser (ADR-094).
- [x] 2.17.0 blev aldrig tagget; testet på stg og udgivet i 2.20.0 (tagget på 1b82cb42).

### Version 2.16.5 – rettelse: alle Printify-størrelser (projektejerens fund 2026-12-22)

- [x] Printify-importen tager alle størrelser med fulde navne (WOYC's Tough Cases: 92 modeller inkl. iPhone 18 og "with Screen Protector"). Versions-bump 2.16.5.
- [ ] stg-test af projektejeren (aldrig live); tag efter OK og grøn CI.

### Version 2.16.4 – Printify-producenter i EU og link på Produktønsker (projektejerens ønsker 2026-12-21)

- [x] Admin vælger et EU-land for en Printify-producent, hvis adresse ikke er der, hvor den producerer (WOYC → Italien), `PrintifyCatalog::PLACES` (c5885ee4).
- [x] Produktønsker linker til produktudvalget og byder andre ønsker velkommen (15ac678a).
- [x] Test-læk mellem Twitch-testene rettet (c0b7e76d). Versions-bump 2.16.4.
- [x] Testet på stg af projektejeren 2026-12-21; tagget v2.16.4 på 17734db8 efter grøn CI.

### Version 2.16.3 – rettelser til giveaways (projektejerens fund på stg 2026-12-21)

- [x] Direkte giveaway-links starter WooCommerce-sessionen, så koden når kurven; koden bliver i sessionen, til den er brugt (`GiftClaim`).
- [x] Creatoren vælger, hvilken variant giveawayen dækker op til, når varianterne koster forskelligt (`GiveawayCost::levels()`, "Dækker op til"). Versions-bump 2.16.3.
- [x] Testet på stg af projektejeren 2026-12-21; tagget v2.16.3 på 32f8558a efter grøn CI.

### Version 2.16.2 – rettelse: Printfuls trykfelt i tommer (projektejerens fund på stg 2026-12-17)

- [x] Billedlaget til Printfuls mockups sendes inden for trykfeltet, også når de hele mm er rundet op, og i printfilens form (`PrintfulMockups::position()`; første forsøg 94e9b552 gav "Aspect ratio … is invalid" på stg). Versions-bump 2.16.2.
- [x] Testpakken sha256 `bbc7acf5…` (bf107463) testet ✅ på stg 2026-12-17 (projektejeren: "Testpakken er på stg nu OG virker"). Tag efter grøn CI. 2.16.1 tagges ikke for sig: 2.16.2 indeholder den.

### Version 2.16.1 – fase 80: creatorernes adgang til grundprodukter (projektejerens ønske 2026-12-13)

- [x] 80.1–80.3 Adgang pr. grundprodukt (alle, ingen eller udvalgte creators), admin-sektion og spærring af nye designs, migration 64 (ADR-142).
- [x] 80.4 Tests (integration i CI, Jest), docs og danske tekster. Versions-bump 2.16.1.
- [x] Testet på stg 2026-12-17 sammen med 2.16.2 (testpakken `bbc7acf5…`); udgives som 2.16.2.

### Version 2.16.0 – fase 79: Prodigi kun med mockups, produktionssted EU før GB, og rigtige mockups første gang (projektejerens ønske 2026-12-12)

- [x] 79.1–79.2 Mockup-listen pr. SKU og kun SKU'er med mockups (f5953f0b, 88c6ab0e, ADR-138).
- [x] 79.3–79.3a Produktionssted og egne SKU-valg (22bfe1c3, 08b7860d, ADR-139).
- [x] 79.4 Mockups rigtigt første gang: billed-SKU efter sted, trykområder, afvisning pr. side, nye forsøg og compare-and-set (db0d8a64, ADR-140).
- [x] 79.5 Advarsler fra importen og "Uden bleed" (d1e1603f, ADR-141).
- [x] 79.6 Tests (e1186db4) og 79.8 faste regler i README og DECISIONS (465941e9). Danske tekster (091f9252).
- [x] Uafhængigt review: ingen vigtige fund; to mindre fund og en sikring rettet (145e4978). Versions-bump 974c1a93 og testpakke sha256 `11131c7c…` (dist/merchboard-mvp-2.16.0.zip).
- [x] Fra projektejerens stg-test: notesbogens to størrelser dækket af en test (cd23ccaf), og leverandørens billeder af det blanke produkt vises i wp-admin (05ba3237), og en bjælke viser hvor langt de er og tiden tilbage (39076640). En mockup, Prodigi aldrig gør færdig, venter kun ca. 10 trin, hvorefter de færdige scener bruges (e2993703). Diagnose af Prodigis svar og "Test med synligt ark" (4cdd3bd3). Arket får nu SKU'ens egen trykflade (2a3b58db), men det var ikke årsagen: to direkte prøver med A5-ark (1809×2533 og 2504×3506) hang også i 13 min. Kaldets form svarer til Prodigis OpenAPI-specifikation (kun catalogueVariantId, printArea, scene). Årsagen: fem direkte prøver viste, at Prodigi aldrig gør de kvadrerede notesbøger (NB-GRAPH, NB-GRAPH-A4) færdige, mens NB-LINED og musemåtten er færdige på 20 sek. Billederne skifter nu til næste SKU, og den hængende SKU huskes og springes over i senere billeder og creatorernes mockups (ed74cac8). Testpakke `54d5e296…` gav notesbogens billeder (af NB-LINED). Derefter: hvidt ark som standard med valg af gennemsigtigt pr. grundprodukt (3552efd1), og en kladdes forhåndsvisning venter og genbruger mockuppen, når Prodigi ikke svarer inden for 15 sek. (6b9f29f3). Ny testpakke sha256 `15141b09…` (dist/merchboard-mvp-2.16.0.zip).
- [x] 79.7 Testpakken sha256 `15141b09…` (6b9f29f3) testet ✅ på stg (projektejeren: "Det virker nu, tag 2.16.0"). Tagget `v2.16.0` på 47876cb3 2026-12-13 efter grøn CI. Projektejeren mangler også at bekræfte, at lande i EU tæller som EU (ADR-139).

### Version 2.15.0 – fase 78: hele Prodigis katalog som grundprodukter, med alle varianter (projektejerens ønske 2026-12-11)

- [x] 78.1–78.2 Kataloget læses, som Prodigi har det, og importeres som ét grundprodukt med kombinationer og formatsider (0936a576).
- [x] 78.3 Alle varianter: læsbare kombinationsnavne, op til 2.000 varianter skrevet i portioner, ens udseende tegnes én gang (ba4c684f, a4fae778, dff5376d).
- [x] 78.4 Prodigis scener fra projektejerens kortlægning, SKU pr. sides størrelse (ed1a2fa5).
- [x] 78.5 Tests med Prodigis rigtige dataformer, uafhængigt review med fire fund rettet (c78d8e60), ADR-137 og docs.
- [ ] Versions-bump og testpakke; stg-test af projektejeren; tag efter OK og grøn CI. Grænsen på 2.000 varianter og Prodigis scener er ikke afprøvet live endnu.

### Version 2.14.1 – fase 77: broderiets nærbilleder kommer ikke på produkterne (projektejerens ønske 2026-12-08)

- [x] 77.1–77.3 Nærbillederne (`_close-<side>`) springes over i produktets billeder, og engangsjobbet `merchboard_designer_close_ups` retter produkter i butikken (85c00f50, ADR-136).
- [x] Versions-bump b7d62b7a, CI grøn, testpakke sha256 `57e56a7f…` testet ✅ på stg (projektejeren: "OK"). Tagget `v2.14.1` på b7d62b7a 2026-12-08; draft-releasens ZIP er identisk med testpakken (runs/2026-12-08-test-package-2-14-1).

### Version 2.14.0 – fase 74, 75 og 76: broderet design på et andet produkt, produktønsker, syede billeder på alle sider (projektejerens ønsker 2026-12-07/08)

- [x] 74.1–74.4 Samme broderi, ét gebyr (form med 10 % tolerance, migration 62); "Brug på et andet produkt"; "Hent design fra et andet produkt" (d6b352a, ADR-133; uafhængigt review, fund rettet før commit).
- [x] 76.1–76.3 Gelatos syede billeder på alle broderede sider: en kladdelinje pr. farve og side, hver sides syede broderi som nærbillede, produktbilledet kun forfra (d378a8c, ADR-134; prøve i runs/2026-12-07-gelato-multi-side-probe; uafhængigt review, fund rettet før commit).
- [x] 75.1–75.4 Creatorens produktønsker: formular og "Mine ønsker" i dashboardet (højst 5 pr. døgn, ét privat billede, https-link), fanen "Produktønsker" på "Forslag" med grupper (+1), svar til hele gruppen og klokke-beskeder, "Lavet", når basisproduktet aktiveres (438faaf, ADR-135, migration 63; uafhængigt review, fund rettet før commit).
- [x] Versions-bump 86922a02 og testpakke sha256 `3b0bb60f…` (runs/2026-12-08-test-package-2-14-0).
- [x] Testet ✅ på stg; tagget `v2.14.0` på 86922a02 2026-12-08 efter projektejerens OK og grøn CI; draft-releasens ZIP er identisk med testpakken.

### Version 2.13.1 – fase 73: broderede Gelato-sider findes uanset trådfarve (projektejerens ønske 2026-12-07)

- [x] 73.1–73.2 Én markør-render pr. side ved en broderet Gelato-skabelon med flere sider; alt, der adskiller sig fra det blanke billede, er den side (79148fc, ADR-132; uafhængigt review, fund rettet før commit).
- [x] 73.3 Versions-bump 2.13.1 (b9cac9e) og testpakke sha256 `183095f6…` (runs/2026-12-07-test-package-2-13-1).
- [x] Projektejerens test på stg ✅ ("kasketten har alle 4 sider"), CI grøn; tagget `v2.13.1` på b9cac9e 2026-12-07.

### Version 2.13.0 – rettelse af "Mine designs", fase 70 og 71: katalogfotos i alle farver og vægt pr. basisprodukt (plan godkendt 2026-12-07; tagget på f646811)

- [x] Rettelse: billederne under "Mine designs" og billedet af et slettet design blev JSON-kodet og vist brudt; de sendes nu som billedet selv (3785cb0).
- [x] 70.1–70.3 Udbyderens katalogfotos i alle farver i ét job pr. basisprodukt (Printful, Gelato, Printify; Prodigi kun startfarven), hentet 2 farver pr. trin; REST-formen `{start, colors}` (7af3dba).
- [x] 71.1–71.3 Vægt pr. basisprodukt med projektejerens regler, skrevet på WooCommerce-produkter og varianter (638215c).
- [x] 72 Knappen "Opdater produktnavne" på basisproduktet: designerprodukterne får basisproduktets nuværende navn, mens creatorens navn og tilføjelse bliver (7bd9c86).
- [x] 71.4 Docs (ADR-129–131), review af fase 70–72 med rettelser og Gelato-vagten mod ens billednavne (d2f3ef2), versions-bump 2.13.0 (f646811) og testpakke sha256 `c638858e…` (runs/2026-12-07-test-package-2-13-0).
- [x] Projektejerens test på stg ("2.13.0 virker"); tagget `v2.13.0` på f646811 2026-12-07 efter grøn CI.

### Version 2.12.0 – fase 67, 68 og 69: retvisende broderibilleder og Gelatos syede billeder (plan godkendt 2026-12-07; tagget på 8725b1b)

- [x] 67.1 admins syede billede pr. broderet side og farve (942c336) · 67.2 advarsel om foto-lignende billeder på broderede sider (a04595b) (ADR-127). 67.3 udgår: Gelatos syede billeder hentes i stedet via kladdeordrer (ADR-128).
- [x] 68.1–68.4 Gelatos syede billeder til godkendte broderede produkter: kladdeordrer kun til CCMerch, aldrig gennemført og altid slettet; fanen "Broderibilleder" under Forslag med "Hent syede billeder", "Opdater alle produkter" og "Fortryd"; kontakten "Gelato-broderi" (ADR-128). Kun broderede produkter; plakater og trykte produkter berøres ikke.
- [x] 69.1–69.2 Gelatos syede billeder automatisk ved indsendelse, før godkendelse, og i designerens "Se det færdige produkt"; kladden slettes altid (0474af0).
- [x] 69.3 Review af fase 67–69, rettelser 177f6cd, versions-bump 8725b1b og testpakke sha256 `72310ba4…` (runs/2026-12-07-test-package-2-12-0).
- [x] Testet ✅ på stg (projektejeren 2026-12-07: "2.12.0 virker"), CI grøn, tagget `v2.12.0` på 8725b1b.

### Version 2.11.0 – rettelse af kategoriforslag og fase 66: digitaliseringsgebyret ved kassen (projektejerens ønsker 2026-12-05)

- [x] Godkendte kategoriforslag blev ikke vist på live (sitets object cache under godkendelsens transaktion): kategoriens cache glemmes efter commit (ff8a641).
- [x] 66.1–66.3 gebyret ved kassen med creatorens egen kode, reserveret til en ubetalt ordre, betalt på ordren, ventende igen ved annullering (ADR-126) (55af4be, review-fund rettet før commit).
- [ ] 66.4 Versions-bump 5cc056b, testpakke sha256 `5918d3db…` til projektejerens test på stg; tag på 609bae0 efter OK og grøn CI.

### Version 2.10.0 – fase 65: katalog og "Mine designs" med billeder (plan godkendt 2026-12-01, udvidet samme dag)

- [x] 65.1 admins eget katalogbillede (7e25458) · 65.2 forudlavede blanke billeder fra admins browser og 65.3 katalog og produktside (43c79db) · 65.4 "Mine designs" som fane med billeder (2e93c47).
- [x] 65.5 Review ✅ (fund rettet i e2ff905), versions-bump a28b031, testpakke sha256 `ff12d40a…` testet på stg. Projektejerens fund: kataloget skal vise udbydernes færdige billeder.
- [ ] 65.6–65.8 Udbydernes billeder af det blanke produkt i startfarven (migration 60; Printful-stilarter, Gelato-positioner, Prodigi-scener, Printify-kameraer) (f216505), review-fund rettet i 02a006f. Ny testpakke 2.10.0 c sha256 `a94a70b9…` til projektejerens test på stg; tag på 02a006f efter OK og grøn CI.

### Fase 58 – Creatorens takkebesked på følgesedlen (plan godkendt 2026-11-25; version 2.6.0)

- [x] Trin 58.1–58.4: takkebesked i Profil og filteret `merchboard_packing_slip_notes` til følgeseddel-pluginet (428ba83, ADR-123).

### Fase 60 – Placering og vinkel i designeren (plan godkendt 2026-11-25; version 2.6.0)

- [x] Trin 60.1–60.5: snap ved 45°, vinkelfelt, knapper til placering og kant på tekst (cb9e096).

### Fase 59 – Standardvariant ud fra hovedbilledet (plan godkendt 2026-11-25; version 2.6.0)

- [x] Trin 59.1–59.4: fast forvalg på grundproduktet (migration 56) og forudvalgt farve og størrelse i butikken (3f81e18).

- **Creator-rabatkoder, version 1.0.1 (ADR-068, 2026-10-18):** trin a (registrering på creatoren, creatorens skjulte visning) og trin b (udelukkelse af ordrer, der ikke var afregnet, og det fælles filter på alle læsemodeller) er implementeret efter projektejerens tilladelse og testet automatisk (unit, Jest og integration mod MariaDB). Migration 17; fase 25's alert-tabel er flyttet til migration 18 (projektejerens beslutning). Local er migreret til schema-version 18 (`db_version` 17→16 med projektejerens godkendelse, uden backup efter projektejerens valg). **Status 2026-10-19:** projektejeren har installeret 1.0.1 i produktion og oplyst, at den virker (ikke verificeret af AI-agenter; den planlagte Local-test af præcis 1.0.1 er ikke gennemført). **Udestår:** udgivelse af draft-releasen (projektejeren) og trin c (tilbageholdelse, "Bekræft"/"Ophæv" og spejlrækker for åbne sager, K2). Se [features/creator-discount-codes.md](features/creator-discount-codes.md).
- **Fase 21 – Branding & Themes:** trin 1 ✅ (2026-10-07): arkitektur- og scopeafklaring uden implementering, se [reports/2026-10-07-fase-21-branding-themes.md](reports/2026-10-07-fase-21-branding-themes.md) og ROADMAP. Trin 2 ✅ (2026-10-07): ADR-042 (globalt admin-logo; `wp-login.php` brandes kun i Merch Dashboard-kontekst og følger `prefers-color-scheme`), ADR-043 (seks temaer, semantiske tokens, stabile roller for danger, success, warning, negative og fokus) og ADR-044 (user meta og `PATCH /me/preferences`). Trin 3 ✅ (2026-10-07, lokalt): semantiske tokens på `:root`, 18 farver migreret, kontrolkant 1,48:1 → 3,63:1, negative søjler som selvstændig neutral rolle, `FallbackStyles` til siderne uden bundle og `DesignTokensTest` (Light-kontrast og ΔE). Detaljer i ROADMAP. Kontrasten for de mørke temaer er ikke verificeret. Trin 4 ✅ (2026-10-08, lokalt): seks temaer i ét stylesheet. `data-theme`-selektorer for de fem mørke temaer, og `prefers-color-scheme` giver Dark Black uden eksplicit valg. Nye afdæmpede accenter for Dark Red (`#e9c6c8`) og Dark Pink (`#ebbbe0`), fordi trin 1's værdier lå for tæt på danger. Kontrast og ΔE er verificeret statisk for alle seks temaer; visuel browser-verifikation mangler. Trin 5 ✅ (2026-10-08, lokalt): user meta `merchboard_dashboard_theme` via `ThemePreference`, `PATCH /me/preferences` i `MeController`, serverrenderet `data-theme` (uden valg følger CSS systemet), temavælger "Udseende" på Profile med serialiserede gem og tilbagerulning ved fejl, oprydning ved opt-in-uninstall og danske oversættelser. Intet bootstrap-felt, ingen localStorage eller cookie. Visuel browser-verifikation mangler. Trin 6 ✅ (2026-10-08, lokalt; samler de planlagte trin 6–8): globalt admin-logo (attachment-ID i `merchboard_settings`, kun PNG, JPEG og WebP, validering server-side, audit), default-SVG, logo i dashboard-headeren med logo-plade på mørke temaer og branding af WordPress' egen `wp-login.php` kun i Merch Dashboard-kontekst (ingen ændring af login-flowet). Præcisering i ADR-042 (2026-10-08). Browser-verifikation mangler. Trin 9 ✅ (2026-10-08, lokalt): slutvalidering. Fuld suite fra rent udgangspunkt grøn (`php -l` 407 filer, lint inkl. PHPStan, PHPUnit 1717, Jest 325, integration 432, build) og 69 runtime-checks i Merch Dashboard Local via WP-CLI og HTTP (detaljer i ROADMAP). Sitets eksisterende logo og temavalg er bevaret. **Kendt begrænsning:** ingen browser; header, logo, logo-plade, de seks temaer, den brandede login-side og responsiv opførsel er ikke verificeret visuelt. Næste: trin 10, commit, push og grøn CI.
- **Fase 22 – Creator pricing:**
  - Trin 1–2 ✅ (2026-10-08): analyse og endeligt design, se [reports/2026-10-08-fase-22-creator-pricing.md](reports/2026-10-08-fase-22-creator-pricing.md).
  - Trin 3 ✅ (2026-10-08, lokalt, ikke committet): ADR-045–047 accepteret; migration 6 (schema-version 6), capability `merchboard_manage_creator_pricing` (rolleversion 3) og det rene pricing-domæne med repositories. Ingen UI, REST, WooCommerce-skrivning eller hooks endnu. Detaljer i ROADMAP.
  - Trin 4 ✅ (2026-10-08, lokalt, ikke committet): WooCommerce-integration (preview, eksplicit anvendelse af regular price via CRUD, drift blokerer, eksplicit overskrivning af drift, audit). Runtime-verificeret mod WooCommerce 11.1.2 i Merch Dashboard Local. Ingen UI, REST eller hooks.
  - Trin 5 ✅ (2026-10-08, lokalt, ikke committet): pricing-snapshot pr. ny ordrelinje og realiseret profit af ledger-rækker uden ændring af ledgeren. Runtime-verificeret med rigtige ordrer (HPOS).
  - Moms og payout ✅ (2026-10-08, lokalt, ikke committet, ADR-048): momsstatus pr. creator, snapshot, faktisk moms pr. ledger-række, `RealizedPayout`. Schema-version 7.
  - Trin 6 ✅ (2026-10-08, lokalt, ikke committet): admin-UI for pricing på creatorens redigeringsside (markup, fast profit, forhåndsvisning, anvendelse, afvigelse). Runtime-verificeret mod WooCommerce 11.1.2; ikke klikket igennem i en browser.
  - Creator-profit i dashboardet ✅ (2026-10-09, lokalt, ikke committet, ADR-050): kolonnen Profit i Products og Orders og nøgletallet Profit i Sales; ufuldstændig og ukendt profit uden beløb.
  - Rettelse af beregningsmodellen ✅ (2026-10-09, lokalt, ikke committet, ADR-049): creator-profit = WooCommerce-salgspris × markup %; udbetaling = profit (momsregistreret) eller profit × 80 % (ikke momsregistreret). Pris-skrivning, anvendelse, drift, grundpris og fast profit er fjernet; produktmarkup i procent; snapshot med andel og momsstatus; migration 8 (schema-version 8). Åbent spørgsmål: 20 %-fradraget ved andre momssatser end 25 % (ADR-049).
  - Admin-ordrehistorik ✅ (2026-10-09, lokalt, ikke committet, ADR-051): "Merch Dashboard → Order history" (kun læsning) med pagineret liste pr. ordre, filtre, detalje og diagnose af ukendt profit. Godkendt som ren visning 2026-10-09 (ADR-051, beslutningsnote). Ændret 2026-10-10: admin kan slette en testordres gemte historik, når WooCommerce-ordren ligger i papirkurven eller er slettet (ADR-052, ny capability `merchboard_delete_order_history`, `RoleManager::VERSION` 4).
  - Salg inkl. moms ✅ (2026-10-10, lokalt, ikke committet, ADR-053): salgstallene i Overview, Sales og admin Sales er inkl. moms; ældre perioder uden gemt moms vises ekskl. moms med mærkning.

## Planned

Se [ROADMAP.md](ROADMAP.md). Næste:

- **Fase 30 – Produktdesigner (plan godkendt 2026-10-28, ADR-080–087; udgives som 1.5.0):** creators designer selv produkter (Fabric.js) på grundprodukter, som admin opretter (egne med PSD-import, Printful eller Gelato). Alle nye produkter og ændringer godkendes af admin og anvendes som WooCommerce-produkter bag et legacy-værn. Kundens pris er grundpris + fortjeneste; virksomheden får altid grundprisen, undtagen i egne kampagner. 30.1 (ADR'er og plan) er gjort 2026-10-28, 30.2 (fundament: migration 35, capability, modul og kill switches), 30.3 (afregning med sikret grundpris, migration 36) 30.4 (kampagner: admin-siden og delt rabat ved salget) 30.5 (legacy-værn og writer), 30.6 (grundprodukter og kliparts i admin) 30.7 (PSD-import) 30.8 (designeren i creatorens dashboard med kladder og uploads) 30.9 (indsendelse med printfiler og mockups, køen under Designs og designerens notifikationer) 30.10 (godkendelse og anvendelse i WooCommerce med printfiler på ordren) 30.11 (ny grundpris og pensionering, schema-version 37) 30.12 (Printful: token, katalogimport og mockups) 30.13 (Gelato: nøgle og butik, skabelonimport og mockups) og 30.14 (creatorens designs i sektionen Produkter) er implementeret og testet automatisk; 30.10–30.11 er ikke afprøvet med WooCommerce, og 30.12–30.13 er ikke afprøvet mod Printful og Gelato (kræver devpage). Store og små designområder (projektejerens ønske 2026-11-03, migration 44: det dyreste brugte område er med i grundprisen, og hvert andet koster prisen for et stort eller lille område) er implementeret og testet automatisk. 30.15: review (2026-11-03), runtime-test på Local og stg og den fulde integrationssuite (1290 tests, 2026-11-04) er gennemført, og fundene er rettet. Versionsbump til 1.5.0 og release venter på projektejerens ok. Se ROADMAP, fase 30, og [features/product-designer.md](features/product-designer.md).
- **Fase 29 ✅ – Notifikationer (plan godkendt 2026-10-27, ADR-079; reviewet og runtime-testet på Local 2026-10-28; udgives som 1.4.0):** e-mail i butikkens design og klokken med rød boble i dashboardet, en admin-side med til/fra pr. type og kanal og eksempler. 29.1 (ADR og plan) er gjort, og 29.2 (kernen: modul, migration 34, katalog med 36 typer, valg, afsendelse og mailskabelonen) er implementeret og testet automatisk, og det samme er 29.3 (admin-siden med til/fra, eksempler, testmail og log) og 29.4 (klokken med rød boble og panel i dashboardet og creatorens e-mailvalg under Profil) og 29.5 (salg, udbetalinger, bilag, kategoriforslag, rabatkode, konto, priser og nyheder udløser notifikationer efter commit) og 29.6 (alerts, administrator-mails og det daglige saldo-job); 29.7: review og runtime-test gennemført 2026-10-28, fundene rettet (`adcf44d`), fuld integrationssuite grøn (1088 tests) og versions-bump til 1.4.0 2026-10-28. Se ROADMAP, fase 29, og [features/notifications.md](features/notifications.md).
- **Med i 1.5.0 (projektejerens ønsker 2026-11-04, implementeret, reviewet og testet automatisk):**
  - mailene om salg viser beløbene inkl. moms (`f69d44c`);
  - ADR-090: på creatorens side kan admin udfylde manglende prisbilleder (momsstatus, eller et helt prisbillede med den nuværende andel), så en "Ukendt" saldo bliver kendt. Nye ordrelinjer får altid "ikke momsregistreret" som standard.
- **Fase 28 ✅ – Creatorens kategori (plan godkendt 2026-10-26, ADR-077 og ADR-078; reviewet og runtime-testet på Local 2026-10-26; udgives som 1.3.0):** Profile viser kategoriens opsætning, og creatoren foreslår navn, beskrivelse, kategoribillede, banner og mobilbanner med link og sociale links (Instagram, TikTok, YouTube, X, Facebook, Kick og Twitch; "Websted" udgår) i bannerpluginet "CCMerch Kategoribannere"; alt, også navnet, venter på en administrators godkendelse. 28.1 (ADR og plan) er afsluttet. 28.2 (forslag, filer og skrivning til kategorien; schema-version 32), 28.3 (profil-API og Profile i dashboardet; schema-version 33 flytter bio og sociale links til forslag) og 28.4 (admin-siden "Category proposals" til godkendelse) er implementeret og testet automatisk. I gang: 28.5 (ADR-078: pluginet opretter og styrer creatorens rabatkode i WooCommerce; rabatten er creatorens fortjeneste på egne produkter; creatoren kan nulstille koden; 28.5.1 backend og admin og 28.5.2 creatorens nulstilling er implementeret og testet automatisk), 28.6 (review og runtime-test på Local gennemført 2026-10-26; review-fund "punkt 1–6" rettet; fuld integrationssuite grøn; versions-bump til 1.3.0 2026-10-26), derefter 28.6 (review, runtime-test og release 1.3.0). Se ROADMAP, fase 28.
- **Fase 27 ✅ (plan godkendt 2026-10-25; runtime-testet 2026-10-25):** 27.1 (importen fra MerchAlert og migreringen fra Product Vendors fjernet; migration 30 sletter deres optioner; de importerede data, de gamle OBS-links og audit-posterne bevares) er implementeret og testet automatisk. 27.2 ("Se som creator", ADR-075: se og handle i højst en time, med audit; udbetalinger, gavekortkoder, chatbot-forbindelse og nye hemmeligheder afvist; OBS-URL'en skjult) er implementeret og testet automatisk. 27.3 (sletning af creators, ADR-076: uden historik slettes de helt, med historik bevares de anonymt; schema-version 31) er implementeret og testet automatisk. 27.4: reviewet er gennemført 2026-10-25, og fundene er rettet. Projektejeren har runtime-testet fase 27 på Local 2026-10-25 (28 punkter, 27 OK). Ét punkt er accepteret af projektejeren: "Se som creator" vises også ved creators, som projektejeren opfatter som uden bruger. Koden viser den kun, når creatoren har et bruger-id; årsagen er ikke undersøgt. Fase 27 er afsluttet og udgives som version 1.2.0. Se ROADMAP, fase 27.
- **Fase 27, del 2 og 3 (projektejerens ønsker 2026-10-25):** "Se som creator" (impersonation, flyttet fra "Senere") og sletning af en creator fra listen. Begge ændrer tidligere beslutninger (impersonation er et ikke-mål, og creators kan i dag kun deaktiveres) og kræver en ADR; se ROADMAP 27.2 og 27.3.

- **Fase 24 – Ordreklargøring, payout-flow og produktionsblokeringer (plan godkendt 2026-10-12):** trin 24.2–24.9 er godkendt som plan. 24.2 (synlighed for admin, kun læsning) er implementeret 2026-10-12 og committet og pushet som `a65169a`: fanen "Saldi" på Payouts (ukendt vises aldrig som 0), afregningsstatus og bilagsnummer i ordrehistorikken (link til udbetalingen kun med `merchboard_manage_payouts`) og integrationstest af samtidige bilagsudstedelser med to rigtige databaseforbindelser på MariaDB. 24.5 ("klar til payout"): foreløbige ejerbeslutninger A1–A4 er registreret i ROADMAP (2026-10-12); refunderinger af umarkerede ordrer følger løsning b (højst ordrens negative nettobeløb; bilagspræsentationen er ikke besluttet; revisorvurdering er fravalgt, ADR-062), og kravene til rækkelåsning ved ophævelse er dokumenteret. Skæringsdatoen og definitionen af "før datoen" (A2) er ikke valgt; et skrivebeskyttet script til opgørelse i produktion afventer kørsel. Ikke implementeret. Afventer ejerbeslutninger: A1–A3 (klar til payout), G2-filtertest, G3-valg, ADR-059 og tilgang til browsertest. R3, G1–G3 og ADR-059 er fortsat uafklarede produktionsblokeringer. R4 (aftalegrundlaget, ADR-061), R1 (moms, bilag, rettelser og payout-gavekort, ADR-062) og R2 (20 %-reduktionen fjernes, ADR-063) er forretningsmæssigt afklaret med dokumenterede forbehold (2026-10-17), hvilket ikke er en juridisk, skattemæssig eller bogføringsmæssig validering; af R1 er K05 og K12 implementeret (moms af kommissionen og visningen på bilaget, skabelonversion 3, 2026-10-17, committet) og K06 (historik over momsstatus, schema-version 16, 2026-10-17, committet) og K09 (stamdata på bilaget, skabelonversion 4, ingen migration, 2026-10-17, committet) og rettelsesbilag efter K10/K15 (nummerering ud fra originalen og rettelsesbilag med beløb, skabelonversion 5, ingen migration, 2026-10-18, committet; gavekortdokumenter og regulering af mindre fejl med forklaring er ikke implementeret), testet automatisk; K09's visning af manglende stamdata er runtime-verificeret på Local 2026-10-18 uden skrivninger, og K09's skriveveje er afprøvet af projektejeren samme dag og bekræftet som virkende (kun delvist teknisk dokumenteret: auditposterne 511–514 og at testværdierne er fjernet igen; udfyldte stamdata på et nyt bilag er ikke afprøvet; ADR-062, statusnote 2026-10-18), mens K10/K15 (runtime-test udskudt efter projektejerens beslutning 2026-10-18), K06's registrering af momsstatus og momsscenarierne i K05/K12/K15 ikke er runtime-verificeret; CVR er udskudt fra første version (ADR-062, statusnote 2026-10-18); de øvrige krav er ikke implementeret; for R2 er 20 %-reduktionen fjernet fra beregningen (trin 1), og genberegning og regulering af historiske afregninger findes som særskilte admin-trin (trin 2, schema-version 14, 2026-10-17), og eksport med manifest og checksums findes (trin 3, schema-version 15). R2 er runtime-verificeret på Local 2026-10-17: migration 15, reguleringen fra `R2-000001` afregnet på `AFR-000010`, én komplet eksport med fem kontrollerede downloads, auditposter 502–507 og adgangstests (ADR-063, "Runtime-verifikation"); R1- og R2-arbejdet er pushet 2026-10-18, og CI er grøn på MySQL 8.0.46 (run `39137073798` for commit `cbe55d1`, alle fire jobs), og forbeholdene bevares. R1 blokerede produktionsbrug, indtil den besluttede implementering var gennemført; **2026-10-18** har projektejeren oplyst, at bilaget med skabelonversion 6 er valideret efter en samtale med SKAT og er tilladt, og besluttet, at Payouts (bank og PayPal) må bruges i produktion (ADR-062, statusnote 2026-10-18; mundtlig, ingen skriftlig afgørelse; rettelsesbilag ikke oplyst). Version 1.0.0 (`f014e77`, CHANGELOG) er installeret og aktiveret i produktion af projektejeren samme dag uden fejl (ikke verificeret af AI-agenter); release-workflowet er grønt (run `39149658565`), og draft-releasens ZIP er byte-identisk med den lokale pakke (SHA-256 `5c4f5036cb7de6e0f71211aa6997c5105b27407a533149997fd56f1658a74cbf`). ADR-064 (projektejerens beslutning 2026-10-18, committet som `7d71c81`, testet automatisk, ikke runtime-verificeret): for salg, hvor creatoren ikke var momsregistreret, trækkes salgets faktiske moms fra udbetalingen (omgør ADR-063 pkt. 1 fremadrettet); nye bilag har skabelonversion 6 med den fratrukne moms, udstedte bilag og udførte reguleringer er uændrede, og nye R2-genberegninger er spærret. Se ROADMAP.md, fase 24. **G1 (status 2026-10-16):** 24.3 (runtime på Local, 2026-10-12): gavekortregistrering med afregningsbilag via YITH 4.38.0 verificeret med syntetiske data og ryddet op på den daværende kodestand (seneste commit `14ddfd0` plus ikke-committede ændringer; ikke gentaget på den nuværende `main`; fase 23-rapportens afsnit 16.7). 24.4 (G1 i kode) er integreret i `main` via PR #2, squash-merget som `950890c`, med dokumentationscommit `4b39121`, efter ejerbeslutningerne B2–B5 (2026-10-16) og projektejerens særskilte godkendelse af merge (2026-10-16); B1 er ikke registreret som en særskilt ejerbeslutning; CI er grøn i alle fire jobs (PHP 8.2, MySQL 8.0.46). Det er ikke en release eller deploy. Kuponværnet afviser registrerede payout-gavekort på ordrer i admin og via REST API v3 og afviser fail closed, når de ikke kan kontrolleres; findes der gennemførte gavekort-payouts, og er YITH ikke aktiv, understøttet eller bestået selvtesten, kan også almindelige kuponer i de to kontekster afvises. Visningerne mærker pluginets registrering som ikke bekræftet payout-status. Ikke runtime-verificeret mod rigtig WooCommerce og YITH; kommissionsgrundlaget (model A/B/C) er ikke besluttet; G1 er fortsat produktionsblokering. Local kører med schema-version 16 (kontrolleret read-only 2026-10-18); backup- og gendannelsesproceduren er verificeret (en fuld backup og en isoleret prøvegendannelse før R2-runtime-testen, ADR-063; 2026-10-18 en ny backup med prøvegendannelse før FASE 2's Local-verifikation og en verificeret backup, uden gendannelse, før K09-verifikationen).
- **Fase 25 – Alerts: integration af MerchAlert ✅ (plan godkendt 2026-10-18; fase godkendt 2026-10-24):** Projektejerens beslutning 2026-10-24: fase 25 er godkendt. Alert-API og webhooks godkendes endeligt først efter SparkyBot-tjekket ("Senere"); indtil da er de slået fra pr. creator som standard (ADR-073 pkt. 10) og åbnes kun for udvalgte creators. **2026-10-25:** SparkyBots udvikler har 2026-10-25 bekræftet, at integrationen virker og isolerer korrekt (botten udløses kun af de rigtige produkter); projektejeren har derefter godkendt alert-API og webhooks endeligt (2026-10-25). Adgangen pr. creator er stadig slået fra som standard (pkt. 10). 25.12.5 (produktbilledet som `image` i JSON-webhooken og alert-API'et og som embed i Discord; SparkyBot-udviklerens ønske) er implementeret og testet automatisk; testes på devpage. Release 1.1.0 (25.10.3) udgives samlet med fase 26. projektejerens ældre plugin MerchAlert (købs-alerts i creatorens OBS-overlay med lyd og Twitch-chatbot) integreres i Merch Dashboard som modulet `Alerts`, aktiveret af creatorens kategori, med sektionen "Alerts" i creator-dashboardet og undermenuen "Alerts" i admin; alt om Creator ID udgår, og eksisterende data migreres (ADR-065, Twitch ADR-066, Google Fonts ADR-067 med GDPR-forbehold; [features/alerts.md](features/alerts.md)). 25.1 (ADR'er og docs) er udført og committet 2026-10-18 (`9842c5a`). 25.2 (fundament: modulet, migration 18 `merchboard_alert_events`, kill switch Settings → Alerts, MerchAlert-vagt, capability `merchboard_manage_alerts`, routing ved betalt ordre) er implementeret og committet 2026-10-19; testet automatisk, ikke runtime-verificeret. 25.3 (overlay-siden for OBS og dens offentlige feed, migration 19 `merchboard_alert_overlays`) er implementeret og committet 2026-10-19 (`a9b6bce`, CI grøn); testet automatisk, ikke runtime-verificeret. 25.4 (sektionen "Alerts" i creator-dashboardet: opsætning af overlayet, OBS-URL, ny URL, testalert og indstillingsformularen; REST `/me/alerts/overlay`) er implementeret og committet 2026-10-19 (`f7e486b`, CI grøn); testet automatisk, ikke runtime-verificeret. 25.5 (designeren, fontvælgeren, admin-undermenuen Merch Dashboard → Alerts med fanen "Fonts", Google Fonts i CSP'en; fontbiblioteket i options i stedet for en tabel, ingen migration) er implementeret og committet 2026-10-19 (`952f870`, CI grøn); testet automatisk, ikke runtime-verificeret. 25.6 (lyde: standardlyd og lyd pr. kategori, upload med kontrol af type, størrelse og længde, afspilning i overlayet) er implementeret og committet 2026-10-19 (`9b01cec`, CI grøn); testet automatisk, og projektejeren har afprøvet upload og afspilning i en browserfane på Local (ikke i OBS). 25.6.1 (kort side om side), 25.6.2 (maskeret OBS-URL) og 25.6.3 (lydbibliotek fra admin) er implementeret og committet 2026-10-19 (`0374136`, `8cab8a5`, `f70bdfc`, CI grøn). 25.6.4 (undermenuen "Alerts" med "Overlay-indstillinger" og "Historik"), 25.6.5 (tekststørrelse i boksene: fast, formindsk så teksten passer, eller boksen vokser; nær bunden opad, og billedet følger med) , 25.6.6 (flere lag, justering og fortryd/gentag i designeren; sekundær tekst vises kun, når den er slået til), 25.6.7 (navne på bibliotekslyde) og 25.6.8 (alertens længde efter lyden) er implementeret og committet 2026-10-19 (`385af6b`–`62b7806`, CI grøn). 25.6.9 (tekstanimationer: ind, effekt, ud for hoved- og sekundærtekst, med forhåndsvisning) er implementeret og committet 2026-10-19 (`275287f`, CI grøn). 25.6.10 (tekst med baggrund: gradienter/mønstre, egne billeder og administratorens billedbibliotek) er implementeret og committet 2026-10-19 (`d7c8eb1`, CI grøn). 25.6.11 (hovedteksten rundt om billedet) er implementeret og committet 2026-10-19 (`718df1f`, CI grøn; projektejeren har afprøvet det på Local: virker). 25.7 (historik, gensend, "Stop alle alerts") er implementeret og committet 2026-10-19 (`3fc9098`, CI grøn). 25.8 (Twitch-chatbot med chatbot-badge og chat-identitet: admin-fanen "Chatbot", creatorens Alerts → Chatbot, afsendelse via Action Scheduler, EventSub-chatvindue; schema-version 20) er implementeret 2026-10-20; testet automatisk, ikke runtime-verificeret (kræver en Twitch-app og en testkanal; EventSub-webhooken kan ikke modtages på Local); committet som eksperimentel 2026-10-20 (`eaf4eaa`, `c7be0d9`, CI grøn), og projektejeren har afprøvet den på devpage: "Det virker superfedt med Twitch". 25.8.1 (Kick-chatbot, beslutning): ADR-069 accepteret 2026-10-20 (Kick som ekstern service, én fælles chatbot på tværs af platforme, creatorens Kick-token gemmes krypteret); 25.8.2 (Kick-chatbot og fælles chatbot-motor; schema-version 21) er implementeret 2026-10-20; testet automatisk, ikke runtime-verificeret (kræver en Kick-app og et HTTPS-site; testes på devpage). Projektejeren har afprøvet Kick på devpage 2026-10-20: virker (efter at scopes blev slået til i Kick-appen; fejlkoden vises nu på siden og logges, `fd3e68b`). 25.8.3 (YouTube-chatbot, beslutning): ADR-070 accepteret 2026-10-20 (køb uden stream venter til næste stream, Google-tokens krypteret; committet `7f198bb`). 25.8.4 (YouTube-chatbot; schema-version 22) er implementeret 2026-10-21 og committet som eksperimentel (`b697fbd`, CI grøn). Projektejerens første test på devpage: login og live-tjek virkede, men beskeder blev afvist (403 `forbidden`), fordi teststreamen var privat; derefter er afviste YouTube-beskeder logget med Googles fejltekst og forklaret på siden, og køen tjekker kun ved ordren og én gang efter 5 minutter (projektejerens beslutning 2026-10-21; `1adfe51`, CI grøn). 25.8.5 (privatlivspolitik og vilkår for YouTube-chatbotten på offentlige sider, redigerbare i admin, med godkendelse fra creator og administrator, pladsholdere fra virksomhedsoplysningerne; ADR-071) er implementeret 2026-10-21 og committet som eksperimentel (`2b9a47e`, CI grøn); et afvist live-tjek forklares og logges (`ea5ca51`, CI grøn). Projektejeren har 2026-10-22 bekræftet, at YouTube-chatbotten virker på devpage, og sendt Google Cloud-appen til Googles verificering (afventer). 25.9 er delt i deltrin (projektejerens valg 2026-10-22); 25.9.1 (brugernavn i checkout, klassisk og blok-checkout, slået fra som standard, bag en afkrydsning og kun med en creators produkt i kurven, label og afkrydsningstekst i Settings → Alerts) er implementeret 2026-10-22 og committet som eksperimentel (`793ba29`, `458804d`, CI grøn); projektejeren har testet det i browseren: virker. 25.9.2 (grænser for lydfiler i Settings → Alerts, som MerchAlert, og egne grænser for en enkelt creator på creatorens redigeringsside) er implementeret 2026-10-22 og committet som eksperimentel (`3392e8e`, CI grøn); projektejeren har testet det i browseren: virker. 25.9.3 (fanen Ordrelog med statuskort, perioder, ordreliste og chatstatus; schema-version 23) er implementeret og committet som eksperimentel 2026-10-23 (`a8d2ba8`, CI grøn); projektejeren har tjekket fanen i browseren: korrekt. 25.9.4 (det globale overlay, totalt isoleret fra creators' overlays; ingen migration) er implementeret 2026-10-23 og committet som eksperimentel (`66f488b`, CI grøn); projektejeren har testet det: virker. 25.9.5 (standard-overlays, som creators kan kopiere som udgangspunkt; ingen migration) er implementeret 2026-10-23; projektejeren har testet det: virker. Tilføjelse efter 25.9.5 (projektejerens ønske 2026-10-23): creatorens egne designs i kortet "Designs" øverst på overlay-siden (udseende, tekster og lyde; højst 10; kun creatoren selv; ingen migration) er implementeret 2026-10-23 og committet som eksperimentel (`5036741`, CI grøn); projektejeren har testet det i browseren: virker. 25.9.6 (opsætning af creator-siden: fanen "Creator-siden" med to faste kolonner plus fuld bredde, kort- og feltrækkefølge, kompakt "Designs", træk og slip plus knapper; intet skjules; ingen migration) er implementeret 2026-10-23 og committet som eksperimentel (`73389c7`, CI grøn); projektejeren har testet det i browseren: virker. 25.10 er delt i 25.10.1 import, 25.10.2 slutreview og 25.10.3 release, og slutreviewet (25.10.2) og runtime-testen af hele fase 25 er flyttet til 25.13 (projektejerens ønske 2026-10-23). 25.10.1 (fanen "Import" fra MerchAlert med tørkørsel, backup-bekræftelse, idempotens og audit; ingen migration) er implementeret 2026-10-23 og committet som eksperimentel (`d0e1a1f`, CI grøn). Tilføjelse efter 25.10.1 (projektejerens ønske 2026-10-23): beløbsvariablerne `$Price`, `$LineTotal` og `$Total` i alerts og chat, `$OrderNumber` fjernet, forklaring af hver variabel for creatoren; schema-version 24. Implementeret 2026-10-23 og committet som eksperimentel (`b41bd29`, CI grøn); projektejeren har testet det i browseren: virker. 25.11 ("Hvad er nyt": undermenuen Nyheder, popup og siden Nyheder i dashboardet, ADR-072, schema-version 25) er implementeret 2026-10-23 og committet som eksperimentel (`aa26c25`, CI grøn); projektejeren har testet det i browseren: godkendt. 25.12 er delt i 25.12.1 (API-nøgler og polling) og 25.12.2 (webhooks; ADR-073, projektejerens valg 2026-10-23); 25.12.1 (siden Alerts → API-nøgler, `GET /alerts/api/events`, admin-fanen API, schema-version 26) er implementeret 2026-10-23 og committet som eksperimentel (`9564f5e`); projektejeren har testet det i browseren: godkendt. 25.12.3 (integration med SparkyBot efter udviklerens anbefalinger) er tilføjet som plan 2026-10-23. 25.12.2 (webhooks i SparkyBots format og til Discord, schema-version 27; SparkyBots anbefalinger bygget ind efter projektejerens valg, ét forsøg pr. levering) er implementeret 2026-10-23 og testet automatisk; 25.12.3 (fælles test med SparkyBot-udvikleren) er flyttet til "Senere" 2026-10-24, da svaret kan tage tid. Efter 25.12.2 er kortet "Test" på Webhooks-siden tilføjet 2026-10-24 (`53d1204`, CI grøn). 25.12.4 (adgang pr. creator på admin-fanen API, schema-version 28) er implementeret 2026-10-24 og testet automatisk. 25.13 (slutreview og runtime-test): reviewet er gennemført, og projektejeren har 2026-10-24 besluttet fundene. Rettet i koden: webhooks mod SSRF (værten slås op, kun offentlige adresser, cURL låst til den tjekkede adresse, årsagskoder til creatoren), opt-in-afinstallation sletter alerts' uploadede filer (aldrig MerchAlerts importerede) og annullerer ventende chat- og webhook-jobs, servicerne tjekker selv `merchboard_manage_alerts`, højst 10 chatbot-testbeskeder pr. minut pr. creator, gensend fra Historik virker pr. kanal, OBS-overlayet beholder sin cursor over genindlæsningen efter en ændring af indstillingerne, og importerede alerts vises ikke som nye køb i de live feeds (schema-version 29). Accepteret: Google Fonts-nøglen gemmes ukrypteret, engelske standardtekster på stream, webhookens `total` ved gensendelse af én linje og fem kendte lave risici (features/alerts.md, "Known limitations"). Runtime-testen (del B) ✅ (2026-10-24): projektejeren har testet efter tjeklisten (13 områder, 71 punkter, på Local, devpage med ZIP'en fra `11bb136` og et testsite til afinstallation) og markeret alle 71 punkter OK uden bemærkninger. Ingen rettelser var nødvendige. 25.10.3 (release) er forberedt 2026-10-23: version 1.1.0 og produktionsproceduren i DEVELOPMENT.md; versions-bump, CHANGELOG-sektion og tag `v1.1.0` sættes først efter 25.13 (projektejerens valg). Efter projektejerens test på Local 2026-10-19 (lyden blev ikke hørt i overlayet): den første lyd slår lyde til, og kortet bekræfter, at lyden er gemt; lyden afspilles automatisk i OBS uden klik (en knap til almindelige browserfaner blev fjernet igen efter projektejerens ønske). 25.6.1 (layout med kort ved siden af hinanden), 25.6.2 (maskeret OBS-URL) og 25.6.3 (lydbibliotek fra admin) er tilføjet efter projektejerens ønsker 2026-10-19. Privacy (projektejerens beslutning 2026-10-19): alerts viser kun kundens frivillige brugernavn; fornavnet gemmes ikke længere (statusnote på ADR-065 og ADR-039). Trinene 25.2–25.10 kræver hver sin godkendelse. Se ROADMAP.md, fase 25.
- **Fase 26 – Migrering fra WooCommerce Product Vendors (plan godkendt 2026-10-24, ADR-074):** vendors fra Product Vendors flyttes til Merch Dashboard: en creator pr. vendor med den valgte WordPress-bruger og vendorens produkter, afregningsstart = migreringens tidspunkt for nye creators, og PV-rollerne fjernes i et separat trin. Kommission, udbetalinger og betalingsoplysninger flyttes ikke. 26.1 (tørkørsel, læser kun, gennem Product Vendors' eget API) er committet (`ee2f062`) og bekræftet af projektejeren på Local med Product Vendors 2.4.9 (administratorerne læses med `get_vendor_admins()`). 26.2 (migreringen: "Flyt vendors" med backup-bekræftelse og fingerprint; creator, brugerkobling, afregningsstart én gang og produktkobling; genkørsel uden dubletter) er committet og testet af projektejeren på Local. 26.2.1 (produktkategorien: migreringen kobler også en produktkategori pr. vendor, foreslået ud fra vendorens produkter, så nye produkter og salg kobles automatisk; projektejerens ønske 2026-10-24) er implementeret og testet automatisk. 26.3 ("Fjern Product Vendors-rollerne" for de bekræftede migrerede brugere; kræver også `promote_users`) er implementeret 2026-10-24 og testet automatisk. 26.4: reviewet er gennemført 2026-10-25, og rettelserne (projektejerens valg 2026-10-25: kategoriens konsekvens vises og kun egne kategorier foreslås, en genkørsel kobler aldrig igen, hvad administratoren har fjernet, administratorer uden PV-rolle springes over; desuden lås mod samtidige kørsler, genoptagelse af en afbrudt kørsel og rollefjernelse kun for den koblede bruger; ADR-074 pkt. 12) er implementeret og testet automatisk. Runtime-testen af fase 26 ✅ (2026-10-25): projektejeren har testet på Local med seed-dataene og markeret 41 af 42 punkter OK uden bemærkninger; backuppen før testen (punkt 1.1) er sprunget over. Release 1.1.0 for fase 25 og 26 er godkendt af projektejeren 2026-10-25: versions-bump, CHANGELOG-sektionen og tagget `v1.1.0` er sat; draft-releasen testes på staging og udgives af projektejeren (DEVELOPMENT.md, "Release 1.1.0"). Tagget `v1.1.0` peger på `6c14149` (CI grøn, run `40149123537`); release-workflowet er grønt (run `40150330443`), og draft-releasens ZIP er byte-identisk med den lokale pakke (SHA-256 `1f5c72bbf382c5d3cb3c022808910954a1599dd85bf1e0cdd7d7a2fc0ee38ad2`). **Produktion (2026-10-25):** projektejeren har oplyst, at opdateringen til 1.1.0 på hjemmesiden er gået uden problemer, og at importen fra MerchAlert og migreringen fra Product Vendors fungerede. Projektejerens tal fra siderne: **Seneste migrering** 25. oktober 2026 kl. 2:34 (13 creators oprettet, 2 eksisterende creators brugt, 12 produktkategorier koblet, 124 produkter koblet, 7 produkter efterladt hos en anden creator, 0 fejlede); **Seneste import** fra MerchAlert 25. oktober 2026 kl. 2:39 (16 creators, 10 alerts og 9 chatbeskeder tilføjet). Ikke alle oprindelige creators kom med; projektejeren har oprettet de resterende manuelt. AI-agenter har ikke verificeret produktionen. Draft-releasen var endnu ikke udgivet på GitHub ved registreringen.

0. **Fase 23 – Payouts og gavekort (2026-10-10):** trin 23.2, 23.3, 23.4 (REST `/me/payouts`) 23.5 (dashboardsektionen "Udbetalinger"), 23.6 (admin "Payouts"), 23.7 (payout-gavekort) og 23.8 (afregningsbilag, 2026-10-11) er implementeret og committet (`8519bd7`, 2026-10-12) (ADR-054–058 og ADR-060 accepteret med D1, D2, D3, D5, D6, D7-a/b/c/e og D8–D11 (foreløbigt); `LedgerCreatorPayouts`, schema-version 11, afregningsbilag `AFR-`, payout-services, kryptering, capabilities, audit, `GiftCardProvider` og `YithGiftCardProvider`). YITH-runtime-testen er udført på Local og ryddet op (rapportens afsnit 16.5): registreringen virker, men **G1 er ikke opfyldt**, G2 er bekræftet som ihændehaverkode, og G3 har huller; **G1–G3 og R1 er produktionsblokeringer**, og D7-d er ikke godkendt. Afregningsbilag er foreløbige og ikke godkendt af revisor/SKAT (R1–R4). 23.9 (docs, runtime på Local og final review) er gennemført 2026-10-12: Local verificeret mod baseline før og efter, runtime-test af payouts og afregningsbilag med syntetiske `MB-T23`-data, oprydning, fuld validering. Fase 23 er committet (`8519bd7`) og pushet; CI for commit `14ddfd0` (run 38240753611, 2026-10-12): alle fire jobs grønne (PHP lint og statisk analyse, PHP-integration på MySQL 8.0.46, PHP 7.2-syntakstjek, JS lint/typer/tests/build), så MySQL 8 er verificeret. Ikke verificeret: browserbaseret UI-test. Fase 23 er **ikke** produktionsgodkendt (R1–R4, G1–G3, ADR-059). **ADR-059 (opbevaring af payout-historik ved afinstallation) er uafklaret og skal besluttes før produktionsbrug.** Planlægning: plan og ADR-udkast (ADR-059 Foreslået; ADR-054–058 og ADR-060 accepteret) i [reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md). 12 planlægningsbeslutninger er godkendt. Gavekort oprettes manuelt og valideres via en udskiftelig adapter, og deres værdi er det endelige payout-beløb efter ADR-049 uden tillæg eller fradrag af moms. Afregningen skal dokumenteres med et afregningsbilag på creatorens vegne (omvendt fakturering; brugeroplyst mundtlig vejledning fra SKAT, ikke juridisk eller regnskabsmæssigt godkendt; ét bilag pr. payout er den foreløbigt anbefalede model, med tekniske forslag til transaktionssikker nummerering, uforanderlige bilag og korrigerende bilag; åbne punkter prioriteret: aftalegrundlag (aftaler indgås uden for Merch Dashboard og dokumenteres før produktion; intet accept-flow i fase 23, digital accept er en mulig senere forbedring), momsstatus og obligatoriske oplysninger, rettelser/refunds/kreditnotaer, stamdata, opbevaring og adgang, nummerering/periode/valuta; moms, formkrav og bogføring er ikke godkendt). Økonomiske invariants, grænsetilfælde og blokeringer for implementering og produktion er samlet i rapportens afsnit 14, og ejerbeslutningerne D1–D4 og G1 med anbefalinger (ikke vedtaget), implementeringsrækkefølge og beslutningsoversigt i afsnit 15; beslutningsregister (D1, D2, D3 og D6 godkendt; øvrige åbne), runtime-testprotokol for YITH WooCommerce Gift Cards (udført 2026-10-10/11 undtagen trin 9; resultater i 16.5) og sporene A/B/C i afsnit 16; kvalitetssikring, D10–D11 og readiness i afsnit 17; plan for en fake `GiftCardProvider`-adapter (uden YITH, `MB-T23`, G1/G2) med gennemgang og implementeringsklarhed for spor B i afsnit 18 (afventer ejerens godkendelse af ADR-forslagene); YITH WooCommerce Gift Cards 4.38.0 er den første integration (på Local kun aktiveret under runtime-testen og deaktiveret igen). Før implementering afventer: gavekortbeslutningerne (payout-grundlag, begrænsning til creatoren, udløb, restværdi, annullering, testdata) og revisor/jurist-afklaringer, opbevaring og opt-in-uninstall (ADR-025), regnskabsmæssig validering af 20 %-reglen (ADR-049) og ADR-052's samspil med gennemførte payouts.
1. **Beslutning om sales-volumen pr. creator** (åbent spørgsmål 11), før en eventuel arkitekturændring for statistikken.
2. **Senere (uprioriteret):** se ROADMAP.md. Fuld afstemning af ledgeren mod WooCommerce er en senere job-type uden for fase 18 (ADR-037 pkt. 11).

## Known bugs

- ✅ **Ordrehistorikken, ordrens side (fundet 2026-10-16, rettet 2026-10-16 i `77c659e`):** en databasefejl ved læsning af ordrens ledger-rækker blev vist som "Merch Dashboard har ingen gemt historik for ordre #N." i stedet for en fejl, fordi `SalesRepository::entries()` behandlede et tomt svar fra `wpdb::get_results()` ved en SQL-fejl som ingen rækker. Fejlen fandtes også før PR #2. **Rettelse:** `entries()` kontrollerer nu også `$wpdb->last_error` og kaster den eksisterende `DatabaseException`. Ordrens side viser derfor ordrehistorikkens fejlmeddelelse, og en synkronisering, hvis ledger-læsning fejler, rulles tilbage og registreres som `db_error` i stedet for at planlægge ud fra en tom ledger. Regressionstests med en simuleret SQL-fejl i det isolerede testmiljø: `SalesRepositoryTest` (repositoryet og synkroniseringen) og `OrderHistoryAdminTest` (ordrens side). Pushet til `main`; CI er grøn i alle fire jobs (run `38891031636`, MySQL 8.0.46). Ikke runtime-verificeret i Merch Dashboard Local. **Samme rettelse for `cycle_state()` og `taxes_for_order()` (2026-10-16, `4f6a737`):** begge skelner nu en SQL-læsefejl fra et legitimt tomt resultat via `$wpdb->last_error` og kaster den eksisterende `DatabaseException`. Synkronisering, sletning og backfill registrerer fejlen som `db_error` efter de eksisterende regler for markør og log (ved sletning kun log); preview returnerer `db_error` uden markør eller log; en fejl før låsen standser synkroniseringen, i stedet for at ordren behandles som ny, og en fejl i transaktionen rulles tilbage, så der ikke skrives rækker uden cyklus- eller skattegrundlag. Ordrens side viser fejlmeddelelsen i stedet for "Ingen cyklushændelser.". Regressionstests i `SalesRepositoryTest` og `OrderHistoryAdminTest`. Pushet til `main`; CI er grøn i alle fire jobs (run `38940198511`; MySQL 8.0.46: 777 tests, 25.123 assertions, de samme to sprungne tests som tidligere). Ikke runtime-verificeret i Merch Dashboard Local.

Kendte begrænsninger står under Technical debt.

## Technical debt

| Emne | Beskrivelse | Handling |
| --- | --- | --- |
| npm audit | 14 advisories (8 moderate, 6 high) i dev-dependencies (`@wordpress/scripts`, `@wp-playground/cli` og deres transitive pakker). Ingen i fase 13's nye pakker. Påvirker ikke det distribuerede plugin. | Tjek ved hver opdatering af `@wordpress/scripts`/`@wp-playground/cli` |
| Versionskrav to steder | `MIN_PHP`/`MIN_WP` i `Requirements` skal holdes synkront med plugin-headeren manuelt | Overvej en unit-test, der læser headeren og sammenligner (lille, kan tages i fase 3) |
| Pre-release WP-versioner | `version_compare( '6.7-RC1', '6.7' )` betragtes som for lav, så en RC af præcis minimumsversionen viser notice | Accepteret. Påvirker kun test af pre-releases. |
| MySQL-verifikation | MariaDB 10.11.19 er verificeret lokalt (fase 7), og **MySQL 8.0.46** i CI (`PHP integration (MySQL)`): 111 tests i CI #22 og i release-workflowet for `v0.1.0`; 180 tests grønne på `c059bc3` (fase 17, 2026-09-27). Staging- og produktionsversionen er ikke noteret. | Notér versionen fra staging/produktion (åbent spørgsmål 2) |
| Aktiveringslog i Playground | Info-posten fra aktivering i Playgrounds blueprint-trin kan ikke observeres (trinnet kører før `woocommerce_init` og uden for `debug.log`-omdirigeringen). Dækket af unit-tests. | Verificér ved rigtig admin-aktivering på staging (fase 16) |
| Dinglende `user_id` efter fejlet frigivelse | Løst i fase 8 for normal sletning. Kun hvis frigivelsen fejler (databasefejl, MyISAM), peger creator'en på en slettet bruger. Fejlen logges, linket giver ingen adgang, og admin kan frakoble manuelt. Der er intet automatisk genforsøg. | Accepteret. Overvej et oprydnings-tjek i Overview (fase 9). |
| WooCommerce og roller uden `edit_posts` | Med WooCommerce aktiv sendes brugere uden `edit_posts`, `manage_woocommerce` eller `view_admin_dashboard` fra wp-admin til "Min konto" (WooCommerce' egen regel). En rolle med kun `merchboard_manage_creators` kan dermed ikke nå siden. | Dokumenteret. Rolle-tildeling via settings i fase 12. |
| Multisite: uninstall | Afinstallation sletter kun det aktuelle sites data (også ved opt-in). Andre sites i et netværk beholder deres tabeller, options og roller. Ingen risiko for fremmede data, men heller ingen fuld oprydning. | Multisite er ikke understøttet. Kræver en beslutning, hvis det bliver relevant. |
| Udgåede capabilities | Uninstall fjerner kun de præcise navne i `Capabilities::all()`. Udgår en capability senere, skal den fortsat stå på oprydningslisten. | Husk ved ændring af `Capabilities` (ADR-025) |
| Multisite: bruger fjernet fra et site | WordPress fyrer `deleted_user` også, når en bruger kun fjernes fra et site. Brugeren findes stadig, så linket bevares. Uden rolle på sitet er der ingen adgang. | Multisite er ikke understøttet. Revurder ved behov. |
| Samtidig kobling og sletning | Kobles en bruger i samme øjeblik, som den slettes, kan linket pege på en slettet bruger. Det giver ingen adgang. | Accepteret (meget sjældent) |
| Sales ledger på SQLite/Playground | Ikke understøttet: `SalesRepository` bruger MySQL/MariaDB-funktionerne `GET_LOCK()`, `IS_USED_LOCK()` og `CONNECTION_ID()`, som ikke er afklaret i WordPress' SQLite-integration. Uden dem kan låsen og forbindelseskontrollen ikke garanteres. Repositoryet forventes at fejle lukket (`DatabaseException`, når låsen ikke kan tages), men det er ikke verificeret på SQLite (OPEN). Ingen alternativ låsemekanisme. | Accepteret teknisk begrænsning (fase 18). Playground bruges ikke til at verificere sales ledger. |
| Transaktioner uden InnoDB | Fail closed (ADR-024): creator-ændringer afvises på MyISAM. Rollback verificeret på MariaDB og SQLite. | Accepteret krav. Dokumenteret i DATABASE.md. |
| Genforbindelse midt i en transaktion | Mister `wpdb` forbindelsen midt i en transaktion, genforbinder den og fortsætter uden transaktion. Meget sjældent. | Accepteret. Revurder ved problemer på staging. |
| Emoji på legacy `utf8mb3`-tabeller | `wpdb` afviser display names med 4-byte-tegn. Admin ser den tekniske fejl i stedet for en valideringsbesked. Ingen datakorruption. | Tabellerne oprettes som `utf8mb4` på moderne sites. Valideringsbesked kan tilføjes senere (ikke gjort i fase 10). |
| Persistent object cache og migrationslås | Låsen arbejder direkte på databasen og rydder kun sin cache-nøgle. Samspil med fx Redis er ikke testet. | Staging (fase 16), hvis produktionen bruger object cache |
| Creator med kun `merchboard_view_logs` | En ren creator, der også har fået `merchboard_view_logs` (men ikke `merchboard_manage`), sendes væk fra wp-admin og kan ikke se Audit log (ADR-026). | Giv også `merchboard_manage`, eller revurder reglen, hvis behovet opstår |
| Sessioner ved deaktivering | En deaktiveret creator er stadig logget ind i WordPress. Dashboardet giver 403 fra næste request, men sessionen afsluttes ikke. | Accepteret. Valgfri "log alle sessioner ud" er en fremtidig forbedring. |
| Standard-slug og eksisterende side | Slug-valideringen gælder kun ændringer i Settings. Findes en side med slug `creator-dashboard` allerede ved aktivering, vinder dashboardet (reglen ligger øverst), og siden kan ikke nås på sin URL. | Vælg en anden slug i Settings. Overvej en advarsel på Overview. |
| Hosting-cache | Dashboardet sender `no-cache`-headers. En aggressiv side-cache (CDN, Varnish) skal stadig bypasse `/creator-dashboard/*` og indloggede brugere. | Tjek ved staging (fase 16) |
| Administratorer uden `administrator`-rolle | Sites uden standardrollen får ikke plugin-admin-caps automatisk (warning logges) | Tildel manuelt. Settings-baseret tildeling til andre roller kommer med Access-settings (fase 12). |
| React-version | WordPress 6.7 leverer React 18.3, nyere WordPress React 19, og typerne og Jest bruger React 19. Koden bruger kun fælles API'er. | Test på WordPress 6.7 ved staging (fase 16) eller hæv minimumsversionen |
| Sporadisk WooCommerce-notice i Playground | Én `_load_textdomain_just_in_time`-notice for `woocommerce` blev set én gang ved opstart af et frisk Playground-site. Den kunne ikke genskabes ved en ny kørsel. Pluginet kalder ingen WooCommerce-oversættelser. | Hold øje ved næste fase |
| Profilfelter ved permanent sletning af creator | Der findes ingen hard delete af creators. Opt-in-uninstall dropper `merchboard_creatormeta` sammen med de øvrige tabeller. | Revurder, hvis hard delete indføres |
| Oversættelser skal holdes ajour | `merchboard-da_DK.po` skal opdateres, når UI-strenge ændres (`npm run i18n`, derefter oversæt nye strenge). `TranslationsTest` fejler, hvis en streng mangler. JSON-filnavnet afhænger af stien `build/dashboard.js`. | Kør `npm run i18n` ved strengændringer |
| Creators uden personligt sprog | Dashboardet følger sitets sprog. En creator på et engelsk site kan ikke vælge dansk (wp-admin er blokeret). | Revurder, hvis et flersproget behov opstår (fx sprogvalg i Profile) |
| Metadata-læsefejl | `get_metadata()` giver ingen fejlinformation. En fejlet læsning af bio/links vises som tomme felter. Skrivninger verificeres og fejler lukket. | Accepteret (profilfelter er ikke adgangsstyrende) |
| Tørkørsel i kategoriafstemningen | "Run a dry run" i Category reconciliation kører synkront i admin-requesten (GET) over alle relevante produkter og igen ved bekræftelsen. Pr. produkt læses produktet, én mapping pr. direkte kategori (`CreatorCategoryRepository::find()`, ingen samlet forhåndsindlæsning i batchen) og evt. creatoren. Store kataloger kan give lange svartider eller timeout. | Mål på et realistisk katalog. Overvej `PreloadedMappings` og cache af creator-status pr. tørkørsel (kræver godkendelse). |
| Fingeraftryk i kategoriafstemningen | Fingeraftrykket dækker tællingerne og højst de første 500 forventede ændringer og 500 "needs attention"-poster (`CategoryReconciliationBatch::MAX_CHANGES`); `*_truncated` indgår ikke. En ændring ud over nr. 500 med uændrede tællinger opdages ikke som forældet. Jobbene udfører aldrig en gemt plan, men evaluerer den aktuelle tilstand. | Accepteret indtil videre. Udvid evt. med et hash over alle poster. |
| Samtidige fulde afstemninger | Dedup gælder kun et ventende startjob med identisk payload. En ny fuld afstemning kan starte, mens en tidligere kører; de får hver sit `run_id` og sin egen `category_sync_completed` (ADMIN.md). Ufarligt pga. idempotens, men dobbelt arbejde. | Accepteret. |
| Produktfejl i fuld afstemning | Et produkt, der ikke kan afstemmes, logges og tælles som `errors`; det gentages ikke inden for kørslen. Kun en fejlet hel side gentages (højst 3 gange efter 1, 5 og 15 minutter) (ADMIN.md). | Accepteret. Kør en ny fuld afstemning efter at have rettet årsagen. |
| Tekniske logs uden WooCommerce | Kun i `debug.log`/serverlog, ikke i wp-admin | Accepteret (ADR-021). Revurder, hvis sites uden WooCommerce bliver relevante. |

## Godkendte eksterne services

Kun disse eksterne services er en del af projektet. Alt andet kræver eksplicit godkendelse og en ADR (ADR-016).

| Service | Formål |
| --- | --- |
| GitHub (`CaileanTV/CCMerchDashboard`) | Versionsstyring, backup og CI (GitHub Actions) |
| wordpress.org / Composer / npm registries | Download af WordPress, WooCommerce (kun i Playground), WordPress core til integrationstests og dev-dependencies |
| archive.mariadb.org | Download af den portable MariaDB til lokale integrationstests (fastlåst version og SHA-256, kun dev). Godkendt af projektejeren 2026-09-24 (ADR-024). |
| Twitch (`id.twitch.tv`, `api.twitch.tv`) | Alert-chatbot: OAuth for én bot-konto og chatbeskeder i creatorens kanal. Godkendt af projektejeren 2026-10-18 (ADR-066). Implementeret i trin 25.8. |
| Kick (`id.kick.com`, `api.kick.com`) | Alert-chatbot: OAuth for creatorens kanal og chatbeskeder. Godkendt af projektejeren 2026-10-20 (ADR-069). Implementeret i trin 25.8.2. |
| YouTube Data API v3 og Google OAuth (`accounts.google.com`, `oauth2.googleapis.com`, `www.googleapis.com/youtube/v3`) | Alert-chatbot: OAuth for bot-kontoen og creatorens kanal, live-tjek og chatbeskeder. Godkendt af projektejeren 2026-10-20 (ADR-070). Implementeret i trin 25.8.4. |
| Google Fonts (`www.googleapis.com/webfonts`, `fonts.googleapis.com`, `fonts.gstatic.com`) | Fontkatalog til admin og fonte i alert-overlay og designer. Godkendt af projektejeren 2026-10-18 med GDPR-forbehold (ADR-067). Implementeret i trin 25.5. |
| Creatorens egne webhook-modtagere (fx SparkyBot, Discord) | Udgående webhooks med creatorens købs-alerts, kun til HTTPS-adresser, creatoren selv angiver. Merch Dashboard har ingen konto eller aftale med modtagerne (ADR-073 pkt. 9). Implementeret i trin 25.12.2. |
| GitHub (`CaileanTV/MerchAlert`) | Kun læsning som funktionel reference til integrationen af alerts. Tilladt af projektejeren 2026-10-18 (ADR-065, AI-DEVELOPMENT.md). |

**Eksplicit fravalgt:** Dinero og Google Drive. Ingen integration, ingen data ind eller ud, ingen backup, og connectors må ikke aktiveres på projektets vegne.

## Åbne spørgsmål

Skal besvares af projektejeren. Fasen, hvor svaret senest er nødvendigt, står i parentes.

1. ✅ **Navn/prefix – lukket (ADR-018):** Produktnavn `Merch Dashboard`, teknisk prefix `merchboard`, PHP-namespace `MerchBoard\`. Låst før fase 3. Den tidligere midlertidige konvention `ccmerch` er migreret i hele repo'et.
2. **Hosting – delvist besvaret:** Dev og produktion kører **PHP 8.3** (minimum forbliver 8.2, ADR-003). Åbent: Hvilken **MySQL/MariaDB-version** og hvilket charset/collation? (Fase 7 verificerede MariaDB 10.11.19 lokalt. Den lokale version bør matche produktionen, når den kendes.) Findes der et eksisterende WooCommerce-produktionssite, som pluginet skal installeres på? (fase 7 / 16)
3. ✅ **TypeScript – lukket (fase 13, ADR-027):** Ja. Dashboardet skrives i TypeScript (strict) med React og `@wordpress/scripts`.
4. **Teams:** Kan en creator have flere brugere (fx manager)? Fase 8 er bygget med én bruger pr. creator (ADR-020). Teams vil kræve `merchboard_creator_members`, og ændringen bliver lokal til `CreatorContext` og repositoriet. (før fase 14)
5. **Revenue-model – delvist besvaret (ADR-037, 2026-09-28):** Omsætning er ordrelinjens beløb efter rabatter, ekskl. moms, fragt og gebyrer, og de tællende ordrestatusser er en central indstilling, der kun gælder fremadrettet. Åbent: én creator pr. produkt (v1) eller collabs med split?
6. ✅ **Privacy – lukket (ADR-039, 2026-10-01):** Creators ser ingen kundedata, heller ikke land; det aktuelle produktnavn vises, ellers ordrelinjens gemte navn for et slettet produkt. Bekræftet af virksomheden. Et muligt ekstra checkoutfelt er et åbent designpunkt uden for ADR-039.
7. ✅ **UI-sprog – lukket (fase 15):** Engelske kildestrenge og dansk oversættelse via WordPress i18n. Dashboardet vises på sitets sprog, admin på brugerens.
8. ✅ **Dashboard-URL – lukket (fase 12):** `/creator-dashboard/`, og slug'en kan ændres under Merch Dashboard → Settings.
9. ✅ **Lokal persistent WordPress – lukket (2026-09-26):** Projektejeren har udpeget LocalWP-sitet **Merch Dashboard Local** (`http://merchboard.local`: WordPress 7.1.2, PHP 8.2.29, MariaDB 10.11.18, WooCommerce 10.3.8, pluginet via junction til repoet) som projektets officielle lokale WordPress/WooCommerce-testmiljø. Playground bruges fortsat til flygtige smoke-tests. Andre LocalWP-sites er uden for scope, og staging og produktion må ikke bruges af AI-agenter. Se [DEVELOPMENT.md](DEVELOPMENT.md#lokal-wordpress-localwp-merch-dashboard-local). **Observeret 2026-10-07 (fase 20, trin 9):** sitet kører nu WordPress 7.1.3 og WooCommerce 11.1.2 (opdateret uden for projektets verifikationer), PHP 8.2.29, MariaDB 10.11.18, HPOS til; creator 1 er koblet til bruger 1 og har ikke-syntetiske ledger-rækker. Pluginet understøtter WooCommerce ≥ 10.3.
10. ✅ **Audit-retention – lukket for v0.1.0 (ADR-029):** Audit-records bevares ubegrænset i v0.1.0, uden automatisk retention eller sletning. Det er ikke en produktionsbeslutning: en retention-politik for produktion (periode og GDPR-begrundelse) skal besluttes før produktionsbrug og registreres i en ny ADR.
11. **Sales-volumen pr. creator (åben, fase 20 trin 8c, 2026-10-07):** Hvor mange ordrer eller ledger-rækker pr. år har den største forventede creator? Repoet dokumenterer intet volumenmål, så ADR-040's krav om p95 < 200 ms uden cache (et år dagligt) kan ikke erklæres opfyldt. Målt kapacitet med den nuværende implementation: cirka 40.000 ledger-rækker pr. creator pr. år (MariaDB 10.11.19). Under det: kravet kan erklæres opfyldt med en statusnote i ADR-040. Over det: et dagsaggregat kræver en ny ADR. MySQL 8.0 er ikke målt. (før produktion)

## Next recommended steps

1. ✅ Releasen "Merch Dashboard 0.1.0" er udgivet på GitHub (vist som "Latest" ved kontrol 2026-09-28).
2. Notér MySQL/MariaDB-version og charset fra staging (Værktøjer → Webstedets tilstand → Info → Database) i åbent spørgsmål 2.
3. Før produktionsbrug: beslut en retention-politik for audit-records (ADR-029, ny ADR). v0.1.0 bevarer dem ubegrænset.
4. ✅ Fase 19 og fase 20 er afsluttet. Næste: projektejeren fastsætter et volumenmål pr. creator (åbent spørgsmål 11), så ADR-040's ydelseskrav kan afgøres; derefter næste fase efter projektejerens prioritering.
