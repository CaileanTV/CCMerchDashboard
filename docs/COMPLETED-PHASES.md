# Færdige faser

Faser, der er bygget og udgivet, i rækkefølge efter fasenummer. Udgivelser uden egen fase står efter den fase, de fulgte. Igangværende og kommende faser og de uprioriterede opgaver står i [ROADMAP.md](ROADMAP.md).

Enkelte trin i de ældre faser står stadig med 🔄, 📝 eller "ikke runtime-verificeret" fra dengang de blev skrevet. De er udgivet og i brug. De punkter, der stadig er åbne, er samlet under "Åbne punkter fra færdige faser" i ROADMAP.md.

## Områder (oprindelig oversigt)

Den oversigt over områder, roadmappet startede med. Statusnoterne er fra dengang.

| Område | Faser | Milepæl |
| --- | --- | --- |
| Foundation | 1-2 | Tooling, docs og plugin-bootstrap |
| Data & core services | 3-4 | Migrationer og creator-tabel (✅ fase 3), logging og fejlhåndtering (✅ fase 4) |
| Authentication & permissions | 5-8 | Roller og capabilities (✅ fase 5), creator-administration (✅ fase 6), database-hardening og integrationstests (✅ fase 7), creator access (✅ fase 8) |
| Admin | 9-11 | Menu, settings, creator-administration, logs |
| Creator Dashboard | 12-15 | Route/shell, frontend-fundament, profil, overview → **MVP** |
| Deployment | 16 | Release-pipeline og staging (✅ fase 16, `v0.1.0`; `v1.0.0` 2026-10-18) |
| WooCommerce | 17-19 | Produkt↔creator (✅ fase 17), sales ledger (✅ fase 18), produkter/ordrer i dashboard (✅ fase 19) |
| Statistics | 20 | Salgsanalyse og grafer (✅ fase 20) |
| Branding & Themes | 21 | Admin-styret logo, seks dashboard-temaer og branded login (i gang) |
| Creator pricing | 22 | Creator-profit = WooCommerce-salgspris × markup %, udbetaling efter momsstatus (× 80 % uden momsregistrering), produktmarkup og historiske snapshots; Merch Dashboard skriver aldrig priser (i gang) |
| Payouts og gavekort | 23 | Creator-anmodninger om udbetaling (bank, PayPal, manuelt oprettet gavekort valideret via en udskiftelig pluginadapter; YITH WooCommerce Gift Cards anbefalet), reservation, admin-behandling og sikker opbevaring (planlægning) |
| Alerts | 25 | MerchAlert integreres: købs-alerts i creatorens OBS-overlay med lyd og chatbot på Twitch, Kick og YouTube, aktiveret af creatorens kategori, som sektion i creator-dashboardet, plus alert-API og webhooks til creatorens egne bots (✅ godkendt 2026-10-24; alert-API og webhooks endeligt efter SparkyBot-tjekket; udgives med fase 26 som 1.1.0; ADR-065–067, ADR-069–073) |
| Migrering | 26 | Vendors fra WooCommerce Product Vendors flyttes til Merch Dashboard: creator, brugerkobling, produkter og produktkategori (✅ udgivet i 1.1.0, kørt i produktion 2026-10-25) |
| Oprydning og admin-værktøjer | 27 | Importen fra MerchAlert og migreringen fra Product Vendors fjernes igen; "Se som creator" (impersonation) og sletning af creators (planlagt) |
| Kategori og rabatkode | 28 | Creatorens forslag til produktkategorien med godkendelse og den plugin-styrede rabatkode (✅ udgivet i 1.3.0/1.3.1) |
| Notifikationer | 29 | E-mail i butikkens design og klokken i dashboardet, admin-side med til/fra og eksempler (plan godkendt 2026-10-27; udgives som 1.4.0; ADR-079) |
| Produktdesigner | 30 | Creatorens egen produktdesigner med grundprodukter, godkendelse og kataloger (plan godkendt 2026-10-28; ADR-080–087) |
| Alert-designer 2.0 | 31 | Enklere alert-designer: lærred, sidebjælke, layouts, variationer og oplæsning (plan godkendt 2026-11-03; ADR-088–089) |
| Selvoprettelse | 32 | Creators opretter sig selv, accepterer aftalepapiret og går live efter godkendelse; 14 dages prisvarsel (plan godkendt 2026-11-06; ADR-091–094) |
| Senere | – | Integrations, campaigns, support, reporting, hardening, E2E og egen login-skærm |

---
## Fase 1 – Project foundation ✅

Analyse, dokumentation, dev-tooling (Composer, PHPCS/WPCS, PHPStan, wp-scripts/ESLint/Prettier), Playground-miljø og CI.

---

## Fase 2 – Plugin bootstrap ✅

- **Mål:** Pluginet booter via et modulsystem uden funktionalitet.
- **Leveret:** `MERCHBOARD_VERSION` og dobbelt-load-guard i hovedfilen, PHP-/WP-versionstjek med admin notice (PHP 7.2-syntaks, CI-tjekket), egen PSR-4-autoloader (ADR-017, erstatter den planlagte Composer-autoload ved runtime), `Plugin`, `Container`, `Module`-interface, HPOS-kompatibilitetserklæring, `uninstall.php`-skelet, `.distignore`, PHPUnit + Brain Monkey (38 unit-tests), PHPStan på `src/`, `uninstall.php` og `tests/`, samt `npm test`/`composer test` i CI.
- **Flyttet til senere faser**, fordi de ikke har en funktion endnu: activation hook (→ fase 3), deactivation hook (→ fase 4), load af text domain (→ fase 15). Se [ARCHITECTURE.md §5](ARCHITECTURE.md#5-boot-flow).
- **Done:** Pluginet aktiveres, deaktiveres og genaktiveres uden notices eller fatals i Playground (WP_DEBUG). Tests og lint er grønne.

---

## Fase 3 – Database-fundament og creator-tabel ✅

- **Mål:** Versionerede migrationer, creator-schema og et sikkert creator-datalag.
- **Leveret:** activation hook → `Installer`, versionstjek på `plugins_loaded` (før moduler), `Tables` (whitelist), `Schema`/`Migration`/`Migrator` (heltalsversion `merchboard_db_version`, lås og version gemt efter hver succes), migration 1 `merchboard_creators`, `Creator`, `CreatorStatus` (`active`/`inactive`), `CreatorRepository` (find, find_by_user_id, create), `CreatorsModule` og uninstall-politik (bevar data). 113 unit-tests. Runtime-verifikation i Playground/SQLite. ADR-019 og ADR-020.
- **Ændret i forhold til den oprindelige plan:** `merchboard_creatormeta` er flyttet til fase 14 (profilfelter). Entity, enum og et minimalt repository er rykket frem fra fase 6. `slug` og `created_by` er udeladt, indtil der er et behov. Statusmodellen er `active`/`inactive` i stedet for `active`/`suspended`/`archived`. Et separat `Activator`/`Upgrader` er samlet i `Installer`.
- **MySQL/MariaDB:** MariaDB 10.11.19 verificeret i fase 7. MySQL 8.0 verificeres i CI-jobbet `PHP integration (MySQL)` (senest 8.0.46, grøn), og staging kommer i fase 16 (se [DATABASE.md](DATABASE.md#mysqlmariadb-vs-playground-sqlite)).

---

## Fase 4 – Logging og fejlhåndtering ✅

- **Leveret:** `Logger`-interface (debug/info/warning/error), `PluginLogger` (tærskel fra `WP_DEBUG` + filter `merchboard_log_level`), `LogContext` (maskering af følsomme nøgler, sikre exceptions og fjernelse af kontroltegn), backends `WooCommerceLogWriter` (efter `woocommerce_init`) og `ErrorLogWriter` (fallback), `DatabaseException::context()`, og at `Migrator`/`Installer` logger migrationsfejl én gang i stedet for via `error_log()`. 165 unit-tests. Playground med og uden WooCommerce. ADR-021.
- **Ændret i forhold til den oprindelige plan (ADR-021 erstatter ADR-012):** ingen `merchboard_logs`-tabel, ingen channels og ingen retention-cron. Audit trail flyttes til fase 6 som egen tabel, deactivation hook til fase 12 (der er ingen cron at rydde op).

---

## Fase 5 – Roller og capabilities ✅

- **Leveret:** `Capabilities` (konstanter og definitioner), rollen `merchboard_creator` (præcis `read` + `merchboard_access_dashboard`), admin-caps `merchboard_manage`, `merchboard_manage_creators` og `merchboard_manage_settings` på `administrator`, `RoleManager` (deklarativ, idempotent sync, eskaleringsværn, egen version `merchboard_roles_version`) integreret i `Installer` (aktivering og versionstjek). 204 unit-tests. Playground med og uden WooCommerce (rigtig `user_can()`). ADR-022.
- **Ændret i forhold til den oprindelige plan:** `merchboard_view_logs` → fase 11. `map_meta_cap` for `merchboard_view_creator`/`merchboard_edit_creator` → fase 8 (kræver creator-record/status). Oprydning ved uninstall → fase 9 (opt-in). Se [USER-ROLES.md](USER-ROLES.md#udskudt-dokumenteret-ændring-i-forhold-til-den-oprindelige-fase-5-plan).

---

## Fase 6 – Creator-administration og audit trail ✅

- **Leveret:** migration 2 `merchboard_audit_log`, `AuditAction`/`AuditTrail`/`AuditRepository` (append-only), `Transaction`, udvidet `CreatorRepository`, `CreatorService` (authorization, validering, ændring og audit i én transaktion, rolle efter commit), `UserAccounts`, admin-UI (menu "Merch Dashboard" → Creators, `WP_List_Table`, opret/rediger, aktivér/deaktivér, tilknyt/frakobl bruger) via `admin-post.php` med nonces bundet til creator-ID. 278 unit-tests. Playground via det rigtige admin-UI med og uden WooCommerce, inkl. rollback-probe. ADR-023.
- **Ændret i forhold til den oprindelige plan:** Creator-admin-UI'et er flyttet frem fra fase 10. `deleted_user`-hooken er flyttet til fase 8. Topmenuen fra fase 9 oprettes allerede her (kun Creators).

<details><summary>Oprindelig fase 6-plan</summary>


- **Scope:** Audit trail (`merchboard_audit_log`-migration og `AuditLog`-service, ADR-021), udvid `CreatorRepository` (update med `updated_at`, statusskift, frakobling af user, paginerede lister med whitelisted sortering), `CreatorService` (forretningsvalidering, rolle-tildeling, statusskift, events og audit-log) og `deleted_user`-håndtering (user_id → NULL, status → inactive, data bevares). Entity, enum og grundlæggende repository findes fra fase 3.
- **Done:** Unit-tests af service-regler. Ingen UI endnu.

</details>

---

## Fase 7 – Database-hardening og MySQL/MariaDB-verifikation ✅

- **Scope (udført):** revision af databasefundamentet mod MySQL/MariaDB-semantik. Atomisk migrationslås, fail closed uden transaktionel engine, audit-context som ASCII-JSON, integrationstests mod rigtig WordPress og database (portabel MariaDB lokalt, CI-job mod runnerens MySQL) og dokumentation af forudsætninger (ADR-024). Omdøbt fra "Integrationstest-infrastruktur". `wp-phpunit` er erstattet af en egen let bootstrap.
- **Done:** Integrationstests grønne mod MariaDB 10.11.19 lokalt. CI-jobbets MySQL-resultat er ikke set fra udviklingsmiljøet.

---

## Fase 8 – Creator access og brugerrelation ✅

- **Scope (udført):** `CreatorContext` (capability **og** aktiv, koblet creator-record) som eneste adgangspolitik og `deleted_user`-reaktion (user_id → NULL, status → inactive, audit som systemhandling, i én transaktion). Se [features/creator-access.md](features/creator-access.md).
- **Done:** Unit- og integrationstests (MariaDB) for adgangsmatrix og brugersletning, og Playground med og uden WooCommerce.
- **Flyttet:** `LoginRedirect`, `AdminAreaGuard`, skjult admin bar og application passwords fra for creators → fase 12 (de har først et mål, når dashboard-routen findes). Meta-capabilities `merchboard_view_creator`/`merchboard_edit_creator` → fase 14 (første ressourcer). Omdøbt fra "Creator access og login-flow".

---

## Fase 9 – Lifecycle, settings og permanent sletning ✅

- **Scope (udført):** Settings-side (Merch Dashboard → Settings, `merchboard_manage_settings`) med opt-in "Delete all Merch Dashboard data when the plugin is deleted" (default fra, skrevet bekræftelse, audit-logget) og sletterutinen i `uninstall.php` (`Uninstaller`: egne tabeller, options, rollen `merchboard_creator` og de præcise plugin-capabilities; aldrig brugere eller WordPress/WooCommerce-data). Lifecycle-regressionstests for deaktivering. ADR-025.
- **Done:** Unit- og integrationstests (MariaDB), og Playground med og uden WooCommerce (scenarier A-E og settings-UI over HTTP).
- **Flyttet:** Overview (systemstatus) og menu-capability `merchboard_manage` for topmenuen → fase 10. Settings-tabs (General/Access/Advanced) kommer, når de får indhold (Access i fase 12, General i fase 12/15). Omdøbt fra "Admin shell: menu, overview og settings".

---

## Fase 10 – Admin creator management (rest) og Overview ✅

- **Scope (udført):** Topmenu "Merch Dashboard" med `merchboard_manage` og Overview som første punkt (creator-tal, dinglende links og systemstatus: schema, engine, roller, WooCommerce, sletning ved uninstall). Creators og Settings er submenuer med deres egne capabilities. Søgbart brugervalg (login-felt med AJAX-forslag, ingen e-mail), profil-link i formularen og infoboks på `user-edit.php`. Se [features/admin-creator-management.md](features/admin-creator-management.md).
- **Done:** Unit- og integrationstests (MariaDB) for capability, nonce og validering, og Playground med og uden WooCommerce over HTTP.
- **Ikke gjort:** bulk actions (valgfrit, intet konkret behov). Seneste audit-hændelser på Overview kom med fase 11, og rewrite-status kommer med fase 12.

---

## Fase 11 – Admin audit-log viewer ✅

- **Scope (udført):** Capability `merchboard_view_logs` (administrator, `RoleManager::VERSION` 2), read-only audit-log-side med `WP_List_Table` (20 pr. side, pagineret i databasen), filtre (hændelse, creator, periode), læsbar context (ingen rå JSON), håndtering af slettede actors og creators, link til WooCommerce → Status → Logs for tekniske logs og seneste aktivitet på Overview. Se [features/admin-audit-log.md](features/admin-audit-log.md).
- **Done:** Kræver `merchboard_view_logs`. Output er escaped. Unit- og integrationstests (MariaDB), og Playground med og uden WooCommerce over HTTP.

---

## Fase 12 – Creator dashboard: route og sikker shell ✅

- **Scope (udført):** `Modules/Dashboard`: rewrite rule og query vars (slug fra settings, default `/creator-dashboard/`, deep links), rewrite rules ugyldiggøres ved aktivering, i `Deactivator`, ved slug-ændring og når de gemte regler mangler ruten. `ShellController` (auth-gate via `CreatorContext`: login-redirect / 403-side "access not active" / shell), `templates/dashboard/shell.php` og `no-access.php` uden theme og uden JS, security headers inkl. CSP. Dashboard-slug i Settings (validering, audit). Fra fase 8: `LoginRedirect` (inkl. WooCommerce), `AdminAreaGuard`, skjult admin bar og Application Passwords slået fra for **rene creators** (ADR-026).
- **Done:** Unit- og integrationstests (MariaDB) for adgang, login, wp-admin, admin bar, Application Passwords og slug. Deep links virker. Playground med og uden WooCommerce over HTTP.

---

## Fase 13 – Dashboard frontend-fundament ✅

- **Forudsætning (opfyldt):** TypeScript besluttet (ADR-027).
- **Scope (udført):** `npm run build`/`start`/`typecheck`/`test:js`, entry `assets/src/dashboard/index.tsx` (React + TypeScript strict), `@wordpress/element`/`api-fetch`/`i18n` og typer som dev-deps, `DashboardAssets` (asset.php), bootstrap-data med runtime-validering, design tokens, layout (topbar, sidebar, mobil-nav, skip link), router (History API, pretty og query-fallback), API-klient (`merchboard/v1`, typed `ApiResult`, validering), `useApi`, kernekomponenter (Button, Card, Alert, Skeleton, EmptyState, ErrorState, ApiErrorState, Field), CSP med nonce, ESLint `react/no-danger` og `no-explicit-any`, Jest-setup, typetjek, stylelint og build i CI. Intet `/me`-endpoint (fase 14, besluttet af projektejeren).
- **Done:** Shellen viser et responsivt layout med navigation og empty state. JS-tests, typetjek, lint, PHP-tests og integrationstests er grønne. Playground med og uden WooCommerce (pretty permalinks og fallback) i en rigtig browser uden konsolfejl eller CSP-brud.

---

## Fase 14 – REST-fundament, `/me` og Profile ✅

- **Scope (udført):** `Core\Http\RestController`-basisklasse, migration 3 for `merchboard_creatormeta` (bio, sociale links), `GET /me` (`display_name`, `status`), `GET /me/profile` og `PATCH /me/profile` (whitelist: `display_name`, `bio`, `social_links` med faste platforme), audit `creator_updated`, Profile-sektion med formular, klient- og servervalidering og toast. Creator-navnet i topbaren kommer fra `GET /me`. Alle security-tests fra [API.md](API.md#test-krav). `GET /me/profile` og skemaerne er besluttet af projektejeren i fase 14.
- **Done:** IDOR-, permission- og valideringstests er grønne (unit, integration mod MariaDB og Jest). Playground med og uden WooCommerce over HTTP (cookie + nonce) og i browser.

---

## Fase 15 – Dashboard overview → **MVP** ✅

- **Scope (udført):** Overview-sektion (velkomst, creator-info fra `GET /me` og `GET /me/profile`, KPI-kort med empty state "Salgsdata kommer snart" uden API-kald), sektion-registry fuldt koblet (`DashboardSections`, filter `merchboard_dashboard_sections`, capability pr. sektion), dansk oversættelse af UI-strenge (`languages/`, `load_plugin_textdomain()` på `init`, `wp_set_script_translations()`, `npm run i18n` med `wp-cli/i18n-command`). Intet `/me/overview`-endpoint (flyttet til fase 20, besluttet af projektejeren).
- **Done:** MVP: admin kan oprette en creator, creator kan logge ind, se overview og redigere sin profil, og intet andet. Verificeret over HTTP og i Chrome i Playground, både på engelsk (med WooCommerce) og på dansk (uden WooCommerce).

---

## Fase 16 – Release-pipeline og staging ✅

- **Scope:** GitHub Actions-workflow på tag `v*`: composer `--no-dev`, `npm run build` og zip efter `.distignore`, med zip som release-asset. Versions-bump-procedure. Staging-deploy-procedure (manuel upload eller SFTP, afhængigt af hosting). MySQL-verifikation på staging.
- **Leveret:** `.github/workflows/release.yml` (tag `v*`, alle CI-jobs genbrugt via `workflow_call`, tagget commit skal ligge på `main`, draft-release med ZIP og `.sha256` via `gh`, release notes fra CHANGELOG). `bin/package.mjs --tag` (tag = `v<version>` på `HEAD`, samme version i header, konstant og `package.json`, SemVer). Versions-bump-, release- og staging-procedure i [DEVELOPMENT.md](DEVELOPMENT.md#release). ADR-028.
- **Ændret i forhold til planen:** Ingen `composer --no-dev` (pluginet har ingen `vendor/`, ADR-017) og ingen zip efter `.distignore`: workflowet genbruger `bin/package.mjs` (allowlist). Staging er `devpage.ccmerch.dk` med manuel upload. SFTP er fravalgt. Releasen er en draft, som projektejeren udgiver.
- **Done (2026-09-25):** CI og release-workflowet er grønne for tag `v0.1.0`. Draft-releasen har `merchboard-mvp-0.1.0.zip` og `.sha256` (hash verificeret, byte-identisk med den lokale pakke). ZIP'en er installeret og testet på staging (`devpage.ccmerch.dk`) af projektejeren. Releasen udgives af projektejeren.

---

## Fase 17 – WooCommerce foundation ✅

- **Scope:** `WooCommerceModule` (betinget indlæsning), `WC requires at least`, produktkoblinger administreret i Merch Dashboard (creatorens redigeringsside, ADR-032), kategori-mapping som vedvarende automatisk kobling (ADR-033), skrivebeskyttet "Creator"-kolonne og -filter i produktlisten og audit-log af koblinger. Intet creator-felt på WooCommerce-produktskærmen.
- **Præciseret før implementering (ADR-030, projektejerens beslutninger D1-D6):**
  - WooCommerce ≥ 10.3 (seneste linje, der kræver WordPress 6.7). Under minimum indlæses modulet ikke, og admin ser en notice.
  - Kolonnen "Creators" i ordrelisten er udskudt, og fasen har ingen ordrelogik.
  - `_merchboard_creator_id` (og fra ADR-033 `_merchboard_creator_link_source`) slettes kun ved opt-in-uninstall.
  - Ingen nye dependencies.
  - Én autoritativ domæneservice (`ProductCreatorLink`). WooCommerce-produktskærmen er ikke en skrivevej og viser ikke relationen. REST, CSV-import og XML-RPC kan ikke ændre nøglerne direkte, quick/bulk edit har intet felt, og duplicate kopierer ikke koblingen.
  - Ingen nye REST-endpoints.
- **Udvidet før implementering (ADR-031, ændret af ADR-033):** kategori-mapping pr. creator og en engangs-backfill. Mapping som creator-meta og backfill som selvstændig skrivevej er erstattet af ADR-033.
- **Ændret før trin 4 (ADR-032):** Produktkoblingen administreres i Merch Dashboard på creatorens redigeringsside (`admin-post.php` + nonce, `merchboard_manage_creators` + `edit_product` pr. produkt, `ProductLinkSource::Admin`), ikke på WooCommerce-produktskærmen. Produktlistens kolonne og filter er skrivebeskyttede. `product_screen` er fjernet i trin 4. Der er intet admin-REST-API, og creator-dashboardet bruges ikke.
- **Ændret efter trin 4 (ADR-033, implementeret i trin 6-13; åbne punkter nedenfor):**
  - Tabellen `merchboard_creator_categories` (migration 4, schema-version 4): én creator pr. `product_cat`, teknisk flere kategorier pr. creator (fase 17's UI tillader én). Ingen creator-meta `product_category_id`.
  - Oprindelse `_merchboard_creator_link_source` (`admin` | `category`) skrives sammen med `_merchboard_creator_id`. `backfill` udfases som kilde.
  - Skriveveje: manuel admin-vej (`source: admin`) og automatisk kategori-afstemning (`source: category`, systemarbejde via Action Scheduler uden capability-tjek for den aktuelle bruger).
  - Manuel kobling vinder altid. Remove afvises for kategori-styrede produkter; "Keep as manual" gør dem manuelle. Tvetydige produkter får ingen kategori-kobling. Kun direkte kategoritilknytning tæller.
  - Engangs-backfillen erstattes af den første afstemning, når en kategori mappes (tørkørsel → bekræftelse).
- **Rækkefølge:**
  - 1-4 ✅: undersøgelse, modul-skelet, `ProductCreatorLink`, produktkoblinger på creatorens redigeringsside.
  - 5 ✅: skrivebeskyttet kolonne og filter i produktlisten.
  - 6 ✅: vagter for skriveveje (REST, CSV-import, duplicate m.fl.) for `_merchboard_creator_id` og `_merchboard_creator_link_source`. Deny-by-default på metadata-laget med en eksplicit, engangs-`ProtectedMetaWrite` (ADR-034).
  - 7 ✅: migration 4 (`merchboard_creator_categories`) og mapping-service (oprettelse/fjernelse, én kategori pr. creator i fase 17, ikke standardkategorien, kun aktive creators, audit `creator_category_linked`/`creator_category_unlinked`).
  - 8 ✅: kategori-afstemning: oprindelsesmeta i `ProductStore`/`ProductRecord`, `ProductLinkSource::Category` (`Backfill` fjernet), intern afstemningsmetode `ProductCreatorLink::apply_category_link()` og tilstandsbaseret `CreatorCategoryReconciler` (én kategori eller ét produkt ad gangen, idempotent, tællinger). Ingen hooks, jobs eller UI.
  - 9 ✅: fuld afstemning i batches (`CategoryReconciliationBatch`): kandidater er parent-produkter i en mappet kategori eller med en gemt oprindelse (keyset-paginering, 100 pr. side), ét `run_id` pr. kørsel, tørkørsel uden skrivninger og audit, `category_sync_completed` efter sidste batch. Ingen hooks, jobs eller UI.
  - 9b ✅: hooks og Action Scheduler (tidligere trin 9; opdelt 2026-09-27): `set_object_terms`, `deleted_term_relationships`, gendannelse/overgang fra auto-draft (`transition_post_status`), `pre_delete_term`/`delete_term`, mapping-events og domæne-eventet `merchboard_creator_status_changed`. Handlerne sætter kun deduplikerede jobs i kø (pr. produkt eller pr. afgrænset kørsel), ingen fuld backfill. Fjernelse af en mapping kræver valget `remove_links`/`keep_as_manual` (det sidste afvises til trin 10-11). Et fejlet job gentages højst 3 gange (1, 5 og 15 min.).
  - 10 ✅: admin-UI for mapping på creatorens redigeringsside med tørkørsel og eksplicit bekræftelse ved oprettelse og valget "Remove category-managed links" / "Keep as manual links" (tørkørsel og bekræftelse) ved fjernelse. "Keep as manual" som massekonvertering i admin-requesten (højst 200 pr. kørsel, mappingen fjernes først, når intet er tilbage), og oprydning af mappings til slettede kategorier med samme valg.
  - 11: kolonnen "Produktkategorier" i Creators-listen ✅ (flyttet fra trin 10; skrivebeskyttet, én samlet hentning pr. side, mappings til slettede kategorier vises som "Slettet kategori"). Resten er trin 12a.
  - 12 (Local-verifikation) ✅ (2026-09-28): integrationstests og verifikation af hele kæden i Merch Dashboard Local (wp-admin, bulk edit, CSV-import, REST, duplicate og kategorisletning). Udført med projektejerens godkendelse mod Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) på plugin-versionen `983ceed` med WP-CLI og HTTP på midlertidige, syntetiske objekter, som blev ryddet op igen. Bestået: fixturens klassifikation (en fuld tørkørsel gav 0 ændringer), creator-login og dashboard, produktkoblinger og oprindelse, kategori-mapping og automatisk afstemning via Action Scheduler, manuel-vinder og konflikter, Keep as manual og Remove-blokering, produktlistens kolonne og filter, den klassiske produkteditor (også en gemning), quick og bulk edit, CSV-import, REST, duplicate, kategorisletning, vagten for beskyttet meta, `/me` uden vilkårligt creator-ID, ingen kunde-PII for creators og audit-log-labels. Ikke manuelt verificeret: blok-produkteditorens UI (kun indirekte via WooCommerce REST, som blev verificeret) og "Pluginet virker stadig uden WooCommerce" (ikke kørt i Local; dækket af automatiske tests).
  - 12a: creatorens produktafsnit viser oprindelsen ("Manuel"/"Produktkategori", med de mappede kategorier og om afstemningen vil fjerne eller flytte en kategori-tilknytning) og tilbyder "Keep as manual" pr. produkt med eksplicit bekræftelse ✅. (i commits, CHANGELOG og tidligere noter kaldt "trin 12")
  - 13 (uninstall): uninstall (begge meta-nøgler; tabellen via `Tables::all()`). Oprydningsmekanismen er besluttet i ADR-036: vagtens uninstall-vindue tillader kun sletning af de to nøgler under Merch Dashboards egen opt-in-uninstall (`WP_UNINSTALL_PLUGIN` + opt-in); `Uninstaller` bruger WordPress' meta-API. **Meta-nøglerne ✅ (ADR-036, implementeret 2026-09-26, verificeret 2026-09-27: opt-in, opt-out, manglende/forkert basename, skrivninger i vinduet, et andet plugins uninstall, idempotens, logning uden værdier og at vinduet lukker igen).** Tabellen `merchboard_creator_categories` er med i `Tables::all()` og slettes ved opt-in-uninstall (trin 7).
  - 13a (Remove): Remove afvises for kategori-styrede produkter (ADR-033 pkt. 5) ✅. `ProductCreatorLink::unlink()` afviser med `category_managed`, og produktafsnittet viser ingen Remove på dem, kun "Keep as manual" og en forklaring. Afstemning, fjernelse af mappings og "Keep as manual" er uændrede. (tidligere kaldt "trin 13, Remove")
  - **✅ ADR-035 (implementeret 2026-09-26):** metadata-vagten er en core-service i `MerchBoard\Core\Security` og registreres i `Plugin::register_hooks()` uden om `merchboard_modules`, så nøglerne er beskyttet uanset WooCommerce. `ProtectedMetaEntryPoints` bliver i WooCommerce-modulet.
  - **ADR-033, fuld afstemning ✅ (2026-09-27):** admin-værktøjet "Kategoriafstemning" på Creators-siden (`action=category-sync`, intet nyt menupunkt): tørkørsel (`CategoryReconciliationBatch::preview()`) → eksplicit bekræftelse med fingeraftryk af tørkørslen (en forældet tørkørsel starter intet) → asynkron kørsel via den eksisterende Action Scheduler-kæde (`CategoryReconciliationScheduler::run()` med fuldt scope). "Kræver opmærksomhed" viser tvetydige produkter, produkter hvis eneste mappede creator er inaktiv, og produkter, der ikke kunne vurderes.
  - **ADR-033, manuelle afvigelser ✅ (2026-09-27):** manuelle koblinger, der afviger fra produktets kategorier (anden aktiv creator, anden inaktiv creator eller tvetydige kategorier), vises under "Needs attention". Kun diagnostisk: udfaldet er fortsat `skipped_manual`, og intet skrives.
  - 14: audit-log-labels ✅ (2026-09-27): læsbare detaljer for produkt- og kategori-hændelserne (produkter og kategorier som "Navn (#ID)", koder, "Triggered by", forkortet `run_id`, optællinger som én linje) med samlede opslag pr. side.
  - 15: i18n, docs og slutverifikation ✅ (2026-09-28). Kriterierne:
    - dokumentationen (ROADMAP, PROJECT-STATUS, CHANGELOG, ADMIN, WOOCOMMERCE, TESTING, feature-dokumentet og ADR-statusnoterne) er konsistent med implementeringen og ADR-030 til ADR-036;
    - i18n-kontrollen giver ingen utilsigtet diff (en frisk POT har de samme strenge som `languages/merchboard.pot`, `.po` har ingen tomme eller fuzzy oversættelser, og `languages/*.json` ændres ikke kun pga. tidsstempler);
    - den fulde test-suite er grøn (`npm run lint`, PHPUnit, Jest, integrationstests og `git diff --check`);
    - ændringerne er pushet, og CI er grøn på alle jobs;
    - fase 17 afsluttes først, når trin 12's Local-verifikation er godkendt af projektejeren og bestået (✅ 2026-09-28).
  - **Nummerering:** 12a og 13a er udført under numrene "trin 12" og "trin 13, Remove" (2026-09-27). De oprindelige trin 12 (Local-verifikation) og 13 (uninstall) beholder deres numre.
  - Trin 8-9 kommer før mapping-UI'et (10), fordi tørkørslen ved oprettelse bruger afstemningens klassifikation.
- **Done:** Produkter kan kobles til creators manuelt og via kategori-mapping. Pluginet virker stadig uden WooCommerce. Den første afstemning giver de forventede klasser på fixture-datasættet i Merch Dashboard Local, en ny kørsel skriver intet, og kategoriændringer via wp-admin, bulk edit, CSV-import og REST afstemmes. Manuelle koblinger røres aldrig af afstemningen. **✅ Opfyldt 2026-09-28** (trin 12). "Pluginet virker stadig uden WooCommerce" er dækket af automatiske tests, ikke kørt manuelt i Local.

---

## Fase 18 – Sales ledger ✅

- **Scope:** migration for `merchboard_sales`, `SalesRecorder` (status-, refund- og delete-hooks), idempotens, reversals, konfigurerbare tællende statusser, backfill via Action Scheduler + WP-CLI-kommando. Forretningsreglerne er besluttet i ADR-037.
- **Ikke i fase 18:** fuld afstemning af ledgeren mod WooCommerce (senere job-type), `/me/orders` (fase 19), `/me/sales` og statistik (fase 20), payouts og revenue split.
- **Rækkefølge:**
  - 1 ✅ (2026-09-28): beslutningsrunde. ADR-037 og opdatering af DATABASE, WOOCOMMERCE, ROADMAP, PROJECT-STATUS og ARCHITECTURE. Kun dokumentation.
  - 2 ✅ (2026-09-28): **teknisk afklaring før implementering**, udført i tre runder: retningsbeslutninger (ADR-038), read-only discovery af WooCommerce 10.3.8's kildekode og verifikation af de sidste risici (`@@in_transaction` og `GET_LOCK()` på projektets MariaDB-testdatabase, hook-rækkefølgen ved sletning af ordrer og refunds, HPOS' gemning efter meta-ændringer). Resultat: ADR-038's supplement (fortegn med `correction`, tilstandsbaseret synkronisering pr. ordre, append-only `merchboard_sales_cycles`, cyklus 1 som brutto + refunds, korrektionstyper, `event_key`, lås + transaktion, `occurred_at`, fejlmarkør, triggere) og et **design-låst** skema i DATABASE.md. Ingen ny dependency er nødvendig. Resterende OPEN (ikke kritiske for skemaet): `@@in_transaction` på MySQL 8.0 (verificeres i CI ved implementeringen) og låsens timeout.
  - 3 ✅ (2026-09-28): migration 5 (`merchboard_sales` og `merchboard_sales_cycles` jf. DATABASE.md) og et repository: indsættelse i én transaktion med `event_key`-dubletter som registreret no-op, læsning af ledger- og cyklustilstand pr. ordre, opslag via `refund_id`, navngiven lås pr. ordre med kontrol af forbindelsen. Accept: unit- og integrationstests på MariaDB og MySQL 8 (CI) for skema og dbDelta-idempotens, `UNIQUE(event_key)` og `UNIQUE(order_id, cycle, event)`, `GET_LOCK()` med en ekstra forbindelse, rollback og transaktioner; begge tabeller er med i `Tables::all()` og opt-in-uninstall.
    - **Status (2026-09-28): implementeret og CI grøn** (commit `602cd50`, MySQL 8.0.46). Migration 5 (schema-version 5) med `merchboard_sales` og `merchboard_sales_cycles` og `SalesRepository` (lagring og læsning, ordrelås, én transaktion pr. skrivning, kontrol af forbindelsen). Integrationstests grønne på MariaDB 10.11.19; CI er grøn på MySQL 8.0.46. `@@in_transaction` bruges ikke: `wpdb` kan genforbinde stille efter en tabt forbindelse og gentage en sætning uden for transaktionen, så hver INSERT i stedet er betinget af låsens `CONNECTION_ID()` (se PROJECT-STATUS). Sales ledger understøtter ikke SQLite/Playground (teknisk begrænsning, se PROJECT-STATUS).
  - 4 ✅ (2026-09-29, commit `f1bf888`, CI grøn): `SalesRecorder` som ren planlægningslogik (ordre-snapshot + ledger-tilstand → rækker og cyklushændelser) uden hooks. Accept: unit-tests for hele livscyklussen (cyklus 1 brutto + refunds, delvis og fuld refund, lukning ved 0, ny cyklus med resterende netto, refund på lukket cyklus, sletning af refund, ændrede og fjernede linjer, gentagne kørsler uden ændring), variant → parent, linjer uden creator, fortegn, valuta, `occurred_at` og undtagelserne med fejlmarkør.
    - **Status (2026-09-29):** den rene planlægningslogik er implementeret som `SalesPlanner` med input-snapshots (`OrderSnapshot`, `OrderLineSnapshot`, `RefundSnapshot`), `SalesAmount` (1/10000-heltal, B1) og resultatet `SalesPlanResult` (rækker eller en fejlkode). Unit-testet (57 tests, bl.a. alle livscyklus-scenarier med idempotens og invariant-kontrol). Ingen database, hooks eller fejlmarkør. To fortolkninger er gjort normative for trin 5 (ADR-038, statusnote 2026-09-29).
  - 5 ✅ (2026-09-29, commit `366714c`, CI grøn inkl. MySQL 8.0.46): synkron registrering fra triggerne i ADR-038 med fejlmarkør og re-entrancy-vagt. Accept: integrationstests for salg, refund (hel og delvis), annullering efter completed, gentagne hooks, papirkurv og gendannelse (ingen ændring), permanent sletning (begge hooks, én lukning), sletning af en refund (én korrektion), en ordre oprettet direkte i tællende status og en fejl, der sætter og siden rydder markøren.
    - **Status (2026-09-29):** `SalesSynchronizer` (vagt mod genindtræden, sletningsvagt, billigt forhåndstjek, ordrelås, læsning uden for transaktionen, planner, fejlmarkør og log med id'er), `WooCommerceOrderSnapshotReader` (CRUD med `edit`-kontekst, refunds via `wc_get_orders()`, creator via `ProductCreatorLink`), `WooCommerceAmount`, `CountedOrderStatuses` (`processing`, `completed`), `WooCommerceSalesFailureMarker` (`_merchboard_ledger_failure`, HPOS-gemning undertrykt), `SalesLedgerHooks` (registreret i `WooCommerceModule`), `SalesConnectionChangedException` og uninstall af markøren. Unit-tests og integrationstests på MariaDB grønne; runtime-verificeret 2026-09-29 i Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) med syntetiske data og scriptede WP-CLI-scenarier: 25/25 checks i HPOS og 25/25 i legacy (ADR-038, Q4 og statusnote "trin 5 afsluttet"). Uninstall-forespørgslen er efter verifikationen rettet til `meta_key` + `meta_compare => EXISTS`, fordi legacy ignorerer `meta_query`.
    - **Beslutninger (2026-09-29, ADR-038 statusnote Q1–Q8):** refund-sletning via `deleted_post` og `woocommerce_refund_deleted` (ikke `woocommerce_delete_order_refund`), `SalesConnectionChangedException`, sletningsvagt pr. request, `unexpected` for ugyldige beløb og brøkdelte antal, synkron behandling af andre ordrer under deres egen lås, når låse- og transaktionskonteksten tillader det (ellers fejlmarkør og log på den berørte ordre, ingen retry eller kø), papirkurv uden markør, og uninstall af markøren via CRUD. Integrationstestene bruger en rigtig database med en test-reader; scenarierne med en rigtig WooCommerce verificeres i trin 8.
  - 6 ✅ (2026-09-30, commit `906dc51`, CI grøn inkl. MySQL 8.0.46, run `36754285160`; ADR-038 statusnoter 2026-09-30: statusreglen præciseret og trin 6 afsluttet, runtime-verificeret med HPOS og legacy): indstillingen for tællende statusser (standardværdien, i designet `processing` og `completed`, bekræftes her). Accept: central indstilling med passende capability, nonce, sanitize-whitelist og audit; ændringer gælder kun fremadrettet.
    - **Beslutninger (2026-09-29, ADR-038 statusnote "ROADMAP trin 6", S1–S14):** nøglen `counted_order_statuses` i `merchboard_settings`; service og UI i WooCommerce-modulet via det nye udvidelsespunkt `merchboard_settings_sections`; capability `merchboard_manage_settings` (før nonce); alle registrerede statusser (`wc_get_order_statuses()`) undtagen `pending`, `failed`, `cancelled`, `refunded`, `checkout-draft` og `trash`; tom liste afvises; standard `processing` + `completed` (bekræftet); statusser, der ikke længere er registreret, bevares og markeres; afvisningsliste og fallback til standarden også ved læsning; audit med lister, vist som `a, b`. "Kun fremadrettet" betyder synkroniseringer efter ændringen, også af eksisterende ordrer; ingen backfill. Implementeret og runtime-verificeret (se ovenfor).
  - 7 ✅ (2026-09-30; commit `00fb066`, pushet, CI grøn inkl. MySQL 8.0.46, run `36887796803`; ADR-038 statusnote "ROADMAP trin 7", D1–D6 med præciseringen af D6; runtime-verificeret i Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) med syntetiske data i HPOS og legacy): backfill via Action Scheduler og WP-CLI. Accept: dry-run, batching, idempotent genkørsel og et resumé med passende audit; tilskrivning ud fra den aktuelle creator-kobling.
    - **Beslutninger (2026-09-30):** kun ordrer uden ledger-historik (ingen genberegning eller afstemning); `wc_get_orders()` med offset-paginering; dry-run med kun tællinger; separat backfill-indgang med uændret `SalesSync`; `sales_backfill_completed`; `wp merchboard sales-backfill` som trigger for Action Scheduler, én kørsel ad gangen, ingen automatisk retry, eksplicit genoptagelse af et `failed` job, men ingen garanti for genoptagelse efter Action Schedulers oprydning (så startes kørslen forfra).
  - 8 ✅ (2026-10-01; ADR-038 statusnote "ROADMAP trin 8 afsluttet"): verifikation i Merch Dashboard Local med rigtige WooCommerce-ordrer (kræver projektejerens godkendelse). Omfatter de WooCommerce-afhængige scenarier fra trin 5 som scriptede WP-CLI-scenarier: HPOS og legacy, `wc_create_refund()`, sletning af refunds via admin, papirkurv, gendannelse og permanent sletning, forældet refund-cache og hook-rækkefølgen (ADR-038, Q4). Ingen WooCommerce-dev-dependency i test-suiten. De WooCommerce-afhængige scenarier fra trin 5 er udført 2026-09-29 (se trin 5).
    - **Status (2026-10-01):** regressionsrunde på `00fb066` med godkendelse: alle Q4-scenarier og et samspilsscenarie (en ordre registreret af backfillen, derefter live refund, refund-sletning via admin-vejen, papirkurv og gendannelse og permanent sletning) bestod i HPOS og legacy. Afvigelser: refund-sletning via admin er verificeret som `delete()` + `woocommerce_refund_deleted` (som `WC_AJAX::delete_refund()`), ikke via en HTTP-AJAX-anmodning; den forældede refund-cache er en legacy-adfærd, som HPOS-kørslen ikke tester reelt. Testdataene er fjernet; audit- og Action Scheduler-historikken er bevaret.
  - 9 ✅ (2026-10-01, ADR-038 statusnote "fase 18 afsluttet"): i18n, docs og slutverifikation (som fase 17's trin 15: konsistente docs, i18n uden utilsigtet diff, grøn suite, pushet og grøn CI). Docs og i18n er gennemgået og suiten er grøn lokalt; commit, push og grøn CI er afslutningen af trinnet.
- **Done:** Integrationstests for sale, refund (hel og delvis), cancel efter complete og gentagne hooks. **✅ Opfyldt 2026-10-01:** `SalesSynchronizerTest` (salg, statusskift med reversal og ny cyklus, delvis og fuld refund, sletning af en refund, gentagne hooks), sammen med planner-, repository- og backfill-testene og runtime-verifikationen i Merch Dashboard Local (trin 5–8, HPOS og legacy).

---

## Fase 19 – Products og Orders i dashboard ✅

- **Scope:** `/me/products`, `/me/orders` (uden kunde-PII), sektionerne Products og Orders (responsive tabeller, paginering, empty states).
- **Done:** IDOR-tests (ordre med anden creators produkt). Privacy er bekræftet af virksomheden. **✅ Opfyldt 2026-10-06:** IDOR-tests i `MeProductsEndpointTest` og `MeOrdersEndpointTest` (bl.a. en ordre med linjer fra to creators og `creator_id` i query), `SalesOrderLinesTest` og runtime-verifikationen i trin 8; privacy bekræftet af virksomheden 2026-10-01 (ADR-039).
- **Beslutninger (2026-10-01):** ADR-039 (P1–P12, privacy bekræftet af virksomheden, P2 præciseret, P7 præciseret om pris og moms). Pagineringskonventionen for liste-routes står i [API.md](API.md#paginering).
- **Rækkefølge:**
  - 1 ✅ (2026-10-01; commit `0f2f02c`, pushet, CI grøn, run `36910534650`): REST-paginering: `RestController::pagination_args()` og `paginated()` og `Core\Http\Pagination`.
  - 2 ✅ (2026-10-01; commit `3c3bef6`, pushet, CI grøn, run `36914299093`): Products backend (`GET /me/products`).
  - 3 ✅ (2026-10-01; commit `98db3b5`, pushet, CI grøn, run `36916711735`): Orders read-model på sales ledgeren (inkl. måling med `EXPLAIN`).
  - 4 ✅ (2026-10-01; commit `c4a7bd2`, pushet, CI grøn, run `36919587593`): Orders endpoint (`GET /me/orders`) med berigelse fra WooCommerce.
  - 5 ✅ (2026-10-01; commit `25e1a53`, pushet, CI grøn, run `36921436459`): Frontend-fundament (liste-klient, tabel, paginering, sektionerne).
  - 6 ✅ (2026-10-01; commit `c0b34af`, pushet, CI grøn, run `36924655185`): Products-sektionen.
  - 7 ✅ (2026-10-01; commit `ac94f68`, pushet, CI grøn, run `36926731509`): Orders-sektionen.
  - 8 ✅ (2026-10-06, med projektejerens godkendelse, på `ac94f68`; commit `65e5540`, pushet, CI grøn, run `37499509045`): Verifikation i Merch Dashboard Local (HPOS og legacy, kræver projektejerens godkendelse).
    - **Resultat:** 42 runtime-checks bestået med syntetiske data (præfiks MB-T19; den syntetiske creator 4 genbrugt, en ny syntetisk creator "MB-T19 Other Creator" oprettet og sat inaktiv bagefter, da creators ikke kan slettes): adgang og sektioner (overview, products, orders, profile; 401 udlogget, 403 uden creator-adgang), `GET /me/products` (publish og private, kladde og anden creators produkt skjult, aktiv udsalgspris, variabelt interval, `price: null`, lagerstatus, billede med samme origin og `alt`, CDN-billede undertrykt, paginering) og `GET /me/orders` (én række pr. ordrelinje, ordre med blandede creators, antal, `refunded` og `counted` inkl. begge samtidig, `deleted`/`trashed`, første salgsdato, aktuelt produktnavn og snapshot for slettet produkt og slettet variant uden parent-fallback, ingen kundedata eller beløb, totaler lig ledgeren, paginering) samt dashboard-shellen over HTTP (bootstrap-sektioner, bundle, uændret CSP). Testdataene er fjernet; append-only audit-records og fem ventende `merchboard_reconcile_product`-jobs for de slettede testprodukter (harmløse no-ops) er bevaret.
    - **Begrænsninger:** UI'et er ikke testet i en browser (intet browserværktøj til rådighed; UI-adfærden er dækket af Jest). Legacy-ordrelager er ikke testet, fordi et skift af testsitet ville kræve ændring af en eksisterende ordre; kun HPOS er verificeret. Local kører MariaDB 10.11.18 (som dokumenteret i PROJECT-STATUS); trin 8-instruksen angav 10.11.19, som er integrationstest-databasen.
  - 9 ✅ (2026-10-06): i18n, docs og slutverifikation. 38 nye strenge oversat til dansk via `npm run i18n` (0 uoversatte, 0 fuzzy, ingen ændrede oversættelser); FRONTEND, WOOCOMMERCE, SECURITY, TESTING, API, MODULES, PROJECT-STATUS (åbent spørgsmål 6 lukket), CHANGELOG og feature-docs opdateret; fuld suite grøn; læsende sanity-check i Merch Dashboard Local (dansk Ordrer, begge endpoints, 401 udlogget). Begrænsningerne fra trin 8 gælder uændret. Commit, push og grøn CI afslutter trinnet og fasen.

---

## Fase 20 – Sales & statistics ✅ (performancekravet er åbent)

- **Scope:** `/me/sales` (aggregeringer pr. dag/uge/måned, pr. produkt), caching og invalidering, valg og integration af chart-bibliotek (ADR), Sales-sektion og KPI'er på Overview. Admin: Sales-tab pr. creator.
- **Done:** Queries er målt på realistisk datamængde, og grafer er tilgængelige (tabel-alternativ). **✅ Funktionelt opfyldt 2026-10-07; performancekravet er åbent:** `/me/sales`, cache og invalidering, Overview-KPI'er, Sales-sektionen (egen SVG og altid en tabel), admin Sales, valuta uden omregning og creator-isolation er implementeret, testet (unit, integration, Jest) og runtime-verificeret (trin 9). Queries er målt (trin 8/8b) med et dokumenteret syntetisk datasæt; målt teknisk kapacitet er cirka 40.000 ledger-rækker pr. creator pr. år for et år dagligt under 200 ms p95. Fordi repoet ikke dokumenterer et produktionsvolumenmål, er ADR-040's ydelseskrav om p95 < 200 ms uden cache er ikke erklæret opfyldt (intet repo-dokumenteret volumenmål; åbent spørgsmål 11). Ligger et fremtidigt volumenmål over den målte kapacitet, kræves en særskilt arkitekturbeslutning (fx dagsaggregat).
- **Beslutninger (2026-10-06):** ADR-040 (KPI-semantik, produktaggregering, hændelsesdatoer, tidszone og perioder, valuta, caching og invalidering, `/me/sales`, `/me/overview` udgår, admin Sales, terminologi, ydelsesmål) og ADR-041 (grafer uden tredjeparts-bibliotek: egne SVG-visualiseringer og altid en tabel).
- **Done uddybet (ADR-040, ADR-041):** `/me/sales` følger ADR-040 (KPI-definitioner, pr. valuta uden samlet total, sitets tidszone, inklusive datoer, tæt serie, højst 100 produkter med `truncated`); benchmark uden cache på MySQL 8.0 og MariaDB 10.11 med p95 < 200 ms for read-modellen (et år dagligt og produktaggregering) på et dokumenteret syntetisk datasæt; integrationstests for adgang (401, 403, inaktiv creator), IDOR, perioder (sommertid, grænser, ugyldigt input), valuta og invalidering pr. creator; grafer med tabel-alternativ og uden tredjeparts-bibliotek; admin-sektionen kun for `merchboard_manage_creators`; ingen kundedata; dansk oversættelse; runtime-verifikation i Merch Dashboard Local; docs opdateret og grøn CI.
- **Rækkefølge:**
  - 1 ✅ (2026-10-06, lokalt): beslutninger: ADR-040 og ADR-041.
  - 2 ✅ (2026-10-06, lokalt, reviewed): `SalesStatistics` read-model og queries på `merchboard_sales` (totaler, tæt serie, produkter, pr. valuta; perioder beregnet i PHP).
  - 3 ✅ (2026-10-06, lokalt, reviewed): `GET /me/sales` (argumenter, grænser, fejlkoder, svarform; kun med WooCommerce).
  - 4 ✅ (2026-10-06, lokalt, reviewed): caching og invalidering (object cache, generation pr. creator, invalidering efter `SalesRepository::write()`).
  - 5 ✅ (2026-10-06, lokalt, reviewed): Overview-KPI'er fra `/me/sales` (standardperioden, ét sæt pr. valuta, "Nettosalg").
  - 6 ✅ (2026-10-07, lokalt, reviewed): Sales-sektionen i frontend (egne SVG-visualiseringer og tabel).
  - 7 ✅ (2026-10-07, lokalt, reviewed): admin Sales-sektion på creatorens redigeringsside (server-renderet; standardperioden på 30 dage med totaler og daglig serie pr. valuta; månedstotaler og produkter udskudt, ADR-040 statusnote 2026-10-07).
  - 8 ✅ (2026-10-07, lokalt; målt og afklaret, konklusion B: ADR-040's p95-krav er IKKE erklæret opfyldt og står åbent): benchmark uden cache på MySQL 8.0 og MariaDB 10.11 (syntetisk datasæt som test-fixture; indeks kun ved påvist behov).
    - **Resultat (2026-10-07, lokalt): ADR-040's krav (p95 < 200 ms uden cache, et år dagligt med produktaggregering) er IKKE opfyldt for den store creator i datasættet; opfyldt for den mellemstore og den lille. Kun MariaDB 10.11.19 er målt; MySQL 8.0 er ikke lokalt verificeret.** Fundet er ikke rettet (kræver en særskilt beslutning); se beslutningsafklaringen 8c nedenfor.
    - **Metode:** `tests/Integration/Benchmark/SalesBenchmarkTest.php` (opt-in, gruppen `benchmark` er ekskluderet fra integrationssuiten og CI; kør `node bin/integration.mjs --group benchmark --exclude-group none`). Den isolerede integrationstest-database (portabel MariaDB 10.11.19), PHP 8.5.10, WordPress' object cache in-memory (ikke persistent). 3 opvarmninger og 50 målte kørsler pr. scenarie; median og p95 (nearest-rank), varm InnoDB-buffer. Målt: `totals()`, `series()`, `products()`, hele rapporten (`SalesReport::build()`, read-model + tæt serie + top 100, uden WooCommerce-navneopslag) uden cache, cache-miss, cache-hit og `GET /me/sales` via REST-serveren (permission, validering, rapport og `wp_json_encode`). Data slettes efter kørslen.
    - **Datasæt (syntetisk test-fixture, deterministisk, ingen prognose):** 176.735 ledger-rækker 2025-10-01–2026-09-30: én stor creator med 80.511 rækker (60–140 ordrer pr. dag, 1–3 linjer, 250 produkter, 40 % med varianter, DKK/EUR/SEK, refunds på 6 % af linjerne, reversals på 2 % af ordrerne, halvdelen genåbnet, korrektioner), 40 mellemstore med cirka 2.300 rækker hver (DKK/EUR) og én lille med 314 rækker.
    - **p95 i ms, rapport uden cache (median):** stor: 30 dage 38 (32), et år dagligt **392 (354)**, et år månedligt **348 (334)**; `GET /me/sales` 30 dage 30 (28), et år dagligt **360 (345)**. Mellemstor: 30 dage 2,4, et år dagligt 15, et år månedligt 11. Lille: 30 dage 1,0, et år dagligt 5,5, et år månedligt 2,8. De tre queries for den store creator et år dagligt: `totals()` 130, `series()` 156, `products()` 133; PHP-delen af rapporten er få ms. Cache-miss som uden cache; cache-hit 0,00 ms og 0 ledger-queries.
    - **Query-planer (EXPLAIN):** alle tre queries bruger `creator_occurred` (`ref` på creator, filter på periode, "Using index condition"); `products()` slår navnet op via `PRIMARY` (`eq_ref`); serien bruger fortsat `INTERVAL(TO_SECONDS(…))` og intet `CONVERT_TZ()`. Omkostningen er opslag af hver række i clustered index (cirka 4,5 µs pr. række pr. query, tre queries): den lineære skalering giver omkring 45.000 rækker pr. år pr. creator som grænsen for 200 ms.
    - **Cache:** hit uden ledger-queries, invalidering giver frisk læsning, rapporten uden cache bruger aldrig cachen, en anden creators generation er uændret. Cachen skjuler ikke resultatet ovenfor.
    - **Sammenligning:** fase 19/trin 2-datasættet (creator 3: 6.534 rækker på 167 dage) gav 22 ms for et år dagligt; trin 4 målte 21,6 ms på samme data. Tallene skalerer lineært med creatorens rækker i perioden; der er ingen regression.
    - **Eksperiment (kun i den flygtige testdatabase, ikke i produktet):** et dækkende indeks `(creator_id, occurred_at, currency, type, order_id, product_id, quantity, net_amount)` gav index-only scans og cirka halv tid, men stadig p95 213 ms (median 204) for den store creator et år dagligt. Et indeks alene opfylder ikke kravet for dette datasæt.
    - **Åben beslutning:** (a) acceptere kravet som opfyldt for den forventede volumen (kræver et tal for produktionsvolumen), (b) dækkende indeks + færre queries (fx totaler og serie i én forespørgsel), (c) forudberegnet dagsaggregat (ny tabel og skrivevej) eller (d) begrænse lange perioder med `day`. Alle undtagen (a) kræver en særskilt beslutning med migration (ADR-040 pkt. 15).
    - **Beslutningsanalyse 8b (2026-10-07, mulighed (b): færre ledger-scans): konklusion B, færre queries hjælper, men p95 er stadig over 200 ms.** Ingen produktionsændring. Eksperimentet `tests/Integration/Benchmark/SalesQueryStrategyExperimentTest.php` (opt-in som benchmarket, samme datasæt på 176.735 rækker, 3 opvarmninger og 50 målte kørsler, MariaDB 10.11.19) sammenligner for den store creator A (i dag: tre scans) med to varianter i ren testkode (`ExperimentalSalesStatistics`): **B1** totaler og serie i én scan (`GROUP BY currency, period WITH ROLLUP`; rollup-rækkerne pr. valuta er totalerne, og `COUNT(DISTINCT)` tæller unikke ordrer over hele perioden), produkter separat; **B2** totaler og produkter i én scan (`GROUP BY currency, product_id WITH ROLLUP`), serien separat.
      - **Korrekthed:** B1 og B2 giver byte-identiske rapporter med A for den store, en mellemstor og den lille creator i alle perioder (30 dage dagligt, et år dagligt og månedligt) og for en kant-creator (negativ uge, nul-uge, rækker præcis på lokal midnat ved ugegrænsen, rækker lige uden for perioden, produkt 0, to valutaer, reversal og genåbning). Samme creator- og periodefilter, intet `CONVERT_TZ()`, beløb som decimalstrenge.
      - **p95 (median) i ms, et år dagligt, eksisterende indeks:** A rapport **387 (353)** (totals 109, series 147, products 126); B1-query 195 (178), B1 rapport **320 (295)**; B2-query 184 (165), B2 rapport **312 (300)**. Et år månedligt: A 408, B1 327, B2 330. 30 dage dagligt: A 30, B1 26, B2 32.
      - **Med det eksperimentelle dækkende indeks (kun i testdatabasen):** et år dagligt A **229 (207)**, B1 **226 (202)**, B2 **210 (204)**; et år månedligt A 221, B1 229, B2 214. Ingen kombination kommer under 200 ms p95.
      - **EXPLAIN:** B1 og B2 bruger `creator_occurred` (`ref`) som A, med det eksperimentelle indeks index-only (`range`, "Using index"). Den samlede query læser rækkerne én gang, men gør mere pr. række (to aggregeringsniveauer og `COUNT(DISTINCT)` for begge), så gevinsten er cirka 15–20 %, ikke en tredjedel. Alle tre svar i én scan kræver `GROUPING SETS`, som hverken MariaDB 10.11 eller MySQL 8.0 har; at streame rækkerne til PHP er ikke undersøgt som produktionsvej (80.000 rækker pr. request).
      - **Implementeringskonsekvens, hvis B1 alligevel ønskes:** `SalesStatistics` skulle have en kombineret metode (totaler og serie for en `SalesQuery`); `/me/sales`-kontrakten er uændret.
      - **Anbefalet næste skridt (mindst invasivt først):** (1) fastsæt en forventet produktionsvolumen pr. creator: ved højst cirka 40.000 ledger-rækker pr. creator pr. år (cirka 50 ordrer om dagen) opfylder den nuværende kode kravet uden ændringer, og stor-creator-scenariet ligger uden for den forventede drift; (2) ellers et forudberegnet dagsaggregat (ny tabel og skrivevej, ADR), som er den eneste undersøgte vej, der skalerer med periodelængden. Bemærk at unikke ordrer ikke kan summeres fra dagsaggregater (en genåbnet ordre har salg på flere dage), så aggregatet kræver et særskilt design. Dækkende indeks og/eller færre queries alene anbefales ikke som løsning på kravet.
      - **MySQL 8.0:** ikke lokalt verificeret. CI's integrationsjob kører på MySQL 8.0, men benchmarket er ekskluderet derfra; at køre det i CI kræver et nyt (manuelt) CI-job, som ikke er oprettet.
    - **Beslutningsafklaring 8c (2026-10-07): konklusion B, intet dokumenteret volumenmål.** Repoet er gennemsøgt (DECISIONS, ROADMAP, PROJECT-STATUS, TESTING, DATABASE, ARCHITECTURE, features og reports). Der findes intet dokumenteret mål for ordrer, ledger-rækker eller salg pr. creator; ADR-040 pkt. 15 siger selv, at repoet ikke dokumenterer en forventet produktionsvolumen. Det eneste beslægtede er DATABASE.md's "Creator-antallet er lille", som handler om antallet af creators, ikke om salg pr. creator. Benchmarkets store creator kan derfor hverken erklæres for et stresstest-scenarie uden for forventet drift eller for forventet drift.
      - **Status:** ADR-040's krav om p95 < 200 ms uden cache (et år dagligt med produktaggregering) kan ikke erklæres opfyldt på det nuværende grundlag. Det står som et åbent produktions- og skaleringspunkt (PROJECT-STATUS, åbent spørgsmål 11). ADR-040's tekst er uændret.
      - **Målt teknisk kapacitetsobservation (ingen forretningsgrænse):** med den nuværende implementation ligger grænsen for p95 200 ms omkring 40.000 ledger-rækker pr. creator pr. år i en etårsperiode (MariaDB 10.11.19, varm buffer). Den store benchmark-creator (80.511 rækker) ligger over (p95 382–408 ms), de mellemstore (cirka 2.300 rækker: 15 ms) og den lille langt under, og 30-dagesvisningen (Overview og Sales' standard) er 30–38 ms selv for den store.
      - **Bevaret:** benchmarket (`SalesBenchmarkTest`), beslutningsanalysen 8b (`SalesQueryStrategyExperimentTest`, `ExperimentalSalesStatistics`) og datasættet (`SalesBenchmarkFixture`) som opt-in test-fixtures; resultaterne ovenfor.
      - **Anbefaling:** projektejeren fastsætter et volumenmål pr. creator (fx ordrer eller ledger-rækker pr. år for den største forventede creator), før der besluttes en større arkitekturændring. Ligger målet under den målte kapacitet, kan kravet erklæres opfyldt med en dateret statusnote i ADR-040; ligger det over, er næste spor et forudberegnet dagsaggregat (ny ADR, migration og skrivevej; unikke ordrer kræver et særskilt design). Dækkende indeks og færre queries (8b) løser det ikke alene. Ingen implementering i fase 20 uden den beslutning.
      - **Fase 20's Done-kriterium** "benchmark … p95 < 200 ms" er dermed ikke opfyldt; trin 9 og 10 kan gennemføres, men fasens afslutning skal nævne det åbne krav.
  - 9 ✅ (2026-10-07, lokalt, med projektejerens godkendelse): runtime-verifikation i Merch Dashboard Local.
    - **Resultat: PASS, 53 runtime-checks** i Merch Dashboard Local (WordPress 7.1.3, WooCommerce 11.1.2, PHP 8.2.29, MariaDB 10.11.18, HPOS til, sitets tidszone UTC, dansk) via WP-CLI (`rest_do_request`, admin-rendering i PHP) og HTTP mod webserveren; syntetiske data (præfiks MB-T20; de syntetiske creators 4 og 5 genbrugt og sat inaktive igen). Rigtige WooCommerce-ordrer (HPOS) gav ledger-rækkerne: salg i DKK og EUR, variationer, refund, annullering (reversal), en slettet refund (correction), et slettet produkt og en ordre i `pending`; 102 direkte ledger-rækker (`mbt20:`) til top 100.
    - **Dækket:** `/me/sales` (standardperioden, eksplicit periode, dag/uge/måned, én periode, tom periode, valideringsfejl 400 for interval, dato, `from > to`, over 5 år og over 366 perioder, 401/403, creator-isolation inkl. `creator_id` i query, DKK og EUR adskilt uden total, tæt serie med nuller og en negativ dag, totaler = sum af serie = sum af produkter, produkter på parent med aktuelt navn og ledger-navn for et slettet produkt, top 100 med `truncated` og produkt 0, ingen kundedata, `/me/overview` 404); cache (miss 3 ledger-queries, hit 0, isolation, TTL 900 og generation, ingen invalidering ved gem uden nye rækker, pending-ordre eller rollback, invalidering ved ny ordre og ved slettet refund, skrivning under et miss gemmer intet); admin Sales (sektion med capability, wp_die uden, creator fra siden trods `creator_id`, 30 dage, DKK/EUR, serie i `<details>`, tom tilstand, inaktiv creator, samme cache-post som `/me/sales` uden ledger-query, intet HTTP- eller REST-kald, ingen kundedata); fase 18/19-integritet (ledger med sale/refund/reversal/correction, `/me/products`, `/me/orders`, HPOS, sektionerne overview, sales, products, orders, profile); shellen over HTTP (`/sales/` 200, dansk label "Salg", danske script-oversættelser, CSP uændret, bundlen kalder `/me/sales` og aldrig `/me/overview`, egen SVG og ingen chart-bibliotek, kun WordPress-afhængigheder, udlogget redirect).
    - **Tre script-fejl, ikke pluginfejl,** blev rettet og kørt igen på samme data: en forkert forventning til top 100-grænsen, et race-check der ramte en allerede cachet rapport, og et REST-tæller-filter der talte testens eget opvarmningskald.
    - **Begrænsninger:** ingen browser (UI-rendering, SVG og tabel er dækket af Jest og af bundle-checks); WooCommerce blev ikke deaktiveret på sitet ("not available"-tilstanden er dækket af Jest og integrationstests); object cachen er in-memory (ingen persistent cache på sitet); MySQL 8.0 er ikke verificeret. Miljøet er ændret siden fase 19 (WordPress 7.1.2 → 7.1.3, WooCommerce 10.3.8 → 11.1.2, creator 1 har ikke-syntetiske ledger-rækker), ikke af denne verifikation; projektejeren valgte at verificere på det nuværende miljø.
    - **Oprydning:** alle MB-T20-ordrer, -produkter, -brugere og -ledger-rækker er fjernet; creators 4 og 5 er inaktive uden bruger igen; creator 1–3 og deres data er kun læst. Append-only audit-records (+18) og Action Schedulers historik er bevaret, inkl. tre ventende `merchboard_reconcile_product`-jobs for de slettede testprodukter (harmløse no-ops, som i fase 19).
    - **Performance:** uændret åben (trin 8/8c). Intet volumenmål, ingen preaggregation og intet nyt indeks; ADR-040's p95-krav er ikke erklæret opfyldt.
  - 10 ✅ (2026-10-07): final review, i18n, docs og slutverifikation (CHANGELOG, MODULES, feature-doc og DEVELOPMENT opdateret; `/me/overview` fjernet fra API.md i trin 3; fuld suite grøn). Commit, push og grøn CI afslutter trinnet og fasen. ADR-040's krav om p95 < 200 ms uden cache er ikke erklæret opfyldt (intet repo-dokumenteret volumenmål; åbent spørgsmål 11).

---

## Fase 21 – Branding & Themes ✅

Mål: et globalt, admin-styret logo (dashboard-header og WordPress-login), seks dashboard-temaer (Light, Dark Black, Dark Green, Dark Blue, Dark Red, Dark Pink) på semantiske design tokens og en branded login-side uden ændring af login-flowet. Brand-font er ikke en del af fasen (systemfonte bevares).

- **Trin:**
  - 1 ✅ (2026-10-07, lokalt): arkitektur- og scopeafklaring, ingen implementering. Analyse: [reports/2026-10-07-fase-21-branding-themes.md](reports/2026-10-07-fase-21-branding-themes.md). Anbefalet: attachment-ID i `merchboard_settings` (kun raster, ingen SVG-upload, same-origin, fallback til et first-party default-SVG), temaet i user meta med serverrenderet `data-theme`, login via `login_enqueue_scripts` uden JS.
  - 2 ✅ (2026-10-07): beslutninger. Login-arkitekturen er undersøgt (rapportens afsnit K) og besluttet som mulighed B. ADR-042 (globalt admin-logo og login-branding kun i Merch Dashboard-kontekst, login følger `prefers-color-scheme`), ADR-043 (seks temaer på semantiske tokens med `data-theme`; Dark Red og Dark Pink skal revideres, fordi accent og danger ligger for tæt) og ADR-044 (user meta `merchboard_dashboard_theme` og `PATCH /me/preferences`). Statusnoter på ADR-010 og ADR-025. Kontrasten er ikke verificeret endnu.
  - 3 ✅ (2026-10-07, lokalt): token-refaktor til semantiske tokens (ADR-043). Tokens ligger på `:root` uden rå palette; 18 farver migreret (13 rå palette-referencer og 5 hardcodede farver inkl. `body`). No-access-siden og "unavailable"-boksen bruger samme tokennavne via `FallbackStyles`, uden afhængighed af bundlen. Bevidste visuelle ændringer i Light: kontrolkant (input og sekundær knap) og grafens baseline fra 1,48:1 til 3,63:1 (`#7c8799`); negative søjler fra en accent-nuance (ΔE 7,9 fra accenten) til den neutrale `negative`-rolle (`#64748b`, ΔE 19,7, ADR-043 pkt. 6–7); fokusring på toasten fra 2,84:1 til 8,96:1; no-access-siden fra WordPress-admin-farver til dashboardets farver. `DesignTokensTest` håndhæver ingen farve-literaler, definerede tokens, fallback-synkronisering, Light-kontrast og afstand mellem accent og danger/negative. Ingen temaer, ingen vælger, ingen persistence og intet logo eller login. Kontrasten for de mørke temaer er ikke verificeret.
  - 4 ✅ (2026-10-08, lokalt): theme-infrastruktur og de fem mørke paletter (ADR-043).
    - **Tekniske beslutninger:** ét stylesheet. Light på `:root`; `:root[data-theme="dark-black|dark-green|dark-blue|dark-red|dark-pink"]` via én SCSS-mixin pr. tema og en fælles mixin for de stabile mørke roller (inkl. `color-scheme: dark`). Uden eksplicit `data-theme` giver `prefers-color-scheme: dark` Dark Black i ren CSS; et eksplicit valg vinder altid. Komponenterne er uændrede og kender ingen temanavne.
    - **Accenter:** Dark Black `#9aa3f2`, Dark Green `#6dbb94`, Dark Blue `#7aa7e8`, **Dark Red `#e9c6c8`** og **Dark Pink `#ebbbe0`**. De to sidste erstatter trin 1's `#e09a9e`/`#e3a0c3`, der lå for tæt på danger.
    - **Stabile mørke roller:** danger `#f87171`, negative `#7a7a7a` (mørkere neutral, så den holder ΔE ≥ 15 fra de lyse accenter), fokus `#a5b4fc`.
    - **Resultater:** ΔE accent/danger 18,7–34,6 og accent/negative 17,8–28,0 i alle seks temaer. Laveste kontrast i de mørke temaer: tekst på bg 15,3:1, `on-primary` på primary 7,65:1, kontrolkant 3,54:1, negative-søjler 3,92:1.
    - **Test:** `DesignTokensTest` håndhæver 36 kontrastpar pr. tema og ΔE-reglerne. Mutationstjek: trin 1-accenten, et manglende token og et ΔE-brud fanges.
    - **Ikke en del af trinnet:** ingen persistence, vælger, REST eller login; fallback-siderne forbliver Light. Verifikationen er på token-niveau, og visuel browser-verifikation mangler.
  - 5 ✅ (2026-10-08, lokalt): theme-persistence og temavælger (ADR-044).
    - **Backend:** `Modules/Dashboard/ThemePreference` (user meta `merchboard_dashboard_theme`, kun de seks værdier, `null` sletter, verificeret ved genlæsning). `PATCH /me/preferences` i den eksisterende `MeController` (samme adgang som `/me`; kun body'en; kun den aktuelle bruger; 400 ved ugyldig værdi; svar `{ "theme": … }`; ingen audit, ingen `GET`). `ShellController`/`shell.php` sætter `data-theme` på `<html>` kun for et eksplicit valg; uden valg følger CSS systemet. Intet bootstrap-felt.
    - **Uninstall:** `Uninstaller::USER_META_KEYS` sletter nøglen med `delete_metadata()` kun ved opt-in (ADR-025).
    - **Frontend:** kortet "Udseende" på Profile med en native `<select>` (Systemstandard og de seks temaer på dansk). Valget anvendes straks. Højst ét request ad gangen, og kun det nyeste ventende valg sendes, så et sent svar aldrig overskriver et nyere valg. Ved fejl sættes det gemte tema tilbage med `ApiErrorState` og "Try again".
    - **Test:** PHPUnit unit (`ThemePreferenceTest`, `ShellControllerTest` for `data-theme` for alle seks temaer og ingen attribut for null og ugyldige værdier, `UninstallerTest`). Integration (`MeEndpointTest`, `UninstallTest`, `DashboardAccessTest`, `SectionsAndTranslationsTest`: 73 tests). Jest `theme.test.tsx` (12 tests, inkl. race og fejl); mutationstjek uden serialisering får begge race-tests til at fejle.
    - **i18n:** 12 nye strenge oversat til dansk.
    - **Ikke en del af trinnet:** logo, login, Media Library og pakker. Ingen browser-verifikation.
  - 6 ✅ (2026-10-08, lokalt; projektejeren samlede de planlagte trin 6–8 i ét trin): logo og branded login (ADR-042).
    - **Logo:** default-logo `assets/brand/logo.svg` (eget SVG-mærke, ingen tekst, script, referencer eller fonte). `BrandLogo` resolver ét globalt logo for dashboard og login: admin-logo → default-SVG → sitenavn som tekst. Alle URL'er er på samme origin.
    - **Indstilling:** `merchboard_settings['logo_attachment_id']` (kun ID). Sektionen "Branding" på Settings bruger Media Library via `assets/js/settings-logo.js`, kun PNG, JPEG og WebP. Vejen er `SettingsService::set_logo_attachment_id()` med capability `merchboard_manage_settings`, egen nonce og admin-post-action og `settings_updated`-audit. `LogoAttachment` validerer server-side: offentligt attachment, MIME-type og filendelse, 64–2000 px, 1:1–6:1 og samme origin. Ingen SVG og ingen migration.
    - **Dashboard:** bootstrap-feltet `logo`. Headeren viser admin-logoet i stedet for sitenavnet, eller default-mærket ved siden af sitenavnet. Logo-pladen er token-baseret på de mørke temaer, og der er fallback ved fejl.
    - **Login:** `LoginBranding` på WordPress' egen `wp-login.php`, kun når handlingen er `login`, ikke ved interim login, og når `redirect_to` er en dashboard-URL. Det sker via `login_form_login` (observatør), `login_enqueue_scripts`, `login_body_class`, `login_headerurl` og `login_headertext`. Stylesheetet er statisk og scopet, følger `prefers-color-scheme` og bruger ingen JS. Login-flow, glemt adgangskode og reset er uændrede.
    - **Test:** unit (`BrandingTest`, `LogoSettingTest`, `ShellControllerTest`, `DesignTokensTest` inkl. logo-plade og login-CSS mod tokens) og integration mod rigtig WordPress og database (`Integration/Dashboard/BrandingTest`: PNG, JPEG, WebP, SVG, PDF, størrelse, rettighed, slettet logo, login-hooks og kontekst). Jest `brand.test.tsx` og bootstrap.
    - **i18n:** 19 nye strenge oversat til dansk.
    - **Ikke verificeret:** ingen browser til rådighed; login-CSS og header er ikke kontrolleret visuelt.
  - 7–8: udgår (indgår i trin 6).
  - 9 ✅ (2026-10-08, lokalt): samlet slutvalidering af fase 21.
    - **Suite fra rent udgangspunkt (`build/` slettet):** `php -l` 407 filer uden fejl; `npm run lint` grøn (ESLint, stylelint, tsc, PHPCS, PHPStan "No errors"); PHPUnit 1717; Jest 325 (17 suites); integration 432 mod en rigtig MariaDB 10.11.19 (projektets engangsdatabase, ikke LocalWP's); production build; `git diff --check` ren.
    - **Runtime i Merch Dashboard Local** (WordPress 7.1.3, WooCommerce 11.1.2): 69 checks via WP-CLI og HTTP med syntetiske MB-T21-data. 68 bestod i første kørsel; den sidste var en fejl i selve checket (sitets domæne `merchboard.local` indeholder ordet "merchboard") og blev verificeret korrekt bagefter (0 plugin-scripts på login-siden).
      - Plugin deaktiveret og aktiveret (schema 5, rolleversion 2, settings uændrede).
      - Alle seks temaer og `null` via `PATCH /me/preferences`, ugyldige værdier (400), brugerisolation og 401/403.
      - `data-theme` på `<html>` før CSS over HTTP; bootstrap med præcis de aftalte felter og `logo` med `url`, `width`, `height`, `alt` og `custom`.
      - Logo: PNG, JPEG og WebP gemt; SVG, for lille og ikke-attachment afvist; afvist uden rettighed; slettet logo giver default-SVG (serveret som `image/svg+xml`).
      - Login: branded login til dashboardet; ikke branded ved almindeligt login, wp-admin, andre sider, glemt adgangskode, interim login og registrering. Rigtigt login gennem `wp-login.php` til dashboardet; fejlet login viser WordPress' egen fejl.
      - `/me`, `/me/profile`, `/me/products`, `/me/orders` og `/me/sales` gav 200; creator-adgang (403 uden adgang og for en deaktiveret creator, 302 til login udlogget).
    - **Sitets egne data:** det eksisterende logo (attachment 198) og bruger 1's tema (`dark-pink`) blev bevaret; logo-indstillingen blev gendannet via `SettingsService`. Creators 1–5 er uændrede, og alle MB-T21-brugere, -attachments og -filer er fjernet (inkl. 12 billedstørrelser, som WooCommerce genererede undervejs uden for WordPress' metadata). 12 append-only audit-records er bevaret.
    - **Sikkerhedsscan:** ingen `wp_signon`, `authenticate`-, `login_url`- eller `upload_mimes`-hook, ingen hooks på glemt adgangskode eller reset, ingen localStorage eller cookies, ingen eksterne ressourcer, ingen nye afhængigheder, ingen nye tabeller eller migrationer; settings skrives kun via de godkendte services.
    - **Dokumentation:** præciseringer i ADR-043 og ADR-044 (2026-10-08); ADMIN.md (Branding) og SECURITY.md (branding, login og tema) opdateret.
    - **Ikke verificeret (kendt begrænsning):** ingen browser. Dashboard-header og logo, alle seks temaer visuelt, logo-pladen på mørke temaer, den brandede login-side visuelt og responsiv opførsel er ikke kontrolleret visuelt.
  - 10: commit, push og grøn CI (i18n, docs og slutverifikation er udført i trin 5–9).

---

## Fase 22 – Creator pricing ✅

Mål (ADR-049, rettet 2026-10-09): WooCommerce-salgsprisen er den endelige kundepris inkl. creator-profit og moms. Creator-profit = salgspris × markup % (creatorens markup 0–100 % eller en eksklusiv produktmarkup); udbetaling = profit for momsregistrerede og profit × 80 % for ikke-momsregistrerede. Merch Dashboard skriver aldrig WooCommerce-priser. Historisk profit og udbetaling sikres med immutable snapshots pr. ordrelinje. Penge regnes uden floats og uden valutaomregning. Design: [reports/2026-10-08-fase-22-creator-pricing.md](reports/2026-10-08-fase-22-creator-pricing.md); beslutninger: ADR-045–048 (delvist erstattet) og ADR-049.

- **Trin:**
  - 1 ✅ (2026-10-08): arkitekturanalyse uden implementering. Projektejeren godkendte 22 bindende beslutninger.
  - 2 ✅ (2026-10-08): endeligt design (udsalg, rabatter, tilstande, creatorskift, database, snapshot og ledger-integration). ADR-045–047 foreslået.
  - 3 ✅ (2026-10-08, lokalt, ikke committet): database- og domænefundament.
    - **Beslutninger:** ADR-045–047 accepteret og flyttet til DECISIONS.md med præciseringer (`cannot_apply`, ingen CHECK-constraints, den præcise `priced`-regel).
    - **Migration 6:** `merchboard_creators.default_markup_bps` (0 for alle) samt tabellerne `merchboard_pricing_overrides`, `merchboard_item_pricing` og `merchboard_sales_line_pricing` (append-only, ingen fremmednøgler).
    - **Capability:** `merchboard_manage_creator_pricing` (administrator, `RoleManager::VERSION` 3).
    - **Domæne:** det rene domæne i `src/Modules/WooCommerce/Pricing/` (beregning, tilstande, snapshot-regel, realiseret profit og repositories). Opt-in-uninstall sletter tabellerne og nulstiller aldrig WooCommerce-priser.
    - **Ikke implementeret endnu:** UI, REST, WooCommerce-skrivning, hooks og ændringer i `/me`. Ledgeren er uændret.
  - 4 ✅ (2026-10-08, lokalt, ikke committet): WooCommerce-integration uden UI. `PricingService` med preview, `apply()` (kun regular price via CRUD, aldrig udsalgspris, ingen overskrivning af drift) og den eksplicitte `apply_despite_drift()`; audit-actions `creator_pricing_applied` og `creator_pricing_drift_overwritten`. Runtime-verificeret mod WooCommerce 11.1.2 i Merch Dashboard Local (33/33, syntetiske data fjernet). Ingen REST og ingen hooks.
  - 5 ✅ (2026-10-08, lokalt, ikke committet): snapshot pr. ny ordrelinje (`woocommerce_new_order_item`, append-only, første vinder, kaster aldrig) og realiseret profit af ledger-rækker (`SalesProfit`, kun læsning; ledgeren er uændret). Runtime-verificeret mod WooCommerce 11.1.2 med HPOS (25/25, syntetiske data fjernet).
  - 6 ✅ (2026-10-08, lokalt, ikke committet): admin-UI "Pricing" på creatorens redigeringsside: standardmarkup, fast profit pr. parent ("Brug creatorens markup"), skrivebeskyttet forhåndsvisning, eksplicit anvendelse og anvendelse trods afvigelse med bekræftelse og stale-tjek. Audit for markup og fast profit. Runtime-verificeret mod WooCommerce 11.1.2 (37/37, syntetiske data fjernet). Ingen browser.
  - Moms og payout (2026-10-08, før trin 7, lokalt, ikke committet, ADR-048): creatorens momsstatus (standard "Nej", admin-felt og audit), snapshottet momsstatus, faktisk moms pr. ledger-række (`merchboard_sales_tax`, migration 7), `RealizedPayout` adskilt fra `RealizedProfit` (ekskl. moms). Runtime-verificeret mod WooCommerce med midlertidig moms (21/21).
  - Rettelse af beregningsmodellen ✅ (2026-10-09, lokalt, ikke committet, ADR-049): den tidligere model (grundpris + profit skrevet som regular price, anvendelse, drift og fast profit, trin 3–6) er erstattet af andelsmodellen. Pris-skrivningen er fjernet; produktmarkup i procent erstatter fast profit; snapshottet gemmer andel, kilde, prisdecimaler og momsstatus; profit og udbetaling beregnes ud fra rækkens betalte beløb inkl. moms. Migration 8 (`AddCreatorShareModel`, schema-version 8). Gamle snapshots har ukendt andel. Detaljer og runtime-resultat i rapporten.
  - Creator-profit i dashboardet ✅ (2026-10-09, lokalt, ikke committet, ADR-050): profit pr. produkt, pr. ordrelinje og ordre og for en salgsperiode i `/me/products`, `/me/orders` og `/me/sales` og i dashboardets Products, Orders og Sales. Ukendt eller ufuldstændig profit vises aldrig som 0. Detaljer i rapporten (afsnit 17).
  - Admin-ordrehistorik ✅ (2026-10-09, lokalt, ikke committet, ADR-051): "Merch Dashboard → Order history" med server-side pagineret liste pr. ordre, filtre, detalje med hændelser, linjer, snapshots og gemt moms, og diagnose af ukendt profit. Kun læsning. **Ingen sletning af ordrehistorik:** projektejeren har 2026-10-09 godkendt siden som ren visning; append-only-reglerne i ADR-037/038/047/048 gælder uændret (ADR-051, beslutningsnote). Detaljer i rapporten (afsnit 18).
  - Sletning af en testordres historik ✅ (2026-10-10, lokalt, ikke committet, ADR-052): projektejeren ændrede beslutningen fra 2026-10-09; admin kan slette én ordres gemte historik, når WooCommerce-ordren ligger i papirkurven eller er slettet (ny capability, nonce, indtastet ordre-ID, én transaktion med audit). Detaljer i rapporten (afsnit 18).
  - Salg inkl. moms ✅ (2026-10-10, lokalt, ikke committet, ADR-053): Overview, Sales og admin Sales viser salget inkl. gemt moms; fallback til ekskl. moms med mærkning, når moms mangler for ældre rækker.
  - Næste trin (rapportens afsnit 13), tjekket mod koden 2026-12-08:
    - **Ejerskift og livscyklus ✅, løst af ADR-049 i stedet for at slette.**
      - En produktmarkup gælder kun for den creator, der ejede produktet, da den blev sat (`EffectiveMarkup::resolve`, `belongs_to`). Efter et ejerskift gælder den nye ejers standardmarkup, og den gamle markup vises kun som ignoreret.
      - Snapshottet pr. ordrelinje fastfryser ejer og andel. Markuppen ligger på parent-produktet, så nye varianter er dækket.
      - Papirkurv og sletning kræver intet, fordi pluginet ikke skriver priser.
    - **Creator-API og dashboard ✅ delvist.** Profit pr. produkt, ordre og periode er bygget i `/me/products`, `/me/orders` og `/me/sales` (ADR-050). `pricing.default_markup_percent` i `GET /me` og standardreglen i Profile blev ikke bygget (se ROADMAP, "Åbne punkter").
    - **Runtime-verifikation ✅:** trin 4–6 og moms er runtime-verificeret på Local (33/33, 25/25, 37/37 og 21/21). Fasen er i drift siden 1.0.0.
    - **Docs, commit, push og CI ✅:** 0ca36c08, udgivet i `v1.0.0`.

---

## Fase 23 – Payouts og gavekort ✅ (implementeret og pushet; ikke produktionsgodkendt)

Mål: creators kan anmode om udbetaling af deres disponible beløb via bankoverførsel, PayPal eller et gavekort til webshoppen, oprettet manuelt i et gavekortplugin og valideret i Merch Dashboard gennem en udskiftelig adapter (anbefalet første integration: YITH WooCommerce Gift Cards 4.38.0); gavekortets værdi er det endelige payout-beløb efter ADR-049, uden tillæg eller fradrag af moms. Afregningen dokumenteres med et afregningsbilag, som Merch Dashboard danner på creatorens vegne (omvendt fakturering; brugeroplyst vejledning fra SKAT, ikke juridisk godkendt), og admin kan behandle anmodningerne og registrere gennemførte udbetalinger. Ingen automatiske betalinger og ingen eksterne services. Plan og ADR-udkast: [reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md).

- **Planlægning (2026-10-10):** 12 beslutninger godkendt af projektejeren (payout-formel efter ADR-049, karens 14 dage, audit-logget afregningsstart pr. creator, manuelt gavekort, opbevaring, `MERCHBOARD_PAYOUT_KEY`, separat capability til fulde betalingsoplysninger, annullering, loft 3/10, intet minimum, ingen gemte betalingsoplysninger, negativ saldo som udestående). ADR-054–060 var udkast (Foreslået). **Note 2026-10-11:** ADR-054–058 og ADR-060 er accepteret (DECISIONS.md); ADR-059 (opbevaring) er fortsat Foreslået og en produktionsblokering.
- **Åbent før implementering:** gavekort (udelukkelse af ordrer betalt med payout-gavekort fra payout-grundlaget, begrænsning til creatoren, udløb, restværdi, annullering og refundering, `MB-T23`-testdata) og revisor/jurist-afklaringer om bogføring og moms; for afregningsbilaget, prioriteret: (1) aftalegrundlag for omvendt fakturering (aftaler indgås uden for Merch Dashboard; dokumenteret før produktion; intet accept-flow i fase 23), (2) momsstatus og obligatoriske bilagsoplysninger, (3) rettelser, refunds og kreditnotaer, (4) creator- og virksomhedsstamdata, (5) opbevaring og adgang, (6) nummerering, periode og valuta. Ét afregningsbilag pr. payout er den foreløbigt anbefalede model; tekniske forslag: transaktionssikker bilagsnummerering, uforanderlige bilag med snapshots, korrigerende bilag med henvisning til det oprindelige, hver ledger-række afregnet højst én gang og sporbarhed ordre → beregning → bilag → payout → korrektion; moms, juridiske formkrav, dokumenttyper og bogføring er ikke godkendt, opbevaringsperiode og opt-in-uninstall (supplement til ADR-025), regnskabsmæssig validering af 20 %-reglen, ADR-052's samspil med gennemførte payouts.
- **Økonomiske invariants (forslag, rapportens afsnit 14):** historiske poster ændres aldrig; ukendte rækker blokerer; idempotens og unikke relationer; afslutning kræver manuel behandling, hvis saldoen ikke længere dækker. Nye forretningsbeslutninger: refunds af salg fra før afregningsstart, negative rækker uden karens, ændring af afregningsstart efter bilag, inddrivelse af udestående og ordrer betalt med payout-gavekort. Regnskabsregler blokerer produktion, ikke teknisk forberedelse.
- **Ejerbeslutninger og rækkefølge (forslag, rapportens afsnit 15):** anbefalinger til D1 (refunds forankres i cyklussens salgsrække), D2 (negative rækker straks, positive efter karens), D3 (afregningsstart låses efter første bilag), D4 (kun modregning og visning af udestående) og G1 (ordrer betalt med payout-gavekort udelukkes, hvis runtime-test bekræfter data). Ingen er vedtaget; D1–D3 blokerer de berørte regler, regnskabsafklaringer blokerer kun produktion.
- **Beslutningsregister og runtime-test (rapportens afsnit 16):** status for D1–D9 og G1–G3 (ingen godkendt); en trin-for-trin runtime-testprotokol for YITH WooCommerce Gift Cards 4.38.0 (andre YITH-plugins, fx Order Tracking, er uden for scope), der først må køres efter godkendelse af aktivering og `MB-T23`-testdata; beslutningsregel for G1 (model B kun ved pålidelig identifikation i alle indløsningsveje); tre spor: A dokumentation (nu), B isoleret implementering (efter tekniske ejerbeslutninger), C produktion (efter runtime-test, ejerbeslutninger og ekstern afklaring).
- **Kvalitetssikring (rapportens afsnit 17):** modsigelser rettet, tekniske påstande markeret som underbygget eller antagelse, D10 (foreløbigt bilagsindhold og stamdata) og D11 (rettelsesmekanisme) tilføjet registret, og en readiness-vurdering med de ejerbeslutninger, der åbner spor B (ADR-054/055/056/058, D1, D2, D6, D3; for bilag D8–D11 og ADR-060).
- **Fake-adapter (rapportens afsnit 18, plan):** `GiftCardProvider` med `FakeGiftCardProvider` i `tests/*/Support` efter projektets eksisterende mønster; registrering, validering, idempotens, adgang, audit og creatorens visning kan bygges og testes uden YITH WooCommerce Gift Cards, `MB-T23`, G1/G2 eller regnskabsgodkendelse (forudsætter godkendelse af ADR-055/057 og, hvis adgang og audit skal med, ADR-058). Beviser ikke, at YITH-integrationen virker.
- **23.2 payout-aggregering ✅ (2026-10-10):** ADR-054 med D1 og D2 godkendt; `LedgerCreatorPayouts` beregner optjent payout pr. valuta (afregningsstart som parameter, karens, ukendt blokerer).
- **23.3 datamodel, reservation og kryptering ✅ (2026-10-10):** ADR-055, ADR-056, ADR-058, D3 og D6 godkendt. Migration 9 (`merchboard_payouts`, `merchboard_payout_secrets`, `merchboard_creators.payout_start_at`), anmodning med idempotens og loft 3/10, annullering, afvisning, gennemførelse med ny saldokontrol, sodium-kryptering med `MERCHBOARD_PAYOUT_KEY`, capabilities (rolleversion 5), audit, karens i Settings og afregningsstart på creatorens side. Endnu ingen REST, dashboard eller admin-side for payouts.
- **23.4 REST ✅ (2026-10-10):** `GET /me/payouts` (pagineret), `GET /me/payouts/balance`, `POST /me/payouts` og `POST /me/payouts/{id}/cancel` (`MePayoutsController`) oven på 23.3-services; kun maskerede oplysninger, `no-store`, creator via `CreatorContext`.
- **23.5 dashboard ✅ (2026-10-10):** sektionen "Udbetalinger" (`payouts`) med saldo pr. valuta (ukendt vises som ukendt), karens, afregningsstart, metodestatus, anmodningsformular, egne anmodninger og annullering; kun eksisterende REST-routes. **ADR-059 (opbevaring) er fortsat uafklaret og skal besluttes før produktionsbrug.**
- **23.6 admin ✅ (2026-10-10):** undermenuen "Payouts" (`PayoutsPage`, `PayoutActions`) med kø og historik, afvisning med begrundelse, registrering af manuel overførsel og audit-logget visning af fulde oplysninger (kræver også `merchboard_view_payout_details`); manglende dækning eller ukendt saldo giver manuel behandling, aldrig automatisk gennemførelse.
- **23.7 gavekort ✅ (2026-10-11, ADR-057):** `GiftCardProvider`-kontrakten, `YithGiftCardProvider` (YITH WooCommerce Gift Cards 4.38.x, kun læsning), valg af gavekortplugin i Settings, metoden `gift_card`, registrering af et manuelt oprettet kort på admin-siden (validering under lås, ét kort pr. payout), creatorens visning `GET /me/payouts/{id}/gift-card` og schema-version 10. Runtime-test på Local bestået for registreringen; **G1 er ikke opfyldt** (admin- og REST-ordrer fratrækker ikke saldoen), så **G1–G3, R1 og ADR-059 blokerer produktionsbrug**.
- **23.8 afregningsbilag ✅ (2026-10-11, ADR-060, D5, D8–D11):** ét uforanderligt, foreløbigt afregningsbilag (`AFR-000001`…) pr. gennemført payout, udstedt i samme transaktion og under samme creator-lås som gennemførelsen; afregner de frigivne, endnu ikke afregnede ledger-rækker (D1/D2, hver række højst én gang), med overført saldo; korrigerende bilag som datamodel og service; D3-lås af afregningsstarten og D5-blokering af ADR-052-sletning; creator- og adminvisning; schema-version 11. **Ikke juridisk eller regnskabsmæssigt godkendt: R1–R4, G1–G3 og ADR-059 blokerer produktionsbrug.**
- **23.9 docs, runtime og review ✅ (2026-10-12):** dokumentationen er gennemgået og rettet; runtime på Merch Dashboard Local med syntetiske `MB-T23`-data (bank og PayPal med en testnøgle kun i testprocessen, idempotens, kryptering, audit, annullering, afvisning, refund efter bilag, to afregningsbilag med overført saldo, korrektion, D3, D5, IDOR) og oprydning til baseline; fuld validering. Fasen er klar til review, **ikke** til produktion.
- **Commit og CI (2026-10-12):** fase 23 er committet som `8519bd7` og pushet sammen med `14ddfd0`. CI for commit `14ddfd0` (run 38240753611, 2026-10-12): alle fire jobs grønne (PHP lint og statisk analyse, PHP-integration på MySQL 8.0.46, PHP 7.2-syntakstjek, JS lint/typer/tests/build); MySQL 8 er dermed verificeret. Ikke verificeret: samtidige bilagsudstedelser fra to forbindelser, gavekortregistrering med bilag på Local og browserbaseret UI-test. **Ikke produktionsgodkendt** (R1–R4, G1–G3, ADR-059).
- **Trin (forslag):** 23.1 beslutninger → 23.2 payout-aggregering → 23.3 datamodel, reservation og kryptering → 23.4 REST → 23.5 dashboard → 23.6 admin (bank/PayPal) → 23.7 gavekort (adapter + manuel registrering) → 23.8 afregningsbilag → 23.9 docs, runtime og review.

---

## Fase 24 – Ordreklargøring, payout-flow og produktionsblokeringer ✅ (plan godkendt 2026-10-12; lukket af projektejeren 2026-12-08)

**Lukket 2026-12-08:** projektejeren har lukket fasen, fordi det, der stod åbent (G1–G3 og ADR-059), er løst i senere faser. Trinene nedenfor står som de stod, også dem uden ✅.

Mål: admin kan markere ordrer klar til payout fra ordrehistorikken og se frigivne beløb, reservationer, betalinger og restsaldo pr. creator og valuta; gavekortintegrationen (G1–G3) afklares, hvor det er teknisk muligt; de øvrige produktionsblokeringer arbejdes systematisk igennem. Alle udbetalinger forbliver manuelle; systemet sender aldrig penge. Fase 23's ledger, payout-services og afregningsbilag genbruges; der bygges intet parallelt system. Afregningsbilag forbliver markeret foreløbige.

- **24.1 undersøgelse og plan ✅ (2026-10-12):** analyse af fase 23, ordrehistorikken og produktionsblokeringerne; Local verificeret skrivebeskyttet (YITH WooCommerce Gift Cards 4.38.0 aktiveret af projektejeren, schema-version 11, ingen testrester).
- **24.2 synlighed for admin ✅ (2026-10-12; committet og pushet som `a65169a`):** fanen "Saldi" på Payouts-siden viser pr. creator og valuta frigivet optjening, reserveret, udbetalt, saldo, disponibelt og udestående via `PayoutBalances`; en ukendt optjening vises som "Ukendt" med antallet af ukendte rækker, aldrig som 0. Ordrehistorikken viser kolonnen "Afregning" (fx "2 af 3 rækker" og bilagsnummer) i listen og bilagsnummeret pr. ledger-række på ordren, læst fra de gemte bilag (`SettlementRepository::settlements_for_orders()`/`settlements_for_events()`, intet genberegnes). Bilagsnummeret linker kun til udbetalingen med `merchboard_manage_payouts`. Ingen migration, ingen ændring af saldo- eller frigivelsesregler. Integrationstest med en rigtig anden databaseforbindelse: samtidige bilag for to creators får unikke numre (den ventende udstedelse venter reelt på tællerlåsen, timer ud og rulles helt tilbage), samtidig udbetaling for samme creator afvises (`busy`), og en ledger-række, som en anden forbindelse har afregnet uden om creator-låsen, afregnes aldrig to gange (unik nøgle; fuld rollback).
- **24.3 runtime på Local ✅ (2026-10-12):** gavekortregistrering med afregningsbilag via YITH WooCommerce Gift Cards 4.38.0 med syntetiske `MB-T23`-data, blokeret e-mail og baseline før og efter (identisk bortset fra 19 bevarede audit-rækker). Verificeret: fejlscenarier uden sideeffekter, AFR-000001 med de forventede beløb og rækker, idempotens, fuld rollback ved en fejl i bilagsudstedelsen uden tabt nummer, to reelt parallelle PHP-processer uden dobbeltregistrering eller dobbelt afregning, de nye visninger fra 24.2 og ingen gavekortkode uden for YITH's egne kort. Alt testdata er ryddet op, og gavekortudbyderen er nulstillet. Detaljer i fase 23-rapportens afsnit 16.7. Udført på den daværende kodestand (seneste commit `14ddfd0` plus ikke-committede ændringer); ikke gentaget på den nuværende `main` og historisk test-evidens, ikke en runtime-godkendelse af PR #2.
- **24.4 G1 i kode (integreret i `main` via PR #2 2026-10-16; G1 er ikke færdig):** efter ejerbeslutningerne B2–B5 (2026-10-16) og projektejerens særskilte godkendelse af merge (2026-10-16) er kuponværnet og visningen af gavekortpluginets egen registrering squash-merget som `950890c` (dokumentationscommit `4b39121`); CI er grøn i alle fire jobs. B1 er ikke registreret som en særskilt ejerbeslutning. Det er ikke en release eller deploy. Et payout-gavekort afvises som kupon på ordrer i admin og via REST API v3, og kan kontrollen ikke gennemføres, mens der findes registrerede payout-kort, afvises kuponen (fail closed; kan ramme almindelige kuponer, når YITH ikke er aktiv, understøttet eller bestået selvtesten). Visningerne mærker pluginets registrering som ikke bekræftet payout-status. Ledger, saldo, bilag og schema er uændrede af PR #2. Ikke runtime-verificeret mod rigtig WooCommerce og YITH. Kommissionsgrundlaget (model A/B/C) er ikke besluttet. Detaljer i fase 23-rapportens afsnit 16.8.
- **Version 1.0.0 og produktion (2026-10-18):** release-commit `f014e77` (`chore(release): v1.0.0`), tag `v1.0.0`, CI og release-workflowet grønne (runs `39148968674` og `39149658565`); draft-releasen har `merchboard-mvp-1.0.0.zip` og `.sha256`, byte-identisk med den lokale pakke. Projektejeren har installeret og aktiveret 1.0.0 direkte i produktion uden fejl (staging sprunget over; ikke verificeret af AI-agenter), oplyst, at bilaget med skabelonversion 6 er valideret efter en samtale med SKAT, og besluttet, at Payouts (bank og PayPal) må bruges i produktion (ADR-062, statusnote 2026-10-18). G1–G3, R3 og ADR-059 er fortsat uafklarede; payout-gavekort bør ikke bruges i produktion, før G1–G3 er afklaret.
- **Godkendt som plan (rækkefølge):**
  - **24.5 klar til payout (blokeret, ikke færdig):** afventer tre åbne ejerbeslutninger (skæringsdato, datodefinition, og om en ophævelse afvises, når den gør en ventende payout udækket) og derefter implementering; udviklingens forslag nedenfor er ikke godkendt. Status 2026-10-12: kørselsvejledningen til opgørelsen er rettet (TESTING.md); rapporten er ikke kørt mod Local eller produktion; en rigtig WP-CLI-kørsel er ikke udført (teststatus i TESTING.md); produktionstallene mangler. Trinnet omfatter handling, visning, audit og fortrydelse i ordrehistorikken (ADR-061, ny migration; nummeret fastlægges ved implementering efter K6). Foreløbige ejerbeslutninger A1–A4 nedenfor; A2-datoen er ikke valgt. **Afhængigheder afklaret 2026-10-12, ikke implementeret:** markeringen kan indføres som en ny tabel med egne audit-events uden at røre ledger eller udstedte bilag. Om saldoen påvirkes (A1), afgøres ét sted: frigivelsesbetingelsen i `LedgerCreatorPayouts::earned()`/`unsettled_rows()`. Tabellens nøgle afhænger af A3, overgangen af A2. Uden A1–A3 kan hverken migration eller handling fastlægges sikkert. Markeringen løser ikke kommissionsspørgsmålet for ordrer betalt med payout-gavekort; G1 er uafklaret.
  - **24.6 G2:** begrænsning af payout-gavekort til creatorens egen bruger via YITH-filtre. Kræver godkendelse af filtertesten.
  - **24.7 G3:** afstemningsliste over payout-gavekort brugt i annullerede eller refunderede ordrer, og evt. gendannelse af saldo efter ejerens valg.
  - **24.8 ADR-059:** opbevaring og sletning ved afinstallation efter ejerens beslutning.
    - **Status 2026-10-12:** B2 er implementeret og pushet (commit `c100a67`), og CI er grøn inkl. MySQL 8.0.46 (run `38295031014`).
    - **Commit B (committet og pushet som `84f6f0c`; CI-run `38306023884` grøn):** fritekstvagten `PayoutFreeText` for reference og afvisningsbegrundelse med fejlbesked og hjælpetekster, danske oversættelser af ADR-059's og vagtens tekster, docs og rettelse af rapportens uninstall-beskrivelser.
    - **Ikke udført:** runtime-test af afbrydelsen på Local (særskilt godkendelse).
    - **Ikke afklaret:** R3 (retsgrundlag og opbevaringsperiode).
  - **24.9 docs, runtime og final review.**
- **Samlet beslutningsliste (2026-10-12; kodearbejdet på 24.5 og G1 er standset, indtil beslutningerne foreligger; ingen ansvarlig person eller frist er fastsat; opdatering 2026-10-16: G1-koden fra 24.4 er integreret efter ejerbeslutningerne B2–B5 og projektejerens særskilte godkendelse af merge (B1 er ikke registreret som en særskilt ejerbeslutning), mens kommissionsgrundlaget fortsat afventer):** det er projektejeren, der godkender eller afviser udviklingens forslag; udviklingen (Claude) træffer ingen af beslutningerne og registrerer kun et valg som godkendt efter projektejerens udtrykkelige godkendelse. Alle forslag er **ikke godkendt**.

  | Område | Beslutning | Afklares af | Blokerer indtil da |
  | --- | --- | --- | --- |
  | 24.5 | Skæringsdato (idriftsættelsesdag, første dag i seneste afsluttede måned eller seneste almindelige afregningsbilag) | Projektejer, efter produktionsrapporten | 24.5-migrationen, frigivelsesreglen og overgangen for eksisterende ordrer |
  | 24.5 | Datodefinition (første salgsrække for hele ordren, salgsrække pr. cyklus eller WooCommerce-betalingsdato) | Projektejer | Overgangsreglen og 24.5-migrationen |
  | 24.5 | Ophævelse af klar-markering, når en ventende payout bliver udækket (afvis eller tillad efter bekræftelse med audit) | Projektejer | Ophævelseshandlingen, dens audit og tests |
  | G1 | Kommissionsmodel A/B/C og om den gælder fra en skæringsdato eller med tilbagevirkende kraft | Projektejer, efter revisorens svar | Al videre G1-implementering; produktion af payout-gavekort |
  | G1 | Understøttede ordrekanaler og håndteringen af resten (REST API v1/v2, "Pay for order", andre plugins) | Projektejer | Afslutning af G1 |
  | G1 | Backup- og gendannelsesprocedure for Local og derefter runtime-test af kuponværnet og visningerne | Projektejer | Start af Local med `main`'s kode (migration til schema-version 13; forældet 2026-10-18: proceduren er verificeret, og Local kører med schema-version 16); runtime-verifikation af G1 (udestår) |
  | G1 | Fail closed i staging og produktion: kontrol af installeret version og gennemførte gavekort-payouts, eller udtrykkelig accept af risikoen | Projektejer | Næste release med kuponværnet |
  | Operatør | Gennemgå og kør skæringsdatorapporten (`bin/mb-245-cutover-report.php`) i et godkendt, sikkert miljø efter TESTING.md | Ansvarlig operatør (udpeges af projektejeren) | Valget af skæringsdato (24.5) |

  **Krav fra projektejeren 2026-10-12: creatorens egen rabatkode udelukker ordren fuldstændigt.** Adskilt fra revisorens A/B/C-valg og fra G1's gavekortproblemer.
  - **Status 2026-10-18 (ADR-068, version 1.0.1):**
    - **Projektejerens beslutninger:** tilladelse til at implementere funktionen; trin a og b først; creatoren skal kunne se koden, men den er skjult, indtil creatoren trykker på en knap; ældre ordrer omfattes ikke; udgives som 1.0.1 før fase 25; migration 17 (Alerts flyttes til 18); runtime-test af præcis 1.0.1 på Local før produktion.
    - **Præcisering af udelukkelsen (projektejeren, 2026-10-18):** kun linjerne fra den creator, hvis kode er brugt, udelukkes. Andre creators' varer i samme ordre tæller normalt i salg, fortjeneste, payout og ordrehistorik. Det afviger fra kravets "uanset antal creators på ordren" og retter den første 1.0.1. Version 1.0.1 genbruges, og migration 17 er ændret på stedet (ADR-068, pkt. 7).
    - **Ændring af K5 (projektejeren, 2026-10-18):** kuponen behøver ikke at være låst til én e-mailadresse; kravet om e-mailbegrænsning og koblet bruger er fjernet. Kuponen skal stadig findes og må ikke være en gavekortkode.
    - **Implementeret og testet automatisk, ikke runtime-verificeret:** trin a (registrering efter K1, K4 og den ændrede K5 med historik og afvigelsesadvarsel; `GET /me/discount-code` og kortet "Din rabatkode") og trin b (afgørelse i synkroniseringen, M2-filteret på alle læsemodeller, åben sag ved afregnede rækker, visning i ordrehistorikken).
    - **Ikke implementeret (trin c, K2):** tilbageholdt beløb, registrerede hændelser på åbne sager, "Bekræft" med spejlrækker og "Ophæv".
    - Se [features/creator-discount-codes.md](features/creator-discount-codes.md). Teksten nedenfor er det oprindelige krav og design.
  - **Krav:** admin registrerer pr. creator dennes egen rabatkode. En ordre, hvis kuponlinjer indeholder en registreret creator-kode, udelukkes helt (salg, profit, kommission, payout-saldo, afregningsbilag, visning som almindelig salgsordre), uanset antal creators på ordren og delbetaling med payout-gavekort. Udløseren er brugen af koden, ikke beløbet. Udelukkelsen er varig: ændringer, refunderinger eller fjernelse af kuponen bringer ikke ordren tilbage. Ukendte kupondata behandles aldrig som "ingen creator-kode". Udstedte afregningsbilag ændres ikke automatisk.
  - **Udviklingens første løsningsforslag (ikke godkendt; delvist erstattet af designbeslutning 1–3 nedenfor: under M2 lukkes en udelukket ordre ikke med tilbageførsler, og afregnede beløb håndteres med tilbageholdelse og spejlrækker):** en tabel over creator-koder med historik (normaliseret kode, creator, gyldig fra/til, oprettet af; en kode tilhører højst én creator); en tabel over udelukkede ordrer (ordre, årsag, kode-ID, creator, tidspunkt; slettes aldrig automatisk). Synkroniseringen læser ordrens kuponkoder via WooCommerce CRUD (samme for HPOS og klassisk lagring) og behandler en udelukket ordre som en ordre, der ikke tæller: en ordre, der aldrig er synkroniseret, får ingen ledger-rækker; en allerede synkroniseret ordre lukkes med tilbageførsler (append-only, som når en ordre forlader en talt status). Har ordren rækker i et udstedt bilag, tilbageføres intet automatisk; ordren markeres til manuel beslutning. Audit for oprettelse, ændring og fjernelse af koder og for hver udelukkelse. Migration med to nye tabeller (nummeret fastlægges efter K6).
  - **Projektejerens foreløbige anbefalinger 2026-10-12 (ikke endelige beslutninger):**
    1. **Historiske ordrer:** en nyregistreret kode gælder fra registreringstidspunktet og frem; ældre, ikke-afregnede ordrer omfattes kun efter en særskilt, udtrykkelig beslutning.
    2. **Afregnede ordrer:** markeres tydeligt til manuel behandling; ingen automatisk tilbageførsel og ingen ændring af udstedte bilag; en korrektion kræver projektejerens særskilte godkendelse.
    3. **Synlighed:** udelukket fra almindelige salgs-, profit- og payout-visninger og fra alle økonomiske beregninger; administratorer med de rette rettigheder kan finde ordren i ordrehistorikken med status "Udelukket – creator-rabatkode".
    4. **Rettighed:** afventer kontrol af mindst privilegium. Fund: `merchboard_manage_creators` dækker oprettelse, redigering, aktivering og brugerkobling; `merchboard_manage_creator_pricing` dækker det, der afgør, hvad creators får udbetalt (andel, momsstatus, produktmarkup), og er bevidst adskilt fra creator-administration. Begge har i dag kun rollen administrator. Projektejerens foreløbige valg (2026-10-12, ikke endeligt godkendt): den eksisterende `merchboard_manage_creator_pricing` med validering og audit af kodeændringer; ingen ny capability nu. Vurdering af en ny, særskilt capability: den giver ingen sikkerhedsgevinst i dag (begge ville kun ligge på administrator), og en indehaver af pricing-capability'en kan allerede sætte enhver creators andel til 0; den reelle ekstra risiko er, at en fejlregistreret, udbredt kupon udelukker mange ordrer på tværs af creators, hvilket afbødes bedre af validering, audit og gyldighed fra registreringen (punkt 1) end af en ny capability. En særskilt capability giver kun gevinst, hvis rollerne senere opdeles, og koster en ny rolleversion.
    5. **Løsningen som helhed:** designet er godkendt 2026-10-12 (designbeslutning 1–7, låseprotokollen og K1–K6 nedenfor); implementering er ikke tilladt uden særskilt, udtrykkelig tilladelse. Krav: en kodeændring må ikke få historiske ordrer til utilsigtet at komme ind i eller ud af ledgeren, og afregnede rækker ændres aldrig automatisk.
  - **Projektejerens designbeslutninger 2026-10-12 (godkendt som designvalg; ingen implementering, migration, database- eller Local-ændring er godkendt):**
    1. **M2 (filtermodel):** udelukkede ordrer holdes ude af aktuelle beregninger, visninger og nye bilag; historiske bilag ændres ikke.
    2. **Spejlrækker** tæller straks uanset fortegn og forsinkes ikke af D2.
    3. **Tilbageholdt beløb** pr. creator og valuta = summen af de oprindelige bilagsrækkers gemte kommission, kun mens sagen er åben. Spejlrækker dannes ud fra disse historiske værdier; enhver afvigelse afbryder hele afgørelsen atomisk.
    4. **Creatoren** ser det samlede tilbageholdte beløb pr. valuta med forklaring, uden ordreoplysninger; administratoren ser detaljer og auditspor.
    5. **Gyldighed:** WooCommerce' oprettelsestidspunkt; afgørelsen gemmes permanent ved første vurdering; manglende eller utilstrækkelige data giver en åben sag.
    6. **Bekræft og ophæv** gælder hele ordren og er atomiske; bekræft fra en åben sag, ophæv fra en åben eller udelukket sag; begge kræver `merchboard_manage_payouts` og `merchboard_manage_creator_pricing`, begrundelse og audit.
    7. **Historiske bilag og korrektionsposter** forbliver synlige; aktuelle visninger og nye bilag følger M2-filteret. Forklaringsteksterne er forslag, der gennemgås før implementering.
  - **Fælles låseprotokol (godkendt 2026-10-12 som særskilt teknisk designvalg, inklusive de nødvendige ændringer i eksisterende payout-kode; godkendelsen gælder kun designet og er ikke tilladelse til implementering):**
    - Den eksisterende navngivne creator-lås bevares.
    - Creatorens database-række låses med `FOR UPDATE` i transaktionen, før saldo eller relevante afregningsdata læses.
    - Protokollen gælder payout-anmodning, annullering, afvisning, gennemførelse inklusive bilagsudstedelse, gavekortregistrering og ændring af afregningsstart.
    - Udelukkelsesafgørelser låser først ordren og derefter alle berørte creator-rækker i stigende ID-rækkefølge.
    - Designet skal dækkes af tests med to samtidige databaseforbindelser for kapløb, rollback og idempotens.
    - Almindelig synkronisering og ændring af karensperioden er fortsat uden for omfanget.
  - **Afhængigheder til 24.5:** reglen for medregning af ledger-rækker samles ét sted (afregnede rækker og spejlrækker tæller altid, spejlrækker straks; rækker på udelukkede ordrer, åbne sager og bekræftede udelukkelser tæller ikke; det tilbageholdte indgår separat i saldoen); migrationsrækkefølgen fastlægges, når begge designs er godkendt.
  - **Tidligere uafklarede punkter** (gyldighed og registrering, afregnede ordrer, brugerflade, rettigheder): afgjort ved K1–K6 nedenfor. De foreløbige valg ovenfor gælder kun i det omfang, K1–K6 bekræfter dem.
  - **Projektejerens beslutninger K1–K6 (godkendt 2026-10-12 med vilkårene nedenfor; godkendelse af design og beslutningsgrundlag, ikke tilladelse til at implementere creator-rabatkodefunktionen):**
    - **K1 Gyldighed og registrering – godkendt:**
      - En kode gælder fra registreringstidspunktet og frem; ingen tilbagedatering og ingen fremtidig startdato.
      - En registrering består af creator, normaliseret kode (som WooCommerce normaliserer kuponkoder; sammenlignes uden forskel på store og små bogstaver), WooCommerce-kuponens ID, gyldig fra (registreringens commit), gyldig til (tom = aktiv), oprettet af og afsluttet af. Registreringer bevares permanent; en ændring afslutter den gamle registrering og opretter en ny.
      - Højst én aktiv kode pr. creator og højst én aktiv creator pr. kode.
      - En ordre er omfattet, når dens kuponkode matcher en registrering, hvis periode [fra, til) indeholder ordrens WooCommerce-oprettelsestidspunkt (designbeslutning 5). Ældre ordrer omfattes ikke automatisk.
      - Samtidige registreringer serialiseres både pr. creator og pr. normaliseret kode i fast rækkefølge, og unikheden kontrolleres i samme transaktion, så to samtidige handlinger ikke kan skabe modstridende aktive registreringer. Det er adskilt fra payout-låseprotokollen (en registrering ændrer ingen saldo) og testes med to databaseforbindelser. Registrering og afslutning auditeres (registrerings-ID, creator, kupon-ID, valideringsresultat; ingen e-mails).
    - **K2 Allerede afregnede ordrer – godkendt med vilkår:**
      - En ordre med afregnede rækker bliver en åben sag. Eksisterende bilag og korrektionsrækker ændres aldrig automatisk.
      - Handlingerne "Bekræft" og "Ophæv" bygges i første version. De gælder hele ordren atomisk og kræver begge capabilities (K4), begrundelse og audit.
      - **Ingen økonomisk konsekvens ignoreres:** så længe sagen er åben, er det afregnede beløb tilbageholdt (designbeslutning 3), ordrens ikke-afregnede rækker tæller ikke og frigives ikke til payout, og refunderinger og andre hændelser i WooCommerce efter udelukkelsen registreres på sagen (med type og beløb) og vises som en del af den uafklarede økonomiske sag. Intet af dette frigives automatisk til payout.
      - **Korrektionsmekanismen:** konsekvenser for allerede afregnede rækker afregnes kun gennem "Bekræft", som er den godkendte korrektionsmekanisme: spejlrækker ud fra de oprindelige bilagsrækkers gemte værdier (designbeslutning 2 og 3), afregnet i et senere bilag. Ved "Ophæv" skrives de registrerede hændelser i ledgeren ved den almindelige synkronisering (faste nøgler forhindrer dubletter), og de afregnes som almindelige rækker. Andre korrektioner kræver en særskilt godkendt mekanisme.
      - Sletning af ordrehistorik (ADR-052) må ikke slette afgørelser, registrerede hændelser eller auditspor.
    - **K3 Brugerflade – godkendt som struktur:**
      - **Administrator:** kode og historik på creatorens side; status og filter for åbne sager i ordrehistorikken; tilbageholdt beløb pr. creator og valuta under Payouts; på en åben sag også de registrerede hændelser.
      - **Creator:** kun samlet tilbageholdt beløb pr. valuta og en forklaring; ingen ordreoplysninger, kundedata eller afvigelsesmarkeringer.
      - Forskellen mellem tilbageholdt beløb og almindelig payout-saldo vises tydeligt.
      - Teksterne er fortsat udkast, indtil de er dokumenteret endeligt: "Ordrer købt med din egen rabatkode tæller ikke med i dit salg og din fortjeneste. Var en sådan ordre allerede afregnet, holdes beløbet tilbage, indtil det er afklaret, og rettes derefter med en korrektionspost i et senere bilag." Korrektionspost: "Korrektion: ordre #X udelukket (købt med din egen rabatkode). Ordren indgik i AFR-n."
    - **K4 Rettigheder – godkendt:** ingen ny capability. Oprettelse og afslutning af koder kræver `merchboard_manage_creator_pricing`. Afgørelser i ordrehistorikken ("Bekræft" og "Ophæv") kræver både `merchboard_manage_payouts` og `merchboard_manage_creator_pricing`. Server-side capability-kontrol, nonce-validering og audit er obligatorisk for alle handlinger.
    - **K5 Brede eller usikkert afgrænsede koder – godkendt (e-mailkravet ændret af projektejeren 2026-10-18, se status ovenfor):**
      - Ingen undtagelser i første version.
      - Kuponen skal findes, må ikke være en gavekortkode og skal være begrænset til præcis én e-mailadresse uden jokertegn, som svarer til creatorens koblede bruger. Kan kravet ikke verificeres (fx ingen koblet bruger), afvises registreringen.
      - Ændres kuponens afgrænsning eller ID efter registreringen, vises en administrativ advarsel. Ændringen ændrer ikke tidligere gemte ordreafgørelser og afslutter ikke registreringen automatisk; en ordre med en registreret kode inden for gyldigheden udelukkes fortsat og markeres med en afvigelse for admin.
    - **K6 Fælles regel og migrationsrækkefølge – godkendt:**
      1. Først et forberedende trin uden adfærdsændring, der samler reglen for, hvilke ledger-rækker der tæller (i `LedgerCreatorPayouts` og `PayoutBalances`), og den godkendte låseprotokol. Det dokumenteres og testes, at eksisterende saldi og bilag er uændrede.
         - **K6.1-status (2026-10-12): implementeret og lokalt valideret; MySQL 8.0.46 valideret i CI (run `38281746123`, 593 tests, 16397 assertions); committet og pushet som `015f4bb` på `main`.** Implementeret med projektejerens tilladelse i hovedmappen. Det ucommittede arbejde fra 24.2, G1 og 24.5 er bevaret uændret.
           - **Rækkeregel:** `LedgerCreatorPayouts::earned()` og `unsettled_rows()` bruger fælles private hjælpere for D1, D2 og "kendt". Karensreglen i `unsettled_rows()` er flyttet fra PHP til samme SQL-fragment som i `earned()`. `PayoutBalances` er uændret, fordi den kun bruger `earned()`. Offentlige konstanter og signaturer er uændrede.
           - **Låseprotokol:** `CreatorRowLock` (ny klasse) bruges i anmodning, annullering, afvisning, gennemførelse inkl. bilag, gavekortregistrering og afregningsstart (ADR-055, note 2026-10-12). `SettlementDocuments::correct()` er uden for.
           - **Uændret:** skema og migrationer, `PayoutRepository.php` og `WooCommerceModule.php`.
           - **Tests:** `PayoutRowRuleTest` (karakterisering med orakel, grøn før og efter) og `PayoutCreatorRowLockTest` (to forbindelser), se TESTING.md. Lint, unit/Jest og den fulde integrationssuite er grønne på MariaDB 10.11.19.
           - **Dokumentationen** er tilføjet uden at ændre det øvrige ucommittede indhold.
      2. Derefter implementeres creator-rabatkodefunktionen efter en separat, udtrykkelig implementeringstilladelse.
      3. Fase 24.5 bygger videre på den samme fælles regel.
      4. Migrationsnumre fastlægges efter kontrol af den faktiske migrationshistorik og rækkefølgen i releaseplanen; der vælges ikke et nummer ud fra en antagelse.
    - **Konsistenskontrol (2026-10-12):**
      - **M2 og refunderinger:** udelukkede ordrers ikke-afregnede rækker tæller aldrig; hændelser efter udelukkelsen skrives ikke i ledgeren, men registreres på sagen (K2). Ved "Ophæv" skrives de ved synkroniseringen; ved "Bekræft" får de ingen kommissionseffekt, fordi ordren samlet giver 0.
      - **Tilbageholdelse og spejlrækker:** det tilbageholdte er bilagsrækkernes gemte kommission; "Bekræft" erstatter det med spejlrækker af præcis samme beløb i samme transaktion, så intet tælles dobbelt; enhver afvigelse afbryder hele afgørelsen.
      - **Uforanderlige bilag:** udstedte bilag og korrektionsrækker ændres aldrig; korrektioner sker kun via spejlrækker i senere bilag.
      - **Låseprotokol:** "Bekræft", "Ophæv" og udelukkelsesafgørelser følger den godkendte protokol (ordre, derefter creator-rækker i stigende ID-orden); registrering af koder har sin egen serialisering (K1).
      - **Payout-regler:** gennemførelse kræver fortsat saldo ≥ 0 inkl. det tilbageholdte beløb; D1–D3 og D5 er uændrede; reservationer er uændrede; G1 påvirkes ikke.
    - **Stadig ikke tilladt eller afklaret:** implementering af creator-rabatkodefunktionen (kræver sin egen udtrykkelige tilladelse; det forberedende trin K6.1 er tilladt og implementeret, se ovenfor); endelige brugerfladetekster; migrationsnumre (K6.4).

  1. **Skæringsdato:** foreløbig anbefaling a) idriftsættelsesdagen. Betinget af produktionsrapporten, som kun køres med projektejerens udtrykkelige tilladelse. Ingen endelig dato.
  2. **Datodefinition:** anbefaling a) første salgsrække for hele ordren (en genåbnet ordre beholder sin historiske status). Afventer endelig godkendelse.
  3. **Ophævelse:** anbefaling a) afvis, hvis en ventende payout bliver udækket, og vis hvilke payouts der blokerer. Afventer endelig godkendelse; implementeres ikke før da.
- **Afventer ejerens godkendelse (ingen implementering før svar):**
  - **A1–A4 (foreløbige ejerbeslutninger 2026-10-12, ikke implementeret; 24.5 afventer A2-skæringsdatoen, afklaring af konflikterne nedenfor og implementering):**
    - **A1:** markeringen påvirker frigivelsen. En ordres positive rækker tæller først, når ordren er markeret (eller ligger før skæringsdatoen, A2); derefter gælder D2 uændret.
    - **A1-b (præciseret 2026-10-12, løsning b):** en umarkeret ordre bidrager pr. creator og valuta højst med sit negative nettobeløb: min(0, summen af dens ikke-afregnede, kendte rækker i creatorens vindue). En fuldt refunderet ordre giver 0, en delvist refunderet ordre ingen kunstig negativ saldo, og et negativt nettobeløb skjules aldrig. Markerede ordrer og ordrer før skæringsdatoen behandles uændret efter D2.
      - **Virkning på D2:** for umarkerede ordrer tæller negative rækker ikke længere hver for sig med det samme, men kun det negative nettobeløb (straks); positive rækker tæller ikke alene. Efter markering gælder D2 uændret (refunderinger straks, salg efter karens).
      - **Virkning på afregningsbilag:** har en umarkeret ordre et negativt nettobeløb, afregnes alle dens ikke-afregnede rækker samlet i næste bilag (summen er nettobeløbet; de positive rækker afregnes da uden karens, fordi de kun nedsætter fradraget). Med nettobeløb ≥ 0 afregnes ingen af dens rækker, før ordren er markeret. Udstedte bilag ændres ikke.
      - **Åbent teknisk punkt:** kommer der en ny række på en umarkeret ordre, efter at dens negative nettobeløb er afregnet (fx en korrektion), skal reglen sikre, at ordren aldrig samlet giver positiv kommission uden markering; løses og testes under implementeringen.
      - **Uafklaret detalje:** præsentationen af refunderinger, der afregnes i et bilag før (eller uden) det tilhørende salg. Revisorvurdering er fravalgt (ADR-062, 2026-10-17); præsentationen er ikke besluttet.
    - **A1-c:** en markering kan ophæves med audit, indtil nogen af ordrens relevante ledger-rækker indgår i et afregningsbilag; derefter ikke.
    - **A1-d:** ordrer betalt helt eller delvist med payout-gavekort kan ikke markeres, før G1 er besluttet og implementeret.
    - **A2:** skæringsdato; ordrer før datoen behandles som klar ved læsning, uden masseindsættelse. **Datoen og definitionen af "før datoen" er ikke valgt.** Datoen kan ikke vælges forsvarligt uden produktionsrapporten: kun den viser, hvor mange ordrer og hvor stor saldo hver dato rammer, og hvilke ventende payouts der bliver udækkede. Der er ingen adgang til produktionsdata. Et skrivebeskyttet WP-CLI-script (`bin/mb-245-cutover-report.php`, version 2; gennemgangsmateriale, `bin/` indgår ikke i plugin-pakken; test: `tests/Integration/WooCommerce/CutoverReportTest.php`) sammenligner idriftsættelsesdagen, begyndelsen af seneste afsluttede måned og seneste afregning med definitionerne første salgsrække i ledgeren (hele ordren eller pr. cyklus) og WooCommerce-betalingsdato. Det viser optjent/frigivet beløb og disponibel saldo før og efter, nyligt udækkede ventende payouts med underskud samt refunderinger og negative nettobeløb på umarkerede ordrer. Det udfører kun SELECT i `START TRANSACTION READ ONLY`, afbryder ved enhver læsefejl og læser betalingsdatoen med SQL i stedet for at indlæse WooCommerce-ordrer. **Kvalitetssikret 2026-10-12** med syntetiske data på integrationstestens engangsdatabase (MariaDB 10.11): "før"-tallene er lig `LedgerCreatorPayouts::earned()`, og "efter"-tallene, D1, ukendte beløb, afregnede rækker, ordrer med flere creators, genåbnede ordrer, ventende payouts, fejlafbrydelse og afvisning af skrivninger er testet. Ikke testet: produktionens datamængde; den øvrige teststatus står i TESTING.md. Kendte begrænsninger: alle ledger-rækker indlæses i PHP-hukommelsen; WordPress og andre plugins kan skrive under WP-CLI's opstart og nedlukning uden for scriptets transaktion; "seneste afsluttede måned" regnes i site-tid, og "seneste afregning" er én fælles dato på tværs af alle creators (det nyeste afregningsbilag; korrigerende bilag tæller ikke), ikke hver creators egen seneste afregning; tallene simulerer de foreløbige, ikke-implementerede regler og forudsætter, at ingen ordrer er markeret. Det afventer gennemgang og kørsel af den ansvarlige; det køres ikke mod Local eller produktion af udviklingen. Kørselsvejledning: TESTING.md, "Kørselsvejledning: opgørelse af skæringsdato (trin 24.5)".
    - **Udviklingens forslag (ikke godkendt; de tre valg er åbne ejerbeslutninger):** skæringsdato = idriftsættelsesdagen, med forbehold for produktionsrapporten (risiko: ordrer fra før idriftsættelsen frigives uden gennemgang; "seneste afregningsdato" er et alternativ, hvis rapporten viser få berørte ordrer og ingen nye udækkede payouts); datodefinition = første salgsrække i ledgeren for hele ordren (risiko: en ordre genåbnet efter datoen gennemgås ikke); ophævelse afvises, når den gør en ventende payout udækket, med en besked om hvilke payouts der blokerer (risiko: rettelser blokeres, og ved ordrer med flere creators blokerer én creators payout for alle). Fund: salgsrækken i cyklus 1 får tidspunktet fra WooCommerce' betalingsdato (ellers oprettelsesdatoen) ved synkroniseringen, så definitionerne "første salgsrække" og "betalingsdato" afviger kun, hvis betalingsdatoen er ændret bagefter, mangler, eller ordren er genåbnet.
    - **A3:** hele ordren; alle creators på ordren markeres samlet.
    - **A4:** capability `merchboard_manage_payouts`.
  - **Konflikter fundet før implementering:**
    - **Refundering af umarkeret ordre (A1 + A1-b):** løst af ejeren 2026-10-12 med løsning b (se A1-b); præsentationen i bilag er ikke besluttet (revisorvurdering fravalgt, ADR-062).
    - **Krav til markering og ophævelse (A3 + A1-c, dokumenteret 2026-10-12, ikke implementeret):**
      - Én markering pr. ordre for alle creators (én række), så markeringen er atomisk.
      - Creator-låsen kan ikke tages for flere creators samtidig (indlejrede låse understøttes ikke). Derfor transaktionel rækkelåsning: ophævelsen læser markeringen `FOR UPDATE` og kontrollerer i samme transaktion, at ingen af ordrens relevante rækker er afregnet; bilagsudstedelsen læser markeringen med delt lås (`LOCK IN SHARE MODE`) sammen med rækkerne. Ophævelse afvises, hvis nogen relevant række er afregnet.
      - Ingen ubemærket overtræk: før ophævelsen beregnes saldoen efter ophævelsen for hver creator på ordren; bliver en creators saldo negativ, mens creatoren har ventende payouts, afvises ophævelsen med en resultatkode, eller den kræver en udtrykkelig bekræftelse, der auditeres og vises på de berørte payouts (valget mellem de to afventer ejeren). Den eksisterende kontrol ved gennemførelse (manuel behandling) gælder fortsat.
      - Integrationstests med to separate databaseforbindelser: samtidig ophævelse og bilagsudstedelse, samtidig markering og ophævelse, samt rollback.
    - **A1-d:** kontrollen bruger gavekortpluginets registrering; kan den ikke læses, afvises markeringen (fail closed). Uden en varig registrering (G1) kan et slettet kort skjule en gavekortbetaling.
  - **G2-filtertest:** godkendelse af et midlertidigt test-mu-plugin til runtime-test af `ywgc_verify_coupon_code_condition` og `yith_ywgc_check_gift_card` (tidligere D7-d, ikke godkendt).
  - **G3-valg:** a) Merch Dashboard gendanner YITH-saldoen (skrivning til pluginets data, ændring af ADR-057's kontrakt) eller b) afstemningsliste og manuel håndtering (anbefalet først).
  - **ADR-059:** opbevaring af payout-, bilags- og audit-data ved opt-in-uninstall og opbevaringsperiode (periode fastsættes med revisor).
  - **Browsertest:** Playwright (ny dev-afhængighed) eller manuel gennemklikning på Local.
- **Kræver ekstern afklaring (revisor/jurist), ingen kode før svar:** R3 (opbevaring), kommissionsgrundlaget for ordrer betalt med payout-gavekort (G1, model A, B eller C; ingen valgt) samt udløb og restværdi (G3).
- **Drift (projektejer):** `MERCHBOARD_PAYOUT_KEY` med backup i produktionens `wp-config.php`; procedure for nøgleskift er en senere teknisk opgave.
- **R4 (aftalegrundlag for omvendt fakturering):** forretningsmæssigt afklaret med dokumenterede forbehold 2026-10-17 (ADR-061): modellen baseres på SKAT's mundtlige vejledning uden yderligere skriftlig vurdering, og vilkårene samles i en standardaftale, som accepteres skriftligt uden for pluginet. Ikke en juridisk, momsmæssig eller regnskabsmæssig godkendelse; ingen kodeændring.
- **R1 (moms, bilag, rettelser og payout-gavekort) og R2 (20 %-reglen):** forretningsmæssigt afklaret med dokumenterede forbehold 2026-10-17 uden yderligere skriftlig vurdering ([ADR-062](DECISIONS.md) og [ADR-063](DECISIONS.md): kommission inkl. moms, hvor moms beregnes; manglende stamdata indsamles; rettelsesbilag med beløb og suffiks til originalen; gavekortdokumenter i egen serie; 20 %-reduktionen fjernes med regulering af historiske afregninger). **R2 trin 1–3 implementeret 2026-10-17:** reduktionen er fjernet fra beregningen; afregnede rækker beholder den payout, der er gemt i bilaget; genberegning, regulering og modregning findes som særskilte admin-trin ("Recalculations", schema-version 14). Eksport med manifest og checksums er implementeret (trin 3, schema-version 15). **R2 er runtime-verificeret på Local 2026-10-17** (ADR-063, "Runtime-verifikation"); CI er grøn på MySQL 8.0.46 (se nedenfor). **R1: K05 og K12 implementeret 2026-10-17** (moms af kommissionen og visningen på bilaget, skabelonversion 3; committet) **og K06** (historik over momsstatus, schema-version 16; committet) **og K09** (stamdata på bilaget, skabelonversion 4, ingen migration; committet) **og rettelsesbilag efter K10/K15** (skabelonversion 5, ingen migration, 2026-10-18; committet), testet automatisk. **Runtime på Local 2026-10-18:** K09's visning af manglende stamdata er runtime-verificeret uden skrivninger (indstillinger, creatorens side, payoutens side og PDF med skabelonversion 4; dokumentation uden for repoet i `MerchBoard-r2-runtime\runs\2026-10-18-fase2-efter-trin5`); K09's skriveveje er afprøvet af projektejeren på Local samme dag, og projektejeren har bekræftet, at K09 virker som ønsket (samlet bekræftelse; det er ikke dokumenteret, hvilke deltrin der blev udført). Teknisk dokumenteret read-only: auditposterne 511–514 (creatorens CVR/SE-felt gemt og tømt for creator 1; udsteders CVR gemt med testværdien `12345678`, som ikke er et gyldigt CVR-nummer, og tømt igen), at begge værdier er fjernet bagefter, og at intet bilag blev udstedt i testvinduet. Ikke teknisk dokumenteret: afvisning af ugyldige værdier, genindlæsning og at et uændret gem ikke auditeres. Ikke afprøvet: creatorens juridiske navn og adresse og udfyldte stamdata på et nyt bilag. Testen blev udført på creator 1; `company_cvr` er nu en tom indstilling (funktionelt tom, ikke byte-identisk med den manglende nøgle før testen), auditposterne 511–514 er permanente, og der ryddes ikke op i databasen. K10/K15 er testet automatisk, men ikke runtime-verificeret; runtime-testen er udskudt efter projektejerens beslutning 2026-10-18 (ADR-062, statusnote 2026-10-18); K06's registrering af momsstatus og momsscenarierne i K05/K12/K15 er heller ikke runtime-verificeret (Local har ingen momshistorik og ingen afregnede rækker med momsregistrering). **CI (pushet 2026-10-18):** run `39137073798` for commit `cbe55d1`, alle fire jobs bestået; integration på MySQL `8.0.46-0ubuntu0.24.04.4` med 831 tests, 31.938 assertions og 2 skipped (de to MariaDB-specifikke tests, se TESTING.md); lokalt på MariaDB 831 tests, 31.957 assertions og 0 skipped; det resterende tekniske arbejde står i ADR-062 og kræver særskilt plan og godkendelse. Ikke en juridisk, skattemæssig eller bogføringsmæssig validering.
- **CVR udskudt fra første version (projektejerens beslutning 2026-10-18; [ADR-062](DECISIONS.md), statusnote 2026-10-18):** CVR-funktionalitet og en integration med CVR-registret via API flyttes til en senere fase (se "Senere"). Der findes ingen API- eller CVR-registerintegration; K09's eksisterende felter for udsteders CVR-nummer og creatorens CVR/SE-nummer kontrollerer kun formatet og forbliver urørte. Der registreres ingen CVR-værdier, heller ikke testdata på Local, så nye bilag viser CVR som "Ikke registreret". Udstedte bilag, snapshots, PDF-gengivelse og auditdata ændres ikke. En kommende Local-verifikation af K09 registrerer ingen CVR-værdier eller stamdata og udsteder ingen bilag eller payouts. *(Præcisering 2026-10-18: med projektejerens særskilte godkendelse blev K09's skriveveje alligevel afprøvet på Local med testværdier, der er fjernet igen; udsteders test-CVR `12345678`, som ikke er et gyldigt CVR-nummer, står permanent i auditposterne 513–514. Ingen bilag eller payouts blev udstedt i testvinduet.)*
- **Moms fratrækkes udbetalingen til ikke-momsregistrerede creators (projektejerens beslutning 2026-10-18, [ADR-064](DECISIONS.md)):** implementeret 2026-10-18, ikke committet; testet automatisk, ikke runtime-verificeret. For salg, hvor creatoren ikke var momsregistreret, udbetales andelen af salgsprisen ekskl. salgets faktiske moms (omgør ADR-063 pkt. 1 fremadrettet); gælder alle ikke-afregnede rækker. Nye afregningsbilag har skabelonversion 6 og viser den fratrukne moms. Udstedte bilag og udførte reguleringer (bl.a. `R2-000001`) står uændret, og nye R2-genberegninger er spærret.
- **Produktionsblokeringer:** R3, G1–G3 og ADR-059 er uafklarede. R1 og R2 er forretningsmæssigt afklaret. R1 blokerer produktionsbrug, indtil den besluttede implementering er gennemført og testet. R2's implementering er gennemført og runtime-verificeret på Local (ADR-063); CI er grøn på MySQL 8.0.46 (run `39137073798`), og R2's forbehold (modregningsret og momsmodel) bevares. En blokering fjernes kun, når det konkrete krav er dokumenteret opfyldt; en grøn testkørsel eller CI er ikke en produktionsgodkendelse.
- **Ikke verificeret:** browserbaseret UI-test af bl.a. de nye visninger fra 24.2 (afventer valg) og samtidighed under webserverens egne requests (24.3 brugte to parallelle WP-CLI-processer); G1-kuponværnet og -visningerne mod rigtig WooCommerce og YITH (backup- og gendannelsesproceduren er verificeret, og Local kører med schema-version 16, 2026-10-18; runtime-testen af G1 kræver fortsat særskilt godkendelse).
- **Kendt fejl (ikke rettet af PR #2):** en databasefejl ved læsning af ledgeren vises på ordrens side i ordrehistorikken som manglende historik (PROJECT-STATUS.md, Known bugs).

---

## Fase 25 – Alerts: integration af MerchAlert ✅ (godkendt 2026-10-24; alert-API og webhooks endeligt efter SparkyBot-tjekket)

> Projektejerens beslutning 2026-10-24: fase 25 er godkendt. Alert-API og webhooks godkendes endeligt først efter SparkyBot-tjekket ("Senere"); indtil da er de slået fra pr. creator som standard (ADR-073 pkt. 10) og åbnes kun for udvalgte creators. Release 1.1.0 (25.10.3) udgives samlet med fase 26.
>
> **2026-10-25:** SparkyBots udvikler har 2026-10-25 bekræftet, at integrationen virker og isolerer korrekt (botten udløses kun af de rigtige produkter); projektejeren har derefter godkendt alert-API og webhooks endeligt (2026-10-25). Adgangen pr. creator er stadig slået fra som standard (pkt. 10). Udviklerens ønske om produktbilledet i webhooken er trin 25.12.5.

Mål: projektejerens ældre plugin MerchAlert integreres fuldt i Merch Dashboard ([ADR-065](DECISIONS.md), [ADR-066](DECISIONS.md), [ADR-067](DECISIONS.md); [features/alerts.md](features/alerts.md)). Når en ordre bliver betalt, får den creator, som produktet er tilskrevet via sin kategori, en alert i sit OBS-overlay med lyd og en valgfri Twitch-chatbesked. Creator-portalens funktioner flyttes til sektionen "Alerts" i creator-dashboardet, og alt om Creator ID udgår. Fokus er kun alert-systemet; resten af dashboardet ændres så lidt som muligt. Hvert trin godkendes særskilt, og der stoppes efter hvert trin.

- **25.1 Beslutninger og docs ✅ (2026-10-18; ingen kode):** ADR-065–067, statusnoter på ADR-016 og ADR-018, undtagelsen fra Project Isolation for MerchAlert-repoet (AI-DEVELOPMENT.md), denne fase, [features/alerts.md](features/alerts.md) og MODULES.md.
- **25.2 Fundament ✅ (2026-10-19, committet; testet automatisk, ikke runtime-verificeret):** modulet `Alerts`, migration 18 (`merchboard_alert_events`; 17 er givet til creatorens rabatkoder), settings med kill switch (`alerts_enabled`, slået fra som standard, Settings → Alerts), capability `merchboard_manage_alerts` (`RoleManager::VERSION` 6), vagt mod samtidigt aktivt MerchAlert, og routing ved betalt ordre til `merchboard_alert_events` via `ProductCreatorLink::creator_id()` med duplikatvagt (unik pr. ordrelinje og creator; ADR-065, statusnote). PHPCS-konfigurationen har fået `memory_limit` 512M, fordi cachen for hele kodebasen ikke længere kan gemmes inden for PHP's standard på 128M.
- **25.3 Overlay-siden ✅ (2026-10-19, committet som `a9b6bce`, CI grøn; testet automatisk, ikke runtime-verificeret):** migration 19 (`merchboard_alert_overlays`; fjerner også kundens fornavn fra alerts efter projektejerens privacy-beslutning 2026-10-19: kun brugernavnet vises), offentlige routes (`/merchboard-alerts/overlay/{id}/` og legacy `/ccmerch-alert/creator-overlay/{id}/`), feedet `GET merchboard/v1/alerts/overlay/{id}/feed` med cursor på alert-id, long-poll (8 sekunder), short-poll som reserve, `hash_equals` og rate-limit (60/min), skabelonerne (`$FirstName` og `$UserName` giver brugernavnet eller "Anonymous", `$OrderNumber`, `$Product`, `$Quantity`, `$Category`, `$Variation`; ét gennemløb) og overlay-scriptet i TypeScript (`build/overlay.js`). Legacy-URL'en for det globale overlay følger i 25.9.
- **25.4 Dashboard-sektionen "Alerts", overlay ✅ (2026-10-19, committet som `f7e486b`, CI grøn; testet automatisk, ikke runtime-verificeret):** sektionen "Alerts" (før "Profile") med opsætning af overlayet, browser source-URL (kopiér, åbn), ny URL efter bekræftelse, testalert (et tilfældigt publiceret produkt via feedet; gemmes ikke) og indstillingsformularen (tekst, sekundær tekst, tekststil, boks og billede, timing), REST `GET`/`POST`/`PATCH merchboard/v1/me/alerts/overlay`, `…/regenerate` og `…/test`, og audit `alert_overlay_created` og `alert_overlay_id_regenerated`. Font, designer og lyde følger i 25.5 og 25.6.
- **25.5 Designer og fonte ✅ (2026-10-19, committet som `952f870`, CI grøn; testet automatisk, ikke runtime-verificeret):** designeren i sektionen "Alerts" (1920 × 1080-lærred, flyt og skalér billede, hovedtekst og sekundær tekst med pointer eller egenskabspanel, snap-to-grid, gem og nulstil layout), fontvælger med de godkendte fonte og advarsel om en font, der ikke længere er godkendt, admin-undermenuen Merch Dashboard → Alerts med fanen "Fonts" (Google Fonts API-nøgle, katalog i 30 dage, godkend og fjern; audit), Google Fonts i CSP'en for dashboard-shellen og overlay-siden (ADR-067) og fontens stylesheet på overlay-siden. Fontbiblioteket ligger i options og en transient i stedet for den planlagte tabel (ADR-065, statusnote); ingen migration. Opt-in-afinstallation sletter fontbibliotekets options.
- **25.6 Lyde ✅ (2026-10-19, committet som `9b01cec`, CI grøn; testet automatisk; projektejeren har afprøvet upload og afspilning i en browserfane på Local (ikke i OBS)):** kortet "Sounds" i sektionen "Alerts": lyde til og fra, standardlyd og lyd pr. af creatorens kategorier med upload, erstat, afspil og slet; REST `POST`/`DELETE /me/alerts/overlay/sounds/{slot}` og `audio_enabled` i `PATCH`; filerne ligger i mediebiblioteket med creatoren som ejer (`_merchboard_alert_sound_creator`), og kun ejerens filer afspilles, vises eller slettes; MP3, WAV eller OGG, højst 10 MB og 30 sekunder (MerchAlerts standarder), og filen skal kunne læses som lyd (MerchAlert slap ulæselige filer igennem); overlayet afspiller kategoriens lyd (også for underkategorier) eller standardlyden; den første lyd slår lyde til; OBS afspiller lyden automatisk uden klik, også efter genstart (OBS' browser source kører med `autoplay-policy=no-user-gesture-required`), mens en almindelig browserfane kan blokere lyd, medmindre autoplay er tilladt for sitet i browserens indstillinger (projektejerens beslutning 2026-10-19: ingen knap på overlay-siden); kortet bekræfter, at lyden er gemt, og advarer, når lyde er slået fra; dashboardets CSP har fået `media-src 'self'`. Grænserne kan ændres af administratoren fra 25.9.2. Opt-in-afinstallation bevarer lydfilerne som almindelige medier. *Fra 25.13 (projektejerens beslutning 2026-10-24):* opt-in-afinstallation sletter alerts' uploadede filer, men aldrig MerchAlerts filer, som importen overtog.
- **25.6.1 Layout af sektionen "Alerts" ✅ (projektejerens ønske 2026-10-19; testet automatisk, ikke runtime-verificeret):** kortene står i to balancerede kolonner på brede skærme (én på smalle) og stables uden luft mellem sig (projektejerens ønske 2026-10-19: mindre luft, fx under browser source-kortet), knappen "Gem overlay-indstillinger" lige over designeren, og designeren altid nederst i fuld bredde (projektejerens ønske 2026-10-19); formularen er ikke længere begrænset til 40rem.
- **25.6.2 Skjult overlay-URL ✅ (projektejerens ønske 2026-10-19; testet automatisk, ikke runtime-verificeret):** OBS-URL'en vises med det hemmelige ID maskeret, indtil creatoren trykker på "Show URL" ("Vis URL"); en ny URL starter skjult igen. "Copy URL" kopierer den rigtige URL uden at vise den (kun hvis browseren nægter udklipsholderen, vises og markeres den), og "Open overlay" er en knap, der åbner overlayet i et nyt vindue, så URL'en heller ikke ses i statuslinjen.
- **25.6.3 Lydbibliotek ✅ (projektejerens forslag 2026-10-19; testet automatisk, ikke runtime-verificeret):** fanen "Sounds" under Merch Dashboard → Alerts: administratoren uploader lyde (samme kontrol som creatorens, højst 50) og fjerner dem (audit `alert_sound_library_added`/`_removed` med filnavnet); creators vælger en lyd fra biblioteket i hver lyd-række (`POST /me/alerts/overlay/sounds/{slot}` med JSON `library`) i stedet for at uploade; creators sletter aldrig biblioteksfiler, og en fjernet bibliotekslyd afspilles ingen steder. Filvalideringen er samlet i `SoundFiles`.
- **25.6.4 Undermenu "Alerts" ✅ (projektejerens ønske 2026-10-19; testet automatisk, ikke runtime-verificeret):** dashboard-sektioner kan have en menugruppe (`group`, `group_label` i `merchboard_dashboard_sections`); "Alerts" er nu et menupunkt, der åbner og lukker, med "Overlay-indstillinger" (samme URL `alerts/` som før) og "Historik" (`alerts/history/`, viser "not available yet" indtil 25.7). Flere punkter kan tilføjes senere. En lille generel ændring af dashboardets menu (FRONTEND.md, sektioner).
- **25.6.5 Tekststørrelse i boksene ✅ (projektejerens ønske 2026-10-19; testet automatisk, ikke runtime-verificeret):** ny indstilling `text_fit` ("Tekststørrelse i boksene"): `fixed` (fast skriftstørrelse som hidtil; længere tekst skæres af, standard), `shrink` (skriftstørrelsen er den største; overlay-scriptet gør lang tekst mindre, ned til 8 px, indtil den passer i boksen) eller `grow` (boksen beholder bredden og vokser med teksten; højden fra designeren er den mindste; en boks, hvis midte er i den nederste halvdel af lærredet, beholder sin bundkant og vokser opad, og når hovedteksten vokser opad, flytter billedet lige så meget op, så afstanden til teksten bevares (projektejerens ønske 2026-10-19); andre bokse vokser nedad fra toppen). Gælder hoved- og sekundærteksten, og designerens forhåndsvisning viser det samme.
- **25.6.6 Flere lag og justering i designeren ✅ (projektejerens ønske 2026-10-19; testet automatisk, ikke runtime-verificeret):** Shift-, Ctrl- eller Cmd-klik (eller Shift+Enter) vælger flere bokse, som flyttes sammen (den trukne boks snapper, de andre følger med samme afstand); knapperne Venstrejustér, Centrér vandret, Højrejustér, Justér til top, Centrér lodret og Justér til bund; "Justér i forhold til" lærredet eller de valgte elementers omrids (med ét valgt element altid lærredet); fortryd og gentag (projektejerens ønske 2026-10-19) med Ctrl/Cmd+Z og Ctrl/Cmd+Shift+Z (eller Ctrl+Y) og knapperne "Fortryd"/"Gentag" for alle layoutændringer (et træk er ét trin, højst 100 trin; tekstfelter uden for designeren beholder browserens egen fortryd). Boksen til sekundær tekst vises kun i designeren, når sekundær tekst er slået til i overlay-indstillingerne, og designeren gemmer altid formularens valg for den (rettelse: en ældre kopi af layoutet kunne ellers slå sekundær tekst fra igen).
- **25.6.7 Navne på bibliotekslyde ✅ (projektejerens ønske 2026-10-19; testet automatisk, ikke runtime-verificeret):** administratoren giver en lyd i lydbiblioteket et navn ved upload ("Navn (valgfrit)") eller senere ("Omdøb"); navnet er ren tekst på højst 60 tegn, gemmes som vedhæftningens titel og vises for creators; uden navn bruges filnavnet uden endelse. Omdøbning auditeres (`alert_sound_library_renamed` med nyt og tidligere navn).
- **25.6.8 Alertens længde efter lyden ✅ (projektejerens ønske 2026-10-19; testet automatisk, ikke runtime-verificeret):** afkrydsningen "Vis alerten så længe lyden spiller" under Timing (`display_from_sound`, standard fra): en alert med lyd vises præcis så længe lyden varer (overlayet læser lydens længde i browseren, mindst 1 sekund) og toner derefter ud; alerts uden lyd, eller hvis længden ikke kendes inden 3 sekunder, bruger visningstiden.
- **25.6.9 Tekstanimationer ✅ (projektejerens ønske 2026-10-19; implementeret 2026-10-19, testet automatisk, ikke runtime-verificeret):** kortet "Animationer" i overlay-indstillingerne med et eksempel, der afspiller det valgte i loop (kan sættes på pause), og knappen "Afspil animation" i designeren, som viser de ikke-gemte valg; 12 ind-animationer (fade, glid op, pop, skrivemaskine, split, bølge, fald ned, 3D-spin, 3D-rul, sløret ind, tør over, skyggemaling), 11 effekter (ingen, neonglød, glødpuls, hjerteslag, glitch, dansende skygge, smeltende, bølge, 3D-svæv, dybdepuls, ånde) og 10 ud-animationer, med farve og hastighed (langsom/normal/hurtig); indstillingen `animations` (`main_text`, `secondary_text`), normaliseret som de øvrige; standarden (fade, ingen effekt, fade) ændrer intet. Én motor (`assets/src/overlay/animations.ts`/`.css`) bruges af overlayet og designeren. Oprindelig plan: en standard-suite af tekstanimationer inspireret af de 40 eksempler i [prismic.io/blog/css-text-animations](https://prismic.io/blog/css-text-animations), skrevet som egne implementeringer (ingen kopi af eksemplernes kode). Creator vælger for hoved- og sekundærtekst tre ting hver for sig: **ind-animation** (fx fade som i dag, skrivemaskine med markørvalg, split, bølge pr. bogstav, 3D-spin), **effekt mens den vises** (fx neon/glød, glitch, dansende skygge, smeltende tekst, 3D-rotation, vægt-puls med variable fonte) og **ud-animation**, med højst et par valg pr. animation (farve, hastighed). Lignende eksempler slås sammen (skrivemaskine 21–23, split 10/26/27/29, glød 8/12/32, 3D 6/11/13/15/34, vægt 30/36/37/39/40); hover-effekterne (1, 26–30, 37) laves om til tidsstyrede animationer; 16, 17, 18, 19 og 24 udelades, fordi de kun giver mening på en hjemmeside (projektejerens beslutning 2026-10-19). Forhåndsvisning med "Afspil" i designeren; vægt-puls tilbydes kun med en variabel font.
- **25.6.10 Tekst med baggrund ✅ (implementeret 2026-10-19, testet automatisk og visuelt i Chrome, ikke runtime-verificeret på Local):** "Tekstfyld" pr. tekst i kortet "Animationer og tekstfyld": tekstfarven, 8 egne gradienter/mønstre (regnbue, nordlys, solnedgang, hav, ild, guld, slikstriber, matrix) eller et billede, stille, glidende til siden eller faldende; eksemplet og designeren viser det før det gemmes. Kortet "Billeder til tekst" (lige under "Animationer og tekstfyld"; vises kun, når en tekst fyldes med et billede, efter projektejerens ønske 2026-10-19): creatorens egne billeder (PNG, JPG, GIF eller WebP, højst 5 MB og 4096 × 4096 pixels, højst 10; en animeret GIF bevæger sig). Admin-fanen "Images": billedbibliotek (højst 50, navn, omdøb, fjern; auditeret). Fyldet ligger på hvert bogstav (forskudt efter bogstavets plads), så det løber hen over hele teksten, også under bogstav-animationer, og boksens baggrund bevares; skygge og glødeffekter bliver drop-shadows. Oprindelig plan: teksten fyldes med en baggrund (som 5. Text masking, 4. Matrix, 31. Aurora og 35. Rainbow spotlight): færdige gradienter/mønstre uden upload, creatorens eget billede eller GIF (PNG, JPG, GIF eller WebP, med størrelsesgrænse) og et billedbibliotek, som administratoren fylder som lydbiblioteket (projektejerens beslutning 2026-10-19).
- **25.6.11 Tekst rundt om billedet ✅ (implementeret 2026-10-19, testet automatisk og visuelt i Chrome; projektejeren har afprøvet det på Local 2026-10-19: virker):** "Placering" for hovedteksten: "I tekstboksen" eller "Rundt om billedet", med retning (med eller mod uret), hastighed (stille, langsom, normal, hurtig) og "Gentag teksten hele vejen rundt". Hovedtekstens boks bliver billedets boks med en margen på 1,2 skriftstørrelser; hvert tegn (også mellemrum) sidder på en afrundet ramme (`offset-path`) efter bogstavernes bredder, gentaget med " • " så det fylder rammen, og glider rundt; en for lang tekst gøres mindre. Animationer og tekstfyld virker også på rammen. Eksemplet viser teksten rundt om et stedfortræder-billede, og designeren viser den rundt om billedet (hovedteksten er så ikke en boks for sig). Oprindelig plan: som 20. Text frame border rotation: hovedteksten lægges langs billedets ramme og roterer rundt om det, så der ikke bruges en tekstboks; designeren viser billedet med teksten omkring.
- **Opdeling (projektejerens beslutning 2026-10-19):** 25.6.9–25.6.11 er tre trin, som hver godkendes og committes for sig.
- **25.7 Historik og gensend ✅ (implementeret 2026-10-19, testet automatisk, ikke runtime-verificeret):** siden Alerts → Historik: creatorens ordrer med alerts, 10 pr. side og nyeste først, med alerts pr. ordre (antal, produkt, variant) i en udfoldelig liste, "Opdatér (60)" øverst til højre i kortet, der tæller ned til den automatiske opdatering hvert minut, mens siden vises (projektejerens ønske 2026-10-19; de viste ordrer bliver stående, til de nye er hentet), "Gensend alert" og "Gensend ordre" (via overlayets kø som testalerts; gensendelse af chatbeskeden følger med 25.8) og "Anonymisér brugernavne" (forkorter til første tegn; gemmes for den indloggede bruger med `GET`/`PATCH /me/alerts/preferences` som user meta, ikke i browseren som oprindeligt planlagt, fordi dashboardet ikke må bruge browser-storage, FRONTEND.md og SECURITY.md). Oprindelig plan: pagineret historik, detaljer, anonymisering af navne og gensend af alert eller ordre. **Stop alle alerts** (projektejerens ønske 2026-10-19): en knap på historiksiden, der med det samme afbryder den alert, overlayet viser (også lyden), og tømmer køen, både de alerts, der venter i overlayet, og dem, der endnu ikke er hentet; nye køb efter stoppet vises som normalt. ✅ Implementeret: stoppet tømmer serverens kø af gensendelser og testalerts og giver overlayet en ny version (`AlertOverlayRepository::touch()`, altid mindst et sekund nyere); feedets long-poll svarer straks på en ny version, og overlay-siden genindlæser sig og starter forfra fra "nu", så ikke-hentede køb springes over. *Fra 25.13 (projektejerens beslutning 2026-10-24):* siden beholder sin cursor over genindlæsningen; alerts, den allerede har hentet, forsvinder, men køb, den endnu ikke har hentet, vises stadig. Gensend virker pr. kanal (overlay, API, webhooks og chatbot), også uden et overlay.
- **25.8 Twitch-chatbot ✅ (ADR-066, statusnote 2026-10-20; implementeret 2026-10-20, testet automatisk, ikke runtime-verificeret):** chatbotten opfylder Twitchs krav til chatbot-badge og chat identity (app access token til afsendelse, EventSub-webhook til at lytte).
  - **Admin (fanen "Chatbot"):** Twitch-appens Client ID og Secret, log ind med bot-kontoen, beskedform (én pr. ordrelinje eller én pr. ordre med tilpasselig produktliste), status (app-token, webhook, seneste rate limit), kanalerne med botten og et chatvindue pr. kanal (eget vindue via EventSub, Twitchs indlejrede chat som fallback) med "Send som bot".
  - **Creator (Alerts → Chatbot):** "Tilføj botten til din kanal" (godkend `channel:bot` hos Twitch), fjern igen, slå beskeder til og fra, skabelon med forhåndsvisning og testbesked; råd om moderator/VIP for højere grænse.
  - **Afsendelse:** Action Scheduler, beskedlog mod dobbelte beskeder, kø efter Twitchs rate limit, gensend fra historikken sender også chatbeskeden.
  - **Data:** migration med kanaler, beskedlog og kortvarig chatlog (24 timer, 200 pr. kanal); krypterede credentials i en option.
- **25.8.1 Kick-chatbot: beslutning ✅ (ADR-069, accepteret 2026-10-20; kun docs):** Kick godkendt som ekstern service; én fælles chatbot på tværs af Twitch og Kick; creatorens Kick-token gemmes krypteret (projektejerens godkendelse 2026-10-20).
- **25.8.2 Kick-chatbot og fælles chatbot-motor ✅ (ADR-069; implementeret 2026-10-20, testet automatisk, ikke runtime-verificeret):**
  - **Fælles motor:** kø, beskedlog, beskedformat, skabelon og chatlog bliver platformsuafhængige; Twitch og Kick er adaptere. Twitchs opførsel og tests er uændrede.
  - **Creator (Alerts → Chatbot):** et kort pr. platform ("Din Twitch-kanal", "Din Kick-kanal") med "Tilføj botten til din kanal", testbesked og "Fjern botten"; fælles skabelon, beskeder til og fra pr. platform.
  - **Admin (fanen "Chatbot"):** en sektion pr. platform med app, bot, badge-tjekliste, kanaler og chatvindue med "Send som botten"; webhook-URL'en til Kick-appens indstillinger vises.
  - **Kick:** OAuth 2.1 med PKCE (`channel:read`, `chat:write`, `events:subscribe`), afsendelse med `type: "bot"` og creatorens krypterede token (fornyes automatisk, tilbagekaldes ved "Fjern botten"), abonnement på `chat.message.sent` med app-token, webhook verificeret med RSA-SHA256 og Kicks offentlige nøgle.
  - **Data:** migration 21 (platform på kanaler, beskedlog og chatlog; krypterede Kick-tokens), en option til Kick-appen.
  - **YouTube:** undersøgt 2026-10-20 (chat findes kun under en livestream, intet bot-badge, kvote på 10.000 enheder pr. dag, Googles verificering af appen); først udskudt, samme aften genoptaget som 25.8.3–25.8.4.
  - **Resultat på devpage (2026-10-20):** virker efter projektejerens test; Kick-appen skal have scopes `channel:read`, `chat:write` og `events:subscribe` slået til.
  - **Test:** automatiske tests; pushes som eksperimentel og testes af projektejeren på devpage (Kicks webhooks kan ikke modtages på Local). `type: "bot"` har kendte 500-fejl hos Kick ([KickDevDocs #343](https://github.com/KickEngineering/KickDevDocs/issues/343)); afklares under testen.
- **25.8.3 YouTube-chatbot: beslutning ✅ (ADR-070, accepteret 2026-10-20; kun docs):** YouTube Data API v3 godkendt som ekstern service; YouTube bliver tredje platform i den fælles chatbot; køb, mens creatoren ikke er live, venter til næste stream (højst 24 timer); bottens og creatorens Google-tokens gemmes krypteret.
- **25.8.4 YouTube-chatbot ✅ (ADR-070; implementeret 2026-10-21, testet automatisk, ikke runtime-verificeret):**
  - **Admin (fanen "Chatbot"):** YouTube-sektion med Google-appens Client ID og Secret (kun formatet tjekkes; Google kan ikke tjekke en app uden login), redirect-URL, log ind med bot-kontoen (`youtube.force-ssl`, Google spørger altid om kontoen), besked når Google ikke længere godkender bottens login (fx efter 7 dage i testtilstand), tjekliste og kvotestatus.
  - **Creator (Alerts → Chatbot):** kortet "Din YouTube-kanal" med "Tilføj botten til din kanal" (`youtube.readonly`), testbesked (kun under en livestream; ellers "ikke live") og "Fjern botten" (tilbagekalder tokens hos Google); råd om at gøre botten til moderator.
  - **Afsendelse:** `liveChatMessages.insert` (højst 200 tegn) i den aktive livestreams chat med bottens token; live-tjekket (`liveBroadcasts.list` med creatorens token) gemmes 10 minutter, når creatoren er live, og 1 minut, når ikke. Ikke live: live-tjek kun ved ordre og testbesked plus ét genforsøg efter 5 minutter; derefter springes ordrens beskeder over (projektejerens beslutning 2026-10-21; oprindeligt 5 genforsøg over højst 24 timer). Når en besked sendes eller en testbesked lykkes, sendes de ventende med det samme (højst hvert 10. minut). Stop ved `quotaExceeded` til midnat Pacific Time. Et afvist creator-token fornyes én gang; afviser Google også fornyelsen, glemmes kanalen.
  - **Admin-chatvindue:** YouTubes indlejrede live-chat for den aktive stream, ellers en tekst og et link til kanalens `/live`.
  - **Data:** migration 22 (`broadcaster_id` varchar(64), `broadcaster_login` varchar(100)), option `merchboard_alert_youtube` med Google-appen og bottens krypterede tokens; creatorens krypterede tokens i kanaltabellen.
  - **Test:** automatiske tests; pushes som eksperimentel og testes af projektejeren på devpage med et Google-projekt i testtilstand.
  - **Resultat på devpage (2026-10-21):** login, kanalopslag og live-tjek virkede; beskeder blev afvist med 403 `forbidden`, fordi teststreamen var privat (andre konti, også botten, kan ikke skrive i en privat streams chat). Rettet med projektejerens godkendelse: et afvist YouTube-svar logges med Googles fejltekst, og creatorens testbesked og admins "Send som botten" forklarer årsagen (privat stream, chat kun for abonnenter eller medlemmer, gør botten til moderator); dashboardet viser nu også YouTube som platform i Googles redirect-besked.
  - **Kø (projektejerens beslutning 2026-10-21):** live-tjek ved ordren og ét genforsøg efter 5 minutter; derefter springes ordrens beskeder over (erstatter 5 genforsøg over 24 timer). Committet som eksperimentel (`1adfe51`, CI grøn).
- **25.8.5 Privatlivspolitik og vilkår for YouTube-chatbotten ✅ (ADR-071; implementeret 2026-10-21, testet automatisk, ikke runtime-verificeret):** Google kræver dem for at YouTube-appen kan sættes i produktion.
  - **Offentlige sider** under dashboardets adresse uden login: `legal/youtube` (app-forside), `legal/youtube-privacy` og `legal/youtube-terms`, på dansk med `/da`; kun når teksterne er offentliggjort.
  - **Admin (fanen "YouTube-vilkår"):** privatlivspolitik og vilkår på engelsk og dansk, redigerbare, med et komplet udkast med pladsholdere; URL'erne til Google Cloud; "Kræv ny godkendelse fra alle" giver en ny version.
  - **Fejl ved live-tjekket (devpage 2026-10-22, rettet efter projektejerens godkendelse):** testbeskeden gav 409 `forbidden`, fordi YouTube afviste live-tjekket (`liveBroadcasts.list`, 403), og koden hverken gemte Googles fejlkode eller håndterede opbrugt kvote der. Nu logges Googles fejlkode og -tekst; `quotaExceeded` lader beskederne vente til midnat Pacific Time (og der kaldes ikke, mens kvoten er brugt op, heller ikke for testbeskeder); manglende adgang til livestreams (`insufficientPermissions`, `insufficientLivePermissions`, `liveStreamingNotEnabled`) giver en forklaring til creator og admin i stedet for 409. Committet som eksperimentel (`ea5ca51`, CI grøn).
  - **Resultat på devpage (2026-10-22):** YouTube-chatbotten virker efter projektejerens test med `ea5ca51`. Google Cloud-appen er sat i produktion med de offentlige sider, og projektejeren har sendt den til Googles verificering (afventer; indtil da viser Google en advarsel ved login).
  - **Virksomhedsoplysninger (projektejerens ønske 2026-10-21):** pladsholderne udfyldes fra indstillingerne, når siderne vises: nye felter virksomhedsnavn og kontakt-e-mail (Settings → "Virksomhedsoplysninger"), afregningsbilagenes CVR-nummer og WooCommerces butiksadresse.
  - **Godkendelse:** creatoren sætter kryds før "Tilføj botten", administratoren før "Log ind med bot-kontoen"; gemmes med version og tidspunkt og auditeres. En ny version stopper YouTube-beskeder, indtil den er godkendt.
- **25.9 Admin-ekstra** (delt op i deltrin efter projektejerens valg 2026-10-22; hvert godkendes for sig):
  - **25.9.1 Brugernavn i checkout ✅ (ADR-065 pkt. 9, statusnote 2026-10-22; implementeret 2026-10-22, committet som eksperimentel `793ba29` og `458804d`, CI grøn; projektejeren har 2026-10-23 testet det i browseren: virker):** valgfrit felt i klassisk og blok-checkout, slået fra som standard og kun vist, mens alerts er slået til, og kurven indeholder en creators produkt; feltet ligger bag en afkrydsning (navnet vises offentligt) og bruges kun, når den er sat; label og afkrydsningstekst redigerbare i Settings → Alerts; højst 50 tegn; gemt via WooCommerce CRUD (HPOS). Importen (25.10) skal flytte MerchAlerts `username_enabled`/`username_label` med.
  - **25.9.2 Grænser for lydfiler ✅ (implementeret 2026-10-22, committet som eksperimentel `3392e8e`, CI grøn; projektejeren har 2026-10-23 testet det i browseren: virker):** største fil (KB/MB, 100 KB–500 MB, standard 10 MB) og længste lyd (sekunder/minutter, 1 sekund–60 minutter, standard 30 sekunder) i Settings → Alerts, som MerchAlerts `max_audio_size` og `max_audio_duration`; gælder nye uploads fra creators og til lydbiblioteket, mens uploadede lyde bliver; sitets upload-grænse gælder stadig, når den er mindre; auditeret pr. ændring. Tilføjelse (projektejerens ønske 2026-10-22): administratoren kan give én creator egne grænser på creatorens redigeringsside (tomt = standarden; samme intervaller; kun creatorens egne uploads, ikke lydbiblioteket; creator-meta `alert_sound_limits`, auditeret som `alert_creator_sound_limits_changed`). Importen (25.10) skal flytte MerchAlerts to værdier med.
  - **25.9.3 Ordrelog-oversigt ✅ (implementeret 2026-10-23, committet som eksperimentel `a8d2ba8`, CI grøn; projektejeren har 2026-10-23 tjekket fanen i browseren: korrekt):** fanen "Ordrelog" (første fane og standard) under Merch Dashboard → Alerts med statuskort, perioderne i dag/24 t/alle, ordrer med alerts på tværs af creators (20 pr. side) og chatbottens udfald pr. platform; kun visning, "Opdatér"-knap i stedet for automatisk opdatering (projektejerens valg 2026-10-23). Migration 23 tilføjer indekser til tidsfiltret og chatstatus.
  - **25.9.4 Globalt overlay ✅ (implementeret 2026-10-23, committet som eksperimentel `66f488b`, CI grøn; projektejeren har 2026-10-23 testet det: virker):** fanen "Globalt overlay" under Merch Dashboard → Alerts: et selvstændigt overlay, der viser alle creators alerts, totalt isoleret fra creators' overlays (projektejerens krav; egen option, URL, feed, testkø, lyde, billeder og admin-REST), med creatorens kort og designer genbrugt i admin, eget til/fra (fra som standard), testalert, "Afspil seneste ordre", lyd pr. produktkategori og egne uploads eller bibliotekerne. MerchAlerts globale URL besvares, mens MerchAlert er inaktiv. Ingen migration. Importen (25.10) skal flytte MerchAlerts `ccmerch_overlay_settings` med uændret `overlay_id` (layout fra `ccmerch_layout_settings`, hvis tomt; `$FirstName` → brugernavn).
  - **25.9.5 Standard-overlays ✅ (implementeret 2026-10-23, testet automatisk; projektejeren har 2026-10-23 testet det: virker):** fanen "Standard-overlays" under Merch Dashboard → Alerts: administratoren opretter (fra bunden), navngiver, designer (de samme kort som creators; ingen lyde; kun billedbiblioteket) og sletter standard-overlays (højst 20); creators kopierer en ind i deres eget overlay med forhåndsvisning (udseende og tekster; lyde og URL bliver; en kopi, ikke et link). Ingen migration.
  - **Creatorens egne designs ✅ (tilføjelse efter 25.9.5, projektejerens ønske 2026-10-23; implementeret 2026-10-23, committet som eksperimentel `5036741`, CI grøn; projektejeren har 2026-10-23 testet det i browseren: virker):** kortet "Designs" øverst på creatorens side "Overlay-indstillinger" (erstatter kortet "Start fra et standard-overlay"): creatoren gemmer det nuværende design som et nyt (udseende, tekster og lyde; ikke URL'en), tager et i brug, overskriver et med det nuværende, omdøber og sletter (højst 10, navn højst 60 tegn), med forhåndsvisning; standard-overlays vælges fra samme kort. Kun creatoren selv (creator-meta `alert_designs`, kun via `/me`). En egen lydfil bevares, mens overlayet eller et design bruger den. Ingen migration; ikke auditeret (som overlayets udseende).
  - **25.9.6 Opsætning af creator-siden ✅ (implementeret 2026-10-23, committet som eksperimentel `73389c7`, CI grøn; projektejeren har 2026-10-23 testet det i browseren: virker):** fanen "Creator-siden" under Merch Dashboard → Alerts: en skitse af creatorens side "Overlay-indstillinger", hvor administratoren trækker kortene til fuld bredde øverst eller til venstre eller højre kolonne (to faste kolonner, hver med sin rækkefølge; projektejerens valg 2026-10-23) og et korts felter i rækkefølge, med træk og slip eller knapper (Flyt op/ned, placering; tastatur og touch); "Nulstil til standard". Intet kan skjules (projektejerens valg). Designeren står altid nederst, og "Billeder til tekst" følger altid "Animationer og tekstfyld". Kortet "Designs" kan stå i fuld bredde eller i en kolonne og være kompakt (forhåndsvisningen skjult, til creatoren åbner den; projektejerens ønske 2026-10-23). Én opsætning for alle creators; standarden er siden som før. Gemmes automatisk (option `merchboard_alert_creator_page`, audit `alert_creator_page_changed`); ingen migration. Det globale overlay og standard-overlays bruger altid standarden.
- **Oprindelig beskrivelse af 25.9:** globalt overlay, ordrelog-oversigt, brugernavn i checkout (klassisk og blok-checkout, HPOS), grænser for lydfiler (størrelse og længde) i Settings → Alerts og **standard-overlays** (projektejerens ønske 2026-10-19): administratoren designer overlays (udseende, tekster, layout, font og eventuelt lyde) på admin-siden Merch Dashboard → Alerts, navngiver og gemmer dem, og creators kan vælge mellem dem som udgangspunkt for deres eget overlay. **Opsætning af creator-siden** (projektejerens ønske 2026-10-19): administratoren vælger rækkefølgen og placeringen af kortene og felterne på creatorens side "Overlay-indstillinger" (fx hvilke kort der står øverst, i hvilken kolonne og i hvilken rækkefølge felterne står i et kort), så administratoren bestemmer, hvordan siden opleves. Designeren bliver stående nederst, og "Billeder til tekst" følger stadig lige efter "Animationer og tekstfyld". Detaljerne afklares, når trinnet planlægges.
- **25.10 Import fra MerchAlert, slutreview og release** (delt i tre trin efter projektejerens valg 2026-10-23; slutreviewet og runtime-testen af hele fase 25 er flyttet til 25.13):
  - **25.10.1 Import fra MerchAlert ✅ (implementeret 2026-10-23, committet som eksperimentel `d0e1a1f`, CI grøn; runtime-test i 25.13):** fanen "Import" under Merch Dashboard → Alerts med tørkørsel, påkrævet bekræftelse (backup), én transaktion pr. creator, idempotens og audit (ADR-065 pkt. 10). Har en creator allerede et overlay med et andet ID, erstattes det af MerchAlerts; chatbottens skabelon, til/fra og beskedlog flyttes (Twitch-tokens ikke); det globale overlay importeres slået fra (projektejerens valg 2026-10-23).
  - **Beløbsvariabler (tilføjelse efter 25.10.1, projektejerens ønske 2026-10-23; implementeret 2026-10-23, committet som eksperimentel `b41bd29`, CI grøn; projektejeren har 2026-10-23 testet det i browseren: virker):** `$OrderNumber` er fjernet (viser intet), og alert-tekster og chatbeskeder har `$Price` (pr. stk.), `$LineTotal` (linjen) og `$Total` (alt fra creatoren i ordren): det kunden betalte inkl. moms efter rabat, i butikkens valuta. Migration 24 gemmer beløbene på alerten, når ordren betales; ældre alerts har ingen. MerchAlerts `$Amount` bliver `$Total`. "Hvad betyder variablerne?" forklarer hver variabel for creatoren.
  - **25.10.2 Slutreview → flyttet til 25.13** (projektejerens beslutning 2026-10-23): reviewet af hele fase 25 (sikkerhed, kode, docs og danske oversættelser) sker sammen med runtime-testen efter 25.12.
  - **25.10.3 Release (forberedt 2026-10-23; udgives samlet med fase 26, projektejerens beslutning 2026-10-24):** version **1.1.0** (projektejerens valg 2026-10-23). Produktionsproceduren (backup → deaktivér MerchAlert → opdatér → import → slå alerts til; udføres af projektejeren) med cache-undtagelser, import-gennemgang, chatbot-genforbindelse og tilbagerulning står i [DEVELOPMENT.md](DEVELOPMENT.md#release-110-alerts-fase-25-trin-25103). Versions-bump, CHANGELOG-sektionen og tagget `v1.1.0` sættes først efter 25.13 (projektejerens valg: intet udgives før slutreview og runtime-test). **2026-10-25:** projektejeren har godkendt release 1.1.0 for fase 25 og 26; versions-bump, CHANGELOG-sektionen og tagget `v1.1.0` er sat. Draft-releasen testes på staging og udgives af projektejeren. Tagget `v1.1.0` peger på `6c14149` (CI grøn, run `40149123537`); release-workflowet er grønt (run `40150330443`), og draft-releasens ZIP er byte-identisk med den lokale pakke (SHA-256 `1f5c72bbf382c5d3cb3c022808910954a1599dd85bf1e0cdd7d7a2fc0ee38ad2`). **Produktion (2026-10-25):** projektejeren har oplyst, at opdateringen til 1.1.0 på hjemmesiden er gået uden problemer, og at importen fra MerchAlert og migreringen fra Product Vendors fungerede. Projektejerens tal fra siderne: **Seneste migrering** 25. oktober 2026 kl. 2:34 (13 creators oprettet, 2 eksisterende creators brugt, 12 produktkategorier koblet, 124 produkter koblet, 7 produkter efterladt hos en anden creator, 0 fejlede); **Seneste import** fra MerchAlert 25. oktober 2026 kl. 2:39 (16 creators, 10 alerts og 9 chatbeskeder tilføjet). Ikke alle oprindelige creators kom med; projektejeren har oprettet de resterende manuelt. AI-agenter har ikke verificeret produktionen. Draft-releasen var endnu ikke udgivet på GitHub ved registreringen.
- **25.11 "Hvad er nyt"-popup i creator-dashboardet ✅ (implementeret 2026-10-23, committet som eksperimentel `aa26c25`, CI grøn; projektejeren har testet det i browseren: godkendt; ADR-072):** undermenuen Merch Dashboard → Nyheder (`merchboard_manage_creators`): skriv titel og tekst (fed, kursiv, lister, links), forhåndsvis, udgiv med bekræftelse, ret, træk tilbage; pr. besked hvilke aktive creators der har set og lukket den. Alle aktive creators, oprettet før udgivelsen, ser den nyeste besked én gang som popup (tilgængelig dialog), og alle beskeder på siden "Nyheder" i dashboardet. Migration 25 (`merchboard_news`, `merchboard_news_reads`). Projektejerens valg 2026-10-23: egen undermenu, enkel formatering, alle aktive creators én gang, historik i dashboardet. *Oprindelig beskrivelse (projektejerens ønske 2026-10-19; samles med fase 25):* en popup, der vises første gang en creator logger ind på dashboardet efter en opdatering, med "hvad er nyt i denne version". Som minimum kan en administrator skrive beskeden og udløse, at popuppen vises, og se, hvilke creators der har set beskeden og lukket den. Design (lagring, hvem der ser den, tilgængelighed) besluttes i trinnet; det er en generel ændring af dashboardet ud over alerts og kræver sin egen godkendelse.
- **25.12 Alert-API til creatorens egne bots (plan godkendt 2026-10-23, ADR-073; delt i to deltrin):**
  - **25.12.1 API-nøgler og polling ✅ (implementeret 2026-10-23, committet som eksperimentel `9564f5e`; projektejeren har testet det i browseren: godkendt):** siden Alerts → API-nøgler i creator-dashboardet (nøgler vist én gang og gemt som HMAC, højst 5, tilbagekald med bekræftelse, testhændelse, vejledning), `GET /alerts/api/events` med cursor, 60 forespørgsler pr. nøgle pr. minut, gensendelser fra Historik markeret `resend`, admin-fanen Alerts → API (til/fra, slået fra som standard; oversigt og "Tilbagekald alle"). Migration 26. Projektejerens valg 2026-10-23: pr. ordrelinje, test og gensendelser, global til/fra med oversigt, polling plus webhooks.
  - **25.12.2 Webhooks ✅ (implementeret 2026-10-23, testet automatisk):** siden Alerts → Webhooks (egen undermenu ved siden af Alerts → API-nøgler; projektejerens ønske 2026-10-23, fordi de to virker hver for sig): JSON i SparkyBots format (én signeret hændelse pr. betalt ordre med varerne, stabilt hændelses-id, `display_name` med "Anonymous") eller Discord (chatbeskeden, én pr. ordre), højst 3 pr. creator, signeringsnøgle indsat fra modtageren eller lavet af Merch Dashboard (vises én gang), ét forsøg pr. levering via Action Scheduler, pause efter 10 fejl i træk, "Send test", "Genoptag", leveringslog og en vejledning med signaturtjek. Gensendelser fra Historik når også webhooks. Admin-fanen API viser webhooks pr. creator med "Slå alle fra". Migration 27. Projektejerens valg 2026-10-23: SparkyBots anbefalinger bygges ind nu; ét forsøg som valgt; indsæt eller generer nøglen. Committet som eksperimentel `9f0070f` (CI grøn). Tilføjelse 2026-10-24 (projektejerens ønske): kortet "Test" på Webhooks-siden med "Send test til alle webhooks", som på API-nøgle-siden.
  - **25.12.3 Integration med SparkyBot ✅ (2026-10-25; var flyttet til "Senere" 2026-10-24, fordi svaret fra udvikleren kunne tage tid; formatet er bygget ind i 25.12.2):** SparkyBots udvikler har 2026-10-25 bekræftet, at integrationen virker og isolerer korrekt (botten udløses kun af de rigtige produkter); projektejeren har derefter godkendt alert-API og webhooks endeligt (2026-10-25). Adgangen pr. creator er stadig slået fra som standard (pkt. 10). Oprindelig plan: projektejeren har kontakt med udvikleren af chatbotten SparkyBot, og integrationen skal i hvert fald virke med den. SparkyBots anbefalinger (modtaget 2026-10-23):
    - **Levering:** kun webhooks fra Merch Dashboard til SparkyBot; SparkyBot poller ikke. Belastningen mellem købene er dermed næsten nul.
    - **Data:** én hændelse pr. betalt ordre (ikke pr. linje, som ville give dobbelte alerts ved flere varer) med en fælles ordre-reference og ordrens total.
    - **Godkendelse:** en hemmelighed pr. creator, genereret i SparkyBots dashboard og indsat hos Merch Dashboard. Merch Dashboard signerer hver forespørgsel, og SparkyBot tjekker signatur og tidsstempel. Ingen JWT eller brugeradministrerede credentials.
    - **Navn:** kundens frivillige brugernavn fra checkout-feltet, ellers "Anonymous". Ingen kundeidentitet eller checkout-oplysninger.
    - **Test og gensendelser:** begge understøttes og markeres; ingen af dem vises som et rigtigt køb som standard. Leveringshistorik til fejlsøgning.
    - **Dubletter:** et stabilt hændelses-id og ordre-referencen i hver levering, så SparkyBot kan fjerne dubletter ved genlevering.
    - **Kun efter betaling:** alerten udløses først, når betalingen er gennemført, aldrig ved start af checkout eller en blot oprettet ordre.
    - **Drift:** signerede HTTPS-forespørgsler, et begrænset antal genforsøg og en kø, så nedetid hos SparkyBot aldrig blokerer checkout.
    - **Status efter 25.12.2:** dækket er webhooks uden polling, én hændelse pr. betalt ordre med `order_ref` og total, signatur med tidsstempel og en hemmelighed fra SparkyBots dashboard (indsat af creatoren), brugernavn eller "Anonymous", markerede tests og gensendelser med leveringslog, stabilt hændelses-id, kun efter betaling og en kø (Action Scheduler). **Afvigelse:** ét forsøg pr. levering i stedet for begrænsede genforsøg (projektejerens valg 2026-10-23); det tabte hentes med polling eller gensend fra Historik. Tilbage: en fælles test med SparkyBot-udvikleren (adresse, hemmelighed, signaturtjek, dubletter) og eventuelle justeringer.
  - **25.12.5 Produktbilledet i webhooks og alert-API 🔄 (implementeret 2026-10-25, testet automatisk; SparkyBot-udviklerens ønske 2026-10-25, projektejerens valg samme dag):** hver linje i JSON-webhookens `items` og hver hændelse i `GET /alerts/api/events` får `image`: URL'en til produktets billede (variationens, ellers produktets, som overlayet) i butikkens produktstørrelse (`woocommerce_single`, ellers originalen), `""` uden billede. Discord-webhooks viser produktbillederne som embeds under beskeden (hvert billede én gang, højst 10). Ingen migration: billedet ligger allerede på alerten (`image_id`). Discord henter selv billedet, så det kun vises fra et offentligt site. Testes på devpage med SparkyBot.
  - **25.12.4 Adgang pr. creator ✅ (implementeret 2026-10-24, testet automatisk; ADR-073 pkt. 10):** tabellen "Creators" på admin-fanen API med afkrydsningerne "API-nøgler" og "Webhooks" og "Gem adgang" pr. creator samt nøgler og webhooks i samme række. Migration 28 bevarede adgangen for creators med eksisterende nøgler/webhooks (projektejerens valg 2026-10-24). *Plan (projektejerens ønske 2026-10-23):*
    - **Kontakter:** den globale kontakt (Alerts → API) er stadig hovedkontakten. Derudover får admin-fanen Merch Dashboard → Alerts → API en liste over creators med to kontakter pr. creator, "API-nøgler" og "Webhooks", som administratoren slår til og fra direkte dér. Det sker ikke på creatorens redigeringsside (projektejerens valg 2026-10-23).
    - **Standard:** slået fra. En creator har ingen adgang, før administratoren giver tilladelse (projektejerens valg 2026-10-23).
    - **Uden adgang:**
      - creatoren ser ikke den pågældende side;
      - nøglerne giver 401, eller webhooks sendes ikke;
      - nøgler og webhooks bevares;
      - ændringen auditeres.
    - **Oversigt:** den samme liste i admin-fanen API viser også nøgler, sidst brugt og webhooks pr. creator.
    - **Eksisterende nøgler og webhooks:** afklaret 2026-10-24: migration 28 bevarede adgangen for creators, der allerede havde nøgler eller webhooks fra 25.12.1–25.12.2 (se ovenfor).
  - *Oprindelig beskrivelse (projektejerens ønske 2026-10-19):* en API, så creators kan hente deres alerts til egne bots (fx en Twitch- eller Discord-bot) i stedet for eller ud over den indbyggede chatbot.
  - **Data:** kun de samme oplysninger, som alert-skabelonens variabler giver i dag: brugernavn (`$UserName`, kundens frivillige brugernavn), produkt (`$Product`), antal (`$Quantity`), kategori (`$Category`), variant (`$Variation`) og beløbene (`$Price`, `$LineTotal`, `$Total`; projektejerens valg 2026-10-23, ordrenummeret er fjernet), plus alertens id og tidspunkt. Aldrig kundens navn, e-mail, adresse eller andre ordredata.
  - **Ruter (skitse):** skrivebeskyttet, kun creatorens egne alerts. Fx `GET merchboard/v1/alerts/api/events?after={id}` med cursor (som overlayets feed), så en bot kan polle eller long-polle uden at få den samme alert to gange; testalerts og gensendelser markeres som sådan. Kill switch'en og MerchAlert-vagten gælder også her.
  - **Credentials:** en ny side under Alerts ("API-adgang"), hvor creatoren opretter, navngiver og tilbagekalder API-nøgler. En nøgle vises kun én gang ved oprettelsen og gemmes kun som hash. Begrænset antal nøgler pr. creator, "sidst brugt"-tidspunkt og rate limit. Nøgler virker ikke for en deaktiveret creator, og oprettelse og tilbagekaldelse auditeres.
  - **Vejledning på siden:** hvad API'en kan bruges til, hvordan nøglen sendes (fx `Authorization: Bearer …`), et eksempel på en forespørgsel og et svar, hvilke felter der findes, og hvordan cursoren bruges, så botten kun får nye alerts. Siden understreger, at nøglen skal holdes hemmelig.
  - **Kræver:** en ny ADR (offentlig API med creator-nøgler: nøgleformat, hashing, rate limit, persondata) og en ændring af SECURITY.md og API.md. Rækkefølgen i forhold til 25.8 (chatbot) besluttes, når trinnet planlægges.
- **25.13 Slutreview og runtime-test af hele fase 25 (projektejerens ønske 2026-10-23):** samlet slutreview (tidligere 25.10.2: sikkerhed, kode, docs og danske oversættelser) og runtime-test af alle fasens funktioner efter 25.12, herunder importen fra MerchAlert med en kopi af produktionsdata (tørkørsel, import, gamle OBS-URL'er, lyde, historik og chatbot). Udføres efter en tjekliste, som projektejeren godkender.
  - **Review (del A) ✅ (2026-10-24):** gennemført; projektejeren har besluttet fundene 2026-10-24.
  - **Rettet efter projektejerens beslutninger:** (1) webhooks mod SSRF: værten slås op (A/AAAA) og afvises, medmindre alle adresser er offentlige, og cURL forbinder til den tjekkede adresse; creatoren ser årsagskoder (`blocked_address`, `unreachable`, `timeout`), transportens fejltekst går til den tekniske log; (2) opt-in-afinstallation sletter alerts' uploadede filer (aldrig MerchAlerts filer, som importen overtog) og annullerer ventende chat- og webhook-jobs; (3) servicerne tjekker selv `merchboard_manage_alerts`; (5) højst 10 chatbot-testbeskeder pr. minut pr. creator; (6) gensend fra Historik virker pr. kanal (overlay, API, webhooks og chatbot hver for sig); (7) OBS-overlayet beholder sin cursor over genindlæsningen efter en ændring af indstillingerne, så køb i mellemtiden ikke tabes; (8) importerede alerts får `imported = 1` (schema-version 29) og springes over i de live feeds, og importens markør og audit-post skrives i én transaktion.
  - **Accepteret (projektejerens beslutninger):** (4) Google Fonts-nøglen gemmes ukrypteret (SECURITY.md); (9) engelske standardtekster på stream ("Anonymous", "[Test]"/"[Resent]", standardskabeloner), fordi streams ofte har et internationalt publikum; (10) webhookens `total` ved gensendelse af én linje er creatorens samlede betalte ordretotal (API.md); (11–15) fem lave risici, se [features/alerts.md](features/alerts.md), "Known limitations".
  - **Runtime-testen (del B) ✅ (2026-10-24):** projektejeren har testet efter tjeklisten (13 områder, 71 punkter, på Local, devpage med ZIP'en fra `11bb136` og et testsite til afinstallation) og markeret alle 71 punkter OK uden bemærkninger. Ingen rettelser var nødvendige.
  - **Fase 25 godkendt (2026-10-24).** Release 1.1.0 (25.10.3) udgives samlet med fase 26.
- **Åbne punkter:** retention for alert-data med kundens frivillige brugernavn (fornavnet gemmes ikke siden migration 19); information til kunderne om, at brugernavnet kan vises i overlay, chat (Twitch, Kick og YouTube) og creatorens egne bots og webhooks; GDPR-forbeholdet for Google Fonts (ADR-067).

---

## Fase 26 – Migrering fra WooCommerce Product Vendors ✅ (udgivet i 1.1.0, kørt i produktion 2026-10-25; ADR-074)

Mål: de vendors, der i dag er oprettet i WooCommerce Product Vendors, flyttes til Merch Dashboard, så de ikke skal oprettes i hånden. Projektejerens afgrænsning 2026-10-24:

- **Med:**
  - Opret en creator pr. vendor.
  - Kobl vendorens WordPress-bruger(e) til creatoren (fase 8).
  - Kobl vendorens produkter til creatoren via den eksisterende produkt↔creator-kobling (fase 17), så salg og dashboard virker med det samme.
- **Bagefter:** Product Vendors' vendor-roller fjernes fra de migrerede brugere, så de kun har Merch Dashboard-adgang.
- **Ikke med:** kommission, udbetalinger, PayPal- og andre betalingsoplysninger og Product Vendors' øvrige data. De flyttes ikke og ændres ikke.
- **Forventet form (som MerchAlert-importen i 25.10.1):**
  - en admin-fane med tørkørsel og bekræftelse af backup;
  - kan køres igen uden dubletter;
  - auditeres;
  - en vendor, der allerede matcher en creator, kobles i stedet for at blive oprettet igen.
- **Test:** på Local, hvor projektejeren har installeret Product Vendors (2026-10-24), med en kopi af produktionsdata, som projektejeren selv laver. Product Vendors' datamodel (vendor-taxonomi, administratorer pr. vendor, roller) tages fra pluginets offentlige dokumentation, ikke fra filerne på Local (Project Isolation).
- **Afklaret 2026-10-24 (ADR-074):**
  - match via brugeren (en administrator, der allerede er koblet til en creator, giver den creator; ellers en ny);
  - ved flere administratorer foreslår tørkørslen én, og administratoren kan vælge en anden;
  - et produkt, der er koblet til en anden creator, er en konflikt og erstattes aldrig;
  - nye creators får afregningsstart = migrationstidspunktet;
  - ventende vendors springes over;
  - PV-rollerne fjernes i et separat trin;
  - PV skal være aktivt, så PV's eget API læser dens data.
- **Trin** (hvert trin committes for sig og testes af projektejeren):
  - **26.1 Tørkørsel ✅ (`ee2f062`, 2026-10-24):** ADR-074 og undermenuen "Import fra Product Vendors" med tørkørsel og valg af bruger pr. vendor. Den skriver intet. Projektejerens test på Local viste, at Product Vendors 2.4.9 gemmer administratorerne i sit eget lager; tørkørslen læser dem nu med `get_vendor_admins()`, og projektejeren har bekræftet, at den virker. Seed- og diagnosescripts til Local: `bin/mb-26-seed-product-vendors.php` og `bin/mb-26-diagnose-product-vendors.php` (`47786df`). Se [features/vendor-import.md](features/vendor-import.md).
  - **26.2 Migrering ✅ (2026-10-24, testet af projektejeren på Local):** knappen "Flyt vendors" med backup-bekræftelse og fingerprint; creator, brugerkobling, afregningsstart (én gang, kun nye creators) og produktkobling; genkørsel uden dubletter; audit `vendor_imported` og `vendor_import_completed`.
  - **26.2.1 Produktkategori ✅ (implementeret 2026-10-24, testet automatisk; projektejerens ønske 2026-10-24):** migreringen kobler også en produktkategori pr. vendor til creatoren, så nye produkter og nye salg kobles automatisk. Tørkørslen foreslår den kategori, flest af vendorens produkter ligger i (aldrig standardkategorien), med valg af en anden eller ingen. En creators eksisterende kategori bevares; en kategori hos en anden creator flyttes aldrig. Vendorens eksisterende produkter kobles stadig med det samme. ADR-074 pkt. 11.
  - **26.3 Fjern PV-roller ✅ (implementeret 2026-10-24, testet automatisk):** afsnittet "Fjern Product Vendors-rollerne" på siden med de migrerede brugere, der stadig har en PV-rolle (advarsel, hvis de også administrerer en vendor, der ikke er migreret), bekræftelse og audit `vendor_roles_removed`. Kun PV's tre roller og kun markerede brugere; kræver også `promote_users`. Projektejeren tester på Local.
  - **26.4 Slutreview og runtime-test ✅ (runtime-test 2026-10-25):** reviewet (sikkerhed, kode, docs og oversættelser) er gennemført 2026-10-25, og projektejeren har valgt (2026-10-25): kategoriens konsekvens vises, og kun en kategori med vendorens egne produkter foreslås; en genkørsel husker, hvad migreringen har koblet, og kobler aldrig det igen, som administratoren har fjernet; administratorer uden PV-rolle springes over og vises (ADR-074 pkt. 12). Rettet desuden: kategorierne kobles først efter alle vendors produkter; én kørsel ad gangen (lås); en afbrudt kørsel genkendes; rollefjernelsen kun for den koblede bruger og med `promote_user` pr. bruger; deaktiverede creators vises; ugyldige produktkoblinger er konflikter; fingerprintet dækker de produkter, der kobles; "Flyt vendors" deaktiveres, når et valg ændres uden ny tørkørsel; seed-scriptet kun på local og uden at slette bestilte produkter. Implementeret og testet automatisk (`40f64e5`, `489bc4c`, `f13c826`). Runtime-testen: projektejeren har testet på Local med seed-dataene (oplyst: hele testen gennemført, før tjeklisten blev afkrydset) og markeret 41 af 42 punkter OK uden bemærkninger; punkt 1.1 (backup af Local før testen) er sprunget over. Ingen rettelser var nødvendige. Tilbage: release 1.1.0 (25.10.3) for fase 25 og 26 samlet efter projektejerens godkendelse.

---

## Fase 27 ✅ (plan godkendt 2026-10-25; runtime-testet på Local 2026-10-25; udgives i 1.2.0; ADR-075, ADR-076)

- **Plan godkendt 2026-10-25** med projektejerens valg: impersonation "se og handle"; sletning af alle creators, hvor creators med historik anonymiseres; rettigheden `merchboard_manage_creators` til begge; optionerne fra importværktøjerne slettes ved opdateringen.
- **27.1 Fjern importværktøjerne ✅ (implementeret 2026-10-25, testet automatisk, runtime-testet 2026-10-25; projektejerens beslutning 2026-10-25):** importen fra MerchAlert og migreringen fra WooCommerce Product Vendors er kørt i produktion 2026-10-25 og fjernet igen. Migration 30 (`RemoveImportOptions`) sletter deres optioner. Testen af, at importerede alerts aldrig vises i de live feeds, er flyttet til `AlertHistoryTest`.
  - **Fjernes:**
    - fanen "Import" under Alerts (MerchAlert-importen, `src/Modules/Alerts/Import/`) med tests og docs;
    - undermenuen "Import fra Product Vendors" (`src/Modules/WooCommerce/VendorImport/`: tørkørsel, migrering og rollefjernelse) med admin-post-handlere, tests, fixture og `bin/mb-26-seed-product-vendors.php` og `bin/mb-26-diagnose-product-vendors.php`.
  - **Bevares:**
    - de importerede og migrerede data: creators, produktkoblinger, kategorier, alerts, lyde og chatindstillinger;
    - de gamle OBS-links (`/ccmerch-alert/creator-overlay/{id}/`), som creators stadig bruger;
    - markeringen af importerede alerts (schema-version 29) og af MerchAlerts filer (`_merchboard_alert_imported`), så afinstallationen aldrig sletter dem;
    - audit-handlingerne og deres tekster (`vendor_imported`, `vendor_import_completed`, `vendor_roles_removed` og importens), så audit-loggen stadig viser de gamle poster.
  - **Afklares i planen:**
    - om optionerne med seneste import og migrering (fx `merchboard_vendor_import`) slettes ved opdateringen eller kun ved afinstallation;
    - om MerchAlert-vagten (ingen alerts, mens MerchAlert er aktivt) bliver, til MerchAlert er afinstalleret;
    - at Product Vendors-rollerne er fjernet fra de flyttede brugere i produktion, før rollefjernelsen forsvinder.
  - **ADR:** statusnoter på ADR-065 (importen) og ADR-074 (migreringen).
- **27.2 Impersonation: "Se som creator" ✅ (implementeret 2026-10-25, testet automatisk, runtime-testet 2026-10-25; ADR-075; projektejerens valg: se og handle, rettigheden `merchboard_manage_creators`):** knappen og række-handlingen "Se som creator", session på 60 minutter i administratorens user meta, `CreatorContext` skifter til den viste creator, bjælke med "Stop med at se som creatoren", `ImpersonationGuard` afviser udbetalinger, gavekortkoder, chatbot-forbindelse, YouTube-vilkår og nye hemmeligheder, OBS-URL'en sendes ikke, og audit (start, slut og `impersonating` på ændringer). Oprindeligt ønske (projektejerens ønske 2026-10-25; flyttet fra "Senere"): en administrator kan åbne creator-dashboardet, som en bestemt creator ser det, fx til support. Ikke implementeret. I dag et ikke-mål (ARCHITECTURE.md afsnit 15, USER-ROLES.md, features/creator-access.md), så det kræver en ny ADR med audit-design, før det bygges.
  - **Anbefalet udgangspunkt:** kun visning (alle skrivninger afvist på serveren), en tydelig bjælke "Du ser som {creator}" med "Afslut", og audit ved start og slut (administrator, creator og tid).
  - **Afklares i planen:**
    - kun visning eller også handlinger på creatorens vegne;
    - hvem der må: en ny capability kun til administratorer;
    - hvordan `CreatorContext` (ADR-007) får den viste creator uden at ændre den indloggede bruger, og hvor længe en session varer;
    - hvad der skjules også under visning: bankoplysninger, API-nøgler, webhook-hemmeligheder, chatbot-tokens og OBS-URL'er;
    - om creatoren skal kunne se, at en administrator har set med.
- **27.3 Slet en creator fra listen ✅ (implementeret 2026-10-25, testet automatisk, runtime-testet 2026-10-25; ADR-076; projektejerens valg: alle creators kan slettes, creators med historik anonymiseres, rettigheden `merchboard_manage_creators`):** række-handlingen "Slet" og bekræftelsessiden med navnet som bekræftelse; `CreatorDeletion` med modulernes `CreatorDataCleaner` (WooCommerce, Alerts, News), schema-version 31 (`deleted_at`), visningen "Slettede (n)" og audit `creator_deleted`. Oprindeligt ønske (projektejerens ønske 2026-10-25): en knap til at slette en creator under Merch Dashboard → Creators. Ikke implementeret. I dag bevidst fravalgt (DATABASE.md, "Creator slettes": kun deaktivering, fordi audit og salgshistorik henviser til creator-ID'et), så det kræver en ny ADR.
  - **Anbefalet udgangspunkt:**
    - rigtig sletning kun af en creator uden salg i ledgeren, udbetalinger og afregningsbilag, fx en fejloprettelse eller en test;
    - creators med historik kan kun arkiveres: deaktiveret og skjult fra listen som standard, med et filter til at vise dem.
  - **Ved sletning:**
    - produktkoblinger og kategori-mapping fjernes, og creator-rollen fjernes fra brugeren (brugeren selv slettes aldrig);
    - creatorens alerts, overlays, lyde, chatbot, API-nøgler og webhooks slettes;
    - audit-posterne bevares (ADR-023); sletningen auditeres med creatorens navn, så de gamle poster stadig kan forstås.
  - **Afklares i planen:**
    - præcis hvilke data der blokerer en sletning: ledger-rækker (ADR-037/038), udbetalinger, bilag og eventuelt importerede alerts;
    - en skrevet bekræftelse som ved opt-in-afinstallationen;
    - hvem der må: capability `merchboard_manage_creators` eller en ny, kun til administratorer;
    - samspillet med migreringens tilstand (fase 26) og creatorens uploadede filer.
- **27.4 Review og runtime-test ✅ (review og runtime-test 2026-10-25):** et uafhængigt kode-review af fase 27 fandt én alvorlig fejl (vagten for "Se som creator" kunne omgås med store bogstaver i ruten) og flere mindre; alle er rettet og testet automatisk (statusnoter i ADR-075 og ADR-076). CI på MySQL fandt derefter, at sletningens afsluttende kontrol også talte koblinger, der aldrig giver salg (variationer, slettede poster, ugyldige koblinger); rettet før releasen (statusnote i ADR-076). Projektejeren har runtime-testet fase 27 på Local 2026-10-25 efter en tjekliste med 28 punkter: 27 OK. Ét punkt er accepteret af projektejeren: "Se som creator" vises også ved creators, som projektejeren opfatter som uden bruger. Koden viser den kun, når creatoren har et bruger-id; årsagen er ikke undersøgt. Projektejerens valg: version **1.2.0** (DEVELOPMENT.md, "Release 1.2.0").

---

## Fase 28 – Creatorens kategori: navn, beskrivelse, billede, banner og sociale links ✅ (plan godkendt 2026-10-26; reviewet og runtime-testet på Local 2026-10-26; udgives i 1.3.0; ADR-077, ADR-078)

**Mål:** creatoren får mere indflydelse på sin produktkategori i WooCommerce. Profile i dashboardet viser kategoriens opsætning, og creatoren foreslår navn, beskrivelse, kategoribillede, banner og mobilbanner med link og sociale links. **Intet ændres, heller ikke navnet i Merch Dashboard, før en administrator har godkendt det** (risiko for ophavsret). Banner og sociale links gemmes i pluginet **CCMerch Kategoribannere** (`ccmerch-kategoribannere`, også på staging), som projektejeren har givet tilladelse til at læse på Local (AI-DEVELOPMENT.md).

**Projektejerens beslutninger (2026-10-26):**
- Alt venter på godkendelse, også navnet; korttitlen er kategoriens navn i WooCommerce.
- Creatoren kan også uploade et mobilbanner.
- Sociale links: Instagram, TikTok, YouTube, X, Facebook, Kick og Twitch i bannerpluginets felter `ccm_social_*`; tilladte domæner pr. platform; ændringer godkendes; "Websted" slettes.
- Eksisterende bioer og sociale links bliver forslag til godkendelse ved opdateringen.
- Fase 28 udgives som version **1.3.0**.

- **28.1 ADR og plan ✅ (2026-10-26):** ADR-077 (model, filer, domæner, migrering); bannerpluginets data er kortlagt (term meta `ccm_banner_*`, `ccm_social_*`, standardbanneret ud fra `thumbnail_id`).
- **28.2 Forslag, filer og migrering (backend) 🔄 (implementeret 2026-10-26, testet automatisk; ikke runtime-verificeret):** schema-version 32; `CategoryProposals` med forslag, træk tilbage, godkend og afvis; `ProposalFiles` (ikke-offentlige uploads; logoet kvadratisk og højst 1000 × 1000 px efter projektejerens tilføjelse 2026-10-26); `SocialPlatforms` (syv platforme med domæner); `WooCommerceCategoryProfile` læser og skriver kategorien og bannerpluginets term meta; audit; oprydning ved sletning af creator og afinstallation. Overførslen af bio og sociale links og fjernelsen af "Websted" er flyttet til 28.3, så profilen virker undervejs. Oprindeligt indhold: tabellen `merchboard_category_proposals` (schema 32); bio og sociale links bliver forslag (schema 33); forslag pr. felt med godkend, afvis og træk tilbage; ikke-offentlige uploads; `SocialLinks` med syv platforme og domæner; WooCommerce-modulet læser og skriver kategorien og bannerpluginets term meta; audit; oprydning ved sletning af creator og afinstallation.
- **28.3 Dashboard: Profile 🔄 (implementeret 2026-10-26, testet automatisk; ikke runtime-verificeret):** `/me/profile` med kategorien, `fields`, ventende forslag og afvisninger; `POST /me/profile/files/{field}`, `GET /me/profile/files/{id}` og `DELETE /me/profile/proposals/{field}`; Profile med navn, beskrivelse, logo, banner, mobilbanner, link og syv sociale links; schema-version 33 flytter bio og links til forslag; Overview viser kategoriens beskrivelse og links. Oprindeligt indhold: `/me/profile` med kategoriens værdier, ventende forslag og afvisninger; uploads; Profile med navn, beskrivelse, kategoribillede, banner, mobilbanner, link og sociale links med status og "Træk tilbage"; Overview.
- **28.4 Admin: Kategoriforslag 🔄 (implementeret 2026-10-26, testet automatisk; ikke runtime-verificeret):** siden "Category proposals" med tælle-badge, kø pr. creator, nu og foreslået side om side (billeder via et beskyttet admin-post-link), godkend, afvis med note og godkend alle; afsnit på creatorens side. Oprindeligt indhold: en side med køen pr. creator, nuværende og foreslået side om side, godkend og afvis (med begrundelse) pr. felt og et tælle-badge i menuen.
- **28.5 Creatorens rabatkode: pluginet styrer kuponen, og rabatten er creatorens fortjeneste 🔄 (plan godkendt 2026-10-26, ADR-078; 28.5.1 backend og admin og 28.5.2 creatorens nulstilling i dashboardet implementeret 2026-10-26, testet automatisk, ikke runtime-verificeret):** bygger videre på ADR-068 (i dag skriver admin koden på en eksisterende WooCommerce-kupon, rabatten er kuponens egen indstilling, og ordrer med koden giver creatoren 0 i fortjeneste). Kræver en ADR.
  - **Projektejerens valg (2026-10-26):**
    - Pluginet opretter og styrer kuponen: admin trykker "Opret rabatkode" på creatorens side og kobler dermed profilen til en kupon i WooCommerce.
    - Rabatten er præcis creatorens fortjeneste pr. vare og gælder **kun creatorens egne produkter**; andre creators' produkter i samme kurv får ingen rabat.
    - Én kode håndterer forskellige fortjenester på forskellige produkter (fx 20 % på en T-shirt og 25 % på en kop), uanset om fortjenesten er creatorens standardprocent eller produktets egen.
    - "Din rabatkode" i dashboardet får knappen "Nulstil og generér ny rabatkode", hvis koden er vist ved en fejl. En ny kode er creatorens navn + tilfældige tegn (fx `NOVA-7K3Q`; fra trin 28.6 6 tegn), og **den gamle virker ikke længere med det samme**.
    - Nuværende produkter er oprettet af admin med låste priser og fortjenester. Designet skal også kunne håndtere en fremtidig fortjeneste i beløb (creators, der selv opretter produkter og lægger fortjeneste oven i en grundpris).
  - **Afklares i planen:**
    - Hvordan rabatten beregnes i WooCommerce (fx `woocommerce_coupon_get_discount_amount` og `woocommerce_coupon_is_valid_for_product`) med og uden priser inkl. moms, varianter, salgspriser og afrunding, så rabatten svarer til fortjenesten i ledgeren (ADR-049/064).
    - Hvordan eksisterende, manuelt registrerede koder flyttes over (overtages af pluginet eller udskiftes).
    - Kuponens øvrige indstillinger (brug pr. kunde, kombination med andre kuponer, udløb) og hvad der sker, hvis nogen retter eller sletter kuponen i WooCommerce.
    - Om "Se som creator" (ADR-075) må nulstille koden; begrænsning af gentagne nulstillinger; audit.
    - Samspillet med udelukkelsen af ordrer (ADR-068) og K2.
- **28.6 Review, runtime-test og release 1.3.0 ✅:**
  - **Runtime-test på Local (2026-10-26):** rabatkode i kurv og ordre, nulstilling, kategoriforslag over HTTP og bannerpluginets visning er gennemført. Kørslen med før- og efter-status, backup og resultater ligger i `MerchBoard-r2-runtime/runs/2026-10-26-fase28-runtime-1.3.0/` uden for repoet.
  - **Hændelse:** en rollback omkring et ordre-gem virkede ikke (WooCommerce' HPOS committer), så caileans aktive kode og testordre 704 blev ændret. Repareret efter projektejerens valg: ny kode via admin, og ordren bliver.
  - **Review:** tre uafhængige reviews. Projektejeren valgte "punkt 1–6", som er rettet og testet automatisk (19a13f8, 916be3c, 7259ee5); se statusnoterne i ADR-077 og ADR-078.
  - **Release:** den fulde integrationssuite er grøn lokalt på `1f529f7` (1066 tests), og CI er grøn. Versions-bump til 1.3.0 2026-10-26 efter projektejerens ønske; projektejeren har afsluttet sin runtime-test. Se DEVELOPMENT.md "Release 1.3.0".

---

## Fase 29 – Notifikationer ✅ (plan godkendt 2026-10-27; reviewet og runtime-testet 2026-10-28; udgives som 1.4.0; ADR-079)

**Projektejerens ønske (2026-10-27):**
- Notifikationer via e-mail (WordPress' indbyggede mail) i samme design som butikkens nye WooCommerce-mails (`email-forhaandsvisning.html`).
- I dashboardet: et lille ikon øverst med en rød boble med antal ulæste, hvor notifikationerne vises som almindelig tekst (ikke som Nyheder).
- En admin-side, hvor hver notifikation kan slås til og fra og ses som eksempel.
- Kataloget (alle notifikationer) står i [features/notifications.md](features/notifications.md).

**Projektejerens valg (2026-10-27):**
- Nyt salg: én mail pr. ordre.
- Creators må slå mails fra, undtagen vigtige (udbetalinger, bilag, sikkerhed og konto).
- Administrator-mails går kun til sitets admin-e-mail.
- "Din saldo er klar til udbetaling" kommer med via et dagligt job.

**Trin:**
- **29.1 ADR og plan ✅ (2026-10-27):** ADR-079, kataloget og trinene.
- **29.2 Kerne ✅ (implementeret 2026-10-27, testet automatisk):**
  - modulet `Notifications`, migration 34 (`merchboard_notifications`), kataloget, admin-valgene, `Notifier` og repository;
  - afsendelse via Action Scheduler med op til 3 forsøg og `shutdown` som fallback; `JobQueue` flyttes til Core;
  - `EmailRenderer` og alle skabeloner i `templates/emails/` med eksempeldata.
- **29.3 Admin-siden "Notifikationer" ✅ (implementeret 2026-10-27, testet automatisk; tjekket read-only på Local):** kontakter pr. type og kanal, eksempel i en sandkasset iframe, testmail og log.
- **29.4 Dashboard ✅ (implementeret 2026-10-27, testet automatisk):**
  - klokken med den røde boble og panelet (`GET /me/notifications`, `POST /me/notifications/read`);
  - creatorens e-mailvalg under Profil (`GET`/`PATCH /me/notification-preferences`).
- **29.5 Creator-hændelser ✅ (implementeret 2026-10-27, testet automatisk):** salg, udbetalinger, bilag, kategoriforslag, rabatkode, konto, priser og nyheder (post-commit `merchboard_notify`).
- **29.6 Alerts, administrator-mails og det daglige saldo-job ✅ (implementeret 2026-10-27, testet automatisk).**
- **29.7 Review, runtime-test og release 1.4.0 ✅:** review og runtime-test på Local udføres automatisk af AI-agenten (AI-DEVELOPMENT.md, projektejerens beslutning 2026-10-27). Runtime-testen bruger creatoren "Test Creator Cailean" (creator 1, bruger 1 på Local), så projektejeren selv kan se notifikationerne ved klokken og mailene (projektejerens ønske 2026-10-27).
  - **Review og runtime-test ✅ (2026-10-28):** runtime-testen er udført på Local med creator 1 (8 notifikationer, 5 mails i Mailpit). Fundet dobbelt punktum efter beløb er rettet. Det uafhængige review fandt 11 fejl og intet sikkerhedsproblem; alle er rettet (`adcf44d`). Projektejerens regler (kundens data når aldrig creatoren; "ny ordre" til admin sender WooCommerce) er låst af tests. Kørslen ligger i `MerchBoard-r2-runtime/runs/2026-10-28-fase29-runtime-1.4.0`.
  - **Release:** den fulde integrationssuite er grøn lokalt på `adcf44d` (1088 tests), og CI er grøn. Versions-bump til 1.4.0 2026-10-28 efter projektejerens ønske. Se DEVELOPMENT.md "Release 1.4.0".

---

## Fase 30 – Produktdesigner ✅ (plan godkendt 2026-10-28; udgives som 1.5.0; ADR-080–082)

**Projektejerens ønske (2026-10-28):**
- Creators designer selv deres produkter i dashboardet, så virksomheden ikke skal lave design til alle creators.
- Designeren er fuld som i eksemplet: produkt, skabeloner, kliparts, upload, tekst, former, lag, fortryd/gentag, sider og zoom.
- Ét designvindue gælder for alle farver, og antallet af sider kan vælges.
- Eksisterende PSD- og AI-mockupfiler (fx kopper) kan bruges.
- Produkter fra Printful og Gelato kan tilbydes; designet laves i vores designer, så oplevelsen er ens.
- Alle nye produkter og alle ændringer godkendes af admin.
- Admin sætter grundprisen, og creatoren lægger sin fortjeneste ovenpå (procent eller beløb).
- Legacy-produkter må ikke kunne berøres.
- Virksomheden får altid grundprisen, medmindre det er virksomhedens egne kampagner.

**Projektejerens valg (2026-10-28):**
- **Designer:** vores egen i dashboardet.
- **Printful/Gelato:** kun katalog og mockups; ordrer produceres manuelt.
- **Pris:** grundpris + fortjeneste, begge inkl. moms, uden grænser og med én grundpris pr. grundprodukt. Priserne følger med, når grundprisen ændres.
- **Filer:** PSD-import med lag og én printfil pr. side.
- **Afregning:**
  - Uden for kampagner tages en rabat fra creatorens fortjeneste (aldrig under 0).
  - I en kampagne, som admin opretter, deles rabatten forholdsmæssigt.

**Antagelser (planen):**
- Farve og størrelse er lokale attributter.
- Kopper vises fladt; perspektiv og kurve kommer senere.
- Admin kan ikke indsende under "Se som creator".
- En slettet creators designer-produkter afpubliceres.
- Printful runtime-testes på devpage af projektejeren.

**Trin:**
- **30.1 ADR'er og plan ✅ (2026-10-28):** ADR-080 (designer og afregning), ADR-081 (Printful) og ADR-082 (Gelato, mockups via Gelato-skabeloner) samt [features/product-designer.md](features/product-designer.md). Endpoints og Fabric er verificeret mod dokumentationen.
- **30.2 Fundament 🔄 (implementeret 2026-10-28, testet automatisk):** migration 35 (seks tabeller), `Tables`, afinstallation og creator-oprydning, capability `merchboard_manage_designer` (rolleversion 7), modulet `ProductDesigner` og kill switches (designer, Printful og Gelato) under Settings.
- **30.3 Afregning 🔄 (implementeret 2026-10-28, testet automatisk):**
  - snapshot `designer` med grundpris, fortjeneste og listepris (`DesignerPrices` læser den levende version og grundproduktet);
  - fortjeneste og udbetaling beregnes, når ledger-rækken skrives, og gemmes i `merchboard_sales_tax` (migration 36);
  - designer-grene i `RealizedProfit`/`RealizedPayout` og SQL-summerne;
  - bilagsrækker med den effektive andel og rabatkodens designer-gren;
  - tests af grundprisreglen (alle rabatter, refunderinger, afrunding) og SQL = PHP.
- **30.4 Kampagner 🔄 (implementeret 2026-10-29, testet automatisk):**
  - admin-siden Merch Dashboard → Kampagner med audit; en creators egen rabatkode afvises som kampagnekode, og en brugt kampagne kan ikke slettes;
  - kampagnen afgøres ved ordrelinjens første designer-række: kuponkode eller tilbudspris, inden for kampagnens periode ved købet; senere rækker af linjen beholder den;
  - ordrelæseren læser linjens subtotal før kuponer, så en tilbudspris kan genkendes;
  - rettelse fra 30.3: designerens pris- og kampagnekilder slås op, når de bruges (`ContainerDesignerSources`), fordi WooCommerce-modulets hooks oprettes, før ProductDesigner-modulet registrerer dem.
- **30.5 Legacy-værn og writer 🔄 (implementeret 2026-10-29, testet automatisk):** den beskyttede markør `_merchboard_designer_token`, `DesignerProductGuard` (række + markør + token, krav på en kladde), `WooCommerceDesignerWriter` (kladde og priser, kun på et `GuardedProduct`, kun med priser inkl. moms) og arkitekturtesten; opt-in-uninstall sletter også markøren og den ventende meta.
- **30.6 Grundprodukter i admin 🔄 (implementeret 2026-10-29, testet automatisk):** admin-siden Merch Dashboard → Grundprodukter: grundpris inkl. moms, standardkategori, farver, størrelser og sider med PNG-lag og printområde (px, mm, dpi), kladde/aktiv, version ved ny pris eller skabelon, fanen Kliparts; filerne ligger privat i `uploads/merchboard-designer/`. Skabelonen redigeres i formularen; PSD-import følger i 30.7.
- **30.7 PSD-import 🔄 (implementeret 2026-10-29, testet automatisk):** feltet "Importér fra PSD" pr. side på Grundprodukter læser PSD'en i browseren med ag-psd 31.0.3 (bundlen `base-products-admin`), lægger `mb_*`-lagene som PNG i sidens lagfelter og udfylder printområdet fra `mb_print_area`; PSD'en uploades aldrig. Jest-tests med PSD'er skrevet af ag-psd.
- **30.8 Designer-UI 🔄 (implementeret 2026-10-29, testet automatisk):** sektionen "Designer" i creatorens dashboard (kun når designeren er slået til) med Fabric 7.4.0 lazy loaded; værktøjerne Produkt (titel, farver, størrelser, fortjeneste og kundens pris), Tekst, Former, Kliparts, Upload og Lag; sider, forhåndsvisningsfarve, zoom, fortryd/gentag og gem kladde. Server: `/me/designer` (grundprodukter, filer, skrifttyper, kladder) med whitelist-validering af design-dokumentet og upload-kvote.
- **30.9 Indsendelse 🔄 (implementeret 2026-10-29, testet automatisk):** "Send til godkendelse" i designeren gemmer kladden, renderer en printfil pr. brugt side og en mockup pr. side og farve i browseren, sender dem én ad gangen og indsender; serveren kontrollerer præcise mål, plads og stempel. Én ventende version pr. produkt; creatoren kan trække den tilbage. Ny admin-side Merch Dashboard → Designs med køen (kun visning; godkendelse i 30.10) og fanen Notifikationer. Notifikationer: kvittering til creatoren og "nyt produkt"/"ændring" til admin; mockup-fejl kommer med Printful/Gelato (30.12–30.13). Oprindelig plan: Designerens notifikationer hører til designeren: de defineres i ProductDesigner-modulet og vises på designerens admin-side (fanen Notifikationer), ikke i fase 29's katalog; afsendelsen genbruger fase 29's motor (projektejerens ønske 2026-10-28). Nye notifikationer: til admin "nyt produkt/ændring til godkendelse", til creatoren en kvittering; mockup-fejl til admin.
- **30.10 Godkendelse og anvendelse i WooCommerce 🔄 (implementeret 2026-10-29, testet automatisk; ikke afprøvet med WooCommerce):** køen under Designs med mockups, printfiler, godkend og afvis med note; pipelinen `merchboard_designer_apply` (produkt bag værnet → kobling med kilden `designer` → mockups i mediebiblioteket → indhold og varianter → levende version), som kan genoptages, og "Prøv igen"; "Lav en ændring" for creatoren; den solgte version på ordrelinjen og printfiler på ordren og produktet; en slettet creators produkter bliver kladder. Oprindelig plan: idempotent og kan genoptages; printfiler på ordren. Notifikationer: til creatoren "godkendt og i butikken", "ændring godkendt" og "afvist med note"; til admin "kunne ikke lægges i butikken".
- **30.11 Ny grundpris 🔄 (implementeret 2026-10-29, testet automatisk; ikke afprøvet med WooCommerce):** en ny grundpris genpriser produkterne i butikken i baggrunden (ét job pr. produkt; creatorens procent eller beløb bevares) uden at gøre ventende designs forældede; afregningen følger butikkens pris (migration 37); "Pensionér" tager et grundprodukts produkter ud af butikken (de bevares) og afviser dets ventende designs. Oprindelig plan: genprisning og pensionering. Notifikationer til creatoren: "ny pris" og "taget ud af butikken".
- **30.12 Printful 🔄 (implementeret 2026-10-29, testet automatisk med falsk HTTP; ikke afprøvet mod Printful):** krypteret token med opsætningsvejledning under Settings, "Importér fra Printful" på Grundprodukter (farver, størrelser, sider med skabelon og printområde), mockups fra Printfuls mockup-generator efter indsendelse (signeret URL til printfilen, polling, browserens mockups som reserve) og notifikationen "mockups kunne ikke laves" til admin. Oprindelig plan: Admin-siden for Printful viser opsætningsvejledningen fra features/product-designer.md (projektejerens ønske 2026-10-28).
- **30.13 Gelato 🔄 (implementeret 2026-10-29, testet automatisk med falsk HTTP; ikke afprøvet mod Gelato):** krypteret API-nøgle og butiks-id med opsætningsvejledning under Settings, "Importér fra Gelato" på Grundprodukter (en skabelon bliver en kladde med farver, størrelser og en side pr. billedfelt), mockups via create-from-template i Gelato-butikken efter indsendelse (signeret URL til printfilen, polling, browserens mockups som reserve) og "mockups kunne ikke laves" til admin. Oprindelig plan: katalog, kobling til Gelato-skabelon og mockups via create-from-template (projektejerens valg 2026-10-28). Admin-siden for Gelato viser opsætningsvejledningen fra features/product-designer.md (projektejerens ønske 2026-10-28).
- **30.14 Creatorens Produkter 🔄 (implementeret 2026-10-29, testet automatisk):** `GET /me/designer/products` og kortet "Dine designs" i sektionen Produkter: i butikken (pris og link), venter (ny eller ændring, pris efter godkendelse), afvist (admins note) og taget ud af butikken; kladder som antal med knap til designeren. Oprindelig plan: levende, ventende og afviste produkter.
- **Store og små designområder 🔄 (projektejerens ønske 2026-11-03, implementeret samme dag, testet automatisk):**
  - Hver side er et stort eller et lille område, og grundproduktet har en pris for hvert ekstra stort og hvert ekstra lille område (migration 44).
  - Det dyreste brugte område er med i grundprisen.
  - Kommer med i 1.5.0 og indgår i 30.15's review og runtime-test. Se features/product-designer.md "Store og små områder".
- **30.15 Review, runtime-test og release 1.5.0:**
  - review og runtime-test af fase 30 og 31 samlet, på Local med "Test Creator Cailean" og på stg.ccmerch.dk (projektejerens ønske 2026-11-03), udføres automatisk (AI-DEVELOPMENT.md);
  - den fulde suite køres før bump;
  - bump og release sker efter projektejerens ønske.
  - **Review ✅ (2026-11-03):** fem uafhængige reviews (penge, designer-server, designer-klient, alerts og sikkerhed). Fundene er rettet med tests (`6752198`, `7a61c2b`, `2e055d1`, `18552dc`), og det, projektejeren skal beslutte, står i `docs/reports/2026-11-03-fase-30-31-review.md`.
  - **Runtime-test ✅ (2026-11-04):**
    - Local med Test Creator Cailean, efter verificeret backup:
      - store og små områder fra designer til afregning;
      - Forslag, testordre med refusion og sletteanmodning;
      - alert-editor og overlay med variation og rigtig oplæsning;
      - legacy-fingeraftrykket er uændret, og der er ingen bilag eller udbetalinger.
    - stg med en midlertidig testcreator, slettet bagefter:
      - rigtige Printful-mockups;
      - den broderede beanie;
      - alerts.
    - Tre fund er rettet:
      - overlayets CSS ramte dashboardets beskeder (`2bfca09`);
      - dobbelt punktum efter prisen (`e6576e6`);
      - tekst blev ikke tegnet om, når fonten kom (`04d2f9b`).
    - Kørslen ligger i `MerchBoard-r2-runtime/runs/2026-11-04-fase30-31-runtime`.
  - **Fuld integrationssuite ✅ (2026-11-04):** 1290 tests grønne på `04d2f9b` (seed 1793815445), og CI er grøn.
  - **Rettelser til 1.5.0 (2026-11-04):** salgsmails inkl. moms (`f69d44c`) og ADR-090 (`606fb5e`), reviewet uafhængigt og rettet (`8e3c556`), runtime-testet på Local.
  - **Release 1.5.0 ✅ (2026-11-04, projektejerens ønske samme dag):** CI med hele integrationssuiten grøn, versionsbump og tag `v1.5.0` (draft-release). Den fulde lokale kørsel er droppet (projektejerens beslutning 2026-11-04). Projektejeren installerer på live (DEVELOPMENT.md "Release 1.5.0").
  - **Venter på projektejeren:** standardfonten i OBS og de små UX-punkter i rapporten.

---

## Fase 31 – Alert-designer 2.0 ✅ (plan godkendt 2026-11-03; ADR-088, ADR-089)

**Projektejerens ønske (2026-11-03):** alert-designeren er blevet for kompliceret for creators. Den skal ligne StreamElements' stil, uden at være en kopi:
- et lærred med en værktøjslinje;
- en sidebjælke med panelet "Merch alert", som er åbent fra start, og "Position, størrelse og stil" nederst;
- inde i "Merch alert" foldbare afsnit for Variationer, TTS, Tekst (fanerne Tekst og Avanceret) og Animation. Alle animationer samles der, også baggrundsbillede i teksten og tekst rundt om billedet.

Det gøres færdigt før review og test af fase 30 (30.15).

**Projektejerens valg (2026-11-03):**
- **Placering:** alerten er én boks med layoutet billede over tekst, billede ved siden af tekst eller tekst på billedet. Eksisterende alerts bliver til layoutet "Fri", som beholder dagens trækbare felter, så intet ændrer sig på produktion.
- **TTS:** Google Cloud Text-to-Speech med standardstemmer (ADR-089).
- **Billede:** kun produktbilledet; ingen egne billeder eller videoer.
- **Variationer:** vælges tilfældigt med betingelser (mindstebeløb, mindste antal, kategorier).

**Trin:**
- **31.1 Beslutninger ✅ (2026-11-03):** dette afsnit, ADR-088 (designer v2) og ADR-089 (Google Cloud TTS).
- **31.2 Datamodel v2 ✅ (2026-11-03, testet automatisk):**
  - PHP og TS;
  - gamle settings omregnes, når de læses;
  - REST;
  - valg af variation;
  - tekst som segmenter.
- **31.3 Fælles renderer og player ✅ (2026-11-03, testet automatisk og i headless Chrome):** layouts, ny tekststil, alert- og tekstanimationer, tidsstyring og lydstyrke. Den samme kode viser alerten i overlayet og på lærredet.
- **31.4 Editorens skal ✅ (2026-11-03, testet automatisk):**
  - topbjælke, sidebjælke og lærred med værktøjslinje;
  - "Position, størrelse og stil" og "Merch alert";
  - admins opsætning af creator-siden udgår.
- **31.5 Tekst og Animation ✅ (2026-11-03, med 31.4):** fanerne Tekst og Avanceret og alle animationer samlet.
- **31.6 Variationer ✅ (2026-11-03, testet automatisk):** liste, redigering, betingelser og test af en variation.
- **31.7 TTS ✅ (2026-11-03, testet med falsk HTTP; ikke kørt mod Google):**
  - admin-indstillinger og månedligt loft;
  - syntese med cache og oprydning;
  - afspilning i overlayet;
  - creatorens TTS-afsnit.
- **31.8 Afslutning ✅ (2026-11-03):**
  - det globale overlay og standard-overlays bruger den samme editor (det globale overlays svar fortæller også, om oplæsning er slået til);
  - dansk oversættelse (149 nye tekster) og docs;
  - eksperimentel ZIP `a871e00` på stg: indstillingerne for oplæsning vises under Indstillinger → Alerts, og nøglefeltet er tomt. Editoren blev ikke åbnet på stg, fordi der hverken er et globalt overlay, standard-overlays eller en testcreator, og ingen data blev oprettet. Den runtime-testes med fase 30 i 30.15.

**Review og runtime-test (projektejerens ønske 2026-11-03):** fase 30 og 31 reviewes og runtime-testes samlet (30.15), og stg.ccmerch.dk må bruges til det.

**Projektejerens feedback fra Local (2026-11-03):** editoren skal være én samlet boks, bredere end før, og alle grupper af felter skal kunne foldes ud og sammen (indbygget i 31.7).

---

## Fase 32 – Creators opretter sig selv, aftalepapir og "gå live" ✅ (plan godkendt 2026-11-06; ADR-091–094)

**Projektejerens ønske (2026-11-06):**
- Creators skal selv kunne oprette sig.
- Under oprettelsen godkender de "aftalepapiret", som bygger på den hidtidige samarbejdsaftale. Allerede godkendte creators skal ikke godkende det.
- En ny creator trykker "Anmod om at gå live på shoppen". Indtil da er creatoren helt skjult på hjemmesiden.

**Projektejerens valg (2026-11-06):**
- **Oprettelse:** åben for alle, med e-mailbekræftelse.
- **Før go-live:** creatoren forbereder alt (profil, kategoriforslag, designs), men intet vises.
- **Alder:** mindst 18 år.
- **Aftaleteksten:** admin redigerer den med versioner, og en væsentlig ændring kræver ny accept.
- **Kategori:** pluginet opretter kategorien ved go-live under en valgt overkategori (ADR-093).
- **Priser:** 14 dages varsel på prisstigninger bygges (ADR-094).
- **Oplæsning** åbner først efter go-live. "Se det færdige produkt" er åben uden ekstra loft.
- **Eksisterende creators** skal ikke acceptere (ADR-092).

**Trin:**
- **32.1 ADR'er og plan:**
  - ADR-091 (selvoprettelse og go-live), ADR-092 (aftalepapir), ADR-093 (kategori ved go-live) og ADR-094 (prisvarsel);
  - [features/creator-signup.md](features/creator-signup.md) med udkastet til aftalepapiret;
  - SECURITY, USER-ROLES og ADMIN.
- **32.2 Live-status og forhindring ✅ (2026-11-06, testet automatisk):** migration 45 (`awaiting_live`, `agreement_required` og de nye tabeller; aftaletabellerne bevares ved afinstallation). En creator, der ikke er live, får ingen kategori, produktkobling, rabatkode, designer-produkter i butikken eller oplæsning. Kategoriforslag kan først godkendes efter go-live.
- **32.3 Aftalepapir ✅ (2026-11-06, testet automatisk):**
  - admin-editor med versioner;
  - accept i dashboardet og `/me/agreement`;
  - porte for go-live og udbetaling;
  - audit.
- **32.4 Selvoprettelse ✅ (2026-11-06, testet automatisk):**
  - indstillinger og den offentlige side;
  - bruger uden rolle, bekræftelse via link til ny adgangskode og derefter creator-rollen;
  - honeypot og rate limit, ingen afsløring af eksisterende konti;
  - oprydning efter 7 dage og notifikationer.
- **32.5 Gå live ✅ (2026-11-06, testet automatisk):**
  - banner og anmodning i dashboardet;
  - fanen "Go-live" under Forslag;
  - godkendelse med tillæg, oprettelse af kategori og anvendelse af ventende designs;
  - afvisning med note og notifikationer.
- **32.6 14 dages prisvarsel ✅ (2026-11-06, testet automatisk):** planlagte prisstigninger på grundprodukter, besked til creators, den kommende pris i designeren og job på datoen.
- **32.7 Review, runtime-test og release 1.6.0.**
  - **Runtime-test på Local ✅ (2026-11-06):** oprettelse, bekræftelse, spærringerne og go-live er testet. En ny creators navn fandtes ikke i shop, søgning, sitemaps, REST eller Store API før go-live. Testdata er fjernet igen.
  - **Review ✅ (2026-11-06):** rettelserne står som statusnoter i ADR-091–094:
    - prisvarsel pr. pris, der stiger;
    - ingen genbrug af en kategori med produkter;
    - frigivelse af designs, selv om tillægget fejler;
    - linket virker i 24 timer, og bekræftelse virker også via WooCommerce;
    - aftaleversioner gemmes med udfyldte firmaoplysninger;
    - oprydning uden kapløb.
  - **Release 1.6.0 ✅ (2026-11-07):** udgivet sammen med fase 33 (33.5).

**Før funktionen slås til på live:** projektejeren godkender aftaleteksten. Den er et udkast og ikke juridisk gennemgået (ADR-092).

---

## Fase 33 – Baggrundsfarve på AOP-produkter ✅ (plan godkendt 2026-11-07; ADR-095)

**Projektejerens ønske (2026-11-07):**
- Et flueben på grundproduktet giver en menu "Baggrund" i designeren til all-over-produkter, fx jerseys.
- Funktionen bygger på projektejerens Lumise-modul (`CCMerch-Elementor/aop-baggrund`, læst med tilladelse), men skal være native i designeren.
- Den gælder kun på de grundprodukter, der er markeret.

**Projektejerens valg (2026-11-07):**
- En side med kun baggrundsfarve får printfil og mockup, men er gratis (ingen pris for ekstra område).
- Funktionen kommer med i 1.6.0, så releasen venter på fase 33.

- **33.1 ADR og plan:** ADR-095 og docs.
- **33.2 Grundproduktet ✅ (2026-11-07, testet automatisk):** fluebenet "Baggrundsfarve (AOP)", migration 46 og feltet til designeren. Rettet samtidig: `updated_at` på grundprodukter blev gemt som et tal, efter migration 44 forskød formatlisten.
- **33.3 Designdokument og server ✅ (2026-11-07, testet automatisk):** `background` pr. side, kontrol i `DesignValidator`, brugte sider og gratis farve-sider.
- **33.4 Designeren ✅ (2026-11-07, testet automatisk):** fanen "Baggrund", lærredet og printfilen. Desuden knappen **"Duplikér lag"**, der laver en kopi af det valgte lag lige over det, lidt forskudt (projektejerens ønske 2026-11-07; gælder alle grundprodukter).
- **33.5 Review, runtime-test og release 1.6.0:** med fase 32. Projektejeren gav 2026-11-07 go til bump, når alt er færdigt.
  - **Runtime-test på Local ✅ (2026-11-07):** fluebenet i admin, fanen "Baggrund" med "Alle sider", gratis side med kun farve, "Duplikér lag", printfiler og mockups i farven, og at farven droppes uden flueben. Rettelsen af nul-datoerne er bekræftet på MariaDB. Testdata er fjernet igen.
  - **Release 1.6.0 ✅ (2026-11-07):** tag `v1.6.0`, se DEVELOPMENT.md "Release 1.6.0".
  - **Review ✅ (2026-11-07):** rettelserne står i ADR-095's statusnote ("Alle sider" kun på valgte størrelser, farve på broderede sider fjernes, editoren fjerner farver uden flueben). Desuden: "Ændre pris nu" spærres under import og melder kun succes, når prisen er sat, og nul-datoerne fra 1.5.0 rettes.

---

## Fase 34 – Farvedesigns, produktbillede og "Kopiér design" ✅ (plan godkendt 2026-11-07; ADR-096; udgives i 1.7.0)

**Projektejerens ønske (2026-11-07):**
- Enkelte farver på samme produkt kan have deres eget design. Som standard deler alle farver ét design, og creatoren skiller selv farver ud eller samler dem i grupper.
- Når farver samles igen, spørger designeren, hvordan designene skal flettes.
- "Vælg alle" ved farverne.
- Creatoren vælger, hvilket mockup (farve + side) der er produktets primære billede, også senere på et live produkt.
- "Kopiér design" laver et nyt produkt med samme opsætning, også fra produkter, der ikke er godkendt.
- Nice to have: objektets mål i cm, mens man ændrer størrelsen.

**Projektejerens valg (2026-11-07):**
- Egen pris pr. farve.
- Leverandørernes mockups laves pr. design.
- Produktbilledet kan skiftes på et live produkt uden ny godkendelse.
- Udgivelsen bliver 1.7.0, og CodeRabbit-PR'erne #11 og #13 kommer med. De blev merget 2026-11-07, efter grøn CI.

- **34.1 ADR og plan ✅:** ADR-096 og docs.
- **34.2 "Vælg alle", mål i cm og "Kopiér design" ✅ (testet automatisk).**
- **34.3 Datamodel ✅ (testet automatisk):** `designs` i designdokumentet, kontrol på serveren og i klienten.
- **34.4 Migration 47 ✅ (testet automatisk):** `primary_image` på versioner og en længere opgavenøgle hos leverandørerne.
- **34.5 Filer og slots ✅ (testet automatisk):** printfiler pr. design og side.
- **34.6 Priser pr. farve ✅ (testet automatisk).**
- **34.7 Ordrefiler ✅ (testet automatisk):** printfiler efter farve og størrelse.
- **34.8 Leverandørernes mockups pr. design ✅ (testet automatisk med falsk HTTP; ikke afprøvet mod leverandørerne).**
- **34.9 Designeren ✅ (testet automatisk):** designvalg pr. farve og fletning.
- **34.10 Produktbillede ✅ (testet automatisk)** i designeren og ved godkendelse.
- **34.11 Skift af produktbillede ✅ (testet automatisk)** på et live produkt.
- **34.12 Oversættelse og review ✅ (2026-11-07):** danske tekster; et uafhængigt review fandt en render-løkke i editoren (designet blev et nyt objekt ved hver visning), Prodigi, der ikke startede, når alle farver havde eget design, billeder på et live produkt, der ikke fandtes, læsning før låsen ved skift af billede, et for langt billedvalg og Gelato-varianter uden billeder. Alle rettet.
- **34.13 Runtime-test på Local ✅ (2026-11-07):** efter verificeret backup. Hele serverflowet mod den rigtige database og WooCommerce på grundprodukt 1: farvedesign for hvid med ærme, pris pr. farve og størrelse (sort 209,95/219,95, hvid 229,95/239,95), grundpriser pr. farve i butikken, ordrelinjens printfiler pr. farve ("front" for sort, "front – White, sleeve – White" for hvid), det valgte produktbillede, skift på det live produkt og "Kopiér design". I browseren: designvalg pr. farve, statuslinjen, pris pr. farve, fletning med "Læg dem sammen" og fortryd, og et lærred i ro (ingen gentegning på 3 sekunder). Projektejerens ønske samme dag: preview af det valgte produktbillede og et galleri, også på et live produkt; afprøvet i browseren på Local (preview tegnet, galleri med sort forside, hvid forside og hvidt ærme, og de godkendte billeder på et live produkt). Ikke afprøvet i browseren: målet i cm (dækket af Jest). Testdata er fjernet igen; designer-produkt 6 står som "purged" med sin version, som en sletning gør.
- **34.14 Release 1.7.0 ✅ (2026-11-07):** tag `v1.7.0` på `7a442ca`, draft-release byte-identisk med den lokale pakke; se DEVELOPMENT.md "Release 1.7.0".

---

## Fase 35 – "Vises på forsiden" ved tilmeldingen ✅ (plan godkendt 2026-11-07; ADR-097; udgivet i 1.7.1, teksterne i 1.7.2)

**Projektejerens ønske (2026-11-07):** creatoren vælger ved tilmeldingen, om de vises på forsiden som "Content creator" (`creator`, forudvalgt) eller "Forening & Community" (`community`). Valget skrives som bannerpluginets term meta `ccm_front_group` på creatorens primære kategori ved go-live. Bagefter kan kun administratoren ændre det. Fremtidige underkategorier får det ikke.

- **35.1 Docs ✅ (2026-11-08):** ADR-097, denne fase, creator-signup.md og DATABASE.md.
- **35.2 Server ✅ (testet automatisk):** `FrontGroup`, creator meta `front_group`, tilmeldingen, go-live (`GoLiveRequests`, `GoLiveShop`) og fanen Go-live.
- **35.3 Formular og tekster ✅:** feltet på tilmeldingssiden og danske tekster.
- **35.4 Tests ✅:** unit og integration (tilmelding og go-live).
- **35.5 Review og runtime-test på Local ✅ (2026-11-08):** efter verificeret backup; se statusnoten i ADR-097. Reviewet fandt én fejl (værdien kunne skrives på en anden creators tomme kategori) og to mindre; alle rettet.
- **35.6 Release 1.7.1 ✅ (2026-11-08):** projektejerens go ("Når den er grøn i CI - så er vi klar"). Tag `v1.7.1` på `cbcd446` (CI grøn), draft-release byte-identisk med den lokale pakke; se DEVELOPMENT.md "Release 1.7.1".
- **35.7 Tekster på tilmeldingen (1.7.2) ✅ (2026-11-08):** projektejerens ønske 2026-11-08. Feltet hedder "Hvad beskriver dig/jer bedst?" i stedet for "Vises på forsiden", og "Creatornavn" bliver "Creatornavn/Navn på forening/community". Overskriften bliver "Opret dig som creator eller forening/community". Fejlbeskederne følger med. Værdierne, `ccm_front_group` og fanen Go-live er uændrede: dér beskriver "Vises på forsiden" stadig bannerpluginets felt på kategorien.
- **35.8 Release 1.7.2 ✅ (2026-11-08):** projektejerens go (bump direkte, fuld CI på bump-commit'en). Tag `v1.7.2` på `b329416` (CI grøn), draft-release byte-identisk med den lokale pakke; se DEVELOPMENT.md "Release 1.7.2".

---

## Fase 36 – "Send til godkendelse" som popup ✅ (plan godkendt 2026-11-08; ADR-098; udgivet i 1.7.3)

**Projektejerens ønske (2026-11-08):** produktfanen skar indhold af og blev for lang med mange farver. Farvernes rækkefølge og det primære produktbillede i shoppen vælges i en popup ved "Send til godkendelse", og fortjeneste 0 skal bekræftes på en egen skærm.

- **36.1 Docs ✅:** ADR-098, denne fase og product-designer.md.
- **36.2 Dialog ✅:** en bred variant af `Dialog`.
- **36.3 Popup ✅:** `SubmitDialog` med rækkefølge, hovedbillede, opsummering (højeste pris) og skærmen ved fortjeneste 0.
- **36.4 Produktfanen ✅:** uden pile og produktbillede, med "Design pr. farve", og aldrig bredere end fanen.
- **36.5 Tekster ✅:** danske oversættelser.
- **36.6 Tests ✅:** Jest for popuppen, skærmen ved 0, produktfanen og galleriet.
- **36.7 Review og tjek ✅ (2026-11-08):** uafhængigt review (rettelser: se statusnoten i ADR-098), lint, test og build, layout set i headless Chrome. Projektejeren har testet på Local og godkendt ("Dette er OK").
- **36.8 Release 1.7.3 ✅ (2026-11-08):** projektejerens OK ("Dette er OK - så du må gerne commit og bumpe til 1.7.3"). Tag `v1.7.3` på `4853677` (CI grøn), draft-release byte-identisk med den lokale pakke; se DEVELOPMENT.md "Release 1.7.3".

---

## Fase 37 – Udskæring på en side og produkttags fra grundproduktet ✅ (plan godkendt 2026-11-08; ADR-099 og ADR-100; udgivet i 1.7.4)

**Projektejerens ønske (2026-11-08):** hoodiens snore skal ligge foran designet på billedet, og en mask.png skal kunne uploades på admin-siden, så lignende maskeringer altid kan laves. Desuden skal designerprodukter kunne få WooCommerce-produkttags, valgt på grundproduktet, fordi nogle funktioner på produktsiden vælges ud fra tags; produkter i butikken opdateres, og tags sat i hånden røres ikke.

- **37.1 Docs ✅:** ADR-099, denne fase, product-designer.md og ADMIN.md.
- **37.2 Server ✅:** lagnøglen `cutout` (upload, størrelse, fjern, adgang) og ingen versionsændring.
- **37.3 Dashboard ✅:** udskæringen på lærredet og i browserens mockups; PSD-lag `mb_cutout`.
- **37.4 Tekster ✅:** danske oversættelser.
- **37.5 Tests ✅:** PHP unit og integration, Jest.
- **37.6 Review og tjek:** lint, test og build ✅; mockup-sammensætningen set i headless Chrome med projektejerens Mask.png ✅. Uafhængigt review: se 37.11.
- **37.8 Docs (tags) ✅:** ADR-100, product-designer.md og DATABASE.md.
- **37.9 Server (tags) ✅:** migration 48 (`tag_ids`), grundproduktets felt, butiksproduktet og baggrundsjobbet.
- **37.10 Tests (tags) ✅:** unit og integration, migration og schema-version.
- **37.11 Review ✅ (2026-11-08):** uafhængigt review af begge dele; én fejl (lærredets udskæring viste den fælles baggrund i stedet for farvens foto) og tre mindre, rettet; se statusnoten i ADR-099. Projektejeren tester testpakken på staging i stedet for på Local (projektejerens ønske 2026-11-08).
- **37.7 Release 1.7.4 ✅ (2026-11-08):** testpakke til staging, testet af projektejeren ("Vi er klar til update"). Tag `v1.7.4` på `874da79` (CI grøn), draft-release byte-identisk med den lokale pakke; se DEVELOPMENT.md "Release 1.7.4".

---

## Fase 38 – Go-live uden overkategori og kategoriforslag før go-live ✅ (plan godkendt 2026-11-08; ADR-101; udgivet i 1.7.5)

**Projektejerens fejlmelding (2026-11-08):** go-live kunne ikke godkendes uden en overkategori; creators skal have deres egen kategori på øverste niveau. Desuden skal kategoriforslag kunne godkendes før go-live og sættes på kategorien, når den oprettes, og bannerteksten skal sige, at banneret ikke beskæres.

- **38.1 Docs ✅:** ADR-101, denne fase og creator-signup.md.
- **38.2 Overkategori ✅:** valgfri; uden en ligger kategorien på øverste niveau.
- **38.3 Forslag ✅:** status `accepted`, skrivning ved go-live, "Skriv på kategorien", creatorens note.
- **38.4 Tekster ✅:** danske oversættelser, også bannerteksten.
- **38.5 Tests ✅:** integration (go-live uden overkategori, forslag før go-live, én notifikation ved "Godkend alle") og Jest (profilen).
- **38.7 Én mail ved "Godkend alle" ✅ (2026-11-08):** projektejerens ønske, med i 1.7.5.
- **38.6 Review og release 1.7.5 ✅ (2026-11-08):** uafhængigt review (rettelser i statusnoten i ADR-101), CI grøn, testpakke og projektejerens OK. Tag `v1.7.5` på `4131217`, draft-release byte-identisk med den lokale pakke; se DEVELOPMENT.md "Release 1.7.5".

---

## Fase 39 – Prodigi med en rigtig nøgle ✅ (projektejerens OK 2026-11-08; statusnote på ADR-084; rettelserne udgives i 1.7.6, mockups venter på Prodigi)

**Baggrund (2026-11-08):** projektejeren har fået en v5-nøgle fra Prodigi. Læsekald med den viste to fejl, der gjorde Prodigi ubrugelig: dashboardets nøgle kunne ikke gemmes, og importen ledte efter `EU`, som Prodigi aldrig sender. Projektejeren har aftalt importen med Prodigi og vil kunne bruge alle produkter.

- **39.1 Nøglen ✅:** en nøgle uden præfiks gemmes som `live_<nøgle>`; teksterne siger "indsæt nøglen, som dashboardet viser den".
- **39.2 Alle produkter ✅:** regionsfilteret er fjernet, så søgningen ikke længere slår hvert hit op.
- **39.3 Tekster og tests ✅:** danske oversættelser, `ProdigiTest` (nøgle uden præfiks, alle produkter, produkt uden printflade).
- **39.4 Hele flowet på staging:** import af et grundprodukt (gaming-måtten, grundprodukt 20 på stg, ✅ 2026-11-08), et indsendt design og Prodigis mockups, derefter oprydning i Prodigi-kontoen. Afprøves sammen med fase 40.

---

## Fase 40 – "Fyld/Tilpas", Prodigis forhåndsvisning, " - " i produktnavne og Prodigis katalog ✅ (plan godkendt 2026-11-08; ADR-102; udgives i 1.7.6)

**Projektejerens ønsker (2026-11-08)** under testen af Prodigi på stg: "skalér til fuld" i designeren, Prodigi-mockups før indsendelse, " - " mellem produktnavnet og creatorens tilføjelse (også på eksisterende produkter) og Prodigis katalog direkte i admin-menuen.

- **40.1 Docs ✅:** ADR-102, statusnote på ADR-084 og denne fase.
- **40.2 Fyld/Tilpas ✅:** to knapper på et valgt billede (`fitted()`).
- **40.3 Prodigis forhåndsvisning ✅:** "Se det færdige produkt" for Prodigi-grundprodukter, drevet af dashboardets polling, med oprydningsjob.
- **40.4 Dashboard ✅:** dialogen venter op til 5 minutter.
- **40.5 Tekster ✅:** danske oversættelser.
- **40.6 Tests ✅:** integration (`ProdigiTest`: forhåndsvisning, oprydning, begrænsning, REST, oversigt; `DesignerReviewTest`: navnejobbet), Jest (`fitted()`) og de faste hook-lister.
- **40.8 " - " i produktnavne ✅:** `DesignerNames::SEPARATOR` og engangsjobbet `merchboard_designer_names`.
- **40.9 Prodigis katalog som oversigt ✅:** hele kataloget som kort med søgning, kategori og sider.
- **40.10 Prodigis rigtige svar ✅ (2026-11-08):** varianter tilføjes med `POST /products/{id}/variants`, og Prodigis fejlbeskeder logges. Prodigi gør ingen filer klar (statusnote i ADR-102), så mockups venter på Prodigi.
- **40.11 Printfil-ruten ✅ (2026-11-08, kritisk):** ruten matchede aldrig siden 1.7.0 (`@` i mønstret, statusnote i ADR-096), så ingen leverandør kunne hente printfiler. Rettet med `.d1`, og der er en test gennem den rigtige rute-matching. Fundet, fordi projektejeren mistænkte vores side.
- **40.12 Release 1.7.6 ✅ (2026-11-09):** tag `v1.7.6` på `d6644e2`, CI grøn, draft-release byte-identisk med testpakken. Se DEVELOPMENT.md "Release 1.7.6".
- **40.7 Review og stg:** uafhængigt review ✅ (rettelser i statusnoten i ADR-102), push (CI), eksperimentel testpakke på stg og den fælles test med 39.4. Versionsbump (1.7.6) efter projektejerens OK.

---

## Release 1.7.7 – designerprodukter holdes ude af Meta-kataloget ✅ (2026-11-09; tag `v1.7.7` på `b2e7101`)

Projektejerens krav: produkter fra produktdesigneren må ikke synkroniseres til Facebook/Meta. Filteret `wc_facebook_should_sync_product` og et engangsjob, der slår sync fra og fjerner dem fra kataloget (ADR-080 statusnote). Se DEVELOPMENT.md "Release 1.7.7".

---

## Fase 41 – Egen login-skærm, logoer, favicon og app-ikon til MitCCMerch ✅ (plan godkendt 2026-11-09; ADR-103; udgivet i 1.8.0)

**Projektejerens ønske (2026-11-09):** en helt egen login-oplevelse til MitCCMerch, der ikke ligner WordPress' standard-login. Valgt: omklædt `wp-login.php`, kun MitCCMerch-login, alle fire skærme og tilpasning af layout, baggrund, tekster, farver, logo og links.

**Tilføjet undervejs af projektejeren (2026-11-09), samme fase:**
- Større logo i MitCCMerch: lille, mellem eller stor.
- Den hvide plade bag logoet på mørke temaer er slået fra som standard, både i MitCCMerch og på login-skærmen; den kan slås til under Indstillinger → Branding. Logoet til mørke temaer bruges også på login i mørkt tema.
- Flere logoer: til mørke temaer og til login (ud over MitCCMerch-logoet).
- Favicon.
- App-ikon til hjemskærmen med web-manifest og app-navn.
- "Bliv creator" som en rigtig knap, og logoets teal (`#007279`) som standard for baggrund og knapper på login-skærmen. Farverne kan skiftes under Indstillinger → Branding, hvis brandfarverne ændres.
- Øje-ikon, fokusrammer og "Skift" i knapfarven: hvid baggrund i lyst tema, mørk baggrund i mørkt tema, hvor knapfarven lysnes netop nok til kontrast 4,5:1.

- **41.1 Docs:** ✅ ADR-103, statusnote på ADR-042, SECURITY.md og denne fase (`6716f8b`).
- **41.2 Kontekst for de fire skærme:** ✅ login, glemt adgangskode (markør), ny adgangskode (reset-cookiens bruger) og logget ud; signup-links med `redirect_to`; dashboardets log ud fører til den brandede "Du er logget ud".
- **41.3 Indstillinger:** ✅ fanen "Branding" med login-design, logoer, ikoner og app-navn (`merchboard_branding`); det globale logo er flyttet fra "Generelt" til "Branding"; Media Library-vælgere; audit; nulstil; slettes ved opt-in-afinstallation.
- **41.4 Opbygning:** ✅ delt og centreret layout om `#login`, overskrifter og tekster pr. skærm, links ("Bliv creator", support), ny login-CSS.
- **41.4b Logoer og ikoner i MitCCMerch:** ✅ logostørrelse, plade, logo til mørke temaer, favicon, app-ikon og manifest (`/<slug>/manifest`).
- **41.5 Tekster:** ✅ danske oversættelser (68 nye tekster).
- **41.6 Tests:** ✅ unit (kontekst inkl. negative, validering, kontrast, escaping, hook-vagter, manifest, bootstrap-data), Jest (logostil og -klasser) og integration (glemt adgangskode med markør, ny adgangskode kun for creators, hook-vagter) er grønne.
- **41.7 Visuel kontrol:** ✅ headless Chrome på Local 2026-11-09 (de fire skærme, lyst og mørkt, desktop og 360 px; uden kontekst og admin-login er WordPress' standard). Fund rettet: kvitteringen efter glemt adgangskode blev ikke brandet (WordPress' egen handling `checkemail`, nu observeret), kvitteringen fik egen tekst, og sprogvælgeren var ulæselig i det centrerede layout. Logoer og ikoner i selve MitCCMerch ses på stg.
- **41.8 Review og release:** flyttet til efter fase 42 (projektejerens ønske 2026-11-09): ét samlet review, CI, testpakke på stg og bump til 1.8.0 efter projektejerens OK.

---

## Fase 42 – Creatorens stamdata til afregning ✅ (plan godkendt 2026-11-09; ADR-104; udgivet i 1.8.0)

**Projektejerens ønske (2026-11-09):**
- Creatoren kan selv udfylde sine stamdata til afregning.
- Stamdataene bekræftes af admin før første udbetaling.
- Er der brug for ændringer, udskydes første udbetaling, til stamdataene er bekræftet.
- Der må gerne være et CVR-felt. Det skal senere bruges til at hente data automatisk fra CVR, når creatoren er registreret (selve opslaget er ikke en del af fasen og kræver en ADR, fordi det er en ekstern tjeneste).

**Projektejerens valg (2026-11-09):** creatoren kan anmode om første udbetaling, når stamdata er indsendt, men den venter (reserveret), til de er bekræftet; bekræftede stamdata kan creatoren selv rette, og rettelsen godkendes, uden at senere udbetalinger stoppes; stamdata ligger under Udbetalinger med en besked øverst, så længe de mangler.

**Tilføjet undervejs af projektejeren (2026-11-09):**
- CVR-feltet bliver et valg: "registreret virksomhed" (CVR påkrævet) eller privatperson, der angiver CPR-nummeret ved hver udbetaling (skatteindberetningslovens § 4, projektejerens oplysning). CPR-nummeret krypteres og slettes, når udbetalingen er behandlet, og ses kun som bankoplysninger (projektejerens valg). En infoboks forklarer hvorfor og anbefaler at oprette en PMV, fordi det er gratis (ADR-104 pkt. 9).
- "Udfyld fra CVR-nummer" gennem cvrapi.dk (ADR-105).
- En kort guide i admin (ved CPR-nummeret i betalingsoplysningerne) til at indberette B-honoraret i eIndkomst uden regnskabsprogram. Skrevet med egne ord ud fra Skattestyrelsens sider (skat.dk og info.skat.dk, læst 2026-11-09), med links; Dinero bruges ikke (ADR-016), og deres vejledning er ikke kopieret. Fristens dag og om arbejdsgiverregistrering kræves alene for B-honorar, er ikke bekræftet og står derfor ikke som fakta.

- **42.1 Docs:** ✅ ADR-104 (med pkt. 9 om CPR), ADR-105, statusnote på ADR-062 (K09 og CVR-noten), SECURITY.md og denne fase.
- **42.2 Domæne:** ✅ indsend, bekræft, bed om rettelser og status (`billing_submission`, `billing_confirmed`); admins direkte gem tæller som bekræftelse; typen virksomhed/privatperson.
- **42.3 Spærren for første udbetaling:** ✅ `billing_details_required` ved anmodning og `billing_details_unconfirmed` ved gennemførsel (bank, PayPal og gavekort); besked i admins visning. CPR ved anmodningen for privatpersoner (`invalid_cpr`), krypteret og slettet ved behandlingen.
- **42.4 REST:** ✅ `GET`/`POST /me/billing-details` (POST blokeret under "Se som creator") og `GET /me/billing-details/cvr/{cvr}`.
- **42.5 Admin:** ✅ fanen "Stamdata" under "Forslag", status og type på creatorens side, CPR-nummeret i visningen af betalingsoplysninger.
- **42.6 Dashboard:** ✅ kortet "Stamdata til afregning" på Udbetalinger (virksomhed/privatperson, CPR-infoboks med PMV-anbefaling, "Udfyld fra CVR-nummer"), CPR-felt i anmodningen, besked øverst og afvisningstekster.
- **42.7 Notifikationer, audit og tekster:** ✅ tre notifikationer, tre audit-handlinger, danske oversættelser.
- **42.8 Tests:** ✅ unit (validering, CPR, CVR-opslag), integration (flowet, CPR krypteret og slettet) og Jest; faste lister (notifikationer, audit, "Se som creator").
- **42.9 Runtime-test på Local:** ✅ 2026-11-09 med testcreatoren MB26 Creator 01: anmodning uden stamdata afvist, udfyld med "Udfyld fra CVR-nummer" (live mod cvrapi.dk), bed om rettelser, ret og bekræft; ingen udbetaling gennemført. "Anmodningen venter" kunne ikke køres på Local (ingen creator uden bilag har saldo) og er dækket af integrationstesten. Fund: beskeden øverst vises ikke længere på selve Udbetalinger (rettet).

**Ændret efter testen på stg (projektejerens beslutning 2026-11-09, ADR-104 pkt. 11):** ingen admin-bekræftelse af stamdata: creatorens stamdata gælder straks, fanen "Stamdata" under "Forslag" er fjernet, og første udbetaling kræver kun udfyldte stamdata. En privatpersons CPR-nummer angives i stamdataformularen, gemmes krypteret (`billing_cpr`) og kopieres til hver udbetaling; anmodningen spørger ikke længere. To creator-notifikationer er fjernet (45 typer).

**Efter fase 42:** samlet review og release af fase 41 og 42 (det tidligere 41.8): uafhængigt review, CI, testpakke på stg og bump til 1.8.0 efter projektejerens OK. **Status 2026-11-09:** review ✅, bump til 1.8.0 ✅, testpakke på stg ✅, ingen bekræftelse og CPR i stamdata ✅ (`9d50bc0`), tagget `v1.8.0` på `9d50bc0` efter projektejerens OK; draft-release byte-identisk med testpakken (DEVELOPMENT.md "Release 1.8.0").

---

## Fase 43 – Twitch-login for kunder og rabat til Twitch-subscribers ✅ (plan godkendt 2026-11-10; ADR-106; Community Features punkt 3; udgivet i 2.0.0, tagget på c2f212c)

**Projektejerens valg (2026-11-10):** se "Community Features (MitCCMerch)", punkt 3, nedenfor. Tilføjet efter undersøgelsen:
- Creatoren betaler hele rabatten af sin fortjeneste på alle produkttyper, også almindelige andelsprodukter (en ny regnskabsregel).
- Kundekontoen husker kun Twitch-id og -navn. Ved et nyt besøg kræver tjekket ét klik.
- Creatorens kanal kendes, når creatoren forbinder Twitch (samme forbindelse som chatbotten; beskederne kan stadig være slået fra).
- Rabatten gives også oven i en tilbudspris.

**Trin:**
- **43.1 Docs:** ADR-106 ✅ (med statusnote på ADR-066) og SECURITY.md ✅ (`bcab345`). DATABASE.md, MODULES.md og `docs/features/twitch-sub-discount.md` skrives, når modulet er færdigt.
- **43.2 Regnskab:** ✅ (`bcab345`) creatoren betaler subscriber-rabatten på alle produkttyper. Migration 49 (`sub_discount`), rækkernes fortjeneste og udbetaling gemmes, og PHP og SQL læser de samme beløb. Unit-tests er grønne; integrationstestene køres i CI.
- **43.3 Twitch-login for kunder:** ✅ login og log ud fra kurv og checkout (`/shop/twitch/login` og `/logout`) via appens eksisterende callback. `state` er bundet til en cookie i browseren og til WordPress-brugeren. Tokenet ligger krypteret i WooCommerce-sessionen. Subscription-tjekket (`helix/subscriptions/user`) genbruges i 10 minutter i kurven, men spørger altid Twitch igen før ordren. Kontoen huskes på kundekontoen og slettes ved afinstallation.
- **43.4 Kurv og ordre:** ✅ et nyt modul `Community`. Creatorens indstillinger (creator-meta `twitch_sub_discount`, audit `twitch_sub_discount_changed`). Kuponen `merchboard-twitch-sub` tilføjes og fjernes automatisk; den regnes sidst og fylder kun op (bedste rabat vinder) og bliver ved siden af en creatorkode. Abonnementet tjekkes igen i klassisk checkout og blok-checkout. Ordren gemmer linjens rabat (inkl. moms) og kundens Twitch-konto. Admins genberegning bevarer rabatten. Den reserverede kode afvises som creatorkode og kampagnekode. Twitch-data kan eksporteres og slettes med WordPress' privacy-værktøjer. Selve kuponens forløb med rigtig WooCommerce testes i runtime-testen (43.9), fordi testmiljøet ikke har WooCommerce. Oprindelig plan: en automatisk rabat, hvor den bedste rabat vinder pr. linje. Abonnementet tjekkes igen før ordren, og ordren gemmer, hvilken Twitch-konto og tier der gav rabatten.
- **43.5 Creator-dashboard:** ✅ `GET`/`POST /me/community/twitch-sub-discount` (blokeret under "Se som creator"). Siden "Community Features → Twitch subscriber discount" har **kampagner** (projektejerens tilføjelse 2026-11-10, statusnote på ADR-106). Hver kampagne har navn, til/fra, procent pr. tier med "højst X %" ud fra den laveste fortjeneste-%, alle eller udvalgte produkter (produktvælger med søgning) og en valgfri periode. Derudover: gifted subs for alle kampagner og "Forbind Twitch", når kanalen mangler. Serveren afviser overlap og for høje procenter. Jest-, unit- og integrationstests. Oprindelig plan: menuen "Community Features" med siden "Twitch-subscriber-rabat" og en produktvælger.
- **43.6 Butiksvisning:** ✅ (lokalt; testes i 43.9) kortet vises i klassisk kurv og checkout og foran kurv- og checkout-blokkene. **Det vises kun, når kurven har creator-merchandise, hvor creatoren har en aktiv kampagne for produktet og forbundet Twitch** (projektejerens krav 2026-11-10). Ikke logget ind: "Log ind med Twitch" og den højeste procent, der tilbydes (for en husket konto "Tjek min subscription som …"). Logget ind: Twitch-navnet, om rabatten gælder, og "Log ud fra Twitch". Resultatet af et login vises én gang. WooCommerces egne notice-klasser bruges, så temaet styler kortet. Oprindelig plan: et kort i kurv og checkout, både klassisk og med blokke.
- **43.7 Visning i admin:** ✅ ordrehistorikken viser "Twitch subscriber discount X, paid from the profit" på rækken. Ordresiden viser kundens Twitch-konto og tier og procent pr. creator. Afregningsbilaget kræver ingen ændring: det lægger de gemte fortjenester og udbetalinger sammen, og de indeholder allerede rabatten. Oprindelig plan: ordrehistorik, afregningsbilag og ordresiden.
- **43.8 Tekster og faste lister:** ✅ alle nye tekster er oversat til dansk (`npm run i18n`). Faste lister er opdateret: audit, afinstallation (user meta og ordre-meta), "Se som creator", schema-version 49, `SchemaTest` og `PluginTest`. Dokumentation: DATABASE.md, MODULES.md og `docs/features/twitch-sub-discount.md`. CI-fejl rettet: modulet opretter først Twitch-tjenesterne på `init`, testene bruger gyldige Twitch-nøgler, og et subscription-svar gemt under kanal-id'et blev forkastet, fordi PHP gør tal-nøgler til heltal. De berørte integrationstests er grønne lokalt (47 tests).
- **43.9 Runtime-test:** projektejerens test på stg sammen med fase 44–46 (testpakken nederst under fase 46): rigtigt Twitch-login, subscription-tjek, rabat i kurven og ordre. Der bygges ingen testpakke til fase 43 alene.

---

## Fase 44 – Twitch-gifting ✅ (valg 2026-11-10; ADR-107; Community Features punkt 2; udgivet i 2.0.0, tagget på c2f212c)

Bygger på Twitch-login'et fra fase 43. Planlægges med egen ADR. **Testes sammen med fase 43** i én testpakke på stg (projektejerens beslutning 2026-11-10); derefter samlet review, CI og release.

**Projektejerens valg (2026-11-10), ud over valgene i "Community Features" pkt. 2:**
- **Køb:** knappen "Giv som gave i streamen" står på produktsiden og vises kun, når creatoren er live, har gifting slået til og ikke har sat gifting på pause. Gaven købes som en ordre for sig, uden andre varer. Alle creatorens produkter kan gives.
- **Pris:** køberen betaler den laveste variantpris plus 50 kr. i gave-fragt. Vinderen betaler forskellen, hvis den valgte variant eller fragten er dyrere.
- **Sen betaling:** er gaven betalt, efter streamen er slut, venter den til næste stream.
- **Indløsning:** vinderen logger ind med Twitch via linket i chatten. Vinderen får en gavekode, der kun gælder det vundne produkt (alle varianter) og dækker købsprisen plus 50 kr. fragt. Koden bruges i den normale checkout.
- **Ikke hentet:** vinderen har 24 timer. Derefter trækkes en ny vinder ved næste stream, højst 3 gange. Hentes gaven stadig ikke, får køberen selv koden.
- **Start af ventende lodtrækninger** (sene betalinger og omtrækninger): streameren starter dem selv, med `!gift start` i chatten (creator eller mods) eller med knappen "Start ventende gaver" i MitCCMerch. Botten kører gaverne én ad gangen.
- **Pause:** creator og mods skriver `!gift pause` og `!gift resume`, og der er også en knap i MitCCMerch. Under pause kan der ikke købes gaver, og der startes ingen lodtrækning; ventende gaver venter.
- **Ellers kører alt automatisk:** annoncering, `!enter`-vindue, lodtrækning og annoncering af vinderen. Vinduet er 60 sekunder som standard, og creatoren kan vælge 20–180 sekunder.
- **Chat-tekster:** faste tekster. Creatoren vælger dansk eller engelsk.
- **Fortjeneste:** creatoren får fortjeneste af køberens gave-ordre. På vinderens ordre giver kun det, vinderen selv betaler (en difference), fortjeneste; den del, gavekoden dækker, giver ingen.
- **Refundering:** køberens gave-ordre kan ikke refunderes, når der er trukket en vinder.
- **Beskeder:**
  - creatoren i klokken, når en gave er købt, og når den er hentet;
  - køberen på e-mail, når vinderen er trukket, når gaven er hentet, og når koden går tilbage til køberen;
  - admin, når en gave er gået tilbage til køberen.
**Trin (ADR-107):**
- **44.1 Docs:** ✅ ADR-107.
- **44.2 Data:** ✅ migration 50 (`merchboard_gifts`), gave-repository og creatorens indstillinger (`twitch_gifting`).
- **44.3 Twitch:** ✅ om creatoren er live (`helix/streams`) og chatbeskeder fra webhooken videre til gifting, med badges.
- **44.4 Køb:** ✅ (3675573) knappen på produktsiden, gave-kurven (ét produkt, laveste variantpris, 50 kr. gave-fragt), køberens navn eller anonym og gaven oprettet ved betaling.
- **44.5 Lodtrækning:** ✅ (3675573) annoncering, `!enter`-vindue, trækning og vinder i chatten, `!gift start/pause/resume`, frist på 24 timer og højst 3 omtrækninger, derefter til køberen.
- **44.6 Indløsning:** ✅ (3675573) siden med Twitch-login, gavekoden (produkt plus op til 50 kr. fragt) og fortjeneste kun af det, vinderen betaler. Vinderen kan åbne linket igen og se koden. E-mails til køberen kommer i 44.8.
- **44.7 Creator-dashboard:** ✅ (c173506) siden "Twitch gifting" (til/fra, pause, vindue, sprog, "Start ventende gaver" og liste over gaver).
- **44.8 Admin, beskeder, privacy, tekster og tests:** ✅ (296a01e, c030ade, ab770f1) ordresiden, advarsel ved refundering, notifikationer, privacy, afinstallation, danske tekster og faste lister.
- **44.8a Testtilstand for gifting:** ✅ (a0cf2bc, docs 58df824) projektejerens ønske 2026-11-11: en administrator kan pr. creator lade creatoren regnes som live, så gaver kan testes uden en stream (ADR-107 statusnote).
- **44.8b Chat og gaveside:** ✅ (2cb4915, docs 192bad0) projektejerens ønsker 2026-11-11: botten bekræfter `!enter` (samlet besked højst hvert 10. sekund, også "Allerede med", kan slås fra), "Tilmeldingen er lukket" og vinderen 10 sekunder senere, og vinderens link åbner en gaveside med "Log ind med Twitch" (ADR-107 statusnote).
- **44.8c Påmindelser og links:** ✅ (0cc48a1 og commits efter) projektejerens ønsker 2026-11-11: botten minder chatten om `!enter` ved halvdelen og en fjerdedel af tiden og 10 sekunder før tilmeldingen lukker, over 75 sekunder også ved tre fjerdedele; et "ur" holder påmindelser, lukning og vinder til tiden i en stille chat (på stg kom de først efter vinduet, fordi jobbene højst kører én gang i minuttet); gifting-siden siger, at botten skal undtages, hvis kanalen fjerner links, og bot-teksterne siger, at gifting og subscriber-rabat kræver vores bot (ADR-107 statusnote).
- **44.9 Review, CI og testpakke 2.0.0** for fase 43 og 44 på stg. ✅ Review ✅ (fund rettet i 43a0fc7, c71c745, 76ac116), bump til 2.0.0 ✅ (a3d498b), testpakke på stg ✅ 2026-11-11 (ZIP SHA-256 `db7bc7d1…`, schema-version 50, ingen PHP-fejl); ny testpakke med testtilstanden, bekræftelserne og gavesiden på stg ✅ 2026-11-11 (bygget fra 192bad0, ZIP SHA-256 `19a92340…`); rettelse: "Tilmeldingen er lukket" gentog sig uden objektcache (28a464c), ny testpakke på stg ✅ 2026-11-11 (ZIP SHA-256 `3b7d8c31…`). Den aktuelle testpakke med fase 45 og 46 står under fase 46. Tagget `v2.0.0` på c2f212c 2026-11-11; draft-releasen oprettet manuelt 2026-11-15, da workflowet hang (ZIP SHA-256 `4d22b1a7…`, se DEVELOPMENT.md "Release 2.0.0"). ✅

- **Efter fase 44** ✅ review, rettelser, grøn CI, testpakke for fase 43 og 44 og upload til stg. Projektejeren tester, og tag og release sker først efter projektejerens OK. **Versionen bliver 2.0.0.**

---

## Fase 45 – Globale community-knapper og fælles Twitch-kort ✅ (plan godkendt 2026-11-11; ADR-108)

Projektejerens ønske efter testen af 2.0.0 på stg: en global til/fra-knap pr. community feature under Indstillinger, og på hver feature-side kan creatoren slå featuren til og fra og forbinde Twitch. Siden skal sige, at forbindelsen deles af alle community features og af alert-chatbotten.

**Projektejerens valg 2026-11-11:**
- Knapperne ligger i en ny fane Indstillinger → Community og er slået fra som standard.
- Gifting slået fra globalt er en pause: ventende gaver bliver liggende, og vindere kan stadig hente gaven.
- Twitch-forbindelsen fjernes kun på Alerts → Chatbot.

- **45.1 Docs:** ✅ (ea2c080) ADR-108 og ROADMAP.
- **45.2 Indstillinger:** ✅ (6585dd1) de to nøgler, service med audit og fanen Community.
- **45.3 Gating:** ✅ (6585dd1) siderne, REST, kurv og checkout, gaveknappen og nye vinduer.
- **45.4 Creator:** ✅ (6585dd1) subrabattens samlede til/fra, det fælles Twitch-kort, tilbage til siden efter forbindelsen og noten på chatbottens Twitch-kort.
- **45.5 Tekster, tests og docs.** ✅ (6585dd1; docs i commit efter)

---

## Fase 46 – Alertdesignerens layouts: én boks eller frit ✅ (plan godkendt 2026-11-11; ADR-109 med statusnoter)

Projektejerens ønske 2026-11-11: lærredet i alertdesigneren skal være hele alertboksen, og layoutet skal kun bestemme, hvor billedet sidder. Efter testen på stg blev det samme dag til (46.5–46.7):
- **Lærredet** viser altid hele skærmen (1920 × 1080) og er højst 800 px bredt.
- **Fem layouts:** billedet øverst, til venstre, til højre eller som baggrund, hvor billede og tekst er én boks uden ekstra rammer, og Frit, hvor de er hver deres boks uden ramme udenom.
- **Tekst rundt om billedet** kræver Frit.

**Den første plan (afløst af 46.5–46.6):** editoren viste kun boksen, layoutet placerede kun billedet, teksterne kunne altid flyttes frit, og et minikort placerede boksen på skærmen.

- **46.1 Model og overlay:** ✅ (c167a68) nye `layout_mode`-værdier, billedets placering, og de gamle layouts vises uændret.
- **46.2 Editor:** ✅ (c167a68) scenen er boksen, minikort og layoutvælger.
- **46.3 Gamle designs:** ✅ (c167a68) omregnes i editoren ved åbning.
- **46.4 Tekster, tests og docs.** ✅ (c167a68; docs i commit efter). Runtime-test 2026-11-11 i den lokale Playground (Local kørte ikke): fanen Community og community-siderne med Twitch-kortet. Fund rettet i c167a68: editoren blev stående på "Gemmer…", når der intet var at gemme.
- **46.5 Lærredet tilbage til hele skærmen:** ✅ (c94e8a6) projektejerens svar 2026-11-11 ("Lærredet skal altid være 1920x1080 og fylde mindre på skærmen"): lærredet viser igen hele skærmen med boksen og er højst 800 px bredt; minikortet er fjernet (ADR-109 statusnote). Layoutet for billedet og omregningen af gamle layouts bliver.
- **46.6 Én boks eller frit:** ✅ (62b9d36) projektejerens ønske 2026-11-11 (rammen om alerten er forstyrrende): de fire første layouts gør billede og tekst til én boks uden rammer om elementerne, og Frit viser kun elementernes egne bokse; alertboksen følger dem. Gamle layoutnavne læses som de nye (ADR-109 statusnote). Runtime-testet i Playground: et gammelt "ved siden af"-design vises som én boks til venstre, og skift til Frit og tilbage beholder elementernes plads.
- **46.7 Tekst rundt om billedet:** ✅ (ae1d12e) projektejerens ønske 2026-11-11: "Rundt om billedet" skifter automatisk til Frit, og de andre layouts er utilgængelige med en besked, mens den er slået til. Runtime-testet i Playground.

- **Efter fase 45 og 46:** review, grøn CI og ny testpakke 2.0.0 på stg. Testpakke på stg ✅ 2026-11-11 (bygget fra 6b7e207, ZIP SHA-256 `290b5731…`). Projektejeren slår knapperne til under Indstillinger → Community og tester. Tag efter projektejerens OK.

---

## Fase 47 – Giveaway-links ✅ (plan godkendt 2026-11-11; ADR-110; Community Features punkt 1; udgivet i 2.1.0, tagget på 5504fa2; se [features/giveaways.md](features/giveaways.md))

Projektejerens ønske 2026-11-11: creatoren skal selv kunne give merch væk til seere, enten med vores bot i chatten eller med sit eget giveaway-system, hvor creatoren selv sender en kode til vinderen.

**Projektejerens valg 2026-11-11:**
- Gevinsten er et bestemt produkt; vinderen vælger størrelse og farve. Gavekort med beløb er fravalgt.
- Creatoren betaler virksomhedens del (grundprisen) plus 50 kr. fragt.
- Betalingen trækkes fra saldoen, når den dækker: beløbet reserveres ved oprettelsen og trækkes, når koden bruges. Ellers betaler creatoren i webshoppen via et redirect fra MitCCMerch, med grundprisen + 50 kr. automatisk.
- Koden gælder i 30 dage.
- Bot-tilstanden startes af creatoren i MitCCMerch.
- Eget giveaway-system: et link med en "Indløs"-knap uden Twitch-login (projektejerens præcisering 2026-11-11).
- En creators giveaway må aldrig forveksles med et køb fra community'et via Twitch gifting (projektejerens krav 2026-11-11, ADR-110 pkt. 10).

- **47.1 Docs:** ✅ (d8991f2) ADR-110 og ROADMAP.
- **47.2 Data:** ✅ (fa199ba) migration 51: `merchboard_giveaways`, gaver uden ordre (`giveaway_id`) og `giveaway_id` på payout-adjustments.
- **47.3 Pris og saldo:** ✅ (fa199ba) grundpris + 50 kr. fragt, reservation (`held`) og træk ved brug (`GIV-…`).
- **47.4 Webshop:** ✅ (fa199ba) redirect, kurv til grundprisen med egen fragtrate, ingen fortjeneste (creator-betalt rabat) og ingen alert.
- **47.5 Koder:** ✅ (fa199ba) gave-kuponen med 30 dages udløb; brug udløser trækket.
- **47.6 Bot-tilstand:** ✅ (fa199ba) "Start i chatten", lodtrækning og link til creatoren efter 3 forsøg.
- **47.7 MitCCMerch:** ✅ (fa199ba) siden Community Features → Giveaways og "Reserveret til giveaways" under Udbetalinger.
- **47.8 Admin og resten:** ✅ (fa199ba) global knap, ordreside, afregningsbilag, klokken, impersonation, oprydning og danske tekster.
- **47.9 Test og levering:** unit, integration og Jest er skrevet (fa199ba); runtime-test i Playground 2026-11-11 med to rettelser (a603f20); CI grøn (a48208c); bump til 2.1.0 ✅ (6fa60ee); testpakke på stg ✅; projektejerens ønsker 2026-11-12 (kassen i ny fane, gave- og giveaway-ordrer gennemføres automatisk) ✅ (9f6ec52). Tagget `v2.1.0` på 5504fa2 2026-11-12 (draft-ZIP SHA-256 26ff1035…). ✅

---

## Version 2.1.0 ✅ (tagget 2026-11-12 på 5504fa2)

Bliver 2.1.0, fordi fase 47 (giveaway-links) kommer med.

- **Gaveknappen:** ✅ (7c28f57) projektejerens ønske 2026-11-11: "Giv som gave på streamen" i stedet for "Giv som gave i streamen".
- **Navnene uden bindestreger:** ✅ (886ea7d) projektejerens ønske 2026-11-11: "Twitch subscriber rabat" og "Twitch gifting" i de danske tekster (før "Twitch-subscriber-rabat" og "Twitch-gifting").

---

## Version 2.1.1 ✅ (tagget 2026-11-12 på 555ae87)

- **Linknavnet i community-links:** ✅ projektejerens ønske 2026-11-12: admin vælger navnet i de offentlige links fra gifting og giveaways (og senere links af samme slags) under Indstillinger → Community. Gamle links virker fortsat (f844980). Testpakke på stg ✅; tagget `v2.1.1` på 555ae87 (draft-ZIP SHA-256 c194694f…). ✅

---

## Fase 48 – Community features i shoppen: ny gave-boks, flere gaver pr. køb og moderne Twitch-login ✅ (planlagt 2026-11-12; godkendt 2026-11-15; version 2.2.0 sammen med fase 49 og 50; ADR-111)

Projektejerens ønsker 2026-11-12, med Fourthwall som forbillede:
- **Gave-boksen på produktsiden:** et kort med overskrift, Twitch-ikon med et rødt LIVE-mærke, der pulserer, "<creator> er live på Twitch" (link til kanalen), en antalsvælger og en stor knap. Valgt: **flere gaver pr. køb**.
- **Twitch subscriber rabatten på produktsiden:** en linje under prisen med rabatten pr. tier, fx "15 % rabat for Tier 3 Twitch subs, 10 % for Tier 2 og 5 % for Tier 1", og at den trækkes automatisk i kurven efter Twitch-login.
- **Login-delen i kurv og kasse** skal være meget mere moderne: lige over produkterne i kurven og lige over "Faktureringsoplysninger" i kassen. Udgangspunkt: live-siderne https://ccmerch.dk/kurv/ (egen Elementor-widget `ccmerch_kurv` omkring den klassiske kurv) og https://ccmerch.dk/kasse/ (klassisk kasse).

**Planlagte beslutninger (ADR-111; bygger på ADR-106 og ADR-107):**
1. **Flere gaver pr. køb:**
   - Antal 1–10. Hver enhed er sin egen gave med lodtrækning, vinder, kode og frist, trukket én ad gangen.
   - Fragt 50 kr. pr. gave, og prisen pr. gave er linjens beløb delt med antallet.
   - "(gave 2 af 3)" i chatten og i køberens mails. Creatorens klokke kommer én gang pr. køb med antal.
   - En annulleret eller refunderet ordre annullerer kun gaver uden vinder.
2. **Gave-boksen:**
   - Skabelonen `templates/community/gift-box.php` i Twitch-lilla.
   - LIVE-mærket pulserer med CSS og står stille ved "reducer bevægelse". Ingen JavaScript.
   - Vises kun, når gifting er åben, og creatoren er live (uændret).
3. **Rabatlinjen** (`TwitchSubProductNote`) vises kun med en aktiv kampagne og nævner kun de tiers, der har rabat.
4. **Det moderne Twitch-kort** (`templates/community/twitch-card.php`) erstatter WooCommerce-notitsen og har samme logik og links:
   - ikke logget ind: tier-chips og en stor lilla knap med Twitch-logo;
   - logget ind: avatar med forbogstav, "Logget ind som …", en status-pille og "Log ud".
   - Placering:
     - klassisk: `woocommerce_before_cart_table` og `woocommerce_checkout_before_customer_details`;
     - blok-kurv og blok-kasse: over blokken;
     - reserve: shortcoden `[merchboard_twitch_card]` til Elementor.
   - Kortet passer til live-kurvens udseende (`ccm-cart`).
5. **Data:** migration 52 fjerner `UNIQUE(order_id)` på `merchboard_gifts` og tilføjer `order_unit` med `UNIQUE(order_id, order_unit)`. Eksisterende gaver får 1 og virker uændret.

**Trin:**
- **48.1 Docs:** ✅ ADR-111, statusnoter på ADR-106 og ADR-107.
- **48.2 Data:** ✅ `2e1ef86` migration 52 og gaverne pr. enhed i `GiftRepository`.
- **48.3 Køb af flere gaver:** ✅ `2e1ef86` `GiftPurchase`: antal, grænser i kurven, fragt × antal, én gave pr. enhed og annullering.
- **48.4 Lodtrækning, tekster og notifikationer:** ✅ `2e1ef86` "(gave n af N)", "købt" én gang med antal, ordresiden og privacy.
- **48.5 Gave-boksen.** ✅ `2e1ef86`, LIVE-mærket rettet i `f311b44`.
- **48.6 Rabatlinjen på produktsiden.** ✅ `2e1ef86`; i `f311b44` flyttet ud af pris-HTML'en til efter prisen (skabelon, prisblok og shortcode), fordi blok-temaet forudindlæser pris-HTML'en i Store API-data.
- **48.7 Det moderne Twitch-kort** og de nye placeringer. ✅ `2e1ef86`; i `f311b44` intet kort i en gavekurv.
- **48.8 Test og levering:**
  - ✅ tests, danske tekster og docs;
  - ✅ runtime i Playground (2026-11-15) med skærmbilleder: gave-boksen (desktop og mobil), 3 gaver giver fragt 150 kr., rabatlinjen, kortet i kurv og kasse ikke logget ind og logget ind (tier 3, rabat 15 % trukket), mørkt tema og mobil;
  - ✅ bump til 2.2.0 og testpakke på stg 2026-11-15 (2.2.0 rummer fase 48, 49 og 50, projektejerens beslutning 2026-11-15; fase 51 kom med samme dag).
  - ✅ tagget `v2.2.0` på `78047e4` 2026-11-16 efter projektejerens OK. Draft-releasen er byte-identisk med testpakken (SHA-256 `3bdfeb5f…7b43`), og projektejeren udgiver den.

---

## Fase 49 – Twitch Extension med creatorens produkter ✅ (idé 2026-11-15; afklaret og godkendt 2026-11-15: panel uden butikslink; version 2.2.0 sammen med fase 48 og 50; ADR-112)

Projektejerens ønske 2026-11-15: creatoren kan vise sine produkter på sin Twitch-kanal med en **rigtig Twitch Extension**. Den skal ligne de extensions, projektejeren pegede på:
- `z66yiq0j4rnq7fw907vhjl7nzazcr3` ("Design By Hümans Merch Store");
- `6742zeipjd2nnxziiagrg4iqk8tvr1`;
- `0btmbqa5tm2pyr0f59td8vk1unwxl6`.

Siderne kræver Twitch-login og kunne ikke læses udefra. Valgt frem for statiske panel-billeder.

**Fakta fra Twitchs udviklerdokumentation (læst 2026-11-15):**
- **Oprettelse:** en extension oprettes i Twitchs udviklerkonsol (dev.twitch.tv/console/extensions) af den Twitch-konto, der skal eje den. Det skal projektejeren selv gøre; AI-agenter logger aldrig ind på Twitch.
- **Filer:** frontend-filerne (HTML, JS, CSS) uploades som ZIP og hostes af Twitch. Hver HTML-fil indlæser Twitchs Extension Helper først.
- **Data udefra:** billeder og data må kun hentes fra domæner på konsollens allowlists (fx `ccmerch.dk`). Alle URL'er skal opgives ved indsendelse.
- **Godkendelse:** extensionen gennemgås manuelt af Twitch. Det kræver ikon, skærmbilleder, en testkanal, en gennemgangsguide og en ændringslog. Varigheden er ikke oplyst.
- **⚠️ Handel:**
  - Twitchs regler 4.6.3 og "Commerce in Extensions" forbyder links fra en extension til sider, hvis hovedformål er at sælge varer (undtagen Twitch og Amazon).
  - Betaling eller køb inde i extensionen afvises.
  - Merch-extensions findes alligevel, fx Design By Hümans. Hvordan de er godkendt (særaftale, partnerprogram, ældre regler eller en anden linkform), er ikke afklaret.

**Beslutning (ADR-112, projektejeren 2026-11-15):** ét panel for hele shoppen, der viser creatorens produkter med billede og navn, **uden pris, link eller køb**. Shoppen linkes fra et almindeligt Twitch-panel. Kun panel, ingen komponent over videoen.

**Trin:**
- **49.1 Afklaring:** ✅ Twitchs regler læst 2026-11-15 (4.6.3, "Commerce in Extensions", forum-svar, gennemgang 8–14 dage, afslag er endeligt). Projektejeren valgte udstilling uden link og kun panel. ADR-112.
- *Oprindelig plan for 49.1:*
  - Hvordan de tre eksisterende merch-extensions er bygget og godkendt: projektejeren kigger på dem logget ind (eller sender skærmbilleder) og eventuelt spørger Twitch.
  - Om et link til ccmerch.dk kan godkendes, og i hvilken form (fx "se produktet" frem for "køb").
  - Hvilke typer der ønskes: panel under streamen, komponent over videoen, mobil.
  - Afklaringen ender i ADR-112. Viser den, at et butikslink ikke kan godkendes, besluttes alternativet sammen med projektejeren (fx panel-billeder).
- **49.2 Twitch-opsætning (projektejeren):**
  - Opret extensionen i udviklerkonsollen.
  - Sæt allowlists (`ccmerch.dk`) og en testkanal.
  - Angiv EULA/terms of service-URL og privatlivspolitik-URL: `https://ccmerch.dk/?merchboard_extension=terms` og `…=privacy` (✅ vises af pluginet, projektejerens ønske 2026-11-15; teksterne læses igennem af projektejeren).
  - Extensionens hemmelighed lægges i `wp-config.php` eller en krypteret indstilling, aldrig i repoet.
- **49.3 Backend i pluginet:** ✅ `5c7a799` (no-store-svar `50205c9`)
  - Et offentligt REST-endpoint med creatorens udgivne produkter for en Twitch-kanal: navn og billede (ADR-112: ingen pris og intet link).
  - Admin: global knap, Client ID, hemmelighed (krypteret eller `MERCHBOARD_TWITCH_EXTENSION_SECRET`) og installationslink.
  - Kanalen kobles til creatoren via chatbot-forbindelsen (`broadcaster_id`).
  - Endpointet kræver extensionens JWT, er cachet og rate-limited, og viser aldrig leverandørnavne.
- **49.4 Frontend:** ✅ `5c7a799` (helt mørkt tema `50205c9`, pillen `d26d212`)
  - Et lille panel (og eventuelt en video-komponent) som eget build-target i repoet.
  - Produktgitter, Twitchs lyse/mørke tema og dansk/engelsk.
  - En ZIP til upload hos Twitch: `npm run twitch-extension -- --site <url>`.
- **49.5 MitCCMerch:** ✅ `5c7a799`, pillen med creatorens tekst (fx "Skriv !merch i chatten", projektejerens ønske 2026-11-15) `d26d212`. Siden Community Features → Twitch Extension med en guide til at aktivere extensionen på kanalen og lægge et almindeligt panel med link til shoppen, valg af produkter og rækkefølge, og en forhåndsvisning.
- **49.6 Test og indsendelse:** tests ✅ og runtime i Playground ✅ (2026-11-15: endpointet med gyldigt, forkert og udløbet token og CORS, panelet i lyst og mørkt tema og på dansk og engelsk med en stand-in for Twitchs helper, admin-felterne og MitCCMerch-siden). Tilbage: Twitch-delen nedenfor (kræver 49.2).
  - Lokal test via Twitchs "Local Test" og "Hosted Test" på testkanalen.
  - Skærmbilleder, gennemgangsguide og indsendelse til Twitch.
  - Pluginets del udgives i 2.2.0 (sammen med fase 48 og 50). Extensionen kan bruges af alle creators, når Twitch har godkendt den.

---

## Fase 50 – Reklame-overlay med creatorens produkter og !merch-kommando ✅ (ønske 2026-11-15; afklaret, godkendt og bygget 2026-11-15; version 2.2.0 sammen med fase 48 og 49; ADR-113)

**Projektejerens ønske 2026-11-15:**
- **Reklame-overlay til streamen:** creatoren designer et overlay, der viser **flere af sine produkter** og eventuelt en **tekstboks eller pille** med en kommando, fx `!merch`.
- **Designvalg:** flere designs at vælge imellem.
- **Hyppighed:** creatoren vælger, hvor ofte overlayet vises og hvor længe, så det ikke står på skærmen hele tiden.
- **Animationer:** creatoren vælger, hvilke animationer der bruges.
- **Moderne design.** Produktbillederne skal være **uden baggrund**.
- **`!merch` i chatbotten:** creatoren kan slå kommandoen til. Botten svarer med et link til creatorens kollektion i shoppen, med en tekst creatoren selv tilpasser.

**Det, der findes i forvejen (genbruges):**
- **Alert-overlayet (fase 25):** en OBS browser source pr. creator (`OverlayPage`, `OverlayFeed`), overlay-designeren i MitCCMerch og animationerne i `assets/src/overlay`.
- **Chatbotten (ADR-066):** Twitch, Kick og YouTube, og den forstår allerede kommandoer (`!gift`, `!enter`).
- **Creatorens produkter:** `CreatorProducts` og produktvælgeren fra fase 43/49.

**Åbne spørgsmål til afklaringen (50.1):**
- **Billeder uden baggrund:** hvor kommer de fra?
  - Produktdesignerens printfil (motivet alene, allerede gennemsigtig PNG)?
  - Et særskilt billede, creatoren eller admin uploader?
  - Automatisk fjernelse af baggrunden i browseren (kræver en model, der kører lokalt, ingen ekstern tjeneste uden ADR)?
  - Mockups fra leverandørerne har typisk baggrund.
- **Overlay-URL:** et eget overlay (egen browser source) eller en del af alert-overlayet? Hvordan skal reklamen og alerts dele skærmen, når begge vises?
- **`!merch` på platformene:** gælder den Twitch, Kick og YouTube? Hvilken cooldown skal den have? Svarer den kun, når creatoren er live?
  - Kanaler, der blokerer links i chatten, kræver, at botten er moderator (som ved gifting).
- **Kollektionslinket:** hvilken side er "creatorens kollektion" (creatorens kategori- eller butiksside)?
- **Visning på skærmen:** produkter skifter én ad gangen eller vises flere samtidig, og antallet af designs i første version.
- **Version:** ✅ afklaret 2026-11-15: fase 50 kommer med i 2.2.0 sammen med fase 48 og 49 (projektejerens beslutning). 2.2.0 bumpes og tagges først, når fase 50 er færdig.

**Beslutninger (ADR-113, projektejeren 2026-11-15):**
- **Billeder:** automatisk fjernelse af ensfarvet baggrund i browseren og creatorens egen upload, som går forud.
- **OBS:** egen browser source.
- **`!merch`:** Twitch og Kick, på chatbot-siden.
- **Designs:** Spotlight, Hylde, Karrusel, Kort i hjørnet og "Tre i front" (de yderste produkter står på skrå, med pillen under).
- **Hyppighed og animation:** hvert 1.–60. minut i 5–60 sekunder, og ind- og ud-animation.
- **Kollektionslinket:** creatorens kategoriside, ellers shoppen.

**Trin:**
- **50.1 Afklaring og ADR-113:** ✅ 2026-11-15.
- **50.2 Data og backend:** ✅ `dd63afe`
  - creator-meta `merch_ad` og `merch_command` med validering og audit;
  - overlay-id og fornyelse;
  - uploads af billeder uden baggrund;
  - global knap `community_merch_ad_enabled`;
  - REST `/me/community/merch-ad` og `/me/alerts/chatbot/merch-command`.
- **50.3 Overlayet:** ✅ `dd63afe` siden til OBS (streng CSP), opdateringskaldet, de fem designs, timing, animationer og "Vis nu" (eget build-target).
- **50.4 MitCCMerch:** ✅ `dd63afe` siden Community Features → Merch-reklame med design, produkter (automatisk fritlægning og upload), pille, farver, hyppighed, animationer, live-forhåndsvisning og OBS-linket.
- **50.5 `!merch`:** ✅ `dd63afe`
  - Kick-chatbeskeder som action;
  - kommandoen på Twitch og Kick med cooldown og kollektionslink;
  - kortet på Alerts → Chatbot.
- **50.6 Test og levering:** ✅ tests, danske tekster og docs; runtime i Playground 2026-11-15:
  - automatisk fritlægning af produkter med hvid baggrund;
  - alle fem designs og lyst kort;
  - statuskald, 404 og CSP;
  - forhåndsvisningen (dashboardets CSP fik `frame-src 'self'`);
  - `!merch`-kortet.
  - Rettet undervejs: billeder, der dækkede navnet, karrusellens bredde, forhåndsvisning af en slået-fra reklame.
  - `!merch` på rigtige Twitch- og Kick-kanaler testes på stg sammen med 2.2.0-testpakken.
- **50.7 Ønsker efter testen på stg 2026-11-15:** ✅
  - designet "Stak": ét produkt centreret forrest og to bagved, drejet og delvist skjult (`007491b`);
  - på alle designs: pillen kan ligge over produktbilledet i den nederste tredjedel, pillens størrelse kan vælges, og produktnavnene kan slås fra; "Stak" har en skyder for, hvor spredt produkterne ligger (`f3c3854`);
  - karrusellen gentager produkterne, så den kører uden tomme pladser (`f3c3854`);
  - OBS-linkets navn vælges under Indstillinger → Community (standard `merch_ad`); tidligere navne virker fortsat (`f3c3854`);
  - "Vis nu" viser reklamen, også mens den er slået fra, og dashboardet siger, at browser source er gennemsigtig mellem visningerne (`f3c3854`).
- **50.8 Glød og gradient (projektejerens ønske 2026-11-16):** ✅ creatoren slår glød i accentfarven (produkter og pille) og pillens gradient til og fra. Begge er til som standard, så eksisterende reklamer er uændrede.

---

## Fase 51 – Produktbilleder uden baggrund fra produktdesigneren (PNG) ✅ (ønske og godkendelse 2026-11-15; version 2.2.0 sammen med fase 48–50; ADR-114)

**Projektejerens ønske 2026-11-15:**
- Alle produktbilleder fra designeren skal være PNG uden baggrund, kun produktet, fordi det ikke går at fjerne baggrunde bagefter.
- En admin-side skal vise gammel og ny mockup på de godkendte produkter.
- De nye billeder bruges i reklamen og Twitch-panelet og erstatter shoppens billeder, når admin har godkendt dem.
- Nye produkter fremover får PNG uden baggrund.

**Trin:**
- **51.1 ADR-114 og plan.** ✅
- **51.2 Silhuet-laget:** ✅ `4cf006a`
  - et valgfrit lag `silhouette` på skabelonens sider (admin-formular, PSD-lag `mb_silhouette`, typer);
  - "Lav den ud fra baggrunden" laver silhuetten i browseren fra et ensfarvet baggrundsfoto.
- **51.3 Tegning uden baggrund:** ✅ `4cf006a` `composeMockup` uden hvidt underlag, klippet til silhuetten (eller farvemasken), som PNG. Nye indsendelser sender PNG for sider med et omrids.
- **51.4 Admin-fanen "Billeder uden baggrund":** ✅ `4cf006a` (en fane på Forslag, efter projektejerens regel om godkendelser 2026-11-02)
  - de godkendte produkter med shoppens billede og det nye side om side;
  - "Lav billeder" pr. produkt og for alle (admins browser tegner ud fra de gemte printfiler);
  - "Godkend og brug i shoppen" (erstatter produktets, galleriets og variationernes billeder på deres pladser), "Kassér" og "Fortryd".
- **51.5 Reklamen** bruger designerens billeder uden baggrund (`_merchboard_transparent`) direkte uden ny fritlægning. ✅ `4cf006a` Twitch-panelet viser shoppens billede, så det får PNG'en, når den er godkendt; panelets ZIP hos Twitch er uændret.
- **51.7 Projektejerens præcisering 2026-11-15:** ✅
  - skabelonernes billeder er allerede PNG uden baggrund, så sidens eget PNG-foto er omridset automatisk;
  - én knap, "Brug billeder uden baggrund på alle produkter", laver billederne og sætter dem i shoppen med det samme (fortryd pr. produkt);
  - Printful bedes om PNG (katalogimport og produktbilleder), og PNG-skabeloner foretrækkes.
  - Gelato, Prodigi og Printify har intet formatvalg i de kald, vi bruger.
- **51.8 PSD-scener uden baggrund (projektejerens ønske 2026-11-15):** ✅ fx kopperne, hvis PSD har gennemsigtig baggrund.
  - **Hvorfor:** de blev tegnet på et hvidt dokument og gemt som JPG.
  - **Nu:** de tegnes uden det hvide dokument, hvor PSD'ens egne billeder ikke dækker, og gemmes som PNG. Kanterne beholder deres egen farve uden hvidt.
  - **Uden gennemsigtighed:** en PSD med baggrund forbliver JPG.
  - **Hvor:** nye designs og den automatiske kørsel på Forslag → "Billeder uden baggrund".
- **51.9 Gamle billeder på hvidt (projektejerens ønske 2026-11-15):** ✅ fx kopper fra PSD-skabeloner, hvis foto står på hvidt, viste "Ingen side har et omrids".
  - **Nyt:** "Fjern den hvide baggrund og lav billeder" fjerner den ensfarvede baggrund fra skabelonens foto i browseren og gemmer resultatet som sidens silhuet (uden ny version af basisproduktet). Derefter laves billederne uden baggrund.
  - **Automatisk:** "Brug billeder uden baggrund på alle produkter" gør det samme for alle.
  - **Baggrund, der ikke er ensfarvet:** upload en PNG uden baggrund (fx eksporteret fra PSD'en) direkte i produktets række eller som silhuet på basisproduktet.
  - **Fejl vises (projektejerens test 2026-11-15: kopperne mislykkedes uden fejlkode):** hvert trin viser grunden med en kode (fx `file_too_large`, `not_plain`, `http_500`). Siden genindlæses kun, når alt lykkedes. Browseren tjekker uploadgrænsen, før den sender, og en upload, PHP har droppet (over `post_max_size`), svarer `file_too_large`.
- **51.10 Kopperne fra PSD-scener (projektejerens test på stg 2026-11-15: "Billedet har ikke skabelonens størrelse (base_layer_size)"):** ✅
  - **Størrelse:** en PSD-scenes billede har scenens egen størrelse, ikke skabelonlagenes; serveren tjekker nu `BaseView::mockup_size()`.
  - **Som PSD-eksport uden baggrund:** PSD'ens baggrundslag (navnet "Background"/"Baggrund", eller ét dækkende, ensfarvet bundlag) bliver ved importen et trin for sig, markeret `background`, og udelades i billedet uden baggrund. Det svarer til at skjule laget og eksportere.
  - **Allerede importerede scener** (baggrunden smeltet sammen med produktet): dækker det første billede hele scenen, fjernes dets ensfarvede baggrund ved tegningen. Det kræver ingen ny import.
- **51.11 Reklamen uden eget valg af baggrund (projektejerens ønske 2026-11-16):** ✅
  - **Fjernet:** creatorens valg på billederne: den automatiske fritlægning, "Upload PNG" og "Brug shoppens billede". Produkterne er uden baggrund nu.
  - **Reklamen:** bruger shoppens billede; et billede uden baggrund står frit, andre ligger i en flise.
  - **Server:** `…/cutouts`-ruterne og indstillingen `cutouts` er fjernet.
  - **Gamle filer:** filer fra testene ryddes op, når creatoren slettes, og ved afinstallation.
- **51.12 Leverandørfotos uden baggrund (projektejerens ønske 2026-11-16):** ✅
  - **Hvad:** fotos fra Printful, Gelato og Prodigi, der stadig har baggrund, kommer med på Forslag → "Billeder uden baggrund".
  - **Hvordan:** browseren fjerner den ensfarvede baggrund fra selve fotoet (PNG i fotoets størrelse).
  - **Derefter:** Godkend, Fortryd og "Brug billeder uden baggrund på alle produkter" virker som for de andre.
  - **Nye leverandørprodukter:** Printful bedes allerede om PNG; har et foto alligevel baggrund, står det på siden som "Billeder kan laves".
  - **Kun studiefotos (projektejerens test 2026-11-16):** Printfuls miljøfotos (en person i et mørkt rum) mistede det meste af personen og T-shirten.
    - **Hvad tilbydes:** kun fotos på en lys, ensfarvet baggrund langs mindst 90 % af kanten (`ImageProbe::studio()` på serveren, `isStudioPhoto()` i browseren).
    - **Sikring:** browseren afviser også en fritlægning, der næsten intet efterlader.
    - **Miljøfotos:** forbliver, som de er.
  - **Ventende leverandørfotos vises (samme test):** et ventende billede af et leverandørfoto (`_photo-<n>`) blev vist som et brudt billede, fordi visningsruten kun godtog sidenøgler. Det blev først synligt efter godkendelse. Rettet med `DesignerCutoutsPage::valid_key()`.
- **51.6 Test og levering:** ✅ unit-, Jest- og integrationstest (godkend, fortryd, kassér), danske tekster og docs. Runtime 2026-11-15 i Chrome med den byggede admin-bundle: opgave → tegning → upload for en side med farvemaske og en side med eget farvefoto og silhuet; baggrund, gulvskygge og halsåbning blev gennemsigtige. Godkend og fortryd kræver produktlåsen (MySQL) og testes på stg.

---

## Version 2.2.1 – sikkerhedsrettelser ✅ (tagget 2026-11-21 på 35011e4; sikkerhedstjek af ccmerch.dk 2026-11-21; ADR-116)

- **M1** long-poll-pladser og grænse pr. besøgsadresse på overlay-feedene. ✅
- **M2** merch-reklamens status slår id op før rate limit; 404 tælles pr. adresse. ✅
- **M3** kvoter: 100 forhåndsvisninger pr. creator pr. døgn og 500 MB upload-plads. Selvoprettelsen er uændret (projektejerens valg). ✅
- **L1** CVR: 4 pr. creator, højst 20 for creators, der ikke er live, atomisk talt. ✅
- **L2** Twitch-beskeder leveret igen kører ikke handlingen igen. ✅
- **L4** feedet går højst 20 alerts tilbage. ✅
- **L5** fælles klient-IP bag Cloudflare til alle rate limits. ✅
- **Levering:** CI grøn, tagget `v2.2.1` på 35011e4; draft-releasens ZIP er identisk med testpakken (sha `64036b3a…`). ✅

---

## Fase 52 – Gelato-produkter med egne valg, printområde pr. variant og skærelinje ✅ (projektejerens ønske 2026-11-15; version 2.3.0; ADR-115 accepteret 2026-11-21)

**Baggrund:** de samme rettelser er lavet i Lumise-addon'et "CCMerch Udbydere" 1.2.4–1.2.7. Projektejerens noter ligger i `ændringer fra lumise/` (ikke i git).
- **Testskabelon:** Gelatos Fine Art Poster `68af8365-1ca7-4207-af23-15b6378d0128`.
- **Varianter:** 58, nemlig 29 størrelser × Orientation (Vertical/Horizontal).
- **Printflader:** printArea `"1"`, 28 forskellige printformater og 4 mm bleed.

**Tjekket i Dashboardets kode 2026-11-15:**
1. **Akser fra skabelonens egne valg** (fx Retning × Størrelse).
   - **I dag:** `GelatoCatalog::choice()` laver kun farve × størrelse, og dubletter forsvinder uden besked. Plakaten giver derfor 29 i stedet for 58 varianter.
   - **Skal laves:**
     - et valg ved navn Size/Format/Størrelse bliver størrelsen, og Color/Colour/Farve bliver farven;
     - andre valg (Orientation, Paper, Frame, Material, Finish) får deres eget, danske navn: Retning, Lodret/Vandret, Papir, Ramme, Materiale, Overflade;
     - aksenavnene vises i importen og bliver attributnavne;
     - dubletter tælles og vises.
2. **Printområde, printmål og foto pr. variant** (lodret ≠ vandret, A3 ≠ A0). **Den vigtigste.**
   - **I dag:** `GelatoCatalog::sides()` læser kun den første variant, og en side har ét printmål. Alle plakatstørrelser får den første variants mål, og vandrette får det lodrette printområde.
   - **Begrænsning:** "sider pr. størrelse" rækker ikke (28 formater, højst 8 sider).
   - **Skal laves:** printmål (mm/dpi) pr. størrelse og printområde og foto pr. værdi af den første akse, når den ikke er farve. Det ændrer skabelonen, designeren, printfilerne, mockups og prisen og kræver ADR-115.
3. **Størrelsesnavne.**
   - **I dag:** `size_of()` og basisproduktet klipper eller afviser over 20 tegn (plakaten har op til 23), og dobbelte mellemrum samles ikke.
   - **Skal laves:** længere grænse (60), sammenligning af rensede navne og en test med `8x12"`.
4. **Størrelsesrækkefølge:** tøj XS < S < M < L < XL < 2XL … 8XL (XXL = 2XL), alt andet efter printfladens areal fra mindst til størst; lige store beholder skabelonens rækkefølge.
5. **Navne på printflader:** `"1"` vises som "Forside", andre tal som "Side 2", "Side 3" …
6. **Skærelinje (bleed).**
   - **Bleed:** de færdige mål hentes fra Gelatos produkt-API (`GET /v3/products/{productUid}`, `dimensions`). Bleed = (printflade − færdigt mål) / 2 pr. akse, kun mellem 0,5 og 15 mm (prøv også bredde og højde byttet om). Det gemmes pr. variant og side, og svaret caches 30 dage.
   - **Designeren:** grå nedtoning uden for skærelinjen, en rød stiplet linje med hvid kant og teksten "Alt uden for den røde linje kan blive skåret af."
   - **Aldrig i eksporten:** linjerne kommer aldrig med i det gemte design, printfilen (som beholder hele bleed), mockups eller billeder.
   - **Eksisterende basisprodukter:** opdateres med "Hent bleed fra Gelato".

**Ikke relevant for Dashboardet** (Lumise-særheder): hvid flade bag produktbilledet, zoner altid "portrait", menulinjens højde, broderi- og mockup-bjælken og design i ordremails.

**Rækkefølge (forslag):** 3, 4 og 5 først (små og uafhængige), derefter 1 og 2 sammen, så 6.

**Projektejerens valg 2026-11-15:**
- "Design pr. formatgruppe, men vigtigt vi får alle størrelser med, uanset målene."
- "Eget design pr. retning."
- Addon'ets kildekode må læses som forlæg; den ændres aldrig og kopieres ikke.

**Plan** (ADR-115):
- **52.1 ADR-115 og plan.** ✅ foreslået 2026-11-15, accepteret 2026-11-21.
- **52.2 Navne, rækkefølge og printflader:**
  - størrelsesnavne op til 60 tegn med rensede sammenligninger og `"`;
  - sortering (tøj, ellers areal);
  - "Forside" og "Side n" for talflader;
  - grænserne 60 størrelser og 24 sider.
  - ✅ 17bd175
- **52.3 Akser fra skabelonens valg:**
  - Size/Format → størrelse, farve og andre valg → første akse med danske navne;
  - attributnavne efter akserne;
  - dubletter tælles og vises i importen.
  - ✅ 17bd175
- **52.4 Formatgrupper og retning:**
  - `BaseView::$colors` (siden hører kun til visse værdier af den første akse);
  - grupper efter form (3 %) pr. værdi, når den første akse ikke er farve;
  - printmål pr. størrelse fra hver variant;
  - markør- og blank-gengivelse og måling pr. værdi.
  - ✅ 17bd175 (en størrelse går i gruppen med den nærmeste form til gruppens største størrelse; Fine Art Poster giver 8 pr. retning)
- **52.5–52.7** ✅ 041399b (designer, indsendelse, butik, ordre med beskåret printfil, skærelinje og "Hent bleed fra Gelato").
- **52.5 Designeren og indsendelsen:**
  - fanerne følger valgte værdier og størrelser og viser, hvilke størrelser de dækker;
  - krav om design for hver valgt kombination;
  - billeder pr. værdi i shoppen og variationerne.
- **52.6 Printfiler og ordrer:**
  - ordrelinjen finder siden ud fra størrelse og retning;
  - `SignedPrintFiles` beskærer gruppens fil til størrelsens form (gemt, højst 3 %).
- **52.7 Skærelinje:**
  - Gelatos `/v3/products/{productUid}` med cache;
  - bleed pr. side og størrelse;
  - overlay i designeren uden for eksporten;
  - "Hent bleed fra Gelato" på basisproduktet.
- **52.8 Test og levering:**
  - unit og integration med Fine Art Poster-skabelonen (58 varianter, 16 sider, 4 mm bleed, `8x12"`);
  - danske tekster og docs;
  - runtime i Playground (import, designer med skærelinje, indsendelse);
  - CI, 2.3.0-testpakke på stg.
  - ✅ unit, integration og Jest; danske tekster og docs (17bd175, 041399b).
  - ✅ runtime i Playground 2026-11-21 med en seedet plakat (Gelato kan ikke nås fra Playground):
    - kun de lodrette faner ved "Lodret" og de vandrette ved "Vandret", hver med sine størrelser;
    - den røde skærelinje og teksten om beskæring;
    - "Retning" over værdierne;
    - desktop og mobil, ingen konsolfejl.
  - ✅ grundpris pr. størrelse på plakaten (projektejerens ønske 2026-11-21; fandtes fra fase 30): runtime i Playground med plakatens størrelsesnavne. Størrelsen `8x12"` mistede sin pris ved gem (rettet: navnet sendes som værdi), og felterne står nu i en tabel.
  - stg 2026-11-21: importen af Fine Art Poster fejlede. "Prøv igen" mistede formatgrupperne og fejlede straks uden kald til Gelato (rettet i `retry()`, integrationstest). Hvorfor det første forsøg fejlede, kan ikke ses, fordi forsøget efter "Prøv igen" har overskrevet fejlen.
  - stg 2026-11-21: på den importerede plakat lå designfeltet inden for plakatens kant, så en hvid stribe viste sig. Rettet: formatgruppers sider måles på markørens præcise kanter, og feltet dækker dem (`ImageProbe::cover()`).
  - **Mangler:** importen mod Gelato og en rigtig indsendelse sker på stg (testpakke 2.3.0), CI og tag efter projektejerens OK.

---

## Fase 53 – Gelatos miljøbilleder på plakater ✅ (projektejerens ønske og godkendelse 2026-11-21; version 2.3.0 sammen med fase 52; ADR-117)

**Baggrund:** Fine Art Poster-skabelonen har to scener i Gelato: en stue med plakaten på væggen og den flade plakat. Formatgruppers sider får i dag kun browserens flade billeder.

- **53.1 Docs:** ADR-117, statusnote på ADR-115, denne fase.
- **53.2 Filerne:**
  - `_scene-<n>` i versionens mockups;
  - rækkefølge efter retningens sider;
  - kan vælges som hovedbillede;
  - vises på admin-siden;
  - "Miljø n" i creatorens galleri;
  - ikke til "Billeder uden baggrund".
- **53.3 Gelato-jobbet:**
  - én opgave og ét produkt med én variant pr. brugt formatside, højst 4 nye pr. kørsel;
  - alle billeder undtagen det flade gemmes;
  - `running` til alle er færdige.
- **53.4 Shop og admin:** galleriet efter de flade billeder, admin-siden, danske tekster.
- **53.5 Test og levering:** unit og integration (plakatsvar med 2 billeder, opgaver pr. side, godkendelse venter, delvis fejl, galleri og hovedbillede), CI og ny 2.3.0-testpakke på stg.
- ✅ 53.1–53.5 bygget 2026-11-21:
  - lint, unit og integration grønne;
  - CI og runtime på stg mangler. Runtime kan kun ske på stg, for Gelato henter printfilen via URL;
  - plakaten skal importeres igen for at få `scenes`.

---

## Fase 54 – Fælles design på tværs af plakatformater ✅ (projektejerens ønske og godkendelse 2026-11-21; version 2.3.0 sammen med fase 52 og 53, projektejerens valg 2026-11-22; ADR-118)

**Baggrund:** i dag skal creatoren designe hver formatside af en plakat for sig, og størrelserne vælges i én flad liste.

- **54.1 Docs:** ADR-118, denne fase.
- **54.2 Model:**
  - tilpasningerne `smart`, `fill` og `fit` med vejen tilbage til masteren;
  - links og fælles redigering;
  - API'et fortæller, hvilke sider der er formatsider.
- **54.3 Editoren:** "Fælles design"/"Eget design" og tilpasning pr. fane, "Fælles med …", grupperet størrelsesliste, danske tekster.
- **54.4 Serveren:** `DesignValidator` (`formats`), "Kopiér design" rydder links, tests.
- **54.5 Test og levering:** Jest, PHP, runtime i Playground, CI og testpakke 2.3.0 på stg.
- **Sidste del (ADR-119, projektejerens ønske 2026-11-22, som Lumise-addon'et 1.7.0–1.8.7):**
  - **54.6 Docs:** ADR-119 og statusnoter på ADR-115 og ADR-117.
  - **54.7 Arket og grupperne:** fladt ark som skabelon på formatsider, og formgrupper efter Gelatos færdige mål inden for 1 %.
  - **54.8 Mockups:** Gelatos flade billede i shoppen, miniaturer ved import og admins valg af mockups og miljøer.
  - **54.9 "Se det færdige produkt"** for Gelato-grundprodukter.
  - **54.10 Test og levering:** unit, integration, runtime, CI og testpakke 2.3.0 på stg.
  - ✅ 54.6–54.9 bygget 2026-11-22:
    - **Tests:**
      - unit for arket;
      - integration for import med ark og miniaturer (22 sider), det flade billede fra Gelato, admins valg og forhåndsvisning af en kladde.
    - **Mangler:** det kan kun prøves mod Gelato på stg.
- **Navne og billedformat (projektejerens ønske 2026-11-22):** størrelseslisten siger "Format 1 · 1:√2" uden retning, og fanerne viser billedformatet foran størrelserne.
- **Toggle (projektejerens ønske under fasen):** fælles design kan slås til og fra pr. grundprodukt af admin. Det gemmes som `share_formats` i leverandørdata og er slået til, når intet er valgt.
- ✅ 54.1–54.5 bygget 2026-11-22:
  - **Tests:** lint, PHP-unit og Jest er grønne.
  - **Runtime i Playground** (desktop og mobil, seedet plakat med to formater pr. retning):
    - fluebenet på grundproduktet og størrelserne grupperet pr. format;
    - et rektangel på format 1 vises tilpasset på format 2 med "Fælles med: Lodret – format 1";
    - tilpasningen kan skiftes, og format 2 kan få eget design;
    - gem gemmer `formats`;
    - indsendelse gav en printfil og en mockup pr. format (submit 200).
  - **Fundet undervejs:** et langt produktnavn gjorde designeren bredere end mobilen (rettet). `/me/go-live` og andre kald gav tilfældigt 500 i Playground, der ikke har `GET_LOCK`; det har intet med fasen at gøre.
  - **Mangler:** projektejerens test af 2.3.0 (fase 52–54) på stg og tag efter OK.

---

## Fase 55 – Creatoren anmoder om at få designs samlet (ccmerch-design-samling) ✅ (projektejerens idé og godkendte plan 2026-11-22; version 2.4.0; ADR-120; lukket af projektejeren 2026-12-08)

**Lukket 2026-12-08:** projektejeren har lukket fasen som testet og færdig. Samlingerne har været udgivet siden 2.5.0. Trinene nedenfor står som de stod, også 55.9, 55.9a og 55.10.

**Ønsket:** en creator kan anmode om, at nogle af sine designs samles med virksomhedens system "ccmerch-design-samling".

**Besluttet af projektejeren 2026-11-22:**
- **Læseadgang:** pluginets mappe må læses (read-only).
- **En samling** er ét produkt, hvor kunden vælger design og køber designets eget produkt. Pris og afregning er derfor uændrede.
- **Produkter:** alle creatorens egne udgivne produkter, dog ikke dem, en administrator har skjult.
- **Omfang:** en ny samling eller tilføjelse til en af creatorens egne.
- **Godkendelse:** opretter en kladde, som admin udgiver. Tilføjelse til en udgivet samling tager to klik.
- **Twitch-panelet og merch-reklamen** viser hvert design.
- **Gave og giveaway** virker på samlede produkter. Giveren vælger designet.
- **Frit valg:** har alle designs samme creator, kundepris og grundpris i alle varianter, kan giveren give frit valg på hele samlingen. Vinderen vælger så mellem de designs, der var i den ved købet.

**Trin:**
- **55.1 ADR og læser** ✅ (bb38eb2): ADR-120 og `DesignCollections` med tests.
- **55.2 Samlinger i de eksisterende funktioner** ✅ (f17e40c): lister, tilknytning, kurv, panel, reklame, Meta og Twitch-sub-linjen.
- **55.3 Gave og giveaway** ✅ (2b6e388): valg af design, adresser og indløsning.
- **55.4 Schema 53** ✅ (efa270f; bekræftet på Local efter verificeret backup): tabellerne til anmodninger.
- **55.5 Anmodninger** ✅ (0567a29): regler, audit, oprydning og afinstallation.
- **55.6 Kladde og udgivelse** ✅ (849c499): oprettelse, tilføjelse og registrering af, at samlingen er klar.
- **55.7 REST, fanen på "Forslag" og notifikationer** ✅ (6c40c81).
- **55.8 Dashboard** ✅ (1f16c43): "Anmod om samling" og status under "Dine produkter".
- **55.8a Frit valg på en samling** ✅ (ønsket 2026-11-22; prisreglen 9be9c54, vinderens side 0ed013a, gave 922d8b7, giveaway 9990ade; schema 54 bekræftet på Local efter verificeret backup; rigtig kurv og kasse prøves i 55.10): prisreglen, låsning ved købet (schema 54), gaveboks, giveaway-vælger, kode og indløsning.
- **55.9 Afslutning** ⏸️ (udsat af projektejeren 2026-11-22): oversættelser og docs er lavet. Det andet review (startet og stoppet uden fund afleveret), runtime-test på Local og testpakke 2.4.0 venter. Fase 55 er hverken reviewet efter rettelserne eller runtime-testet. Fasens sidste kode-commit er fa23d09, som 2.4.0 bygges fra, så fase 56 ikke følger med.
- **55.9a Reviewets fund** 🔄 (review af d93bf6a..1f16c43: 3 alvorlige, 10 mellemstore, 11 lave; projektejerens otte valg står i ADR-120's statusnote): rettes før runtime-test og testpakke. Alle 24 fund er behandlet: rettet, eller afgjort af projektejeren (16: intet slettes hos Meta, og spærringen gælder alle creator-produkter, ff6ac08; 23: "Se som creator" må sende). Testhullerne, reviewet pegede på, er lukket (fa23d09). Runtime-testen er udsat med 55.9.
- **55.10 Projektejerens test på stg** med det rigtige plugin.

---

## Fase 56 – Kliparts til udvalgte produkter med farver, creatoren vælger ✅ (projektejerens idé, svar og godkendte plan 2026-11-22; version 2.5.0 foreslået; ADR-121)

**Ønsket:**
- Kliparts kan tilføjes til bestemte produkter, fx et design til drikkedunke.
- En klipart kan have dele med fast farve (fx sort) og dele, som creatoren vælger farver på.
- En sådan klipart er kun tilgængelig på de produkter, den er valgt til.

**I dag (koden læst 2026-11-22, ikke runtime-testet):**
- **Biblioteket:** fanen Kliparts findes (trin 30.6, `ClipartLibrary`) med PNG, JPG og WebP. SVG afvises af sikkerhedshensyn.
- **Adgang:** alle kliparts gælder alle produkter og creators, både i designerens liste (`describe()`), i filruten (`CreatorUploads::may_see()`) og i valideringen (`CreatorUploads::may_use()`).
- **Farver:** en klipart er ét billede. Et billedobjekt gemmer kun asset-id'et, og `designer_assets` har ingen felter til produkter eller farvedele.
- **Sletning:** slettes en klipart, afviser valideringen kladder og kopier, der bruger den.

**Det skal fasen tage højde for:**
- **Kun valgte produkter:** serveren skal håndhæve valget ved gem, "Kopiér design" og indsendelse. Det er ikke nok at skjule kliparten i designeren, og indsendelsen validerer ikke billederne igen i dag.
- **Samme klipart i flere farver:** billeder og trådfarver slås op pr. asset-id (`fabric-stage.ts`, `threads.ts`). To eksemplarer i hver sin farve kræver opslag pr. objekt og farvevalg.
- **Samme resultat overalt:** farverne skal være ens i designeren, printfilen, mockups og leverandørernes billeder, også med farvedesigns (ADR-096) og fælles formatdesigns (ADR-118).
- **Data og beslutning:** fasen kræver en ADR og formentlig en migration.

**Besluttet af projektejeren 2026-11-22:**
- **Produkter:** kliparten vælges pr. grundprodukt.
- **De nuværende kliparts:** de gælder fortsat alle produkter. Kun nye kan begrænses.
- **Farvedele:** en klipart kan have flere, hver med sin egen farve.
- **Farvevalg:** admin vælger pr. klipart mellem frit farvevalg og en palet. På broderede sider bruges kun trådfarverne.
- **Filen:** den første klipart leveres som PSD:
  - delen, der farves, er laget `farvet lag`;
  - lagets ydre streg (Stroke, Outside) må ikke ændres;
  - lagets farveoverlejring (Color Overlay) eller gradientoverlejring (Gradient Overlay) må creatoren arbejde med.
- **Placering:** fri, men admin kan låse den, fx til en dunk. En låst klipart starter midt i feltet og fylder fra top til bund (er den for bred: feltets bredde). Creatoren kan kun flytte den til siderne.
- **Kopiér design:** kopien beholder en fjernet klipart.
- **Fjernet klipart:** design, der bruger den, beholder den. Nye design kan ikke vælge den. Sletning må derfor ikke fjerne filen som i dag.

**PSD'en (undersøgt 2026-11-22, ikke bygget):**
- **Læsning:** ag-psd, som vi har i forvejen, læste lagnavn, fyldets dækkevne og de tre effekter tilbage fra en lille test-PSD, skrevet med ag-psd selv. Projektejerens fil fra Photoshop blev læst samme aften med lagtræ, pixels og effekter.
- **Tegning:** lagets pixels er uden effekterne, og ag-psd tegner dem ikke. Fasen skal selv tegne streg, farve og gradient, ens i designeren og printfilen. Den ydre streg går ud over lagets kant og skal skaleres med kliparten.
- **Vores PSD-import i dag:** skabelonimporten anvender ikke effekter, og sceneimporten udelader dem. De kan derfor ikke genbruges til dette uden videre.
- **Filkrav:** PSD i RGB med 8 bit pr. kanal. Skabelonimportens grænse er 8000 × 8000 px. CMYK afvises af ag-psd.
- **Kontrol mod Photoshop (2026-11-22, i hukommelsen, ikke bygget):** projektejerens fil er 1317 × 2066 px ved 300 ppi med hvid farveoverlejring og 20 px sort udvendig streg. En prototype ramte eksporten med 0,29/255 i gennemsnitlig fejl på hvid bund, og 0,004 % af pixels afveg mere end 128.
- **Gradienten (anden eksport, hvid til sort i 45°):** prototypen ramte den med 0,05/255 på sort bund og 0,35/255 på hvid. Reglen står i ADR-121.
- **Ikke afprøvet:** en gradient mellem to kulører og broderi. Lagnavnet skrives `Farvet lag` og skal derfor genkendes uanset store bogstaver.

**Afklaret af projektejeren 2026-11-22 (ved planlægningen):**
- **Farve eller gradient:** creatoren vælger mellem én farve og en gradient med to farver og en vinkel. PSD'ens værdi er startværdien, og admins palet gælder begge.
- **Flere farvedele:** alle lag, hvis navn begynder med `farvet lag`. Resten af navnet er delens navn hos creatoren.
- **Broderi:** ingen gradient og én trådfarve pr. del. Stregen får den nærmeste tråd, vises for admin ved upload og kan ikke byttes af creatoren.
- **Filen:** projektejeren lagde PSD'en og to PNG-eksporter fra Photoshop i en mappe. Filerne læses kun og lægges ikke i repoet.
- **Gradientens start:** filens første og sidste farvestop.

**Trin (plan godkendt 2026-11-22, ADR-121):**
- **56.1 ADR og plan** ✅: ADR-121, svar og målinger.
- **56.2 Bagning** ✅ (1668675): rene funktioner fra PSD til masker, streg og faste lag, testet med syntetiske PSD'er.
- **56.3 Farvning** ✅ (6d3b236; mod projektejerens eksporter 0,29/255 med farve og 0,34/255 med gradient på hvid): farve, gradient og låsens geometri som rene funktioner.
- **56.4 Tegningens indgang** ✅ (tests 1521124, resolver 3af8769): karakteriseringstests af printfil og tråde, derefter resolveren uden ændret adfærd.
- **56.5 Schema 55** ✅ (c435a82; bekræftet på Local, 0 ændrede rækketal uden for Action Scheduler): alene på Local efter verificeret backup og tjek af cron og papirkurv.
- **56.6 Definition og repository** ✅ (a924af5): endnu ikke i brug.
- **56.7 Regler for produkt og "beholder den"** ✅ (c60dc3b): ved gem, kopi og filadgang.
- **56.8 Validering** ✅ (5ff649b): af farvevalg og lås, og tjek ved indsendelse.
- **56.9 Bevarede billeder** ✅ (109d15b): i API og editor, og biblioteket uden fjernede.
- **56.10 "Fjern" i stedet for "Slet"** ✅ (b05df5e): med audit.
- **56.11 Designeren** ✅ (0c50dfe): bibliotek pr. produkt, farvevælger, lås, lagliste og fortryd. Lærredet og printfilen bruger serverens regler og tegner delene fra atlasset. Broderede sider følger i 56.12.
- **56.12 Broderi** ✅ (57f0b70): med låste tråde. Delene får en tråd hver, stregen og de faste pixels den nærmeste. Trådene beholdes altid, kan ikke byttes og slås aldrig sammen. Kræver kliparts alene flere tråde, end siden kan have, sendes designet ikke.
- **56.13 Admins upload** ✅ (c1a6061): produkter, palet, lås og advarsler. PSD'en bages i browseren og sammenlignes med dens eget billede. Admin advares om bredde, dpi og broderiets låste tråde. Kun produktlisten kan rettes bagefter. For store uploads stoppes i browseren og ved modtagelsen.
- **56.14 Admins liste** ✅ (a003113): over kliparts på et indsendt design, med fjernet/ikke længere tilbudt, dele, lås og de valgte farver. Undervejs rettet: godkendelseskøen hentede ikke designet, så printfiler for farvedesigns fik id i stedet for farvenavne (6af2374).
- **56.15 Afslutning** ✅: tekster (c87e185), docs (a895efc), uafhængigt review uden sikkerhedsfund (rettelser ffd5fbe), runtime-test på Local med to fund rettet i 3bdd5d9 (MerchBoard-r2-runtime/runs/2026-11-23-fase56-runtime) og version 2.5.0 med fase 55 (854ac7d). Testpakke `merchboard-mvp-2.5.0.zip`. Intet tag før projektejerens OK.

**Fundet undervejs, ikke rettet (uden for fasen):**
- `save_draft()` kræver én ændret række. At gemme en uændret kladde i samme sekund svarer derfor 500 (fundet af en integrationstest i 56.7).

---

## Fase 57 – Fotos og printfelter fra Printify ✅ (projektejerens ønske og godkendte plan 2026-11-23; version 2.5.1, tagget 2026-11-24 på 7e0f7ad, draft-ZIP byte-identisk med testpakken, sha256 `a7f16ac5…`; ADR-122)

En import fra Printify gav kun hvide ark, hvor admin selv lagde fotos og tegnede printfeltet. Nu opretter importen et midlertidigt produkt i en valgt Printify-butik, som hos Gelato. Det tegnes med og uden markører, printfeltet og farvekoderne måles, og produktet slettes bagefter.

**Projektejeren:** en ny nøgle med `shops.read`, `catalog.read`, `print_providers.read`, `products.read`, `products.write`, `uploads.read` og `uploads.write`, samt en butik til de midlertidige produkter.

- **57.1 ADR-122 og ROADMAP** ✅ (a0df342).
- **57.2 Afprøvning med den rigtige nøgle** ✅ (MerchBoard-r2-runtime/runs/2026-11-23-printify-fotos):
  - projektejerens nye butik 29877825; 6 produkter oprettet og alle slettet igen;
  - en gennemsigtig fil virker, men et produkt uden fil afvises;
  - fotoene ligger på `images-api.printify.com`, og på T-shirten er kamera-id'et det samme på tværs af produkter og farver;
  - markørerne dækker hele printfeltet.
- **57.3 API** ✅ (8914520): upload, opret, læs og slet produkt. Uploads gemmes, fordi ens filer får samme id.
- **57.4 Butiksvalg** ✅ (8914520): et felt til butikkens id under Indstillinger → Produktdesigner, som Gelatos butik, med audit.
- **57.5 Printify som renderer** ✅ (3de0e46): i importen, med målte printfelter og farvekoder. Kun produkter med én form af printfelt.
- **57.6 Oprydning** ✅ (3de0e46): midlertidige produkter slettes efter færdig, fejlet og ny import.
- **57.7 Admin, tekster og docs** ✅ (ec2e84d og docs).
- **57.8 Review, runtime-test på stg og testpakke 2.5.1** 🔄. Intet tag før projektejerens OK.
  - Uafhængigt review uden fejl, der giver forkerte resultater, og uden sikkerhedsfund. Rettet i 789c703:
    - et produkt, Printify ikke ville slette, prøves igen ved næste import;
    - fotos parres også på deres egen variantliste;
    - id-mønstre afviser et linjeskift til sidst.
  - Accepteret: markøren viser den første valgte størrelses printfelt, mens siden får det mindste mål.
  - Runtime-test på stg 2026-11-23 (projektejeren), import af Sky Water Bottle:
    - første forsøg fejlede med "ingen fotos af samme side", fordi kamera-id'et skifter pr. farve, og grænsen på 16 fotos skar den første farve væk;
    - rettet: fotos parres på kameraets navn, og grænsen tæller navne;
    - de midlertidige produkter blev slettet, og butikken var tom.
  - Testpakke 2.5.1 fra 8bb29d0 (sha256 `cd0eb27d…`) på stg. Projektejeren fandt to mangler mere, som 57.9–57.13 retter. Pakken bygges igen i 57.13.
- **57.9 Rundt print og mockups: plan og afprøvning 3** ✅ (projektejerens svar og godkendte plan 2026-11-23):
  - flaskens printfelt er ét ark hele vejen rundt, men importen gav kun den del, forsidefotoet viser;
  - admin skal kunne vælge, hvilke visninger (Front, Back, Left Side, Context 1 …) butikken viser;
  - svar: Printify laver mockups af indsendte designs på et midlertidigt produkt, og et rundt print designes på et fladt ark;
  - afprøvning 3 med et stribet ark på flasken: hele arket ligger rundt om flasken, upload med URL fra stg virker, kameranavnene er ens i alle farver, og butikken var tom bagefter.
- **57.10 Rundt print på et ark** ✅ (7536c02): viser markøren kun en del af printfeltet, designes siden på et ark med hele printfeltet (som ADR-119's plakater). Farvekoderne måles stadig på fotoene.
- **57.11 Valget "Mockups fra Printify"** ✅ (7536c02): et lille billede pr. visning på grundproduktet med afkrydsning. Intet valg betyder alle visninger.
- **57.12 Mockups fra Printify af indsendte designs** ✅ (c81fc26): `PrintifyMockups`:
  - printfilerne sendes som signerede URL'er til et midlertidigt produkt i de valgte farver;
  - sidens egen visning erstatter browserens mockup, og de andre valgte visninger bliver miljøbilleder;
  - godkendelsen venter, til fotoene er hentet;
  - produktet slettes, og uploads arkiveres, også ved fejl.
- **57.13 Tekster, docs, review og testpakke 2.5.1** ✅ (stg-testen sker samlet i 57.18).
  - Tekster (acd0b0b) og docs (c11607b) ✅.
  - Uafhængigt review uden sikkerhedsfund. Rettet:
    - en ubrugt sides tomme foto blev vist som miljøbillede;
    - uploads kunne blive glemt efter en 429, så de aldrig blev arkiveret;
    - et rundt print blev genkendt for let (nu først, når mindst en fjerdedel er skjult);
    - længere ventetid for upload fra URL; oprydning kun én gang; intet produkt, når ingen visninger er valgt (2ef31c4).
  - Accepteret: fejler Printify midt i hentningen, beholder de farver, der allerede er hentet, Printifys fotos.
  - Testpakke 2.5.1 fra 404e070 (sha256 `ec4d533c…`). Projektejeren ønskede to ting mere (57.14–57.17), og pakken bygges igen i 57.18.
- **57.14 Hjælpelinjer: afprøvning 4** ✅ (projektejerens ønske og godkendte plan 2026-11-23; butikken tom bagefter; statusnoten på ADR-122 kommer i 57.18):
  - Printifys editor viser stiplede linjer under et rundt printfelt, der viser, hvor på flasken designet sidder. API'et har dem ikke, så vi måler dem;
  - afprøvning 3 gav midterne venstre 25 %, forside 50 %, højre 75 % og bagside 0 %, så linjerne ligger ved 12,5/37,5/62,5/87,5 % ligesom i Printifys editor.
- **57.15 Målingen** ✅ (70e4816): et ekstra midlertidigt produkt med et stribet ark (12 farver) ved importen. Hver produktvisnings midte måles, og linjerne lægges midt imellem. På flaskens rigtige fotos: forside 49,7 %, venstre 24,9 %, højre 74,8 %, bagside 0,0 %.
- **57.16 Linjerne i designeren** ✅ (70e4816): feltet `guides` på siden, stiplede linjer og under printfeltet en figur af hver visning (Printifys eget lille foto af visningen, projektejerens ønske 2026-11-23) med navnet.
  - Afprøvning 4: Printifys `position` er "front" for alle fotos, også miljøfotos, så linjerne bygger på kameranavnene front, back, left- og right-.
- **57.17 "Se mockups" for Printify** ✅ (661db81): knappen "Se det færdige produkt" viser Printifys mockups af kladden (kvote 100 pr. dag), og produktet slettes bagefter.
- **57.18 Tekster, docs, review, runtime-test på stg og ny testpakke 2.5.1** ✅ (projektejerens stg-test af pakken fra 7e0f7ad 2026-11-24: "det virker"). Intet tag før projektejerens OK.
  - Tekster (9ea30c5) og docs (2b05235) ✅.
  - Uafhængigt review uden sikkerhedsfund. Rettet i fe4eddb:
    - målingen fortsætter forbi en stribe, der ikke ses;
    - de små billeder laves igen efter, at siderne er gemt, så en fejlet import ikke ødelægger de gamle;
    - striberne i en lys farve; linjer kun på én rund side;
    - et ulæseligt foto stopper ikke importen;
    - forhåndsvisningens oprydning sættes i kø først, og to start i træk venter.
  - Visuelt eksempel på linjerne til projektejeren (artefakt "Hjælpelinjer på flasken").
  - Runtime-testen på stg og den nye testpakke venter på 57.19.
  - Testpakke 2.5.1 fra d7d3834 (sha256 `71e83154…`). Projektejeren testede den på stg 2026-11-24: "det ser fint ud" ✅. Bagefter fandt projektejeren to ting mere, som blev til 57.20 og 57.21.
  - Ny testpakke 2.5.1 fra 7e0f7ad (sha256 `a7f16ac5…`), CI grøn 2026-11-24. Testet på stg efter DEVELOPMENT punkt 12–14 (57.20–57.22) af projektejeren 2026-11-24: "det virker" ✅. Den afløser pakken fra 7956c5f.
- **57.19 Stregtegninger under hjælpelinjerne** ✅ (projektejerens ønske 2026-11-24 efter det visuelle eksempel: "præcis som på printify"):
  - Importen tegner hver visning som streger ud fra Printifys foto af den tomme vare (omrids og linjer i låg og hank). Det kræver ingen ekstra kald, for fotoene hentes allerede til målingen.
  - En grøn ramme viser den del af printet, man ser fra den side. Den findes på fotoet med prøvearket.
  - Visningen, hvor arket mødes (flaskens bagside), står i begge ender: venstre ende med den halvdel, arket begynder med, og højre ende med den halvdel, det slutter med.
  - Navnene står ikke under tegningerne, ligesom hos Printify. De vises, når man holder musen over.
  - Grundprodukter importeret før beholder fotoet med navnet, indtil de importeres igen.
  - Bygget i 66742be. Uafhængigt review uden sikkerhedsfund; rettet i 6919860:
    - tegningen omfatter printet, så en lys vare beholder sin ramme;
    - ingen tegning af en streg hen over fotoet;
    - gennemsigtige fotos tegnes på hvidt;
    - en tegning, der ikke kan gemmes, stopper ikke importen;
    - filer overdrages, før næste skridt kan fejle;
    - navnet vises ved mouse-over, og bagsiden læses kun op én gang.
  - Projektejerens stg-test 2026-11-24 ✅.
- **57.20 Clipartens farver uden forsinkelse** ✅ (a224994; projektejerens fund på stg 2026-11-24; godkendt plan; måling i runtime-mappen `2026-11-24-clipart-farver`: 245 → 22 ms pr. ændring under træk, fuld tegning uændret og byte-identisk):
  - Hver ændring i farvefeltet tegnede hele clipartet i fuld opløsning (op til 16 mio. pixels), og ændringerne hobede sig op.
  - Nu tegnes højst én ændring pr. skærmbillede, og live-tegningen laves i skærmstørrelse. Fuld opløsning tegnes, når man slipper.
  - Cachen begrænses efter bytes.
- **57.21 Printifys butiksbilleder uden baggrund** ✅ (96d7ef9; stg-test ✅ 2026-11-24; projektejerens ønske 2026-11-24: "hvid baggrund vil være et problem"; kun butiksbillederne; godkendt plan):
  - Afprøvning 5 (runtime-mappen `2026-11-24-printify-png`): `.png`-URL'en giver samme foto, helt uigennemsigtigt. Printify kan altså ikke selv, og butikken var tom bagefter.
  - Serveren skærer studiefotoene ud (`ImageProbe::cutout`, browserens regel), når alle farver er hentet. Det sker en runde ad gangen med højst 15 s pr. runde.
  - En lys vare sammenlignes med samme foto i en farve langt væk. Mangler den, laver det midlertidige produkt en ekstra mørk farve, kun til sammenligning.
  - På rigtige fotos: flasken er ren, og en hvid trøje alene ville forsvinde. Derfor skæres en lys farve aldrig alene.
  - Uafhængigt review uden sikkerhedsfund. Rettet:
    - vinkelfeltets fortryd-trin sluttede aldrig, når en del blev til en gradient, og designeren forblev i "træk"-tilstand;
    - et foto, der får PHP til at stoppe, prøves ikke igen, og store fotos skæres ikke;
    - en fejl hos Printify under udskæringen fejler ikke længere godkendelsen;
    - en lys farve skæres ikke mod en reference, der ikke kan bruges;
    - under træk beholder de andre cliparts deres fulde billede;
    - tynde cliparts holder formen under træk.
- **57.22 Hovedbilledet vælges blandt leverandørens mockups** ✅ (6136c38, 7e0f7ad; stg-test ✅ 2026-11-24; projektejerens ønske 2026-11-24 med skærmbillede af "Primært produktbillede i shoppen" for flasken; godkendt plan):
  - Dialogen henter Printifys eller Printfuls rigtige mockups af designet i den valgte farve, som "Se det færdige produkt" gør. Creatoren vælger farve og visning: forside, venstre, højre, bagside eller miljø.
  - Et Printify-valg gemmes som `_view-<kamera>:<farve>` og kobles til det gemte foto, når mockups'ene er hentet. Et Printful-valg er allerede den gemte nøgle (`_photo-<stil>`).
  - Bygget i 6136c38. Uafhængigt review uden sikkerhedsfund. Rettet:
    - dialogen startede også en betalt forhåndsvisning hos Gelato og Prodigi;
    - en forhåndsvisning startede efter, at dialogen var lukket;
    - et miljøfoto valgt som hovedbillede gik tabt ved næste kladde;
    - "Prøv igen" mangler ikke længere;
    - kameranavnene Miljø n og Model n står på dansk;
    - Printful bruger aldrig en anden farve end den valgte.

---

## Version 2.5.2 – kritisk rettelse: drejede elementer ✅ (projektejerens fejlrapport fra produktion 2026-11-24; tagget på 00c9398)

- **Fejlen:** "Designet indeholder noget, der ikke kan bruges …", når en tekst ændrede størrelse på flasken.
- **Årsag**, fundet ud fra projektejerens data fra browseren:
  - et billede gemt med vinklen −24° blev læst tilbage fra tegnefladen som −384°, fordi formlen i `readBack` trak 360 fra en gang for meget ved negative vinkler;
  - hver ændring læser alle elementer tilbage, så et vilkårligt drejet element gjorde designet ugyldigt (serveren tager −360° til 360°).
- **Rettet:**
  - `uprightAngle()` i `design-model.ts` giver altid en vinkel mellem −180° og 180°, og `readBack` bruger den;
  - Jest-test af vinklerne;
  - en afprøvning med den rigtige tegneflade i Chrome og serverens validering (runtime-mappen `2026-11-24-text-resize`).
- Projektejerens ønske om placering, snap til vinkel og vinkel som tal er noteret som fase 60.
- Testpakke 2.5.2 fra 00c9398 (sha256 `e38f09db…`), CI grøn på alle fire jobs 2026-11-25. Tagget `v2.5.2` på 00c9398 efter projektejerens OK. Release-workflowet er grønt (2026-11-25), og draft-releasens ZIP er byte-identisk med testpakken (sha256 `e38f09db…`). Projektejeren udgiver.

---

## Fase 58 – Creatorens takkebesked på følgesedlen ✅ (projektejerens ønske 2026-11-24; plan godkendt 2026-11-25; version 2.6.0 sammen med fase 59 og 60)

Creatoren skriver selv en takkebesked til sine kunder i dashboardet, og beskeden kommer med på følgesedlen til ordren.

Projektejerens valg 2026-11-25:
- én besked pr. creator;
- ingen godkendelse;
- Merch Dashboard giver et offentligt filter, som projektejerens nye følgeseddel-plugin kalder.

- **58.1 Data og API** ✅ (428ba83):
  - Creator-meta `thank_you_note` med `{enabled, text}`. Teksten er højst 300 tegn og 6 linjer, ren tekst med linjeskift. Links afvises, fordi beskeden trykkes på papir.
  - `GET/POST /me/thank-you-note`.
  - Audit `thank_you_note_changed`, som kun registrerer de felter, der er ændret.
- **58.2 Dashboardet** ✅ (428ba83): kortet "Takkebesked på følgesedlen" i Profil med til/fra og tegntæller.
- **58.3 Filteret** ✅ (428ba83, ADR-123): `apply_filters( 'merchboard_packing_slip_notes', array(), $order )` giver `{ creator_id, name, text }` for hver aktiv creator i ordren, der har beskeden slået til. Samlingsprodukter springes over, og en fejl giver ingen beskeder i stedet for en fejl på følgesedlen.
- **58.4 Tests og docs** ✅ (428ba83): unit-tests af filteret, integration af REST og audit, Jest af kortet og [features/thank-you-note.md](features/thank-you-note.md) med et kodeeksempel til følgeseddel-pluginet.

---

## Fase 59 – Standardvariant ud fra hovedbilledet ✅ (projektejerens ønske 2026-11-24; plan godkendt 2026-11-25; version 2.6.0)

Et nyt designerprodukt får forudvalgt farve og størrelse i butikken, så kunden ser den variant, hovedbilledet viser.

Projektejerens valg 2026-11-25:
- uden fast forvalg vælges ingen størrelse, når der er flere;
- er der kun én størrelse, er den altid valgt;
- admin kan sætte en fast farve og størrelse på grundproduktet.

- **59.1 Grundproduktet** ✅ (3f81e18):
  - Migration 56 giver kolonnerne `default_color` og `default_size`.
  - Admin-formularen får valglisterne "Forudvalgt farve" og "Forudvalgt størrelse".
  - En ændring auditeres i `designer_base_changed` og giver ingen ny version af grundproduktet.
- **59.2 Til butikken** ✅ (3f81e18). Ved godkendelsen gælder:
  - **farve:** den faste farve, ellers hovedbilledets farve;
  - **størrelse:** den eneste størrelse, ellers den faste størrelse, ellers ingen.
  - Kun egenskaber, der varierer, sættes (`set_default_attributes`).
- **59.3 Når creatoren skifter hovedbillede** ✅ (3f81e18) på et produkt i butikken, følger den forudvalgte farve med. Eksisterende produkter opdateres ved næste godkendelse eller næste skift af hovedbillede.
- **59.4 Tests** ✅ (3f81e18): writeren og valget af variant (unit), migration 56, grundproduktets felter og godkendelsen (integration i CI).

---

## Fase 60 – Placering og vinkel i designeren ✅ (projektejerens ønske 2026-11-24; plan godkendt 2026-11-25; version 2.6.0)

Creatoren skal kunne placere og dreje et element præcist uden at trække.

Projektejerens valg 2026-11-25: snap ved hver 45° (inden for ca. 5°).

- **60.1 Snap** ✅ (cb9e096): træk på tegnefladen falder på plads ved 0°, 45°, 90° osv.
- **60.2 Vinkelfelt** ✅ (cb9e096) i egenskabspanelet. Ét træk eller én indtastning er ét fortryd-trin. Feltet er låst for låste elementer og for kliparts, der kun kan flyttes sidelæns.
- **60.3 Placering** ✅ (cb9e096):
  - Knapperne "Centrér vandret", "Centrér lodret", "Venstre", "Højre", "Top" og "Bund" bruger det drejede elements kasse og bevarer vinklen.
  - En klipart, der kun kan flyttes sidelæns, får kun de vandrette knapper.
- **60.4 Kant på tekst** ✅ (cb9e096):
  - Afkrydsning, farve og tykkelse.
  - Kanten tegnes bag bogstaverne, så de ikke bliver tyndere, både på tegnefladen og i printfilen.
  - Valget vises ikke på broderede sider.
- **60.5 Tests og tekster** ✅ (cb9e096). Afprøvet med den rigtige tegneflade i Chrome: et træk til ca. 47° gemmes som 45°, og kanten ligger uden om bogstaverne (runtime-mappen `2026-11-25-phase-60`).

---

## Version 2.6.0 – fase 58, 59 og 60 ✅ (projektejerens beslutning 2026-11-25; tagget på 7c8546f)

- Uafhængigt review 2026-11-25: ingen sikkerhedsfund. Tre fejl rettet i ed70391:
  - placeringen bruger tekstens aktuelle højde;
  - kanten tæller med i elementets kasse;
  - takkebeskeden gemmes som ren tekst, så "<3" bliver stående.
- Versions-bump 7c8546f. Testpakke `merchboard-mvp-2.6.0.zip` fra 7c8546f (sha256 `969e055e…`). stg-test ✅ (projektejeren 2026-11-25: "det virker"). Tagget `v2.6.0` på 7c8546f 2026-11-25 efter projektejerens OK. Release-workflowet er grønt, og draft-releasens ZIP er byte-identisk med testpakken. Projektejeren udgiver.
- Kendte begrænsninger, som projektejeren tager stilling til:
  - en godkendelse sætter produktets forudvalgte variant forfra, så en standard sat i hånden i WooCommerce overskrives;
  - et nyt fast forvalg på et grundprodukt når først eksisterende produkter ved næste godkendelse eller næste skift af hovedbillede.

---

## Version 2.6.1 – rettelse af fontvælgerens bredde ✅ (projektejerens ønske 2026-11-25; tagget på 8e121d5)

- Fontvælgeren i designerens egenskabspanel fylder hele rækken, og listen er bred nok til fontnavnene (5ba18b6). Tagget `v2.6.1` på 8e121d5 efter grøn CI, med projektejerens OK ("lav 2.6.1 nu, jeg tester på live").

---

## Fase 61 – Admin ser og retter creatorens designerprodukter, og samme navn kan bekræftes ✅ (projektejerens hasteønske og valg 2026-11-27; ADR-124; version 2.6.2, projektejerens valg 2026-11-27; tagget på 8e4ebec)

- **61.1 Admin på creatorens side** ✅ (3cef108): afsnittet "Designerprodukter" på creatorens redigeringsside. Det viser produkter og kladder med navn, grundprodukt og status. Admin kan:
  - omdøbe tilføjelsen efter "Creator Grundprodukt - ", også i butikken med det samme;
  - slette en kladde, der aldrig har været i butikken;
  - kassere en ændring af et produkt i butikken.

  Alt auditeres.
- **61.2 Samme navn med bekræftelse** ✅ (3cef108): er navnet optaget, kan creatoren gemme og indsende alligevel med "Brug samme navn". Admins omdøbning har en tilsvarende afkrydsning.
- **61.3 Tests og docs** ✅ (3cef108; uafhængigt review: ingen sikkerhedsfund, to fund rettet før commit): integrationstest af omdøbning, sletning, kassering og samme navn, Jest af creatorens bekræftelse, ADR-124 og danske tekster.
- **61.4 Udgivelse** ✅: versions-bump 8e4ebec, CI grøn, testpakke sha256 `8468752d…` testet af projektejeren ("det virker"). Tagget `v2.6.2` på 8e4ebec 2026-11-27 efter projektejerens OK; draft-releasens ZIP er byte-identisk med testpakken.

---

## Fase 62 – Prodigis mockups via `fromConfig` ✅ (projektejerens ønske 2026-11-28: "vi skal have prodigi til at virke"; version 2.7.0, tagget på 25309a1)

Afprøvning 2026-11-28 (runs/2026-11-28-prodigi-fromconfig):
- `mockups:fromConfig` virker nu i live og sandbox. Gaming-måtten giver en mockup på ca. 20 sekunder.
- `mockups:fromProduct`, som pluginet bruger, fejler stadig: 404 "Asset … was not found" og derefter "Product … was not found".
- T-shirten (Bella 3001) giver 422 `mockup_unavailable` i alle scener, der er prøvet. Prodigi har ingen mockups af den.

Projektejerens valg: Prodigis mockup bruges til alle farver, også når flere farver deler én SKU, og den derfor kan vise en anden farve.

- **62.1 `fromConfig` i stedet for et gemt produkt** ✅ (f0a4a38):
  - Én mockup pr. side og SKU, både for "Se det færdige produkt" og efter indsendelse. Farver med samme SKU deler mockuppen.
  - Pluginet gemmer ikke længere produkter, varianter og bindinger hos Prodigi. Gemte produkter fra før opdateringen slettes stadig.
- **62.2 Prodigis nye svar** ✅ (f0a4a38):
  - 409 `asset_not_ready`: kaldet gentages efter få sekunder.
  - 422 `mockup_unavailable`: siden beholder designerens egne billeder uden fejl og uden mail til admin.
  - Har forhåndsvisningen ingen billeder, siger dashboardet det.
- **62.4 Scener på grundproduktet** ✅ (5d4a9b0; review: to fund rettet i 25309a1) (projektejerens ønske 2026-11-28: "admin vælger scenerne på grundproduktet", hver scene et ekstra butiksbillede): "Mockups fra Prodigi" med forfra, skråt, forfra/skråt med tastatur og mus og tæt på. Den første erstatter sidens billede, de andre bliver ekstra billeder (`_scene-<n>`).
- **62.5 Billedet kommer efter `completed`** ✅ (7e19e5f): Prodigis billede findes først 5–26 s efter `completed`; en 404 på billedet er "ikke klar endnu".
- **62.3 Tests, docs, review og test** ✅: integrationstest ✅, ADR-084-note ✅, danske tekster ✅ og uafhængigt review ✅ (f0a4a38; tre fund rettet før commit: filerne gemmes i opgaven, så snart de er sendt, 409 og 422 læses efter Prodigis egen type, og oprydningsjobbet tager låsen). Testpakke d (25309a1, sha256 `0285bf52…`) testet af projektejeren ("det virker"). Tagget `v2.7.0` på 25309a1 2026-11-28 efter grøn CI og projektejerens OK; draft-releasens ZIP er byte-identisk med testpakke d.

---

## Fase 63 – Prodigis mockups uden baggrund ✅ (projektejerens ønske 2026-11-28: klippes automatisk ud fra en fast form pr. scene; version 2.8.0, tagget på 7481837)

Prøve 2026-11-28 (runs/2026-11-28-prodigi-cutout): pluginets udklipning (`ImageProbe::cutout()`) giver pæne PNG'er af HeadOn, Angled, HeadOnTech og AngledTech. CloseUp er ikke et studiefoto og bliver, som den er. Tre mockups af HeadOn har måtten på nøjagtig de samme pixels, så en fast form pr. scene passer på alle designs.

- **63.1 Formen pr. scene** ✅ (283d291): første gang en SKU, printflade og scene bruges, sender opgaven et ensfarvet referencebillede i printfladens størrelse med (direkte upload, `POST /assets` + `PUT`) og laver en mockup af det. Udklipningen af den mockup er formen. Den gemmes på grundproduktet (`prodigi_masks`), så designet aldrig ændrer formen. En scene uden baggrund (CloseUp) gemmes som "ingen form", så den ikke laves igen.
- **63.2 Udklipning af mockups** ✅ (283d291): hver mockup i en scene med en form får formens gennemsigtighed og gemmes som PNG efter indsendelse. "Se det færdige produkt" beholder baggrunden, så den er hurtig. Har mockuppen en anden størrelse end formen, eller kan formen ikke laves, beholdes billedet med baggrund, og indsendelsen fejler aldrig af den grund.
- **63.3 Admin** ✅ (283d291): grundproduktets Prodigi-afsnit viser, hvor mange former der er gemt, og kan lave dem forfra.
- **63.4 Tests, docs og review:** integrationstest ✅ (9 nye), ADR-084-note ✅, danske tekster ✅ og uafhængigt review ✅ (283d291; fund rettet før commit: hvide produkter bevares, en forsvundet form laves igen, en sen eller afvist reference vælter aldrig designet, upload-værten er låst til Prodigis egen, og en form laves kun én gang pr. printflade). Projektejeren afprøvede hos Prodigi på stg med testpakke 2.8.0 (sha256 `855e9756…`): "Det virker". Tagget `v2.8.0` på 7481837 2026-12-01 efter grøn CI; draft-releasens ZIP er byte-identisk med testpakken.

---

## Fase 64 – Tre hasteopdateringer ✅ (projektejerens ønske 2026-12-01; version 2.9.0, tagget på 9faace8)

Live kørte 2.8.0. Loggen viste tre designs (version 56, 59 og 60), hvor `POST …/mockups:fromConfig` fejlede med `prodigi_failed` og tom detalje. Kaldet fik aldrig et HTTP-svar, og opgaven opgav ved første forsøg.

- **64.1 Prodigi prøver igen** ✅ (281ceaf): WordPress' egen fejlbesked logges (uden nøglen). Et kald uden svar prøves igen efter 30 sekunder, højst 3 gange i træk, og `fromConfig` venter op til 30 sekunder i jobbet.
- **64.2 "Lav mockups igen"** ✅ (281ceaf): knappen på et ventende design under Forslag, hvis mockups er fejlet. Projektejerens valg: kun når de er fejlet. Printful og Gelato lukker nu deres åbne opgaver ved en fejl (review).
- **64.3 Indsend i creatorens navn under "Se som creator"** ✅ (281ceaf): projektejerens valg: admin indsender, og designet går i den normale kø. Audit-loggen nævner admin.
- **64.4 Tests, docs, review og udgivelse:** integrationstest ✅, ADR-075-, ADR-080- og ADR-084-noter ✅, danske tekster ✅ og uafhængigt review ✅ (fund rettet før commit). Versions-bump 9faace8 og CI grøn. Testpakke sha256 `eeb176c1…` er testet ✅ på stg (projektejeren: "Det virker, tag 2.9.0"). Tagget `v2.9.0` på 9faace8 2026-12-01 ✅. Release-kørslen er grøn, og draft-ZIP'en er byte-identisk med testpakken (runs/2026-12-01-release-2-9-0).

---

## Fase 65 – Katalog og "Mine designs" med billeder ✅ (projektejerens ønske 2026-12-01; planlagt som version 2.10.0)

Creatorens katalog under "Designer" var en tekstliste, og "Design" oprettede straks en kladde. Nu ser creatoren det blanke produkt som produktbillede, før designet begynder.

Projektejerens valg (2026-12-01):

- **Billede:** det blanke produkt i standardfarven. Admin kan vælge et eget billede.
- **Klik:** åbner først en produktside.
- **Billederne laves på forhånd (tilføjet samme dag):** de laves ikke ved hver indlæsning. Admins browser tegner dem præcis som editoren, også PSD-scener. Det sker, når et grundprodukt gemmes eller importeres, og én gang for de eksisterende. Creators henter kun færdige billeder. Et billede fra en creators browser vises aldrig for andre.
- **"Mine designs":** en fane i Designer ved siden af "Katalog", vist som kort med billede.
  - Et design med mockups viser sit hovedbillede.
  - En kladde viser et lille preview, som browseren gemmer, hver gang kladden gemmes.

Trin:

- **65.1 Admins eget katalogbillede (server)** ✅ (7e25458):
  - migration 57 (`catalog_image` på grundproduktet);
  - admin-sektionen "Katalogbillede" (upload, udskift, fjern; PNG/JPEG højst 2000 px), audit som andre ændringer af grundproduktet;
  - creatorens oversigt får `default_color` og `catalog_image`, og creatoren må hente billedet som et af grundproduktets lag.
- **65.2 Forudlavede blanke billeder** ✅ (43c79db):
  - migration 58 (`blank_images`): et billede pr. side og farve (1000 px) og et kortbillede (480 px), knyttet til grundproduktets version;
  - admins browser tegner det, der mangler eller er forældet, når siden åbnes efter en gemning, og viser status. "Lav alle billeder igen" findes på siden, og "Lav de manglende billeder" for alle grundprodukter på listen;
  - creatoren henter kun færdige billeder, og intet tegnes i creatorens browser.
- **65.3 Katalog og produktside** ✅ (43c79db):
  - kort med billede, navn, "Fra"-pris og farveprikker;
  - produktsiden viser sider pr. farve, farvevalg, størrelser, priser, beskrivelse og admins note;
  - "Begynd at designe" opretter kladden, og editoren åbner i den valgte farve.
- **65.4 "Mine designs" som fane med billeder** ✅ (2e93c47):
  - fanerne "Mine designs" og "Katalog";
  - designs med mockups viser hovedbilledet;
  - kladder viser et lille billede, som browseren gemmer ved hver gemning (migration 59, `draft_preview`), og som kun creatoren ser.
- **65.5 Afslutning:**
  - danske tekster ✅, docs (ADR-125, API, DATABASE, product-designer, CHANGELOG) ✅;
  - uafhængigt review ✅ (fund rettet i e2ff905), versions-bump a28b031;
  - testpakke 2.10.0 (sha256 `ff12d40a…`) til projektejerens test på stg. Projektejeren 2026-12-01: der testes ikke længere på Local. Tag først efter projektejerens OK og grøn CI.

**Projektejerens test på stg 2026-12-01:** kataloget skal vise udbydernes færdige produktbilleder, ikke designfladen: AOP som mockup, plakater med miljøbillede og musemåtter med Prodigis scener. Projektejerens valg: bestil mockups af det blanke produkt hos udbyderen og kun i startfarven. Egne grundprodukter og de andre farver beholder de tegnede billeder.

- **65.6 Udbyderens billeder af det blanke produkt (server)** ✅:
  - migration 60 (`provider_photos`);
  - et job pr. grundprodukt, der bestiller mockups af et tomt design i startfarven hos Printful (v2 med de valgte mockup-stilarter), Gelato (de valgte positioner incl. miljøbilleder), Prodigi (de valgte scener) og Printify (de valgte kameraer) og gemmer højst 6 billeder;
  - en signeret rute til et gennemsigtigt PNG i printfladens form (Printful v2);
  - jobbet starter, når importen er færdig, med "Hent billederne fra udbyderen" på grundproduktet og med "Hent billederne til alle" fra listen.
- **65.7 Dashboard** ✅: kortet viser udbyderens første billede (efter admins eget katalogbillede), og produktsiden viser udbyderens billeder i startfarven.
- **65.8 Tests, docs og ny testpakke 2.10.0 til stg:** integrationstest for alle fire udbydere ✅ (Printful AOP-stilarter, Gelato skjult produkt, Prodigi scener og oprydning ved fejl, Printify midlertidigt produkt), danske tekster ✅ og docs ✅ (f216505); uafhængigt review, fund rettet i 02a006f; ny testpakke 2.10.0 c (sha256 `a94a70b9…`) til projektejerens test på stg. Tag på 02a006f først efter projektejerens OK og grøn CI.

---

## Fase 66 – Digitaliseringsgebyret ved kassen med creatorens egen kode ✅ (projektejerens ønske 2026-12-05; version 2.11.0)

Med creatorens egen rabatkode tæller creatorens linjer ikke som salg (ADR-068), så et gebyr trukket i saldoen (ADR-086) blev i praksis aldrig betalt af en creator, der kun køber selv. Projektejerens valg: gebyret lægges på ordren ved kassen, beløbet er inklusive moms, en annulleret eller refunderet ordre gør det ventende igen, og kun med creatorens egen kode (ADR-126). Version 2.11.0 rummer også rettelsen af kategoriforslag, der ikke blev vist på grund af sitets object cache (ff8a641).

- **66.1 Gebyret i kurven** ✅: linjen "Digitaliseringsgebyr" for de ventende gebyrer på creatorens produkter, når creatorens egen kode er anvendt (`DesignerFeeCheckout`); ordrens gebyrlinje gemmer gebyrerne.
- **66.2 Opkrævningen** ✅: gebyret markeres betalt på ordren (`paid`) i stedet for at blive trukket i saldoen; et træk fra en anden ordre betales tilbage; annulleret eller refunderet ordre gør det ventende igen.
- **66.3 Visning, tekster og docs** ✅: status og ordrelink på fanen Gebyrer, teksten i designeren, ADR-126, danske tekster.
- **66.4 Tests, review og testpakke 2.11.0:** integrationstest ✅; uafhængigt review ✅ (to fund rettet før commit: gebyret reserveres til en ubetalt ordre, og gebyrlinjens gebyrer trækkes aldrig i saldoen i samme job); versions-bump 5cc056b og testpakke 2.11.0 (sha256 `5918d3db…`) til projektejerens test på stg. Tag på 609bae0 (kun en testrettelse efter bumpet, samme pakkeindhold) efter projektejerens OK og grøn CI.

---

## Fase 67 – Mere retvisende broderibilleder ✅ (projektejerens ønske 2026-12-05; plan godkendt samme dag)

Vores tegnede broderi bevarer al fotodetalje. Gelatos syede resultat er digitaliseret: fine detaljer forsvinder, tynde streger bliver tykke satinsøjler, og hvert farvefelt ligger hævet for sig med sin egen stingretning. Gelatos support bekræfter, at det syede preview kun laves i Design Maker, og at intet API giver det. Projektejerens valg: admin kan uploade Gelatos billede ved godkendelsen, ét pr. broderet side og farve, og det erstatter hovedbilledet. Vores eget tegnede broderi efterligner et digitaliseret design. Et fotoagtigt billede på en broderet side giver en advarsel, ikke en blokering. Printfilen ændres ikke (gebyret følger filens SHA-256, ADR-086). Forenklingen sker kun i billedet (ADR-127).

- **67.1 Gelatos billede ved godkendelsen** ✅ (942c336): en upload pr. broderet side og farve på det ventende design under Forslag. Billedet erstatter hovedbilledet for den farve, og vores tegnede nærbillede af den farve fjernes.
- **67.2 Advarsel ved fotoagtige billeder** ✅ (a04595b): i trådpanelet og ved indsendelse, med en note om at broderibilledet er vejledende.
- **67.3 Tegnet broderi som et digitaliseret design:** udgår (projektejeren 2026-12-07). En kladdeordre hos Gelato giver Gelatos ægte syede billeder via API'et (fase 68 og 69), så vores tegning laves ikke om. Prøverne ligger i runs/2026-12-05-embroidery-preview-vs-gelato.
- **67.4 Docs og danske tekster** ✅ (med 68.5). Review, versionsbump og testpakke flyttes til 69.3, fordi fase 67, 68 og 69 udgives samlet som 2.12.0.

---

## Fase 68 – Gelatos syede billeder til godkendte produkter ✅ (projektejerens ønske 2026-12-07; version 2.12.0)

En prøve 2026-12-07 viste, at en kladdeordre hos Gelato giver Gelatos ægte syede billeder pr. farve på cirka 2 minutter. Det er det samme udseende som i Design Maker (runs/2026-12-07-gelato-draft-order-probe). Projektejerens regler: kladden laves altid til CCMerchs adresse i Aalborg, den må aldrig gennemføres, og den slettes bagefter. Projektejerens valg:
- billederne kommer direkte på produktet i butikken, og det kan fortrydes;
- "Opdater alle" overskriver også admins egne uploads;
- det ekstra billede pr. farve bliver Gelatos flade syede billede af broderiet (ADR-128).

- **68.1 Kladdeordrer i Gelato-klienten** ✅ (0f4d830): opret, læs og slet kun kladder, en fælles tjeneste der henter billederne, oprydning hvis en sletning fejler, og en kontakt i indstillingerne.
- **68.2 Opdater ét produkt** ✅ (0f4d830): et job pr. produkt, billederne byttes i butikken under produktlåsen, og det kan fortrydes.
- **68.3 Opdater alle** ✅ (0f4d830): et batchjob over alle broderede Gelato-produkter i butikken.
- **68.4 Fanen "Broderibilleder" under Forslag** ✅ (0f4d830).
- **68.5 Tests og docs** ✅ (tests i 0f4d830; docs, ADR-127 og ADR-128 og danske tekster i commit efter), også fase 67's docs og danske tekster.

---

## Fase 69 – Gelatos syede billeder automatisk ved indsendelse ✅ (projektejerens ønske 2026-12-07; version 2.12.0)

Et nyt broderet Gelato-design får Gelatos syede billeder via en kladdeordre, før det kan godkendes. Det bygger på fase 68 (ADR-128).

- **69.1 Kladde ved indsendelse:** en opgave i Gelato-mockupjobbet laver kladden, gemmer billederne på det ventende design (hovedbillede og det flade broderi pr. farve) og sletter kladden. Ved fejl bruges "Lav mockups igen". Designerens "Se det færdige produkt" laver også en kladde (projektejerens ønske 2026-12-07): Gelatos syede billeder af første farve i stedet for browserens tegning. Kladden slettes, når forhåndsvisningen ender. ✅ (0474af0)
- **69.2 Tests:** GelatoTest viser billederne før godkendelse, fejl og "Lav mockups igen", at et trykt design ikke får en kladde, at kontakten stopper det, og forhåndsvisningen med en kladde, der altid slettes. ✅ (0474af0)
- **69.3 Docs, review af fase 67–69, versionsbump til 2.12.0 og testpakke:**
  - docs ✅ (8de6408);
  - uafhængigt review ✅. Fundene er rettet (177f6cd, e12a929): kladden fra en lukket forhåndsvisning slettes af et job, et produkt der forlader butikken og et dødt job sletter deres kladde, Fortryd er sikret ved fejl undervejs, og udskæringernes Fortryd rører ikke de syede billeder;
  - versions-bump 8725b1b;
  - testpakke sha256 `72310ba4…` (runs/2026-12-07-test-package-2-12-0).

  ✅ Tagget `v2.12.0` på 8725b1b 2026-12-07 efter projektejerens OK på stg og grøn CI.

---

## Fase 70 – Leverandørens katalogfotos i alle farver ✅ (projektejerens ønske 2026-12-07; version 2.13.0)

Fase 65 bestilte kun leverandørens fotos af det blanke produkt i startfarven. De andre farver viste det tegnede billede, fx vandflasken, hvor kun Lime havde et rigtigt foto. Projektejerens valg: alle farver. Ét job pr. basisprodukt bestiller alle farver i samme kald hos Printful, Gelato og Printify. Prodigis API kan ikke vælge farve, så Prodigi beholder startfarven.

- **70.1 Tilstand og job pr. farve** ✅ (7af3dba): fotos gemmes pr. farve og hentes højst 2 farver pr. trin. En gammel tilstand med én farve læses og laves igen.
- **70.2 Dashboardet** ✅ (7af3dba): kataloget og produktsiden viser hver farves egne fotos, og kortet viser startfarvens.
- **70.3 Tests** ✅ (7af3dba): Gelato og Printify med alle farver, Prodigi kun startfarven, Printful med én farve, REST-formen, en tilstand fra 2.12 og Jest. Docs (API, DATABASE, product-designer) samme commit. ADR, CHANGELOG og danske tekster laves i 71.4.

---

## Fase 71 – Vægt pr. basisprodukt ✅ (projektejerens ønske 2026-12-07; version 2.13.0)

Pluginet kender ingen vægt i dag. Projektejerens valg: vægten sættes pr. basisprodukt og skrives på WooCommerce-produktet og alle varianter, også på produkterne i butikken. Udgangspunktet er projektejerens tabel for fragt til udlandet (mønster = kg, første match vinder), som en redigerbar indstilling. Legacy-produkter uden for designeren berøres ikke.

- **71.1 Felt og regler** ✅ (638215c): migration 61 (`weight_grams`, i gram), vægtreglerne under designerens indstillinger, feltet "Vægt (kg)" med forslag efter reglerne og en engangs-udfyldning af basisprodukter uden vægt. Et ord på 4+ bogstaver rammer også sidst i et sammensat ord ("Vandflaske", "Kaffekrus").
- **71.2 Skrives på WooCommerce** ✅ (638215c): ved godkendelse og med et job pr. produkt i butikken, når en vægt ændres. Omregnes til butikkens vægtenhed. Et tomt felt fjerner vægten.
- **71.3 Tests og faste lister** ✅ (638215c): unit (regler, writer, enheder) og integration (formular, audit, udfyldning i portioner, job til butikken), schema 60 → 61 overalt. DATABASE.md samme commit.
- **71.4 Docs, review af fase 70–72, versionsbump til 2.13.0 og testpakke** ✅ (d2f3ef2, f646811): ADR-129–131, CHANGELOG, danske tekster, Gelato-vagten mod ens billednavne og review-rettelserne (d2f3ef2); bump (f646811); testpakke sha256 `c638858e…` (runs/2026-12-07-test-package-2-13-0). 2.13.0 rummer også rettelsen af billederne under "Mine designs" (3785cb0). Tag efter projektejerens OK på stg og grøn CI.

---

## Fase 72 – Opdater produktnavne efter basisproduktets navn ✅ (projektejerens ønske 2026-12-07; version 2.13.0)

Et designerprodukt hedder "Creator Basisprodukt - Tilføjelse" (ADR-102). Creatoren kan altid selv ændre tilføjelsen. Når admin omdøber et basisprodukt, beholder de eksisterende produkter i dag det gamle navn. Projektejerens valg: en knap "Opdater produktnavne" på basisproduktet, som giver alle dets designerprodukter basisproduktets nuværende navn. Det gælder både versionerne og navnet i butikken. Creatorens navn og tilføjelse røres ikke.

- **72.1 Omdøbning** ✅ (7bd9c86): et baggrundsjob pr. basisprodukt, efter mønstret i `DesignerNameSeparator`, under produktets lås og kun gennem writeren på vagtens bevis. Legacy-produkter røres aldrig. Handlingen audit-logges. Det gamle navn genkendes ud fra basisproduktets navne i audit-loggen, det længste først, så et gammelt navn med " - " deles rigtigt. Et ukendt navn og et optaget nyt navn bliver stående og logges.
- **72.2 Tests og docs** ✅ (7bd9c86): unit (navnelogikken) og integration (knap, kø, versioner, butik, audit, idempotens), faste lister (audit, jobs), product-designer.md. ADR i 71.4.

---

## Fase 73 – Broderede Gelato-sider findes uanset trådfarve ✅ (projektejerens ønske 2026-12-07; version 2.13.1)

Projektejerens test af 2.13.0: kasketten (skabelon 82130eaf…) med fire scener fik kun front og venstre side. Gelato syr markørerne i sine trådfarver. Cyan kom tilbage hvid, og grøn kom tilbage olivengrøn og blev læst som venstre (runs/2026-12-07-cap-back-right). Projektejerens valg: ét markør-produkt pr. side ved broderi.

- **73.1 En markør-render pr. side** ✅ (79148fc): `GelatoCatalog` giver `marker#<nummer>` for en skabelon med flere sider, hvor mindst én er broderet, og kun den side får sin markør. `ImageProbe::markers()` med `$any` regner alt, der adskiller sig fra det blanke billede, som den side. `CatalogImport` måler hver render for sig. Trykte skabeloner, formatgrupper og en import, der allerede er i gang, er uændrede.
- **73.2 Tests og docs** ✅ (79148fc; uafhængigt review: ét fund rettet før commit, "Prøv igen" på en import fra 2.13.0 genkender broderede sider på navnet): unit (alle trådfarver, også mørke) og integration (kasketsagen: begge sider fundet i olivengrøn og hvid tråd, én render pr. side; en trykt skabelon beholder én). ADR-132, CHANGELOG, product-designer.md og danske tekster.
- **73.3 Udgivelse** ✅ (b9cac9e): versionsbump til 2.13.1 og testpakke sha256 `183095f6…` (runs/2026-12-07-test-package-2-13-1). Projektejeren har testet pakken på stg ("kasketten har alle 4 sider"), og CI er grøn. Tagget `v2.13.1` på b9cac9e 2026-12-07.

---

## Fase 74 – Brug et broderet design på et andet produkt ✅ (projektejerens ønske 2026-12-07; version 2.14.0, tagget på 86922a02)

Et broderet design, fx tekst på en hue, skal kunne bruges på fx kasketten fra samme leverandør, uden et nyt digitaliseringsgebyr. Projektejerens valg:
- samme mål i mm;
- intet nyt gebyr for samme broderi, også når det er lidt større eller mindre (op til 10 %);
- kun basisprodukter fra samme leverandør med broderi;
- huens front må bruges på kaskettens front;
- designet skal kunne hentes ind på det produkt, man står på.

- **74.1 Samme broderi, ét gebyr** ✅ d6b352a: gebyret får broderiets form (`EmbroiderySignature`) i den nye kolonne `content_shape` (migration 62). Formen består af tekst, skrift, farver, tråde, sting og placering i forhold til hinanden samt størrelsen i mm. En form, der er ens og højst 10 % større eller mindre, genbruger det eksisterende gebyr. Gebyrer fra før får deres form ved creatorens næste godkendelse, ud fra printfilen.
- **74.2 "Brug på et andet produkt"** ✅ d6b352a: fra "Mine designs" og editoren laves en ny kladde på det valgte produkt. Hver broderet side lander på samme side (front til front), ellers på den første ledige broderede side. Den beholder sine mm og centreres. Kun et design, der ikke kan være der, gøres mindre, og creatoren får besked. Tryk og baggrunde kommer ikke med.
- **74.3 "Hent design fra et andet produkt"** ✅ d6b352a: i editoren hentes et af creatorens andre broderede designs ind i kladden. Det erstatter kun de sider, det lander på. Kladdens andre sider, farver, størrelser og fortjeneste bliver.
- **74.4 Tests og docs:** ✅ d6b352a — unit (form, tolerance, leverandør, flytning, drejede og skjulte elementer, fletning), integration (ét gebyr på tværs af produkter, gebyr fra før, REST begge veje) og Jest. ADR-133, DATABASE.md, API.md, product-designer.md, CHANGELOG og danske tekster. Uafhængigt review: fund rettet før commit (leverandøren i formen, tråde/sting og farvedesigns ved hentning, drejede/skjulte elementer, clipart kun på samme basisprodukt, lås mod dobbelte gebyrer, gebyrer fra før uden fil).
- **74.5 Udgivelse:** sammen med fase 75 og 76 i 2.14.0: versions-bump 86922a02 og testpakke sha256 `3b0bb60f…` (runs/2026-12-08-test-package-2-14-0); ✅ tagget `v2.14.0` på 86922a02 2026-12-08 efter projektejerens OK på stg og grøn CI.

---

## Fase 75 – Creatorens produktønsker ✅ (projektejerens ønske 2026-12-07; version 2.14.0, tagget på 86922a02)

Creatorerne skal kunne sende ønsker om nye produkter ind, så vi kan se, hvilke produkter vi skal lave. Projektejerens svar 2026-12-08: kun admin ser alle ønsker, en klokke-besked til alle, der har ønsket det, når produktet er lavet, og ét billede pr. ønske (ADR-135).

- **75.1 Ønsket** ✅ (438faaf): en formular i dashboardet under Produktdesigner ("Ønsk et produkt"). Felterne er produkttype (fx hættetrøje, krus, kasket), en fritekst med beskrivelse, et link til et eksempel og evt. et billede. Det er `/me`-scopet (ADR-007), og der er en grænse for, hvor mange ønsker en creator kan sende pr. døgn.
- **75.2 Godkendelser** ✅ (438faaf): ønskerne bliver en fane på "Forslag" (filteret `merchboard_approval_tabs`). Admin kan markere et ønske som "Overvejes", "Laves" eller "Ikke nu" og skrive en note til creatoren. Leverandørnavne vises aldrig for creatoren.
- **75.3 Overblik** ✅ (438faaf): samme ønske fra flere creatorer kan samles ("+1"), så admin kan se, hvad der efterspørges mest. Creatoren ser sine egne ønsker og deres status, og en ændring giver en notifikation (klokken).
- **75.4 Tests og docs** ✅ (438faaf; uafhængigt review, fund rettet før commit): tabellen `merchboard_product_wishes` (migration 63), audit-handlingerne `designer_wish_submitted` og `designer_wish_answered`, tre klokke-beskeder, faste lister i testene, integration (REST, grænser, grupper, svar, aktivering, billedet kun for admin, sletning af creator) og Jest. ADR-135, DATABASE.md, API.md, product-designer.md, CHANGELOG og danske tekster.
- **75.5 Udgivelse:** sammen med fase 74 og 76 i 2.14.0: versions-bump 86922a02 og testpakke sha256 `3b0bb60f…` (runs/2026-12-08-test-package-2-14-0); ✅ tagget `v2.14.0` på 86922a02 2026-12-08 efter projektejerens OK på stg og grøn CI.

---

## Fase 76 – Gelatos syede billeder på alle broderede sider ✅ (projektejerens ønske 2026-12-08; version 2.14.0, tagget på 86922a02)

Et design broderet på flere sider, fx kasketten med front, bag og sider, viste "Ikke understøttet: kun designs broderet på én side får Gelatos billeder". Projektejeren: "Det er ALLE sider som skal have designet broderet".

- **76.1 Prøve hos Gelato** ✅ (runs/2026-12-07-gelato-multi-side-probe): to kladder af kasketten til CCMerchs adresse, aldrig gennemført, slettet. Én linje med alle fire filer giver kun fronten og et tomt fladt billede. Én linje pr. side giver hver sides syede broderi, men produktbilledet viser altid kasketten forfra.
- **76.2 Alle broderede sider** ✅ (d378a8c; ADR-134): kladden får en linje pr. farve og side. Hver side får sit syede broderi som nærbillede, og kun den første side får Gelatos produktbillede. Siderne lægges ind én pr. runde, både i butikken ("Hent syede billeder"), ved indsendelse og i designerens forhåndsvisning.
- **76.3 Tests og docs** ✅ (d378a8c; uafhængigt review, fund rettet før commit: ventetid efter antal linjer, kun frontens linjer venter på produktbilledet, audit pr. side, fortryd afvises under et job, nye forsøg i indsendelsesopgaven): integration med flere broderede sider (butik, indsendelse, forhåndsvisning), ADR-134, product-designer.md, CHANGELOG og danske tekster.
- **76.4 Udgivelse:** sammen med fase 74 og 75 i 2.14.0: versions-bump 86922a02 og testpakke sha256 `3b0bb60f…` (runs/2026-12-08-test-package-2-14-0); ✅ tagget `v2.14.0` på 86922a02 2026-12-08 efter projektejerens OK på stg og grøn CI.

---

## Fase 77 – Broderiets nærbilleder kommer ikke på produkterne ✅ (projektejerens ønske 2026-12-08; ADR-136; version 2.14.1, tagget på b7d62b7a)

**Ønsket:** "På f.eks. Caps ligger den billedet af broderingen ind for hver variant - billedet af selve broderingen må ikke kommet med på produkterne". Præciseret samme dag: "Alle close ups, som viser kun broderiet skal ikke på produktet".

**Trin:**
- **77.1 Rettelsen** ✅ (85c00f50): `DesignerImages::order()` springer alle nærbilleder (`_close-<side>`) over, ved godkendelse, valg af hovedbillede og "Hent syede billeder". Nærbillederne vises stadig i godkendelsen og i dashboardet.
- **77.2 Produkter i butikken** ✅ (85c00f50): engangsjobbet `merchboard_designer_close_ups` (`DesignerCloseUpCleanup`) skriver billederne om på produkter med nærbilleder.
- **77.3 Tests og docs** ✅ (85c00f50): unit- og integrationstests, ADR-136, CHANGELOG og product-designer.md.
- **77.4 Udgivelse:** 2.14.1: versions-bump b7d62b7a og testpakke sha256 `57e56a7f…` (runs/2026-12-08-test-package-2-14-1); ✅ tagget `v2.14.1` på b7d62b7a 2026-12-08 efter projektejerens OK på stg og grøn CI.

---

## Fase 78 – Hele Prodigis katalog som grundprodukter, med alle varianter ✅ (projektejerens ønske 2026-12-11; ADR-137; 2.15.0 blev aldrig tagget og er udgivet i 2.16.0, tagget på 47876cb3)

**Ønsket:** "Lige nu kan vi ikke tilføje alle andre produkter, så vi kun kan tilføje musemåtten". Senere samme dag: "Vi skal kunne hente alle produkter ind fra Prodigi" og "så vi kan oprette alle produkter med alle varianter muligt hvis creator ønsker det".

**Undersøgelsen** (kun læsekald, runs/2026-12-11-prodigi-catalogue) omfatter alle 273 produkter. Siderne blev læst, men:
- 131 produkter blev ét grundprodukt pr. trykstørrelse;
- tøj fik én størrelse (94);
- ramme, glas, passepartout og papir tabte 1.854 SKU'er (81);
- 24 produkter blev afvist på grund af tomme trykområder, mål der mangler, over 2.000 mm eller over 24 formater;
- 6 produkter har ingen SKU'er hos Prodigi.

**Projektejerens valg:**
- Ekstra valg bliver til alle kombinationer sammen med farven.
- Der må være over 60, både på grundproduktet og for creatoren.
- Der er stadig én WooCommerce-variant pr. farve og størrelse, og varianterne skrives i portioner med en målt grænse (omkring 2.000).

**Trin:**
- ✅ **78.1 Katalogdata** (0936a576): størrelser fra `attributeOptions`, kombinationer som første akse, formatsider (ADR-115) via en fælles `FormatGroups`. SKU'er uden trykområde springes over, og mål, der mangler, tages fra produktets mål.
- ✅ **78.2 Importen** (0936a576): flade sider beholder farver og formater. Tryk op til 5.000 mm, op til 200 formatsider, og importformularen viser antal. Varianter ud over 200 sider udelades og tælles. Designeren viser mere end 8 sider i en rullemenu. Genafspilningen af de 273 gemte svar gav et brugbart produkt for 266; de 6 uden SKU'er og ansigtsmasken uden trykområde afvises.
- ✅ **78.3 Alle varianter** (ba4c684f, a4fae778, dff5376d):
  - Grundprodukter kan have op til 500 kombinationer og 1.000 størrelser (sat i 78.1).
  - Prodigis koder i kombinationsnavnene (fx papiret "Bap") er oversat til læsbare navne (projektejeren 2026-12-11).
  - Varianterne skrives i portioner på 200 pr. kørsel. Efter 12 runder skrives resten på én gang.
  - Kun de par af farve og størrelse, Prodigi laver, bliver varianter.
  - Creatoren kan højst vælge 2.000 varianter. Dashboardet tæller varianterne, og lange lister kan søges.
  - Farver, der ser ens ud, tegnes én gang. Det gælder både katalogbillederne og mockups ved indsendelse; ved indsendelse får de andre farver en kopi.
  - Grænsen på 2.000 er ikke målt, fordi integrationsmiljøet ikke har WooCommerce. Den og produktsidens hastighed ses i stg-testen.
- ✅ **78.4 Mockups** (ed1a2fa5): SKU pr. sides størrelse; et afvist trykområde beholder creatorens billede. Intet er kørt mod Prodigi; scenerne ses i stg-testen.
  - Tilføjet af projektejeren 2026-12-11: kun de mockup-scener, produktet faktisk har, hentes og tilbydes.
  - Prodigis API kan ikke liste et produkts scener; det er tjekket i OpenAPI-filen fra 2026-12-11. De fem kendte (HeadOn, Angled, HeadOnTech, AngledTech, CloseUp) blev fundet ved at prøve på musemåtten.
  - Prodigis egen liste (prodigi.com/mockups/#availability, læst 2026-12-11) nævner cirka 60 produkter med mockups, fx rammer, lærreder, plakater, krus, puder, tæpper og notesbøger. Den har ingen scenenavne.
  - Prøvet på hele kataloget 2026-12-11 (runs/2026-12-11-prodigi-scenes; arket og alle testmockups er slettet): 71 af 273 produkter giver mockups.
  - **Projektejerens beslutning 2026-12-11:** i stedet for at gætte navne bruges projektejerens kortlægning `prodigi-mockups/produkter-scener.json` som fast kilde. Den har scenerne pr. SKU, parametre, krav og danske navne. Prodigis billedtjeneste lister ikke længere scener (ukendte scener giver 204), så listen kan kun opdateres med kortlægningens `opdater.js`.
  - Plugin'et har en kompakt udgave, `Providers/prodigi-scenes.json`, bygget med `node bin/prodigi-scenes.mjs <produkter-scener.json>`. Den har 50 produkter med navngivne scener, 24 med kun et antal, og 195 uden mockups eller SKU'er. Et produkt, listen ikke kender, får Prodigis standardscene.
  - "Hent billeder af det blanke produkt" prøver kun de listede scener på startfarvens SKU (helst en kortlagt SKU) med et blankt ark. For de 24 produkter med kun et antal prøves kandidaterne (`scenenavne_set_uden_produkt`), indtil antallet er nået. Scener, Prodigi laver, gemmes som `prodigi_available`. En scene, der giver 422, er ikke med. Testmockups og arket slettes igen.
  - Admin vælger blandt de fundne scener, eller blandt de listede, før billederne er hentet. Navnene er på dansk fra listen. CloseUpTech er nu med.
  - Mockups bestilles kun for valgte scener, som er listet for varianten. Afviser Prodigi en scene (422) eller et trykområde (400) for en SKU, beholder siden creatorens billede, og scenen huskes som afvist for den SKU (`prodigi_refused`). Produkter uden mockups spørges aldrig.
  - Hver side bruger en SKU i en størrelse, siden hører til.
  - Prodigis v5 `mockups:fromConfig` tager kun SKU, trykområde og scene. Kortlægningens parametre (color, mountColor, wrap, orientation) kan derfor ikke sendes med.
- ✅ **78.5 Tests, docs og udgivelse** (c78d8e60): ADR-137, review og 2.15.0-testpakke. Tag efter projektejerens OK på stg og grøn CI.
  - Tests med Prodigis rigtige dataformer: tøj som én SKU i alle størrelser, rammer med passepartout som formatsider, SKU uden trykområde, trykområde uden mål, stort lærred og produkt uden SKU'er.
  - Det uafhængige review fandt fire fejl, som er rettet:
    - en formatsides mockups blev også bestilt for værdier uden for siden;
    - "g/m²" i et navn gav en ugyldig farvenøgle;
    - de andre leverandører fik den nye grænse på 5.000 mm og har fået 2.000 mm igen;
    - gamle grundprodukter mistede deres valgte scener.
  - To fejl blev fundet ved testene:
    - dagbøgernes ryg (kun højde) fik bogens fulde bredde og udelades nu;
    - lærredet på 665 × 970 mm blev afvist på grund af en afrunding.
  - Udkast til spørgsmål til Prodigi (6 produkter uden SKU'er, sceneliste, attributter i `fromConfig`, ryggens bredde, ansigtsmasken) ligger i runs/2026-12-11-prodigi-question.

---

## Fase 79 – Prodigi: kun varianter med mockups, produktionssted EU før GB, og rigtige mockups og designfelt ved første oprettelse ✅ (projektejerens ønske 2026-12-12; ADR-138–141; version 2.16.0, tagget på 47876cb3)

**Målet:** mockups og designfelt er rigtige første gang, et Prodigi-grundprodukt oprettes. Kun varianter, som projektejerens liste siger har mockups, kan vælges og bruges. Varianterne kan prioriteres og begrænses efter produktionssted: EU først, så GB. Fase 78 er færdig og genåbnes ikke.

**Kilden** er projektejerens nye liste i `CCMerch-Elementor/prodigi-mockups/` (kun læsning):
- `produkter-scener.json` (skema `ccmerch.prodigi-mockups/1`);
- `varianter-scener.json` (skema `ccmerch.prodigi-varianter/1`). Den afgør, om en SKU må bruges.

| Liste | Antal |
| --- | --- |
| Produkter | 273: 86 med mockups, 181 uden, 6 uden SKU'er |
| Varianter (SKU'er) | 6.332: 3.159 med mockups, 3.173 uden |
| Scenenavne / scenesæt | 98 / 90 |

Reglen gælder pr. SKU, aldrig pr. produkt. Beslutningerne står i ADR-138 til ADR-141.

**Trin:**
- ✅ **79.1 Importfil** (f5953f0b). `node bin/prodigi-scenes.mjs <produkter-scener.json> <varianter-scener.json> [variants.json]`.
  - Resultat 2026-12-12: 273 produkter, 86 med mockups, 3.159 SKU'er med mockups og 98 scenenavne. Alle SKU'er har produktionssted fra v5-snapshottet 2026-12-11.
  - Projektejeren 2026-12-12: listen er sandheden. Kandidatnavnene og Prodigis standardscene er fjernet, og katalogbillederne bestiller listens scener direkte.
  - Forkert skema afvises tydeligt.
  - Det nye format pr. produkt er `{ scenes, sets, skus: {SKU: sætnummer | "none"}, area: {SKU}, areas: {SKU: [...]}, regions: {SKU: [...]}, labels }` og `{ none: true }` for produkter uden mockups.
  - Formatet får et nyt nummer, så en gammel fil afvises.
  - Scenenavne følger stadig `^[A-Za-z_]{1,40}$`.
  - Den genererede JSON committes, og scriptet testes med fixtures.
- ✅ **79.2 Kun SKU'er med mockups (ADR-138)** (88c6ab0e).
  - Importlisten viser alle produkter med mockups på én side (86), og produkter uden vises ikke. Et produkt uden brugbar SKU afvises med `prodigi_no_mockups`.
  - De fravalgte varianter gemmes som `prodigi_removed` og vises før og efter importen, sammen med stederne pr. SKU (`sku_regions`). Et ældre grundprodukt viser sine varianter uden mockups. De beholdes, og deres sider får designerens billede.
  - En SKU med et sæt får sættets scener. En SKU med "none" eller en SKU, listen ikke kender, kan ikke vælges. Den ukendte vises i admin som "Ny variant hos leverandøren – kør mockup-listen igen".
  - Et produkt, listen ikke kender eller markerer uden mockups, vises ikke som muligt grundprodukt.
  - Importlisten viser "X af Y varianter kan bruges".
  - Importen opretter kun brugbare varianter. De fravalgte vises i admin med årsag.
  - Billed- og startvarianten er altid en SKU med mockups.
- ✅ **79.3 Produktionssted (ADR-139)** (22bfe1c3).
  - Resultat: importen opretter alle SKU'er med mockups; valget skjuler varianter for creatoren og i butikken (jobbet `merchboard_designer_variants`, privat, aldrig slettet). Importlistens valg følger med til importformularen. Danske tekster kommer ved fasens i18n-kørsel.
  - `manufacturingRegions` pr. SKU gemmes på grundproduktet.
  - Flervalget "Produktionssted" har muligheder fra data, danske navne og koden i parentes, "Vælg alle"/"Ryd", mindst ét valg og EU+GB som standard. Prioriteten kan flyttes med pile.
  - Flervalget findes tre steder: Prodigi-indstillingerne (standard), toppen af importlisten (filtrerer straks) og hvert grundprodukt.
  - Tilstandene er "Kun de valgte" (standard) og "Foretræk de valgte".
  - En ændring på et grundprodukt skjuler varianter uden for valget uden at slette dem, og admin får en liste.
  - "Laves i: EU" vises pr. variant i admin. Kunder ser det aldrig.
  - Et pristilbud (`POST /quotes/order`, ingen ordre) til DK pr. region viser `fulfillmentLocation` i admin.
- ✅ **79.3a Egne SKU-valg (ADR-139 punkt 11)** (08b7860d).
  - Grundproduktet viser alle SKU'er med varianter, "Laves i" og status, og et flueben pr. SKU slår den til eller fra uanset produktionsstedet.
  - Kun afvigelserne gemmes og bliver stående, når produktionsstedet ændres. "Følg produktionsstedet igen" fjerner dem.
  - Søgning, filtre (status, sted), 200 rækker ad gangen og en tæller. Mindst én SKU skal være i brug, også efter et nyt produktionssted.
  - Fravalgte varianter skjules for creatoren og i butikken, aldrig slettet.
- ✅ **79.4 Mockups rigtigt første gang (ADR-140)** (db0d8a64).
  - Billed-SKU'en er den første SKU med mockups i den højest prioriterede region.
  - Trykområdet tages fra `area[SKU]`, og ved 422 prøves de andre områder. Det område, der virkede, gemmes.
  - Afvisningsnøglen bliver `sku|trykområde|scene`, og gamle nøgler slettes.
  - Et tomt svar er ikke endeligt: der prøves igen op til 3 gange med stigende ventetid.
  - Der prøves igen ved timeout, 5xx, 429 og 409. Pollbudgettet er synligt, og det logges, når det slipper op.
  - Grundproduktets leverandørdata skrives atomisk.
- ✅ **79.5 Designfelt (ADR-141)** (d1e1603f).
  - Admin advarer om sider, der falder ud ved `MAX_SIDES`, om formater over `BaseView::MAX_MM` og om SKU'er uden trykområde. Det logges, når `ProdigiApi::MAX_ROWS` nås.
  - Ingen bleed i denne fase; felterne viser "uden bleed".
  - Mockup-området er det område, designfeltet bygges på.
- ✅ **79.6 Tests** (e1186db4, grønne før stg): scriptet, `listed`, SKU-valg på tværs af størrelser og regioner, flervalget og begge tilstande, READY_ACTION → katalogbilleder, nye forsøg ved 409, timeout og 5xx, pollbudgettet, afvisning pr. side og advarslerne. Fixtures er rammer, kalendere og kort.
- ✅ **79.7 stg (aldrig live).** Testpakken sha256 `15141b09…` (6b9f29f3) testet af projektejeren på stg 2026-12-13 ("Det virker nu, tag 2.16.0"); tagget `v2.16.0` på 47876cb3 efter grøn CI.
  - Ny version på stg. Projektejeren indtaster nøglen. Kun assets, `mockups:fromConfig`, GET af mockups og pristilbud.
  - Oprettes i første forsøg: rammer, kalender, kort, spillemåtte, Dibond 20×20 og et produkt med flere trykområder.
  - Scenerne bekræftes pr. scenesæt med projektejerens OK og en grænse pr. minut.
  - `fulfillmentLocation` for DK og flervalget prøves.
  - Rapport med skærmbilleder.
- ✅ **79.8 Faste regler** (465941e9).
  - Intet på live-siden, før projektejeren har godkendt det konkrete forslag.
  - Kunder ser aldrig "Prodigi" (tekst, billeder, filnavne, metadata); wp-admin må gerne.
  - Ingen konti, vilkår eller ordrer, og API-nøgler indtastes kun af projektejeren.
  - Nye varianter hos Prodigi: projektejeren kører `node opdater.js --alle` og `node liste.js` i `prodigi-mockups/` og derefter `node bin/prodigi-scenes.mjs …` her.

---

## Fase 80 – Creatorernes adgang til grundprodukter ✅ (projektejerens ønske 2026-12-13; ADR-142; 2.16.1 blev aldrig tagget og er udgivet i 2.16.2, tagget på bf107463)

**Målet:** et aktivt grundprodukt kan være åbent for alle creatorer, skjult for alle eller kun åbent for udvalgte creatorer. Beslutningen står i ADR-142.

**Projektejerens valg:** når en creator mister adgang, spærres kun nye designs. Kladder, indsendelse og "Ændr design" på det, creatoren allerede har lavet, virker som i dag, og produkterne bliver i butikken.

**Trin:**
- **80.1 Data:** migration 64. Kolonnen `creator_access` (`all`, `none`, `chosen`; standard `all`) på grundprodukterne og tabellen `merchboard_designer_base_creators` (grundprodukt, creator). Ryddes med creatoren og ved afinstallation. ✅ (d59ea2ca)
- **80.2 Admin:** på grundproduktet vælges "Alle creatorer", "Ingen (skjult)" eller "Udvalgte creatorer" med en liste over creatorer. Listen over grundprodukter viser adgangen. ✅ (d59ea2ca)
- **80.3 Creatorer:** grundprodukter uden adgang vises ikke i kataloget. Nyt design, "Dupliker" og "Flyt design" til dem afvises. Et grundprodukt, creatoren allerede har designs på, bliver i listen, så kladderne kan redigeres. ✅ (d59ea2ca)
- **80.4 Tests, docs og udgivelse:** integrationstests i CI, Jest, ADR-142, DATABASE, feature-dokument, CHANGELOG, oversættelser, bump til 2.16.1 og testpakke. Tag først efter OK på stg og grøn CI. ✅ (d59ea2ca, e63dfed3; testet på stg og udgivet i 2.16.2)

---

## Fase 81 – Et tredje valg på grundprodukter, fx skærmbeskyttelse ✅ (projektejerens ønske 2026-12-22; ADR-143; 2.17.0 blev aldrig tagget og er udgivet i 2.20.0, tagget på 1b82cb42)

**Målet:** et grundprodukt kan have ét valg mere end farve og størrelse, fx "Skærmbeskyttelse: Uden/Med" på WOYC's Tough Cases. Hver værdi har sit eget tillæg og kan nøjes med nogle størrelser. Beslutningen står i ADR-143.

**Projektejerens valg:**
- admin definerer valget, og Printify-importen foreslår det;
- tillægget er en del af grundprisen;
- en kontakt pr. grundprodukt, hvor "Creator vælger" er standard.

**Trin:**
- **81.1 Data:** migration 65 (`extra_choice` på grundprodukterne, `extras` på versionerne) og `BaseExtra`. ✅ (18d22498)
- **81.2 Admin og import:** sektionen "Ekstra valg" på grundproduktet og forslaget ved Printify-importen. ✅ (18d22498)
- **81.3 Butik og priser:** tredje egenskab, kun gyldige kombinationer, tillæg i priserne pr. størrelse, genprisning og afregning. ✅ (18d22498)
- **81.4 Creatorens designer:** afkrydsning af værdierne med tillæg og varianttælleren. ✅ (18d22498)
- **81.5 Tests, docs og udgivelse:** tests, ADR-143, DATABASE, feature-dokument, API, CHANGELOG, oversættelser, review, bump til 2.17.0 og testpakke. Tag først efter OK på stg og grøn CI. Bygget, reviewet og bumpet ✅ (18d22498); højere tillæg venter 14 dage som grundpriser ✅ (bf0e9202, projektejerens valg); testet på stg med 2.20.0 og udgivet i den.

## Fase 82 – Printify-billeder pr. model ✅ (projektejerens ønske 2026-12-22; ADR-144; 2.18.0 blev aldrig tagget og er udgivet i 2.20.0, tagget på 1b82cb42)

**Målet:** på Printify-produkter, hvor størrelserne er forskellige ting (fx 92 telefonmodeller), viser kataloget og butikken hver models eget billede. En probe 2026-12-22 viste, at Printify laver ét billede pr. model, men at vinklerne afhænger af modellen.

**Projektejerens valg:**
- hovedbilledet vælges efter en prioriteret liste af vinkler, ellers Printifys standard;
- kontakten "Billeder pr. model" pr. grundprodukt er slået fra som standard;
- "Med skærmbeskyttelse" viser front-bundle, ellers billedet uden beskyttelse.

**Trin:**
- **82.1 Indstilling:** kontakten og den prioriterede liste på grundproduktet. ✅ (15f6c2fd)
- **82.2 Regler:** valget af billede pr. model (`PrintifyModels`, `PrintifyCatalog::model_photos()`). ✅ (15f6c2fd)
- **82.3 Katalog:** blanke billeder pr. model (`PrintifyModelPhotos`) og valget "Se en model" på produktsiden. ✅ (15f6c2fd)
- **82.4 Butik:** mockups pr. model efter farvernes billeder, som variationsbilleder. ✅ (15f6c2fd)
- **82.5 Tests, docs og udgivelse:** tests, ADR-144, docs, oversættelser, review, bump til 2.18.0 og testpakke. Tag først efter OK på stg og grøn CI. Bygget og reviewet (11 fund rettet før commit 15f6c2fd), bumpet til 2.18.0, formrettelsen i 3697b45c; testet på stg med 2.20.0 og udgivet i den.

## Fase 83 – Ét design på tværs af former og Printifys skabeloner ✅ (projektejerens ønske 2026-12-22; ADR-145; 2.19.0 blev aldrig tagget; afløst af fase 84 og udgivet i 2.20.0, tagget på 1b82cb42)

**Målet:** på produkter med flere former af printfelt (fx 92 telefonmodeller i 5 former) designer creatoren én gang, og systemet tilpasser til de andre former. Printifys skabeloner kan vises over printfeltet. Beslutningen står i ADR-145.

**Projektejerens valg:**
- tilpasningen "Fyld feltet";
- "Automatisk + kan rette": en form kan få sit eget design;
- skabeloner er valgfri: uden dem bruges de automatiske billeder som i dag, ellers et ZIP-link eller en ZIP-fil.

**Trin:**
- **83.1 Ét design på tværs af formerne:** formgrupper (`ShapeGroups`), linket `shape:<placering>`, fyld som standard, eget design pr. form. ✅ (f9e0c40d)
- **83.2 Skabeloner:** link eller upload på grundproduktet, matchning på navn og pixelmål, overlay i designeren. ✅ (f9e0c40d)
- **83.3 Se det færdige produkt pr. model:** `size` på preview og valget "Model". ✅ (f9e0c40d)
- **83.4 Tests, docs og udgivelse:** tests, ADR-145, docs, oversættelser, review, bump til 2.19.0 og testpakke. Bygget og reviewet (4 fund rettet før commit f9e0c40d), bumpet til 2.19.0, upload rettet i 4a4ace06. Projektejeren testede på stg 2026-12-22: skabelonerne har tekst, og kun 51 af 92 modeller har en. Beslutning: 2.19.0 tagges ikke; fase 84 tænker designet om pr. model og udgives som 2.20.0.

## Fase 84 – Design og tjek pr. telefonmodel med egne figurer ✅ (projektejerens ønske 2026-12-22; ADR-146; version 2.20.0, tagget på 1b82cb42)

**Status:** bygget 2026-12-22 (84.1–84.4 i 66db9280, ADR-146), review-rettelser, egne skabeloner og wrap around i f26ed7ab, bumpet til 2.20.0, rettelser fra testene på stg til og med 1b82cb42. Tagget `v2.20.0` på 1b82cb42 efter projektejerens OK og grøn CI på main (86acf3c4); udkastets ZIP er identisk med den testede pakke (sha256 `6c18646f…`).

**Målet:** på produkter, hvor hver størrelse er sin egen ting (fx Tough Cases med 74 telefonmodeller), designer creatoren én gang og kan tjekke og rette designet pr. model. Hver model har sin egen figur: omrids, sikker zone og kamerahul, tegnet af os uden tekst. Figurerne kommer automatisk ved import, og nye telefoner kan hentes ind uden håndarbejde. Afløser formgrupperne fra fase 83.

**Projektejerens valg 2026-12-22:**
- "Ét design, tjek og ret pr. model": ikke grupper;
- "Egne figurer + editor": vi tegner selv figurerne, og admin kan rette dem;
- 2.19.0 tagges ikke;
- målingen ud fra Printifys "front"-billeder bygges ind i importen, uden AI.

**Grundlag (målt 2026-12-22):**
- Printifys API har ingen skabelon eller maske, og designerens overlay ligger bag login. Det bruges ikke.
- En prøve med et måledesign (grøn flade, sorte linjer for hver 10 %, magenta midterlinjer) på 6 modeller gav:
  - "front"-billederne er taget lige forfra: gitteret passer inden for 0,3–0,7 billedpixel, og skalaen er ens på langs og på tværs inden for ca. 1 %;
  - omrids og kamerahul ramte Printifys egne skabelonlinjer inden for ca. ½ mm (S24 Ultra, Pixel 8 Pro);
  - det virker også på modeller uden skabelon (Pixel 9 Pro, S25 Ultra, iPhone 17 Pro/18 Pro).
- Printifys ZIP dækker de ældre modeller (iPhone 8–15, Galaxy S10–S24, Pixel 5–8).

### Figurer

En figur er data, ikke et billede. Den gemmes pr. model (størrelse) i leverandørdata som brøker af printfeltet, så den kan tegnes i alle størrelser:
- `outline`: coverets omrids som en lukket sti (punkter, forenklet);
- `holes`: kamerahuller som afrundede rektangler, cirkler eller en sti;
- `safe`: afstanden ind til den sikre zone (standard ca. 3 mm, som i Printifys skabeloner);
- `source`: `manual`, `measured`, `template` eller `plain`, plus tidspunkt og kontrolværdier;
- `approved`: om admin har godkendt figuren.

**Rækkefølge for kilder** (en bedre kilde overskriver aldrig en ringere uden admin):
1. `manual`: rettet i editoren; overskrives aldrig automatisk.
2. `measured`: målt ud fra "front"-billedet.
3. `template`: sporet fra Printifys ZIP (fase 83's matchning på navn og pixelmål genbruges; teksten i midten fjernes ved kun at bruge linjerne ved kanten og hullerne).
4. `plain`: intet kendt; et afrundet rektangel i printfeltets mål, vist som "Mangler figur".

### Målingen i importen (uden AI)

Kun almindelig billedbehandling i PHP/GD med faste regler. Samme billede giver altid samme figur.

**Hvornår:**
- automatisk, når en import af et Printify-grundprodukt med "Billeder pr. model" eller flere modeller er færdig, og kun for modeller uden `manual`- eller godkendt figur;
- knappen "Mål figurer igen" på grundproduktet (alle eller valgte modeller);
- aldrig ved hver visning eller hver ordre.

**Job `merchboard_designer_printify_shapes`** efter mønstret i `PrintifyModelPhotos` (lås pr. grundprodukt, token pr. job, tilstand i en option, kaster aldrig):
1. **Måledesign:** et PNG pr. printstørrelse (højst 1200 px på den længste led, som `UPLOAD_PIXELS`). Det tegnes af plugin'et selv. Modeller med samme pixelmål deler upload.
2. **Midlertidigt produkt** i projektejerens butik, aldrig udgivet: titel "Merch Dashboard shapes (temporary)", én variant pr. model (Glossy eller første finish), højst `PrintifyModels::BATCH` varianter pr. produkt, ét `print_areas`-element pr. printstørrelse.
3. **Vent** på billederne (som `POLL_DELAY`/`MAX_POLLS`), og hent kun hver models "front"-billede.
4. **Ryd op:** slet produktet og arkivér uploads med det samme, også ved fejl. En oprydning ved næste kørsel fanger efterladte produkter (genkendt på titlen og jobbets tilstand).
5. **Analyse pr. model** (dybest set prøvens script):
   - find magenta midterlinjer og de sorte gitterlinjer i profilerne (kun stærke linjer i fuld højde bestemmer afstanden, så en knapkant ikke tæller);
   - beregn placering og skala pr. akse med mindste kvadraters metode;
   - lav masken: printpixel er synlig, hvis billedet er grønt dér;
   - lav masken om til en figur: ydre kontur forenklet (Douglas-Peucker) til `outline`, huller i masken til `holes` (tilpasset afrundet rektangel eller cirkel, ellers sti).
6. **Kontroller.** En måling godkendes kun, hvis alle holder:
   - mindst 5 gitterlinjer pr. akse;
   - største afvigelse højst 1,5 billedpixel;
   - skala på langs og på tværs inden for 2 %;
   - synligt areal mellem 35 % og 80 % af printfeltet;
   - mindst ét hul inden for den øverste halvdel (telefoncovers).

   Ellers bliver modellen "Måling usikker", og den gamle figur bevares.
7. **Gem** figuren som `measured` og ikke godkendt. Det rå "front"-billede gemmes ikke (kun kontrolværdier), så intet med udbyderens navn når creators eller kunder.

**Omfang og tid:** Tough Cases giver ét produkt (74 varianter), op til 51 uploads og nogle minutter. Tilstanden ("Måler 12 af 74") vises i admin.

### Trin

- **84.1 Figurer og import:** ✅ 66db9280
  - figurens dataformat og validering;
  - sporing fra ZIP'en (`template`);
  - måle-jobbet (`measured`) med kontroller og oprydning;
  - "Mangler figur" for nye modeller ved re-import;
  - én side med alle modeller i stedet for formsider; flytning af designs fra fase 83.
- **84.2 Admin:** ✅ 66db9280 (editoren tegner afrundede rektangler; se ADR-146 om afvigelser)
  - oversigt pr. model med figur og mærkning (✓ godkendt, ● målt, ⚠ usikker, ✗ mangler);
  - "Godkend alle målte";
  - editor: flyt kanter og huller, tilføj hul, kopiér fra en anden model, model-fotoet bagved som reference, gem som `manual`.
- **84.3 Designer:** ✅ 66db9280 (zoom og flyt pr. model; eget design pr. model er udskudt, se ADR-146)
  - én side med en modelvælger (søg);
  - et fælles design, som tilpasses hver model med "Fyld" som standard;
  - pr. model: ✓ eller ⚠ (noget vigtigt under kamerahullet eller uden for den sikre zone);
  - flyt/zoom pr. model, eget design pr. model og "Tilbage til fælles";
  - figuren tegnes som hjælpelinjer og indgår aldrig i print- eller mockupfiler.
- **84.4 Print og mockups (største risiko):** ✅ 66db9280 (printfilen er ét billede af hele siden; rammen skæres ud pr. ordrelinje og placeres pr. model hos Printify)
  - ét masterbillede uploades, og hver model får sin placering hos Printify (`x`, `y`, `scale`);
  - modeller med eget design får deres eget billede;
  - printfiler laves ikke længere i browseren pr. model;
  - preview og billeder pr. model fra fase 82/83 genbruges.
- **84.5 Tests, docs og udgivelse:** ✅ f26ed7ab + bump (review: 10 fund rettet; egne skabeloner og wrap around efter projektejerens ønsker 2026-12-22)
  - unit-tests af analysen med syntetiske front-billeder (kendt gitter, kendt hul, støj, falsk knapkant) og af kontrollerne;
  - integration (kun CI) af jobbet med falske Printify-svar;
  - ADR-146, docs, oversættelser, review, bump til 2.20.0 og testpakke. Tag først efter OK på stg og grøn CI.

### Projektejerens svar 2026-12-22

1. **En model uden sikker figur sælges** med et simpelt omrids (`plain`) som hjælpelinje og markeres "Mangler figur" i admin, indtil den er rettet.
2. **Designs fra fase 83 flyttes til modelvælgeren** (se "Flytning af designs fra fase 83" nedenfor).
3. **Figurer genbruges ikke** på tværs af grundprodukter i 2.20.0; en figur hører til ét grundprodukt.
4. **Målingen kører automatisk** efter hver import, kun for modeller uden en godkendt eller rettet figur, plus knappen "Mål figurer igen".

### Flytning af designs fra fase 83

Designs med formlinks (`shape:<placering>`) på et grundprodukt med formsider findes kun på stg, men flyttes, så intet går tabt:
- grundproduktet får én side med alle modellerne; de gamle formsider bliver på den gamle version af grundproduktet, så produkter, der allerede er sendt, er uændrede;
- et design flyttes, når det åbnes eller indsendes igen (ingen masseflytning i en migration):
  - masterdesignet bliver det fælles design;
  - en form med "Eget design" giver eget design på hver model i formen;
  - flyt/zoom fra formens tilpasning følger med som udgangspunkt;
- en kladde, der ikke kan flyttes (fx en model er væk ved re-import), beholder sin gamle version og vises som før.

## Fase 86 – Printfuls telefoncovers pr. model med Printfuls egne skabeloner ✅ (projektejerens ønske 2026-12-23; ADR-150; 2.22.0 blev aldrig tagget og er udgivet i 3.0.0, tagget på 05e7d861)

**Status:** bygget 2026-12-23 (ADR-150) i 4bad65bf, review-rettelser 5c20e6d8, bump til 2.22.0 i 973fa347. Testet på stg og bekræftet af projektejeren 2026-12-27; udgivet i `v3.0.0`.

**Problemet (stg-test 2026-12-23):** Printfuls covers, fx Tough Case for iPhone, bliver importeret med én side pr. form af printfeltet, og hver side viser Printfuls skabelon for den første model i formen. Skyggerne passer derfor ikke til den valgte model.

**Projektejerens valg 2026-12-23:**
- alle Printfuls covers: Tough, Snap, Clear og MagSafe til iPhone og Samsung;
- én side med alle modeller, ramme pr. model, zoom og flyt, som Printify i fase 84 (ADR-146);
- **vi tegner ikke selv** ("Jeg syntes ikke vi skal tegne det selv"): hver model viser Printfuls egen skabelon for netop den model (kanten skraveret, den sikre zone stiplet, kamerahullet gråt);
- vores egne labels ved stregerne: "Sikkert printområde" for enden af den stiplede linje ud til siden og "Kant på cover" ved det skraverede felt. Ingen udbydernavne;
- ingen ✓/⚠-tjek pr. model på Printfuls covers;
- ingen stor kasse med alle modelnumre: en dropdown skifter mellem modellernes overlay;
- covers, der allerede er importeret, lægges sammen til én modelside, og kladder flyttes med.

**Trin:**
- ✅ **86.1 Import:** Printfuls covers (størrelser, der er telefonmodeller, som `PrintifyCatalog::phones()`) får én modelside pr. placering med hver models printmål som format. Arket beholder skabelonens form (plads til labels), men den første models skabelon bliver ikke et lag. `ModelFrames::is_model_side` gælder også Printful. Hele modelnavne (60 tegn) som hos Printify.
- ✅ **86.2 Skabeloner pr. model:** jobbet `PrintfulGuides` læser produktets skabeloner én gang (GET) og henter hver models egen skabelon fra Printfuls filserver. En skabelon, hvis printfelt ikke er gennemsigtigt (et foto af produktet), springes over. Skabelonen skæres til printfeltet og gemmes som vores egen fil. Den stiplede linje ud til siden og de skraverede kanter findes i billedet. Starter efter en import, når varianterne ændres, og med knappen "Hent skabeloner igen".
- ✅ **86.3 Overlay:** designeren viser modellens skabelon over rammen med labels ved stregerne. Ingen tjek. Skabelonen kommer aldrig i print- eller mockupfiler.
- ✅ **86.4 Mockups:** Printfuls mockups af en modelside får den første valgte models variant og printfilen skåret til modellens ramme (signeret URL med `size`). Printfilen pr. ordrelinje skæres allerede pr. model (fase 84).
- ✅ **86.5 Sammenlægning:** knappen "Læg sammen til én side med modeller" lægger et cover importeret før 2.22.0 sammen. Printmålene hentes fra Printful, og den første models skabelonlag slettes.
- ✅ **86.6 Tests, docs og udgivelse:** tests, ADR-150, docs, oversættelser, review og bump til 2.22.0 (973fa347); testpakke. Tag først efter OK på stg og grøn CI.

## Fase 87 – Kopiér designs mellem koblede covers ✅ (projektejerens ønske 2026-12-23; ADR-151; 2.22.0 blev aldrig tagget og er udgivet i 3.0.0, tagget på 05e7d861)

**Status:** bygget 2026-12-23 (ADR-151). Testet på stg og bekræftet af projektejeren 2026-12-27; udgivet i `v3.0.0`.

**Ønsket:** "kopiere designs mellem f.eks. forskellige tough covers, så man ikke skal starte helt forfra".

**Projektejerens valg 2026-12-23:**
- kun samme slags cover (Tough til Tough, Snap til Snap), gerne på tværs af udbydere;
- designet fylder det nye cover ("Fyld"), centreret; kanterne kan beskæres lidt;
- admin vælger, hvilke covers der kobles sammen ("så vi er sikker på det er de rigtige produkter"): en covergruppe pr. grundprodukt;
- med i 2.22.0.

**Trin:**
- ✅ **87.1 Covergruppe i admin:** feltet "Covergruppe" under "Koblede covers" på grundprodukter med modelsider (Printify og Printful). Covers med samme navn er koblet; listen viser, hvilke covers designs kan kopieres til og fra. Gemmes i leverandørdata (`cover_group`), ingen migration, og bevares ved en ny import.
- ✅ **87.2 Kopiér:** fase 74's "Brug på et andet produkt" og "Hent design fra et andet produkt" gælder også koblede covers og andre designs på samme cover. Modelsiden fylder målets modelside med baggrundsfarve og modellernes rammer; farvedesigns følger med.
- ✅ **87.3 Designeren:** knapperne vises på et cover, der er koblet til et andet åbent cover. Dialogen og beskeden taler om covers, ikke broderi. Creators ser kun et token for gruppen, aldrig admins navn.
- ✅ **87.4 Tests og docs:** unit- og Jest-tests, ADR-151, API, featuredokument, CHANGELOG og oversættelser.

## Fase 88 – Printful-mockups vælges på grundproduktet ✅ (projektejerens ønske 2026-12-23; ADR-152; 2.22.0 blev aldrig tagget og er udgivet i 3.0.0, tagget på 05e7d861)

**Status:** bygget 2026-12-23 (ADR-152). Testet på stg og bekræftet af projektejeren 2026-12-27; udgivet i `v3.0.0`.

**Baggrund (stg-test af 2.22.0):** billederne af Tough Case for Samsung fejlede, fordi hver model har sine egne id'er for de samme mockups. Projektejerens ønsker: "flyttet mockup på printful produkter ind på produktet, så vi henter præcis hvilke mockups vi kan lave for det specifikke produkt" og "automatisk at vælge det rigtige ID kun ud fra navnet".

**Trin:**
- ✅ **88.1 Id ud fra navnet:** hver valgt mockup sendes som den stil med samme placering, kategori og vinkel, som opgavens varianter har (billeder af det blanke produkt, designs' mockups og "Se det færdige produkt"). Stile uden begrænsning bruges kun af modeller uden egne (d71be180, a3364663).
- ✅ **88.2 Valg på grundproduktet:** sektionen "Mockups" læser Printfuls mockups for produktet (gemt et døgn) og viser hvert navn én gang med "på X af Y størrelser". Admin krydser af og gemmer når som helst; rækkefølgen sættes under. Importformularen viser ikke længere listen; importen starter med standardvalget.
- ✅ **88.3 Tests og docs:** unit-tests på Printfuls rigtige opbygning, ADR-152, ADMIN, CHANGELOG og oversættelser.

## Fase 89 – Printful-billeder pr. telefonmodel ✅ (projektejerens ønske 2026-12-24; ADR-153; 2.22.0 blev aldrig tagget og er udgivet i 3.0.0, tagget på 05e7d861)

**Status:** bygget 2026-12-24 (ADR-153). Testet på stg og bekræftet af projektejeren 2026-12-27; udgivet i `v3.0.0`.

**Baggrund (stg-test af 2.22.0):** "det ligner lidt at den på covers kun laver mockup til en "størrelse" og ikke til samtlige forskellige varianter". Mockups af et Printful-cover blev kun lavet af den første valgte model (ADR-150), og billederne af det blanke produkt af én variant pr. farve. Projektejerens valg: "Som Printify" (ADR-144) og "Med i 2.22.0".

**Trin:**
- ✅ **89.1 Butikken:** et design på et Printful-cover får en ekstra opgave pr. valgt model ud over den første. Den viser modellens variant af hver farve med printfilen i modellens ramme og hovedmockuppen (den første i rækkefølgen) med modellens egen stil-id. Billedet bliver modellens variationers billede; produktbillede og galleri er uændrede. Højst 3 opgaver ad gangen, og først når farvernes billeder er lavet. En model, Printful afviser, får farvens billede som før.
- ✅ **89.2 Kataloget:** jobbet `PrintfulModelPhotos` laver et blankt billede af hver model og farve, én model ad gangen, og creatorens katalog får "Se en model". Det startes, når importen er færdig, når hovedmockuppen eller varianterne ændres, og med "Hent billederne fra udbyderen". Admin ser "Katalogbilleder pr. model: X af Y modeller" under "Mockups".
- ✅ **89.3 Tests og docs:** unit-tests, ADR-153, API, featuredokument, ADMIN, CHANGELOG og oversættelser.

## Fase 90 – Nyt visuelt udtryk som CCMerch.dk ✅ (projektejerens ønske 2026-12-26; ADR-154; 2.23.0 blev aldrig tagget og er udgivet i 3.0.0, tagget på 05e7d861)

**Status:** godkendt af projektejeren 2026-12-26 ("Ja, godkendt – byg hele fase 90"), bygget 2026-12-26. Udgivet i 3.0.0 sammen med fase 91 og 92. Projektejerens to krav ved godkendelsen: fortjenesten i designeren er inkl. moms (som i dag), og rabatkoden på Overblik er skjult, indtil man trykker på øjet.

**Ønsket:** "et moderne selvbetjening/dashboard look, som minder mere om selve CCMerch.dk men stadig have muligheden for darkmode - måske ikke med de forskellige farver".

**Projektejerens valg 2026-12-26:**
- kilden er de offentlige sider på ccmerch.dk, ikke stg (stg's udseende er ikke korrekt);
- tre valg: lyst tema, mørkt tema og "Følg enheden", der er standard;
- de fire farvetemaer (grøn, blå, rød og pink) fjernes. Creators, der har valgt et af dem, får det mørke tema;
- plan og klikbar mockup først.

**Brandet fra ccmerch.dk:**
- skriften Jost;
- petrol #05707A som hovedfarve og skiferblå #313D4D til overskrifter og det mørke bånd;
- lyse grå flader og tynde kanter;
- runde "pille"-knapper;
- produktkort med 16 px hjørner, der løfter sig ved hover;
- fokusring i petrol.

**Mockup:** `runs/2026-12-26-visual-refresh/mockup/index.html` i den lokale runtime-mappe uden for repoet. Den viser Overblik, Produkter, Profil og Produktdesigneren i lyst og mørkt tema på computer, tablet og telefon. Al tekst i begge temaer er kontrastmålt til mindst 4,5:1, og streger og kanter til mindst 3:1.

**Trin:**
- ✅ **90.1 Undersøgelse og mockup:** brandet er hentet fra de offentlige sider. Farverne er målt i lyst og mørkt tema, og mockuppen er bygget og set på 1440, 1024 og 390 px.
- ✅ **90.2 Farver og skrift** (1b595309):
  - `_tokens.scss` får de nye værdier for lyst og mørkt tema og de nye roller: overskrift, bånd, blød og svag hovedfarve, kant ved hover og tooltip. Navnene `--merchboard-*` beholdes, så komponenterne følger med uden at blive skrevet om;
  - Jost ligger i pluginnet (woff2, latin og latin-ext, OFL-licens med i pakken) og hentes aldrig fra Google;
  - FallbackStyles og testen, der holder dem i takt, opdateres.
- ✅ **90.3 Temaer** (1b595309):
  - `ThemePreference::THEMES` og `themes.ts` bliver `light` og `dark`;
  - de gamle mørke værdier (`dark-black`, `dark-green` osv.) læses som `dark` og gemmes som `dark`, næste gang creatoren vælger. Der kommer ingen migration;
  - temavalget under Profil bliver tre kort: Lys, Mørk og Følg enheden;
  - ADR-154 afløser farvetemaerne i ADR-043.
- ✅ **90.4 Skallen** (c52dda95):
  - en hvid sidemenu med runde menupunkter, hvor det aktive punkt er tonet petrol, og navn og "Log ud" nederst;
  - en topbar, der bliver hængende;
  - knapper som piller, kort med 16 px hjørner og chips til status;
  - formularfelter og fokusring som i shoppen;
  - logo-pladen fra ADR-042/103 bevares.
- ✅ **90.5 Overblik** (c52dda95):
  - et skiferblåt velkomstbånd med status og "Lav et nyt design";
  - nøgletal med "mod forrige" og en lille søjlerække;
  - en søjlegraf over nettosalg pr. dag, hvor forrige periode er en stiplet linje;
  - "Kræver handling", hvor der står en knap ved hvert punkt (afviste designs og manglende stamdata), seneste ordrer og bedst sælgende.
  - Kun med de data, der allerede findes i `/me`-endpoints. Kræver et tal et nyt felt, nævnes det her først.
  - Bygget: "Bedst sælgende" bruger `products`, som `/me/sales` allerede sender. Rabatkoden på forsiden er skjult bag et øje og hentes først ved klik (projektejerens krav 2026-12-26).
- ✅ **90.6 Produktdesigneren** (0f253603, 213dc514; projektejerens ønske 2026-12-26: "få designeren til at blive mere moderne"). Alle funktioner beholdes; det er kun opbygningen, der ændres:
  - **fokus:** når designeren er åben, bliver sidemenuen til en smal ikonliste, og designeren får sin egen bar. Baren har "Mine designs", produktnavnet, som kan rettes direkte, status, "Gemt", Fortryd og Gentag, "Se det færdige produkt" og "Send til godkendelse";
  - **handlinger:** de sjældne handlinger samles i en menu (⋯): Gem kladde, Kopiér design, Brug på et andet produkt, Hent design fra et andet produkt og Slet produkt;
  - **værktøjer:** de står i en lodret liste med ikoner (Produkt, Tekst, Former, Kliparts, Upload, Baggrund og Lag), og hvert værktøj har ét panel ved siden af. Lag bliver et værktøj for sig;
  - **værktøjslinje på lærredet:** det valgte element får en svævende linje over lærredet med de hyppige valg. Til tekst er det font, størrelse, farve, fed, kursiv, justering, fremad/bagud, dupliker og slet. Til billeder er det Fyld printfladen, Tilpas og Fjern baggrund;
  - **lærredet:** det har en prikket baggrund med lys bag produktet. Siderne vises som små billeder under det, og ved siden af står forhåndsvisningsfarverne og zoom med printfladens mål;
  - **højre kolonne:** detaljer om det valgte element (eller en genvej til Tekst og Upload, når intet er valgt), "Pris og fortjeneste" med skyder og kundens pris og "Fra design til butik" som fire trin, der viser, hvor man er;
  - **"Send til godkendelse":** viser en kort opsummering (produkt, farver, størrelser og kundens pris), før designet sendes;
  - **telefon:** værktøjerne bliver en fast bundlinje, og panelet åbner som et ark nedefra.
  - Byggeriet sker i den eksisterende `DesignerEditor.tsx` uden ændringer i designmodellen, printfiler eller REST. Hvis en del kræver mere end flytning af eksisterende kontroller, nævnes det her, før den bygges.
  - **Projektejerens valg 2026-12-26:** "Pris og fortjeneste" og "Pris pr. farve" sættes i "Send til godkendelse"-dialogen, så højre kolonne ikke fylder så meget i højden. Kolonnen viser kun én linje med kundens pris inkl. moms. Er der ingen fortjeneste endnu, står der, at prisen er udregnet fra grundprisen. Beregningen og spørgsmålet ved 0 kr. er uændrede.
  - **Bygget anderledes end planen** (kun flytning af eksisterende kontroller):
    - sidemenuen skjules helt på store skærme i stedet for at blive en ikonliste. "Menu" står i topbaren;
    - "Gem kladde" bliver i baren, fordi den bruges ofte;
    - navn og status står stadig i værktøjet Produkt;
    - værktøjslinjen på lærredet har fremad/bagud, dupliker og slet, og Fyld/Tilpas til billeder. Skrift, farve og "Fjern baggrund" bliver under "Valgt element";
    - siderne er knapper uden billeder;
    - fortjenesten har intet skyder-felt;
    - "Fra design til butik" har stadig tre trin.
- ✅ **90.7 De øvrige sider** (e7ba125f):
  - Produkter som shoppens produktkort;
  - tabeller, formularer og Community/Alerts følger de nye farver og former;
  - tilmeldingssiden og loginsiden (ADR-042) får samme farver og skrift.
  - Overlays og Twitch-panelet, som seerne ser, er uden for fasen.
  - Bygget: Produkter er kort med et billede på 96 px, fordi `/me/products` kun sender et lille billede (150 px). Et større billede kræver et nyt felt og nævnes her først. Tabeller, formularer, Community og Alerts følger med gennem de fælles tokens. Tilmeldingssiden indlæser Jost selv, og dens CSP tillader `font-src 'self'`.
- ✅ **90.8 Tests, docs og udgivelse** (bygget og bumpet til 2.23.0; stg-testen 2026-12-26 fandt, at menugrupperne Alerts og Community Features ikke kunne lukkes, rettet i 1f6a28ba. Udgivet i 3.0.0; 2.23.0 blev ikke tagget):
  - Jest og PHPUnit for temaer, gamle værdier og FallbackStyles;
  - ADR-154, features, CHANGELOG og oversættelser;
  - review og testpakke. Tag først efter OK på stg og grøn CI.

## Fase 91 – Overlay-designerne som produktdesigneren ✅ (projektejerens ønske 2026-12-26; ADR-155; 2.24.0 blev aldrig tagget og er udgivet i 3.0.0, tagget på 05e7d861)

**Status:** godkendt af projektejeren 2026-12-26 ("Ja, godkendt – byg hele fase 91 som 2.24.0"), bygget 2026-12-26. Udgivet i 3.0.0 sammen med fase 90 og 92; hverken 2.23.0 eller 2.24.0 blev tagget.

**Ønsket:** "Kan vi få opdateret overlay designeren til også at blive moderne".

**Projektejerens valg 2026-12-26:**
- både alertdesigneren og merch-reklamen;
- bygget som produktdesigneren;
- mockup først (`runs/2026-12-26-overlay-designer/mockup/index.html` i den lokale runtime-mappe uden for repoet).

**Trin:**
- ✅ **91.1 Fælles skelet:** `StudioTools` er en skinne med ikonfaner og ét panel ad gangen. På telefon bliver skinnen en bundlinje, og panelet åbner som et ark med "Luk". Panelerne forbliver monteret, så felterne beholder deres værdier og hører til formularen. Fokusvisning skjuler sidemenuen på store skærme som i produktdesigneren (ADR-155).
- ✅ **91.2 Alertdesigneren:**
  - en bar med titel, gemt-status som pille, Fortryd og Gentag, en ⋯-menu (Hjælp, Browserkilde og Designs), Afspil og Test alert;
  - værktøjerne Merch alert, Variationer, Oplæsning, Tekst, Animation og Placering. Sektionernes egne paneler vises åbne uden fold i skinnen;
  - lærredet ligger på det prikkede arbejdsbord, med valg af baggrund (Stream, Lys og Gennemsigtig) samt zoom, gitter og lyd under det;
  - den variation, der rettes, står over lærredet med "Tilbage til standard".
- ✅ **91.3 Merch-reklamen:**
  - en bar med kontakten "Vis reklamen i min stream", status (Gemt / Ikke gemt), ⋯ (Nyt link), "Vis nu" og "Gem";
  - værktøjerne Design, Produkter, Pille, Timing og Udseende;
  - forhåndsvisningen ligger på arbejdsbordet med OBS-linket under.
- ✅ **91.4 Tests, docs og udgivelse:** Jest for skinnen, faneorden, ark og gemt-status; ADR-155, features, CHANGELOG og oversættelser; bump til 2.24.0 og testpakke. Tag først efter OK på stg og grøn CI.

**Bygget anderledes end mockuppen:**
- merch-reklamens forhåndsvisning er stadig den gemte reklame (som i dag) og opdateres, når man gemmer. Under den står "Gem for at se dine ændringer", når der er ændringer. En levende forhåndsvisning kræver produktbillederne i dashboardet og nævnes her først, hvis den ønskes;
- alertdesigneren har ikke en svævende linje for det valgte element, fordi alerten flyttes og centreres under Placering som før;
- baggrundsvalget gælder kun alertdesigneren. Merch-reklamens forhåndsvisning har sin egen stream-baggrund.

**Rettet efter testen på stg af 2.24.0 (projektejeren 2026-12-26):**
- på PC åbnede "Menu" i designerne telefonens menu i fuld bredde over siden. Nu lægger "Menu" den almindelige sidemenu hen over designeren fra venstre, og designeren beholder sin størrelse. Menuen lukker med "Luk menu", Escape, et klik udenfor eller et valg i menuen. Det gælder alle tre designere; telefonens menu bruges kun på små skærme;
- produktdesignerens knap og dialog hedder nu "Sæt pris og send til godkendelse", fordi prisen sættes der (fase 90);
- et tomt felt "Din fortjeneste" regnes som 0 kr. i prisen og når kladden gemmes;
- man skulle scrolle både på siden og i panelerne. Fra 1024 px fylder designerne nu højden under topbaren, så siden ikke scroller. Kun et langt værktøjspanel eller produktdesignerens højre kolonne scroller for sig. Lærredet skaleres efter både bredde og højde. Tjekket på skærmbilleder ved 1280×720, 1440×900, 1920×1080 og 2560×1440.

## Fase 92 – Tag en creator af hjemmesiden ("ikke live") ✅ (projektejerens ønske 2026-12-27; ADR-156; version 3.0.0, tagget på 05e7d861)

**Status:** godkendt af projektejeren 2026-12-27 ("Ja, godkendt – byg hele fase 92 som 3.0.0") og bygget samme dag. Tagget `v3.0.0` på 05e7d861 den 2026-12-27 efter projektejerens OK på stg og grøn CI; udkastets ZIP er identisk med den testede pakke (sha256 `c1077f66…`).

**Ønsket:** en administrator skal direkte kunne sætte en creator tilbage til "ikke live", så creatoren fjernes fra hjemmesiden, fx når de ikke længere ønsker merchandise hos os.

**I dag:** go-live går kun én vej (`awaiting_live` 1 → 0), og spærringerne stopper kun nye ting. Produkter, der allerede er i butikken, bliver der, og creatoren kan selv sætte et skjult design i butikken igen. "Deaktivér" lukker creatorens adgang, men fjerner ikke produkterne fra butikken. "Slet" fjerner koblingerne for altid.

**Sådan skal det virke:**

| | Ikke live (ny) | Deaktivér | Slet |
| --- | --- | --- | --- |
| Produkter og kategori på hjemmesiden | Skjult | Uændret | Uændret i butikken, koblingen fjernes |
| Creatorens login, saldo og udbetaling | Virker | Lukket | Lukket |
| Kan fortrydes | Ja, alt kommer tilbage | Ja | Nej |

- **Produkter:** alle creatorens offentliggjorte produkter bliver kladder, både designerprodukter og andre produkter koblet til creatoren. Det huskes, hvilke der var offentlige, så kun de kommer tilbage. Intet slettes, og koblingerne bevares.
- **Kategori:** bevares med banner og tekster, men vises ikke i menuer, lister og på forsiden. Kategoriens adresse sender kunden til butikkens forside (midlertidig omdirigering).
- **Rabatkode og community:** rabatkoden sættes på pause og kommer tilbage som den samme kode. Merch-reklamen, `!merch`, Twitch-udvidelsen, sub-rabatten, nye giveaways og nye gifts stopper, så længe creatoren ikke er live.
- **Penge og ordrer:** eksisterende ordrer, fortjeneste, bilag og udbetalinger røres ikke.
- **Creatoren:** får besked med administratorens valgfri note, kan stadig logge ind og kan anmode om at gå live igen.

**Trin:**
- ✅ **92.1 Kernen:** vejen til "ikke live" og tilbage i go-live-servicen med ret (`merchboard_manage_creators`), transaktion og audit. De skjulte produkter huskes med et mærke på hvert produkt, så ingen migration er nødvendig. ADR-156.
- ✅ **92.2 Butikken:** produkter skjules og gendannes i bidder i baggrunden, så mange produkter ikke giver timeout; et afbrudt job fortsætter. Kategorien og rabatkoden som ovenfor. Et produkt, der er slettet eller ændret imens, røres ikke ved gendannelsen.
- ✅ **92.3 Spærringer:** creatoren kan ikke selv sætte et design i butikken, når de ikke er live. Gennemgang af alle steder, der offentliggør eller viser noget for kunderne, også baggrundsjobs og community-funktionerne.
- ✅ **92.4 Admin:** "Tag af hjemmesiden" og "Sæt live igen" på creatorens side og i creatorlisten, som viser "Ikke live". Før bekræftelsen vises antal produkter, rabatkoden og åbne giveaways og gifts samt et felt til noten.
- ✅ **92.5 Creatoren:** boksen i dashboardet siger, at shoppen er taget af hjemmesiden, i stedet for "Du er ikke live endnu", og viser noten. Ny notifikation (klokke og mail).
- ✅ **92.6 Tests, docs og udgivelse:** Jest, unit- og integrationstests, oversættelser, review og bump til 3.0.0 (05e7d861). Testet på stg af projektejeren, CI grøn og tagget 2026-12-27.

**Afgjort af projektejeren 2026-12-27:**
1. "Tag af hjemmesiden" afvises, til åbne giveaways, gifts og præmier er afsluttet, så ingen vinder står med en præmie, der ikke kan bruges.
2. 2.24.0 går op i 3.0.0 (fase 90–92) og tagges ikke for sig selv.

## Community Features (MitCCMerch): punkt 1–3, bygget

Flyttet fra "Senere" i ROADMAP.md 2026-12-08. Projektejerens model og valg for de tre første Community Features; de er bygget i fase 43–47 (se ovenfor). Punkt 4 og 5 står stadig i ROADMAP.md.

**1. Giveaway-links** ✅ bygget i fase 47 og udgivet i 2.1.0 (ADR-110; [features/giveaways.md](features/giveaways.md); projektejerens valg 2026-11-11 afløser afklaringspunkterne nedenfor)
- **Hos Fourthwall:** creatoren vælger ét produkt og et antal unikke links til engangsbrug. Vinderen vælger størrelse og farve, indtaster adresse og får varen gratis. Creatoren betaler produktets grundpris plus den billigste fragt til vinderens adresse, trukket fra saldoen. Links kan ikke ændres eller annulleres.
- **Hos os (projektejerens model):** creatoren vælger produkterne og køber et gavekort, der sendes til vinderen.
  - Creatoren betaler kun grundbeløbet.
  - Gavekortet lyder på den fulde produktpris plus billigste tilgængelige fragt.
  - Gavekortet tæller ikke med i fortjenesten.
  - Eventuelt kan hele giveawayen køre gennem CCMerch-chatbotten (indtræden, lodtrækning og udsendelse af koden).
- **Afklares:**
  - Om det er et gavekort (frit valg i butikken) eller et link til et bestemt produkt.
  - Hvordan creatoren betaler grundbeløbet: modregning i saldoen eller betaling.
  - Gyldighed, og hvad der sker med et ubrugt gavekort.
  - Hvordan gavekortet hænger sammen med payout-gavekortene (G1, fase 23–24).
  - Hvordan vinderen får koden uden at dele adresse i chatten.

**2. Twitch-gifting** ✅ bygget i fase 44 (ADR-107)
- **Hos Fourthwall:** mens creatoren er live, kan en seer købe et produkt som gave. Botten annoncerer gaven og åbner et indtrædelsesvindue (`!enter`, 20–180 sekunder). Botten trækker en tilfældig vinder, og vinderen henter gaven ved at logge ind med Twitch. Bliver gaven ikke hentet, kan den trækkes om. Køberen betaler en gennemsnitlig fragt; forskellen dækkes efter creatorens valg.
- **Hos os (projektejerens model):** creatoren får fortjeneste af købet, men den gavekortkode, vinderen får, fratrækkes fortjenesten. Giveawayen kører gennem CCMerch-chatbotten.
- **Projektejerens valg 2026-11-10** (afløser de tidligere afklaringspunkter; bygges i fasen efter punkt 3 og genbruger dens Twitch-login):
  - **Kun Twitch** i første omgang; Kick og YouTube kan komme senere.
  - **Til og fra pr. creator:** creatoren slår Twitch-gifting til og fra under "Community Features". Er det slået fra, kan seerne ikke købe gaver til creatorens stream, heller ikke mens creatoren er live.
  - **Gaven er et bestemt produkt:** køberen vælger produktet, og vinderen vælger selv størrelse og farve ved indløsning.
  - **Kun mens creatoren er live:** gave-købet tilbydes kun, mens creatorens Twitch-kanal streamer (kræver et nyt Twitch-endpoint i ADR'en).
  - **Én gave pr. køb** (ét køb = én vinder).
  - **Fragt:** køberen betaler en fast gave-fragt, som er den billigste standardfragt (50 kr.). Bliver fragten til vinderens adresse dyrere, betaler vinderen forskellen.
  - **Dyrere variant:** gaven dækker købsprisen; vælger vinderen en dyrere variant (fx 3XL), betaler vinderen forskellen.
  - **Køberen i chatten:** som hos Fourthwall vælger køberen selv, om navnet skal med i annonceringen, eller om gaven gives anonymt.
  - **Indtræden:** botten annoncerer gaven og åbner et `!enter`-vindue, hvis længde (20–180 sekunder) creatoren vælger i MitCCMerch. Botten trækker og annoncerer vinderen. Alle i chatten kan deltage, også køberen.
  - **Vinderen beviser sig med Twitch-login ved indløsning:** botten skriver et link i chatten, og kun den Twitch-konto, der vandt, kan hente gaven. Koden vises aldrig i chatten.
  - **Ikke hentet:** vinderen har en frist (fx 24 timer). Derefter kan gaven trækkes om, fx ved næste stream.

**3. Rabat til Twitch-subscribers** ✅ bygget i fase 43 (ADR-106)
- **Hos Fourthwall:** en automatisk rabat (procent, fast beløb eller gratis fragt) på hele ordren eller udvalgte produkter, valgt pr. subscriber-tier og eventuelt land. Subscriberen logger ind med Twitch ved checkout, og abonnementet tjekkes. Gratis produkter som rabat understøttes ikke.
- **Hos os:**
  - Kræver, at kunden logger ind med Twitch i checkout (Twitch-OAuth for kunder). Det er en ny brug af Twitch ud over alerts, så det kræver en ADR.
  - Abonnementet tjekkes mod creatorens kanal.
- **Projektejerens valg 2026-11-10:**
  - **Rækkefølge:** Twitch-login for kunder og subscriber-rabatten bygges først i én fase; Twitch-gifting (punkt 2) følger i fasen efter og genbruger login'et.
  - **Kun Twitch** i første omgang.
  - **Twitch-login:** knappen sidder i kurv og checkout og virker uden kundekonto (Twitch-id'et gemmes på sessionen og ordren). Er kunden logget ind i butikken, kan Twitch-kontoen også huskes på kundekontoen.
  - **Rabattype:** procent pr. tier (Tier 1, 2 og 3), som creatoren sætter.
  - **Produkter:** creatoren opsætter selv rabatten og vælger, om den gælder alle creatorens egne produkter eller udvalgte produkter. Andre creatores produkter i samme kurv får ingen rabat.
  - **Kampagner (tilføjet 2026-11-10):** creatoren kan have flere kampagner i gang samtidig, hver med navn, egne produkter, procent pr. tier og valgfri start- og slutdato. Et produkt kan kun være i én aktiv kampagne med udvalgte produkter ad gangen; en kampagne med udvalgte produkter går forud for kampagnen for alle produkter.
  - **Max-procent (tilføjet 2026-11-10):** en kampagne kan højst give creatorens laveste fortjeneste-% blandt sine produkter (ved "alle" blandt alle creatorens produkter). Det tjekkes, når kampagnen gemmes; loftet pr. linje gælder fortsat. Procenter har op til to decimaler og vises med decimaler, fx "Højst 16,67 %" (projektejerens krav 2026-11-10).
  - **Gifted subs:** creatoren vælger, om subs, kunden har fået i gave, giver rabat. Prime-subs tæller som Tier 1, som Twitch melder dem.
  - **Betaler:** rabatten tages af creatorens fortjeneste (som produktdesignerens regel, fase 30), med loft ved fortjenesten: rabatten på en linje kan højst være creatorens fortjeneste på den, så fortjenesten aldrig går i minus.
  - **Andre rabatter:** bedste rabat vinder pr. linje; subscriber-rabat og rabatkoder (fx creatorens egen kode) lægges ikke sammen.
  - **Tjek:** abonnementet tjekkes ved login og igen lige før ordren oprettes.
