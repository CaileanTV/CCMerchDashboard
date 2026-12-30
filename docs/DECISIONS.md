# Architecture Decision Records

Vigtige beslutninger registreres her i kronologisk rækkefølge. En beslutning ændres ikke med tilbagevirkende kraft. En ny ADR markeres i stedet som "Erstatter ADR-NNN", og den gamle får status *Erstattet*.

> **Note om navngivning:** ADR-001 til ADR-017 blev skrevet med den tidligere midlertidige konvention `ccmerch` / `CCMerch\` / `ccmerch-dashboard`. Deres tekniske identifiers er opdateret til den nuværende konvention (`merchboard` / `MerchBoard\`) ved rename-migrationen i ADR-018, så dokumenterne ikke beskriver forældede navne. Beslutningernes indhold er uændret.

Skabelon:

```markdown
# ADR-NNN: Titel
## Date
## Status  (Accepteret | Foreslået | Erstattet af ADR-NNN)
## Context
## Decision
## Alternatives considered
## Reason
## Consequences
```

---

# ADR-001: Repo-roden er plugin-roden

## Date
2026-09-24

## Status
Accepteret

## Context
Repo'et var tomt. Enten indeholder repo'et en hel WordPress-installation, eller også er repo'et selve pluginet.

## Decision
Repo'ets rod er pluginmappen `merchboard/`. WordPress kører udenfor (Playground/LocalWP/hosting) og mounter/symlinker repo'et.

## Alternatives considered
- Hele WordPress (core, themes, andre plugins) i repo'et: Det giver støj, core-opdateringer i git-historikken og risiko for at committe `wp-config.php` med credentials.
- Monorepo med `plugins/merchboard/`: Det er ikke nødvendigt, så længe der kun er ét plugin.

## Reason
WordPress-standard for plugin-udvikling. Enkel CI og release-zip, og ingen secrets i nærheden.

## Consequences
Et custom theme eller et ekstra plugin ville kræve et nyt repo eller en omstrukturering. Dev-filer udelukkes fra releases via `.distignore`.

---

# ADR-002: Ét plugin med interne moduler

## Date
2026-09-24

## Status
Accepteret

## Context
Systemet skal kunne udvides med mange moduler (Payouts, Campaigns …).

## Decision
Ét plugin. Modularitet opnås med interne moduler (`src/Modules/<Navn>/`), der implementerer et minimalt `Module`-interface, og som kan til-/fravælges via filteret `merchboard_modules`.

## Alternatives considered
Separate plugins pr. modul (add-on-arkitektur): fleksibel distribution, men versionskobling, aktiveringsrækkefølge og delt kode giver kompleksitet uden gevinst for en intern løsning.

## Reason
Enkel deploy og versionering, fælles security- og datalag, lav kompleksitet.

## Consequences
Moduler skal overholde reglerne i [MODULES.md](MODULES.md) (ingen direkte SQL mod andre modulers tabeller og ingen cirkulære afhængigheder), så de kan udskilles senere, hvis det bliver nødvendigt.

---

# ADR-003: Minimumsversioner PHP 8.2 og WordPress 6.7

## Date
2026-09-24

## Status
Accepteret. Hosting bekræftet 2026-09-24: dev og produktion kører PHP 8.3. Minimum forbliver 8.2 (bredere kompatibilitet; intet 8.3-feature er nødvendigt).

## Context
Pluginet er internt og kører på en server, virksomheden styrer. PHP 8.1 er end-of-life. PHP 8.2 har security-support til slutningen af 2026, og 8.3 til slutningen af 2027.

## Decision
`Requires PHP: 8.2` og `Requires at least: 6.7`. CI og Playground kører PHP 8.2. Composer låses til platform PHP 8.2.0.

## Alternatives considered
- 8.1: EOL, og mangler readonly classes.
- 8.3: typed class constants, men højere hostingkrav.

## Reason
Moderne sprogfeatures (enums, readonly properties/classes, `never`, first-class callables) og samtidig bred hosting-kompatibilitet.

## Consequences
Minimum hæves til 8.3, når 8.2 når EOL (ultimo 2026), efter bekræftelse af hosting-versionen. Det kræver en ny ADR.

---

# ADR-004: Ingen tredjeparts PHP runtime-dependencies

## Date
2026-09-24

## Status
Accepteret. Delvist erstattet af ADR-017: Sætningen om, at distribueret `vendor/` indeholder Composers autoloader, gælder ikke længere. Pluginet bruger sin egen autoloader og distribueres uden `vendor/`.

## Context
WordPress har ingen dependency-isolation. To plugins, der loader forskellige versioner af samme Composer-pakke (fx `psr/log`), giver fatale fejl eller subtile bugs.

## Decision
Composer bruges kun til PSR-4-autoloading af vores egen kode og til dev-værktøjer. Distribueret `vendor/` indeholder kun Composers autoloader. Hvis en runtime-pakke engang bliver uundgåelig, prefixes den med Strauss eller PHP-Scoper (kræver ny ADR).

## Alternatives considered
Almindelige runtime-dependencies (fx `psr/log`, en DI-container eller en HTTP-klient): bekvemt, men konfliktrisiko.

## Reason
Stabilitet i et delt runtime-miljø og minimal supply chain i produktion. WordPress leverer det meste (HTTP API, cache, cron, i18n).

## Consequences
Logger-interfacet er PSR-3-*lignende* uden at implementere `psr/log`. Containeren er hjemmelavet og minimal.

---

# ADR-005: Creator er en egen entitet i en custom table

## Date
2026-09-24

## Status
Accepteret. Præciseret af ADR-020: `user_id` er nullable (creator kan eksistere uden login), og statusmodellen er `active`/`inactive`.

## Context
En creator skal kobles til en WordPress-bruger (login), men salg, produkter og payouts hænger på creator'en som forretningsenhed.

## Decision
Tabellen `merchboard_creators` (med `user_id UNIQUE`) samt `merchboard_creatormeta` via WordPress metadata API. Adgang til "nuværende creator" sker kun via `CreatorContext`.

## Alternatives considered
- Kun rolle + user meta: simpelt, men blander login-konto og forretningsenhed. Historik knækker ved kontoskift, og teams er umulige uden omskrivning.
- Custom post type: gratis admin-UI, men dårlig UX-match, ingen unikhedsgaranti, misbrug af `post_status` og risiko for datalæk via generiske queries.

## Reason
Klar domænemodel, databasegaranteret unikhed og en stabil nøgle for ledger og payouts. Meta-tabellen giver fleksibilitet uden schemaændringer.

## Consequences
Der skal bygges eget admin-UI (`WP_List_Table` og formularer) og repository. Migrationer skal vedligeholdes. Teams kan senere tilføjes via en members-tabel uden at ændre creator-ID'er.

---

# ADR-006: WordPress-authentication; adgang = rolle + aktiv creator-record

## Date
2026-09-24

## Status
Accepteret

## Context
Creators skal logge ind og kun tilgå dashboardet. Security er prioritet 1.

## Decision
WordPress' login og sessions genbruges fuldt ud. Adgang kræver `merchboard_access_dashboard` (via rollen `merchboard_creator`) **og** en aktiv creator-record. Application Passwords slås fra for creators, og wp-admin blokeres for creators.

## Alternatives considered
- Eget login/token-system (JWT osv.): stor angrebsflade og genopfinder password-reset, rate limiting og 2FA.
- Kun rolle: suspension kræver rolleændring, og en fejlagtig rolle giver adgang.

## Reason
Gennemtestet auth, kompatibilitet med 2FA- og security-plugins, og suspension virker øjeblikkeligt.

## Consequences
Dashboardet er cookie-baseret og kræver same-origin (ingen headless-app på andet domæne uden ny ADR).

---

# ADR-007: Creator-API er `/me`-scoped uden creator-ID'er

## Date
2026-09-24

## Status
Accepteret

## Context
IDOR (Creator A ændrer ID'et i URL'en og ser B's data) er den mest sandsynlige alvorlige fejl i et multi-tenant-dashboard.

## Decision
Creator-endpoints ligger under `/merchboard/v1/me/...` og udleder creator'en server-side. Underressourcer slås op med creator-filter i selve queryen. Manglende ejerskab giver 404.

## Alternatives considered
`/creators/{id}/...` med ejerskabs-tjek. Det virker, men ét glemt tjek er et datalæk.

## Reason
Fjerner hele fejlklassen i designet frem for at stole på disciplin.

## Consequences
Admin-endpoints, der tager ID'er, ligger i et separat `/admin/`-namespace med capability-krav.

---

# ADR-008: Kun REST API; ingen admin-ajax

## Date
2026-09-24

## Status
Accepteret

## Decision
Al JS→server-kommunikation går via REST (`merchboard/v1`). Klassiske admin-formularer bruger `admin-post.php` med nonce.

## Alternatives considered
`admin-ajax.php`: ingen schema og ingen permission callbacks. Det er ældre og langsommere mønstre.

## Reason
Schema-validering, eksplicitte permission callbacks, standard-fejlformat og testbarhed.

## Consequences
Alle routes skal have `permission_callback` og `args` (håndhæves i code review).

---

# ADR-009: Creator dashboard som standalone route uden theme

## Date
2026-09-24

## Status
Accepteret

## Decision
En rewrite rule (`/creator-dashboard/*`) renderer en minimal HTML-shell fra pluginet. Kun vores assets indlæses, og hverken theme eller fuld `wp_head()` bruges.

## Alternatives considered
En WordPress-side med shortcode/block: Theme og CSS-konflikter, redaktører kan ødelægge siden, og det ligner ikke en SaaS-app.

## Reason
Fuld kontrol over design, performance, security headers og CSP.

## Consequences
Theme- og plugin-scripts (fx analytics eller cookie-banner) indlæses ikke automatisk. Hvis cookie-samtykke eller analytics kræves i dashboardet, skal det tilføjes eksplicit.

---

# ADR-010: React (WordPress' egen) + @wordpress/scripts; eget design system

## Date
2026-09-24

## Status
Accepteret. TypeScript besluttet i ADR-027. Suppleret af ADR-043 (2026-10-07): seks dashboard-temaer på semantiske tokens med `data-theme`.

## Context
Dashboardet skal understøtte navigation, grafer, tabeller, formularer, modaler og mange fremtidige moduler.

## Decision
React via `@wordpress/element` (externals, så det ikke bundles), `@wordpress/api-fetch` og `@wordpress/i18n`, bygget med `@wordpress/scripts`. Et eget lille komponent- og design system med CSS custom properties. `@wordpress/components` bruges ikke i creator-UI.

## Alternatives considered
PHP + vanilla JS, Interactivity API, Vue/Svelte og Vite. Se [FRONTEND.md](FRONTEND.md#teknologivalg).

## Reason
Kompleksiteten retfærdiggør et komponent-framework. Den WordPress-integrerede toolchain giver mindst mulig build-konfiguration.

## Consequences
Et JS-build er nødvendigt (`build/` genereres i CI til releases). React-versionen følger WordPress core.

---

# ADR-011: WooCommerce som valgfrit modul med sales ledger

## Date
2026-09-24

## Status
Accepteret. Suppleret af ADR-030 (WooCommerce-minimum 10.3, én autoritativ skrivevej for produkt→creator, oprydning ved opt-in-uninstall) og ADR-031 (kategori-mapping pr. creator og engangs-backfill). ADR-031's engangs-backfill er erstattet af ADR-033 (kategori-mapping som vedvarende automatisk kobling). **Suppleret af ADR-035 (2026-09-26):** beskyttelsen af den plugin-ejede produktmeta (`_merchboard_creator_id`, `_merchboard_creator_link_source`, ADR-034) er en core-service, der er aktiv uden WooCommerce og uden om `merchboard_modules`. WooCommerce-integrationen selv (skriveveje, UI, indgangs-vagter og ledger) forbliver i det valgfrie modul.

## Decision
WooCommerce-integration i et betinget modul, kun HPOS-kompatible CRUD-API'er, produkt→creator via product meta og en uforanderlig `merchboard_sales`-ledger fodret af ordre- og refund-hooks.

## Alternatives considered
Live-queries mod WooCommerce ved hver dashboard-visning: langsomt og uden historisk attribution.

## Reason
Performance, revisionsspor og grundlag for payouts.

## Consequences
Ledgeren skal holdes korrekt (idempotens, reversals, backfill og reconciliation). Se [WOOCOMMERCE.md](WOOCOMMERCE.md).

---

# ADR-012: Egen log-tabel med audit-channel

## Date
2026-09-24

## Status
Erstattet af ADR-021 (tekniske logs uden tabel; audit trail som separat tabel)

## Decision
`merchboard_logs` og en `Logger`-service. Channel `audit` logges altid. Retention via WP-Cron.

## Alternatives considered
WooCommerce' logger (skaber afhængighed af WooCommerce), `error_log` (ikke søgbart for admins) og et eksternt log-plugin (ekstern afhængighed).

## Reason
Pluginet skal virke uden WooCommerce, og admins skal kunne se audit-historik i WordPress.

## Consequences
Retention og tabelstørrelse skal holdes øje med.

---

# ADR-013: Lokal udvikling med WordPress Playground (flygtigt site)

## Date
2026-09-24

## Status
Accepteret

## Context
Docker findes ikke på udviklingsmaskinen. Projektet skal være isoleret fra andre lokale WordPress-/LocalWP-sites.

## Decision
`@wp-playground/cli` som dev-dependency. `npm run wp:start` starter et flygtigt site (WP latest, PHP 8.2 og WooCommerce via `blueprint.json`) med repo'et mountet som plugin.

## Alternatives considered
- `@wordpress/env`: kræver Docker.
- LocalWP: kræver manuel opsætning uden for repo'et og et eksplicit valg af site (se Project Isolation). Understøttes som valgfrit alternativ.
- Persistent Playground-site i repo'et: WooCommerce-installation fejler på Windows-host-mounts.

## Reason
Nul global opsætning, reproducerbart og isoleret.

## Consequences
SQLite i stedet for MySQL lokalt. MySQL-specifik adfærd verificeres i CI (integrationstests med MySQL) og på staging. Testdata skal seedes via blueprint/scripts.

---

# ADR-014: Kvalitetsværktøjer: WPCS + PHPStan level 8; PHPCompatibility fravalgt

## Date
2026-09-24

## Status
Accepteret

## Decision
PHPCS med WordPress Coding Standards (inkl. security-sniffs), PHPStan level 8 med WordPress-stubs, ESLint/Prettier via wp-scripts og CI på hvert push. PHPCompatibility fravalgt.

## Alternatives considered
PHPStan på lavere level (lettere, men mindre sikkert på greenfield). PHPCompatibility 9.3.5 (kender ikke PHP 8.x) eller 10.0-alpha (ustabil).

## Reason
Høj statisk sikkerhed er billigst at indføre fra start. PHP-kompatibilitet dækkes af PHPStan `phpVersion: 80200` og `php -l` på 8.2 i CI.

## Consequences
Kode skal være null-sikker fra start. Revurder PHPCompatibility, når 10.x er stabil.

---

# ADR-015: Dokumentation på dansk, kode på engelsk

## Date
2026-09-24

## Status
Accepteret

## Decision
`docs/` skrives på dansk. Kode, kommentarer, commit messages, hooks og UI-kildestrenge skrives på engelsk. UI oversættes til dansk via i18n.

## Reason
Dokumentationen læses af projektejeren. Engelsk kode følger WordPress-konventioner og gør i18n korrekt.

## Consequences
Nye dokumenter følger denne regel.

---

# ADR-016: Eksterne services kræver eksplicit godkendelse; Dinero og Google Drive er fravalgt

## Date
2026-09-24

## Status
Accepteret. **Statusnote 2026-10-18:** godkendte eksterne services efter denne ADR er Twitch (ADR-066) og Google Fonts (ADR-067), begge kun til alert-funktionen (ADR-065). **Statusnote 2026-10-20:** og Kick (ADR-069) og YouTube Data API v3 (ADR-070), kun til alert-chatbotten. **Statusnote 2026-10-28:** og Printful (ADR-081, kun katalog og mockups) og Gelato (ADR-082, katalog og mockups via Gelato-skabeloner), kun til produktdesigneren (ADR-080). **Statusnote 2026-10-31:** og Prodigi (ADR-084, katalog og mockups, kun til produktdesigneren). **Statusnote 2026-11-01:** og Printify (ADR-087), kun læsning af kataloget til grundprodukter. **Statusnote 2026-11-23:** og Printifys midlertidige produkter til fotos og printfelter (ADR-122).

## Context
Udviklingsmiljøet kan have connectors til eksterne tjenester (fx Dinero og Google Drive). Hvis de er tilgængelige, er der risiko for, at de bliver brugt som datakilde, lager eller backup, uden at det er en del af projektets arkitektur. Roadmappets "Integrations"-område er bevidst formuleret generisk.

## Decision
- Projektet bruger kun: GitHub-repository'et, projektets egne filer, projektets egne lokale dependencies, det WordPress-miljø, der eksplicit tilhører projektet, og eksterne services, der er eksplicit godkendt som ADR.
- **Dinero og Google Drive er ikke en del af projektets nuværende eller planlagte integrationsarkitektur.** Der må ikke bygges integrationer, læses eller sendes data, gemmes projektdata eller tages backup via dem, og deres connectors må ikke aktiveres eller godkendes på projektets vegne.
- En connector, der er tilgængelig i udviklingsmiljøet, giver ikke tilladelse til at bruge den.
- Enhver fremtidig integration (også under roadmappets "Integrations") kræver projektejerens eksplicitte godkendelse af den konkrete tjeneste og en ny ADR.

## Alternatives considered
Ad hoc-brug af tilgængelige connectors efter behov. Fravalgt: Det bryder Project Isolation og giver uklarhed om, hvor projektdata befinder sig.

## Reason
Security og dataminimering: Projektdata forbliver i repository'et og det projekt-ejede WordPress-miljø. Sporbarhed sikres, fordi hver ekstern afhængighed er en dokumenteret beslutning.

## Consequences
GitHub er projektets eneste backup og versionshistorik. Hvis Dinero (fx til bogføring af payouts) eller en anden tjeneste senere ønskes, skal det besluttes eksplicit og registreres i en ny ADR, der erstatter denne del.

---

# ADR-017: Egen PSR-4-autoloader ved runtime; Composer kun til udvikling

## Date
2026-09-24

## Status
Accepteret. Erstatter den del af ADR-004, der siger, at distribueret `vendor/` indeholder Composers autoloader.

## Context
Fase 2 skulle indføre autoloading. Composers `vendor/autoload.php` indlæser **alle** installerede pakkers `files`-autoloads. I et udviklingsmiljø med dev-dependencies betyder det, at fx Mockerys globale hjælpefunktioner (`mock()`, `spy()`) og Brain Monkeys API indlæses i WordPress, når pluginet kører. Desuden ville pluginet fatale eller kræve et ekstra tjek, hvis `vendor/` mangler (fx ved installation direkte fra git uden `composer install`), og release-builds ville kræve `composer install --no-dev`.

## Decision
- Pluginet registrerer sin egen lille PSR-4-autoloader (`src/Core/Autoloader.php`, `MerchBoard\` → `src/`) i hovedfilen og bruger **ikke** `vendor/autoload.php` ved runtime.
- Autoloaderen afviser klassenavne, der ikke er rene namespace-segmenter (fx `..`, `/`, `:` og null-bytes), fordi klassenavne kan nå autoloadere fra utroværdigt input via `class_exists()` i anden kode.
- Composer bruges fortsat til dev-værktøjer (PHPCS, PHPStan, PHPUnit, Brain Monkey) og til autoloading i tests (`autoload` + `autoload-dev`).
- Den distribuerede plugin-zip indeholder ikke `vendor/` (se `.distignore`).

## Alternatives considered
- Composers autoloader ved runtime (oprindelig plan i ADR-004): dev-pakker lækker ind i WordPress lokalt, `vendor/` kræves, og der skal håndteres "vendor mangler".
- Klassemap/manuelle `require`-kald: skalerer dårligt med mange moduler.

## Reason
Nul runtime-afhængighed af `vendor/`, ingen dev-kode i WordPress-runtime, enklere release og en eksplicit sikkerhedsvalidering af klassenavne. Autoloaderen er ~20 linjer og fuldt unit-testet.

## Consequences
- Hvis en tredjeparts runtime-pakke nogensinde tillades (kræver ny ADR, jf. ADR-004), skal den prefixes (Strauss/PHP-Scoper) og indlæses eksplicit. Den kommer ikke automatisk med via Composer.
- Klasser i `src/` skal følge PSR-4 nøjagtigt (filnavn = klassenavn), da der ikke er et classmap-fallback.

---

# ADR-018: Permanent naming convention – Merch Dashboard / merchboard / MerchBoard\

## Date
2026-09-24

## Status
Accepteret. Låst før roadmap-fase 3. **Statusnote 2026-10-18:** ADR-065 pkt. 5 giver en afgrænset undtagelse for MerchAlert-integrationen: legacy-routes `/ccmerch-alert/creator-overlay/{id}/` og `/ccmerch-alert/overlay/{id}/`, læsning af MerchAlerts `ccmerch_*`-data ved import og læsning af ordre-meta `_ccmerch_username`. Ny kode og nye data bruger fortsat kun `merchboard`.

## Context
Fase 1 og 2 brugte en **midlertidig** konvention (`CC Merch Dashboard`, prefix `ccmerch`, namespace `CCMerch\`, slug og text domain `ccmerch-dashboard`), mens navnet stod som åbent spørgsmål. Fra fase 3 bliver prefixet en del af persistente identifiers (tabelnavne, options, meta-keys, roller og capabilities), hvorefter et navneskift kræver datamigration. Der findes endnu ingen persistent plugin-data, så skiftet er gratis nu.

## Decision
| Element | Værdi |
| --- | --- |
| Produktnavn | `Merch Dashboard` |
| Teknisk prefix (funktioner, hooks, options, capabilities, cron, tabeller) | `merchboard_` (skjulte meta-keys: `_merchboard_`) |
| PHP-namespace | `MerchBoard\` |
| Konstanter | `MERCHBOARD_` |
| Plugin-slug, installationsmappe, text domain og hovedfil | `merchboard` / `merchboard.php` |
| REST-namespace | `merchboard/v1` |
| Script-/style-handles og CSS-klasser | `merchboard-` |
| Composer-/npm-pakkenavn | `merchboard/merchboard` / `merchboard` |

Den tidligere konvention `ccmerch` er migreret i hele repo'et og må ikke bruges i ny kode, konfiguration eller dokumentation. Undtagelser: GitHub-repo'et og den lokale mappe hedder fortsat `CCMerchDashboard` (repo-navn, ikke et plugin-identifier), `Author`-feltet i plugin-headeren er firmanavnet og ikke produktnavnet, og den fastfrosne analyserapport i `docs/reports/` bevarer sin oprindelige ordlyd.

## Alternatives considered
- Beholde `ccmerch`: afvist af projektejeren.
- Kort CSS-prefix (fx `mb-`): kolliderer med udbredte utility-klasser (Bootstrap `mb-*` = margin-bottom). Det fulde prefix er entydigt.
- Slug `merch-dashboard`: afviger fra prefixet og giver to navne at huske. Ét token (`merchboard`) overalt er enklest.

## Reason
Ét entydigt token på tværs af PHP, WordPress, REST, CSS og pakker. Låst, før data gør et skift dyrt.

## Consequences
- Ingen datamigration var nødvendig (ingen persistent data før fase 3).
- Plugin-basename er nu `merchboard/merchboard.php`. Et eventuelt tidligere aktiveret `ccmerch-dashboard` i et lokalt miljø skal aktiveres på ny (Playground bygges alligevel forfra ved hver start).
- Et fremtidigt navneskift efter fase 3 kræver en ny ADR og en datamigration.

---

# ADR-019: Databaseversionering og migrationer

## Date
2026-09-24

## Status
Accepteret (fase 3)

## Context
Fase 3 opretter den første tabel. Schemaet skal kunne installeres fra bunden, opgraderes ved plugin-opdateringer uden manuel handling (opdateringer udløser ikke activation-hooken) og udvides i senere faser. WordPress' `dbDelta()` kan oprette tabeller og tilføje kolonner/indexes, men kan ikke omdøbe eller droppe kolonner, flytte data eller køre engangsopgaver i rækkefølge.

## Decision
- **Schemaversion** er et heltal i option `merchboard_db_version` (autoload). `0`/manglende betyder ikke installeret.
- **Migrationer** er klasser (`Migration::up( wpdb )`), registreret i `Schema::migrations()` med den version, de giver, som nøgle. Højeste nøgle er forventet version. En released migration ændres eller omnummereres aldrig.
- **`Migrator`** kører manglende migrationer i stigende rækkefølge og gemmer versionen **efter hver succesfuld migration**. Ved fejl stopper kørslen, og versionen forbliver på sidste succes. Migrationer skal være idempotente. `dbDelta()` bruges inde i migrationer til tabel-DDL.
- **Lås:** option `merchboard_db_migration_lock` oprettet atomisk med `add_option()`. Låse ældre end 5 minutter overtages.
- **Triggere:** `register_activation_hook` (altid, idempotent) og et versionstjek på `plugins_loaded` før modulerne registreres (én autoloaded option-læsning). Efter en fejl pauses automatiske forsøg i 5 minutter (transient), og administratorer ser en generisk notice. Detaljer går til serverens error log, indtil Logger findes (fase 4).
- **Tidsstempler:** `DATETIME` i UTC, sat af applikationen med `current_time( 'mysql', true )`. Ingen `CURRENT_TIMESTAMP`/`ON UPDATE`-defaults i schemaet.
- Ingen fremmednøgler, ingen `down()`-migrationer (rollback via backup) og ingen migrationsbiblioteker.

## Alternatives considered
- **Kun `dbDelta()` på hver aktivering/versionsskift** (uden migrationsliste): simpelt, men uden rækkefølge og uden mulighed for datamigrationer eller kolonneomdøbninger. Det bliver et problem, så snart schemaet skal ændres (fx `user_id` → members-tabel).
- **Plugin-versionen som schemaversion:** kobler releases og schemaændringer. En release uden schemaændring ville trigge unødvendige kørsler.
- **Migrationsbibliotek** (fx Phinx): runtime-dependency (ADR-004), ukendt for WordPress-kontekst og overkill.
- **Semver-streng som schemaversion:** heltal er entydigt og trivielt sammenligneligt.
- **Tidsstempler via MySQL-defaults:** afhænger af sessionens tidszone, understøttes forskelligt af SQLite og håndteres dårligt af `dbDelta()`.

## Reason
WordPress-nativt (options, `dbDelta`, `add_option`-lås), lille nok til at forstå på fem minutter, og tilstrækkeligt til fremtidige schema- og dataændringer.

## Consequences
- Hver schemaændring = ny migrationsklasse + en linje i `Schema::migrations()` + DATABASE.md + CHANGELOG.
- Migrationer skal skrives idempotent og verificere deres resultat.
- MySQL-adfærd for `dbDelta()` skal verificeres i CI/staging (fase 7/16). Playground (SQLite) er ikke autoritativ.

---

# ADR-020: Creator↔WordPress-bruger-relation og minimal statusmodel

## Date
2026-09-24

## Status
Accepteret (fase 3). Præciserer ADR-005.

## Context
ADR-005 planlagde `user_id NOT NULL UNIQUE` og statusserne `active`/`suspended`/`archived`. Ved implementering af tabellen skulle det afgøres, om en creator kan eksistere uden login, hvad der sker, når brugeren slettes, og hvor mange tilstande der reelt er brug for nu.

## Decision
- `merchboard_creators.id` er creator'ens identitet og den eneste reference for fremtidig domænedata.
- `user_id` er **nullable** og **UNIQUE**: højst én creator pr. WordPress-bruger (databasegaranteret), mens creators kan eksistere uden login. Mange `NULL` er tilladt.
- Ingen fremmednøgle til `wp_users`. Sletning af en bruger (fase 6) sætter `user_id = NULL` og `status = inactive`. Creator-data slettes aldrig automatisk.
- En bruger flyttes til en anden creator ved først at frakoble den gamle (`user_id = NULL`).
- Statusmodel: PHP backed enum `CreatorStatus` med **`active`** og **`inactive`**. Ukendte værdier afvises ved læsning. Nye tilstande tilføjes, når en fase har et konkret behov (kolonnen er `VARCHAR`, så det kræver ingen schemaændring).
- Udeladt indtil behov: `slug`, `created_by` og `merchboard_creatormeta` (flyttet til fase 14).

## Alternatives considered
- **`user_id NOT NULL`:** tvinger en dinglende reference efter brugersletning eller kræver sletning af creator'en, hvilket er uacceptabelt for salgshistorik.
- **Betinget unikhed ("én *aktiv* creator pr. bruger"):** MySQL har ingen partielle indexes. Det ville kræve genererede kolonner eller applikationslogik uden databasegaranti.
- **Tre eller flere statusser nu:** "suspended" og "archived" har endnu ingen adfærdsforskel i systemet. YAGNI.

## Reason
Databasegaranteret integritet, klar adskillelse mellem login-konto og forretningsenhed, og ingen tilstande uden adfærd.

## Consequences
- Adgangsreglen (fase 8) kræver `status = active` **og** en koblet bruger.
- USER-ROLES, ADMIN og feature-dokumenter bruger `active`/`inactive` og "frakobl bruger" i stedet for "suspendér"/"arkivér".
- En members-tabel (teams) kan senere erstatte `user_id` via en migration uden at ændre creator-ID'er.

---

# ADR-021: Tekniske logs via Logger-abstraktion med WooCommerce/error_log-backend; audit trail adskilt

## Date
2026-09-24

## Status
Accepteret (fase 4). Erstatter ADR-012.

## Context
ADR-012 planlagde én egen tabel (`merchboard_logs`) til både tekniske logs og audit, med retention-cron. Fase 4 skal etablere et konsekvent og sikkert logging-fundament uden schemaændringer og uden at gøre WooCommerce til en afhængighed. WordPress core har ingen struktureret logger, kun `error_log()`. WooCommerce har en moden logger med admin-visning (WooCommerce → Status → Logs), fil- og database-handlers og egen tærskel.

## Decision
- **Abstraktion:** interface `Logger` (`debug`, `info`, `warning`, `error`) med struktureret `context`. Standardimplementering `PluginLogger` (tærskel, sanitization via `LogContext`) og `LogWriter`-backends. Registreret i containeren og injected. Ingen statiske kald og ingen singleton.
- **Backend:** `WooCommerceLogWriter` bruger `wc_get_logger()` (source `merchboard`), når WooCommerce er aktivt og `woocommerce_init` har kørt. Ellers, eller hvis WooCommerce' logger fejler, bruges `ErrorLogWriter` (`error_log()`), som WordPress dirigerer til `debug.log` ved `WP_DEBUG_LOG` eller til serverens log.
- **Niveauer:** kun de fire nævnte. Værdierne mapper 1:1 til WooCommerce/PSR-3.
- **Tærskel:** `debug` ved `WP_DEBUG`, ellers `warning`. Filteret `merchboard_log_level` kan tilsidesætte. Pluginet ændrer aldrig WordPress' debug-indstillinger.
- **Sikkerhed:** nøglebaseret maskering, exceptions reduceret til klasse og kode (besked kun fra egne exceptions), ingen stack traces, kontroltegn fjernet og længde- og dybdegrænser.
- **Audit trail** er ikke teknisk logging. Den bliver en separat tabel og service, når de første audit-hændelser opstår (fase 6), med admin-visning i fase 11.

## Alternatives considered
- **Egen log-tabel (ADR-012):** kræver schema, retention-cron og admin-UI. Den blander drift-logs med forretningsdata og giver risiko for databasevækst ved fejl-loops.
- **Kun `error_log()`:** ingen admin-visning, når WooCommerce findes, men acceptabelt som fallback.
- **Kun WooCommerce' logger:** gør WooCommerce til en afhængighed. Uacceptabelt.
- **Eksterne logging-biblioteker (Monolog m.fl.):** runtime-dependency (ADR-004).
- **Flere niveauer (notice/critical/…):** ingen konkret brug. Kan tilføjes, hvis der opstår behov.

## Reason
WordPress-nativt, ingen schema og ingen cron. Administratorer får logs i WooCommerce' velkendte UI, når shoppen kører, og pluginet virker fuldt uden WooCommerce.

## Consequences
- Tekniske logs er ikke søgbare i wp-admin uden WooCommerce. Uden WooCommerce skal serverens log eller `debug.log` bruges.
- Med WooCommerce-backenden gælder også WooCommerce' egen log-tærskel og retention.
- Poster logget før `woocommerce_init` (fx migrationer lige efter en plugin-opdatering) går til `error_log()`.
- Roadmap: fase 4 leverer logging uden tabel og cron. Audit-tabellen flyttes til fase 6, audit-visning til fase 11, og deactivation hook til fase 12 (rewrite rules).

---

# ADR-022: Deklarativ rolle- og capability-synkronisering med egen version

## Date
2026-09-24

## Status
Accepteret (fase 5)

## Context
Roller og capabilities lagres af WordPress i `wp_user_roles` og overlever deaktivering, opdatering og (efter datapolitikken) uninstall. Definitionerne vil ændre sig i senere faser (nye capabilities, forældede fjernes), og plugin-opdateringer udløser ikke activation-hooken. Samtidig må pluginet ikke nulstille administratorers rettigheder, ikke røre andre plugins' capabilities, og creator-rollen må aldrig kunne bære administrative rettigheder.

## Decision
- **Single source of truth:** `Capabilities` (konstanter og definitioner). Pluginet ejer alle capabilities med prefix `merchboard_`.
- **Deklarativ sync** (`RoleManager`) via role-API'et, aldrig direkte option-manipulation:
  - `merchboard_creator` holdes på **præcis** det definerede sæt. Uventede capabilities fjernes og logges (`warning`).
  - `administrator` får pluginets admin-capabilities tilføjet, og forældede `merchboard_*` fjernes. Øvrige capabilities røres aldrig.
  - Andre roller og brugere røres aldrig.
- **Egen version** `merchboard_roles_version` (heltal, `RoleManager::VERSION`) i stedet for en database-migration. Sync køres ved aktivering (altid) og når versionen er bagud (`Installer::maybe_upgrade()`, én autoloaded option-læsning). Uafhængig af schema-migrationer.
- **Deaktivering og uninstall** bevarer rolle og capabilities. Fjernelse kun med opt-in-sletning i fase 9.
- Meta-capabilities (`map_meta_cap`) kommer i fase 8 sammen med `CreatorContext`.

## Alternatives considered
- **Rolle-ændringer som database-migrationer (ADR-019):** migrationer er imperative og beregnet til schema. Roller er deklarativ konfiguration, hvor den ønskede slut-tilstand er det interessante. En migration pr. capability-ændring giver mange små trin og ingen løbende håndhævelse.
- **Kun `add_role()` ved aktivering:** `add_role()` gør intet, hvis rollen findes, så nye capabilities rulles ikke ud ved opdatering, og manuelle eskaleringer bliver aldrig rettet.
- **Kun additiv sync af creator-rollen (respektér manuelle tilføjelser):** fleksibelt for administratorer, men åbner for utilsigtet privilege escalation via rolle-editorer. Security prioriteres. Har et site brug for andre rettigheder, bruges en anden rolle.
- **`manage_options` som admin-check:** kan ikke gives til fx en shop manager uden fulde admin-rettigheder.

## Reason
Forudsigelig slut-tilstand, idempotens, sikker håndtering af opdateringer og et indbygget værn mod eskalering. Brug af WordPress' egne APIs.

## Consequences
- Ændringer i `Capabilities` kræver, at `RoleManager::VERSION` hæves.
- Manuelle ændringer af `merchboard_creator` overskrives ved næste sync (dokumenteret).
- Sites uden rollen `administrator` skal tildele plugin-capabilities manuelt (warning logges). Settings-baseret tildeling til andre roller kommer i fase 9.

---

# ADR-023: Audit trail som append-only forretningsdata med transaktionel skrivning

## Date
2026-09-24

## Status
Accepteret (fase 6)

## Context
Creator-administration skal registrere hvem der ændrede hvad (ADR-021 udskilte audit fra tekniske logs). Registreringen skal være konsistent med ændringen, respektere privacy og ikke kunne manipuleres fra requesten.

## Decision
- **Tabel** `merchboard_audit_log` (`action`, `actor_user_id` nullable, `creator_id` nullable, `context` JSON, `created_at` UTC) via migration 2.
- **Lukket action-sæt** (`AuditAction`-enum), **én record pr. semantisk ændring**: `creator_created`, `creator_updated` (kun feltnavne), `creator_activated`/`creator_deactivated` (tidligere status) og `creator_user_linked`/`creator_user_unlinked` (bruger-ID).
- **Actor og tid bestemmes server-side** i `AuditTrail` (`get_current_user_id()`, `current_time( 'mysql', true )`). **NULL-actor** for systemhandlinger, så der aldrig opfindes et bruger-ID.
- **Privacy:** ingen display names eller andre værdier i context, kun feltnavne, statusser og ID'er. Context renses desuden af `LogContext`. Ingen IP/user agent.
- **Append-only:** repositoriet har kun append og læsning. Sletning sker kun via opt-in "slet alle data" (fase 9).
- **Konsistens:** `CreatorService` skriver creator-ændring og audit-record(s) i én **rigtig databasetransaktion** (`Transaction`: `START TRANSACTION`/`COMMIT`/`ROLLBACK` via `$wpdb`). Fejler audit-skrivningen, rulles ændringen tilbage, og fejlen propagerer og logges af handleren. Rolleændringer (`wp_usermeta`) sker **efter** commit, så en rollback aldrig efterlader en rolle-cache ude af sync. Fejler rolleændringen, fejler adgangen sikkert, fordi adgang kræver både rolle og aktiv record.

## Alternatives considered
- **Audit via Logger/WooCommerce-log:** tekniske logs har anden retention og tærskel og er ikke forretningsdata (ADR-021).
- **Én `creator_changed`-action med diff:** kompakt, men sværere at filtrere og fristende at gemme værdier. Én action pr. semantisk ændring er tydeligere.
- **Gemme gamle/nye display names:** nyttigt for historik, men personnavne i en uforanderlig log komplicerer GDPR (sletning). Kan tilføjes senere med en ny ADR.
- **Audit først, ændring bagefter (uden transaktion) eller "best effort":** kan efterlade audit for ændringer, der aldrig skete, eller omvendt. En pseudo-transaktion ville give falsk sikkerhed.
- **WordPress hooks som event-bus til audit:** løsere kobling, men gør konsistens med transaktionen svær. Kan tilføjes senere ovenpå.

## Reason
Pålidelig, manipulationssikker og privacy-venlig historik med en ærlig konsistensgaranti. Rollback er verificeret i SQLite/Playground.

## Consequences
- Transaktionsgarantien forudsætter en transaktionel storage engine (InnoDB på MySQL/MariaDB, som er WordPress' default). MyISAM ville ikke rulle tilbage. Fejlen logges så, men ændringen består. MySQL-verifikation sker i fase 7/16. *(Ændret af ADR-024: uden transaktionel engine skrives intet.)*
- `Transaction` er ikke re-entrant. Fremtidige use cases må ikke indlejre transaktioner.
- Nye auditerbare hændelser kræver nye `AuditAction`-cases (ingen fri tekst).
- Audit-retention er et åbent spørgsmål. *(Afklaret for v0.1.0 af ADR-029: ubegrænset opbevaring. En produktionspolitik besluttes før produktion.)*

---

# ADR-024: Database-hardening: fail closed uden transaktioner, atomisk migrationslås og integrationstests mod rigtig database

## Date
2026-09-24

## Status
Accepteret (fase 7). Ændrer konsekvensen om MyISAM i ADR-023.

## Context
Fase 3 og 6 var kun kørt mod SQLite (Playground) og unit-test-doubles. En gennemgang mod MySQL/MariaDB-semantik viste tre reelle huller:

1. **Migrationslåsen** brugte `add_option()`. På MySQL/MariaDB kører den `INSERT … ON DUPLICATE KEY UPDATE`. En request med forældet options-cache overskriver derfor en andens lås og får "succes", så to requests kan migrere samtidig. Overtagelse af en forladt lås (`delete_option` + `add_option`) havde samme kapløb, og frigivelsen slettede låsen uanset ejer.
2. **Transaktioner** virker kun på transaktionelle engines. Med MyISAM ville en creator-ændring bestå, mens audit-recorden fejlede (eller omvendt).
3. **Audit-context** blev gemt som UTF-8-JSON. På en legacy `utf8mb3`-tabel ville 4-byte-tegn få audit-skrivningen og dermed forretningsændringen til at fejle. Ukodbar context blev gemt som tom.

Desuden fandtes ingen reproducerbar måde at køre koden mod en rigtig database på. Der er ingen Docker, MySQL eller MariaDB på udviklingsmaskinen.

## Decision
- **Migrationslås** på options-rækken direkte: `INSERT IGNORE` (atomisk), compare-and-swap-`UPDATE` på den forældede værdi ved overtagelse, og `DELETE` kun med egen token. Samme mønster som WordPress' `WP_Upgrader::create_lock()`, plus ejer-token.
- **Fail closed:** `TransactionSupport` spørger `information_schema` (`TABLES` join `ENGINES.TRANSACTIONS`), om alle plugin-tabeller er transaktionelle. Er de ikke det, afviser `Transaction::run()` at starte, og intet skrives. Fejlen logges med tabel og engine, og admin-siden viser en notice. Der angives **ingen** engine i `CREATE TABLE` (som WordPress core). Server-default er InnoDB. SQLite er altid transaktionel. Valgt af projektejeren 2026-09-24.
- **Audit-context** gemmes som ASCII-JSON med erstatning af ugyldig UTF-8 og ikke-endelige tal.
- **Integrationstests** mod rigtig WordPress og database med en egen let PHPUnit 11-bootstrap (`tests/Integration`) og `roots/wordpress-no-content` (Composer, wordpress.org). Lokalt en **portabel MariaDB** (officiel ZIP fra archive.mariadb.org, fastlåst version og SHA-256, kun dev, kun under testkørslen, ingen service). I CI den MySQL-server, som GitHubs Ubuntu-runner leverer. Begge dele er valgt af projektejeren 2026-09-24. archive.mariadb.org er dermed en godkendt downloadkilde for dev-værktøj.

## Alternatives considered
- **Hardcode `ENGINE=InnoDB`:** dækker kun nye tabeller, ikke eksisterende eller konverterede. Tjekket er nødvendigt alligevel. Fravalgt af projektejeren.
- **Kun advarsel ved MyISAM (best effort):** tillader ændringer uden audit-record, som ADR-023 netop skal forhindre. Fravalgt.
- **`wp-phpunit` + `yoast/phpunit-polyfills`** (oprindelig roadmap-plan): vi har ikke brug for `WP_UnitTestCase`-factories endnu, projektet kører allerede PHPUnit 11, og harnessen er lille og uden ekstra dependencies. Kan genovervejes, når REST-tests (fase 14) har brug for factories.
- **Docker/LocalWP:** ikke til stede, og et LocalWP-site kræver eksplicit udpegning (Project Isolation).
- **`GET_LOCK()`:** MySQL-specifikt, ikke i SQLite-oversættelsen, og låsen følger forbindelsen, ikke requesten.

## Reason
Konsistensgarantien i ADR-023 bliver ægte på alle engines, i stedet for at afhænge af serverkonfigurationen. Migrationer kan ikke længere køre dobbelt. Databaseadfærden er bevist mod en rigtig server (MariaDB 10.11.19) med reproducerbare tests, som alle kan køre.

## Consequences
- Et site med MyISAM-tabeller kan ikke ændre creators, før tabellerne konverteres til InnoDB. Det er et bevidst krav og dokumenteret i DATABASE.md.
- Hver creator-skrivning koster én `information_schema`-forespørgsel pr. request, indtil et positivt resultat er cachet.
- MySQL er først verificeret, når CI-jobbet er set grønt. Staging (fase 16) er stadig autoritativt for produktionsmiljøet.
- Nye plugin-tabeller er automatisk omfattet af engine-tjekket (`Tables::all()`).
- MariaDB-versionen i `bin/integration.mjs` skal holdes ajour og helst matche produktionen, når versionen kendes (åbent spørgsmål 2).

---

# ADR-025: Permanent sletning ved uninstall kræver eksplicit opt-in og sletter kun præcist plugin-ejede data

## Date
2026-09-24

## Status
Accepteret (fase 9). Suppleret af ADR-030: pluginets egen product meta `_merchboard_creator_id` slettes også ved opt-in-uninstall. Anden WooCommerce-data røres fortsat ikke. Suppleret af ADR-044 (2026-10-07): user meta-nøglen `merchboard_dashboard_theme` slettes også ved opt-in-uninstall (præcist navn). Suppleret af ADR-059 (2026-10-12): creators (arkiveret), audit-log, payouts og afregningsbilag bevares; ventende payouts afbryder sletningen; reglen "ingen audit ved uninstall" gælder uændret.

## Context
Uninstall bevarede indtil nu alle data (fase 3-8), fordi creators og audit er forretningsdata. Pluginet skal kunne fjernes helt, men permanent datatab må aldrig ske ved et uheld. Det må heller ikke ramme WordPress-, WooCommerce- eller andre plugins' data, eller andre sites i et multisite-netværk. `DROP TABLE` kan ikke indgå i en transaktion.

## Decision
- **Opt-in:** Settingen `merchboard_settings['delete_data_on_uninstall']` er default fra og tæller kun som præcis `true`. Den ændres kun via `SettingsService`, som kræver `merchboard_manage_settings` og, for at slå den til, det skrevne ord `DELETE` (server-side). Ændringen audit-logges (`settings_updated`, nyt action i det lukkede sæt), og audit og option skrives i én transaktion (audit først, option sidst). Formularen går via `admin-post.php` som creator-administrationen, ikke via Settings API (som kræver `manage_options`).
- **Uninstall:** `uninstall.php` → `Uninstaller` gør intet uden opt-in. Med opt-in, for det aktuelle site: fjern `merchboard_creator` og direkte plugin-capabilities fra brugere (brugere og deres øvrige roller bevares) → fjern plugin-capabilities fra alle roller og derefter rollen → drop tabellerne i `Tables::all()` efter præcist navn → slet plugin-options og transient → slet `merchboard_settings` **sidst**.
- **Ejerskab ved oprydning = præcise navne**, ikke prefix: `merchboard_creator` og `Capabilities::all()`. ADR-022's prefix-regel bruges fortsat ved sync af pluginets egne roller, men uninstall må ikke fjerne en fremmed `merchboard_*`-rolle eller -capability. En capability, der udgår af `Capabilities`, skal fortsat listes til oprydning.
- **Konsistens uden falsk transaktion:** Hvert trin er idempotent. Fejler et tabel-drop, stopper forløbet før options slettes, så opt-in'en bevares og en senere uninstall fortsætter. Uninstall skriver ingen audit-records.
- **Multisite:** kun det aktuelle site (WordPress kører uninstall én gang uden `switch_to_blog`). Ingen netværks-oprydning.

## Alternatives considered
- **Slet altid ved uninstall** (WordPress-konvention for mange plugins): uacceptabelt for forretningsdata.
- **Kun afkrydsningsfelt uden skrevet bekræftelse:** for let at aktivere ved et uheld.
- **Prefix-baseret oprydning** (`merchboard_*`): fjerner også fremmede roller og capabilities med samme prefix (reproduceret i en integrationstest). Fravalgt.
- **Transaktion om hele sletningen:** DDL committer implicit, så garantien ville være falsk.
- **Iterere alle sites på multisite:** kræver netværks-UI og -opt-in og er ikke understøttet endnu.
- **Settings API:** kræver `manage_options` (eller filter), og pluginet har sin egen capability.

## Reason
Permanent sletning bliver et bevidst, sporbart og autoriseret valg, som kun rammer pluginets egne data, er sikkert at gentage og kan genoptages efter en fejl.

## Consequences
- Et site kan fjerne Merch Dashboard helt uden efterladte tabeller, options, roller eller capabilities.
- Uden opt-in er uninstall uændret (intet slettes).
- Tekniske log-poster i WooCommerce-log eller `debug.log` slettes ikke, fordi de ejes af WooCommerce/serveren.
- Nye plugin-tabeller og -capabilities er automatisk omfattet via `Tables::all()` og `Capabilities::all()`. Nye options skal tilføjes i `Uninstaller`.

---

# ADR-026: Creator-dashboardets indgang og restriktioner for rene creators

## Date
2026-09-24

## Status
Accepteret (fase 12). Projektejeren har besluttet URL, slug og blokeringens omfang.

## Context
Fase 12 skal give creators en indgang (`/creator-dashboard/`), sende dem dertil efter login og holde dem ude af wp-admin, admin bar og Application Passwords. Den oprindelige formulering ("creators uden `merchboard_manage`") ville også ramme editors og shop managers, der samtidig er creators, og tage wp-admin fra dem, selvom de har brug for det i deres arbejde. Samtidig skal inaktive creators og brugere, der kun har creator-rollen uden record, også holdes ude af wp-admin, selvom de ikke har dashboard-adgang. Dashboard-URL'en var et åbent spørgsmål (8).

## Decision
- **URL:** `/creator-dashboard/` (åbent spørgsmål 8). Slug'en kan ændres **nu** under Merch Dashboard → Settings (`merchboard_settings['dashboard_slug']`, `merchboard_manage_settings`, egen nonce). Den valideres (format, reserverede WordPress/WooCommerce-stier, eksisterende indhold og rewrite-baser) og audit-logges (`settings_updated` med gammel og ny værdi).
- **Rewrite rules:** De gemte regler slettes (`delete_option( 'rewrite_rules' )`) ved aktivering, deaktivering (`Deactivator`) og slug-ændring, og når de gemte regler mangler den aktuelle regel. WordPress genopbygger dem ved næste request.
- **Dashboard-adgang** afgøres uændret og alene af `CreatorContext` (fire betingelser, fail closed).
- **Ren creator** (`CreatorRestrictions::applies_to()`): `merchboard_access_dashboard` **og ingen** af `merchboard_manage`, `edit_posts` eller `manage_woocommerce`. Det omfatter alle med creator-rollen, også inaktive creators og rollen uden record. For rene creators, og kun for dem:
  - login-redirect til dashboardet (WordPress og WooCommerce). Kun validerede dashboard-deep-links på samme site respekteres;
  - wp-admin redirectes til dashboardet (`admin_init` og `admin_page_access_denied`, prioritet 0). AJAX, `admin-post.php`, `async-upload.php`, cron, REST og CLI undtages;
  - admin bar skjules;
  - Application Passwords er slået fra (oprettelse og brug).
- Restriktionerne er altid slået til. Der er ingen til/fra-knapper, før der er et konkret behov.
- `edit_posts` og `manage_woocommerce` er fremmede capabilities. De tjekkes kun og tildeles aldrig. De står som konstanter i `Capabilities`, så der ikke er capability-strenge andre steder.

## Alternatives considered
- **Alle creators uden `merchboard_manage`** (oprindelig tekst): ville fjerne wp-admin fra editors og shop managers, der også er creators. Fravalgt af projektejeren.
- **Kun brugere med aktiv creator-adgang:** inaktive creators og rollen uden record ville beholde wp-admin (profil) og Application Passwords. Fravalgt.
- **Fast slug (kun konstant/filter):** enklere, men projektejeren ønskede den konfigurerbar nu.
- **`flush_rewrite_rules()` ved ændring:** genopbygger med den aktuelle requests regler, altså den gamle slug eller et plugin, der er ved at blive deaktiveret. Fravalgt til fordel for at slette de gemte regler.
- **Overstyre WooCommerce' egen wp-admin-regel generelt:** unødvendigt indgreb. Vores guard kører før og gælder kun rene creators.

## Reason
Rene creators får én forudsigelig indgang og ingen adgang til WordPress' egne flader. Personale, der også er creators, mister intet. Reglen er et rent capability-tjek uden databaseopslag, så den kan ikke fejle åben.

## Consequences
- En ren creator, der også har `merchboard_view_logs` uden `merchboard_manage`, kan ikke nå Audit log. Giv også `merchboard_manage`.
- En deaktiveret creator forbliver logget ind, men dashboardet giver 403 fra næste request.
- Findes en side med standard-slug'en allerede ved aktivering, vinder dashboardet. Vælg en anden slug i Settings.
- Fase 13 skal udvide dashboardets CSP med `script-src` for egne handles.

---

# ADR-027: Creator-dashboardet skrives i TypeScript (strict) med React og @wordpress/scripts

## Date
2026-09-25

## Status
Accepteret (fase 13). Besluttet af projektejeren (lukker åbent spørgsmål 3). Supplerer ADR-010.

## Context
Dashboardet vokser over mange faser (profil, produkter, ordrer, salg) og er bygget på REST-kontrakter. JavaScript med JSDoc giver svag kontrol med kontrakter og refaktorering. Beslutningen skulle træffes før den første frontend-kode (fase 13), så der ikke skal migreres senere.

## Decision
- Al creator-dashboard-kode er TypeScript (`.ts`/`.tsx`) med React via `@wordpress/element`.
- Build, lint og test via den eksisterende `@wordpress/scripts` (Babel transpilerer TypeScript). Ingen Vite, Next.js, separat bundler, dev-server eller egen webpack-konfiguration.
- `tsc` kun til typetjek (`npm run typecheck`, `noEmit`) med `strict`, `noImplicitAny`, `noUncheckedIndexedAccess`, `exactOptionalPropertyTypes` m.fl. `any` er forbudt (ESLint).
- Data over en trust-grænse (bootstrap-data, REST-svar) er `unknown` og valideres med små lokale runtime-checks. Intet schema-bibliotek.
- Ingen global state-library. Almindelig React-state og egne hooks. Et bibliotek kræver en ny ADR.
- TypeScript er compile-time typesikkerhed, **ikke** sikkerhed. Backend er autoritativ for login, creator-identitet, status, capabilities og data.
- Nye dev-dependencies: `typescript`, `@types/react`, `@types/react-dom`, `@wordpress/element`, `@wordpress/api-fetch` og `@wordpress/i18n`. Pakkerne leveres ved runtime af WordPress (externals). Der er ingen runtime-dependencies og intet testbibliotek ud over Jest fra `@wordpress/scripts`.
- Admin-JavaScript fra tidligere faser (`assets/js/creator-user-search.js`, vanilla uden build) forbliver JavaScript.

## Alternatives considered
- **JavaScript + JSDoc:** ingen build-ændring, men svag håndhævelse. Fravalgt.
- **Vite/Next.js eller egen webpack-konfiguration:** mister WordPress' dependency extraction og `*.asset.php`, og kræver mere vedligehold. Fravalgt (jf. ADR-010).
- **Runtime schema-bibliotek (fx Zod):** ekstra bundle og dependency for få, simple kontrakter. Revurderes, hvis kontrakterne vokser.
- **Testing Library:** fravalgt indtil videre. `createRoot` + `act` fra React dækker behovet uden ny dependency.

## Reason
Typesikre kontrakter og sikker refaktorering over mange faser, uden at forlade WordPress' toolchain eller tilføje runtime-vægt.

## Consequences
- `npm run lint` omfatter typetjek. CI kører ESLint, stylelint, `tsc`, Jest og build.
- WordPress' React-version afgør runtime (React 18.3 på WordPress 6.7). Koden bruger kun API'er, der findes i React 18 og 19.
- Typerne for REST-svar skal matche backendens faktiske kontrakt og må ikke opfinde felter.

---

# ADR-028: Release via tag, genbrug af bin/package.mjs og draft-release; staging med manuel upload

## Date
2026-09-25

## Status
Accepteret (fase 16). Draft-release og staging (`devpage.ccmerch.dk`, manuel upload) er besluttet af projektejeren.

## Context
Roadmap-fase 16 planlagde et workflow på tag `v*` med `composer --no-dev`, `npm run build` og zip efter `.distignore`. Siden er to ting ændret. Pluginet distribueres uden `vendor/` (ADR-017), så Composer er overflødigt i en release. MVP-checkpointet indførte `bin/package.mjs` som den autoritative, deterministiske pakke fra en allowlist, med sikkerhedsnet mod forbudte og manglende filer. En release må ikke kunne udgives med en anden version eller commit end tagget, og en fejl må ikke nå ud til brugere automatisk.

## Decision
- `.github/workflows/release.yml` kører på tags `v*`. Det genbruger alle CI-jobs fra `ci.yml` (`workflow_call`) og pakker kun, hvis de er grønne.
- Pakken bygges med `npm run package -- --tag vX.Y.Z`, altså samme script som lokalt. Ingen `composer install` og ingen zip efter `.distignore`. Scriptet kræver, at tagget er `v` + pluginversionen og peger på den byggede commit. Header, `MERCHBOARD_VERSION` og `package.json` skal have samme version, og versionen skal være SemVer.
- Tagget commit skal ligge på `main`. ZIP'en kontrolleres uafhængigt med `unzip -t`, og der publiceres en `.sha256` sammen med den.
- Release notes er sektionen `## [X.Y.Z]` i `CHANGELOG.md`. Mangler den, fejler workflowet.
- Releasen oprettes som **draft** med `gh release create --draft --verify-tag` (GitHub CLI på runneren). Projektejeren udgiver den efter test på staging.
- Permissions er `{}` som standard, `contents: read` til tjek og `contents: write` kun til release-jobbet. Kun GitHubs egne actions, ingen secrets ud over `GITHUB_TOKEN`.
- Staging er `https://devpage.ccmerch.dk`. Deploy sker ved manuel upload efter tjeklisten i DEVELOPMENT.md, inkl. MySQL-verifikation.

## Alternatives considered
- **Zip efter `.distignore` i workflowet (roadmap-planen):** en parallel pakkeløsning, der kan glide fra den validerede allowlist. Fravalgt.
- **Tredjeparts release-actions (fx softprops/action-gh-release):** ekstra supply chain med skriveadgang til repo'et. `gh` er forinstalleret og vedligeholdt af GitHub. Fravalgt.
- **Udgiv releasen straks:** en pakke, der er grøn i CI men fejler på et rigtigt site, ville nå ud. Fravalgt af projektejeren.
- **SFTP-deploy fra CI:** kræver hosting-credentials i GitHub og en ny ekstern integration (ADR-016). Fravalgt for nu.

## Reason
Én pakkeproces, samme sikkerhedsnet lokalt og i CI, mindst mulige rettigheder og et menneskeligt godkendelsestrin før udgivelse.

## Consequences
- En release kræver en release-commit (versions-bump, `npm run i18n`, CHANGELOG-sektion) og et tag på `main`. Proceduren står i DEVELOPMENT.md.
- ZIP-navnet er fortsat `merchboard-mvp-<version>.zip`. Rodmappen er `merchboard/`, så WordPress opdaterer det installerede plugin uanset filnavnet.
- Et fejlet workflow opretter ingen release. Et pushet tag flyttes ikke. Rettelser udgives som ny patch-version.
- Workflowet kan kun verificeres på GitHub. Den første kørsel skal kontrolleres under Actions.

---

# ADR-029: Ubegrænset audit-retention i v0.1.0; produktionspolitik besluttes før produktion

## Date
2026-09-25

## Status
Accepteret (fase 16). Besluttet af projektejeren. Supplerer ADR-023 og lukker åbent spørgsmål 10 for v0.1.0. Gælder v0.1.0 og staging. Det er **ikke** en permanent beslutning om retention i produktion.

## Context
ADR-023 gjorde audit trail til append-only forretningsdata og lod retention stå åben. Åbent spørgsmål 10 (hvor længe skal audit-records bevares, fx ubegrænset, 5 eller 10 år) skulle afklares senest i fase 16, før den første release (`v0.1.0`). Den første release installeres på staging, ikke i produktion. Valget påvirker GDPR-dokumentationen.

## Decision
> Audit records are retained indefinitely in v0.1.0. No automatic retention/deletion policy is implemented. A production retention policy must be decided before production use.

- I v0.1.0 bevares audit-records ubegrænset. Der er ingen automatisk sletning, ingen WP-Cron og ingen retention-indstilling.
- Audit-loggens adfærd er uændret. Records slettes kun ved opt-in "slet alle data ved afinstallation" (ADR-025).
- Før pluginet tages i brug i produktion, skal en retention-politik besluttes (periode, evt. indstilling, GDPR-begrundelse) og registreres i en ny ADR. Implementeringen er en separat opgave.

## Alternatives considered
- **Fast periode nu (fx 5 eller 10 år) med automatisk sletning:** kræver WP-Cron, en indstilling og tests, og en produktbeslutning om perioden. Ikke nødvendigt for staging. Udskudt til før produktion.
- **Retention-indstilling i dage (planlagt i ADMIN.md, Settings → Advanced):** samme som ovenfor. Udskudt.

## Reason
v0.1.0 skal verificeres på staging. Den nuværende, testede adfærd er tilstrækkelig dertil, og den mister ingen data. Produktionspolitikken træffes bedst, når kravene til produktion og GDPR kendes.

## Consequences
- Audit-tabellen vokser uden grænse i v0.1.0. Det er acceptabelt på staging (få records).
- Produktionsbrug er blokeret, indtil der er besluttet en retention-politik. Beslutningen står under "Next recommended steps" i PROJECT-STATUS.md.
- Indføres automatisk sletning senere, skal den respektere append-only-princippet (ADR-023). Sletning sker kun efter politikken og aldrig via admin-UI for enkelte records.
- **Note 2026-10-12 (ADR-059):** audit-loggen bevares nu også ved opt-in-afinstallation. Opbevaringsperioden er fortsat ikke besluttet (R3).

---

# ADR-030: WooCommerce-modulet: minimum 10.3, én autoritativ skrivevej for produkt→creator og oprydning ved opt-in-uninstall

## Date
2026-09-25

## Status
Accepteret (fase 17, før implementering). Besluttet af projektejeren (D1-D6). Supplerer ADR-011 (WooCommerce-modul) og ADR-025 (uninstall). **D6 er præciseret af ADR-031:** fase 17 har to understøttede skriveveje (den klassiske produktskærm og en eksplicit administrativ engangs-backfill gennem `ProductCreatorLink`). Øvrige begrænsninger i D6 er uændrede. **D6 er ændret af ADR-032:** produktskærmen er ikke længere en skrivevej og viser ikke relationen. Den første skrivevej er Merch Dashboard (wp-admin) → creatorens redigeringsside (`ProductLinkSource::Admin`), og produktlisten får en skrivebeskyttet kolonne og et filter. **D6 er ændret af ADR-033 (2026-09-26):** ud over den manuelle admin-vej findes en godkendt, systembaseret kategori-skrivevej (`source: category`) gennem `ProductCreatorLink` uden capability-tjek for den aktuelle bruger. Engangs-backfill som skrivevej udgår. Uninstall sletter også `_merchboard_creator_link_source`. **Grænsen i D6 er ændret af ADR-034 (2026-09-26):** WordPress' rå meta-API og `wp post meta` via WP-CLI er ikke længere uden for vagterne. `ProtectedProductMeta` afviser generiske skrivninger af `_merchboard_creator_id` og `_merchboard_creator_link_source`, medmindre en eksplicit `ProtectedMetaWrite` for netop det produkt kører. Uden for grænsen er kun direkte SQL, kode der fjerner eller omgår pluginets hooks, og perioder uden indlæst WooCommerce-modul (uafklaret i ADR-034). **D4 er afstemt med vagten i ADR-036 (2026-09-26):** opt-in-uninstall sletter fortsat nøglerne via WordPress' meta-API (ingen direkte SQL). Når vagten er indlæst (fx `wp plugin uninstall --deactivate`), tillader den kun sletningen af de to nøgler, og kun når `WP_UNINSTALL_PLUGIN` er Merch Dashboards basename og opt-in er aktivt. **Rettet 2026-09-25 (før implementering):** D1 blev først besluttet som 10.4 ud fra antagelsen, at 10.4 kræver WordPress 6.7. WooCommerce 10.4.0's egen pakke kræver WordPress 6.8, så projektejeren har valgt 10.3 (se D1 og Alternatives considered).

## Context
Fase 17 kobler WooCommerce-produkter til creators via product meta `_merchboard_creator_id` (ADR-011). Før implementeringen skulle det afklares:
- hvilken WooCommerce-version modulet kræver (WOOCOMMERCE.md udskød det til fase 17),
- hvad der sker med en for gammel WooCommerce,
- om kolonnen "Creators" i ordrelisten (ADMIN.md) hører til fasen,
- om koblingen slettes ved opt-in-uninstall. ADR-025 og DATABASE.md sagde, at WooCommerce-meta aldrig slettes, men meta-nøglen ejes af pluginet,
- hvordan WooCommerce' mange skriveveje (produktskærm, REST, CSV-import, quick/bulk edit, duplicate) holdes under samme validering og audit.

## Decision
- **D1 – minimum:** `WC requires at least: 10.3` i plugin-headeren. Det er Merch Dashboards eget minimum for WooCommerce-modulet. WooCommerce 10.3.x er den seneste linje, der kræver WordPress 6.7, som er pluginets generelle minimum (ADR-003, uændret). Verificeret mod WooCommerce's egne plugin-headers og `readme.txt` på wordpress.org: 9.9.0-10.3.8 kræver WordPress 6.7, og 10.4.0 og senere kræver 6.8. Runtime-tjekket og headeren bruger samme værdi.
- **D2 – under minimum:** Er WooCommerce aktivt, men ældre end 10.3, indlæses `WooCommerceModule` ikke. Admin får en neutral requirements-notice efter det eksisterende `Requirements`-mønster. Der er ingen fatal og ingen delvis integration. Resten af pluginet virker. Uden WooCommerce vises ingen notice.
- **D3 – ordreliste:** Kolonnen "Creators" i ordrelisten er udskudt. Fase 17 indeholder ingen logik for ordrer eller ordrelisten.
- **D4 – livscyklus for koblingen:** Koblingen bevares ved deaktivering af pluginet, deaktivering af WooCommerce og opdateringer. Ved **opt-in-uninstall** (ADR-025) slettes `_merchboard_creator_id` fra de produkter og varianter, hvor nøglen findes, på det aktuelle site. Kun den præcise nøgle slettes, via WordPress' meta-API (virker også uden WooCommerce), idempotent og før tabellerne droppes. Anden WooCommerce- og produkt-meta røres aldrig.
- **D5 – test:** Ingen nye runtime- eller dev-dependencies. Testene bruger den eksisterende infrastruktur (Brain Monkey, WooCommerce-fixtures, integrationstests og Playground med WooCommerce fra wordpress.org). Viser implementeringen, at en dependency er nødvendig, stoppes der, og behovet forelægges projektejeren.
- **D6 – skriveveje:**
  - Koblingen har **én autoritativ domæneservice**. Alle understøttede ændringer bruger dens validering (creator findes og er aktiv, variant → parent), capability-tjek og audit i samme transaktion (ADR-023/024).
  - I fase 17 er **kun den almindelige WooCommerce-produktskærm** en understøttet skrivevej.
  - WooCommerce REST og CSV-import må ikke kunne ændre nøglen. Ændringer afvises tydeligt via de hooks, som undersøgelsen i fase 17 fastslår i den faktiske WooCommerce-version.
  - Quick/bulk edit får intet Creator-felt.
  - **Duplicate product** starter uden `_merchboard_creator_id`.
  - Der oprettes ingen nye offentlige REST-endpoints.
  - **Grænse for sikkerhedsmodellen (besluttet efter undersøgelsen i trin 1):** WordPress' rå meta-API (`update_post_meta()`/`add_post_meta()` fra vilkårlig PHP-kode) og `wp post meta update` via WP-CLI kræver kode- eller shell-adgang. De er **ikke-understøttede** bypasses på kode- eller administrationsniveau og blokeres ikke. Der laves ingen globale meta-hooks for at forsøge.
- **Ingen produktrettigheder til creators:** Fase 17 giver ikke `merchboard_creator` nogen WooCommerce-produktcapabilities (`edit_product`, `edit_products`, `publish_products`, `delete_products` m.fl.) og åbner ingen produktadgang i wp-admin eller dashboardet. `Capabilities::EDIT_PRODUCT` er kun en reference til at autorisere en bruger, der i forvejen må redigere produktet. Creators' egen produktadministration er udskudt til en senere fase og skal designes som en separat, begrænset funktion.

## Alternatives considered
- **Ingen minimumsversion eller kun `class_exists`:** ukendt API-adfærd på gamle versioner. Fravalgt.
- **Minimum 10.4 (første udgave af D1):** WooCommerce 10.4 kræver WordPress 6.8 og ville give modulet et højere, implicit WordPress-krav end pluginets generelle minimum 6.7. Det kunne kun løses ved at hæve ADR-003. Fravalgt.
- **Indlæse modulet på en for gammel WooCommerce med advarsel:** risiko for delvis funktion. Fravalgt.
- **Bevare meta ved uninstall (DATABASE.md før ADR-030):** efterlader plugin-ejede data i produkterne, selv om ejeren har valgt fuld sletning. Fravalgt.
- **Slette meta med SQL eller prefix-match:** i strid med ADR-025's præcise ejerskab og WordPress' meta-cache. Fravalgt.
- **REST og CSV-import som understøttede skriveveje gennem servicen:** mere at sikre og teste nu. Kan genovervejes senere med en ny beslutning.
- **Duplicate beholder koblingen:** en kopi ville få en creator uden et eksplicit, auditeret valg. Fravalgt.

## Reason
Forudsigelig kompatibilitet, ingen halvt fungerende integration og en kobling, der altid er valideret, autoriseret og auditeret, fordi den har én skrivevej. Fuld oprydning ved opt-in, uden at røre data, som pluginet ikke ejer.

## Consequences
- ADR-025's grænse "WooCommerce-data røres ikke" har nu én præcis undtagelse: pluginets egen meta-nøgle `_merchboard_creator_id`. Inventory'et i DATABASE.md er opdateret.
- `Uninstaller` skal have et trin til meta-nøglen, og nye plugin-ejede meta-nøgler skal fremover tilføjes eksplicit.
- WooCommerce' nye blok-baserede produkteditor bruger ikke de klassiske hooks til produktfelter. Understøttet skrivevej er den klassiske produktskærm.
- Koblinger lavet før uninstall med opt-in er væk efter geninstallation. Audit-tabellen er også væk.

---

# ADR-031: Kategori-mapping pr. creator som input til engangs-backfill; produkt-ejerskab via `_merchboard_creator_id`

## Date
2026-09-26

## Status
Accepteret (fase 17, før implementeringen af `ProductCreatorLink`). Besluttet af projektejeren. Supplerer ADR-011 og ADR-030 og **præciserer ADR-030 D6** (skriveveje). **Ændret af ADR-032:** den første skrivevej i præciseringen nedenfor ("den klassiske WooCommerce-produktskærm") er erstattet af Merch Dashboard (wp-admin) → creatorens redigeringsside. Tvetydige produkter (punkt 7) rettes dér. Backfill og alle øvrige regler er uændrede. **Ændret af ADR-033 (2026-09-26):** mappingen er en vedvarende regel, der automatisk kobler og fjerner kategori-afledte koblinger. Den ligger i tabellen `merchboard_creator_categories`, ikke i creator-meta `product_category_id`. Engangs-backfillen erstattes af den første afstemning, når en kategori mappes. Punkt 2-7, 10, 11, præciseringen af D6 og alternativet "parallel drift med synkronisering" gælder ikke længere som skrevet. Punkt 1, 8 og 9 er uændrede. Teksten nedenfor er bevaret som beslutningshistorik.

## Context
Den eksisterende shop har én WooCommerce-produktkategori (`product_cat`) pr. creator. Produkter tilhører i praksis en creator via den kategori. Reglen findes kun i shoppens data og arbejdsgange, ikke i pluginet. Pluginet har ingen relation mellem creator og kategori (ingen kolonne, creator-meta eller term-meta).

Kategorinavne og slugs kan ikke bruges sikkert til at finde creatoren. Allerede i de syntetiske testdata i Merch Dashboard Local hedder creatoren "Test Creator Alpha" og kategorien "Creator Alpha". Navne og slugs kan desuden ændres.

Fase 18-20 (ledger, `/me/products` og statistik) kræver én entydig ejerskabsrelation. Eksisterende produkter skal derfor have en kobling. Det skal ske uden to sandheder og uden gætteri.

## Decision
1. **Ejerskab:** `_merchboard_creator_id` på parent-produktet er fortsat den **eneste autoritative relation for produkt-ejerskab** (ADR-030).
2. **Kategori-mapping:** Creator-meta `product_category_id` (i `merchboard_creatormeta`, whitelistet i `CreatorMetaStore`) er en separat, administrativ mapping fra en creator til én WooCommerce-kategori. Den må **aldrig** bruges direkte som bevis for produkt-ejerskab eller creator-adgang. Den bruges kun som input til backfill (og til visning i admin).
3. **1:1:** Én kategori pr. creator og én creator pr. kategori. Dubletter afvises med en fejl, og der sker ingen stille omflytning.
4. **Kun eksplicit admin-valg:** Mappingen oprettes, ændres og fjernes kun af en administrator med `merchboard_manage_creators` på creatorens redigeringsside. Der er ingen match på navn, slug, dele af navne eller fuzzy matching (heller ikke som forslag) og ingen automatisk synkronisering.
   - Standardkategorien (`default_product_cat`, fx "Uncategorized") kan ikke vælges.
   - Kun aktive creators kan få en ny mapping.
   - Mappingen oprettes og fjernes med audit (`creator_category_linked`, `creator_category_unlinked`).
5. **Backfill er en eksplicit engangshandling:** gennemsyn af mappings → tørkørsel → bekræftelse → skrivning → resultat med audit. Den er idempotent: en ny kørsel skriver intet til produkter, der allerede er koblet. Klassifikation af hvert parent-produkt i denne rækkefølge:
   - Allerede koblet (`_merchboard_creator_id` findes, uden hensyn til store og små bogstaver) → `already_linked`. Den rapporteres som *matcher mapping*, *afviger* eller *ingen mapping*, men skrives aldrig.
   - Produktets kategorier i mappingen giver 0 creators → `unassigned`, 1 → `creator`, ≥2 → `ambiguous`. Kategorier uden mapping (fx "General Merchandise" eller standardkategorien) ignoreres.
   - Produktstatusser med i kørslen: publish, draft, pending, private og future. Trash og auto-draft er udenfor og rapporteres kun.
   - Kørslen sker i batches, kan genoptages og afsluttes med en resumé-post i audit (`product_backfill_completed`: optællinger og et øjebliksbillede af mappingen).
6. **Ingen overskrivning:** Backfill overskriver eller ændrer aldrig en eksisterende `_merchboard_creator_id`.
7. **Tvetydige produkter:** Produkter med flere mappede creator-kategorier er `ambiguous`. De springes over, rapporteres og rettes manuelt på produktskærmen.
8. **Inaktive creators:** Kan ikke modtage nye produktkoblinger. Backfill springer dem over (`creator_inactive`) og rapporterer dem. Deres mapping bevares.
9. **Varianter:** Får ingen egen creator-relation. Klassifikationen sker på parent-produktet.
10. **Mapping-ændringer påvirker ikke produkter:** En ændret eller fjernet mapping ændrer ingen eksisterende produktkoblinger.
11. **Kategori slettes:** Mappingen fjernes (hook på sletning af `product_cat`-terms) og auditeres med `reason: term_deleted`. Produkternes ejerskab ændres ikke.
12. **Uden for fase 17:** Fremtidig selvbetjening for creators og en mere fleksibel kategorimodel (fx flere kategorier pr. creator) kræver en ny beslutning. Modellen kan udvides uden at ændre ejerskabsrelationen.

**Præcisering af ADR-030 D6:** Fase 17 har præcis **to** understøttede skriveveje for produktets creator-relation:
1. Den klassiske WooCommerce-produktskærm til enkeltprodukter.
2. Den eksplicitte administrative engangs-backfill med tørkørsel og bekræftelse.

Backfill skriver udelukkende gennem `ProductCreatorLink` med samme validering, capability-tjek og audit (`source: backfill`). Den kræver `merchboard_manage_creators` samt `edit_product` for hvert parent-produkt. Alle øvrige begrænsninger i ADR-030 D6 er uændrede: WooCommerce REST, CSV-import, quick/bulk edit og duplicate kan fortsat ikke ændre creator-relationen, og der er ingen nye offentlige REST-endpoints.

## Alternatives considered
- **Kategorien som ejerskab:** Alle WooCommerce-veje (quick/bulk edit, REST, CSV og duplicate) ville kunne ændre ejerskab uden validering og audit. Ejerskab ville være tvetydigt ved flere kategorier og følge omdøbning eller sletning af terms. Fravalgt.
- **Match på navn eller slug:** falske match og brud ved omdøbning. Fravalgt.
- **Parallel drift med synkronisering mellem kategori og meta:** to sandheder, og synkroniseringen ville reelt blive en skrivevej uden om D6. Fravalgt.
- **Mapping som term-meta på `product_cat`:** plugin-data i WooCommerce' terms og en ny undtagelse i uninstall (ADR-025/030). Fravalgt.
- **Egen tabel med unikhed håndhævet af databasen:** stærkeste garanti, men kræver migration 4 (roadmappet siger ingen migration i fase 17). Kan genovervejes, hvis modellen udvides.
- **Mapping kun som input til den enkelte kørsel:** sikkert, men ikke vedligeholdt og ikke synligt i admin. Fravalgt til fordel for en gemt, auditeret mapping.

## Reason
Én auditeret ejerskabsrelation, et sikkert og gennemsigtigt udgangspunkt fra shoppens eksisterende kategorier og ingen gætteri. Kategorierne kan fortsat bruges frit til navigation og markedsføring.

## Consequences
- `CreatorMetaStore` får den tilladte nøgle `product_category_id`. Der er ingen migration, og schema forbliver 3.
- Nye audit-actions: `creator_category_linked`, `creator_category_unlinked` og `product_backfill_completed` (samt produktkoblingens egne actions med `source`).
- Creatorens redigeringsside får et afsnit med kategori-mapping, der kun vises med `WooCommerceModule` aktivt. Creators-listen får en kolonne "Category". Backfill åbnes fra Creators-listen og får ikke sit eget menupunkt.
- Uninstall: mappingen forsvinder med `merchboard_creatormeta` (ADR-025). `_merchboard_creator_id` behandles efter ADR-030, og kategorierne bevares.
- Uoverensstemmelser mellem kategori og ejerskab gøres synlige i tørkørslen, men rettes aldrig automatisk.
- Fase 17 får to nye trin: mapping (trin 7) og backfill (trin 8).

---

# ADR-032: Produkt-creator-koblingen administreres i Merch Dashboard (wp-admin), ikke på WooCommerce-produktskærmen

## Date
2026-09-26

## Status
Accepteret (fase 17, før trin 4). Besluttet af projektejeren. **Ændrer ADR-030 D6 og ADR-031's præcisering af D6** (skriveveje). Supplerer ADR-011. ADR-030 og ADR-031 gælder i øvrigt uændret. **Pkt. 1 og 3 er ændret af ADR-033 (2026-09-26):** skrivevejene er den manuelle admin-vej (`source: admin`, uændret) og den automatiske kategori-afstemning (`source: category`). Engangs-backfill udgår, og `backfill` udfases som kilde. Remove afvises for kategori-styrede produkter, og "Keep as manual" tilføjes.

## Context
ADR-030 D6, præciseret af ADR-031, gjorde den klassiske WooCommerce-produktskærm til den første af to understøttede skriveveje. Planen var et felt "Creator" i fanen *General* og et save-hook. `ProductLinkSource::ProductScreen` (trin 3) blev indført til den vej.

Projektejeren har besluttet, at creator-relationen er en administrativ Merch Dashboard-funktion. Den skal ikke være en del af WooCommerce-produktets synlige redigerings-UI. WooCommerce-produktet skal forblive et almindeligt WooCommerce-produkt.

Projektet har to "dashboards". Kun det ene egner sig til funktionen:
- **Creator-dashboardet** (React, `/creator-dashboard/`) er kun for creators (ADR-026). Dets API er `/me`-scoped uden creator-ID'er (ADR-007). Creators har ingen produktrettigheder (ADR-030), og `ProductCreatorLink` kræver `edit_product`.
  - Admins ville kræve et nyt admin-REST-API og en ny React-adminapp, som arkitekturen ikke har.
  - Creators selv ville være selvbetjening, som er udskudt (ADR-031 punkt 12).
- **Merch Dashboard i wp-admin** har allerede creatorens redigeringsside og mønstret `admin-post.php` + nonce for admin-formularer (ADR-008).

## Decision
1. **Understøttede skriveveje (erstatter listen i ADR-030 D6/ADR-031):** Fase 17 har præcis to:
   1. **Merch Dashboard (wp-admin) → creatorens redigeringsside → produktkoblinger.** Admin ser creatorens koblede produkter og kan tilknytte og fjerne produkter.
      - Formularerne går via `admin-post.php` med nonce.
      - De kræver `merchboard_manage_creators` og `edit_product` for hvert konkret parent-produkt. Det sidste håndhæves af `ProductCreatorLink`.
      - Skrivning sker udelukkende gennem `ProductCreatorLink` med `ProductLinkSource::Admin` (`admin`).
      - Et produkt, der allerede er koblet til en anden creator, overtages ikke implicit. En erstatning kræver et eksplicit admin-valg; detaljerne fastlægges i trin 4.
   2. **Eksplicit administrativ engangs-backfill** (ADR-031, uændret, `source: backfill`).
2. **WooCommerce-produkteditoren er ikke en skrivevej.** Den viser ikke creator-relationen. Der tilføjes intet creator-felt, ingen meta box og intet save-hook for creator-relationen til produktskærmen (hverken den klassiske eller den blok-baserede editor).
3. **`ProductLinkSource`:**
   - `admin` er den nye kilde for admin-vejen.
   - `product_screen` er **forældet og ikke en understøttet skrivevej**. Den må blive i enum'en midlertidigt af hensyn til trin 3's kode og tests, men ingen ny kode må bruge den. Den fjernes i trin 4.
4. **Produktlisten (skrivebeskyttet):** WooCommerce' produktliste får kolonnen "Creator" og et creator-filter.
   - Begge viser og filtrerer efter den aktuelle `_merchboard_creator_id` via den centrale læselogik.
   - De ændrer aldrig relationen og er ingen skrivevej (ingen inline-redigering og ingen bulk-handling).
5. **Uændret:**
   - WooCommerce REST, CSV-import, XML-RPC, quick edit, bulk edit og duplicate kan ikke ændre relationen (ADR-030 D6).
   - Der er ingen nye offentlige REST-endpoints og intet nyt admin-REST-API. Creator-dashboardet og dets `/me`-API bruges ikke til produktadministration.
   - Creators får ingen produktrettigheder, og selvbetjening for creators er uden for fase 17.
   - `_merchboard_creator_id` på parent-produktet er den eneste ejerskabsrelation. `product_category_id` er aldrig bevis for ejerskab (ADR-031).
   - Varianter har ingen egen relation.
   - Tvetydige produkter fra backfill rettes manuelt via admin-vejen (i stedet for "på produktskærmen" i ADR-031 punkt 7).

## Alternatives considered
- **Felt på WooCommerce-produktskærmen (ADR-030/031):** blander Merch Dashboard-data ind i WooCommerce' produkt-UI, kræver et save-hook i produktgemningen og er fravalgt af projektejeren.
- **Admin via creator-dashboardet (nyt admin-REST-API og React-adminapp):** bryder med ADR-007/026 (creator-only, `/me`-scoped) og kræver en ny API- og UI-arkitektur. Fravalgt.
- **Creators kobler selv:** selvbetjening, der kræver produktrettigheder og et separat design (ADR-030/031). Fravalgt i fase 17.
- **Ingen visning i produktlisten:** admins mister overblikket i WooCommerce. En skrivebeskyttet kolonne og et filter giver overblik uden en ny skrivevej. Fravalgt.

## Reason
Relationen er Merch Dashboards forretningsdata. Den administreres dér, hvor creatoren administreres, med den eksisterende admin-arkitektur og uden ny API- eller UI-infrastruktur. WooCommerce-produktet forbliver uændret, og ejerskab har stadig én auditeret domæneservice.

## Consequences
- Trin 4 bygger produktkoblingerne på creatorens redigeringsside, indfører `ProductLinkSource::Admin` og fjerner `product_screen`. Trin 3's kode har ingen hooks på produktskærmen; dens kommentarer, der nævner produktskærmen som kalder, opdateres i trin 4.
- Creatorens redigeringsside får to Merch Dashboard-afsnit i fase 17: produktkoblinger (ADR-032) og kategori-mapping (ADR-031).
- Den skrivebeskyttede kolonne og filteret i produktlisten er en ren læsevej.
- ROADMAP, ADMIN.md og WOOCOMMERCE.md beskriver ikke længere et creator-felt på produktskærmen.

---

# ADR-033: Kategori-mapping som vedvarende automatisk kobling

## Date
2026-09-26

## Status
Accepteret (fase 17, efter trin 4, før implementering). **Implementeringsstatus 2026-09-27:** implementeret i fase 17, trin 6-13 (se PROJECT-STATUS); admin-værktøjet til fuld afstemning og visningen af konflikter som needs attention (tvetydige produkter, inaktive creators og manuelle koblinger, der afviger fra kategorien) er implementeret 2026-09-27; verifikationen i Merch Dashboard Local (roadmappens trin 12) er udført 2026-09-28 (blok-produkteditorens UI og drift uden WooCommerce er ikke kørt manuelt i Local). Beslutningen er uændret. Besluttet af projektejeren. **Ændrer ADR-030 D6, ADR-031 og ADR-032 pkt. 1 og 3** (se "Ændringer af tidligere ADR'er" nedenfor). Supplerer ADR-011 og ADR-025. Dette er en **bevidst arkitekturændring**, ikke en undtagelse fra de tidligere beslutninger. Implementeringen var ikke startet, da beslutningen blev taget (se implementeringsstatus ovenfor). **Suppleret af ADR-034 (2026-09-26):** kategori-afstemningen (pkt. 7) skal skrive gennem `ProtectedMetaWrite::for_category_reconciliation()`; begge meta-nøgler er beskyttet mod generiske skriveveje. **Ændret af ADR-093 (2026-11-06):** pluginet må oprette en creators kategori ved go-live; det sletter stadig aldrig en kategori.

## Context
ADR-031 gjorde creator-kategori-mappingen til et rent input til en engangs-backfill: ingen automatisk synkronisering, og mapping-ændringer og sletning af kategorier påvirkede aldrig produkternes ejerskab. ADR-032 gjorde creatorens redigeringsside til den normale manuelle skrivevej. Trin 4 leverede den, inkl. søgning på produktkategori, som kun hjælper admin med at finde produkter.

Projektejeren har besluttet, at det ikke er nok. Når admin vælger en WooCommerce-produktkategori til en creator, skal kategorien fungere som en **vedvarende automatisk kobling**. Produkter, der ligger direkte i kategorien, kobles automatisk. Nye produkter i kategorien kobles, når de kommer ind, og produkter, der forlader kategorien, mister den kobling, der kom fra kategorien. Admin skal ikke vælge hvert produkt.

Det kræver en model, hvor **creator ↔ kategori** er en vedvarende administrativ relation, mens **produkt → creator** (`_merchboard_creator_id`) fortsat er den eneste effektive ejerskabsrelation. En kategori-afledt kobling skal kunne skelnes fra en manuel.

Undersøgt i kildekoden til WordPress 7.1.2 og WooCommerce 10.3.8 (Merch Dashboard Local):
- Alle kategoriændringer på produkter (wp-admin, quick/bulk edit, CSV-import, REST, WP-CLI og WooCommerce CRUD's `update_terms()`) går gennem `wp_set_object_terms()` (action `set_object_terms`) eller `wp_remove_object_terms()` (action `deleted_term_relationships`).
- `wp_delete_term()` fyrer `pre_delete_term` og kalder derefter en af de to funktioner for hvert produkt i kategorien.
- Action Scheduler 3.9.3 følger med WooCommerce og understøtter unikke asynkrone handlinger (`as_enqueue_async_action( …, $unique = true )`).

## Decision

1. **Datamodel: ny tabel `merchboard_creator_categories`** (ny migration):

   | Kolonne | Type | Noter |
   | --- | --- | --- |
   | `term_id` | `BIGINT UNSIGNED` PRIMARY KEY | `product_cat`-term |
   | `creator_id` | `BIGINT UNSIGNED NOT NULL`, KEY | Creator-ID |
   | `created_at` | `DATETIME NOT NULL` | UTC |
   | `created_by` | `BIGINT UNSIGNED NULL` | WordPress-brugeren, der oprettede mappingen |

   - Én `product_cat` kan kun være mappet til én creator (håndhævet af primærnøglen).
   - En creator kan teknisk have flere kategorier. Fase 17's UI og service begrænser det til én pr. creator.
   - Standardkategorien (`default_product_cat`) kan ikke mappes. Der er ingen match på navn eller slug (uændret fra ADR-031).
   - Relationen ligger **ikke** i creator-meta. Creator-meta `product_category_id` (ADR-031) indføres ikke.
   - Mappingen er **ikke ejerskab** og aldrig bevis for adgang. `_merchboard_creator_id` på parent-produktet er fortsat den eneste autoritative produkt → creator-relation. Al læsning af ejerskab og adgang (produktlisten, `/me` og fase 18-20) bruger kun den.
   - Tabellen slettes ved opt-in-uninstall via den eksisterende mekanisme (`Tables::all()`/`SchemaEraser`). Produktkategorierne selv slettes eller ændres aldrig.

2. **Oprindelse på produktkoblingen:** product meta `_merchboard_creator_link_source` med værdien `admin` eller `category`.
   - Skrives og verificeres **sammen med** `_merchboard_creator_id` (samme skrivning i `ProductStore`, samme transaktion og audit i `ProductCreatorLink`) og fjernes sammen med den.
   - Mangler den på en eksisterende kobling eller har den en ukendt værdi, behandles koblingen som `admin` (manuel).
   - `category` betyder, at koblingen **aktuelt** er afledt af en creator-kategori-mapping.
   - Den er ikke en separat ejerskabsrelation og bruges kun af afstemningen og admin-visningen.
   - `ProductLinkSource::Backfill` (`backfill`) udfases til fordel for `ProductLinkSource::Category` (`category`).

3. **Manuel kobling vinder altid.**
   - Afstemningen fjerner eller overtager aldrig en `admin`-kobling.
   - Eksempel: et produkt er manuelt koblet til Alpha og ligger i Betas kategori. Alpha beholdes, og produktet vises som konflikt (needs attention).
   - Overtager admin eksplicit et produkt via den eksisterende takeover (ADR-032), bliver resultatet en `admin`-kobling.

4. **"Keep as manual":** en eksplicit admin-handling for et kategori-styret produkt.
   - Den ændrer oprindelsen fra `category` til `admin` og beholder samme `_merchboard_creator_id`.
   - Den auditeres og er aldrig implicit.
   - Produktet er derefter immunt over for automatisk fjernelse.

5. **Remove på et kategori-styret produkt afvises** med en forklaring: "Dette produkt styres af en produktkategori. Fjern produktet fra kategorien, eller vælg »Keep as manual«, hvis koblingen skal administreres manuelt." Der er ingen skjult undtagelses- eller ignore-liste.

6. **Automatisk afstemning (vedvarende regel):**
   - **Input pr. parent-produkt:** de **direkte** `product_cat`-termer, hvilke af dem der er mappet, de mappede creators' status, den nuværende kobling og dens oprindelse.
     - Kun direkte kategoritilknytning tæller; der er ingen implicit arv fra underkategorier.
     - Umappede kategorier (fx "General Merchandise" og standardkategorien) ignoreres.
   - **Tilstandsbaseret og idempotent:** resultatet afhænger kun af den aktuelle tilstand, ikke af rækkefølgen eller antallet af hændelser. En afstemning uden ændring skriver intet.
   - **Hooks på term- og produkt-livscyklusniveau**, så wp-admin, quick/bulk edit, CSV-import, REST, WP-CLI og WooCommerce CRUD dækkes:
     - `set_object_terms` og `deleted_term_relationships` (taxonomy `product_cat`);
     - statusovergange for produkter (fx gendannelse fra papirkurven);
     - `pre_delete_term` for mappede kategorier;
     - pluginets egne mapping-handlinger;
     - genaktivering af en creator (nyt domæne-event i Creators-modulet).
   - **Handlerne sætter kun i kø:** de sætter en idempotent afstemning i kø via **Action Scheduler** (asynkron, unik pr. produkt).
     - Handlerne skriver aldrig selv koblinger.
     - Afstemningen sker aldrig midt i WooCommerce' egen produktgemning.
     - Koblingen bliver derfor konsistent med en kort forsinkelse (eventual consistency).
   - **Sikkerhedsnet:** et admin-værktøj til fuld afstemning (tørkørsel → bekræftelse) fanger ændringer, som ingen hook ser (fx direkte SQL).

7. **Autorisation for system-afstemning:**
   - **Systemarbejde:** kategori-afledte ændringer køres via Action Scheduler.
     - De går stadig gennem `ProductCreatorLink` med samme validering: parent-produkt, understøttet status, aktiv creator ved nye koblinger, audit og transaktion.
     - De bruger en **eksplicit intern afstemningsmetode**, der ikke kræver `current_user_can( 'edit_product' )`. Kun afstemningen må kalde den.
   - **Grundlag for autorisationen:** mappingen er oprettet af en administrator med `merchboard_manage_creators`, og selve kategoriændringen er autoriseret af WordPress/WooCommerce.
   - **Bevidst konsekvens:** brugere og veje, der må ændre produktkategorier (fx shop managers, REST-klienter og CSV-import), styrer **indirekte** kategori-afledte koblinger. De kan ikke ændre manuelle koblinger.
   - **Audit:** actor er NULL (system). Den bruger, der udløste kategoriændringen, gemmes som `trigger_user_id` i context, når den er kendt.
   - **Stadig blokeret:** direkte ændring af `_merchboard_creator_id` og `_merchboard_creator_link_source` via REST, CSV-import, XML-RPC, quick/bulk edit og duplicate (ADR-030 D6).
   - **Manuelle ændringer** (link, remove, takeover og "Keep as manual") kræver fortsat `merchboard_manage_creators` og `edit_product` for den aktuelle bruger.

8. **Tvetydighed:**
   - Ligger et produkt direkte i kategorier mappet til **to eller flere forskellige creators**, har det ingen kategori-baseret kobling. En eksisterende `category`-kobling fjernes (`reason: ambiguous`).
   - Der vælges aldrig en creator ud fra rækkefølge eller historik.
   - En manuel kobling må eksistere og vinder.
   - Tvetydighed er en tilstand (needs attention), ikke en selvstændig audit-hændelse.

9. **Scenarier** for et parent-produkt. "Mappet creator" betyder creatoren for en direkte, mappet kategori.

   | Nuværende kobling | Mappede creators | Resultat |
   | --- | --- | --- |
   | `admin` (eller uden oprindelse) | vilkårlig | Ingen ændring. Konflikt vises, hvis den afviger. |
   | ingen | ingen | Ingen kobling |
   | ingen | én aktiv (A) | Kobl til A (`category`) |
   | ingen | én inaktiv (A) | Ingen ny kobling. Vises som `creator_inactive` og afstemmes ved genaktivering. |
   | `category` → A | A (aktiv eller inaktiv) | Ingen ændring. Eksisterende koblinger bevares ved inaktivitet. |
   | `category` → A | ingen | Fjern koblingen |
   | `category` → A | kun B, aktiv | Erstat A → B (`category_moved`) |
   | `category` → A | kun B, inaktiv | Fjern A. Opret ikke B. |
   | ingen eller `category` | to eller flere forskellige | Tvetydig: ingen kategori-kobling (en `category`-kobling fjernes) |

   - **Almindelig kategori sammen med en creator-kategori** (fx Alpha + General Merchandise): creator-kategorien tæller, og produktet kobles til Alpha.
   - **Underkategori:** et produkt, der kun ligger i en underkategori til en mappet kategori, får ingen kobling.
   - **Papirkurv og auto-draft:** ingen aktiv afstemning, og de eksisterende livscyklusregler gælder. En kobling bevares i papirkurven, og `ProductCreatorLink` skriver ikke til produkter i papirkurv eller auto-draft.
   - **Gendannelse fra papirkurven og overgang fra auto-draft:** produktet afstemmes igen.
   - **Varianter** har ingen egen relation og ingen kategorier. Afstemningen sker på parent-produktet.

10. **Oprettelse og fjernelse af en mapping:**
    - **Oprettelse:**
      - En tørkørsel viser konsekvenserne: fx kobles, allerede manuelt koblet til samme creator, konflikt med manuel kobling til en anden creator, tvetydig og creator inaktiv.
      - Efter eksplicit bekræftelse gemmes mappingen, og den første afstemning køres i batches via Action Scheduler.
    - **Fjernelse:**
      - En tørkørsel viser antallet af berørte `category`-koblinger.
      - Admin vælger eksplicit **"Remove category-managed links"** eller **"Keep as manual links"** (oprindelsen ændres til `admin`).
      - Der sker ingen masseændring uden eksplicit bekræftelse.
    - **Hvem og hvor:** kun en administrator med `merchboard_manage_creators` på creatorens redigeringsside. Nye mappings kan kun gives til aktive creators (uændret fra ADR-031).

11. **Sletning af en mappet kategori:**
    - Mappingen fjernes (`reason: term_deleted`).
    - `category`-koblinger, der kun eksisterede på grund af denne mapping, fjernes, fordi produkterne forlader kategorien. De omdannes ikke til manuelle.
    - Manuelle koblinger påvirkes ikke.
    - Dette er bevidst forskelligt fra manuel fjernelse af en mapping (pkt. 10), fordi sletningen sker i WooCommerce uden et valg i Merch Dashboard.

12. **Duplicate:**
    - WooCommerce' duplicate kopierer ikke `_merchboard_creator_id` eller `_merchboard_creator_link_source` (ADR-030 D6, uændret).
    - Kopien arver produktkategorierne og kan derfor få en `category`-kobling gennem den normale afstemning.
    - Der er ingen særregel, der kopierer koblingen direkte.

13. **Audit:** kun faktiske ændringer. Idempotente afstemninger uden ændring skriver intet.

    | Hændelse | Action | Context |
    | --- | --- | --- |
    | Kategori mappet | `creator_category_linked` | `term_id` |
    | Mapping fjernet | `creator_category_unlinked` | `term_id`, `reason` (`admin` eller `term_deleted`) og ved `admin` valget (`remove_links` eller `keep_as_manual`) |
    | Kobling oprettet af afstemningen | `product_creator_linked` | `source: category`, `reason`, `category_ids`, evt. `trigger_user_id` og `run_id` |
    | Kobling fjernet af afstemningen | `product_creator_unlinked` | `source: category`, `reason`, evt. `trigger_user_id` og `run_id` |
    | Flyttet mellem creator-kategorier | `product_creator_unlinked` + `product_creator_linked` i samme transaktion (som ved takeover) | `reason: category_moved`, `previous_creator_id` |
    | "Keep as manual" (enkeltprodukt eller ved fjernelse af mapping) | `product_creator_linked` med samme creator | `source: admin`, `previous_source: category` |
    | Afstemning i batches afsluttet | `category_sync_completed` | `run_id`, anledning og optællinger pr. resultat |

    - Reasons for `source: category`: `category_added`, `category_removed`, `category_moved`, `mapping_created`, `mapping_removed`, `creator_activated`, `term_deleted` og `ambiguous`.
    - Tvetydighed og konflikter auditeres ikke som selvstændige hændelser.

14. **Backfill:**
    - ADR-031's engangs-backfill erstattes konceptuelt af **den første afstemning, når en kategori mappes** (pkt. 10).
    - ADR-031's klassifikation genbruges og udvides med oprindelsen.
    - `product_backfill_completed` erstattes af `category_sync_completed`.
    - Idempotensen følger af den tilstandsbaserede afstemning og Action Schedulers unikke handlinger.

### Ændringer af tidligere ADR'er
- **ADR-030 D6:**
  - Ud over den manuelle skrivevej findes nu en **godkendt, systembaseret kategori-skrivevej** (`source: category`) gennem `ProductCreatorLink` uden capability-tjek for den aktuelle bruger (pkt. 7).
  - REST, CSV-import, XML-RPC, quick/bulk edit og duplicate kan fortsat ikke ændre nøglerne direkte. Kategoriændringer via disse veje kan udløse afstemningen.
  - Uninstall sletter også `_merchboard_creator_link_source`.
- **ADR-031:** følgende er **ændret** som beskrevet ovenfor:
  - Pkt. 2: mappingen ligger ikke i creator-meta `product_category_id`.
  - Pkt. 3: 1:1 bliver én creator pr. kategori, teknisk flere kategorier pr. creator.
  - Pkt. 4: "ingen automatisk synkronisering" gælder ikke længere.
  - Pkt. 5-6: engangs-backfill og "overskriver aldrig" erstattes.
  - Pkt. 7: tvetydige produkter rettes ikke kun manuelt.
  - Pkt. 10: mapping-ændringer påvirker nu produkter.
  - Pkt. 11: kategorisletning kan nu ændre koblinger.
  - Præciseringen af D6 (backfill som skrivevej) og det fravalgte alternativ "parallel drift med synkronisering".

  Uændret: pkt. 1 (ejerskab via `_merchboard_creator_id`), pkt. 8 (inaktive creators får ikke nye koblinger) og pkt. 9 (varianter).
- **ADR-032:**
  - Pkt. 1: skrivevejene er nu den **manuelle admin-vej** (`source: admin`, den normale manuelle vej, uændret) og den **automatiske kategori-afstemning** (`source: category`). Engangs-backfill som selvstændig skrivevej udgår.
  - Pkt. 3: `ProductLinkSource` får `category`, og `backfill` udfases.
  - Remove afvises for kategori-styrede produkter (pkt. 5), og "Keep as manual" tilføjes (pkt. 4).
  - Pkt. 2, 4 og 5 gælder i øvrigt uændret.

## Alternatives considered
- **Mapping i creator-meta `product_category_id` (ADR-031):** entydigheden pr. kategori ville kun blive håndhævet af applikationen, og opslaget fra kategori til creator ved hver produktændring ville ramme et felt uden indeks. Fravalgt.
- **Term-meta på `product_cat`:** plugin-data i WooCommerce' terms og en ny undtagelse i uninstall. Fravalgt (som i ADR-031).
- **Ingen gemt oprindelse (udled den):** når et produkt forlader en kategori, kan en kategori-afledt kobling ikke skelnes fra en manuel, og en legitim manuel kobling kunne blive slettet. Fravalgt.
- **Behold den tidligere creator ved tvetydighed:** resultatet ville afhænge af rækkefølgen af ændringer. Fravalgt.
- **Skjult undtagelsesliste ved manuel fjernelse:** usynlig tilstand, der modarbejder reglen. Fravalgt til fordel for "Keep as manual".
- **Synkron afstemning i hooket eller på `shutdown`:** skrivning midt i WooCommerce' produktgemning (meta-cache, indlejrede transaktioner, midlertidig status) eller uden genforsøg. Fravalgt til fordel for Action Scheduler.
- **Kategorien som ejerskab (ingen `_merchboard_creator_id`):** ingen validering, audit eller manuel overstyring, og ejerskab ville følge omdøbning. Fravalgt (som i ADR-031).
- **Omdan kategori-koblinger til manuelle ved kategorisletning:** ville efterlade koblinger uden grundlag, som ingen har valgt. Fravalgt.

## Reason
Kategorien er shoppens eksisterende arbejdsgang for, hvilken creator et produkt tilhører. En vedvarende regel fjerner manuelt dobbeltarbejde. Ejerskab har stadig én relation, én domæneservice og audit for hver ændring. Oprindelsen gør det muligt at automatisere uden at røre legitime manuelle beslutninger.

## Consequences
- **Migration:** ny migration (schema-version 4) for `merchboard_creator_categories`. Fase 17's "ingen migration" gælder ikke længere.
- **Ny meta-nøgle:** `_merchboard_creator_link_source` er plugin-ejet product meta. Den skal beskyttes af skrivevejsvagterne, udelades ved duplicate og slettes ved opt-in-uninstall sammen med `_merchboard_creator_id`.
- **Kode, der skal ændres:**
  - `ProductLinkSource`: `Admin` og `Category`; `Backfill` fjernes.
  - `ProductRecord`/`ProductStore`: læser og skriver oprindelsen.
  - `ProductCreatorLink`: får den interne afstemningsmetode, afviser Remove på kategori-styrede produkter og får "Keep as manual".
- **Trin 4's UI** viser oprindelsen pr. produkt og tilbyder "Keep as manual". Kategorisøgningen fra trin 4 bevares som søgehjælp.
- **Audit:** nye actions `creator_category_linked`, `creator_category_unlinked` og `category_sync_completed`. `product_backfill_completed` indføres ikke.
- **Creators-modulet** får et domæne-event ved statusændring, så genaktivering kan udløse afstemning.
- **Roadmap:** fase 17's resterende trin omlægges (se ROADMAP.md). Implementeringen var ikke startet, da beslutningen blev taget; den er siden implementeret i fase 17 (se implementeringsstatus under Status og PROJECT-STATUS).

---

# ADR-034: Beskyttelse af produktkoblingens meta mod generiske skriveveje

## Date
2026-09-26

## Status
Accepteret (fase 17, trin 6, implementeret). Besluttet af projektejeren i specifikationen af trin 6. **Ændrer ADR-030 D6** (grænsen for sikkerhedsmodellen). Supplerer ADR-033 (kategori-afstemningen bruger denne mekanisme; implementeret i fase 17) og ADR-025/ADR-030 D4 (uninstall, se pkt. 6). To punkter er **uafklarede** og kræver særskilte beslutninger: beskyttelse uden et indlæst WooCommerce-modul (pkt. 5) og uninstall-mekanismen (pkt. 6). **Uafklaret A er besluttet i ADR-035 (2026-09-26):** vagten er en core-service, der registreres i `Plugin::register_hooks()` uden om `merchboard_modules` (implementeret 2026-09-26). **Uafklaret B er besluttet i ADR-036 (2026-09-26):** uninstall-vindue i vagten (implementeret 2026-09-26). Pkt. 3 er dermed præciseret: `ProtectedMetaWrite` er fortsat den eneste godkendte **skrivekontekst** (tilføje, ændre, omdøbe). Den eneste anden tilladte operation er ADR-036's **sletning** af de to nøgler, og kun når operationen er en sletning, `WP_UNINSTALL_PLUGIN` er Merch Dashboards eget basename, og opt-in til sletning af data er aktivt.

## Context
ADR-030 D6 lukkede WooCommerce' skriveveje (REST, CSV-import, quick/bulk edit og duplicate) for produktkoblingen, men fastslog som grænse, at WordPress' rå meta-API (`update_post_meta()` m.fl. fra vilkårlig PHP-kode) og `wp post meta` via WP-CLI var ikke-understøttede bypasses. Der skulle ikke laves globale meta-hooks.

ADR-033 gjorde koblingen til to meta-nøgler (`_merchboard_creator_id` og `_merchboard_creator_link_source`) og indførte en fremtidig systembaseret skrivevej uden aktuel bruger. Projektejeren har i specifikationen af trin 6 besluttet, at begge nøgler skal være beskyttet deny-by-default mod alle generiske skriveveje, inkl. det rå meta-API, med én eksplicit, afgrænset intern skrivekontekst for de godkendte veje.

Undersøgt i WordPress 7.1.2 og WooCommerce 10.3.8:
- Alle skrivninger gennem metadata-API'et passerer pre-hooks: `add_post_metadata`, `update_post_metadata` og `delete_post_metadata` samt `update_post_metadata_by_mid` og `delete_post_metadata_by_mid`, som WooCommerce CRUD bruger. Et ikke-`null` svar afbryder skrivningen.
- `wp_delete_post()` sletter et indlægs meta via `delete_metadata_by_mid()` mellem `before_delete_post` og `after_delete_post`.
- `Plugin::default_modules()` indlæser kun `WooCommerceModule`, når `WooCommerceSupport::from_environment()->is_supported()` (WooCommerce aktivt og mindst 10.3, ADR-030 D1/D2). Modullisten kan desuden ændres via filteret `merchboard_modules`.
- `uninstall.php` booter ikke pluginet: den registrerer autoloaderen og kører `Uninstaller` direkte. WordPress kræver, at pluginet er deaktiveret før sletning (`delete_plugins()`), så i det normale forløb er pluginets hooks ikke registreret. `wp plugin uninstall --deactivate` deaktiverer og afinstallerer derimod i **samme** WP-CLI-proces, hvor pluginet allerede er indlæst ved opstart.

## Decision

1. **Beskyttede nøgler:** `_merchboard_creator_id` og `_merchboard_creator_link_source` (`ProtectedProductMeta::KEYS`). Nøgler sammenlignes trimmet og uden hensyn til store og små bogstaver, som MySQL sammenligner dem, så ingen anden stavemåde slipper igennem. Beskyttelsen gælder alle indlæg, altså både produkter og varianter; en variant kan derfor ikke få en selvstændig relation.

2. **Deny-by-default på metadata-laget (`ProtectedProductMeta`):** pre-hooks på de fem metadata-hooks ovenfor (prioritet 1000, efter andre plugins) afviser enhver tilføjelse, ændring, omdøbning og sletning af en beskyttet nøgle, uanset kilde:
   - WooCommerce CRUD, WooCommerce REST, CSV-import, quick/bulk edit og XML-RPC;
   - `update_`/`add_`/`delete_post_meta()`, `delete_post_meta_by_key()` og `*_metadata_by_mid()` fra vilkårlig kode;
   - `wp post meta` via WP-CLI.

   Ved skrivninger via meta-ID tjekkes både den gemte og en eventuel ny nøgle, så man hverken kan omdøbe et link væk eller omdøbe anden meta til et link.

   En afvist skrivning fejler (`false`), logges som teknisk advarsel (operation, post-ID og nøgle, aldrig værdier; ADR-021) og skriver ingen audit. Læsning påvirkes aldrig, og anden meta skrives normalt.

3. **Godkendt skrivekontekst (`ProtectedMetaWrite`):** den eneste vej udenom vagten.
   - **Formål:** hver kontekst har et formål (`ProtectedMetaPurpose`): `manual_link` (Merch Dashboards manuelle vej via `ProductCreatorLink`) eller `category_reconciliation` (ADR-033's systemafstemning; bruges siden fase 17, trin 8 af `ProductCreatorLink::apply_category_link()` via `ProtectedMetaWrite::for_category_reconciliation()`).
   - **Oprettelse:** kun via de navngivne fabrikker `for_manual_link( $product_id )` og `for_category_reconciliation( $product_id )`; constructoren er privat.
   - **Produktbinding:** konteksten dækker præcis ét produkt-ID (positivt). Den tillader aldrig skrivninger på andre indlæg, heller ikke produktets varianter, og aldrig sletning af en nøgle fra alle indlæg.
   - **Scope:** den har kun virkning under `ProtectedProductMeta::run( $write, $operation )` og kun for varigheden af det kald.
   - **Oprydning:** konteksten ryddes altid efter kaldet, også når operationen kaster en undtagelse (`finally`).
   - **Engangsbrug:** vagten accepterer hver instans én gang; genbrug giver `LogicException`.
   - **Ingen indlejring:** kører en kontekst allerede, giver endnu et `run()` `LogicException`, og den afviste kontekst giver ingen adgang.
   - **Ingen bruger:** konteksten bærer ingen bruger og tjekker ingen capability. Autorisation sker før oprettelsen: `ProductCreatorLink` tjekker `edit_product`, creatoren og produktet og opretter først derefter konteksten, og kun om selve lagerskrivningen i sin transaktion. En systemkørsel uden aktuel bruger (ADR-033) bruger derfor samme mekanisme.
   - **Ingen global bypass:** der er ingen global boolean, ingen statisk bypass og ingen offentlig metode, der slår vagten fra.

4. **Permanent sletning af et indlæg:** mellem `before_delete_post` og `after_delete_post` må WordPress slette netop det indlægs beskyttede rækker via `delete_metadata_by_mid()`, så der ikke efterlades forældreløs meta. Det åbner ikke for andre skrivninger eller andre indlæg.

5. **Tydelige afvisninger ved indgangene (`ProtectedMetaEntryPoints`):** metadata-vagten afviser stille; derfor afviser disse hooks forsøget tidligt og tydeligt, hvor WooCommerce tillader det:
   - REST create/update/batch af produkter og varianter (`woocommerce_rest_pre_insert_*_object`): `400 merchboard_protected_product_meta`, når objektets beskyttede felter afviger fra de gemte (tilføjelse, ændring, omdøbning via meta-ID eller sletning). Ikke på `/duplicate`, hvor WooCommerce ikke tjekker for fejl.
   - REST `…/variations/generate` (`rest_request_before_callbacks`): `400`, når `meta_data` nævner en beskyttet nøgle.
   - CSV-import (`woocommerce_product_import_process_item_data`): rækken fejler med en besked; andre rækker og anden meta importeres normalt.
   - Duplicate (`woocommerce_duplicate_product_exclude_meta`): kopien og dens varianter starter uden felterne. En `category`-kobling kan derefter opstå via ADR-033's afstemning.

6. **Eksplicitte begrænsninger** (ingen garanti for fuld databaseintegritet):
   - **Direkte SQL** mod `wp_postmeta` (fra kode, databaseværktøjer eller `wp db query`) passerer ikke metadata-API'et og er ikke beskyttet.
   - **Kode, der fjerner eller omgår pluginets hooks**, er ikke beskyttet. Det gælder fx `remove_filter()` på vagtens callbacks, et andet plugin, der afbryder skrivningen før vagten, eller `merchboard_modules`-filteret, der fjerner `WooCommerceModule`.
   - Begge kræver kode-, shell- eller databaseadgang og ligger uden for sikkerhedsmodellen.
   - **Vagten virker kun, når pluginet og `WooCommerceModule` er indlæst i requesten** (se de uafklarede punkter nedenfor).

### Uafklaret A: beskyttelse, når WooCommerce er deaktiveret eller for gammel
- **Nu:** vagten registreres i `WooCommerceModule::register()`. Modulet indlæses kun med et understøttet WooCommerce (ADR-030 D2). Er WooCommerce deaktiveret eller ældre end 10.3, er `ProtectedProductMeta` **ikke aktiv**, og nøglerne kan ændres via metadata-API'et (fx `update_post_meta()` fra kode eller `wp post meta` via WP-CLI).
- **Hvad der stadig beskytter i den situation:**
  - WordPress' egen beskyttelse af `_`-nøgler (custom fields-UI og XML-RPC).
  - Core REST ændrer ikke uregistreret meta.
  - WooCommerce' egne skriveveje findes ikke, når WooCommerce ikke kører.
  - Koblingen bevares (ADR-030 D4), men er ikke beskyttet mod ændringer via kode eller WP-CLI i den periode.
- **Mulig løsning (ikke besluttet, ikke implementeret):** registrere metadata-vagten (pkt. 2-4) uafhængigt af WooCommerce, fx i pluginets core eller i et modul, der altid indlæses. Den afhænger kun af WordPress' metadata-API. Indgangs-vagterne (pkt. 5) bliver i WooCommerce-modulet.
- **Afvejninger:** det kræver en beslutning om modulgrænsen (ADR-011: WooCommerce-koden bor i det valgfrie modul; MODULES.md), og om `merchboard_modules`-filteret fortsat må kunne fjerne beskyttelsen.
- **Status:** besluttet i ADR-035 (mulighed B: core-service, registreret i `Plugin::register_hooks()`, uden om `merchboard_modules`) og implementeret 2026-09-26. Begrænsningen "perioder uden indlæst WooCommerce-modul" gælder ikke længere.

### Uafklaret B: uninstall-mekanismen (før trin 13)
- **Krav:** opt-in-uninstall skal slette `_merchboard_creator_id` og `_merchboard_creator_link_source` fra alle produkter og varianter (ADR-030 D4, ADR-033), idempotent og før tabellerne droppes (ADR-025).
- **Konflikten:** vagten afviser netop sletning af en beskyttet nøgle på tværs af indlæg (`delete_post_meta_by_key()` → `delete_metadata( …, $delete_all = true )`). `ProtectedMetaWrite` dækker bevidst kun ét produkt.
- **I det normale forløb** (deaktivér → slet i wp-admin) er pluginet ikke indlæst, når `uninstall.php` kører, så vagten er ikke registreret og blokerer ikke.
- **Men** `wp plugin uninstall --deactivate` (WP-CLI) deaktiverer og afinstallerer i samme proces, hvor pluginet og dermed vagten allerede er indlæst. Så ville sletningen blive afvist (og logget), og nøglerne ville blive liggende. Det samme gælder enhver kontekst, hvor `Uninstaller` kører med pluginet indlæst (fx tests).
- **Krav til løsningen:** en eksplicit, afgrænset oprydningsmekanisme, der kun kan bruges af `Uninstaller` og kun sletter de to nøgler, uden at åbne en generel bypass.
- **Mulige retninger (ikke besluttet):**
  - (a) et eget formål i `ProtectedMetaPurpose` med en kontekst, der kun tillader sletning af de to nøgler på alle indlæg og kun under `Uninstaller`;
  - (b) at `Uninstaller` sletter pr. produkt med én kontekst pr. produkt;
  - (c) at `Uninstaller` fjerner vagtens hooks før sletningen. (c) svarer til en global bypass i den proces og bør vurderes kritisk.
  - Direkte SQL-sletning er fravalgt af ADR-030 (Alternatives considered).
- **Status:** besluttet i ADR-036 (mulighed D): et uninstall-vindue i vagten, som kun tillader sletning af de to nøgler under dette plugins opt-in-uninstall. Oprettelse, ændring og omdøbning er fortsat blokeret. Implementeret 2026-09-26.

## Ændringer af tidligere ADR'er
- **ADR-030 D6:** Grænsen "WordPress' rå meta-API … og `wp post meta update` via WP-CLI … er ikke-understøttede bypasses … Der laves ingen globale meta-hooks" gælder ikke længere. Disse veje afvises nu af metadata-vagten (pkt. 2). Uden for grænsen er kun direkte SQL og kode, der fjerner eller omgår pluginets hooks (pkt. 6), samt perioder uden indlæst WooCommerce-modul (Uafklaret A). D6's øvrige regler er uændrede.
- **ADR-033:** Den systembaserede kategori-skrivevej (ADR-033 pkt. 7) skal skrive gennem `ProtectedMetaWrite::for_category_reconciliation()` for hvert produkt. Oprindelses-nøglen er beskyttet på samme måde som koblingen.

## Alternatives considered
- **Behold ADR-030's grænse (ingen meta-hooks):** kode og WP-CLI kunne ændre ejerskab uden validering og audit. Fravalgt af projektejeren i trin 6.
- **Kun indgangs-vagter (REST, import, duplicate):** dækker ikke `update_post_meta()` fra kode, WP-CLI eller ukendte WooCommerce-veje. Fravalgt; indgangs-vagterne supplerer kun med tydelige fejl.
- **Tjek af aktuel bruger, capability eller admin-skærm i vagten:** ville blokere systemkørsler uden bruger (ADR-033) og give adgang til alle med rettigheden, ikke kun til de godkendte veje. Fravalgt til fordel for en eksplicit kontekst.
- **Global boolean eller statisk bypass-funktion:** kan glemmes slået til, lække på tværs af operationer og kaldes utilsigtet. Fravalgt.
- **Afvis også læsning eller ændringer af indlæg uden nøglerne:** unødvendigt og ville bryde WooCommerce. Fravalgt.

## Reason
Ejerskab af et produkt er forretningsdata med audit (ADR-023/030). Når nøglerne kun kan ændres gennem en eksplicit, afgrænset og engangs-kontekst, som de godkendte veje først opretter efter deres egen validering, kan ingen generisk vej ændre ejerskab uden validering og audit. Det gælder også dem, der ikke er kendt i dag.

## Consequences
- **Implementeret i trin 6:** `ProtectedProductMeta`, `ProtectedMetaWrite`, `ProtectedMetaPurpose` og `ProtectedMetaEntryPoints`. `ProductCreatorLink` skriver kun inden for en `manual_link`-kontekst.
- **Nye skriveveje** for de beskyttede nøgler skal have et eget formål i `ProtectedMetaPurpose` og en særskilt beslutning.
- **Teknisk log:** afviste forsøg ses som advarsler i den tekniske log (WooCommerce → Status → Logs, source `merchboard`).
- **To opgaver kræver beslutning:** beskyttelse uden indlæst WooCommerce-modul (Uafklaret A) og uninstall-mekanismen før trin 13 (Uafklaret B). *(Senere besluttet: A i ADR-035, B i ADR-036.)*

---

# ADR-035: Beskyttelse af creator-produktmeta uafhængigt af WooCommerce

## Date
2026-09-26

## Status
**Accepteret (2026-09-26): mulighed B, registreret i `Plugin::register_hooks()`.** Besluttet af projektejeren. Lukker ADR-034, Uafklaret A. **Implementeret 2026-09-26** (se Consequences). Supplerer ADR-011 og ADR-034 (statusnoter med krydsreference). Uninstall (ADR-034, Uafklaret B) er **ikke** løst af denne beslutning. Vurderingen af mulighederne nedenfor er bevaret som beslutningsgrundlag.

## Context
ADR-034 beskytter `_merchboard_creator_id` og `_merchboard_creator_link_source` med `ProtectedProductMeta` på WordPress' metadata-lag. Vagten registreres i `WooCommerceModule::register()`.

**Undersøgt i koden (trin 6-stand):**
- **Hvornår modulerne indlæses:** `Plugin::boot()` kører på `plugins_loaded`. Den sender `default_modules()` gennem filteret `merchboard_modules` og kalder `register()` på hvert gyldigt modul. `default_modules()` tilføjer kun `WooCommerceModule`, når `WooCommerceSupport::from_environment()->is_supported()` (WooCommerce aktivt og mindst `Requirements::MIN_WOOCOMMERCE` = 10.3).
- **Konsekvensen i dag:** uden WooCommerce, med en for gammel WooCommerce, eller når et filter på `merchboard_modules` fjerner modulet, er vagten ikke registreret. Nøglerne kan så ændres via `update_post_meta()` fra kode eller via `wp post meta`. Koblingen bevares i den periode (ADR-030 D4), men er ikke beskyttet.
- **Vagtens afhængigheder:** `ProtectedProductMeta`, `ProtectedMetaWrite` og `ProtectedMetaPurpose` bruger kun WordPress' metadata-API, `Core\Logging\Logger` og PHP (`WeakMap`, `LogicException`). Den eneste binding til WooCommerce-modulet er, at nøglerne læses fra konstanterne i `ProductCreatorLink`. Vagten kræver ikke WooCommerce.
- **Hvad der kræver WooCommerce:** `ProtectedMetaEntryPoints` (REST, `variations/generate`, CSV-import, duplicate) bruger kun WooCommerce' hooks og objekter. Uden WooCommerce findes de veje ikke.
- **Core ejer allerede nøglen:** ADR-030 D4 lader core (`Core\Lifecycle\Uninstaller`) slette `_merchboard_creator_id` ved uninstall, også uden WooCommerce. Nøglen er altså allerede plugin-ejet data, som core kender, og ikke kun WooCommerce-integration (ADR-011).
- **Core-services i dag** (`Plugin::register_core_services()`): `wpdb`, `Logger` (`PluginLogger`, WooCommerce-logger eller `error_log`, ADR-021), `Installer`, `RoleManager` m.fl. `Container` tillader ikke, at en allerede oprettet service erstattes.

## Sikkerhedsmål (projektejerens forslag, til vurdering)
1. De to nøgler er beskyttet, uanset om WooCommerce er aktivt.
2. Beskyttelsen afhænger ikke af en WooCommerce-version.
3. `merchboard_modules` kan ikke deaktivere den grundlæggende beskyttelse utilsigtet.
4. `ProtectedMetaWrite` er fortsat den eneste godkendte interne skrivekontekst.
5. Direkte SQL og bevidst fjernelse af sikkerhedshooks er fortsat dokumenterede begrænsninger (ADR-034 pkt. 6).

## Muligheder

| | A. Status quo | B. Core, uden for modulfilteret | C. Neutralt modul i `default_modules()` | D. Neutralt modul, der altid indlæses |
| --- | --- | --- | --- | --- |
| Hvor | `WooCommerceModule` | `Plugin` registrerer vagten som core-service, før eller uafhængigt af modul-boot | Nyt modul (fx `ProductOwnershipModule`), altid i `default_modules()` | Nyt modul, som `Plugin` registrerer uden om `merchboard_modules`, eller et nyt begreb "påkrævede moduler" |
| Uden WooCommerce | **Ikke beskyttet** | Beskyttet | Beskyttet | Beskyttet |
| For gammel WooCommerce | **Ikke beskyttet** | Beskyttet | Beskyttet | Beskyttet |
| `merchboard_modules` kan fjerne beskyttelsen | Ja | Nej | **Ja** (bevidst eller ved en fejl i et filter) | Nej |
| Opfylder mål 1-3 | Nej | Ja | Nej (mål 3) | Ja |
| Ændring i arkitekturen | Ingen | Core får en sikkerhedsservice for plugin-ejet produktmeta. Modulfilteret styrer fortsat kun moduler. | Følger det eksisterende modulmønster; ingen nye begreber | Nyt begreb i modularkitekturen (moduler, filteret ikke må fjerne), eller en undtagelse i `Plugin::boot()` |
| Kompleksitet | Ingen | Lav | Lav | Middel |

B og D giver samme sikkerhed. De adskiller sig i, hvor begrebet bor: core-service (B) eller et særligt modul (D). A og C opfylder ikke det foreslåede mål. A er dog den nuværende, dokumenterede tilstand (ADR-034), og C beskytter uden WooCommerce, men kan fjernes via filteret.

**Fælles for B, C og D, hvis en af dem vælges:**
- **Placering og nøgler:** `ProtectedProductMeta`, `ProtectedMetaWrite` og `ProtectedMetaPurpose` flyttes ud af `Modules\WooCommerce` (fx til `Core\Security` eller modulets namespace). Nøglerne defineres dér, og `ProductCreatorLink::META_KEY`/`SOURCE_META_KEY` henviser til dem (ikke omvendt), så vagten ikke afhænger af WooCommerce-modulet.
- **`ProtectedMetaEntryPoints`** bliver i `WooCommerceModule`, fordi den kun giver mening med WooCommerce.
- **Én instans:** vagten oprettes og registreres præcis én gang. `WooCommerceModule` henter den samme instans fra containeren til `ProductCreatorLink` og må hverken oprette eller registrere en ny.
- **Tidspunkt (under-valg):**
  - Registrering i `Plugin::boot()` (på `plugins_loaded`) dækker alt efter indlæsningen af plugins.
  - Registrering allerede i `Plugin::register_hooks()`, når `merchboard.php` indlæses, dækker også kode, der kører under indlæsningen af plugins, der indlæses efter Merch Dashboard.
  - Kode i plugins, der indlæses før, er uden for begge dele.
  - Valget påvirker ikke de andre punkter.

## Konsekvenser for B/C/D (til vurdering)
- **Dependency injection:** vagten bliver en core-service (B) eller en modul-service (C/D) i `Container` med `Logger` som eneste afhængighed. `ProductCreatorLink` får den stadig via constructoren; kun registreringen flytter.
- **Logging:** uden WooCommerce skriver `PluginLogger` afviste forsøg til PHP's fejllog i stedet for WooCommerce-loggen (ADR-021). ADMIN.md og WOOCOMMERCE.md skal nævne det.
- **Ydelse:** som i dag. De to `_by_mid`-hooks slår rækken op (`get_metadata_by_mid()`) ved hver skrivning via meta-ID; med B, C eller D sker det også uden WooCommerce. Uden WooCommerce er den slags skrivninger sjældne.
- **Tests:**
  - **Integration:** den nuværende test registrerer sin egen instans. Mindst én test skal bevise, at det **bootede** plugin beskytter nøglerne uden WooCommerce. Integrationsmiljøet har intet WooCommerce, så det er det naturlige sted: `update_post_meta()`, `delete_post_meta_by_key()` og skrivninger via meta-ID afvises uden testens egen registrering.
  - **Unit:**
    - `Plugin::boot()` registrerer vagten, også når WooCommerce mangler, er for gammelt (`WooCommerceSupport` med fx 10.2) eller `merchboard_modules` returnerer `array()` (B/D), eller dokumentér, at filteret fjerner den (C).
    - `WooCommerceModule` genbruger instansen og registrerer ikke hooks to gange.
    - Nøglekonstanterne er uændrede.
  - De eksisterende tests af vagten flytter med klasserne.
- **ADR-011** (WooCommerce som valgfrit modul):
  - Ved B eller D får den en statusnote. Beskyttelsen af plugin-ejet produktmeta er core-ansvar (B) eller et påkrævet moduls ansvar (D) og ikke WooCommerce-integration. Integrationen selv (skriveveje, UI, indgangs-vagter og ledger) forbliver i det valgfrie modul.
  - Ved C: MODULES.md beskriver det nye modul. ADR-011 ændres ikke.
- **ADR-034:** ved B eller D lukkes Uafklaret A, og begrænsningen "perioder uden indlæst WooCommerce-modul" udgår. Ved C gælder begrænsningen fortsat for `merchboard_modules`. Ved A består den.

## Uninstall (ADR-034, Uafklaret B)
- **Modulgrænsen ændrer ikke behovet for en særskilt beslutning.** I det normale forløb (deaktivér → slet) er pluginet ikke indlæst, når `uninstall.php` kører, med A, B, C og D. `wp plugin uninstall --deactivate` kører i én proces, hvor pluginet og dermed vagten er indlæst, uanset placering.
- **Et nyt fund, som gælder alle tre retninger i ADR-034:** `uninstall.php` bygger sine egne objekter (`Uninstaller`, `SchemaEraser`, `PluginLogger`) og kender ikke den registrerede vagt-instans i pluginets container. En kontekst eller et formål (retning a/b) har kun virkning på den instans, der ejer hooks. En ny instans i `uninstall.php` kan ikke autorisere noget. Det samme gælder retning c (at fjerne hooks kræver den registrerede instans). Uninstall-mekanismen skal derfor også afgøre, hvordan `Uninstaller` når den registrerede instans, når den findes.
- **Hvad B eller D gør lettere:** hvis vagten bor i core, kan `Core\Lifecycle\Uninstaller` referere til vagtens klasser og formål uden at afhænge af WooCommerce-modulet. Det gør retning (a), et eget uninstall-formål, arkitektonisk renere.
- **Hvad B eller D ikke afgør:** hvilken retning der vælges, og hvordan instansen findes.
- **Status:** uninstall kræver fortsat en særskilt beslutning før trin 13.

## Decision
**Mulighed B.** Beskyttelsen af `_merchboard_creator_id` og `_merchboard_creator_link_source` er en **core-service**, der registreres uden om `merchboard_modules`:

1. **Altid aktiv:** vagten (ADR-034 pkt. 2-4) er aktiv, når pluginet er indlæst, uanset om WooCommerce er installeret, aktiveret eller opfylder minimumsversionen. Den afhænger ikke af en WooCommerce-version.
2. **Registreringstidspunkt:** vagten registreres i `Plugin::register_hooks()`, altså når `merchboard.php` indlæses, og **ikke** først i `Plugin::boot()` (`plugins_loaded`). Den dækker derfor også kode i plugins, der indlæses efter Merch Dashboard. Kode, der kører før `merchboard.php` indlæses, er uden for vagten.
3. **Uden om modulfilteret:** `merchboard_modules` kan ikke deaktivere beskyttelsen. Filteret styrer fortsat modulerne, inkl. WooCommerce-integrationen.
4. **Ikke et modul:** der indføres ikke et særligt eller påkrævet modul, som omgår modulmønstret.
5. **Én instans:** core opretter og registrerer præcis én instans. `WooCommerceModule` genbruger samme instans (fra containeren) til `ProductCreatorLink` og registrerer ingen hooks for vagten. Hooks må ikke registreres dobbelt.
6. **Klasser og nøgler:** `ProtectedProductMeta`, `ProtectedMetaWrite` og `ProtectedMetaPurpose` flyttes til core. Nøglerne defineres dér, og `ProductCreatorLink` henviser til dem, så vagten ikke afhænger af WooCommerce-modulet. *(Implementeret i `MerchBoard\Core\Security`; nøglerne er `ProtectedProductMeta::LINK_KEY` og `::SOURCE_KEY`.)*
7. **Indgangs-vagter:** `ProtectedMetaEntryPoints` forbliver i `WooCommerceModule`, fordi REST, `variations/generate`, CSV-import og duplicate afhænger af WooCommerce.
8. **Logging:** afviste skrivninger logges fortsat via `Logger`. Uden WooCommerce-loggen bruges den eksisterende fallback til PHP's fejllog (ADR-021).
9. **Uændret:**
   - `ProtectedMetaWrite` er fortsat den eneste godkendte interne skrivekontekst (ADR-034 pkt. 3).
   - Direkte SQL og bevidst fjernelse af vagtens hooks er fortsat dokumenterede begrænsninger (ADR-034 pkt. 6).

## Consequences
- **Implementering (2026-09-26):**
  - `ProtectedProductMeta`, `ProtectedMetaWrite` og `ProtectedMetaPurpose` ligger i `MerchBoard\Core\Security`.
  - `Plugin::register_core_services()` opretter den ene instans. `Plugin::register_hooks()` registrerer den, før andre hooks, og `register()` er idempotent.
  - `WooCommerceModule` henter samme instans fra containeren til `ProductCreatorLink` og registrerer kun `ProtectedMetaEntryPoints`.
  - Vagten får loggeren som `Core\Logging\LazyLogger`, der først slår den delte `Logger` op ved første log-kald. Grunden er, at `PluginLogger` læser filteret `merchboard_log_level`, når den oprettes. Oprettet mens `merchboard.php` indlæses, ville tærsklen blive låst for alle services, før temaer og senere plugins kan filtrere den.
  - **Tests:** unit-tests af registrering uden WooCommerce, med for gammel WooCommerce og med en tom `merchboard_modules`. En test viser, at modulet genbruger instansen og hooks registreres én gang. En integrationstest mod det bootede plugin uden WooCommerce.
- **ADR-011:** statusnote. Beskyttelsen af plugin-ejet produktmeta er core-ansvar. WooCommerce-integrationen forbliver i det valgfrie modul.
- **ADR-034:** Uafklaret A er besluttet her. Begrænsningen "perioder uden indlæst WooCommerce-modul" udgår, når beslutningen er implementeret.
- **Uninstall (ADR-034, Uafklaret B):** fortsat uafklaret. Skal besluttes særskilt før trin 13 (se afsnittet om uninstall ovenfor, inkl. spørgsmålet om hvordan `Uninstaller` når den registrerede instans). *(Senere besluttet i ADR-036: uninstall-vindue i vagten uden adgang til instansen.)*

---

# ADR-036: Sletning af beskyttet produktmeta ved opt-in-uninstall

## Date
2026-09-26

## Status
**Accepteret (2026-09-26): mulighed D.** Besluttet af projektejeren. Lukker ADR-034, Uafklaret B, under ADR-035's core-service-model. **Ændrer ADR-034 pkt. 3** med én afgrænset undtagelse, der kun tillader **sletning**. `ProtectedMetaWrite` er fortsat den eneste godkendte **skrivekontekst**. Krydsreference fra ADR-030 D4. **Verificeret 2026-09-27** med integrationstests af scenarierne opt-in, opt-out, manglende/forkert basename, skrivninger i vinduet, et andet plugins uninstall, gentagelse og logning; beslutningen er uændret. **Implementeret 2026-09-26** oven på ADR-035's core-vagt (se Consequences). Vurderingen af de fravalgte muligheder A, B og C er bevaret som beslutningsgrundlag.

## Context
- **Krav:** opt-in-uninstall skal slette `_merchboard_creator_id` og `_merchboard_creator_link_source` fra alle produkter og varianter på det aktuelle site via WordPress' meta-API, idempotent og før tabellerne droppes (ADR-025, ADR-030 D4, ADR-033). Direkte SQL er fravalgt (ADR-030, Alternatives considered). Uninstall skriver ingen audit-records (ADR-025); audit-tabellen droppes i samme kørsel.
- **Vagten:** `ProtectedProductMeta` afviser enhver generisk sletning af de to nøgler, også `delete_post_meta_by_key()` (→ `delete_metadata( …, $delete_all = true )`) (ADR-034). Efter ADR-035 registreres den i `Plugin::register_hooks()`, når `merchboard.php` indlæses, uden om `merchboard_modules`.
- **`ProtectedMetaWrite`** er engangs, bundet til ét produkt og til et formål, og virker kun på den instans, der ejer hooks (ADR-034 pkt. 3).

**Undersøgt i koden og WordPress 7.1.2:**
- **`uninstall.php`** er et separat indgangspunkt. Den tjekker `WP_UNINSTALL_PLUGIN` mod pluginets basename, registrerer autoloaderen og bygger sine egne objekter (`Uninstaller`, `SchemaEraser`, `PluginLogger`). Den booter ikke pluginet og har ingen adgang til pluginets container.
- **Ingen global adgang til instansen:** `merchboard.php` opretter `new Plugin( __FILE__ )` uden at gemme instansen. Containeren gives kun videre via `merchboard_loaded`. Der findes ingen global eller statisk adgang til en registreret service.
- **`uninstall_plugin()`** definerer konstanten `WP_UNINSTALL_PLUGIN` med pluginets basename umiddelbart før `uninstall.php` inkluderes. Konstanten kan ikke fjernes igen i requesten.
- **`Uninstaller::run()`** gør intet uden opt-in (`Settings::delete_data_on_uninstall()`). Opt-in-optionen slettes sidst, så den stadig er sand, når meta slettes (ADR-030: efter roller, før tabeller).
- **Hvornår vagten er indlæst:**
  - **wp-admin** (Plugins → slet) kræver et deaktiveret plugin. Pluginet er ikke indlæst i den request, så vagten er ikke registreret, og sletningen går igennem.
  - **`wp plugin uninstall --deactivate`** deaktiverer og afinstallerer i samme WP-CLI-proces. Pluginet og dermed vagten er indlæst ved opstart, så sletningen ville blive afvist.
- **Alle stavemåder slettes:** `delete_metadata( …, $delete_all = true )` finder rækkerne med `meta_key = %s` under MySQL's kollation uden hensyn til store og små bogstaver.

## Vurderede muligheder

### A. Særskilt uninstall-formål i `ProtectedMetaWrite`
Fx `for_uninstall()`, der kun tillader sletning af de to nøgler på alle indlæg.
- **Oprettelse:** kunne være sikker, fx privat og kun tilgængelig for `Uninstaller`. Men konteksten har kun virkning på den **registrerede** instans, og `uninstall.php` kan ikke nå den (se B).
- **Brud på invarianterne:** konteksten ville bryde `ProtectedMetaWrite`'s produktbinding. Den skulle dække alle indlæg og `delete_all`, altså præcis den operation, som bindingen skal forhindre.
- **Vurdering:** kræver B. Fravalgt som selvstændig løsning.

### B. `Uninstaller` henter den registrerede instans
- **Hvad det kræver:** en global eller statisk adgang til vagten, fx `Plugin::instance()` eller et statisk register på `ProtectedProductMeta`, som `uninstall.php` kan slå op i.
- **Livscyklus:**
  - I wp-admin-forløbet findes ingen instans, og `Uninstaller` skal forgrene sig.
  - I WP-CLI-forløbet findes den.
- **Risiko:** adgangen findes i **alle** requests, ikke kun under uninstall. Enhver kode kan så hente vagten og køre kontekster. Det er en permanent ny angrebsflade for at give adgang i et kort vindue.
- **Vurdering:** fravalgt.

### C. Midlertidig fjernelse af vagtens hooks
- **Hvordan:** `remove_filter()` kræver den registrerede instans (B) eller indgreb i `$wp_filter` (at finde callbacks, hvis objekt er `ProtectedProductMeta`).
- **Risiko:** efter fjernelsen er **alle** operationer ubeskyttede resten af processen, også `add` og `update`, dvs. ændring af ejerskab. Genregistrering efter sletningen kan springes over ved fejl, og indgreb i `$wp_filter` er skrøbeligt.
- **Vurdering:** den generelle bypass, som skal undgås. Fravalgt.

### D. Uninstall-vindue i vagten, som kun tillader sletning (anbefalet)
Vagten genkender selv WordPress' eget uninstall-signal for netop dette plugin og tillader så kun sletning af de to nøgler, når opt-in er sat. Det kræver ingen adgang til instansen, ingen ny global og ingen kontekst fra `uninstall.php`.

## Decision
**Mulighed D**, præcist afgrænset:

1. **Kun sletning:** undtagelsen gælder kun `delete_post_metadata` (inkl. `$delete_all`) og `delete_post_metadata_by_mid` for de to beskyttede nøgler. `add_post_metadata`, `update_post_metadata` og `update_post_metadata_by_mid` (inkl. omdøbning) afvises altid. Ejerskab kan derfor aldrig oprettes eller ændres ad denne vej, kun fjernes.
2. **Kun under dette plugins uninstall:** `defined( 'WP_UNINSTALL_PLUGIN' )` og `WP_UNINSTALL_PLUGIN === plugin_basename( <pluginets hovedfil> )`. Konstanten sættes af WordPress i `uninstall_plugin()`. Basename gives til vagten af `Plugin`, når core-servicen oprettes i `register_hooks()` (ADR-035).
3. **Kun med opt-in:** `Settings::delete_data_on_uninstall()` er sand. Uden opt-in sletter uninstall intet (ADR-025), og vinduet er lukket.
4. **Sletningen:** `Uninstaller` sletter nøglerne med `delete_post_meta_by_key()` for hver nøgle via meta-API'et. Det sker idempotent, efter roller og før tabeller (ADR-030 D4), og uden direkte SQL.
5. **Begge forløb:**
   - **wp-admin:** vagten er ikke indlæst, og sletningen går direkte igennem meta-API'et.
   - **`wp plugin uninstall --deactivate`:** vagten er indlæst, genkender vinduet og tillader kun sletningen.

   Samme kode i `Uninstaller` i begge tilfælde.
6. **Logging og audit:**
   - Vagten logger hver tilladt uninstall-sletning på niveau `info` (operation og nøgle, aldrig værdier; ADR-021).
   - `Uninstaller` logger som i dag ved afslutning.
   - Ingen audit-records (ADR-025); audit-tabellen droppes i samme kørsel.
   - Afviste forsøg logges som i dag (ADR-034).
7. **Testbarhed:** signalet om uninstall gives til vagten som en afhængighed (fx en callable, som i produktion tjekker konstanten), så det kan testes uden at definere en proces-global konstant.
8. **Ingen ny adgangsvej:** der bruges ingen global eller statisk adgang til vagt-instansen, der fjernes ingen hooks, og der bruges ingen direkte SQL. `Uninstaller` bruger fortsat WordPress' meta-API.
9. **Accepteret WordPress-begrænsning:** `WP_UNINSTALL_PLUGIN` kan kun defineres én gang pr. request. Ved uninstall af flere plugins i samme request, hvor Merch Dashboard ikke er det første, returnerer `uninstall.php` tidligt og sletter intet (se "Resterende risici"). Det accepteres; nøglerne slettes ved en senere uninstall af Merch Dashboard alene.
10. **ADR-034 pkt. 3 ændres med én undtagelse:** `ProtectedMetaWrite` forbliver den eneste kontekst, der må **skrive** (tilføje, ændre, omdøbe) de beskyttede nøgler. Den eneste anden tilladte operation er denne afgrænsede **sletning** under dette plugins opt-in-uninstall. Permanent sletning af et indlæg (ADR-034 pkt. 4) er uændret.

## Hvorfor D ikke er en generel bypass
- **Ingen skrivning:** add, update og omdøbning er aldrig tilladt; kun fjernelse.
- **Uden for uninstall:** vinduet findes ikke, fordi WordPress kun definerer `WP_UNINSTALL_PLUGIN` i `uninstall_plugin()`.
- **Kun dette plugin:** vinduet gælder kun, når konstanten er Merch Dashboards basename. Andre plugins' uninstall åbner det ikke.
- **Kun med opt-in:** uden opt-in er vinduet lukket, også under uninstall.
- **Ingen ny adgangsvej:** ingen global, ingen statisk adgang, ingen fjernelse af hooks og ingen offentlig metode.

## Resterende risici (accepteret)
- **Konstanten kan forfalskes:** kode kan selv definere `WP_UNINSTALL_PLUGIN` med pluginets basename. Det kræver kodeadgang og ligger uden for sikkerhedsmodellen, ligesom fjernelse af hooks (ADR-034 pkt. 6). Selv da tillades kun sletning og kun med opt-in.
- **Vinduet varer resten af requesten:** når WordPress har defineret konstanten, kan anden kode i samme request (fx resten af `delete_plugins()` eller andre plugins' uninstall i samme masse-sletning) også slette de to nøgler. Det gælder kun med opt-in, hvor uninstall alligevel sletter dem.
- **Eksisterende begrænsning i WordPress, uafhængig af denne ADR:** `WP_UNINSTALL_PLUGIN` kan kun defineres én gang pr. request. Ved masse-sletning af flere plugins, hvor Merch Dashboard ikke er det første, returnerer `uninstall.php` tidligt (basename-tjekket) og sletter intet. Nøglerne slettes så ikke før en senere uninstall. Denne ADR ændrer det ikke.

## Alternatives considered
A, B og C ovenfor. Desuden sletning pr. produkt med én kontekst pr. produkt; den kræver ligesom A adgang til instansen (B) og giver en kontekst pr. produkt uden sikkerhedsgevinst. Direkte SQL er udelukket (ADR-030).

## Consequences
- **Implementering (2026-09-26):**
  - `ProtectedProductMeta` får pluginfilen fra `Plugin` og bruger to signaler: `WP_UNINSTALL_PLUGIN` og `Settings::delete_data_on_uninstall()`. Kun i tests kan de erstattes, og kun via constructoren.
  - Vinduet tjekkes kun for en **sletning** af en beskyttet nøgle, som ingen `ProtectedMetaWrite` dækker: `filter_delete` (én post eller alle rækker) og `filter_delete_by_mid`. `filter_add`, `filter_update` og `filter_update_by_mid` spørger aldrig vinduet. En tilladt sletning logges på `info` (operation, post og nøgle, aldrig værdien).
  - `Uninstaller` sletter nøglerne med `delete_post_meta_by_key()` efter roller og før tabeller. `uninstall.php` er uændret.
  - **Tests:**
    - Unit: vinduet med injicerede og med rigtige signaler (i en separat proces).
    - Integration mod det bootede plugin (WP-CLI-forløbet).
    - En separat PHP-proces uden pluginet (wp-admin-forløbet).
    - En separat PHP-proces med pluginet indlæst, mens et andet plugin afinstalleres.
- **Oprindelig plan:**
  - Vagten får basename og et uninstall-signal ind ved oprettelsen.
  - `filter_delete` og `filter_delete_by_mid` får undtagelsen.
  - `Uninstaller` får trinnet med `delete_post_meta_by_key()` for de to nøgler.
- **Tests:**
  - **Unit:** sletning tillades kun med signal for dette plugin og opt-in. Add, update og omdøbning afvises også i vinduet. Andet basename og manglende opt-in afvises. Der logges info.
  - **Integration:**
    - `Uninstaller` fjerner begge nøgler i alle stavemåder med vagten registreret (WP-CLI-forløbet), og uden (wp-admin-forløbet).
    - Anden meta og selve produkterne bevares.
- **ADR-034:** statusnote (pkt. 3 og Uafklaret B).
- **ADR-030 D4:** krydsreference.
- **DATABASE.md:** afinstallationsafsnittet opdateres, når beslutningen er accepteret.

---

# ADR-037: Sales ledger-semantik (fase 18)

## Date
2026-09-28

## Status
Accepteret (fase 18, trin 1, før implementering). Besluttet af projektejeren. Supplerer ADR-011 (sales ledger) og ADR-025 (uninstall). Fastlægger forretningsreglerne for `merchboard_sales`. De tekniske detaljer under "Åbne tekniske afklaringer" besluttes i fase 18, trin 2, før migrationen skrives. Besvarer åbent spørgsmål 5 for beløbsgrundlag og tællende statusser; én creator pr. produkt gælder fortsat i v1, og revenue split er fortsat uafklaret. **Suppleret af ADR-038 (2026-09-28):** ledger-invariant og cyklusmodel, live-registrering af ordrer oprettet i tællende status, `occurred_at` ved backfill, fejlmarkør, `item_name`-snapshot, og `merchboard_sale_recorded` udskudt. Listen "Åbne tekniske afklaringer" nedenfor er stillingen efter trin 1; den aktuelle liste står i ADR-038. **Placering og capability for tællende statusser (Consequences) er fastlagt i ADR-038, statusnote "ROADMAP trin 6" (2026-09-29).** **Backfill (pkt. 6) er præciseret i ADR-038, statusnote "ROADMAP trin 7" (2026-09-30):** kun ordrer uden ledger-historik. **Fortegnsreglen (pkt. 3) er suppleret af ADR-038 (2026-09-28):** den nye type `correction` kan være positiv eller negativ og har altid en `correction_reason`; `sale` er positiv, `refund` og `reversal` negative. Historiske rækker ændres eller slettes aldrig.

## Context
ADR-011 besluttede en uforanderlig ledger fodret af ordre- og refund-hooks. WOOCOMMERCE.md og DATABASE.md indeholdt et udkast (nøglen `UNIQUE(order_item_id, refund_id, type)`, `net_amount` efter rabat ekskl. moms og fragt), men beløbsgrundlaget var et åbent spørgsmål (5), udkastets nøgle understøtter ikke en ordre, der tæller igen efter en reversal, og papirkurv, refunds uden ordrelinjer, attribution ved backfill, audit og afstemning var ikke besluttet.

## Decision
1. **Omsætning:** ordrelinjens beløb efter rabatter, ekskl. moms, fragt og gebyrer. Beløbet tages fra WooCommerce CRUD-data; pluginet beregner ikke selv ordrelinjens beløb.
2. **Ledger:** append-only historik. Historiske rækker ændres ikke, når produktets creator-kobling ændres.
3. **Fortegn:** salg har positivt beløb og antal. Refunds og reversals har negativt beløb og antal. Ledgerens saldo er summen af de relevante rækker.
4. **Tællende statusser:** konfigureres centralt i Merch Dashboard. Ændringer kræver passende capability og auditeres. Ændringer gælder kun fremadrettet og genberegner ikke automatisk historikken.
5. **Registrering:** salgs- og refundhændelser registreres synkront fra WooCommerce-hooks. Backfill og større batcharbejde kører asynkront via Action Scheduler. Fejl skal kunne opdages og genbehandles.
6. **Backfill:** både en WP-CLI-kommando og Action Scheduler. Backfill understøtter dry-run, batching, idempotent genkørsel og et resumé. Historiske ordrer tilskrives ud fra den **aktuelle** creator-kobling, fordi historisk ejerskab ikke kan rekonstrueres ud fra de eksisterende data.
7. **Refunds:** refunds, der ikke kan henføres til ordrelinjer, fordeles ikke automatisk på creators. Fragt og gebyrer medregnes ikke.
8. **Papirkurv og permanent sletning:** flytning af en ordre til papirkurven ændrer ikke ledgeren. Permanent sletning håndteres som en ledgerhændelse, der modposterer den resterende saldo, uden at slette historikken.
9. **Audit:** ledgeren er den detaljerede hændelseshistorik. Der oprettes ikke en audit-record for hver ledger-række. Backfill og administrative ændringer (fx af de tællende statusser) får passende audit eller resumé.
10. **Uninstall:** `merchboard_sales` følger de eksisterende opt-in-regler for sletning af plugin-data (ADR-025). Uden opt-in bevares tabellen.
11. **Afstemning:** fuld afstemning af ledgeren mod WooCommerce er ikke en del af fase 18's leverance. Den forbliver en senere job-type.

## Åbne tekniske afklaringer (fase 18, trin 2)
- **Idempotensnøgle:** den konkrete, deterministiske nøgle, som både tillader gentagne salgscyklusser (tællende → ikke-tællende → tællende) og afviser dubletter ved gentagne hooks. `UNIQUE(order_item_id, refund_id, type)` fra det tidligere udkast er ikke tilstrækkelig, fordi den kun tillader én `sale` og én `reversal` pr. ordrelinje.
- **Reversal efter delvis refund:** den præcise beregning, så en reversal kun modposterer den resterende saldo pr. ordrelinje, og intet tælles dobbelt.
- **WooCommerce-hooks og tidsstempler:** de præcise hooks og de tilgængelige, pålidelige tidsstempler for statusændringer, refunds, papirkurv og permanent sletning i WooCommerce 10.3.8 (HPOS og legacy). `occurred_at` skal repræsentere den faktiske forretningshændelse, men der vælges ikke et konkret felt, før det er verificeret.
- **Testharness for WooCommerce-ordrer:** uden nye dependencies. Viser det sig, at en ny dependency er nødvendig, stoppes der, og behovet rapporteres (ADR-030 D5).
- **`merchboard_sale_recorded`:** om og hvordan hooket eksponeres offentligt. Det står kun som et planlagt eksempel i ARCHITECTURE.md og er ikke besluttet.
- **Produktnavn-snapshot:** om ledgeren skal gemme produktnavnet (til visning efter permanent sletning af et produkt). Tilføjes kun med en dokumenteret begrundelse og konsekvenser.
- **Fejlhåndtering ved synkron registrering:** hvordan en fejlet registrering opdages og genbehandles (pkt. 5).

## Alternatives considered
- **Live-forespørgsler mod WooCommerce i stedet for en ledger:** fravalgt i ADR-011.
- **Genberegning af historikken, når de tællende statusser ændres:** fravalgt; ændringer gælder kun fremadrettet (pkt. 4).
- **Asynkron registrering af hver salgs- og refundhændelse:** fravalgt til fordel for synkron registrering; Action Scheduler bruges til backfill og batcharbejde (pkt. 5).
- **Automatisk fordeling af refunds uden ordrelinjer på creators:** fravalgt (pkt. 7).
- **Historisk ejerskab ved backfill:** ikke muligt, fordi koblingens historik ikke er gemt (pkt. 6).
- **En audit-record pr. ledger-række:** fravalgt; ledgeren er selv historikken (pkt. 9).
- **Afstemning mod WooCommerce i fase 18:** udskudt (pkt. 11).

## Reason
Ledgeren skal være en reviderbar, uforanderlig historik (grundlag for statistik og senere payouts), hvor intet tælles dobbelt, konfigurationsændringer ikke omskriver fortiden, og creators kun tilskrives beløb, der kan henføres til deres egne ordrelinjer.

## Consequences
- **DATABASE.md:** `merchboard_sales` er et skemaudkast, indtil trin 2 har fastlagt idempotensnøglen, `occurred_at`'s kilde og spørgsmålet om produktnavn-snapshot. Beløbssemantik og fortegn følger pkt. 1 og 3.
- **WOOCOMMERCE.md:** hændelsestabellen, beløbsreglerne, statusindstillingen, backfill, papirkurv, permanent sletning og afstemning følger denne ADR.
- **ROADMAP.md:** fase 18 er opdelt i små trin med trin 2 som teknisk afklaring før migrationen.
- **Indstillingen for tællende statusser** er en ny, central indstilling. Placering og capability fastlægges i det trin, der bygger den; ændringer auditeres som administrative ændringer.
- **Uninstall:** tabellen kommer automatisk med i opt-in-sletningen via `Tables::all()`, når den findes (ADR-025).
- **Åbent spørgsmål 5** er besvaret for beløbsgrundlag og tællende statusser; revenue split er fortsat åbent.

---

# ADR-038: Sales ledger – invariant og cyklusmodel (fase 18, trin 2)

## Date
2026-09-28

## Status
Accepteret som retning (fase 18, trin 2, før implementering). Besluttet af projektejeren. Supplerer ADR-037. **Supplement accepteret 2026-09-28 (teknisk afklaring og verifikation, se nederst):** de tidligere OPEN-punkter er afklaret, og skemaet i DATABASE.md er **design-låst** (ikke implementeret). Intet af dette er implementeret. **Statusnote 2026-09-28 (ROADMAP trin 3, se nederst):** dublet-semantikken i pkt. 18 er præciseret (en dublet er en idempotent no-op), og vagten mod en fremmed transaktion er OPEN. **Statusnote 2026-09-28 (ROADMAP trin 4–6, se nederst):** designbeslutningerne for recorderen er truffet (B1–B7); fremmed transaktion er lukket som dokumenteret restrisiko uden vagt. **Statusnote 2026-09-29 (ROADMAP trin 4, se nederst):** to fortolkninger om lukning af cyklusser og om cyklus 1 er normative for trin 5. **Statusnote 2026-09-29 (ROADMAP trin 5, se nederst):** beslutninger Q1–Q8 for synkronisering, hooks og fejlmarkør. **Statusnote 2026-09-29 (trin 5 afsluttet, se nederst):** implementeret og runtime-verificeret (Q4). **Statusnote 2026-09-29 (ROADMAP trin 6, se nederst):** beslutninger S1–S14 for indstillingen af tællende statusser. **Statusnote 2026-09-30 (se nederst):** S14's formatregel er præciseret (underscore, `wc-`-nøgler, længdegrænse 17, ikke-understøttede statusser vises). **Statusnote 2026-09-30 (trin 6 afsluttet, se nederst):** implementeret og runtime-verificeret med HPOS og legacy. **Statusnote 2026-09-30 (ROADMAP trin 7, se nederst):** beslutninger D1–D6 for backfill med præciseringen af D6 (ingen garanti for genoptagelse efter Action Schedulers oprydning). **Statusnoter 2026-10-01 (se nederst):** trin 7 afsluttet (commit `00fb066`, pushet, CI grøn inkl. MySQL 8.0.46, run `36887796803`), trin 8 afsluttet (regressionen af Q4-scenarierne og samspillet mellem backfill og live-hooks bestod i HPOS og legacy på `00fb066`) og fase 18 afsluttet (trin 9).

## Context
Trin 2 undersøgte WooCommerce 10.3.8's kildekode (read-only; sitet Merch Dashboard Local kørte ikke, så runtime-indstillinger som HPOS og synkronisering er ikke verificeret). Fundene, som påvirker ledgeren, står i WOOCOMMERCE.md under "Verificeret i WooCommerce 10.3.8": statushooks affyres fra `WC_Order::status_transition()` for både HPOS og legacy, en fuld refund skifter status (ud af tællende status), **før** `woocommerce_refund_created`/`woocommerce_order_refunded` affyres, papirkurven affyrer intet statushook, men gendannelse under HPOS gør (`from = trash`), en ordre oprettet direkte i en status får intet `woocommerce_order_status_changed`, og `woocommerce_new_order` affyres før ordrelinjerne er gemt. En registrering, der kun reagerer på enkelte hændelser, er derfor sårbar over for rækkefølge og gentagelser.

## Decision
1. **Ledger-invariant:** for en ordre i en tællende status skal ledgerens aktuelle balance for hver ordrelinje med creator svare til WooCommerce' aktuelle netto for linjen efter registrerede refunds. For en ordre, der ikke er i en tællende status, skal balancen være 0. `net_amount` er fortsat netto efter rabatter, ekskl. moms, fragt og gebyrer (ADR-037). Historiske rækker ændres eller slettes aldrig for at få balancen til at passe.
2. **Nye salgscyklusser:** når en ordre igen bliver tællende efter, at en tidligere cyklus er lukket, oprettes en ny salgscyklus med **den resterende aktuelle netto-balance**, ikke nødvendigvis det oprindelige ordrebeløb. Eksempel: første cyklus 100, refund 30, cyklussen lukkes med resterende balance 70; bliver ordren tællende igen, starter den nye cyklus med 70.
3. **Lukning ved balance 0:** en cyklus skal kunne markeres som lukket, også når dens balance er 0. Der oprettes ikke en kunstig reversal-række på 0/0 kun for at markere lukningen. Repræsentationen er OPEN (punkt 1).
4. **Ordrer oprettet direkte i tællende status:** skal registreres live, ikke kun via backfill. Hook og timing (fx `woocommerce_after_order_object_save`) er teknisk afklaring; implementeringen skal undgå unødvendige forespørgsler og være HPOS-kompatibel.
5. **Sletning af en refund:** historiske ledger-rækker slettes eller ændres aldrig, og sletningen må ikke bare ignoreres, hvis ledgeren så ikke længere kan forklares ud fra den append-only historik. Den kræver en eksplicit korrektion; korrektionstypen er OPEN (punkt 2).
6. **Ændring af en tællende ordrelinje:** ændres antal eller beløb efter registreringen, korrigeres ledgeren append-only; den gamle række overskrives ikke. Korrektionsmodellen er OPEN (punkt 3).
7. **`occurred_at`:** backfill bruger WooCommerce' relevante historiske datoer. `date_paid` bruges, når den er den relevante, tilgængelige hændelsesdato. `date_completed` bruges ikke universelt som standard. Der skal være en eksplicit, dokumenteret fallback, når `date_paid` mangler eller ikke er relevant; rækkefølgen er OPEN (punkt 6).
8. **Refunds på ikke-tællende ordrer:** en refund på en ordre, der ikke er tællende nu, registreres stadig, hvis den relaterer sig til en tidligere salgscyklus, men den skaber ikke en ny salgsbalance. Håndteringen af en refund, der ikke kan relateres til nogen tidligere salgscyklus, er OPEN (punkt 8).
9. **Vedvarende fejlmarkør:** fejler ledger-behandlingen, registreres en vedvarende markør via WooCommerce CRUD/ordremeta eller en anden allerede tilladt mekanisme. Der indføres ingen skjult, automatisk retry-kø; genbehandling sker eksplicit via senere WP-CLI-, backfill- eller reprocess-funktionalitet. Nøgle, livscyklus og rydning er OPEN (punkt 7).
10. **Snapshot af ordrelinjens navn:** ledgeren gemmer et snapshot af ordrelinjens navn (fx `item_name`), så historikken kan læses, også når produktet senere ændres eller slettes. **Privacy:** WooCommerce' ordrelinjenavne kan i særlige tilfælde indeholde bruger- eller personoplysninger; ledgeren udvides derfor ikke med unødvendige kundefelter eller PII.
11. **`merchboard_sale_recorded`:** implementeres og låses ikke i fase 18. Udskudt til et senere API-/event-design, hvor timing og den offentlige kontrakt vurderes særskilt.

## Åbne punkter (OPEN) – stillingen ved beslutningen; afklaret i supplementet nedenfor
1. **Cyklusstatus:** hvordan en cyklus repræsenteres som åben eller lukket (også ved balance 0) i database og model.
2. **Korrektion ved sletning af en refund:** korrektionstypen/modellen.
3. **Korrektion ved ændring af en tællende ordrelinje:** fx reversal + ny række eller en særskilt korrektionstype.
4. **Deterministisk idempotensnøgle.**
5. **Samtidighed og låsning.**
6. **Fallback-rækkefølge for `occurred_at`**, når `date_paid` ikke findes eller ikke er relevant.
7. **Livscyklus for den vedvarende fejlmarkør:** metadata-nøgle, hvornår den sættes, og hvordan den ryddes.
8. **Refunds uden en identificerbar tidligere salgscyklus:** den præcise håndtering.

Der vælges ikke kolonner, unikke indekser eller korrektionstyper for disse punkter, før de er afklaret.

## Alternatives considered
- **Hændelsesstyret registrering uden invariant** (hver hook skriver sin egen række): sårbar over for WooCommerce' rækkefølge (fuld refund før refund-hooks), gentagne hooks og gendannelse fra papirkurven.
- **En ny cyklus med det oprindelige ordrebeløb:** ville tælle allerede refunderede beløb igen.
- **En reversal-række på 0/0 som lukkemarkør:** fravalgt (pkt. 3).
- **Kun backfill for ordrer oprettet direkte i tællende status:** fravalgt (pkt. 4).
- **At ignorere sletning af refunds eller ændringer af ordrelinjer:** fravalgt, fordi ledgeren så ikke kan forklares ud fra historikken (pkt. 5 og 6).
- **`date_completed` som universel dato ved backfill:** fravalgt; WooCommerce sætter den ved hver overgang til `completed` (pkt. 7).
- **En automatisk retry-kø:** fravalgt (pkt. 9).
- **Et offentligt `merchboard_sale_recorded` i fase 18:** udskudt (pkt. 11).

## Reason
En tilstandsbaseret invariant gør registreringen uafhængig af hooks' rækkefølge og antal, holder ledgeren append-only og forklarlig, og undgår dobbelttælling ved gentagne salgscyklusser og refunds.

## Consequences
- **DATABASE.md:** skemaet forbliver et udkast. `item_name` er besluttet som snapshot; cyklusstatus, korrektionstyper, idempotensnøgle, låsning og fejlmarkør er OPEN.
- **WOOCOMMERCE.md:** invarianten, cyklusserne og de verificerede WooCommerce-fund er beskrevet.
- **ARCHITECTURE.md:** `merchboard_sale_recorded` er markeret som udskudt.
- **ROADMAP.md:** trin 2 afsluttes først, når OPEN-punkterne er afklaret; derefter låses skemaet i trin 3.


## Supplement 2026-09-28: afklaring og verifikation (accepteret)

Besluttet af projektejeren efter en read-only discovery og verifikation af WooCommerce 10.3.8's kildekode (Merch Dashboard Local) og af MariaDB-adfærd i projektets egen integrationstest-database. Intet er implementeret.

### Beslutninger
12. **Fortegn:** `sale` er positiv, `refund` og `reversal` negative, og den nye type `correction` kan være positiv eller negativ afhængigt af, hvad der korrigeres. En `correction` har altid en `correction_reason`. Supplerer ADR-037 pkt. 3.
13. **Tilstandsbaseret synkronisering pr. ordre:** alle triggere kalder den samme synkronisering, som bringer ledgeren i overensstemmelse med invarianten (pkt. 1) med typede rækker. Salgscyklusser gælder hele ordren, fordi "tællende" er en egenskab ved ordren.
14. **Cyklusstatus:** en separat, append-only tabel `merchboard_sales_cycles` med hændelserne `open` og `close` pr. `(order_id, cycle)` og `UNIQUE(order_id, cycle, event)`. Ingen mutabel statuskolonne. En cyklus lukkes med en `close`-række, også ved balance 0 (pkt. 3).
15. **Cyklus 1 og senere cyklusser (bevidst asymmetri):** første gang en ordre bliver tællende, registreres cyklus 1 som den aktuelle **brutto**-salgsbalance, og eksisterende refunds registreres som `refund`-rækker, så balancen bliver WooCommerce' netto. Senere cyklusser starter med den **resterende netto**-balance (pkt. 2), fordi alle refunds da allerede står i tidligere cyklusser. Refunds registreres altid i ordrens seneste eksisterende cyklus; er den lukket, modposteres de med en `correction` (`closed_cycle_refund`), så cyklussen forbliver 0 og ingen ny salgsbalance opstår (pkt. 8).
16. **Korrektioner:** en slettet refund korrigeres med `correction`/`refund_deleted` (spejling af ledgerens egne refund-rækker for refund-ID'et, fordi WooCommerce' data da er væk), og ligger refunden i en lukket cyklus, også med en modpost (`closed_cycle_refund_deleted`). Ændret antal eller beløb på en tællende ordrelinje korrigeres med `correction`/`line_changed` (delta mellem WooCommerce' netto for linjen og cyklussens balance); en fjernet linje med `line_removed`; en ny linje med creator i en åben cyklus får en `sale` i cyklussen.
17. **Idempotens:** kolonnen `event_key` med `UNIQUE`, bygget deterministisk pr. hændelsestype (tabellen i DATABASE.md). Refund-nøgler afhænger ikke af cyklussen. `UNIQUE(order_item_id, refund_id, type)` er forkastet.
18. **Samtidighed:** en navngiven lås pr. ordre med `GET_LOCK()` om hele synkroniseringen og en kort transaktion (`Transaction::run()`) om ledger- og cyklusskrivningerne; `UNIQUE` er sidste sikkerhedsnet. Rækkefølge: (1) tag låsen og notér `CONNECTION_ID()`, (2) læs WooCommerce-ordren via CRUD **uden for** transaktionen, (3) start transaktionen, (4) læs ledger- og cyklustilstanden, (5) beregn, (6) skriv, (7) kontrollér, at forbindelsen er den samme, (8) commit eller rollback, (9) frigiv låsen i `finally`. Timeout, deadlock, en dublet-konflikt eller en skiftet forbindelse giver rollback og fejlmarkør; ingen automatisk retry.
19. **`occurred_at`:** `sale` i cyklus 1: `date_paid`, ellers `date_created` (aldrig `date_completed`); `sale` i senere cyklusser, `reversal`, `correction` og sletning: behandlingstidspunktet; `refund`: refundens `date_created`. Ved senere genbehandling er det behandlingstidspunktet (accepteret); `date_modified` bruges ikke.
20. **Fejlmarkør:** ordremeta `_merchboard_ledger_failure` med `{v, first_at, last_at, code, count}` (ingen beløb, ingen PII). Sættes eller opdateres ved fejl (`count` øges), ryddes efter en vellykket synkronisering, skrives med `update_meta_data()` + `save_meta_data()`. Følger opt-in-uninstall (ADR-025). Ingen separat fejltabel og ingen automatisk retry.
21. **Triggere:** `woocommerce_after_order_object_save` (kun ordrer af typen `shop_order`; en ordre med status `trash` springes over) er den fælles trigger; den må koste mindst én indekseret ledger-forespørgsel for ordrer med mulige creator-linjer, uden unødvendige CRUD-kald eller globale forespørgsler. Sletning af en ordre: `woocommerce_before_delete_order` og `before_delete_post` (prioritet under 10, kun posttypen `shop_order`); lukningen beregnes kun ud fra ledgeren og er idempotent. Sletning af en refund: `woocommerce_refund_deleted`, `woocommerce_delete_order_refund` (ordren findes via ledgerens `refund_id`) og `before_delete_post` for posttypen `shop_order_refund` (ordren via `post_parent`); alle kalder synkroniseringen.
22. **WooCommerce-begrænsning (accepteret):** under HPOS uden synkronisering affyrer WooCommerce 10.3.8 intet hook ved sletning af en refund via REST. Korrektionen sker da ved næste synkronisering af ordren eller ved eksplicit genbehandling eller backfill; ingen skjult kø.
23. **Refunds uden tidligere cyklus:** normal flow: refunds uden ordrelinjer (ADR-037), refund-linjer uden creator og uden ledger-rækker, og refunds på en ordre, der aldrig har haft en cyklus og ikke er tællende, giver ingen rækker; bliver ordren senere tællende, registreres de i cyklus 1 (pkt. 15). Undtagelse (fejlmarkør, ingen rækker): `_refunded_item_id` mangler eller peger på en linje, der hverken findes i WooCommerce eller i ledgeren, en refund, der ville give negativt antal eller en negativ balance for en linje, og andre inkonsistente data.

### Verificerede fund (A–D)
- **A. `@@in_transaction` (MariaDB 10.11.19, projektets integrationstest-database):** variablen findes; 0 uden transaktion, 1 straks efter `START TRANSACTION`/`BEGIN` og efter skrivninger, 0 efter `ROLLBACK`/`COMMIT`. Med `autocommit = 0` er den 0, indtil en sætning faktisk starter en transaktion (fx en `SELECT 1` gør det ikke). MySQL 8.0 er ikke verificeret (OPEN).
- **B. `GET_LOCK()`:** hører til forbindelsen (sessionen), ikke til transaktionen: den committer eller afbryder ikke en åben transaktion (en indsættelse før `GET_LOCK()` blev rullet tilbage), overlever `COMMIT` og `ROLLBACK`, kan tages før `START TRANSACTION` (`@@in_transaction` forbliver 0), er re-entrant i samme session (hver `GET_LOCK()` kræver sin egen `RELEASE_LOCK()`), frigives, når forbindelsen lukkes, og en anden forbindelse får 0 ved timeout 0, mens låsen holdes. `RELEASE_LOCK()` på en lås, der ikke findes, returnerer NULL, så `finally` er sikkert. MariaDB afviste ikke et navn på 65 tegn, men MySQL begrænser navne til 64 tegn; navnet holdes under 64. Projektets `Transaction::run()` og `GET_LOCK()` via `wpdb` bruger samme forbindelse. WordPress' `wpdb::query()` genforbinder ved fejl 2006 og kører sætningen igen i en **ny** session: låsen og en åben transaktion er da tabt uden fejl. Derfor kontrolleres `CONNECTION_ID()` før commit (pkt. 18), og `UNIQUE` sikrer, at en ny synkronisering konvergerer.
- **C. Sletning af en ordre (WooCommerce 10.3.8):** legacy: `woocommerce_before_delete_order($id, $order)` (linjerne findes) → `wp_delete_post()` → `before_delete_post` (WooCommerce sletter linjerne på prioritet 10) → `delete_post` → `woocommerce_delete_order($id)`; en direkte `wp_delete_post()` giver kun `before_delete_post`. HPOS: `woocommerce_before_delete_order` (linjerne findes) → sletning i HPOS-tabellerne og af linjerne → med synkronisering `wp_delete_post()` på den spejlede post (`before_delete_post` med linjerne allerede væk), uden synkronisering slettes placeholder-posten med direkte SQL uden WordPress-hooks → `woocommerce_delete_order($id)`. Ledgerens egne data kan altid læses. Samme ordre kan derfor ramme både WooCommerce- og WordPress-hooket; lukningen beregnes kun fra ledgeren, og den anden kørsel finder ingen åben cyklus (no-op).
- **D. Sletning af en refund:** legacy: `WC_Order_Refund_Data_Store_CPT::delete()` → `wp_delete_post()` (`before_delete_post` med refunden stadig til stede) → `woocommerce_delete_order_refund($id)` (efter sletningen; ingen ordre-ID). Admin-AJAX affyrer derefter `woocommerce_refund_deleted($refund_id, $order_id)` i begge datalagre. HPOS: `OrdersTableRefundDataStore::delete()` fjerner refunden fra HPOS-tabellerne og kalder med synkronisering `wp_delete_post()` (så `before_delete_post` med refunden allerede fjernet), uden synkronisering intet hook. Alle triggere kalder den samme synkronisering, som ser en ledger-refund, der ikke længere findes i WooCommerce, og skriver én korrektion med nøglen `c-rd:…`; gentagne triggere afvises af `UNIQUE`.
- **Fejlmarkøren og re-entrance:** `WC_Data::save_meta_data()` affyrer kun `added_/updated_/deleted_order_meta`. Under HPOS gemmer datalagret dog ordren efter en meta-ændring (`after_meta_change()`, medmindre ordren er ændret i samme sekund), hvilket affyrer `woocommerce_after_order_object_save`. Der findes intet filter for at gøre nøglen "ephemeral". Synkroniseringen skal derfor have en re-entrancy-vagt pr. ordre i requesten, så en markørskrivning ikke udløser en ny synkronisering; et scoped `woocommerce_orders_table_datastore_should_save_after_meta_change`-filter under markørskrivningen kan desuden undgå den ekstra gemning (valg ved implementeringen).

### Resterende OPEN (ikke kritiske for skemaet)
- **`@@in_transaction` på MySQL 8.0:** verificeret på MariaDB 10.11.19 (projektets testdatabase), men ikke på MySQL 8.0, som kun kører i CI. Skal verificeres i CI, når registreringen implementeres. Findes variablen ikke på MySQL 8.0, er vagten mod tredjeparts-transaktioner kun aktiv på MariaDB, eller den erstattes; det dokumenteres som en begrænsning. Påvirker ikke skemaet.
- **Timeout for den navngivne lås** fastlægges ved implementeringen (kort; ingen ventekø). Påvirker ikke skemaet.

### Statusnote 2026-09-28: ROADMAP trin 3 (migration 5 og `SalesRepository`)
Besluttet af projektejeren efter implementeringen af trin 3. Teksten ovenfor er bevaret som historik; noten præciserer den.

- **Dublet = idempotent no-op (præciserer pkt. 18):** pkt. 18's "en dublet-konflikt … giver rollback og fejlmarkør" gælder ikke en almindelig dublet. En række, hvis `event_key` (pkt. 17) eller `(order_id, cycle, event)` (pkt. 14) allerede er gemt, er en allerede registreret hændelse. `SalesRepository::write()` springer den over, og transaktionen fortsætter og committer de øvrige nye rækker og cyklushændelser; resultatet angiver de oversprungne nøgler. Begrundelse: en deterministisk `event_key` gør det sikkert at afspille hooks igen (gentagne og overlappende triggere, fund C og D), så en dublet er forventet og ikke en fejl. Reelle databasefejl, lås-timeout, deadlock og en skiftet forbindelse giver fortsat rollback (og fejlmarkør, når recorder-flowet findes).
- **Timeout og `@@in_transaction` (afklarer to OPEN-punkter ovenfor):** låsens timeout er 5 sekunder. `@@in_transaction` bruges ikke; forbindelsen sikres i stedet med `CONNECTION_ID()` (hver INSERT er betinget af låsens forbindelse, og forbindelse og låsejer kontrolleres før og efter COMMIT), fordi `wpdb` kan genforbinde stille og gentage en sætning uden for transaktionen (fund B).
- **OPEN: fremmed transaktion på samme forbindelse.** `Transaction::run()` sender `START TRANSACTION`/`COMMIT` på den fælles `wpdb`-forbindelse. Der er i dag ingen eksplicit vagt mod, at anden kode allerede har åbnet en transaktion på den forbindelse; `START TRANSACTION` ville så committe den implicit. `Transaction`'s egen vagt mod indlejring dækker kun dens egne transaktioner. `@@in_transaction` genindføres ikke nu alene for at lukke punktet. Implementeringen må ikke antage, at en ekstern transaktion ikke findes. Punktet skal afklares (design og verifikation), før ledgeren skrives fra recorder-flowet.

### Statusnote 2026-09-28: designbeslutninger for recorderen (ROADMAP trin 4–6)
Besluttet af projektejeren efter discovery af WooCommerce 10.3.8 og en midlertidig CI-probe. Noten supplerer pkt. 13–23 og statusnoten ovenfor; den ældre tekst er bevaret som historik. Intet af dette er implementeret.

- **Trinfordeling:** trin 4 er den rene planlægningslogik (ordre-snapshot + ledger-tilstand → rækker og cyklushændelser, uden database og hooks). Trin 5 er synkroniseringen pr. ordre, hooks og fejlmarkøren. Trin 6 er konfigurationen af tællende statusser.
- **B1 – pengearitmetik:** internt heltal i 1/10000 enheder. Ingen float og ingen afhængighed af `bcmath`. Konverteringen til og fra WooCommerce' decimalstrenge er deterministisk og dækkes af unit-tests.
- **B2/B3 – creator-reglen (normativ):**
  - En ordrelinje følges, hvis den har ledger-rækker, eller hvis dens produkt har en gyldig creator nu.
  - Når en linje får sin første ledger-række, gemmes den aktuelle creator som snapshot. Har linjen ledger-historik, bestemmes creator altid af dette snapshot; refunds, reversals, korrektioner og senere cyklusser for linjen bruger det.
  - En linje uden historik kan få sin første creator i den **aktive** cyklus, også når produktet først er koblet, efter ordren blev oprettet. En linje får aldrig en ny creator i en lukket cyklus, og en senere kobling skaber aldrig en retroaktiv række i en lukket cyklus. En refund for en linje uden historik registreres derfor ikke i en lukket cyklus.
  - Eksisterende ledger-rækker ændres aldrig, når produktets creator ændres.
- **B4 – fremmed transaktion (lukker OPEN-punktet i statusnoten ovenfor som dokumenteret restrisiko):** der implementeres ingen database-specifik transaktionsvagt. `@@in_transaction` kan ikke bruges portabelt: på MariaDB 10.11.19 svarer den 0/1 som forventet, men MySQL 8.0.46 svarer "Unknown system variable 'in_transaction'" (midlertidig CI-probe, run 36430252054, lukket uden merge). `information_schema.INNODB_TRX` er afvist: den viste ingen transaktion efter en fremmed INSERT, selv med fulde rettigheder, og kræver på MySQL rettigheden `PROCESS`. WooCommerce 10.3.8's relevante ordreflows har ingen åben transaktion, når vores hooks kører (transaktionen i `PostsToOrdersMigrationController` committes, før hooket affyres, og affyrer ingen hooks undervejs). Et tredjeparts-plugin kan stadig have åbnet en transaktion på samme `wpdb`-forbindelse; så committer vores `START TRANSACTION` den implicit (påvist på MariaDB). Det er en dokumenteret restrisiko, ikke en garanti. Der indføres ingen MariaDB-only-adfærd, og `Transaction::run()` forsøger fortsat ikke at detektere eller håndtere situationen. Forbindelsessikringen (`GET_LOCK()`, `CONNECTION_ID()` og de betingede INSERTs) bevares uændret.
- **B5 – afvist:** ingen samling af synkroniseringer pr. request og ingen kørsel ved `shutdown`. Registreringen forbliver synkron med hook-flowet, med synkronisering pr. ordre under ordrelåsen. Begrundelse: `shutdown` gør ledgeren best-effort ved fatale fejl og afbrudte processer, gør fejlmarkering og genbehandling vanskeligere, ændrer den dokumenterede synkrone hook-model og løser ikke generelt problemet med tredjeparts-transaktioner.
- **B6 – sletning af refunds med et kendt slettet refund-ID (præciserer pkt. 21):**
  - Triggere: `woocommerce_refund_deleted` (refund- og ordre-ID), `woocommerce_delete_order_refund` (refund-ID; ordren findes via ledgerens `refund_id`) og `deleted_post` for posttypen `shop_order_refund` (ordren via `post_parent`). `before_delete_post` bruges ikke som trigger for sletning af refunds; i legacy findes refunden stadig, når det affyres. Sletning af ordrer er uændret (pkt. 21).
  - Synkroniseringen modtager ordre-ID'et og eventuelt et `deleted_refund_id`. Planneren behandler netop det refund-ID som fraværende, uanset hvad WooCommerce' objekt- eller query-cache stadig viser.
  - Begrundelse: i legacy-datalageret kalder refundens `delete()` `wp_delete_post()`, før refund-listens cache slettes, og WordPress affyrer `deleted_post` før `clean_post_cache()`. Når `deleted_post` kører, kan `get_refunds()` og en cachet forespørgsel derfor stadig vise den slettede refund; ved en direkte `wp_delete_post()` rydder WooCommerce aldrig refund-listen. Det kendte slettede refund-ID har derfor forrang for den observerede cache-tilstand.
  - WooCommerce' egne caches manipuleres ikke. Den generelle læsning af refunds er CRUD-baseret.
  - Den accepterede begrænsning består: sletning af en refund via REST under HPOS uden synkronisering har intet hook (pkt. 22).
- **B7 – fejlkoder for `_merchboard_ledger_failure`:** `lock_timeout`, `db_error`, `in_transaction`, `unresolved_refund_item` (pkt. 20) samt `connection_changed`, `negative_balance`, `currency_mismatch` og `unexpected`. `in_transaction` bevares som kode, men der er ingen automatisk detektion (B4).
- **Tællende statusser (midlertidig standard):** trin 5 bruger den faste liste `processing` og `completed`, centraliseret i Sales-laget. Det er ikke en offentlig indstilling, og `wc_get_is_paid_statuses()` bruges ikke som kilde (den kan ændres med et filter). Trin 6 kan erstatte listen med den konfigurerbare løsning fra ADR-037 pkt. 4.

### Statusnote 2026-09-29: ROADMAP trin 4 afsluttet (planlægningslogik)
Bekræftet af projektejeren efter implementeringen af den rene planlægningslogik (`SalesPlanner`). De to fortolkninger nedenfor er normative for trin 5. Teksten ovenfor er bevaret som historik.

1. **En åben cyklus med balance 0 lukkes ikke af sig selv.** En cyklus lukkes ikke alene, fordi dens balance bliver 0; så længe ordren er i en tællende status, kan den forblive åben. En cyklus lukkes ved overgang ud af tællende status eller ved permanent sletning af ordren. Invarianten er uændret: en lukket cyklus summerer til 0. Der oprettes fortsat ingen kunstig reversal på 0/0 (pkt. 3).
2. **Cyklus 1 kan åbnes ved balance 0.** Cyklus 1 åbnes, så snart mindst én linje har en creator, også når den beregnede brutto- eller nettobalance er 0. Formålet er at etablere linjens snapshot (creator, produkt, variant og navn), som kun kan gemmes i en ledger-række, uden en kunstig reversal. Senere cyklusser kræver fortsat en positiv ny balance. En refund for en linje uden historik i en lukket cyklus registreres fortsat ikke (B2/B3).

### Statusnote 2026-09-29: beslutninger for ROADMAP trin 5 (synkronisering, hooks og fejlmarkør)
Besluttet af projektejeren efter en read-only discovery af WooCommerce 10.3.8 (kildekode) og af projektets kode. Supplerer pkt. 20–22 og B4–B7; teksten ovenfor er bevaret som historik. Intet af dette er implementeret.

1. **Q1 – refund-hooks (præciserer B6):** `woocommerce_delete_order_refund` bruges ikke. Sletning af en refund synkroniseres via `deleted_post` for posttypen `shop_order_refund` (ordren via `post_parent`) og `woocommerce_refund_deleted` (refund- og ordre-ID). Begrundelse: i WooCommerce 10.3.8 affyres `woocommerce_delete_order_refund` kun i legacy-datalageret og altid lige efter `wp_delete_post()`, som allerede har affyret `deleted_post`; hooket tilfører intet. `deleted_post` dækker legacy-sletning (også en direkte `wp_delete_post()`) og HPOS med synkronisering; `woocommerce_refund_deleted` dækker sletning via WooCommerce-admin i begge datalagre, også HPOS uden synkronisering. Begrænsningen for REST-sletning under HPOS uden synkronisering består (pkt. 22). B6's liste med tre triggere er historik.
2. **Q2 – skiftet forbindelse:** `SalesRepository` kaster en særskilt `SalesConnectionChangedException`, når forbindelsen eller låsejeren har skiftet, så fejlen klassificeres som `connection_changed` ud fra typen og ikke ud fra en fejlbesked. Ændringen i repositoryet er begrænset til denne fejltype.
3. **Q3 – uninstall af fejlmarkøren:** opt-in-uninstall (ADR-025) sletter `_merchboard_ledger_failure` fra legacy-postmeta med WordPress' meta-API og fra HPOS' ordremeta kun via WooCommerce CRUD. Er WooCommerce deaktiveret under uninstall, kan markører i HPOS' meta-tabel blive liggende; det er accepteret. Ingen direkte SQL mod WooCommerce-tabeller.
4. **Q4 – teststrategi:** de scenarier, der kræver en rigtig WooCommerce (HPOS og legacy, `wc_create_refund()`, sletning af refunds via admin, papirkurv, gendannelse og permanent sletning, forældet refund-cache, hook-rækkefølgen), verificeres i Merch Dashboard Local med scriptede WP-CLI-scenarier (ROADMAP trin 8, kræver projektejerens godkendelse). Integrationssuiten tester synkroniseringen mod en rigtig database med en test-reader i stedet for WooCommerce. Der indføres ingen WooCommerce-dev-dependency og ingen CI-ændring alene for at få WooCommerce i test-suiten.
5. **Q5 – sletningsvagt (implementeringsregel):** synkroniseringen fører pr. request en markering `deleting[order_id]`. Når sletningen af en ordre er startet, behandles alle senere kald for den ordre i samme request som en slettet ordre (kun ledgeren, pkt. 21) og må ikke genåbne en cyklus. Begrundelse: WooCommerce sletter en ordres refunds under sletningen af ordren; `deleted_post` for de refunds kører, mens ordren endnu kan læses med sin tællende status, og ville ellers åbne en ny cyklus.
6. **Q6 – ugyldige værdier:** en tom eller ugyldig beløbsstreng (også float og eksponent-notation) og et brøkdelt antal giver fejlkoden `unexpected`, og intet skrives. Der gættes ikke på 0, og antal afrundes ikke. Readeren læser beløb, antal og status med konteksten `edit`, så filtre ikke ændrer værdierne.
7. **Q7 – andre ordrer:** udløses en synkronisering for en anden ordre, mens en synkronisering kører, udføres den synkront under sin egen ordrelås. Der er ingen kø, intet retry og ingen udskudt behandling. *(Præciseret samme dag, se "Præcisering af Q7" nedenfor: det gælder kun, når den eksisterende låse- og transaktionskontekst tillader det.)* Den samme ordre springes over af vagten mod genindtræden (pkt. 20 og fund om fejlmarkøren).
8. **Q8 – papirkurv:** en ordre med status `trash` springes over; der synkroniseres intet, og der sættes ingen fejlmarkør (ADR-037: papirkurven har ingen effekt).

**Præcisering af Q7 (2026-09-29, besluttet af projektejeren, løsning a):** Q7 lovede oprindeligt, at en synkronisering af en anden ordre altid udføres synkront under sin egen ordrelås. Det kan den eksisterende kode ikke garantere: `SalesRepository::with_order_lock()` afviser en indlejret lås på samme instans, og `Transaction::run()` afviser en indlejret transaktion. Derfor gælder:

- En synkronisering af en anden ordre udføres synkront under sin egen ordrelås, **når den eksisterende låse- og transaktionskontekst tillader det**, fx når den ydre ordres lås allerede er frigivet (som under skrivningen af fejlmarkøren).
- Afvises et indlejret kald af repositoryets eller transaktionens beskyttelse, håndteres fejlen for den berørte ordre som enhver anden synkroniseringsfejl: fejlmarkør på den ordre og teknisk log uden persondata. Der er ingen automatisk retry og ingen skjult kø; ordren rettes ved næste synkronisering eller ved eksplicit genbehandling.
- En separat `SalesRepository`-instans pr. ordre løser ikke begrænsningen, fordi `Transaction::run()` stadig afviser en transaktion inden i en anden på samme forbindelse. Transaktionsarkitekturen ændres ikke i trin 5.
- Discovery fandt intet WooCommerce 10.3.8-flow, hvor en anden ordre synkroniseres, mens den ydre lås holdes: readeren og planneren gemmer intet i låsens vindue.

### Statusnote 2026-09-29: ROADMAP trin 5 afsluttet (implementering og Q4-verifikation)
Status, ingen nye beslutninger. Trin 5 er implementeret efter pkt. 13–23, B1–B7 og Q1–Q8 (med præciseringen af Q7). Q4's runtime-verifikation er udført i Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) med syntetiske data: 25/25 checks i HPOS og 25/25 i legacy. Verificeret: oprettelse direkte i `processing`, statusskift og gentagne gemninger (idempotens), delvis og fuld refund via `wc_create_refund()` (fuld refund lukker uden 0/0-reversal), sletning af refunds via admin-vejen (`woocommerce_refund_deleted`) og i legacy også `deleted_post` uden dubletter, refund-sletning uden hook under HPOS (ingen korrektion før næste gemning, derefter præcis én; pkt. 22), den forældede refund-cache i legacy (`get_refunds()` viste stadig den slettede refund, `wc_get_orders()` ikke; ledgeren fik præcis én `c-rd`), papirkurv, gendannelse og permanent sletning (én reversal og `close`), fejlmarkørens livscyklus uden rekursion, og at refund-objektets egen gemning ikke synkroniseres. Q7-begrænsningen (en indlejret synkronisering af en anden ordre afvises og giver fejlmarkør og log på den ordre, uden retry eller kø) er verificeret i integrationssuiten. Uninstall-oprydningen af markøren er verificeret isoleret; i legacy ignorerer `wc_get_orders()` `meta_query`, så forespørgslen er rettet til `meta_key` + `meta_compare => 'EXISTS'` (Q3 uændret: kun meta-API og WooCommerce CRUD). MySQL 8 verificeres i CI efter push.

### Statusnote 2026-09-29: beslutninger for ROADMAP trin 6 (indstillingen for tællende statusser)
Besluttet af projektejeren efter discovery. Fastlægger placering og capability, som ADR-037 (Consequences) lod stå til dette trin, og erstatter den midlertidige faste liste fra statusnoten 2026-09-28. Den ældre tekst er bevaret som historik. Intet af dette er implementeret.

- **S1 – placering:** nøglen `counted_order_statuses` (S13) i den eksisterende option `merchboard_settings`; ingen separat option. Core `Settings` validerer kun format og kender ikke WooCommerce. Service, validering mod WooCommerce og UI ejes af WooCommerce-modulet. Settings-siden får udvidelsespunktet `merchboard_settings_sections` (action, kaldes efter capability-tjekket; sektionerne tjekker selv capability, har egne formularer og nonces og escaper selv), som Creators-sidens `merchboard_creators_edit_sections`.
- **S2 – capability:** `merchboard_manage_settings`; ingen ny capability. I admin-post-flowet tjekkes capability før nonce, som i `SettingsActions`.
- **S3 – whitelist ved gemning:** alle aktuelt registrerede WooCommerce-statusser (S14), også fra andre plugins, undtagen den faste afvisningsliste `pending`, `failed`, `cancelled`, `refunded`, `checkout-draft` og `trash`. Statusser gemmes som slugs uden `wc-`; dubletter fjernes, og rækkefølgen normaliseres deterministisk, så samme semantiske liste aldrig giver en falsk ændring eller audit.
- **S4 – tom liste:** afvises før audit og option; der skal altid være mindst én gyldig tællende status.
- **S5 – audit:** `settings_updated` med `setting` = `counted_order_statuses`, `previous_value` og `value` som lister (arrays). Audit og option skrives atomisk i det eksisterende transaktionsmønster. Audit-visningen viser flade lister af skalarer som `a, b` (kun for `previous_value` og `value`); indlejrede eller associative arrays vises fortsat som `…`, og al øvrig visning er uændret. Nøglen får labelen "Setting: counted order statuses".
- **S6 – "kun fremadrettet" (ADR-037 pkt. 4):** Ændringen gælder for synkroniseringer efter ændringen – også af eksisterende ordrer, ikke kun nye ordrer. Der sker ingen masse-genberegning og ingen backfill; en ordre vurderes efter den aktuelle liste, næste gang den synkroniseres, og kan så få reversal og lukning eller en ny cyklus med behandlingstidspunktet som `occurred_at` (følger af den tilstandsbaserede synkronisering, ADR-038 pkt. 13). Historiske rækker ændres aldrig. Standardværdien er præcis `['processing', 'completed']`.
- **S7 – statusser, der ikke længere er registreret:** bevares i den gemte liste og vises i UI som "ikke registreret"; de fjernes aldrig stiltiende, så genaktivering af det plugin, der leverer statussen, genopretter adfærden.
- **S8 – afvisningsliste ved læsning:** `CountedOrderStatuses` håndhæver den samme faste afvisningsliste ved læsning som forsvar mod direkte eller manipuleret option-data. WooCommerce-modulet ejer valideringen.
- **S9 – ugyldig eller tom gemt værdi:** er den gemte værdi efter formatvalidering tom eller uden tilladte statusser, falder `CountedOrderStatuses` tilbage til standarden `['processing', 'completed']`. Korrupte option-data kan aldrig gøre alle ordrer ikke-tællende.
- **S10 – gyldige valg ved gemning (præciserer S7):** registrerede statusser minus afvisningslisten plus statusser, der allerede står i den gemte liste, men ikke længere er registreret. De sidste kan bevares eller fravælges, men ikke tilføjes som nye. Ved læsning tæller de, medmindre de står på afvisningslisten.
- **S11 – placering på siden:** sektionen "Sales ledger" står efter dashboard-slug og før "Data on uninstall".
- **S12 – notices:** sektionen viser sine egne notices via egne query-argumenter; `SettingsException` udvides ikke.
- **S13 – nøgle:** præcis `counted_order_statuses`.
- **S14 – registrerede statusser:** kilden er `wc_get_order_statuses()`; dens nøgler har `wc-`-præfiks, mens den gemte værdi og Sales-laget bruger slugs uden. Core validerer kun formatet (små bogstaver, cifre og `-`, som WooCommerce' slugs); WooCommerce-modulet afgør registrering og afvisning.

Uændret: `CountedOrderStatuses` er det eneste sted, hvor en status afgøres som tællende; planneren kender ikke indstillingen (dens API og domænemodel er uændrede); ingen databaseændringer, ingen nye WooCommerce-hooks, ingen backfill eller historisk genberegning, ingen nye dependencies, og HPOS/legacy-arkitekturen er uændret.

### Statusnote 2026-09-30: S14 præciseret (format og længde for status-slugs)
Besluttet af projektejeren efter en skrivebeskyttet gennemgang af WordPress 7.1.2 og WooCommerce 10.3.0. Præciserer S14 (og dermed S3); den oprindelige tekst er bevaret som historik. Alle øvrige S1–S14-regler, herunder afvisningslisten, fallback og "kun fremadrettet", er uændrede.

- **Baggrund:** S14 begrænsede formatet til små bogstaver, cifre og `-` "som WooCommerce' slugs". Det er for snævert: WordPress' `register_post_status()` og `pre_post_status` bruger `sanitize_key()`, som også beholder `_`, og WooCommerce accepterer enhver nøgle i `wc_get_order_statuses()`. En registreret underscore-status blev derfor udeladt uden forklaring, i strid med S3 ("alle aktuelt registrerede statusser"). Store bogstaver kan ikke bruges konsistent: WordPress gør post-statussen til små bogstaver, så en ordre med en sådan status gemmes forskelligt i legacy og HPOS.
- **Format:** en gyldig slug består af `a-z`, `0-9`, `_` og `-` (tegnsættet fra `sanitize_key()`), er ikke tom og starter ikke med `wc-`. Store bogstaver afvises fortsat. Underscores bevares ved lagring, læsning, sammenligning og audit.
- **Registrerede statusser:** `wc_get_order_statuses()` er fortsat kilden. En status regnes kun som registreret, hvis nøglen har præfikset `wc-`; præfikset fjernes, før sluggen valideres og gemmes. Nøgler uden `wc-` tilbydes aldrig (WooCommerce' `set_status()` kan kun sætte statusser, hvis `'wc-' . status` er en nøgle).
- **Længde:** højst 17 tegn uden `wc-`. Både `wp_posts.post_status` (legacy) og `wc_orders.status` (HPOS, WooCommerce 10.3.0 og trunk) er `varchar(20)` og gemmer statussen med `wc-`, så 20 − 3 tegn opfører sig ens i begge lagre.
- **Ikke-understøttede statusser:** registrerede nøgler uden `wc-`, med ugyldigt format eller over længdegrænsen vises særskilt som "Not supported" med årsag. De kan hverken vælges eller tilføjes. Gemte værdier, der er gyldige efter disse regler, bevares.
- **Uændret:** ingen databaseændringer, ingen nye hooks, ingen nye dependencies.

### Statusnote 2026-09-30: ROADMAP trin 6 afsluttet (implementering og runtime-verifikation)
Status, ingen nye beslutninger. Trin 6 er implementeret efter S1–S14 med præciseringen af S14 fra statusnoten 2026-09-30: en gemt status-slug består af `a-z`, `0-9`, `_` og `-` (tegnsættet fra WordPress' `sanitize_key()`), er ikke tom, har intet `wc-`-præfiks og er højst 17 tegn, fordi både `wp_posts.post_status` (legacy) og `wc_orders.status` (HPOS) er `varchar(20)` inkl. `wc-`. Registrerede nøgler kræver `wc-`; store bogstaver afvises; underscore understøttes; registrerede statusser, der ikke kan understøttes, vises med årsag under "Not supported" og kan ikke vælges.

Automatiske tests: PHPUnit 1183, Jest 136/136, integration 223 (MariaDB 10.11.19), `npm run lint` og `git diff --check` grønne. MySQL 8 verificeres i CI efter push.

Runtime-verifikationen er udført i Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) med syntetiske data: 41/41 checks i HPOS og 41/41 i legacy. Verificeret: sektionens placering mellem dashboard-slug og "Data on uninstall", standardvalget `processing` + `completed`, at afviste statusser ikke kan vælges, at understøttede registrerede statusser (også en underscore-status) tilbydes, at ikke-understøttede registreringer (store bogstaver, nøgle uden `wc-`, over 17 tegn) vises med årsag og uden afkrydsning, gemning med præcis én `settings_updated` (lister i `previous_value`/`value`), ingen audit ved samme statusmængde i en anden rækkefølge, afvisning af en tom liste og af ikke-tilladte statusser uden ændringer, afvisning af en forfalsket nonce (403), ingen genberegning eller backfill ved en ændring, og at en ordre vurderes efter den nye liste ved sin næste synkronisering (ny tællende status åbner en cyklus, en fjernet status giver reversal og lukning, usynkroniserede ordrer er uændrede). I legacy er underscore-statussen gemt uændret som `wc-<slug>` i `wp_posts`.

Efterkontrol: Action Scheduler-jobbet `merchboard_reconcile_product` for det slettede testprodukt (job 164, oprettet af produktsletningen) kørte ved sitets normale async-behandling og står som `complete` uden fejl eller retry; handleren fandt ikke produktet og skrev intet, og der var ingen nye plugin- eller WooCommerce-dataændringer. Testens append-only auditspor efterlod 8 nye audit-records; Action Scheduler-historikken indeholder de relevante færdige jobs (`complete`); der er ingen andre ventende eller fejlede `merchboard`-jobs. Alle øvrige testdata (testordrer og ledger-rækker, testprodukt, testbruger, midlertidig mu-plugin til teststatusser) er fjernet, den syntetiske creator er inaktiv igen, og `merchboard_settings` er tilbage i sin oprindelige tilstand. Trin 6 er dermed afsluttet.

### Statusnote 2026-09-30: beslutninger for ROADMAP trin 7 (backfill), D1–D6
Besluttet af projektejeren efter en read-only foranalyse og et beslutningsgrundlag for D1–D6. Præciserer ADR-037 pkt. 5, 6, 9 og 11 og ADR-038 pkt. 9 og 22; den ældre tekst er bevaret som historik. Uændret: planneren og domænemodellen, den tilstandsbaserede synkronisering (pkt. 13), lås og transaktion (pkt. 18), `event_key` (pkt. 17), creator-reglen (B2/B3), "kun fremadrettet" (ADR-037 pkt. 4, S6) og afstemning uden for fase 18 (ADR-037 pkt. 11). Ingen migration, ingen nye WooCommerce-hooks, ingen direkte SQL mod WooCommerce' ordrelager og ingen nye dependencies.

- **D1 – hvad backfill må ændre:** backfill registrerer kun ordrer **uden ledger-historik** (ingen cyklus, `latest_cycle() = 0`). Eksisterende ledger-historik ændres aldrig af backfill; det kontrolleres også under ordrelåsen, så en ordre, som en live-hook registrerer imens, ikke røres. En historisk ordre, der tæller nu, kan få sin første historik (cyklus 1 som brutto plus eksisterende refunds, pkt. 15, med `occurred_at` efter pkt. 19); en historisk ordre, der ikke tæller nu, får ingen rækker. Tidligere statusforløb rekonstrueres ikke, eksisterende cyklusser genberegnes ikke, og backfill er ikke afstemning. Eksplicit genbehandling af fejlmarkerede eller udvalgte ordrer med historik er ikke en del af trin 7.
- **D2 – udvælgelse:** WooCommerce CRUD via `wc_get_orders()` med `type = shop_order`, `return = ids`, `orderby = ID` stigende og `limit`/`offset` (begge datalagre; `field_query` findes kun i HPOS, så der er ingen portabel "id større end"-cursor). Der scannes de tællende statusser (med `wc-`-præfiks, så også gemte, ikke-registrerede statusser matcher); listen tages ved kørslens start, og synkroniseringen afgør pr. ordre, hvis statussen er ændret imens. `trash` er altid udelukket. Ingen `--from`/`--to`. Accepteret begrænsning: slettes en ordre under en kørsel, kan offset-pagineringen springe en senere ordre over; en ny kørsel registrerer den (backfill er idempotent).
- **D3 – dry-run:** læser ordrer og ledger-tilstand og bruger samme planner, men skriver ingen ledger-rækker, tager ingen ordrelås, sætter ingen fejlmarkør, skriver ingen log og intet audit. Resuméet er kun tællinger: scannede ordrer, ordrer der ville blive registreret, oversprungne pr. årsag (har historik, tæller ikke, ingen creator, findes ikke, i gang), rækker pr. type (`sale`, `refund`, `reversal`, `correction`) og fejl pr. kode. Ingen beløb.
- **D4 – synkroniseringens API:** den eksisterende live-kontrakt `SalesSync` er uændret. Backfill har en separat indgang (`SalesBackfillSync`: `backfill()` og den skrivebeskyttede `preview()`), som genbruger samme læsning, lås, transaktion, planner, fejlmarkør og log som den live synkronisering; der er ingen parallel ledger-algoritme.
- **D5 – audit:** én ny action, `sales_backfill_completed`, via `record_system` (actor NULL) med `run_id`, evt. `trigger_user_id` og kun tællinger: scannede, pr. udfald, rækker pr. type og fejl samlet og pr. kode. Ingen ordre-ID'er, ingen beløb og intet audit pr. ledger-række. Skrives kun, når sidste side af en kørsel er behandlet; dry-run og stoppede kørsler skriver den ikke.
- **D6 – CLI og Action Scheduler:** `wp merchboard sales-backfill start` sætter en kørsel i kø i Action Scheduler (hook `merchboard_sales_backfill`, gruppe `merchboard`); kørslen sker side for side med cursoren i jobbets payload. `dry-run` kører inline, fordi den intet skriver; `status` og `resume` findes også. Kun én aktiv kørsel ad gangen (et nyt run og en genoptagelse afvises, mens et backfill-job venter eller kører). Ingen automatisk retry: en fejl i én ordre håndteres af synkroniseringen (rollback, fejlmarkør, log), og kørslen fortsætter; en fejl på en hel side markerer jobbet `failed` med uændret cursor; en systemfejl skriver ikke `sales_backfill_completed`. Ventende backfill-jobs annulleres ved deaktivering og uninstall (kun dette hook; andre Merch Dashboard-jobs røres ikke). Intet admin-UI og ingen ny capability (WP-CLI forudsætter shell-adgang). Kommandoens eneste option er `--batch-size` (1–200, standard 50).
- **Præcisering af D6 (besluttet 2026-09-30 efter runtime-verifikationen):** Action Schedulers egen oprydning sletter jobs med status `canceled`, og et annulleret job, der aldrig har kørt, slettes allerede ved næste oprydning (dets `last_attempt_gmt` er tom). En kørsel, der afbrydes ved deaktivering eller uninstall, garanteres derfor **ikke** at kunne genoptages fra sin cursor. Forskellen er:
  - **Eksplicit genoptagelse af et bevaret `failed` job:** en side, der fejler, efterlader sit job som `failed` med den uændrede cursor (Action Scheduler sletter som standard ikke `failed`-jobs). `wp merchboard sales-backfill resume` sætter netop den payload i kø igen og fortsætter kørslen fra den side.
  - **Genstart forfra, når payloaden er fjernet:** er jobbet (fx et annulleret job efter deaktivering) fjernet af Action Schedulers oprydning, findes cursoren ikke længere. Kørslen startes da forfra med `start`; backfillens idempotens (D1, `event_key`) gør det datasikkert. Findes det annullerede job endnu, kan `resume` bruge det, men det er ingen garanti.
  - Der indføres ingen ny persistent cursor-lagring, og ledger-semantikken ændres ikke for at understøtte genoptagelse. Afgørelsen af, om noget kan genoptages, bygger på Action Schedulers bevarede jobs; sletter oprydningen senere (efter opbevaringsperioden) de fuldførte jobs fra en nyere kørsel, kan et ældre `failed` job igen fremstå som genoptageligt. En genoptagelse er idempotent, men skriver et resumé for den ældre kørsel.

### Statusnote 2026-10-01: ROADMAP trin 7 afsluttet (commit og CI)
Status, ingen nye beslutninger. Trin 7 er implementeret efter D1–D6 med præciseringen af D6 og er committet og pushet som `00fb066`; CI-run `36887796803` er grøn på alle jobs (PHPCS og PHPStan, PHPUnit 1253, Jest 136/136, integration 231 på MySQL 8.0.46, PHP 7.2-syntakstjek). Runtime-verifikationen (2026-09-30, Merch Dashboard Local, WordPress 7.1.2, WooCommerce 10.3.8, syntetiske data) bestod i HPOS og legacy: dry-run uden skrivninger, første kørsel over flere sider, historik uberørt, ikke-tællende og creator-løse ordrer uden rækker, `occurred_at` fra `date_paid` og refundens dato, fejlmarkør og teknisk log ved en ordrefejl, en fejlet side genoptaget fra sin cursor, ét run ad gangen, resumé i audit-loggen, idempotent anden kørsel, annullering ved deaktivering med genstart forfra efter Action Schedulers oprydning og ingen efterladte backfill-jobs (legacy 24/24). De dokumenterede begrænsninger gælder uændret: offset-pagineringen kan springe en ordre over, hvis en ordre slettes under en kørsel; en kørsel afbrudt ved deaktivering eller uninstall garanteres ikke at kunne genoptages efter Action Schedulers oprydning; et ældre `failed` job kan fremstå som genoptageligt, når nyere fuldførte jobs er ryddet op; en side, der kører, når pluginet deaktiveres, kan ikke annulleres.

### Statusnote 2026-10-01: ROADMAP trin 8 afsluttet (runtime-regression)
Status, ingen nye beslutninger. Trin 8 er udført som en målrettet regressionsrunde på commit `00fb066` i Merch Dashboard Local (WordPress 7.1.2, WooCommerce 10.3.8) med syntetiske data, i HPOS og legacy, med projektejerens godkendelse. Alle checks bestod i begge datalagre:

- **Q4-scenarierne fra trin 5 (Q4):** ordre oprettet direkte i `processing`; statusskift og gentagne gemninger uden nye rækker; delvis og fuld refund via `wc_create_refund()` (fuld refund lukker uden 0/0-reversal); creator-snapshot (en senere kobling giver første salg i den åbne cyklus, en afkobling ændrer ikke historikken); sletning af refunds via admin-vejen med præcis én `c-rd`, også med en forudindlæst refund-liste, og sletning uden hook, som konvergerer ved næste gemning (balance = WooCommerce' netto); papirkurv uden ændring, gendannelse og gemning uden ændring, permanent sletning med én reversal og `close`; fejlmarkørens livscyklus (lås-timeout, gentaget fejl med uændret `first_at`, kodeskift til `currency_mismatch`, rydning ved succes, sletning under lås uden efterladt markør) med `lock_timeout` og `currency_mismatch` i den tekniske log (kun ID'er og kode); ingen falske markører.
- **Samspil mellem backfill og live-hooks:** en historisk ordre uden ledger-historik blev registreret via `wp merchboard sales-backfill start` og Action Schedulers egen kørsel (cyklus 1 med `date_paid`, creator fra koblingen, resumé `registered 1`); derefter en live delvis refund (`r:…` ved refundens dato), en ny backfill-kørsel uden ændring (`skipped_history`), sletning af refunden via admin-vejen (én `c-rd` med `refund_deleted`, balancen tilbage til ordrens netto), papirkurv og gendannelse uden ændring og permanent sletning med én reversal og `close`. Tidligere rækker blev aldrig ændret, og der opstod ingen fejlmarkør.
- **Afvigelser (dokumenteret, ingen fejl):** (1) sletning af refunds via admin blev verificeret som WooCommerce' `delete()` efterfulgt af `woocommerce_refund_deleted` – præcis det, `WC_AJAX::delete_refund()` gør – og ikke som en HTTP-AJAX-anmodning, som i trin 5; (2) den forældede refund-cache er en legacy-adfærd; HPOS bestod de samme checks, men har ikke den samme cache-adfærd, så HPOS-kørslen tester reelt ikke cachen.
- **Afgrænsning:** Q4-scriptets uninstall-del (fjernelse af markøren site-wide) blev ikke kørt igen; den er verificeret i trin 5 og hører ikke til trin 8. Den syntetiske testcreator fra trin 5 blev genbrugt (creators kan ikke slettes).
- **Oprydning:** alle syntetiske ordrer, refunds, ledger-rækker og produkter er fjernet (0 ordrer, 0 ledger- og cyklusrækker, 0 fejlmarkører), testcreatoren er inaktiv igen, og HPOS er slået til igen. Bevaret som forventet: append-only audit-records (testens oprettelse og fjernelse af koblinger, statusskift og backfill-resuméer) og Action Schedulers historik over færdige jobs. To ventende `merchboard_reconcile_product`-jobs for de slettede testprodukter er harmløse no-ops (handleren finder ikke produktet og skriver intet).

### Statusnote 2026-10-01: fase 18 afsluttet (ROADMAP trin 9)
Status, ingen nye beslutninger. Fase 18's Done-kriterium (integrationstests for salg, hel og delvis refund, annullering efter `completed` og gentagne hooks) er opfyldt af `tests/Integration/WooCommerce/SalesSynchronizerTest.php` (registrering af en ordre oprettet i tællende status, statusskift med reversal, lukning og ny cyklus, delvis og fuld refund med sletning af en refund og forældet cache, gentagne hooks uden nye rækker) sammen med planner-, repository- og backfill-testene og runtime-verifikationen i trin 5–8 (HPOS og legacy). Backfillens idempotens og genoptagelse efter D6 er dækket af `tests/Integration/WooCommerce/SalesBackfillTest.php` og `tests/Unit/Modules/WooCommerce/Sales/SalesBackfillJobsTest.php`. Dokumentationen er gennemgået for konsistens, i18n-kontrollen gav ingen utilsigtet diff, og den fulde suite er grøn; trin 9's ændringer committes, pushes og CI-verificeres som afslutning.

### Statusnote 2026-10-08: moms pr. ledger-række (ADR-048)
Ledgeren (`merchboard_sales`), dens invariant, nøgler, idempotens og tællende statusser er uændrede. Skrivevejen bærer nu også rækkens faktiske WooCommerce-moms og skriver den i den nye append-only-tabel `merchboard_sales_tax` (`event_key` → moms), i samme transaktion og med samme `CONNECTION_ID()`-vagt som rækken, og kun for rækker, der faktisk indsættes. Ukendt moms skrives ikke. Se ADR-048.

---

# ADR-039: Products og Orders i creator-dashboardet (fase 19)

## Date
2026-10-01

## Status
Accepteret (fase 19, trin 1, før implementering). Besluttet af projektejeren på grundlag af beslutningsoversigten P1–P12. Privacy-beslutningen (P5, P6 og øvrige kundeoplysninger) er bekræftet af virksomheden 2026-10-01: virksomhedsbekræftelse modtaget i projektbeslutningen (navn og rolle er ikke angivet). Besvarer åbent spørgsmål 6 (privacy). Supplerer ADR-007 (`/me`-scope), ADR-011 og ADR-037 (ledgeren som datakilde; pkt. 10 om `item_name`) og ADR-026 (dashboardets CSP, som ikke ændres). Ændrer ikke ADR-038. **Præcisering 2026-10-01 (se nederst):** P7's produktpris og moms. **Statusnote 2026-10-19 (ADR-065):** købs-alerts må vise kundens frivillige brugernavn fra checkout i creatorens overlay, alert-historik og Twitch-chat; aldrig kundens navn eller andre oplysninger fra pkt. 7 (projektejerens beslutning).

## Context
Fase 19 skal give creators `GET /me/products` og `GET /me/orders` og sektionerne Products og Orders (ROADMAP). Done kræver IDOR-tests, og at privacy er bekræftet af virksomheden. Fase 18 har leveret en append-only sales ledger (`merchboard_sales`, `merchboard_sales_cycles`) med et creator-snapshot pr. række og `KEY(creator_id, occurred_at)`. Produktkoblingen er `_merchboard_creator_id` (ADR-030/031). Dashboardets CSP er `img-src 'self' data:` (`ShellController`). API.md fastlægger lister med `page`/`per_page` (max 100) og `X-WP-Total`/`X-WP-TotalPages`, og FRONTEND.md forbyder HTML fra serveren i dashboardet.

**Teknisk begrænsning i ledgeren:** en permanent sletning af en ordre med en åben cyklus skrives som den samme `reversal` (`v:{order_item_id}:{cycle}`) og `close` som en ordre, der ikke længere tæller (`SalesPlanner`, DATABASE.md's event-key-model). En ordre, der allerede var lukket, før den blev slettet, får ingen ny række. Ledgeren kan derfor ikke skelne permanent slettede ordrer fra almindelige reversal/close-forløb.

## Decision
1. **P1 – datakilde for Orders:** sales ledgeren er den eneste kilde til udvælgelse, creator-filtrering og paginering. Creator'en udledes server-side via `CreatorContext`, og filteret på `creator_id` ligger i selve SQL-queryen (ADR-007). Queryen er den samme under HPOS og legacy.
2. **P2 – rækkeenhed, antal og markeringer:** én række pr. ordrelinje, aggregeret over alle ledger-rækker for `order_id` + `order_item_id` på tværs af cyklusser, kun rækker med creator'ens `creator_id`.
   - **Antal** er linjens saldo i ledgeren: summen af rækkernes `quantity` (ADR-037 pkt. 3). Mens ordren har en åben cyklus, svarer den til WooCommerce' nettoantal (ordrelinjen minus refunds); når ordren ikke tæller, er den 0. Et købt bruttoantal vises ikke, fordi det ikke kan udledes entydigt (en genåbnet cyklus starter med det resterende netto).
   - **Refunderet** (`refunded`): linjen har mindst én `refund`-række (`r:{order_item_id}:{refund_id}`) uden en tilhørende `refund_deleted`-korrektion (`c-rd:{order_item_id}:{refund_id}`). `closed_cycle_refund` og `closed_cycle_refund_deleted` påvirker ikke markeringen. Der skelnes ikke mellem hel og delvis refund. Refunds uden ordrelinje står ikke i ledgeren (ADR-037 pkt. 7) og giver ingen markering.
   - **Ikke tællende** (`counted = false`): ordren har ingen åben cyklus i `merchboard_sales_cycles` (lige mange `open`- og `close`-rækker for `order_id`). Markeringen hører til ordren og gælder alle dens linjer. Den angiver ikke årsagen: ledgeren skelner ikke mellem annullering, fuld refund, andre ikke-tællende statusser og permanent sletning; årsagen vises alene via den live status (P4).
   - Begge markeringer kan gælde samtidig. En linje fjernet fra en tællende ordre (`line_removed`) har antal 0 uden markering.
   - Alt udledes af de eksisterende tabeller uden nye ledger-hændelser, uden migration og uden WooCommerce-opslag. Rå hændelser vises ikke i fase 19.
3. **P3 – felter:**
   - **Products:** navn, status, pris, lagerstatus og billede (produkt-ID kun som nøgle).
   - **Orders:** ordrenummer, dato, status, produktnavn og antal (plus markeringen fra P2). Datoen er `occurred_at` for linjens første salgsrække.
   - **Ingen salgsbeløb i fase 19** (hverken pr. linje eller summer). Beløb, valuta pr. aggregering og nøgletal hører til fase 20 (`/me/sales`).
4. **P4 – status og slettede ordrer (hybrid, løsning A):** ledgeren udvælger og paginerer; WooCommerce bruges kun til at berige de viste ordrer med live status og ordrenummer (højst ét ordreopslag pr. ordre på siden).
   - Findes ordren, vises dens WooCommerce-status og ordrenummer (`get_order_number()`).
   - Ligger ordren i papirkurven, vises den med status **"Trashed"**.
   - Findes ordren ikke længere (permanent slettet), vises den med status **"Deleted"**, og ordre-ID'et vises som fallback for ordrenummeret, fordi WooCommerce-ordrenummeret ikke kan hentes.
   - **Slettede ordrer filtreres ikke ud fra ledgeren** (se begrænsningen ovenfor). Der tilføjes **ingen ny ledger-hændelse** i fase 19, og der laves **ingen HPOS- eller legacy-specifik SQL-join** for at skjule slettede ordrer. `X-WP-Total` og `X-WP-TotalPages` beregnes alene fra ledgeren og forbliver korrekte.
5. **P5 – kundens land (privacy, bekræftet af virksomheden 2026-10-01):** kundens land vises **aldrig** i Orders-listen (hverken fakturerings- eller leveringsland).
6. **P6 – produktnavn i Orders (privacy, bekræftet af virksomheden 2026-10-01):** det aktuelle WooCommerce-produktnavn vises, når produktet findes (varianten, når linjen har en, ellers produktet). Er produktet slettet, må det gemte `item_name` fra salgstidspunktet vises (ADR-037 pkt. 10).
7. **Øvrige kundeoplysninger (privacy, bekræftet af virksomheden 2026-10-01):** ingen øvrige kundeidentificerende oplysninger vises i fase 19, herunder navn, e-mail, telefon, adresse, by, postnummer, kundenoter, IP-adresse, betalingsoplysninger og kunde- eller bruger-ID. Svarene indeholder kun felterne fra P3.
8. **P7 – produkter:** kun produkter med status `publish` og `private`, der er koblet til creator'en (kladder, `pending` og `trash` vises ikke). Prisen sendes som strukturerede data (strenge, aldrig floats, plus valuta); variable produkter som min/max-pris. Kun lagerstatus (`instock`, `outofstock`, `onbackorder`), ikke lagerantal. Der sendes ingen HTML, heller ikke fra `get_price_html()`; klienten formatterer.
9. **P8 – produktbilleder:** kun en thumbnail-URL med samme origin som dashboardet; ellers `null`, og klienten viser en pladsholder. Billedet får produktnavnet som `alt`. **Ingen CSP-udvidelse i fase 19** (`img-src 'self' data:` bevares).
10. **P9 – paginering og sortering:** `page` og `per_page` (standard 20, max 100) med `X-WP-Total` og `X-WP-TotalPages`, som API.md fastlægger. Fast sortering: Orders efter datoen fra P3, nyeste først (derefter `order_item_id` faldende); Products efter navn stigende (derefter ID). Ingen filtre og ingen søgning; andre query-parametre ignoreres.
11. **P10 – IDOR:** kun liste-endpoints (`GET /me/products`, `GET /me/orders`). En ordre med linjer fra flere creators viser kun creator'ens egne linjer, filtreret server-side i queryen. Intet `/me/orders/{id}` i fase 19; et senere detalje-endpoint skal svare 404 ved manglende ejerskab (ADR-007).
12. **P11 – WooCommerce inaktiv:** routes og dashboard-sektioner registreres af WooCommerce-modulet (sektionerne via `merchboard_dashboard_sections`). Uden WooCommerce er der hverken routes eller sektioner. Ledger-data bevares.
13. **P12 – caching:** ingen caching i fase 19 (ingen transients, options eller invalidering). Caching hører til fase 20.

## Åbent designpunkt (ikke del af denne ADR's implementeringsscope)
**Ekstra checkoutfelt identificeret med et ID:** virksomheden har åbnet mulighed for et ekstra checkoutfelt, som eventuelt kan vises i stedet for et navn. Det implementeres **ikke** under denne ADR, og ADR-039 lover ingen funktion for det. Uafklaret:
- om feltet er en del af fase 19 eller en senere fase;
- hvordan admin konfigurerer, hvilket checkoutfelt-ID der bruges;
- hvordan feltets værdi læses fra WooCommerce;
- hvilke validerings- og privacy-regler der gælder;
- om feltet må erstatte produktnavnet eller kun være et ekstra felt;
- hvordan feltet håndteres for gamle ordrer, slettede ordrer og manglende værdier.

Feltet kræver en særskilt beslutning (ny ADR eller dateret statusnote) før implementering.

## Alternatives considered
- **Live `wc_get_orders()` som datakilde (P1):** viser også ordrer, der aldrig har talt, tilskriver anderledes end salgsdataene og kræver forskellige queries for HPOS og legacy. Fravalgt.
- **Én række pr. ordre eller pr. ledger-hændelse (P2):** pr. ordre skjuler linjeniveauet; pr. hændelse er en Sales-visning (fase 20). Fravalgt.
- **Beløb i Orders i fase 19 (P3):** giver to steder at forklare omsætning og multi-valuta, før fase 20 har designet det. Udskudt.
- **Slettede ordrer skjult (P4):** via en SQL-join mod WooCommerces ordretabeller (afhænger af datalageret), efter det live opslag (forkerte totaler og ufulde sider) eller via en ny ledger-hændelse (ændrer ADR-038's skrivevej og virker ikke for allerede slettede ordrer). Fravalgt af projektejeren til fordel for løsning A.
- **Kundens land, altid `item_name` eller altid det aktuelle navn uden fallback (P5/P6):** fravalgt af virksomheden.
- **Alle produktstatusser, lagerantal eller `get_price_html()` (P7):** viser upublicerede planer, mere lagerdata end nødvendigt eller HTML i dashboardet. Fravalgt.
- **Udvidet CSP til uploads- eller CDN-host, eller ingen billeder (P8):** en CSP-ændring kræver et security-review; ingen billeder giver en ringere sektion. Fravalgt i fase 19.
- **Detalje-endpoint og filtre/søgning (P9/P10), caching (P12):** ikke nødvendige for fase 19's leverance. Udskudt.

## Reason
Ledgeren giver samme tilskrivning som salgsdataene, én query uafhængig af datalageret, korrekt paginering og creator-filtrering i SQL, så IDOR er udelukket i designet (ADR-007). WooCommerce bruges kun til berigelse af højst én side. Privacy følger virksomhedens bekræftelse og dataminimering: ingen kundedata, og `item_name` kun som fallback. Ingen HTML og ingen CSP-ændring holder dashboardets sikkerhedsmodel uændret.

## Consequences
- **Database:** ingen migration og intet nyt skema; Orders bruger `KEY(creator_id, occurred_at)`. Viser aggregeringen sig langsom på realistisk datamængde, kræver et nyt indeks en særskilt beslutning. Ingen nye options, meta eller jobs; lifecycle og uninstall er uændrede.
- **Backend:** pagineringshjælpere i `RestController` (første liste-route); en read-model for Orders på ledgeren; produktlisten kræver paginering med offset og total (`WooCommerceProductStore::linked_to()` har i dag kun en grænse). Status, ordrenummer og produktnavn læses live for højst `per_page` ordrer pr. side.
- **Frontend:** `client.ts` skal give total-headers videre (i dag returneres kun det validerede body); nye validatorer, typer, tabeller og paginering; statusserne "Trashed" og "Deleted" og ordre-ID'et som fallback skal kunne vises.
- **Ordrer før ledgeren:** kun ordrer, der er registreret i ledgeren, vises; ældre ordrer kræver, at backfillen er kørt (ADR-038, statusnote "ROADMAP trin 7"). Creator-snapshottet betyder, at en senere omkobling af et produkt ikke flytter tidligere ordrelinjer (ADR-037).
- **Slettede ordrer:** creators ser linjer for ordrer, som butikken har slettet, med status "Deleted" og ordre-ID'et i stedet for ordrenummeret.
- **Billeder:** sites med medier på en anden origin (CDN/offload) viser pladsholdere. Det er en dokumenteret begrænsning.
- **Tests:** integrationstests for begge endpoints efter API.md's krav 1–5, inklusive IDOR med en ordre med flere creators. WooCommerce-opslag læses gennem interfaces med fakes, fordi integrationsmiljøet ikke har WooCommerce. Den rigtige adfærd (HPOS og legacy, papirkurv, permanent sletning, slettede produkter, billeder) verificeres i Merch Dashboard Local med projektejerens godkendelse.
- **Dokumentation:** API.md, FRONTEND.md, WOOCOMMERCE.md ("Dashboard-data og privacy"), SECURITY.md, TESTING.md, PROJECT-STATUS.md (åbent spørgsmål 6) og ROADMAP.md opdateres i de relevante trin.

### Præcisering 2026-10-01: P7 – produktpris og moms
Besluttet af projektejeren før implementering. Præciserer P7's "pris"; de øvrige beslutninger i ADR-039 er uændrede.

1. **Aktiv pris:** `GET /me/products` viser den aktive WooCommerce-pris: `get_price()` for simple produkter og de tilsvarende aktive variationspriser for variable produkter. `regular_price` bruges ikke og sendes ikke som særskilt felt.
2. **Ingen momsberegning:** prisen er den gemte aktive pris, som WooCommerce returnerer. `wc_get_price_to_display()`, `wc_get_price_excluding_tax()` og `wc_get_price_including_tax()` kaldes ikke, og variationspriserne læses uden visningsjustering (`get_variation_prices()` uden `$for_display`).
3. **Momsgrundlag:** butikkens egen konfiguration (`woocommerce_prices_include_tax`). API'et beregner og omregner ikke moms.
4. **Prisobjekt:** `{ "min": "<streng>", "max": "<streng>", "currency": "<ISO 4217>", "tax": "store_setting" }`. Feltet `tax` er maskinlæsbart metadata, så klienten ikke antager, at prisen altid er inkl. eller ekskl. moms. Beløb er altid strenge, aldrig floats, og der sendes ingen HTML.
5. **Simple produkter:** den aktive `get_price()` som både `min` og `max`.
6. **Variable produkter:** `min` og `max` af de aktive variationspriser efter samme princip.
7. **Tom pris:** en tom aktiv pris (for et variabelt produkt: ingen aktive variationspriser) giver `price: null`.
8. **UI:** dashboardet beregner ikke moms og viser ingen lokal "inkl. moms"/"ekskl. moms"-etiket, fordi API'et ikke fastlægger grundlaget.
9. **Tests (trin 2 og 6):** aktiv pris frem for `regular_price` (udsalg), simpel pris, variable min/max, tom pris, `tax: "store_setting"`, og at svaret ikke indeholder floats eller HTML.

---

# ADR-040: Sales & statistics fra sales ledgeren (fase 20)

> **Note 2026-10-10:** visningen af salg er ændret til inkl. moms af ADR-053. Definitionerne nedenfor (nettosalg ekskl. moms fra `net_amount`) gælder fortsat for ledgeren og API'ets eksisterende felter.

## Date
2026-10-06

## Status
Accepteret (fase 20, trin 1, før implementering). Besluttet af projektejeren på grundlag af beslutningsgrundlaget for fase 20. Bygger på ADR-011 (ledgeren som grundlag for statistik), ADR-037 (omsætningsgrundlag, fortegn, ingen genberegning, udskudt `merchboard_sale_recorded`), ADR-038 (event-nøgler og `occurred_at`) og ADR-039 (beløb, nøgletal og caching udskudt til fase 20; produktnavn-fallback P6). Overholder ADR-007 (`/me`-scope), ADR-025 (præcist ejerskab ved uninstall) og ADR-032 (administration i wp-admin). Grafvalget står i ADR-041. Revenue split (åbent spørgsmål 5) er fortsat åbent og ikke en del af denne ADR.

## Context
Fase 20 skal give creators salgsstatistik (`/me/sales`, en Sales-sektion og KPI'er på Overview) og administratorer en Sales-visning pr. creator, med caching og målt ydelse (ROADMAP). Ledgeren `merchboard_sales` er append-only med fortegn pr. række (`sale` positiv; `refund` og `reversal` negative; `correction` begge veje), `currency` pr. række, et creator-snapshot pr. række og `occurred_at` som hændelsens tidspunkt i UTC (ADR-038): første salg på betalingsdatoen (ellers oprettelsesdatoen), salg i en senere cyklus, reversal og korrektion på behandlingstidspunktet og refund på refundens dato. Indekset `creator_occurred (creator_id, occurred_at)` dækker filtrering på creator og periode. Brutto købte enheder kan ikke rekonstrueres entydigt (en genåbnet cyklus starter med det resterende netto, ADR-039 P2).

## Decision
1. **Read-model:** én service, `SalesStatistics`, læser alene `merchboard_sales` og bruges af både `/me/sales`, Overview og admin-sektionen. Ingen WooCommerce-forespørgsler til tallene; kun produktnavne slås op (punkt 4).
2. **Ordrer (`orders`):** antal unikke `order_id` med mindst én `sale`-række i den valgte periode (eller i den enkelte delperiode i serien). Refunds, reversals og korrektioner ændrer ikke antallet; en genåbnet ordre tæller kun igen, hvis der er en ny `sale`-række i perioden. Totalens antal tælles over hele perioden (ikke som summen af delperioderne).
3. **Enheder (`units`):** `SUM(quantity)` over alle ledger-hændelser i perioden. Refunds, reversals og korrektioner rammer deres egen `occurred_at` og kan give negative enheder. Brutto købte enheder rekonstrueres ikke.
4. **Pr. produkt:** grupperes på `product_id` (parent); varianter samles under deres produkt, og der er ingen opdeling på variantniveau i fase 20. Navnet er produktets aktuelle navn, når produktet findes, ellers ledgerens `item_name`-snapshot fra produktets seneste række (som ADR-039 P6; snapshottet kan indeholde variantens suffiks).
5. **Hændelsesdatoer:** ledgerens `occurred_at` bruges uændret. En refund flyttes ikke tilbage til salgsdagen; negative værdier i en periode er gyldige. Historiske perioder ændres kun, når ledgeren selv får rækker med en gammel dato (fx backfill eller en senere refund af et gammelt salg).
6. **Tidszone:** perioder fortolkes i sitets tidszone (`wp_timezone()`). Grænserne for dag, uge og måned beregnes i PHP med `DateTimeImmutable` (sommertid håndteres der) og konverteres til UTC-intervaller; SQL bruger ikke `CONVERT_TZ()` (kræver tidszone-tabeller, som ikke er garanteret). Svaret angiver tidszonen.
7. **Perioder:** `from` og `to` er datoer `YYYY-MM-DD` i sitets tidszone, begge inklusive; internt bruges det halvåbne interval `[from 00:00, to + 1 dag 00:00)`. `interval` er `day`, `week` eller `month`; en uge er en ISO-uge (mandag–søndag), en måned en kalendermåned. Første og sidste delperiode kan være delvise for `week` og `month`; `from` og `to` udvides ikke. Standard uden parametre: i dag minus 29 dage til i dag med `day`. Højst 366 delperioder pr. svar og et inputinterval på højst 5 år.
8. **Valuta:** der aggregeres altid pr. `currency`, uden omregning, og der er aldrig en samlet total på tværs af valutaer (bekræfter reglen i WOOCOMMERCE.md). Overview viser ét KPI-sæt pr. valuta.
9. **Beløb og totaler:** `sales` = summen af `sale`-rækker, `adjustments` = summen af alle andre typer, og `net_sales = sales + adjustments`. Beløb sendes som decimalstrenge (API.md's konvention), aldrig floats.
10. **Caching:** WordPress' object cache (`wp_cache_*`), gruppe `merchboard_sales`, med en generation pr. creator. Nøglen indeholder creator, generation, `from`, `to`, `interval` og tidszone; levetid 15 minutter (sikkerhedsnet for dagsskifte, ændret tidszone og omdøbte produkter). Efter en vellykket `SalesRepository::write()` øges generationen for hver `creator_id` blandt de indsatte rækker; det dækker live-synkronisering, backfill og sletning, fordi de alle skriver gennem `write()`. Invalideringen er et internt kald i repository-laget, ingen offentlig hook: `merchboard_sale_recorded` forbliver udskudt (ADR-037 pkt. 11). Ændring af de tællende statusser kræver ingen invalidering, fordi ledgeren ikke genberegnes (ADR-037 pkt. 4). **Ingen transients:** uden persistent object cache gemmes transients i options-tabellen med dynamiske navne, og ADR-025 kræver, at uninstall kun sletter præcise, plugin-ejede navne (prefix-sletning er bevidst fravalgt). Object cache efterlader intet i databasen; uden persistent object cache gælder cachen kun den enkelte request.
11. **`GET /me/sales`:** read-only `/me`-route (kun med WooCommerce, adgang som de øvrige `/me`-routes, creator kun fra `CreatorContext`) med `from`, `to` og `interval` (standard og grænser fra punkt 7). Svaret er et objekt: den anvendte periode (`from`, `to`), `interval`, `timezone` og `currencies` = en liste pr. valuta med `currency`, `totals` (`net_sales`, `sales`, `adjustments`, `units`, `orders`), en tæt `series` (alle delperioder, også tomme med 0, hver med start og slut) og `products` (højst 100, sorteret efter `net_sales`, med `truncated`). Ingen paginering. En periode uden data giver HTTP 200 med `currencies: []`. Ugyldige formater eller intervaller afvises af argumentvalideringen (400 `rest_invalid_param`); `from > to` eller overskredne grænser giver 400 med en fast `merchboard_`-kode, uden at gentage input.
12. **`/me/overview` udgår:** der oprettes intet separat endpoint. Overview bruger `/me/sales` med standardperioden og viser `totals`, så hver KPI kun har én definition. API.md's planlagte `/me/overview` fjernes i fase 20's docs-trin.
13. **Admin Sales:** en server-renderet sektion "Sales" på creatorens redigeringsside (via `merchboard_creators_edit_sections`, som produktkoblingerne i fase 17), kun for `merchboard_manage_creators`, for aktive og inaktive creators. Den bruger samme `SalesStatistics` med creator-ID'et fra den redigerede creator og viser totaler pr. måned og produktopdeling pr. valuta. Intet admin-REST og ingen kundedata. Ingen global admin-salgsoversigt i fase 20.
14. **Terminologi:** API-felterne hedder `net_sales`, `units` og `orders`. UI: "Net sales" / "Nettosalg (ekskl. moms)", "Units" / "Enheder" og "Orders" / "Ordrer", med forklaringen: "Butikkens nettosalg af dine produkter efter rabatter, ekskl. moms, fragt og gebyrer. Det er ikke din afregning." Overviews nuværende KPI-label "Omsætning" ændres til "Nettosalg". Ingen revenue split og ingen afregning i fase 20.
15. **Ydelse:** `/me/sales` benchmarkes uden cache på både MySQL 8.0 og MariaDB 10.11 med målet p95 < 200 ms for selve read-model-operationen, for et år med daglige delperioder og produktaggregering. Repoet dokumenterer ingen forventet produktionsvolumen; benchmark-trinnet definerer derfor et syntetisk datasæt og dokumenterer det som test-fixture, ikke som en forretningsmæssig forudsætning. Et nyt indeks tilføjes kun, hvis målingen viser et reelt behov, og kræver en særskilt beslutning med migration.

## Alternatives considered
- **Ordrer som "tæller nu" (åben cyklus):** en tilstand, ikke en hændelse; kan ikke tidsfæstes til en periode. Fravalgt.
- **Brutto købte enheder:** kan ikke rekonstrueres entydigt fra ledgeren. Fravalgt.
- **Produkt på variantniveau eller snapshot-navn som nøgle:** lange lister og ustabile nøgler. Fravalgt i fase 20.
- **Refunds henført til salgets periode:** ændrer gamle perioder, er sværere at cache og forklare og strider mod ledgerens hændelsesmodel. Fravalgt.
- **UTC-dage eller fast forskydning i SQL:** forkerte dage for brugeren og ved sommertid; `CONVERT_TZ()` kræver tidszone-tabeller. Fravalgt.
- **Omregning eller samlet total på tværs af valutaer:** kræver kurser (en ekstern kilde) og blander valutaer. Fravalgt.
- **Transients:** dynamiske options-navne i strid med ADR-025's præcise uninstall. Fravalgt.
- **Offentlig `merchboard_sale_recorded` til invalidering:** udskudt af ADR-037 pkt. 11; et internt kald er nok. Fravalgt.
- **Separat `/me/overview`:** to definitioner af samme KPI. Fravalgt.
- **Admin-REST eller global admin-oversigt:** ikke i ROADMAP's fase 20-scope; ADR-032-mønstret er server-renderet. Fravalgt.

## Reason
Én read-model på ledgeren giver samme tal i dashboardet, på Overview og i admin, med deterministiske, testbare definitioner, der følger ledgerens hændelsesmodel. Sitets tidszone og inklusive datoer er det, brugeren forventer; grænser beregnet i PHP er sommertid-sikre og databaseuafhængige. Object cache med generationer giver invalidering pr. creator uden ny offentlig API og uden data i databasen.

## Consequences
- **Database:** intet nyt skema og intet nyt indeks nu; `creator_occurred` dækker filtreringen. Aggregeringen slår rækkerne op og grupperer i en midlertidig tabel; et dækkende indeks overvejes kun efter målingen (punkt 15).
- **Caching:** reel gevinst kræver persistent object cache i produktion; ydelsesmålet gælder derfor uden cache.
- **API.md, FRONTEND.md, ADMIN.md, WOOCOMMERCE.md og TESTING.md** opdateres i fase 20's trin; `/me/overview` fjernes, og Overview-KPI'erne omdøbes.
- **Fortsat åbent:** revenue split (åbent spørgsmål 5), produktionens databaseversion (åbent spørgsmål 2), global admin-salgsoversigt og `merchboard_sale_recorded`.

### Statusnote 2026-10-07: indholdet af admin Sales (ROADMAP trin 7)
Besluttet af projektejeren 2026-10-07 før implementeringen af trin 7. Præciserer pkt. 13; teksten ovenfor er bevaret som historik. Admin-sektionen "Sales" viser **standardperioden fra pkt. 7** (30 kalenderdage inklusive i dag, `day`, sitets tidszone) med nettosalg, enheder og ordrer pr. valuta og den daglige serie som tabel. **Ingen totaler pr. måned og ingen produktopdeling** i trin 7; begge kan tages op senere som en særskilt beslutning. Alt øvrige i pkt. 13 gælder uændret: server-renderet via `merchboard_creators_edit_sections`, kun `merchboard_manage_creators`, aktive og inaktive creators, creator-ID'et fra den redigerede creator, intet admin-REST og ingen kundedata. Sektionen kalder samme `SalesReports`-service (i produktion `CachedSalesReports`) som `GET /me/sales` uden HTTP, så definitionerne (pkt. 2–9), cache-posten og invalideringen (pkt. 10) er de samme som i creator-dashboardet.

---

# ADR-041: Grafer i dashboardet uden tredjeparts-bibliotek (fase 20)

## Date
2026-10-06

## Status
Accepteret (fase 20, trin 1, før implementering). Besluttet af projektejeren. ROADMAP kræver, at valget af grafbibliotek dokumenteres i en ADR. Supplerer ADR-010 (eget designsystem), ADR-004 og ADR-016 (ingen unødvendige afhængigheder og ingen eksterne services) og ADR-026 (dashboardets CSP). Bruges af ADR-040.

## Context
Fase 20 skal vise salg over tid og pr. produkt, og grafer skal være tilgængelige med et tabel-alternativ (ROADMAP's Done-kriterium). FRONTEND.md stillede krav om lille bundle, tilgængelighed og tree-shaking med Chart.js eller en letvægts-SVG-løsning som kandidater. Dashboard-bundlen (`build/dashboard.js`) er i dag cirka 31 KB minificeret (cirka 9 KB gzip) og har ingen runtime-afhængigheder ud over WordPress' egne externals. Shellens CSP tillader kun egne scripts med nonce (`script-src 'self' 'nonce-…'`); en CDN er udelukket (ADR-016).

## Decision
1. **Intet tredjeparts grafbibliotek:** dashboardet bruger egne, små SVG-visualiseringer (fx søjler for nettosalg og enheder pr. periode), skrevet som React-komponenter i det eksisterende designsystem.
2. **Tabel altid:** hver visualisering har en semantisk tabel med de samme tal som data- og tilgængeligheds-alternativ. SVG'en har en tekstlig beskrivelse (`role="img"` med label); tabellen er den primære kilde for skærmlæsere.
3. **Ingen CDN og ingen ny runtime-afhængighed:** intet nyt npm-runtime-bibliotek; alt bygges ind i den eksisterende bundle.
4. **CSP uændret:** SVG og React kræver ingen ændring af CSP'en.
5. **Test:** visualiseringerne er DOM/SVG, der kan testes deterministisk i Jest.

## Alternatives considered
- **Chart.js:** fravalgt. Det ville gøre bundlen flere gange større end hele det nuværende dashboard, tilføje en unødvendig afhængighed med egen vedligeholdelse, og canvas er ikke tilgængeligt, så et tabel-alternativ kræves alligevel. Den begrænsede visualisering (få serier, ingen avanceret interaktion) kan dækkes af projektets eget React-designsystem.
- **Kun tabeller:** opfylder tilgængeligheden, men giver intet overblik over udviklingen. Fravalgt; tabellen beholdes som alternativ.
- **Andre biblioteker (fx D3- eller React-chart-biblioteker):** samme afhængigheds- og størrelsesindvending. Fravalgt.

## Reason
Lille bundle, ingen nye afhængigheder, uændret CSP og fuld tilgængelighed via tabellen, med visualiseringer, der kan testes deterministisk.

## Consequences
- Avancerede interaktioner (zoom, tooltips med animation, mange serier) kræver en ny vurdering og en ny ADR, hvis behovet opstår.
- FRONTEND.md's afsnit om grafer opdateres i fase 20's docs-trin.

---

# ADR-042: Branding – globalt admin-styret logo og login-branding i Merch Dashboard-kontekst (fase 21)

## Date
2026-10-07

## Status
Accepteret (fase 21, trin 2, før implementering). Besluttet af projektejeren efter arkitekturafklaringen (trin 1) og login-undersøgelsen (trin 2), se [reports/2026-10-07-fase-21-branding-themes.md](reports/2026-10-07-fase-21-branding-themes.md) afsnit B, F, G og K. Bekræfter SECURITY.md's regel om SVG-upload. Supplerer ADR-006 (WordPress-authentication) og ADR-026 (dashboard-indgang og login-redirect) uden at ændre dem. Bruges af ADR-043. **Statusnote 2026-11-09:** pkt. 5, 8, 10, 11 og 13 er afløst af ADR-103 (egen login-skærm på `wp-login.php` for login, glemt adgangskode, ny adgangskode og logget ud; flere logoer, favicon og app-ikon).

## Context
Dashboard-headeren viser i dag kun sitenavnet som tekst, og pluginet rører ikke `wp-login.php`'s udseende. Repoet har ingen logo-assets. Fase 21 skal give Merch Dashboard et logo i headeren og en brandet login-oplevelse.

Login-undersøgelsen læste WordPress 7.1.2's kildekode (repoets dev-dependency `vendor/roots/wordpress-no-content`) og fandt:
- `wp_login_form()` poster altid til `wp-login.php`.
- `login_redirect`, testcookie, secure cookie, fejlvisning, sessionsudløb og admin-e-mail-bekræftelse findes kun i `wp-login.php`, ikke i `wp_signon()`.
- WordPress' login har ingen CSRF-nonce.
- Brute-force-beskyttelse og 2FA ligger hos plugins og hosting (SECURITY.md), ofte som regler på URL'en `/wp-login.php`.
- Logget ud sendes man fra enhver dashboard-URL allerede til `wp_login_url( <dashboard-URL> )` (`ShellController`).
- `DashboardRoute::dashboard_url_for()` validerer en dashboard-URL på samme site.

## Decision

**Logo**

1. **Ét globalt logo**, ikke pr. creator. Det gemmes som attachment-ID i `merchboard_settings['logo_attachment_id']` (heltal ≥ 0; 0 = intet logo). `Settings::sanitize()` gør ugyldige værdier til 0. Ingen URL og ingen kopi af filen gemmes.
2. **Administration:** en sektion "Branding" på Merch Dashboard → Settings med egen formular, nonce og `admin-post`-action (samme mønster som dashboard-slug'en, ADR-026).
   - Kræver capability `merchboard_manage_settings`. Ingen nye capabilities.
   - Ændringer går kun gennem `SettingsService`: `settings_updated`-audit (`setting`, gamle og nye attachment-ID'er) og option i én transaktion.
   - Logoet vælges i WordPress' Media Library (`wp_enqueue_media()` og en lille vanilla JS-fil uden build, som `assets/js/creator-user-search.js`).
   - "Remove logo" sætter værdien til 0 (fallback). Uden JS kan logoet fjernes, men ikke vælges.
3. **Validering ved gem** (server-side; klienten stoles ikke på):
   - attachmentet findes (`post_type = attachment`);
   - MIME-typen er `image/png`, `image/webp` eller `image/jpeg`;
   - dimensionerne fra `wp_get_attachment_metadata()` holder sig inden for grænserne: højde mindst 64 px, største side højst 2000 px, forhold mellem 1:1 og 6:1;
   - URL'en har samme origin som sitet.

   Ellers afvises valget med en notice, og intet gemmes.
4. **Ingen SVG-upload** (bekræfter SECURITY.md: XSS-risiko; en sanitizer ville kræve en runtime-dependency, jf. ADR-004). **Default-logoet er en first-party SVG** i `assets/brand/`, versioneret og reviewet i repoet:
   - ingen `<script>`, event-attributter, `<foreignObject>`, eksterne referencer eller indlejrede fonte;
   - vises kun som `<img>` og som CSS-`background-image`, hvor scripts ikke kører;
   - designes, så det er læseligt på både lys og mørk baggrund.
5. **Én uploadet variant er tilstrækkelig.**
   - **Begrundelse:** et logo med mørkt motiv på transparent baggrund forsvinder på mørke flader, og et lyst forsvinder på lyse. Det løses uden en ekstra variant ved altid at vise det uploadede logo på en lys **logo-plade** (`--merchboard-logo-plate`, padding og radius) på mørke temaer og på mørk login.
   - **Krav til admin:** logoet skal være læseligt på lys baggrund (vises som hjælpetekst i Settings).
   - En separat mørk variant tilføjes ikke. Den kræver en ny beslutning, hvis pladen viser sig utilstrækkelig.
   - Logoer er undtaget fra WCAG's kontrastkrav (SC 1.4.3/1.4.11), men pladen sikrer læselighed.
6. **Fælles opløsning:** én service løser logoet til `{ url, width, height, alt }` og bruges af både dashboard-headeren og login.
   - Den genvaliderer ved hver læsning, fordi attachmentet kan være slettet eller ændret.
   - Fallback-kæde: admin-logo → default-SVG → sitenavnet som tekst.
   - `alt` er sitenavnet, fordi logoet erstatter navnet.
   - Dashboardet får logoet som bootstrap-feltet `logo`. Det er sitekonfiguration og ikke creator-data, i tråd med FRONTEND.md's bootstrap-regel. Klienten validerer det som en URL med samme origin.
7. **Same-origin:** dashboardets CSP (`img-src 'self' data:`, ADR-026) ændres ikke. Ligger mediefilerne på en anden origin (CDN eller offload), bruges default-logoet, som for produktbilleder (ADR-039 P8).

**Login**

8. **WordPress' `wp-login.php` brandes kun i Merch Dashboard-kontekst.** Resten af sitets login er uændret. En anmodning er i Merch Dashboard-kontekst, når alle tre betingelser er opfyldt:
   1. **Login-skærmen:** WordPress har afgjort, at handlingen er `login` (også standardhandlingen uden `action`). Det konstateres passivt med actionen `login_form_login`, som WordPress kun udløser for netop den handling. Observatøren sætter kun et internt flag og giver aldrig output, redirect, `exit` eller ændring af request eller credentials. Det er ikke en overtagelse af `login_form_*`.
   2. **Ikke interim login:** `interim-login` er ikke sat (wp-admin's modal ved sessionsudløb).
   3. **Dashboard-mål:** `$_REQUEST['redirect_to']` er en string, og efter `wp_unslash()` giver `DashboardRoute::dashboard_url_for()` en værdi (dvs. `wp_validate_redirect()`, samme host, `http(s)`, ingen `..`, `\` eller `@`, og en dashboard-sti).

   Konteksten dækker første visning efter dashboardets redirect, mislykkede forsøg (WordPress bevarer `redirect_to` som skjult felt), udløbet session og sprogskift. Den dækker ikke glemt adgangskode, reset, registrering, `checkemail`, `confirm_admin_email`, `postpass`, `confirmaction`, interim login eller login uden en dashboard-`redirect_to` (fx administratorer og WooCommerce' "Min konto").
9. **`redirect_to` bruges kun som betingelse** (ja/nej), aldrig som output. Der indføres ingen ny redirect-mekanisme. Redirect efter login er uændret: WordPress' `login_redirect` og `wp_safe_redirect()` samt `LoginRedirect` for rene creators (ADR-026).
10. **Hooks i konteksten (kun præsentation):**
    - `login_enqueue_scripts`: en statisk CSS-fil uden build, afhængig af WordPress' `login`-style, så den indlæses efter den. Logo-URL'en tilføjes via `wp_add_inline_style()` og escapes til CSS-kontekst; er den ugyldig, udelades reglen.
    - `login_body_class`: klassen `merchboard-login`, som scoper al CSS.
    - `login_headerurl`: `home_url( '/' )`.
    - `login_headertext`: sitenavnet.

    Ingen JavaScript, ingen React-bundle, ingen afhængighed af WooCommerce (registreres uden for WooCommerce-modulet).
11. **Merch Dashboard må ikke:**
    - oprette en separat login-route eller egen login-formular;
    - håndtere credentials;
    - kalde `wp_signon()` som eget credential-flow;
    - ændre `login_url`, `lostpassword_url` eller `logout_url`;
    - overtage `login_form_*` eller `login_init`;
    - ændre login-designet uden for konteksten.

    WordPress' egne cookies og sessions, testcookie, login-hooks, fejlvisning, CAPTCHA- og 2FA-integration, logout, glemt adgangskode og reset samt redirects bruges uændret.
12. **Farver følger systemet:** `@media (prefers-color-scheme: dark)` giver en mørk login (værdier fra Dark Black, ADR-043); ellers lys (Light).
    - Ingen relation til brugerens dashboard-tema, som ikke er kendt før login.
    - Ingen localStorage, cookie, user meta eller JavaScript.
    - **Fallback:** kan et element i WordPress' login-markup ikke styles sikkert mørkt, bevarer det WordPress' lyse standardudseende. Kan login som helhed ikke styles sikkert mørkt, bruges kun den lyse udgave. Der indføres aldrig JS for at løse det.
13. **Glemt adgangskode, reset og øvrige handlinger** vises i WordPress' standarddesign (accepteret begrænsning).
14. **WordPress-versioner:** CSS'en er bundet til WordPress' login-markup (fx `body.login`, `#login h1 a`, `#loginform`, `.button-primary`, `#nav`, `#backtoblog`) og verificeres ved runtime pr. WordPress-version (LocalWP: 7.1.3). En markup-ændring kan give visuelle, men ikke funktionelle, regressioner.

## Alternatives considered
- **A1 – egen login-side med `wp_signon()`:** fravalgt.
  - Et nyt credential-endpoint, som hosting- og WAF-regler og "skjul login"-plugins på `/wp-login.php` ikke beskytter (SECURITY.md lægger brute-force-beskyttelse der).
  - `login_init`, `login_form_login`, `login_form` og `login_redirect` kører ikke. Captcha-plugins, der viser feltet via `login_form` og tjekker i `authenticate`, ville afvise alle logins. 2FA- og SSO-plugins forventer `wp-login.php`.
  - Testcookie, secure cookie, fejlbeskeder uden brugeroptælling, sessionsudløb og admin-e-mail-bekræftelse skulle genopfindes.
  - I praksis et eget authentication-flow, i strid med ADR-006.
- **A2 – egen side med `wp_login_form()`:** fravalgt.
  - Formularen poster til `wp-login.php`, så fejl, captcha, 2FA, lockout-beskeder og glemt adgangskode alligevel ender der. Den egne side er kun brandet ved første visning.
  - At sende brugeren tilbage via `wp_login_failed` virker ikke ved tomme felter og skjuler pluginbeskeder.
  - Formularen udløser ikke `login_form` og har ingen testcookie.
  - En ekstra formularflade med færre garantier og en ny offentlig route.
- **C – global branding af `wp-login.php`:** fravalgt. Ændrer login for alle sitets brugere, og det er ikke nødvendigt for Merch Dashboard.
- **Pæn login-adresse (`/<slug>/login/`) som alias:** fravalgt. Giver intet ud over dashboard-URL'en og reserverer et sektionsnavn.
- **To logo-uploads (lys og mørk):** fravalgt nu. Logo-pladen løser læseligheden med én upload.
- **Gemme URL'en eller kopiere filen ind i pluginet:** fravalgt. Kan ikke valideres, kan blive forældet og kræver ejerskab af filer.
- **SVG-upload med sanitizer:** fravalgt (ADR-004, SECURITY.md).
- **Udvidet CSP for medier på en anden origin:** fravalgt uden security-review.

## Reason
Kun præsentationen ændres. Authentication, redirects og alle sikkerhedsmekanismer forbliver WordPress' egne og plugin-kompatible, og brandingen rammer kun Merch Dashboards egne login-anmodninger. Ét logo med fast fallback og en plade holder modellen enkel.

## Security
- **CSRF:** WordPress' login har ingen nonce, og det ændres ikke. Brandingen udfører ingen handlinger. Admin-formularen har capability og nonce, ligesom de øvrige settings.
- **Open redirect:** uændret, fordi WordPress og `LoginRedirect` står for redirect. En manipuleret `redirect_to` til en dashboard-URL kan kun slå vores egen branding til.
- **Brute force, CAPTCHA og 2FA:** uændret; plugins og hosting virker som før.
- **Output:** logo-URL'en kommer kun fra den validerede service og escapes til CSS-kontekst. `login_headerurl` og `login_headertext` er sitets egne værdier.
- **Upload:** kun raster; ingen SVG fra admins.
- **CSP:** uændret. `wp-login.php` har ingen CSP fra pluginet, og der tilføjes ingen.

## Accessibility
- WordPress' login-formular (labels, `autocomplete`, fejlboks) bevares og virker med tastatur alene og uden JavaScript.
- Pluginets CSS skal overholde ADR-043's krav: tekst ≥ 4,5:1; UI, fokus og væsentlig grafik ≥ 3:1; synlig fokus; respekt for `prefers-reduced-motion`.
- `login_headertext` giver logo-linket et tilgængeligt navn.
- Admin-sektionen: knapper med labels, tastaturbetjening og Media Library som WordPress' egen.

## Migration/data implications
- Ingen migration og ingen schemaændring: én ny nøgle i den eksisterende `merchboard_settings`.
- Uninstall uændret: optionen slettes allerede ved opt-in (ADR-025).
- Attachmentet ejes af Media Library og slettes aldrig af pluginet.

## Consequences
- Settings-siden får en Branding-sektion. ADMIN.md og SECURITY.md opdateres i implementeringstrinene.
- Logo-servicen bruges af både dashboard og login.
- Login-CSS skal gen-verificeres ved nye WordPress-versioner.
- Glemt adgangskode og reset forbliver standard. En senere ændring kræver en ny beslutning.
- Brand-font er ikke en del af ADR'en (ROADMAP "Senere").

## Related
ADR-004, ADR-006, ADR-016, ADR-025, ADR-026, ADR-039 (P8), ADR-043; SECURITY.md; FRONTEND.md (bootstrap-data); fase 21-rapporten.

### Præcisering 2026-10-08: implementering (fase 21, trin 6)
Beslutningerne er uændrede. Implementeringen præciserer fire detaljer:

- **Alt-tekst (pkt. 6):** default-logoet er et grafisk mærke uden tekst (`assets/brand/logo.svg`).
  - I dashboard-headeren står det derfor ved siden af sitenavnet som tekst og har `alt=""`, så alt-teksten aldrig beskriver noget, billedet ikke viser.
  - Et admin-logo erstatter sitenavnet og har sitenavnet som `alt`, som besluttet.
  - Bootstrap-feltet `logo` er `{ url, width, height, alt, custom }` eller `null` (sitenavnet som tekst).
- **Synlighed (pkt. 3):** attachmentet skal være offentligt, dvs. `get_post_status()` giver `publish` (uvedhæftet eller vedhæftet et publiceret indlæg). Papirkurv og medier på private indlæg eller kladder afvises. Filendelsen skal give samme MIME-type som den gemte.
- **Logo-plade (pkt. 5):** pladen bruges på alle mørke temaer, både til admin-logoet og default-logoet. Default-logoet har sin egen mørke baggrundsflade og er læseligt på pladen og på Light.
- **Login-konteksten (pkt. 8):** `wp-login.php` i WordPress 7.1.2 (repoets dev-dependency) har den forventede markup (`#login`, `.wp-login-logo`, `#nav`, `#backtoblog`). Stylesheetet er scopet til `body.merchboard-login` og indlæses først efter WordPress' `login`-style. Runtime-verifikation i Merch Dashboard Local (WordPress 7.1.3) og i en browser mangler.

---

# ADR-043: Dashboard-temaer – seks temaer på semantiske tokens med `data-theme` (fase 21)

## Date
2026-10-07

## Status
Accepteret (fase 21, trin 2, før implementering). Besluttet af projektejeren. Supplerer ADR-010 (eget design system med CSS custom properties) og ADR-041 (graf og negative værdier). Persistens: ADR-044. Login-farver: ADR-042. **Statusnote 2026-12-26:** temaerne (pkt. om seks temaer og accentfarverne) er erstattet af ADR-154 (Lys og Mørk i CCMerch.dk's farver).

## Context
Dashboardet har allerede CSS custom properties (`_tokens.scss`, 149 anvendelser), men tokens sidder på `.merchboard-app`.
- Komponenter bruger rå palette-trin 13 steder, og 5 farver er hardcodet.
- `body`-baggrunden ligger uden for tokens, og no-access- og unavailable-skabelonerne har egne farver.
- Input-kanten har kontrast cirka 1,48:1 (krav ≥ 3:1).

Målt i trin 2 med trin 1's paletter er afstanden mellem accent og danger:

| Tema | ΔE (OKLab) |
| --- | --- |
| Light | 34,6 |
| Dark Black | 18,6 |
| Dark Green | 20,9 |
| Dark Blue | 20,5 |
| Dark Red | **8,5** |
| Dark Pink | **7,7** |

Dark Red og Dark Pink ville altså lade accent og danger ligne hinanden.

## Decision
1. **Seks temaer, lukket sæt:** `light`, `dark-black`, `dark-green`, `dark-blue`, `dark-red`, `dark-pink`. Et nyt tema kræver en ny beslutning.
2. **Ét token- og stylesheet-system:** tokens defineres på dokumentets rod (`:root`/`html` i shellen, så `body` er med).
   - Light er standardværdierne. De mørke temaer overstyrer via `[data-theme="…"]` i samme stylesheet i den eksisterende bundle.
   - Ingen separate stylesheets pr. tema, ingen runtime-dependency, intet JS-temabibliotek, ingen eksterne fonte, CDN'er eller services. Systemfonte bevares.
3. **Rækkefølge:**
   1. brugerens eksplicitte valg (serverrenderet `data-theme`, ADR-044) vinder altid;
   2. uden valg bestemmer `prefers-color-scheme` (mørk → Dark Black, ellers Light);
   3. uden systempræference: Light.

   Det løses i CSS uden JS.
4. **Semantiske tokens:** komponenter bruger kun semantiske tokens (præfiks `--merchboard-`). Rå paletter må kun findes i token-filen. Rollerne er:
   - flader og tekst: `bg`, `surface`, `surface-muted`, `border` (dekorativ), `border-strong` (UI-afgrænsning ≥ 3:1), `text`, `text-muted`;
   - accent: `primary`, `primary-hover`, `on-primary`, `link`, `nav-active-bg`, `nav-hover-bg`;
   - stabile roller: `focus`, `success`, `warning`, `danger`, `info`, deres `-bg`, `on-danger`, `negative`;
   - komponenter: `toast-bg`, `toast-text`, `skeleton`, `chart-bar`, `chart-bar-negative`, `chart-baseline`, `shadow-sm`, `shadow`, `logo-plate`.

   De 13 rå referencer, de 5 hardcodede farver, `body`-baggrunden og no-access/unavailable-skabelonerne flyttes på tokens. Input-kanten rettes til ≥ 3:1.
5. **Accent må variere** mellem temaer (`primary`, `link`, navigation og `on-primary`).
6. **Stabile semantiske roller:** success, warning, danger, negative værdier og fokus har samme betydning og nuance-familie i alle temaer (danger rød, success grøn, warning gul/rav).
   - Kun lyshed og mætning tilpasses lys/mørk for kontrast.
   - De afledes aldrig af temaets accent, og `--merchboard-focus` er en egen rolle.
7. **Accent ≠ danger og negative:** i hvert tema skal accenten kunne skelnes tydeligt fra `danger` og `negative`.
   - **Mål:** OKLab ΔE ≥ 15, valideres ved implementering.
   - Dark Red og Dark Pink må ikke genbruge danger- eller negativ-farven som primary eller accent. Deres identitet bæres af tonede baggrunde og flader og en accent, der holdes væk fra danger. **Trin 1's udkast til Dark Red og Dark Pink opfylder ikke kravet og skal revideres.**
   - Danger og fejl bæres aldrig af farve alene (tekst eller ikon, fx "Error:"-præfiks).
8. **Negative værdier:** vises fortsat ved placering under baselinen, minustegn og tabellen (ADR-041). Farven (`chart-bar-negative`/`negative`) er sekundær og følger punkt 6–7.
9. **Paletter:** trin 1's paletter (rapportens afsnit E) er designudkast og udgangspunkt, ikke verificerede værdier. Endelige værdier fastlægges og kontrastvalideres i implementeringstrinene.
10. **Gælder kun creator-dashboardet** (shellen). wp-admin og admin-sektionerne temes ikke. Login følger systemet (ADR-042) og genbruger Light- og Dark Black-værdierne.
11. **Temaskift** sker uden animation.

## Alternatives considered
- **Et stylesheet pr. tema:** flere filer, dobbelt vedligehold og risiko for blink. Fravalgt.
- **Tokens fortsat på `.merchboard-app`:** `body` og skabeloner uden for appen ville ikke følge temaet. Fravalgt.
- **Accent afledt automatisk (fx `color-mix`):** uforudsigelig kontrast. Fravalgt.
- **Fri farvevælger eller admin-styret primærfarve** (ADMIN.md's oprindelige "primærfarve"): kan ikke kontrastgaranteres. Ikke en del af fase 21.
- **Danger farvet efter tema:** bryder rollernes stabilitet. Fravalgt.

## Reason
Én tokenstruktur gør temaer til ren data, giver forudsigelig kontrast og kræver hverken JS eller nye afhængigheder. Stabile semantiske roller sikrer, at fejl og negative tal betyder det samme i alle temaer.

## Security
- Temaet er en attributværdi fra en lukket allowlist (ADR-044). Den bruges aldrig som CSS-tekst, klassenavn fra input eller filnavn.
- Ingen eksterne ressourcer og ingen CSP-ændring.

## Accessibility
Krav i alle seks temaer og på login:
- normal tekst ≥ 4,5:1 (stor tekst ≥ 3:1);
- UI-komponenters afgrænsning, fokusindikator og væsentlig grafik ≥ 3:1 (WCAG 2.1 SC 1.4.3/1.4.11);
- synlig tastaturfokus;
- ingen information kun via farve;
- `prefers-reduced-motion` respekteres;
- temavælgeren er tastaturbetjent med korrekt label (ADR-044).

Input-kantens cirka 1,48:1 løses i token-refaktoreringen. **Kontrasten er ikke verificeret endnu.** Den valideres under implementering og runtime-verifikation og erklæres først opfyldt der.

## Migration/data implications
Ingen. Ren CSS i den eksisterende bundle. Valget lagres efter ADR-044.

## Consequences
- FRONTEND.md's design-system-afsnit ("tokens på `.merchboard-app`") opdateres, når token-refaktoreringen implementeres.
- Kontrasttests eller -checks pr. tema er en del af implementeringen.
- Jest dækker ikke CSS, så visuel kontrol er en del af runtime-verifikationen.

## Related
ADR-010, ADR-041, ADR-042, ADR-044; FRONTEND.md; fase 21-rapporten (afsnit C, E og H).

### Præcisering 2026-10-08: implementering (fase 21, trin 3–4 og 6)
Beslutningerne er uændrede. De faktiske tokennavne og værdier:

- **Tokennavne (pkt. 4):** implementeret som `selected-bg`/`selected-text` (aktiv navigation; ADR'ens `nav-active-bg`), `hover-bg` (`nav-hover-bg`), `inverse-surface`/`on-inverse` (toast; `toast-bg`/`toast-text`) og `chart-series`/`chart-negative`/`chart-baseline` (`chart-bar`/`chart-bar-negative`).
- **Ekstra roller:** `text-subtle`, `focus-on-inverse`, `control-bg`, `control-border` og (trin 6) `logo-plate`. Listen står i FRONTEND.md (Tokens og Temaer).
- **Placering:** Light på `:root`; de fem mørke temaer som SCSS-mixins, der overstyrer alle farvetokens, med en fælles mixin for de stabile mørke roller og `color-scheme`.
- **Dark Red og Dark Pink (pkt. 7):** accenterne er `#e9c6c8` og `#ebbbe0` (ΔE 19,4 og 18,7 fra den mørke danger `#f87171`). Trin 1-udkastene er afvist og beskyttet af en regressionstest.
- **Light-ændringer (trin 3):**
  - kontrolkant og grafbaseline 3,63:1;
  - negative søjler som selvstændig neutral rolle (`#64748b`);
  - fokus på toast 8,96:1.
- **Verifikation:** statisk på token-niveau (`DesignTokensTest`). Visuel browser-verifikation er ikke udført.

---

# ADR-044: Theme-persistence – user meta og `PATCH /me/preferences` (fase 21)

## Date
2026-10-07

## Status
Accepteret (fase 21, trin 2, før implementering). Besluttet af projektejeren. Supplerer ADR-007 (`/me`-scope), ADR-008 (REST) og ADR-025 (præcis oprydning ved opt-in-uninstall). Bruges af ADR-043.

## Context
Temaet (ADR-043) er en personlig UI-præference. Dashboardets ESLint forbyder `localStorage`, `sessionStorage`, `indexedDB` og `document.cookie`. Shellen renderes server-side for den indloggede bruger, så præferencen kan sættes, før CSS'en tolkes. Bootstrap-data må ikke indeholde creator-data (FRONTEND.md).

## Decision
1. **Lagring:** user meta `merchboard_dashboard_theme` på den autentificerede WordPress-bruger, ikke på creator-recorden.
   - Præferencen tilhører login-kontoen, i tråd med adskillelsen mellem login og forretningsenhed (ADR-005/ADR-020).
   - Gyldige værdier er præcis de seks temaer fra ADR-043. Ingen værdi betyder "intet eksplicit valg" (systemstandard).
2. **Læsning og ingen blink:** `ShellController` læser værdien for den aktuelle bruger og validerer den mod allowlisten.
   - Kun ved en gyldig værdi sætter `shell.php` `data-theme` på `<html>`, før stylesheetet indlæses. En ugyldig gemt værdi behandles som manglende og repareres ikke automatisk.
   - Der tilføjes intet bootstrap-felt. Klienten læser det aktuelle valg fra den serverrenderede attribut og validerer mod de seks værdier, så bootstrap-reglen er uændret.
3. **Skrivning:** `PATCH /merchboard/v1/me/preferences` med JSON-body `{ "theme": "<en af de seks>" | null }`.
   - Adgang som de øvrige `/me`-routes: `CreatorContext`, cookie og `X-WP-Nonce`; 401 udlogget, 403 uden adgang.
   - Der skrives kun for `get_current_user_id()`; ID'er i body eller query ignoreres (ADR-007).
   - Schemaet har `theme` som enum. Enhver anden værdi afvises med 400 (`rest_invalid_param`), og intet gemmes. Ukendte felter ignoreres som ved `PATCH /me/profile`.
   - `null` sletter metaen (tilbage til systemstandarden).
   - Svaret er `{ "theme": <værdi> | null }`. Efter succes sætter eller fjerner klienten `data-theme` på `<html>`.
4. **Eksplicit valg vinder altid** over systemets præference (ADR-043). Der gemmes ingen "auto"-værdi; tilbage til systemet = `null`.
5. **Ingen** localStorage, sessionStorage, IndexedDB eller cookie (ESLint-reglen bevares). Ingen audit: en personlig UI-præference uden sikkerheds- eller forretningsbetydning. Ingen caching.
6. **Rækkevidde:** kun creator-dashboardet. wp-admin og login påvirkes ikke (login følger systemet, ADR-042). En administrator, der også er creator, bruger samme præference i dashboardet.
7. **Uninstall:** nøglen tilføjes den præcise oprydning i `Uninstaller` (`delete_metadata( 'user', 0, 'merchboard_dashboard_theme', '', true )`). Den slettes kun ved opt-in (ADR-025); uden opt-in bevares den som alle andre data. Deaktivering sletter intet.

## Alternatives considered
- **localStorage:** forbudt af den eksisterende ESLint-regel, kun én browser og blink ved første visning. Fravalgt.
- **Cookie:** `document.cookie` er forbudt, og en server-cookie gælder kun én browser og er unødvendig, når serveren kender brugeren. Fravalgt.
- **Kolonne på creator-tabellen:** migration og forkert entitet (præferencen tilhører login-kontoen). Fravalgt.
- **Map pr. bruger i `merchboard_settings`:** autoloaded, vokser med brugere og blander global konfiguration med personlige data. Fravalgt.
- **`PATCH /me`:** `/me` beskriver creator-identiteten; præferencer er en selvstændig ressource. Fravalgt.
- **Bootstrap-felt eller `GET /me/preferences`:** unødvendigt, når den serverrenderede attribut allerede er sandheden. `GET` kan tilføjes, hvis flere præferencer kommer.
- **Admin-post-formular med sidegenindlæsning:** passer ikke til SPA'en (ADR-008 dækker JS via REST). Fravalgt.

## Reason
Persistens på tværs af enheder, intet blink, ingen klientlager og en route, der følger `/me`-mønstret med en lukket allowlist.

## Security
- Kun den indloggede bruger kan ændre sin egen præference (`/me`-scope, nonce).
- Værdien er en enum og bruges kun som attributværdi fra allowlisten, aldrig som CSS, filnavn eller klassenavn fra input.
- Ingen eskalering og ingen nye capabilities.

## Accessibility
- Temavælgeren i dashboardet er et rigtigt formularelement (radiogruppe eller `<select>`) med label ("Tema"). Navnene vises som tekst, ikke kun som farveprikker.
- Vælgeren er fuldt tastaturbetjent med synlig fokus, og resultatet annonceres via det eksisterende toast- og fejlmønster.
- Vælgeren giver mulighed for at vende tilbage til systemets standard.

## Migration/data implications
- Ingen migration og ingen schemaændring (WordPress' `usermeta`).
- Ny plugin-ejet user meta-nøgle, der skal listes i `Uninstaller` (præcist navn, ADR-025).
- Den fremtidige GDPR exporter/eraser (ROADMAP "Senere") skal medtage nøglen.

## Consequences
- API.md, FRONTEND.md og DATABASE.md opdateres, når routen og metaen implementeres.
- Integrationstests skal dække 401/403, enum-afvisning, `null`, IDOR (ID'er ignoreres) og uninstall.
- Flere præferencer senere kan bruge samme ressource.

## Related
ADR-005, ADR-007, ADR-008, ADR-020, ADR-025, ADR-043; API.md; FRONTEND.md (bootstrap-data og ESLint-regler).

### Præcisering 2026-10-08: implementering (fase 21, trin 5)
Beslutningerne er uændrede.

- **Fejl (pkt. 3):** et ugyldigt `theme` giver 400, enten `rest_invalid_param` (argument-skemaet) eller `merchboard_invalid_preferences` med `data.fields.theme = "invalid"` (`theme` mangler, eller endpointets egen kontrol afviser værdien). `required` bruges ikke i skemaet, fordi WordPress behandler `null` som manglende. Kun body'en tæller, ikke query-parametre. `GET /me/preferences` findes ikke (404).
- **Vælgeren (pkt. 6 og Accessibility):** et kort "Udseende" på Profile-siden med en native `<select>` (Systemstandard + de seks temaer på dansk). Gem er serialiseret, så serverens sidste skrivning altid er brugerens sidste valg, og ved fejl rulles der tilbage til det gemte tema.
- **Runtime:** verificeret i Merch Dashboard Local 2026-10-08 (fase 21, trin 9) via WP-CLI og HTTP, ikke i en browser.

---

# ADR-045: Creator pricing-model (fase 22)

## Date
2026-10-08

## Status
Accepteret (fase 22, trin 3). Besluttet af projektejeren på grundlag af de 22 bindende beslutninger i [reports/2026-10-08-fase-22-creator-pricing.md](reports/2026-10-08-fase-22-creator-pricing.md) (afsnit 0) og designet i samme rapport (trin 2, foreslået som PROPOSED). Supplerer ADR-030 (ejerskab), ADR-037/038 (ledgeren er uændret) og ADR-039 P7 (`/me/products`).

## Context
Creators skal tjene en profit oven på virksomhedens grundpris, og creator-prisen er den pris, kunden betaler. WooCommerce er sandheden for salgsprisen; grundpris og regler findes ikke i WooCommerce. Penge regnes uden floats (ADR-038 B1). WooCommerce sletter selv en udsalgspris ≥ regular price ved gemning.

## Decision
1. **Listepris** (creator-pris) = WooCommerce' regular price for den salgbare enhed = grundpris + profit pr. enhed. Grundprisen er virksomhedens andel af listeprisen før rabatter, i butikkens momsgrundlag.
2. **Profit:** fast override (ADR-046), ellers `round_half_away(grundpris × markup_bps / 10000)` til butikkens prisdecimaler. Markup pr. creator i basis points 0–10 000, standard 0.
3. **Data og valuta:** grundpris pr. salgbar enhed og creatorens markup er Merch Dashboard-data (`merchboard_item_pricing`, `merchboard_creators.default_markup_bps`) med valuta; ingen omregning. Regler i en anden valuta end butikkens anvendes ikke.
4. **Anvendelse:** creator-prisen publiceres kun ved en eksplicit, auditeret handling (`merchboard_manage_creator_pricing` + `edit_product`).
   - Den skriver kun regular price via CRUD og gemmer den anvendte tilstand (`applied_*`).
   - Ingen runtime-filtre; sale price og `_price` skrives aldrig.
   - En forhåndsvisning viser udsalg, som WooCommerce fjerner.
5. **Udsalg og rabatter** er rabatter på listeprisen. De ændrer hverken regel, tilstand eller profit pr. enhed; den realiserede profit reduceres forholdsmæssigt (ADR-047).
6. **Tilstand pr. enhed** beregnes deterministisk (rapportens afsnit 5): `unavailable`, `not_applied` (`no_base_price`, `never_applied`, `creator_changed`, `config_changed`), `drift` og `applied`. Afvigelser overskrives aldrig automatisk, og WooCommerce-priser låses ikke.
7. **Første aktivering:** WooCommerce' regular price må foreslås som grundpris, men kun en eksplicit "Gem" gemmer den.
8. **Creators** ser deres standardregel, deres anvendte creator-pris og profit (`/me`, `/me/products`), aldrig grundprisen eller konfigurationen.

## Alternatives considered
- **Runtime-prisfiltre:** risiko for salg til grundpris ved deaktivering eller oversete prisveje. Fravalgt.
- **Creator-pris kun i dashboardet:** kunden betaler ikke creator-prisen (strider mod beslutning 1). Fravalgt.
- **WooCommerce COGS:** `float`, valgfri feature og en anden betydning. Fravalgt.
- **Grundpris som produkt-meta:** kræver flere beskyttede WooCommerce-meta-nøgler og spredt validering. Fravalgt.
- **Udsalgspris som separat pricing** (fx profit-fradrag først): en skjult anden model. Fravalgt.

## Reason
Kunden betaler altid det, WooCommerce viser. Pluginet kan deaktiveres uden tab. Én forklarlig model for listepris, udsalg og rabat, og deterministiske tilstande.

## Security
- Konfiguration og anvendelse kræver den nye capability `merchboard_manage_creator_pricing` (kun administrator, ADR-022-mønstret). Anvendelse kræver desuden `edit_product` på produktet.
- Creators får kun læseadgang til egne, anvendte værdier via `/me`-scope (ADR-007). Grundprisen sendes aldrig.

## Migration/data implications
- Migration 6: kolonnen `merchboard_creators.default_markup_bps` og tabellen `merchboard_item_pricing` (se DATABASE.md).
- Ny capability; rolleversionen bumpes (ADR-022).
- Nye audit-actions, når skrivende handlinger implementeres.
- Opt-in-uninstall sletter pricing-tabellerne og kolonnen med creator-tabellen. WooCommerce-priser, som pluginet har skrevet, nulstilles aldrig.

## Consequences
- **Brugerflader:** admin-sektioner og felter i `/me` og `/me/products` (senere trin).
- **Dokumentation:** WOOCOMMERCE.md præciseres (grundpris og regler er pluginets data; listeprisen publiceres via CRUD).

## Related
ADR-004, ADR-007, ADR-019, ADR-022, ADR-025, ADR-030, ADR-037, ADR-038, ADR-039, ADR-046, ADR-047; [reports/2026-10-08-fase-22-creator-pricing.md](reports/2026-10-08-fase-22-creator-pricing.md).

### Præcisering 2026-10-08: fundamentet (fase 22, trin 3)
Beslutningerne er uændrede. Implementeret: migration 6, capability og det rene domæne (`src/Modules/WooCommerce/Pricing/`). Ingen UI, ingen skrivning til WooCommerce og ingen skrivende endpoints endnu.

- **Tilstandsnavn (pkt. 6):** `unavailable` hedder `cannot_apply` i koden og API'et. Årsagerne er:
  - `no_creator`;
  - `trashed`;
  - `unsupported_product`;
  - `currency_mismatch` (butikkens valuta ≠ grundprisens eller den faste profits);
  - `invalid_precision` (butikkens prisdecimaler uden for 0–4, eller en grundpris eller fast profit med flere decimaler end butikken).
- **Rækkefølge:** `cannot_apply` → `not_applied` (`no_base_price`, `never_applied`) → `drift` → `not_applied` (`creator_changed`, `config_changed`) → `applied`. `drift` vinder over en konfigurationsændring, fordi WooCommerce-prisen er ændret uden om pluginet.
- **Ændrede prisdecimaler (rapportens afsnit 14, pkt. 6):** giver `config_changed`, når beløbene stadig kan udtrykkes, ellers `cannot_apply`/`invalid_precision`.
- **Beregning:** én eksakt heltalsdivision i 1/10 000-enheder (`PricingMath::mul_div_round`, cifferstrenge, ingen floats, ingen bcmath), så der ikke afrundes to gange. Overflow afvises.

### Præcisering 2026-10-08: WooCommerce-integrationen (fase 22, trin 4)
Beslutningerne er uændrede. Detaljerne står i WOOCOMMERCE.md ("Creator pricing").

- **Anvendelse (pkt. 4 og 6):**
  - `PricingService::apply()` skriver kun i tilstanden `not_applied`.
  - Ved `drift` skriver den intet og returnerer resultatet `drift`.
  - Den separate, eksplicitte `apply_despite_drift()` er "admin anvender igen" (beslutning 11): den kræver den afvigende pris, admin så, auditeres som `creator_pricing_drift_overwritten` og kaldes aldrig automatisk.
- **Første aktivering (pkt. 7):** preview foreslår WooCommerce' regular price som grundpris uden at gemme den. "Gem" er den eksplicitte anvendelse, der gemmer grundprisen og den anvendte pris i samme transaktion. Der er endnu ingen separat "gem kun grundprisen"-handling.
- **Udsalg:**
  - Merch Dashboard kalder kun `set_regular_price()` + `save()`.
  - At WooCommerce fjerner en udsalgspris, der ikke er under den nye regular price, er WooCommerce' egen regel. Preview forudsiger den (`sale_would_be_removed`) i stedet for at vise den som en separat forhåndsvisning af udsalg.
- **Konsistensgrænse:**
  - Item pricing, audit og WooCommerce-gemningen (sidst) kører i én databasetransaktion.
  - Pluginets tabeller rulles altid tilbage; WooCommerces data kun på en transaktionel engine.
  - Sideeffekter uden for databasen kan ikke rulles tilbage.
- **Adgang:** preview kræver kun `merchboard_manage_creator_pricing`, da preview ikke skriver; skrivning kræver desuden `edit_product` på parent.
- **Hooks i transaktionen (låst 2026-10-08, trin 5):** WooCommerce' gemning kører egne og andre plugins' hooks, mens transaktionen er åben. Deres databaseskrivninger følger transaktionen, men andre sideeffekter gør ikke, og langsomme hooks holder transaktionen og dens rækkelåse åbne længere. Det er en dokumenteret konsistens- og ydelsesgrænse, ikke et redesign.

### Statusnote 2026-10-09: erstattet af ADR-049
**Status: Erstattet af ADR-049**, besluttet af projektejeren 2026-10-09. Ny låst forretningsregel: WooCommerce-salgsprisen er allerede den endelige kundepris inkl. creator-profit og moms. Merch Dashboard lægger derfor aldrig profit oven i en grundpris og skriver aldrig WooCommerce-priser.

- Punkt 1, 2, 4, 6 og 7 (listepris = grundpris + profit, anvendelse, tilstande, grundpris) gælder ikke længere.
- Koden er fjernet, før den blev frigivet: `PricingService`, `PricingInspector`, tilstandsevalueringen og `merchboard_item_pricing` (droppet af migration 8).
- Punkt 3 (markup i basis points på creatoren, ingen floats og ingen omregning) og capability'en `merchboard_manage_creator_pricing` består med ny betydning: markup er creatorens andel af salgsprisen.
- Historikken ovenfor ændres ikke.

---

# ADR-046: Produktspecifik fast profit som eksklusiv override (fase 22)

## Date
2026-10-08

## Status
Accepteret (fase 22, trin 3). Besluttet af projektejeren (foreslået i fase 22, trin 2). Bruges af ADR-045.

## Context
Admin skal kunne give et creator-produkt en fast profit, der erstatter procenten. Ejerskab ligger på parent (ADR-030), og grundpriser kan variere pr. variant.

## Decision
1. **Én override pr. parent-produkt** i `merchboard_pricing_overrides` (`product_id` PK), bundet til ejeren (`creator_id`) og valutaen. Den gælder pr. enhed for alle varianter. Ingen variantregler i v1.
2. **Gyldighed:** en override gælder kun, når `creator_id` = produktets nuværende ejer, og valutaen = butikkens. Så er profit = den faste profit, ellers creatorens standard. Procent og fast profit summeres aldrig, og override-tabellen har ingen procentkolonne.
3. **Nulstilling og 0:** "Brug standard" sletter rækken (auditeret). En fast profit på 0 er en gyldig override.
4. **Ejerskift:** en override kan kun oprettes for den nuværende ejer.
   - Ved ejerskift eller frakobling slettes den i samme transaktion som koblingen i `ProductCreatorLink` (manuelt og via kategori-afstemning) og auditeres med årsag `ownership_changed`.
   - WooCommerce-prisen ændres ikke; enhederne får tilstand `creator_changed` eller `unavailable`.
5. **Permanent sletning** af produktet sletter overriden.

## Alternatives considered
- **Override pr. variant eller begge niveauer:** overlap og uklar forrang. Fravalgt.
- **Procent og fast profit i samme række:** muliggør ugyldige kombinationer. Fravalgt.
- **At beholde overriden inaktiv ved ejerskift:** den ville vågne skjult op, hvis produktet vender tilbage. Fravalgt.

## Reason
Strukturel eksklusivitet, ingen cross-creator-lækage og ingen skjult genaktivering.

## Migration/data implications
- Migration 6: tabellen `merchboard_pricing_overrides` (se DATABASE.md).

## Consequences
- **Validering:** domænevalidering og CHECK (`fixed_profit >= 0`).
- **Integration:** `ProductCreatorLink` får et pricing-trin i sin transaktion (senere trin).
- **Tests:** forrang, nulstilling, 0-override, ejerskift (A→B, A→B→A), kategori-afstemning og varianter med forskellig grundpris.

## Related
ADR-019, ADR-030, ADR-045, ADR-047.

### Præcisering 2026-10-08: fundamentet (fase 22, trin 3)
Beslutningerne er uændrede.

- **Ingen CHECK-constraint (Consequences):** skemaet bruger dbDelta og har ingen CHECK-constraints nogen steder (ADR-019). `fixed_profit >= 0`, gyldig valuta og positive ID'er håndhæves af domænet (`PricingOverride`) før skrivning og igen ved læsning (`PricingOverrideRepository` afviser en ugyldig række med `DatabaseException`).
- **Forrang (pkt. 2):** `ResolvedRule::resolve()` bruger kun en override, der tilhører den nuværende ejer. Ellers gælder ejerens standard, så B arver aldrig A's faste profit, heller ikke før oprydningen i `ProductCreatorLink` er implementeret.
- **Ikke implementeret endnu:** sletning ved ejerskift og permanent sletning (pkt. 4–5) og audit.

### Præcisering 2026-10-08: admin-UI (fase 22, trin 6)
Beslutningerne er uændrede.

- **Admin-UI (trin 6):** at sætte eller fjerne en fast profit kræver ud over `merchboard_manage_creator_pricing` også `edit_product` på parent-produktet, som for produktkoblingen (ADR-030). Det er strengere end "kun ved prisskrivning", fordi det er produktkonfiguration. Den faste profit bindes til den nuværende ejer, og "Brug creatorens markup" sletter rækken. Begge auditeres (`product_fixed_profit_set`/`_removed`) og ændrer aldrig WooCommerce-prisen.

### Statusnote 2026-10-09: erstattet af ADR-049
**Status: Erstattet af ADR-049**, besluttet af projektejeren 2026-10-09. En fast profit pr. enhed har ingen entydig betydning, når profitten er en andel af salgsprisen. I stedet kan et parent-produkt få sin egen markup-procent, som erstatter creatorens markup (samme eksklusivitet, ejerbinding og `edit_product`-krav som her).

- Migration 8 genopretter `merchboard_pricing_overrides` med `markup_bps` i stedet for `fixed_profit`/`currency`. Eksisterende faste beløb kan ikke omregnes til en andel uden at gætte og slettes derfor; deres historik står i audit-loggen.
- Audit-actions `product_fixed_profit_set`/`_removed` skrives ikke længere, men bevares til den eksisterende append-only-historik. Nye actions: `product_markup_set`/`_removed`.

---

# ADR-047: Historiske creator-pricing-snapshots (fase 22)

## Date
2026-10-08

## Status
Accepteret (fase 22, trin 3). Besluttet af projektejeren (foreslået i fase 22, trin 2). Supplerer ADR-037/038 uden at ændre dem.

## Context
Historisk creator-profit skal kunne garanteres (beslutning 13), men vises ikke endnu (beslutning 14). `merchboard_sales` er append-only, med `net_amount` efter rabatter, ekskl. moms, og overlever ordresletning. Pricing-regler og WooCommerce-priser ændrer sig over tid.

## Decision
1. **Snapshot:** når WooCommerce opretter en produktlinje med creator (`woocommerce_new_order_item`), skrives et snapshot i den immutable tabel `merchboard_sales_line_pricing`.
   - Nøglen er `order_item_id` (PK).
   - Snapshottet gemmer linjens creator, produkt, variant og ordrevaluta samt status `priced`/`unpriced` med årsag.
   - Ved `priced` gemmes de **anvendte** værdier: regel, markup, grundpris, profit og listepris pr. enhed.
   - Kun INSERT, aldrig UPDATE eller DELETE (undtagen opt-in-uninstall).
2. **Status:** `priced` kun når alle tre gælder:
   - WooCommerce' regular price = den anvendte pris;
   - prisen er anvendt for den nuværende ejer;
   - ordrens valuta = den anvendte valuta.

   Ellers `unpriced` med en årsag: `no_base_price`, `never_applied`, `creator_changed`, `price_drift`, `currency_mismatch` eller `unavailable`.
3. **Realiseret profit** for en ledger-række = `round_half_away(net_amount × profit_unit / price_unit, 4)`.
   - Kun når snapshottet er `priced`, og creator og valuta matcher rækken; ellers NULL.
   - Beregnes overflow-sikkert i heltal uden floats.
   - Gælder alle rækketyper (sale, refund, reversal, correction). Udsalg, kuponer og delvise refunds reducerer profitten forholdsmæssigt.
4. **Ledgeren** ændres ikke: hverken ledgeren, dens invariant eller dens rækker, og der kommer ingen profitkolonne. Profit rekonstrueres aldrig ud fra nuværende regler. Linjer uden snapshot (før fase 22) har ukendt profit.
5. **Scope i fase 22:** snapshot og beregningsfunktion (unit-testet). Aggregering og visning kommer med Payouts og statistik, og SQL-aggregering skal give samme resultat som funktionen.

## Alternatives considered
- **Profitkolonne i ledgeren:** en cache af en ren funktion af immutable data. Fravalgt.
- **Ordrelinje-meta som kilde:** tabes ved permanent ordresletning, og der bliver to kilder. Fravalgt.
- **Fast profit pr. enhed uanset rabat:** strider mod den godkendte rabatregel. Fravalgt.
- **Beregning ud fra nuværende regler:** ændrer historikken. Fravalgt.

## Reason
Hver ordrelinje bærer den pricing, kunden faktisk så. Ledgeren forbliver uændret og append-only, og profit er deterministisk og reviderbar.

## Migration/data implications
- Migration 6: tabellen `merchboard_sales_line_pricing` uden fremmednøgler (se DATABASE.md). `merchboard_sales` er uændret.

## Consequences
- **Implementering:** hook ved oprettelse af ordrelinjer (senere trin) og beregningsfunktion.
- **Tests:** udsalg, kupon, delvis og fuld refund, reversal, korrektioner, ordre- og produktsletning, ejerskift, afvigelse, valuta og ordrer før fase 22.

## Related
ADR-019, ADR-037, ADR-038, ADR-045, ADR-046.

### Præcisering 2026-10-08: fundamentet (fase 22, trin 3)
Beslutningerne er uændrede. Implementeret: tabellen, `SalesLinePricingRepository` (kun `insert` og `find`, ingen update- eller delete-metode), `SalesLinePricingCapture` (ren regel) og `RealizedProfit`. Hooket på ordrelinjer er ikke implementeret.

- **Status (pkt. 2):** `priced` følger præcis de tre betingelser, uanset enhedens øvrige tilstand. Fx giver `config_changed` eller en ændret præcision stadig `priced` med de anvendte værdier, fordi kunden betalte den anvendte pris.
- **Årsager:** en `unpriced`-linje får enhedens tilstandsårsag (ADR-045, præcisering). `unavailable` svarer til årsagerne under `cannot_apply`.
- **Ingen snapshot uden ejer:** en linje uden creator får intet snapshot. Den kommer heller ikke i ledgeren.
- **Dobbelt insert:** en ekstra INSERT for samme ordrelinje (også samtidig) beholder det første snapshot uændret og rapporteres som "ikke gemt", ikke som fejl.
- **Realiseret profit (pkt. 3):** kræver også, at snapshottets `order_item_id` matcher rækkens. Er `price_unit` 0, er profitten 0.
- **Ingen CHECK-constraints:** sammenhængen mellem `priced`, årsag og beløb håndhæves af `SalesLinePricing` ved skrivning og læsning.

### Statusnote 2026-10-08: moms og payout (ADR-048)
`RealizedProfit` (pkt. 3) er uændret og er, fordi ledgerens `net_amount` er ekskl. moms, creatorens profit **ekskl. moms**. Payout er et separat begreb (`RealizedPayout`, ADR-048) med creatorens momsstatus fra snapshottet; snapshottet har fået feltet `vat_registered`.

### Præcisering 2026-10-08: snapshot og ledger-integration (fase 22, trin 5)
Beslutningerne er uændrede. Detaljerne står i WOOCOMMERCE.md.

- **Hook (pkt. 1):** `woocommerce_new_order_item`, kun for produktlinjer på `shop_order`; refund-linjer springes over. Repositoriets append-only-insert er den sidste beskyttelse mod dobbelt registrering.
- **Kun persisteret pricing:** snapshottet bruger aldrig WooCommerce' regular price som foreslået grundpris. Uden gemt item pricing er årsagen `no_base_price`.
- **Fejl:** snapshottet kaster aldrig og afbryder aldrig ordreoprettelsen. En fejl logges og efterlader linjen uden snapshot, altså med ukendt profit.
- **Matching (pkt. 3):** `RealizedProfit::for_entry()` kræver desuden samme ordre, parent-produkt og variation som ledger-rækken (ud over ordrelinje, creator og valuta).
- **Ledger:** profit hentes on demand via `SalesProfit`. Der er ingen profitkolonne, og ledgerens schema og invarianter er uændrede.

### Statusnote 2026-10-09: delvist erstattet af ADR-049
Princippet består: et immutable snapshot pr. ordrelinje ved `woocommerce_new_order_item`, append-only, ingen profitkolonne i ledgeren, aldrig beregning ud fra nuværende regler. Indholdet og beregningen er erstattet af ADR-049:

- Snapshottet gemmer nu creatorens **andel** (`share_bps`), dens kilde (`share_source`), butikkens prisdecimaler og momsstatus på **hver** linje med creator. Status er `share`; `priced`/`unpriced` og grundpris/profit/listepris pr. enhed skrives ikke længere.
- Punkt 3 er erstattet: realiseret profit = `round_half_away((net_amount + rækkens faktiske moms) × share_bps / 10 000)` til butikkens præcision. Den gamle formel `net × profit_unit / price_unit` er trukket tilbage.
- Snapshots fra før migration 8 (`priced`/`unpriced`) bevares uændrede, men har ukendt andel og dermed ukendt profit. De genfortolkes aldrig.

---

# ADR-048: Creatorens momsstatus og historisk payout (fase 22)

## Date
2026-10-08

## Status
Accepteret (fase 22, før trin 7). Besluttet af projektejeren 2026-10-08 efter arkitekturanalysen: profit forbliver ekskl. moms, den faktiske moms gemmes pr. ledger-række (mulighed A), standard er "ikke momsregistreret", og moms må slås midlertidigt til på Merch Dashboard Local til runtime-test. Supplerer ADR-045 og ADR-047. ADR-037/038 er uændrede (se statusnoten der).

## Context
Ny forretningsregel: momsregistrerede creators får deres profit udbetalt inkl. moms, ikke-momsregistrerede ekskl. den moms, der faktisk gælder for det konkrete salg. Analysen viste:

1. **Ledgerens grundlag:** `net_amount` er linjens beløb **ekskl. moms**, efter WooCommerces egen opdeling (`get_total`, ADR-037/038).
   - `RealizedProfit = round(net × profit_unit / price_unit)` er derfor creatorens andel **ekskl. moms**.
   - Forholdet profit/pris afhænger ikke af, om butikkens priser er inkl. eller ekskl. moms.
2. **Hvor momsen findes:** WooCommerce har moms pr. ordrelinje og pr. refund-linje (`get_total_tax`). For reversals og korrektioner findes den ikke; de udledes af ledgerens egne balancer.
3. **Når data forsvinder:** efter slettede refunds og ordrer kan WooCommerce ikke længere levere momsen.

## Decision
1. **Creatorens momsstatus:** `merchboard_creators.vat_registered` (0/1).
   - Standard er 0 (ikke momsregistreret) for nye og eksisterende creators. Det udbetaler det lavere beløb, indtil admin eksplicit vælger "Ja".
   - Den er forretningsdata på creatoren, aldrig user meta.
   - Den ændres kun via `CreatorPricingSettings::set_vat_registered()` (`merchboard_manage_creator_pricing`) og auditeres som `creator_vat_status_changed`.
2. **Snapshot:** `merchboard_sales_line_pricing.vat_registered` gemmer ejerens status, når ordrelinjen oprettes (ADR-047).
   - Snapshots fra før schema-version 7 har NULL (ukendt), og det udfyldes aldrig bagefter.
   - En senere ændring af creatorens status ændrer aldrig snapshottet.
3. **Faktisk moms pr. ledger-række:** append-only-tabellen `merchboard_sales_tax` (`event_key` → `tax_amount`, valuta).
   - Den skrives af `SalesRepository::write()` i ledgerens transaktion, kun for rækker, der faktisk indsættes.
   - Planneren beregner rækkens moms efter samme regel som beløbet:
     - salg: linjens moms;
     - refund: refund-linjens egen moms;
     - `c-rd`/`c-rdo`/`c-ro`: spejlet gemt moms;
     - reversal: `−` momsbalancen;
     - linjeændring: WooCommerces moms (linje + refunds) minus momsbalancen.
   - Momsen læses via CRUD (`get_total_tax( 'edit' )`). Der bruges aldrig en sats, en global standard, produktets momsklasse eller nuværende indstillinger.
   - En ukendt værdi (ikke en ren decimal, eller rækker fra før version 7) gør linjens momsbalance ukendt. Der skrives så ingen momsrække, og den gættes aldrig.
4. **Profit og payout er adskilt** (`RealizedProfit` og `RealizedPayout`):
   - **profit** = `round_half_away( net × profit_unit / price_unit, 4 )` (uændret, ekskl. moms);
   - **ikke momsregistreret:** payout = profit. Den faktiske moms er allerede trukket fra af WooCommerce i `net`;
   - **momsregistreret:** payout = `round_half_away( (net + tax) × profit_unit / price_unit, 4 )` med rækkens gemte faktiske moms.
5. **Afrunding og præcision:**
   - 1/10 000-enheder, én eksakt division (`PricingMath::mul_div_round`), half away from zero, ingen floats og ingen omregning.
   - Fortegn følger rækken, så refunds, reversals og korrektioner giver negative eller positive beløb.
   - En momsfri linje (tax 0) giver samme payout begge veje. Pris 0 giver 0.
6. **Ukendt (null):**
   - intet matchende `priced`-snapshot (ordre, ordrelinje, creator, valuta, produkt og variation, som ADR-047);
   - snapshot uden momsstatus;
   - for momsregistrerede: ingen gemt moms for rækken, eller moms i en anden valuta.
   - Der er aldrig fallback til creatorens nuværende status, nuværende priser eller momsindstillinger.
7. **Ledgeren:** `merchboard_sales` får ingen kolonne, og dens rækker, invarianter, idempotens og tællende statusser er uændrede. Profit og payout beregnes ved læsning (`SalesProfit`) og gemmes aldrig.

## Alternatives considered
- **Momsandel snapshottet én gang pr. ordrelinje:** en refund med ikke-proportional moms ville blive beregnet ud fra linjens andel i stedet for sin egen moms. Fravalgt.
- **Moms læst live fra WooCommerce:** overlever ikke slettede refunds og ordrer, og ordrer kan ændres bagefter. Fravalgt.
- **Fast eller konfigurerbar momssats i Merch Dashboard:** strider mod beslutningen og forkert for nulsats, andre satser og fritagne linjer. Fravalgt.
- **Moms- eller payout-kolonne i `merchboard_sales`:** strider mod den låste ledger. Fravalgt.
- **"momsregistreret" som standard:** overbetaler ikke-registrerede, indtil admin retter det. Fravalgt.

## Reason
Payout følger kun uforanderlige historiske data: ledger-rækken, snapshottet og den moms, WooCommerce havde for netop den række. Det er korrekt for alle rækketyper og alle satser, kræver ingen sats og ændrer ikke ledgeren.

## Security
- Momsstatus kan kun ændres af `merchboard_manage_creator_pricing` (capability, nonce og audit). Creators kan hverken se eller ændre den.
- Snapshot- og momsrækker indeholder kun ID'er, beløb, valuta og status, aldrig kundedata.

## Migration/data implications
- Migration 7 (`AddCreatorVatAndSalesTax`):
  - kolonnen `merchboard_creators.vat_registered` (default 0);
  - kolonnen `merchboard_sales_line_pricing.vat_registered` (NULL for eksisterende snapshots);
  - tabellen `merchboard_sales_tax`.
- Ledger-rækker fra før version 7 har ingen moms, så payout er ukendt for momsregistrerede. Der sker ingen backfill.
- Opt-in-uninstall sletter `merchboard_sales_tax` sammen med de øvrige tabeller.

## Consequences
- Fase 18-skrivevejen (læser, planner og repository) bærer nu momsen ved siden af beløbet. Ledgerens beløb og nøgler beregnes uændret.
- **Kendt grænse:** en ren momsændring på en linje uden ændret beløb eller antal giver ingen ny ledger-række, og dermed heller ingen momsrække. Momsbalancen følger rækkerne.
- Admin-UI: feltet "Momsregistreret" (Ja/Nej) på creatorens Pricing-sektion med forklaring.
- Der er endnu intet creator-API og ingen `/me/payout`.

## Related
ADR-019, ADR-024, ADR-025, ADR-037, ADR-038, ADR-045, ADR-046, ADR-047.

### Statusnote 2026-10-09: payout-formlen erstattet af ADR-049
Punkt 1–3 og 7 består: creatorens momsstatus (standard "ikke momsregistreret", audit), status i snapshottet ved oprettelsen, `merchboard_sales_tax` med den faktiske moms pr. ledger-række og den uændrede ledger. Punkt 4 er erstattet, besluttet af projektejeren 2026-10-09:

- **Profit:** salgsprisen × markup %, hvor salgsprisen er det beløb, kunden betalte inkl. moms (`net + moms`).
- **Momsregistreret:** payout = profit.
- **Ikke momsregistreret:** payout = profit × 80 % (et fradrag på 20 % af profitten).
- Formlen `(net + tax) × profit_unit / price_unit` og "payout = profit ekskl. moms" er trukket tilbage. Den gemte moms bruges kun til at genskabe det betalte beløb inkl. moms, aldrig som sats eller som separat profitformel. Der antages aldrig en fast sats.
- Det ukendte tilfælde "momsregistreret uden gemt moms" gælder nu alle: uden rækkens gemte moms er salgsprisen, og dermed profit og payout, ukendt.

---

# ADR-049: Creator-profit som andel af WooCommerce-salgsprisen (fase 22)

## Date
2026-10-09

## Status
Accepteret. Besluttet af projektejeren 2026-10-09 som låst forretningsregel, med fire afklaringer samme dag: pris-skrivningen fjernes helt, produktspecifik procent i stedet for fast profit, grundlaget er det faktisk betalte beløb inkl. moms, og ny migration 8 med ukendt andel for gamle snapshots. Erstatter ADR-045 og ADR-046 og dele af ADR-047 og ADR-048 (se statusnoterne der). ADR-037/038 er uændrede.

## Context
Den første fase 22-model (ADR-045) lagde creatorens profit oven på en grundpris og skrev resultatet til WooCommerce. Det er forkert: WooCommerce-salgsprisen er allerede den endelige kundepris inkl. creator-profit og moms. Merch Dashboard må ikke øge den og må aldrig skrive den.

## Decision
1. **WooCommerce ejer prisen.** Merch Dashboard læser aldrig en pris for at skrive den, skriver aldrig regular price, sale price eller `_price`, og har ingen prisfiltre. `PricingProductStore` har ingen skrivemetode.
2. **Markup** er creatorens andel af salgsprisen i basis points (0–10 000, 1 bp = 0,01 %), standard 0. Den ligger på creatoren (`merchboard_creators.default_markup_bps`). Et parent-produkt kan få sin egen markup (`merchboard_pricing_overrides.markup_bps`), som erstatter creatorens for produktet og alle varianter; de summeres aldrig. En produkt-markup gælder kun for den creator, der ejede produktet, da den blev sat.
3. **Formel (`CreatorShare`):**
   - `creator_profit = salgspris × markup / 100`;
   - momsregistreret: `creator_payout = creator_profit`;
   - ikke momsregistreret: `creator_payout = creator_profit × 0,80`.

   Eksempel: 100,00 × 20 % = 20,00; udbetaling 20,00 (momsregistreret) eller 16,00 (ikke momsregistreret).
4. **Salgsprisen pr. ledger-række** er det beløb, kunden faktisk betalte inkl. moms: rækkens `net_amount` (efter alle rabatter, ekskl. moms, ADR-037) + rækkens faktiske moms (`merchboard_sales_tax`, ADR-048). Udsalg, kuponer og manuelle rabatter indgår derfor automatisk. Refunds, reversals og korrektioner har fortegn og giver negativ eller positiv profit og payout.
5. **Afrunding:** heltal i 1/10 000-enheder, én eksakt division, half away from zero, til butikkens prisdecimaler fra snapshottet. Payout afrundes fra den afrundede profit. Ingen floats. Der afrundes pr. ledger-række.
6. **Snapshot (ADR-047):** når en produktlinje med creator oprettes, gemmes ejeren, den gældende andel (`share_bps`), kilden (`creator`/`product`), butikkens prisdecimaler og ejerens momsstatus. Senere ændringer af markup, produkt-markup, momsstatus, WooCommerce-pris eller ejer ændrer aldrig snapshottet, profitten eller udbetalingen.
7. **Ukendt (null):** uden matchende snapshot med andel (ordre, ordrelinje, creator, valuta, produkt og variation), uden rækkens gemte moms i rækkens valuta, eller (kun payout) uden momsstatus i snapshottet. Der er aldrig fallback til nuværende værdier.
8. **Ledgeren** er uændret (ingen kolonne, samme invarianter); profit og payout beregnes ved læsning (`SalesProfit`).

## Alternatives considered
- **Markup oven på en grundpris (ADR-045):** strider mod reglen. Trukket tilbage.
- **Profit ud fra linjens moms eller `(net + tax) × profit_unit / price_unit`:** forbudt af reglen.
- **Listepris på salgstidspunktet × antal:** ignorerer rabatter og kuponer. Fravalgt af projektejeren.
- **Fast profit pr. enhed:** har ingen entydig betydning i en andelsmodel. Erstattet af produktspecifik procent.
- **Omskrive migration 6/7:** kræver nulstilling af tabeller. Fravalgt; migration 8 er additiv for historikken.
- **Genfortolke gamle snapshots:** deres `markup_bps` var en markup på grundprisen, ikke en andel af salgsprisen. Fravalgt; de forbliver ukendte.

## Reason
Én entydig model: kunden betaler WooCommerce-prisen, creatoren får en kendt andel af det betalte beløb, og udbetalingen afhænger kun af den momsstatus, der gjaldt, da ordrelinjen blev oprettet.

## Security
- Uændret: `merchboard_manage_creator_pricing` for markup og momsstatus, desuden `edit_product` på parent for produkt-markup. Nonce bundet til handling og creator; audit pr. ændring.
- Snapshots indeholder kun ID'er, procent, decimaler, valuta og status, aldrig kundedata.

## Migration/data implications
Migration 8 (`AddCreatorShareModel`):
- `merchboard_sales_line_pricing` får `share_bps`, `share_source` og `price_decimals` (NULL for eksisterende rækker). Eksisterende rækker og deres gamle kolonner ændres ikke.
- `merchboard_pricing_overrides` genoprettes med `markup_bps` (aktuel konfiguration, ingen historik). Faste beløb kan ikke omregnes uden at gætte og slettes.
- `merchboard_item_pricing` (grundpriser og anvendte priser) droppes. Konstanten bevares som "retired", så opt-in-uninstall også fjerner tabellen på en installation, hvor migration 8 endnu ikke har kørt.
- WooCommerce-priser, ledgeren, `merchboard_sales_tax` og audit-loggen røres ikke. Fase 22 var ikke frigivet; på Merch Dashboard Local var de berørte tabeller tomme.

## Consequences
- Admin-sektionen viser markup, momsstatus og pr. produkt den gældende andel, WooCommerce-priserne (kun læsning) og et eksempel på profit og udbetaling ved den aktuelle pris. Apply, drift, grundpris og preview-panelet er fjernet.
- Audit-actions `creator_pricing_applied`, `creator_pricing_drift_overwritten` og `product_fixed_profit_set`/`_removed` skrives ikke længere, men bevares til historikken. Nye: `product_markup_set`/`_removed`.
- **Åbent spørgsmål (moms og bogføring):** et fradrag på 20 % af en profit beregnet af et beløb inkl. 25 % moms svarer præcis til momsandelen (20/1,25 = 16). For linjer med en anden sats eller 0 % (fx momsfritaget salg eller eksport) afviger fradraget fra den faktiske moms. Reglen er implementeret som besluttet; om fradraget skal være momsandelen ved andre satser, skal afklares med projektejeren og eventuelt revisor, før payout bruges til afregning.
- Rækker uden gemt moms (registreret før schema-version 7) har ukendt profit; der sker ingen backfill.
- **Statusnote 2026-10-17:** projektejeren har besluttet at fjerne 20 %-reduktionen i pkt. 3 og regulere historiske afregninger (ADR-063). Reduktionen er fjernet fra beregningen 2026-10-17 (ADR-063, trin 1); genberegning, regulering og eksport er implementeret (trin 2–3) og runtime-verificeret på Local 2026-10-17 (ADR-063).

## Related
ADR-007, ADR-019, ADR-022, ADR-030, ADR-037, ADR-038, ADR-045, ADR-046, ADR-047, ADR-048, ADR-063.

### Præcisering 2026-10-09: review før afslutning af fase 22
Beslutningerne er uændrede. Præciseret:

- **Forudsætning om moms i prisen:** modellen forudsætter, at WooCommerce-prisen, kunden betaler, er inkl. moms (butikken bruger "priser inkl. moms"). Grundlaget for profitten er altid det faktisk betalte beløb inkl. moms (`net_amount` + rækkens gemte moms). Indtastes priser ekskl. moms, beregnes profitten stadig af det betalte beløb inkl. moms; det er ikke valideret mod butikkens indstilling.
- **20 % er et fast fradrag, ikke moms:** for ikke-momsregistrerede er udbetalingen creator-profitten × 0,80. Fradraget er altid 20 % af profitten. Det beregner ikke og afhænger ikke af linjens faktiske WooCommerce-moms, sats eller momsklasse; den gemte moms bruges kun til at genskabe det betalte beløb. Ved 25 % moms svarer fradraget tilfældigvis til momsandelen af profitten; ved andre satser gør det ikke (åbent spørgsmål ovenfor).
- **Ukendt er aldrig 0:** profit og udbetaling er `null` (ukendt), når snapshot, andel, prisdecimaler, rækkens moms eller (for udbetalingen) momsstatus mangler. En ukendt moms på en linje gør også dens reversal ukendt; en refund eller korrektion med sin egen kendte moms beregnes for sig selv. Kun en faktisk markup på 0 % giver 0.
- **Migration 8 og faste beløb:** sletningen af `merchboard_pricing_overrides` sker kun, mens tabellen mangler `markup_bps`. Fejler `DROP`, afbrydes migrationen, før `dbDelta()` kører, så gamle rækker med fast profit aldrig kan blive til produktmarkups på 0 %. Fase 22 er ikke frigivet (migration 6–8 findes ikke i nogen commit); de eneste miljøer, der har kørt dem, er integrationstest-databasen og Merch Dashboard Local, hvor tabellen var tom.

### Statusnote 2026-10-18: udbetalingen efter ADR-063 og ADR-064
Teksten ovenfor er bevaret som historik. ADR-063 fjernede 20 %-fradraget (pkt. 3), og ADR-064 indfører fremadrettet et fradrag af salgets faktiske moms for ikke-momsregistrerede creators: udbetalingen er andelen af salgsprisen ekskl. moms, ikke en fast procentdel af profitten. Profitten (pkt. 1–2) er uændret.

---

# ADR-050: Creator-profit i dashboardet pr. produkt, ordre og periode (fase 22)

## Date
2026-10-09

## Status
Accepteret. Besluttet af projektejeren 2026-10-09 som opgave til fase 22 ("Creator dashboard: profit pr. produkt, salg og ordre"). Udvider ADR-039 (P3 udskød beløb i Orders "i fase 19") og ADR-040 (rapportformatet) additivt; beregningen er uændret ADR-049. Ingen låst beslutning ændres.

## Context
Creators skal se deres historiske profit pr. produkt, pr. ordre og for en valgt periode. Profitten findes pr. ledger-række (ADR-049: `RealizedProfit`), men endpoints har brug for summer over mange rækker. En række kan mangle data (intet snapshot med andel, ingen gemt moms), og så må en sum aldrig se komplet ud.

## Decision
1. **Ét profitobjekt** i alle tre endpoints: `{ "currency", "status", "amount" }`.
   - `complete`: alle rækker er kendte; `amount` er summen (kan være 0 eller negativ).
   - `incomplete`: nogle rækker mangler historiske data; `amount` er `null` (den kendte del er hverken en nedre eller øvre grænse, fordi refunds og reversals er negative).
   - `unknown`: ingen række er kendt; `amount` er `null`.
   Ukendt eller ufuldstændig profit vises aldrig som 0. Feltet hedder profit og er ikke udbetaling; udbetaling vises ikke i denne opgave.
2. **Felter:**
   - `/me/products`: `profit` = liste pr. valuta over creatorens ledger-rækker for parent-produktet og dets variationer (al tid), eller `null` uden salg.
   - `/me/orders`: `profit` (linjens rækker), `order_profit` (creatorens linjer i samme ordre, også på andre sider) og `order_lines` (antal). Ledgerens `order_id` og `order_item_id`; ingen ny ejerrelation.
   - `/me/sales`: `profit` pr. valuta for de samme rækker og samme periode som `totals`. Salgstallene er uændrede.
   De eksisterende felter, paginering, sortering og privacy-regler er uændrede; kun creatorens egen profit tilføjes (ingen kundedata, ingen salgsbeløb i Orders).
3. **Én aggregering** (`CreatorProfits`, implementeret af `LedgerCreatorProfits`) bruges af alle tre endpoints. Den læser kun pluginets egne tabeller (`merchboard_sales` + `merchboard_sales_line_pricing` + `merchboard_sales_tax`, joinet på nøgler), ingen WooCommerce-tabeller, med én forespørgsel pr. kald (ingen N+1) og ingen nye indexes.
4. **Formlen i SQL er ADR-049 pr. række** (`ROUND((net + moms) × share_bps × 0,0001, prisdecimaler)`, eksakt DECIMAL, half away from zero) og summeres derefter. Som ADR-047 pkt. 5 kræver, testes det, at hver sum er lig summen af `RealizedProfit` over de samme rækker, også for refunds, reversals, korrektioner og afrundingsgrænser. Kendt-betingelsen er den samme som i `RealizedProfit`.
5. **Kun creatorens egne rækker** (ledgerens `creator_id` fra `CreatorContext`); et creator-ID fra klienten bruges aldrig.
6. **Cache:** `/me/sales` caches som før (ADR-040 pkt. 10); rapportformatet er bumpet til `v2`, og ledger-skrivninger invaliderer som hidtil. Snapshots skrives før ledger-rækkerne og ændres aldrig, og momsrækker skrives i ledgerens transaktion, så ledger-invalideringen dækker profitten. `/me/products` og `/me/orders` caches ikke (ADR-039 P12).

## Alternatives considered
- **Profit pr. række i PHP og summering i PHP:** samme formel ét sted, men læser alle rækker i perioden ind i PHP (op til hundredtusinder for 5 år) og regner med cifferstrenge pr. række. Fravalgt af ydelseshensyn; i stedet sikrer ækvivalenstests, at SQL og PHP er ens.
- **En delvis sum ved ufuldstændige data:** misvisende, fordi negative rækker kan mangle. Fravalgt.
- **Profit pr. ordre som separat liste:** dashboardets ordreoversigt er pr. linje (ADR-039 P2); linjeprofit plus ordretotal bevarer kontrakten.
- **Payout i samme kolonne:** blander to begreber (ADR-049). Fravalgt.

## Reason
Creators ser én konsistent profit i alle tre visninger, beregnet efter ADR-049 fra historiske snapshots, og en ufuldstændig historik kan aldrig ligne et komplet beløb.

## Security
- Uændret adgangsmodel: `CreatorContext` i permission callback og endpoint; kun ledger-rækker med creatorens `creator_id`.
- Ingen kundedata; profitobjektet indeholder kun valuta, status og beløb.

## Migration/data implications
Ingen migration og ingen nye tabeller, kolonner eller indexes. Cache-formatet for `/me/sales` er `v2`.

## Consequences
- Dashboardet viser kolonnen **Profit** i Products og Orders og nøgletallet **Profit** i Sales (ikke i Overview) med en forklaring af "Ufuldstændig" og "Ukendt".
- `/me/sales` laver én ekstra ledger-forespørgsel ved cache-miss.
- Åbne begrænsninger: profit for ældre rækker (før schema-version 7/8) er ukendt; afrunding sker pr. række (ADR-049).

## Related
ADR-007, ADR-037, ADR-038, ADR-039, ADR-040, ADR-047, ADR-048, ADR-049.

### Præcisering 2026-10-09: Overview og "Ufuldstændig" på Merch Dashboard Local
Beslutningerne er uændrede.

- **Overview** viser nu også nøgletallet Profit for sin standardperiode (de seneste 30 dage). Det er det samme `GET /me/sales`-kald og det samme profitobjekt som i Sales, så der er ingen ny API og ingen tredje beregning. Konsekvensafsnittets "ikke i Overview" er dermed erstattet.
- **Diagnose af "Ufuldstændig" i Sales:** creator 1 havde i perioden 12 ledger-rækker. 4 rækker fra en ordre oprettet efter migration 8 har snapshot med andel og gemt moms (1,67 + 1,67 + 1,67 + 2,00). 6 rækker fra ordrer oprettet 2026-10-01 og 2026-10-07 er registreret før snapshots og gemt moms fandtes. 2 rækker (ordrelinjer oprettet 2026-10-01 og 2026-10-08 for et produkt, der først senere fik creatoren) fik ledger- og momsrækker ved en senere synkronisering, men intet snapshot, fordi snapshottet kun tages, når ordrelinjen oprettes, og kun når produktet da har en creator (ADR-047). Status `incomplete` er derfor korrekt og ikke en fejl i hook, ledger, beregning eller cache. Der gættes ingen andel bagud; en eventuel tilbagevirkende tildeling ville kræve en ny, eksplicit og auditeret forretningsbeslutning.

### Note 2026-10-09 (review): aktuel diagnose af "Ufuldstændig" på Merch Dashboard Local
Beslutningerne og den foregående note er uændrede; noten ovenfor beskriver tilstanden på sit tidspunkt (12 rækker).

Ved reviewet (kun læsning, SELECT og `wc_get_order`; ingen data ændret) havde creator 1 **14 ledger-rækker** i Sales' standardperiode (2026-09-10 til og med 2026-10-09, UTC), alle i DKK: **6 kendte og 8 ukendte**, og derfor status `incomplete` uden beløb.

- **6 kendte:** ordre 330 (linjerne 185–188) og ordre 333 (linjerne 190 og 191). De har snapshot med andel (1667 bps, kilde `creator`, 2 decimaler) og gemt moms (0,00).
- **6 ukendte uden både snapshot og gemt moms:** ordre 177 (linjerne 88, 89 og 91) og ordre 201 (linjerne 103–105). De er registreret, før gemt moms (migration 7) og snapshots med andel (migration 8) fandtes.
- **2 ukendte med gemt moms, men uden snapshot:** linje 90 (ordre 177) og linje 116 (ordre 217), begge for produkt 16. Snapshottet tages kun, når ordrelinjen oprettes, og kun hvis produktet da har en creator (ADR-047).
- Ordrerne 177, 201, 217 og 330 ligger i WooCommerce' papirkurv og tæller fortsat med (ADR-037: papirkurven ændrer intet). Ordre 333 har status `processing`. Hvem der har oprettet ordre 333, er ikke afklaret; den og dens ledger-data er ikke ændret eller undersøgt yderligere.

Ingen række er gjort til 0, og ingen andel er udledt af nuværende markup, ejerskab eller momsstatus.

---

# ADR-051: Admin-ordrehistorik for sales ledgeren (fase 22)

## Date
2026-10-09

## Status
Accepteret som ren visning (projektejerens beslutning 2026-10-09; se "Beslutning 2026-10-09: kun læsning" nederst). Oprindelig status: Delvist accepteret. Besluttet af projektejeren 2026-10-09 som opgave til fase 22 ("Admin UI for sales ledger and order history"). Visningen og diagnosen (pkt. 1–6) er implementeret. **Sletning af Merch Dashboard-data pr. ordre (pkt. 7) er ikke implementeret**, fordi den strider mod låste beslutninger; den afventer projektejerens beslutning. Ingen låst beslutning er ændret.

## Context
Admin skal kunne se, hvad Merch Dashboard har gemt pr. WooCommerce-ordre (ledger-hændelser, ordrelinjer, snapshots og gemt moms), og hvorfor en ordres profit er komplet, ufuldstændig eller ukendt. Opgaven bad også om sletning af pluginets data pr. ordre, men med instruktionen at stoppe og rapportere, hvis sletningen ville bryde en dokumenteret uforanderlighedsregel.

## Decision
1. **Side:** "Merch Dashboard → Order history" (`admin.php?page=merchboard-order-history`, `OrderHistoryPage`, WooCommerce-modulet), kun med WooCommerce. Undermenu under den eksisterende Merch Dashboard-menu; ingen ny capability: `merchboard_manage_creators` (samme som Sales på creatorens side). Andre afvises med `wp_die` 403. Siden er ren GET og skriver intet (ingen formularer med sideeffekt, ingen nonce nødvendig, ingen audit).
2. **Liste:** én række pr. ordre i ledgeren (`OrderHistory`), server-side pagineret (20 pr. side) og sorteret efter første ledger-dato, nyeste først. Kolonner: ordre-ID (link til detaljen), ledger-datoer (første/seneste), creators, valuta, hændelser/linjer (og antal `sale`-rækker), gemt nettobeløb, momsdata (rækker med gemt moms af alle) og profitdata (komplet med beløb, ufuldstændig eller ukendt med antal kendte og ukendte rækker). Filtre: ordre-ID, creator og profitstatus. Ugyldige parametre ignoreres med en notice. Én grupperet SQL på pluginets egne tabeller; profitbetingelsen og -formlen er de samme konstanter som i `LedgerCreatorProfits` (ADR-050), så listen og dashboardet aldrig kan være uenige.
3. **Detalje pr. ordre** (`OrderHistoryDetails`): WooCommerce-status og link (kun via CRUD; "Deleted in WooCommerce", hvis ordren ikke findes), ledgerens cyklusser (åbnet/lukket), ordrelinjer med deres snapshot (andel, kilde, momsstatus, eller "Missing"/"Unreadable"/"Withdrawn model") og alle ledger-hændelser med event-nøgle, type, korrektion, creator, linje, produkt, antal, netto, gemt moms og profit eller "Unknown" med årsag.
4. **Diagnose** (`ProfitDiagnosis`, `ProfitGap`): profitten kommer altid fra `RealizedProfit`; kun når den er ukendt, bestemmes én årsag i fast rækkefølge: intet snapshot, ulæseligt snapshot, snapshot fra den tilbagetrukne model, snapshot for en anden creator/produkt/variation/ordre/valuta, ingen gemt moms, moms i anden valuta, andet. Manglende data udfyldes aldrig, genberegnes aldrig fra nuværende indstillinger og vises aldrig som 0 (ADR-049).
5. **Ingen PII:** ingen kundedata, adresser, e-mails eller betalingsdata; kun ID'er, creatornavne, produkt-ID'er, beløb og status.
6. **Ingen nye tabeller, kolonner eller indexes.**
7. **Sletning af pluginets data pr. ordre: ikke implementeret.** Den ville fjerne rækker i `merchboard_sales` og `merchboard_sales_cycles` (ordrens `order_id`), `merchboard_sales_tax` (rækkernes `event_key`) og `merchboard_sales_line_pricing` (ordrens `order_item_id`) og invalidere salgscachen. Det strider mod:
   - ADR-037 pkt. 2 (ledgeren er append-only) og pkt. 8 (permanent sletning af en ordre registreres som reversal, og historikken bevares);
   - ADR-038 pkt. 5 (historiske ledger-rækker slettes eller ændres aldrig);
   - ADR-047 (snapshots er INSERT-only og uforanderlige);
   - ADR-048 (gemt moms er append-only);
   - ADR-023/026 (audit er append-only; en sletning skal kunne forklares bagefter).
   Desuden: findes WooCommerce-ordren stadig, registrerer næste synkronisering dens rækker igen ud fra den aktuelle tilstand, men uden snapshot (det tages kun ved `woocommerce_new_order_item`), så profitten bliver permanent ukendt. Sletningen kræver derfor en ny ADR og en eksplicit forretningsbeslutning.

## Alternatives considered
- **Sletning trods ADR'erne:** fravalgt; opgaven krævede stop ved konflikt.
- **WP_List_Table:** fravalgt for at holde én grupperet SQL med HAVING-filter og egen paginering; siden følger de eksisterende server-renderede afsnit.
- **Diagnose i SQL:** fravalgt; detaljen bruger de samme PHP-klasser (`RealizedProfit`) som beregningen, så årsagen aldrig afviger fra resultatet.

## Reason
Admin får indsigt i præcis det, pluginet har gemt, og hvorfor profitten mangler, uden at historikken kan ændres.

## Security
- Capability tjekkes i menuen og i `render()`; ingen skrivninger, så ingen nonce eller audit.
- Alle parametre valideres (positive heltal, kendt status); output escapes.
- WooCommerce læses kun via `wc_get_order` (HPOS-sikkert) og ændres aldrig.

## Migration/data implications
Ingen.

## Consequences
- Ny undermenu "Order history".
- Åben beslutning: sletning pr. ordre. Forslag, hvis projektejeren vil have den: en ny ADR, der udtrykkeligt undtager ADR-037/038/047/048; en egen capability; POST med nonce og indtastet ordre-ID som bekræftelse; én transaktion over de fire tabeller; audit-posten med antal slettede rækker pr. tabel (ingen beløb eller kundedata); kun tilladt, når WooCommerce-ordren ikke længere findes (eller med en vedvarende "registrér ikke igen"-markering); invalidering af salgscachen for de berørte creators.

## Related
ADR-023, ADR-026, ADR-037, ADR-038, ADR-040, ADR-047, ADR-048, ADR-049, ADR-050.

### Beslutning 2026-10-09: kun læsning
Projektejeren har besluttet den åbne del (pkt. 7): **fysisk sletning af ordrehistorik er ikke en del af fase 22.**

- Append-only- og snapshotreglerne i ADR-037, ADR-038, ADR-047 og ADR-048 gælder uændret; der indføres ingen undtagelse.
- Der slettes ingen rækker i `merchboard_sales`, `merchboard_sales_cycles`, `merchboard_sales_tax` eller `merchboard_sales_line_pricing`, og der indføres ingen vedvarende "ignorér/registrér ikke igen"-markering.
- WooCommerce-ordrer røres ikke.
- Historiske rækker uden tilstrækkeligt snapshot forbliver ukendte; profit udledes aldrig af nuværende markup, nuværende creator-ejerskab eller nuværende momsstatus.
- Siden forbliver ren visning med de eksisterende capability-tjek, validering, escaping, paginering, filtre og diagnoser. Teksterne siger nu, at historikken er append-only og aldrig ændres eller slettes (ikke blot "ikke her"), og en test sikrer, at siden ingen POST-formular, nonce, `admin-post`-handling eller sletteknap har.
- Forslaget i pkt. 7 og "Åben beslutning" under Consequences er dermed ikke længere åbne. De bevares som historik. En eventuel sletning senere kræver en ny ADR.

### Beslutning 2026-10-10: gamle ordrer skjules i visningen
Projektejeren ønskede at "cleare" de gamle ordrer fra ordrehistorikken og valgte at skjule dem i visningen frem for at slette dem. Beslutningen fra 2026-10-09 og ADR-037/038/047/048 er uændrede.

- Listen viser som standard kun ordrer med profitdata: mindst én række med snapshot med andel og gemt moms (status komplet eller ufuldstændig, filterværdien `with_data`). Ordrer, hvor ingen række har profitdata (status ukendt), skjules.
- En notits viser antallet af skjulte ordrer med linket "Vis alle ordrer" (`status=all`). Filteret har valgene "Alle ordrer", "Med profitdata", "Komplet", "Ufuldstændig" og "Ukendt". En skjult ordre kan stadig åbnes direkte.
- Kun visningen ændres: intet slettes, markeres eller gemmes, og Sales, Overview, `/me`-endpoints og creator-profit er uændrede. Der er ingen indstilling og ingen vedvarende tilstand.
- En ny ordre, hvis linjer blev oprettet, før produktet havde en creator, har heller ingen profitdata og skjules også som standard; notitsen nævner begge årsager.

### Note 2026-10-10: sletning af en ordres historik er besluttet i ADR-052
Projektejeren har ændret beslutningen fra 2026-10-09 om, at fysisk sletning ikke er en del af fase 22: admin skal kunne slette en testordres historik helt. Det er besluttet og afgrænset i ADR-052. Teksten ovenfor bevares som historik; siden er ikke længere ren visning, men selve visningen og filtrene skriver stadig intet.

---

# ADR-052: Sletning af én ordres historik, fx en testordre (fase 22)

## Date
2026-10-10

## Status
Accepteret. Besluttet af projektejeren 2026-10-10: "det skal være muligt for admin at kunne helt slette en ordre uden den fremgår, da der nogle gange skal køres en testordre igennem", med valget "når ordren er i papirkurv/slettet". Erstatter beslutningen i ADR-051 (note 2026-10-09) om, at fysisk sletning ikke er en del af fase 22. **Udtrykkelig, afgrænset undtagelse** fra append-only-reglerne i ADR-037 pkt. 2 og 8, ADR-038 pkt. 5, ADR-047 og ADR-048; de ADR'er er ellers uændrede og omskrives ikke.

## Context
Testordrer, der køres igennem butikken, registreres som rigtigt salg og indgår i creatorens Sales, Overview og profit. Ledgeren er append-only, og en permanent slettet WooCommerce-ordre registreres som en reversal, så den stadig fremgår af historikken. Admin skal kunne fjerne sådan en ordre helt.

## Decision
1. **Hvad slettes:** for én ordre alle Merch Dashboards egne rækker med ordrens `order_id`: `merchboard_sales` (ledger-rækker inkl. refunds, reversals og korrektioner), `merchboard_sales_cycles`, `merchboard_sales_tax` og `merchboard_sales_line_pricing`. Intet andet: ingen WooCommerce-ordre, ordrelinjer, refunds, produkter, priser eller WooCommerce-tabeller, ingen andre ordrer og ingen audit-records.
2. **Betingelse:** kun når WooCommerce-ordren ligger i papirkurven eller ikke længere findes (`OrderStatusLookup::erasable_state()`, via `wc_get_order()`). Begge tilstande springes over af synkroniseringen (ADR-038 Q8), så historikken ikke registreres igen. Gendannes ordren senere fra papirkurven, registreres den igen ud fra sin aktuelle tilstand uden snapshot (profit ukendt); det står i UI'et. Der indføres ingen "registrér ikke igen"-markering.
3. **Adgang:** ny capability `merchboard_delete_order_history` (kun administratorer, `RoleManager::VERSION` 4). At se ordrehistorikken kræver fortsat `merchboard_manage_creators`.
4. **Request:** `admin-post.php?action=merchboard_delete_order_history` (`OrderHistoryActions`), kun POST og kun for indloggede: capability (403), nonce bundet til ordren (403), ordre-ID'et indtastet som bekræftelse, derefter `OrderHistoryEraser`. Post/Redirect/Get med en besked. Ingen AJAX, REST eller `nopriv`.
5. **Konsistens:** sletningen sker under ledgerens ordrelås (samme som synkroniseringen) og i én transaktion (`SalesRepository::erase_order()`); betingelsen tjekkes igen under låsen. Hver DELETE er bundet til låsens forbindelse, ligesom ledgerens INSERTs. Audit-posten skrives i samme transaktion: fejler den, rulles sletningen tilbage. Efter COMMIT fornyes salgscachen for de berørte creators.
6. **Audit:** `order_history_deleted` med aktøren, ordre-ID, WooCommerce-tilstanden (`trash`/`deleted`), antal slettede rækker pr. tabel og de berørte creator-ID'er. Ingen beløb og ingen kundedata. Audit-records slettes aldrig (ADR-023).
7. **UI:** på ordrens side i "Order history" vises afsnittet "Slet gemt historik" kun med capability'en: en forklaring, hvis ordren stadig er aktiv i WooCommerce, ellers en formular med advarsel og indtastning af ordre-ID'et. Ingen massesletning og ingen "slet alt".

## Alternatives considered
- **Sletning uanset WooCommerce-status med en "registrér ikke igen"-markering:** fravalgt af projektejeren; en rigtig ordre kunne udelukkes ved en fejl.
- **Kun når WooCommerce-ordren er permanent slettet:** fravalgt; papirkurven er nok, fordi synkroniseringen springer den over.
- **Kun skjule i visningen (ADR-051, note 2026-10-10):** bevaret som standardfilter, men fjerner ikke ordren fra creatorens salg og profit.

## Reason
Testordrer skal kunne fjernes helt fra creatorens tal, uden at Merch Dashboard rører WooCommerce, og uden at historikken for andre ordrer kan påvirkes.

## Security
- Egen capability, nonce pr. ordre, indtastet bekræftelse, kun POST og kun admin-post for indloggede.
- Ordre-ID'et valideres som positivt heltal; ingen anden input bruges.
- Audit i samme transaktion; tekniske fejl logges kun med ordre-ID og fejltype.

## Migration/data implications
Ingen migration, ingen nye tabeller, kolonner eller indexes. `RoleManager::VERSION` 4 giver administratorer den nye capability ved næste request; opt-in-uninstall fjerner den som de øvrige.

## Consequences
- Creatorens Sales, Overview, Products, Orders og profit ændres for den slettede ordre (den forsvinder). Det er hensigten.
- Historiske rapporter for perioden ændres; audit-posten dokumenterer, hvem der slettede hvad.
- Sletningen kan ikke fortrydes.

## Related
ADR-023, ADR-037, ADR-038, ADR-040, ADR-047, ADR-048, ADR-049, ADR-050, ADR-051.

**Note 2026-10-11 (D5, ADR-060):** sletning afvises nu, når ordrens historik indgår i et afregningsbilag (fejlkode `settled`); ellers uændret.

---

# ADR-053: Salg vises inkl. moms (fase 22)

## Date
2026-10-10

## Status
Accepteret. Besluttet af projektejeren 2026-10-10: "Den skal stadig vise salget på både overblik og salgssiden inkl. moms i stedet for ekskl. moms." Ændrer visningen fra ADR-040 pkt. 2 og 14 (nettosalg ekskl. moms); ADR-040's ledger-definitioner og de eksisterende API-felter er uændrede.

## Context
Creatorens Overview og Sales viste "Nettosalg (ekskl. moms)" fra ledgerens `net_amount`. Projektejeren vil se det beløb, kunderne betalte, inkl. moms. Den faktiske moms pr. ledger-række er gemt siden schema-version 7 (ADR-048); ældre rækker har ingen.

## Decision
1. **Beløb inkl. moms** = rækkens `net_amount` + rækkens gemte faktiske moms i `merchboard_sales_tax` (samme rækkevalg, perioder, fortegn og valutaregler som ADR-040). Ingen sats og ingen genberegning.
2. **Manglende moms:** har en række i perioden ingen gemt moms i rækkens valuta, er beløbene inkl. moms for hele valutaen ukendte (`null`), og `vat.status` er `incomplete` med antallet af rækker. Manglende moms regnes aldrig som 0, og der blandes aldrig grundlag i en valuta.
3. **API:** additive felter i `/me/sales` (`totals.*_incl_vat`, `vat`, `series[].net_sales_incl_vat`, `products[].net_sales_incl_vat`); de eksisterende felter ekskl. moms er uændrede. Cacheformat `v3`.
4. **Visning:** Overview, Sales (nøgletal, graf, tabel) og admin-afsnittet Sales viser "Salg (inkl. moms)", når momsen er komplet, ellers "Nettosalg (ekskl. moms)" med noten "Momsen mangler for nogle ældre salg i perioden, så beløbene vises ekskl. moms." Forklaringen siger "inkl. moms, ekskl. fragt og gebyrer".
5. **Uændret:** ledgeren, enheder, ordrer, profit (ADR-049/050) og ordrehistorikken.

## Alternatives considered
- **Beregne moms med en sats:** fravalgt; det betalte beløb skal komme fra WooCommerce' faktiske moms (ADR-048).
- **Blande inkl. og ekskl. moms i samme valuta:** fravalgt; tallene ville ikke kunne sammenlignes.
- **Vise begge beløb:** fravalgt af projektejeren ("i stedet for").

## Reason
Creatorer ser det beløb, kunderne betalte, uden at historik uden moms vises forkert.

## Security
Uændret adgangsmodel (`CreatorContext`, kun creatorens rækker); kun pluginets egne tabeller læses; ingen kundedata.

## Migration/data implications
Ingen migration. Statistikforespørgslerne joiner `merchboard_sales_tax` på `event_key` (primærnøgle); ingen nye indexes.

## Consequences
- Hvis WooCommerce ikke beregner moms (moms slået fra), er den gemte moms 0, og beløbet inkl. moms er lig beløbet ekskl. moms.
- Perioder med salg fra før schema-version 7 vises ekskl. moms med noten.

## Related
ADR-037, ADR-040, ADR-041, ADR-048, ADR-049, ADR-050.

---

# ADR-054: Optjent payout og disponibelt beløb (fase 23)

## Date
2026-10-10

## Status
Accepteret. Godkendt af projektejeren 2026-10-10 sammen med D1 og D2 (rapporten [reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md), afsnit 3, 15.2, 15.3 og 16.1). Bygger på planlægningsbeslutning 2, 3 og 12 (afsnit 1). Trin 23.2 implementerer optjent payout; reservationer og gennemførte payouts (ADR-055) er ikke besluttet. **Note 2026-10-10:** D6 (afregningsstarten gemmes i `merchboard_creators.payout_start_at`) og D3 (afregningsstarten kan ændres med audit, indtil creatoren har et afregningsbilag, og er derefter låst; låsen følger med bilagene i trin 23.8) er godkendt af projektejeren; ADR-055 er accepteret samme dag.

## Context
Creatorer skal kunne anmode om udbetaling af det, de har optjent efter ADR-049. Beløbet skal kunne beregnes deterministisk fra ledgeren uden at gætte på ukendte data, uden at udbetale for meget ved refunds og uden at medregne historik fra før en eksplicit afregningsstart.

## Decision
1. **Optjent payout** pr. creator og valuta = Σ `RealizedPayout` (ADR-049) over ledger-rækker, der er i vinduet og frigivet. Heltal i 1/10 000; valutaer summeres og omregnes aldrig på tværs.
2. **Afregningsstart (D1):** uden afregningsstart tæller hele historikken. Med afregningsstart hører en række til vinduet, når **salgsrækken for samme ordrelinje og cyklus** (`s:<linje>:<cyklus>`) er sket på eller efter afregningsstarten. Et salg fra før afregningsstarten og dets refunds, reversals og korrektioner udelukkes derfor sammen. Mangler salgsrækken, kan rækken ikke placeres og er ukendt (blokerer). Afregningsstarten gives til aggregeringen som parameter; hvor den gemmes og hvornår den kan ændres, er ikke besluttet (D3, D6).
3. **Karens (D2):** en række med payout **< 0** tæller fra sin egen `occurred_at`; en række med payout **≥ 0** tæller, når `occurred_at < nu − karens` (standard 14 dage, planlægningsbeslutning 2). Disponibelt kan derfor midlertidigt være lavere, når et salg i karens refunderes, men aldrig for højt.
4. **Ukendt blokerer:** en række i vinduet uden kendt payout (intet snapshot med andel, prisdecimaler eller momsstatus, ingen gemt moms i rækkens valuta, eller ingen salgsrække med afregningsstart) tælles som ukendt, uanset fortegn og karens. Én ukendt række gør valutaens beløb ukendt (`null`); den behandles aldrig som 0 og springes aldrig over.
5. **Saldo** (når ADR-055 er besluttet) = optjent − gennemført − reserveret; disponibelt = saldo, hvis > 0 og kendt, ellers 0; negativ saldo vises som udestående og modregnes i fremtidig optjening (planlægningsbeslutning 12).
6. **Implementering:** én SQL-aggregering (`LedgerCreatorPayouts`) på pluginets egne tabeller med de samme rækkebetingelser og den samme profitformel som `LedgerCreatorProfits` (ADR-050) plus payout-reglen; resultatet har samme form som profit (`ProfitSummary`: `complete`, `incomplete`, `unknown`). Ingen cache.

## Alternatives considered
- **D1 b) ordrelinjens første salg:** behandler et nyt salg i en senere cyklus efter en gammel dato. Fravalgt.
- **D1 c) rækkens egen dato:** en refund efter afregningsstart af et salg fra før ville trække saldoen ned for et salg, der aldrig indgik. Fravalgt.
- **D2: alle rækker venter på karens:** kan reservere beløb, som en kendt refund allerede har fjernet. Fravalgt.
- **D2: negative rækker følger deres salgs karens:** mere kompleks uden at forhindre for højt disponibelt. Fravalgt.

## Reason
Beregningen bruger kun eksisterende, uforanderlige ledger-data, kan aldrig udbetale for meget på grund af en kendt refund og gætter aldrig på ukendte data.

## Security
Kun creatorens egne rækker (`creator_id`), kun pluginets egne tabeller, ingen kundedata. Adgang og visning følger med ADR-055/058.

## Migration/data implications
Ingen migration og ingen nye indexes: salgsrækken findes via ordre, ordrelinje og cyklus (indexet på `order_id`).

## Consequences
- En række, der ikke kan beregnes, blokerer valutaens beløb, indtil den er afklaret, eller afregningsstarten udelukker den.
- Ledger-skader (en manglende salgsrække) blokerer kun, når der er en afregningsstart.

## Related
ADR-037, ADR-038, ADR-047, ADR-048, ADR-049, ADR-050.

---

# ADR-055: Payout-statusser, reservation og idempotens (fase 23)

## Date
2026-10-10

## Status
Accepteret. Godkendt af projektejeren 2026-10-10 (rapporten [reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md), afsnit 4, 5, 14.5 og 19.1). Bygger på planlægningsbeslutning 8, 9 og 10. Gavekort følger samme statusser, når ADR-057 er besluttet.

## Context
En creator skal kunne anmode om udbetaling af sit disponible beløb (ADR-054), og admin skal kunne behandle anmodningen. Samme beløb må aldrig reserveres eller udbetales to gange, heller ikke ved gensendte eller samtidige requests.

## Decision
1. **Statusser** for alle metoder: `pending` (anmodet og reserveret), `completed`, `rejected` og `cancelled`. Intet separat godkendelsestrin; ingen `issuing`.
2. **Overgange** kun fremad og kun fra `pending`: `completed` eller `rejected` (admin), `cancelled` (creatoren). Beløb, metode og creator ændres aldrig; rækker slettes aldrig. Hver overgang er en betinget UPDATE efter en læsning `FOR UPDATE`.
3. **Lås og transaktion:** anmodning, annullering, afvisning og gennemførelse kører under `GET_LOCK` pr. creator og i én `Transaction` med audit; hver skrivning har `CONNECTION_ID()`-vagt, og forbindelsen kontrolleres før COMMIT (mønstret fra ADR-024/038).
4. **Reservation:** `pending` er reservationen. Saldo = optjent − gennemført − reserveret (ADR-054); `completed`, `rejected` og `cancelled` frigiver reservationen. Saldoen beregnes på ny under låsen ved anmodning og ved gennemførelse.
5. **Idempotens:** creatorens anmodning bærer en nøgle (`UNIQUE(creator_id, idempotency_key)`); en gensendt anmodning returnerer den gemte. En gentaget adminhandling, der allerede er sket, svarer "allerede behandlet" uden ny audit; en anden handling på en afsluttet payout afvises.
6. **Validering:** beløb > 0, ≤ disponibelt og med højst butikkens decimaler; "hele beløbet" rundes ned til butikkens præcision. Ukendt saldo blokerer og er aldrig 0.
7. **Loft:** højst 3 ventende og 10 nye anmodninger (uanset senere status) pr. creator i 24 timer. Intet minimum.
8. **Gennemførelse:** dækker saldoen uden payoutens egen reservation ikke længere beløbet (fx efter en refund), eller er den ukendt, afvises gennemførelsen til manuel behandling; payouten forbliver `pending` og kan afvises.

## Alternatives considered
- **Separat godkendelsesstatus før udbetaling:** et ekstra trin uden gevinst; behandlingen er godkendelsen. Fravalgt.
- **Reservation af bestemte ledger-rækker:** kompleks og unødvendig med en saldomodel. Fravalgt.
- **Kun databasens unikke nøgler uden lås:** forhindrer ikke, at to anmodninger tilsammen overskrider saldoen. Fravalgt.

## Reason
Ingen dobbelt reservation eller udbetaling, også ved timeout, dobbeltklik og samtidige requests, og ingen beslutning på grundlag af ukendte data.

## Security
Creatoren identificeres kun via `CreatorContext` af kalderen; fremmede payout-ID'er giver "ikke fundet". Admin-handlinger kræver `merchboard_manage_payouts` (ADR-058).

## Migration/data implications
Schema-version 9: `merchboard_payouts` (se DATABASE.md).

## Consequences
- REST (trin 23.4), dashboard (23.5) og admin-sider (23.6) bygger på disse services.
- En refund under behandling kan kræve, at admin afviser en anmodning.
- **Note 2026-10-11:** gavekort (ADR-057) følger de samme statusser; en gavekort-payout bliver kun `completed` ved registrering af et valideret kort, aldrig ved manuel gennemførelse.
- **Note 2026-10-12 (K6.1, låseprotokol; forberedende trin uden adfærdsændring):**
  - **Låseprotokol:** de godkendte payout-veje låser creator-rækken (`merchboard_creators`) med `FOR UPDATE` som transaktionens første sætning, før saldo, payout eller bilagsdata læses. Rækkefølgen er: den navngivne creator-lås (`GET_LOCK`), derefter `Transaction`, derefter creator-rækken. Låsen holdes til COMMIT eller ROLLBACK.
  - **Omfattede veje:** anmodning, annullering, afvisning, gennemførelse inkl. udstedelse af afregningsbilag (ADR-060), registrering af gavekort (ADR-057) og ændring af afregningsstarten (ADR-054 D3).
  - **Fælles hjælpefunktion:** `CreatorRowLock::acquire()`. Den afviser at låse, hvis den navngivne lås ikke er holdt.
  - **Ingen adfærdsændring:** alle veje holder allerede den navngivne lås for samme creator, så rækkelåsen giver ingen ny gensidig udelukkelse mellem dem. Den gør det muligt for en senere afgørelse, der låser flere creator-rækker (i stigende ID-orden) uden de navngivne låse, at vente på alle payout-veje for de creators.
  - **Endnu ikke implementeret:** sådanne udelukkelsesafgørelser findes ikke endnu.
  - **Uden for:** `SettlementDocuments::correct()`, synkroniseringen og ændring af karensperioden.
  - **Fælles rækkeregel:** samtidig bruger `LedgerCreatorPayouts::earned()` og `unsettled_rows()` samme rækkeregel (ADR-054 D1, D2 og ukendte rækker) via fælles private hjælpere. Offentlige konstanter og signaturer er uændrede.
  - **Ingen skemaændring.**
  - **Validering:** lokalt på MariaDB 10.11.19 og i CI på MySQL 8.0.46 (run `38281746123` for commit `015f4bb`, 2026-10-12: `PHP integration (MySQL)` grøn med 593 tests, 16397 assertions; alle fire jobs grønne).

## Related
ADR-024, ADR-038, ADR-049, ADR-054, ADR-056, ADR-058.

---

# ADR-056: Kryptering af bank- og PayPal-oplysninger (fase 23)

## Date
2026-10-10

## Status
Accepteret. Godkendt af projektejeren 2026-10-10. Bygger på planlægningsbeslutning 6 og 11.

## Context
Bank- og PayPal-oplysninger er nødvendige, mens en udbetaling venter, og må hverken lække via databasen, logs, audit eller lister.

## Decision
1. **Nøgle:** `MERCHBOARD_PAYOUT_KEY` i `wp-config.php`: 32 tilfældige bytes i base64. Nøglen afledes aldrig af WordPress' salts, gemmes aldrig i databasen og logges aldrig.
2. **Algoritme:** sodium `secretbox` (fra PHP's ext-sodium eller WordPress' sodium_compat); ciphertext = base64(nonce ‖ secretbox) med et `key_id` (hash-præfiks af nøglen) til senere nøgleskift.
3. **Lagring:** i `merchboard_payout_secrets`, adskilt fra `merchboard_payouts`. Ciphertext fjernes (`purged_at`), når payouten bliver `completed`, `rejected` eller `cancelled`. Oplysninger gemmes ikke til senere anmodninger.
4. **Uden gyldig nøgle** er bank og PayPal utilgængelige og afvises server-side. En ventende anmodning, der ikke kan dekrypteres, kan kun afvises.
5. **Visning:** overalt kun et maskeret hint ("•••• 1234", aldrig reg.nr.; "j•••@g•••.com"). Fulde oplysninger kun for en ventende payout og kun med `merchboard_view_payout_details` (ADR-058), audit-logget før visning.

## Alternatives considered
- **Nøgle afledt af WordPress' salts:** en rotation af salts ville gøre data ulæselige, og nøglen ville afhænge af hemmeligheder til andre formål. Fravalgt.
- **Kryptering i samme tabel:** enhver læsning af anmodninger ville også læse hemmeligheder. Fravalgt.
- **Ekstern hemmelighedstjeneste:** en ekstern service (ADR-016). Fravalgt.

## Reason
Følsomme oplysninger findes kun krypteret og kun så længe, de er nødvendige.

## Security
Kun administratorer med begge payout-capabilities kan se fulde oplysninger; ingen REST-route returnerer dem.

## Migration/data implications
Schema-version 9: `merchboard_payout_secrets` (se DATABASE.md). Ingen ny afhængighed (ADR-004).

## Consequences
- Et site uden nøgle kan ikke bruge bank eller PayPal, før administratoren har sat den.
- Nøgleskift kræver en senere procedure (genkryptering af ventende rækker).

## Related
ADR-004, ADR-016, ADR-055, ADR-058.

---

# ADR-058: Payout-capabilities og audit (fase 23)

## Date
2026-10-10

## Status
Accepteret. Godkendt af projektejeren 2026-10-10. Bygger på planlægningsbeslutning 7.

## Context
Payouts flytter penge og indeholder følsomme oplysninger. Adgangen skal være afgrænset, og hver ændring skal kunne spores uden at gemme hemmeligheder i audit.

## Decision
1. **Capabilities** (kun administratorer, `RoleManager::VERSION` 5; creators får dem aldrig):
   - `merchboard_manage_payouts`: afvise, registrere en gennemført udbetaling, sætte creatorens afregningsstart og karensperioden; senere køen og historikken.
   - `merchboard_view_payout_details`: sammen med den første, se fulde bank- og PayPal-oplysninger for en ventende payout.
2. **Audit-actions** (i samme transaktion som ændringen): `payout_requested`, `payout_cancelled`, `payout_rejected`, `payout_completed`, `payout_details_viewed`, `payout_start_changed` og `payout_settings_changed`. Gavekortets `payout_gift_card_registered` følger med ADR-057.
3. **Audit-indhold:** kun ID'er, beløb, valuta, metode og flag (`has_reason`, `has_reference`), samt gammel og ny værdi for indstillinger og afregningsstart. Aldrig konti, e-mails, hints, referencer, begrundelsestekst eller gavekortkoder.

## Alternatives considered
- **Genbruge `merchboard_manage` eller `merchboard_manage_creators`:** for bred; alle med creator-administration ville kunne udbetale. Fravalgt.
- **Én capability til både håndtering og fulde oplysninger:** strider mod planlægningsbeslutning 7. Fravalgt.

## Reason
Mindst mulig adgang til penge og følsomme data, og fuld sporbarhed uden at audit selv bliver en kilde til lækager.

## Security
Kontrolleres både i admin-handlingen (før nonce og input) og i servicen.

## Migration/data implications
Rolle-synkronisering ved næste request (ADR-022); opt-in-uninstall fjerner capabilities som de øvrige (ADR-025).

## Consequences
- Andre administratorroller end `administrator` skal have capabilities tildelt eksplicit.

## Related
ADR-022, ADR-023, ADR-025, ADR-055, ADR-056.

**Note 2026-10-11 (ADR-057 accepteret):** audit-actionen `payout_gift_card_registered` er indført med trin 23.7. Kontekst: payout-ID, beløb, valuta, metode, `provider` og `external_id` (kortets ID i pluginet); aldrig koden. Nøglerne indeholder bevidst ikke ordet "card", fordi logsanitizeren (`LogContext`) redigerer sådanne nøgler. Valget af gavekortplugin auditeres som `payout_settings_changed` med `setting = payout_gift_card_provider`.

---

# ADR-057: Payout-gavekort: manuel oprettelse, registrering bag `GiftCardProvider` (fase 23)

## Date
2026-10-11

## Status
Accepteret. Godkendt af projektejeren (057-1 til 057-4) som grundlag for trin 23.7 (rapporten [reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md), afsnit 8, 18 og 19.2). 057-2: payout-referencen i pluginets interne note er **ikke** et krav nu. 057-3: en adapter uden `reveal_code` er utilgængelig; ingen krypteret kopi af koden. 057-4: omfang = kontrakt, `FakeGiftCardProvider` (kun tests), registrering, creatorens visning og YITH-adapteren som kode; YITH-adapteren accepteres kun efter bestået runtime-test (bestået 2026-10-11 for registreringen, se Consequences). **Ikke godkendt til produktion:** G1–G3, R1 og ADR-059 er uafklarede.

## Context
Creators skal kunne vælge et gavekort til butikken som udbetaling. Kortet oprettes manuelt af en administrator i et gavekortplugin (YITH WooCommerce Gift Cards 4.38.0 er den anbefalede første integration), og Merch Dashboard må ikke blive afhængig af ét plugins interne klasser i payout-logikken (ADR-016: et plugin er en valgfri tredjepartsintegration, ikke en ekstern service).

## Decision
1. **Kontrakt `GiftCardProvider`** (kun læsning): `id()`, `label()`, `availability()` (`not_installed`, `inactive`, `unsupported_version`, `self_test_failed`), `find_by_code()` og `find_by_id()` (`null` = findes ikke), `reveal_code()` og `admin_url()`. `GiftCardSnapshot` indeholder ID, beløb og saldo i heltal (1/10 000), valuta, status (`active`, `disabled`, `expired`, `other`), udløb og `can_reveal_code`, aldrig koden. Fejl er `GiftCardProviderException` (`unavailable`, `ambiguous`, `invalid_data`, `read_failed`); ulæselige data er aldrig 0.
2. **Valg i Settings:** `payout_gift_card_provider` (standard: ingen). `GiftCardProviders` giver `not_configured`, `unknown_provider`, `unavailable` eller `available`. Gavekort kan kun anmodes om og registreres ved `available`; bank og PayPal er uafhængige. Merch Dashboard installerer, aktiverer eller konfigurerer aldrig et plugin.
3. **Anmodning:** metoden `gift_card` har ingen betalingsoplysninger og ingen række i `merchboard_payout_secrets`; ellers som ADR-055.
4. **Registrering** (admin-post, nonce bundet til payout og handling, `merchboard_manage_payouts`, kodefelt med `autocomplete="off"`): under creator-låsen og i én transaktion genlæses payouten `FOR UPDATE`, kortet læses ved koden og skal være præcis ét kort, ikke knyttet til en anden payout, aktivt, ikke udløbet, i payoutens valuta, med beløb = saldo = payout-beløbet (uden moms); creatorens saldo kontrolleres som ved manuel gennemførelse. Derefter `completed` med udbyder-ID og eksternt ID og audit `payout_gift_card_registered`. Samme kort på samme payout igen er "allerede registreret"; alt andet på en afsluttet payout afvises. `UNIQUE(gift_card_provider, gift_card_external_id)` håndhæver ét kort pr. payout også ved samtidige requests.
5. **Creatorens visning:** `GET /me/payouts/{id}/gift-card` (`no-store, private`), kun for creatorens egen gennemførte gavekort-payout, læst live (`find_by_id` + `reveal_code`); ellers 404, og 503 når kortet ikke kan vises nu (payouten forbliver `completed`).
6. **Koden** gemmes aldrig i Merch Dashboard: ikke i payouts, secrets, audit, logs, options, URL'er eller admin-lister.
7. **YITH-adapteren** (`YithGiftCardProvider`, id `yith-wcgc`): kun gratisversionen 4.38.x; selvtest af post-type og meta-nøgler; læser databasen direkte (pluginets egen klasse skriver meta ved læsning og ser kun publicerede kort); kode = posttitel; `publish` = aktiv, `ywgc-disabled`/`ywgc-dismissed` = deaktiveret; beløb kun som præcise decimaltal med højst butikkens decimaler (komma, float-rester, negative eller manglende værdier giver `invalid_data`); mangler `_ywgc_currency`, er kortet i butikkens valuta, og mangler `_ywgc_expiration`, udløber det ikke (verificeret: pluginets "Create Code" gemmer ingen af delene).

## Alternatives considered
- **Automatisk udstedelse via pluginets klasser:** trukket tilbage (planlægningsbeslutning 4).
- **WooCommerce-kupon som gavekort:** restværdien kan gå tabt. Fravalgt.
- **Krypteret kopi af koden:** unødvendig, når adapteren kan hente koden (057-3).

## Reason
Én lille, udskiftelig kontrakt; reglerne ligger i payout-logikken og gælder for enhver adapter; intet kort uden validering og ingen kode uden for pluginet og creatorens private visning.

## Security
Koden er en ihændehaverkode (G2): runtime-testen viste, at en gæst kan indløse den via Store API. YITH viser koder for alle med produktrettigheder. Kortets saldo kan ændres i pluginet uden for Merch Dashboards lås mellem læsning og COMMIT (kendt restrisiko).

## Migration/data implications
Schema-version 10 (`AddPayoutGiftCards`): `gift_card_provider`, `gift_card_external_id` og den unikke nøgle `gift_card` på `merchboard_payouts`. Eksisterende rækker ændres ikke.

## Consequences
- Runtime-test 2026-10-10/11 på Merch Dashboard Local (rapporten, afsnit 16.5): registrering, validering, idempotens, samtidighed og lækagesøgning bestået mod YITH 4.38.0.
- **G1 er ikke opfyldt (16.3):** admin-oprettede ordrer og REST-ordrer med kortet som kupon får rabat uden at saldoen fratrækkes eller ordren registreres på kortet. Payout-gavekort må ikke bruges i produktion, før det er løst eller håndhævet.
- **Note 2026-10-16 (G1, PR #2, `main` `950890c`; ikke en release):** `GiftCardProvider`-kontrakten er uændret. Ordreopslaget er en særskilt, valgfri grænseflade, `GiftCardOrderRegistry` (`order_registry_availability()`, `orders_paid_with()`), som `YithGiftCardProvider` implementerer; en adapter uden den virker som før, og opslaget vises som "ikke understøttet" (ejerbeslutning B4). YITH-opslaget kræver `YWGC_META_GIFT_CARD_ORDERS` = `_ywgc_orders`; konstanten påvirker ikke `availability()` og dermed ikke registreringen (B5). `PayoutGiftCardCouponGuard` afviser et kort, der er registreret på en gennemført payout, som kupon på ordrer i admin og via REST API v3, og afviser fail closed, når registrerede payout-kort ikke kan kontrolleres; kassen berøres ikke (B5). Værnet og visningerne afhænger ikke af G1-aktiveringen eller cutoff (B3), og pluginets registrering vises som pluginets, aldrig som bekræftet payout-status (B2). Kommissionsgrundlaget er uændret og ikke besluttet; G1 forbliver produktionsblokering. Ikke runtime-verificeret mod rigtig WooCommerce og YITH (rapportens afsnit 16.8).
- **G3:** ved annullering og refund af ordrer betalt via kuponfeltet (klassisk og blokcheckout) gendanner YITH ikke saldoen; kun YITH's egen formular gendanner.
- Kodeændringer i et andet gavekortplugin kræver en ny adapter og en ny runtime-test.

## Related
ADR-004, ADR-016, ADR-049, ADR-054, ADR-055, ADR-056, ADR-058, ADR-059.

---

# ADR-059: Opbevaring ved afinstallation: bevaret historik (B2) og afbrydelse ved ventende payouts

## Date
2026-10-12

## Status
Accepteret af projektejeren 2026-10-12 (B2, arkivering af creators, markøren `merchboard_restored_history` og afbrydelse af sletningen ved ventende payouts, mulighed 1). Supplerer ADR-025 og erstatter ADR-060 060-7 a.

**Ikke afklaret:** det juridiske grundlag og opbevaringsperioden for de bevarede persondata afventer revisor/jurist (R3); der er ingen automatisk sletning. Runtime-test af afbrydelsen på Local kræver en særskilt godkendelse. MySQL 8.0.46 er valideret i CI-run `38295031014` for commit `c100a67` (605 tests, 16.892 assertions; alle fire jobs grønne).

## Context
ADR-025 lod opt-in-afinstallationen slette alle pluginets tabeller, også payouts, afregningsbilag og audit-loggen. Bilag og udbetalinger er dokumentation, som ikke må forsvinde ved én handling. En geninstallation over bevarede data må hverken genaktivere gamle creator-konti eller vise historik til en forkert bruger. WordPress tilbyder ingen måde at afvise sletningen af ét plugin: `delete_plugins()` ignorerer, hvad `uninstall.php` returnerer, og sletter filerne bagefter (verificeret i WordPress 7.1's kode).

## Decision
1. **Bevares ved opt-in-afinstallation** (`Tables::retained_on_uninstall()`): `merchboard_creators`, `merchboard_audit_log`, `merchboard_payouts`, `merchboard_settlement_documents`, `merchboard_settlement_document_rows` og `merchboard_settlement_counters`.
2. **Slettes altid** med opt-in: `merchboard_payout_secrets` (de krypterede betalingsoplysninger), ledgeren, pricing- og momsdata, creator-meta og -kategorier, product- og ordremeta, roller, capabilities og options, inklusive schema-versionen. En geninstallation kører derfor alle migrationer igen hen over de bevarede tabeller.
3. **Arkivering:** før tabellerne droppes, sættes alle creators til `inactive` med `user_id = NULL`. Fejler det, droppes intet, og opt-in'en bevares. Der skrives ingen audit (ADR-025 gælder uændret).
4. **Markør:** afinstallationen skriver option'en `merchboard_restored_history` (`archived_at`, `max_creator_id`) efter arkiveringen og før tabellerne droppes. Det er den eneste option, der bevares.
   - Creators med ID til og med `max_creator_id` er arkiverede.
   - `Installer` udleder aldrig markøren. Ved frisk installation (schema-version 0) sletter den den kun, hvis creator-tabellen mangler. En opgradering rører den aldrig.
5. **Geninstallation understøtter kun historisk dokumentation.**
   - Genaktivering af arkiverede creators og normal payout-drift for dem er ikke understøttet.
   - Det er ikke blokeret teknisk (ingen migration, ingen hård blokering).
   - Det advares i Settings, på creator-redigeringssiden og i creator-listen ("archived on uninstall"): ledgeren genopbygges ud fra de nuværende produktkoblinger, så ordrer kan blive tilskrevet en anden creator end i de bevarede bilag.
6. **Ventende payouts (fail closed):**
   - Med opt-in tælles de ventende payouts (alle metoder) før enhver ændring.
   - Er der én, eller fejler optællingen, ændres intet, og `uninstall.php` afslutter slette-requesten, så WordPress beholder filerne. Mekanismen afhænger af requesten:
     - Plugins-skærmen: `wp_send_json_error()` med WordPress' egne felter.
     - WP-CLI: `WP_CLI::error()`.
     - Ellers: `wp_die()` med tilbagelink.
   - **Sideeffekt:** ved sletning uden JavaScript og i WP-CLI med flere plugins i samme request behandles plugins efter Merch Dashboard ikke.
   - **Forhåndsvarsel:** på Plugins-skærmen og ved opt-in-indstillingen i Settings, samt teknisk log.
   - At beskeden når frem, er ikke garanteret.
7. **Logfiltret** redigerer også nøgler med `account` og `registration`.

## Alternatives considered
- **A: slet alt som ADR-025:** uigenkaldeligt tab af bilag og udbetalingshistorik, og dubletter af bilagsnumre efter en geninstallation. Fravalgt.
- **B uden creators:** et nyt creator-ID kunne genbruge et arkiveret og arve dets payouts og bilag. Fravalgt til fordel for B2.
- **Bevare schema-versionen:** ville efterlade de slettede tabeller ugenskabte, fordi `Migrator` kun kører nyere versioner. Fravalgt.
- **Lade filerne slette ved ventende payouts og vise et varsel efter geninstallation:** varslet ses måske aldrig, og de krypterede oplysninger ville ligge tilbage uden plugin. Fravalgt.

## Reason
Dokumentationen for udbetalinger og afregninger bevares, uden at en geninstallation kan genskabe adgang eller vise historik til en forkert bruger, og uden at ventende udbetalinger efterlades uden plugin.

## Security
Bevarede data indeholder ingen fulde kontonumre eller PayPal-adresser (kun den maskerede angivelse, se SECURITY.md). De fritekstfelter, en administrator udfylder (`reference`, afvisningsbegrundelse), afviser betalingsoplysninger (`PayoutFreeText`, se SECURITY.md). Adgang efter geninstallation kræver capability, en koblet record og status `active` (ADR-007); arkiveringen fjerner koblingen.

## Migration/data implications
Ingen ny migration. Migration 1–11 skriver ingen data og ændrer ingen bevarede rækker, når de køres igen (`dbDelta()` og betingede `ALTER ... ADD`); testet på MariaDB 10.11 med byte-sammenligning og sammenligning af tabeldefinitionerne med en frisk installation (`ReinstallAfterUninstallTest`).

## Consequences
- Bevarede persondata (creatornavne, bruger-ID'er i payouts og audit, maskerede angivelser) ligger i databasen, indtil de fjernes manuelt; grundlag og periode afventer R3.
- Multisite: kun det aktuelle site (uændret).
- Fritekstvagten (`PayoutFreeText`), dens hjælpetekster og fejlbesked kom i et separat commit efter ADR-059 (commit B, `84f6f0c`). De danske oversættelser af ADR-059's og vagtens tekster kom i `121efd7`.

## Related
ADR-007, ADR-023, ADR-025, ADR-029, ADR-054, ADR-055, ADR-056, ADR-057, ADR-058, ADR-060.

---

# ADR-060: Afregningsbilag ved omvendt fakturering (fase 23)

## Date
2026-10-11

## Status
Accepteret. Godkendt af projektejeren 2026-10-11 (060-1 til 060-9, 060-7 = a) sammen med D5, D8 a, D9 a (præfiks `AFR-`), D10 a og D11 a (rapporten [reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md), afsnit 13 og register 16.1). **Foreløbig:** intet er juridisk eller regnskabsmæssigt godkendt; R1–R4 og ADR-059 er uafklarede og blokerer produktionsbrug.

## Context
Afregningen skal ifølge projektejerens oplysning fra SKAT (mundtlig) håndteres som omvendt fakturering: Merch Dashboard danner et afregningsbilag på creatorens vegne for kommissionen. Bilaget skal være sporbart til ordrer, beregning og payout og må aldrig ændres efter udstedelsen.

## Decision
1. **060-1 Udstedelse:** i samme transaktion og under samme creator-lås, som gør payouten `completed` (manuel overførsel og registrering af gavekort). Ingen gennemført payout uden bilag og intet bilag uden payout; en fejl ruller tæller, bilag, rækker og payoutens status tilbage. `UNIQUE(settlement_payout_id)`; en gentagen handling returnerer det eksisterende bilag.
2. **060-2 Indhold (D8 a: ét bilag pr. payout):** alle endnu ikke afregnede ledger-rækker for creatoren og payoutens valuta, som er frigivet efter D1/D2 på udstedelsestidspunktet; hver række højst i ét bilag (`UNIQUE(event_key)`). Periode fra forrige bilag (eller afregningsstarten) til udstedelsen. Bilaget viser kommission (Σ payout pr. række, ADR-049), overført saldo fra forrige bilag, udbetalt beløb og saldo efter bilaget; resten overføres til næste bilag. En ukendt række gør saldoen ukendt, og gennemførelsen afvises (ADR-054); den bliver aldrig 0.
3. **060-3 Datamodel (schema-version 11):** `merchboard_settlement_documents`, `merchboard_settlement_document_rows` (snapshot af hver rækkes værdier) og `merchboard_settlement_counters` (tællerrække pr. serie, låst og øget i transaktionen).
4. **060-4 Uforanderlighed:** bilag og rækker opdateres og slettes aldrig (undtagen opt-in-uninstall, 060-7) og genberegnes aldrig. "Korrigeret" afledes af et korrigerende bilag. D3: afregningsstarten låses, når creatoren har et bilag.
5. **060-5 Adgang:** creatoren ser og udskriver egne bilag (`GET /me/payouts/{id}/settlement-document`, `no-store`; udskriftsvenlig visning, ingen PDF-afhængighed); admin ser dem på payout-siden med `merchboard_manage_payouts`. Aldrig fulde konti, e-mails eller gavekortkoder.
6. **060-6 Audit:** `settlement_document_issued` og `settlement_document_corrected` med ID'er, bilagsnummer og payout.
7. **060-7 Uninstall (a):** tabellerne følger ADR-025 og slettes kun ved opt-in-uninstall. ADR-059 er uafklaret og en produktionsblokering. **Erstattet af ADR-059 (2026-10-12):** bilag, bilagsrækker og tællere bevares ved opt-in-uninstall, så nummerserien fortsætter efter en geninstallation.
8. **060-8:** ingen bilag med tilbagevirkende kraft for payouts gennemført før schema-version 11.
9. **060-9:** bilaget mærkes "Foreløbigt, ikke godkendt af revisor/SKAT".
10. **Nummerering (D9 a):** én fortløbende serie `AFR-000001` for afregningsbilag og korrigerende bilag, uden årlig nulstilling; tildeles først ved udstedelse.
11. **Indhold (D10 a):** kun eksisterende data: creatorens ID, visningsnavn og momsstatus; butikkens navn og WooCommerce-butiksadresse; payout-ID, metode og maskeret modtager eller gavekortets udbyder og ID; ingen nye personoplysninger.
12. **Rettelser (D11 a):** refunds og korrektioner efter et bilag indgår i næste bilag (fremadrettet modregning); fejl i et bilag rettes med et korrigerende bilag med henvisning (`UNIQUE(corrects_document_id)`, en ny rettelse retter det seneste korrigerende bilag). Datamodel og service i 23.8; admin-formularen kommer senere. Regnskabsreglen afventer R1.
13. **D5:** sletning af en ordres historik (ADR-052) afvises, når ordrens rækker indgår i et bilag.

## Alternatives considered
Periodiske bilag (D8 b), separate eller årlige nummerserier (D9 b/c), indsamling af nye stamdata nu (D10 b), kreditnota for hver refund (D11 c), undtagelse fra opt-in-uninstall nu (060-7 b). Fravalgt foreløbigt af projektejeren.

## Reason
Ét uforanderligt bilag pr. betaling er let at afstemme og spore; transaktionen og de unikke nøgler gør dobbelt afregning og dobbelte bilag umulige.

## Security
Creator-isolation via `CreatorContext` og ejerskab i SQL; admin kræver `merchboard_manage_payouts`; ingen hemmeligheder i bilag eller audit.

## Migration/data implications
Schema-version 11 (`CreateSettlementTables`). Ledgeren og payouts ændres ikke.

## Consequences
- Afregningsstarten kan ikke ændres, når creatoren har et bilag.
- En testordre, der indgår i et bilag, kan ikke længere slettes efter ADR-052.
- **Implementeret 2026-10-11 (trin 23.8):** `SettlementDocuments`/`SettlementRepository`, `LedgerCreatorPayouts::unsettled_rows()` (læses med `LOCK IN SHARE MODE`, så en samtidig ADR-052-sletning enten venter og afvises eller sker først), schema-version 11, `GET /me/payouts/{id}/settlement-document`, admin- og dashboardvisning. Korrigerende bilag bærer ingen beløb; beløbsændringer går fremad via ledgeren (D11). Hvis karensperioden ændres efter et bilag, kan bilagskædens overførte saldo afvige fra den aktuelle ADR-054-saldo; bilagene ændres ikke (kendt begrænsning).
- **Note 2026-10-13 (trin 24.2, adgang):** ordrehistorikken (`merchboard_manage_creators`) viser pr. ordre og ledger-række, om den er afregnet, og bilagsnummeret. Det er projektejerens bevidste valg og udvider 060-5 alene for nummer og optælling: bilagets indhold ses fortsat kun på payout-siden med `merchboard_manage_payouts`, og linket til udbetalingen vises kun med den capability.
- **Note 2026-10-16 (PDF og skabelonversion 2, projektejerens beslutning):** nye bilag udstedes med skabelonversion 2. Mærket "Foreløbigt, ikke godkendt af revisor/SKAT" (060-9) erstattes for dem af en neutral oplysning om skat og indberetning: creatoren er selv ansvarlig for at undersøge og opfylde sine forpligtelser over for Skattestyrelsen; bilaget er ikke skatterådgivning og ikke godkendt af en revisor eller Skattestyrelsen. Bilag med skabelonversion 1 bevarer deres mærkning og indhold. Som tillæg til 060-5 kan bilaget hentes som PDF (creator: `GET /me/payouts/{id}/settlement-document/pdf`; admin: "Hent PDF" på payout-siden via `admin-post.php`, `merchboard_manage_payouts` og nonce pr. payout). PDF'en dannes ved hver hentning ud fra det gemte, uforanderlige bilag og gemmes aldrig (ingen migration, ingen ny kolonne); samme bilag, skabelonversion og webstedsindstillinger giver samme bytes. Den laves af en minimal egen PDF-generator (`MerchBoard\Core\Pdf\PdfWriter`, standardfontene Helvetica med WinAnsi), så ADR-004 overholdes. Før PDF'en dannes, skal bilaget stemme med sine rækker (kommission, profit og saldo efter bilaget); ellers dannes ingen PDF. Gebyrer, tilbageholdelser og moms af kommissionen vises ikke, da datamodellen ikke har godkendte data for dem; rækkernes moms vises som "Moms på salget". Teksten er generel information, ikke juridisk rådgivning, og opfylder ikke i sig selv krav til selvfakturering; R1–R4 er fortsat uafklarede (formelle fakturakrav ved selvfakturering, moms af kommission, 20 %-reglen og aftalegrundlaget).
- Afregningsbilag er ikke godkendt af revisor eller SKAT; R1–R4 og ADR-059 blokerer produktionsbrug.
- **Note 2026-10-17 (R4):** aftalegrundlaget for omvendt fakturering er forretningsmæssigt afklaret med dokumenterede forbehold (ADR-061). Det er ikke en godkendelse af bilaget: bilaget og dets formuleringer er ikke gennemgået af SKAT, revisor eller advokat, og R1–R3 og ADR-059 er fortsat uafklarede og blokerer produktionsbrug.
- **Note 2026-10-17 (R1 og R2):** R1 er forretningsmæssigt afklaret med dokumenterede forbehold (ADR-062), og 20 %-reduktionen fjernes (ADR-063). Ved implementeringen erstattes D9 a for korrigerende bilag (nummer med suffiks til originalen), D10 a (manglende stamdata indsamles) og D11 a's korrigerende bilag uden beløb (rettelsesbilag med beløb) fremadrettet; udstedte bilag ændres ikke. D9 a og D11 a er erstattet for nye korrigerende bilag ved implementeringen af K10 og K15 (2026-10-18, skabelonversion 5, committet): et rettelsesbilag nummereres ud fra originalen (`AFR-000001-K1`) og angiver beløb før og efter rettelsen, forskellen og årsagen; korrigerende bilag uden beløb kan ikke længere udstedes, og tidligere udstedte bevares uændret (ADR-062, Consequences). D10 a er erstattet for nye bilag ved implementeringen af K09 (2026-10-17, skabelonversion 4, committet): stamdata registreres af en administrator og kopieres ind i bilaget (ADR-062, Consequences). R2 trin 1 er implementeret: nye bilag beregnes uden 20 %-reduktionen (`calculation_version` `adr063-adr054-v1`). R1 og R2 blokerer produktionsbrug, indtil den besluttede implementering er gennemført.

## Related
ADR-025, ADR-037, ADR-038, ADR-049, ADR-052, ADR-054, ADR-055, ADR-057, ADR-058, ADR-059, ADR-061, ADR-062, ADR-063.

---

# ADR-061: Aftalegrundlag for omvendt fakturering: forretningsmæssig afklaring med forbehold (R4)

## Date
2026-10-17

## Status
Accepteret som forretningsbeslutning af projektejeren 2026-10-17. **R4: forretningsmæssigt afklaret med dokumenterede forbehold.** Beslutningen er ikke en juridisk, momsmæssig eller regnskabsmæssig godkendelse af modellen og lukker ingen andre blokeringer (R1–R3, G1–G3 og ADR-059's åbne dele er uændrede). Supplerer ADR-060. **Ændret af ADR-092 (2026-11-06):** eksisterende creators skal ikke acceptere standardaftalen, og selvoprettede creators accepterer aftalepapiret digitalt i Merch Dashboard (pkt. 4 og 5).

## Context
R4, aftalegrundlaget for omvendt fakturering ([reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md), afsnit 13.6 punkt 11 og 13.7), afventede ekstern afklaring hos revisor eller jurist. Grundlaget for omvendt fakturering er projektejerens gengivelse af en mundtlig vejledning fra SKAT (rapportens afsnit 13; ADR-060). Vilkårene for samarbejdet med creators (streamere) er hidtil gennemgået mundtligt, og aftaler indgås uden for Merch Dashboard; pluginet har intet accept-flow (13.7).

## Decision
1. **Grundlag:** virksomheden baserer sin model for omvendt fakturering på den mundtlige vejledning fra SKAT. Ifølge projektejerens gengivelse af vejledningen skal udbetalingerne håndteres ved omvendt fakturering, og der må ikke beregnes moms på udbetalingen til en creator, der ikke er momsregistreret. SKAT har ikke stillet konkrete krav til standardaftalens indhold og har ikke gennemgået afregningsbilagene. Oplysningerne er projektejerens gengivelse af en mundtlig vejledning, ikke en verificeret skriftlig afgørelse.
2. **Ingen yderligere vurdering:** virksomheden indhenter ikke yderligere skriftlig vurdering fra revisor eller advokat af R4.
3. **Standardaftale (virksomhedens planlagte model):** en skriftlig standardaftale samler de vilkår, der hidtil er gennemgået mundtligt med creators, og bruges også som grundlag for nye samarbejder.
   - Aftalen omfatter provision (kommission) fra produktsalg. Andre betalingstyper, fx bonusser og sponsorater, er ikke omfattet.
   - Den individuelle provisionssats fastlægges særskilt for den enkelte creator; virksomheden beregner salg og provision ud fra den aftalte sats.
   - Aftalen gælder som udgangspunkt, indtil samarbejdet afsluttes.
   - Væsentlige ændringer skal accepteres skriftligt igen; mindre ændringer kan meddeles skriftligt.
   - Ved samarbejdets afslutning foretages en endelig afregning af optjent provision.
   - Afregningsbilaget sendes til creatoren, normalt på udbetalingsdatoen.
4. **Overgang (virksomhedens valgte arbejdsgang og plan):** eksisterende creators skal acceptere standardaftalen før næste udbetaling; nye creators, før samarbejdet starter. Accepten dokumenteres skriftligt, så den kan findes igen. Det er en arbejdsgang, ikke en verificeret ret til at tilbageholde betalinger (forbehold 4 og 5).
5. **Uden for pluginet:** standardaftalen og accepterne håndteres og opbevares uden for Merch Dashboard (13.7). Beslutningen ændrer ingen kode: pluginet registrerer og kontrollerer ikke accept, og det sender ikke bilag (bilaget gøres tilgængeligt for creatoren, når payouten gennemføres, ADR-060). Digital registrering af accept er fortsat kun en overvejelse (ROADMAP, "Senere").

## Alternatives considered
Skriftlig vurdering fra revisor eller advokat af aftalegrundlaget før produktionsbrug (rapportens afsnit 13.6, punkt 11). Fravalgt af projektejeren.

## Reason
Projektejerens forretningsbeslutning: modellen baseres på den modtagne mundtlige vejledning fra SKAT, og de hidtil mundtlige vilkår skriftliggøres i en standardaftale, uden yderligere skriftlig vurdering.

## Consequences
- R4 har status "forretningsmæssigt afklaret med dokumenterede forbehold" (rapportens register 16.1). R4 er ikke betinget af yderligere rådgivning; forbeholdene nedenfor bevares i dokumentationen.
- **Forbehold (uafklarede forhold):**
  1. De eksisterende mundtlige aftaler og beskeder er ikke konkret vurderet i forhold til kravene til omvendt fakturering.
  2. Standardaftalens nødvendige indhold er ikke særskilt fagligt valideret.
  3. Det eksisterende afregningsbilag og dets formuleringer (ADR-060, skabelonversion 1 og 2) er ikke gennemgået eller godkendt af SKAT, revisor eller advokat.
  4. Det er ikke konkret afklaret, hvordan manglende accept håndteres i eksisterende samarbejder.
  5. Det er ikke konkret afklaret, hvordan allerede optjent provision håndteres, hvis en creator ikke accepterer den nye aftale.
  6. Momsbehandlingen af ikke-momsregistrerede creators (punkt 1) bygger på projektejerens gengivelse af SKAT's mundtlige vejledning og er ikke en selvstændig validering af den samlede regnskabsmodel.
- **Andre blokeringer er uændrede:** R1 (moms, momstekst, dokumenttyper, formkrav, bogføring og gavekortbehandling), R2 (20 %-reglen, ADR-049), R3 (opbevaring), G1–G3 og ADR-059's åbne dele lukkes ikke. Forbehold 3 og 6 overlapper R1 og R2. R4's afklaring dokumenterer ikke, at juridiske, momsmæssige eller regnskabsmæssige krav er opfyldt.
- Ingen kode-, schema- eller API-ændringer.

## Related
ADR-049, ADR-059, ADR-060; [reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md), afsnit 13.6, 13.7 og 16.1.

---

# ADR-062: Moms, afregningsbilag, rettelser og payout-gavekort: forretningsmæssig afklaring med forbehold (R1)

## Date
2026-10-17

## Status
Accepteret som forretningsbeslutning af projektejeren 2026-10-17. **R1: forretningsmæssigt afklaret med dokumenterede forbehold.** Der indhentes ingen yderligere skriftlig vurdering fra revisor eller advokat, og en sådan vurdering er ikke en betingelse for afklaringen. Beslutningen er ikke en juridisk, skattemæssig eller bogføringsmæssig validering. **Delvist implementeret:** K05 og K12 (moms af kommissionen og visningen på bilaget, committet 2026-10-17), K06 (historik over momsstatus, committet 2026-10-17) K09 (stamdata på bilaget, 2026-10-17, committet) og K10/K15 for rettelsesbilag (nummerering ud fra originalen og rettelsesbilag med beløb, 2026-10-18, committet) er implementeret og testet automatisk; af K09 er visningen af manglende stamdata runtime-verificeret (Local, 2026-10-18, uden skrivninger), og skrivevejene er afprøvet af projektejeren samme dag og bekræftet som virkende (kun delvist teknisk dokumenteret, se statusnoten 2026-10-18), mens K10/K15 ikke er runtime-verificeret; CI er grøn på MySQL 8.0.46 (run `39137073798` for commit `cbe55d1`, 2026-10-18); de øvrige beslutninger kræver tekniske ændringer (Consequences). Indtil de er implementeret og testet, blokerer R1 fortsat produktionsbrug. Supplerer ADR-048 og ADR-061 og erstatter fremadrettet, ved implementeringen, ADR-060 D9 a for korrigerende bilag, D10 a og D11 a's korrigerende bilag uden beløb. Udstedte bilag ændres ikke. **Statusnote 2026-10-18 (validering og produktion):** projektejeren oplyser, at afregningsbilaget med skabelonversion 6 (ADR-064) er valideret efter en samtale med SKAT og er tilladt, og har besluttet, at Payouts må bruges i produktion. Grundlaget er projektejerens gengivelse af en mundtlig samtale; der foreligger ingen skriftlig afgørelse i repoet, og revisor eller advokat har ikke vurderet bilaget. Det er ikke oplyst, om valideringen også omfatter rettelsesbilag (skabelonversion 5) eller ældre skabelonversioner. Efter projektejerens beslutning blokerer R1 ikke længere brugen af Payouts med bank og PayPal; de ikke-implementerede R1-punkter (bl.a. gavekortdokumenter og regulering af mindre fejl) er uændret ikke implementeret, og G1–G3 (payout-gavekort) og ADR-059 er fortsat uafklarede. Version 1.0.0 (`f014e77`) er installeret og aktiveret i produktion af projektejeren 2026-10-18 uden fejl (oplyst af projektejeren; ikke verificeret af AI-agenter, som ikke har adgang til produktion).

## Context
R1 ([reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md), afsnit 13.6, 15.8 og 16.1) omfattede moms, momstekst, dokumenttyper, bogføring og gavekortbehandling og afventede revisor eller SKAT. Projektejeren har besvaret afklaringsspørgsmålene i en samtale uden for repoet; beslutningerne nedenfor er projektejerens sammenfatning, givet direkte 2026-10-17. Grundlaget for momsbehandlingen er projektejerens gengivelse af SKAT's mundtlige vejledning (rapportens afsnit 13; ADR-061 punkt 1), ikke en verificeret skriftlig afgørelse. Krav-ID'erne K05–K21 stammer fra R1-revisionen 2026-10-17.

## Decision
1. **Lukkevej:** R1 afklares forretningsmæssigt med dokumenterede forbehold, som R4 (ADR-061).
2. **K05, moms af kommissionen:** den aftalte kommission er inklusive moms, hvor der beregnes moms. Ved 25 % er 1.000 kr. inkl. moms lig 800 kr. ekskl. moms plus 200 kr. moms. For ikke-momsregistrerede creators beregnes ingen moms af kommissionen. Det er projektejerens valgte forretningsmodel.
3. **K06, momsstatus:**
   - Den historiske salgsberegning bruger creatorens momsstatus på salgstidspunktet. Bilaget viser også status ved udstedelsen.
   - Historikken over momsstatus bevares: status, gyldighedsdato, registrerings- eller kontroldato, dokumentationsreference, administrator, tidspunkt og begrundelse. Statusændringer kan spores og gennemgås særskilt.
   - En ændring eller rettelse af historisk status ændrer aldrig automatisk historiske beregninger, bilag eller payouts.
4. **K09, stamdata:** relevante manglende virksomheds- og creatoroplysninger indsamles og tilføjes bilaget. Udgangspunktet er kandidaterne i rapportens afsnit 13.2 (creatorens navn, adresse og CVR/SE-nr.; virksomhedens navn, adresse og CVR). Den konkrete feltliste fastlægges ved implementeringen.
5. **K10, dokumenter og nummerering:**
   - Ét afregningsbilag pr. payout i `AFR`-serien (uændret, D8).
   - Et rettelsesbilag refererer til originalen og nummereres ud fra den, fx `AFR-001-K1` og `AFR-001-K2`.
   - Et payout-gavekort får et særskilt gavekortdokument i en egen serie, fx `GAV-001`.
   - Det præcise talformat for suffikser og den nye serie fastlægges ved implementeringen. Udstedte numre (`AFR-000001` …) ændres ikke.
6. **K12, moms på bilaget:** moms på produktsalget holdes adskilt fra moms af kommissionen. Når der beregnes moms af kommissionen, vises kommission ekskl. moms, momssats, momsbeløb og kommission inkl. moms. For en ikke-momsregistreret creator vises intet momsbeløb af kommissionen, der kan misforstås.
7. **K15, rettelser:**
   - Små fejl kan reguleres på en senere afregning med en tydelig forklaring.
   - Væsentlige fejl kræver et særskilt rettelsesbilag med de oprindelige beløb, de korrigerede beløb, forskellen, årsagen og en reference til originalen.
   - Administrator vurderer konkret, om en fejl er væsentlig; der er ingen fast beløbsgrænse.
   - Originaler bevares, og sporbarheden er fuld.
8. **K21, payout-gavekort:**
   - Gavekort er en særskilt afregningsmetode, og afregningsbilaget og gavekortdokumentet er forbundet.
   - Gavekortdokumentet angiver værdi, modtager, dato og den relevante udstedelses- eller afregningsreference.
   - Udstedelsen markeres kun som gennemført, når den er bekræftet. En ukendt udstedelsesstatus kræver afklaring og må aldrig udløse en blind genudstedelse.
9. **Fælles sporbarhed:** eksporter har manifest, versionsreferencer, tidslinje og checksums, hvor det er teknisk muligt, og kan sammenlignes med tidligere eksporter. Eksport og download logges. Sikkerheds- og auditlogs kan ikke redigeres eller slettes via almindelige administratorfunktioner.
10. **Afgrænsning:** gavekortets saldo, udløb og restværdi hører under G3; kommissionsgrundlaget for ordrer betalt med payout-gavekort under G1; opbevaring under R3; 20 %-reglen under R2 (ADR-063).

## Alternatives considered
Skriftlig bekræftelse fra revisor eller SKAT før produktionsbrug (rapportens afsnit 13.6). Ét fælles løbenummer for afregningsbilag og korrigerende bilag (ADR-060 D9 a), kun eksisterende data på bilaget (D10 a) og korrigerende bilag uden beløb (D11 a). Fravalgt af projektejeren.

## Reason
Projektejerens forretningsbeslutning: R1 afklares på grundlag af den modtagne mundtlige vejledning og projektejerens egne valg, uden yderligere skriftlig vurdering.

## Consequences
- **Implementering i dag** (kontrolleret i koden 2026-10-17):
  - K05: **implementeret 2026-10-17** (`CommissionVat`, skabelonversion 3; ingen migration). Kommissionen (Σ payout) er uændret og er inklusive moms for salg, hvor creatoren var momsregistreret; momsen er sats ÷ (100 % + sats) af den del, rundet halvt væk fra nul til butikkens præcision én gang pr. bilag, og kommission ekskl. moms er resten (ved 25 %: 1.000,00 = 800,00 + 200,00). Salg, mens creatoren ikke var momsregistreret, har ingen moms af kommissionen. Saldo og udbetalinger er uændrede. Opdelingen gemmes i bilagets snapshot (`commission_vat`: sats, inkl., moms, ekskl. og kommission uden moms), så en senere ændring af momsstatus eller sats aldrig ændrer et udstedt bilag; PDF'en kontrollerer den mod de afregnede rækker (fail closed). Bilag med skabelonversion 1 og 2 har ingen moms af kommissionen og ændres ikke. **Implementeringsvalg (de uafklarede detaljer nedenfor):** momsstatussen tages pr. afregnet række fra salgstidspunktet (punkt 3), ikke fra udstedelsen; satsen er fast 25 % (`CommissionVat::RATE_BPS`) og gemmes pr. bilag; reguleringer (ADR-063) har ingen moms af kommissionen, fordi de kun regulerer rækker for creators, der ikke var momsregistrerede. Andre momssatser, udenlandske creators og omvendt betalingspligt håndteres ikke. **Fra ADR-064 (2026-10-18):** kommissionen af salg uden momsregistrering er den udbetalte andel ekskl. salgets moms; bilag med skabelonversion 6 viser desuden fradraget (`vat_deduction`). Moms af kommissionen for momsregistrerede creators er uændret.
  - K06: **implementeret 2026-10-17** (schema-version 16, `merchboard_creator_vat_history`, `CreatorVatHistoryRepository`, `CreatorPricingSettings::record_vat_status()`). Rækkerne beregnes fortsat med status fra salgstidspunktet (snapshot, ADR-048), og bilaget viser "Momsregistreret ved udstedelsen". Hver ændring af momsstatus er en registrering i historikken med status, gyldighedsdato ("gælder fra"), kontroldato, dokumentationsreference, begrundelse, administrator og tidspunkt; registreringer ændres og slettes aldrig, og en rettelse er en ny registrering (ved samme gyldighedsdato vinder den senest registrerede). Status på en given dato slås op i historikken (`CreatorVatHistoryRepository::at()`), og historikken vises under "Priser" på creatorens side med markering af den registrering, der gælder i dag. Creatorens nuværende status (som nye ordrelinjer får) sættes til den status, historikken giver for i dag. Kræver `merchboard_manage_creator_pricing`; audit `creator_vat_history_recorded` (uden referencens og begrundelsens tekst) og `creator_vat_status_changed`, når den nuværende status ændres. En registrering genberegner aldrig ordrelinjer, afregningsbilag (heller ikke deres moms af kommissionen, K05), payouts eller reguleringer (R2). **Implementeringsvalg:** gyldigheds- og kontroldato må ikke ligge i fremtiden (en fremtidig ændring registreres, når den træder i kraft); der oprettes ingen historik for eksisterende creators, hvis status blev sat før historikken (tidligere ændringer står i audit-loggen).
  - K09: **implementeret 2026-10-17** (skabelonversion 4; ingen migration). **Feltliste (fastlagt ved implementeringen):** for creatoren juridisk navn (person eller virksomhed), adresse (adresselinje 1 og 2, postnummer, by, land) og CVR/SE-nummer, når creatoren har et; for den udstedende virksomhed CVR-nummer. Creatorens ID, visningsnavn og momsstatus samt virksomhedens navn og WooCommerce-adresse står på bilaget som hidtil. Stamdata registreres af en administrator med `merchboard_manage_payouts`: creatorens under "Stamdata til afregningsbilag" på creatorens side (creatormeta `billing_details`, `CreatorBillingDetails`/`CreatorBillingDetailsStore`), virksomhedens CVR-nummer under Indstillinger → Udbetalinger (`Settings::COMPANY_CVR`). Alle felter er valgfrie; et CVR- eller SE-nummer er otte cifre (mellemrum fjernes), tekster er én linje uden kontroltegn. Audit `creator_billing_details_changed` (kun navnene på de ændrede felter, aldrig værdierne) og `payout_settings_changed` (`company_cvr`). Ved udstedelsen kopieres stamdata ind i bilagets snapshot (`creator.legal_name`, `creator.address`, `creator.cvr`, `company.cvr`), så senere ændringer, også af visningsnavnet, aldrig ændrer et udstedt bilag. PDF'en, admin og creatorens dashboard (`master_data` i `GET /me/payouts/{id}/settlement-document`) viser stamdata for bilag med skabelonversion 4; omvendt fakturering nævner det juridiske navn, når et er registreret, ellers visningsnavnet, og et felt, der ikke var registreret ved udstedelsen, vises som "Ikke registreret". Intet udfyldes fra andre data, og stamdata registreret senere tilføjes aldrig et udstedt bilag. Bilag med skabelonversion 1–3 viser ingen stamdata og ændres ikke. **Implementeringsvalg:** stamdata kræves ikke for at gennemføre en payout (manglende data vises som ikke registreret frem for at blokere); creatoren kan ikke selv se eller redigere stamdata uden for sine bilag; formatet kontrolleres, men CVR-numre slås ikke op i CVR-registret.
  - K10: **delvist implementeret 2026-10-18** (skabelonversion 5; ingen migration). Afregningsbilag nummereres fortsat i `AFR`-serien (`AFR-` + seks cifre). Et rettelsesbilag nummereres ud fra originalen med suffikset `-K` og et løbenummer uden foranstillede nuller (`AFR-000001-K1`, `-K2`, …; højst 100 pr. kæde) og bruger intet nummer af serien. Det henviser både til originalen og til det bilag, det retter (det seneste i kæden). Korrigerende bilag udstedt efter D9 a (nummer i serien, ingen beløb) bevares og vises som før; i en kæde tæller de med i løbenummeret. Der findes ingen gavekortdokumenter og ingen `GAV`-serie (K21, ikke en del af denne opgave).
  - K12: **implementeret 2026-10-17.** Bilag med skabelonversion 3 viser i PDF'en, i admin og i creatorens dashboard "Kommission ekskl. moms", "Moms (25 %)", "Kommission inkl. moms" og, når bilaget også har salg uden moms, "Kommission uden moms (ikke momsregistreret ved salget)"; `GET /me/payouts/{id}/settlement-document` har feltet `commission_vat`. Moms på salget står fortsat pr. række ("Moms på salget"). Er der ingen moms af kommissionen (ikke-momsregistreret creator), vises intet om moms af kommissionen.
  - K15: **rettelsesbilag implementeret 2026-10-18** (`SettlementCorrection`, `SettlementDocuments::correct()`, skabelonversion 5; ingen migration). En administrator med `merchboard_manage_payouts` udsteder et rettelsesbilag på payoutens side i admin ("Udsted et rettelsesbilag") og skal bekræfte, at fejlen er vurderet som væsentlig; intet vurderes automatisk, og der er ingen beløbsgrænse. Rettelsesbilaget angiver beløbene før rettelsen (de gældende: det seneste rettelsesbilags korrigerede beløb, ellers originalens), de korrigerede beløb og forskellen for kommissionen i perioden med opdelingen i kommission af salg med moms (ekskl. moms, moms og inkl. moms) og kommission af salg uden moms, desuden det uændrede udbetalte beløb, årsagen (påkrævet, højst 500 tegn, uden betalingsoplysninger som e-mailadresser og IBAN, som ved afvisningsbegrundelser) og parterne, som de er registreret ved rettelsen (også stamdata, K09). Momsen af den korrigerede kommission beregnes til den gældende sats (CommissionVat) og rundes én gang til butikkens præcision. **Momskategorier (2026-10-18):** de korrigerede beløb skal holde sig inden for de momskategorier, originalens afregnede rækker har efter deres momsstatus på salgstidspunktet (`vat_registered`, autoritativt grundlag; satsen og præcisionen fra originalen): ingen kommission med moms uden salg, mens creatoren var momsregistreret, og ingen kommission uden moms uden salg, mens creatoren ikke var. Ellers afvises rettelsen med `correction_vat_status`, før noget skrives. Creatorens aktuelle momsstatus og K06-historikken afgør aldrig kategorierne. Formularen viser kun originalens kategorier, og et felt, den ikke sender, er 0; serverkontrollen er afgørende. Et gemt rettelsesbilag uden for kategorierne vises ikke med beløb og har ingen PDF (fail closed). I et bilag med begge kategorier er fordelingen mellem dem administratorens ansvar, fordi beløbene ikke indtastes pr. salg. Alt gemmes i bilagets snapshot (`correction`, version 1); beløbskolonnerne er 0, så ingen saldo eller sum tæller et rettelsesbilag. Rettelsesbilaget ændrer aldrig originalen, tidligere rettelsesbilag, udbetalinger, ledgeren, saldoen eller senere bilag, og forskellen afregnes ikke automatisk. Beskyttelse: én transaktion under creatorens payout-lås; kun det seneste bilag i kæden kan rettes (formularen angiver hvilket, og `UNIQUE(corrects_document_id)` er værn), så en gentagen eller forældet anmodning afvises uden skrivning; bilaget skal høre til payouten; beløb skal være decimaltal med højst butikkens decimaler; et rettelsesbilag, der hverken ændrer et beløb eller parternes stamdata (creatorens juridiske navn, adresse og CVR/SE-nr. og udstederens navn, adresse og CVR-nr.), afvises; et ændret visningsnavn eller en ændret aktuel momsstatus alene gør ikke en rettelse gyldig. Højst 100 rettelsesbilag pr. kæde håndhæves ens ved udstedelse, kædekontrol og indlæsning (`correction_limit`). Rettelsesbilagets PDF viser creatorens momsstatus som "Momsregistreret, da dette rettelsesbilag blev udstedt" med en note om, at momsen følger momsstatus ved hvert salg på originalen. Audit `settlement_document_corrected` med originalen, det rettede bilag, kommissionen før og efter og forskellen, uden årsagens tekst. PDF (admin og creator, `?correction=K1`), admin-visning og creatorens dashboard (`corrections[].amounts` og `corrections[].master_data` i `GET /me/payouts/{id}/settlement-document`; korrigerede stamdata vises i admin og dashboard fra rettelsesbilagets eget snapshot, når rettelsen har ændret dem) viser kun et rettelsesbilag med beløb, når det stemmer med sin kæde (fail closed); originalens PDF nævner rettelsen af kommissionen. Refunds efter et bilag indgår fortsat i næste bilag via ledgeren. **Ikke implementeret:** regulering af mindre fejl på en senere afregning med forklaring.
  - K21: delvist. Metoden `gift_card` findes. En gavekort-payout gennemføres kun, når kortet er valideret (beløb = saldo = payout-beløbet), adapteren udsteder aldrig kort, og ulæselige data afvises (ADR-057). Bilagets snapshot har udbyder og eksternt ID; der er intet særskilt gavekortdokument.
  - Punkt 9: auditloggen er append-only uden opdaterings- og slettemetoder (`AuditRepository`, ADR-023). Eksport med manifest, versionsreferencer, tidslinje, checksums og sammenligning findes for genberegninger (ADR-063, trin 3); andre eksporter findes ikke.
- **Resterende teknisk arbejde** (kræver særskilt plan og godkendelse; intet er påbegyndt):
  - regulering af mindre fejl på en senere afregning med forklaring (K15);
  - gavekortdokument med `GAV`-serie;
  - en ny skabelonversion for gavekortdokumenter (version 3 dækker K05 og K12, version 4 stamdata, K09, og version 5 rettelsesbilag, K10/K15);
  - eksport med manifest og checksums;
  - tests af bilag for begge momsstatusser for de øvrige krav (for moms af kommissionen findes de).
- **Forbehold** (bevares, indtil projektejeren beslutter andet):
  1. Momsbehandlingen bygger på projektejerens gengivelse af SKAT's mundtlige vejledning og er hverken uafhængigt verificeret eller skattefagligt valideret (jf. ADR-061, forbehold 6).
  2. Momsmodellen i punkt 2 og visningen i punkt 6 er projektejerens valg, ikke en validering af den samlede regnskabsmodel.
  3. Det er ikke valideret, at feltlisten (punkt 4, fastlagt ved implementeringen af K09), dokumentbetegnelserne og nummereringen (punkt 5) opfylder formkravene til selvfakturering. Et bilag, hvor stamdata ikke var registreret, angiver det, men er ikke dermed fuldstændigt.
  4. Rettelsesreglen og administratorens vurdering af væsentlighed (punkt 7) er ikke valideret.
  5. Payout-gavekortets regnskabs- og momsmæssige klassifikation er ikke afklaret.
  6. Bogføringen sker uden for pluginet og er ikke vurderet. Merch Dashboard har ingen bogføringsfunktion.
  7. Bilaget og dets formuleringer er ikke gennemgået af SKAT, revisor eller advokat (ADR-061, forbehold 3); det gælder også skabelonversion 3 med moms af kommissionen, skabelonversion 4 med stamdata og skabelonversion 5 med rettelsesbilag.
  8. Et rettelsesbilag dokumenterer kun rettelsen: forskellen afregnes ikke automatisk og indgår ikke i saldo, senere bilag eller ledgeren. Hvordan en forskel betales, opkræves eller modregnes, er ikke besluttet og sker i dag uden for pluginet; det er ikke valideret, at denne håndtering opfylder krav til bogføring eller selvfakturering.
  9. En forkert historisk momsstatus på afregnede salg rettes ikke med et rettelsesbilag og rettes ikke automatisk (punkt 3); det kræver en særskilt beslutning. I et bilag med salg både med og uden momsregistrering kontrollerer systemet kun kategorierne, ikke fordelingen pr. salg.
- **Uafklarede detaljer:** talformatet for `GAV`-serien og hvilke eksporter der skal findes. De fastlægges ved implementeringen inden for beslutningerne ovenfor. Momssatsen for kommissionen er fastlagt ved implementeringen af K05 (fast 25 %, gemt pr. bilag), feltlisten for stamdata ved implementeringen af K09, og formatet for `-K`-suffikser ved implementeringen af K10 (`-K` + løbenummer uden foranstillede nuller).
- **Andre blokeringer:** R3, G1–G3 og ADR-059 er uændrede; R2 er beskrevet i ADR-063.

## Related
ADR-023, ADR-048, ADR-049, ADR-057, ADR-060, ADR-061, ADR-063; [reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md), afsnit 13 og 16.1.

### Statusnote 2026-10-18: CVR udskudt fra første version (K09)
Besluttet af projektejeren 2026-10-18. Teksten ovenfor er bevaret som historik; noten præciserer K09 for første version.

- **Beslutning:** CVR-funktionaliteten udskydes fra første version, fordi en integration med CVR-registret via et API planlægges i en senere fase. Det gælder udsteders CVR-nummer (`Settings::COMPANY_CVR`) og creatorens CVR/SE-nummer (feltet `cvr` i `billing_details`).
- **Ingen API i dag:** der findes ingen API- eller CVR-registerintegration. K09-koden kontrollerer kun formatet (otte cifre) og slår intet op i CVR-registret (Consequences, K09). Udskydelsen er ikke en implementering af en sådan integration.
- **Koden forbliver urørt:** felterne, skrivevejene (`PayoutSettings::set_company_cvr()` og `PayoutSettings::set_billing_details()`), valideringen, auditten og snapshottet fjernes, skjules eller deaktiveres ikke. Et skjult eller deaktiveret CVR-felt i creatorens stamdataformular ville slette et allerede registreret nummer, når formularen gemmes, fordi et manglende felt læses som tomt.
- **Ingen CVR-værdier registreres** før API-fasen, heller ikke testdata på Merch Dashboard Local. Nye bilag med skabelonversion 4 viser derfor CVR som "Ikke registreret".
- **Uændret:** udstedte bilag, deres snapshots, PDF-gengivelsen og auditdata ændres ikke.
- **API-fasen** skal afklare valideringen mod CVR-registret og håndteringen af virksomhedsoplysninger, herunder kilde, opdatering, hvad der gemmes og logges (i dag logger `payout_settings_changed` udsteders CVR-nummer i klartekst), og forholdet til numre, der allerede er registreret. Som ekstern tjeneste kræver den en særskilt ADR, projektejerens godkendelse og en særskilt plan.
- **Forbehold 3 gælder uændret.** Udskydelsen ændrer ikke ADR-062's øvrige beslutninger eller R1's status og blokeringer.

### Statusnote 2026-11-09: creatorens egne stamdata og CVR (ADR-104)
Besluttet af projektejeren 2026-11-09 (fase 42). Creatoren udfylder selv stamdata, også CVR/SE-nr., og de bekræftes af en administrator før første udbetaling (ADR-104). Det afløser K09's implementeringsvalg "stamdata kræves ikke for at gennemføre en payout" og "creatoren kan ikke selv se eller redigere stamdata uden for sine bilag" og noten ovenfor, for så vidt den udelukker CVR-værdier: CVR/SE-numre må nu registreres, med formatkontrol som hidtil. Opslag i CVR-registret er fortsat udskudt til en senere fase med egen ADR. Feltlisten, snapshottet og udstedte bilag er uændrede.
- **Runtime (2026-10-18):** K09's visning af manglende stamdata er runtime-verificeret på Merch Dashboard Local uden skrivninger: indstillingerne, creatorens side og payoutens side viser "Ikke registreret", og PDF'en for et bilag med skabelonversion 4 viser CVR-nr., adresse og CVR/SE-nr. som "Ikke registreret"; tidligere bilags PDF'er var byte-identiske før og efter. K09's skriveveje var på det tidspunkt ikke runtime-verificeret (se næste punkt). Dokumentationen ligger uden for repoet i `MerchBoard-r2-runtime\runs\2026-10-18-fase2-efter-trin5`.
- **Skriveveje (2026-10-18, med projektejerens særskilte godkendelse, som fraviger "ingen CVR-værdier … heller ikke testdata" ovenfor for denne test):** projektejeren afprøvede skrivevejene i wp-admin og har bekræftet, at K09 virker som ønsket (samlet bekræftelse; hvilke deltrin der blev udført, er ikke dokumenteret). Før testen blev der taget en frisk før-status og en verificeret backup (`MerchBoard-r2-runtime\runs\2026-10-18-k09-k10-k15-runtime`). Teknisk dokumenteret read-only bagefter: auditposterne 511–512 (`creator_billing_details_changed` for creator 1, kun feltet `cvr`: gemt og tømt) og 513–514 (`payout_settings_changed`, `company_cvr`: tomt → testværdien `12345678` → tomt; værdien består ikke CVR-nummerets kontrolciffer og kan ikke være et rigtigt CVR-nummer, men står permanent i auditten); begge værdier er fjernet igen (ingen `billing_details` på nogen creator; `company_cvr` er tom, men nøglen findes nu i indstillingerne med tom værdi, så tilstanden er funktionelt tom, men ikke byte-identisk med fravær af nøglen); testen blev udført på creator 1, ikke den foreslåede creator 2; intet bilag eller payout blev udstedt i testvinduet, og auditposterne til og med 510 er uændrede. Auditposterne 511–514 er permanente, og der ryddes ikke op i databasen. Ikke teknisk dokumenteret: afvisning af ugyldige værdier, genindlæsning og at et uændret gem ikke auditeres. Ikke afprøvet: creatorens juridiske navn og adresse og udfyldte stamdata på et nyt bilag (kræver et nyt afregningsbilag).
- **K10/K15, runtime (projektejerens beslutning 2026-10-18; valgmulighed D3 i planlægningen af K10/K15-testen, ikke ADR-060's beslutning D3 om afregningsstart):** runtime-testen af rettelsesbilag udskydes. Et rettelsesbilag knyttes altid permanent til et eksisterende afregningsbilag, og et isoleret testbilag ville kræve en ny payout og et nyt nummer i `AFR`-serien. K10/K15 har automatiske tests og grøn CI, men er ikke runtime-verificeret; det samme gælder K06's registrering af momsstatus og momsscenarierne i K05/K12/K15.

---

# ADR-063: Fjernelse af 20 %-reduktionen og regulering af historiske afregninger (R2)

## Date
2026-10-17

## Status
Accepteret som forretningsbeslutning af projektejeren 2026-10-17. **R2: forretningsmæssigt afklaret: reduktionen fjernes.** **Implementeret (trin 1–3) og runtime-verificeret på Local 2026-10-17** (Consequences, "Runtime-verifikation"): reduktionen er fjernet fra beregningen (punkt 1); genberegning, regulering og modregning er implementeret som særskilte, auditerede trin (punkt 2–5); eksport med manifest og checksums (ADR-062 punkt 9) er implementeret. CI er grøn på MySQL 8.0.46 (pushet 2026-10-18; run `39137073798` for commit `cbe55d1`, alle fire jobs bestået). Erstatter ADR-049 pkt. 3. Ikke juridisk eller regnskabsmæssigt valideret; forbeholdene nedenfor bevares, og produktionsbrug er fortsat blokeret af R1, R3, G1–G3 og ADR-059.

## Context
ADR-049 fradrager 20 % af profitten for ikke-momsregistrerede creators. Det åbne spørgsmål var, om fradraget er korrekt ved andre momssatser end 25 % (R2). Efter ADR-062 punkt 2 beregnes der ingen moms af kommissionen til ikke-momsregistrerede creators. Projektejeren har besluttet at fjerne reduktionen (givet direkte 2026-10-17 som sammenfatning af svar i en samtale uden for repoet).

## Decision
1. **Reduktionen fjernes:** payout = creator-profit for alle creators. Markup, salgsprisen og momsstatus på salgstidspunktet er uændrede (ADR-049, ADR-062 punkt 3).
2. **Historiske afregninger:** de genberegnes alene ved at fjerne reduktionen, og forskellene opgøres. Ingen andre historiske input ændres i denne korrektion.
3. **Regulering:**
   - For aktive creators kan reguleringsforslag oprettes automatisk; godkendelse og udførelse er adskilte handlinger.
   - Tidligere dokumenter, versioner, afgørelser og auditspor bevares. Udstedte bilag ændres ikke.
   - Tidligere creators uden en kommende afregning rapporteres særskilt og betales eller reguleres ikke automatisk.
4. **Negative forskelle** modregnes i kommende afregninger op til det tilgængelige beløb; resten videreføres uden en fast samlet grænse.
5. **Forløb for genberegning:** versioner, forhåndsvisning, særskilt gennemgang, godkendelse og udførelse, dubletkontrol, håndtering af delvise fejl, eksplicit afslutning og mulighed for genåbning med fuld historik. Eksport og logs følger ADR-062 punkt 9.

## Alternatives considered
At bevare 20 %-reglen og få den valideret af revisor (R2 som oprindeligt beskrevet). Fravalgt af projektejeren.

## Reason
Projektejerens forretningsbeslutning: uden moms af kommissionen til ikke-momsregistrerede creators (ADR-062 punkt 2) fjernes reduktionen.

## Consequences
- **Implementeret (trin 1, 2026-10-17):**
  - Payout = profit for begge momsstatusser i `CreatorShare::payout()`, `RealizedPayout` og saldo-SQL'en i `LedgerCreatorPayouts`.
  - En række, der indgår i et udstedt afregningsbilag, tæller i saldoen med sin gemte payout (`merchboard_settlement_document_rows.payout_amount`). Udstedte bilag og saldokæden ændres derfor ikke, og historiske afregninger reguleres ikke automatisk.
  - Ikke-afregnede rækker, også fra salg før ændringen, beregnes uden reduktion.
  - Nye bilag får `calculation_version` `adr063-adr054-v1`; udstedte bilag beholder `adr049-adr054-v1`.
  - En snapshot uden momsstatus giver fortsat ukendt payout (ADR-049 pkt. 7). Ingen migration.
- **Implementeret (trin 2, 2026-10-17, schema-version 14):** admin-siden "Genberegninger" (`merchboard_manage_payouts`) og `PayoutRecalculations`.
  - **Genberegning:** afregnede rækker på bilag med `adr049-adr054-v1` for creators, der ikke var momsregistrerede, genberegnes af `RecalculationRule`. Rækkens gemte profit og payout skal kunne genskabes af dens gemte input; ellers vurderes posten manuelt og gættes aldrig. Gennemførte payouts uden bilag (før ADR-060) vurderes også manuelt.
  - **Forhåndsvisning:** én post pr. creator, valuta og gruppe (aktiv, tidligere eller manuel) med oprindeligt beløb, genberegnet beløb, forskel, rækker, bilag og fingeraftryk. Den gemmes som en ny genberegning med entydig reference (`R2-000001`) og ændrer intet andet. Kun én genberegning er åben ad gangen, og tidligere genberegninger og deres afgørelser bevares.
  - **Godkendelse og afvisning:** godkendelse kræver uændret grundlag (samme fingeraftryk). Afvisning kræver en begrundelse. En afvist genberegning genåbnes aldrig automatisk; "genåbn" opretter en ny forhåndsvisning med henvisning til den.
  - **Udførelse:** et særskilt, bekræftet trin. Først kontrolleres hver ventende post mod sit godkendte fingeraftryk (beløb, rækker, bilag, gruppe og metode); er noget ændret, udføres intet. Hver post udføres derefter under creatorens lås i sin egen transaktion med audit. En regulering pr. post (`UNIQUE`) og en registrering pr. række og regel (primærnøgle) forhindrer dobbeltregulering. En fejl ruller posten tilbage, markerer den fejlet og stopper udførelsen; en ny udførelse er en eksplicit handling og kontrollerer alt igen.
  - **Afslutning:** eksplicit, med note, når poster ikke er udført.
  - **Saldo og bilag:** en udført regulering indgår i saldoen (`PayoutBalances`) og afregnes af creatorens næste afregningsbilag (`adjustment_amount`, referencer i snapshottet; bilaget, PDF'en, admin og dashboardet viser linjen "Reguleringer"). En negativ regulering modregnes i det disponible beløb, og resten står som udestående (ADR-054). Tidligere creators rapporteres kun. Udstedte bilag og payouts ændres aldrig.
- **Implementeret (trin 3, 2026-10-17): eksport (ADR-062 punkt 9)** på admin-siden "Recalculations" (`PayoutRecalculationExports`, `merchboard_payout_recalculation_exports` i schema-version 15).
  - En eksport af én genberegning, eventuelt filtreret på gruppe eller creator, består af `items.csv`, `rows.csv` og `timeline.csv` (genberegningens auditerede forløb) og `manifest.json` med reference, tidspunkt, bruger, filtre, `complete`, antal poster og rækker, periode, versioner (plugin, schema, regel, beregning), checksums af datafilerne, sammenligning med forrige eksport med samme filtre og kendte begrænsninger. En filtreret eksport er markeret som ikke komplet.
  - `SHA256SUMS` indeholder SHA-256 af datafilerne og manifestet i formatet til `sha256sum -c`; manifestet indeholder ikke sin egen checksum, så intet er cirkulært. Vejledning til kontrol med almindelige værktøjer står i manifestet og på admin-siden.
  - En eksport oprettes i én transaktion med audit og gemmes uændret; en ny eksport erstatter aldrig en tidligere. Før en fil udleveres, kontrolleres hele eksporten mod manifest og checksums; en ændret eller manglende fil udleveres aldrig. Hver download auditeres. Kræver `merchboard_manage_payouts` og nonce pr. eksport og fil.
- **Runtime-verifikation (2026-10-17):**
  - Automatiske tests på den endelige kode: integration 800 tests og 29.903 assertions (MariaDB 10.11.19), PHPUnit 2.040 tests og Jest 368 tests; lint og `git diff --check` er grønne.
  - Merch Dashboard Local (MariaDB 10.11.18): migration 15 er kørt (schema-version 15, eksporttabellen findes), kontrolleret read-only. En fuld backup og en isoleret prøvegendannelse blev verificeret før testen.
  - Genberegningen `R2-000001` (udført af projektejeren): én aktiv post med 12 rækker, 17,12 → 21,36 DKK, regulering +4,24 DKK. Reguleringen er afregnet på `AFR-000010` for payout 24 (5,52 DKK): primo 1,28 + regulering 4,24 − udbetaling 5,52 = ultimo 0,00. Krydstjekket read-only.
  - Visningen af `R2-000001` i wp-admin ændrede ingen data i Merch Dashboards tabeller.
  - Eksport: én komplet eksport `R2-000001-E000001` (`complete: true`, 1 af 1 poster, 12 rækker, schema 15, ingen tidligere eksport). De fem filer blev downloadet; de er byte-identiske med de gemte filer og stemmer med `SHA256SUMS` og manifestet. Auditposterne 502 (`payout_recalculation_exported`) og 503–507 (`payout_recalculation_export_downloaded`, én pr. fil) er de eneste nye; ingen andre data i Merch Dashboards tabeller er ændret.
  - Adgang: et downloadlink uden login gav HTTP 400 (WordPress' fejlside, ingen fil, ingen audit). Et ændret filnavn og et ændret export-id i et gyldigt link gav "Linket, du fulgte, er udløbet. Prøv igen." uden fil og uden audit; den præcise HTTP-status blev ikke aflæst manuelt.
  - Kun dækket af automatiske tests, ikke verificeret manuelt på Local: 409 ved en manipuleret eksport og 403 for en bruger uden `merchboard_manage_payouts`. Download af en ikke-eksisterende eksport (404) er hverken testet automatisk eller på Local.
  - `R2-000001` er udført og ikke lukket; lukning er en særskilt handling.
- **Kendt begrænsning:** rækker, der blev udbetalt med payouts uden bilag (før ADR-060), har ingen gemt payout og beregnes siden trin 1 uden reduktion i saldoen; de vurderes manuelt og reguleres ikke af genberegningen.
- **Overlap:** punkt 4 overlapper D4 (udestående uden nyt salg, rapportens register 16.1); D4's status er ikke ændret.
- **Forbehold:**
  - Den juridiske ret til modregning (punkt 4) er ikke valideret.
  - Momsmodellen bag beslutningen har forbeholdene i ADR-062.

## Related
ADR-049, ADR-054, ADR-060, ADR-062; [reports/2026-10-10-fase-23-payouts.md](reports/2026-10-10-fase-23-payouts.md), afsnit 16.1.

### Statusnote 2026-10-18: punkt 1 erstattet fremadrettet af ADR-064
Teksten ovenfor er bevaret som historik. ADR-064 omgør punkt 1 fremadrettet: for salg, hvor creatoren ikke var momsregistreret, trækkes momsen igen fra udbetalingen, nu ud fra salgets faktiske moms. Udførte genberegninger, reguleringer og udstedte bilag (bl.a. `R2-000001` og `AFR-000010`) står uændret. Der kan ikke oprettes nye genberegninger (forhåndsvisning og genåbning afvises med `recalculation_disabled`); eksisterende genberegninger kan fortsat ses, eksporteres, godkendes, udføres og lukkes, og R2's regel (genberegnet payout = hele profitten) er fastholdt for dem.

---

# ADR-064: Moms fratrækkes udbetalingen til ikke-momsregistrerede creators

## Date
2026-10-18

## Status
Accepteret som forretningsbeslutning af projektejeren 2026-10-18. Erstatter ADR-063 punkt 1 fremadrettet og supplerer ADR-049 og ADR-062. **Implementeret 2026-10-18, committet som `7d71c81` (CI grøn på MySQL 8.0.46, run `39146121508`) og med i version 1.0.0; testet automatisk, ikke runtime-verificeret på Local.** Projektejeren oplyser 2026-10-18, at bilaget med skabelonversion 6 er valideret efter en samtale med SKAT og er tilladt (ADR-062, statusnote 2026-10-18). Det er projektejerens gengivelse af en mundtlig samtale, ikke en skriftlig afgørelse og ikke en revisor- eller advokatvurdering.

## Context
Creator-profitten er en andel af salgsprisen inkl. moms (ADR-049). Efter ADR-063 fik alle creators hele profitten udbetalt, også creators, der ikke var momsregistrerede, så de fik et beløb inkl. moms. Projektejeren har fastslået, at det er forkert: kun momsregistrerede creators må få udbetalt beløb inkl. moms, og fradraget skal tydeligt fremgå af afregningsbilaget.

## Decision
1. **Regel:** for en salgsrække, hvor creatoren ikke var momsregistreret ved salget (rækkens snapshot, ADR-062 pkt. 3), er udbetalingen creatorens andel af salgsprisen **ekskl.** salgets faktiske moms. For momsregistrerede creators er udbetalingen uændret hele profitten inkl. moms.
2. **Faktisk moms:** fradraget beregnes ud fra den moms, der faktisk er betalt på hver række, ikke en fast procentsats; det er korrekt ved alle momssatser, også 0 %.
3. **Gyldighed:** reglen gælder alle rækker, der endnu ikke er afregnet, uanset salgsdato. Udstedte bilag ændres aldrig (ADR-060).
4. **Historik:** udstedte bilag og udførte reguleringer, der er afregnet uden fradrag efter ADR-063, står uændret; der kræves ingen tilbagebetaling, og der laves ingen rapport.
5. **Genberegning (R2):** nye genberegninger spærres; eksisterende bevares og kan afsluttes.
6. **Bilaget:** fradraget vises på afregningsbilaget, i admin og i creatorens dashboard.

## Alternatives considered
En fast reduktion på 20 % som ADR-049 (kun korrekt ved præcis 25 % moms); reglen kun for salg fra en skæringsdato; genberegning og modregning af det, der er udbetalt uden fradrag efter ADR-063; at lade R2-funktionen være uændret. Fravalgt af projektejeren.

## Reason
Projektejerens forretningsbeslutning: en creator, der ikke er momsregistreret, må ikke få udbetalt salgets moms.

## Consequences
- **Beregning:** payout = `ROUND(net × andel, butikkens decimaler)` for rækker uden momsregistrering og `ROUND((net + moms) × andel, …)` (= profitten) for rækker med; hver rundes én gang halvt væk fra nul, og fradraget pr. række er profit − payout. Ved 25 % moms svarer det til den gamle 20 %-regel. Implementeret i `CreatorShare::payout()`, `RealizedPayout` og saldo-SQL'en i `LedgerCreatorPayouts` (kun multiplikation, så `div_precision_increment` ikke påvirker resultatet); en række uden gemt moms eller momsstatus er fortsat ukendt. Saldo, disponibelt beløb, payout-anmodninger og nye bilag følger reglen; rækker i udstedte bilag tæller fortsat med deres gemte payout. Nye bilag får `calculation_version` `adr064-adr054-v1`.
- **Afregningsbilag, skabelonversion 6:** nye bilag gemmer i snapshottet `vat_deduction` (version 1: kommission inkl. moms, fradraget moms og udbetalt for rækkerne uden momsregistrering; `VatDeduction`). PDF'en kontrollerer beløbene mod de afregnede rækker (fail closed) og viser, når der er fradraget moms, boksen "Moms fratrukket udbetalingen" med "Kommission af salg uden momsregistrering, inkl. moms", "Moms fratrukket (ikke momsregistreret ved salget)" og "Kommission af salg uden momsregistrering, udbetales" samt en forklaring. Admin viser de samme tre linjer, og `GET /me/payouts/{id}/settlement-document` har feltet `vat_deduction`, som dashboardet viser. "Kommission i perioden" og rækkernes kommission er fortsat de udbetalte beløb. Bilag med skabelonversion 1–4 viser intet fradrag og ændres ikke. Moms af kommissionen for momsregistrerede creators (K05/K12) er uændret.
- **Rettelsesbilag (K10/K15):** et rettelsesbilag til et bilag med skabelonversion 6 retter fortsat kommissionen opdelt i kommission med og uden moms; beløbet uden moms er det udbetalte beløb efter fradrag. Rettelsesbilaget viser ikke fradraget særskilt (kendt begrænsning).
- **Genberegning (R2):** `PayoutRecalculations::preview()` og `reopen()` afviser med `recalculation_disabled`; siden "Genberegninger" viser en forklaring i stedet for knapperne. R2's regel er fastholdt i `RecalculationRule` (genberegnet payout = hele profitten), og genberegningernes beregningsversion forbliver `adr063-adr054-v1`.
- **Admin, Priser:** teksten om momsstatus forklarer reglen, og eksempelkolonnen viser for ikke-momsregistrerede creators "Ekskl. moms; beregnes pr. ordrelinje" i stedet for et beløb, fordi produktprisen ikke angiver salgets moms.
- **Ingen migration** og ingen ændring af ledger, snapshots eller udstedte data.
- **Konsekvens for saldi:** saldoen for ikke-momsregistrerede creators falder straks for de rækker, der ikke er afregnet. En ventende payout, der er anmodet før ændringen, kan blive udækket; den eksisterende kontrol ved gennemførelse afviser den (manuel behandling).
- **Forbehold:** ikke valideret af revisor eller advokat; SKAT-valideringen er projektejerens gengivelse af en mundtlig samtale (Status; jf. ADR-061 og ADR-062). Momsscenarier med andre satser end 25 % er kun testet automatisk.

## Related
ADR-049, ADR-054, ADR-060, ADR-062, ADR-063.

---

# ADR-065: Integration af MerchAlert (alerts) i Merch Dashboard

## Date
2026-10-18

## Status
Accepteret af projektejeren 2026-10-18 (plan for fase 25 godkendt). Implementeringen sker trinvis i fase 25 (25.2–25.10), og hvert trin godkendes særskilt. **Statusnote 2026-10-25 (trin 27.1):** importen fra MerchAlert (pkt. 10) er kørt i produktion og fjernet igen: fanen "Import", dens services og option `merchboard_alert_import` (slettet af migration 30). Bevaret: de importerede data, de gamle OBS-ruter (`/ccmerch-alert/…`), markeringen `imported` (schema-version 29) og `_merchboard_alert_imported`, MerchAlert-vagten og audit-handlingerne `alert_creator_imported`/`alert_import_completed`, så de gamle poster stadig kan læses. **Statusnote 2026-10-18 (trin 25.2, implementeret og committet; testet automatisk, ikke runtime-verificeret):** modulet, migration 18 (`merchboard_alert_events`; nummer 17 blev givet til creatorens rabatkoder, ADR-068, efter projektejerens beslutning 2026-10-18), kill switch'en (`alerts_enabled`), MerchAlert-vagten, capability'en `merchboard_manage_alerts` (`RoleManager::VERSION` 6) og routingen ved betalt ordre er implementeret. To præciseringer af pkt. 2: alerts er unikke pr. ordrelinje og **creator** (`UNIQUE (order_item_id, creator_id)`) i stedet for pr. overlay, så et nyt overlay-ID aldrig giver en ny alert for samme linje; og en alert registreres for enhver aktiv creator, også før creatoren har et overlay, så historikken er komplet. Overlayet viser kun alerts fra det tidspunkt, det forbinder (trin 25.3). **Statusnote 2026-10-19 (privacy, projektejerens beslutning):** alerts viser **kun kundens frivillige brugernavn**, aldrig kundens navn. `$FirstName` og `$UserName` giver begge brugernavnet eller "Anonymous" (så skabeloner fra MerchAlert virker uændret), fornavnet læses og gemmes ikke længere, og migration 19 fjerner kolonnen `customer_first_name`. Det samme gælder chatbeskeder (`$Name`, ADR-066) og importen fra MerchAlert (fornavne importeres ikke). Det er en afgrænset undtagelse fra ADR-039 pkt. 7: kun brugernavnet, som kunden selv har skrevet i checkout. **Statusnote 2026-10-19 (trin 25.3, implementeret og committet som `a9b6bce`, CI grøn; testet automatisk, ikke runtime-verificeret):** migration 19 (`merchboard_alert_overlays`), den offentlige overlay-side (`/merchboard-alerts/overlay/{id}/` og legacy `/ccmerch-alert/creator-overlay/{id}/`, kun når MerchAlert ikke er aktivt) med egen CSP, `noindex` og `Referrer-Policy: no-referrer`, feedet `GET merchboard/v1/alerts/overlay/{id}/feed` (cursor på alert-id i stedet for MerchAlerts tidsstempler, long-poll i op til 8 sekunder, højst 60 forespørgsler pr. overlay pr. minut) og overlay-scriptet i TypeScript (`build/overlay.js`; tekster indsættes som tekst, aldrig HTML). Overlays oprettes først fra creatorens dashboard (trin 25.4). **Statusnote 2026-10-19 (trin 25.4; testet automatisk, ikke runtime-verificeret):** sektionen "Alerts" i creator-dashboardet og `/me/alerts/overlay` (opsætning, formularens felter, nyt ID og testalert). Creatoren ændrer kun formularens felter; font, layout og lyde ændres i deres egne trin. Oprettelse og nyt ID auditeres uden ID'er; ændringer af udseendet auditeres ikke (som profilfelter uden forretningsbetydning). Testalerts bruger et fast eksempel-brugernavn ("TestFan") og et tilfældigt publiceret produkt af creatoren og gemmes ikke. **Statusnote 2026-10-19 (trin 25.5, designer og fonte; testet automatisk, ikke runtime-verificeret):** designeren gemmer layoutet i overlayets indstillinger (`layout`, som i MerchAlert), og creatoren kan vælge en godkendt font (ADR-067). Afvigelse fra pkt. 8: fontbiblioteket gemmes ikke i tabellen `merchboard_alert_fonts`, men i to options uden autoload (`merchboard_alert_fonts_key` og `merchboard_alert_fonts_approved`, højst 100 fonte) og kataloget i en transient (30 dage), fordi det er lille og altid læses samlet. Trinnet har derfor ingen migration. Admin-undermenuen "Alerts" (pkt. 7) er oprettet med fanen "Fonts"; de øvrige faner følger i deres trin. Ændringer af fontbiblioteket auditeres (`alert_fonts_key_changed` uden nøglen, `alert_fonts_synced`, `alert_font_approved`, `alert_font_removed`); ændringer af layout og font auditeres ikke (som de øvrige udseendefelter). Ved opt-in-afinstallation slettes fontbibliotekets options og transient. **Statusnote 2026-10-19 (trin 25.6, lyde; testet automatisk, ikke runtime-verificeret):** lydene er vedhæftninger i mediebiblioteket med creatoren som ejer (post meta `_merchboard_alert_sound_creator`); kun ejerens filer afspilles, vises eller slettes. Upload kræver MP3, WAV eller OGG, højst 10 MB og 30 sekunder, og at filen kan læses som lyd i endelsens format (MerchAlert accepterede ulæselige filer). En underkategori afspiller overkategoriens lyd. Den første lyd slår lyde til (`audio_enabled`), fordi en uploadet lyd ellers ikke blev hørt (projektejerens test 2026-10-19); erstatninger ændrer ikke valget. Lyden afspilles uden klik: OBS' browser source kører med `autoplay-policy=no-user-gesture-required` (obs-browser, `browser-app.cpp`). En almindelig browserfane kan blokere lyd, medmindre autoplay er tilladt for sitet; overlay-siden har ingen knap (projektejerens beslutning 2026-10-19). **Statusnote 2026-10-19 (trin 25.6.1–25.6.3, projektejerens ønsker; testet automatisk, ikke runtime-verificeret):** sektionen "Alerts" viser kortene side om side; OBS-URL'en er maskeret, indtil creatoren viser den (kopiér og åbn virker uden); og administratoren har et lydbibliotek (fanen "Sounds" under Merch Dashboard → Alerts, højst 50 lyde, audit `alert_sound_library_added`/`_removed`), som creators kan vælge fra i stedet for at uploade. Bibliotekslyde slettes aldrig af creators og bevares ved opt-in-afinstallation som medier. Lydbiblioteket er en tilføjelse til planen i pkt. 3 og 7. **Statusnote 2026-10-19 (trin 25.6.4, projektejerens ønske):** pkt. 3's undersider bliver menupunkter: "Alerts" er en menugruppe, der åbner og lukker, med "Overlay-indstillinger" og "Historik" (flere kan komme). Det kræver en lille generel udvidelse af dashboardets sektioner (valgfri `group`/`group_label`); stier og adgang er uændrede. **Statusnote 2026-10-19 (trin 25.6.5, projektejerens ønske):** ny overlay-indstilling `text_fit` (`fixed` som MerchAlert og standard, `shrink` eller `grow`), som MerchAlert ikke havde; den normaliseres af `OverlaySettings` som de øvrige indstillinger, og ukendte værdier bliver `fixed`. Ved `grow` vokser en boks i den nederste halvdel af lærredet opad fra sin bundkant, og billedet følger hovedteksten op (projektejerens ønske). **Statusnote 2026-10-19 (trin 25.6.6, projektejerens ønske):** designeren kan vælge flere bokse, flytte dem sammen og justere dem i forhold til lærredet eller hinanden, og ændringer kan fortrydes og gentages (Ctrl+Z/Ctrl+Shift+Z); **trin 25.6.7–25.6.8:** bibliotekslyde har navne, administratoren vælger (audit ved omdøbning), og den nye indstilling `display_from_sound` viser en alert med lyd så længe lyden spiller; **trin 25.6.9:** tekstanimationer (indstillingen `animations`: ind, effekt og ud pr. tekst) som egne implementeringer inspireret af prismic.io's oversigt over CSS-teksteffekter (ingen kopi af eksemplernes kode); hover- og hjemmeside-effekterne er omsat eller udeladt efter projektejerens beslutning; **trin 25.7:** historik og gensend som i MerchAlerts portal, men "Anonymisér brugernavne" gemmes som user meta for den indloggede bruger (ikke i browseren som i MerchAlert, fordi dashboardet ikke bruger browser-storage), og "Stop alle alerts" (projektejerens ønske) virker ved at tømme køen og give overlayet en ny version, så overlay-siden genindlæser sig straks og starter fra "nu"; **trin 25.6.11:** hovedteksten rundt om billedet (indstillingen `text_frame`) som egen implementering med CSS `offset-path: path()` (understøttet i Chrome siden version 55, så også i ældre OBS-browserkilder), inspireret af prismic.io's "Text frame border rotation"; **trin 25.6.10:** tekst med baggrund (indstillingen `text_fills`): egne gradienter/mønstre, creatorens egne billeder (højst 10) og et administrator-billedbibliotek (højst 50), som vedhæftninger markeret med ejer eller bibliotek ligesom lydene; fyldet ligger på hvert bogstav, så boksens baggrund og bogstav-animationerne bevares; boksen til sekundær tekst vises kun, når sekundær tekst er slået til. Grænserne er MerchAlerts standarder og bliver indstillelige i Settings → Alerts i trin 25.9 (ikke i 25.6 som planlagt). Lydfilerne bevares ved opt-in-afinstallation som almindelige medier. Dashboardets CSP har fået `media-src 'self'` til afspilning af creatorens lyde (en generel ændring ud over pkt. 3 om Google Fonts, men kun af sitets egne filer). **Statusnote 2026-10-24 (25.13 review, projektejerens beslutninger):** to udsagn ovenfor er forældede, og pkt. 10 er præciseret. (a) Lyd- og billedfiler bevares ikke længere ved opt-in-afinstallation: alerts' uploadede filer (creators, bibliotekerne og det globale overlay) slettes, men aldrig MerchAlerts egne filer, som importen overtog (markøren `_merchboard_alert_imported` eller `_ccmerch_audio_creator_id`); ventende chat- og webhook-jobs annulleres. (b) Efter "Stop alle alerts" og efter en ændring af indstillingerne starter overlay-siden ikke fra "nu": den genindlæser sig med sin cursor i adressen (60 sekunder, ikke browser-storage), så køb, den endnu ikke har hentet, stadig vises; alerts, den allerede har hentet, forsvinder. (c) Til pkt. 10: importerede alerts markeres (`imported = 1`, schema-version 29) og vises aldrig som nye køb i de live feeds, kun i historikken.

## Context
Projektejeren har et ældre plugin, **MerchAlert** ("CCMerch Alert", Beta 2.0.2, `github.com/CaileanTV/MerchAlert`), som kører i produktion. Når en WooCommerce-ordre bliver betalt (`processing` eller `completed`), viser det en alert pr. ordrelinje i overlayet i OBS (browser source på en hemmelig URL) hos den creator, der ejer produktets kategori, med lyd og en valgfri Twitch-chatbesked. Creators administrerer deres overlay i en portal uden WordPress-login, kun beskyttet af et hemmeligt token i URL'en ("Creator ID"). MerchAlert har sine egne creator-profiler, kategori-tildelinger, tabeller og options med prefixet `ccmerch_`.

Projektejeren vil have alert-systemet fuldt integreret i Merch Dashboard: den kategori, der sættes på en creator i dashboardet, skal aktivere alerts; alerts skal være en undermenu i creator-dashboardet; **alle** funktioner fra creator-portalen skal bevares; alt om Creator ID kan fjernes; og resten af dashboardet skal ændres så lidt som muligt. Projektejeren har givet eksplicit tilladelse til at bruge MerchAlert-repoet som kilde (undtagelse fra Project Isolation, AI-DEVELOPMENT.md). Projektejerens valg 2026-10-18: Twitch-chatbotten kommer med (ADR-066), Google Fonts som i dag (ADR-067), eksisterende data migreres, og brugernavn i checkout, globalt overlay og ordrelog-oversigt kommer med; changelog/releases og MerchAlerts egen oversættelsesside udelades.

## Decision
1. **Modul:** nyt modul `Alerts` (`src/Modules/Alerts/`, `AlertsModule`), som kun registreres sammen med WooCommerce-modulet. Koden skrives om efter projektets konventioner (namespace `MerchBoard\`, egen autoloader, WPCS, PHPStan level 8, strict TypeScript, ingen tredjepartsafhængigheder; ADR-004 og ADR-017). MerchAlerts kode er en funktionel reference og kopieres ikke ukritisk.
2. **Routing:** en ordrelinjes creator findes med `ProductCreatorLink::creator_id()`, altså den samme tilskrivning som sales ledgeren. Kategori-mappingen (`CreatorCategoryService`) sætter produktets link via afstemningen, så kategorien aktiverer alerts; et manuelt produkt-link giver også alerts. Kun aktive creators med et overlay får alerts. Én alert pr. ordrelinje og overlay (`UNIQUE (order_item_id, overlay_id)`), også når ordren går fra `processing` til `completed`.
3. **Creator ID udgår:** token-portalen og MerchAlerts creator-profiler, -tokens og kategori-tildelinger erstattes af dashboardets creators og kategori-mapping. Creator-funktionerne flyttes til dashboard-sektionen **"Alerts"** (filteret `merchboard_dashboard_sections`, capability `merchboard_access_dashboard`) med REST-endpoints under `merchboard/v1/me/alerts`; creatoren findes kun via `CreatorContext` (ADR-007). Alle portalens funktioner bevares: browser source-URL (kopiér, åbn, nyt overlay-ID med advarsel), testalert, alle tekst-, boks- og timingindstillinger, designeren (1920×1080, træk og størrelse, snap-to-grid, opdater preview), fontvalg blandt godkendte fonte, lyd (til/fra, standardlyd med upload, erstat, slet og afspil, lyd pr. egen kategori), historik (10 pr. side, detaljer, anonymisering af navne, gensend af alert eller ordre) og chatbot-fanen (vejledning, til/fra, skabelon, preview, testbesked).
4. **Overlay-siden:** offentlig side, fordi OBS ikke kan logge ind, beskyttet af et hemmeligt overlay-ID (128 bit). ID'et sammenlignes med `hash_equals`, der er rate-limit pr. overlay-ID, siden er `noindex`, har sin egen CSP, og CSS-værdier valideres strengt. Nye alerts hentes med long-poll og short-poll som fallback; MerchAlerts SSE, der holder en PHP-worker i 25 sekunder, bruges ikke. Testalerts og gensendte alerts går gennem en kortlivet kø pr. overlay.
5. **Legacy-URL'er (undtagelse fra ADR-018):** for at migrerede OBS-URL'er virker videre, besvarer modulet også `/ccmerch-alert/creator-overlay/{id}/` og `/ccmerch-alert/overlay/{id}/`. Undtagelsen omfatter kun disse to routes, læsning af MerchAlerts `ccmerch_*`-data ved importen og læsning af ordre-meta `_ccmerch_username` for historiske ordrer. Al ny kode og alle nye data bruger `merchboard`.
6. **Kill switch og dobbeltvagt:** alerts er slået fra som standard (`alerts_enabled` i `merchboard_settings`), også efter en opdatering i produktion; en administrator slår dem til. Så længe MerchAlert er aktivt, sender modulet ingen alerts og viser en admin-notice, så alerts ikke sendes dobbelt og rewrite-reglerne ikke kolliderer.
7. **Admin:** undermenuen **"Alerts"** under Merch Dashboard med fanerne Ordrelog (statuskort og alert-ordrer med filtrene i dag, seneste 24 timer og alle), Globalt overlay (URL, testalert, replay af seneste ordre, designer og lyd), Chatbot (ADR-066), Fontbibliotek (ADR-067) og Import. Settings får sektionen "Alerts". **Statusnote 2026-10-23 (trin 25.9.5, projektejerens valg):** standard-overlays oprettes fra bunden, navngives og designes af administratoren (egen option, højst 20; ingen lyde; tekstfyld kun fra billedbiblioteket). En creator kopierer en ind i sit eget overlay som udgangspunkt efter en forhåndsvisning: udseende og tekster; creatorens lyde, lydtiming og URL bliver, og kopien følger ikke senere ændringer (en kopi, ikke et link). Oprettelse, omdøbning og sletning auditeres; design og kopiering ikke. **Statusnote 2026-10-23 (beløbsvariabler, projektejerens beslutning):** alert-tekster og chatbeskeder kan vise beløb: `$Price` (pr. stk.), `$LineTotal` (linjen) og `$Total` (alt fra creatoren i ordren), det kunden betalte inkl. moms efter rabat, i butikkens format. Det ophæver ADR-066's statusnote 2026-10-20 ("`$Amount` vises ikke") og ADR-069 pkt. 1 ("ingen beløb"); MerchAlerts `$Amount` er nu `$Total`. Beløbene vises kun, hvor creatoren selv bruger variablerne, og kun for creatorens egne varer i ordren. `$OrderNumber` er fjernet og viser intet. Migration 24 (`AddAlertEventAmounts`) gemmer `line_total`, `creator_total` og `currency` på alerten. **Statusnote 2026-10-23 (trin 25.10.1, projektejerens valg):** pkt. 10 er implementeret som fanen "Import" (tørkørsel, backup-bekræftelse med fingerprint, én transaktion pr. creator, idempotens, audit `alert_creator_imported`/`alert_import_completed`). Projektejerens valg: har en creator allerede et overlay med et andet ID, erstattes det af MerchAlerts; chatbottens skabelon (`$Name` → `$UserName`), til/fra og beskedlog flyttes, og creatoren tilføjer botten igen; det globale overlay importeres slået fra. Indstillinger, fonte og det globale overlay importeres kun ved første kørsel; en ny kørsel tilføjer kun manglende alerts og beskeder og rører ikke creatorens senere ændringer. MerchAlerts `enable_alerts` håndhæves ikke dér og importeres ikke; dets standardlabel "Stream Username" importeres ikke. Fontene ligger i options, ikke i tabellen `merchboard_alert_fonts` (pkt. 8). 25.10 er delt i 25.10.1–25.10.3, og slutreviewet (25.10.2) og runtime-testen af hele fase 25 er flyttet til 25.13 (projektejerens ønske). **Statusnote 2026-10-23 (trin 25.9.6, projektejerens valg):** administratoren sætter creatorernes side "Overlay-indstillinger" op i fanen "Creator-siden": to faste kolonner plus fuld bredde øverst, hvert kort med sin plads og rækkefølge, felternes rækkefølge i hvert kort og kortet "Designs" i fuld bredde eller en kolonne og eventuelt kompakt (forhåndsvisningen skjult, til creatoren åbner den). Intet kan skjules. Træk og slip plus knapper; "Nulstil til standard". Designeren står altid nederst, og "Billeder til tekst" følger altid "Animationer og tekstfyld". Én opsætning for alle creators (option uden autoload, auditeret); ingen migration. **Statusnote 2026-10-23 (tilføjelse efter trin 25.9.5, projektejerens ønske og valg):** en creator kan gemme sit overlays design som egne designs (udseende, tekster og lyde; højst 10; kun creatoren selv, creator-meta `alert_designs` via `/me`) og gemme nuværende som nyt, tage i brug, overskrive med nuværende, omdøbe og slette fra ét kort "Designs" øverst på siden, hvor også standard-overlays vælges. En egen lydfil bevares, mens overlayet eller et design bruger den. Ingen migration; ikke auditeret. **Statusnote 2026-10-23 (trin 25.9.4, projektejerens krav og valg):** det globale overlay må genbruge dele fra creator-overlayet, men er **totalt isoleret**: egen option `merchboard_alert_global_overlay` (ingen række i overlay-tabellen), eget ID, egen URL og route (MerchAlerts `/ccmerch-alert/overlay/{id}/` besvares, mens MerchAlert er inaktiv, jf. pkt. 5), eget feed, egen testkø, egne lyde og billeder (egen attachment-meta) og egne admin-REST-routes. Det viser kun creator-varer (de alerts, der registreres for aktive creators; MerchAlert viste alle ordrer), bruger samme designer og kort som creators (monteret i admin), har eget til/fra (fra som standard) ud over kill switchen og egne uploads plus bibliotekerne; lyd pr. kategori gælder alle produktkategorier. Indstillinger auditeres ikke; oprettelse, til/fra og ny URL gør. **Statusnote 2026-10-23 (trin 25.9.3, projektejerens valg):** fanen Ordrelog er første fane og standard; den viser statuskort (alerts, WooCommerce, ordrer og alerts/creators i perioden), ordrer med alerts på tværs af creators (i dag fra midnat i sitets tidszone, seneste 24 timer, alle; 20 pr. side) og chatbottens udfald pr. platform. Den er kun visning (ingen audit), opdateres med en knap og ikke automatisk, og viser kun kundens frivillige brugernavn. Schema-version 23 tilføjer indekser til forespørgslerne (`merchboard_alert_events.created_at`, `merchboard_alert_chat_messages.order_id`). **Statusnote 2026-10-22 (trin 25.9.2):** grænserne for lydfiler er indstillinger i `merchboard_settings` (`sound_max_bytes`, 100 KB–500 MB, standard 10 MB; `sound_max_seconds`, 1–3600, standard 30), indtastet som MerchAlert i KB/MB og sekunder/minutter. Ugyldige værdier afvises i stedet for at blive afrundet (MerchAlert afrundede til nærmeste grænse). De gælder for nye uploads (creators og lydbiblioteket); uploadede lyde bliver. Sitets upload-grænse gælder stadig, når den er mindre. Efter projektejerens ønske samme dag kan administratoren give én creator egne grænser på creatorens redigeringsside (creator-meta `alert_sound_limits`, hver grænse valgfri; tomt = standarden; samme intervaller, så både højere og lavere end standarden er muligt). De gælder kun creatorens egne uploads, ikke lydbiblioteket, og auditeres som `alert_creator_sound_limits_changed`. Ny capability `merchboard_manage_alerts` til administratorer (`RoleManager::VERSION` hæves). Audit-actions for skift af overlay-ID, ændringer af chatbot og credentials, fontgodkendelse og import, uden persondata i context.
8. **Data:** nye tabeller via migrationer fra 18 (17 er givet til ADR-068): `merchboard_alert_overlays`, `merchboard_alert_events` (historikken; erstatter MerchAlerts ordrelog-tabeller), `merchboard_alert_chatbot`, `merchboard_alert_chat_messages` og `merchboard_alert_fonts`. Indstillinger i `merchboard_settings`; hemmeligheder i separate options uden autoload. Baggrundsarbejde via Action Scheduler (`JobQueue`), ikke WP-Cron. Tabellerne følger pluginets opt-in-sletning ved afinstallation (ADR-025).
9. **Brugernavn i checkout:** et valgfrit felt i både klassisk checkout og blok-checkout, gemt som ordre-meta `_merchboard_alert_username` via WooCommerce CRUD (HPOS). Templatevariablen `$UserName` falder tilbage til `_ccmerch_username` og derefter til "Anonymous". **Statusnote 2026-10-22 (trin 25.9.1, projektejerens beslutninger):** feltet er slået fra som standard og vises kun, mens alerts er slået til (Settings → Alerts → "Brugernavn i checkout"), og kun når kurven indeholder en creators produkt. Efter projektejerens feedback samme dag ligger feltet bag en afkrydsning ("Vis mit brugernavn i creatorens livestream (overlay og chat). Det vises offentligt."), som erstatter den lange hjælpetekst: feltet vises først, når afkrydsningen er sat, og navnet bruges kun da, så det ikke udfyldes ved en fejl. Alerten og chatbeskeden sendes stadig uden afkrydsning, men anonymt ("Anonymous"). Label og afkrydsningstekst kan redigeres (tomme = oversatte standardtekster). Brugernavnet renses til én linje uden tags og kontroltegn og må højst være 50 tegn (længere giver en fejl i checkout). I blok-checkouten er afkrydsning og felt to "additional checkout fields" (`merchboard/alert-username-show` og `merchboard/alert-username`, placering "order") med WooCommerces regler for skjulte felter: feltet er skjult, indtil afkrydsningen er sat, og begge er skjult, når Store API-kurvens `extensions.merchboard.has_creator_products` er `false`. WooCommerce gemmer dem som `_wc_other/…`; læseren tager `_merchboard_alert_username`, så blok-feltet (kun med afkrydsningen sat), så `_ccmerch_username`. Et tomt felt gemmer intet (MerchAlert gemte "Anonymous"). Pluginets nøgler (også afkrydsningens) slettes ved opt-in-afinstallation; MerchAlerts nøgle bevares.
10. **Migrering fra MerchAlert:** et admin-værktøj (fanen Import) med tørkørsel, påkrævet bekræftelse, én transaktion pr. creator, idempotens og audit. MerchAlert-creatorens kategori matches mod `merchboard_creator_categories`; creators uden match vises og springes over. Overlay-ID'er (uændrede), indstillinger (valideret), lydvedhæftninger, alert-historik, chatbot-kanal, til/fra, skabelon og beskedlog, det globale overlay, godkendte fonte, Google-API-nøglen og grænserne fra indstillingerne flyttes. Twitch-tokens og app-secret migreres ikke (ADR-066). Importen forudsætter en backup, og at MerchAlert er deaktiveret, men ikke afinstalleret (MerchAlerts afinstallation sletter dens tabeller).
11. **Fravalgt fra MerchAlert:** changelog/releases (inkl. REST `ccmerch/v1/releases`), oversættelsessiden, den skjulte kanal-autorisation pr. creator (`channel:bot`), SSE og den ubrugte alert-engine.

## Alternatives considered
- **Beholde MerchAlert som separat plugin med en bro:** to creator-modeller og to sæt kategori-tildelinger, der skal holdes i sync, og token-portalen uden login består. Fravalgt.
- **Indlejre MerchAlerts vanilla-JS-portal uændret (iframe eller mount):** virker ikke under dashboardets CSP (inline `onclick`), og token-adgangen skulle bevares. Fravalgt.
- **Routing direkte på produktets kategori (MerchAlerts model):** kan give en anden creator end salgets tilskrivning ved manuelle links. Fravalgt til fordel for én kilde.
- **Ny start uden migrering:** creators skulle sætte alt op igen og ændre OBS-URL'er. Fravalgt af projektejeren.

## Reason
Én creator-model, én kategori-mapping og én login-beskyttet creator-adgang i stedet for to systemer; alert-funktionerne bevares, og eksisterende OBS-opsætninger virker videre.

## Security
- Creator-adgang flyttes fra et token i URL'en til WordPress-login, `CreatorContext` og REST-nonces; creatoren kan kun se og ændre sit eget overlay, sin historik og sin chatbot.
- Overlay-ID'et er det eneste offentlige hemmelige element: 128 bit, `hash_equals`, rate-limit, `noindex`, og et nyt ID gør det gamle ugyldigt med det samme.
- Lyd-upload: kun creatorens egne filer, MIME-, størrelses- og længdekontrol; kun ejeren kan slette.
- MerchAlerts kendte svagheder rettes: CSS-injektion i overlayet, debug-logning ved hvert kald, dobbelte chatbeskeder og manglende rate-limit.
- **Personoplysninger:** alert-events gemmer kundens frivillige brugernavn, som vises i creatorens historik og i overlayet; kundens fornavn gemmes ikke (statusnote 2026-10-19). En retention-politik for alert-data er ikke besluttet (åbent punkt).

## Migration/data implications
Nye tabeller (migrationer fra 18) og nye nøgler i `merchboard_settings`. MerchAlerts data læses kun af importen og ændres ikke. Efter en vellykket import kan projektejeren afinstallere MerchAlert. Lyd-vedhæftninger beholder deres filer; kun deres meta overføres.

## Consequences
- Fase 25 i ROADMAP med trinene 25.1–25.10 (senere udvidet til 25.13, ROADMAP).
- Dashboardets eneste generelle ændring er CSP'en for Google Fonts (ADR-067); resten er nye sektioner, sider, routes og tabeller. *Statusnote 2026-10-24:* ikke længere den eneste: menugrupper i sektionerne (`group`/`group_label`, trin 25.6.4), `media-src 'self'` i CSP'en (trin 25.6) og `Dialog` og siden "Nyheder" (ADR-072) er også generelle ændringer af dashboardet.
- Produktionsprocedure: backup → deaktivér MerchAlert → opdatér Merch Dashboard → import → slå alerts til. Udføres af projektejeren.

## Related
ADR-004, ADR-007, ADR-016, ADR-017, ADR-018, ADR-025, ADR-033, ADR-066, ADR-067.

---

# ADR-066: Twitch som godkendt ekstern service (alert-chatbot)

## Date
2026-10-18

## Status
Accepteret af projektejeren 2026-10-18. Godkender Twitch som ekstern service efter ADR-016. **Statusnote 2026-11-10:** ADR-106 udvider brugen med kundens eget Twitch-login (scope `user:read:subscriptions`) og `GET helix/subscriptions/user`, kun til rabat til Twitch-subscribers. **Statusnote 2026-10-20 (projektejerens beslutninger før trin 25.8; erstatter pkt. 1–4 hvor de afviger):**
- **Chatbot-badge og chat identity:** botten skal opfylde Twitchs krav ([Chatbot Badge and Chat Identity](https://dev.twitch.tv/docs/chat/#chatbot-badge-and-chat-identity)). Beskeder sendes derfor med Send Chat Message og et **app access token** (client credentials), ikke bottens bruger-token som i MerchAlert. Botten lytter til chatten med EventSub `channel.chat.message` over **webhook** med app access token, så den står under "Chat Bots". Det er også den model, Twitch kræver for verificerede bots, som projektejeren vil søge (højere rate limit).
- **Bot-kontoen** forbindes af en administrator med OAuth (authorization code) og scopes `user:read:chat user:write:chat user:bot`. Bottens bruger-token bruges kun til at slå konto-id'et op og gemmes ikke: godkendelsen hos Twitch er det, app-tokenet bruger.
- **Kanal-autorisation pr. creator (ændrer pkt. 2 og "Alternatives considered"):** creatoren tilføjer selv botten til sin kanal fra dashboardet ved at godkende `channel:bot` (OAuth). Kun kanalens id og navn gemmes, ikke creatorens token. Botten kan ikke være kanalens egen konto. Administratoren sætter ikke længere kanalen.
- **Godkendte endpoints (udvider pkt. 1):** `https://id.twitch.tv/oauth2/authorize` og `/oauth2/token` (authorization code og client credentials), `https://api.twitch.tv/helix/users`, `https://api.twitch.tv/helix/chat/messages` og `https://api.twitch.tv/helix/eventsub/subscriptions`. Twitch kalder sitets webhook (`POST merchboard/v1/alerts/twitch/eventsub`), som verificerer Twitchs HMAC-signatur. Admin-siden kan vise Twitchs indlejrede chat (`https://www.twitch.tv/embed/{kanal}/chat`) som fallback, hvor webhooks ikke kan modtages (fx Local).
- **Chatvindue i admin:** de seneste chatbeskeder fra EventSub gemmes kortvarigt (24 timer, højst 200 pr. kanal) og vises i et chatvindue med "Send som bot". Det er offentlige chatbeskeder fra seerne (persondata: brugernavn og tekst), derfor den korte opbevaring.
- **Beskedform:** administratoren vælger mellem én besked pr. ordrelinje (som MerchAlert) og én pr. ordre. Ved én pr. ordre vælger administratoren også, hvordan hver vare vises i listen (`$Products`), og skilletegnet.
- **Variabler:** kun alert-variablerne (`$UserName`/`$Name`, `$Product`, `$Quantity`, `$Category`, `$Variation`, `$OrderNumber`, ved én pr. ordre også `$Products` og `$ItemCount`). Beløbet (`$Amount`) vises ikke; i importerede skabeloner bliver det tomt. Det strammer pkt. "Security" om beløb. *(Ophævet 2026-10-23 af projektejeren: beløbsvariablerne `$Price`, `$LineTotal` og `$Total`; `$Amount` er `$Total`, og `$OrderNumber` er fjernet. Se ADR-065's statusnote om beløbsvariabler.)*
- **Rate limit:** beskeder sendes gennem Action Scheduler i en kø, der overholder Twitchs svar (`Ratelimit-*`) og prøver igen efter 429; mellem linjer i samme ordre venter køen mindst et sekund (Twitchs grænse pr. kanal). Creator-siden anbefaler at give botten moderator eller VIP. Admin-siden viser den seneste grænse, Twitch har meldt, så en verificering kan ses.
- **Kryptering (pkt. 5) og ingen migrering af hemmeligheder (pkt. 6)** er uændrede; app-secret, app-token og webhook-secret krypteres.

**Implementeringsnote 2026-10-20 (trin 25.8, implementeret; testet automatisk, ikke runtime-verificeret):** som statusnoten. Modulets `Chatbot/`-klasser, migration 20 (`merchboard_alert_chatbot`, `merchboard_alert_chat_messages`, `merchboard_alert_chat_log`), options `merchboard_alert_twitch` og `merchboard_alert_chatbot_format`, admin-fanen "Chatbot", creatorens `/me/alerts/chatbot` og de offentlige `GET /alerts/twitch/callback` og `POST /alerts/twitch/eventsub`. Token-kontrol (pkt. 4) er et afvist app-token, der fornyes én gang ved afsendelse, og et app-token, der hentes igen en time før udløb; der er intet tilbagevendende job, fordi bruger-tokens ikke gemmes. Afsendelsen køer ét job pr. creator og ordre (ingen `usleep`). Hvor webhooks ikke kan modtages, viser admin-siden Twitchs indlejrede chat og et link til chatten hos Twitch (Twitch indlejrer kun på HTTPS-sider). **Statusnote 2026-10-20:** chatbotten udvides til Kick som én fælles chatbot på tværs af platforme (ADR-069, trin 25.8.1–25.8.2); Twitchs opførsel efter denne ADR er uændret.

## Context
MerchAlert sender en chatbesked i creatorens Twitch-kanal, når en ordre med creatorens produkter bliver betalt. Projektejeren vil beholde chatbotten i integrationen (ADR-065). ADR-016 kræver en ADR for hver ekstern service.

## Decision
1. **Godkendte endpoints:** `https://id.twitch.tv/oauth2/authorize`, `/oauth2/token` og `/oauth2/validate`, `https://api.twitch.tv/helix/users` og `https://api.twitch.tv/helix/chat/messages`. Andre Twitch-endpoints kræver en ny ADR.
2. **Model:** én central bot-konto, forbundet af en administrator med `merchboard_manage_alerts` via projektejerens egen Twitch-app (Client ID og Secret) og OAuth med scopes `user:write:chat user:bot`. Administratoren sætter creatorens kanal; creatoren slår beskeder til og fra og redigerer skabelonen. Der er ingen kanal-autorisation pr. creator.
3. **Afsendelse:** ét baggrundsjob pr. creator og ordre via Action Scheduler (`JobQueue`), ikke WP-Cron og ingen `usleep` i web-requests. Beskedloggen (`UNIQUE (creator_id, order_item_id)`) kontrolleres før afsendelse, så en ordre, der går fra `processing` til `completed`, ikke giver dobbelte beskeder. Testbeskeder og gensendelser sendes kun ved en eksplicit handling.
4. **Tokens:** gyldigheden kontrolleres og fornyes af et tilbagevendende job; OAuth-flowet bruger et engangs-`state`. Kald har timeout, og fejl logges uden tokens eller secrets.
5. **Kryptering:** app-secret og tokens krypteres med sodium `secretbox`. Nøglen afledes af `wp_salt('auth')` med et alerts-specifikt domæne og er adskilt fra `MERCHBOARD_PAYOUT_KEY` (ADR-056). Skiftes saltene, kan de gemte værdier ikke længere læses, og botten skal forbindes igen.
6. **Ingen migrering af hemmeligheder:** MerchAlerts tokens og app-secret (AES-256-CBC uden MAC) migreres ikke; administratoren forbinder botten igen efter importen. Kanal, til/fra og skabelon migreres (ADR-065).

## Alternatives considered
- **Kanal-autorisation pr. creator (`channel:bot`):** findes skjult i MerchAlert uden UI. Fravalgt; kan tilføjes senere med en ny beslutning.
- **Tredjeparts Twitch-SDK:** strider mod ADR-004. Fravalgt.
- **Genbruge `MERCHBOARD_PAYOUT_KEY`:** blander formål og øger konsekvensen af et læk. Fravalgt.

## Reason
Projektejeren vil bevare chatbotten; Twitch er den eneste mulige modtager.

## Security
- Twitch-secrets og -tokens forlader aldrig serveren og vises ikke i UI efter gemning.
- **Personoplysninger sendes til Twitch og vises offentligt i chatten:** beskeden kan indeholde kundens frivillige brugernavn (`$UserName`; `$Name` giver også brugernavnet, ADR-065, statusnote 2026-10-19), produkt og beløb, afhængigt af creatorens skabelon. Projektejeren er ansvarlig for at informere kunderne (fx i checkout eller privatlivspolitikken); det er ikke juridisk vurderet.

## Migration/data implications
Tabellerne `merchboard_alert_chatbot` og `merchboard_alert_chat_messages` (ADR-065) og options uden autoload til krypterede credentials og tokens.

## Consequences
Twitch er en godkendt ekstern service for projektet, kun til denne funktion. Efter importen skal botten forbindes igen i admin.

## Related
ADR-004, ADR-016, ADR-056, ADR-065.

---

# ADR-067: Google Fonts som godkendt ekstern service (alert-overlay)

## Date
2026-10-18

## Status
Accepteret af projektejeren 2026-10-18 med GDPR-forbehold. Godkender Google Fonts som ekstern service efter ADR-016. **Statusnote 2026-10-19 (fase 25, trin 25.5, implementeret; testet automatisk, ikke runtime-verificeret):** pkt. 1–4 er implementeret (`AlertFonts`, fanen "Fonts" under Merch Dashboard → Alerts, CSP i `ShellController` og `OverlayPage`). Fontbiblioteket gemmes i options og en transient i stedet for tabellen `merchboard_alert_fonts` (se "Migration/data implications" og statusnoten på ADR-065). Præciseringer: serveren kalder kun katalog-endpointet, kun på administratorens forespørgsel (timeout 15 sekunder, ingen redirects); stylesheet-URL'en beder kun om de vægte, familien har (`https://fonts.googleapis.com/css2?family=…:wght@…&display=swap`); en font, der fjernes, indlæses ingen steder, og overlays, der brugte den, viser standardfonten, mens creatorens valg bevares, hvis fonten godkendes igen; der hentes intet fra Google, før en administrator har godkendt en font, og en creator har valgt den; dashboardets `connect-src` og `script-src` er uændrede. Import af godkendte fonte og API-nøglen fra MerchAlert følger i trin 25.10.

## Context
MerchAlerts overlay-designer lader creatoren vælge en skrifttype blandt fonte, som administratoren har godkendt fra Google Fonts-kataloget. Projektejeren har valgt at bevare Google Fonts som i dag frem for selvhostede fonte eller systemfonte (2026-10-18).

## Decision
1. **Katalog:** administratoren synkroniserer kataloget fra `https://www.googleapis.com/webfonts/v1/webfonts` med en Google API-nøgle og godkender fonte i fanen Fontbibliotek. Nøglen gemmes i en option uden autoload og vises ikke igen efter gemning.
2. **Indlæsning:** fonte indlæses i browseren fra `https://fonts.googleapis.com` (CSS) og `https://fonts.gstatic.com` (fontfiler), kun i creator-dashboardet og på overlay-siden.
3. **CSP:** dashboard-shellens politik (`ShellController`) udvides med `https://fonts.googleapis.com` i `style-src` og `https://fonts.gstatic.com` i `font-src`; overlay-sidens egen CSP får det samme. Det er den eneste generelle ændring af dashboardet i fase 25. *Statusnote 2026-10-24:* ikke længere den eneste; se ADR-065, Consequences.
4. **Validering:** kun godkendte fontfamilier fra kataloget kan vælges og gemmes, og navnet valideres, før det bruges i CSS eller en URL.

## Alternatives considered
- **Selvhostede fonte (anbefalet af udviklingen):** ingen eksterne kald ved runtime og intet GDPR-problem. Fravalgt af projektejeren.
- **Kun systemfonte:** simplest, men begrænser designet. Fravalgt.

## Reason
Projektejerens valg: creators beholder det fontudvalg, de har i dag.

## Security
**GDPR-forbehold:** når en font hentes fra Googles servere, sender browseren brugerens IP-adresse til Google. Det rammer creators i dashboardet og den computer, der kører OBS, ikke butikkens kunder. En tysk domstol (LG München I, januar 2022) har anset dynamisk indlejring af Google Fonts uden samtykke for en overtrædelse af GDPR. Projektejeren har accepteret risikoen; det er ikke juridisk vurderet. Overgang til selvhostede fonte kræver en ny beslutning.

## Migration/data implications
Tabellen `merchboard_alert_fonts` (ADR-065). Godkendte fonte og API-nøglen migreres fra MerchAlert.

## Consequences
Google Fonts er en godkendt ekstern service for projektet, kun til denne funktion.

## Related
ADR-016, ADR-065.
---

# ADR-068: Creatorens egen rabatkode udelukker ordren (trin a og b)

## Date
2026-10-18

## Status
Accepteret af projektejeren 2026-10-18: implementeringstilladelse til trin a og b af creator-rabatkodefunktionen, hvis design blev godkendt 2026-10-12 (designbeslutning 1–7, låseprotokollen og K1–K6 i ROADMAP.md, fase 24). **Implementeret i version 1.0.1** (schema-version 17; tag `v1.0.1` på `5822333`). Testet automatisk. **Statusnote 2026-10-19:** projektejeren har installeret 1.0.1 i produktion og oplyst, at den virker; det er ikke verificeret af AI-agenter, og Local-testen af præcis 1.0.1 er ikke gennemført. Trin c er ikke implementeret: tilbageholdelse, "Bekræft"/"Ophæv" og spejlrækker (K2).

## Context
Hver creator får en WooCommerce-kupon fra virksomheden, så creatoren kan købe sit eget merchandise uden at betale for sin fortjeneste. Indtil 1.0.1 talte sådanne ordrer som almindelige salg. Creatoren fik salg, fortjeneste og kommission af den rabatterede pris (ADR-049), og koden var ikke registreret nogen steder i Merch Dashboard. Projektejeren har 2026-10-18 givet tilladelse til at implementere funktionen i tre trin og først bygge trin a og b. Beslutningerne samme dag:
- koden skal kunne ses af creatoren, men være skjult, indtil creatoren aktivt vælger at vise den;
- ældre ordrer skal ikke med;
- arbejdet udgives som 1.0.1 før fase 25.

## Decision
1. **Registrering (trin a, K1, K4, K5):**
   - Ny tabel `merchboard_creator_codes`. En registrering består af creatoren, den normaliserede kode (som WooCommerce: `wc_format_coupon_code()` + `wc_strtolower()`), kuponens ID, gyldig fra (registreringen) og gyldig til (tom = aktiv), oprettet af og afsluttet af.
   - Registreringer bevares permanent; et skift afslutter den gamle og opretter en ny.
   - Højst én aktiv kode pr. creator og én aktiv creator pr. kode. Det håndhæves af navngivne låse (creator, derefter kode), en ny kontrol i transaktionen og UNIQUE-nøgler på kolonner, der kun er udfyldt, mens registreringen er aktiv.
   - Kuponen skal findes og må ikke være en gavekortkode; kan det ikke kontrolleres, afvises registreringen. **Ændring af K5 (projektejeren, 2026-10-18):** kuponen behøver ikke at være begrænset til en e-mailadresse, og creatoren behøver ingen koblet bruger. Alle ordrer med koden udelukkes derfor, uanset hvem der køber.
   - Rettigheden er `merchboard_manage_creator_pricing`; der er ingen ny capability og derfor ingen ny rolleversion. Registrering og afslutning auditeres.
2. **Creatorens visning (trin a):**
   - `GET /me/discount-code` (kun `CreatorContext`) returnerer den aktive kode eller null.
   - Profilen viser kortet "Din rabatkode" med forklaringen. Koden hentes og vises først, når creatoren trykker "Vis rabatkode", og kan skjules igen. Koden indgår ikke i andre svar eller i siden.
3. **Udelukkelse (trin b, M2, designbeslutning 5):**
   - Ny tabel `merchboard_order_exclusions` med én afgørelse pr. ordre og creator (`excluded` eller `open`; primærnøgle `(order_id, creator_id)`), gemt ved første vurdering i synkroniseringen og aldrig slettet automatisk.
   - En registrering omfatter en ordre, når en af ordrens kuponkoder matcher den, og dens periode [fra, til) indeholder ordrens WooCommerce-oprettelsestidspunkt. Udløseren er brugen af koden.
   - **Pr. creator (projektejerens præcisering 2026-10-18, retter den første 1.0.1, der udelukkede hele ordren):** kun linjerne fra den creator, hvis kode er brugt, udelukkes. Andre creators' linjer i samme ordre tæller normalt i salg, fortjeneste, payout og ordrehistorik. Bruges flere creators' koder, udelukkes hver af deres linjer. En kode uden linjer fra sin creator i ordren udelukker intet.
   - Den creators linjer får ingen ledger-rækker, heller ikke senere. Har de allerede rækker, ændres de ikke; alle læsemodeller udelader dem gennem ét fælles filter pr. ordre og creator. Afregnede rækker tæller fortsat med deres gemte værdi i saldoen.
   - Har den creators linjer rækker i et udstedt bilag, bliver afgørelsen `open` (K2). Afgørelsen tages under ordrens lås, med creatorens række låst `FOR UPDATE` (låseprotokollen), i samme transaktion som audit-posten (`order_excluded_by_creator_code`, uden aktør).
   - Ukendte kupondata læses aldrig som "ingen kode": synkroniseringen fejler og skriver intet.
4. **Admin:**
   - Sektionen "Rabatkode" på creatorens side med historik og en advarsel ved afvigelser fra K5. En afvigelse afslutter aldrig registreringen; afgørelsen gemmer et afvigelsesflag.
   - Ordrehistorikken markerer ordrer og viser alle afgørelser med filter på åbne sager.
5. **Ældre ordrer:** omfattes ikke (projektejerens beslutning 2026-10-18; K1).
6. **Migration og version:** migration 17 (`CreateCreatorCodeTables`), version 1.0.1. Fase 25's migration (alert-tabellen) flyttes til 18 efter projektejerens beslutning 2026-10-18.
7. **Undtagelse fra reglerne for migrationer og tags (projektejerens udtrykkelige beslutning 2026-10-18):**
   - Den første 1.0.1 (tag `v1.0.1` på `e8743f2` og en draft-release med 0 downloads, aldrig udgivet) udelukkede hele ordren.
   - Rettelsen genbruger version 1.0.1: tagget og draft-releasen slettes og laves igen på den rettede commit.
   - Migration 17 er ændret på stedet: `merchboard_order_exclusions` har nu nøglen `(order_id, creator_id)`. Det er sket, selvom DATABASE.md siger, at en udgivet migration aldrig ændres, og ADR-028 kun tillader sletning af et pushet tag efter projektejerens beslutning. Det er tilladt, fordi 1.0.1 ikke var udgivet eller installeret.
   - Merch Dashboard Local havde kørt den gamle migration 17 og er rettet med en `ALTER TABLE`, så data er bevaret.
   - Et site, der har kørt den gamle migration 17, får ikke den nye nøgle. Projektejeren bekræfter, at det kun er Local.

## Alternatives considered
- **Tilbageførsler i ledgeren for allerede synkroniserede ordrer** (udviklingens første forslag 2026-10-12): fravalgt med M2 (designbeslutning 1), fordi "Ophæv" (trin c) så skulle genskabe rækker.
- **Gemme koden som creator-meta:** ingen historik og ingen databasegaranti for unikhed. Fravalgt.
- **Ny capability:** fravalgt (K4).
- **E-mailbegrænsning på kuponen (K5 som godkendt 2026-10-12):** fravalgt af projektejeren 2026-10-18. Den ville have forhindret, at en delt kode udelukker andres køb, men koden behøver ikke være låst til én e-mailadresse.
- **Ny backfill-status "udelukket":** den ville ændre formatet på gemte jobs og audit-poster. En udelukket ordre tæller ikke og rapporteres derfor som "not counted".

## Reason
Projektejerens krav og godkendte design. Ét fælles filter gør det umuligt, at salg, fortjeneste, saldo og bilag anvender reglen forskelligt.

## Security
Server-side capability-kontrol og en nonce bundet til handlingen og creatoren; creator-API'et er `/me`-scoped. Audit-nøglerne undgår ordet "registration", som LogContext maskerer (derfor `creator_code_id`).

## Migration/data implications
Schema-version 17 tilføjer to tabeller (dbDelta, idempotent). Der ændres intet eksisterende, og der dannes ingen rækker for eksisterende ordrer. Begge tabeller bevares ved opt-in-afinstallation (ADR-059), fordi de forklarer, hvorfor en ordre mangler i salg og bilag.

## Consequences
- Creatorens egne køb med koden tæller ikke længere fra registreringen og frem.
- En åben sag (koden tilføjet efter afregning) holder endnu ikke det afregnede beløb tilbage; det kommer i trin c. Sagen vises tydeligt for administratoren.
- Skæringsdatorapporten (`bin/`) kender ikke udelukkelserne.

## Related
ADR-007, ADR-037, ADR-038, ADR-049, ADR-052, ADR-054, ADR-055, ADR-059, ADR-060, ADR-064.

---

# ADR-069: Kick som godkendt ekstern service (fælles alert-chatbot)

## Date
2026-10-20

## Status
Accepteret af projektejeren 2026-10-20, inklusive at creatorens Kick-tokens gemmes krypteret ("så længe den krypteres, og ikke kan tilgås af andre end os"). Godkender Kick som ekstern service efter ADR-016. **Implementeringsnote 2026-10-20 (trin 25.8.2; testet automatisk, ikke runtime-verificeret):** som beslutningen, med disse præciseringer: scopes er `channel:read chat:write events:subscribe` (`/public/v1/users` bruges ikke; kanalen slås op med `/public/v1/channels`); bottens navn indtastes af administratoren og vises kun for creators; en ukendt `Retry-After` giver 60 sekunders venten; Kicks offentlige nøgle hentes højst hvert 10. minut igen ved en ugyldig signatur; migration 20 lader nu eksisterende tabeller være. Projektejeren besluttede samme dag at udskyde YouTube, men genoptog det samme aften (ADR-070). **Statusnote 2026-10-20 (devpage):** projektejeren har afprøvet Kick-chatbotten på devpage: virker. Første forsøg fejlede med 401 ved kanalopslaget, fordi Kick-appen ikke havde scopet `channel:read` slået til; app-scopes skal slås til i Kick-appens indstillinger (`channel:read`, `chat:write`, `events:subscribe`). Siden viser nu fejlkoden, og det mislykkede trin logges (`fd3e68b`).

## Context
Twitch-chatbotten (ADR-066, trin 25.8) virker på devpage. Projektejeren vil have præcis samme setup på Kick og lægger vægt på, at chatbotten opleves ens på tværs af platforme. Kicks offentlige API ([docs.kick.com](https://docs.kick.com/)) understøtter at sende en chatbesked som bot (`POST /public/v1/chat` med `type: "bot"`), at lytte til chatten med webhook-eventet `chat.message.sent` og OAuth 2.1 med PKCE.

Den afgørende forskel fra Twitch: en bot-besked sendes med **kanalejerens** bruger-token med scope `chat:write` ("Send chat messages and allow chat bots to post in your chat") og går altid til kanalen bag tokenet. Twitch sender med et app access token, så der gemmes ingen bruger-tokens (ADR-066). På Kick skal creatorens token bruges ved hver afsendelse og derfor gemmes.

## Decision
1. **Én chatbot, flere platforme.** Chatbot-motoren fra 25.8 bliver platformsuafhængig: Action Scheduler-køen, beskedloggen (aldrig to gange, gensend fra historikken), beskedformatet (én pr. ordrelinje eller én pr. ordre, administratorens valg), skabelonen og alert-variablerne (kun alert-variabler, ingen beløb, ADR-066) og den kortvarige chatlog (24 timer, højst 200 pr. kanal) deles. Hver platform er en adapter med login, afsendelse, abonnement og webhook-verifikation. Twitchs opførsel ændres ikke.
2. **Ens oplevelse.**
   - **Creator (Alerts → Chatbot):** ét kort pr. platform med "Tilføj botten til din kanal" (OAuth hos platformen med kanalens konto), "Send testbesked" og "Fjern botten". Skabelonen er fælles; beskeder slås til og fra pr. platform.
   - **Admin (fanen "Chatbot"):** én sektion pr. platform med app (Client ID og Secret), bot, tjekliste for badge og verificering, kanaler og chatvindue med "Send som botten".
3. **Godkendte Kick-endpoints:**
   - Login: `https://id.kick.com/oauth/authorize`, `/oauth/token` (authorization code med PKCE, refresh token og client credentials) og `/oauth/revoke`.
   - API: `https://api.kick.com/public/v1/users`, `/channels`, `/chat`, `/events/subscriptions` og `/public-key`.
   - Andre Kick-endpoints kræver en ny ADR.
4. **Afsendelse:** `POST /public/v1/chat` med `type: "bot"` og creatorens access token. Beskeden kommer fra appens bot-konto, som administratoren opretter hos Kick under appen. Der sendes ikke som almindelig bruger (uden badge), medmindre projektejeren beslutter det senere. Kicks rate limits er ikke dokumenteret; køen holder mindst et sekund mellem beskeder i en kanal og prøver igen efter 429 (efter `Retry-After`, hvis Kick sender den, ellers 60 sekunder; højst 5 forsøg som Twitch).
5. **Creatorens Kick-token (projektejerens godkendelse 2026-10-20):**
   - Access- og refresh-token gemmes **krypteret** med libsodium (`sodium_crypto_secretbox`, tilfældig nonce pr. værdi). Nøglen afledes af `wp_salt( 'auth' )` med et Kick-domæne, adskilt fra Twitch-nøglen og `MERCHBOARD_PAYOUT_KEY` (ADR-056).
   - Tokens dekrypteres kun på serveren i det øjeblik, de sendes til Kick. De sendes aldrig til browseren, vises aldrig i UI, logges aldrig og skrives aldrig i audit-loggen (kun kanalens login).
   - Kun pluginets serverkode læser dem; ingen REST-route eller admin-side returnerer dem.
   - Tokenet fornyes med refresh-tokenet, før det udløber. Det nye par gemmes i samme skrivning, så et roteret refresh-token aldrig går tabt.
   - Afvises fornyelsen (creatoren har trukket adgangen tilbage), slettes tokens. Kanalen vises som "Tilføj botten igen" for creatoren og administratoren.
   - "Fjern botten" tilbagekalder tokenet hos Kick (`/oauth/revoke`) og sletter det. Opt-in-afinstallation sletter alt.
   - Skiftes saltene, kan tokens ikke længere læses, og creatorerne skal tilføje botten igen.
   - **Begrænsning:** en person med adgang til både databasen og `wp-config.php` (saltene) på serveren kan dekryptere; det gælder al kryptering på sitet (ADR-056).
6. **Lytning og chatvindue:**
   - Abonnement på `chat.message.sent` (version 1) med app access token og kanalens `broadcaster_user_id`.
   - Kick kalder sitets webhook (`POST merchboard/v1/alerts/kick/webhook`). Administratoren registrerer URL'en i Kick-appens indstillinger; admin-siden viser den.
   - **Verifikation:** RSA-SHA256 (PKCS#1 v1.5) over `Kick-Event-Message-Id`, `Kick-Event-Message-Timestamp` og den rå body, sammensat med `.`, med Kicks offentlige nøgle fra `/public/v1/public-key`. Nøglen caches og hentes igen, hvis en signatur ikke kan verificeres. Højst 10 minutter gammel, dubletter afvises på besked-id'et.
   - Kick afmelder et abonnement, der har fejlet i over et døgn. "Forny chat-abonnementerne" dækker også Kick.
   - Hvor webhooks ikke kan modtages (fx Local), viser admin-siden et link til Kicks chat.
7. **OAuth:** authorization code med PKCE (`S256`) og et tilfældigt enkeltbrugs-`state` bundet til brugeren og creatoren, som for Twitch. Verifier'en gemmes kun server-side i state'en (10 minutter).
8. **Data:** en migration gør kanaltabellen platformsbevidst (`platform` = `twitch` eller `kick`, én kanal pr. creator og platform; kolonner til de krypterede Kick-tokens og udløb). Beskedloggen og chatloggen får platformen med i deres nøgler. Kick-appens Client ID, krypterede secret og app-token ligger i en option uden autoload som Twitchs.

## Alternatives considered
- **Sende som almindelig bruger med bot-kontoens token:** virker i alle kanaler uden creatorens token, men uden badge og ikke "ens" med Twitch. Fravalgt; kan tilvælges senere, hvis `type: "bot"` ikke virker stabilt.
- **Ikke gemme creatorens token:** så kan Kick ikke sende som bot. Fravalgt.
- **Tredjeparts Kick-SDK eller den uofficielle Pusher-chat:** strider mod ADR-004 og er ustabil. Fravalgt.

## Reason
Projektejeren vil have samme chatbot på Kick og Twitch, og Kicks officielle API understøtter bot-beskeder i creatorens kanal.

## Security
- Kicks tokens, secrets og app-token behandles som Twitchs (ADR-066): krypteret, kun server-side, aldrig i UI, logs eller audit.
- **Kendt risiko:** flere udviklere rapporterer 500-fejl med `type: "bot"` ([KickDevDocs #343](https://github.com/KickEngineering/KickDevDocs/issues/343), uden svar fra Kick). Fejl vises som beskedens status og i admin; der falder ikke tilbage til at sende som bruger.
- **Personoplysninger** som ADR-066: beskederne kan indeholde kundens frivillige brugernavn og vises offentligt i Kick-chatten; chatloggen gemmer seernes navne og beskeder i højst 24 timer.

## Migration/data implications
En ny migration (schema-version 21): kanaltabellen får platform og felter til krypterede Kick-tokens; beskedlog og chatlog får platform. Eksisterende Twitch-rækker får `platform` = `twitch`. En ny option til Kick-appen. Alt slettes ved opt-in-afinstallation.

## Consequences
- Kick er en godkendt ekstern service for projektet, kun til alert-chatbotten.
- Pluginet gemmer for første gang en tredjeparts bruger-token (creatorens Kick-token).
- Twitch-koden fra 25.8 refaktoreres til den fælles motor; dens tests skal fortsat bestå uændret.

## Related
ADR-004, ADR-016, ADR-056, ADR-065, ADR-066.

---

# ADR-070: YouTube som godkendt ekstern service (alert-chatbot)

## Date
2026-10-20

## Status
Accepteret af projektejeren 2026-10-20 med fire beslutninger: køb, mens creatoren ikke er live, venter til næste stream (højst 24 timer); om creatoren er live, tjekkes kun ved en ordre eller en testbesked og derudover højst 5 gange pr. ventende ordre (pkt. 5); bottens og creatorens Google-tokens gemmes krypteret som Kick-tokens (ADR-069 pkt. 5); først docs (trin 25.8.3), derefter koden (trin 25.8.4). Godkender YouTube Data API v3 (Google) som ekstern service efter ADR-016, kun til alert-chatbotten. **Implementeringsnote 2026-10-21 (trin 25.8.4; testet automatisk, ikke runtime-verificeret):** som beslutningen, med disse præciseringer: Google kan ikke tjekke en app uden login, så kun Client ID's og Secrets format tjekkes ved "Gem"; et login uden refresh-token afvises (`unexpected_answer`), fordi botten ellers ikke kan sende senere; live-tjekket gemmes 10 minutter, når creatoren er live, og 1 minut, når ikke, så en ordres linjer deler ét opslag; ventende beskeder sendes videre, når en besked eller en testbesked lykkes (højst hvert 10. minut pr. creator); et afvist creator-token fornyes én gang, før kanalen glemmes; afviser Google bottens refresh-token, markeres botten, og administratoren logger ind igen; migration 22 gør `broadcaster_id` (64) og `broadcaster_login` (100) bredere; `KickTokens` er generaliseret til `CreatorTokens` for Kick og YouTube. **Statusnote 2026-10-21 (projektejerens beslutning, ændrer pkt. 5):** for at begrænse API-kaldene mest muligt tjekkes kun, når en ordre kommer (og ved testbesked); er creatoren ikke live, tjekkes én gang til efter 5 minutter, og derefter springes beskeden og ordrens øvrige linjer over (`skipped`, `not_live`). Højst to live-tjek (2 enheder) pr. ordre; et køb mellem streams annonceres ikke. De 5 genforsøg over højst 24 timer udgår. Første devpage-test samme dag: beskeder blev afvist med 403 `forbidden`, fordi teststreamen var privat; afviste YouTube-beskeder logges nu med Googles fejltekst og forklares på siden.

## Context
Den fælles chatbot (ADR-069) virker på Twitch og Kick; projektejeren har afprøvet begge på devpage 2026-10-20. Projektejeren vil have YouTube med. YouTube adskiller sig på fire punkter:
- En chatbesked kræver en aktiv livestreams live-chat (`liveChatId`); uden for en stream findes der ingen chat at skrive i.
- Der findes intet bot-badge; botten er en almindelig YouTube-kanal (creatoren kan gøre den til moderator).
- Beskeder sendes med en bruger-token (bottens Google-konto), ikke et app-token.
- Kvoten er 10.000 enheder pr. dag pr. Google-projekt: `liveChatMessages.insert` koster 20, `liveBroadcasts.list` og `channels.list` 1 ([quota](https://developers.google.com/youtube/v3/determine_quota_cost)). YouTube har ingen webhooks for chat.

## Decision
1. **Samme chatbot, tredje platform.** YouTube bliver en adapter i den fælles motor (ADR-069 pkt. 1): samme kø, beskedlog, skabelon og beskedformat; et kort "Din YouTube-kanal" hos creatoren og en YouTube-sektion i admin-fanen "Chatbot".
2. **Godkendte endpoints:**
   - Login: `https://accounts.google.com/o/oauth2/v2/auth`, `https://oauth2.googleapis.com/token` (authorization code med PKCE og `access_type=offline`, refresh token) og `https://oauth2.googleapis.com/revoke`.
   - API: `https://www.googleapis.com/youtube/v3/channels` (`mine=true`), `/liveBroadcasts` (`broadcastStatus=active`, `mine=true`) og `/liveChat/messages` (insert).
   - Admin-chatvindue: YouTubes indlejrede live-chat (`https://www.youtube.com/live_chat?v={video}&embed_domain={host}`), ellers et link til kanalens `/live`.
   - Andre Google-endpoints kræver en ny ADR.
3. **Bot-konto:** administratoren logger ind med bottens Google-konto (scope `https://www.googleapis.com/auth/youtube.force-ssl`). Bottens refresh token gemmes krypteret (ChatCipher, YouTubes domæne) i en option uden autoload; access tokens fornyes efter behov.
4. **Creatorens kanal:** creatoren logger ind med sin Google-konto (scope `https://www.googleapis.com/auth/youtube.readonly`), så den aktive livestream kan findes (`liveBroadcasts.list`). Creatorens tokens gemmes krypteret i kanalrækken som Kick-tokens og behandles efter ADR-069 pkt. 5 (aldrig i browser, logs eller audit; tilbagekaldes og slettes ved "Fjern botten"; slettes, når Google afviser fornyelsen).
5. **Ikke live (projektejerens beslutning 2026-10-20: begrænsede live-tjek):** om creatoren er live, tjekkes (`liveBroadcasts.list`, 1 enhed) kun, når der kommer en ordre med creatorens produkter, når creatoren sender en testbesked, og derudover højst 5 gange pr. ventende ordre med stigende pause (efter 10 minutter, 30 minutter, 1½ time, 4 timer og 12 timer). Der er ingen løbende polling. En besked til en creator, der ikke er live, venter (status `waiting`, grund `not_live`); når et tjek finder en aktiv stream, sendes creatorens ventende beskeder i rækkefølge med mindst et sekund imellem. En besked, der er ældre end 24 timer, eller hvis genforsøg er brugt op, springes over (`skipped`, `not_live`). Et tjek koster højst cirka 6 enheder pr. ordre, også når creatoren aldrig går live.
6. **Kvote:** svarer Google `quotaExceeded`, venter YouTube-beskeder til næste kvotedøgn (midnat Pacific Time), og admin-siden viser det. Der bruges ingen polling af chatten (`liveChatMessages.list`), så kvoten går til beskeder.
7. **Google-projektet** (YouTube Data API v3, OAuth-klient med sitets redirect-URL) oprettes og administreres af projektejeren. I testtilstand udløber Googles refresh tokens efter 7 dage, og højst 100 testbrugere kan logge ind; til rigtig brug skal Google verificere appen (sensitive scopes), eventuelt med en kvoteansøgning. Admin-siden viser, at login skal fornyes, når Google afviser et token.
8. **Data:** en migration udvider kanal- og chatlog-tabellernes `broadcaster_id` og `broadcaster_login`, så YouTubes kanal-id (`UC…`, 24 tegn) og kanalnavn passer. YouTube-appens Client ID, krypterede secret og bottens krypterede refresh token ligger i en option uden autoload.

## Alternatives considered
- **Spring køb uden stream over:** enklest, men creatoren mister beskeder om køb mellem streams. Fravalgt af projektejeren.
- **Tjek hvert 5. minut i op til 24 timer:** op til 288 enheder pr. creator pr. døgn; med mange creators er dagskvoten brugt, før der sendes beskeder. Fravalgt af projektejeren.
- **Kun tjek ved ordre og testbesked:** ingen baggrundskald, men ventende beskeder når først ud ved næste ordre under en stream. Fravalgt til fordel for få genforsøg.
- **Find livestreamen uden creatorens login** (`search.list` på kanal-id): 100 kald pr. dag i alt og upræcist. Fravalgt.
- **Lytte til chatten med `streamList`/`liveChatMessages.list`:** kræver en åben forbindelse eller polling, der bruger kvoten. Fravalgt; admin bruger YouTubes indlejrede chat.

## Reason
Projektejeren vil have samme chatbot på YouTube som på Twitch og Kick; YouTubes officielle API understøtter at skrive i en aktiv livestreams chat som en anden kanal.

## Security
- Google-tokens og -secrets behandles som Kicks (ADR-069): krypteret, kun server-side, aldrig i UI, logs eller audit.
- **Personoplysninger** som ADR-066/069: beskederne kan indeholde kundens frivillige brugernavn og vises offentligt i YouTube-chatten. Der gemmes ingen YouTube-chatbeskeder (ingen chatlog for YouTube).
- Google-appens privatlivspolitik og verificering er projektejerens ansvar; ikke juridisk vurderet.

## Migration/data implications
En ny migration (schema-version 22) udvider `broadcaster_id`/`broadcaster_login` i `merchboard_alert_chatbot` og `merchboard_alert_chat_log`. En ny option til YouTube-appen og bottens token. Alt slettes ved opt-in-afinstallation.

## Consequences
- YouTube (Google) er en godkendt ekstern service, kun til alert-chatbotten.
- YouTube-beskeder kan komme senere end købet (når creatoren går live), og der er en daglig kvote.

## Related
ADR-016, ADR-056, ADR-065, ADR-066, ADR-069.

---

# ADR-071: Offentlig privatlivspolitik og vilkår for YouTube-chatbotten med godkendelse

## Date
2026-10-21

## Status
Accepteret af projektejeren 2026-10-21 (plan for trin 25.8.5 godkendt): pladsholdere for afsenderen indtil videre, tekster redigerbare i admin med et komplet udkast som standard, engelsk og dansk, og både creators og administratoren godkender. **Implementeret 2026-10-21 (trin 25.8.5; testet automatisk, ikke runtime-verificeret).** **Statusnote 2026-10-21 (projektejerens ønske):** pladsholderne udfyldes fra indstillingerne, når siderne vises, i stedet for at blive erstattet i teksterne: `[COMPANY]` og `[EMAIL]` fra de nye felter virksomhedsnavn og kontakt-e-mail (Settings → "Virksomhedsoplysninger", `merchboard_settings.company_name`/`company_email`, auditeret som `settings_updated`), `[CVR]` fra afregningsbilagenes CVR-nummer (ADR-062 K09) og `[ADDRESS]` fra WooCommerces butiksadresse (som afregningsbilagene). Teksterne er offentliggjorte, når alle deres pladsholdere har en værdi; en ændret oplysning kræver ingen ny version.

## Context
Google kræver en privatlivspolitik og terms of service på offentlige URL'er (og en app-forside), før YouTube-appen kan sættes i produktion ("In production") og verificeres. I testtilstand udløber logins efter 7 dage (ADR-070 pkt. 7). Projektejeren vil have tekster specifikt for YouTube-chatbotten, offentligt tilgængelige under dashboardets adresse, og at brugerne aktivt godkender dem, før de logger ind hos Google. Dashboardet kræver i dag login på alle stier (ShellController, ADR-026).

## Decision
1. **Offentlige sider under dashboardets slug** (fx `/creator-dashboard/…`), som en præcis whitelist og en undtagelse fra login-kravet: `legal/youtube` (app-forside), `legal/youtube-privacy`, `legal/youtube-terms` (engelsk; URL'erne til Google) og de samme med `/da` (dansk). `LegalPage` svarer på `template_redirect` med prioritet −1, før dashboardet (prioritet 0); alle andre stier kræver login som før, og `DashboardModule`/`ShellController` ændres ikke. Siderne er selvstændige HTML-sider uden tema og uden scripts (CSP `default-src 'none'; style-src 'unsafe-inline'; …; frame-ancestors 'none'`), med sprogskift og links til YouTubes servicevilkår og Googles privatlivspolitik. De indekseres (ingen `noindex`), fordi Google skal kunne læse dem.
2. **Tekster redigerbare i admin** (Merch Dashboard → Alerts → "YouTube-vilkår"): fire tekster (privatlivspolitik og vilkår på engelsk og dansk) i option `merchboard_alert_youtube_legal` uden autoload, begrænset til `wp_kses_post()` ved gem og visning. Standard er et komplet udkast (`YouTubeLegalDefaults`), der beskriver, hvad koden gør (scopes, data, opbevaring, tilbagekaldelse, Google API Services User Data Policy med Limited Use), med pladsholderne `[COMPANY]`, `[CVR]`, `[ADDRESS]`, `[EMAIL]`, som udfyldes fra virksomhedsoplysningerne i indstillingerne (statusnoten ovenfor). Udkastet er ikke juridisk rådgivning.
3. **Offentliggørelse og versioner:** indtil teksterne gemmes uden pladsholdere, er de et udkast (version 0): siderne svarer 404, og YouTube kan ikke bruges (bot-login og kanal-login afvises). Første offentliggørelse er version 1. Et senere gem hæver kun versionen, når administratoren krydser af, at alle skal godkende igen; ellers er det en rettelse. Offentliggjorte tekster kan ikke få pladsholdere igen. Ændringer kræver `merchboard_manage_alerts` og auditeres (`alert_youtube_legal_changed`, kontekst: version og om alle skal godkende igen; aldrig teksten).
4. **Godkendelse:**
   - **Creator:** afkrydsning med links før "Tilføj botten"; `POST /me/alerts/chatbot/youtube/connect` kræver `{ "accept_terms": true }` (ellers 400 `merchboard_terms_required`), og godkendelsen gemmes, når login hos Google kan starte. En ny version godkendes med `POST /me/alerts/chatbot/youtube/terms`.
   - **Administrator:** påkrævet afkrydsning før "Log ind med bot-kontoen" og "Godkend for botten" ved en ny version.
   - **Lagring:** user meta `merchboard_youtube_terms_accepted` = `{version, at}` på den bruger, der godkender, og audit `alert_youtube_terms_accepted` (kontekst: version og rolle; creatoren for creators). Bottens godkendte version gemmes desuden i `merchboard_alert_youtube`.
5. **Ny version:** botten er ikke klar (sender intet, og creators kan ikke forbinde), før administratoren har godkendt den gældende version. YouTube-beskeder til en creator, der ikke har godkendt den, springes over (`skipped`, `terms_not_accepted`) uden kald til YouTube. Ingen logges ud.
6. **Rækkevidde:** kun YouTube-chatbotten. Twitch og Kick kræver ikke godkendelse.

## Alternatives considered
- **Tekster i en WordPress-side (temaet):** afhænger af temaet og kan slettes eller ændres uden for pluginnet; versioner og godkendelse ville ikke hænge sammen. Fravalgt.
- **Fast tekst i pluginnet:** kræver en ny version af pluginnet for hver rettelse og kan ikke have butikkens oplysninger. Fravalgt af projektejeren.
- **Godkendelse kun i browseren (afkrydsning uden lagring):** kan ikke dokumenteres og ikke kræves igen ved en ny version. Fravalgt.
- **Login-fri sider via en ny rewrite-regel:** afhænger af rækkefølgen af reglerne; en præcis whitelist før dashboardets handler er enklere og lader login-kravet være uændret. Fravalgt.

## Reason
Google kræver siderne for at YouTube-appen kan bruges varigt; projektejeren vil have, at brugerne aktivt godkender dem, og at de kan rettes uden en ny version af pluginnet.

## Security
- Kun de seks whitelistede stier er offentlige; alle andre dashboard-stier kræver login som før. Siderne har ingen scripts, ingen formularer og ingen cookies.
- Teksterne begrænses til `wp_kses_post()` (ingen scripts, ingen event-attributter) ved gem og igen ved visning.
- Godkendelsen er personoplysninger om brugeren (version og tidspunkt) og slettes ved opt-in-afinstallation; audit-loggen bevarer den som dokumentation.
- Teksternes juridiske indhold er projektejerens ansvar; udkastet er ikke juridisk vurderet.

## Migration/data implications
Ingen migration. Ny option `merchboard_alert_youtube_legal` (uden autoload) og user meta `merchboard_youtube_terms_accepted`; begge slettes ved opt-in-afinstallation. Feltet `terms_version` i `merchboard_alert_youtube`.

## Consequences
- YouTube-chatbotten kan først bruges, når teksterne er offentliggjort og godkendt for botten.
- Google Cloud-projektet kan sættes i produktion med sitets egne URL'er (forside, privatlivspolitik, vilkår).
- En væsentlig ændring af teksterne stopper YouTube-beskeder til creators, indtil de godkender igen.

## Related
ADR-007, ADR-016, ADR-026, ADR-065, ADR-069, ADR-070.

---

# ADR-072: Nyheder til creators ("Hvad er nyt")

## Date
2026-10-23

## Status
Accepteret af projektejeren 2026-10-23 (plan for trin 25.11 godkendt): egen undermenu "Nyheder", enkel formatering, alle aktive creators én gang, og en side "Nyheder" med tidligere beskeder.

## Context
Projektejeren vil kunne fortælle creators, hvad der er nyt i Merch Dashboard, fx efter en opdatering (ønske 2026-10-19, ROADMAP 25.11): en popup første gang en creator kommer ind efter udgivelsen, og administratoren skal kunne se, hvem der har set og lukket den. Det er en generel ændring af creator-dashboardet ud over alerts.

## Decision
1. **Modul `News`** (`src/Modules/News/`), ubetinget (kræver ikke WooCommerce).
2. **Admin:** undermenuen Merch Dashboard → **Nyheder** (`merchboard_manage_creators`). Administratoren skriver en titel og en tekst i WordPress' egen editor (kun fed, kursiv, lister og links), gemmer en kladde, forhåndsviser og udgiver med en påkrævet afkrydsning. En udgivet besked kan rettes (vises straks, men popuppen vises ikke igen) og trækkes tilbage; kun kladder kan slettes. Pr. udgivet besked vises hver aktiv creator med "Ikke set", "Set" eller "Lukket".
3. **Hvem og hvornår:** alle aktive creators, der er oprettet senest på udgivelsestidspunktet. Popuppen viser den nyeste udgivne besked, creatoren ikke har lukket; åbningen noteres som "set", lukningen som "lukket", og den vises ikke igen. Ældre beskeder vises ikke som popup.
4. **Historik:** siden "Nyheder" i creator-dashboardet (efter Oversigt) med alle beskeder, creatoren ser, nyeste først.
5. **Data (schema-version 25):** `merchboard_news` (titel, renset HTML, status, udgivelsestidspunkt) og `merchboard_news_reads` (en række pr. besked og creator med tidspunkterne for set og lukket; ingen tekst). REST `GET /me/news` og `POST /me/news/{id}/seen|closed` (ADR-007).
6. **Formatering:** en fast allow-list (`p`, `br`, `strong`, `b`, `em`, `i`, `ul`, `ol`, `li`, `a[href]` med kun `http`, `https` og `mailto`), håndhævet ved gem og igen ved læsning. Dashboardet indsætter aldrig HTML: det bygger kun de tilladte elementer op som React-elementer fra en parset kopi, og links åbner i en ny fane uden opener.
7. **Audit:** udgivelse, rettelse af en udgivet besked, tilbagetrækning og sletning (`news_published`, `news_updated`, `news_withdrawn`, `news_deleted`) med beskedens id; aldrig teksten. At creators ser og lukker en besked auditeres ikke (læsetabellen er dokumentationen).

## Alternatives considered
- **En sektion på Settings-siden:** for lidt plads til liste, editor og læserliste. Fravalgt af projektejeren.
- **Ren tekst:** sikrest, men uden lister og links. Fravalgt af projektejeren.
- **Også nye creators ser den seneste besked / udvalgte creators:** fravalgt af projektejeren; alle aktive, oprettet før udgivelsen.
- **Pr. bruger i user meta:** en creator kan skifte bruger; pr. creator i en tabel giver også administratorens oversigt uden at læse user meta for alle.
- **`dangerouslySetInnerHTML` med den rensede HTML:** dashboardet har aldrig indsat HTML; genopbygning af de tilladte elementer bevarer det og gør serverens rensning til et ekstra lag i stedet for det eneste.

## Reason
Projektejeren vil have en enkel og sikker kanal til creators, der kan dokumentere, hvem der har set en besked.

## Security
- Kun `merchboard_manage_creators` skriver og udgiver (admin-post med nonce, capability i både handler og service); creators læser kun via `/me` (CreatorContext), kun udgivne beskeder fra efter deres oprettelse; en kladde, en tilbagetrukket besked eller en anden besked giver 404.
- HTML renses med allow-listen ved gem og ved læsning; klienten genopbygger kun de tilladte elementer og sikre links. CSP'en er uændret.
- Læsetabellen indeholder kun id'er og tidspunkter. Tabellerne slettes ved opt-in-afinstallation.

## Migration/data implications
Migration 25 (`CreateNewsTables`) opretter `merchboard_news` og `merchboard_news_reads` (InnoDB, idempotent). Ingen data ændres.

## Consequences
- Dashboardet får en tilgængelig modal-komponent (`Dialog`) og en ny side "Nyheder".
- Administratoren har en ny undermenu.

## Related
ADR-007, ADR-025, ADR-044, ADR-065.

# ADR-073: Alert-API og webhooks til creatorens egne bots

## Date
2026-10-23

## Status
Accepteret af projektejeren 2026-10-23 (plan for trin 25.12 godkendt). 25.12.1 (API-nøgler og polling) og 25.12.2 (webhooks, med SparkyBots anbefalinger bygget ind efter projektejerens valg 2026-10-23) er implementeret. 25.12.4 (adgang pr. creator, pkt. 10) er implementeret 2026-10-24. *Statusnote 2026-10-25:* SparkyBots udvikler har 2026-10-25 bekræftet, at integrationen virker og isolerer korrekt (botten udløses kun af de rigtige produkter); projektejeren har derefter godkendt alert-API og webhooks endeligt (2026-10-25). Adgangen pr. creator er stadig slået fra som standard (pkt. 10). Produktbilledet er tilføjet (pkt. 11).

## Context
Projektejeren vil have, at creators kan hente deres købs-alerts til deres egne bots (ønske 2026-10-19, ROADMAP 25.12). Det kræver en offentlig API med creator-nøgler og, med webhooks, udgående kald til adresser, som creatoren selv angiver.

## Decision
1. **Enhed:** én hændelse pr. ordrelinje (som overlayet) med felterne fra alert-skabelonens variabler: `username` (kundens frivillige brugernavn), `product`, `quantity`, `category`, `variation`, `price`, `line_total`, `total`, `currency`, plus `id`, `kind` (`purchase`, `test`, `resend`), `created_at` og `order_ref` (en HMAC af creator og ordre, ens for linjerne i en ordre; aldrig ordrenummeret). Aldrig kundens navn, e-mail, adresse eller andre ordredata.
2. **Polling (25.12.1):** `GET merchboard/v1/alerts/api/events?after={id}&limit={n}` med en cursor som overlayets feed; uden `after` starter svaret fra nu. Nøglen sendes kun i headeren `Authorization: Bearer` (eller `X-MerchBoard-Key`), aldrig i URL'en.
3. **Nøgler:** `mbk_{lookup}_{secret}` (12 og 48 hex-tegn fra `random_bytes()`). Kun opslagsdelen og `hash_hmac('sha256', secret, wp_salt('auth'))` gemmes; nøglen vises én gang. Højst 5 virksomme nøgler pr. creator; tilbagekaldte nøgler bevares som rækker og virker aldrig igen. "Sidst brugt" noteres højst én gang i minuttet.
4. **Adgang:** kun mens administratoren har API'en slået til (Merch Dashboard → Alerts → API; slået fra som standard), mens alerts sendes (kill switch og MerchAlert-vagt) og kun for en aktiv creator. Ellers 503 eller 401; 401 er det samme svar for alle årsager. Højst 60 forespørgsler pr. nøgle pr. minut (429).
5. **Test og gensendelser:** "Send testhændelse" og gensendelser fra Historik lægges i en kø pr. nøgle i 5 minutter med `id` 0, så de aldrig flytter cursoren.
6. **Admin:** indstillingen og en oversigt pr. creator (antal nøgler, sidst brugt) med "Tilbagekald alle". Nøglerne vises aldrig for administratoren.
7. **Webhooks (25.12.2):**
   - **Format:** pr. webhook enten generel JSON eller Discord.
     - **JSON** følger SparkyBots anbefalinger (projektejerens valg 2026-10-23): én hændelse pr. betalt ordre pr. creator (`id`, `type` purchase/test/resend, `created_at`, `order_ref`, `username`, `display_name` = brugernavnet eller "Anonymous", `total`, `currency`, `item_count`, `items` med vare, antal, kategori, variant, pris og linjebeløb). `id` (`evt_` + 32 hex) er en HMAC af creator og ordre for et køb, så samme køb altid har samme id og modtageren kan fjerne dubletter; test og gensendelser får et nyt id.
     - **Headers:** `X-MerchBoard-Event-Id`, `X-MerchBoard-Timestamp` og `X-MerchBoard-Signature: sha256=` HMAC-SHA256 af `{timestamp}.{body}`.
     - **Discord** sender chatbeskeden med webhookens egen skabelon (standard som chatbottens), én besked pr. ordre (linjerne under hinanden i linje-tilstand), med `allowed_mentions` slået fra; test og gensendelser starter med "[Test]" og "[Resent]".
   - **Signeringsnøgle:** creatoren indsætter modtagerens hemmelighed (fx fra SparkyBots dashboard) eller lader Merch Dashboard lave en (`whsec_` + 64 hex, vises én gang). Projektejerens valg 2026-10-23.
   - **Antal og afsendelse:** højst 3 pr. creator, ét forsøg pr. levering, og pause efter 10 fejl i træk, til creatoren genoptager. Projektejerens valg 2026-10-23, også efter SparkyBots ønske om et begrænset antal genforsøg: polling og gensend fra Historik henter det tabte, og det stabile id gør genlevering sikker.
   - **Kø:** leveringen køes i Action Scheduler efter betalingen (samme hooks som alerts), så en langsom modtager aldrig blokerer checkout; uden Action Scheduler fejler leveringen med det samme. En test sendes straks og tæller ikke med i pausen.
   - **Leveringslog:** de seneste 50 pr. webhook (hændelses-id, type, body, status, HTTP-kode eller fejl uden adresse); creatoren ser de seneste 20.
   - **Mål:** kun creatorens egne HTTPS-adresser, sendt via `wp_safe_remote_post()` uden redirects; lokale og private adresser afvises. Discord-formatet kræver Discords egne webhook-adresser. *Statusnote 2026-10-24 (25.13 review):* `wp_safe_remote_post()` alene var ikke nok mod SSRF. Værten slås nu op (A og AAAA) og afvises, medmindre alle adresser er offentlige (`FILTER_FLAG_GLOBAL_RANGE`), og cURL låses til den tjekkede adresse (ingen DNS rebinding). Leveringsloggens fejl er en årsagskode (`blocked_address`, `unreachable`, `timeout`, `unreadable`, `http_NNN`); transportens fejltekst går kun til den tekniske log.
   - **Opbevaring:** URL'en og signeringsnøglen gemmes krypteret. Audit skrives uden URL eller hemmeligheder.
8. **Audit:** `alert_api_switched`, `alert_api_key_created` og `alert_api_key_revoked` (med `by_admin`), med nøglens id, aldrig nøglen; `alert_webhook_created`, `alert_webhook_changed` (med `change` og `by_admin`) og `alert_webhook_deleted` med webhookens id og format, aldrig adressen eller hemmeligheden.
9. **Modtagere:** creatoren vælger selv modtageren (fx SparkyBot eller Discord). Merch Dashboard har ingen konto eller aftale med dem; det sender kun til adresser, som creatoren angiver.
10. **Adgang pr. creator (trin 25.12.4, projektejerens valg 2026-10-23/24):** administratoren giver hver creator adgang til "API-nøgler" og "Webhooks" hver for sig direkte på admin-fanen Merch Dashboard → Alerts → API (ikke på creatorens redigeringsside). Adgangen er slået fra som standard, og den globale kontakt er stadig hovedkontakten. Uden adgang giver nøglerne 401, webhooks sendes ikke (en kø'et levering bliver `skipped`), oprettelse og test giver 403 `merchboard_alerts_api_no_access`, og siderne skjules i dashboardet. Nøgler og webhooks bevares; tilbagekaldelse, slå fra og sletning virker altid. Migration 28 gav adgang til de creators, der allerede havde en virksom nøgle eller webhook. Gemmes som creator meta `alert_api_access`; ændringer auditeres som `alert_api_access_changed`.
11. **Produktbilledet (trin 25.12.5, SparkyBot-udviklerens ønske, projektejerens valg 2026-10-25):** `image` på hver hændelse i polling og hver linje i JSON-webhooken: URL'en til produktets billede (variationens, ellers produktets, som overlayet) i butikkens produktstørrelse (`woocommerce_single`, ellers originalen), `""` uden billede; kun http(s)-URL'er. Discord-webhooks viser billederne som embeds under beskeden (hvert én gang, højst 10). Produktbilleder er offentlige i butikken, så ingen nye persondata.

## Alternatives considered
- **Long-polling som overlayet:** hurtigere, men binder en PHP-proces pr. bot. Fravalgt af projektejeren.
- **Pr. ordre:** fravalgt; linjerne har `order_ref`, så botten selv kan samle dem.
- **Nøglen i URL'en:** ender i adgangslogs og browserhistorik; fravalgt.
- **`password_hash()` af nøglen:** unødvendigt langsomt ved hver forespørgsel for en tilfældig nøgle på 192 bit; en HMAC med sitets salt er nok og gør en databasekopi værdiløs.
- **Genforsøg af webhooks:** fravalgt af projektejeren; polling kan altid hente det, en webhook mistede.

## Reason
Projektejeren vil give creators frihed til egne bots uden at udlevere persondata eller give adgang til andet end deres egne alerts.

## Security
- Den eneste nye offentlige rute kræver en nøgle og er begrænset pr. nøgle. Svarene caches aldrig (`no-store`, `noindex`).
- Kun samme data som overlayet viser offentligt på stream; `order_ref` kan ikke føres tilbage til ordren uden sitets salt.
- Nøgler gemmes kun som HMAC; tilbagekaldelse virker straks; administratorens kontakt stopper alle nøgler uden at slette dem.
- Udgående kald (25.12.2) kun til HTTPS-adresser, creatoren selv angiver, uden redirects og ikke til lokale adresser.

## Migration/data implications
Migration 26 (`CreateAlertApiKeysTable`) opretter `merchboard_alert_api_keys` (InnoDB, idempotent). Optionen `merchboard_alerts_api_enabled`. Begge slettes ved opt-in-afinstallation. Migration 27 (`CreateAlertWebhookTables`) opretter `merchboard_alert_webhooks` og `merchboard_alert_webhook_deliveries` (InnoDB, idempotent); de slettes også ved opt-in-afinstallation.

## Consequences
- **Creator-dashboardet:** siderne "API-nøgler" og "Webhooks" under Alerts.
- **Admin:** fanen "API".
- **Udgående kald:** 25.12.2 tilføjer udgående kald til adresser, som creators vælger.

## Related
ADR-007, ADR-065, ADR-066, ADR-069, ADR-070.

# ADR-074: Migrering fra WooCommerce Product Vendors

## Date
2026-10-24

## Status
Accepteret af projektejeren 2026-10-24 (plan for fase 26 godkendt). 26.1–26.3 er implementeret; pkt. 12 er projektejerens valg ved reviewet i 26.4 (2026-10-25). **Statusnote 2026-10-25 (trin 27.1):** migreringen er kørt i produktion med 1.1.0 og fjernet igen: undermenuen "Import fra Product Vendors", tørkørsel, migrering og rollefjernelse, seed- og diagnosescripts og option `merchboard_vendor_import` (slettet af migration 30). De migrerede data og audit-handlingerne `vendor_imported`, `vendor_import_completed` og `vendor_roles_removed` bevares.

## Context
Projektejerens creators er i dag oprettet som vendors i WooCommerce Product Vendors (PV). De skal flyttes til Merch Dashboard én gang, så de ikke skal oprettes i hånden (ROADMAP fase 26). PV's datamodel er kun delvist offentlig: den offentlige kildekode stopper ved 2.0.27, og PV 2.1.80 flyttede listen over vendor-administratorer til et ikke-offentligt sted.

## Decision
1. **Afgrænsning (projektejerens valg 2026-10-24):** pr. vendor oprettes en creator, vendorens WordPress-bruger kobles på (ADR-020), og vendorens produkter kobles på. Kommission, udbetalinger, PayPal- og andre betalingsoplysninger og PV's øvrige data flyttes ikke og ændres ikke.
2. **Læsning gennem PV's eget API:** PV skal være aktivt under tørkørsel og migrering, så PV selv svarer på, hvor dens data ligger:
   - vendors fra taxonomien `wcpv_product_vendors`;
   - administratorer fra `WC_Product_Vendors_Utils::get_vendor_admins()` (PV 2.4.9 gemmer dem i sit eget lager), `get_vendor_data_by_id()` og `get_all_vendor_data()` for brugere med PV-rollerne, som foreningsmængde og normaliseret som PV selv gør (liste, kommasepareret tekst eller ét id);
   - produkter som forældreprodukter med vendorens term.
   Det er en undtagelse lig ADR-065 pkt. 5: Merch Dashboard læser et andet plugins navne, men skriver aldrig i dem.
3. **Match via brugeren (projektejerens valg):** er vendorens valgte administrator allerede koblet til en creator, bruges den creator; ellers oprettes en ny aktiv creator med vendorens navn. Navne matches ikke, fordi creator-navne ikke er unikke; tørkørslen advarer ved samme navn. Koblingen vendor → creator gemmes i optionen `merchboard_vendor_import`, så en genkørsel genkender den.
4. **Én bruger pr. creator (ADR-020):** tørkørslen foreslår én bruger pr. vendor (en bruger, der allerede er koblet til en creator; ellers Vendor Admin før Vendor Manager; ellers den ældste), og administratoren kan vælge en anden af vendorens administratorer. De øvrige migreres ikke. En bruger kan kun vælges til én vendor.
5. **Ventende vendors** (administratorer med kun rollen Pending Vendor) springes over. En vendor uden administratorer bliver en creator uden bruger.
6. **Produkter:** kobles med `ProductCreatorLink::link()` (kilde `admin`, ADR-030/032). Et produkt, der allerede er koblet til en anden creator, er en konflikt; det rapporteres og erstattes aldrig. Eksisterende ledger-rækker ændres aldrig (ADR-037/038).
7. **Afregningsstart (projektejerens valg):** en creator, som migreringen opretter, får afregningsstart = migrationstidspunktet (ADR-054), så salg, som PV allerede har afregnet, aldrig udbetales igen. Matchede creators røres ikke; tørkørslen viser deres afregningsstart.
8. **PV-roller (projektejerens valg):** som et separat trin efter migreringen fjernes PV's tre roller (`wc_product_vendors_admin_vendor`, `wc_product_vendors_manager_vendor`, `wc_product_vendors_pending_vendor`) fra brugere, der er koblet til en migreret creator. Andre roller røres ikke. Det er en undtagelse fra ADR-022: med en PV-rolle beholder brugeren wp-admin (ADR-026).
9. **Form som MerchAlert-importen (ADR-065 pkt. 10):** tørkørsel uden skrivning, bekræftelse af backup og et fingerprint af hele tørkørslen: de valgte brugere og kategorier og de produkter, der kobles. Kun én kørsel ad gangen (en navngiven databaselås). Hvert trin pr. vendor er idempotent og registreres i optionen, så en afbrudt kørsel kan genoptages; den valgte bruger registreres, før creatoren oprettes, så en afbrudt kørsels creator stadig kendes som migreringens egen. Kræver `merchboard_manage_creators` og `merchboard_manage_payouts`.
10. **Audit:** `vendor_imported` pr. vendor (creator, kategori, antal), `vendor_import_completed` (antal, ingen navne) og `vendor_roles_removed` pr. bruger. Oprettelse, kobling, kategori og afregningsstart auditeres desuden af deres egne services.
11. **Produktkategori (trin 26.2.1, projektejerens valg 2026-10-24):** pr. vendor kobles en produktkategori til creatoren med `CreatorCategoryService::link()` (ADR-033), så nye produkter i kategorien, og dermed nye salg, kobles til creatoren. Tørkørslen foreslår den kategori, flest af vendorens produkter ligger i (aldrig standardkategorien), og administratoren kan vælge en anden eller ingen. En creator, der allerede har en kategori, beholder den (én pr. creator). En kategori, der er koblet til en anden creator eller valgt til en anden vendor, kobles ikke og vises. Vendorens eksisterende produkter kobles stadig manuelt med det samme (pkt. 6), også dem uden for kategorien. Kategorierne kobles først, når alle vendors produkter er koblet, så en kategoris afstemning ikke tager en anden vendors produkter.
12. **Reviewet i 26.4 (projektejerens valg 2026-10-25):**
    - **Kategoriens konsekvens:** kategoriens afstemning kobler også andre ukoblede produkter i kategorien og gør produkter, der er koblet til en anden creator via kategori, tvetydige (ADR-033). Tørkørslen viser begge tal, og kun en kategori, der ikke rummer andre produkter end vendorens, foreslås; ellers foreslås ingen.
    - **Genkørsel:** migreringen husker de produkter og den kategori, den har koblet pr. vendor, og kobler dem aldrig igen. Det, administratoren har fjernet bagefter, forbliver fjernet; nye produkter kobles.
    - **Administratorer uden PV-rolle** (fx en WordPress-administrator): vendoren springes over (`no_role`) og vises med en forklaring.
    - **Rollefjernelsen (pkt. 8)** gælder kun den bruger, migreringen koblede, og kun mens creatoren er aktiv, stadig har den bruger, og brugeren har rollen `merchboard_creator`. Administratoren skal også have `promote_users` og må ændre hver bruger (`promote_user`).

## Alternatives considered
- **Læse PV's tabeller direkte med PV deaktiveret (som MerchAlert):** administratorlisten ligger siden PV 2.1.80 et ikke-offentligt sted. At gætte nøglen kunne koble forkerte brugere; fravalgt.
- **Match på navn:** creator-navne er ikke unikke; fravalgt af projektejeren.
- **Kategori-mapping:** PV bruger sin egen taxonomi, og en mapping er ikke ejerskab (ADR-033); fravalgt som erstatning for produktkoblingen. *Statusnote 2026-10-24 (trin 26.2.1):* projektejeren vil have produktkategorien med, fordi det er den, der kobler nye produkter og dermed nye salg til creatoren. Migreringen kobler nu også en produktkategori pr. vendor ud over produktkoblingen, se pkt. 11.

## Reason
Projektejeren vil flytte sine eksisterende vendors uden manuelt arbejde og uden at røre PV's økonomiske data.

## Security
- Kun brugere med `merchboard_manage_creators` og `merchboard_manage_payouts` kan køre den; nonce og fingerprint binder bekræftelsen til tørkørslen.
- PV's data læses kun. Rollefjernelsen rører kun de tre PV-roller hos den bruger, migreringen koblede, og kræver `promote_users` og `promote_user` pr. bruger (pkt. 12).
- Én kørsel ad gangen; en samtidig kørsel afvises.

## Migration/data implications
Ingen schema-migration. Optionen `merchboard_vendor_import` (migreringens tilstand: vendor-term → creator, koblet bruger, koblede produkter og kategori, oprettede creators og sidste kørsel; DATABASE.md) slettes ved opt-in-afinstallation.

## Consequences
- **Admin:** undermenuen "Import fra Product Vendors", mens PV er aktivt eller en migrering er kørt.
- Efter migreringen kan projektejeren deaktivere PV.

## Related
ADR-020, ADR-022, ADR-026, ADR-030, ADR-033, ADR-037, ADR-038, ADR-054, ADR-065.

# ADR-075: "Se som creator" (impersonation)

## Date
2026-10-25

## Status
Accepteret af projektejeren 2026-10-25 (plan for fase 27 godkendt). Implementeret i trin 27.2; testet automatisk, ikke runtime-verificeret. **Statusnote 2026-10-25 (review i 27.4):** vagten matchede ruter med forskel på store og små bogstaver, mens WordPress ikke gør; nu ignoreres forskellen (fx `/me/Payouts`), og webhookens hemmelighed læses fra JSON-body'en som i endpointet. Sessionen er nu bundet til den login-session, den blev startet i (et hash af `wp_get_session_token()`; ikke andre enheder eller Application Passwords). Markeringen `impersonating` sættes kun på creator-forespørgsler (`/merchboard/v1/me…`), ikke på administratorens handlinger i wp-admin. Under en session viser wp-admin en besked med "Stop med at se som creatoren". Profilen kan redigeres som creatoren, og den viste creator skal have en bruger. Bootstrap-data har feltet `impersonating` ved siden af slut-linket.

## Context
Projektejeren vil kunne hjælpe creators ved at se og bruge creator-dashboardet, som creatoren ser det (ROADMAP fase 27). Indtil nu var impersonation et ikke-mål (ARCHITECTURE.md afsnit 15, USER-ROLES.md), fordi det kræver et audit-design. ADR-007 siger, at creatoren kun findes via `CreatorContext`, og at creator-API'et er `/me`-scopet.

## Decision
1. **Hvem og hvem:** en bruger med `merchboard_manage_creators` kan se som en **aktiv** creator med en WordPress-bruger (projektejerens valg 2026-10-25: samme rettighed som til at administrere creators; ingen ny capability). En creator kan aldrig se som en anden creator.
2. **Se og handle (projektejerens valg 2026-10-25):** administratoren ser dashboardet og kan ændre ting på creatorens vegne. Det, der ændres, ændres for creatoren.
3. **Session:** user meta `merchboard_impersonating` = `{ creator_id, started_at, expires_at }` hos administratoren, i højst 60 minutter. Den starter fra "Se som creator" (knap på creatorens redigeringsside og række-handling i listen; link med nonce bundet til creatoren) og slutter med "Stop med at se som creatoren" i dashboardet (link med nonce), ved udløb (ved næste request), når administratoren logger ud, eller når en anden creator vælges. Sessionen tæller kun, mens brugeren stadig har rettigheden og den ikke er udløbet (fail closed).
4. **Ét sted:** `CreatorContext::current()` returnerer den viste creator under en session (kun mens den er aktiv). Dermed følger alle `/me`-endpoints, siden og menuen med uden ændringer i dem (ADR-007 bevares: creatoren afgøres stadig server-side). Menuen viser creatorens sektioner, selv om administratoren ikke har `merchboard_access_dashboard`.
5. **Altid afvist under en session** (`ImpersonationGuard`, 403 `merchboard_impersonation_blocked`, før endpointet kører): udbetalinger (anmod og annullér), visning af gavekortkoder, forbindelse af chatbot-platforme og godkendelse af YouTubes vilkår (OAuth og godkendelsen er bundet til den indloggede bruger), og nye hemmeligheder, der kun vises én gang (API-nøgler, webhook-signeringsnøgler, også en JSON-webhook oprettet uden modtagerens hemmelighed).
6. **Skjult:** OBS-overlayets hemmelige URL sendes aldrig under en session (`/me/alerts/overlay` svarer med et id af nuller); dashboardet viser en forklaring i stedet for Kopiér, Vis og Åbn.
7. **Audit:** `creator_impersonation_started` (`minutes`) og `creator_impersonation_ended` (`reason`: stopped, expired, logout eller switched; vist som "administratoren stoppede selv", "sessionen udløb", "administratoren loggede ud" og "administratoren så som en anden creator"), hver i én transaktion med sessionens meta. Alt, der auditeres under en session, har administratoren som aktør og `impersonating` (den viste creator) i konteksten; audit-loggen viser det som "Gjort af en administrator, der så som {creator}".
8. **Pr. bruger:** valg, der gemmes på den indloggede bruger (tema, anonymisering af brugernavne), gælder administratorens egen bruger.
9. **Synlighed:** en bjælke øverst i dashboardet: "Du ser og handler som {creator} …" med linket til at stoppe. Bootstrap-data får `impersonation_end_url` (null uden session); intet creator-ID.
10. **Afinstallation:** `merchboard_impersonating` er i `Uninstaller::USER_META_KEYS`.

## Alternatives considered
- **Kun visning:** mere forsigtigt, men projektejeren vil kunne hjælpe direkte; fravalgt.
- **Logge ind som brugeren (skifte WordPress-bruger):** giver creatorens fulde konto og skjuler, hvem der handler; fravalgt.
- **Ny capability:** fravalgt af projektejeren; `merchboard_manage_creators` dækker det.

## Reason
Support uden at kende creatorens adgangskode, med fuld sporbarhed.

## Security
- Kun `merchboard_manage_creators`; sessionen tæller ikke, hvis rettigheden fjernes. Nonce på start og stop; tidsbegrænset; ender ved logud.
- Penge, gavekort, platformforbindelser og hemmeligheder forbliver creatorens egne (pkt. 5); OBS-URL'en sendes aldrig (pkt. 6).
- Alt er auditeret med den rigtige aktør (pkt. 7).

## Migration/data implications
Ingen schema-migration. User meta `merchboard_impersonating`; slettes ved opt-in-afinstallation.

## Consequences
- Statusnoter: ARCHITECTURE.md afsnit 15, USER-ROLES.md og features/creator-access.md.
- Admin: knappen og række-handlingen "Se som creator".

**Statusnote 2026-12-01 (fase 64, version 2.9.0, projektejerens beslutning):** under "Se som creator" må admin sende et design og dets filer til godkendelse i creatorens navn (tidligere afvist fra trin 30.9, ADR-080). Designet lander i den normale kø under Forslag. Audit-loggen har admin som aktør og `impersonating` i konteksten (pkt. 7), og creatoren får den sædvanlige kvittering. Slet, "Annullér ændringen", butik til/fra og hovedbillede er fortsat afvist, ligesom pkt. 5.

**Statusnote 2026-12-27 (version 3.0.1, projektejerens beslutning, ændrer noten ovenfor):** under "Se som creator" må admin alt det i produktdesigneren, som creatoren selv må: også hovedbillede, butik til/fra, "Annullér ændringen", slet og slet for altid. Grunden er, at projektejeren hjælper creators med at flytte produkter fra gamle til nye. Audit-loggen har admin som aktør og `impersonating` i konteksten (pkt. 7). Pkt. 5 (penge, forbindelser og hemmeligheder) og de senere spærringer uden for produktdesigneren gælder stadig.

**Statusnote 2026-12-27 (version 3.0.2, projektejerens beslutning, ændrer pkt. 1):** creatoren behøver ikke længere en tilknyttet WordPress-bruger, så admin også kan hjælpe creators uden login. Creatoren skal stadig være aktiv.

## Related
ADR-007, ADR-022, ADR-023, ADR-026, ADR-073.

# ADR-076: Sletning af creators

## Date
2026-10-25

## Status
Accepteret af projektejeren 2026-10-25 (plan for fase 27 godkendt). Implementeret i trin 27.3; testet automatisk, ikke runtime-verificeret. **Statusnote 2026-10-25 (review i 27.4):** navnebekræftelsen sammenligner trimmet tekst med samlede mellemrum og uden HTML-rensning (navne med fx `<` eller dobbelte mellemrum kan bekræftes); hvert moduls oprydder kan afvise, før noget ændres (rabatkoden kræver `merchboard_manage_creator_pricing`); ventende udbetalinger tælles igen efter deaktiveringen (creatoren aktiveres igen og sletningen afvises, hvis en er kommet til); creatoren læses igen under låsen; til sidst må ingen produkter pege på creatoren; Payouts-siden "Saldi" viser også slettede creators. **Statusnote 2026-10-25 (CI på MySQL før 1.2.0):** den afsluttende kontrol talte alle postmeta-rækker med creatorens id, også på variationer, slettede poster og ugyldige koblinger (flere værdier), som oprydningen bevidst lader stå, fordi de aldrig giver salg; en sådan række kunne blokere sletningen for altid. Kontrollen ligger nu i WooCommerce-oprydningen og afviser kun, når et produkt stadig har en gyldig kobling til creatoren; antallet på bekræftelsessiden tæller kun produkter (ikke variationer eller slettede poster).

## Context
Projektejeren vil kunne slette en creator fra listen (ROADMAP fase 27). Indtil nu kunne creators kun deaktiveres (DATABASE.md, ADMIN.md), fordi audit trail, sales-ledgeren, udbetalinger og afregningsbilag henviser til creator-ID'et, og de må ikke ændres (ADR-023, ADR-037/038, ADR-059).

## Decision
1. **Hvem (projektejerens valg 2026-10-25):** `merchboard_manage_creators`; afslutningen af en aktiv rabatkode kræver desuden `merchboard_manage_creator_pricing` (som i dag).
2. **Alle creators kan slettes (projektejerens valg 2026-10-25):**
   - **uden økonomisk historik** slettes creator-rækken helt;
   - **med historik** (rækker i `merchboard_sales`, `_sales_line_pricing`, `_payouts`, `_settlement_documents`, `_payout_adjustments`, `_payout_recalculation_items`, `_order_gift_card_payouts`, `_creator_vat_history`, `_creator_codes` eller `_order_exclusions`) bevares rækken anonymt: navnet bliver "Slettet creator #{id}", status inaktiv, ingen bruger, og `deleted_at` sættes (schema-version 31). Den økonomiske historik ændres aldrig; udstedte afregningsbilag beholder deres eget snapshot med det oprindelige navn.
3. **Afvist** (intet ændres): uden rettigheden, uden creatorens navn skrevet præcist som bekræftelse, for en allerede slettet creator, mens en udbetaling venter, når produkter er koblet til creatoren, men WooCommerce ikke er aktivt, og mens en anden sletning kører (navngiven lås).
4. **Forløb** (`CreatorDeletion`; hvert trin idempotent, så en afbrudt sletning blot køres igen):
   1. creatoren deaktiveres (alerts, feeds og adgang stopper);
   2. hvert moduls `CreatorDataCleaner` (filteret `merchboard_creator_data_cleaners`) fjerner sine data: WooCommerce (kategori-mapping, alle produktkoblinger via en ny godkendt skrivevej `ProtectedMetaWrite::for_creator_deletion()`, så en ny ordre aldrig giver salg til en creator, der ikke findes, en aktiv rabatkode afsluttes, produkt-markups), Alerts (chatbot frakobles hos platformene, overlay, historik, chatbeskeder, API-nøgler, webhooks og leveringer, uploadede lyde og billeder; aldrig MerchAlerts egne filer) og News (læsninger);
   3. WordPress-brugeren frakobles og mister creator-rollen; selve brugeren slettes aldrig; creator meta slettes;
   4. i én transaktion med audit `creator_deleted` (`deletion`: deleted/anonymized, `former_name` og antal): rækken slettes eller anonymiseres.
5. **En slettet creator** kan ikke redigeres, aktiveres eller ses som (ADR-075); listen skjuler den som standard med visningen "Slettede (n)".
6. **Audit:** posterne bevares (ADR-023). Ved en helt slettet creator viser audit-loggen den som "Creator #id (not found)"; `creator_deleted` har det tidligere navn.

## Alternatives considered
- **Kun sletning uden historik og arkiv for resten:** fravalgt af projektejeren til fordel for anonymisering.
- **Slette historikken med:** bryder bogføring og ADR-023/037/038; fravalgt.
- **En ny status `deleted`:** ville ændre betydningen af "inaktiv" mange steder; fravalgt til fordel for kolonnen `deleted_at`.

## Reason
Projektejeren vil kunne fjerne fejloprettede og tidligere creators fra listen og fra creatorernes egne data uden at miste den økonomiske historik.

## Security
- `merchboard_manage_creators`, POST med nonce bundet til creatoren og creatorens navn som skrevet bekræftelse; afvist mens en udbetaling venter.
- Produktkoblinger fjernes kun gennem den godkendte skrivevej (ADR-030 D6), med audit.
- Ingen økonomisk historik og ingen audit-poster slettes.

## Migration/data implications
Schema-version 31 (`AddCreatorDeletedAt`): `merchboard_creators.deleted_at datetime NULL` med indeks. Ingen data ændres ved migrationen.

## Consequences
- Statusnoter: DATABASE.md ("Creator slettes") og ADMIN.md.
- Admin: række-handlingen "Slet", knappen "Slet creator" og bekræftelsessiden.

## Related
ADR-020, ADR-023, ADR-030, ADR-033, ADR-037, ADR-038, ADR-059, ADR-065, ADR-068, ADR-075.

---

# ADR-077: Creatorens forslag til sin produktkategori

## Date
2026-10-26

## Status
Accepteret af projektejeren 2026-10-26 (plan for fase 28 godkendt). **Statusnote 2026-10-26 (trin 28.2):** forslagene, filerne og skrivningen til kategorien er implementeret og testet automatisk (schema-version 32); endnu uden REST, dashboard og admin-side (28.3–28.4). Projektejerens tilføjelse samme dag: kategoribilledet (logoet) skal være kvadratisk og skaleres ned til højst 1000 × 1000 px ved upload. Overførslen af `bio` og `social_links` til forslag (pkt. 7) og fjernelsen af "Websted" fra profilen sker i 28.3 sammen med det nye profil-API, så profilen virker undervejs. **Statusnote 2026-10-26 (trin 28.3):** profil-API'et og Profile i dashboardet er implementeret og testet automatisk; schema-version 33 flytter bio og sociale links til forslag; `CreatorProfileService` og `SocialLinks` er fjernet. Admin-siden til godkendelse følger i 28.4. **Statusnote 2026-10-26 (trin 28.4):** admin-siden "Category proposals" (kø pr. creator, nu og foreslået side om side, godkend, afvis med note og godkend alle) og administratorens visning af foreslåede billeder er implementeret og testet automatisk.

**Statusnote 2026-10-26 (trin 28.6, review og runtime-test på Local):** forslag, uploads, afvisninger, godkendelse og fjernelse via forslag er runtime-testet over HTTP. Bannerpluginet viser det godkendte banner, mobilbanner, link og sociale links, og standardbanneret kommer tilbage efter fjernelse. Rettet efter review (projektejerens valg "punkt 1–6"):
- "Godkend alle" godkender kun de forslag, siden viste (formularen sender deres id'er). Et forslag, der er kommet til eller erstattet efter visningen, venter. Hvert forslag godkendes for sig.
- En godkendelse tager forslaget, før kategorien skrives. Den ventende fil slettes først, når godkendelsen er gemt.
- `\` i navn og beskrivelse bevares.
- Et link i kategorien, der ikke er https (fx `http://` fra bannerpluginets egne felter), vises som tomt i dashboardet i stedet for at gøre hele profilen ugyldig.
- Ikke-gemte ændringer i formularen bevares efter upload, fjernelse og tilbagetrækning.

**Statusnote 2026-10-26 (1.3.1):** dashboardet viste et foreslået billede fra en `blob:`-adresse. Den blokerede dashboardets CSP (`img-src 'self' data:`), så billedet var knækket hos creatoren. Projektejeren fandt fejlen på ccmerch.dk; serveren sendte filen korrekt. Billedet vises nu som en `data:`-adresse; CSP'en er uændret.

**Kendt begrænsning (pkt. 5):**
- `.htaccess` virker kun på Apache. På nginx (fx Local) kan en ventende fil hentes direkte, hvis man kender dens tilfældige navn på 32 hex-tegn (128 bit). Mappelisten er spærret.
- Anbefaling til servere med nginx: `location ^~ /wp-content/uploads/merchboard-proposals/ { deny all; }` (SECURITY.md).

## Context
Projektejeren vil give creators mere indflydelse på deres produktkategori i WooCommerce (ROADMAP fase 28): navn, beskrivelse, kategoribillede, banner med link og sociale links. Banner og sociale links gemmes af pluginet **CCMerch Kategoribannere** som term meta på `product_cat` (læst på Local med projektejerens tilladelse 2026-10-26, AI-DEVELOPMENT.md):
- `ccm_banner_id`, `ccm_banner_mobile_id`, `ccm_banner_link`, `ccm_banner_new_tab`;
- `ccm_social_{instagram,tiktok,youtube,x,facebook,kick,twitch}` (fulde URL'er);
- standardbanneret (`ccm_banner_auto`) laves af pluginet ud fra kategoribilledet (`thumbnail_id`), når kategorien er en creator- eller community-kategori (`ccm_front_group`) uden eget banner; pluginets hook på `edited_product_cat` laver det igen eller fjerner det.

I dag skriver Merch Dashboard aldrig til kategorierne (ADR-033 pkt. 1), profilens `display_name` gemmes straks, og `bio` og `social_links` er creator meta uden forbindelse til WooCommerce.

## Decision
1. **Kilden:** WooCommerce-kategorien er sandheden for beskrivelse, billede, banner og sociale links. Dashboardet viser kategoriens nuværende værdier og creatorens ventende forslag. Navnet er creatorens `display_name`; ved godkendelse skrives det også som kategoriens navn ("korttitel"). Kategoriens slug ændres aldrig (**ændret 2026-12-30, ADR-161:** den følger navnet).
2. **Alt er forslag (projektejerens valg 2026-10-26):** creatoren foreslår; intet ændres, heller ikke navnet i Merch Dashboard, før en administrator med `merchboard_manage_creators` har godkendt det. Formålet er at undgå risiko for ophavsretsbrud.
3. **Forslag pr. felt:** `display_name`, `description`, `image`, `banner`, `banner_mobile` (projektejerens valg), `banner_link` og `social_{platform}`. Højst ét ventende forslag pr. creator og felt; et nyt erstatter det gamle (dets fil slettes). Creatoren kan trække et forslag tilbage. En tom værdi betyder "fjern" (fx eget banner, så standardbanneret vises igen).
4. **Godkendelse og afvisning** pr. felt; en afvisning kan have en begrundelse, som creatoren ser. Ved godkendelse skrives: navnet (`CreatorRepository::rename()` og kategoriens navn), beskrivelsen (ren tekst), `thumbnail_id`, `ccm_banner_id`, `ccm_banner_mobile_id`, `ccm_banner_link` (med `ccm_banner_new_tab` = 1) og `ccm_social_*`. Term meta skrives først og derefter `wp_update_term()`, så bannerpluginets hook kører. Hver godkendelse sker i én transaktion med audit.
5. **Filer:** uploads gemmes ikke-offentligt i `uploads/merchboard-proposals/` med tilfældige navne, `index.php` og `.htaccess` (deny), aldrig i mediebiblioteket; de vises kun via godkendte endpoints for creatoren selv og administratorer. Ved godkendelse flyttes filen ind i mediebiblioteket med billedstørrelser og mærkes som pluginets; en erstattet fil, som pluginet selv har oprettet, slettes, når den ikke bruges. Administratorens egne medier røres aldrig. Typer jpg, png og webp, højst 5 MB og 4096 px; banner mindst 1280 px bredt, mobilbanner mindst 600 px, kategoribillede mindst 300 × 300 px.
6. **Sociale links:** Instagram, TikTok, YouTube, X, Facebook, Kick og Twitch; "Websted" udgår (projektejerens beslutning 2026-10-26). Kun `https` og højst 200 tegn; et `@navn` bliver til profil-URL'en. Tilladte domæner pr. platform (inkl. `www.`/`m.`): instagram.com; tiktok.com (også `vm.`); youtube.com og youtu.be; x.com og twitter.com; facebook.com og fb.com; kick.com; twitch.tv. Banner-linket kræver `https`; administratoren godkender det.
7. **Eksisterende data (projektejerens valg 2026-10-26):** ved opdateringen bliver creatorernes `bio` og `social_links` ventende forslag (`description` og `social_*`); `website` og links uden for de tilladte domæner droppes, og de to meta-nøgler slettes.
8. **Modulgrænse:** Creators-modulet ejer forslagene; WooCommerce-modulet læser og skriver kategorien (`CategoryProfileTarget`). Uden WooCommerce kan kun navnet foreslås; uden bannerpluginet skjules banner, link og sociale links; uden kategori kan forslag gemmes, men ikke godkendes.

## Alternatives considered
- **Navnet gemmes straks og kun kategorien venter:** fravalgt af projektejeren ("alt venter").
- **Merch Dashboard gemmer banner og links selv og viser dem:** fravalgt; al information skal i CCMerch Kategoribannere, som også er på staging.
- **Offentlige uploads i mediebiblioteket før godkendelse:** fravalgt; et ikke-godkendt billede må ikke kunne findes offentligt.

## Reason
Creators kan selv holde deres kategori opdateret, mens administratoren bevarer kontrollen med, hvad der vises i butikken.

## Security
- Kun den indloggede creator (eller en administrator, der ser som creatoren, ADR-075) kan foreslå for sin egen creator; kun `merchboard_manage_creators` kan godkende og afvise (POST med nonce bundet til forslaget).
- Filer valideres efter type og indhold; de streames kun til ejeren og administratorer.
- Sociale links er begrænset til platformenes domæner; alt godkendes manuelt.

## Migration/data implications
Schema-version 32 (tabellen `merchboard_category_proposals`) og 33 (`bio` og `social_links` bliver forslag; meta-nøglerne slettes).

## Consequences
- Omgør ADR-033 pkt. 1 for kategoriens navn, beskrivelse, billede og bannerpluginets term meta, og kun ved en administrators godkendelse.
- `/me/profile` ændres (API.md); Profile i dashboardet får kategoriens felter; en ny admin-side "Kategoriforslag".
- Afinstallation fjerner tabellen og forslagsmappen; godkendte medier bliver i kategorien.

## Related
ADR-007, ADR-023, ADR-033, ADR-075, ADR-076.

---

# ADR-078: Pluginet styrer creatorens rabatkode, og rabatten er creatorens fortjeneste

## Date
2026-10-26

## Status
Accepteret af projektejeren 2026-10-26 (plan for trin 28.5 godkendt). Backend og admin implementeret i trin 28.5.1, creatorens nulstilling (`POST /me/discount-code/reset` og dashboardet) i trin 28.5.2; testet automatisk, ikke runtime-verificeret.

**Statusnote 2026-10-31 (projektejerens valg, ændrer pkt. 4):** Admin behøver ikke længere oprette den første kode. Har creatoren aldrig haft en registrering, opretter systemet koden, når creatoren trykker "Vis rabatkode" eller "Nulstil" (`POST /me/discount-code`, `CreatorCodeService::SOURCE_FIRST`). Koden oprettes først ved det tryk, så der ikke ligger ubrugte kuponer i WooCommerce, og `GET` skriver aldrig. En kode, admin har afsluttet, kommer ikke tilbage (`code_ended`), for ellers kunne creatoren omgå afslutningen. Oprettelsen auditeres med `source` `creator` og sender ingen notifikation, for koden står allerede på creatorens skærm. Det gælder også under "Se som creator".

**Statusnote 2026-10-26 (trin 28.6, review og runtime-test på Local med WooCommerce 11.2.1):**

Runtime-verificeret:
- én kode giver præcis creatorens andel pr. produkt (16,67 % og 25 % i samme kurv), 0 på andre creators' og ejerløse varer, og det gælder med priser både inkl. og ekskl. moms;
- en kurv med kun andres varer afviser koden;
- en nulstillet kode afvises med det samme, og den nye virker;
- en ordre med koden har samme rabat som kurven og er udelukket for creatoren.

Rettet efter review (projektejerens valg "punkt 1–6"):
- **Genberegning af ordrer:** "Genberegn" på en ordre, hvis kode siden er nulstillet, fik WooCommerce til at genopbygge kuponen som `fixed_cart` fordelt på alle varer, også andre creators'. Det er bekræftet på Local.
  - Nu beholder en midlertidig (virtuel) kupon af typen sin type (`woocommerce_order_recalculate_coupons_coupon_object`).
  - I en ordre gælder den registrering, der dækkede ordrens oprettelse, som i udelukkelsen. Det gælder også, efter koden er nulstillet eller afsluttet.
  - Andelen er den nuværende, ikke ordrens snapshot (kendt begrænsning; andele ændres sjældent).
- **Papirkurv:** en mislykket flytning til papirkurven tolkes ikke længere som gennemført (`COUPON_NOT_RETIRED`).
- **Låsen:** creatorens nulstilling kontrollerer igen under låsene, at koden stadig er aktiv, og at grænsen ikke er nået.
- **Kodeformat (pkt. 1):** den tilfældige del har nu **6 tegn** (fx `NOVA-7K3QXP`; 31⁶ ≈ 887 mio. kombinationer) mod gætning. Koder gemmes og vises med små bogstaver, som WooCommerce bruger dem.
- **Grænsen (pkt. 4):** højst 3 nye koder inden for de seneste 24 timer (løbende), uanset om admin eller creatoren oprettede dem. Dashboardets tekst siger det nu præcist.

## Context
Med ADR-068 skriver admin koden på en eksisterende WooCommerce-kupon på creatorens side. Rabatten er kuponens egen indstilling, og ordrer med koden giver creatoren 0 i fortjeneste (udelukkelse pr. creator). Projektejeren vil (2026-10-26):
- at rabatten fjerner præcis creatorens fortjeneste på hver vare: forskellige procenter på forskellige produkter (fx 20 % på en T-shirt og 25 % på en kop), både creatorens standardprocent og produktets egen;
- at pluginet styrer kuponen;
- at creatoren kan nulstille en kode, der er vist ved en fejl.

Designet skal kunne bære en fremtidig fortjeneste i beløb (creators, der selv opretter produkter oven på en grundpris). De nuværende produkter har låste priser og procenter.

## Decision
1. **Pluginet udsteder koden:** "Opret rabatkode" på creatorens side opretter en kode (creatorens navn + 4 tilfældige tegn uden forvekslelige tegn, fx `NOVA-7K3Q`; fra trin 28.6 6 tegn, se statusnoten) og en WooCommerce-kupon til den via WooCommerce CRUD. Kuponen har:
   - rabattypen `merchboard_creator_profit`, beløb 0;
   - individuel brug (kan ikke kombineres med andre kuponer);
   - ingen udløb og ingen grænser;
   - post meta `_merchboard_creator_code` = creator-id.

   Manuel registrering af en eksisterende kupon fjernes (projektejerens valg).
2. **Rabatten:** typen `merchboard_creator_profit` er en produktkupontype.
   - **Hvilke varer:** pr. vare gælder den kun, når kuponen er en **aktiv registrering** (samme kupon-id), og produktet (eller variantens forælder) tilhører den creator (`woocommerce_coupon_is_valid_for_product`). Andre creators' varer får ingen rabat.
   - **Beløbet:** rabatten pr. stk. er stykprisen × den effektive andel (ADR-049: produktets egen andel ellers creatorens standard; `woocommerce_coupon_get_discount_amount` i `WC_Discounts::apply_coupon_custom()`). Den beregnes med 4 decimaler, og WooCommerce afrunder linjen. Stykprisen er den pris, butikken regner med (inkl. moms, når priser indtastes inkl. moms); WooCommerce sætter momsen ned forholdsmæssigt.
   - **Fejl:** kan registreringen eller andelen ikke læses, gives ingen rabat (logget).
   - **Fremtiden:** `CreatorProfitDiscount` er det ene sted, hvor en fremtidig fortjeneste i beløb kobles på.
3. **Ny kode og den gamle:** en ny kode afslutter den aktive registrering, og dens kupon (styret eller manuel) flyttes til papirkurven i samme transaktion. **Den gamle kode virker ikke længere med det samme** (projektejerens valg), og kuponen kan gendannes manuelt. Fejler noget, slettes den nye kupon igen, og intet ændres.
4. **Nulstilling:** creatoren kan nulstille sin egen kode med "Nulstil og generér ny rabatkode" (bekræftelse på siden; `POST /me/discount-code/reset`), kun når den har en (den første opretter admin). Det virker også, mens koden er skjult; den nye kode vises kun, hvis koden var vist. Det gælder også for en administrator, der ser som creatoren (ADR-075; projektejerens valg). Creatoren kan højst få 3 nye koder pr. døgn.
5. **Eksisterende koder** registreret manuelt før 1.3.0 virker som i dag (kuponens egen rabat), indtil admin opretter en ny kode, eller creatoren nulstiller. Creatorens side viser en advarsel ("kuponens rabat er ikke creatorens fortjeneste"). Den advarsel er ikke en afvigelse i vurderingen af ordrer.
6. **Uændret fra ADR-068:** udelukkelsen af ordrer (pr. creator, perioder, K2), `merchboard_manage_creator_pricing` til admin, K5's kontrol af gavekortkoder (en genereret kode, der er en gavekortkode eller en eksisterende kupon eller registrering, bruges ikke) og ingen e-mailbegrænsning. Ingen schemaændring.

## Alternatives considered
- **Admin vælger fortsat en eksisterende kupon:** fravalgt; nulstilling kræver alligevel, at pluginet kan oprette kuponer.
- **Rabat på alle varer i kurven:** fravalgt; andre creators ville miste deres fortjeneste.
- **Konvertere eksisterende kuponer ved opdateringen:** fravalgt; de erstattes ved næste oprettelse.

## Reason
Creatoren betaler ikke for sin egen fortjeneste uanset procent pr. produkt, og den fortjeneste udelukkes samtidig fra creatorens salg (ADR-068). Det giver ét konsistent billede, og en lækket kode kan erstattes med det samme.

## Security
- Admin: `merchboard_manage_creator_pricing`, POST og nonce bundet til creatoren. Creatoren: kun sin egen kode (eller under "Se som creator").
- Kuponens rabat beregnes altid server-side ud fra registreringen og andelen; en kupon af typen uden registrering giver ingen rabat.
- Højst 3 nulstillinger pr. døgn; alt auditeres (`creator_code_registered` med `source` `admin`/`creator`).

## Migration/data implications
Ingen schemaændring. Pluginet skriver nu WooCommerce-kuponer (kun gennem `WooCommerceCouponIssuer`).

## Consequences
- Omgør ADR-068's manuelle registrering (K5's krav om en eksisterende kupon).
- Admin-afsnittet "Rabatkode" har "Opret rabatkode" / "Opret ny rabatkode" og "Afslut kode".

## Related
ADR-049, ADR-064, ADR-068, ADR-075, ADR-077.

---

# ADR-079: Notifikationer via e-mail og klokken i dashboardet

## Date
2026-10-27

## Status
Accepteret af projektejeren 2026-10-27 (plan for fase 29 godkendt; udgives som 1.4.0).

**Statusnote 2026-10-27 (trin 29.2):** kernen er implementeret og testet automatisk:
- modulet, migration 34, kataloget med 36 typer (27 til creators, 9 til administratoren), admin-valgene, creatorens fravalg, `Notifier` (`merchboard_notify`), afsendelse via Action Scheduler med op til 3 forsøg og `shutdown` uden kø;
- skabelonen `templates/emails/layout.php` med WooCommerce' farver, logo, skrift, sidefod og afsender;
- danske oversættelser.

Endnu udløser intet notifikationer (29.5–29.6), og der er ingen admin-side (29.3) og ingen klokke (29.4).

**Afvigelse fra pkt. 4:** `JobQueue`/`ActionSchedulerQueue` er ikke flyttet til Core, fordi det ville ændre 23 filer i Alerts og WooCommerce. Notifikationsmodulet bruger `ActionSchedulerQueue` direkte; den er tilgængelig, når Action Scheduler er indlæst, og ellers sendes mailen ved `shutdown`.

**Statusnote 2026-10-27 (trin 29.3–29.4):** admin-siden (29.3) og klokken med creatorens e-mailvalg under Profil (29.4) er implementeret og testet automatisk.

**Afvigelser fra pkt. 7:**
- Tekstlinjen bygges på serveren som ren tekst i creatorens sprog (samme katalog og oversættelser som mailen) og vises i React som tekst, aldrig som HTML. Så findes de 27 tekster kun ét sted.
- Antallet af ulæste sendes ikke med i bootstrap. Klokken henter det selv, når creatoren er kendt, og igen hvert minut, mens fanen er synlig.

**Statusnote 2026-10-27 (trin 29.5):** creator-hændelserne udløser notifikationer efter commit (se features/notifications.md, "Udløsersteder"). Præciseringer:
- Dedupe-nøglen er `{type}:{creator}:{hændelse}` (pkt. 3), så én hændelse kan give flere creators hver sin notifikation (en nyhed).
- Nyheder udløses via den nye action `merchboard_news_published`, så News-modulet ikke kender creatorlisten. Kontostatus bruger den eksisterende `merchboard_creator_status_changed`.
- Kun manuelle produktkoblinger giver en notifikation; koblinger fra kategoriafstemningen kan komme mange ad gangen og giver ingen.
- "Nyt salg" sendes uden fortjeneste (pkt. 9 "når den kendes"); beløbene er linjernes nettobeløb fra ledgeren.

**Statusnote 2026-10-28 (trin 29.7, review og runtime-test):**
- **Runtime-test:** udført på Local med "Test Creator Cailean". Fundet dobbelt punktum efter beløb ("10,00 kr..") er rettet.
- **Review-rettelser:**
  - udbetalingsmails viser den rigtige metode;
  - saldo-jobbet planlægger altid næste kørsel, fordi den kørende action tæller som planlagt i Action Scheduler;
  - en ny creators første udbetalbare fortjeneste meldes, fordi `balance_notified` altid har `amounts`;
  - planlægningen tjekkes højst én gang i timen og aldrig ved AJAX;
  - produktnavne gemmes rå, ikke HTML-kodede;
  - en fortjeneste, der ikke ændrede sig, giver ingen besked;
  - administrator-dedupe sker pr. creator;
  - klokkens tekst er højst 500 tegn;
  - en afsendelse, der kaster en fejl, tæller som et fejlet forsøg;
  - "Vis flere" viser aldrig en linje to gange.
- **Projektejerens regler (2026-10-28):** kundens data når aldrig creatoren, og "ny ordre" til administratoren sender WooCommerce, ikke Merch Dashboard. Begge er låst af tests.

**Statusnote 2026-10-27 (trin 29.6):** alerts, administrator-mails og det daglige saldo-job er implementeret og testet automatisk. Afvigelse fra pkt. 4: saldo-jobbet er ikke en recurring action, men en enkelt action, der planlægger den næste efter 24 timer (som pluginets øvrige jobs); en sideindlæsning i wp-admin planlægger det, hvis intet venter. Første kørsel noterer kun beløbene (ingen besked til alle ved udgivelsen).

## Context
Merch Dashboard giver i dag ingen besked, når noget sker:
- creatoren skal selv åbne dashboardet for at opdage et salg, en udbetaling eller et afvist forslag;
- administratoren skal selv tjekke køerne for udbetalinger og kategoriforslag.

ROADMAP havde notifikationer under "Senere" ("E-mail (via `wp_mail`) og in-app"). Projektejeren vil have dem i 1.4.0 (2026-10-27):
- mails i samme design som butikkens nye WooCommerce-mails;
- et lille ikon øverst i dashboardet med en rød boble med antal ulæste, hvor notifikationerne vises som almindelig tekst;
- en admin-side, hvor hver notifikation kan slås til og fra og ses som eksempel.

Udgangspunktet i koden:
- Der findes intet `wp_mail`, ingen WP-Cron og kun få post-commit-hooks.
- Audit-posterne skrives inde i `Transaction::run()`, som ikke har en after-commit-mekanisme.

## Decision
1. **Katalog:** et fast katalog af notifikationstyper i `NotificationTypes` (se features/notifications.md).
   - Hver type har modtager (creator eller administrator), gruppe, kanaler (e-mail og/eller dashboard), standardindstilling, om den er **vigtig** (creatoren kan ikke slå mailen fra), eksempeldata, tekst til dashboardet og mailens indhold.
   - Nye typer kræver en ændring i kataloget, ikke en ADR, så længe de følger reglerne her.
2. **Udløsning efter commit:** hvert sted, hvor noget sker, kalder `do_action( 'merchboard_notify', $type, $creator_id, $data )`, når transaktionen er gennemført.
   - En rullet transaktion giver ingen notifikation.
   - Servicen kender ikke notifikationsmodulet.
   - `$data` indeholder kun ikke-følsomme felter: id'er, beløb, antal, navne og begrundelse eller note.
3. **Lager:** tabellen `merchboard_notifications` (migration 34).
   - Hver række har modtager, type, data (JSON), oprettet og læst, samt e-mailstatus (`none`, `pending`, `sent`, `failed`, `skipped`), antal forsøg og fejl.
   - En unik `dedupe_key` sikrer, at samme hændelse (fx en ordre, der synkroniseres igen) kun giver én notifikation.
   - Rækker ældre end 180 dage beskæres. Creator-sletning fjerner creatorens rækker. Tabellen indgår i `Tables::all()` og slettes kun ved afinstallation med opt-in.
4. **Afsendelse:**
   - Notifikationen gemmes med det samme.
   - Mailen sendes af Action Scheduler (`merchboard_notification_send`, gruppe `merchboard`) med højst 3 forsøg (det første straks, så efter 1 og 5 minutter). Uden Action Scheduler sendes mailen ved `shutdown` i samme request.
   - `JobQueue`/`ActionSchedulerQueue` flyttes fra WooCommerce-modulet til Core.
   - "Saldo klar til udbetaling" findes af den daglige recurring action `merchboard_notification_balance_check`, som sammenligner med den sidst kendte udbetalbare saldo pr. creator.
   - Begge hooks annulleres ved afinstallation (`ScheduledJobs`). (Statusnote 29.7: ikke ved deaktivering, som pluginets øvrige alert- og notifikationsjobs; en action uden callback, mens pluginet er slået fra, markeres blot som fejlet af Action Scheduler.)
5. **E-mailen:**
   - Pluginets egne skabeloner (`templates/emails/`) i projektejerens design: butiksnavn, kort med farvet topkant, overskrift, hilsen, tekst, infoboks, tabel, knap til dashboardet og sidefod.
   - Inline-CSS og en tekstversion.
   - Farver, logo, skrift og sidefod hentes fra WooCommerce → Indstillinger → E-mails, når WooCommerce er aktivt; ellers designets standard. Afsenderen er WooCommerce' afsendernavn og -adresse, ellers sitets.
   - Mailen sendes på modtagerens sprog.
   - **Aldrig i en mail:** gavekortkoder, rabatkoder, bankoplysninger, CVR eller hemmeligheder. Mailen fortæller, at noget er sket, og linker til dashboardet.
6. **Modtagere:**
   - Creatorens WordPress-bruger. En creator uden bruger får kun notifikationen i dashboardet, når en bruger tilknyttes; mailen springes over.
   - Administrator-mails går **kun til sitets admin-e-mail** (`admin_email`; projektejerens valg).
7. **Dashboardet:**
   - Et ikon i topbaren med en rød boble med antal ulæste. Et klik åbner et panel med tekstlinjer: nyeste først, tidspunkt og et link til den relevante side.
   - Teksten bygges i React ud fra type og data, aldrig som HTML fra serveren.
   - At åbne panelet markerer de viste som læst. Under "Se som creator" (ADR-075) markeres intet.
   - REST: `GET /me/notifications` og `POST /me/notifications/read`.
8. **Valg:**
   - Administratoren slår hver type til eller fra pr. kanal på siden Merch Dashboard → Notifikationer (`merchboard_manage_settings`), med eksempel, testmail og en log over de seneste afsendelser.
   - Creatoren kan slå mails fra for typer, der ikke er vigtige; vigtige er udbetalinger, afregningsbilag, sikkerhed og konto (projektejerens valg). Creatoren gør det under Profil (user meta); "Se som creator" kan ikke ændre valgene.
9. **Nyt salg:** én mail pr. ordre pr. creator (projektejerens valg). I dashboardet altid én notifikation pr. ordre. Ordrer, der er udelukket af creatorens egen kode, og backfill giver ingen notifikation.

## Alternatives considered
- **Udløse fra audit-loggen:** fravalgt. Audit skrives inde i transaktionen, og en rullet transaktion ville give falske beskeder.
- **WooCommerce' mailklasser (`WC_Email`):** fravalgt. De kræver WooCommerce, og vores mails handler ikke om ordrer. Designet genskabes i egne skabeloner med WooCommerce' farver.
- **Daglig opsamling af salg:** fravalgt af projektejeren til fordel for én mail pr. ordre.
- **Notifikationer som Nyheder (popup):** fravalgt af projektejeren til fordel for klokken med tekstlinjer.
- **Flere modtageradresser til administrator-mails:** fravalgt af projektejeren; kun `admin_email`.

## Reason
Creators og administratorer får besked med det samme uden at skulle holde øje med dashboardet. Kun hændelser, der faktisk er gemt, giver besked, og mails kan ikke lække hemmeligheder. Mails og klokke bygger på samme katalog og samme valg.

## Security
- **Ingen følsomme data i mails eller notifikationsdata** (pkt. 5).
- **REST:** `/me`-scope via `CreatorContext` (ADR-007), og creatoren ser kun sine egne notifikationer. Læst-markering sker kun som creatoren selv.
- **Admin-siden:** `merchboard_manage_settings`, POST, nonce og PRG; ændringer auditeres som `settings_updated`.
- **Eksemplet** vises i en sandkasset iframe uden scripts. Testmailen går kun til den indloggede administrator.
- **Dashboardet:** teksten renderes af React, så der er ingen HTML-indsættelse.

## Migration/data implications
Schema-version 34: tabellen `merchboard_notifications`. Nye optioner/meta:
- admin-valgene;
- creatorens fravalg (user meta);
- sidst kendte udbetalbare saldo (creatormeta).

Alle ryddes ved afinstallation. Ingen eksisterende data ændres.

## Consequences
- Følgende services får et post-commit-kald til `merchboard_notify`: salgssynkronisering, udbetalinger, bilag, reguleringer, kategoriforslag, rabatkoder, creator-konto, priser og moms, nyheder, impersonation og alerts.
- Den første recurring Action Scheduler-action indføres (det daglige saldo-tjek).

## Related
ADR-007, ADR-029, ADR-049, ADR-062, ADR-068, ADR-072, ADR-075, ADR-077, ADR-078.

# ADR-080: Produktdesigner, designer-produkter og afregning med sikret grundpris

## Date
2026-10-28

## Status
Accepteret (fase 30, trin 30.1). Besluttet af projektejeren 2026-10-28; planen er godkendt samme dag. Ikke implementeret endnu. Undtagelse fra ADR-049 pkt. 1 (kun for designer-produkter). Supplerer ADR-007, ADR-034/035, ADR-047, ADR-062, ADR-064, ADR-067, ADR-068, ADR-077, ADR-078 og ADR-079. **Pkt. 10 ændret af ADR-094 (2026-11-06):** en prisstigning på et grundprodukt varsles 14 dage før og gælder først på datoen.

**Statusnote 2026-11-22 (ADR-120, projektejerens beslutning):** reglen nedenfor gælder fra 2.4.0 alle creator-produkter, ikke kun designerens. For de øvrige slettes intet hos Meta.

**Statusnote 2026-11-09 (1.7.7, projektejerens beslutning):** produkter fra produktdesigneren synkroniseres aldrig til Meta (Facebook og Instagram) af "Facebook for WooCommerce" (Meta for WooCommerce).
- **Filteret:** pluginets eget filter `wc_facebook_should_sync_product` svarer nej for et designerprodukt og dets varianter. Hvad der er et designerprodukt, afgøres af `DesignerProductGuard`, så legacy-produkter fortsat følger pluginet. Kan det ikke afgøres, svares nej (lukket).
- **Engangsjobbet:** efter opdateringen slår jobbet `merchboard_designer_meta_catalog` sync fra på de designerprodukter, der allerede ligger hos Meta, med pluginets egen `Products::disable_sync_for_products()`. Den sætter pluginets meta til "no" og sletter produkterne fra Meta-kataloget. Det er en afgrænset undtagelse fra pkt. 7 (kun writeren skriver designerprodukter), og den gælder kun pluginets egen sync-indstilling.
- Uden pluginet er der intet at fjerne. Merch Dashboard sender selv intet til Meta.

**Statusnote 2026-10-31 (sletteanmodninger):** pkt. 7 står ved magt: pluginet berører aldrig legacy-produkter. En creator kan bede om at få et legacy-produkt slettet, men det er kun en sag, som admin behandler i WooCommerce (ADR-083).

**Statusnote 2026-10-31 (creatorens produkter, projektejerens beslutning; eksperimentel, testet automatisk):** rækkens status får værdierne `deleted` (i creatorens slettede designs) og `purged` (permanent slettet efter at have været i butikken). Et slettet produkt tages ud af butikken som kladde; det lægges ikke i WooCommerce-papirkurven, som tømmer sig selv, og et uafregnet salg ville så miste sin creator. Permanent sletning fjerner kun alt, hvis produktet aldrig har været i butikken; ellers bliver versioner og filer til ordrerne. Creatoren kan selv tage et godkendt produkt ud af butikken og sætte det tilbage uden ny godkendelse. Navnet er "Creator Grundprodukt Tilføjelse", gemmes helt på versionen og følger med, når creatoren omdøbes; samme navn afvises på tværs af designer-produkter og udgivne produkter. Beskrivelsen er grundproduktets. Pkt. 6 ændres: 1 farve × 1 størrelse er et simpelt produkt, og en egenskab med ét valg er ikke en variant. Et simpelt produkt bliver variabelt på samme id, hvis det får flere valg; et variabelt forbliver variabelt.

**Statusnote 2026-10-31 (fonte, projektejerens beslutning):** ADR-067's fontbibliotek er nu fælles for alerts og produktdesigneren og ligger under Indstillinger → Fonte. Optioner og rettighed er uændrede. Otte standardfonte er tilgængelige, når ingen er valgt; Googles stylesheets kræver ingen nøgle, så det er ingen ny tjeneste.

**Statusnote 2026-10-31 (broderi, projektejerens beslutning; eksperimentel, testet automatisk):** en side kan pege på en broderipakke (`views[].thread_pack`, tom = print). Pakker (navn, tråde, maksimum) ligger i optionen `merchboard_thread_packs` og styres af admin; uden gemte pakker findes "Gelato" med 15 tråde og højst 6. Designet beholder sine egne farver, og tråden beregnes: nærmeste tråd i OKLab, de der fylder mest beholdes op til maksimum, resten flyttes til nærmeste af dem, og creatorens skift gemmes i designets `threads`. Printfilen renderes kun i trådfarver uden halv gennemsigtighed. Serveren tager en stikprøve af printfilen på broderede sider og afviser den, hvis den ikke holder sig til pakken; det supplerer den menneskelige godkendelse. En ændret pakke gælder fra næste gemning og ændrer ikke produkter i butikken eller indsendte designs.

**Statusnote 2026-10-30 (ekstra designområder, projektejerens beslutning; eksperimentel, testet automatisk):** ét designområde er inkluderet i grundprisen, og hvert yderligere brugt område lægger et fast beløb oveni (`merchboard_designer_bases.extra_side_price`, migration 39, standard 0). Den sikrede grundpris er grundpris + beløb × (brugte områder − 1) (`DesignerPrices::secured_base()`). Den tilfalder virksomheden, procent-fortjeneste regnes af den, og `shop_base_price` gemmer den, så afregning, rabat og kampagner virker uændret. Et område er brugt, når det har mindst ét synligt objekt (`SubmissionFiles::used_sides()`). Et ændret beløb genpriser produkter i butikken som en ny grundpris. I det korte vindue i `DesignerApply` mellem ny pris og live-version bruger en ordre stadig den gamle sikrede grundpris; det findes allerede for fortjeneste og accepteres.

**Statusnote 2026-10-28 (trin 30.3, afregning implementeret, testet automatisk):** pkt. 8 er implementeret med disse præciseringer:
- **Beløbene gemmes pr. række:** `SalesRepository` beregner fortjeneste og udbetaling for en designer-række én gang, når rækken skrives (`DesignerRowAmounts`), og gemmer dem sammen med rækkens moms i `merchboard_sales_tax` (`designer_profit`, `designer_payout`; schema-version 36). SQL-summerne læser de gemte beløb, så der ikke divideres i SQL (ADR-050). PHP (`RealizedProfit`/`RealizedPayout`) giver præcis de samme beløb, hvilket integrationstests låser. Snapshottet tages, når ordrelinjen oprettes, altså før rækken skrives.
- **Formlen uden division:** fortjeneste = fortegn × min(antal × fortjeneste, max(0, |betalt| − antal × grundpris)). Det er det samme som pkt. 8's formel pr. stk. Rækker uden antal (en refundering kun af et beløb eller en korrektion) giver 0; den rabat bærer virksomheden.
- **Kampagne:** betalt × fortjeneste / listepris, rundet én gang til butikkens præcision. Kampagnen afgøres i 30.4 (`campaign_id` er klar i `merchboard_sales_tax`); indtil da er ingen række i kampagne.
- **Afregningsbilag:** andelen på en designer-række er den effektive andel (fortjeneste / listepris i basispunkter) til visning. Beløbene på bilaget er de gemte.
- **Pris nu (`DesignerPrices`):** grundprisen afrundes op til butikkens præcision, og fortjenesten (procent eller beløb) afrundes halvt væk fra nul. Listeprisen er summen, så den aldrig er under grundpris + fortjeneste. Et designer-produkt, der ikke kan prissættes, falder aldrig tilbage til andelsmodellen; dets fortjeneste er ukendt. Det gælder også et salg i en anden valuta end grundprisens.
- **Rabatkoden:** rabat pr. stk. = fortjeneste × den pris, WooCommerce giver rabat på / listeprisen. Det er præcis fortjenesten ved listeprisen inkl. moms og fortjenesten ekskl. moms, når butikken regner ekskl. moms, så virksomheden beholder grundprisen.

**Statusnote 2026-10-29 (trin 30.4, kampagner implementeret, testet automatisk):** pkt. 9 er implementeret med disse præciseringer:
- **Tidspunkt:** "aktiv ved snapshottet" betyder, at kampagnen kørte på ordrelinjens snapshot-tidspunkt (købet). Kuponkoderne og linjens subtotal læses, når linjen registreres i ledgeren, under ordrens lås. Er ordrens kupondata ukendt, mens en kampagne kunne dække en designer-linje, fejler synkroniseringen og skriver intet (aldrig "ingen kupon").
- **Tilbudspris:** linjens subtotal før kuponer inkl. moms er mindst ét butikstrin under antal × listepris. Kun virksomheden sætter tilbudspriser eller ændrer en linjes pris, så begge er virksomhedens egen rabat.
- **Én afgørelse pr. ordrelinje:** kampagnen gemmes ved linjens første designer-række i `merchboard_sales_tax.campaign_id`, og alle senere rækker (refunderinger, tilbageførsler, korrektioner og senere cyklusser) bruger den gemte. En refundering tager derfor præcis det tilbage, salget gav, og en ændret kampagne ændrer aldrig en linje, der allerede er i ledgeren. Dækker flere kampagner, vinder den ældste (laveste id).
- **Kun virksomhedens koder:** en creators egen rabatkode (enhver registrering) afvises som kampagnekode. En kampagne, der dækker salg, kan ikke slettes, kun afsluttes.
- **Rettelse af 30.3:** WooCommerce-modulet opretter sine hooks (snapshot, rabatkode og synkronisering), før ProductDesigner-modulet registrerer `DesignerPriceSource` og `DesignerCampaignSource`. Kilderne slås derfor op, når de bruges (`ContainerDesignerSources`), så et designer-produkt aldrig prissættes efter andelsmodellen på grund af modulernes rækkefølge.

**Statusnote 2026-10-29 (trin 30.5, legacy-værn og writer implementeret, testet automatisk):** pkt. 7 er implementeret:
- **Markøren** er product meta `_merchboard_designer_token` med rækkens hemmelige `creation_token` og er tilføjet `ProtectedProductMeta::KEYS`, så alle generiske skriveveje (REST, CSV, quick edit, `update_post_meta()` m.fl.) afvises, og WooCommerce' duplikering kopierer den ikke. Kun `DesignerProductGuard` skriver den, med `ProtectedMetaWrite::for_designer()`.
- **Værnet** (`DesignerProductGuard::guard()`) giver kun et `GuardedProduct`, når en række i `merchboard_designer_products` peger på produktet, produktet har præcis én markør, og markøren er lig rækkens token. Ellers er produktet legacy. En række, hvis produkt mangler markøren, logges og repareres aldrig af værnet.
- **Oprettelse:** `WooCommerceDesignerWriter::create_draft()` opretter en skjult kladde af et variabelt produkt med token'et i den ubeskyttede `_merchboard_designer_pending`. Værnet gør derefter krav på den: rækken kobles først, derefter sættes markøren, og den ventende meta fjernes. Afbrydes det, finder næste kørsel den samme kladde, så der aldrig oprettes to produkter. Et produkt, der ikke er oprettet til rækken, kan ikke gøres krav på.
- **Writeren** er det eneste sted, der opretter WooCommerce-produkter og skriver priser. Den tager kun `GuardedProduct` for eksisterende produkter, skriver kun den almindelige pris på produktets egne varianter (en tilbudspris, som kun virksomheden sætter, bevares) og skriver intet, når butikken indtaster priser ekskl. moms.
- **Arkitekturtesten** (`LegacyGuardArchitectureTest`) fejler, hvis prissættere, prismeta-nøgler, `new WC_Product*`, `new GuardedProduct` eller markørens skrivning findes andre steder i `src/`, eller hvis writeren får en ny offentlig metode.
- **Kategoriafstemningen** rører ikke designer-produkter: de kobles med kilden `designer` (trin 30.10), som afstemningen behandler som en manuel kobling, og kladden har hverken kategori eller kobling, før den er markeret.

**Statusnote 2026-10-29 (trin 30.6, grundprodukter implementeret, testet automatisk):** pkt. 2 er implementeret med en formular i admin (PSD-import følger i 30.7):
- **Skabelonen** pr. side er fire PNG-lag (baggrund, farvemaske, skygge, highlight) i samme størrelse; mindst baggrund eller farvemaske kræves. Printområdet angives i skabelonens px, og printstørrelsen i hele mm ved 72–600 dpi (printfilen er mm × dpi / 25,4 px).
- **Version:** en ny grundpris eller en ændret skabelon/printområde hæver `version`; navn, beskrivelse, kategori, farver og størrelser gør ikke.
- **Status:** kladde → aktiv kræver mindst én farve, størrelse og side; et aktivt grundprodukt kan ikke gemmes ufuldstændigt. Et grundprodukt med designs slettes aldrig (pensionering i 30.11).
- **Filer:** `DesignerFiles` gemmer dem i `uploads/merchboard-designer/` (pkt. 5) med 25 MB og 8000 px som grænse. Afviste filer slettes straks, erstattede lag efter gem. Admin ser dem via et nonce-beskyttet admin-post-endpoint.
- **Farvenøgler** udledes af navnet; at omdøbe en farve giver en ny farve.

**Statusnote 2026-10-29 (trin 30.7, PSD-import implementeret, testet automatisk):** pkt. 2 og 4 er præciseret:
- **ag-psd** (MIT) er nu den første runtime-JS-afhængighed, ikke Fabric. Den er låst til version 31.0.3 (udgivet 2026-10-07; de nyere 32–34 kom inden for få dage og bruges ikke endnu) og bundles kun i admin-bundlen `build/base-products-admin.js` (285 KiB, kun på grundproduktets formular). Den tilføjer ingen fund i `npm audit`.
- **Importen** læser PSD'en i administratorens browser (den uploades aldrig; feltet har intet navn). Lagene `mb_background`, `mb_color`, `mb_shading` og `mb_highlight` findes overalt i lagtræet efter navn (uanset store/små bogstaver og skjult eller ej) og bliver PNG'er i dokumentets fulde størrelse med lagets opacitet; blend modes og effekter anvendes ikke. `mb_print_area` giver printområdet som boksen om lagets synlige pixels. Printstørrelsen i mm og dpi indtastes stadig.
- **Grænser** som serverens: 8 bit pr. kanal og højst 8000 × 8000 px; et lag må kun findes én gang, og `mb_background` eller `mb_color` skal findes. Formularen gemmes som før, så serveren validerer PNG-lagene som enhver anden upload.

**Statusnote 2026-10-29 (trin 30.8, designeren implementeret, testet automatisk):** pkt. 4 og 5 er præciseret:
- **Fabric 7.4.0** (MIT, udgivet 2026-05-18) er låst og indlæses lazy i en separat chunk (`build/663.js`, 276 KiB), kun når editoren åbner. Den bruger hverken workers eller `blob:`: billeder hentes med sessionen og vises som `data:`, så dashboardets CSP er uændret (`script-src 'self'` dækker chunken). Fabrics valgfrie Node-pakker (`canvas`, `jsdom`) bruges kun i udviklingsmiljøet og pakkes aldrig.
- **Design-dokumentet** er vores eget, ikke Fabrics JSON: `{ version: 1, sides: { <side>: [ objekt ] } }` med `text`, `image` og `rect`/`ellipse`/`triangle`, positioneret i printfilens pixels. Serveren gemmer kun det normaliserede dokument efter whitelisten (`DesignValidator`): talområder, `#rrggbb`, godkendte skrifttyper (ADR-067's liste, formålet udvidet til designeren), egne uploads og kliparts, højst 100 objekter pr. side og 256 KB.
- **Kladden** gemmer titel, beskrivelse, valgte farver og størrelser, fortjeneste (procent eller beløb, aldrig under 0) og den pris, den giver nu. Creatorens uploads har en kvote på 200 filer og 1 GB.
- **Editoren** viser skabelonen som lag: baggrund og farvemaske (farvet i den valgte produktfarve) under designet, skygge (multiply) og highlight (screen) over det. Printområdet vises stiplet, og designet klippes til det.

**Statusnote 2026-10-29 (trin 30.9, indsendelse implementeret, testet automatisk):** pkt. 3 og 5 er præciseret:
- **Filerne sendes én ad gangen**, så en request aldrig bliver stor (PHP's upload-grænser): først gemmes kladden, så renderer browseren en transparent PNG pr. brugt side (mindst ét synligt element) i sidens præcise printstørrelse (Fabric `StaticCanvas` med de samme objekter som editoren) og en JPEG-mockup pr. brugt side og valgt farve i skabelonens størrelse (2D-canvas: baggrund, farvet maske, printfilen på printområdet, skygge `multiply` og highlight `screen`). Til sidst indsendes kladden.
- **Serveren** kontrollerer hver fils type (som andre designer-filer), præcise pixelmål og plads (side og farve skal være i kladden) og gemmer dem i versionens `files` med et stempel (hash af design, farver og grundproduktets version). Indsendelse kræver et aktivt, uændret grundprodukt, et design der viser noget og præcis de filer, kladden kræver, med kladdens stempel. Prisen beregnes igen ud fra grundprisen nu.
- **Én ventende version pr. produkt** (`pending_key`). Creatoren kan trække den tilbage; den bliver `withdrawn`, og en ny kladde med samme indhold og filer fortsætter den. Et produkt, der aldrig er godkendt, kan stadig slettes (med filerne).
- **"Se som creator":** filer og indsendelse afvises af `ImpersonationGuard`; kladder kan stadig redigeres.
- **Notifikationer:** `merchboard_notification_types` er et nyt filter, hvor et modul lægger sine typer i en egen gruppe. Siden Notifikationer viser og gemmer kun katalogets grupper; designerens typer slås til og fra på Merch Dashboard → Designs (fanen Notifikationer). 30.9 har kvitteringen til creatoren og "nyt produkt"/"ændring" til admin. **Mockup-fejl til admin** kommer først med Printful/Gelato (30.12–30.13), fordi egne skabeloner renderes i creatorens browser, og en fejl dér vises straks for creatoren.
- **Grundprodukter:** en side må højst give en printfil på 8000 × 8000 px (samme grænse som andre designer-filer).
- **Printfiler og mockups** følger versionen; de slettes med en kladde eller en slettet creators produkter, der aldrig kom i butikken. Godkendelse og anvendelse kommer i 30.10.

**Statusnote 2026-10-29 (trin 30.10, godkendelse og anvendelse implementeret, testet automatisk; ikke afprøvet med WooCommerce):** pkt. 3, 5 og 6 er præciseret:
- **Godkendelse** (`DesignerReview`, `merchboard_manage_designer`): prisen beregnes igen og fryses på versionen, og grundproduktet skal være uændret siden indsendelsen (ellers afvises med en note, så creatoren sender igen). Versionen køes til `merchboard_designer_apply` (Action Scheduler; uden kø ved requestens slutning). **Afvisning** kræver en note (højst 2000 tegn); en ny kladde med samme indhold og filer fortsætter den. **Prøv igen** køer en fejlet version igen.
- **Pipelinen** (`DesignerApply`, en navngiven lås pr. version) har trinene `product` (kladden bag værnet), `link` (kobling med den nye kilde `designer`, før produktet får en kategori), `media` (mockups kopieres til mediebiblioteket én gang hver; vedhæftningen bærer `_merchboard_designer_mockup` = version:plads), `content` og `live`. Hvert trin kan gentages; en afbrudt kørsel fortsætter, uden nyt produkt og uden dobbelte billeder. En fejl gemmer trin og årsag, og admin får én notifikation pr. version, trin og årsag.
- **Indholdet** (`WooCommerceDesignerWriter::set_content()`, nu med `unpublish()`; arkitekturtesten kender begge): titel, beskrivelse, kategori (creatorens første kategori, ellers grundproduktets), billeder (første farves sider først), lokale attributter farve og størrelse, hvis navne vælges ved første skrivning og gemmes på produktet (`_merchboard_designer_attributes`), én udgivet variant pr. kombination med farvens billede og prisen. Varianter, der ikke længere tilbydes, bliver private og slettes aldrig. Første godkendelse udgiver produktet; en ændring beholder produktets status.
- **Koblingen** (`ProductCreatorLink::apply_designer_link()`, `ProtectedMetaWrite::for_designer_link()`): systemarbejde uden bruger, auditeret som system. Den erstatter en kategori-kobling, men aldrig en manuel kobling til en anden creator. Kategoriafstemningen behandler `designer` som manuel og ændrer den aldrig.
- **Levende version:** den forrige godkendte version bliver `superseded` og beholder sine filer (ordrer peger på dem). En ændring af et produkt i butikken starter som en ny kladde uden den levende versions filer (`POST /me/designer/products/{id}/change`).
- **Ordren:** en ordrelinje af et designer-produkt gemmer den levende version (`_merchboard_designer_version`) ved checkout; admin henter printfilen af netop den solgte version på ordren og på produktet (`DesignerVersionFiles`, nonce pr. version og plads).
- **Slettet creator:** creatorens designer-produkter i butikken bliver kladder igen (`unpublish()`) og bevares.
- **Notifikationer (30.10):** til creatoren "godkendt og i butikken", "ændring godkendt" og "afvist med note"; til admin "kunne ikke lægges i butikken" med årsagen.

**Statusnote 2026-10-29 (trin 30.11, ny grundpris og pensionering implementeret, testet automatisk; ikke afprøvet med WooCommerce):** pkt. 2, 8 og 10 er præciseret (projektejeren bad om implementering med de anbefalede valg):
- **Afregningen følger butikkens pris:** migration 37 (schema-version 37) giver `merchboard_designer_products` kolonnerne `shop_price` og `shop_base_price` (den pris, writeren sidst skrev, og grundprisen bag den). `DesignerPrices` bruger `shop_base_price` (grundprisen nu, før en version er lagt i butikken). Et salg mellem en ny grundpris og genprisningen afregnes derfor efter den pris, kunden så, og hverken virksomhed eller creator får en forkert fordeling.
- **Version:** kun en ændret skabelon eller et ændret printområde hæver grundproduktets `version` (designs skal gemmes og sendes igen). En ny grundpris gør det ikke længere, så ventende designs ikke bliver forældede.
- **Genprisning** (`DesignerRepricing`): efter commit (`merchboard_designer_base_price_changed`) køes ét job `merchboard_designer_reprice` pr. produkt i butikken under en lås pr. produkt. Prisen = grundprisen nu + den levende versions procent eller beløb (afrundet som pkt. 8); kun en ændret pris skrives (writerens `set_prices()` på værnets bevis), gemmes, auditeres (system) og notificeres creatoren ("ny pris" med før/efter). En fejl prøves igen to gange efter 10 minutter og meldes så til admin.
- **Anvendelse:** pipelinen (30.10) beregner nu prisen ud fra grundprisen, når versionen lægges i butikken (ikke prisen fra godkendelsen), gemmer butikkens pris og genpriser produktet, hvis grundprisen ændrede sig under kørslen.
- **Pensionering** (`BaseProductService::retire()`, med bekræftelse, endelig): et pensioneret grundprodukt kan ikke ændres eller aktiveres igen. Efter commit (`merchboard_designer_base_retired`) afvises ventende designs med en note, og ét job `merchboard_designer_retire` pr. produkt med et WooCommerce-produkt gør det til en kladde (writerens `unpublish()`), markerer rækken `retired`, auditerer og giver creatoren "taget ud af butikken" (vigtig: kan ikke fravælges). Godkendelse, anvendelse, genprisning og "Lav en ændring" afvises for et pensioneret grundprodukt.

**Statusnote 2026-10-29 (trin 30.15, review; projektejerens valg samme dag):** pkt. 8 er ændret:
- **Refundering (ændrer 30.3):** en refundering eller tilbageførsel uden for en kampagne tager linjens fortjeneste tilbage i forhold til den refunderede andel af det betalte (`DesignerRowAmounts::refund()`, ud fra linjens tidligere rækker). En fuldt refunderet linje ender derfor altid på 0 for creatoren, også når den refunderes i dele eller kun som beløb. Før kunne en refundering kun af et beløb lade creatoren beholde fortjenesten.
- **Salg uden moms:** sælges en linje uden moms (momsfritaget kunde, eksport), mens butikkens priser er inkl. moms, sammenlignes betalingen med grundpris og fortjeneste uden moms (butikkens momssats for produktets momsklasse; grundprisen afrundes op). Et eksportsalg til fuld pris giver creatoren fortjenesten uden moms, og linjen tæller aldrig som "tilbudspris" i en kampagne.
- **Kampagne:** fortjenesten er højst antal × fortjeneste pr. stk., også når der er betalt over listeprisen (en pris, der er ændret imens).
- **PHP = SQL:** `RealizedProfit`/`RealizedPayout` returnerer de gemte beløb for en designer-række, så PHP og SQL-summerne altid er ens, også når en refundering afhænger af linjens tidligere rækker.

Pkt. 2, 6 og 10 er præciseret (fejl fundet i reviewet, rettet uden ændret adfærd):
- **Én lås pr. produkt:** anvendelse, genprisning og pensionering deler låsen `merchboard_designer_product_<id>`. Er produktet optaget, køes anvendelsen og genprisningen igen efter 30 sekunder i stedet for at blive tabt. En fejlet pensionering prøves igen efter 5 minutter, højst 5 gange.
- **Publicering:** et nyt produkt publiceres først i et eget trin (`publish`, ny writer-metode `publish()`), når versionen er live, og butikkens pris og grundpris er gemt til afregningen. Der kan derfor ikke sælges et designer-produkt, hvis fortjeneste er ukendt. Grundprodukt og creator tjekkes igen under låsen, før versionen går live; et produkt, der er pensioneret imens, forbliver pensioneret.
- **Rækkefølge:** når en version går live, lægges kun ældre godkendte versioner til side. En godkendt version, som en nyere levende version har overhalet, anvendes aldrig, men lægges til side.
- **Fastlåst anvendelse:** en version, der har stået som "running" i over 10 minutter (jobbet døde, fx ved en fatal fejl), kan prøves igen under Designs.
- **Grundproduktets version:** også en omdøbt eller fjernet farve eller størrelse hæver `version` (projektejerens valg 2026-10-29), så ventende designs skal gemmes og sendes igen. En ny farve eller størrelse gør ikke.
- **Mockups fra Printful og Gelato (ADR-081, ADR-082):** et mockup-job hænger aldrig fast i `running`. Afviser køen jobbet, bliver mockups `failed` med det samme. En optaget version polles igen, og en ventende version uden grundprodukt eller leverandør fejler. Er ingen opgave rørt i 30 minutter (jobbet døde), kan designet godkendes med creatorens mockups. Mockups, der allerede er hentet, slettes, når en senere download fejler. Gelatos billeder tages kun, når produktets status er `active`. Leverandørens filer er begrænset af `DesignerFiles::MAX_BYTES` og ikke af sitets upload-grænse, og Printfuls skabelonbillede tjekkes for pixelstørrelse, før det afkodes. I Settings gemmes nøglerne før kontakterne, så en afvist nøgle ikke ændrer noget.
- **Creator-siden (ADR-007):**
  - Et produkt, der blev afvist, før det nogensinde blev godkendt, kan slettes.
  - Sletningen låser versionerne først, så en samtidig indsendelse eller fil ikke kan smutte imellem.
  - Upload-kvoten tjekkes under en lås pr. creator, så samtidige uploads ikke kan komme over den.
  - Et skabelonlag kan kun hentes for et aktivt grundprodukt eller et, creatoren selv har et design på.
  - "Se som creator" må fortsat uploade og slette billeder i creatorens bibliotek (projektejerens valg 2026-10-29); det auditeres med administratoren som aktør.
- **Ordrelinjens version (runtime-test 30.15 på Local):** versionen gemmes nu også på en ordrelinje, der oprettes uden for checkout (en ordre, admin opretter, eller REST-API'et; `woocommerce_new_order_item`), så printfilen altid kan hentes på ordren.

**Statusnote 2026-11-22 (ADR-121, fase 56):** kliparts kan begrænses til udvalgte grundprodukter og have farvedele. En klipart fjernes fremover i stedet for at slettes, så design, der bruger den, beholder den.

## Context
I dag laver virksomheden designs og produkter for hver creator manuelt. Projektejeren vil automatisere det: creators designer selv deres produkter i dashboardet, og en administrator godkender dem.

**Krav (2026-10-28):**
- En fuld produktdesigner med produkt, skabeloner, kliparts, upload, tekst, former, lag, fortryd/gentag, sider og zoom.
- Ét design gælder for alle farver, og der kan vælges sider.
- PSD-mockups kan importeres.
- Printful og Gelato kan bruges som produktkilder (ADR-081/082).
- Alle nye produkter og alle ændringer godkendes af admin.
- Kundens pris er grundpris plus creatorens fortjeneste.
- Legacy-produkter må aldrig berøres.

**Projektejerens valg (2026-10-28):**
- **Designer:** vores egen i dashboardet.
- **Printful/Gelato:** kun katalog og mockups, ikke produktion af ordrer.
- **Pris:** grundpris + fortjeneste. Fortjenesten er i procent af grundprisen eller et fast beløb, begge inkl. moms og uden grænser. Grundprisen er én pr. grundprodukt.
- **Ny grundpris:** priserne på eksisterende designer-produkter følger med.
- **Filer:** PSD-import med navngivne lag og én printfil pr. side.
- **Grundprisen er sikret:** virksomheden får altid grundprisen, undtagen i kampagner, som admin opretter. Uden for kampagner tages en rabat fra creatorens fortjeneste (aldrig under 0). I en kampagne deles rabatten forholdsmæssigt.

Dagens model (ADR-049) er en andel af den betalte pris. En rabat rammer altså virksomhed og creator forholdsmæssigt, og pluginet skriver aldrig priser.

## Decision
1. **Modul og adgang:**
   - Nyt modul `ProductDesigner`. Det indlæses kun sammen med WooCommerce.
   - Ny capability `merchboard_manage_designer` til grundprodukter, kampagner og godkendelse.
   - Creators bruger kun `/me/designer/…`, og creatoren afgøres af `CreatorContext` (ADR-007).
   - Under "Se som creator" (ADR-075) kan admin se og redigere kladder, men ikke indsende.
2. **Grundprodukter:**
   - Admin opretter grundprodukter med kilde (egen, Printful eller Gelato), farver, størrelser, grundpris inkl. moms og sider.
   - Hver side har en mockup-skabelon: lag og printområde i px, mm og dpi.
   - PSD-filer læses i admins browser med et MIT-licenseret bibliotek (ag-psd), så PSD'en aldrig uploades. Lagkonventionen er `mb_background`, `mb_color`, `mb_shading`, `mb_highlight` og `mb_print_area`.
3. **Designs og godkendelse (samme model som ADR-077):**
   - Et designer-produkt har versioner: kladde → ventende → godkendt/afvist/trukket tilbage → erstattet. Der er højst én ventende ændring pr. produkt.
   - Den godkendte version sælges uændret, indtil en ændring er godkendt og anvendt.
   - Afvisning sker med en note til creatoren.
   - Alt auditeres.
   - Notifikationerne hører til designeren (projektejerens valg 2026-10-28):
     - typerne defineres i ProductDesigner-modulet og registreres via et filter i ADR-079's katalog;
     - til/fra, eksempel og testmail ligger på designerens admin-side, ikke på siden Notifikationer;
     - afsendelse, mailskabelon, klokke, kø og creatorens e-mailvalg genbruges fra ADR-079.
4. **Designeren:**
   - Bygget i React med Fabric.js (MIT), version 7.2 eller nyere. Ældre versioner har en sårbarhed i SVG-eksporten, og vi eksporterer kun PNG.
   - Fabric er den første runtime-JS-afhængighed. Den bundles, indlæses lazy i designer-sektionen og bruger ingen CDN. ADR-004 gælder kun PHP-afhængigheder.
   - Skrifttyper er de godkendte Google Fonts (ADR-067; formålet udvides til designeren).
   - Creatorens uploads må være jpg, png eller webp, ikke SVG.
   - Dashboardets CSP ændres ikke. Previews vises som `data:` (lektien fra 1.3.1). Kræver Fabric `blob:` eller workers, skal det besluttes med en statusnote.
5. **Rendering og filer:**
   - Ved indsendelse renderer creatorens browser én transparent print-PNG pr. side i skabelonens opløsning (fx 300 dpi) og mockups pr. side × farve.
   - Serveren validerer type, præcise pixelmål, bytes, kvote og design-JSON: kun tilladte objekter, egne filer og godkendte skrifttyper.
   - Admin godkender de faktiske filer.
   - Filerne ligger privat i `uploads/merchboard-designer/` som i ADR-077: tilfældige navne, `.htaccess` deny og nginx-regel.
   - Mockups bliver produktbilleder i mediebiblioteket. Printfiler forbliver private og hentes af admin på produktet og ordren.
6. **Designer-produkter i WooCommerce (undtagelse fra ADR-049 pkt. 1):**
   - Ved godkendelse opretter eller opdaterer pluginet et variabelt produkt: farve × størrelse som lokale attributter og prisen grundpris + fortjeneste på alle varianter.
   - Produktet får creatorens kategori (ellers grundproduktets standard) og kobles via `ProductCreatorLink` med kilden `designer`.
   - Hvert trin er idempotent og kan genoptages via Action Scheduler. Der bruges ingen rollback omkring WooCommerce-gem (hændelsen 2026-10-26).
   - Udgåede varianter sættes til private og slettes aldrig.
   - Butikken skal indtaste priser inkl. moms; ellers anvendes intet.
   - Ordrelinjen gemmer designversionens id.
7. **Legacy-værn:**
   - Pluginet skriver kun priser og produktdata på designer-produkter.
   - Et produkt er et designer-produkt, når alle tre ting gælder:
     - det har en række i designer-tabellen;
     - det har en markør-meta i `ProtectedProductMeta::KEYS`, der kun skrives via `ProtectedMetaWrite::for_designer()` (ADR-034/035);
     - token'et passer.
   - Kun `WooCommerceDesignerWriter` skriver priser, og kun på et produkt, som værnet har godkendt (`GuardedProduct`). En arkitekturtest sikrer det.
   - Kategoriafstemningen springer designer-produkter over.
   - Alle andre produkter er legacy og behandles præcis som i dag.
8. **Afregning med sikret grundpris:**
   - **Snapshot:** ved salget gemmes en ny status `designer` med grundpris, fortjeneste og listepris pr. stk. (inkl. moms), kampagnens id og momsstatus. De ubrugte kolonner fra ADR-047 genbruges, og snapshottet ændres aldrig bagefter.
   - **Fortjeneste pr. række**, hvor betalt pr. stk. = (net + moms) / antal:
     - uden kampagne: antal × min(fortjeneste, max(0, betalt pr. stk. − grundpris));
     - i kampagne: (net + moms) × fortjeneste / listepris;
     - refunderinger og tilbageførsler bruger samme formel med fortegn.
   - **Udbetaling** som ADR-064: momsregistreret får fortjenesten; ikke-registreret får fortjeneste × net / (net + moms).
   - **Fælles beregninger:** PHP (`RealizedProfit`/`RealizedPayout`) og SQL (`LedgerCreatorProfits`/`LedgerCreatorPayouts`) giver samme resultat (ADR-050).
   - **Afregningsbilag** gemmer beløbene pr. række; andelen er tom for designer-rækker.
   - **Rabatkoden (ADR-078):** rabat pr. stk. = fortjenesten. Ordren udelukkes fortsat for creatoren (ADR-068).
   - **Legacy-salg** regnes som i dag.
   - **Kun virksomheden kan bringe sig under grundprisen** (projektejerens regel 2026-10-28). Intet, som creatoren styrer, må føre til det:
     - fortjenesten kan ikke være negativ, og en procent eller et beløb under 0 afvises på serveren;
     - kundens pris afrundes aldrig under grundpris + fortjeneste;
     - creatorens egen rabatkode giver højst fortjenesten pr. stk. i rabat, også efter afrunding;
     - creatoren kan ikke sætte tilbudspriser eller oprette kuponer eller kampagner.
     - Kun rabatter, som virksomheden selv giver (dens kuponer, tilbudspriser og kampagner), kan give virksomheden mindre end grundprisen.
     - Reglen er låst af tests.
9. **Kampagner:**
   - Admin opretter kampagner med navn, start, slut, kuponkoder og "omfatter tilbudspriser".
   - En ordrelinje er i kampagne, når en aktiv kampagne ved snapshottet omfatter en af ordrens kuponer eller linjens tilbudspris.
   - Kampagner ændrer aldrig afregnede rækker.
10. **Ny grundpris:**
    - Ved hver ny grundpris genberegner et job pr. levende produkt prisen. Creatorens procent eller beløb bevares, og kun priserne skrives (via writeren).
    - Der skrives audit, og creatoren får en notifikation.
    - Solgte ordrer bevarer deres snapshot.

## Alternatives considered
- **Et tredjepartsplugin som designer** (fx Fancy Product Designer). Fravalgt af projektejeren: godkendelse og legacy-værn kan ikke sikres.
- **Fortjeneste som andel af prisen (genbrug af ADR-049).** Først valgt, men opgivet: virksomheden ville bære en del af alle rabatter. Det strider mod kravet om sikret grundpris.
- **Server-rendering (GD/Imagick).** Fravalgt: tekst og effekter ville ikke svare til lærredet, og admin godkender alligevel de faktiske filer.

## Reason
Creators kan selv lave produkter, mens admin styrer kvaliteten. Virksomhedens grundpris er sikret. Legacy og den eksisterende afregning ændres ikke.

## Security
- Creatorens data og filer er `/me`-scoped.
- Filerne er private og valideres på serveren.
- SVG er ikke tilladt.
- Skrifttyper og filer i designet er whitelistet.
- Legacy-værnet har fire lag, og der er arkitekturtest.
- Indsendelse er blokeret under "Se som creator".
- Printfiler forlader kun det private lager via en kortlivet signeret URL til Printful (ADR-081).

## Migration/data implications
- Migration 35: tabeller for grundprodukter, designer-produkter, versioner, filer, leverandør-tasks og kampagner.
- Alle tabeller kommer i `Tables::all()`.
- Opt-in-afinstallation sletter tabeller og filer; creator-oprydningen gælder også.
- Designer-produkter i WooCommerce og mediebiblioteket bevares ved afinstallation (de er butikkens produkter).
- En slettet creators designer-produkter afpubliceres og bevares af hensyn til ordrehistorikken.

## Consequences
- Pluginet ejer prisen på designer-produkter. Admin skal ikke rette dem direkte i WooCommerce, fordi writeren overskriver dem ved næste anvendelse eller genprisning.
- Afregningen har to modeller: andel for legacy og sikret grundpris for designer.
- Kopper vises fladt med skygger fra PSD'en; perspektiv og kurve kommer senere.

**Statusnote 2026-12-01 (fase 64, version 2.9.0):** et ventende design, hvis mockups fra en printudbyder er fejlet, har knappen "Lav mockups igen" under Forslag (`merchboard_manage_designer`, nonce pr. version). Versionens udbyderopgaver slettes, `mockup_state` starter forfra, og udbyderne starter som ved indsendelse (handlingen `merchboard_designer_mockups_restart`). Det afvises, mens en opgave stadig arbejder (rørt inden for 30 minutter). Audit `designer_mockups_restarted`. Creatorens egne mockups bruges, til de nye er klar. En ny fejl giver ikke en ny notifikation (samme dedupe-nøgle); siden viser tilstanden. Under "Se som creator" må admin nu indsende i creatorens navn (ADR-075, statusnote 2026-12-01).

## Related
ADR-049, ADR-050, ADR-062, ADR-064, ADR-067, ADR-068, ADR-077, ADR-078, ADR-079, ADR-081, ADR-082. Se [features/product-designer.md](features/product-designer.md).

# ADR-081: Printful som produktkatalog og mockup-generator

## Date
2026-10-28

## Status
Accepteret (fase 30, trin 30.1). Projektejeren har godkendt Printful 2026-10-28, kun til katalog og mockups (ADR-016).

**Statusnote 2026-11-02:** et produkt, hvor printmålet følger størrelsen, bliver ét grundprodukt med sider pr. gruppe af størrelser i stedet for ét grundprodukt pr. gruppe (projektejerens valg). Mockups laves med én opgave pr. gruppe på en variant i gruppens størrelse. Et printfelt, der ved Printfuls dpi bliver over 8.000 px, får en lavere dpi i stedet for at blive udeladt. Størrelser i tommer omregnes til hele cm ved import, medmindre tommer vælges.

**Statusnote 2026-10-29 (trin 30.12, implementeret og testet automatisk med falsk HTTP; ikke afprøvet mod Printful):** pkt. 1–6 er implementeret med disse præciseringer:
- **Endpoints** som pkt. 1 (`PrintfulApi`): `GET /products/{id}`, `GET /mockup-generator/printfiles/{id}`, `GET /mockup-generator/templates/{id}`, `POST /mockup-generator/create-task/{id}`, `GET /mockup-generator/task?task_key=…` og download af filer, Printful returnerer (kun https; `wp_safe_remote_*` afviser private adresser). `GET /products` (listen) bruges ikke: admin indtaster produkt-id'et. Svarformerne er tjekket mod Printfuls dokumentation 2026-10-29. Mockuppen læses fra `mockup_url` og ellers fra `extra[0].url`.
- **Token** (`PrintfulToken`): sodium med nøgledomænet `designer-printful` (ChatCipher), option `merchboard_designer_printful_token` uden autoload; auditeres kun som "sat"/"fjernet". Feltet ligger under Settings → Produktdesigner med opsætningsvejledningen.
- **Katalogimport** (`PrintfulCatalog`, Grundprodukter → "Importér fra Printful"): produkt-id + grundpris giver en kladde med kilden `printful`, farver (navn og farvekode) og størrelser fra varianterne og én side pr. placering i første variants layout-skabeloner: skabelonbilledet som baggrundslag (konverteres til PNG), skabelonens printområde (skaleret til billedet) og printfilens størrelse i mm ved dens dpi (72–600). Sidens nøgle og Printfuls placering gemmes i `provider_template`.
- **Mockups** (`PrintfulMockups`, job `merchboard_designer_printful`, lås pr. version): efter indsendelse (`merchboard_designer_submitted`) én task pr. brugt side med én variant pr. valgt farve (første valgte størrelse), formatet jpg og printfilen som signeret URL (`SignedPrintFiles`: `GET /merchboard/v1/designer-print/{version}/{side}`, HMAC med eget domæne, højst 1 time, kun ventende eller godkendte versioner, `no-store`). Tasken polles hvert 15. sekund (højst 40 gange). Resultatet hentes, valideres som en upload og erstatter browserens mockups. Imens er `mockup_state` `running`, og versionen kan ikke godkendes. Ved fejl beholdes browserens mockups, `mockup_state` bliver `failed`, og admin får "mockups kunne ikke laves" (den notifikation, ROADMAP satte i 30.9). Ved 429 ventes `Retry-After`.
- **Kill switch:** slået fra eller uden token sendes intet til Printful; designet bruger browserens mockups.

**Statusnote 2026-10-30 (review 30.15, katalogimport; eksperimentel, testet automatisk med falsk HTTP; ikke afprøvet mod Printful):** projektejeren testede trin 30.12 på devpage 2026-10-29. Layout-skabelonernes billeder er skabelongrafik med markeringer og ikke produktfotos, og importen skulle tage rene katalogprodukter, valgt direkte i formularen. Projektejeren har godkendt planen 2026-10-29. Ændringerne er:
- **Endpoints:** `GET /products` (katalogsøgningen, nu i brug) og **nyt** `GET /categories` (søgning pr. kategori, kun læsning, intet scope; godkendt af projektejeren 2026-10-29 som en del af planen). `GET /mockup-generator/templates/{id}` bruges ikke længere. Et afvist kald gemmer kaldet og Printfuls egen besked (`error.message`) som ren tekst, aldrig token'en.
- **Import** (`CatalogImport` + `PrintfulCatalog`): admin søger (ord og kategori, listen caches 1 time) og vælger produktet, farver, størrelser og placeringer. Kladden oprettes straks. Jobbet `merchboard_designer_import` laver to tasks i mockup-generatoren med vores statiske filer (`assets/designer/blank.png` og `marker-<n>.png`): alle farver tomme og første farve med en markør pr. placering. `ImageProbe` (GD) måler printområdet som afgrænsningsboksen for markørens farvetone, og hvert farves rene foto bliver sidens baggrund pr. farve. Variant pr. farve og størrelse gemmes og bruges til mockups.
- **Fejl:** `import_state` `failed` med årsag, kald og besked, "Prøv igen" og admin-notifikationen `admin_designer_import_failed`. "Vis leverandørens svar" viser `GET /products/{id}` og printfiles uden token.

**Statusnote 2026-10-31 (eksperimentel, afprøvet mod Printful fra Local; se rapporten for hvad der ikke er):** projektejeren har godkendt, at v2 (beta) bruges med v1 som reserve, at importen starter med EU, og at all-over-produkter designes fladt:
- **Nye kald, kun læsning:** `GET /v2/catalog-products`, `/v2/catalog-categories` og pr. produkt `/v2/catalog-products/{id}`, `/catalog-variants`, `/availability`, `/mockup-styles`, `/mockup-templates`. **Mockups:** `POST /v2/mockup-tasks` og `GET /v2/mockup-tasks`. Ingen ordrer, og v1-kaldene består.
- **EU:** listen bruger `selling_region_name=europe` og `destination_country=DK` (329 af 574 produkter 2026-10-31), og der tilbydes kun varianter "in stock" i Europa. Et produkt uden sådan en variant afvises. "Europe" er Printfuls salgsregion; dokumentationen lover ikke produktion i EU.
- **Reserve:** fejler et v2-kald af andre grunde end 429, bruges v1. Listen er så ufiltreret, admin får besked, og resultatet caches kun 5 minutter. Kun v1 giver `availability_status` pr. variant. `availability_regions` og `origin_country` kan ikke bruges: Gildan 18000 siger kun USA, selvom 118 varianter findes i EU, og `origin_country` er det rå produkts oprindelse.
- **Grundproduktets markør-kørsler bliver på v1.** v2 afviser en fil, hvis form afviger mere end 2 % fra positionen (rigtigt svar), og markøren skal fylde hele printområdet. Designs bruger v2, for printfilen har sidens form.
- **Flade sider (all-over, teknik `cut-sew` og `sublimation`):** der er intet foto at måle på, så creatoren designer på syemønsteret fra `mockup-templates` (rollen `template`). `BaseView.flat` (JSON, ingen skema-ændring) tegner mønsteret med normal blanding, fordi det har et slør uden for delen. Printfilen er JPEG på hvid, fordi en PNG af et foto på 4200 × 5400 px kan ramme grænsen på 26 MB. `stitch_color` er påkrævet (rigtigt svar) og sættes til hvid.
- **Én mockup-opgave med alle brugte dele,** så produktet vises samlet. Hver side knyttes ved import til en mockup-stil (Front, Back, Left, Right), og sæsonstile (fx Halloween) fravælges. v2 navngiver alle fotos efter første placering, så billederne fordeles efter `style_id`. En side uden stil beholder browserens flade billede.
- **Printmål, der følger størrelsen** (fx puder): admin vælger én gruppe størrelser pr. grundprodukt. To områder på samme placering (mulepose): `simple` bruges.
- **Forhåndsvisning (samme dag):** projektejeren vil se det færdige produkt før godkendelse. `POST` og `GET /me/designer/products/{id}/preview` laver en v2-opgave af kladden i første farve. En signeret URL (pkt. 4) kan derfor nu også hente en kladdes printfil. Billederne vises som `data:`-adresser og gemmes ikke. Kun Printful, for Gelato efterlader et produkt pr. kørsel.
- **Valgte fotos (samme dag):** projektejeren vil vælge, hvilke mockups Printful laver, når grundproduktet oprettes. En mockup-stil hører til produktet og ikke til en side (118 stile på Bella 3001, 42 på all-over-trøjen 257), så valget er én liste pr. grundprodukt, højst 8, og alle stile laves i én opgave. Printfuls svar kan indeholde stile, ingen har valgt (11 billeder for 8 stile), og de bruges ikke. Står intet krydset af, bruges standardvalget. En farve med valgte fotos viser kun dem i butikken. Eksisterende grundprodukter uden valg arbejder som før.
- **Rækkefølge (samme dag, projektejerens valg):** creatoren bestemmer kun farvernes rækkefølge. Produktbilledernes rækkefølge er virksomhedens: admin sætter den på grundproduktet og kan ændre den løbende. En ændring gælder designs, der sendes bagefter, mens designs, der allerede er sendt, beholder deres.
- **Syninger (samme dag):** projektejeren vil lade creatoren vælge syningsfarve på all-over-produkter. Blandt 142 all-over-produkter i EU-kataloget tilbyder 87 hvid og sort, 12 sort og klar, 3 alle tre og 40 ingen. Tidligere blev hvid altid sendt, hvilket ikke findes på de 12. Nu bruges produktets egne værdier. Valget ligger i designet som `stitch`, som trådvalget gør, og vises for admin, fordi produktionen er manuel.
- **Mockup-PSD (samme dag, eksperimentel):** projektejeren har kopper med en design-PNG og en PSD, hvor smart objects bøjer designet rundt om koppen. PSD'en uploades stadig aldrig. Importen samler lagene i ét billede, så en side stadig kun er ét upload, og gemmer bøjningen som tal. Creatorens browser tegner mockuppen med ren beregning i JavaScript, så samme kode kan afprøves mod Photoshops billede. På projektejerens PSD ramte bøjningen Photoshops omrids inden for 0,3-0,8 px i gennemsnit, og lys og skygge afveg 5 af 255. Mockups fylder højst 2000 px, fordi en butik ikke har brug for mere. Ingen ny tjeneste og ingen migration.
- **Pris pr. størrelse (samme dag, projektejerens valg):** et grundprodukt kan have en grundpris pr. størrelse bag et flueben. Procent-fortjeneste regnes af størrelsens pris, et fast beløb er ens, og ekstra designområder koster det samme. Butikkens grundpris pr. størrelse gemmes på produktet, så et salg afregnes til den pris, kunden så, også før en ny pris har nået butikken. En linje uden kendt størrelse får den højeste grundpris, så virksomheden aldrig får mindre end sat. Uden fluebenet er alt som før.
- **Ingen leverandør nævnes udadtil (samme dag, projektejerens regel):** creators og kunder må aldrig se, hvilke platforme virksomheden bruger. Dashboardet nævner ingen leverandør (`NoProviderNamesTest` fejler, hvis det sker), billeder vises fra egne filer eller som `data:`, og sætninger i en katalogtekst, der nævner en leverandør, tages fra ved import. Admin-sider må gerne nævne dem.
- **Tekster:** `GET /mockup-generator/templates/{id}` er igen i brug til all-over-mønstre, fordi kun den giver "Safe Print Area" og "Folding line". Teksten er i billedet og på engelsk på alle sprog.
- **Fravalgt indtil videre:** `knitwear`, fordi garnfarver kræver sin egen løsning. All-over-import kræver v2 og fejler tydeligt, hvis v2 er nede; mockups af eksisterende all-over-produkter kan falde tilbage til v1.

## Context
Admin vil kunne tilbyde produkter fra Printfuls katalog. Designet laves i vores designer (ADR-080), og de færdige mockups kommer fra Printfuls mockup-generator. Ordrer produceres fortsat manuelt.

## Decision
1. **Godkendte endpoints** (`https://api.printful.com`):
   - `GET /products`, `GET /products/{id}` og `GET /products/variant/{id}`;
   - `GET /mockup-generator/printfiles/{id}` og `GET /mockup-generator/templates/{id}`;
   - `POST /mockup-generator/create-task/{id}` og `GET /mockup-generator/task?task_key=…`;
   - download af mockup-resultater fra den CDN-vært, Printful returnerer.
   - Ethvert andet endpoint (fx ordrer) kræver en ny ADR.
2. **Kald:**
   - `Authorization: Bearer` med en privat token.
   - `wp_safe_remote_*` med 15 s timeout og ingen redirects.
   - Respekt for 120 kald/min og 2–10 mockup-tasks/min: ved 429 ventes `Retry-After`, og task-oprettelse sættes i kø.
   - Ingen SDK (ADR-004), og HTTP kan injiceres i tests.
3. **Token:** krypteres med sodium (eget nøgledomæne, som ChatCipher) i en option uden autoload. Den vises aldrig igen og kommer aldrig i logs eller audit.
4. **Data, der sendes:** produkt- og variant-id'er, placering og printfilens URL.
   - Ingen kundedata og ingen creatordata ud over designet.
   - Printfilen sendes som en kortlivet signeret URL: HMAC med eget domæne, 1 time, kun printfiler fra ventende eller godkendte versioner, `no-store`. Printful kræver en offentlig URL.
5. **Mockups:** én task pr. side ved indsendelse, i Action Scheduler.
   - Opgaven polles med begrænsede forsøg.
   - Resultaterne hentes, valideres og gemmes som versionens mockups.
   - Godkendelse kræver, at mockups er klar.
6. **Kill switch:** Printful kan slås fra i Settings. Så oprettes ingen tasks, og der importeres intet.
7. **Personoplysninger:** ingen. Designet kan indeholde creatorens billeder; det er creatorens ansvar (godkendes af admin).

## Alternatives considered
- **Printfuls File Library** (`POST /files`). Den kræver også en offentlig URL og gemmer filen permanent hos Printful. Fravalgt.
- **Printfuls egen designer.** Fravalgt, så designoplevelsen er ens på tværs af grundprodukter.

## Reason
Professionelle mockups til Printful-produkter, mens designet forbliver vores eget.

## Security
- Token krypteret.
- Kun de godkendte endpoints, uden redirects.
- Signerede URL'er udløber efter 1 time og giver kun adgang til printfiler.
- Resultatfiler valideres som uploads.

## Migration/data implications
- Option med krypteret token.
- Tabellen for leverandør-tasks (migration 35).
- Afinstallation sletter begge.

## Consequences
- Runtime-test kræver en offentlig URL, fx devpage (projektejeren). Local kan ikke nås af Printful.
- Automatisk produktion hos Printful kræver en ny ADR.

## Related
ADR-016, ADR-080, ADR-082.

# ADR-082: Gelato som produktkatalog og mockups via Gelato-skabeloner

## Date
2026-10-28

## Status
Accepteret (fase 30, trin 30.1). Projektejeren har godkendt Gelato 2026-10-28 til katalog og mockups via Gelatos skabelon-flow (ADR-016). Mockups via skabeloner er valgt samme dag efter Gelatos guide "Creating Products Via API From Template".

**Statusnote 2026-10-29 (trin 30.13, implementeret og testet automatisk med falsk HTTP; ikke afprøvet mod Gelato):** pkt. 1–6 er implementeret med disse præciseringer:
- **Endpoints** (`GelatoApi`): kun `GET /v1/templates/{templateId}`, `POST /v1/stores/{storeId}/products:create-from-template` og `GET /v1/stores/{storeId}/products/{productId}` på `ecommerce.gelatoapis.com` samt download af billeder, Gelato returnerer (kun https). Katalog-endpoints (`product.gelatoapis.com`) bruges ikke: skabelonen har allerede produkt, varianter og printområder. Gelatos dokumentation svarede 403 ved tjekket 2026-10-29; svarformerne er bygget efter Gelatos guide og offentlige integrationer. `previewUrl` er bekræftet; `productImages[].fileUrl` med `productVariantIds` er ikke bekræftet mod et rigtigt svar.
- **Nøgle og butik** (`GelatoAccount`): sodium med nøgledomænet `designer-gelato`, option `merchboard_designer_gelato_key` uden autoload, auditeres kun som "sat"/"fjernet". Butiks-id'et (et UUID) er ikke hemmeligt og auditeres med gammel og ny værdi.
- **Import** (`GelatoCatalog`, Grundprodukter → "Importér fra Gelato"): skabelon-id + grundpris giver en kladde med kilden `gelato`. Farver og størrelser kommer fra varianternes `variantOptions` ("Color"/"Size"; uden farve "Standard", uden størrelse "One size"). Der er én side pr. billedfelt (`imagePlaceholders`) i første variant med printstørrelsen i mm og 300 dpi (lavere, hvis printfilen ellers bliver over 8000 px). Gelato giver ingen farvekoder (`#ffffff`) og intet skabelonbillede pr. side: skabelonens forhåndsvisning bliver baggrund på alle sider, og printområdet starter midt på. Admin retter farvekoder og printområder, før produktet aktiveres. Billedfeltets navn pr. side gemmes i `provider_template`.
- **Mockups** (`GelatoMockups`, job `merchboard_designer_gelato`, lås pr. version): efter indsendelse oprettes ét produkt fra skabelonen med én skabelonvariant pr. valgt farve (første valgte størrelse), og hver brugt sides printfil går som signeret URL (`SignedPrintFiles`) i sit billedfelt (`fitMethod` `meet`). Titlen er designets navn, og `isVisibleInTheOnlineStore` er false. Produktets id gemmes på versionen. Produktet polles hvert 30. sekund (højst 40 gange) og fejler ved `publishing_error`. Billeder knyttet til varianter erstatter mockuppen af deres farve, og forhåndsvisningen erstatter mockuppen af første farve uden eget billede, alt sammen på første brugte side; øvrige sider beholder browserens mockups. Imens kan versionen ikke godkendes, og ved fejl beholdes browserens mockups, og admin får "mockups kunne ikke laves" med Gelato som leverandør.
- **Kill switch:** slået fra eller uden nøgle og butik sendes intet til Gelato.

**Statusnote 2026-10-30 (review 30.15, katalogimport; eksperimentel, testet automatisk med falsk HTTP; ikke afprøvet mod Gelato):** projektejeren fandt på devpage 2026-10-29 forkerte sider, farver, størrelser, printområder og mockups og intet tomt produktbillede (en skabelon er aldrig tom). Projektejeren valgte 2026-10-29 "katalog + én skabelon": produktet vælges i Gelatos katalog, og én skabelon af det er kun render-motor. Ændringerne er:
- **Endpoints:** `GET /v3/catalogs` på `product.gelatoapis.com` (godkendt i pkt. 1, nu i brug; caches 1 time). Ellers som før. Et afvist kald gemmer kaldet og Gelatos `message` som ren tekst, aldrig nøglen.
- **Farver og størrelser** tages fra katalogets attributter i hver variants `productUid` (`gco_`, `gsi_`), og varianterne matches på deres id, ikke på navne. Farvekoderne måles på de rene fotos.
- **Import** (`CatalogImport` + `GelatoCatalog`): to skjulte produkter fra skabelonen, ét med vores tomme fil i hvert billedfelt (alle farver) og ét med en markør pr. billedfelt (første farve); billederne tages først ved status `active`. `ImageProbe` måler printområdet og finder billedindekset pr. side, som gemmes (`slots`). Begge produkter bliver i Gelato-butikken.
- **Mockups:** billederne placeres nu pr. side efter billedindekset og pr. farve efter skabelonvarianten, ikke kun på første side. Grundprodukter fra før review 30.15 virker som før.
- **Efter devpage-test af importen (2026-10-30):** rigtige svar viser, at et store-produkt har `previewUrl` og `productImages` (`fileUrl`, `productVariantIds`, `isPrimary`), ét billede pr. mockup-scene, og at varianterne ikke har `templateVariantId`. En broderet hue (`gpr_4-0-emb`, scenen `editor/front-embroidery`, automatisk billedfelt) gav `active` med `previewUrl: null`, også med `isVisibleInTheOnlineStore: true`, som derfor er tilbage på `false`. En printet t-shirt (Gildan 5000 DTG, scenen `new/flatlay/front`, billedlaget `DitDesignHer.png`) gav billeder i alle 13 farver, og importen blev `ready`. Årsagen var skabelonen: med en valgt standard-mockup gav samme hue fotos, og importen blev `ready` på stg. Importen laver markør-produktet først, ét produkt pr. farve kun hvis det giver et billede, stopper efter 10 minutter uden billede og viser status løbende (admin-ajax `merchboard_base_import_status`, capability + nonce).

**Statusnote 2026-10-31 (projektejerens spørgsmål, katalogmenuen fjernet):** "Fra Gelatos katalog" vælger ikke længere et katalog først. Valget havde ingen virkning, for skabelonen bestemmer produkt, farver og størrelser. Gelatos API har ingen liste over skabeloner, ingen oprettelse af skabeloner, og de dokumenterede katalogkald har ingen produktbilleder eller kategorier som i Gelatos dashboard, så en side som deres kan ikke bygges. Kilden hedder nu "Fra en Gelato-skabelon" og beder kun om skabelon-id. `GET /v3/catalogs` bruges ikke længere; endpointet forbliver godkendt i pkt. 1.

## Context
Admin vil kunne tilbyde produkter fra Gelatos katalog med Gelatos mockups. Designet laves i vores designer (ADR-080). Gelatos API har ingen selvstændig mockup-generator. Mockups laves, når der oprettes et produkt i en Gelato-butik ud fra en skabelon, som admin har lavet i Gelatos dashboard. Skabelonen har et navngivet billedlag ("image placeholder") pr. side. Gelato opretter varianter og mockups i baggrunden.

## Decision
1. **Godkendte endpoints** (header `X-API-KEY`):
   - **Katalog** (`https://product.gelatoapis.com`):
     - `GET /v3/catalogs` og `GET /v3/catalogs/{catalogUid}`;
     - `POST /v3/catalogs/{catalogUid}/products:search`;
     - `GET /v3/products/{productUid}` og `GET /v3/products/{productUid}/prices`.
   - **Mockups** (`https://ecommerce.gelatoapis.com`):
     - `GET /v1/templates/{templateId}`;
     - `POST /v1/stores/{storeId}/products:create-from-template`;
     - `GET /v1/stores/{storeId}/products/{productId}`;
     - download af mockup-billeder fra den vært, Gelato returnerer.
   - Ethvert andet endpoint (fx ordrer) kræver en ny ADR.
2. **Grundprodukt fra Gelato:**
   - Admin importerer et katalogprodukt og angiver id'et på en Gelato-skabelon, som admin selv har lavet i Gelatos dashboard.
   - Hver side kobles til skabelonens billedlag.
   - Farver og størrelser kobles til skabelonens varianter (`templateVariantId`).
3. **Mockups:** ved indsendelse oprettes et produkt fra skabelonen i jeres Gelato-butik (`storeId` i Settings). Printfilen pr. side sendes som en kortlivet signeret URL (som ADR-081 pkt. 4).
   - Et job i Action Scheduler poller produktet med begrænsede forsøg.
   - Når mockups er klar, hentes, valideres og gemmes de som versionens mockups.
   - Godkendelse kræver, at mockups er klar.
4. **Gelato-butikken skal være en ren API-butik** uden tilknyttet salgskanal, så produkterne aldrig publiceres andre steder. Det er admins ansvar og står i Settings-teksten.
   - Produkterne bliver liggende i butikken: der er ikke fundet et API-kald til at slette dem.
   - Gelato-produktets id gemmes på versionen.
5. **Kald, nøgle og kill switch:** som ADR-081. Nøglen krypteres med sodium (eget domæne), timeout er 15 s, der er ingen redirects, og 429 håndteres. Gelato kan slås fra i Settings.
6. **Data, der sendes:** produkt- og skabelon-id'er, titel (designets navn) og printfilens URL. Ingen kundedata. Designet gemmes hos Gelato.

## Alternatives considered
**Kun katalog med egne skabeloner (PSD-import).** Det oprindelige valg 2026-10-28. Fravalgt samme dag til fordel for Gelatos egne mockups. Egne skabeloner kan stadig bruges på et Gelato-grundprodukt uden Gelato-skabelon.

## Reason
Gelato-produkter får Gelatos professionelle mockups, mens designet laves i vores designer.

## Security
- Som ADR-081: nøglen er krypteret, kun de godkendte endpoints bruges, signerede URL'er udløber efter 1 time, og resultater valideres.
- Gelato-butikken må ikke være koblet til en salgskanal.

## Migration/data implications
- Option med krypteret nøgle og butiks-id.
- Leverandør-tasks i migration 35.
- Afinstallation sletter dem; produkterne hos Gelato bevares.

## Consequences
- Admin skal lave en Gelato-skabelon pr. Gelato-grundprodukt.
- Designs og testprodukter samler sig i Gelato-butikken.
- Runtime-test kræver en offentlig URL (devpage) og en Gelato-butik.
- Automatisk produktion hos Gelato kræver en ny ADR.

## Related
ADR-016, ADR-080, ADR-081. Kilder: Gelatos guide "Creating Products From Template" og API-referencen (Get template, Create product from template, Get product).

# ADR-083: Creatoren anmoder om sletning af legacy-produkter, og admin behandler dem manuelt

## Date
2026-10-31

## Status
Accepteret af projektejeren 2026-10-31 (plan godkendt). Eksperimentel: testet automatisk.

**Statusnote 2026-11-22 (ADR-120, fase 55):** en samling af designs er ikke creatorens produkt og kan derfor ikke anmodes fjernet. Dens designs kan som før.

## Context
Projektejeren vil give creatorne mulighed for at slippe af med et legacy-produkt, altså et produkt i creatorens bibliotek, der er lavet uden for produktdesigneren. Sådan et produkt kan ikke genskabes, og ADR-080 siger, at pluginet aldrig må berøre det. Indtil nu kunne creatoren intet gøre, for "Dine produkter" er skrivebeskyttet.

## Decision
1. **Pluginet sletter aldrig produktet.** En anmodning er kun en sag. Admin sletter selv produktet i WooCommerce og markerer sagen som behandlet. At lukke en sag ændrer intet ved produktet.
2. **Legacy** er ethvert produkt i creatorens liste, som `DesignerProductGuard::guard()` ikke godkender. Kan guarden ikke læses, afvises anmodningen. Designer-produkter har deres egen sletning og afvises med `designer_product`.
3. **Mens sagen er åben,** er produktet uændret og kan købes.
4. **Bekræftelse:** samme dialog som for designer-produkter, hvor ordet SLET skrives, men teksten og knappen siger, at det er en anmodning.
5. **Afvisning:** admin afviser med en påkrævet note, som creatoren får. Creatoren kan derefter anmode igen.
6. **Ingen tilbagetrækning:** har creatoren fortrudt, afviser admin sagen.
7. **Rettighed:** `merchboard_manage_creators`, som kategoriforslag. Under "Se som creator" kan en administrator anmode på creatorens vegne.
8. **Sletning af en creator** sletter creatorens sager, ikke produkterne.

## Alternatives considered
- **Kun en mail til admin:** fravalgt; ingen status til creatoren og intet værn mod dubletter.
- **Sletning med WooCommerce-papirkurven ved godkendelse:** fravalgt; papirkurven tømmes automatisk, og pluginet må ikke berøre legacy-produkter.

## Reason
Et forkert klik må ikke kunne fjerne noget, der ikke kan genskabes. Admin ser produktet, inden det slettes.

## Security
- Creatoren kommer altid fra `CreatorContext` (ADR-007), og produktet skal være i creatorens egen liste. Andres produkter svarer 404.
- Admin-handlingerne kræver rettighed og en nonce bundet til sagen. Noten renses, og serverens tekst vises aldrig i dashboardet.
- Alt auditeres i samme transaktion. Sager og notifikationer holder kun produktets navn og noten.

## Migration/data implications
Schema-version 40: tabellen `merchboard_product_removal_requests`. Tabellen slettes ved opt-in-afinstallation.

## Consequences
- Fanen "Removal requests" er en ny manuel opgave for admin.
- En lukket sag betyder, at admin har behandlet den, ikke at produktet er væk. Findes produktet stadig, får admin en advarsel, men sagen lukkes.
- En sag kan blive stående, hvis admin sletter produktet uden at lukke den. Køen viser, at produktet ikke længere findes.

# ADR-084: Prodigi som produktkatalog og mockups

## Date
2026-10-31

## Status
Accepteret. Projektejeren har godkendt Prodigi som ny tjeneste 2026-10-31, og at den bygges ind i produktdesigneren, mens den faktiske opsætning (konto, nøgle, rigtige kald) venter. **Eksperimentel: skrevet ud fra Prodigis OpenAPI-fil og testet med falsk HTTP. Intet kald er kørt mod Prodigi.** **Statusnote 2026-11-01:** adgangen til v5 er ikke bevist. Projektejerens dashboard viser kun en `test_`-nøgle, og Prodigis officielle dokumentation dækker kun v4. Projektejeren afventer svar fra Prodigi. Lukker v5, skal import og mockups laves på v4 eller med egne mockups. **Statusnote 2026-11-04:**
- Prodigi har svaret projektejeren og peger på `POST /assets/{assetId}/mockups:fromConfig`. Endpointet laver en mockup af et asset ud fra en katalogvariant, en printflade og en valgfri scene, uden et gemt produkt.
- Svaret kalder det "v4 api", men endpointet findes kun i v5. Det er tjekket i den offentlige specifikation `https://www.prodigi.com/print-api/docs/openapi.yml` (version 5.0.0, hentet 2026-11-04).
- v5 er nu Prodigis hoveddokumentation, og v4 står som "continues to be supported".
- Nøgler: v5 kræver `sandbox_<nøgle>` eller `live_<nøgle>`. **`test_`-nøgler understøttes ikke.** Det forklarer, at projektejerens `test_`-nøgle ikke gav adgang. Nøglen hentes i sandkassens dashboard (`sandbox-beta-dashboard.pwinty.com`) eller i live-dashboardet (`dashboard.prodigi.com`).
- Endpointet er ikke med i de tilladte kald i pkt. 1, og koden bruger stadig `mockups:fromProduct`. Et skift kræver projektejerens godkendelse, når arbejdet med Prodigi genoptages. Se features/product-designer.md, "Prodigi".
- **Undtagelse fra pkt. 3 (projektejerens beslutning 2026-11-04):** gaming-måtter må produceres i UK. Prodigis store gaming-måtte (`GLOBAL-GAMINGMAT`) laves kun der. Undtagelsen gælder kun gaming-måtter, og US-produktion (`DESK-MAT-SML`, `DESK-MAT-MED`) er stadig udelukket. Told og moms ved levering fra UK til Danmark er accepteret.
- Koden er ikke ændret: importen tilbyder fortsat kun `EU`. Undtagelsen bygges, når Prodigi genoptages.

**Statusnote 2026-11-08 (fase 39):** første rigtige nøgle, kun læsekald (katalog, søgning, kategorier, produkter og varianter).
- **Nøglen:** Prodigis live-dashboard viser nøglen som et UUID uden præfiks. v5 tager den kun som `live_<nøgle>`. Uden præfiks og med `sandbox_` giver den 401. Pluginet sætter nu selv `live_` foran en nøgle uden præfiks. En nøgle fra sandkassens dashboard indtastes med `sandbox_` foran.
- **Pkt. 3 erstattes:** projektejeren har aftalt importen med Prodigi og vil kunne bruge alle produkter (2026-11-08). Regionsfilteret er fjernet, og alle produkter og SKU'er tilbydes, uanset hvor de produceres. Undtagelsen for gaming-måtter fra 2026-11-04 er dermed overflødig.
- **Fund i de rigtige svar:**
  - `manufacturingRegions` indeholder landekoder (fx `GB`, `US`, `NL`, `PL`) og aldrig `EU`. Det gamle filter ville ikke have fundet ét eneste produkt.
  - Søgning, produkter, varianter og kategorier har den form, koden forventer. En overkategori giver også underkategoriernes produkter.
  - Et tøjstykke er én SKU med farverne som attribut (`GLOBAL-TEE-BC-3001`: 30 farver), så `mockups:fromConfig` kan stadig ikke vise en bestemt farve. `fromProduct` bevares.
- Filupload, gemte produkter og mockups er stadig ikke afprøvet mod Prodigi. Det sker på staging (fase 39).

**Statusnote 2026-11-08 (fase 40, ADR-102):** Prodigi laver også mockups før indsendelse ("Se det færdige produkt"), og `GET /catalogue/products` uden kategori giver katalogets oversigt. Begge bruger kun kaldene i pkt. 1.

## Context
Printful og Gelato dækker ikke alt, projektejeren vil tilbyde, og Prodigi har egen produktion i EU. Prodigis v4-dokumentation viser hverken katalogliste eller mockups, men v5-specifikationen (`https://www.prodigi.com/print-api/reference/v5/openapi.yml`) har begge dele. Grænsen er 1.000 kald i timen pr. nøgle.

## Decision
1. **Kun katalog og mockups.** Tilladte kald på `https://api.prodigi.com/v5`: `GET /catalogue/search`, `/catalogue/products`, `/catalogue/categories`, `/catalogue/products/{id}`, `/catalogue/products/{id}/variants`; `POST /assets:ingest`, `GET` og `DELETE /assets/{id}`; `POST` og `DELETE /products`, `GET /products/{id}/variants`, `POST /products/{id}/assets`; `POST /assets/{id}/mockups:fromProduct` og `GET /assets/{id}/mockups/{mockupId}`, samt download af filer, Prodigi selv returnerer.
2. **Ingen ordrer.** `orders`, `quotes`, `sales-channels`, `billing`, `merchant` og `webhooks` bruges ikke. Produktion er fortsat manuel, og automatisk produktion kræver en ny ADR.
3. **Kun EU-produktion.** Kun produkter og SKU'er med `EU` i `manufacturingRegions` tilbydes. Listen har intet regionsfilter, så hvert hit slås op (højst 48 pr. søgning, cachet 1 time).
4. **Flade grundprodukter.** Kataloget har hverken fotos eller farvekoder, så en base får et hvidt ark pr. printflade. Farver starter hvide, og admin retter dem bagefter. Printmål, der følger størrelsen, deles i grupper som hos Printful.
5. **Mockups efter indsendelse:** printfilen sendes som signeret URL, et gemt produkt oprettes med en variant pr. farve, filen bindes til printfladen, og der laves én mockup pr. side og farve. Det gemte produkt og filerne slettes igen, også efter en fejl, for sandkassen deler dem med live-kontoen.
6. **Kill switch og nøgle:** `prodigi_enabled` er slået fra som standard. Nøglen krypteres med sodium i nøgledomænet `designer-prodigi`, ligger uden autoload og auditeres kun som "sat" eller "fjernet".

## Alternatives considered
- **`sales-channels` og WooCommerce-listings:** fravalgt; det går uden om designeren, godkendelsen og afregningen.
- **v4:** fravalgt; ingen katalogliste og ingen mockups.

## Reason
Samme model som Printful og Gelato, med mindst muligt nyt: alt ligger bag én afbryder og aktiverer intet, før projektejeren sætter en nøgle.

## Security
- Printfiler forlader kun det private lager via kortlivede signerede URL'er (ADR-081 pkt. 4).
- Nøglen vises aldrig igen og logges ikke. Fejl viser kaldet og Prodigis egen besked som ren tekst.
- Indkommende svar valideres, og billeder gemmes som uploads. Ingen kald, mens afbryderen er slået fra.

## Migration/data implications
Ingen skema-ændring: `source` er `varchar(10)`, og værdien `prodigi` er ny. Optionen `merchboard_designer_prodigi_key` slettes ved opt-in-afinstallation.

## Consequences
- Svarenes form er ikke bekræftet. Ved første rigtige nøgle skal importen og mockups afprøves, og afvigelser rettes.
- Uvist: hvilke tøjprodukter der understøtter mockups, om de koster penge, og hvilke scener der findes.
- Prodigi leverer ingen farvekoder, så admin skal rette farverne på hver base.

## Related
ADR-016, ADR-080, ADR-081, ADR-082

# ADR-085: Broderi vises med en prøve af rigtig stingoverflade

## Date
2026-10-31

## Status
Accepteret af projektejeren 2026-10-31. Eksperimentel: ikke afprøvet i en browser eller med en rigtig indsendelse.

## Context
Gelatos API giver kun flade billeder af broderi (scenen `editor/front-embroidery`). Det syede billede kommer først, når skabelonen åbnes i Gelatos dashboard, og vi har ikke fundet et dokumenteret kald, der starter det. Et fladt billede ser ikke ud som det færdige produkt, og projektejeren vil have billedet så realistisk som muligt.

Syv forsøg på at tegne stingene med formler blev afvist eller lignede denim og mursten, også da tallene passede. Det, der virkede, var at fylde designet med en rigtig stingoverflade.

## Decision
- En broderet side tegnes i browseren: printfilens tråde fyldes med en sømløs prøve af stingoverflade (`stitch-surface.ts`) og får afrundet højde, lys oppefra og en takket kant (`embroidery.ts`). Mål regnes i millimeter, så samme tegning gælder for produktbilledet og nærbilledet.
- Prøven er lavet af stingene i et af Gelatos billeder. **Projektejeren har oplyst 2026-10-31, at det er afklaret med Gelato, at vi må bruge deres stingbilleder.** Afklaringen er ikke vedlagt her og er kun set som projektejerens besked.
- Hver farve får et nærbillede på 1200 × 1200 px som sit næstførste billede (nøglen `_close-<side>` blandt mockups). Det er ikke påkrævet for at sende et design.
- `BaseProduct::stitched()` afgør det: en side med broderipakke, undtagen Printful, der laver sine egne billeder. Creatoren ser kun `embroidery.stitched`, aldrig leverandøren.
- Gelatos billeder erstatter ikke længere en syet side. Har et design kun syede sider, oprettes der intet produkt hos Gelato, så der ikke hober sig produkter op i butikken dér.
- "Se det færdige produkt" tegner billederne i browseren uden at sende noget.

## Reason
Browseren tegner allerede mockups, så der kommer ingen ny tjeneste til. Tegningen er ens hver gang, så samme design giver samme billede.

## Security
Prøven er en statisk fil i pluginet. Ingen nye kald eller rettigheder. Størrelsen på et nærbillede kontrolleres på serveren, og en printet side kan ikke sende et. Leverandørens navn nås ikke fra dashboardet.

## Migration/data implications
Ingen. Nærbilleder ligger blandt versionens mockups i `files`. Ældre versioner har ingen og beholder deres billeder.

## Consequences
- Satin er ikke med: prøven viser kun tatami, også på smalle bogstaver. Gelato bruger ifølge deres beskrivelse satin til bogstaver og fine detaljer og tatami til større flader, så det færdige produkt kan se anderledes ud end billedet.
- Tråden følger ikke produktets form: stingene ligger fladt på fotoet.
- Fotos fra importer før 2026-10-31 har sort baggrund og skal importeres igen.
- Billedet er en tegning og ikke et fotografi af det færdige produkt.

## Related
ADR-080, ADR-082, ADR-084

# ADR-086: Digitaliseringsgebyr for nye broderifiler

## Date
2026-10-31

## Status
Accepteret af projektejeren 2026-10-31. Eksperimentel: dækket af automatiske tests, men ikke kørt igennem en rigtig ordre, udbetaling eller et afregningsbilag.

**Statusnote 2026-11-11 (ADR-110):** giveaway-links trækker også fra saldoen som en negativ payout-adjustment (`adr110-giveaway`, reference `GIV-…`), på samme måde som digitaliseringsgebyret.

**Statusnote 2026-12-05 (ADR-126):** købes en ny broderifil med creatorens egen kode, lægges gebyret på ordren ved kassen og trækkes ikke i saldoen.

## Context
Partneren tager et gebyr for at digitalisere hver helt ny broderifil. Det går ud over virksomhedens indtjening, så creatoren skal betale det. Gebyret skal fremgå af designeren.

## Decision
1. **Beløb:** ét beløb inkl. moms under Produktdesigner → Gebyrer. 0 betyder intet gebyr. Kræver `merchboard_manage_payouts`, fordi det ændrer, hvad creators får udbetalt.
2. **Pr. ny fil (projektejerens valg):** ét gebyr pr. creator og fil. Filen genkendes på sin SHA-256, så samme fil på et nyt produkt ikke koster igen, mens en ændret fil koster et nyt gebyr. To broderede sider med hver sin fil giver to gebyrer.
3. **Beløbet følger indsendelsen:** versionen gemmer det beløb, creatoren så (`fee_quote`). Gebyret oprettes ved godkendelse, så et afvist eller trukket design intet koster. En kendt fil beholder sit første beløb.
4. **Første køb:** første ordre i en tællende status på en version med filen opkræver gebyret, uanset variant og også på creatorens egen ordre, selvom den ordre ikke tæller som salg (ADR-068). Et job gør det, fordi vi aldrig må lægge en transaktion om en WooCommerce-gemning. Fejler jobbet, venter gebyret på næste ordre.
5. **Regulering:** opkrævningen er en negativ regulering (`merchboard_payout_adjustments`, regel `adr086-digitization`) under creatorens payout-lås. Den tæller straks i saldoen og afregnes af næste bilag med referencen `DIG-000001`. Saldoen kan gå i minus og modregnes i kommende optjening (ADR-054, ADR-063 pkt. 4).
6. **Refundering og annullering (projektejerens valg):** gebyret står fast ved annullering og refundering, fordi partneren kan have taget betaling. Admin kan annullere det: en positiv regulering betaler det tilbage, gebyret venter igen, og næste salg opkræver det. Reguleringer ændres aldrig.

## Alternatives considered
Ét gebyr pr. produkt og pr. fil pr. produkt, fravalgt af projektejeren. Automatisk tilbageførsel ved refundering, fravalgt af projektejeren, fordi virksomheden så selv bærer gebyret, hvis filen allerede var betalt. En særskilt saldo for gebyrer, fravalgt, fordi reguleringer allerede når saldo, bilag og modregning.

## Reason
Reguleringerne bruger den eksisterende vej til saldo og bilag, så gebyret ikke kan komme ud af trit med afregningen.

## Security
Kun brugere med `merchboard_manage_payouts` kan sætte beløbet og annullere, med nonce og audit (`designer_fee_changed`, `designer_fee_charged`, `designer_fee_cancelled`). `UNIQUE(creator_id, file_hash)` og statusskiftet under låsen forhindrer dobbelt opkrævning. Creatoren ser aldrig partnerens navn.

## Migration/data implications
Migration 43 tilføjer tabellerne og kolonnerne, se DATABASE.md. Eksisterende rækker ændres ikke. Godkendte versioner fra før migrationen har intet gebyr.

## Consequences
- **Moms:** beløbet er inkl. moms og trækkes ens for alle creators. Regulering på afregningsbilaget er ikke vurderet af en revisor, heller ikke for momsregistrerede creators.
- **Modregning:** den juridiske ret til modregning er ikke valideret (ADR-063) og bør stå i creators vilkår, sammen med gebyret.
- **Uden nyt salg:** en creator, der aldrig tjener mere, kan stå med et udestående, som ikke opkræves automatisk.
- **Filens identitet:** browsere kan kode samme billede forskelligt, så samme design fra to browsere kan tælle som to filer.
- **Ingen besked:** creatoren får ingen notifikation, når gebyret trækkes; det ses i saldoen og på bilaget.

## Related
ADR-054, ADR-060, ADR-063, ADR-068, ADR-080, ADR-085

---

# ADR-087: Printify som ekstra tjeneste

## Date
2026-11-01

## Status
Accepteret af projektejeren 2026-11-01 som endnu en tjeneste ved siden af Printful, Gelato og Prodigi, ikke som erstatning. **Eksperimentel: kataloget er afprøvet med projektejerens nøgle, og koden er testet med falsk HTTP ud fra de rigtige svar. Pluginets eget kald er ikke kørt mod Printify.**

**Statusnote 2026-11-23:** punkt 2 og 5 er ændret af ADR-122. Med en valgt butik henter importen fotos og printfelter via et midlertidigt produkt, og fravalget af "Mockups fra Printify" er omgjort.

**Statusnote 2026-11-02:** størrelser, hvis printfelter har en anden form (fx en plakat stående og liggende), får hver deres sider på ét grundprodukt. Tøjets størrelser deler form og har stadig én side med det mindste mål. Størrelser i tommer omregnes til hele cm ved import, medmindre tommer vælges (projektejerens valg).

**Statusnote 2026-11-01:** afprøvningen er gennemført. 85 producenter og 3.019 produkter, heraf 14 producenter med adresse i EU. Projektejeren har bestemt, at Printify kun skal bruges til at hente produkter ind med deres printområder, og at hele kataloget skal kunne findes, også uden for EU. Beslutningen nedenfor er rettet til det.

## Context
Printifys API er dokumenteret offentligt, og en personlig nøgle kan oprettes af kontohaveren uden godkendelse. Prodigi viste, at dokumentation ikke beviser adgang (ADR-084), så Printify blev prøvet med en rigtig nøgle, før der blev bygget.

Rigtige svar 2026-11-01: varianter har printmål i pixels, men ingen farvekoder. Printmålene følger størrelsen (hættetrøje 77 forside: 3531×2908 på S, 4016×3307 på L og op). Producenter har en adresse, men kataloget har intet landefilter. Listen over produkter fylder 5,5 MB. Et produkt uden farver kan have andre valg, fx papir. Mockups findes kun på et oprettet produkt og bruges ikke.

## Decision
1. **Ekstra tjeneste.** Printify erstatter ikke nogen tjeneste og ændrer intet ved andre tjenester.
2. **Kun kataloget.** Tilladte kald, alle `GET` på `https://api.printify.com/v1`: `/catalog/blueprints.json`, `/catalog/blueprints/{id}.json`, `/catalog/blueprints/{id}/print_providers.json`, `/catalog/blueprints/{id}/print_providers/{id}/variants.json`, `/catalog/print_providers.json` og `/catalog/print_providers/{id}.json`, samt et produkts billede på `https://images.printify.com` uden nøglen. Ingen produkter, uploads, mockups, ordrer eller webhooks. Nøglen behøver kun `catalog.read` og `print_providers.read`.
3. **Hele kataloget som oversigt (projektejerens ønske 2026-11-02).** Kun på admin-siden: alle produkter vises med det samme, 48 pr. side med et lille billede, og kan afgrænses med søgning, egne kategorier ud fra produktnavnet (kataloget har ingen), "Kun producenter i EU" og en bestemt producent. Med en producent valgt går et produkt direkte til importen, ellers vælges producenten bagefter, dem i EU først. Adressen beviser ikke, hvor varen laves.
4. **Små billeder.** Printifys billeder er PNG'er på 2048 px og ca. 4,5 MB, uden en mindre udgave. Første gang et produkt vises, henter serveren billedet og gemmer en JPEG på 240 px i designerens private mappe. Den vises kun for `merchboard_manage_designer` og slettes ved afinstallation med mappen.
5. **Egne fotos.** Importen giver navn, farver, størrelser og printmål. Hver side starter som et hvidt ark på 1000 × 1000 px, så virksomhedens egne fotos passer (farvefotos), og printfeltet tegnes på dem. Printifys billeder hentes ikke. Designs får mockups fra browseren og gennemsigtig printfil: en side er ikke `flat`.
6. **Ét printmål pr. side.** En side får det mindste printmål blandt størrelserne, så ét grundprodukt dækker dem alle. Der regnes med 300 dpi, som Printify ikke selv oplyser. Kataloget har ingen farvekoder: farver starter hvide, og et foto med farvens navn giver farven sin kode.
7. **Kill switch og nøgle:** `printify_enabled` er slået fra som standard. Nøglen krypteres med sodium i nøgledomænet `designer-printify`, ligger uden autoload og auditeres kun som "sat" eller "fjernet". Creators og kunder ser aldrig navnet Printify.

## Alternatives considered
- **Erstatte en anden tjeneste:** fravalgt af projektejeren.
- **Kun producenter i EU:** fravalgt af projektejeren.
- **Mockups fra Printify:** fravalgt af projektejeren. Det ville kræve et midlertidigt produkt pr. design.
- **Ét grundprodukt pr. gruppe af printmål:** fravalgt; en hættetrøje ville blive til tre grundprodukter.
- **OAuth-app:** fravalgt; den er til platforme for flere sælgere og kræver ansøgning.

## Reason
Kun at læse kataloget er det mindste, der løser opgaven. Printify får intet fra os, og mockups, afregning og godkendelse er uændrede.

## Security
Scopes uden skrivning betyder, at en lækket nøgle ikke kan oprette produkter eller ordrer. Nøglen gælder ét år og kan tilbagekaldes af projektejeren. Den er aldrig i chat, commits eller ZIP'er, og API'et kalder kun `GET`.

## Consequences
**Vilkår (projektejerens valg 2026-11-01):** vi tager udgangspunkt i Printifys Terms of Service (opdateret 2026-09-17). Siden `printify.com/API-terms/`, som dokumentationen linker til, gav 404 den 2026-11-01, og der afventes ingen særskilte API-vilkår. Sådan læses de:
- **Automatisk adgang:** H.9.14 forbyder adgang med "automated means" for at hente data og nævner ikke API'et. Vi bruger kun det API, Printify selv udstiller, inden for dets dokumenterede grænser. Der skrabes ikke fra hjemmesiden.
- **Creators:** licensen er til "Your own individual use" (H.1), og adgang må ikke deles (H.9.4). Virksomheden er sælger og eneste bruger af kontoen. Creators får aldrig adgang til Printify.
- **Mockups:** Printify ejer mockups og skabeloner (L.3). De bruges ikke.
- **Billeder i admin:** produkternes billeder vises kun for administratoren, mens et produkt vælges. Et lille billede gemmes for at spare 4,5 MB pr. visning. Produktsider, creators og kunder ser dem aldrig.

Stadig åbent eller en risiko:
- **Produktion:** intet sendes til Printify, så en vare fra kataloget produceres som i dag, manuelt. Sendes ordrer dertil senere, kræver det en ny ADR, herunder om pakker er neutrale, og at automatisk godkendelse efter 24 timer er slået fra.
- **Afhængighed:** Printify kan suspendere eller lukke en konto efter eget skøn (G.1.4, G.4), og ansvaret er loftbelagt (M.1). Importerede grundprodukter virker videre uden Printify.
- **Printmål:** 300 dpi er en antagelse. Det mindste printmål udnytter ikke hele feltet på de store størrelser.

## Related
ADR-016, ADR-080, ADR-081, ADR-082, ADR-084

---

# ADR-088: Alert-designer 2.0: én boks, layouts, variationer og en fælles renderer

## Date
2026-11-03

## Status
Accepteret af projektejeren 2026-11-03 (plan for fase 31).

**Statusnote 2026-11-03 (31.2–31.7):** bygget. Projektejerens feedback fra Local: editoren er én samlet boks i fuld bredde, og alle grupper af felter kan foldes; Variationer, Oplæsning, Tekst og Animation er egne paneler ved siden af Merch alert. En variations egen lyd er en lyd fra biblioteket (0: overlayets lyde); den spilles kun, når ejeren må bruge den.

**Statusnote 2026-11-11 (ADR-109):** lærredet i editoren er nu selve alertboksen, og layoutet placerer kun billedet (`top`, `left`, `right`, `background`, `free`); teksterne flyttes altid frit. `above`, `side` og `overlay` vises fortsat som før, men tilbydes ikke i editoren. Elementernes bokse gemmes i skærmkoordinater (pkt. 2 rettet).

## Context
Alert-designeren fra fase 25 er blevet for kompliceret for creators:
- mange kort i to kolonner, som admin kan flytte rundt;
- et 1920×1080-lærred med tre frie felter (produktbillede, hovedtekst og ekstra tekst);
- animationer, tekstfyld og "tekst rundt om billedet" spredt over flere kort.

Projektejeren ønsker en opbygning i StreamElements' stil, uden at kopiere den:
- et lærred med en værktøjslinje;
- en sidebjælke, hvor "Merch alert" er åbent fra start, og "Position, størrelse og stil" ligger nederst;
- foldbare afsnit for Variationer, TTS, Tekst og Animation.

Alerten vises i dag ud fra CSS, som serveren bygger (`OverlaySettings::element_style()`), mens designeren tegner sin egen forhåndsvisning. De to kan glide fra hinanden.

## Decision
1. **Én boks.** Alerten er én boks (`widget`: x, y, bredde, højde, gennemsigtighed, rotation) på lærredet. Inde i den vælges et layout:
   - billede over tekst;
   - billede til venstre for tekst;
   - tekst på billedet;
   - **Fri**, hvor billede og tekster placeres frit i boksen som i dag.
2. **Ingen migrering i databasen.** Gamle settings omregnes, når de læses. Det gælder også gemte designs og standard-overlays.
   - Boksen bliver den samlede omkreds af de synlige felter.
   - Layoutet bliver Fri, og felterne gemmes relativt til boksen.
   - Tempo og varighed i millisekunder bliver til sekunder.
   - En eksisterende alert ser derfor ud som før.
3. **Look og variationer.**
   - Det, en alert kan se ud som, er en *look*: lyd, layout, besked, varighed, oplæsning, tekst og animation.
   - Standardopsætningen er én look. En creator kan lave højst 10 variationer, hver med sin egen look og sit navn og til/fra. Boksens placering deles.
   - Betingelser: mindstebeløb (linjetotal), mindste antal og kategorier.
4. **Valg af variation.**
   1. Passer aktive variationer *med* betingelser, vælges tilfældigt blandt dem.
   2. Ellers vælges tilfældigt blandt standardopsætningen og aktive variationer *uden* betingelser.

   Valget er stabilt pr. alert (hash af alertens id), så to åbne overlays viser det samme. Valget sker på serveren, når feedet renderer alerten.
5. **Tekst som segmenter.** Serveren sender teksten som en liste af almindelig tekst og indsatte værdier, aldrig som HTML. Så kan værdierne fremhæves (farve og effekt). Talformat og afkortning af brugernavne sker på serveren.
6. **Én fælles renderer.** Én TypeScript-renderer bygger alerten ud fra en look, både i overlayet og på designerens lærred. Det sikrer, at forhåndsvisningen er den samme som i OBS. Serverens inline-CSS for felterne udgår.
7. **Udvidet tekststil og animation.**
   - Tekst: gennemsigtighed, linjehøjde, bogstav- og ordafstand, lige margener, retning, kursiv, understregning, store/små bogstaver, kontur, skygge til/fra, margen og talformat.
   - Animation: ind- og ud-animation for hele boksen med varighed, tekstens ind og ud i sekunder, og "vis tekst efter / skjul før slut".
   - Varigheden kan være op til 90 s.
   - Lyden får en lydstyrke.
8. **Kun produktbilledet.** Creatoren kan ikke uploade egne billeder eller videoer til alerten (projektejerens valg). Billeder til tekstfyld er uændrede.
9. **Admins opsætning af creator-siden udgår** (25.9.6): den faste sidebjælke erstatter zoner og rækkefølge. Optionen slettes stadig ved afinstallation.

## Alternatives considered
- **Kun tre layouts, hvor gamle alerts omregnes til det nærmeste:** fravalgt. Creators på produktion ville se deres alert ændre sig.
- **Variationer kun tilfældigt eller med vægt:** fravalgt; projektejeren valgte tilfældigt med betingelser.
- **Valget i overlayet:** fravalgt. To åbne overlays kunne vælge forskelligt, og testalerts kunne ikke vælge en bestemt variation.
- **Egen CSS fra creatoren:** ikke med. Det er svært at supportere, og CSS'en kan hente indhold udefra.

## Reason
Én boks med færdige layouts er det enkleste for en ny creator. "Fri" og omregningen ved læsning bevarer alle eksisterende alerts uændret. En fælles renderer fjerner forskellen mellem forhåndsvisning og overlay.

## Security
- **Tekst:** indsatte værdier sendes som tekst og sættes med `textContent`. Der er ingen HTML fra creatoren eller kunden.
- **Grænser:** alle nye værdier har grænser, og serveren normaliserer dem som i dag. Ugyldige værdier falder tilbage til standard.
- **Lagring:** variationer gemmes i samme JSON-kolonne under samme ejerskab som i dag (`/me`).

## Consequences
- `AlertOverlay::version()` følger de nye nøgler, så åbne overlays genindlæses.
- Gamle klienter af API'et og webhooks (ADR-073) berøres ikke.
- Lyd pr. kategori findes kun i standardopsætningen. En variation har én lyd.

## Related
ADR-065, ADR-067, ADR-073, ADR-089

---

# ADR-089: Oplæsning af alerts med Google Cloud Text-to-Speech

## Date
2026-11-03

## Status
Accepteret af projektejeren 2026-11-03 som ekstern tjeneste efter ADR-016. **Projektejeren skal tage stilling til teksten i privatlivspolitikken, før oplæsning slås til på produktion.**

**Statusnote 2026-11-03 (31.7):** bygget og testet med falsk HTTP; ikke kørt mod Google. Afvigelse fra pkt. 5: der er intet dagligt job; filer ældre end 2 dage slettes, hver gang en ny oplæsning laves (og alt ved afinstallation). Indstillingerne ligger under Settings → Alerts.

## Context
Creators ønsker oplæsning af alerten (TTS), som de kender den fra StreamElements. Browserens egen oplæsning (`speechSynthesis`) virker ikke pålideligt i OBS' browserkilde.

Alternativer:
- **Piper:** en open source-stemmemotor i browseren. Den har få stemmer, og OBS skal hente cirka 60 MB.
- **Google Cloud Text-to-Speech:** gode stemmer på dansk og andre sprog. Standardstemmer er gratis op til cirka 4 mio. tegn om måneden, og derefter koster de cirka 4 dollar pr. million tegn. Det kræver en Google Cloud-konto med fakturering slået til.

## Decision
1. **Tjeneste:** Google Cloud Text-to-Speech, REST `POST https://texttospeech.googleapis.com/v1/text:synthesize` med en API-nøgle. Andre kald bruges ikke, undtagen `GET /v1/voices` til at kontrollere stemmelisten.
2. **Stemmer:** kun standardstemmer fra en fast liste (dansk, engelsk UK/US, tysk, svensk og norsk). Creatoren vælger blandt dem.
3. **Admin:**
   - kill switch, slået fra som standard;
   - API-nøgle, krypteret med sodium i nøgledomænet `alerts-tts`, uden autoload, og auditeres kun som "sat" eller "fjernet";
   - månedligt loft for tegn, standard 3 mio., under den gratis kvote;
   - tegn brugt denne måned.
4. **Creator:** til/fra, stemme, lydstyrke, forsinkelse og mindstebeløb pr. look (ADR-088).
5. **Syntese:**
   - Sker på serveren, når feedet renderer en alert.
   - Teksten er alertbeskeden med afkortet brugernavn, højst 200 tegn, og timeout er 5 s.
   - MP3'en gemmes i `uploads/merchboard-alerts/tts/` under en hash af stemme og tekst, så samme tekst kun syntetiseres én gang. Et dagligt job sletter filer, der er ældre end 2 dage.
6. **Fejl eller nået loft:** alerten vises uden oplæsning, og det logges uden tekst og nøgle.

## Alternatives considered
- **Browserens oplæsning:** fravalgt; den virker ikke pålideligt i OBS.
- **Piper i browseren:** fravalgt af projektejeren (få stemmer og stor download).
- **Betalte stemmer (WaveNet, Neural2):** ikke med. Den gratis kvote er mindre, og prisen er højere.

## Reason
Google giver gode stemmer på dansk inden for en gratis kvote. Loftet sikrer, at kvoten ikke overskrides uden admins valg.

## Security
- **Data til Google:** kun den tekst, der læses op, med kundens brugernavn og produktets navn. Det er persondata, og Google er databehandler. Privatlivspolitikken skal nævne det (åbent, se Status).
- **Nøgle:** aldrig i chat, commits, ZIP'er eller logs. Den bør begrænses til Text-to-Speech API'et i Google Cloud.
- **Filer:** ligger under et navn, der er en hash, og slettes efter 2 dage. De indeholder kun oplæsningen.

## Consequences
- Oplæsning kan forsinke feedets svar med op til 5 s første gang. Feedet venter i forvejen op til 8 s.
- Når loftet nås, stopper oplæsningen for alle creators resten af måneden.
- Afinstallation sletter nøglen, tælleren og mappen.

## Related
ADR-016, ADR-065, ADR-088

---

# ADR-090: Udfyld manglende prisbilleder bagud

## Date
2026-11-04

## Status
Accepteret af projektejeren 2026-11-04. Det er en undtagelse fra ADR-051, hvor intet udfyldes bagud.

## Context
- En ledger-rækkes udbetaling er kun kendt, når ordrelinjens prisbillede (`merchboard_sales_line_pricing`, ADR-049) har en andel og en momsstatus (`LedgerCreatorPayouts::KNOWN`).
- Mangler en af delene, er creatorens saldo "Ukendt", og der kan ikke anmodes om udbetaling.
- På produktion havde en creator 7 salg uden komplet prisbillede. Ifølge projektejeren skyldtes det, at momsstatus ikke var sat.
- Prisbilledet tages kun, når ordrelinjen oprettes. Mangler det, kan det i dag ikke rettes.

## Decision
1. **Hvor:** et afsnit på creatorens side under Prissætning, "Ordrelinjer uden komplet prisbillede", der kræver `merchboard_manage_creator_pricing`.
   - Det viser creatorens ordrelinjer med en ukendt udbetaling: salgsdato, nettobeløb, hvad der sker, andel, momsstatus og udbetaling bagefter.
   - Udbetalinger → Saldi linker til afsnittet.
2. **Tre slags udfyldning:**
   - et prisbillede med andel, men uden momsstatus, får momsstatus;
   - en linje uden prisbillede får et med den andel, der gælder for produktet nu (produktets egen markup eller creatorens);
   - et prisbillede fra ADR-047's trukne model uden andel erstattes på samme måde.
   - `captured_at` sættes til tidspunktet for udfyldningen.
3. **Momsstatus:** creatorens status ifølge momshistorikken (ADR-062 K06) på salgsdatoen, ellers "ikke momsregistreret". Admin kan i stedet vælge én status for alle linjerne.
4. **Rører aldrig:**
   - en linje med en afregnet række, fordi bilag aldrig ændres;
   - en designer-linje (ADR-080);
   - et prisbillede fra en anden creator, ordre, et andet produkt eller en anden valuta;
   - en linje uden gemt moms. Her er beløbet inkl. moms ukendt, så udbetalingen forbliver ukendt.
   - Kendte linjer og andre creators rører den heller aldrig.
5. **Bekræftelse:** admin skal bekræfte ("Jeg har tjekket linjerne").
   - Siden sender et fingeraftryk af listen. Har linjerne ændret sig, afvises det (`backfill_changed`).
   - Alt sker i én transaktion under låsen på creatoren.
6. **Audit:** `sales_line_pricing_backfilled` med antal pr. slags, momskilde og ordrelinjer. Ingen beløb og ingen kundedata.
7. **Fremover:** en ny ordrelinje får altid creatorens momsstatus, med "ikke momsregistreret" som standard (`SalesLinePricingRecorder`). Momsstatus er aldrig ukendt.

## Alternatives considered
- **Automatisk udfyldning uden visning:** fravalgt; udbetalinger må ikke ændre sig, uden at admin har set linjerne.
- **Flytte afregningsstarten forbi salgene:** muligt i forvejen, men så bliver salgene aldrig udbetalt via pluginet.

## Reason
Saldoen skal kunne blive kendt igen uden manuelle databaseændringer, men kun efter et bevidst og auditeret valg.

## Security
Kun med capability, nonce bundet til creatoren og fingeraftryk. Intet sendes ud, og WooCommerce ændres ikke.

## Consequences
- Andelen er den, der gælder nu, ikke nødvendigvis den, der gjaldt ved salget. Det står på siden, og admin bekræfter.
- Linjer uden gemt moms kan stadig ikke beregnes.

## Related
ADR-047, ADR-049, ADR-051, ADR-054, ADR-060, ADR-062, ADR-064

# ADR-091: Creators opretter sig selv og går live efter godkendelse

## Date
2026-11-06

## Status
Accepteret af projektejeren 2026-11-06 (fase 32). **Implementeret:** forhindringen i 32.2, oprettelsen i 32.4 og go-live i 32.5 (2026-11-06). Kategorien og tillægget sættes af WooCommerce-modulet bag grænsefladen `GoLiveShop`; ventende designs frigives via action `merchboard_creator_went_live`. Bevidst undtagelse fra "ingen offentlige endpoints" (SECURITY.md) og fra, at kun admin opretter creators (USER-ROLES.md). ADR-006, ADR-007 og ADR-020 er uændrede.

**Statusnote 2026-11-06 (review 32.7):**
- Linket i bekræftelsesmailen er WordPress' eget og virker i 24 timer, ikke 7 dage. Mailen siger det og henviser derefter til "Glemt din adgangskode?". Oprettelsen gemmes stadig i 7 dage.
- Bekræftelsen sker på `password_reset`, så den også virker, når adgangskoden vælges via WooCommerce.
- Oprydningen kører, også når selvoprettelse er slået fra igen. Den sletter kun en oprettelse, der stadig er ubekræftet i samme transaktion, så en bekræftelse samtidig aldrig mister sin bruger.
- Et godkendt design, der lige er sat til at vente, mens creatoren går live, anvendes med det samme.
- En inaktiv creator kan ikke godkendes til at gå live.
- **Kendte begrænsninger:**
  - "Se som creator" kan anmode om go-live på creatorens vegne. Det er bevidst, som andre handlinger i dashboardet; kun accepten af aftalen er spærret (ADR-092).
  - Rate limit bruger `REMOTE_ADDR`. Bag en proxy uden korrekt videresendt adresse deler alle besøgende samme grænse. **Løst i 2.2.1 (ADR-116):** rate limits tæller `ClientIp::address()`, som bruger `CF-Connecting-IP`, når forespørgslen kom fra Cloudflare.
- **Statusnote 2026-11-21 (sikkerhedstjek, ADR-116):** projektejeren valgte at beholde selvoprettelsen uden ekstra godkendelse. I stedet gælder kvoter for alle creators: 100 forhåndsvisninger pr. døgn, 500 MB upload-plads og 4 CVR-opslag pr. døgn. Creators, der ikke er live, deler højst halvdelen af sitets CVR-opslag.
  - Sletter admin en selvoprettet creator, før e-mailen er bekræftet, bliver den rolleløse bruger liggende. Admin kan slette den under Brugere.

## Context
- I dag opretter kun en administrator creators, og pluginet opretter aldrig WordPress-brugere.
- Pluginet skjuler intet i butikken. Selv en inaktiv creators kategori og produkter er synlige (ADR-076), og legacy-produkter må aldrig ændres (ADR-080 pkt. 7).
- Projektejeren vil have, at creators selv kan oprette sig, forberede deres shop og først blive synlige, når en administrator har godkendt, at de går live.

## Decision
1. **Til og fra:** indstillingen "Creators kan oprette sig selv" er slået fra som standard.
2. **Offentlig side** `/<dashboard-slug>/opret` i dashboardets standalone-shell med samme CSP.
   - Felter: creatornavn, brugernavn, e-mail, kanal-link, "Jeg er fyldt 18 år" og accept af aftalepapiret (ADR-092). Brugernavnet vælges af creatoren (projektejerens ønske 2026-11-06).
   - En logget ind bruger, der ikke er creator, kobles direkte. E-mailfeltet udelades.
3. **Konto:**
   - Pluginet opretter en WordPress-bruger uden rolle og en creator med status `active`, `awaiting_live` 1 og `agreement_required` 1.
   - Mailen "Bekræft e-mail og vælg adgangskode" bruger WordPress' eget link til ny adgangskode (`get_password_reset_key`).
   - Når adgangskoden er valgt første gang, er e-mailen bekræftet. Først da får brugeren rollen `merchboard_creator`, som er den eneste rolle, pluginet nogensinde giver. Uden rollen er der ingen adgang (ADR-006).
4. **Eksisterende konti (ændret af projektejeren 2026-11-06):** siden siger direkte, at e-mailen eller brugernavnet allerede er i brug, og beder om at logge ind og oprette sig derfra. Projektejeren har valgt det frem for, at ingen kan se, om en konto findes; WordPress' eget login og "Glemt adgangskode" afslører det i forvejen.
5. **Spam:** honeypot, mindste udfyldningstid, rate limit pr. hash af IP-adressen (5 pr. time) og pr. e-mail. Ingen CAPTCHA, fordi det er en ekstern tjeneste (ADR-016).
6. **Oprydning:** en ubekræftet oprettelse slettes efter 7 dage, både bruger, creator og accept. Det sker kun for brugere, pluginet selv har oprettet, som aldrig er bekræftet og ikke har fået andre roller.
7. **Live:** ny kolonne `awaiting_live` på `merchboard_creators` (0 som standard). Tidspunktet for go-live står på den godkendte anmodning.
   - Eksisterende creators og creators oprettet af admin er live fra oprettelsen.
   - En creator, der ikke er live, kan bruge dashboardet (profil, kategoriforslag, designer og alerts), men intet når butikken.
8. **Forhindring frem for filtrering:** en creator, der ikke er live, får aldrig:
   - en kategori-mapping;
   - en produktkobling (admin- eller kategorikilde);
   - en rabatkode;
   - et anvendt designer-produkt. Et godkendt design venter uden WooCommerce-produkt og uden medier.
   - Et kategoriforslag kan først godkendes efter go-live.
   - Oplæsning (ADR-089) åbner først, når creatoren er live.
   - Derfor er der intet at skjule i shop-lister, søgning, sitemaps, menuer, REST eller Store API.
9. **Gå live:** creatoren anmoder fra dashboardet, når den gældende aftale er accepteret. Admin godkender eller afviser med note på fanen "Go-live" under Forslag (`merchboard_manage_creators`).
   - **Godkendelse** sætter `awaiting_live` til 0 og sætter tillægget. Efter commit oprettes kategorien (ADR-093), og ventende designs anvendes.
   - Go-live sker kun én gang. At stoppe en creator sker som i dag med status `inactive`.
10. **Notifikationer:**
    - admin: ny creator og anmodning om at gå live;
    - creator: bekræft e-mail, godkendt og afvist.
11. **Audit:** `creator_signed_up`, `creator_signup_verified`, `creator_signup_expired`, `go_live_requested`, `go_live_approved` og `go_live_declined`.

## Alternatives considered
- **Skjule creatoren med filtre på butikkens forespørgsler:** fravalgt. Der er for mange veje (Store API, sitemaps, menuer, widgets og andre plugins), og legacy-produkter må ikke ændres.
- **En ny status `pending`:** fravalgt. `active` styrer adgangen til dashboardet (`CreatorContext`) og bør beholde sin betydning. Synlighed i butikken er et andet spørgsmål.
- **Invitationslink i stedet for åben oprettelse:** fravalgt af projektejeren.

## Reason
En creator skal kunne komme i gang uden admin, men butikken må ikke vise noget, før en administrator har sagt god for det.

## Security
- Formularen er det første offentlige skrivende endpoint. Det kræver nonce, rate limit, honeypot og validering i servicen.
- Der gives aldrig en rolle fra input. At en e-mail eller et brugernavn er i brug, vises på siden (projektejerens valg 2026-11-06, pkt. 4); rate limit gør det dyrt at prøve mange.
- Hashen af IP-adressen gemmes højst 24 timer.

## Migration/data implications
Migration 45:
- `awaiting_live` og `agreement_required` på `merchboard_creators`, begge 0 som standard, så eksisterende og admin-oprettede creators er live uden aftalekrav;
- tabellerne `merchboard_creator_signups` og `merchboard_go_live_requests`.

Alle slettes ved opt-in-afinstallation.

## Consequences
- Admin får en ny godkendelsesopgave.
- Ubekræftede konti forsvinder af sig selv.
- Projektejeren skal godkende aftaleteksten, før funktionen slås til.

## Related
ADR-006, ADR-007, ADR-016, ADR-020, ADR-026, ADR-033, ADR-076, ADR-077, ADR-080, ADR-083, ADR-089, ADR-092, ADR-093

# ADR-092: Aftalepapiret accepteres digitalt med versioner

## Date
2026-11-06

## Status
Accepteret af projektejeren 2026-11-06 (fase 32). **Implementeret i 32.3 (2026-11-06):** Indstillinger → Aftale, `/me/agreement`, boksen i dashboardet og spærringen af udbetalinger (`agreement_required`). **Ændrer ADR-061 pkt. 4 og 5:**
- Eksisterende creators skal ikke acceptere standardaftalen.
- Nye, selvoprettede creators accepterer den i Merch Dashboard.

ADR-061's øvrige punkter og forbehold er uændrede. Aftaleteksten er et udkast, indtil projektejeren eller en advokat har godkendt den.

**Statusnote 2026-11-06 (review 32.7):**
- En version gemmes med firmaoplysningerne udfyldt. Teksten, creators har accepteret, ændres derfor ikke, hvis oplysningerne ændres senere. Kladden beholder pladsholderne.
- "Admin kan sætte kravet på en creator" (pkt. 3) er ikke bygget. Kravet sættes kun ved selvoprettelse.

## Context
ADR-061 lagde aftaler og accepter uden for pluginet. Med selvoprettelse (ADR-091) skal en ny creator acceptere aftalepapiret, før samarbejdet starter. Det sker i pluginet. Udkastet bygger på den hidtidige samarbejdsaftale; se [features/creator-signup.md](features/creator-signup.md).

## Decision
1. **Versioner:** admin redigerer teksten under Indstillinger → Aftale og udgiver den som en ny version (`merchboard_agreement_versions`).
   - En udgivet version ændres aldrig.
   - Ved udgivelsen markeres, om ændringen er væsentlig.
   - Pluginet leverer et dansk udkast som standardtekst. Virksomhedens adresse og CVR står ikke i repoet; admin skriver dem ind.
2. **Accept:** `merchboard_agreement_acceptances` gemmer creator, bruger, version, tidspunkt og bekræftelsen af at være fyldt 18 år.
   - Tabellen får kun tilføjelser, og der er ingen tilbagetrækning.
   - "Se som creator" kan ikke acceptere.
3. **Hvem:**
   - Kun creators med `agreement_required` (selvoprettede) skal acceptere.
   - Eksisterende og admin-oprettede creators er undtaget. Admin kan sætte kravet på en creator.
4. **Ny version:**
   - En væsentlig ændring kræver ny accept af creators med kravet.
   - Uden den kan de ikke anmode om at gå live eller om udbetaling. Resten af dashboardet virker.
   - En mindre ændring vises bare, og creators får besked.
5. **Audit:** `agreement_published` (version og om ændringen er væsentlig) og `agreement_accepted` (version).

## Alternatives considered
- **Fast tekst i pluginet:** fravalgt af projektejeren; teksten skal kunne ændres uden ny pluginversion.
- **Alle creators accepterer:** fravalgt af projektejeren for eksisterende creators.

## Reason
Accepten skal kunne dokumenteres: præcis hvilken tekst, hvem og hvornår.

## Security
Teksten renses (`wp_kses_post`) og vises kun i dashboardet og på oprettelsessiden. Kun `merchboard_manage_creators` kan udgive.

## Migration/data implications
Migration 45: tabellerne `merchboard_agreement_versions` og `merchboard_agreement_acceptances`. De bevares ved opt-in-afinstallation, fordi de dokumenterer, hvad den enkelte creator har accepteret (som afregningsbilagene, ADR-059).

## Consequences
- Aftaleteksten er ikke juridisk gennemgået (som ADR-061's forbehold).
- Hvad en manglende accept betyder juridisk for allerede optjent provision, er stadig uafklaret (ADR-061, forbehold 4 og 5).

## Related
ADR-060, ADR-061, ADR-071, ADR-091

# ADR-093: Pluginet opretter creatorens produktkategori ved go-live

## Date
2026-11-06

## Status
Accepteret af projektejeren 2026-11-06 (fase 32). **Ændrer ADR-033 pkt. 1** ("Produktkategorierne selv slettes eller ændres aldrig") med én undtagelse: pluginet må oprette en kategori. Det sletter stadig aldrig en kategori.

**Statusnote 2026-11-06 (review 32.7):**
- En eksisterende kategori med samme navn under overkategorien genbruges kun, når den ikke har produkter og ikke tilhører en anden creator. Ellers ville en ny creator få gamle produkter. Admin vælger så et andet navn.
- Når kategorien er oprettet, frigives ventende designs, også hvis tillægget ikke kunne sættes. Admin får besked om at sætte tillægget under creatorens priser.
- "Prøv igen" vises for de 50 senest godkendte creators uden kategori. Ældre kobles manuelt under Kategorier.

## Context
En selvoprettet creator har ingen kategori, og pluginet må i dag ikke oprette en. Projektejeren vil ikke oprette den manuelt hver gang.

## Decision
1. **Indstilling:** "Overkategori for creators" (en `product_cat`). Uden den kan go-live ikke godkendes.
2. **Ved godkendelsen** af go-live (ADR-091 pkt. 9) opretter pluginet en kategori med det navn, admin godkender (som standard creatornavnet), under overkategorien.
   - WordPress laver slug'en.
   - Kategorien mappes til creatoren med den eksisterende service, så afstemningen (ADR-033) kører som ved en manuel mapping.
3. **Idempotent:** har creatoren allerede en mapping, oprettes intet. Fejler oprettelsen, viser admin-siden fejlen med "Prøv igen".
4. **Kategoriforslag** (ADR-077) skriver derefter til kategorien som i dag.

## Alternatives considered
**Admin opretter kategorien i WooCommerce og vælger den:** fravalgt af projektejeren.

## Reason
Én godkendelse skal gøre creatoren synlig uden manuelle trin.

## Security
Kun efter godkendelse med `merchboard_manage_creators` og nonce. Navnet renses med `sanitize_text_field`.

## Consequences
Kategoriplugins, der reagerer på nye kategorier (fx "CCMerch Kategoribannere"), ser kategorien som en almindelig ny kategori. Det verificeres i runtime-testen.

## Related
ADR-033, ADR-077, ADR-091

# ADR-094: Prisstigninger på grundprodukter varsles 14 dage før

## Date
2026-11-06

## Status
Accepteret af projektejeren 2026-11-06 (fase 32). **Implementeret i 32.6 (2026-11-06):** `BasePriceSchedule`; datoen er altid 14 dage fra gem, og priserne sættes ved første sidevisning efter datoen (højst én gang i timen). **Ændrer ADR-080 pkt. 10:** en ny grundpris gælder ikke længere altid med det samme.

**Statusnote 2026-11-06 (review 32.7):** prisvarslet gælder pr. pris, ikke hele prissættet:
- Kun de priser, der stiger, venter 14 dage (grundpris, en størrelses egen pris, ekstra stort eller lille område, en side, der bliver stor). Alt andet i samme gem gælder med det samme.
- En senere ændring fletter ind i planen. På datoen sættes kun de planlagte priser, så en lavere pris, der er gemt i mellemtiden, bliver stående.
- En fjernet størrelse er ikke en prisstigning.

**Statusnote 2026-11-06 (projektejerens ønske):** knappen **"Ændre pris nu"** på grundproduktet sætter en planlagt prisstigning med det samme:
- **Efter datoen** sætter den det, den automatiske kontrol ikke har nået endnu (fx fordi ingen har besøgt sitet siden).
- **Før datoen** tilsidesætter den varslet (projektejerens ønske samme dag). Bekræftelsen siger, at creators er lovet 14 dages varsel. Creators får den almindelige besked om, at prisen er ændret.
- **Rettigheder og audit:** handlingen kræver `merchboard_manage_designer` og nonce. Den auditeres som `designer_price_applied` med `manual` og `early`.
- **Forbehold:** aftalepapiret lover 14 dages varsel. Bruges knappen før datoen, holder pluginet ikke det løfte; det er administratorens ansvar.

## Context
Den hidtidige samarbejdsaftale lover skriftligt varsel 14 dage før en prisstigning. Projektejeren vil have, at det også gælder i aftalepapiret, og at pluginet sikrer det.

## Decision
1. **Omfang:** grundprodukternes priser, dvs. grundpris, pris pr. størrelse og priser for ekstra store og små områder.
2. **Stigning:** stiger blot én af priserne, gemmes hele det nye prissæt som en planlagt prisændring med en dato mindst 14 dage frem.
   - Creators med produkter eller designs på grundproduktet får besked med det samme, med før, efter og dato.
   - Designeren viser den kommende pris.
3. **På datoen** sætter et Action Scheduler-job priserne, og den eksisterende genberegning (ADR-080 pkt. 10) kører.
4. **Fald og uændrede priser** gælder med det samme som i dag.
5. Der kan kun være én planlagt ændring pr. grundprodukt. En ny erstatter den gamle, og den kan annulleres.
6. **Ikke omfattet:**
   - Legacy-produkternes priser sætter admin selv i WooCommerce (ADR-049). Varslet er en manuel pligt, som ADMIN.md beskriver.
   - Digitaliseringsgebyret (ADR-086) vises, før designet sendes.

## Alternatives considered
**Ændre aftaleteksten til "besked ved ændring":** fravalgt af projektejeren.

## Reason
Aftalens løfte skal holdes af systemet, ikke af hukommelsen.

## Consequences
- Et design, der godkendes inden datoen, får den nuværende pris og følger med ved prisændringen.
- Audit: `designer_price_scheduled`, `designer_price_schedule_cancelled` og `designer_price_applied`.

## Related
ADR-049, ADR-080, ADR-086, ADR-092

# ADR-095: Baggrundsfarve på AOP-produkter i produktdesigneren

## Date
2026-11-07

## Status
Accepteret af projektejeren 2026-11-07 (fase 33, plan godkendt samme dag). **Implementeret i 33.2–33.4 (2026-11-07, testet automatisk):** `BaseProduct::$background_color` (migration 46), `DesignValidator::background()`, `SubmissionFiles::used_sides()`/`designed_sides()`, fanen `BackgroundPanel`, `renderPrintFile( …, background )` og `duplicateObject()`.

**Statusnote 2026-11-07 (review 33.5):**
- **"Alle sider"** farver kun de sider med tryk, der hører til de valgte størrelser. Ellers ville en side for en størrelse, creatoren ikke sælger, tælle som design dér, og produktet blev afvist.
- **Farve på en broderet eller ukendt side** (fx en side, der senere bliver broderet) fjernes i stedet for at afvise hele designet. Editoren fjerner også farverne, når fluebenet er slået fra.
- **Migration 46** retter samtidig grundprodukternes nul-datoer fra 1.5.0 (se DATABASE.md). Supplerer ADR-080 og ADR-081 (flade sider).

**Kilde:** projektejerens eget modul `CCMerch-Elementor/aop-baggrund`, der er Lumise-snippet 31658 skilt ud til Fabric 5/6. Projektejeren gav 2026-11-07 eksplicit tilladelse til at læse netop den mappe som kilde. Det er en undtagelse fra Project Isolation (AI-DEVELOPMENT.md). Der læses kun, og der kopieres ingen Fabric-kode. Farveformlerne, standardfarverne og panelets felter genbruges; resten bygges native i designeren.

## Context
All-over-produkter (AOP), fx jerseys, printes over hele stoffet. Creators vil have en ensfarvet baggrund under designet i stedet for hvid. På ccmerch.dk gør Lumise-snippet'en det i dag. Projektejeren vil have funktionen direkte i Merch Dashboards designer, men kun på de grundprodukter, der er markeret til det.

## Decision
1. **Markering:** grundproduktet får fluebenet "Baggrundsfarve (AOP)" (kolonnen `background_color` i `merchboard_designer_bases`, schema-version 46). Det er fra som standard og sættes kun af admin (`merchboard_manage_designer`). Ændringen auditeres med grundproduktet.
2. **I designet:** farven gemmes pr. side på designets øverste niveau, `background: { "<side>": "#RRGGBB" }`.
   - Den er ikke et lag blandt designets objekter, så den kan ikke flyttes, vælges eller skjules, og den tæller ikke med i loftet på 100 objekter.
   - Designets stempel ændrer sig med farven, så gamle printfiler og mockups laves om.
3. **Serveren håndhæver:** `DesignValidator` beholder kun `background`, når grundproduktet har fluebenet, og kun for kendte sider, der ikke er broderede, med værdier på formen `#RRGGBB`. Uden fluebenet fjernes feltet ved næste gem.
4. **Brugte sider og pris** (projektejerens valg):
   - En side med kun en baggrund er brugt: den får printfil og mockup og skal dække størrelserne.
   - Den er gratis: prisen for ekstra områder og digitaliseringsgebyret regnes kun af sider med objekter.
5. **Printfil:** farven males over hele printfilen under objekterne. På flade sider (ADR-081) erstatter den den hvide baggrund i JPEG'en. Mockups, "Se det færdige produkt" og leverandørernes mockups følger med, fordi de bygger på printfilen.
6. **Designeren:** fanen "Baggrund" vises kun på markerede grundprodukter og kun for sider, der ikke er broderede. Den har:
   - 16 standardfarver, Hex, en farvevælger, RGB og CMYK (omregnet til RGB uden farveprofil, med en note om det);
   - "Alle sider" (sat som standard), "Brug farven" og "Fjern baggrund".

   Lærredet viser farven nederst over printområdet. Ændringer kan fortrydes som andre ændringer.
7. **Slås fluebenet fra,** bliver indsendte og godkendte designs, som de er, fordi printfilerne er gemt. Kladder mister farven ved næste gem.
8. **"Duplikér lag"** (projektejerens ønske samme dag): knappen laver en kopi af det valgte lag (nyt id) lige over originalen, forskudt lidt, og vælger kopien. Den gælder alle grundprodukter, kan fortrydes og følger loftet på 100 objekter pr. side. Et billede genbruger samme fil.

## Alternatives considered
- **Farven som et rektangel blandt objekterne** (som modulet): fravalgt. Kunden kan komme til at flytte eller skjule det, det tæller med i loftet over objekter, og en side med kun farve ville koste som et design.
- **Lumise-modulet indlejret uændret:** fravalgt. Det er bygget til Fabric 5/6 og eget panel, og projektejeren vil have det native.

## Reason
Én kilde til farven pr. side, som serveren kan kontrollere og printfilen kan bruge direkte.

## Security
Kun admin markerer grundprodukter. Farven kontrolleres server-side som `#RRGGBB` og kun på markerede produkter. Der er ingen nye endpoints; farven gemmes via den eksisterende `/me/designer`-route (`CreatorContext`).

## Consequences
- **CMYK** omregnes til RGB uden ICC-profil. Farven kan derfor afvige lidt i tryk, og panelet siger det.
- En helt ensfarvet printfil fylder lidt mere end en gennemsigtig.

## Related
ADR-080, ADR-081, ADR-085, ADR-086

# ADR-096: Farvedesigns, valgfrit produktbillede og "Kopiér design" i produktdesigneren

## Date
2026-11-07

## Status
Accepteret af projektejeren 2026-11-07 (fase 34, plan godkendt samme dag). Udgives i 1.7.0.

**Statusnote 2026-11-08 (kritisk fejl, rettet i trin 40.11):** fra 1.7.0 til 1.7.5 indeholdt den signerede printfil-rute `@` (`side@d1`). WordPress matcher REST-ruter med `@` som mønstrets afgrænser, så ruten matchede aldrig, heller ikke for fælles designs. Printful, Gelato og Prodigi fik derfor 404 på hver printfil, og mockups fra leverandørerne fejlede. Browserens billeder blev brugt i stedet. Testene kaldte rutens kode direkte og fangede det ikke. Linket bruger nu `.d1` (`side.d1`), og en test går gennem WordPress' egen rute-matching. Opgavernes interne nøgler beholder `@`.

## Context
I dag har et design én tegning pr. side, og den bruges til alle valgte farver. Projektejeren vil have, at:
- enkelte farver på samme produkt kan få deres eget design, fx sort og hvid med design A og orange med design B;
- creatoren selv kan vælge produktets primære billede (farve + side);
- creatoren kan kopiere et produkt som udgangspunkt for et nyt, også før det er godkendt;
- designeren har "Vælg alle" ved farverne og viser et objekts mål i cm.

## Decision
1. **Farvedesigns i designdokumentet** (stadig version 1). Feltet er valgfrit:
   ```json
   "designs": [{ "id": "d1", "colors": ["orange"], "sides": {…}, "background": {…}, "threads": {…} }]
   ```
   - Øverste niveau (`sides`/`background`/`threads`) er det **fælles design**. En farve uden eget design bruger det.
   - En farve hører til højst ét eget design. Der må være højst 8 egne designs. `stitch` er fælles for hele produktet.
   - Farver, der ikke er valgt, fjernes, og tomme designs slettes. Uden egne designs udelades feltet helt, så stemplet for eksisterende designs er uændret.
2. **Designeren:**
   - Som standard deler alle farver ét design.
   - Hver farve har et designvalg: "Fælles design", "Design 2" … eller "+ Nyt design". Et nyt design starter som en kopi af det, farven brugte. Flere farver kan dele et eget design.
   - Når en farve flyttes ind i et andet design, spørger designeren, hvordan de flettes:
     - brug måldesignet;
     - brug farvens design;
     - læg lagene sammen.
   - Alt kan fortrydes.
3. **Filer:**
   - Printfiler laves pr. design og side (`files.print` og `files.designs.{id}.{side}`, slot `print:<side>[:<id>]`).
   - Mockups er uændret pr. side og farve, fordi hver farve har præcis ét design.
   - Admin ser på ordren printfilerne for linjens farve og størrelse. Kan farven ikke afgøres, vises alle designs med farvenavn.
4. **Pris pr. farve** (projektejerens valg):
   - En farve får prisen for sit eget design. Ekstra trykområder regnes pr. design, som ved sider pr. størrelse (ADR-087, statusnote 2026-11-02).
   - Variationerne får farvens nøgle i meta.
   - Den pris, creatoren får oplyst (overskriften), er den højeste.
   - Digitaliseringsgebyret følger filen som hidtil (ADR-086), så en ny broderet tegning koster ét gebyr.
5. **Leverandørernes mockups laves pr. design** (projektejerens valg):
   - Printful: opgaver pr. design og størrelsesgruppe.
   - Gelato: placeholders pr. variant.
   - Prodigi: ét produkt pr. design.
6. **Produktbillede:**
   - Creatoren vælger farve og side i designeren. Valget gemmes i versionens kolonne `primary_image` (migration 47) og indgår ikke i stemplet.
   - Ved godkendelse bliver billedet produktets hovedbillede. Resten følger den hidtidige rækkefølge.
   - På et live produkt kan creatoren skifte billedet uden ny godkendelse (`POST /me/designer/products/{id}/image`). Det sorterer kun billeder, der allerede er godkendt og importeret.
   - Skiftet auditeres (`designer_primary_image_changed`). WooCommerces standardvariation sættes ikke.
7. **"Kopiér design":**
   - `POST /me/designer/products/{id}/copy` laver et nyt produkt, hvis første kladde er den nyeste version af originalen i enhver status. Det gælder også en indsendt eller afvist version.
   - Kopien får farver, størrelser, profit, design og produktbillede. Filer kopieres ikke.
   - Designet kontrolleres igen mod grundproduktet, som skal være aktivt.
   - Oprettelsen auditeres som `designer_product_created` med `copied_from`.
8. **Mål i cm og "Vælg alle":**
   - Designeren viser et objekts bredde og højde i cm ud fra sidens printstørrelse (`width_mm`/`height_mm` ved dpi), også mens objektet skaleres.
   - "Vælg alle" tilføjer de farver, der mangler, sidst i rækkefølgen.

## Alternatives considered
- **Et produkt pr. farvedesign:** fravalgt. Projektejeren vil have farverne på samme produkt.
- **Leverandørmockups kun for ét design:** fravalgt af projektejeren. Butikken skal se ens ud.
- **Højeste pris for alle farver:** fravalgt af projektejeren. Kunden betaler for det tryk, farven har.
- **Produktbilledet i designdokumentet:** fravalgt. Et skift ville ændre stemplet og kassere de uploadede filer.

## Reason
Farvedesigns bygger på samme model som sider pr. størrelse (ADR-087, statusnote 2026-11-02). Et design pr. farve kan derfor bruge de eksisterende regler for brugte sider, dækning og pris uændret.

## Security
- Alle nye endpoints er `/me`-scoped og finder creatoren via `CreatorContext` (ADR-007). Et fremmed produkt giver 404.
- Skift af produktbillede bruger kun godkendte vedhæftninger fra den live version.
- Designet kontrolleres på serveren: kendte farver, unikke id'er og højst 8 egne designs.

## Consequences
- Flere printfiler og flere opgaver hos leverandørerne for produkter med farvedesigns.
- Et produkt med farvedesigns kan ikke vises korrekt, hvis pluginet nedgraderes til 1.6, fordi priserne pr. farve gemmes i en ny form.

## Related
ADR-007, ADR-080, ADR-081, ADR-086, ADR-087, ADR-095

# ADR-097: "Vises på forsiden" vælges ved tilmeldingen og skrives på creatorens kategori

## Date
2026-11-07

## Status
Accepteret af projektejeren 2026-11-07 (fase 35, plan godkendt samme dag). Udgives i 1.7.1.

## Context
Bannerpluginet CCMerch Kategoribannere har feltet "Vises på forsiden" på en produktkategori: term meta `ccm_front_group` med værdierne `creator` (Content creator) og `community` (Forening & Community) (ADR-077). I dag sætter administratoren det i hånden, når en creator er gået live. Projektejeren vil have, at creatoren vælger det ved tilmeldingen (2026-11-07).

## Decision
1. **Valget:** siden `/<dashboard-slug>/opret` får feltet "Vises på forsiden" med to valg: "Content creator" (forudvalgt) og "Forening & Community". Mangler feltet (en gammel side i cache), gælder "Content creator". En ukendt værdi afvises.
2. **Lagring indtil go-live:** valget gemmes som creator meta `front_group` i samme transaktion som creatoren. En creator uden valg, fx én oprettet af administratoren, gælder som "Content creator". Ingen schemaændring (schema-version 47).
3. **Kun administratoren ændrer det:** creatoren kan ikke ændre valget bagefter. Der er ingen route, intet dashboardfelt og intet kategoriforslag til det. På fanen Go-live vises creatorens valg, og "Godkend" og "Prøv igen" har en liste "Vises på forsiden", forudvalgt med det. Administratorens valg gemmes og står i audit: `GoLiveApproved` og `CreatorSignedUp` har `front_group` i context, og en ændring ved "Prøv igen" giver `CreatorFrontGroupChanged` (`from`, `to`).
4. **Skrivning:** når go-live opretter creatorens kategori (eller genbruger en tom kategori med samme navn, ADR-093), skrives `ccm_front_group` på den, før den tilknyttes creatoren. Skrivningen kontrolleres ved at læse værdien igen. Lykkes den ikke, tilknyttes kategorien ikke, og administratoren får "kategorien kunne ikke laves" og kan prøve igen; den tomme kategori genbruges da.
5. **Kun den primære kategori:** go-live er det eneste sted, der skriver nøglen. Har creatoren allerede en kategori, skrives intet. En tom kategori med samme navn genbruges kun, når ingen creator har den; ellers skrives intet på den, og go-live giver "kategorien kunne ikke laves". Manuelt tilknyttede kategorier (ADR-033) og fremtidige underkategorier får aldrig værdien.
6. **Efter go-live** er kategorien sandheden: administratoren ændrer feltet på kategorien i WooCommerce (bannerpluginets eget felt). Merch Dashboard læser det ikke tilbage, og creator meta'en bruges kun, når kategorien oprettes.

## Alternatives considered
- **Administratoren vælger alene ved godkendelsen:** fravalgt; projektejeren vil have creatorens eget valg.
- **En kolonne i `merchboard_creator_signups`:** fravalgt; det kræver en migration og gælder ikke creators uden tilmelding.
- **Synkronisering fra kategorien tilbage til creatoren:** fravalgt; kategorien er sandheden efter go-live, og ingen anden del af pluginet bruger værdien.

## Reason
Valget hører til tilmeldingen, men værdien hører til kategorien, som først findes ved go-live. Creator meta bygger bro uden ny tabel.

## Security
Creatoren kan kun vælge mellem to faste værdier, og kun én gang. Kun administratorer med `merchboard_manage_creators` ændrer det. Pluginet skriver kun på den kategori, det selv opretter eller genbruger ved go-live.

## Consequences
- Eksisterende creators og kategorier røres ikke.
- Ændres valget på kategorien efter go-live, er creator meta'en forældet. Den vises kun på fanen Go-live, før kategorien findes.

**Statusnote 2026-11-08 (trin 35.5, review og runtime-test på Local):** et uafhængigt review fandt, at en tom kategori med samme navn, som en anden creator havde, fik værdien skrevet, før tilknytningen blev afvist. Det er rettet (pkt. 5), og testet. Desuden fjernes creator meta'en nu med en udløbet tilmelding, og en ændring ved "Prøv igen" auditeres. Runtime-testen på Local: tilmelding over HTTP som "Forening & Community" (en ukendt værdi afvist med dansk besked, valget bevaret), fanen Go-live med valget forudvalgt, godkendelse under en midlertidig overkategori og bannerpluginets felt på den nye kategori med "Forening & community" valgt. Testdata er fjernet igen.

**Statusnote 2026-11-08 (trin 35.7, 1.7.2):** efter projektejerens ønske hedder feltet på tilmeldingssiden "Hvad beskriver dig/jer bedst?" (ikke "Vises på forsiden"), og navnefeltet hedder "Creatornavn/Navn på forening/community". Overskriften er "Opret dig som creator eller forening/community". Kun teksterne ændres. Pkt. 1 gælder ellers uændret; fanen Go-live kalder stadig listen "Vises på forsiden", fordi den svarer til bannerpluginets felt.

## Related
ADR-033, ADR-077, ADR-091, ADR-093

# ADR-098: "Send til godkendelse" som popup med rækkefølge, hovedbillede og bekræftelse ved fortjeneste 0

## Date
2026-11-08

## Status
Accepteret af projektejeren 2026-11-08 (fase 36, plan godkendt samme dag). Udgives i 1.7.3.

## Context
Produktfanen i designeren blev for lang med mange farver (fx 23), fordi farvernes rækkefølge og produktbilledet lå dér; produktbilledet blev desuden vist både som liste og som galleri. På smalle skærme blev fanens indhold skåret af til højre (projektejerens skærmbillede 2026-11-08). Bekræftelsen ved "Send til godkendelse" var en boks over lærredet og viste prisen for den viste farves design, ikke den højeste pris (ADR-096 pkt. 4). Nye kladder starter med fortjeneste 0, og serveren tillader 0 (ADR-080), så en creator kunne sende et produkt uden fortjeneste uden at opdage det.

## Decision
1. **Popup ved send:** "Send til godkendelse" åbner en bred popup "Send til godkendelse" med:
   - **Farvernes rækkefølge** (ved mere end én farve): farve, navn, det design farven bruger (ved farvedesigns) og pile op/ned. Butikken viser farverne i den rækkefølge (ADR-081).
   - **Primært produktbillede i shoppen** (ved mindst to valg): galleriet fra ADR-096 pkt. 6. Et tryk gør billedet til produktets hovedbillede i shoppen, og det store billede viser "Hovedbillede i shoppen: <farve – side>". Uden valg gælder første farve og første side. Listen med de samme valg fjernes.
   - **Opsummering:** gebyret for broderi (som før), antal billeder og kundens pris inkl. moms, nu den højeste pris af designenes priser (ADR-096 pkt. 4).
   - "Send" og "Annullér". Annullér sender intet; valgene bliver i editoren og gemmes med næste gem eller send.
2. **Fortjeneste 0:** er fortjenesten 0, når creatoren trykker "Send", viser popuppen i stedet en bekræftelse: "Din fortjeneste er 0 kr. …. Vil du lægge produktet op uden fortjeneste?" med "Ja, send uden fortjeneste" og "Tilbage og sæt fortjeneste" (lukker popuppen og sætter fokus i "Din fortjeneste"). Fortjenesten tæller som 0, når prisen med creatorens værdi er den samme som med 0, så også en lille procent, der rundes væk.
3. **Produktfanen:** beholder navn, farver, "Vælg alle", syninger og størrelser. Ved mere end én farve vises "Design pr. farve" (farve, navn og designvalget), uden pile. Fanens indhold er aldrig bredere end fanen.
4. **Live produkter:** kortet "Produktbillede" på et live produkt er uændret (ADR-096 pkt. 6), men det store billede viser den samme tekst "Hovedbillede i shoppen: …".

## Alternatives considered
- **En ny fane "Produktbillede":** fravalgt af projektejeren; rækkefølge og hovedbillede er valg, der hører til, når produktet er færdigt.
- **Et afkrydsningsfelt ved fortjeneste 0:** fravalgt af projektejeren til fordel for en egen skærm.
- **Afvise fortjeneste 0 på serveren:** fravalgt; 0 er et gyldigt valg (ADR-080), fx til en forening.

## Reason
Valgene træffes ét sted, lige før designet sendes, med plads til et stort galleri. Bekræftelsen ved 0 fanger den hyppigste fejl uden at forbyde valget.

## Security
Kun browseren ændres. Serveren validerer stadig rækkefølge, farver og hovedbillede (`DesignerImages::valid`) og tillader fortjeneste fra 0. Ingen ny route, ingen ny data.

## Consequences
- Ingen schemaændring og ingen serverændring.
- Rækkefølgen ses først i popuppen; i produktfanen står farverne i deres valgte rækkefølge.

**Statusnote 2026-11-08 (trin 36.7, review):** et uafhængigt review fandt, at tastetryk i en popup nåede designeren bag den (fx Delete og Ctrl+Z ændrede designet under popuppen). Det er rettet i `Dialog` for alle popups, og testet. Desuden: knappen "Send til godkendelse" er ikke længere slået fra under popuppen, så fokus vender tilbage til den. Billederne tegnes ikke igen, når farverne flyttes. Fortjeneste 0 tjekkes på alle designs. Teksten siger "prisen uden fortjeneste" (ekstra områder kan koste). Escape på skærmen "Send uden fortjeneste?" virker som "Tilbage og sæt fortjeneste". Projektejeren tester på Local før commit.

## Related
ADR-080, ADR-081, ADR-096

# ADR-099: Udskæring på en side, så fx hoodiesnore ligger foran designet

## Date
2026-11-08

## Status
Accepteret af projektejeren 2026-11-08 (fase 37, plan godkendt samme dag). Udgives i 1.7.4.

## Context
På hoodies hænger snorene foran trykket. Projektejeren havde før en maske (`Mask.png`: gennemsigtig med uigennemsigtige sorte streger, hvor snorene er), så snorene kom foran designet på billedet. En side har i dag lagene baggrund, farvemaske, skygge og highlight (ADR-080); intet lag dækker designet. Projektejeren vil kunne uploade sådan en maske på admin-siden for alle grundprodukter, så lignende maskeringer altid kan laves (2026-11-08).

## Decision
1. **Laget "Udskæring" (`cutout`):** et valgfrit PNG-lag pr. side i skabelonens størrelse, uploadet på grundproduktets side som de andre lag (eller `mb_cutout` i en PSD). Hvor laget er uigennemsigtigt, vises produktfotoet (baggrund og farvet farvemaske, eller farvens eget foto) i stedet for designet; skygge og highlight lægges ovenpå som før. Kanterne følger lagets gennemsigtighed. Det gælder alle farver.
2. **Hvor:** på designerens lærred og i alle mockups, browseren tegner (billederne ved "Send til godkendelse", nærbilleder, galleriet "Primært produktbillede i shoppen" og "Se det færdige produkt" for broderede sider).
3. **Ikke i printfilen:** trykket er helt; snorene hænger over det. Heller ikke i leverandørernes egne fotos eller i mockup-PSD'er (dér lægges snore som lag over "design"-smart objectet).
4. **Versionen:** udskæringen er ikke en del af skabelonens version (som `scene.preview`). At tilføje, skifte eller fjerne den gør ingen ventende designs forældede. Godkendte produkter beholder deres billeder; udskæringen kommer med det næste design, der sendes.
5. **Data:** en ny nøgle i sidens lag i `views`-JSON'en; ingen migration (schema-version 47). En udskæring alene er ikke en skabelon: siden skal stadig have baggrund, farvemaske eller farvefoto.

## Alternatives considered
- **Et billede af snorene, der lægges ovenpå:** fravalgt; projektejerens maske er en form, og fotoets egne snore passer til hver farve.
- **Skære snorene ud af printfilen:** fravalgt; produktionen trykker hele motivet.
- **Fabrics `overlayImage` på lærredet:** fravalgt; lærredets transform er i printfilens pixels. Et lag over lærredet som skygge og highlight er enklere. Markeringshåndtagene kan derfor være skjult, hvor snorene er.

## Reason
Formen genbruger fotoet under designet, så snorene altid har produktets farve, og laget følger samme upload, størrelseskrav og adgang som de andre lag.

## Security
Samme regler som de andre lag: PNG, højst 8000 px, samme størrelse som skabelonen, kun `merchboard_manage_designer` uploader, og creatoren henter kun lag fra grundprodukter, de må se.

## Consequences
- Ingen schema- eller REST-ændring ud over den nye lagnøgle.
- Eksisterende produktbilleder ændres ikke.

**Statusnote 2026-11-08 (trin 37.11, review):** et uafhængigt review af fase 37 fandt, at lærredet i designeren viste den fælles baggrund i udskæringen i stedet for farvens eget foto (mockups var korrekte). Det er rettet og testet. Desuden: udskæringen på lærredet har nu hvid bund som mockuppen og de præfiksede mask-egenskaber til ældre browsere, og ændres et grundprodukts tags, mens en første godkendelse kører, får produktet dem bagefter (ADR-100).

## Related
ADR-080, ADR-085, ADR-096, ADR-098

# ADR-100: Produkttags fra grundproduktet

## Date
2026-11-08

## Status
Accepteret af projektejeren 2026-11-08 (fase 37, plan godkendt samme dag). Udgives i 1.7.4.

## Context
Nogle funktioner på produktsiden i butikken vælges ud fra WooCommerce-produkttags (`product_tag`). Designerprodukter får i dag kun kategori, billeder, attributter, varianter og pris (ADR-080 pkt. 6); ingen del af pluginet rører tags. Projektejeren vil vælge tags på grundproduktet, så alle dets produkter får dem, også dem der allerede er i butikken, uden at tags sat i hånden forsvinder, og kun admin skal se dem (svar 2026-11-08).

## Decision
1. **På grundproduktet:** feltet "Produkttags" viser de eksisterende produkttags med afkrydsning. Pluginet opretter, omdøber og sletter aldrig tags (ADR-033). Et ukendt tag afvises (`base_tag`). Ændringen auditeres i `designer_base_changed` og ændrer ikke grundproduktets version.
2. **Lagring:** `merchboard_designer_bases.tag_ids` (JSON-liste af term-id'er, NULL uden tags; migration 48).
3. **Butiksproduktet:** ved hver godkendelse får produktet grundproduktets tags. Pluginet husker de tags, det selv har sat (produktmeta `_merchboard_designer_tags`), og fjerner kun dem af dem, grundproduktet ikke har mere. Tags sat i hånden i WooCommerce bevares. Har admin selv sat et tag, som grundproduktet også har, og fjernes det fra grundproduktet, fjernes det også fra produktet.
4. **Produkter i butikken:** ændres grundproduktets tags, får hvert af dets designerprodukter i butikken de nye tags i baggrunden (et job pr. produkt, med samme lås og guard som omprisningen, ADR-080 pkt. 7). Legacy-produkter og andre produkter røres aldrig.
5. **Creatoren** ser og vælger ikke tags; de er ikke i REST-svarene.

## Alternatives considered
- **Tags pr. design ved godkendelsen:** fravalgt af projektejeren; tagget hører til produkttypen.
- **Overskrive alle tags ved hver godkendelse:** fravalgt; tags sat i hånden ville forsvinde.
- **Kun nye godkendelser:** fravalgt af projektejeren; eksisterende produkter skal have funktionerne med det samme.

## Reason
Grundproduktet er det sted, admin allerede styrer produkttypen fra, og den husker-hvad-vi-satte-regel bevarer manuelle tags uden at spore hvert tags kilde.

## Security
Kun brugere med `merchboard_manage_designer` vælger tags, og kun eksisterende `product_tag`-termer. Writeren skriver kun designerprodukter (ADR-080 pkt. 7).

## Consequences
- Schema-version 48 (automatisk migration).
- Ændringer af tags på et grundprodukt med mange produkter kører som baggrundsjob, ét produkt ad gangen.

## Related
ADR-033, ADR-080, ADR-093, ADR-099

# ADR-101: Creatorens kategori på øverste niveau, og kategoriforslag godkendt før go-live

## Date
2026-11-08

## Status
Accepteret af projektejeren 2026-11-08 (fase 38, plan godkendt samme dag). Udgives i 1.7.5.

## Context
Go-live (ADR-093) krævede en overkategori under Indstillinger → Aftale og afviste godkendelsen uden en ("Vælg overkategorien for creators under Indstillinger → Aftale, før du godkender."). Projektejeren meldte det som en kritisk fejl: creators har deres helt egen kategori, og standardkategorien skal ikke have en overkategori. Desuden kunne et kategoriforslag (beskrivelse, billede, bannere, link, sociale links) ikke godkendes, før creatoren havde en kategori, så forslag fra tilmeldingen ventede, til go-live var godkendt.

## Decision
1. **Overkategori er valgfri:** uden en opretter go-live creatorens kategori på øverste niveau. Feltet hedder "— Ingen (øverste niveau) —" som standard. Genbrug af en tom kategori med samme navn (ADR-093) gælder på det valgte niveau.
2. **Kategoriforslag før go-live:** godkender administratoren et forslag til et felt på kategorien, mens creatoren ikke er live og ingen kategori har, gemmes det som `accepted` (godkendt, venter på kategorien). Det auditeres (`category_proposal_approved` med `term_id` 0 og `waits_for: go_live`), og creatoren får "godkendt". Et billede bliver i forslagsmappen.
3. **Ved go-live** (`merchboard_creator_went_live`, efter kategorien er oprettet) skrives de ventende godkendte forslag på den nye kategori, hvert for sig: billeder kopieres til mediebiblioteket, forslaget bliver `approved`, og det auditeres med kategoriens `term_id`. Kan et ikke skrives (fx mangler bannerpluginet), venter det stadig og vises på fanen Kategoriforslag med "Skriv på kategorien".
4. **Et senere godkendt forslag** til samme felt erstatter et ventende godkendt (`replaced`); et nyt forslag, der afvises, rører det ikke.
5. **Creatoren** ser "Godkendt – vises, når din shop går live." ved feltet. En creator, der er live uden kategori (fx manuelt oprettet), får som før "ingen kategori".
6. **Bannerteksten** i dashboardet siger, at banneret vises i sin helhed og ikke beskæres (projektejerens ønske).
7. **Én mail ved "Godkend alle":** godkender administratoren alle en creators forslag på én gang, får creatoren én notifikation (klokke og mail), der nævner alle felterne, i stedet for én pr. forslag (projektejerens ønske 2026-11-08, for at undgå spam). En enkelt godkendelse giver som før én notifikation.

## Alternatives considered
- **Behold overkategori som krav:** fravalgt af projektejeren.
- **Opret kategorien allerede ved tilmeldingen:** fravalgt; intet af en creator, der ikke er live, når butikken (ADR-092).

## Reason
Kategorien findes først ved go-live, men beslutningen om forslagene kan træffes før. Status `accepted` bygger bro uden ny tabel.

## Security
Kun `merchboard_manage_creators` godkender og skriver. Skrivningen sker kun på creatorens egen kategori, som go-live har oprettet.

## Consequences
- Ingen schemaændring (`status` er `varchar(16)`; schema-version 48).
- `GoLiveException::PARENT_MISSING` afvises ikke mere.

**Statusnote 2026-11-08 (trin 38.6, review):** et uafhængigt review fandt bl.a., at et ventende godkendt forslag kunne overskrive en nyere godkendt værdi, og at creatoren ikke kunne rydde en værdi godkendt før go-live. Begge er rettet: en godkendelse erstatter altid et ventende godkendt forslag til feltet, og den ventende værdi tæller som den nuværende. På øverste niveau genbruges en eksisterende kategori med samme navn kun, når den hverken har produkter, underkategorier eller er butikkens standardkategori. Creatoren får "vises, når din shop går live" i notifikationen, og "Godkend alle" siger det samme.

## Related
ADR-077, ADR-091, ADR-092, ADR-093, ADR-097


# ADR-102: "Fyld/Tilpas", Prodigis forhåndsvisning, " - " i produktnavne og Prodigis katalog som oversigt

## Date
2026-11-08

## Status
Accepteret af projektejeren 2026-11-08 (fase 40, plan godkendt samme dag; " - " i navne og kataloget tilføjet samme dag). Eksperimentel: Prodigis forhåndsvisning er kun testet mod falske svar og afprøves på staging.

## Context
Under testen af Prodigi på staging (fase 39) ønskede projektejeren:
- **"Skalér til fuld":** Prodigi tilbyder at skalere filen (fill/fit/stretch), når et produkt oprettes hos dem.
- **Mockups før indsendelse:** Prodigi skal kunne lave billederne, før designet sendes til godkendelse.
- **" - " før creatorens tilføjelse** i produktnavnet, også for de produkter, der allerede findes.
- **Prodigis katalog direkte i admin-menuen,** som Printfuls og Printifys.

## Decision
1. **Fyld/Tilpas:** et valgt billede i designeren får "Fyld printfladen" (dækker hele printfilen, det, der stikker ud, beskæres) og "Tilpas til printfladen" (hele billedet inden for printfilen). Billedet centreres, rotationen nulstilles, spejlingen bevares, og det skaleres ens på begge akser. "Stræk" er fravalgt. Vi sender altid en færdig printfil til hele printfladen, så det virker for alle leverandører.
2. **Prodigis forhåndsvisning:**
   - Samme knap og dialog som Printfuls ("Se det færdige produkt"), og leverandøren nævnes aldrig.
   - Den første valgte farve på de brugte sider af dens design.
   - **Ingen nye kald:** kun de tilladte kald i ADR-084 pkt. 1 (`assets:ingest`, gemt produkt, binding, `mockups:fromProduct`, poll, download og sletning).
   - **Flowet drives af dashboardets polling** (`GET …/preview`) og ikke af et job. Prodigi kaldes højst hvert 5. sekund pr. forhåndsvisning, og tilstanden ligger i en transient pr. kladdeversion (2 timer).
   - Når billederne er hentet (som data-URL'er til dashboardets CSP), eller ved en fejl, slettes alt straks hos Prodigi. En ny start sletter en tidligere forhåndsvisning først.
   - Jobbet `merchboard_designer_prodigi_preview` sletter 30 minutter efter starten det, en opgivet forhåndsvisning efterlod. En nyere forhåndsvisning af kladden røres ikke.
   - Én start pr. kladde pr. minut, ellers `preview_busy`. En 429 giver "pending".
   - Dialogen venter nu op til 5 minutter (100 × 3 s) for alle leverandører.
3. **" - " i produktnavne:**
   - Et navn med tilføjelse er "Creator Grundprodukt - Tilføjelse" (`DesignerNames::SEPARATOR`), og en tilføjelse uden tekst giver "Creator Grundprodukt".
   - Bindestreger og mellemrum, creatoren selv har skrevet først i tilføjelsen, fjernes, så de ikke står dobbelt.
   - **Engangsjob:** efter opdateringen sætter jobbet `merchboard_designer_names` (startet én gang ved `admin_init`, option `merchboard_designer_name_format`) " - " ind i alle eksisterende produkters kladder, ventende og godkendte versioner.
     - Det kører 50 produkter ad gangen under produktets lås.
     - Produkter i butikken får det nye navn dér, kun via `WooCommerceDesignerWriter` på vagtens bevis, så legacy-produkter aldrig røres.
     - Navne uden tilføjelse, navne med " - " og navne fra før navnereglen bliver, som de er.
     - Et nyt navn, et andet produkt allerede har, springes over og logges.
     - Intet auditeres, som når en creators nye navn når produkterne.
4. **Prodigis katalog som oversigt:**
   - Fanen "Prodigis katalog" viser hele kataloget som kort (navn, kategori med sti, id), 48 pr. side, med søgning på alle ord og kategori med underkategorier (Prodigis eget filter).
   - Listerne caches i 12 timer.
   - Prodigi har ingen fotos i kataloget, så kortene har ingen billeder.
   - Produktets side viser farver, størrelser og printflader før importen.

## Alternatives considered
- **`mockups:fromConfig` til forhåndsvisningen:** fravalgt; den kan ikke vælge farve (ADR-084, statusnote 2026-11-04).
- **Forhåndsvisning som baggrundsjob:** fravalgt; dashboardet poller allerede, og et job ville kun forsinke billedet.
- **Navnene omdøbt i en migration:** fravalgt; produktnavne i butikken skrives kun gennem writeren (ADR-080 pkt. 7).

## Reason
Alt bygger på eksisterende flows: Printfuls forhåndsvisning, Prodigis mockups efter indsendelse, omdøbningen ved en creators nye navn og Printfuls katalogoversigt.

## Security
- Forhåndsvisningen er `/me`-scopet (ADR-007), og kun creatorens egen kladde kan vises. Printfiler forlader kun det private lager via signerede URL'er (ADR-081 pkt. 4).
- Oversigten kræver `merchboard_manage_designer` og laver kun `GET` mod kataloget.
- Navnejobbet skriver kun designerprodukter.

## Migration/data implications
- Ingen schemaændring (schema-version 48).
- Nye ting, der slettes ved opt-in-afinstallation: optionen `merchboard_designer_name_format` og jobbene `merchboard_designer_names` og `merchboard_designer_prodigi_preview`.
- Jobbet ændrer navnene på eksisterende produkter, også i butikken.

## Consequences
- Produktnavne i butikken skifter efter opdateringen.
- Prodigis forhåndsvisning virker kun på et site, Prodigi kan nå (ikke Local).
- Om Prodigis mockups koster penge, er stadig uvist.

**Statusnote 2026-11-08 (trin 40.7, review):** et uafhængigt review fandt bl.a. følgende, og det er rettet:
- **"Fyld" over serverens grænse:** "Fyld" kunne give en skala over 100, som serveren afviser. Skalaen er nu højst 100.
- **429 midt i forhåndsvisningen:** en 429 kunne efterlade et gemt produkt hos Prodigi. Nu genoptages flowet, og det tidligere produkt slettes først.
- **Afviste sletninger:** sletninger prøves hver for sig. Det, der ikke kunne slettes, prøves igen af jobbet (op til fem gange, ti minutter imellem).
- **Lås pr. kladde:** start og polling har en lås pr. kladde.
- **Færdige billeder:** de gemmes i ti minutter, så et tabt svar kan hentes igen.
- **Navnejobbet:**
  - beregner hvert navn i PHP og ser på alle kladder, ventende og godkendte versioner, ikke kun den nyeste;
  - skriver butikkens navn før versionerne;
  - holder navne inden for 120 tegn;
  - tæller først som færdigt, når sidste portion er kørt.

Kendt grænse: oversigten læser højst 1.000 produkter (Prodigi har 275).

**Statusnote 2026-11-08 (trin 40.10, rigtige kald mod Prodigi; alt testmateriale slettet igen):**
- **Filerne bliver aldrig behandlet færdigt:** filer, der sendes til Prodigi, kommer ikke videre end `processing`. Det gælder ingest af en fil fra stg og af en JPEG fra Wikimedia, en direkte upload (`POST /assets` + `PUT`, der svarer `ready`, hvorefter `GET` siger `processing`) og projektejerens egne filer fra 2023–2026. Prodigis `validate` siger "pixel dimensions are not available", og `mockups:fromProduct` svarer 404 "Asset … was not found", også efter 3½ minut. Prodigi er spurgt.
- **Varianter skal tilføjes for sig:** `POST /products` gemmer ikke `variants`. Projektejeren har godkendt `POST /products/{id}/variants` som tilladt kald (tilføjelse til ADR-084 pkt. 1). Koden tilføjer farverne med det, når det gemte produkt ikke har nogen.
- **Prodigis fejlbesked logges:** kald og Prodigis egen fejlbesked logges ved forhåndsvisningen og ved mockups efter indsendelse, så de kan læses i loggen (WooCommerce → Status → Logs, kilde merchboard).
- **En fil er klar, når dens mål kendes:** v5 siger aldrig `ready`, heller ikke for filer fra Prodigis eget dashboard. Store printfiler får deres mål efter 3–4 minutter (fx 7970 × 3910 px), og så går flowet videre. Også med færdigbehandlede filer svarer `fromProduct` dog 404 "Product … was not found" (også med andre id-former), og `fromConfig` svarer 500 (correlation id `1a12e8d8-36ad-4514-92ea-133528ec37e5`).
- **Mockup-API'et fejler hos Prodigi (samme aften, med projektejerens OK til én test-mockup på hans egen fil, som blev slettet igen):** også på en fil, Prodigis dashboard har lavet mockups af, svarer `mockups:fromProduct` 404 "Product … was not found" for et produkt, `GET` kan læse, og `mockups:fromConfig` svarer 500 `mockup_failed` (correlation id `3e35b2f5-4c2c-4579-92e8-806e37f0ffa7` og `6694fc88-9222-43d3-a772-a832e013d2ed`). Dashboardets mockups har scenerne `HeadOn` og `Angled` (og Tech/Close Up), intet `productId` og bygger på en transformation af filen. En transformation (`POST /assets/{id}/transformations`) hjalp ikke. Fejlen ligger hos Prodigi; vi venter på deres svar.

**Statusnote 2026-11-28 (Prodigi bad om payloads; nye kald med projektejerens OK og nøgler, alt slettet igen):** `mockups:fromConfig` virker nu i både live og sandbox. En uploadet fil er `ready` med det samme. Kaldet `{"catalogueVariantId":"GLOBAL-GAMINGMAT","printArea":"default","scene":"default"}` svarer 202 og giver en færdig mockup på ca. 20 sekunder (live correlation id `415ede2f-9699-4003-8ac1-9967c4221bf3`, sandbox `e19cd62b-2331-4d3c-9a8b-08ac8bd04884`). Prodigis spec beskriver nu 409 `asset_not_ready`, mens filens forhåndsvisning laves, og så gentages kaldet efter et par sekunder (set i sandbox). Den beskriver også 422 `mockup_unavailable`. Pluginet bruger stadig `fromProduct`, som ikke er testet igen. Et skifte til `fromConfig` kræver projektejerens OK, og `fromConfig` kan ikke vælge farve.

**Beslutning 2026-11-28 (fase 62, version 2.7.0, projektejerens OK: "Det kunne være fint at skifte"):**
- **Afprøvet samme dag i sandbox, alt slettet igen:**
  - `fromProduct` fejler stadig, også med `catalogueProductSlug`: først 404 "Asset … was not found", efter filens forhåndsvisning 404 "Product … was not found".
  - `fromConfig` på Bella 3001-t-shirten giver 422 `mockup_unavailable` i scenerne default, HeadOn, Angled, Flat, Front, Model og Lifestyle.
  - `assets:ingest` er `ready` med det samme.
  - En mockup overlever sin fil: `DELETE /assets/{id}` svarer 204, men mockuppen kan stadig læses, indtil den slettes for sig.
- **Tilladte kald (pkt. 1) fra 2.7.0:**
  - katalogkaldene som før;
  - `POST /assets:ingest`, `GET` og `DELETE /assets/{id}`;
  - `POST /assets/{id}/mockups:fromConfig`, `GET` og `DELETE /assets/{id}/mockups/{mockupId}`;
  - `DELETE /products/{id}`, kun for produkter, som en version før 2.7.0 har gemt.

  `POST /products`, varianter og bindinger bruges ikke længere.
- **Én mockup pr. side og SKU:** farver, der deler en SKU, deler mockuppen i Prodigis egen farve (projektejerens valg: "Brug Prodigis alligevel").
- **Prodigis svar:**
  - 409 `asset_not_ready` giver et nyt forsøg efter 10 sekunder.
  - 422 `mockup_unavailable` beholder creatorens billede for den side uden fejl og uden mail. Forhåndsvisningen kan derfor blive færdig uden billeder, og dashboardet siger det.
  - En mockup er `completed` med `result.url` 5–26 sekunder før billedet findes. Adressen svarer 404 `BlobNotFound` så længe. Pluginet ser det som "ikke klar endnu" og prøver igen ved næste kig.
- **Scener på gaming-måtten (afprøvet i sandbox 2026-11-28):** `default` (= `HeadOn`), `Angled`, `HeadOnTech` (med tastatur og mus), `AngledTech` og `CloseUp`. `Tech`, `Close Up`, `Lifestyle`, `Flat` og `Rolled` giver 422. Admin vælger scenerne på grundproduktet (trin 62.4, projektejerens valg 2026-11-28). Den første valgte scene erstatter sidens billede, og hver af de andre bliver et ekstra butiksbillede (`_scene-<n>` pr. farve). Uden valg bruges Prodigis standard (forfra). Er ingen valgt, sendes intet til Prodigi, og "Se det færdige produkt" vises ikke.

**Beslutning 2026-11-28 (fase 63, version 2.8.0, projektejerens ønske: "eventuelt være sådan at den laver en standard form den skærer ud fra per scene"):** Prodigis mockups gemmes i butikken som PNG uden baggrund.
- **Fast form pr. SKU, printflade og scene:** formen laves af en mockup af et ensfarvet referencebillede (magenta, i printfilens størrelse). Den mockup klippes fra kanten med den eksisterende udklipning (`ImageProbe::cutout()`), og formen gemmes på grundproduktet (`prodigi_masks`). Hver mockup i scenen får formens gennemsigtighed. Designet ændrer derfor aldrig, hvad der skæres væk. Tre mockups af HeadOn havde måtten på nøjagtig de samme pixels (runs/2026-11-28-prodigi-cutout).
- **Nyt tilladt kald (tilføjelse til pkt. 1):** `POST /assets` og en `PUT` af filen til den upload-adresse, Prodigi svarer med. Kun til referencebilledet, og kun til Prodigis egne værter (`prodigi-v5-func-live.azurewebsites.net`, som Prodigi brugte 2026-11-28 i live og sandbox, eller `*.prodigi.com`), fordi nøglen sendes med. Referencen og dens mockup slettes igen som designets.
- **Aldrig en fejl:** en reference, Prodigi afviser, en mislykket reference-mockup eller en form, der ikke kan gemmes, efterlader blot billederne med baggrund. En scene uden baggrund (CloseUp) gemmes som "ingen form" og prøves ikke igen.
- **Lyse produkter:** en pixel mere end 16 lysere end baggrunden hører altid til produktet (baggrunden er højst 12 lysere, hvid 23), så et hvidt produkt ikke skæres væk (review 63).
- **Forhåndsvisningen** beholder baggrunden (hurtig JPEG). Admin kan lave formerne forfra på grundproduktet (auditeret som `designer_base_changed` med `prodigi_masks`).

**Beslutning 2026-12-01 (fase 64, version 2.9.0):** tre designs på live fik `prodigi_failed` med tom detalje på `POST …/mockups:fromConfig`, fordi kaldet aldrig fik et HTTP-svar (timeout eller afbrudt forbindelse), og opgaven opgav ved første forsøg. Nu:
- WordPress' egen fejlbesked logges som detalje (højst 300 tegn, nøglen erstattes af `[redacted]`).
- Et kald uden svar prøves igen efter 30 sekunder, højst 3 gange i træk pr. opgave. En runde med svar nulstiller tællingen, og `MAX_POLLS` begrænser stadig hele opgaven.
- **Statusnote 2026-12-29 (3.0.4):** Prodigis mockupopgave opgives efter 30 minutter fra første runde (`MAX_WAIT`); `MAX_POLLS` (200) er kun et loft over runderne. Før gav den op efter 40 runder, og runder på 10 sekunder, mens Prodigi lavede printfilens forhåndsbilleder, kunne slutte den efter cirka 7 minutter. Er tiden gået, bruges de færdige mockups, og dem, Prodigi aldrig gjorde færdige, udelades som en scene uden mockup. Opgaven fejler kun, hvis ingen af designets er færdige, og loggen nævner SKU, scene og status eller printfilernes status.
- **Statusnote 2026-12-30 (3.0.4):** Prodigi tog designets printfil ind ("ready"), men lavede aldrig dens forhåndsbilleder, så hvert mockupkald fik 409 `asset_not_ready` i 30 minutter. Et uigennemsigtigt ark i printfeltets størrelse gav mockups på ca. 20 sekunder. Til mockups (opgaven og forhåndsvisningen) henter Prodigi derfor printfilen med `look=mockup`: `SignedPrintFiles` svarer med en PNG-kopi lagt på hvid, uden gennemsigtighed, højst 3000 px på den lange led (filer over 40 mio. pixel sendes som de er). Ordrernes printfil er uændret, og et grundprodukt med gennemsigtigt ark (`prodigi_sheet`) får filen som den er.
- `fromConfig` får 30 sekunders timeout (andre kald 15).
- Fik Prodigi et kald, hvis svar gik tabt, kan en ekstra mockup blive liggende hos Prodigi. Det accepteres.

## Related
ADR-080, ADR-081, ADR-084, ADR-087

# ADR-103: Egen login-skærm, flere logoer, favicon og app-ikon til MitCCMerch

## Date
2026-11-09

## Status
Accepteret af projektejeren 2026-11-09 (fase 41, plan godkendt samme dag). Afløser ADR-042 pkt. 5 (én logovariant), 8 (kun login-handlingen), 10 (kun fire præsentations-hooks), 11 (forbud mod `login_url`/`lostpassword_url`) og 13 (glemt adgangskode og reset i standarddesign). ADR-042 pkt. 1–4, 6, 7, 9, 12 og 14 gælder fortsat.

## Context
Projektejeren vil have en helt egen login-oplevelse til MitCCMerch, der ikke ligner WordPress' standard-login. Fase 21 gav kun logo og farver på selve login-skærmen.

Projektejerens valg 2026-11-09:
- **Placering:** `wp-login.php`, omklædt.
- **Hvem:** kun MitCCMerch-login.
- **Tilpasning:** layout, baggrund, tekster, farver, logo og links.
- **Skærme:** login, glemt adgangskode, ny adgangskode og logget ud.

Samtidig ønskede projektejeren:
- et større logo i MitCCMerch, valgfrit uden den lyse plade;
- et logo til mørke temaer, et login-logo, et favicon og et app-ikon til hjemskærmen.

## Decision
1. **WordPress bevarer hele login-flowet:**
   - formular, POST-mål, adgangskoder, cookies, test-cookie, fejl, 2FA/CAPTCHA/lockout-plugins, nonces, redirects, logout og nulstilling.
   - Merch Dashboard håndterer aldrig adgangskoder og kalder aldrig `wp_signon()`.
   - Ingen egen login-rute, ingen JS på login-siden og ingen hooks på `authenticate`, `wp_login`, `login_init`, `secure_signon_cookie` eller `login_errors`.
   - `login_form_*` bruges kun som passiv observatør (ingen output, redirect eller exit), som i ADR-042.
2. **Konteksten "MitCCMerch"** styrer kun udseendet, aldrig adgang:
   - **Login:** handlingen `login`, ikke interim-login, og en `redirect_to`, der består `DashboardRoute::dashboard_url_for()` (som i dag). Det dækker også "logget ud".
   - **Kvitteringen efter glemt adgangskode:** WordPress' egen handling `checkemail` (observatør `login_form_checkemail`), kun med `checkemail=confirm` og samme `redirect_to`-betingelse som login. Andre kvitteringer, fx `registered`, forbliver WordPress' egne. (Tilføjet 2026-11-09 efter den visuelle kontrol, der viste, at WordPress kører kvitteringen som sin egen handling og ikke som `login`.)
   - **Glemt adgangskode:** handlingerne `lostpassword`/`retrievepassword` med markøren `merchboard=1`. Linket "Glemt adgangskode?" får markøren via `lostpassword_url`, kun i kontekst, og peger på WordPress' egen side (ikke WooCommerce'), så nulstillingsmailen bruger `wp-login.php`. Formularen bærer markøren videre (skjult felt via `lostpassword_form`). Efter afsendelsen fører `lostpassword_redirect` til kvitteringen med dashboardets `redirect_to`.
   - **Ny adgangskode:** handlingerne `rp`/`resetpass`, når brugeren fra linket eller WordPress' egen reset-cookie (`login:key`) er knyttet til en creator, også en ventende tilmelding. Kun brugernavnet læses; nøglen bruges aldrig (WordPress validerer den selv og sender ugyldige links videre). Efter nulstillingen fører "Log ind" til den brandede login (`login_url`, kun i kontekst).
   - **Uden kontekst:** alt andet (admin-login, kunders login, `register`, `confirm_admin_email`, interim-login) er WordPress' standard.
3. **Opbygning** med WordPress' egne hooks:
   - `login_header` og `login_footer` lægger layoutet om WordPress' uændrede `#login`-formular (et panel med baggrund, overskrift, tekst og links);
   - `login_message` sætter overskrift og velkomsttekst foran WordPress' egen besked;
   - `login_enqueue_scripts` står for CSS og de escapede indstillinger som custom properties;
   - `login_head` står for favicon og app-ikon;
   - `login_body_class`, `login_headerurl` og `login_headertext` bruges som i dag.
   - Al output escapes. Farver er valideret hex, og URL'er i CSS må kun indeholde rene URL-tegn.
4. **Tilpasning** under Merch Dashboard → Indstillinger → fanen "Branding" (egen formular, nonce, `merchboard_manage_settings` før nonce, audit `settings_updated`), gemt i én option `merchboard_branding`:
   - **Login:**
     - layout "Delt skærm" eller "Centreret kort";
     - baggrundsbillede og -farve;
     - panelets tekst- og accentfarve, hvor accenten skal have kontrast mindst 4,5:1 mod hvid knaptekst;
     - login-logo;
     - overskrift og velkomsttekst til de fire skærme (ren tekst, højst 80 og 300 tegn; tomt giver den oversatte standardtekst);
     - links: "Bliv creator" (kun når tilmelding er åben), support (https eller mailto med label) og "Tilbage til butikken".
   - **MitCCMerch:**
     - logostørrelse Lille 32 px, Mellem 48 px eller Stor 64 px (højst 40 px på små skærme);
     - lys plade på mørke temaer til/fra;
     - logo til mørke temaer, der bruges uden plade.
   - **Ikoner:** favicon (kvadratisk, mindst 48 px) og app-ikon (kvadratisk, mindst 180 px, anbefalet 512) samt app-navn (standard: sitets navn).
   - **Billeder:** alle billeder valideres som logoet (ADR-042 pkt. 3: offentlig vedhæftning, PNG/JPEG/WebP med matchende endelse, same-origin) med grænser pr. type. Baggrund er højst 3000 px, mellem 1:3 og 3:1 i forhold.
5. **Favicon og app-ikon:**
   - **Favicon** vises i MitCCMerch (dashboard, ingen adgang og tilmelding) og på den brandede login. Uden eget favicon bruges WordPress' sideikon, hvis sitet har et.
   - **App-ikon:** `<link rel="apple-touch-icon">` og et web-manifest på `/<slug>/manifest`. Manifestet er offentligt, har ingen service worker og ingen offline-funktion, og indeholder navn, ikon, `start_url` = dashboardet, `display: standalone` og farver.
   - Dashboardets CSP får `manifest-src 'self'`.

## Alternatives considered
- **Egen login-side:** fravalgt af projektejeren og i ADR-042 (A1/A2), fordi 2FA, CAPTCHA, lockout og WAF ikke dækker en ny endpoint.
- **Branding af alle login på sitet:** fravalgt; kun MitCCMerch-login ændres.
- **PWA med offline-funktion:** fravalgt; kun ikon og manifest.

## Reason
`wp-login.php` har hooks nok til at lægge et helt eget layout om formularen, uden at login-sikkerheden ændres. Glemt adgangskode og reset kan brandes uden at stole på input som adgang, fordi konteksten kun styrer udseendet.

## Security
- Ingen adgangskode passerer pluginets kode. Markøren og `redirect_to` er kun betingelser for udseendet; `redirect_to` valideres af `dashboard_url_for()` og udskrives aldrig.
- Reset-nøglen læses aldrig. At en reset-side er brandet, viser kun, at linket hører til en creator, og WordPress viser kun siden for et gyldigt link.
- Tekster er ren tekst (`sanitize_text_field`, længdegrænser) og escapes ved output. Links er kun https eller mailto (`esc_url`).
- Manifestet er en statisk JSON uden persondata, med `nosniff`, `noindex` og `Content-Type: application/manifest+json`.

## Migration/data implications
Ingen schemaændring. Ny option `merchboard_branding` med autoload, fordi den læses på hver side i MitCCMerch. Den slettes ved opt-in-afinstallation. Det eksisterende logo bliver i `merchboard_settings`.

## Consequences
- CSS'en afhænger af WordPress' login-markup og skal tjekkes ved hver WordPress-version (ADR-042 pkt. 14).
- "Glemt adgangskode" fra MitCCMerch bruger WordPress' egen side, også når WooCommerce er aktivt.
- Hook-vagterne i testene tillader de nye hooks og forbyder fortsat dem i pkt. 1.

## Related
ADR-006, ADR-026, ADR-042, ADR-043, ADR-091

# ADR-104: Creatorens egne stamdata til afregning, bekræftet før første udbetaling

## Date
2026-11-09

## Status
Accepteret af projektejeren 2026-11-09 (fase 42, plan godkendt samme dag). **Ændret samme dag (pkt. 11):** ingen bekræftelse af en administrator, og en privatpersons CPR-nummer gemmes krypteret i stamdata; pkt. 1, 2, 4–8 og opbevaringen i pkt. 9 gælder kun, som pkt. 11 beskriver. Afløser to implementeringsvalg i ADR-062 K09 ("stamdata kræves ikke for at gennemføre en payout" og "creatoren kan ikke selv se eller redigere stamdata uden for sine bilag") og statusnoten 2026-10-18 "CVR udskudt" for så vidt angår registrering af CVR/SE-numre. K09's feltliste, snapshot og bilag er uændrede.

## Context
Stamdata til afregningsbilag (ADR-062 K09: juridisk navn, adresse og CVR/SE-nr.) registreres i dag kun af en administrator, og et bilag uden stamdata viser dem som "Ikke registreret". Projektejeren ønsker (2026-11-09), at creatoren selv udfylder dem, at de bekræftes før første udbetaling, og at første udbetaling udskydes, til de er bekræftet. Et CVR-felt er ønsket; et automatisk opslag i CVR-registret kommer senere.

Projektejerens valg 2026-11-09:
- Creatoren kan anmode om første udbetaling, når stamdata er indsendt; udbetalingen venter (beløbet er reserveret), til stamdata er bekræftet.
- Bekræftede stamdata kan creatoren selv rette; rettelsen godkendes, og indtil da bruges de bekræftede. Senere udbetalinger stoppes ikke af en rettelse.
- Stamdata udfyldes på siden Udbetalinger i MitCCMerch, med en besked øverst, så længe de mangler før første udbetaling.

## Decision
1. **Lager:** creatormeta `billing_details` er fortsat de *bekræftede* stamdata, som bilagene kopierer (K09). Ny creatormeta `billing_submission` holder creatorens indsendte udgave (værdier, status `pending` eller `changes_requested`, tidspunkt og administratorens note). Ny creatormeta `billing_confirmed` holder tidspunkt og administrator for bekræftelsen. Ingen schemaændring.
2. **Status:** `missing` (intet bekræftet og intet indsendt), `submitted` (venter på bekræftelse), `changes_requested` (administratoren har bedt om rettelser med en note) og `confirmed` (evt. med en ny indsendelse, der venter). Stamdata, en administrator selv har registreret, tæller som bekræftede: et gem på creatorens side sætter `billing_confirmed`, og tidligere registrerede, ikke-tomme `billing_details` uden flag tæller også som bekræftede.
3. **Felter:** som K09. I creatorens formular er juridisk navn, adresselinje 1, postnummer, by og land påkrævet; adresselinje 2 og CVR/SE-nr. er valgfri. Et CVR/SE-nr. er otte cifre (mellemrum fjernes); der slås intet op i CVR-registret. Formularen sender altid alle felter, så et registreret nummer aldrig slettes af et manglende felt. Bankoplysninger er ikke stamdata og gemmes fortsat aldrig (ADR-056).
4. **Første udbetaling:** gælder kun en creator uden afregningsbilag (`PayoutRepository::has_settlement_documents()`).
   - **Anmodning:** med status `missing` afvises den med `billing_details_required` (409). Med `submitted` eller `changes_requested` modtages den og venter.
   - **Gennemførsel:** `PayoutDecisions::complete()` og `PayoutGiftCards::register()` afviser `billing_details_unconfirmed`, før bilaget udstedes, så længe stamdata ikke er bekræftet. Payouten forbliver `pending`. Tjekket sker i transaktionen efter creatorens rækkelås, som saldotjekket (ADR-055).
   - Senere udbetalinger påvirkes ikke af en ventende rettelse; bilaget bruger de bekræftede stamdata.
5. **Bekræftelse:** fanen "Stamdata" under "Forslag" (`merchboard_approval_tabs`) viser de indsendte værdier ved siden af de bekræftede med de ændrede felter markeret. "Bekræft" skriver dem til `billing_details`, sætter `billing_confirmed` og rydder indsendelsen; "Bed om rettelser" kræver en note. Kun `merchboard_manage_payouts`; capability før nonce før service; samme lås- og transaktionsrækkefølge som udbetalinger.
6. **Creatorens API:** `GET /me/billing-details` (status, bekræftede værdier, indsendelse og note, om første udbetaling kræver bekræftelse, og om en udbetaling venter) og `POST /me/billing-details` (indsend). `/me`-scoped (ADR-007); POST er blokeret under "Se som creator".
7. **Notifikationer (ADR-079):** `admin_billing_details_submitted` til administratorer; `billing_details_confirmed` og `billing_details_changes_requested` (vigtig, med administratorens note) til creatoren. Mails nævner aldrig adresse eller CVR/SE-nr.
8. **Audit:** `billing_details_submitted`, `billing_details_confirmed` og `billing_details_changes_requested` med navnene på de ændrede felter og, ved rettelser, noten; aldrig værdierne.
9. **CVR eller CPR (projektejerens tilføjelse 2026-11-09):** stamdata får typen "registreret virksomhed" eller "privatperson" (`type`: `business`/`private`).
   - **Registreret virksomhed:** CVR/SE-nr. er påkrævet.
   - **Privatperson:** intet CVR-nr.; i stedet kræves CPR-nummeret ved hver udbetalingsanmodning, fordi udbetalingen skal indberettes (projektejerens gengivelse af skatteindberetningsloven § 4; ikke vurderet af revisor eller advokat). Formularen forklarer hvorfor og anbefaler at oprette en personligt ejet mindre virksomhed (PMV), fordi det er gratis, og bruge dens CVR-nr. i stedet (projektejerens ønske og oplysning).
   - **Opbevaring (projektejerens valg):** CPR-nummeret gemmes aldrig i stamdata. Det krypteres sammen med udbetalingens betalingsoplysninger (ADR-056, `MERCHBOARD_PAYOUT_KEY`; for gavekort i sin egen krypterede post) og slettes, når udbetalingen er behandlet (gennemført, afvist eller annulleret), som betalingsoplysningerne. Uden nøgle kan en privatperson ikke anmode om en udbetaling.
   - **Adgang (projektejerens valg):** det fulde nummer ses kun af en administrator med `merchboard_manage_payouts` og `merchboard_view_payout_details`, og hver visning auditeres (uden nummeret), sammen med betalingsoplysningerne under "Vis fulde betalingsoplysninger". Ellers vises det ikke; der gemmes ingen maskeret udgave.
   - **Aldrig:** på afregningsbilag, i audit, logs, mails, notifikationer eller REST-svar til creatoren.
   - **Format:** ti cifre (bindestreg og mellemrum fjernes) med en gyldig dato i de første seks; modulus 11 kontrolleres ikke (bruges ikke af alle numre).
   - Stamdata uden type (registreret før fase 42) kræver intet CPR-nr., før typen er valgt.
10. **Statusnote 2026-11-09 (uafhængigt review):** CPR-kravet følger den *bekræftede* type; en ventende indsendelse tæller kun, så længe ingen type er bekræftet, så en ventende ændring til "virksomhed" aldrig slår CPR-kravet fra. En udbetaling til en bekræftet privatperson uden CPR-nummer (anmodet før typen var valgt) kan ikke gennemføres (`cpr_missing`) og afvises, så creatoren anmoder igen. En beslutning gælder kun det, administratoren så: versionen dækker indsendelsens status og de bekræftede stamdata, og "Bekræft" efter "Bed om rettelser" afvises. Stamdata med kun en type tæller ikke som udfyldt. Creatorens formular behandler stamdata fra før fase 42 med CVR-nr. som "registreret virksomhed", så nummeret ikke går tabt. CPR-nummeret afvises også i afvisningsbegrundelser på gavekort. CVR-opslag tælles pr. dansk døgn og er spærret under "Se som creator". Ved en fejl i en transaktion ryddes creatorens meta-cache. Vejledningen til indberetning siger, at der skal indberettes, før udbetalingen registreres, fordi CPR-nummeret derefter slettes.
11. **Statusnote 2026-11-09: ingen bekræftelse, CPR i stamdata (projektejerens beslutning):** projektejeren ønskede efter testen på stg ("Vi skal have fjerne bekræftelse fra stamdata / Samtidig mangler vi CPR nummer feltet") og valgte "Ingen admin-bekræftelse" og "I stamdata, gemt krypteret". Det afløser bekræftelsesflowet i pkt. 1, 2, 4–8 og opbevaringen i pkt. 9:
   - **Gælder straks:** creatorens `POST /me/billing-details` skriver direkte til `billing_details` og sætter `billing_confirmed` (tidspunkt og den bruger, der gemte). Der er ingen indsendelse, ingen fane "Stamdata" under "Forslag" og ingen "Bed om rettelser". Status er `missing` eller `confirmed` ("gemt"). En gammel `billing_submission` slettes ved næste gem og ved afinstallation.
   - **Første udbetaling:** kræver kun udfyldte stamdata (mere end typen), både ved anmodning (`billing_details_required`) og gennemførsel (`billing_details_unconfirmed`, fx hvis en administrator har tømt dem). Uændret: gælder kun en creator uden afregningsbilag.
   - **CPR-nummeret** angives i stamdataformularen, når creatoren ikke er registreret virksomhed. Det krypteres med `PayoutCipher` (ADR-056, `MERCHBOARD_PAYOUT_KEY`) og gemmes som creatormeta `billing_cpr` (ciffertekst og nøgle-id); uden nøgle kan det ikke gemmes (`unavailable`). Det vises aldrig igen for creatoren (kun "gemt"), og det skal kun skrives for at ændre det. Skifter creatoren til "registreret virksomhed", slettes det.
   - **Ved hver udbetaling** kopieres nummeret krypteret ind i udbetalingens betalingsoplysninger (som før) og slettes derfra, når udbetalingen er behandlet; stamdata beholder det. Anmodningsformularen spørger ikke længere om det. En privatperson uden gemt (eller læsbart) CPR-nummer kan hverken anmode eller få gennemført (`cpr_missing`).
   - **Adgang og "aldrig"** som pkt. 9: kun administratorer med `merchboard_manage_payouts` og `merchboard_view_payout_details` ser det (auditeret), sammen med betalingsoplysningerne; aldrig på bilag, i audit, logs, mails, notifikationer eller REST-svar.
   - **Notifikationer og audit:** `billing_details_confirmed` og `billing_details_changes_requested` er fjernet (32 creator- og 13 admintyper). `admin_billing_details_submitted` hedder nu "Stamdata ændret" og linker til creatorens side. Auditten `billing_details_submitted` ("Stamdata gemt af creatoren") har feltnavnene, også `cpr`, aldrig værdierne; de to andre audithandlinger bevares kun for historikken.

## Alternatives considered
- **Spærre selve anmodningen, til stamdata er bekræftet:** fravalgt af projektejeren; anmodningen må gerne ligge og vente.
- **Låse stamdata efter bekræftelse:** fravalgt; creatoren retter selv, og en administrator godkender.
- **Opslag i CVR-registret nu:** udskudt; kræver en særskilt ADR for en ekstern tjeneste.

## Reason
Bilagene får rigtige stamdata fra start, uden at administratoren skal indsamle dem, og en fejl opdages før første bilag udstedes. Reservationen i `pending` (ADR-055) gør, at en ventende første udbetaling ikke kræver et nyt flow.

## Security
- Creatoren kan kun se og indsende sine egne stamdata (CreatorContext, whitelist af felter); kun en administrator bekræfter.
- Værdierne logges og auditeres aldrig og står aldrig i mails eller notifikationer.
- Felterne valideres på serveren (længder, ingen kontroltegn, otte cifre for CVR/SE).

## Migration/data implications
Ingen schemaændring. To nye creatormeta-nøgler, som slettes ved opt-in-afinstallation sammen med anden creatormeta (ADR-059). Eksisterende stamdata tæller som bekræftede.

## Consequences
- ADR-062 K09's implementeringsvalg om, at stamdata ikke kræves, og at creatoren ikke kan se dem, gælder ikke længere.
- CVR/SE-numre må registreres af creatoren og administratoren; formatet kontrolleres, men opslaget kommer i en senere fase med egen ADR.
- Creatorer uden afregningsbilag skal have bekræftede stamdata, før deres første udbetaling kan gennemføres.

## Related
ADR-007, ADR-055, ADR-056, ADR-058, ADR-059, ADR-060, ADR-062, ADR-077, ADR-079, ADR-092

# ADR-105: Opslag i CVR-registret gennem cvrapi.dk ("Udfyld fra CVR-nummer")

## Date
2026-11-09

## Status
Accepteret af projektejeren 2026-11-09 (ønske i fase 42: "implementere en mulighed for CVR API kald gennem https://cvrapi.dk/ … en knap til 'udfyld fra CVR nummer'"). Godkender cvrapi.dk som ekstern tjeneste (CLAUDE.md: eksterne tjenester kun via ADR). Udfylder den API-fase, som statusnoten "CVR udskudt" (ADR-062) og ADR-104 pkt. 9 henviser til, for creatorens stamdata. Udstederens CVR-nr. slås ikke op.

## Context
Creatoren udfylder selv stamdata (ADR-104). En registreret virksomhed skal angive CVR/SE-nr.; navn og adresse står i CVR-registret. cvrapi.dk (CVR API ApS, Aarhus) gengiver data fra Det Centrale Virksomhedsregister (Erhvervsstyrelsen). Vilkår læst 2026-11-09 (https://cvrapi.dk/terms, i kraft fra 24. maj 2019, og /documentation):
- `GET https://cvrapi.dk/api?search=<cvr>&country=dk` (version 6, JSON); valgfri `token`.
- User-Agent skal indeholde virksomhedsnavn, projektnavn og en kontaktperson (telefon eller e-mail); standard-UA afvises (`INVALID_UA`), og misvisende UA kan udelukkes.
- 50 gratis opslag pr. dag (`QUOTA_EXCEEDED`); grænsen må ikke omgås. Kommerciel brug er tilladt; data må ikke sælges videre.
- Fejl: `QUOTA_EXCEEDED`, `BANNED`, `INVALID_VAT`, `NOT_FOUND`, `INTERNAL_ERROR`, `INVALID_UA`. Svarfelterne er ikke dokumenteret ud over enkelte navne (`zipcode`, `cityname`).
- Ingen garanti for oppetid.

## Decision
1. **Knappen** "Udfyld fra CVR-nummer" ved CVR-feltet i creatorens stamdata (kun "registreret virksomhed"). Den udfylder navn, adresse, postnummer, by og land i formularen; creatoren kan rette dem, og intet gemmes, før formularen sendes til bekræftelse som hidtil (ADR-104). En administrator bekræfter stadig. (Statusnote 2026-11-09: der er ingen bekræftelse længere, ADR-104 pkt. 11; intet gemmes, før creatoren gemmer formularen.)
2. **Kun serveren kalder cvrapi.dk** (`GET /me/billing-details/cvr/{cvr}`, `/me`-scoped), aldrig browseren: kun HTTPS, timeout 5 sekunder, ingen redirects, kun CVR-nummeret (otte cifre) sendes.
3. **User-Agent:** `<virksomhedsnavn> - Merch Dashboard - <kontakt-e-mail>` fra Indstillinger → Virksomhedsoplysninger (`company_name`, `company_email`). Mangler en af dem, er opslag ikke tilgængeligt, og knappen vises ikke.
4. **Grænser:** svar caches i 24 timer pr. CVR-nr. (også "ikke fundet"); højst 40 opslag mod cvrapi.dk pr. døgn for hele sitet og 10 pr. creator, så grænsen på 50 aldrig nås (fra 2.2.1, ADR-116: 4 pr. creator, højst 20 for creators, der ikke er live, og atomisk talt). Ved `QUOTA_EXCEEDED` stoppes opslag resten af døgnet.
5. **Svaret valideres:** kun navn, adresse, postnummer og by læses som korte tekster (samme regler som stamdata); alt andet ignoreres. Et svar uden navn er "ikke fundet". Reklamebeskyttelse og ejere bruges ikke.
6. **Fejl** vises som faste tekster (ikke fundet, ugyldigt nummer, for mange opslag, tjenesten svarer ikke); formularen kan altid udfyldes i hånden.
7. **Logning:** kun fejlkoder, aldrig CVR-numre eller svar. Ingen audit for opslag (intet gemmes).

## Alternatives considered
- **Erhvervsstyrelsens egen CVR-distribution (system-til-system):** kræver aftale og adgangsoplysninger; fravalgt nu.
- **Opslag i browseren:** ville sende creatorens IP til tredjepart og kræve CSP-undtagelse; fravalgt.

## Reason
Færre tastefejl i stamdata og hurtigere bekræftelse, uden at admin-bekræftelsen eller ADR-104's regler ændres.

## Security
- CVR-numre og virksomhedsdata er offentlige; for en PMV er navnet en persons navn, som allerede er offentligt i registret. Kun CVR-nummeret sendes; intet om creatoren.
- Svaret er utroværdigt input og valideres som stamdata, før det vises.
- Ruten kræver creator-adgang og er begrænset pr. creator og pr. site.

## Migration/data implications
Ingen schemaændring. Cache og tællere ligger i transients, der udløber af sig selv inden for et døgn.

## Consequences
- Afhængighed af en ekstern tjeneste uden garanti; formularen virker uden den.
- Projektejeren skal have virksomhedsnavn og kontakt-e-mail udfyldt. Svarfelterne er ikke dokumenteret af cvrapi.dk og verificeres på stg.
- Flere end 40 opslag pr. døgn kræver en aftale med cvrapi.dk (token) og en ny beslutning.

## Related
ADR-062, ADR-104

# ADR-106: Twitch-login for kunder og rabat til Twitch-subscribers

## Date
2026-11-10

## Status
Accepteret af projektejeren 2026-11-10 (valgene i ROADMAP "Community Features" pkt. 3 og planen for fase 43). Udvider ADR-066 (Twitch som ekstern service) med kunde-login og subscription-opslag og udvider ADR-080 pkt. 8 (rabat af creatorens fortjeneste) til alle produkttyper for denne rabat.

**Statusnote 2026-11-15 (ADR-111):** produktsiden viser rabatten pr. tier under prisen, og Twitch-kortet i kurv og kasse er et moderne kort (skabelon) i stedet for en WooCommerce-notits, placeret over produkterne i kurven og over "Faktureringsoplysninger" i kassen.

**Statusnote 2026-11-11 (review i 44.9; erstatter "Lagring" i pkt. 7, hvor de afviger):** `sub_discount` gemmes med fortegn, så en linjes rækker summerer til den rabat, linjen stadig har. En refundering eller tilbageførsel bærer −S i forhold til det, den tager tilbage. Et nyt salg (en annulleret ordre, der betales igen) bærer derfor S igen, så creatoren også betaler rabatten anden gang; før betalte virksomheden den. En række efter at en administrator har fjernet rabatten fra ordren bærer −S (højst rækkens beløb), så creatorens fortjeneste ender som uden rabat. Rækkernes fortjeneste og udbetaling gemmes stadig, så SQL-summerne er uændrede.

**Statusnote 2026-11-10 (projektejerens valg under trin 43.5; erstatter pkt. 3, hvor de afviger):** rabatten opsættes som **kampagner**.
- En creator kan have op til 20 kampagner samtidig. Hver har et navn, en procent pr. tier, alle egne produkter eller udvalgte (højst 500), slået til/fra og en valgfri periode (første og sidste dag, hele dage i sitets tidszone). Om gifted subs tæller, gælder for alle creatorens kampagner.
- Kampagner, der er slået til, og hvis perioder mødes: et produkt kan kun være i én kampagne med udvalgte produkter, og der kan kun være én kampagne for alle produkter.
- På et produkt går en kampagne med udvalgte produkter forud for kampagnen for alle produkter.
- **Max-procent:** ved gem afvises en procent over creatorens laveste fortjeneste-% blandt kampagnens produkter (alle creatorens produkter for "alle"). Fortjeneste-% er creatorens fortjeneste på en vare til 100 kr. (andelen eller designerproduktets fortjeneste ÷ listepris), rundet ned til to decimaler. Både fortjeneste-% og procenterne pr. tier har op til to decimaler og vises med decimaler, når de ikke er hele (fx "Højst 16,67 %"; projektejerens krav 2026-11-10). Loftet pr. linje (pkt. 4) gælder stadig, fx når et nyt produkt med lavere fortjeneste kommer til senere.
- Ordrelinjen gemmer også, hvilken kampagne der gav rabatten (`_merchboard_sub_campaign`).

**Statusnote 2026-11-11 (ADR-108):** en global knap under Indstillinger → Community (slået fra som standard) lukker rabatten for hele butikken, og creatoren har en samlet til/fra-knap (`enabled`) over kampagnerne.

## Context
Projektejeren vil, inspireret af Fourthwall, give creatorens Twitch-subscribers en automatisk rabat på creatorens produkter. Det kræver to ting: kunden skal bevise sin Twitch-konto, og abonnementet på creatorens kanal skal tjekkes.

Twitch tilbyder `GET https://api.twitch.tv/helix/subscriptions/user` (`broadcaster_id`, `user_id`). Kaldet bruger kundens eget user access token med scope `user:read:subscriptions`. Svaret er:
- 200 med `tier` (`1000`, `2000` eller `3000`; Prime giver `1000`) og `is_gift`;
- 404, når kunden ikke subscriber.

Creatorens kanal-id kendes kun, når creatoren har forbundet Twitch (`channel:bot`, ADR-066).

I dag deles en rabat på et almindeligt andelsprodukt mellem virksomhed og creator, fordi fortjenesten er en andel af det betalte (ADR-049). Kun designerprodukter tager rabatten af creatorens fortjeneste først (ADR-080 pkt. 8).

## Decision
1. **Twitch-brugen udvides (ADR-016, ADR-066):**
   - Nyt endpoint `GET helix/subscriptions/user` og nyt scope `user:read:subscriptions`, kun med kundens eget token.
   - Samme Twitch-app (Client ID og Secret) og samme callback-URL (`merchboard/v1/alerts/twitch/callback`), så appens redirect-URI ikke skal ændres.
2. **Kundens login (OAuth authorization code):**
   - Login starter fra `GET merchboard/v1/shop/twitch/login` med en nonce og et fast mål (`cart` eller `checkout`). Returadressen er altid butikkens kurv eller checkout.
   - `state` er tilfældig, kan kun bruges én gang og er gyldig i 10 minutter. Den bindes til WooCommerce-sessionens kunde-id og desuden til WordPress-brugeren, når kunden er logget ind. Bot- og kanal-flowet binder i stedet til et WordPress-login.
   - Kundens access token holdes kun i WooCommerce-sessionen, krypteret (`ChatCipher` med eget domæne), og bruges kun til subscription-opslag. Refresh-tokens gemmes aldrig. Er tokenet udløbet, skal kunden logge ind igen.
   - Er kunden logget ind i butikken, kan kontoen huskes i user meta `merchboard_twitch_customer`, med kun Twitch-id og -login. Ved et nyt besøg kræver tjekket ét klik ("Tjek min subscription"), og der gemmes ingen langtidsnøgle.
   - "Log ud fra Twitch" sletter sessionens Twitch-data og den huskede konto.
3. **Creatorens indstillinger** gemmes i creator-meta `twitch_sub_discount`:
   - om rabatten er slået til;
   - procent pr. tier (1, 2 og 3; 0–100 %);
   - om gifted subs tæller;
   - om rabatten gælder alle creatorens produkter eller udvalgte (højst 500, kun egne produkter).

   Rabatten kan kun slås til, når creatorens Twitch-kanal er forbundet. Chatbeskederne kan stadig være slået fra.
4. **Rabatten i kurven** er en virtuel kupon af egen type (`merchboard_twitch_sub`) med den reserverede kode `merchboard-twitch-sub`. Pluginet tilføjer og fjerner den selv.
   - Den gælder kun linjer, som creatoren ejer, inden for creatorens valg af produkter, og kun når kunden har en gyldig tier på creatorens kanal. Gifted subs tæller efter creatorens valg. Andre creatores linjer får ingen rabat.
   - Rabatten pr. enhed er procenten af linjeprisen før kuponer (også når prisen er en tilbudspris), men højst creatorens fortjeneste pr. enhed (`CreatorProfitDiscount::per_unit()`).
   - **Bedste rabat vinder pr. linje:** kuponen beregnes sidst. Har andre kuponer givet mindre end subscriber-rabatten på linjen, fylder den op til subscriber-rabatten. Har de givet mere, giver den intet.
   - Bruger kunden creatorens egen kode (ADR-068), får creatorens linjer ingen subscriber-rabat, fordi linjerne er udelukket fra regnskabet.
   - Den reserverede kode kan ikke bruges som creatorkode eller kampagnekode.
5. **Gentjek:** lige før ordren oprettes, spørges Twitch igen.
   - Har en tier ændret sig, eller er tokenet udløbet, genberegnes kurven, og kunden ser den nye pris, før der betales.
   - Svarer Twitch ikke, fjernes subscriber-rabatten, og kunden får besked.
6. **Ordren gemmer:**
   - Pr. linje: subscriber-rabatten i betalt grundlag, altså inkl. moms ligesom linjens `net + tax` (`_merchboard_sub_discount`), samt tier og procent.
   - Pr. ordre: kundens Twitch-id og login, tidspunktet for tjekket og tier pr. creator (`_merchboard_twitch_sub`).
   - Genberegner en administrator ordren, bevares kupontypen og det frosne beløb.
7. **Regnskab: creatoren betaler hele subscriber-rabatten (S) på alle produkttyper.**
   - **Lagring:** `merchboard_sales_tax` får kolonnen `sub_discount` (migration 49). Alle rækker af en linje med subscriber-rabat får den sat: S på linjens første positive række og 0 på de øvrige (se statusnoten om fortegn). Rækkernes fortjeneste og udbetaling gemmes i `designer_profit` og `designer_payout`, som designerrækker allerede gør. De to kolonner betyder fremover "rækkens gemte fortjeneste og udbetaling".
   - **Salg:** fortjeneste = `max( 0, f( betalt + S ) − S )`. f er linjens normale regel uden subscriber-rabat: andelen (ADR-049) eller designerreglen i eller uden for kampagne (ADR-080). Virksomhedens del ændres derfor ikke af subscriber-rabatten, og creatorens fortjeneste bliver aldrig negativ.
   - **Refundering:** linjens fortjeneste tages tilbage i forhold til den refunderede andel af det betalte (`DesignerRowAmounts::refund()`), så en helt refunderet linje ender på 0.
   - **Udbetaling (ADR-064):** fortjenesten, når creatoren var momsregistreret. Ellers fortjenesten uden salgets moms (fortjeneste × net ÷ betalt), som for designerrækker.
   - Rækker uden subscriber-rabat beregnes uændret. Ældre rækker har `sub_discount` NULL.
8. **Visning:**
   - Kunden ser et kort med "Log ind med Twitch" i kurv og checkout, både klassisk og med blokke.
   - Ordrehistorikken og afregningsbilaget viser subscriber-rabatten.
   - Kunder ser aldrig navne på produktionspartnere.
9. **Audit:** handlingen `twitch_sub_discount_changed` registrerer feltnavnene. Der kommer ingen nye notifikationer. Ændringer blokeres under "Se som creator".

## Alternatives considered
- **Negativt gebyr (fee):** linjebeløbene ændres ikke, så virksomheden ville betale hele rabatten. Fravalgt.
- **Prisændring i kurven:** ville ændre logikken for tilbudspriser (kampagner) og creatorkoden. Fravalgt.
- **Gemme kundens refresh-token** for automatisk tjek: det ville give varig adgang til kundens Twitch. Fravalgt af projektejeren.
- **Creatorens kanal fra det godkendte Twitch-link:** det beviser ikke, at kanalen er creatorens. Fravalgt af projektejeren.

## Reason
En automatisk rabat, der kun kan bruges af rigtige subscribers, uden at virksomhedens del eller andre creatores fortjeneste påvirkes.

## Security
- Kundens token forlader aldrig serveren. Det krypteres i sessionen, logges aldrig og gemmes aldrig varigt.
- `state` kan kun bruges én gang og er bundet til kundens session. Returadressen er fast.
- Twitch-id, login og tier er persondata. De gemmes på ordren og på den huskede konto, eksporteres og slettes med WordPress' privacy-værktøjer og slettes ved opt-in-afinstallation. Projektejeren skal nævne Twitch-login i privatlivspolitikken (det er ikke juridisk vurderet).
- Kun kundens Twitch-id og creatorens kanal-id sendes til Twitch.

## Migration/data implications
Migration 49 tilføjer `sub_discount decimal(19,4) NULL` på `merchboard_sales_tax`. Nye data:
- creator-meta `twitch_sub_discount`;
- user meta `merchboard_twitch_customer`;
- ordre-meta `_merchboard_twitch_sub`;
- linje-meta `_merchboard_sub_*`.

Eksisterende rækker beregnes uændret.

## Consequences
- Twitch-appen skal have scope `user:read:subscriptions` tilladt. Det er standard for alle apps.
- Et rigtigt login kan kun testes på et site med HTTPS (stg).
- Fase 44 (Twitch-gifting) genbruger kundens login.

## Related
ADR-016, ADR-049, ADR-064, ADR-066, ADR-068, ADR-078, ADR-080

# ADR-107: Twitch-gifting (gaver i creatorens stream)

## Date
2026-11-10

## Status
Accepteret af projektejeren 2026-11-10 (valgene i ROADMAP "Community Features" pkt. 2 og under "Fase 44"). Udvider ADR-066 med `GET helix/streams` (om creatoren er live) og bruger chatbottens eksisterende chat-webhook (EventSub `channel.chat.message`) til `!enter` og `!gift`-kommandoer. Bygger på kundens Twitch-login fra ADR-106.

**Statusnote 2026-11-11 (projektejerens valg før testen på stg):** en **testtilstand pr. creator**, som kun en administrator med `merchboard_manage_creators` slår til og fra på creatorens redigeringsside. I testtilstanden regnes creatoren som live, når Twitch-kanalen er forbundet: gaveknappen vises, og gaver startes og trækkes i chatten uden en stream (Twitch-chatten virker også offline). Feltet `test_mode` gemmes i creator-meta `twitch_gifting`; creatorens egen formular og en pause fra chatten bevarer det. Ændringen auditeres som `twitch_gifting_changed` med feltet `test_mode` og administratoren som aktør. Siden advarer, mens testtilstanden er slået til, og creatorens dashboard viser den. Risiko: står den slået til i produktion, kan kunder købe gaver, mens creatoren er offline, og gaverne trækkes i en tom chat.

**Statusnote 2026-11-11 (projektejerens ønsker før testen på stg; erstatter pkt. 5 og 6, hvor de afviger):**
- **Bekræftelse i chatten:** botten bekræfter dem, der skriver `!enter`: den første med det samme, derefter de nye deltagere og dem, der skriver `!enter` igen ("Allerede med"), i én samlet besked højst hvert 10. sekund. Beskeden holder sig under Twitchs 500 tegn; navne, der ikke kan være der, tælles ("og 3 flere"). Creatoren kan slå det fra på gifting-siden (`confirm` i creator-meta `twitch_gifting`, slået til som standard). Bekræftelserne sendes under en navngiven databaselås pr. gave (`GET_LOCK`), så to samtidige webhook-kald aldrig bekræfter samme navn to gange. Et job (`merchboard_gift_confirm`) og hver chatbesked sender dem, der venter.
- **Ventetid før vinderen:** når vinduet lukker, sender botten først de sidste bekræftelser og "Tilmeldingen er lukket! Vinderen af … findes om 10 sekunder …", og vinderen offentliggøres 10 sekunder senere. Lukkebeskeden kommer altid før vinderen, også når et job kører for sent. Uden deltagere kommer beskeden om det med det samme som før.
- **Gavesiden:** linket åbner en side for sig (uden temaet) med præmien, vinderen, fristen og knappen "Log ind med Twitch". Først knappen (`&merchboard_gift_redeem=1`) kræver Twitch-login og kommer tilbage til sig selv, så gaven hentes lige efter login. Er man logget ind med en anden Twitch-konto, siger siden det og tilbyder at logge ud. Siden sendes uden cache, `noindex` og `Referrer-Policy: no-referrer`, fordi tokenet står i adressen.

**Statusnote 2026-11-11 (ADR-108):** en global knap under Indstillinger → Community (slået fra som standard) sætter gifting på pause for hele butikken: ingen nye køb eller vinduer, men åbne vinduer trækkes, og vindere kan hente gaven.

**Statusnote 2026-11-11 (projektejerens ønsker, påmindelser og links):**
- **Påmindelser:** botten minder chatten om `!enter`, når halvdelen af vinduet er tilbage, når en fjerdedel er tilbage, og 10 sekunder før tilmeldingen lukker ("⏰ 15 sekunder tilbage! …"). En påmindelse, der ville komme højst 3 sekunder fra en anden, udelades, så korte vinduer ikke får beskeder tæt efter hinanden.
  - Er vinduet over 75 sekunder, kommer der også en påmindelse, når tre fjerdedele er tilbage.
  - Påmindelserne sendes af et job pr. påmindelse (`merchboard_gift_remind`) og af enhver chatbesked, hvis et job er forsinket.
  - **Uret (efter testen på stg):** Action Scheduler kører højst én gang i minuttet og kun med trafik, så i en stille chat kom påmindelserne først efter vinduet. Mens et vindue er åbent, kalder sitet derfor sig selv (`POST /merchboard/v1/gifts/{id}/tick`, uden at vente på svaret, som WordPress' egen cron). Hvert kald venter til det næste, der skal ske (påmindelse, lukning eller vinder), dog højst 20 sekunder, gør det og kalder igen, til gaven har forladt vinduet. Ruten er offentlig, men kræver HMAC-tokenet for gavens aktuelle kæde (403 ellers). Et nyt vindue starter en ny kæde, så den gamle stopper. Jobbene og chatbeskederne gør det samme, hvis et kald går tabt.
  - Er flere påmindelser forsinket, sendes kun én besked med de sekunder, der faktisk er tilbage.
  - Under gavens navngivne lås sendes hver påmindelse kun én gang.
- **Links i chatten:** gifting-siden fortæller creatoren, at botten sender vinderens link i chatten. Fjerner kanalen links (Twitch' "Block hyperlinks" eller en moderationsbot), skal botten være moderator eller undtaget, ellers forsvinder linket.
- **Bot-forbindelsen:** chatbot-siden og community-siderne siger, at gifting og subscriber-rabatten kræver vores bot forbundet til kanalen, men at købsbeskederne i chatten kan være slået fra.

**Statusnote 2026-11-15 (ADR-111):** en seer kan give 1–10 gaver i ét køb. Hver enhed er sin egen gave (`order_unit`), trukket én ad gangen, med 50 kr. gave-fragt pr. gave. Det afløser "én gave pr. køb". Gave-knappen er en boks med pulserende LIVE-mærke.

**Statusnote 2026-11-11 (ADR-110):** giveaway-links genbruger lodtrækningen, gavesiden og koden. En gave-række kan derfor være uden ordre (`order_id` NULL) og høre til en giveaway (`giveaway_id`).

**Statusnote 2026-11-22 (ADR-120, fase 55):** på en samlings side vælger køberen, hvilket design der gives. Gaven er altid designets produkt, aldrig samlingen, og indløsningen åbner samlingen med designet valgt.

## Context
Hos Fourthwall kan en seer købe et produkt som gave, mens creatoren streamer. Botten trækker en vinder blandt dem, der skriver `!enter`, og vinderen henter gaven ved at logge ind med Twitch. Projektejeren vil have det samme gennem CCMerch-chatbotten, med en til/fra-knap og en pause pr. creator.

## Decision
1. **Twitch:**
   - Nyt endpoint `GET https://api.twitch.tv/helix/streams?user_id=<kanal>` med app-tokenet, så vi ved, om creatoren er live. Svaret gemmes i 60 sekunder.
   - Chatbeskeder kommer fra chatbottens webhook, der kun er tilgængelig på et site med HTTPS. Kommandoer fra broadcaster og moderatorer genkendes på beskedens badges.
2. **Creatorens indstillinger** gemmes i creator-meta `twitch_gifting`: slået til/fra, pause, vinduets længde (20–180 sekunder, standard 60) og sproget for chatteksterne (dansk eller engelsk). Gifting kræver forbundet Twitch-kanal.
3. **Køb:**
   - Knappen "Giv som gave i streamen" står på produktsiden. Den vises kun, når creatoren har gifting slået til, ikke har sat på pause og er live.
   - Gaven er en ordre for sig med ét produkt til den laveste variantpris plus 50 kr. i fast gave-fragt.
   - Køberen vælger selv, om navnet skal med i annonceringen (frivilligt felt), eller om gaven er anonym.
   - Ordren er et almindeligt salg i regnskabet, så creatoren får fortjeneste som ved ethvert salg.
4. **Gaven** gemmes i tabellen `merchboard_gifts` (migration 50). Status er `waiting` (betalt, venter på lodtrækning), `entering` (vinduet er åbent), `won` (vinder trukket, frist 24 timer), `claimed`, `returned` (koden er gået til køberen) eller `cancelled`.
5. **Lodtrækning:**
   - Når gave-ordren er betalt, mens creatoren er live og gifting ikke er på pause, annoncerer botten gaven og åbner `!enter`-vinduet.
   - Når vinduet lukker, trækkes en tilfældig vinder (`random_int`) blandt de unikke Twitch-konti, der skrev `!enter`. Køberen kan også vinde. Botten annoncerer vinderen med linket til at hente gaven.
   - Er der ingen deltagere, venter gaven igen.
   - Gaver betalt efter streamen og gaver, der skal trækkes om, venter, til creatoren eller en moderator skriver `!gift start` eller trykker "Start ventende gaver" i MitCCMerch. Gaverne køres én ad gangen.
   - `!gift pause` og `!gift resume` (eller knappen) stopper og genoptager. Under pause kan der ikke købes gaver, og der startes ingen lodtrækning.
   - Teksterne er faste, på dansk eller engelsk efter creatorens valg.
6. **Indløsning:**
   - Linket fører til en side, der kræver Twitch-login (ADR-106). Kun den vindende Twitch-konto får koden.
   - Koden er en WooCommerce-kupon af egen type, der kun gælder det vundne produkt (alle varianter) og kun kan bruges én gang. Den dækker købsprisen på produktet plus op til 50 kr. af fragten (som et negativt gebyr).
   - Vinderen bruger koden i den normale checkout og betaler selv forskellen ved en dyrere variant eller fragt.
7. **Ikke hentet:** vinderen har 24 timer. Derefter venter gaven på en ny lodtrækning (højst 3). Efter tredje gang sendes koden til køberen på e-mail, og gaven får status `returned`.
8. **Fortjeneste:** på vinderens ordre giver kun det, vinderen selv betaler, fortjeneste. Den del, koden dækker, er allerede talt med ved købet. Linjens beløb efter koden er grundlaget, så reglerne i ADR-049 og ADR-080 gælder uændret.
9. **Refundering:** når der er trukket en vinder, kan gave-ordren ikke refunderes. Admin får en advarsel på ordresiden, og en refundering ændrer ikke gaven.
10. **Beskeder:**
    - creatoren i klokken, når en gave er købt og hentet;
    - køberen på e-mail (WooCommerces e-mail-design), når vinderen er trukket, når gaven er hentet, og når koden går tilbage;
    - admin, når en gave er gået tilbage til køberen.
11. **Audit:** `twitch_gifting_changed` med feltnavne. Lodtrækninger logges i gave-tabellen, ikke i audit.

## Alternatives considered
- **Afkrydsning "gave" i kurven blandet med andre varer:** sværere at følge og refundere. Fravalgt.
- **En særlig gaveside, der opretter ordren for vinderen:** mere at bygge, og forskellen skal alligevel betales. Fravalgt.
- **Chat-kommandoer til alt (redraw og cancel):** projektejeren vil kun have pause, resume og start.

## Reason
Seere kan give merch til fællesskabet live, creatoren får fortjeneste af købet, og intet gives væk to gange.

## Security
- Kun den vindende Twitch-konto kan hente koden. Login sker med state og cookie fra ADR-106, og koden vises kun til den konto.
- Lodtrækningen bruger `random_int`. Hver Twitch-konto tæller én gang. Deltagerne gemmes kun, så længe vinduet er åbent, og slettes ved lodtrækningen.
- Kun broadcaster og moderatorer kan styre gaver fra chatten (badges fra den signerede webhook).
- Persondata: køberens valgfrie navn og vinderens Twitch-login gemmes i gave-tabellen, slettes med privacy-værktøjerne og ved opt-in-afinstallation og vises offentligt i chatten (køberen vælger navnet selv).

## Migration/data implications
- Migration 50: tabellen `merchboard_gifts`.
- Creator-meta `twitch_gifting` (fra statusnoten 2026-11-11 også `test_mode`).
- Ordre-meta `_merchboard_gift` på gave-ordren og kupon-meta `_merchboard_gift_id` på koden.

## Consequences
- Lodtrækningen kræver chat-webhooken og kan kun testes på stg eller devpage.
- Fase 43 og 44 testes sammen og udgives som 2.0.0.

## Related
ADR-049, ADR-066, ADR-080, ADR-106

# ADR-108: Globale knapper for community features og en fælles Twitch-forbindelse

## Date
2026-11-11

## Status
Accepteret af projektejeren 2026-11-11 (ønsket efter testen af 2.0.0 på stg; valgene i fase 45). Udvider ADR-106 og ADR-107.

## Context
Twitch-subscriber-rabatten (ADR-106) og Twitch-gifting (ADR-107) er altid tilgængelige for alle creators, når WooCommerce kører. Administratoren kan ikke slå en feature fra for hele butikken, fx før den er testet. Creatorens Twitch-forbindelse er chatbottens kanal fra ADR-066. Community-siderne har hver deres kopi af "Forbind Twitch", og efter forbindelsen lander creatoren altid på Alerts → Chatbot. Det står ingen steder, at forbindelsen deles.

## Decision
1. **Global knap pr. feature:**
   - Fanen Indstillinger → Community har en afkrydsning for "Rabat til Twitch-subscribers" og en for "Twitch-gifting".
   - Nøglerne er `community_twitch_sub_discount_enabled` og `community_twitch_gifting_enabled` i `merchboard_settings`. Begge er **slået fra som standard**, som de andre globale knapper.
   - Kun brugere med `merchboard_manage_settings` kan ændre dem. Hver ændring auditeres som `settings_updated` med nøglen.
2. **Subrabat slået fra:**
   - Siden forsvinder fra creatorens menu, og `/me/community/twitch-sub-discount` svarer 404 `merchboard_community_disabled`.
   - Ingen kurv får rabatten, og kortet i kurv og checkout vises ikke. En kurv, der allerede har rabatten, mister den ved næste beregning, og gentjekket i checkout viser den nye pris før betaling.
   - Ordreinfo, privacy, oprydning og kundens Twitch-login (som gavesiden også bruger) kører videre.
3. **Gifting slået fra er en pause:**
   - Siden og REST-ruterne lukkes, og gaveknappen på produktsiden forsvinder. En gave, der allerede ligger i kurven, afvises.
   - Der åbnes ingen nye vinduer, og `!gift start` ignoreres.
   - Et vindue, der allerede er åbent, lukkes og trækkes normalt. Vindere kan stadig hente gaven, og fristerne løber som før.
   - Ventende gaver bliver liggende og køres, når gifting slås til igen. De gives ikke tilbage til køberen, som når creatoren selv slår gifting fra.
4. **Creatorens samlede til/fra:**
   - Gifting har allerede sin knap. Subrabatten får en samlet knap (`enabled` i creator-meta `twitch_sub_discount`) over kampagnerne.
   - Mangler feltet, regnes det som slået til, så eksisterende kampagner virker videre.
   - Slås det til uden forbundet Twitch-kanal, giver det feltfejlen `enabled: not_connected`.
5. **Fælles Twitch-kort:**
   - Hver community-side viser det samme kort med kanalens status og "Forbind Twitch". Teksten siger, at forbindelsen bruges af alle Community Features og af alert-chatbotten.
   - Forbindelsen kan kun fjernes på Alerts → Chatbot. Kortet linker dertil, og chatbottens Twitch-kort siger, at Community Features også bruger forbindelsen.
6. **Tilbage til siden:**
   - `POST /me/alerts/chatbot/twitch/connect` tager et valgfrit `return`, som skal være en af `alerts/chatbot`, `community/twitch-discount` og `community/twitch-gifting`. Andre værdier giver `alerts/chatbot`.
   - Værdien gemmes i OAuth-state, og creatoren kommer tilbage til siden med resultatet (`?chatbot=…&platform=twitch`).

## Alternatives considered
- **Gaverne gives tilbage, når gifting slås fra globalt:** projektejeren valgte pause, så en midlertidig slukning ikke koster køberne deres gaver.
- **Slået til som standard:** fravalgt for at følge de andre globale knapper.
- **"Fjern forbindelse" på hver community-side:** fravalgt, så forbindelsen ikke fjernes ved et uheld for alle funktioner på én gang.

## Reason
Administratoren styrer, hvornår en feature er klar til creators. Creatoren kan slå hver feature til, forbinde Twitch på samme side og ved, at det er den samme forbindelse som chatbottens.

## Security
- Knapperne ændres kun af administratorer med `merchboard_manage_settings`, med nonce og audit.
- `return` er en fast liste. Der bruges ingen fri adresse, så OAuth-returen kan ikke sende videre til en fremmed side.

## Migration/data implications
- To nye nøgler i `merchboard_settings`, slået fra som standard. Der er ingen migration.
- Creator-meta `twitch_sub_discount` får `enabled`.

## Consequences
- Efter opdatering til 2.0.0 skal administratoren slå knapperne til, før creators ser siderne.

## Related
ADR-066, ADR-106, ADR-107

# ADR-109: Alertlærredet er boksen, og layoutet placerer billedet

## Date
2026-11-11

## Status
Accepteret af projektejeren 2026-11-11 (fase 46). Afløser ADR-088 pkt. 1, hvor de afviger.

**Statusnote 2026-11-11 (projektejerens test på stg, "Nu er det blevet helt rodet"):** pkt. 1 er trukket tilbage. Lærredet viser altid hele skærmen (1920 × 1080) med alertboksen på, som før fase 46, og det fylder mindre på siden: højst 800 px bredt og lavt nok til, at værktøjslinjen kan ses. Boksen trækkes og ændres igen på lærredet, og minikortet er fjernet. Pkt. 2–4 gælder fortsat: layoutet placerer kun billedet i boksen, teksterne flyttes frit, og gamle layouts laves om i editoren.

**Statusnote 2026-11-11, senere samme dag (projektejerens test på stg: rammen om alerten er forstyrrende, "billede+tekst sammen udgør 1 boks på de første fire layouts og 2 individuelle bokse på Fri layout"; afløser pkt. 2–4):**
- **Fire layouts med én boks:** `top` (billedet over teksterne), `left` og `right` (billedet ved siden af) og `background` (teksterne på billedet). Billede og tekster er én boks, som trækkes og ændres på lærredet; teksterne fylder resten af boksen, som i ADR-088's layouts. Der er ingen rammer om de enkelte elementer.
- **`free`:** billedet og teksterne er hver deres boks og trækkes hver for sig. Der vises ingen ramme om dem; alertboksen er usynlig og følger elementerne (omkredsen af de viste elementer), fordi animationer, gennemsigtighed og rotation virker på den.
- **Skift til `free`:** elementerne får de bokse, de lige blev tegnet i, så intet flytter sig.
- **Gamle navne:** `above`, `side` og `overlay` læses som `top`, `left` og `background` (de ser ens ud), i PHP og i overlayet. Der er ingen migration og ingen omregning i editoren.
- **Tekst rundt om billedet** (projektejerens ønske samme dag) kræver billedets egen boks: vælges "Rundt om billedet", skifter layoutet automatisk til `free` med elementerne, hvor de stod, og de fire andre layouts kan ikke vælges, mens den er slået til. Layoutpanelet siger hvorfor. Et gemt design med en anden kombination laves om til `free`, når det åbnes i designeren.

## Context
I alertdesigneren (ADR-088) er lærredet hele OBS-skærmen (1920 × 1080). Alertboksen er en firkant på den, og layoutet (`above`, `side`, `overlay`, `free`) placerer både billede og tekster i boksen. Projektejeren vil have, at lærredet er selve alertboksen, og at layoutet kun bestemmer, hvor billedet sidder.

ADR-088 pkt. 2 siger, at elementernes bokse gemmes i forhold til boksen. Koden gemmer dem i skærmkoordinater og flytter dem med boksen. Det bevares.

## Decision
1. **Lærredet er boksen:**
   - Editoren viser kun alertboksen, forstørret til den plads, der er.
   - Boksens størrelse ændres med håndtag på kanterne eller med felter.
   - Boksens placering på skærmen sættes i panelet "Placering på skærmen" med et minikort af skærmen (1920 × 1080), felter til X og Y og knappen "Centrér".
   - OBS-kilden er stadig 1920 × 1080, så eksisterende opsætninger virker uændret.
2. **Layoutet placerer kun billedet:** `layout_mode` får værdierne `top`, `left`, `right`, `background` og `free`.
   - Billedet beholder sin størrelse, dog højst boksens.
   - `top`: billedet centreres vandret i toppen.
   - `left` og `right`: billedet centreres lodret ved kanten.
   - `background`: billedet fylder hele boksen bag teksterne.
   - `free`: billedet kan flyttes frit som i dag.
   - Teksterne kan altid flyttes og ændres i størrelse frit i boksen.
3. **Gamle layouts:**
   - `above`, `side` og `overlay` accepteres stadig og vises i OBS præcis som før, men editoren tilbyder dem ikke længere.
   - Åbner creatoren et design med et gammelt layout, måler editoren den viste alert og laver tekstboksene ud fra målingerne. Layoutet bliver `top`, `left` eller `background`.
   - Designet ændres først, når creatoren gemmer.
4. **Koordinater:** elementernes bokse gemmes fortsat i skærmkoordinater og flyttes med boksen. ADR-088 pkt. 2 rettes hermed.

## Alternatives considered
- **OBS-kilden har boksens størrelse** (placeringen styres i OBS): eksisterende creators skulle ændre deres OBS-kilde. Fravalgt.
- **Layout som hurtigknapper og alt frit bagefter:** projektejeren valgte faste billedplaceringer.

## Reason
Creatoren designer den alert, der faktisk vises, i stor størrelse, uden at boksen skal findes på en hel skærm. Billedet har faste, forudsigelige placeringer, og teksterne kan sættes frit.

## Security
Ingen ændring. Værdierne valideres mod en fast liste i PHP og i overlayet.

## Migration/data implications
Der er ingen migration. Gamle værdier bevares, til creatoren gemmer designet igen.

## Consequences
- Designs, presets og variationer kan blande gamle og nye layouts. Overlayet kan vise begge.

## Related
ADR-065, ADR-088

# ADR-110: Giveaway-links (creatoren giver merch væk)

## Date
2026-11-11

## Status
Accepteret af projektejeren 2026-11-11 (valgene i fase 47; Community Features pkt. 1). Bygger på ADR-107 (Twitch-gifting) og ADR-086 (træk fra saldoen).

**Statusnote 2026-11-11:** bygget i fase 47. Projektejeren præciserede, at creatorens eget system får et link med en "Indløs"-knap uden Twitch-login (pkt. 6), og at en creators giveaway aldrig må forveksles med et køb fra community'et via Twitch-gifting (pkt. 10). Pkt. 4, 6, 7 og 8 og migrationen er skrevet om efter det byggede.

**Statusnote 2026-11-12:** efter projektejerens ønske gennemføres en betalt giveaway-ordre (og en gave-ordre, ADR-107) automatisk (`completed`), da den kun betaler for en kode, der gives videre; vinderens ordre er den, der sendes (`PassOnOrders`). Kassen åbner i en ny fane fra MitCCMerch.

**Statusnote 2026-11-22 (ADR-120, fase 55):** et samlet design kan gives væk. Creatoren vælger designet under samlingens navn, og samlingen selv kan ikke vælges.

## Context
Creatoren vil kunne give sin egen merch væk til seere. Det skal ske enten med CCMerch-botten i Twitch-chatten (som Twitch-gifting) eller med creatorens eget giveaway-system, hvor creatoren selv sender en kode til vinderen. Creatoren betaler for giveawayen, men skal ikke betale sin egen andel af prisen.

## Decision
1. **Gevinsten er et bestemt produkt.** Creatoren vælger et af sine egne udgivne produkter, og vinderen vælger selv størrelse og farve.
   - Koden dækker produktets billigste variant og op til 50 kr. fragt, som en Twitch-gave. Ved en dyrere variant eller fragt betaler vinderen forskellen.
   - Gavekort med et beløb er fravalgt.
2. **Pris for creatoren:** virksomhedens del af produktet (grundprisen) plus 50 kr. fragt. Prisen fastlåses ved oprettelsen.
   - Designerprodukter: grundprisen for den billigste variant.
   - Andelsprodukter: prisen minus creatorens andel.
3. **Betaling fra saldoen, når den dækker:**
   - Den tilgængelige saldo skal dække prisen ved oprettelsen. Prisen reserveres, så den ikke kan udbetales.
   - Når koden bruges i en betalt ordre, trækkes prisen som en negativ payout-adjustment (`adr110-giveaway`, reference `GIV-000123`) under creatorens payout-lås, og reservationen frigives. Trækket vises på afregningsbilaget som digitaliseringsgebyret.
   - En kode, der udløber eller annulleres, koster intet.
4. **Ellers betaling i webshoppen:**
   - MitCCMerch sender creatoren til en checkout med netop produktet til grundprisen og 50 kr. i gave-fragt, uden andre varer eller koder.
   - Ordren giver ingen fortjeneste til creatoren. Linjen bærer creatorens fortjeneste som en rabat, creatoren selv betaler (linje-meta `_merchboard_sub_discount` og ordre-meta `_merchboard_giveaway`), og ledgeren regner den som Twitch-abonnentrabatten (ADR-106 pkt. 7): fortjeneste = max(0, f(betalt + rabat) − rabat) = 0. Prisen sættes kun på kurvlinjens produktobjekt; intet produkt får en ny pris (designer-vagten, ADR-080).
   - Når ordren er betalt, er giveawayen klar. Annulleres eller refunderes den, før koden er brugt, annulleres giveawayen.
5. **Kode:**
   - Kuponen er af samme type som Twitch-gavernes, men har sin egen kilde.
   - Den kan bruges én gang og gælder i 30 dage.
   - På vinderens ordre giver kun det, vinderen selv betaler, fortjeneste (ADR-107 pkt. 8).
6. **Manuel tilstand (eget giveaway-system):** når giveawayen er betalt eller reserveret, får creatoren et link i MitCCMerch med kopiknap. Creatoren giver linket videre til sin vinder.
   - Linket åbner gavesiden med en "Indløs"-knap uden Twitch-login. Den, der har linket, indløser gaven og får gavekoden.
   - Linket kan indløses i 30 dage. Den indløste kode gælder i 30 dage fra indløsningen.
   - Et link, ingen har indløst, udløber og koster intet.
7. **Bot-tilstand:**
   - Creatoren starter giveawayen med "Start i chatten" i MitCCMerch. Det kræver, at creatoren er live (eller i testtilstand), og at botten er forbundet.
   - Botten bruger gifting-forløbet: annoncering, `!enter`-vindue med bekræftelser og påmindelser, "Tilmeldingen er lukket" og vinderen 10 sekunder senere.
   - Vinderen henter koden med Twitch-login på gavesiden.
   - Uden deltagere venter giveawayen og kan startes igen. Hentes den ikke inden 24 timer, venter den på en ny lodtrækning, højst 3 gange. Derefter får creatoren et link (som i pkt. 6) i MitCCMerch og en besked i klokken.
   - Lodtrækningen bruger en gave-række uden ordre (`giveaway_id`).
8. **Global knap:** "Giveaways" under Indstillinger → Community, slået fra som standard (ADR-108). Slået fra lukker siden og REST, og der kan ikke oprettes eller startes giveaways. Udstedte links og koder virker videre.
9. **Grænser:** højst 20 åbne giveaways pr. creator. Audit `giveaway_created`, `giveaway_charged` og `giveaway_cancelled`. Klokken: `giveaway_link`, `giveaway_used` og `giveaway_expired`.
10. **Adskilt fra Twitch-gifting:** en giveaway er creatorens egen gave, ikke et køb fra community'et.
   - Giveaway-gaverne har ingen ordre og ingen køber. Twitch-gifting-listen, `!gift start` og den automatiske start af gaver tager dem aldrig med.
   - Gavernes e-mails og ordrenoter (ADR-107 pkt. 10) springer dem over; creatoren får giveawayens egne beskeder.
   - Butiksordren har sin egen fragtrate ("Fragt til giveaway") og sin egen boks på ordresiden i admin ("Creator-giveaway"). Den udløser ingen ordre-alert, chatbesked eller webhook i streamen, som om en seer havde købt.
   - Under impersonation (ADR-075) kan en administrator hverken oprette, starte, annullere eller betale en giveaway.

## Alternatives considered
- **Gavekort med beløb:** prisen for creatoren afhænger af, hvad vinderen vælger. Fravalgt af projektejeren.
- **Creatoren betaler fuld pris og får sin fortjeneste igen:** samme nettopris, men creatoren lægger mere ud. Projektejeren valgte grundprisen direkte.
- **Saldoen må gå i minus:** virksomheden ville bære risikoen. Fravalgt.

## Reason
Creatoren kan give merch væk i sin egen stream eller sit eget system og betaler kun, hvad varen og fragten koster virksomheden.

## Security
- Kun creatorens egne produkter, og kun creatorens egen bruger kan betale i shoppen (nonce og ejerskab).
- Koden kan bruges én gang. I bot-tilstand kan kun den vindende Twitch-konto hente den (ADR-107).
- Træk og reservation sker under creatorens payout-lås, så de ikke kan kollidere med en udbetaling.

## Migration/data implications
- Migration 51:
  - opretter tabellen `merchboard_giveaways`;
  - gør `merchboard_gifts.order_id` NULL-bar og tilføjer `giveaway_id` (unik);
  - tilføjer `giveaway_id` (unik) på `merchboard_payout_adjustments`, så en giveaway højst trækkes én gang.
- Payout-adjustments får reglen `adr110-giveaway`.

## Consequences
- Saldoen i MitCCMerch og i admin trækker reserverede giveaways fra (`held`; filteret `merchboard_payout_held`). Admin viser dem i kolonnen for reserveret.
- En kode, der bruges i en ordre, som først betales efter udløbet, trækkes alligevel; saldoen kan da gå i minus og modregnes som andre udestående beløb.

## Related
ADR-063, ADR-068, ADR-086, ADR-107, ADR-108

# ADR-111: Community features i shoppen – gave-boks, flere gaver pr. køb og moderne Twitch-kort

## Date
2026-11-15

## Status
Accepteret af projektejeren 2026-11-15 ("vi er klar til at køre fra fase 48"; planen fra 2026-11-12 i ROADMAP fase 48). Udvider ADR-107 (Twitch-gifting) og ADR-106 (Twitch subscriber rabat). Udgives i 2.2.0 sammen med fase 49 og 50.

## Context
Projektejeren vil have community features i shoppen til at se moderne ud med Fourthwall som forbillede (skærmbilleder 2026-11-12):
- Fourthwalls "Gift to Twitch Chat"-boks har et Twitch-ikon med et pulserende LIVE-mærke, creatorens navn med link til streamen, en antalsvælger og en stor knap.
- Fourthwalls subscriber-rabat står som en linje under prisen med procenten pr. tier.
- Vores Twitch-login i kurv og kasse er en almindelig WooCommerce-notits.

Projektejeren valgte flere gaver pr. køb (ADR-107 pkt. "Én gave pr. køb" afløses).

## Decision
1. **Flere gaver pr. køb (1–10):**
   - Hver enhed i et gave-køb er sin egen gave med lodtrækning, vinder, kode og frist. Gaverne trækkes én ad gangen i rækkefølge.
   - Prisen pr. gave er linjens betalte beløb (inkl. moms) delt med antallet.
   - Gave-fragten er 50 kr. pr. gave (raten er antal × 50). Hver kode dækker én enhed plus op til 50 kr. fragt.
   - Annonceringen og køberens mails viser "gave n af N", når der er flere.
   - Creatorens klokke "gave købt" kommer én gang pr. køb, med antal.
   - En annulleret eller refunderet ordre annullerer alle ordrens gaver uden vinder. Delvis refundering ændrer ingen gaver.
2. **Gave-boksen på produktsiden** (`templates/community/gift-box.php`):
   - **Indhold:** overskrift, Twitch-ikon med rødt LIVE-mærke, "<creator> er live på Twitch" med link til kanalen (ny fane).
   - **Valg:** antalsvælger 1–10, en stor knap og teksten om fragt pr. gave.
   - **Udseende:** Twitch-lilla. LIVE-mærket pulserer med CSS og står stille ved `prefers-reduced-motion`. Ingen JavaScript.
   - **Visning:** kun når gifting er åben, og creatoren er live (som før).
3. **Rabatlinjen på produktsiden** (`TwitchSubProductNote`): med en aktiv kampagne vises en linje under prisen med rabatten pr. tier, højeste først, og at den trækkes i kurven efter Twitch-login. Kun tiers med rabat nævnes.
4. **Det moderne Twitch-kort i kurv og kasse** (`templates/community/twitch-card.php`) erstatter notitsen og har samme logik og links:
   - **Ikke logget ind:** Twitch-ikon, overskrift, tier-chips med den højeste rabat i kurven pr. tier og en stor lilla login-knap.
   - **Logget ind:** avatar med forbogstav, "Logget ind som …", en status-pille og "Log ud".
   - **Placering:**
     - klassisk kurv: `woocommerce_before_cart_table`, over produkterne; live-kurven er en Elementor-widget omkring den klassiske kurv;
     - klassisk kasse: `woocommerce_checkout_before_customer_details`, over "Faktureringsoplysninger";
     - blok-kurv og blok-kasse: over blokken som før;
     - shortcoden `[merchboard_twitch_card]` som reserve.
   - Kortet vises højst én gang pr. side.
5. **Fælles:**
   - CSS ligger i skabelonerne og er scopet med `merchboard-`-klasser, så den virker i lyst og mørkt tema.
   - Alt escapes i skabelonerne.
   - Kunder ser aldrig leverandørnavne.
6. **Data:** migration 52 fjerner `UNIQUE(order_id)` på `merchboard_gifts` og tilføjer `order_unit` (1–10, standard 1) med `UNIQUE(order_id, order_unit)`. Eksisterende gaver får 1. Giveaway-gaver (order_id NULL) er upåvirkede.

## Alternatives considered
- **Kun nyt udseende med én gave pr. køb:** mindre ændring, men projektejeren valgte flere gaver.
- **Én gave med flere vindere:** én kode kan ikke deles mellem flere vindere og produkter. Fravalgt.
- **Fourthwalls grønne farve:** Twitch-lilla passer til Twitch og til gavesiden.

## Reason
Seerne kan give flere gaver i ét køb, og creatorens community features ser moderne og ens ud i hele shoppen.

## Security
- Antallet begrænses i kurven og i REST (Store API), så en gave-ordre aldrig har mere end 10 gaver.
- Gaverne laves idempotent pr. enhed, så en ordre, der markeres betalt to gange, ikke giver dobbelt så mange gaver.
- Kortet og boksen udskriver kun escapede værdier, og creatornavnet og kanallinket kommer fra forbundne data.

## Migration/data implications
- Migration 52: `order_unit` og det nye unikke indeks på `merchboard_gifts`.
- Notifikationen `gift_bought` får antal i sine data.

## Consequences
- Twitch-gifting-listen i MitCCMerch viser en række pr. gave, med "gave n af N".
- Ordresiden i admin viser alle ordrens gaver.

## Related
ADR-106, ADR-107, ADR-108, ADR-110

# ADR-112: Twitch Extension med creatorens produkter (panel uden butikslink)

## Date
2026-11-15

## Status
Accepteret af projektejeren 2026-11-15 (valgte "Udstilling uden link" og "Kun panel" efter afklaringen i trin 49.1). Udgives i 2.2.0 sammen med fase 48 og 50. Extensionen kan først bruges af alle creators, når Twitch har godkendt den.

**Statusnote 2026-11-22 (ADR-120, fase 55):** panelet viser også et design, som en samling skjuler i shoppen, men aldrig samlingen eller et produkt, som en administrator har skjult.

## Context
Projektejeren vil have en rigtig Twitch Extension, der viser creatorens produkter på kanalen, som "Design By Hümans Merch Store" og to andre extensions. Afklaringen (trin 49.1) læste Twitchs regler 2026-11-15:
- **Guidelines 4.6.3:** links fra en extension må ikke føre til sider, hvis hovedformål er at sælge varer eller tjenester, medmindre linket går til Twitch eller Amazon.
- **Submission best practices, "Commerce in Extensions":** et link til en side, hvor man kan købe på en tredjeparts websted, får gennemgangen til at fejle. Betaling inde i extensionen (fx PayPal eller Stripe) er heller ikke tilladt.
- **Twitch-personale på udviklerforummet:** en butiks-extension "would likely be declined" (2017). Svaret fra 2025 er, at kun en indsendt prototype kan afgøre det.
- **Afslag:** "Rejected" er endeligt for extensionen (Client ID'et inddrages).
- **Gennemgang:** tager 8–14 dage og kræver ikon, skærmbilleder, en testkanal, en gennemgangsguide og en ændringslog.

Hvordan de eksisterende merch-extensions er godkendt, er ikke offentligt.

## Decision
1. **Én extension for hele shoppen, kun som panel.**
   - Shoppen ejer extensionen. Projektejeren opretter den i Twitchs udviklerkonsol med shoppens Twitch-konto.
   - Creatorene installerer den på deres kanal og aktiverer den som panel under streamen.
   - Ingen komponent over videoen og ingen mobil-specifik visning ud over panelets eget layout.
2. **Udstilling uden link og uden køb.**
   - Panelet viser creatorens produkter med billede og navn.
   - Panelet har ingen pris, intet link, ingen knap til shoppen, ingen opfordring til at købe og ingen betaling.
   - Shoppen linkes fra et almindeligt Twitch-panel (tekst eller billede med link), som creatoren selv lægger på kanalen. Det er tilladt og uafhængigt af extensionen.
   - Leverandørnavne vises aldrig.
3. **Data fra pluginet** (Extension Backend Service = WordPress):
   - **Endpoint:** det offentlige `GET /merchboard/v1/twitch-extension/panel` svarer med creatorens navn og op til 12 produkter (id, navn og billede-URL).
   - **Godkendelse:** kaldet kræver extensionens JWT fra Twitch (`Authorization: Bearer …`). Pluginet verificerer HS256-signaturen med extensionens hemmelighed og kræver `exp` i fremtiden og `channel_id`.
   - **Kanal → creator:** `channel_id` kobles til creatoren via den forbundne Twitch-kanal (chatbottens `broadcaster_id`, `ChatbotChannelRepository::find_by_broadcaster()`).
   - **Tomt svar** (`products: []`), når kanalen ikke tilhører en creator, når creatoren ikke har slået panelet til, eller når funktionen er slået fra for shoppen.
   - **Cache:** svaret caches i 5 minutter pr. creator og ryddes, når creatoren gemmer.
4. **Creatoren** (MitCCMerch → Community Features → Twitch Extension):
   - slår panelet til og fra (fra som standard);
   - vælger op til 12 af sine udgivne produkter og deres rækkefølge, eller lader panelet vise de 12 nyeste;
   - ser en forhåndsvisning;
   - får en guide: forbind Twitch-kanalen, installer extensionen (link fra admin), aktivér den som panel og læg et almindeligt panel med link til shoppen.
   - skriver eventuelt en kort tekst til en pille øverst i panelet, fx "Skriv !merch i chatten" (projektejerens ønske 2026-11-15). Kommandoer med `!` vises med fed. Teksten er ren tekst på højst 60 tegn, og URL'er og domæner afvises, så panelet aldrig linker.
   - Gemmes i creator-meta `twitch_extension` (`enabled`, `product_ids`, `note`). Ændringer auditeres (`twitch_extension_changed`).
5. **Admin** (Indstillinger → Community):
   - global knap `community_twitch_extension_enabled`, fra som standard (ADR-108);
   - extensionens Client ID, hemmelighed og installationslink.
   - **Hemmeligheden:** gemmes krypteret (`ChatCipher`) eller i konstanten `MERCHBOARD_TWITCH_EXTENSION_SECRET` i `wp-config.php`, som så har forrang. Den vises aldrig igen, kommer aldrig i repoet eller i extension-ZIP'en og logges eller auditeres aldrig.
6. **Frontend:**
   - Panelet er et eget build-target (`assets/src/twitch-extension/`, vanilla TypeScript, ingen eksterne scripts ud over Twitchs Extension Helper).
   - `npm run twitch-extension -- --site <url>` laver ZIP'en til upload hos Twitch, med sitets REST-URL i `panel.html`.
   - Panelet følger Twitchs lyse/mørke tema og sprog (dansk eller engelsk).
   - I udviklerkonsollen skal sitets domæne stå på allowlisterne for både data og billeder.

## Alternatives considered
- **Med butikslink ("Se i shoppen"):** som eksemplerne, men reglerne forbyder det, og et afslag er endeligt. Fravalgt af projektejeren.
- **Først spørge Twitch:** ville udskyde fase 49 og 2.2.0 uden sikkerhed for et svar.
- **Statiske panel-billeder:** ingen godkendelse, men ingen automatisk opdatering. Fravalgt i fase 49's idé.
- **Komponent over videoen:** mere synligt, men mere arbejde og strengere gennemgang. Fravalgt indtil videre.

## Reason
Udstilling uden link følger Twitchs regler og har størst chance for godkendelse. Shoppen nås stadig fra kanalens almindelige paneler.

## Security
- **Kontrol af JWT:** endpointet stoler kun på JWT'er signeret med extensionens hemmelighed og ser bort fra kanal-id'er i URL'en.
- **Data i svaret:** kun offentlige data (produktnavn og billede for udgivne produkter og creatorens navn), aldrig priser, leverandører, ordrer eller persondata.
- **Belastning:** cachen og grænsen på 12 produkter holder den lille. En forkert JWT afvises med 401 uden databaseopslag.
- **Hemmeligheden:** som pkt. 5.

## Migration/data implications
Ingen schemaændring. Ny creator-meta `twitch_extension`, en option til extensionens opsætning og en ny global indstilling.

## Consequences
- Pluginets del kommer i 2.2.0. Selve extensionen kan bruges på testkanaler i Twitchs "Hosted Test", før Twitch har godkendt den, og af alle creators efter godkendelsen.
- Ved hver ny version af panelet skal ZIP'en uploades og gennemgås igen hos Twitch.

## Related
ADR-066, ADR-106, ADR-107, ADR-108, ADR-111

# ADR-113: Merch-reklame i streamen (reklame-overlay) og !merch-kommandoen

## Date
2026-11-15

## Status
Accepteret af projektejeren 2026-11-15 (afklaringen i trin 50.1). Udgives i 2.2.0 sammen med fase 48 og 49.

**Statusnote 2026-11-16 (projektejerens ønske):**
- **Pkt. 4 er erstattet.** Creatorens valg af billeder uden baggrund er fjernet: den automatiske fritlægning, "Upload PNG" og "Brug shoppens billede". Produkterne er uden baggrund nu (ADR-114).
- **Reklamen bruger shoppens billede.** Et billede uden baggrund (`_merchboard_transparent`) står frit, andre ligger i en flise.
- **Ruterne og felterne er væk.** `…/cutouts`-ruterne og indstillingen `cutouts` er fjernet.
- **Gamle filer ryddes op.** Filer fra testene på stg ligger i `uploads/merchboard-merch-ad/` og fjernes stadig, når creatoren slettes, og ved afinstallation.

**Statusnote 2026-11-22 (ADR-120, fase 55):** reklamen viser samlede designs efter samme regel som panelet (ADR-112).

## Context
Projektejeren vil have to ting:
- **Et reklame-overlay**, som creatoren designer: det viser flere af creatorens produkter med billeder uden baggrund og eventuelt en pille med en kommando som `!merch`. Creatoren vælger mellem flere moderne designs og bestemmer, hvor ofte og hvor længe overlayet vises og med hvilke animationer.
- **En `!merch`-kommando i chatbotten**, som creatoren kan slå til, og som linker til creatorens kollektion med en tekst, creatoren selv skriver.

Det, der findes i forvejen:
- **Alert-overlayet** (fase 25) med offentligt overlay-id, side med streng CSP og long-poll.
- **Chatbotten:** pluginet får Twitch-chatbeskeder som action `merchboard_twitch_chat_message`. Kick-beskeder modtages, men bruges kun i chat-loggen. YouTube leverer ingen chatbeskeder.
- **Billederne:** shoppens produktbilleder har baggrund (mockups er JPEG), og designerens printfiler er private.
- **Kollektionen:** der findes ingen side pr. creator ud over creatorens produktkategori (ADR-033).

## Decision
1. **Egen browser source.** Overlayet får sit eget link til OBS med et hemmeligt id på 32 hex-tegn, som creatoren kan forny. Creatoren placerer og skalerer det frit i OBS, uafhængigt af alerts.
   - **Siden:** står uden for temaet og har streng CSP (kun egne billeder og scripts med nonce).
   - **Opdatering:** siden spørger hvert 10. sekund efter ændringer (rate-limited som alert-feedet) og genindlæses, når creatoren har gemt.
   - **"Vis nu":** knappen i dashboardet viser reklamen med det samme.
2. **Fem designs:**
   - **Spotlight:** ét stort fritlagt produkt ad gangen med navn og pille.
   - **Hylde:** 3–4 produkter på række på en glasbjælke med pillen.
   - **Karrusel:** en smal stribe, hvor produkterne glider forbi, og pillen står fast.
   - **Kort i hjørnet:** et lille kort med produkt, navn og pille.
   - **Tre i front:** tre produkter, hvor de to yderste står på skrå i 3D (projektejerens forslag), med pillen under. Produkterne skifter plads.
   - **Fælles for alle:** creatoren vælger accentfarve, lyst eller mørkt kort, pillens tekst, hvor ofte (hvert 1.–60. minut, standard 10), hvor længe (5–60 sekunder, standard 15) og ind- og ud-animation (fade, glid, pop, zoom, sløring).
3. **Produkter:** op til 12 af creatorens udgivne produkter i valgt rækkefølge, eller de nyeste. Pillen er ren tekst på højst 60 tegn uden links, med samme regel som Twitch-panelet (ADR-112), og kommandoer med `!` vises med fed.
4. **Billeder uden baggrund:**
   - **Automatisk:** når creatoren vælger et produkt, fjerner browseren en ensfarvet baggrund fra produktbilledet (flood fill fra kanterne med tolerance). Den beskærer til motivet og gemmer en PNG. Det kører lokalt, uden ekstern tjeneste.
   - **Upload:** creatoren kan uploade sin egen PNG uden baggrund til et produkt, og den går forud for den automatiske.
   - **Opbevaring:** billederne er offentlige filer (de viser udgivne produkter) i `uploads/merchboard-merch-ad/<creator>/`, kontrolleret som PNG, højst 4 MB og 2000 px.
   - **Fejl:** kan baggrunden ikke fjernes, fordi den ikke er ensfarvet, siger siden det og foreslår upload.
5. **`!merch` i chatbotten** (Alerts → Chatbot):
   - **Indstillinger:** creatoren slår kommandoen til og skriver teksten, højst 200 tegn med `$Link`. Mangler `$Link`, sættes linket bagerst.
   - **Platforme:** Twitch og Kick. Kick-beskeder udløser nu action `merchboard_kick_chat_message` som Twitchs. YouTube er ikke med, fordi det kræver løbende opslag.
   - **Cooldown:** 30 sekunder pr. kanal som standard (10–300).
   - **Linket:** creatorens kategoriside i shoppen (`get_term_link`), ellers shoppens forside.
   - **Botten:** svarer med `ChatSender::send_now()`, også når creatorens ordrebeskeder er slået fra.
6. **Global knap:** `community_merch_ad_enabled` under Indstillinger → Community, fra som standard (ADR-108). Den slår siden "Merch-reklame" i MitCCMerch og overlayet til og fra. `!merch` hører til chatbotten og har ingen global knap ud over chatbotten selv.
7. Leverandørnavne vises aldrig.

## Alternatives considered
- **Del af alert-overlayet:** ingen ekstra browser source, men placering og pauser bliver sværere. Fravalgt.
- **AI-fjernelse af baggrund i browseren:** en download på ca. 40 MB og langsommere. Fravalgt indtil videre; upload dækker de svære billeder.
- **Kun motivet (printfilen):** viser ikke produktet, og printfilerne er private. Fravalgt.
- **Kun Twitch for `!merch`:** mindre arbejde, men projektejeren valgte også Kick.

## Reason
Creatoren får en reklame, der ser moderne ud og ikke står på skærmen hele tiden. `!merch` og pillen hænger sammen med Twitch-panelet.

## Security
- **Overlay-id'et:** det eneste, der giver adgang til overlayet. Det kan fornyes, og opdateringskaldet er rate-limited.
- **Uploads:** kun PNG, kontrolleret med `getimagesize`, størrelses- og pixelgrænse og et filnavn, serveren selv laver. Gemmes kun for creatorens egne produkter.
- **Tekst:** pillen og `!merch`-teksten er ren tekst. Overlayet bygger alt med `textContent`.
- **Cooldown:** forhindrer, at `!merch` bliver brugt til spam.

## Migration/data implications
Ingen schemaændring. Ny creator-meta `merch_ad` og `merch_command`, filer i `uploads/merchboard-merch-ad/`, den globale knap og transienter til cooldown og rate limit.

## Consequences
- Creatoren skal tilføje en ny browser source i OBS.
- Kick-kommandoer kan bruges af senere funktioner.

## Related
ADR-033, ADR-065, ADR-066, ADR-108, ADR-112

# ADR-114: Produktbilleder uden baggrund fra produktdesigneren (PNG)

## Date
2026-11-15

## Status
Accepteret af projektejeren 2026-11-15. Udgives i 2.2.0 sammen med fase 48–50.

**Statusnote 2026-11-15 (bygget, `4cf006a`):**
- Admin-siden er en fane på Merch Dashboard → Forslag ("Billeder uden baggrund"), ikke under Produktdesigner. Projektejerens regel fra 2026-11-02: alt, admin godkender, er en fane der.
- De afventende billeder gemmes i shop-produktets meta `_merchboard_cutouts`, ikke i versionens `files`. Et udkast kopieret fra live-versionen deler dens filer, og et nyt stempel sletter udkastets filer.
- Ved godkendelse bliver PNG'en versionens mockup. Den gamle private JPEG slettes, men det gamle billede bliver i mediebiblioteket (slot `replaced:<side>:<farve>`). "Fortryd" laver en privat kopi igen ud fra det. `_merchboard_cutouts_swap` husker, hvad der blev byttet.
- Twitch-panelet viser shoppens billede og får PNG'en med godkendelsen; panelets ZIP hos Twitch er uændret.
- Udbyderfotos genkendes på versionens `mockup_state` (`ready` eller `running`).

**Statusnote 2026-11-15 (projektejerens præcisering):**
- **Skabelonens eget foto er omridset.** Skabelonernes billeder er allerede uploadet som PNG uden baggrund. Er sidens baggrund i en farve en PNG med gennemsigtige pixels, er den selv omridset. Rækkefølgen er: silhuet, sidens eget PNG-foto, farvemaske. Silhuetten er kun nødvendig, hvor fotoet har baggrund.
- **Ingen omrids:** en side uden omrids forbliver JPEG på hvidt, både i designeren og på admin-siden.
- **Én knap kører det hele.** "Brug billeder uden baggrund på alle produkter" laver billederne og sætter dem i shoppen med det samme, produkt for produkt, uden en godkendelse pr. produkt. "Fortryd" pr. produkt består, og det enkelte produkt kan stadig laves og godkendes for sig.
- **Leverandører:** Printful bedes om PNG ved katalogimport og produktbilleder, og en PNG-skabelon foretrækkes. Mediebiblioteket mærker kun et billede uden baggrund (`_merchboard_transparent`), når PNG'en faktisk har gennemsigtige pixels.
- **Uden formatvalg:** Gelato, Prodigi og Printify har ikke et formatvalg i de kald, vi bruger. Deres billeder bruges, som de kommer.
- **Fotos på hvidt** (fx kopper fra PSD-skabeloner): admin-siden laver silhuetten fra skabelonens foto ved at fjerne en ensfarvet baggrund, og den automatiske kørsel gør det først. En silhuet giver aldrig en ny version af basisproduktet (`BaseProductService::set_silhouette()`). Den afvises, hvis PNG'en ikke har gennemsigtige pixels.
- **Leverandørfotos (projektejerens ønske 2026-11-16: "Alle leverandørfotos skal kunne være PNG uden baggrund"):** pkt. 6 er erstattet.
  - **Hvem:** fotos fra Printful, Gelato og Prodigi kommer nu med på siden, når de stadig har baggrund (JPEG, eller PNG uden gennemsigtige pixels).
  - **Hvordan:** admins browser fjerner den ensfarvede baggrund fra selve fotoet og gemmer en PNG i fotoets egen størrelse. Den tegnes ikke igen ud fra skabelonen.
  - **Derefter:** Godkend, Fortryd og den automatiske kørsel virker som for designerens billeder.
  - **Kun studiefotos** (projektejerens test samme dag: et miljøfoto mistede det meste af personen). Et foto tilbydes kun, når baggrunden er lys og ensfarvet langs mindst 90 % af kanten: kantens median, hvor den mørkeste kanal er mindst 200, og hvor punkterne ligger højst 40 fra den.
    - Tjekket sker både på serveren (`ImageProbe::studio()`, husket pr. fil) og i browseren (`not_studio`).
    - En fritlægning, der næsten intet efterlader (under 4 %), afvises.
    - Miljøfotos forbliver, som de er.
- **PSD-scenens baggrund:** importen holder PSD'ens baggrundslag for sig (`background: true` på trinnet), og billedet uden baggrund udelader det, som en PNG-eksport med laget skjult. For scener importeret før fjernes en ensfarvet baggrund i det første, dækkende billede ved tegningen. Billedet har scenens egen størrelse (`mockup_size()`).
- **PSD-scener** (fx kopper) tegnes uden det hvide dokument, hvor PSD'ens egne billeder ikke dækker. Hvidt regnes ud af halvt dækkede kanter. Uden en gennemsigtig pixel forbliver de JPEG. Pkt. 3's "PSD-scener får JPEG som før" gælder ikke længere.

## Context
Merch-reklamen (ADR-113) og Twitch-panelet (ADR-112) skal vise produkterne uden baggrund. Det fungerer dårligt at fjerne baggrunden fra shoppens billeder bagefter, fordi baggrunden ofte ikke er ensfarvet.

Produktdesignerens billeder tegnes i creatorens browser ud fra skabelonens lag (baggrundsfoto, farvemaske, design, skygge, lys). I dag tegnes de på hvidt og gemmes som JPEG, og der findes ingen funktion til at lave dem igen.

Projektejeren vil have:
- billeder uden baggrund (PNG) til reklamen og Twitch-panelet;
- at de også erstatter shoppens billeder, men først efter admins godkendelse på en side, der viser gammelt og nyt billede;
- at nye produkter fremover får PNG-billeder uden baggrund.

## Decision
1. **Silhuet pr. side:**
   - Skabelonens sider får et valgfrit lag `silhouette`: en PNG, hvis synlige pixels er produktets omrids.
   - Mangler laget, bruges farvemasken (`color`), som er omridset på de fleste skabeloner.
   - Sider, der kun har farvefotos (fx katalogimport), skal have en silhuet. Admin kan lave den automatisk fra baggrundsfotoet (fjerner en ensfarvet baggrund i browseren) eller uploade den.
2. **Tegning uden baggrund:** samme tegning som i dag, men uden det hvide underlag. Til sidst klippes billedet til silhuetten (`destination-in`), så baggrund, skygge uden for produktet og design uden for produktet forsvinder. Gemmes som PNG i skabelonens størrelse, så alle farver og sider har samme beskæring.
3. **Nye produkter:** når creatoren indsender, er shoppens billeder (`mockup:<side>:<farve>`) PNG uden baggrund for de sider, der har en silhuet. Sider uden silhuet (og PSD-scener) får JPEG som før. Nærbilleder af broderi forbliver JPEG.
4. **Eksisterende produkter:** en ny admin-side "Billeder uden baggrund" (Merch Dashboard → Produktdesigner) viser alle godkendte designer-produkter.
   - **Nye billeder:** admins browser tegner dem ud fra de gemte printfiler og skabelonens lag (samme regler som pkt. 2) og gemmer dem på versionen som afventende.
   - **Visning:** gammelt og nyt billede side om side, det nye på et ternet underlag.
   - **Godkend:** de nye billeder kommer i mediebiblioteket og erstatter produktets og variationernes billeder i samme rækkefølge. De gamle billeder slettes ikke.
   - **Fortryd:** sætter de gamle billeder tilbage.
   - **Knapper:** "Lav nye" findes pr. produkt og for alle.
5. **Reklamen og Twitch-panelet:**
   - Et billede, der er gennemsigtigt fra designeren, er mærket med attachment-meta `_merchboard_transparent`.
   - Reklamen bruger det som billede uden baggrund uden fritlægning.
   - Rækkefølgen er: creatorens egen upload går forud, derefter designerens PNG, derefter den automatiske fritlægning.
6. **Udbyderfotos:** fotos fra Printful, Gelato og Prodigi erstatter stadig browserens billeder, hvor de bruges, og har baggrund. Admin-siden viser dem som "fotos fra leverandøren (uændret)".

## Alternatives considered
- **AI-fritlægning af de færdige billeder:** usikker og tung; designeren kender allerede produktets omrids.
- **Kun et ekstra PNG til reklamen:** projektejeren vil også have shoppens billeder uden baggrund.

## Reason
Designeren tegner selv billederne, så omridset er kendt. Billeder uden baggrund kan laves præcist uden gæt.

## Security
- **Admin-siden:** kræver `merchboard_manage_designer` (eller administrators kapabilitet til designeren). Filer hentes kun gennem admin-ruter med kontrol.
- **Upload:** kun PNG i versionens skabelonstørrelse.
- **Godkendelse:** nonce og audit (`designer_cutouts_approved`, `designer_cutouts_reverted`).

## Migration/data implications
- Ingen schemaændring.
- Versionens `files` får nøglen `cutouts` (`{side:{farve:fil}}`).
- Produktet får post-meta med de gamle billeder til "Fortryd".
- Attachment-meta `_merchboard_transparent` markerer billeder uden baggrund.

## Consequences
- PNG-filer er større end JPEG.
- Shoppens produktsider viser produktet på sidens egen baggrund.

## Related
ADR-080, ADR-096, ADR-099, ADR-112, ADR-113

# ADR-115: Gelato-produkter med egne valg, formatgrupper, retning og skærelinje

## Date
2026-11-15

## Status
Foreslået 2026-11-15. Projektejeren har valgt "design pr. formatgruppe, men alle størrelser med, uanset målene" og "eget design pr. retning". Accepteret af projektejeren 2026-11-21 ("så derefter skal vi køre fase 52"). Version 2.3.0 (fase 52).

**Gennemførelsen 2026-11-21:**
- **Formatgrupper:** en størrelse går i den gruppe, hvis største størrelse (printfilen) har den nærmeste form inden for 3 %. Fine Art Poster giver præcis 8 grupper pr. retning. **Statusnote 2026-11-22 (ADR-119):** grupperne samles nu efter Gelatos færdige mål inden for 1 %, så Fine Art Poster får 11 pr. retning. Formatsider får et fladt ark som skabelon i stedet for Gelatos foto.
- **Grupperingen gælder** også skabeloner uden farve.
- **Farve og størrelse:** katalogets `gco_` og `gsi_` vinder fortsat over skabelonens egne navne, som før.
- **Gelatos egne mockups** bruges ikke på formatgruppers sider. De deler placering, så browserens billeder på Gelatos gruppefoto bliver. **Statusnote 2026-11-21:** ADR-117 tilføjer Gelatos miljøbilleder pr. formatside som ekstra billeder. Browserens billeder bliver.
- **Beskæringen af printfilen** sker i det signerede admin-download for ordrelinjens størrelse (`DesignerVersionFiles` med `size`), og beskæringen gemmes som egen fil.

## Context
Lumise-addon'et "CCMerch Udbydere" 1.2.4–1.2.7 fik rettelser til Gelato-produkter med andre valg end farve og størrelse. Projektejeren gav lov til at læse dets kildekode som forlæg 2026-11-15.

**Testskabelon:** Fine Art Poster `68af8365-1ca7-4207-af23-15b6378d0128`.
- 58 varianter: 29 størrelser × Orientation (Vertical/Horizontal).
- Printflade `"1"` og 4 mm bleed.
- 28 forskellige printformater.

**Dashboardets Gelato-import i dag:**
- laver kun farve × størrelse og mister retningen uden besked;
- læser printflader fra den første variant;
- klipper størrelsesnavne ved 20 tegn;
- sorterer ikke størrelserne;
- kalder printfladen "1";
- kender ingen skærelinje.

**Forskellen fra Lumise:**
- **I Lumise** designer kunden én variant ad gangen, så hver variant kan have sin egen printflade.
- **Hos os** designer creatoren én gang pr. side, og produktet sælges i alle størrelser. "Sider pr. størrelse" findes (`BaseView::$sizes`), men en side er knyttet til størrelser, ikke til farve eller retning. Et basisprodukt har højst 8 sider og 30 størrelser.

## Decision
1. **Akser fra skabelonens valg** (som addon'ets `axes()`).
   - **Størrelse:** et valg ved navn Size/Sizes/Format/Størrelse.
   - **Farve:** et valg, hvis navn indeholder Color/Colour/Farve, ellers `gco_` i productUid.
   - **Første akse:** farven og alle andre valg (Orientation, Paper, Frame, Material, Finish).
     - Navnene oversættes: Retning, Papir, Ramme, Materiale, Overflade, og Lodret/Vandret for Vertical/Portrait og Horizontal/Landscape.
     - Flere valg samles med " / ".
   - **Attributnavne:** akserne bliver WooCommerce-attributnavnene, fx "Retning" og "Størrelse". Tøj beholder "Farve" og "Størrelse".
   - **Dubletter:** to varianter med samme værdier tælles og vises i importen; ingen forsvinder uden besked.
2. **Formatgrupper** (projektejerens valg):
   - **Grupper:** pr. værdi af den første akse, når den ikke er en farve (fx Lodret), samles størrelserne efter printfladens form. Forholdet mellem bredde og højde må højst afvige 3 %.
   - **Sider:** hver gruppe bliver sin egen side (designfane) med sit eget foto, printområde og printmål, knyttet til gruppens størrelser og retning.
   - **Plakaten:** 8 grupper pr. retning, så alle 29 størrelser kommer med. Fx deles A0–A3, 21×29,7 og 50×70 om ét design; de kvadratiske om ét.
   - **Grænser:** et basisprodukt må have op til 24 sider og 60 størrelser (før 8 og 30).
   - **Printmål:** sidens printmål er gruppens største størrelse, så printfilen har nok opløsning til dem alle.
3. **Retning (eget design pr. retning)** (projektejerens valg):
   - **Nyt felt:** en side kan, ud over størrelser, være knyttet til værdier af den første akse (`BaseView::$colors`), fx kun "Lodret".
   - **Designeren** viser kun de sider, der hører til de valgte værdier og størrelser.
   - **Krav:** hver valgt kombination skal have et design, ellers afvises indsendelsen (som `design_sizes` i dag).
   - **Kun én retning:** creatoren kan sælge kun lodret ved kun at vælge den.
4. **Printfil pr. størrelse:**
   - **Én printfil pr. side**, som i dag, i gruppens største størrelse.
   - **Afvigende form:** en størrelse, hvis form afviger fra sidens (højst 3 %), får printfilen beskåret i midten til sit eget forhold ("Fyld"). Det sker, når filen hentes af leverandøren (`SignedPrintFiles`, beskæringen gemmes). Designet er det samme; kun kanterne skæres.
   - **Ordrelinjen** finder sin side ud fra både størrelse og retning.
5. **Mål pr. variant:** hver størrelse får sit eget printmål (mm og dpi) fra sin egen variants `imagePlaceholders`, ikke kun den første variants. Fotoet og printområdet måles pr. værdi af den første akse (markør- og blank-produkter pr. værdi, som addon'ets `render_kinds()`).
6. **Størrelsesnavne og rækkefølge:**
   - **Navne:** op til 60 tegn. Navne sammenlignes efter rensning (dobbelte mellemrum samles), og `"` i navne virker hele vejen.
   - **Rækkefølge:** tøj XS < S < M < L < XL < 2XL … 8XL (XXL = 2XL). Alt andet sorteres efter printfladens areal, fra mindst til størst; lige store beholder skabelonens rækkefølge.
7. **Printfladens navn:** `"1"` vises som "Forside", andre tal som "Side 2", "Side 3" … Nøglen er uændret.
8. **Skærelinje (bleed):**
   - **Data:**
     - De færdige mål hentes fra Gelatos produkt-API (`GET https://product.gelatoapis.com/v3/products/{productUid}`, `dimensions` i mm). Det er Gelatos eget API, og nøglen findes allerede.
     - Bleed = (printflade − færdigt mål) / 2 pr. akse, kun mellem 0,5 og 15 mm. Bredde og højde prøves også byttet om.
     - Svaret caches 30 dage pr. productUid. Fejl caches ikke og sletter aldrig en gemt bleed.
     - Bleed gemmes pr. side og størrelse.
   - **Designeren:**
     - grå nedtoning uden for skærelinjen;
     - en rød stiplet linje (#e0262b) med hvid kant;
     - teksten "Alt uden for den røde linje kan blive skåret af."
   - **Aldrig i eksporten:** linjerne kommer aldrig med i det gemte design, printfilen (som beholder hele bleed), mockups eller billeder uden baggrund.
   - **Eksisterende basisprodukter:** "Hent bleed fra Gelato" på basisproduktet.
9. **Kun Gelato i denne fase.** Printful, Prodigi og Printify er uændrede. Logikken for akser, navne og rækkefølge lægges, så de kan bruge den senere.

## Alternatives considered
- **Ét design tilpasset alle størrelser:** fravalgt af projektejeren. Forskellige formater beskæres for meget.
- **Creatoren vælger få størrelser:** fravalgt. Projektejeren vil have alle størrelser med.
- **Én printfil pr. størrelse fra browseren:** 58 store filer pr. plakat er for tungt at sende. En beskæring af gruppens fil på serveren giver det samme.
- **Retning som del af størrelsen** ("A3 lodret"): giver 58 størrelser og én attribut i stedet for to.

## Reason
- Formatgrupper giver hver form sit eget design uden at miste størrelser.
- Retning som akse giver de to attributter, kunderne kender fra Lumise.
- Bleed fra Gelatos egne data viser creatoren, hvad der skæres af, uden at ændre printfilen.

## Security
- **Gelatos produkt-API:** kun GET, med den eksisterende nøgle.
- **Beskæringen af printfiler** sker kun i den signerede rute og ændrer aldrig den gemte fil.
- **Ingen nye kapabiliteter.** Basisprodukter kræver `merchboard_manage_designer` som i dag.

## Migration/data implications
- **Ingen schemaændring.** Sider gemmes som JSON på basisproduktet.
- **Nye felter:** `BaseView` får `colors`, printmål pr. størrelse og bleed pr. størrelse.
- **Eksisterende basisprodukter** er uændrede, til de importeres igen, eller bleed hentes.
- **Versioner:** ændrede sider giver en ny version af basisproduktet efter de eksisterende regler.

## Consequences
- Plakater får mange designfaner (16 for Fine Art Poster). Designeren skal gøre det tydeligt, hvilke størrelser hver fane dækker.
- Leverandørens beskæring af gruppens printfil fjerner højst 3 % i den ene retning.

## Related
ADR-080, ADR-084, ADR-096, ADR-099, ADR-102, ADR-114

# ADR-116: Sikkerhedsrettelser efter tjekket af ccmerch.dk (2.2.1)

## Date
2026-11-21

## Status
Accepteret af projektejeren 2026-11-21. Udgives som 2.2.1.

**Projektejerens valg 2026-11-21:**
- **Selvoprettelse:** forbliver som i dag (ADR-091 uændret), uden ekstra godkendelse.
- **Mockups:** 100 forhåndsvisninger pr. creator pr. døgn.
- **Uploads:** 500 MB upload-plads pr. creator.

## Context
Et sikkerhedstjek af koden på ccmerch.dk 2026-11-21 fandt otte svagheder (M1–M3, L1, L2, L4, L5). L3 var allerede lukket i nginx.
- **M1:** long-polls på overlay-feedet kunne binde PHP-workers.
- **M2:** merch-reklamens statuskald skrev en transient for hvert gættet id.
- **M3:** selvoprettede creators kunne bruge uploads og mockup-kald uden grænse pr. døgn.
- **L1:** CVR-kvoten kunne bruges op af få konti, og tællingen var ikke atomisk.
- **L2:** Twitch-beskeder, der blev leveret igen, kørte handlingen igen.
- **L4:** feedet kunne bladres helt tilbage i alert-historikken.
- **L5:** rate limits talte `REMOTE_ADDR`, som bag Cloudflare uden real_ip er Cloudflares adresse.

## Decision
1. **Klient-IP (L5):** `Core\Http\ClientIp::address()` er den eneste kilde til besøgendes adresse i rate limits.
   - `CF-Connecting-IP` bruges kun, når `REMOTE_ADDR` ligger i Cloudflares offentliggjorte intervaller (https://www.cloudflare.com/ips/, filteret `merchboard_trusted_proxy_ranges`).
   - Ellers bruges `REMOTE_ADDR`. En forespørgsel direkte til origin kan ikke forfalske headeren.
   - Kun gyldige IPv4- og IPv6-adresser tæller.
   - Det ændrer ADR-091's "aldrig en videresendt header": headeren bruges kun fra Cloudflare.
2. **Long-poll (M1)** for både creatorens og det globale overlay (`OverlayLongPoll`):
   - Højst 2 forespørgsler pr. overlay-id venter samtidig, hver med en MySQL named lock (`merchboard_feed_<hash>_<n>`). Uden ledig plads svares straks som uden `wait`.
   - Højst 120 feed-forespørgsler i minuttet pr. besøgsadresse på tværs af id'er, talt før id'et slås op.
   - `WAIT_SECONDS` forbliver 8. Med pladserne er antallet af ventende workers pr. id begrænset, uanset ventetiden, og en kortere ventetid ville kun give flere forespørgsler.
3. **Merch-reklamens status (M2):** id'et slås op først. Kun kendte id'er tælles pr. id. Ukendte tælles pr. besøgsadresse (højst 30 i minuttet, derefter 429).
4. **Historik (L4):** feedet går aldrig længere tilbage end creatorens nyeste 20 alerts (for det globale overlay: de nyeste 20 i alt). `after=0` giver derfor ikke de ældste.
5. **Twitch (L2):** en besked, der allerede er gemt (samme Twitch-besked-id), svarer 204 uden at køre `merchboard_twitch_chat_message`, som Kick-stien. HMAC og tidsstempel er uændrede.
6. **CVR (L1):**
   - højst 4 opslag pr. creator pr. døgn (før 10);
   - creators, der ikke er live (ADR-091), deler højst 20 af sitets 40, så resten er forbeholdt live creators;
   - tællerne læses og hæves under en named lock.
7. **Kvoter (M3):**
   - højst 100 forhåndsvisninger (mockup-opgaver hos leverandøren) pr. creator pr. døgn (dansk tid), talt atomisk. Overskrides den, svarer serveren 429 `preview_quota`, og designeren viser en tydelig besked;
   - creatorens upload-plads er 500 MB (før 1 GB) og fortsat højst 200 filer. Eksisterende filer bliver liggende; nye afvises med `upload_quota`.
8. **Selvoprettelse:** forbliver som i ADR-091 (projektejerens valg). Kvoterne gælder alle creators.

## Alternatives considered
- **Godkendelse af nye creators før dashboardet:** fravalgt af projektejeren 2026-11-21. Kvoterne begrænser misbrug i stedet.
- **Kortere long-poll:** giver flere forespørgsler uden at begrænse antallet af workers; pladserne gør det.
- **En atomisk tæller i en egen tabel:** kræver migration; named locks findes allerede i projektet.

## Reason
Hver offentlig eller creator-styret handling, der koster workers, databaserækker eller kvote hos andre tjenester, får en grænse, der ikke kan omgås ved at gætte id'er, skifte konto eller sende falske headere.

## Security
- **Ingen nye offentlige endpoints.** Grænserne skriver kun transients med hash af id eller adresse i navnet.
- **Named locks** frigives ved forespørgslens slutning. Uden named locks (SQLite i Playground) venter ingen forespørgsel.

## Migration/data implications
- **Ingen schemaændring.**
- **Gamle filer:** eksisterende uploads over 500 MB slettes ikke.

## Consequences
- **Ekstra overlay-vinduer:** et tredje åbent overlay-vindue med samme id får svar hvert 5. sekund i stedet for long-poll.
- **Mange overlays fra samme adresse:** en meget stor stream-opsætning med mange overlays fra samme adresse kan ramme grænsen på 120 i minuttet.

## Related
ADR-065, ADR-091, ADR-105, ADR-113, ADR-080

# ADR-117: Gelatos miljøbilleder på plakater (formatgrupper)

## Date
2026-11-21

## Status
Accepteret af projektejeren 2026-11-21 (planen godkendt). Projektejerens valg:
- Gelato laver billederne pr. design. Browseren sætter dem ikke sammen.
- Billederne kommer i tillæg til det flade plakatbillede.

Version 2.3.0 sammen med fase 52 (fase 53).

## Context
Projektejeren vil have Gelatos mockups med "miljøer" på plakaterne.

**Diagnosen af Fine Art Poster på stg 2026-11-21:**
- Skabelonen har to valgte scener (`previewScenes`).
- Hvert Gelato-produkt med én variant giver ét billede pr. scene: billede 0 (primær scene) er en stue med plakaten frit på væggen, og billede 1 er den flade plakat.
- Importen bruger det flade billede som skabelon til designfeltet (`slots[side] = "1"`).
- **I dag** udelader `GelatoMockups::photographed()` formatgruppers sider (ADR-115), så plakater kun får browserens flade billeder.

## Decision
1. **Ét skjult Gelato-produkt pr. brugt formatside.**
   - Siden skal have et design og ligge på en valgt retning.
   - Produktet har én variant: gruppens største størrelse i sidens retning, fra den importerede variantliste.
   - Variantens billedfelt får sidens printfil (signeret URL, farvedesignets del).
   - Ét produkt med én variant giver alle scenernes billeder (det viste importens 32 renders). Ved flere varianter i ét produkt er det uvist, om scener uden variant-binding kommer med.
   - Højst 4 produkter oprettes pr. kørsel. Resten oprettes og polles hvert 30. sekund.
2. **Billederne:** alle produktets billeder undtagen sidens skabelonbillede (det flade).
   - De gemmes i versionens `mockups` under reserverede nøgler `_scene-<n>` med retningen som farve, som `_photo-` og `_close-`.
   - Browserens egne billeder erstattes aldrig. **Statusnote 2026-11-22 (ADR-119):** Gelatos flade billede erstatter browserens, når admin har valgt det.
   - Flere scener i Gelato-skabelonen kommer med af sig selv.
3. **Godkendelse:**
   - Mens produkterne laves, er `mockup_state` `running`, og designet kan ikke godkendes (som i dag, inkl. `STALE_MOCKUPS`).
   - `ready`, når alle sider er færdige.
   - Fejler en side, bliver tilstanden `failed`:
     - de miljøbilleder, der lykkedes, bliver;
     - admin får den eksisterende mail;
     - designet kan godkendes.
4. **Shoppen:**
   - Miljøbillederne kommer i galleriet efter retningens flade billeder.
   - Variationsbillederne forbliver de flade.
   - Et miljøbillede kan vælges som hovedbillede på et live produkt ("Miljø 1" …), men ikke ved indsendelsen, fordi det laves bagefter.
   - Miljøbilleder tilbydes ikke til "Billeder uden baggrund".
5. **Uændret:**
   - andre Gelato-sider (én opgave `all` som før);
   - Printful og Prodigi;
   - legacy-produkter.
6. **Navne:** creators og kunder ser "Miljø", aldrig leverandørens navn.

## Consequences
- **Gelato-butikken:** en indsendelse med alle størrelser i begge retninger giver 16 skjulte produkter. Gelato har intet kald til at slette dem.
- **Ventetid:** godkendelsen venter typisk 2–6 minutter på billederne.
- **Test:** kan kun køre på et site, Gelato kan nå (stg), fordi Gelato henter printfilen via URL.

## Related
ADR-082, ADR-096, ADR-098, ADR-114, ADR-115

# ADR-118: Fælles design på tværs af plakatformater

## Date
2026-11-21

## Status
Accepteret af projektejeren 2026-11-21 (planen godkendt). Projektejerens valg:
- creatoren vælger tilpasningen pr. format;
- deling sker pr. retning.

Version 2.3.0 sammen med fase 52 og 53 (fase 54; projektejerens valg 2026-11-22).

## Context
**I dag:** en plakat (ADR-115) har en formatside pr. formatgruppe og retning, fx "Lodret – format 1" (A-serien) og "Lodret – format 2" (kvadrat). Creatoren skal lave et design på hver side for sig, og størrelserne vælges i én flad liste.

**Projektejeren vil have:**
- størrelserne valgt ud fra formaterne;
- ét design, der deles af formaterne og tilpasser sig automatisk;
- mulighed for, at enkelte formater får deres eget design.

## Decision
1. **Fælles design pr. retning:**
   - Designet gemmes én gang i dokumentet som `formats.shared[<retning>] = { width, height, objects }`. Det er en master i referenceformatets printpixel.
   - Hver tilknyttet formatside får en tilpasset kopi i `sides[side]`.
   - Serverens regler læser kun `sides`: dækning, pris, printfiler, mockups, Gelatos miljøbilleder og ordrefiler. De er derfor uændrede, og kopien er det, der trykkes.
2. **Valg pr. formatfane:**
   - Hver formatfane er på "Fælles design" eller "Eget design" (`formats.links[side] = <retning>`; en side uden link har eget design).
   - Nye plakatdesigns starter fælles.
   - "Eget design" tager den aktuelle tilpassede kopi med som udgangspunkt.
   - Designs uden `formats` er uændrede: hver side har sit eget.
3. **Tilpasning pr. tilknyttet format** (`formats.fit[side]`), som creatoren vælger:
   - **`smart` (standard):** et objekt, der dækker hele feltet, fylder det nye felt. Andre objekter beholder deres relative placering og skaleres efter den korte side.
   - **`fill`:** hele designet dækker feltet, og det, der stikker ud, beskæres.
   - **`fit`:** hele designet er inden for feltet, og kanterne får baggrundsfarven, ellers hvid.
   - Hver tilpasning er en ensartet skalering plus forskydning pr. objekt og kan vendes om. En ændring på en tilknyttet fane føres derfor tilbage til masteren og ud til de andre.
4. **Størrelser pr. format:** plakater viser størrelserne grupperet pr. format i den viste retning, med "Vælg hele formatet". Valget er fortsat `sizes`.
5. **Serveren:**
   - `DesignValidator` beholder og validerer `formats` på dokumentets og farvedesigns' niveau:
     - siderne skal være formatsider på retningen;
     - tilpasningen skal være `smart`, `fill` eller `fit`;
     - masterens objekter valideres som andre objekter;
     - grænsen er 256 KB i alt.
   - "Kopiér design" rydder links til sider, der ikke findes.
   - Ingen schemaændring.
6. **Prisen er uændret:** hver kombination af størrelse og retning har én side.

## Consequences
- **Plads:** dokumentet indeholder masteren plus en kopi pr. tilknyttet format. 256 KB rækker til mange formater, fordi billeder kun gemmes som asset-id.
- **Kopier:** en kopi laves af browseren. Serveren tjekker ikke, at den svarer til masteren, men kopien er det, der trykkes og godkendes.

## Related
ADR-096, ADR-115, ADR-117

# ADR-119: Plakater som i Gelato, det færdige produkt fra Gelato og valg af mockups

## Date
2026-11-22

## Status
Accepteret af projektejeren 2026-11-22 (planen godkendt). Den sidste del af fase 54, version 2.3.0. Ændrer ADR-115 (formgrupper) og ADR-117 pkt. 2 (browserens flade billeder).

## Context
Projektejeren har opdateret plakaterne i Lumise-addon'et "CCMerch Udbydere" 1.7.0–1.8.7 og vil have det samme i MitCCMerch. Addon'et er læst efter projektejerens tilladelse (read-only), ikke kopieret.

**I dag:**
- en formatside har Gelatos foto som skabelon;
- feltet måles med markører;
- de flade billeder i shoppen tegnes af browseren;
- creatoren kan ikke se Gelatos eget resultat, før designet sendes;
- admin kan ikke vælge, hvilke af Gelatos mockups der bruges.

## Decision
1. **Fladt ark:**
   - **Skabelonen:** en formatside får et genereret ark som skabelon, `ImageProbe::sheet()`. Det er 1000 × 1000 px og gennemsigtigt, med et hvidt ark i printfladens forhold inkl. bleed (lang side 940 px, centreret) og blød skygge.
   - **Designfeltet:** hele arket. Skærelinjen og bleed vises med `trims` som før.
   - **Gelatos gengivelser** bruges stadig til flade billeder, miljøer og miniaturer.
2. **Formgrupper:**
   - Størrelser samles efter Gelatos færdige mål inden for 1 %. Før var det printfladen inden for 3 %.
   - Målene kommer fra `/v3/products/{uid}` og gemmes 30 dage. Uden et færdigt mål bruges printfladen.
3. **"Se det færdige produkt":**
   - Knappen, ruten og kvoten (100 pr. døgn) findes allerede. Den bruges nu også til Gelato-grundprodukter.
   - Pr. brugt side laves et skjult produkt med kladdens printfil. For en formatside er det gruppens største størrelse i den viste retning. For andre sider er det farvens første størrelse.
   - Billederne returneres som data-URL'er, og admins valg af mockups gælder.
4. **Gelatos billeder i shoppen:** på en formatside erstatter Gelatos billede på sidens egen plads browserens flade billede, når det er valgt. Fejler Gelato, står browserens billeder.
5. **Valg af mockups:**
   - Importen gemmer en miniature pr. plads i Gelatos billedliste.
   - Admin vælger pladser på grundproduktets side (`gelato_photos` i leverandørdata). Alle er valgt fra start.
   - Formatsider bruger de valgte pladser.
   - Andre Gelato-produkter får de valgte ekstra pladser som miljøbilleder pr. farve, når Gelato binder dem til farvens variant.

## Consequences
- **Plakater importeret før** skal importeres igen (kun stg).
- **Flere former:** Fine Art Poster har 11 former pr. retning. Det giver 44 gengivelser ved import og op til 22 skjulte produkter pr. indsendelse.
- **Forhåndsvisninger:** hver forhåndsvisning efterlader skjulte produkter i Gelato-butikken, fordi API'et ikke kan slette dem.

## Related
ADR-082, ADR-115, ADR-117, ADR-118

---

# ADR-120: Creatoren anmoder om at få designs samlet (CCMerch Design-samling)

## Date
2026-11-22

## Status
Accepteret af projektejeren 2026-11-22 (planen godkendt). Fase 55, version 2.4.0. Udvider ADR-083, ADR-107, ADR-110, ADR-112 og ADR-113. Testet kun mod vores egen efterligning af pluginets data, indtil projektejeren har testet med pluginet på stg.

**Statusnote 2026-11-22 (projektejerens valg; udvider pkt. 6 og ændrer "gaven gælder ét produkt" i ADR-107 og ADR-110 for samlinger):**
- **Frit valg:** har alle samlingens designs samme creator og samme kundepris og grundpris, kan giveren give frit valg på hele samlingen, både som gave og som giveaway. Så vælger vinderen design. Ellers vælger giveren ét design.
- **Samme pris gælder alle varianter:** en 2XL må koste mere end en M, men skal koste det samme i alle designs. Grundprisen skal være ens, fordi en gaves profit bogføres ved købet, og en giveaway koster creatoren grundprisen.
- **Låst ved købet:** vinderen kan vælge mellem de designs, der var i samlingen ved købet, undtagen dem, der siden har fået en anden pris eller ikke sælges mere. Er ingen tilbage med samme pris, gælder koden designs fra købet, op til det betalte beløb, så vinderen aldrig står uden gave.
- **Samlingen er stadig aldrig en varelinje:** købet bogføres på ét af designs' produkter, og de låste designs og priser gemmes med gaven.
- **Teknisk udførelse (55.8a):** priserne sammenlignes med moms efter butikkens adresse, så en vinder i udlandet ikke ser dem som ændrede. En gave låses, når ordrelinjen oprettes i kassen, og en giveaway, når den oprettes. En ulæselig lås er en gave af det ene produkt.

**Statusnote 2026-11-22 (projektejerens valg efter det uafhængige review):**
- **Typeskift (pkt. 7):** et typeskift, mens samlings-pluginet er aktivt, er bevidst, og produktet er ikke længere en samling. For produkter skiftet før 2.4.0 viser fanen "Samlinger" knappen "Ikke længere en samling".
- **Gemte valg af en samling:** Twitch-panelet og merch-reklamen viser samlingens designs hver for sig. Sub-rabatten ser bort fra samlingen, så ingen får en rabat, de ikke fik før.
- **Afvis efter godkendelse:** kladden, anmodningen oprettede, lægges i papirkurven, eller netop de designs, den lagde i en ikke-udgivet samling, tages ud. Fanen siger det før klikket. Udgivne samlinger røres ikke.
- **Tilføjelse er klar, når alle designs er inde.** "Luk som delvist udført" lukker den tidligere, og creatoren får at vide, hvilke der kom med.
- **Meta (erstatter pkt. 8 og udvider ADR-080's statusnote af 2026-11-09, projektejerens seneste valg 2026-11-22):** intet creator-produkt synkroniseres til Meta, heller ikke ældre, og heller ingen samling med et creator-design. Intet slettes hos Meta: der laves intet fjernelsesjob, heller ikke for samlinger. Engangsjobbet for designerprodukter fra 1.7.7 er uændret. Hvad Meta-pluginet selv gør ved et produkt, det ikke længere må synkronisere, er ikke afprøvet og skal ses på stg.
- **Sletning af en creator er en undtagelse fra pkt. 4:** den fjerner tilknytningen, også på samlinger.
- **"Se som creator"** må sende anmodninger om samlinger, som ved sletteanmodninger. Audit viser administratoren.
- **Permanent slettede designs tæller ikke med,** hverken i om en samling er creatorens, eller om en anmodning er klar. Mindst ét design skal findes.

## Context
Creators skal kunne bede om at få designs samlet med virksomhedens plugin "CCMerch Design-samling" (1.0.2). Projektejeren gav 2026-11-22 lov til at læse netop den mappe (`CCMerch-Elementor/ccmerch-design-samling`, read-only). Intet er kopieret, kørt eller ændret.

**Sådan virker pluginet:**
- En samling er et produkt af typen `ccm_design_group`, der lister sine designs i `_ccmds_members`.
- Kunden vælger et design og køber designets eget produkt. Pris, printfiler, lager og afregning er derfor designets.
- Mens samlingen er udgivet, skjules designs i shoppen (`_ccmds_group`, `_ccmds_prev_visibility`), og købsknappen på deres egne sider erstattes som standard af et link til samlingen.
- Pluginet har ingen API.

## Decision
1. **Anmodningen:**
   - creatoren anmoder om en ny samling eller om at få designs lagt til en af sine egne;
   - alle creatorens udgivne, synlige produkter kan vælges, både fra designeren og ældre. Produkter, en administrator har skjult, kan ikke;
   - fjernelse og opløsning sker i pluginet.
2. **Godkendelsen:**
   - en ny samling oprettes som kladde. Admin udgiver, og først da skjules designs, og creatoren får besked;
   - tilføjelse til en udgivet samling tager to klik: "Godkend" ændrer intet i shoppen, og "Tilføj og skjul nu" udfører den.
3. **En samling er ikke et produkt, der købes eller gives:** den er ikke creatorens produkt, får ingen ny creator-tilknytning og afvises som varelinje, gave og giveaway. En samling er creatorens, når alle dens designs er det.
4. **Eksisterende tilknytninger på samlinger fjernes ikke.** En ordrelinje uden historik i ledgeren får creator fra produktets nuværende tilknytning, så en fjernelse kunne ændre afregningen.
5. **Twitch-panelet og merch-reklamen** viser hvert design, også når en samling skjuler det.
6. **Gave og giveaway:** giveren vælger designet. Designets produkt gemmes, betales og trykkes. Koden gælder kun det, og vinderen vælger variant som før. Adressen til designet slås op, når linket bruges.
7. **Pluginets data:** én læser (`DesignCollections`) og én skriver kender formatet. Læseren virker også, når pluginet er slået fra. Et enkelt produkt eller et produkt uden type, som stadig lister designs, regnes derfor som samling. En anden type gør ikke.
8. **Meta:** en samling med et designerprodukt synkroniseres ikke (projektejerens beslutning 2026-11-09).
9. **WooCommerce-gem** sker aldrig i vores transaktioner. Godkendelsen kan genoptages uden at lave to kladder.

## Consequences
- Schema 53 med to tabeller til anmodningerne.
- Ændrer pluginet sit dataformat, skal læseren og skriveren rettes.
- Samlinger lavet i hånden er omfattet af de samme regler.
- Integrationssuiten indlæser hverken WooCommerce eller pluginet. Kurv, kasse, tema og rigtige produktgem prøves på stg.

## Related
ADR-033, ADR-068, ADR-080, ADR-083, ADR-107, ADR-110, ADR-112, ADR-113

---

# ADR-121: Kliparts til udvalgte produkter med farvedele

## Date
2026-11-22

## Status
Accepteret af projektejeren 2026-11-22 (planen godkendt). Fase 56, version 2.5.0 foreslået. Udvider ADR-080 (kliparts), ADR-085 og ADR-086 (broderi), ADR-096 (farvedesigns) og ADR-118 (formatdesigns). Ikke bygget endnu.

## Context
Nogle grundprodukter, fx drikkedunke, skal have egne kliparts med dele i fast farve og dele, som creatoren farver. Før denne ADR gælder alle kliparts alle produkter og creators, en klipart er ét billede, og sletning fjerner filen, så design, der bruger den, afvises.

Projektejerens første fil er en PSD med farvedelen som lag med en udvendig streg og en farve- eller gradientoverlejring. Den og to eksporter fra Photoshop er læst read-only og ligger ikke i repoet. En prototype i hukommelsen ramte eksporten med farve med 0,29/255 i gennemsnitlig fejl på hvid bund, og eksporten med gradient (hvid til sort, 45°) med 0,05/255 på sort og 0,35/255 på hvid.

## Decision

**Projektejerens valg (2026-11-22):**
1. **Produkter:** vælges pr. grundprodukt. Kliparts fra før gælder fortsat alle. Et produkt, der fjernes fra listen, virker som en fjernet klipart for det produkt.
2. **Farvedele:** alle lag, hvis navn begynder med `farvet lag` uanset store bogstaver. Resten af navnet er delens navn hos creatoren.
3. **Farvevalg:** én farve eller en gradient med to farver og en vinkel. Admin vælger frit farvevalg eller en palet, som gælder begge. Startværdien er filens farve. En gradient starter i filens første og sidste farvestop.
4. **Stregen** ændres aldrig.
5. **Broderi:** ingen gradient og én tråd pr. del. Stregen får den nærmeste tråd, vises for admin og kan ikke byttes af creatoren.
6. **Låst klipart:** starter midt i feltet og fylder fra top til bund. Størrelse og rotation er låst. Creatoren flytter den kun til siderne, og den forbliver hel i feltet. Er den for bred, tilpasses den bredden, og admin får besked ved upload.
7. **Fjernet klipart:** bliver i design, der bruger den, og i kopier af dem. Den kan ikke vælges til nye design.

**Udførelsen (godkendt med planen):**

8. **Bagning i admins browser:** PSD'en uploades ikke. Der gemmes en forhåndsvisning og ét atlas med de faste lag og pr. del en maske til fyldet og en til stregen. Stregens farve gemmes som tal. Det, der ikke kan tegnes rigtigt, afvises med lagets navn.
9. **Data:** schema 55 med de nullable kolonner `definition` og `retired_at` på `merchboard_designer_assets` og typen `artwork`, som ældre kode afviser. Dele, palet, lås og billeder er uforanderlige: en rettelse er "fjern" og en ny upload. Kun produktlisten kan redigeres.
10. **Designet:** et billedobjekt får farvevalg pr. del, kun når kliparten har dele. Manglende farvevalg afvises og sættes aldrig til standard.
11. **Serveren** håndhæver type, produkt, dele, palet og lås ved gem, kopi og indsendelse. Hvad et design "allerede bruger", læses af de gemte versioner og aldrig af forespørgslen. En låst kliparts størrelse og lodrette plads regnes af serveren. En kliparts fil kan kun hentes, når den tilbydes eller bruges i creatorens egne design.
12. **Tegningen:** gradientens midte er lagets boks, og længden er linjen gennem midten i vinklen ganget med filens skala. Farverne blandes i CIELAB med udjævningen `u + (u²(3 − 2u) − u) · 0,55`, som er målt mod eksporten. Vinklen følger kliparten, når den roteres eller spejles.
13. **Kliparts med dele** skaleres kun proportionalt og har fuld dækkevne.
14. **Broderi:** faste dele låses til tråde som stregen, og paletten begrænser ikke broderede sider. Kræver kliparts alene flere tråde, end siden kan have, kan designet ikke sendes, og creatoren får årsagen.
15. **Opløsning:** giver en klipart under sidens dpi, advares admin ved upload. Uploaden spærres ikke.

## Alternatives considered
- **Delfiler som egne assets:** de ville enten stå i creatorens klipartliste eller kræve opslag i forælderen ved hvert adgangstjek.
- **Samme type `clipart` med begrænsning:** ældre kode ville tilbyde kliparten på alle produkter.
- **SVG eller streg tegnet af Fabric:** giver ikke Photoshops streg, og SVG afvises af sikkerhedshensyn.
- **Rendering på serveren:** fravalgt i ADR-080.

## Reason
Bagning én gang giver samme streg overalt. Browseren skal kun farve masker og stable lag, og det kan sammenlignes med Photoshop.

## Consequences
- Printfilen dannes i browseren, så serveren kan ikke se, om dens pixels passer til designet. Admins godkendelse er det sidste værn og får en liste over designets kliparts.
- Design uden farvedele skal give pixel-ens printfiler som før, fordi broderigebyret følger filens SHA-256.
- Skal en rettelse til 2.4.0 have en migration, tager 2.4.0 de to tomme kolonner med som schema 55, og rettelsen bliver 56.
- En gradient mellem to kulører, broderi og udseendet i en browser er ikke sammenlignet med Photoshop eller et rigtigt tryk.

## Related
ADR-080, ADR-085, ADR-086, ADR-096, ADR-118

# ADR-122: Fotos og printfelter fra Printify via et midlertidigt produkt

## Date
2026-11-23

## Status
Accepteret af projektejeren 2026-11-23 (version 2.5.1). Ændrer ADR-087 punkt 2 og 5. **Statusnote 2026-11-23:** afprøvet i trin 57.2 med projektejerens nøgle og butik. 6 produkter blev oprettet, og alle blev slettet igen. Afprøvningen førte til tre rettelser i punkt 2–4 nedenfor:
- fotoene ligger på `images-api.printify.com`;
- uploads gemmes;
- butikken skrives som id.

## Context
En import fra Printify gav kun navn, farver, størrelser og printmål. Hver side var et hvidt ark, hvor admin selv lagde fotos og tegnede printfeltet. Projektejeren vil have opsætningen helt automatisk, som hos Gelato og Printful.

Katalogets billeder (`/catalog/blueprints/{id}.json`) er en liste med 1–428 URL'er pr. produkt. Listen siger ikke, hvilken farve eller side et billede viser, og ikke hvor printfeltet ligger. Billeder pr. farve og side findes kun på et produkt, der er oprettet i en butik. Her står hvert billede med `position` og `variant_ids`.

## Decision
1. **Midlertidigt produkt.** Importen opretter produktet i den butik, admin har valgt, og tegner det to gange som hos Gelato (`CatalogImport`, `ImageProbe`):
   - én gang med en gennemsigtig fil i alle valgte farver;
   - én gang med en markørfarve pr. side i den første farve.
   
   Printfeltet måles ud fra markørerne, og farvekoderne måles på fotoene. Produktet udgives aldrig.
2. **Oprydning.** Produkt-id'erne gemmes i importdata. Når importen er færdig, fejler eller startes forfra, slettes produkterne, også efter en fejl undervejs. Uploads gemmes: Printify giver de samme få filer (en markør pr. farve og den gennemsigtige) samme id hver gang.
3. **Tilladte kald** ud over ADR-087:
   - `POST /uploads/images.json`;
   - `POST`, `GET` og `DELETE` på `/shops/{id}/products…`;
   - mockup-fotos fra `https://images-api.printify.com`.
   
   Stadig ingen udgivelse, ordrer eller webhooks.
4. **Nøgle og butik.** Nøglen skal også have `shops.read`, `products.read`, `products.write`, `uploads.read` og `uploads.write`. Butikkens id skrives under Indstillinger → Produktdesigner ved siden af nøglen, som Gelatos butik, og gemmes i `merchboard_designer_printify_shop` uden autoload. Uden valgt butik importeres som før med hvide ark.
5. **Sider uden foto.** En side, som Printifys fotos ikke viser (fx et ærme), springes over med den samme besked som hos de andre tjenester.
6. **Navnet.** Fotoene bliver baggrunde, som creators og kunder ser. Filnavne og tekster nævner aldrig Printify for dem.
7. **Én form.** Én tegning viser én størrelse. Har størrelsernes printfelter forskellig form (ADR-087, statusnote 2026-11-02), giver importen derfor hvide ark som før.
8. **Parring.** Fotoene parres på kameraets navn (`camera_label`). Kamera-id'et skifter pr. farve på nogle produkter (Sky Water Bottle, stg 2026-11-23).

**Statusnote 2026-11-23 (projektejerens svar efter stg-testen af Sky Water Bottle):**
- **Rundt print:** viser markøren kun en del af printfeltet (flaske, krus), designes siden på et ark med hele printfeltet som ADR-119's plakater. Ellers designes der fortsat på fotoet.
- **Mockups af indsendte designs fra Printify (`PrintifyMockups`):**
  - creatorens printfiler sendes som signerede URL'er (`SignedPrintFiles`) til et midlertidigt produkt i den valgte butik;
  - de visninger, admin har krydset af på grundproduktet ("Mockups fra Printify", `printify_photos`), hentes i hver valgt farve. Sidens egen visning erstatter browserens mockup, og de andre bliver miljøbilleder (`_scene-N`);
  - produktet slettes, og uploads arkiveres (`POST /uploads/{id}/archive.json`), også ved fejl;
  - godkendelsen venter, mens det sker. Fejler Printify, bliver browserens mockups stående, og admin får besked.
- **Omgjort:** ADR-087's fravalg af mockups fra Printify. Printify modtager nu creatorernes printfiler, men kun på produkter, der aldrig udgives.
- **Afprøvning 3:** et stribet ark på flasken viste, at hele arket ligger rundt om flasken, og at upload med URL fra stg virker. Butikken var tom bagefter.

**Statusnote 2026-11-24 (projektejerens ønsker efter stg-testen):**
- **Hjælpelinjer:** Printifys editor viser, hvor på et rundt print hver visning sidder; API'et gør ikke.
  - Importen laver derfor ét midlertidigt produkt mere med et ark i 12 farver (`ImageProbe::stripes`) og måler hver produktvisnings midte (`ImageProbe::stripe_centre`).
  - Afprøvning 4 på flasken: forside 49,7 %, venstre 24,9 %, højre 74,8 % og bagside 0,0 %, som i Printifys editor.
  - Printifys `position` er "front" for alle fotos, også miljøfotos, så produktvisningerne kendes på kameranavnet (front, back, left-, right-).
  - Siden gemmer visningerne som `guides` med et lille foto af hver som figur. Designeren tegner stiplede linjer midt imellem og figurerne under printfeltet.
- **"Se det færdige produkt":** viser nu også Printifys mockups af en kladde, som hos de andre leverandører:
  - et midlertidigt produkt i første farve, og billederne vises som data-URI'er;
  - tæller i dagskvoten;
  - produktet slettes efter 15 minutter eller ved en ny forhåndsvisning.
- **Stregtegninger (trin 57.19, projektejerens ønske efter det visuelle eksempel: "præcis som på printify"):**
  - Figurerne under linjerne er stregtegninger som i Printifys editor, ikke fotos. Printify giver dem ikke ud, så importen tegner dem selv (`ImageProbe::drawing`) af de fotos, målingen alligevel henter. Det koster ingen ekstra kald.
  - Fotoet af den tomme vare giver tegningen: omridset, hvor baggrunden slutter, og grå streger, hvor lysheden skifter uden for printet.
  - Fotoet med prøvearket giver to ting som andele af tegningen: den del af printet, visningen viser (`box`), og hvor arkets sidste stribe møder den første (`seam`). Det sidste gemmes kun på visningen nærmest arkets ender.
  - Designeren tegner `box` som en grøn ramme. Visningen med `seam` (flaskens bagside) står i begge ender: venstre ende med halvdelen efter sømmen, hvor arket begynder, og højre ende med halvdelen før den. Navnene skjules som hos Printify og vises ved mouse-over.
  - Tegningerne gemmes som `printify_drawings` ved siden af `printify_thumbs` og slettes med grundproduktet. Det gør Printifys små fotos nu også; før blev de liggende.
  - Et ark med linjer får 200 px (af 1000) fri plads under sig til tegningerne. Uden plads (mobil) bliver tegningerne mindre, ned til 24 px.
  - En tegning kræver en ensfarvet baggrund. Ellers, og for grundprodukter importeret før, vises fotoet med navnet.
- **Butiksbilleder uden baggrund (trin 57.21, projektejerens ønske 2026-11-24: "hvid baggrund vil være et problem"; kun butiksbillederne):**
  - Afprøvning 5 viste, at Printify ikke kan levere gennemsigtige mockups: en `.png`-URL giver det samme foto, helt uigennemsigtigt. Derfor skærer serveren selv studiefotoene ud med browserens regel fra ADR-114 (`ImageProbe::cutout`), når alle farver er hentet.
  - Der skæres et foto ad gangen, så længe en runde har tid. Det første foto i en runde skæres altid, og efter 15 s fortsætter næste runde. Tælleren gemmes, før et foto skæres, så et foto, der får PHP til at stoppe, ikke prøves igen. Fotos over 2048 × 2048 eller over hukommelsesgrænsen bliver ikke skåret.
  - Kun fotos på en lys, ensfarvet baggrund (`studio()`) skæres. Det gælder både sidens visning og de ekstra visninger, også en model på hvid baggrund. Fotos i et rum eller på farvet baggrund er uændrede.
  - Reference:
    - En pixel fjernes kun, hvor samme visning i den farve, der ligger længst væk (mindst 100 i RGB-afstand), også viser baggrund.
    - Ellers forsvinder en hvid trøje på hvid baggrund; på det rigtige foto blev den næsten helt gennemsigtig alene.
    - En mørk farve uden en fjern farve skæres alene.
  - En lys farve skæres aldrig alene. Lys betyder højst 80 fra hvid eller fra fotoets baggrund, eller en ukendt farve.
    - Mangler den en fjern farve blandt de valgte, får det midlertidige produkt grundproduktets fjerneste farve, kun til sammenligning.
    - Findes der ingen, eller kan referencen ikke bruges, fx fordi den har en anden størrelse, beholdes Printifys foto.
  - Fejler Printify, mens der skæres, bruges kun de gemte farver som reference. Godkendelsen fejler ikke af den grund.
  - Grænse, accepteret: baggrund, som varen omslutter, fx hullet i flaskens hank, bliver stående som i browseren.
  - Importens fotos og creatorens forhåndsvisning er uændrede.
- **Hovedbilledet vælges blandt leverandørens mockups (trin 57.22):** projektejeren sendte 2026-11-24 et skærmbillede af "Primært produktbillede i shoppen" for flasken. Dialogen viste kun det flade ark, og projektejeren valgte "rigtige mockups".
  - **I dialogen:** for et grundprodukt fra Printful, eller fra Printify med visninger til butikken, henter dialogen leverandørens mockups af kladden. Flaget hedder `preview_choice`, og grundprodukter med scener tegnet i browseren er undtaget. Gelato og Prodigi bruger de tegnede billeder som før.
    - Billederne hentes én farve ad gangen, som "Se det færdige produkt" gør.
    - Hver farve tæller én i dagskvoten, hver gang dialogen åbnes. Inden for samme åbning hentes en farve kun igen, når creatoren trykker "Prøv igen".
    - Lukkes dialogen, mens filerne sendes, startes intet.
    - Creatoren vælger farve og visning.
  - **Gemte nøgler:**
    - Et Printify-valg gemmes som `_view-<kamera>:<farve>`, kamera højst 24 tegn. Når alle fotos er hentet og skåret, slår mockup-jobbet kameraet op i opgavens `shots` og skriver valget om til fotoets egen nøgle: siden eller `_scene-N`.
    - Et Printful-valg er allerede den gemte nøgle (`_photo-<stil>` eller siden).
  - **Når noget mangler:** findes visningen ikke, viser butikken farvens første billede som før. `_view-` kan ikke vælges på et produkt, der allerede er i butikken.
  - **Navne:** creatoren ser aldrig leverandørens navn, kun kameraets navn eller "Produktfoto n":
    - Forside, Bagside, Venstre side, Højre side;
    - "Miljø n" for `context-n` og "Model n" for `person-n`;
    - andre kameraer med deres eget navn.
  - **Hovedbillede, der beholdes:** et miljøfoto (`_scene-N`), der er valgt på et produkt i butikken, følger med til kladden og bevares, når kladden gemmes. Dialogen ændrer kun et valg i den farve, den har hentet billeder af.
  - **Kun visninger, butikken får:** de afkrydsede, og ikke en sides egen visning, når designet ikke bruger siden. Et tomt valg betyder nu "ingen" både her og ved indsendelse.
  - **Fejl og kvote:** fejler hentningen, eller er kvoten brugt, vises de tegnede billeder som før. Indsendelsen blokeres aldrig.

## Alternatives considered
- **Kun katalogets billeder, valgt af admin:** kræver ingen skriveadgang, men printfeltet skal stadig tegnes i hånden. Fravalgt af projektejeren 2026-11-23.
- **Egne fotos (ADR-087 punkt 5):** kræver manuelt arbejde pr. produkt. Afløst.

## Reason
Importens runder for at tegne, måle og hente er bygget og afprøvet med Gelato. Printify skal kun levere de to tegninger og rydde op efter sig.

## Security
Nøglen kan nu oprette og slette produkter og uploads i kontoens butikker, men stadig ikke ordrer. Den krypteres som før og er aldrig i chat, commits eller ZIP'er. Kun `merchboard_manage_designer` kan starte en import og vælge butik.

## Consequences
- **Vilkår L.3:** Printify ejer sine mockups. Projektejeren har accepteret risikoen ved at bruge dem som produktfotos (2026-11-23). ADR-087's fravalg af "Mockups fra Printify" er omgjort.
- Produkterne kan ses kort i Printify-butikken, mens importen kører.
- Printifys grænse for at oprette produkter (200 pr. 30 minutter) rækker til mange imports.

## Related
ADR-080, ADR-082, ADR-087

# ADR-123: Creatorens takkebesked på følgesedlen via et offentligt filter

## Date
2026-11-25

## Status
Accepteret af projektejeren 2026-11-25 (fase 58, version 2.6.0).

## Context
Creatorerne vil gerne sige tak til deres kunder. Følgesedlen i pakken er det eneste, kunden får fra butikken i papirform. Projektejeren er ved at lave et nyt følgeseddel-plugin, som ligger uden for Merch Dashboard.

## Decision
1. **Én besked pr. creator**, uden godkendelse:
   - til/fra og højst 300 tegn ren tekst i 6 linjer;
   - HTML fjernes, og links afvises, fordi beskeden trykkes på papir.
   
   Den gemmes i creator-meta `thank_you_note`. Audit `thank_you_note_changed` logger kun de ændrede felter, aldrig teksten.
2. **Offentligt filter.** Merch Dashboard laver ikke følgesedler og skriver aldrig i det andet plugin. Det andet plugin kalder:

   ```php
   apply_filters( 'merchboard_packing_slip_notes', array(), $order );
   ```

   - `$order` er en `WC_Order` eller et ordre-id;
   - svaret er en liste med `{creator_id, name, text}`: én pr. aktiv creator med produkter i ordren, i linjernes rækkefølge og uden dubletter;
   - samlingsprodukter, slukkede og tomme beskeder springes over;
   - Merch Dashboard lægger sine beskeder efter dem, andre plugins har givet;
   - uden Merch Dashboard er svaret det tomme array.
3. **Ingen fejl på følgesedlen.** En fejl i opslaget giver ingen beskeder, aldrig en undtagelse.
4. **Creatoren i dag.** Produktets nuværende creator bruges (`ProductCreatorLink`), ikke et øjebliksbillede fra købet.

## Consequences
- Følgeseddel-pluginet afgør selv layout og escaping. Teksten er ren tekst med `\n`.
- Navnet og teksten er data, som creatoren selv har valgt at vise kunderne.
- Filteret er en offentlig kontrakt. Feltnavnene ændres kun med en ny ADR.

## Related
ADR-007, ADR-068

---

# ADR-124: Admin ser og retter creatorens designerprodukter, og samme navn kan bekræftes

## Date
2026-11-27

## Status
Accepteret af projektejeren 2026-11-27 (hasteændring, fase 61). Projektejerens valg: kun designerprodukter, omdøbning slår igennem i butikken med det samme, kun tilføjelsen efter den faste del af navnet, og listen ligger på creatorens side.

## Context
Projektejeren skal kunne hjælpe creators med deres produkter uden at bruge "Se som creator" (ADR-075). Her kan admin hverken omdøbe et produkt i butikken uden en ny godkendelse eller slette creatorens kladder. Samtidig vil creators kunne have to produkter med samme navn, fx samme motiv på to grundprodukter med samme navn. Indtil nu afviste designeren det (`design_name_taken`).

## Decision
1. **Afsnittet "Designerprodukter"** på creatorens redigeringsside (`merchboard_creators_edit_sections`) for brugere med `merchboard_manage_designer`. Det viser creatorens designerprodukter og kladder (ikke de slettede) med navn, grundprodukt og status.
2. **Omdøb:** admin ændrer kun tilføjelsen efter "Creator Grundprodukt - " (ADR-102), så navnereglen og den automatiske omdøbning ved nyt creatornavn virker som før.
   - Navnet skrives i produktets kladde, ventende og godkendte versioner.
   - Er produktet i butikken, ændres navnet dér med det samme, fordi admin er den, der godkender.
   - Det sker under produktets lås (som godkendelse, prisændring og valg af hovedbillede) og i butikken først, så en fejl dér efterlader versionerne uændret.
   - Audit `designer_product_renamed` (`design_product_id`, `title`).
3. **Slet:**
   - En kladde, der aldrig har været i butikken, slettes for altid med sine filer (`designer_draft_deleted_by_admin`).
   - En ændring (kladde) af et produkt i butikken kasseres, og butikken beholder sin version (`designer_change_discarded_by_admin`).
   - Ventende designs afgøres under Forslag, ikke her.
4. **Samme navn med bekræftelse:**
   - Er navnet optaget, får creatoren beskeden og knappen "Brug samme navn".
   - Kladden gemmes så med `same_name: true`, og bekræftelsen gælder, så længe navnet ikke ændres.
   - Admins omdøbning har tilsvarende afkrydsningen "Tillad samme navn som et andet produkt".
   - WooCommerce giver selv hvert produkt sin egen URL-slug.
5. Creatoren får ingen besked om admins ændringer. De står i audit-loggen med administratoren som aktør.

## Consequences
- Har creatoren en kladde åben, mens admin omdøber den, kan creatorens næste gem skrive det gamle navn tilbage. Creatoren får det nye navn, næste gang kladden åbnes.
- To produkter med samme navn kan forveksles i lister. Grundproduktet og billederne skelner dem.

## Related
ADR-075, ADR-080, ADR-102

# ADR-125: Katalog og "Mine designs" med billeder; billederne af det blanke produkt laves af admins browser

## Date
2026-12-01

## Status
Accepteret af projektejeren 2026-12-01 (fase 65). Projektejerens valg:
- **Billede:** det blanke produkt i standardfarven, og admin kan vælge et eget billede.
- **Klik:** først en produktside.
- **Billederne laves på forhånd** og aldrig ved hver indlæsning, af admins browser.
- **"Mine designs":** en fane i Designer.
- **Billede på et design:** hovedbillede for designs med mockups, og et gemt lille billede for kladder.

## Context
Creatorens katalog var en tekstliste, og "Design" oprettede straks en kladde. Creators skal se produktet, før de begynder.

Det blanke produkt kan kun tegnes præcist i browseren (designerens lag, farvemaske og PSD-scener; ADR-080, ADR-114). Første udgave tegnede det i creatorens browser ved hver indlæsning, og det ville projektejeren ikke have. Et billede, som en creators browser laver, må heller aldrig vises for andre creators, for dets indhold kan ikke kontrolleres.

## Decision
1. **Admins eget katalogbillede (migration 57, `catalog_image`):**
   - PNG eller JPEG på højst 2000 px, som kan uploades, udskiftes og fjernes på grundproduktet. Ændringer auditeres som `designer_base_changed` med `catalog_image`.
   - Kun `BaseProductRepository::set_catalog_image()` skriver kolonnen, så et grundprodukt, der bygges om andre steder, aldrig taber billedet.
2. **Forudlavede billeder (migration 58, `blank_images`):**
   - Admins browser tegner hver side i hver farve, den hører til (ADR-115), uden design og som designeren (1000 px), plus kortets billede (480 px) i startfarven.
   - Det sker, når grundproduktets side åbnes efter en gemning, med "Lav alle billeder igen", og for alle grundprodukter fra listen.
   - Hvert billede gemmes med den skabelonversion, det er tegnet ud fra. Et billede af en ældre version afvises (`design_stale`) og vises, til et nyt erstatter det. Billeder uden plads slettes med det næste.
   - Ingen audit pr. billede, for de er afledte filer.
3. **Creators henter kun:**
   - `GET /me/designer` sender `default_color`, `catalog_image` og `blank_images`.
   - Filerne hentes som grundproduktets lag, kun for et aktivt grundprodukt eller et, creatoren har et design på.
   - Mangler et billede, vises navnet.
4. **Produktsiden** viser siderne i den valgte farve, farver, størrelser, priser og admins note. Først "Begynd at designe" opretter kladden, og editoren åbner i den valgte farve.
5. **"Mine designs" (migration 59, `draft_preview`):**
   - Et design med mockups viser hovedbilledet af sin nyeste version med filer.
   - En kladde viser et lille JPEG (højst 480 px), som creatorens browser tegner efter hver gemning (`POST /me/designer/products/{id}/card`). Kun creatoren ser det, og det slettes med kladden.
   - Uden billede vises grundproduktets kortbillede.

## Consequences
- Et nyt eller ændret grundprodukt har først billeder, når admin har haft dets side åben, til de er lavet. Listen viser, hvor mange grundprodukter der mangler billeder.
- Mange farver giver mange billeder (farver × sider). De laves ét ad gangen og tager tid første gang.
- Kladdens lille billede tegnes i creatorens browser efter hver gemning. Kan det ikke laves, beholdes det forrige.

## Related
ADR-080, ADR-096, ADR-114, ADR-115

**Status note 2026-12-01 (ADR-125, the owner's stg test of 2.10.0):**

The catalog must show the providers' finished product photos, not the designer's flat surface:
- AOP products as a mockup;
- posters with an environment photo;
- mouse mats with Prodigi's scenes.

The owner's choice: order mockups of the blank product from the provider, and only in the start colour.

**How it works:**
- `CatalogPhotos` (migration 60, `provider_photos`) orders them in a background job:
  - **Printful:** v2 with the administrator's mockup styles. A transparent file of the print area's shape comes from the signed route `designer-blank/{w}x{h}`, with its own HMAC domain.
  - **Gelato:** a hidden product with `blank.png` and the chosen positions.
  - **Prodigi:** a transparent asset and the chosen scenes; deleted afterwards.
  - **Printify:** a temporary product and the chosen cameras; deleted afterwards.
- At most 6 photos are stored, as JPEG of at most 1000 px. The job starts when an import is ready, and the admin can start it on the base product and for all base products from the list.
- On a failure the drawn pictures stay, the cause is shown, and nothing remains at Prodigi or Printify.

**What creators see:**
- The card shows the admin's own image, then the provider's first photo, then the drawn picture.
- In the start colour, the product page shows the provider's photos instead of the drawn sides. The other colours and our own base products are unchanged.

# ADR-126: Digitaliseringsgebyret lægges på ordren, når creatoren køber med sin egen kode

## Date
2026-12-05

## Status
Accepteret af projektejeren 2026-12-05 (fase 66, version 2.11.0). Supplerer ADR-086 (digitaliseringsgebyr) og ADR-068 (creatorens egen rabatkode). Projektejerens valg:
- **Beløbet er inklusive moms:** står der 300 kr., betaler creatoren 300 kr. ved kassen.
- **Annulleres eller refunderes ordren**, venter gebyret igen.
- **Kun med creatorens egen kode.** Uden koden virker alt som før.

## Context
En ny broderifil koster et digitaliseringsgebyr, som trækkes i creatorens saldo ved første salg (ADR-086), også på creatorens egen ordre. Med creatorens egen kode tæller creatorens linjer ikke som salg (ADR-068), så en creator, der kun køber sine egne varer, tjener intet, som trækket kan modregnes i. Gebyret bliver i praksis aldrig betalt.

## Decision
1. **Kurven:** når en anvendt kupon er en aktiv creator-kode med den kupon, den er registreret med, får kurven gebyrlinjen "Digitaliseringsgebyr".
   - Linjen dækker hvert ventende gebyr på den creators produkter i kurven, én gang pr. fil.
   - Linjen er momspligtig. Beløbet sendes uden moms (divideret med 1 + standardsatsen), så creatoren betaler præcis beløbet inklusive moms, som ved gavekodens fragtkredit. Uden momssatser lægges beløbet på uden moms.
   - Gebyrer i en anden valuta end butikkens bliver i saldoen.
2. **Ordren:** gebyrlinjen gemmer de gebyrer, den betaler (`_merchboard_designer_fees`).
   - Så snart ordren er oprettet og endnu ikke tæller, reserveres gebyrerne til den (status `reserved`). En anden kurv får så ikke linjen, og et salg imens trækker intet i saldoen (review 66.4).
3. **Når ordren tæller:** jobbet markerer først de gebyrer betalt på ordren (status `paid`) og trækker intet i saldoen.
   - Er gebyret trukket i saldoen i mellemtiden af en anden ordre, betaler en positiv regulering trækket tilbage, så creatoren aldrig betaler to gange.
   - Gebyrlinjens gebyrer trækkes aldrig i saldoen i samme job, heller ikke hvis markeringen fejler.
   - Er gebyret allerede betalt på en anden ordre (et kapløb ved kassen), logges det som en fejl, så admin kan refundere gebyrlinjen.
   - Derefter opkræver jobbet ordrens øvrige ventende gebyrer som før.
4. **Annulleret, fejlet eller refunderet:** gebyrer, der er betalt på eller reserveret til ordren, venter igen. Ordren huskes, så kun en senere ordre opkræver dem.
5. **Audit:** `designer_fee_paid_on_order` (fee_id, order_id, beløb, valuta og eventuelt reguleringen) og `designer_fee_reopened` (fee_id, order_id).
6. **Admin:** fanen Gebyrer viser "Betalt på ordren (creatorens egen kode)" med et link til ordren.
7. **Ingen schemaændring:** status er allerede fri tekst.

## Consequences
- Creatoren ser gebyret ved kassen, første gang en ny broderifil købes med koden. Teksten i designeren siger det.
- En delvis refundering ændrer intet. Kun en ordre, der forlader en tællende status (fx annulleret eller refunderet), gør gebyret ventende igen.
- Ordren har en momspligtig gebyrlinje, som er virksomhedens omsætning, ikke creatorens.

# ADR-127: Broderede sider vises mere retvisende

## Date
2026-12-07

## Status
Accepteret af projektejeren 2026-12-06 (fase 67, version 2.12.0). Supplerer ADR-085 (det tegnede broderi i browseren). Trin 67.3 (at tegne vores eget broderi om) udgår 2026-12-07: Gelatos egne syede billeder hentes i stedet via kladdeordrer (ADR-128).

## Context
Det broderi, browseren tegner, er kun en tilnærmelse. Creators uploader også billeder, der ligner fotos, og de kan ikke broderes pænt. Gelatos produkt-API giver ikke det syede billede, men Gelatos Design Maker viser det.

## Decision
1. **Admins syede billede:** på et ventende design under Forslag kan admin uploade et syet billede for hver broderet side og farve (fx fra Gelatos Design Maker).
   - Billedet skaleres og beskæres fra midten til mockuppens størrelse og bliver farvens hovedbillede, mærket `by: admin`.
   - Vores tegnede nærbillede af den farve fjernes. Godkendelsen tager billedet med i butikken.
   - Kun en broderet side i en valgt farve, kun mens designet venter. Audit: `designer_stitched_photo_replaced`.
2. **Advarsel om foto-lignende billeder:** et billede med mange farvetoner på en broderet side giver en advarsel i trådpanelet og ved indsendelse. Advarslen blokerer ikke.
3. **"Se det færdige produkt"** siger, at et tegnet broderi kun er vejledende.

## Consequences
- Admin kan vise det rigtige syede resultat, før designet kommer i butikken.
- Udskæringerne (ADR-114) tegner aldrig et billede mærket `by` om (admins eller Gelatos).

# ADR-128: Gelatos syede billeder via kladdeordrer

## Date
2026-12-07

## Status
Accepteret af projektejeren 2026-12-07 (fase 68 og 69, version 2.12.0). Supplerer ADR-082 (Gelatos endpoints) og retter ADR-127's "Gelatos API giver ikke det syede billede". Projektejerens valg og regler:
- **Kun produkter med broderi.** Plakater og trykte produkter berøres aldrig.
- **En kladde laves altid til CCMerch:** CCMerch, Himmerlandsgade 22, 2. TV, 9000 Aalborg, Danmark, info@ccmerch.dk, +45 29274706.
- **En kladde må aldrig gennemføres.** Kun `orderType: draft` sendes, og kladden slettes bagefter.
- **Billederne kommer direkte på produktet**, med Fortryd. "Opdater alle" overskriver også admins egne billeder (ADR-127).
- **Ekstrabilledet** pr. farve er Gelatos flade syede billede i stedet for vores tegnede nærbillede.

## Context
Prøven 2026-12-07 viste, at en kladdeordre i Gelatos ordre-API (v4) giver Gelatos ægte syede billeder pr. linje efter cirka 2 minutter: `preview_default` (produktet med broderiet, PNG med gennemsigtig baggrund), `preview_flat` (broderiet alene, syet) og `preview_thumbnail`. Én kladde kan have en linje pr. farve. Printfilen skal ligge på en direkte, offentlig https-URL. `DELETE /v4/orders/{id}` sletter kladden. Intet blev bestilt eller betalt.

## Decision
1. **Nye endpoints** på `https://order.gelatoapis.com`, med nøglen som `X-API-KEY`, 15 s og ingen omdirigeringer:
   - `POST /v4/orders`: kroppen bygges i `GelatoApi::create_draft()`. Ordretypen er altid `draft`, adressen altid CCMerchs (`GelatoApi::DRAFT_ADDRESS`), valutaen DKK og antallet 1. Kalderen giver kun linjerne (productUid og filer med printområde og https-URL). Et svar, der ikke er en kladde, er en fejl.
   - `GET /v4/orders/{id}`: kladdens linjer med `previews`.
   - `DELETE /v4/orders/{id}`: kun efter en GET, der viser `orderType` og `fulfillmentStatus` `draft`. Ellers slettes intet. En ordre, der ikke findes, tæller som slettet.
   - Der findes ingen kode, der bekræfter, ændrer eller annullerer en ordre.
2. **Understøttet design:** en Gelato-base, hvor designet bruger præcis én side, og den side er broderet, uden formater og sidefarver (`GelatoStitchedPreviews::side()`). Alt andet, også plakater og trykte sider, springes over og vises som "ikke understøttet".
3. **Kladden** har en linje pr. valgt farve: farvens productUid for den første valgte størrelse og printfilen som signeret URL (gyldig 1 time). Printområdet læses fra skabelonens billedfelt.
4. **Billederne:** når alle linjer har både `preview_default` og `preview_flat`, hentes de som private filer.
   - Hovedbilledet beskæres fra midten til mockuppens størrelse og afløser sidens mockup.
   - Det flade billede beskæres til et kvadrat (højst 1200 px) og bliver farvens nærbillede (`_close-<side>`).
   - Begge mærkes `by: gelato`.
5. **Fase 68, godkendte produkter i butikken:** fanen "Broderibilleder" under Forslag viser de broderede Gelato-produkter med tilstand.
   - "Hent syede billeder" (ét produkt) og "Opdater alle produkter" (hvert understøttet produkt, 20 s mellem hvert) lægger et job pr. produkt (`merchboard_designer_gelato_stitched`, en navngivet lås pr. produkt).
   - Jobbet opretter kladden, spørger hvert 30. sekund (højst 40 gange) og skifter billederne under produktlåsen: nye vedhæftninger tager de gamles plads i produktbillede, galleri og variationer, og galleriet sorteres igen. De gamle bliver i mediebiblioteket som `replaced:<nøgle>:<farve>`.
   - "Fortryd" sætter de gamle tilbage og sletter Gelatos vedhæftninger. En ny hentning for samme version beholder den første Fortryd.
   - Tilstanden ligger i produktets meta `_merchboard_stitched`, byttet i `_merchboard_stitched_swap`. Fanens tal er antallet af fejlede produkter.
   - Butikken ændres kun, når alle farver har billeder. 429 venter på Gelato. Andre fejl prøves 3 gange med 10 minutters mellemrum og ender som "fejlet" med grunden.
   - Audit: `designer_stitched_refreshed` og `designer_stitched_reverted`.
   - **Review 69.3:**
     - Forlader produktet butikken undervejs, ender jobbet som "fejlet", og kladden slettes.
     - Et job, der aldrig blev færdigt (processen døde, eller det kunne ikke lægges i kø igen), tæller som slut efter 6 timer. En ny hentning sletter så dets kladde og starter forfra.
     - Fortryd gemmes, så snart versionen peger på Gelatos billeder, og før butikken ændres. Et nyt forsøg efter en fejl længere fremme beholder derfor billederne fra før Gelato, og filer, versionen peger på, slettes aldrig.
     - Udskæringernes Fortryd springer en plads over, hvor Gelatos eller admins syede billede nu ligger.
6. **Kladden slettes altid** til sidst, også efter fejl og timeout. Kan den ikke slettes, gemmes id'et i optionen `merchboard_designer_gelato_drafts`, og jobbet `merchboard_designer_gelato_drafts` prøver igen hvert 10. minut, højst 5 gange. Derefter logges en fejl, så admin kan slette den i Gelatos dashboard.
7. **Kontakt:** "Gelato-broderi" under designerens indstillinger (`gelato_stitched_previews`) står som standard til og er nødstoppet. Gelato skal også være slået til og sat op.
8. **Fase 69:** et nyt broderet Gelato-design får billederne på samme måde ved indsendelse, før det kan godkendes.
   - Gelato-mockupjobbet (`merchboard_designer_gelato`) får en opgave med siden `stitched`, og `mockup_state` er `running`, indtil den er færdig.
   - Billederne skrives på den ventende version som sidens mockup og `_close-<side>` pr. farve. De tegnede filer slettes.
   - En fejl giver `failed` med den sædvanlige besked, og de tegnede billeder bliver.
   - Kladden slettes, når opgaven ender (færdig, fejl, timeout), når jobbet fejler, og når versionen ikke længere venter. Den bevares kun, mens der ventes, også ved 429.
   - **Designerens forhåndsvisning** ("Se det færdige produkt", projektejerens ønske 2026-12-07) laver også en kladde for et understøttet design: én linje i første farve. Gelatos to billeder vises som data-URL'er, og kladden slettes, så snart forhåndsvisningen ender (vist, fejl eller efter 10 minutter). En ny forhåndsvisning sletter en åben kladde først. Jobbet `merchboard_designer_gelato_draft` sletter desuden hver forhåndsvisnings kladde efter 11 minutter. Det gælder også, når dialogen lukkes, og ingen kigger igen, og når to forhåndsvisninger startes samtidig. Dashboardet får de understøttede sider i `stitched_preview` og tegner kun broderiet, når designet ikke er understøttet, eller kontakten er slået fra.

## Consequences
- Butikken viser det rigtige syede broderi i alle farver, uden manuelt arbejde.
- Gelatos navn vises kun til admin. Creators og kunder ser det aldrig.
- En kladde ligger hos Gelato i et par minutter. Den kan ikke produceres, fordi den aldrig bekræftes.
- Designs med flere broderede sider eller tryk og broderi blandet får ikke Gelatos billeder, før en prøve viser, hvad Gelato giver.

**Statusnote 2026-12-08 (ADR-134):** prøven er lavet. Designs med flere broderede sider understøttes nu med en linje pr. side. Tryk og broderi blandet understøttes stadig ikke.

---

# ADR-129: Leverandørens katalogfotos i alle farver

## Date
2026-12-07

## Status
Accepteret af projektejeren 2026-12-07 (fase 70, version 2.13.0). Udvider fase 65's katalogfotos, som kun gav startfarven.

## Context
Fase 65 bestilte leverandørens fotos af det blanke produkt i startfarven. De andre farver viste det tegnede billede. Vandflasken havde fx kun et rigtigt foto i Lime. Projektejerens valg: alle farver.

## Decision
1. **Ét job pr. basisprodukt bestiller alle farver i samme kald:**
   - **Printful:** én mockup-opgave med første variant af hver farve. Svaret grupperes tilbage efter `catalog_variant_id`.
   - **Gelato:** ét skjult produkt fra skabelonen med en variant pr. farve. En plakat bruger største format pr. farve.
   - **Printify:** ét midlertidigt produkt med alle farvernes varianter.
   - **Prodigi:** fortsat kun startfarven, fordi Prodigis mockups ikke kan vælge farve.
   - En farve, hvis sider afviger fra startfarvens, beholder de tegnede billeder.
2. **Tilstanden** `provider_photos` gemmer fotos pr. farve.
   - Når leverandøren er færdig, venter URL'erne i `pending`.
   - Hvert trin henter og gemmer højst 2 farver. Det sletter kun den farves gamle fotos.
   - Tilstanden bliver `ready`, når alle farver er hentet.
   - `MAX_PHOTOS` (6) gælder pr. farve.
3. **En tilstand fra 2.12** (én liste i `color`) læses som den farves. Den regnes som forældet, så "Hent fotos for alle" laver den igen, mens de gamle fotos vises.
4. **REST og dashboard:**
   - `providerPhotos` er `{start, colors}`.
   - Produktsiden viser hver farves egne fotos.
   - Kortet viser startfarvens første foto.

## Alternatives considered
- Ét job pr. farve: flere kald og flere skjulte produkter hos Gelato og Printify for det samme.
- Kun startfarven (som før): projektejeren afviste det.

## Reason
Creators skal se det rigtige produkt i den farve, de vælger, uden manuelt arbejde.

## Consequences
- Flere fotos pr. basisprodukt (højst 6 pr. farve).
- Gelato beholder et skjult produkt pr. hentning (Gelato har intet kald til at slette det, som før).
- Printfuls gruppering af flere farver har ingen integrationstest med flere farver. Den er gennemgået i reviewet af 2.13.0.

---

# ADR-130: Vægt pr. basisprodukt

## Date
2026-12-07

## Status
Accepteret af projektejeren 2026-12-07 (fase 71, version 2.13.0).

## Context
Pluginet kendte ingen vægt, så WooCommerce kunne ikke beregne fragt efter vægt, fx til udlandet. Projektejeren havde en tabel med søgeord → kg og valgte en vægt pr. basisprodukt, også på produkterne i butikken.

## Decision
1. **Migration 61** tilføjer `merchboard_designer_bases.weight_grams` (`int unsigned NULL`). Vægten gemmes i gram.
   - Feltet skrives kun med `BaseProductRepository::set_weight()`.
   - Det ligger ikke i `columns()`, så de steder, der genopbygger et basisprodukt, ikke nulstiller det.
2. **Vægtregler** under Produktdesigner → Indstillinger (`designer_weight_rules`):
   - én regel pr. linje, `ord|ord = kg`, forudfyldt med projektejerens tabel;
   - første regel, hvor et ord står i starten af et ord i navnet, vinder;
   - et ord på 4+ bogstaver rammer også sidst i et sammensat ord ("Vandflaske", "Kaffekrus");
   - store og små bogstaver er ens, og æ/ø/å tæller. "tee" rammer ikke "steel".
3. **Feltet "Vægt (kg)"** på basisproduktet:
   - Tomt ved oprettelse foreslår vægten efter reglerne.
   - Tomt ved en ændring fjerner den.
   - En form uden feltet beholder den.
   - Gyldigt er 0,001–100 kg.
   - Listen viser "Ingen" i rødt for et basisprodukt uden vægt.
4. **Engangs-udfyldning:** jobbet `merchboard_designer_weights` giver basisprodukter uden vægt reglernes vægt, 20 ad gangen. Det kører efter opdateringen og igen, når reglerne ændres. Et basisprodukt uden match får ingen.
5. **WooCommerce:**
   - Ved godkendelse skriver `DesignerContent` vægten på produktet og alle variationer.
   - Ændres en vægt, lægger `DesignerWeightSync` et job pr. produkt i butikken (`merchboard_designer_weight`). Jobbet kører under produktlåsen og kun gennem `WooCommerceDesignerWriter::set_weight()` på vagtens bevis.
   - Vægten omregnes til butikkens vægtenhed (g, kg, lbs, oz).
   - Legacy-produkter røres aldrig.
6. **Audit:** `designer_base_weight_changed` (før og efter i gram) og `designer_weight_rules_changed`.

## Alternatives considered
- Vægt pr. produkt eller pr. størrelse: mere arbejde for admin og creator. Projektejeren valgte pr. basisprodukt.
- Kun reglerne uden et felt: admin kunne ikke rette en forkert gæt.

## Reason
Fragt efter vægt virker for alle designerprodukter, med et rimeligt udgangspunkt fra projektejerens egen tabel.

## Consequences
- Et basisprodukt, ingen regel passer på, har ingen vægt, før admin sætter en. Listen viser det.
- Alle størrelser af et produkt får samme vægt.

---

# ADR-131: Opdater produktnavne efter basisproduktets navn, og Gelato-felter med samme navn

## Date
2026-12-07

## Status
Accepteret af projektejeren 2026-12-07 (fase 72 og importvagten, version 2.13.0). Bygger på ADR-102 (navnet "Creator Basisprodukt - Tilføjelse").

**Statusnote 2026-12-30 (3.2.0):** projektejeren har valgt om: et nyt navn, der gemmes på grundproduktet, starter nu selv jobbet (`DesignerBaseRename::renamed()`). Knappen bliver. Navne sammenlignes uden bindestreger, mellemrum og store bogstaver. Har creatoren haft et andet navn (audit-loggen siger det, men gemmer ikke navnet), er det, der står foran grundproduktets navn, det gamle creatornavn og ikke en tilføjelse. Punkt 3 om ukendte navne gælder derfor kun creators, der aldrig har skiftet navn, og et navn, som et andet produkt har, springes ikke længere over (ADR-124 tillader ens navne). Engangsjobbet `merchboard_designer_names` (format 3) retter produkterne fra før.

## Context
1. **Omdøbte basisprodukter:** når admin omdøber et basisprodukt, beholder dets designerprodukter det gamle navn. Creatoren kan altid selv ændre tilføjelsen, men ikke basisproduktets del. Det gamle navn er ikke gemt på versionen.
2. **Kasketten:** kasketten "5 Panel Retro Snapback" fra Gelato fik kun én af sine 4 sider. Alle 4 billedfelter i skabelonen hed det samme ("1 - sort kasse.png"). Gelatos API finder et billedfelt på navnet, så importens 4 markører landede i samme felt.

## Decision
1. **Knappen "Opdater produktnavne"** på basisproduktet vises, når der er designs, og kræver en bekræftelse. Den lægger jobbet `merchboard_designer_base_rename` (`DesignerBaseRename`) med mønstret fra `DesignerNameSeparator`:
   - 20 produkter ad gangen, under produktets navngivne lås;
   - kladder, ventende og godkendte versioner;
   - butikken først, kun gennem `WooCommerceDesignerWriter::set_name()` på vagtens bevis;
   - legacy-produkter aldrig.
2. **Det gamle navn** genkendes ud fra basisproduktets navne:
   - det nuværende navn og hvert `base_name` i audit-loggen for `designer_base_created` og `designer_base_changed` med samme `base_id` (`AuditRepository::contexts()`, en ren læsning);
   - det længste navn prøves først, så et gammelt navn med " - " deles det rigtige sted.
   - Creatorens navn og tilføjelse bliver. En tilføjelse, der ville gøre navnet længere end 120 tegn, mister sin slutning.
3. **Disse navne bliver stående og logges:**
   - et navn uden et kendt basisproduktnavn (fx fra før navnereglen);
   - et nyt navn, som et andet produkt allerede har.
4. **Audit:** klikket audit-logges (`designer_product_names_updated` med antal produkter). Selve omdøbningen audit-logges ikke, ligesom en creators nye navn.
5. **Importvagt:** en Gelato-skabelon, hvor to billedfelter har samme navn, afvises ved valget og ved importen (`GelatoException::SAME_NAMES`). Beskeden beder admin give hvert trykområde sin egen fil. Detaljen viser navnet og trykområderne.

## Alternatives considered
- At omdøbe automatisk ved hver navneændring: projektejeren valgte en knap, så admin bestemmer tidspunktet.
- En ny kolonne med tidligere navne: den kender ikke omdøbninger fra før 2.13.0, mens audit-loggen har dem alle.
- At dele navnet ved første " - ": det giver et forkert resultat, når det gamle basisnavn selv har " - ".
- At importere kun én side ved ens feltnavne (som før): siderne forsvandt uden en forklaring.

## Reason
Produkterne i butikken skal følge basisproduktets navn uden at røre det, creatoren har skrevet. En skabelon, der ikke kan virke, skal give en klar besked i stedet for en halv import.

## Consequences
- Et basisproduktnavn, der aldrig er audit-logget, genkendes ikke. Produktet beholder sit navn, og det logges.
- En Gelato-skabelon med ens feltnavne skal rettes i Gelato, før den kan importeres.

# ADR-132: En markør-render pr. side ved broderi hos Gelato

## Date
2026-12-07

## Status
Accepteret af projektejeren 2026-12-07 (fase 73, version 2.13.1). Ændrer måden, siderne findes på i Gelato-importen (ADR-115, ADR-131).

## Context
Kasketten "5 Panel Retro Snapback" (skabelon 82130eaf…) har 4 broderede sider og en scene pr. side. Importen lagde én markør pr. side i samme produkt, i hver sin farve (magenta, cyan, gul og grøn), og fandt siderne på farven. Gelato syr markørerne i sine nærmeste trådfarver. Målt på Gelatos egne billeder 2026-12-07 (runs/2026-12-07-cap-back-right):

- cyan kom tilbage hvid og blev ikke fundet;
- grøn kom tilbage olivengrøn og blev læst som den gule markør. Den tabte derfor til venstre side.

Bagsiden og højre side blev udeladt, og deres billeder blev vist som "Miljø eller ekstra billede".

## Decision
1. **Hvornår:** en Gelato-skabelon med flere sider, hvor mindst én er broderet (trykområdet indeholder "embroider"), og uden formatgrupper, får én markør-render pr. side: `marker#<nummer>`. En side gemt før 2.13.1 ("Prøv igen") genkendes på sit navn fra trykområdet, fx "Back embroidery" (review).
2. **Renderen:** kun den side får sin markør. De andre felter får det gennemsigtige billede.
3. **Målingen:** alt, der adskiller sig fra det blanke billede af samme scene, tæller som den side, uanset farve (`ImageProbe::markers()` med `$any`). Målingen gemmes som `<billede>#<nummer>`, og hver side får som før det billede, hvor den fylder mest.
4. **Uændret:**
   - trykte skabeloner og formatgrupper beholder én markør-render;
   - en import, der allerede er startet med én markør-render, gør sig færdig på den måde.
5. **Kun ved importen:** de blanke farveprodukter laves først, når alle markør-renders har givet billeder.

## Alternatives considered
- **Markørfarver, der ligner Gelatos tråde:** trådpaletten er ikke dokumenteret, og nære farver blandes stadig sammen.
- **Én render pr. side for alle Gelato-skabeloner:** trykte produkter virker med farverne og ville få flere produkter uden grund.

## Reason
Siderne skal findes, uanset hvilken tråd Gelato vælger.

## Consequences
- En broderet skabelon med N sider laver N markørprodukter i stedet for ét. Kasketten laver 3 flere. De ligger skjult i API-butikken som importens andre produkter, fordi Gelato ikke kan slette dem.
- Importen tager lidt længere tid: højst 5 renders startes pr. runde som før.

# ADR-133: Samme broderi på et andet produkt, ét digitaliseringsgebyr

## Date
2026-12-07

## Status
Accepteret af projektejeren 2026-12-07 (fase 74, version 2.14.0). Udvider ADR-086 (gebyr pr. broderifil) og bygger på "Kopiér design" (ADR-096 pkt. 7).

## Context
En creator med tekst på en hue vil bruge samme tekst på kasketten fra samme leverandør. Hver side har sin egen printfil i trykområdets pixels, så samme broderi på to produkter giver to filer. Med ADR-086 kostede det to gebyrer, selvom leverandøren digitaliserer én gang. Projektejerens valg:
- samme mål i mm;
- intet nyt gebyr for samme broderi, også når det er lidt større eller mindre;
- kun produkter fra samme leverandør med broderi;
- huens front må bruges på kaskettens front;
- designet skal også kunne hentes ind på det produkt, man står på.

## Decision
1. **Broderiets form:** gebyret husker formen af det broderi, det blev lavet til (`EmbroiderySignature`, kolonnen `content_shape`, migration 62). Formen består af:
   - hvert synligt element i rækkefølge med sit udseende: tekst, skrift, farver, billedets asset, vinkel og spejling;
   - elementernes placering og størrelse i forhold til hele broderiet, ikke til trykområdet;
   - sidens valgte tråde og stingfarven;
   - leverandøren, der digitaliserer det (en anden leverandør digitaliserer igen, også når creatoren tegner det samme selv);
   - hele broderiets bredde og højde i mm.
2. **Samme broderi:** to former er samme broderi, når alt undtagen størrelsen er ens, også leverandøren, (tal inden for en afrunding), og størrelsen højst afviger 10 % (`SIZE_TOLERANCE`). Ved godkendelse genbruges creatorens første gebyr med samme form. Creatorens gebyrer læses med `FOR UPDATE`, så to samtidige godkendelser af samme broderi ikke giver to gebyrer. Ellers gælder ADR-086 som før: samme fil giver samme gebyr, og en ny fil giver et nyt gebyr.
3. **Gebyrer fra før:** et gebyr fra før 2.14.0 har ingen form. Ved creatorens næste godkendelse får det formen fra den version, hvis printfil har gebyrets hash. Findes filen ikke, får det en tom form, som aldrig matcher, så den ikke ledes efter igen. En fil, der ikke kan læses, stopper ikke godkendelsen, men en databasefejl gør (godkendelsens transaktion er væk).
4. **"Brug på et andet produkt"** (`POST /me/designer/products/{id}/move`): giver en ny kladde på et andet aktivt basisprodukt fra samme leverandør (ikke virksomhedens egne), hvor begge har broderede sider.
   - Hver brugt broderet side lander på målets side med samme nøgle (front til front), ellers på den første ledige broderede side. En side uden plads udelades, og creatoren får besked.
   - Elementerne beholder deres mm (pixels gange forholdet mellem opløsningerne) og centreres i målets trykområde. Boksen er de synlige elementers, drejet som de står. På en side med samme størrelse og opløsning (samme basisprodukt) beholder et design, der passer, sin plads. Kun et design, der ikke kan være der, gøres mindre. Er det mere end 10 % mindre, er det et nyt broderi, og creatoren får besked.
   - Tråde følger med, når trådpakken er den samme, og stingfarven, når målet har den. Farvedesigns følger med. Trykte sider, baggrunde og formater følger ikke med, og trykte sider nævnes ikke som udeladt. En clipart følger kun med, hvor den er tilbudt (ADR-121).
   - Navnet er det samme med målets produktnavn, fx "Nova Kasket - Stream". Kun hvis navnet er optaget, får det "(kopi)".
5. **"Hent design fra et andet produkt"** (`POST /me/designer/products/{id}/import`): et andet af creatorens broderede designs flyttes ind i den åbne kladde på samme måde. Det kan komme fra samme basisprodukt eller fra et tilladt ifølge pkt. 4.
   - Det erstatter kun siderne, det lander på, med præcis de tråde og den stingfarve, der fulgte med. Kladdens andre sider, farver, størrelser, fortjeneste og egne farvedesigns bliver.
   - Det andet produkts farvedesigns følger ikke med, fordi et farvedesign er et helt design for sig (ADR-096). Dets cliparts beholdes kun fra samme basisprodukt.
   - Kun produkter med broderi at hente vises.
   - Kladden gemmes på serveren, og editoren åbner den igen.

## Alternatives considered
- **En SHA-256 af formen i mm:** en hash kan ikke sige "næsten samme størrelse", og afrunding i kanten gav falske forskelle.
- **Gebyr pr. tekst uden placering og tråde:** to forskellige broderier med samme tekst ville dele gebyr, og leverandøren digitaliserer dem hver for sig.
- **Tillade på tværs af leverandører:** leverandøren digitaliserer selv, så et andet firma digitaliserer igen.

## Reason
Én digitalisering hos leverandøren skal koste creatoren ét gebyr, uanset hvilket produkt broderiet sys på.

## Consequences
- Et broderi, der er ændret mere end 10 % i størrelse, eller hvor tekst, skrift, tråde eller placering er ændret, er et nyt broderi og koster et nyt gebyr som før.
- Om leverandøren genbruger sin digitalisering, afgør leverandøren. Gebyret følger projektejerens valg, ikke leverandørens faktura.

---

# ADR-134: Gelatos syede billeder på alle broderede sider

## Date
2026-12-08

## Status
Accepteret af projektejeren 2026-12-08 (version 2.14.0): "Det er ALLE sider som skal have designet broderet". Udvider ADR-128, der kun understøttede designs med én broderet side.

## Context
Et design på flere broderede sider, fx kasketten med front, bag, venstre og højre, viste "Ikke understøttet". Prøven 2026-12-07/08 med kasketten (Beechfield B610) viste:
- **Én kladdelinje med alle fire filer** giver kun fronten i `preview_default` og et helt gennemsigtigt `preview_flat`.
- **Én linje pr. side** giver det rigtige syede broderi i `preview_flat` for hver side. Men `preview_default` viser altid kasketten forfra. For bag, venstre og højre er det byte for byte samme blanke kasket.

Kladderne blev slettet. Se runs/2026-12-07-gelato-multi-side-probe.

## Decision
1. **Understøttet:** en Gelato-base, hvor alle brugte sider er broderede, uden formater og sidefarver (`GelatoStitchedPreviews::sides()`). Tryk og broderi blandet understøttes stadig ikke.
2. **Kladden** har en linje pr. valgt farve og brugt side, hver med kun sin sides printfil.
3. **Billederne:**
   - Hver side får Gelatos syede broderi alene som farvens nærbillede (`_close-<side>`).
   - Kun basens første side (`GelatoStitchedPreviews::front()`, fronten) får Gelatos produktbillede som mockup.
   - De andre sider beholder deres egne billeder, fordi Gelatos produktbillede altid viser produktet forfra.
   - Det gælder også et design på én side, der ikke er den første. Før fik fx kun bagsiden en blank kasket forfra som mockup.
4. **Én side pr. trin:** butiksjobbet og indsendelsesopgaven lægger én side ind pr. runde, så en runde ikke laver mere arbejde end én side gjorde før. Kladden bevares til sidst og slettes derefter som før.
   - Butiksjobbet husker linjernes sider og de færdige sider i tilstanden (`sides`, `done`).
   - Indsendelsesopgaven husker dem i opgavens `result`.
   - En tilstand fra 2.13 uden sider læses som designets ene side.
   - Fortryd samler alle siders billeder. Audit skrives for hver side, der lægges ind (med `side`), så et job, der fejler efter en side, stadig viser, hvad der blev ændret.
   - Fortryd afvises ("optaget"), mens et job kører. Ellers kunne siderne blive blandet mellem Gelatos og de tegnede billeder.
   - Kun frontens linjer skal have Gelatos produktbillede. De andre sider venter kun på det syede broderi, fordi deres produktbillede alligevel ikke bruges.
   - Ventetiden hos Gelato vokser med antallet af linjer: 20 minutter pr. 4 linjer, højst 6 gange så længe (2 timer). Prøven målte kun en kladde med få linjer.
   - Fejler Gelato i indsendelsesopgaven, efter en side er lagt ind, prøves runden igen op til 3 gange. Butiksjobbet prøvede allerede igen 3 gange.
   - Skabelonen hentes én gang for alle sider, når kladden laves.
5. **Forhåndsvisningen i designeren** viser den første sides syede produkt og hver sides syede broderi.
6. **Admin-teksten** for et design, der ikke understøttes, er nu "Ikke understøttet: Gelatos billeder kræver, at alle designets sider er broderede".

## Consequences
- Kasketten med broderi på alle fire sider får Gelatos syede broderi på hver side.
- En kladde med 11 farver og 4 sider har 44 linjer. Den koster intet, fordi den aldrig afgives, men hentningen tager flere runder.
- Bag og sider har ikke et syet produktbillede, kun det syede nærbillede, fordi Gelato ikke tegner produktet fra andre vinkler.
- Et butiksprodukt, der under 2.13 fik Gelatos billeder på én side, som ikke er fronten, har stadig den blanke kasket forfra som den sides billede. "Hent igen" udskifter kun nærbilledet. "Fortryd" eller en ny version retter det.

# ADR-135: Creatorernes produktønsker

## Date
2026-12-08

## Status
Accepteret af projektejeren 2026-12-08 (version 2.14.0, fase 75): "Kun admin ser alle", "Ja, klokke-besked" og "Ja, ét billede".

## Context
Creatorerne skal kunne sende ønsker om nye produkter ind, så vi kan se, hvilke produkter vi skal lave. I dag sker det i beskeder uden for systemet, og ingen kan se, hvad der efterspørges mest, eller hvad der blev svaret.

## Decision
1. **Ønsket** sendes fra dashboardet under Produktdesigner → "Produktønsker". Det er `/me`-scopet (ADR-007) og findes kun, mens produktdesigneren er slået til.
   - Felter: produkttype (højst 100 tegn), beskrivelse (højst 2000 tegn), et valgfrit link (kun `https`, højst 500 tegn) og ét valgfrit billede.
   - Teksten gemmes uden markup.
   - Billedet er en privat designerfil (PNG, JPG eller WebP, samme grænser som uploads). Creatoren får det aldrig tilbage, og filnavnet forlader ikke serveren.
   - Højst 5 ønsker pr. creator i et løbende døgn. Det 6. afvises med 429 `wish_limit`.
2. **Kun admin ser alle ønsker.** Creatoren ser kun sine egne, med status, admins note og, når det er lavet, produktets navn. Andre creatorers ønsker vises aldrig, heller ikke som stemmer.
3. **Fanen "Produktønsker" på "Forslag"** (filteret `merchboard_approval_tabs`, kapabiliteten `merchboard_manage_designer`):
   - Tallet på fanen er antallet af nye ønsker.
   - Åbne grupper øverst (status Sendt, Overvejes eller Laves), besvarede nedenunder.
   - Admin samler samme ønske fra flere creatorer i én gruppe ("+1") og kan tage et ønske ud igen.
   - Svaret gælder hele gruppen: status (Sendt, Overvejes, Laves, Ikke nu eller Lavet), en note til creatorerne og evt. det basisprodukt, ønsket laves som.
   - Et ønske, der kommer ind i en gruppe, får gruppens svar.
   - Billedet åbnes kun gennem `admin-post.php` med en nonce pr. ønske, med `nosniff` og `no-store`. Aldrig en offentlig URL.
   - Leverandørnavne vises aldrig for creatoren; admin kan vælge alle basisprodukter, også kladder.
4. **Laves og Lavet:**
   - Med et aktivt basisprodukt bliver "Laves" eller "Lavet" til "Lavet".
   - Med et basisprodukt, der er en kladde, bliver det "Laves". Når basisproduktet aktiveres (`merchboard_designer_base_activated`), bliver gruppens "Laves"-ønsker "Lavet".
   - "Lavet" kræver altså et produkt, som creatorerne kan designe på.
5. **Klokke-beskeder:**
   - Admin får `admin_designer_wish_submitted` for hvert nyt ønske.
   - Creatoren får `designer_wish_answered`, når status eller note ændres, og `designer_wish_made`, når ønsket er lavet (med produktets navn).
   - Samme svar igen giver ingen ny besked. Et ønske sat tilbage til "Sendt" uden note giver ingen besked.
6. **Audit:** `designer_wish_submitted` (med `has_image`) og `designer_wish_answered` (svar, gruppering og "lavet" ved aktivering).
7. **Data:** tabellen `merchboard_product_wishes` (migration 63). Når en creator slettes, slettes deres ønsker og billeder, og ønsker fra andre creatorer i deres grupper står alene igen. Tabellen slettes ved afinstallation.
8. **Fra reviewet (før commit):**
   - Svar, gruppering og "lavet" ved aktivering skrives i én transaktion, og beskederne sendes bagefter.
   - Hvert svar har sin egen dedupe-nøgle (svarets tidspunkt), så et senere svar med samme status og note ikke bliver slugt.
   - En ny note på et lavet ønske er et svar, ikke "lavet" igen. Et skift af basisprodukt tæller som en ændring.
   - "Lavet" uden basisprodukt afvises (`wish_base`).
   - Et udgået basisprodukt vises stadig som ønskets eget i svarformularen, så en ny note ikke fjerner det.
   - Creatoren ser kun produktets navn, mens basisproduktet er aktivt.
   - Døgngrænsen tælles under en lås pr. creator (`GET_LOCK`). Uden låse (Playground) tælles der uden lås.
   - Listen "Besvaret" begrænses pr. gruppe, ikke pr. ønske.
   - En lone `<` i teksten gemmes som `<`, ikke som `&lt;`. Al visning escaper.

## Consequences
- Admin kan se, hvilke produkter der efterspørges mest, og svare alle, der har ønsket det samme, på én gang.
- Creatoren får svar i klokken og kan følge sine ønsker i dashboardet.
- Et ønske kan ikke ændres eller slettes af creatoren efter afsendelse; det kan admin heller ikke (kun besvares). Grænsen på 5 pr. døgn holder spam nede.

---

# ADR-136: Broderiets nærbilleder kommer ikke på produkterne

## Date
2026-12-08

## Status
Accepteret af projektejeren 2026-12-08 (fase 77): "billedet af selve broderingen må ikke kommet med på produkterne" og "Alle close ups, som viser kun broderiet skal ikke på produktet".

## Context
En broderet side har et nærbillede pr. farve (`_close-<side>`, fx `_close-front-embroidery` på kasketten): browserens tegnede broderi (ADR-085) eller Gelatos syede broderi alene (ADR-128, ADR-134). Nærbillederne kom med i produktets galleri efter sidens billede, så hver farve viste broderiet alene ved siden af produktet.

## Decision
1. **Intet nærbillede i butikken.** `DesignerImages::order()` springer alle `_close-<side>` over. Det gælder godkendelsen (DesignerApply), creatorens valg af hovedbillede (ADR-096) og "Hent syede billeder" (ADR-128). Variationsbillederne var aldrig et nærbillede.
2. **Nærbillederne bliver ved versionen.** De vises stadig i godkendelsen under Forslag og i creatorens dashboard, og Gelatos syede nærbillede gemmes og kan fortrydes som før. Vedhæftningerne bliver i mediebiblioteket.
3. **Produkter, der allerede er i butikken:** én gang efter opdateringen går jobbet `merchboard_designer_close_ups` (`DesignerCloseUpCleanup`) alle designerprodukter igennem, 50 ad gangen, under produktets lås. Et produkt i butikken, hvis live-version har et nærbillede, får sit produktbillede og galleri skrevet igen uden nærbilleder, med creatorens valgte hovedbillede, kun gennem `WooCommerceDesignerWriter` (aldrig legacy-produkter). Optaget produkt prøves igen om 60 sekunder; en fejl logges og springes over. Når sidste batch er kørt, sættes `merchboard_designer_close_ups_removed`. Intet auditeres, som med de syede billeder.

## Consequences
- Kunden ser kun billeder af produktet, aldrig broderiet alene.
- Uden produktbillede fra leverandøren viser bag- og sidebroderi kun browserens tegnede produktbillede af den side.
- Ingen migration. Optionen slettes ved afinstallation, og jobbet annulleres med de andre designerjob.

## Related
ADR-085, ADR-096, ADR-127, ADR-128, ADR-134.

---

# ADR-137: Hele Prodigis katalog som grundprodukter, med alle varianter og produktets egne scener

## Date
2026-12-11

## Status
Accepteret af projektejeren 2026-12-11 (fase 78): "Vi skal kunne hente alle produkter ind fra Prodigi", "så vi kan oprette alle produkter med alle varianter muligt hvis creator ønsker det", og for scenerne: kortlægningen `prodigi-mockups/produkter-scener.json` er den faste kilde.

## Context
Prodigis katalog har 273 produkter (læst 2026-12-11, runs/2026-12-11-prodigi-catalogue). Importen var bygget til musemåtten og læste resten forkert:
- én størrelse pr. trykmål blev ét grundprodukt (131 produkter);
- tøj er én SKU med alle størrelser i `attributeOptions.size` og fik én størrelse (94);
- ramme, glas, passepartout, kant og papir blev ikke læst, så 1.854 SKU'er forsvandt (81);
- tomme trykområder, trykområder uden mål, tryk over 2.000 mm og over 24 formater afviste 24 produkter.

Prodigis API kan heller ikke liste et produkts mockup-scener, og de fem faste navne fra fase 62 passer kun på musemåtten.

## Decision
1. **Ét grundprodukt pr. Prodigi-produkt.**
   - Størrelserne er SKU'ens `attributeOptions.size`, ellers `sizeLabel`, ellers `attributes.size`, sorteret med `SizeOrder`.
   - De andre valg, der varierer, lægges sammen med farven til første akse, fx "Sort / Ingen passepartout". Prodigis koder får læsbare navne, og et valg, som et andet altid afgør (papirets vægt af papiret), udelades af navnene.
   - `variants[værdi][størrelse]` peger på SKU'en.
2. **Formatsider (ADR-115).** Har størrelserne forskellige trykmål, bliver produktet `grouped`: værdier med ens trykmål deler sider, og størrelser med samme form inden for 1 % bliver én formatside med den største størrelses mål. Grupperingen er flyttet fra Gelato til den fælles `FormatGroups`.
3. **Robusthed.**
   - En SKU uden trykområde springes over.
   - Et trykområde helt uden mål får SKU'ens egne mål (vægstickers). Et trykområde med kun det ene mål (dagbøgernes ryg, hvis bredde afhænger af sidetallet) udelades.
   - Et produkt uden SKU'er hos Prodigi får sin egen årsag (`NO_SKUS`).
4. **Grænser.**

   | Grænse | Værdi |
   | --- | --- |
   | Værdier på første akse | 500 |
   | Størrelser | 1.000 |
   | Formatsider | 200 |
   | Tryk | 5.000 mm |
   | Printfil | 12.000 px på den længste led og 64 megapixel i alt (dpi sænkes, til filen passer, ned til 72) |
   | Farvenavne | 100 tegn |

   Printful, Gelato og Printify beholder deres grænser. Hvad der ikke kan være der, udelades og tælles (`left_out`); det gælder 5 SKU'er: rullet lærred over 9 m² og 5 m gavepapir.
5. **Alle varianter for creatoren.**
   - Kun de par af værdi og størrelse, Prodigi laver, bliver WooCommerce-varianter.
   - En kladde må højst have 2.000 varianter (`DesignerVariations::MAX`), ellers afvises den med `design_variations`.
   - Godkendelsen og prisændringer skriver 200 varianter pr. kørsel (`WooCommerceDesignerWriter::BATCH`). Efter 12 runder (`DesignerApply::ROUNDS`) skrives resten på én gang.
   - Dashboardet tæller varianterne, og lange lister kan søges.
6. **Ens udseende tegnes én gang.** Værdier, der kun adskiller sig ved usynlige valg (glas, passepartout), deler katalogbilleder og browserens mockups ved indsendelse; de andre farver får en kopi.
7. **Scenerne kommer fra projektejerens kortlægning.**
   - Plugin'et har en kompakt udgave, `Providers/prodigi-scenes.json`, bygget med `node bin/prodigi-scenes.mjs <produkter-scener.json>`.
   - "Hent billeder af det blanke produkt" prøver de listede scener på startfarvens SKU. Produkter med kun et antal scener prøver kandidaterne, indtil antallet er nået.
   - Fundne scener gemmes som `prodigi_available`. Admin vælger blandt dem med danske navne.
   - Mockups bestilles kun for valgte scener, der er listet for varianten. En scene eller et trykområde, Prodigi afviser for en SKU, huskes som `prodigi_refused` (højst 500), og siden beholder creatorens billede.
   - Produkter uden mockups spørges aldrig, og produkter, listen ikke kender, får Prodigis standardscene.
   - Hver side bruger en SKU i en størrelse, siden hører til.

## Consequences
- **Ingen databaseændring** (schema-version 63). De nye felter ligger i grundproduktets leverandørdata.
- **Eksisterende grundprodukter** røres ikke. En ny import af et Prodigi-produkt giver det nye format. Et grundprodukt fra før 2.15, hvis scener ikke er navngivet i listen (fx musemåtten), beholder de scener, admin valgte, indtil "Hent billeder af det blanke produkt" har fundet dem.
- **Kortlægningens parametre** (color, mountColor, wrap, orientation) kan ikke sendes, fordi v5's `mockups:fromConfig` kun tager SKU, trykområde og scene. En mockup viser derfor Prodigis egen farve.
- **Ikke målt:** grænsen på 2.000 varianter er sat, men ikke målt, fordi integrationsmiljøet ikke har WooCommerce. Den og produktsidens hastighed ses i stg-testen.
- **Scenelisten** opdateres kun med kortlægningens `opdater.js` og en ny kørsel af `bin/prodigi-scenes.mjs`.
- **6 produkter** har ingen SKU'er hos Prodigi og kan ikke importeres. Prodigi skal spørges.

## Related
ADR-084, ADR-102, ADR-115, ADR-118, ADR-125, ADR-129.

---

# ADR-138: Prodigi-varianter kan kun bruges, hvis projektejerens liste giver dem mockups

## Date
2026-12-12

## Status
Accepteret af projektejeren 2026-12-12 (fase 79): "Kun varianter, der har mockups ifølge ejerens liste, må kunne vælges og bruges." Reglen gælder pr. SKU, aldrig pr. produkt.

## Context
ADR-137 tog scenerne fra `produkter-scener.json`, men pr. produkt: en SKU uden scener fik produktets scener, og et produkt, listen ikke kendte, fik Prodigis standardscene. Det gav grundprodukter med varianter, som Prodigi ikke laver mockups for, og katalogbilleder, der fejlede første gang.

Projektejerens nye liste `varianter-scener.json` (skema `ccmerch.prodigi-varianter/1`, 2026-12-12) er lavet ved at prøve alle 6.332 SKU'er:
- 3.159 SKU'er har mockups og 3.173 har ingen;
- 86 produkter har mindst én SKU med mockups, 181 har ingen og 6 har ingen SKU'er;
- der er 98 scenenavne i 90 scenesæt.

Pr. produkt angiver listen `saet` (scenesæt), `skuer` (SKU → sætnummer eller `"ingen_mockups"`), `flade` (første bud på trykområdet) og `trykflader` (alle trykområder).

## Decision
1. **Den kompakte fil** `Providers/prodigi-scenes.json` bygges med `node bin/prodigi-scenes.mjs <produkter-scener.json> <varianter-scener.json> [variants.json]`.
   - Formatet har nummer 2 (`format: 2`). En fil med et andet nummer afvises, og så gælder alle Prodigi-produkter som uden mockups, indtil filen bygges igen.
   - Pr. produkt indeholder den `scenes`, `sets`, `skus` (SKU → sætnummer eller `"none"`), `area`, `areas` og `regions`. Et produkt uden mockups er `{ "none": true }`. Scenernes danske og engelske navne står samlet i `labels`.
   - Produktionsstedet pr. SKU står ikke i listen. Det tages fra et snapshot af Prodigis v5-varianter (valgfri tredje fil); uden snapshot beholdes stederne fra den forrige fil.
   - Scriptet afviser forkert skema med en tydelig fejl. Scenenavne følger `^[A-Za-z_]{1,40}$`.
2. **En SKU kan bruges,** når listen giver den et scenesæt. En SKU med `"none"` kan ikke bruges. En SKU, listen ikke kender, kan heller ikke bruges og vises i admin som "Ny variant hos leverandøren – kør mockup-listen igen".
3. **Et produkt kan importeres,** når mindst én SKU kan bruges (og ligger i et valgt produktionssted, ADR-139). Produkter, listen ikke kender eller markerer uden mockups, vises ikke i importlisten. Importlisten viser "X af Y varianter kan bruges".
4. **Importen opretter kun brugbare varianter.** De fravalgte gemmes på grundproduktet med årsag (`none`, `unknown`, `region`, `no_area`) og vises i admin, så intet forsvinder stille.
5. **Listen er sandheden** (projektejeren 2026-12-12: "SANDHEDEN – så du skal følge de scener og produkter som den oplyser, og ikke prøve selv at finde").
   - Scenerne for en SKU er dens sæt, og grundproduktets scener er foreningen af dets SKU'ers sæt.
   - Plugin'et leder aldrig selv efter scener: kandidatnavnene og prøverne fra ADR-137 er fjernet, og Prodigis standardscene bruges ikke til ukendte produkter.
   - Trykområderne er listens `flade` og `trykflader`.
6. **Billed- og startvarianten** er altid en SKU med mockups (ADR-139 afgør hvilken).

## Consequences
- Grundprodukter fra før fase 79 beholder deres varianter. Deres SKU'er uden mockups får ingen mockups (siden beholder creatorens billede som i dag), og admin ser dem som ikke brugbare.
- `count` og `candidates` fra formatet i ADR-137 er fjernet: listen har nu navnene for alle SKU'er med mockups.
- **Nye varianter hos Prodigi:** projektejeren kører `node opdater.js --alle` og `node liste.js` i `prodigi-mockups/`, derefter `node bin/prodigi-scenes.mjs …` her, og committer den nye JSON.
- **Faste regler for Prodigi (trin 79.8):**
  - Intet implementeres på live-siden, før projektejeren har godkendt det konkrete forslag.
  - Kunder og creatorer ser aldrig "Prodigi": ikke i tekst, billeder, filnavne eller metadata. I wp-admin må navnet gerne stå.
  - Plugin'et opretter ingen konti, accepterer ingen vilkår og afgiver ingen ordrer. Pristilbud (`/quotes`) er ikke ordrer.
  - API-nøgler indtastes kun af projektejeren.
  - Kortlægningen i `prodigi-mockups/` er sandheden for scener og SKU'er. Plugin'et leder aldrig selv efter scener.

## Related
ADR-084, ADR-137, ADR-139, ADR-140.

---

# ADR-139: Prodigis produktionssted vælges og prioriteres, EU før GB

## Date
2026-12-12

## Status
Accepteret af projektejeren 2026-12-12 (fase 79): "Varianter skal kunne prioriteres og begrænses efter, hvor de produceres: EU først, derefter GB." Punkt 2 (EU-lande tæller som EU) er min fortolkning og skal bekræftes af projektejeren.

## Context
Prodigis v5-varianter har `manufacturingRegions` pr. SKU. I kataloget 2026-12-11 er det mest regionerne EU, GB, US, CA og AU, men også enkelte lande: SE, DE, IT, LV, NL og PL (EU-lande) samt MX, NZ, KR, IN og BR.

Blandt de 3.159 SKU'er med mockups har 2.805 "EU" og 2.989 "GB". 74 laves kun i et EU-land og ellers uden for EU, fx 54 med "US,DE" og 6 med kun "NL".

## Decision
1. **Produktionssteder pr. SKU** gemmes på grundproduktet (`regions` pr. SKU i leverandørdata). De kommer fra v5-varianterne ved import og ligger i den kompakte fil fra `variants.json`.
2. **EU-lande tæller som EU.** En SKU med DE, NL, PL, SE, IT eller LV er med, når EU er valgt. Admin viser den rigtige kode, fx "Laves i: EU (DE)". Hvis projektejeren hellere vil have landene som egne valg, er det en ændring i én tabel.
3. **Flervalget "Produktionssted"** har disse regler:
   - Mulighederne læses fra data og har danske navne med koden i parentes: "EU (EU)", "Storbritannien (GB)", "USA (US)", "Canada (CA)", "Australien (AU)". Andre koder får et dansk navn, hvis det kendes, ellers koden.
   - Der er "Vælg alle" og "Ryd". Mindst ét skal være valgt, ellers vises en fejl og intet gemmes. Standard er EU+GB.
   - Rækkefølgen er prioriteten: EU, GB, så resten. Den kan flyttes med pile.
4. **Tre steder:**
   - Prodigi-indstillingerne har standarden (`prodigi_regions`, `prodigi_region_mode`).
   - Toppen af importlisten filtrerer straks uden genindlæsning, og tallene følger valget. Det filter gemmes ikke.
   - Hvert grundprodukt starter fra standarden og gemmer sit eget valg (`prodigi_regions`, `prodigi_region_mode` i leverandørdata).
5. **Tilstande:**
   - "Kun de valgte" (standard): kun SKU'er, der laves i et valgt sted, kan bruges.
   - "Foretræk de valgte": alle SKU'er med mockups kan bruges, men et valgt sted vælges først.
6. **Prioritet:**
   - En SKU med flere steder tæller under det højest prioriterede valgte sted.
   - Start- og billedvarianten er den første SKU med mockups i det højest prioriterede valgte sted.
7. **En ændring på et grundprodukt:**
   - De varianter, der kan vælges, opdateres.
   - Produkter i butikken skjuler varianter uden for valget (status privat) uden at slette dem. Det sker i et job under produktlåsen, og varianter, der kommer ind i valget igen, vises igen.
   - Admin får en liste over det, der blev slået fra.
8. **Kunderne ser aldrig produktionssted eller leverandør.**
9. **Pristilbud til DK.**
   - Knappen "Tjek produktionssted for DK" på grundproduktet sender `POST /v5/quotes/order` med én SKU pr. sted og en dansk adresse: butikkens adresse, ellers en neutral DK-adresse.
   - Svaret viser `fulfillmentLocation` (`countryCode`, `labCode`) i admin. Pristilbud er tilladt efter ADR-084: det er et prisoverslag, ingen ordre.
   - Hvad Prodigi faktisk vælger, skrives her efter stg-testen.
10. **Sådan er det bygget (trin 79.3):**
    - Importen opretter alle SKU'er med mockups. Valget skjuler kun varianter: for creatoren via de farve×størrelse-par, designeren tilbyder (`DesignerVariations::pairs()`), og i butikken via jobbet `merchboard_designer_variants`, der skriver de levende produkters varianter igen. Varianter uden for valget sættes til privat og slettes aldrig, så et bredere valg senere viser dem igen.
    - Valget i importlisten følger med til importformularen og bliver grundproduktets eget valg. I "Kun de valgte" afvises en import, hvor ingen afkrydset variant laves i et valgt sted (`prodigi_no_region`), og der oprettes intet.
    - En SKU uden kendte steder er altid tilladt. Et tomt valg afvises med `prodigi_regions` overalt.
    - Pristilbuddet følger v5-specifikationen: `items[].catalogueVariantId`, `quantity`, `assets[].printArea` og `shippingAddress`. Svaret læses fra `shipments[].fulfillmentLocation`. Højst 8 steder pr. tjek, og en 429 stopper tjekket.
    - Punkt 6 (start- og billedvariant efter prioritet) bygges i trin 79.4.
11. **Egne SKU-valg (trin 79.3a, projektejerens forslag 2026-12-12):**
    - Grundproduktet viser en tabel med én række pr. SKU: dens varianter (farve/størrelse), "Laves i" og status. Status er "Bruges", "Slået fra af produktionssted", "Slået fra manuelt" eller "Slået til manuelt".
    - Et flueben pr. SKU slår den til eller fra uanset produktionsstedet. Kun afvigelserne gemmes (`prodigi_sku_on`, `prodigi_sku_off` i leverandørdata), så egne valg bliver stående, når produktionsstedet ændres. "Følg produktionsstedet igen" fjerner dem.
    - Tabellen kan søges og filtreres på status og sted, vises 200 rækker ad gangen og tæller "X af Y SKU'er bruges (Z af W varianter)". Ændringerne sendes som ét felt, så store produkter (fx 6.000 varianter) ikke rammer grænsen for antal formularfelter.
    - Mindst én SKU skal være i brug. Det gælder også et nyt produktionssted. Ellers afvises valget med `prodigi_skus`, og intet gemmes.
    - Skjul og vis sker som i punkt 10 (creatoren, butikken via jobbet; aldrig slettet). Kunder ser aldrig SKU'er eller steder.

## Consequences
- Et grundprodukt fra før fase 79 har ingen steder pr. SKU, før det importeres igen eller "Opdater fra leverandøren" køres. Indtil da gælder alle dets SKU'er som tilladte.
- Prodigi vælger selv produktionsstedet ved en ordre. Valget her begrænser kun, hvilke SKU'er vi sælger, og Prodigis valg vises af pristilbuddet.

## Related
ADR-084, ADR-138, ADR-140.

---

# ADR-140: Prodigis mockups er rigtige første gang, et grundprodukt oprettes

## Date
2026-12-12

## Status
Accepteret af projektejeren 2026-12-12 (fase 79): "Målet er, at mockups og designfelt er rigtige første gang, et Prodigi-grundprodukt oprettes."

## Context
Flowet ved oprettelse er:
1. `BaseProductActions` kalder `CatalogImport::create`;
2. derefter flatten og finish;
3. `READY_ACTION` udløses;
4. `CatalogPhotos::start` henter katalogbilleder.

I ADR-137 kunne flere ting gå galt:
- Billed-SKU'en kunne være en SKU uden mockups.
- Trykområdet var altid den første sides område.
- Et tomt svar blev gemt som endeligt.
- 5xx og timeout gav en fejl uden nyt forsøg.
- Pollbudgettet (45) kunne slippe op uden at blive set.
- `prodigi_refused` brugte `sku|scene`, så en afvisning på én side ramte alle sider.
- Grundproduktets leverandørdata blev læst, ændret og skrevet uden lås, så to samtidige job kunne overskrive hinanden.

## Decision
1. **Billed-SKU'en** er den første SKU med mockups i det højest prioriterede produktionssted (ADR-139).
2. **Trykområdet** er listens `area[SKU]`. Ved 422 prøves de andre områder (`areas[SKU]`, ellers v5-variantens trykområder), før scenen tæller som afvist. Det område, der virkede, gemmes pr. SKU.
3. **Afvisningsnøglen** bliver `sku|trykområde|scene`. Gamle nøgler (`sku|scene`) slettes ved næste skrivning. En afvisning på én side påvirker ikke en anden side.
4. **Et tomt svar er ikke endeligt.**
   - Der gemmes "prøv igen" med et tidspunkt, og der prøves igen op til 3 gange med stigende ventetid (10 min, 30 min, 2 timer).
   - Først derefter gemmes "ingen mockups", og varianten vises som ikke brugbar.
   - Admin ser "i gang", "prøver igen kl. …", "ingen mockups for denne variant" eller "afvist af leverandøren".
5. **Nye forsøg** sker ved timeout, 5xx, 429 og 409 `asset_not_ready`, med stigende ventetid. `ProdigiException` fortæller, om en fejl kan prøves igen.
6. **Pollbudgettet** vises i admin og logges, når det slipper op.
7. **Atomiske skrivninger.** `set_template_field` læser, ændrer og skriver leverandørdata med compare-and-set: `UPDATE … WHERE id = … AND provider_template = <den læste værdi>`. Ved konflikt læses der igen, op til 5 gange.
8. **Produkter uden mockups** kan ikke importeres og vises derfor aldrig som fejlede.

## Consequences
- Ingen databaseændring: de nye felter ligger i leverandørdata.
- Et nyt jobhook for de nye forsøg (`merchboard_designer_catalog_photos_retry`) kommer på de faste lister (ScheduledJobs, Uninstaller).

## Implementering (trin 79.4)
- **SKU-rækkefølge:** `ProdigiRegions::ranked()` sorterer SKU'er: dem i brug før de fravalgte, så efter det første valgte produktionssted, så SKU'er med ukendt sted, så steder uden for valget. Ellers gælder grundproduktets rækkefølge. Både katalogbillederne og creatorens mockups (`ProdigiMockups::chosen()`) bruger den.
- **Trykområder:** `ProdigiScenes::mockup_areas()` giver rækkefølgen: det område, der virkede før (`prodigi_areas[sku|side]`), listens `area`, listens øvrige `areas` og til sidst sidens eget trykområde. En anden sides område bruges aldrig.
  - Afviser alle områder en scene (422), gemmes `sku|område|scene` for hvert prøvet område.
  - Gamle `sku|scene`-nøgler falder bort ved næste skrivning.
- **Tomt svar:** katalogbillederne får tilstanden `waiting` med tidspunkt og forsøgsnummer (`CatalogPhotos::EMPTY_DELAYS` = 10 min, 30 min, 2 timer). Efter tredje tomme svar bliver de "ingen billeder" (`no_photos`).
- **Fejl, der kan prøves igen:** gælder kun fejl, hvor `ProdigiException::retryable()` er sand. De prøves op til 4 gange med stigende ventetid (mindst Prodigis `Retry-After`), før jobbet fejler.
- **Atomiske skrivninger:** `BaseProductRepository::change_template()` laver compare-and-set på `provider_template`. Efter 5 konflikter kastes en databasefejl.
- **De faste lister:** `merchboard_designer_catalog_photos` og `merchboard_designer_catalog_photos_retry` står nu begge på jobhook-listerne, så afinstallation og planlagte job rydder dem.

## Related
ADR-102, ADR-137, ADR-138, ADR-139, ADR-141.

---

# ADR-141: Prodigis designfelt: advarsler og ingen bleed

## Date
2026-12-12

## Status
Accepteret af projektejeren 2026-12-12 (fase 79).

## Context
Importen af Prodigi-produkter skærer tavst ned:
- sider ud over `ProdigiCatalog::MAX_SIDES` (6);
- formater over `BaseView::MAX_MM`;
- SKU'er uden trykområde;
- rækker ud over `ProdigiApi::MAX_ROWS` (1.000).

Admin kunne ikke se det. Prodigis trykområder har ingen oplysning om bleed.

## Decision
1. **Importen gemmer advarsler,** og admin viser dem på grundproduktet:
   - sider, der faldt ud ved `MAX_SIDES`, med navn;
   - formater over `MAX_MM`;
   - SKU'er uden trykområde.
2. **`MAX_ROWS`:** når grænsen nås, logges en advarsel, og admin ser den.
3. **Ingen bleed i denne fase.** Prodigi-felterne viser "uden bleed" i admin. Bleed kræver Prodigis svar på, hvordan de skærer, og er en senere beslutning.
4. **Samme trykområde.** Det område, mockups laves på, er det område, designfeltet er bygget på (ADR-140 punkt 2 vælger kun mellem SKU'ens egne områder).

## Consequences
- Ingen ændring for creatorer. Advarslerne ses kun i wp-admin.

## Implementering (trin 79.5)
- **Advarslerne** gemmes i leverandørdata som `prodigi_warnings`: kode, navn, trykmål og de størrelser, der berøres (højst 200). Koderne er:
  - `sides`: en side ud over `MAX_SIDES`;
  - `too_large`: et trykområde over `BaseView::MAX_MM`, eller en printfil, der ville blive for stor;
  - `views`: en formatgruppe ud over `BaseProduct::MAX_VIEWS`;
  - `rows`: listen stoppede ved `ProdigiApi::MAX_ROWS` (`ProdigiApi::capped()`).
- **Hvor de vises:** både ved valget i importen og på grundproduktet. Importen logger dem samlet, og kun når der er nogen.
- **SKU'er uden trykområde** vises med listen fra trin 79.2 (`prodigi_removed`, årsag `no_area`).
- **Felterne** viser "Uden bleed" på Prodigis grundprodukter.
- **Samme trykområde:** når der skæres ved `MAX_SIDES`, beholdes listens mockup-områder først, og siderne beholder Prodigis rækkefølge. Mockups laves dermed altid på et område med designfelt, og ADR-140's områdeorden bruger aldrig en anden sides område.

## Related
ADR-115, ADR-137, ADR-140.

---

# ADR-142: Creatorernes adgang til grundprodukter

## Date
2026-12-13

## Status
Accepteret af projektejeren 2026-12-13 (fase 80, version 2.16.1).

## Context
Et aktivt grundprodukt kan i dag bruges af alle creators. Projektejeren vil kunne have grundprodukter, som kun nogle creators må designe på, eller som er skjult for alle (fx mens de afprøves). Det skal også kunne åbnes for alle igen med det samme.

## Decision
1. **Tre tilstande pr. grundprodukt:**
   - `all`: alle creators (standard; sådan virker alle eksisterende grundprodukter);
   - `none`: skjult for alle creators;
   - `chosen`: kun de udvalgte creators.
2. **De udvalgte creators gemmes,** også mens tilstanden er `all` eller `none`. Et skift tilbage til "Udvalgte creators" giver dermed samme liste igen.
3. **Kun nye designs spærres** (projektejerens valg 2026-12-13). En creator uden adgang kan ikke:
   - starte et nyt design;
   - kopiere et design;
   - flytte et design til grundproduktet.

   Kladder, indsendelse og "Ændr design" på det, creatoren allerede har lavet, virker som før. Produkterne bliver i butikken.
4. **Kataloget** viser kun grundprodukter, creatoren har adgang til. Et grundprodukt, creatoren allerede har designs på, sendes stadig med (med `open: false`), så kladderne kan åbnes.
5. **Kun admin** ændrer adgangen på grundproduktets side i wp-admin. Ændringen virker med det samme.

## Consequences
- Ingen ændring, før admin vælger en anden tilstand end "Alle creators".
- Serveren håndhæver spærringen. Et kald til et grundprodukt uden adgang giver samme svar som et ukendt grundprodukt (404 `base_unknown`), så det ikke afsløres, at grundproduktet findes.

## Implementering (fase 80)
- **Data (migration 64, `AddDesignerBaseAccess`):** kolonnen `merchboard_designer_bases.creator_access` (`varchar(10) NOT NULL DEFAULT 'all'`) og tabellen `merchboard_designer_base_creators` (`base_id`, `creator_id`). En ukendt værdi i kolonnen tæller som `all`.
- **Repository:** `BaseProductRepository::access()`, `accesses()`, `open_to()`, `open_for()` og `set_access()`.
- **Service:** `BaseProductService::set_access()` (kræver `manage_options`, i én transaktion, højst 5.000 creators). En ukendt tilstand afvises med `base_access`.
- **Spærring:** `DesignerDrafts::active_base()` kræver adgang ved oprettelse, kopi og flytning, og `transfer_targets()` tilbyder kun grundprodukter med adgang.
- **Synlighed:** `GET /me/designer` sender `open` pr. grundprodukt. Skabelonlag og kliparts følger samme regel som kataloget.
- **Admin:** grundproduktets side har sektionen "Adgang for creators" med en søgbar liste over creators. Listen over grundprodukter viser "skjult for creators" eller antallet af udvalgte.
- **Oprydning:** creatorens rækker slettes med creatoren (`DesignerCreatorCleanup`), og tabellen slettes ved afinstallation.

## Related
ADR-007, ADR-080, ADR-096, ADR-133.

# ADR-143: Et tredje valg på grundprodukter

## Date
2026-12-22

## Status
Accepteret af projektejeren 2026-12-22 (fase 81, version 2.17.0).

## Context
WOYC's Tough Cases hos Printify har 92 telefonmodeller i blank og mat. 18 af modellerne findes også "with Screen Protector". Fra 2.16.5 kommer de med som egne størrelser, fx "iPhone 18 Pro with Screen Protector", og står derfor i samme lange liste som de andre modeller.

Projektejeren vil i stedet have et ægte tredje valg på produktsiden, "Skærmbeskyttelse: Uden/Med", hvor "Med" har sin egen pris og kun findes på de modeller, der har den.

## Decision
1. **Ét ekstra valg pr. grundprodukt** ud over farve og størrelse. Det har et navn og 2–10 værdier. Hver værdi har et navn, et tillæg til grundprisen (≥ 0) og de størrelser, den findes i.
2. **Den første værdi er standarden.** Den findes i alle størrelser, er altid med og har normalt tillæg 0 (fx "Uden").
3. **Tillægget er en del af grundprisen** for varianten (projektejerens valg). Creatorens profit beregnes som altid af hele grundprisen, så en procent-profit også gælder tillægget.
4. **Creatoren vælger værdierne som standard** (projektejerens valg: "Lige nu er de fleste produkter på at creator vælger"). Creatoren krydser værdierne af ligesom farver og størrelser, og standarden er altid med. Admin kan pr. grundprodukt vælge "Altid alle værdier" i stedet.
5. **Admin definerer valget** på grundproduktet.
6. **Printify-importen foreslår valget** ud fra par af størrelser "X" og "X with Y". "Screen Protector" bliver til "Skærmbeskyttelse" med "Uden" og "Med". Admin kan slå forslaget fra ved importen, og så bliver "with"-størrelserne egne størrelser som i 2.16.5.
7. **Højere tillæg varsles 14 dage** som grundpriser (ADR-094, projektejerens valg 2026-12-22). På et grundprodukt, som creators designer på, venter et højere tillæg på en værdi, valget allerede har, 14 dage, og creatorerne får besked med det samme. Lavere tillæg, nye værdier og nye størrelser gælder med det samme. Admin kan aflyse planen eller sætte prisen nu som ved grundpriser.
8. **Afgrænsning:**
   - Mockups og billeder ændres ikke. Variationerne bruger farvens og størrelsens billeder.
   - Ingen leverandørordrer: ordrer håndteres af admin ud fra ordrelinjens egenskaber.
   - Eksisterende grundprodukter røres ikke.

## Consequences
- **Butikken:** produktet får en tredje egenskab med valgets navn. Der laves kun variationer for de kombinationer, der findes, så WooCommerce gråner fx "Med" ud på en model uden.
- **Variantgrænsen** (fase 78) tæller hver værdi med.
- **Ændringer:** en ændring af valget giver ingen ny version af grundproduktet. Butikkens produkter får de nye variationer og priser i baggrunden, som ved nye grundpriser.

## Implementering (fase 81)
- **Data (migration 65, `AddDesignerBaseExtra`):**
  - `merchboard_designer_bases.extra_choice` (longtext JSON, NULL = intet valg);
  - `merchboard_designer_versions.extras` (text JSON med de afkrydsede værdier, NULL = alle).
- **Model:** `Bases\BaseExtra`. Den gemmes kun af `BaseProductRepository::set_extra()` og læses med grundproduktet (`BaseProduct::$extra`), begrænset til de størrelser, grundproduktet har.
- **Priser:**
  - En værdis pris ligger i de eksisterende priser pr. størrelse under nøglen `størrelse + "\x1F" + værdi` (`BaseExtra::price_key()`), så butikkens pris, giveaway-niveauerne og afregningen læser den, hvor de læser en størrelses pris (`shop_base_prices`).
  - Standardværdien bruger størrelsens egen nøgle.
  - Variationen har metadata `_merchboard_designer_extra` med værdien. `_merchboard_designer_size` er stadig den rigtige størrelse, som printfilerne bruger.
- **Varsel:** `BasePriceSchedule`'s plan har `extras` (nyt tillæg pr. værdinøgle, `BasePriceSchedule::extra_increases()`). På datoen sættes tillæggene med `BaseExtra::with_units()` på de værdier, valget stadig har.
- **Service:** `BaseProductService::set_extra()` kræver `manage_options` og skriver i én transaktion med auditten `designer_base_changed` (`extra_choice`). Bagefter udløses `merchboard_designer_base_variants_changed` og `merchboard_designer_base_price_changed`. Et ufuldstændigt valg afvises med `base_extra_choice`.
- **Import:** `PrintifyCatalog::extra_pairs()` finder parrene, og `CatalogImport` flytter "with"-varianterne til nøglen `X + "\x1F" + with` i leverandørens variantkort, når forslaget er slået til.
- **Creator:** `GET /me/designer` sender `extra` pr. grundprodukt. Kladden har `extras`, og `PATCH /me/designer/products/{id}` tager `extras`.

# ADR-144: Printify-billeder pr. model

## Date
2026-12-22

## Status
Accepteret af projektejeren 2026-12-22 (fase 82, version 2.18.0).

## Context
På Printify-produkter, hvor størrelserne er forskellige ting (fx 92 telefonmodeller af WOYC's Tough Cases), viste både kataloget og butikken det samme billede for alle modeller: farvens billede af den første model. En kunde, der vælger "Galaxy S24", så et iPhone-cover.

En probe 2026-12-22 (testprodukt oprettet og slettet med projektejerens OK) viste:
- Printify laver et billede pr. model. Hvert billede hører til præcis én variant og viser den rigtige telefon.
- Vinklerne afhænger af telefonens generation. Fx findes "context" kun på 35 af 92 modeller, "front" kun på de nyeste og "front-and-side" på de ældre.
- "with Screen Protector"-modellerne har front-bundle (cover, glas og linsebeskytter) og emballage. iPhone 18 Pro og Pro Max med beskyttelse har kun emballage.

## Decision
1. **En kontakt pr. grundprodukt:** "Billeder pr. model" er slået fra som standard og kun til Printify-produkter (projektejerens valg). Den er beregnet til produkter, hvor størrelserne ser forskellige ud.
2. **Hovedbilledet pr. model vælges efter en prioriteret liste af vinkler**, som admin sætter (højst 6, projektejerens valg). En model får den første vinkel på listen, den har. Har den ingen af dem, får den Printifys standardbillede.
3. **Værdier af det tredje valg** (ADR-143), fx "Med", bruger samme liste. Har modellen ingen af vinklerne, bruges standardværdiens billede af samme model, aldrig Printifys standard (projektejerens valg). Emballage bliver derfor aldrig hovedbillede, medmindre admin sætter den på listen.
4. **Kataloget:** produktsiden får et valg "Se en model" med hver models blanke billede. Kortet og galleriet er uændrede.
5. **Butikken:** hver variation får sin models billede. Produktbillede og galleri er uændrede, ellers ville galleriet få hundredvis af billeder.
6. **Afgrænsning:**
   - Billederne pr. model klippes ikke fri (57.21), fordi det kræver en referencefarve pr. model. De har Printifys hvide baggrund.
   - Ingen migration.

## Consequences
- Godkendelsen af et design venter længere, fordi Printify laver ét midlertidigt produkt pr. portion af højst 90 varianter, og billederne hentes 8 ad gangen.
- Fejler billederne pr. model, er designets mockups stadig klar, fordi farvernes billeder er gemt. Variationerne viser så farvens billede som før.
- Listen af vinkler vokser, når katalogets billeder pr. model er lavet, fordi jobbet gemmer de vinkler, det har set.

## Implementering (fase 82)
- **Data:** provider-dataene har `printify_models`, `printify_main` og `printify_cameras` (`BaseProductRepository::set_printify_models()` og `add_printify_cameras()`). Indstillingen gemmes af `BaseProductService::set_printify_models()` med auditten `designer_base_changed` (`printify_models`).
- **Regler:** `Providers\PrintifyModels` (`entries()`, `pick()`, `cameras()`, `slot()`). `PrintifyCatalog::model_photos()` læser billederne pr. variant med `is_default`.
- **Katalog:** `Providers\PrintifyModelPhotos` (hook `merchboard_designer_printify_models`, lås og token pr. grundprodukt, state i optionen `merchboard_printify_models_<id>`). Det startes ved færdig import, ændret indstilling og ændrede varianter. `GET /me/designer` sender `model_photos` pr. farve.
- **Butik:** `PrintifyMockups` får efter farvernes billeder trinnet `models` i samme opgave. Billederne gemmes i versionens filer under `models[farve][størrelse eller størrelse + "\x1F" + værdi]` og bliver vedhæftninger med slot `model:<farve>:<hash>`. `DesignerApply` lægger dem i `size_images`, og `WooCommerceDesignerWriter` slår først op på modellens nøgle, så størrelsen og til sidst farven.
- **Review (fase 82):**
  - Godkendelsen kopierer højst `DesignerMedia::MODELS_PER_RUN` (40) billeder pr. model ad gangen (trin `media-N`, som variationerne i fase 78) og finder de kopierede med én forespørgsel.
  - Er ingen af farvernes vinkler valgt, laver butikkens opgave kun billederne pr. model.
  - Fejler et parti af modellerne, er designets mockups stadig klar.
  - Katalogjobbet sletter de billeder, en afbrudt runde nåede at lave, tjekker sit token, før det afslutter, og sletter det midlertidige produkt, når grundproduktet slettes. Nye farver eller størrelser starter det igen.
  - Afinstallation fjerner jobbet og optionerne `merchboard_printify_models_<id>`.
- **Sider pr. form (projektejerens fund 2026-12-22):** et Printify-produkt med flere former af printfelt har en side pr. form med sine størrelser (2.16.2). Preview, farvernes billeder og billederne pr. model sender nu kun siderne til variantens størrelse (`PrintifyModels::for_size()`) og laver et print area pr. design og form. Før fik én variant alle formernes "front", og Printify afviste produktet.

# ADR-145: Ét design på tværs af former og Printifys skabeloner

## Date
2026-12-22

## Status
Accepteret af projektejeren 2026-12-22 (fase 83, version 2.19.0).

## Context
WOYC's Tough Cases hos Printify har 92 telefonmodeller med 5 former af printfelt (forhold 0,54–0,62). Importen laver én forside pr. form, hver med sine modeller (2.16.2). Creatoren skulle derfor designe 5 forsider hver for sig.

Printify har på produktsiden en ZIP med skabeloner: én PNG pr. model i printfilens præcise pixelmål, med beskæring, printfelt, sikker zone og kamerahul. Linket findes ikke i Printifys API (prøvet 2026-12-22), og ZIP'en dækker ikke alle modeller (51 af 92 på Tough Cases).

## Decision
1. **Formgrupper:** sider med samme placering, egne størrelser, ingen formater og ingen broderi er en formgruppe, når mindst 2 deler placeringen (`Bases\ShapeGroups`). Gruppen deler ét design som plakaternes formater (ADR-118) med linket `shape:<placering>`. Ingen migration.
2. **Tilpasning:** standard er "Fyld feltet" (projektejerens valg): designet dækker altid, centreret, og kanterne kan beskæres lidt. "Hele designet inden for" kan vælges pr. side. "Smart" er kun for plakater.
3. **Master:** siden med flest modeller. En formgruppe kan få sit eget design og tilbage ("Automatisk + kan rette", projektejerens valg). Nye designs starter fælles, og fluebenet "Fælles design på tværs af former" (`share_formats`) slår det fra.
4. **Skabeloner er valgfri** (projektejerens valg): uden dem viser designeren det, den altid har gjort. Admin giver et link til ZIP'en eller uploader den (højst 25 MB). Linket skal være `https://images.printify.com/api/catalog/<24 hex>`, uden omdirigeringer.
5. **Matchning:**
   - en fil hører til en størrelse, når navnene er ens efter normalisering (små bogstaver, "+" = "Plus", uden "Galaxy", "Apple" og "with Screen Protector", uden et præfiks som alle filer deler, fx "ToughCases");
   - pixelmålene skal være lig et af størrelsens printfelter hos Printify (et katalog-GET).
   - Filer og modeller uden match vises for admin.
6. **Visning:** skabelonen tegnes over printfeltet med `mix-blend-mode: multiply`. Det hvide forsvinder, det grå (beskæring, kamerahul) skygger, og linjerne står. Creatoren vælger model eller "Ingen skabelon". Skabelonen er aldrig i print- eller mockupfiler, og udbyderen nævnes ikke for creatoren.
7. **Se det færdige produkt pr. model:** preview tager et valgfrit `size`, og dialogen har et valg "Model".

## Consequences
- Printfiler, mockups og ordrer er uændrede, fordi den tilpassede kopi pr. side er den, der trykkes.
- Modeller uden skabelon viser det automatiske som før.
- Skabelonerne læses igen kun med et nyt link eller en ny fil. En ny import beholder dem.

## Implementering (fase 83)
- **Data:** provider-dataene har `printify_templates` (størrelse → asset) og `printify_template_misses` (`files`, `sizes`). Gemmes af `BaseProductService::set_printify_templates()` med auditten `designer_base_changed` (`printify_templates`). Gamle assets slettes efter commit og med grundproduktet.
- **Import:** `Providers\PrintifyTemplates` (admin-handlingen `printify_templates` på grundproduktet). Den læser ZIP'en med `ZipArchive`, springer `__MACOSX`, skjulte filer og "Template info" over, tager højst 300 PNG'er, skalerer hver til højst 1000 px høj (GD) og gemmer et LAYER-asset pr. fil.
- **REST:** `GET /me/designer` sender pr. side `shape_group` og `templates` (størrelse → asset). Assets hentes som lagene.
- **Validering:** `DesignValidator` beholder et `shape:`-link kun på en side i gruppen og kun `fill`/`fit`.
- **Afvigelser fra planen:**
  - Importen kører i admin-anmodningen, ikke som baggrundsjob, så admin ser resultatet med det samme (ca. 50 filer tager sekunder).
  - Det hvide og grå behandles i browseren med multiply i stedet for pixel for pixel i PHP.
  - Sidevælgeren viser stadig hver form for sig med dens modeller. Det fælles design opdaterer dem alle.

# ADR-146: Design og tjek pr. telefonmodel med egne figurer

## Date
2026-12-22

## Status
Accepteret af projektejeren 2026-12-22 (fase 84, version 2.20.0). Afløser formgrupperne og skabelonvisningen fra ADR-145.

## Context
Projektejeren testede 2.19.0 på stg: Printifys skabeloner har tekst i midten, kun 51 af 92 modeller på Tough Cases har en, og formgrupperne lod ikke creatoren tjekke designet pr. model. Ønsket: én side med alle modeller, hvor designet tjekkes og rettes pr. model, og egne figurer (omrids, kamerahul, sikker zone), der kommer automatisk ved import, også for nye telefoner.

En prøve 2026-12-22 viste, at Printifys "front"-billede af et måledesign (grøn flade, sorte linjer for hver 10 %, magenta midterlinjer) er taget lige forfra: gitteret passer inden for 0,3–0,7 billedpixel, og omrids og kamerahul ramte Printifys egne skabelonlinjer inden for ca. ½ mm.

## Decision
1. **Modelside:** et Printify-produkt, hvis modeller har printfelter i flere former, importeres som én side. Hver model er et format (ADR-115) med sine mål i mm. Sidens printstørrelse er modellernes største bredde og største højde (`Bases\ModelFrames`). Plakaternes formater er uændrede.
2. **Ét design, en ramme pr. model:** creatoren designer på hele printfeltet. Hver model trykker sin ramme: som standard "Fyld" (det største stykke i modellens form, centreret). Creatoren kan zoome (1–2×) og flytte rammen pr. model. Justeringen gemmes i designdelen som `models: { side: { størrelse: { zoom, x, y } } }`.
3. **Figurer er data**, gemt pr. model i leverandørdata (`model_shapes`) som brøker af modellens ramme: `outline`, `holes`, `safe` (mm, standard 3), `source` (`manual`, `measured`, `template`), `approved`. `model_shape_notes` siger, hvorfor en model ingen har (`unsure`, `no_front`, `failed`). Creators ser kun godkendte figurer; andre modeller får et simpelt omrids (projektejerens svar 1).
4. **Kilder:** en automatisk kilde erstatter aldrig admins egen figur eller en godkendt figur. "Mål figurer igen" erstatter alt undtagen admins egen.
5. **Måling uden AI** (`Providers\PrintifyShapes`, `ShapeMeasure`, `ShapeTracer`): faste regler i PHP/GD, så samme billede altid giver samme figur. Kontrollerne fra planen (mindst 5 linjer, afvigelse højst 1,5 px, skala inden for 2 %, synligt 35–80 %, et hul i den øverste halvdel) skal alle holde; ellers er målingen usikker.
6. **Skabeloner** (fase 83's ZIP) spores nu til figurer (`template`). Billederne gemmes ikke, og teksten i midten betyder intet, fordi kun de sorte linjer og det grå bruges.
7. **Print og mockups:** printfilen er ét billede af hele printfeltet. En ordrelinje får sin models ramme skåret ud. Hos Printify placeres det samme billede pr. model med `x`, `y` og `scale`, så mockups og preview viser præcis rammen.
8. **Flytning fra fase 83** (projektejerens svar 2): admin fletter formsiderne til én modelside. En kladde fra før fletningen flyttes, når den åbnes: det fælles design (eller sidens eget, fra den sides egen printstørrelse) fylder den nye side.
9. **Kun telefonmodeller** bliver en modelside: mindst halvdelen af størrelserne nævner en telefon (iPhone, Galaxy, Pixel, Samsung, Google). Plakater med stående og liggende størrelser får stadig en side pr. form (projektejerens valg 2026-11-02).
10. **Egne skabeloner** (projektejerens ønske 2026-12-22, kun admin): hver model kan hentes som PNG og SVG, eller alle som én ZIP. Skabelonen tegnes af figuren (det simple omrids uden figur) i modellens printstørrelse ved 300 dpi og har ingen tekst. Det, der ikke trykkes, og kamerahullerne er skyggede, og den sikre afstand er en rød stiplet linje. PNG'en er gennemsigtig dér, hvor der trykkes.
11. **Wrap around** (projektejerens note 2026-12-22): på covers, hvor printet går rundt om kanten, trykkes området uden for omridset på kanten og skæres ikke væk. Indstillingen "Printet går rundt om kanten" er Automatisk (beskrivelsen eller navnet nævner "wrap around" eller "around the edges"), Ja eller Nej. Med wrap vises området lyseblåt i designeren og skabelonerne. Tjekket holder tekst den sikre afstand inden for omridset.

## Consequences
- Printfilen laves stadig i browseren, én pr. side. Rammen pr. model skæres ud på serveren, så en ny model kræver ingen ny fil.
- Målingen laver et midlertidigt produkt i projektejerens Printify-butik og sletter det igen (godkendt som del af importen, projektejerens svar 4).
- Figurerne følger grundproduktet og genbruges ikke på tværs (projektejerens svar 3).
- Allerede indsendte versioner fra før fletningen beholder deres filer. En fil skæres kun, når dens form passer til siden.

## Implementering (fase 84)
- **Data:**
  - `BaseProductRepository::provider()` har `model_shapes`, `model_shape_notes` og `merged_sides` (pr. side: `width`, `height`, `link`, `keys`, `version`).
  - `change_model_shapes()` ændrer figurer og noter i én compare-and-set, så jobbet og admin ikke overskriver hinanden.
  - `CatalogImport::finish()` beholder figurer og noter ved en ny import.
- **Import:** `PrintifyCatalog::choice()` laver en modelside, når modellerne har flere former, og hver model får sine mm fra Printifys pixelmål ved 300 dpi.
- **Måling:** jobbet `merchboard_designer_printify_shapes` kører efter et færdigt import og ved ændrede varianter, kun for modeller uden figur (ikke dem, Printify ikke havde et billede forfra af).
  - Det har lås og token pr. grundprodukt og tilstand i en option.
  - Det laver højst `PrintifyModels::BATCH` varianter pr. midlertidigt produkt, med måledesignet i hver models printstørrelse på modelsidens placering.
  - Det læser `PER_RUN` billeder pr. runde og rydder op, også ved fejl.
- **Admin:**
  - "Figurer pr. model" viser hver model med figur, tilstand og kilde.
  - Handlinger: "Godkend de valgte", "Godkend alle", "Mål figurer igen" og en editor, der gemmer en figur som `manual` (godkendt).
  - ZIP'en kan læses som før. "Flet formsiderne" vises på grundprodukter fra fase 83.
- **Designer:**
  - Modelvælger med ✓/⚠.
  - Modellens ramme og figur tegnes over printfeltet: det, modellen ikke trykker, er skygget, kamerahullerne udfyldt og den sikre zone stiplet.
  - Zoom, flyt og "Fyld modellen igen".
  - Tjek: tekst eller elementer under et kamerahul eller uden for den sikre zone. En baggrund, der dækker hele rammen, tæller ikke.
- **Validering:** `DesignValidator` beholder kun `models` for modelsidernes kendte modeller med lovlige værdier og dropper "Fyld".
- **Print:** `DesignerVersionFiles` skærer rammen ud med `PrintFileCrop::cut_box()`. `PrintifyMockups` placerer billedet pr. model (`ModelFrames::placement()`).
- **Afvigelser fra planen:**
  - Eget design pr. model og "Tilbage til fælles" er ikke bygget i 2.20.0. Det kræver egne printfiler pr. model og ændrer prisen på ekstra sider. Zoom og flyt pr. model dækker tjek og ret.
  - Editoren tegner figuren som afrundede rektangler i mm (omrids og huller), med en anden models figur som start. Modellens foto vises ikke bagved, fordi billederne ikke gemmes.
  - Modelvælgeren er en liste uden søgning.
  - Måledesignet laves i modellens printstørrelse (højst 2400 px), ikke 1200 px.
  - Reviewet før udgivelse rettede:
    - plakater blev også modelsider;
    - en zoomet ramme fik sidens dpi;
    - mockups af gamle filer blev placeret som modelramme;
    - formatsider blev ikke skåret, når formen afveg;
    - "intet billede forfra" blev sat, før alle billeder var lavet;
    - et job, der hang i "running", standsede målingen for altid;
    - en ny import mistede fletningen og nye figurer;
    - målingen brugte den forkerte placering.
- **Skabeloner:** `Bases\ModelTemplates` tegner og `Admin\ModelTemplateDownload` (`admin-post.php?action=merchboard_model_template`, nonce pr. grundprodukt) sender. Intet gemmes.
- **Wrap:** leverandørdataene har `model_wrap` (`true`, `false` eller `null` for automatisk), og `ModelShapes::wraps()` afgør det. Designeren får `wrap` pr. model.
  - Kladder flyttes, når de åbnes, ud fra grundproduktets version ved fletningen. Der er ingen masseflytning.
- **Rettet efter testen på stg (2026-12-22):**
  - Printify har intet kamera `front` på ældre modeller (iPhone 8–15, Galaxy S20–S23, Pixel 6/7), kun `front-and-side` med bagsiden til venstre og kanten til højre. Målingen bruger det billede og skærer det med `ShapeMeasure::widest()` til den bredeste genstand, før det læses.
  - En usikker måling viser i admin, hvilke tjek der fejlede (linjer, afvigelse, skævhed, synlig andel, huller).
  - Omrids og huller bliver et afrundet rektangel med én radius (medianen af hjørnerne), når det passer (højst 8 % afvigelse). Ellers bruges det sporede omrids. Kanterne var takkede, fordi sporet fulgte billedets pixels.
  - Målene i mm vises med én decimal (de blev vist som tommer gange 25,4 med fire decimaler).
- **Anden test på stg (2026-12-22):** 67 af 72 modeller blev målt.
  - iPhone 11 Pro Max, 14 og 14 Pro var usikre på skævheden (2,8–5,0 %). Bagsiden på "front-and-side" er drejet lidt. Hver akse læses ud fra sine egne linjer, så omridset er stadig rigtigt. Afvigelsen fanger et bøjet foto. Grænsen er 6 % på de billeder (`MAX_SKEW_SIDE`) og stadig 2 % forfra.
  - iPhone 17 Pro og 18 Pro afveg 2,50 px på den magenta linje, som aldrig blev droppet. Den kan nu droppes som de andre, fordi den kun nummererer linjerne. Linjeafstanden findes også mellem nabolinjer, så en skæv magenta linje ikke giver en forkert afstand.
  - Galaxy S22 Ultra fik seks falske huller langs venstre kant og i bunden (knapper og porte set på kanten) og for runde hjørner. Et målt hul skal nu fylde mindst 1 % af omridsets kasse (`MIN_HOLE`); det mindste kamerahul i Printifys 51 skabeloner fylder 2,8 %. Radius var regnet ud fra alt, hvad hver fjerdedel manglede, så indhak langs kanterne gjorde hjørnerne runde. Nu prøves hver radius kun på hjørnernes felter, og den, der passer bedst, vælges. Tegnet over Printifys skabeloner følger den kanten (S10, S22 Ultra), og målt mod skabelon giver Pixel 8 Pro 10,4/10,4 mm og S24 Ultra 3,6/3,5 mm. Figurer, der ikke er et afrundet rektangel (fx S24 Ultras L-formede kameraø), får bløde hjørner (Chaikin, to runder). Afløst samme dag, se næste punkt.
- **Tredje test på stg (2026-12-22):** 70 af 72 målt. iPhone 17 Pro og 18 Pro (samme foto) afveg 1,60 px på langs, hvor linjerne ligger ca. 100 px fra hinanden. Afvigelsen må nu være 1,5 px eller 3 % af linjeafstanden, hvis det er mere (`MAX_STRAY_SHARE`). En linje med den forkerte tiendedel ligger mindst en femtedel forkert. Admin viser grænsen for den akse, der afviger mest.
- **Kameraøer, der ikke er rektangler (projektejerens skabeloner 2026-12-22):** iPhone 16/17 og Galaxy S21–S26 fik ujævne huller, fordi de var sporet celle for celle og glattet med Chaikin. Side om side med Printifys skabeloner skal de være en linsekolonne (pille) med en rund blitz eller et L med runde ender. Forsøget med op til tre afrundede rektangler gav kantede buler og blev forkastet. Nu sløres hullets celler (Gauss, 2 celler), læses fint (ca. 360 punkter på den lange led) ved halv dækning og spores (`ShapeTracer::soft()`). Det følger Printifys skabeloner for S21, S22, S22 Ultra, S24 og S24 Ultra og glatter fotostøjen. Et hul tegnes kun som ét afrundet rektangel, når det afviger højst 4 % (før 8 %): Printifys rektangulære øer afviger højst 2 %, dem med blitz eller L over 8 %. De 51 skabeloner spores på ca. 30 s (før 24 s); jobbet har 300 s.

# ADR-150: Printfuls telefoncovers pr. model med Printfuls egne skabeloner

## Date
2026-12-23

## Status
Accepteret af projektejeren 2026-12-23 (fase 86, version 2.22.0). Bygger på ADR-146.

## Context
Projektejeren testede 2.21.1 på stg: Printfuls covers (fx Tough Case for iPhone) blev importeret med én side pr. printstørrelse, og siden viste den første models skabelon. Skyggerne, den skraverede kant ("Edges of case") og den stiplede sikre zone ("Safe print area") passede derfor ikke til den model, creatoren valgte. Ønsket: én side med alle modeller som Printify i fase 84, en dropdown med modellerne og hver models egen skabelon.

Printfuls v2-katalog (læst med GET 2026-12-23) giver hver variant sin skabelon (`mockup-templates`, rollen `template`) med printfeltet i skabelonens pixels. De tegnede skabeloner (Tough, Snap, MagSafe Tough) er hvide uden for printfeltet, har grå diagonale striber på kanten, en gennemsigtig bagside, en stiplet linje rundt om den sikre zone med en stiplet linje ud til siden, og et gråt kamerahul. De har ingen tekst. Clear-covers har et foto af coveret med en næsten gennemsigtig bagside. Nogle varianter har også et foto af det flade produkt (uigennemsigtigt). Det billede, Printful sender, kan være mindre end `template_width`.

Første plan var at spore figurerne og tegne dem selv. Projektejeren valgte det fra: "Jeg syntes ikke vi skal tegne det selv".

## Decision
1. **Modelside ved import:** et Printful-produkt, hvis størrelser er telefonmodeller (`PrintifyCatalog::phones()`), bliver én modelside pr. placering. Hver models printmål (Printfuls `placement_dimensions` ved 300 dpi) er et format (ADR-146). `ModelFrames::is_model_side` gælder Printify og Printful. Arket beholder formen på den første models skabelon, så der er plads til labels, men skabelonen bliver ikke et lag (`sheet_only`). Modelnavne gemmes hele (60 tegn).
2. **Printfuls egen skabelon pr. model** (`Providers\PrintfulGuides`, Action Scheduler `merchboard_designer_printful_guides`, lås pr. grundprodukt): produktets skabeloner læses én gang (GET), og hver model tager den første skabelon af sine varianter, hvis printfelt er mindst 20 % gennemsigtigt. Fotos af det flade produkt springes over. Kun `https://files.cdn.printful.com` hentes. Skabelonen skæres til printfeltet (skaleret efter billedets bredde), gemmes som vores egen PNG (LAYER-asset) og sendes til creators som et asset, så de aldrig ser Printfuls adresse. Fem modeller pr. runde. En skabelon, Printful ikke vil sende, springes over, så én manglende fil ikke stopper de andre modeller. Kun skabeloner på sidens placering bruges. De gamle skabeloner vises, til jobbet er færdigt. Starter efter en import, når varianterne ændres, og med "Hent skabeloner igen".
3. **Labels ved stregerne** (projektejerens valg "Ved stregerne"): jobbet finder rækken med flest stiplede streger uden for printfeltet (side, højde, længde) og om kanten er skraveret (lysegrå på hvidt i mindst 12 % af printfeltet). Designeren skriver "Sikkert printområde" for enden af den stiplede linje, trukket ud af rammen, og "Kant på cover" ud fra det skraverede felt på den anden side, øverst. Teksterne er vores egne; ingen udbydernavne.
4. **Ingen tjek** (projektejerens valg "Nej, drop tjekket"): en model med skabelon viser ingen ✓/⚠ i dropdownen og i noten. Uden skabelon vises det simple omrids fra fase 84.
5. **Kun en hjælp:** skabelonen og labels kommer aldrig i print- eller mockupfiler.
6. **Mockups hos Printful:** en modelside sender den første valgte models variant for hver farve og printfilen skåret til modellens ramme med creatorens zoom og flyt. Den signerede URL har `size` med i signaturen. Uden `size` er signaturen den samme som før. Den skårne fil får rammens egen dpi. En printfil tegnet før sammenlægningen (ikke i sidens form) sendes hel, placeret i modellens printfelt. Printfilen pr. ordrelinje skæres allerede pr. model (ADR-146).
7. **Covers importeret før 2.22.0:** knappen "Læg sammen til én side med modeller" (`PrintfulModelSides`) lægger siderne pr. placering sammen med fase 84's sammenlægning. Printmålene hentes fra Printful (GET); en størrelse findes også på sine første 20 tegn. Den første models skabelonlag slettes, og kladder flyttes, når de åbnes.

## Consequences
- En Printful-nøgle er nødvendig for skabelonerne. Uden nøgle vises det simple omrids.
- En model, Printful ingen skabelon har til, står på listen i admin og viser det simple omrids.
- Fase 84's figurer, måling og egne skabeloner gælder fortsat kun Printify.

# ADR-151: Kopiér designs mellem koblede covers

## Date
2026-12-23

## Status
Accepteret af projektejeren 2026-12-23 (fase 87, version 2.22.0). Bygger på ADR-133, ADR-146 og ADR-150.

## Context
Projektejeren ønskede at kunne kopiere et design mellem fx forskellige Tough-covers, så creatoren ikke skal starte forfra. Fase 74's "Brug på et andet produkt" og "Hent design fra et andet produkt" (ADR-133) flytter kun broderede sider mellem grundprodukter fra samme udbyder. Covers har én modelside pr. placering (ADR-146/150), men printfeltet er ikke lige stort hos udbyderne.

## Decision
1. **Covergruppe:** admin giver hvert cover (et grundprodukt med modelsider) et gruppenavn under "Koblede covers". Covers med samme navn (uden forskel på store og små bogstaver og mellemrum, højst 40 tegn) er koblet, også på tværs af udbydere. Uden gruppe er et cover ikke koblet. Vi gætter ikke ud fra produktnavnet (projektejerens ønske: "så vi er sikker på det er de rigtige produkter"). Gruppen gemmes i leverandørdata, `cover_group`; ingen migration.
2. **Hvad følger med:** modelsiden lander på målets modelside med samme nøgle, ellers den første ledige. Objekter, baggrundsfarve og modellernes rammer (zoom og flyt) følger med. Rammer for modeller, målet ikke har, fjernes af tjekket. Farvedesigns flyttes med samme sider. Farver og størrelser, målet har, profit og navn følger med som i fase 74.
3. **"Fyld":** hele printfeltet skaleres, så det netop dækker målets printfelt, og centreres. Et design ud til kanten bliver ved kanten, og et logo beholder sin plads. Kanterne kan beskæres lidt. Samme cover: intet ændres.
4. **Hent design:** fra et andet produkt på samme cover (uden gruppe) eller på et koblet cover. Det erstatter coverets side med baggrund og rammer; kladdens farver, modeller og pris bliver.
5. **Creators:** `GET /me/designer` sender `cover_group` som et token (en hash), aldrig admins navn. Knapperne vises kun, når et andet åbent cover har samme token. Serveren afgør, hvad der er tilladt. Teksterne taler om covers og nævner ingen udbydere.

## Consequences
- Admin skal sætte gruppen på hvert cover, før kopiering virker.
- Et design kopieret mellem udbydere bør tjekkes på nogle modeller, fordi kanterne kan beskæres lidt.

# ADR-152: Printful-mockups vælges på grundproduktet, id ud fra navnet

## Date
2026-12-23

## Status
Accepteret af projektejeren 2026-12-23 (fase 88, version 2.22.0).

## Context
På stg fejlede billederne af Tough Case for Samsung (Printful-produkt 686): "style_ids 8060 are not available for catalog variant 16975". Printfuls mockup-stile har samme navne for hver model ("Flat / Front", "Lifestyle / Front" …), men hver model har sine egne id'er, begrænset til modellens varianter (`restricted_to_variants`). Nogle modellers stile står uden begrænsning, men afvises alligevel for de andre. Mockups blev valgt én gang ved importen og kunne ikke ændres bagefter.

## Decision
1. **Id ud fra navnet:** grundproduktet gemmer ét id pr. valgt mockup. Når en opgave sendes, bruges for hvert valgt id stilen med samme placering, kategori og vinkel, som alle opgavens varianter har (`PrintfulCatalog::styles_for()`). En stil begrænset til varianterne går forud for en uden begrænsning, og en variant, der står i en begrænsning, får kun stile begrænset til den. En mockup, modellen ikke har, udelades. Det gælder billeder af det blanke produkt, designs' mockups og "Se det færdige produkt".
2. **Valg på grundproduktet:** sektionen "Mockups" læser Printfuls mockup-stile for produktet (GET, gemt et døgn) og viser hvert navn én gang, i Printfuls rækkefølge og uden sæsonbilleder, med hvor mange af grundproduktets størrelser der har det. Admin vælger når som helst, højst 8. Valgte beholder deres plads i rækkefølgen, og nye kommer sidst. Rækkefølgen sættes under listen som før.
3. **Importen** viser ikke længere listen og starter med standardvalget (de flade dele, ellers for- og bagside).
4. Designs, der allerede er sendt, beholder deres billeder. Billederne af det blanke produkt laves igen, fordi valget indgår i deres fingeraftryk.

## Consequences
- Svarer Printful ikke, vises valget ikke, men de valgte mockups laves stadig.

# ADR-153: Printful-billeder pr. telefonmodel

## Date
2026-12-24

## Status
Accepteret af projektejeren 2026-12-24 (fase 89, version 2.22.0).

## Context
På stg viste et Printful-cover samme telefon for alle modeller. Designs' mockups blev kun lavet af den første valgte model (ADR-150), og billederne af det blanke produkt af én variant pr. farve. Printify har billeder pr. model siden fase 82 (ADR-144). Projektejeren valgte samme løsning til Printful ("Som Printify") og at tage den med i 2.22.0.

## Decision
1. **Gælder automatisk** Printful-grundprodukter med en modelside (ADR-150). Der er ingen kontakt, fordi modellerne altid er forskellige telefoner.
2. **Butikken:** ved indsendelse får hver valgt model ud over den første sin egen mockup-opgave, med modellens variant af hver farve, printfilen i modellens ramme og hovedmockuppen (den første i rækkefølgen) med modellens stil-id (ADR-152). Billedet gemmes i versionens filer (`models`, pr. farve og model) og bliver modellens variationers billede. Produktbillede og galleri er uændrede, og den første model viser farvens billede. Opgaverne starter, når farvernes billeder er lavet, højst 3 ad gangen. Afviser Printful en model, eller tager det for lang tid, får dens variationer farvens billede, og designet kan stadig godkendes.
3. **Kataloget:** jobbet `PrintfulModelPhotos` laver hver models blanke billede i hver farve, én model ad gangen, med den hvide fil i modellens printstørrelse og hovedmockuppen som modellens stil. Det startes, når importen er færdig, når hovedmockuppen eller varianterne ændres, og med "Hent billederne fra udbyderen". Billederne fra før vises, indtil de nye er lavet. En model, Printful afviser, springes over. Creatorens katalog viser dem i "Se en model" som Printifys (`model_photos`).
4. Billederne pr. model klippes ikke fri, som hos Printify (ADR-144).

## Consequences
- Godkendelsen af et design venter længere, fordi hver model er en opgave hos Printful.
- Designs sendt før 2.22.0 får først billeder pr. model, når deres mockups laves igen.
- Admin ser "Katalogbilleder pr. model: X af Y modeller" under "Mockups".

# ADR-154: Lys og Mørk i CCMerch.dk's udtryk (fase 90)

## Date
2026-12-26

## Status
Accepteret af projektejeren 2026-12-26 ("Ja, godkendt – byg hele fase 90"). Erstatter de seks temaer i ADR-043. Tokens, `data-theme` og persistensen (ADR-044) er uændrede.

## Context
Projektejeren ønskede et moderne selvbetjeningsudtryk, der minder om butikken CCMerch.dk, men stadig med mørk tilstand, "måske ikke med de forskellige farver". Undersøgelsen af de offentlige sider på ccmerch.dk (fase 90.1) gav butikkens farver: skiferblå overskrifter (#313d4d), grå brødtekst (#484f56), lys grå baggrund (#f2f4f5), petrol som accent (#05707a) og fonten Jost med pilleformede knapper.

## Decision
1. **To temaer:** Lys (`:root`) og Mørk (`data-theme="dark"`). Uden valg følger dashboardet enheden (`prefers-color-scheme`). Mørk sort, grøn, blå, rød og pink udgår.
2. **Tidligere valg:** et gemt `dark-black`, `dark-green`, `dark-blue`, `dark-red` eller `dark-pink` læses som `dark` (`ThemePreference::FORMER_DARK`). Værdien skrives ikke om, før creatoren vælger igen, og der er ingen migration. REST tager kun `light`, `dark` eller `null`.
3. **Farver:** Lys bruger butikkens farver som ovenfor. Mørk er en kølig skifer (#12171d, flader #1b222a) med en lysere petrol (#4fb8c0), og alle par er kontrastkontrolleret (DesignTokensTest). Status-farverne og grå for negative værdier er stabile roller. Grå for negative er #8a8a8a på Lys, så den adskiller sig fra petrol (OKLab ΔE ≥ 15).
4. **Font:** Jost (SIL OFL 1.1) ligger i pluginet (`assets/fonts`, latin og latin-ext) og bruges af dashboardet og login-skærmen. Nødsiderne uden bundle nævner den først og falder tilbage til systemfonte. Den hentes aldrig fra Google, så der er ingen ekstern tjeneste (CLAUDE.md).
5. **Valget** sker på profilsiden med tre kort (Lys, Mørk, Følg enheden) som almindelige radioknapper.
6. **Former:** pilleknapper, kort med 16 px hjørner, felter med 12 px, petrol fokusring, og den aktive side i menuen fremhævet i lys petrol. Logo-pladen (ADR-042/103) bevares på Mørk.

## Consequences
- En creator, der havde valgt et farvet mørkt tema, ser Mørk uden at gøre noget.
- Logoer lavet til de mørke temaer (ADR-103) vises på Mørk som før.
- Fallback-siderne og tilmeldingssiden kører uden scripts med en CSP uden `font-src`. Den tillader nu `font-src 'self'`, så pluginnets egen Jost kan indlæses; andre værter er stadig udelukket.

**Statusnote 2026-12-26 (projektejerens valg under byggeriet):**
- Rabatkoden i Overbliks velkomstbånd står aldrig åben. Den vises bag et øje og hentes først, når creatoren klikker; der oprettes aldrig en kode derfra.
- Priser og fortjeneste i designeren er inkl. moms, og beregningen er uændret. "Pris og fortjeneste" og "Pris pr. farve" sættes i "Send til godkendelse", så højre kolonne ikke fylder så meget i højden. Kolonnen viser kun kundens pris i én linje; uden fortjeneste står der, at prisen er udregnet fra grundprisen.
- I designeren viger sidemenuen helt på store skærme i stedet for at blive en ikonliste.

# ADR-155: Overlay-designerne bygges som produktdesigneren (fase 91)

## Date
2026-12-26

## Status
Accepteret af projektejeren 2026-12-26 ("Ja, godkendt – byg hele fase 91 som 2.24.0") efter en klikbar mockup. Supplerer ADR-088 (alertdesigner 2.0), ADR-113 (merch-reklamen) og ADR-154 (fase 90's udtryk). Indstillinger, REST og overlays er uændrede.

## Context
Efter fase 90 så produktdesigneren moderne ud. Alertdesigneren var en lang række sammenklappelige paneler under en mørk bar, og merch-reklamen var én lang formular. Projektejeren ønskede begge "moderne" og valgte samme opbygning som produktdesigneren.

## Decision
1. **Fælles skelet (`StudioTools`):**
   - en skinne med ikonfaner (rigtige tabs med piletaster) og ét panel ad gangen ved siden af;
   - på skærme op til 960 px bliver skinnen en fast bundlinje, og panelet bliver et ark med "Luk";
   - panelerne forbliver monteret, så felter, foldninger og formularen er intakte, når man skifter værktøj;
   - på store skærme skjules sidemenuen (fokusvisning), og sidens overskrift ligger kun til skærmlæsere, fordi baren navngiver siden.
2. **Alertdesigneren:**
   - baren har titel, status som pille, Fortryd og Gentag, ⋯ (Hjælp, Browserkilde og Designs), Afspil og Test alert. Lærredets egen værktøjslinje har kun baggrund, zoom, gitter og lyd;
   - værktøjerne er Merch alert, Variationer, Oplæsning, Tekst, Animation og Placering. Inde i skinnen vises en sektions eget panel åbent uden overskrift (`PanelRail`), og grupperne inde i den kan stadig foldes;
   - lærredet kan vises på Stream (mørk), Lys eller Gennemsigtig (tern). Valget er kun til forhåndsvisningen og gemmes ikke. Gitteret ligger over den valgte baggrund;
   - den variation, der rettes, vises over lærredet med "Tilbage til standard". Navn, betingelser og lyd ligger i værktøjet Variationer.
3. **Merch-reklamen:**
   - baren har "Vis reklamen i min stream", status (Gemt / Ikke gemt, ud fra en sammenligning med det gemte), ⋯ (Nyt link), "Vis nu" og "Gem";
   - værktøjerne er Design, Produkter, Pille, Timing og Udseende;
   - forhåndsvisningen er stadig den gemte reklame (iframen). Når formularen afviger fra det gemte, står der, at man skal gemme for at se ændringerne;
   - OBS-linket står i et kort under forhåndsvisningen.
4. Farverne til scenens baggrunde er tokens (`--merchboard-stage-*`), de samme i begge temaer.

## Consequences
- Den globale alert og standard-overlays i wp-admin bruger samme designer og får samme opbygning.
- En levende forhåndsvisning af merch-reklamen før man gemmer kræver produktbillederne i dashboardet. Den er ikke bygget og kræver en ny beslutning.
- Testene finder værktøjerne som faner, og browserkilden og designs bag ⋯.

# ADR-156: En creator kan tages af hjemmesiden og sættes tilbage (fase 92)

## Date
2026-12-27

## Status
Accepteret af projektejeren 2026-12-27 ("Ja, godkendt – byg hele fase 92 som 3.0.0"). Supplerer ADR-091 (go-live).

## Context
Go-live gik kun én vej. En creator, der ikke længere ønskede merchandise, kunne deaktiveres (login lukkes, men produkterne bliver i butikken) eller slettes (koblingerne fjernes for altid). Der manglede en vej, der fjerner creatoren fra hjemmesiden, bevarer pengene og kan fortrydes.

## Decision
1. **Tilstanden** er `awaiting_live = 1` som før go-live, plus creator-meta `offline` (`{at, note}`), der skelner "taget af" fra "aldrig live". Ingen ny tabel eller kolonne.
2. **Produkterne** bliver kladder. Hvert skjult produkt får mærket `_merchboard_offline` = `<creator-id>:<status før>`. Kun mærkede produkter, der stadig er kladder og stadig er creatorens, kommer tilbage. Kollektioner med kun creatorens designs følger med. Tager creatoren eller administratoren imens et design ud med vilje, fjernes mærket.
3. **Jobbet er styret af tilstanden**, ikke af kaldet: det får butikken til at passe med, om creatoren er live, og kan køres igen og igen. De første 10 sekunder køres med det samme, resten i baggrunden (Action Scheduler) under en lås pr. creator med højst 5 forsøg. Offentliggøres et produkt på en anden måde imens, skjules det igen.
4. **Kategorien** ændres ikke. Den og dens underkategorier filtreres fra i kundernes lister og klassiske menuer, og dens side omdirigerer til butikken (302). Et produkts egne kategorier og WordPress' hierarki filtreres aldrig, fordi de svar gemmes.
5. **Rabatkoden** afvises i kurven, så længe creatoren er af hjemmesiden, og er den samme bagefter. En ordre, der har koden, beholder den.
6. **Åbne præmier blokerer:** giveaways, der ikke er afsluttet, gifts, der ikke er udtrukket, og koder, der ikke er brugt. En kode, ingen vil bruge, afsluttes ved at lægge kuponen i papirkurven. Der tjekkes igen, efter creatoren er taget af, og er noget begyndt imens, sættes creatoren tilbage.
7. **Tilbage** kommer creatoren med knappen eller ved at få en ny anmodning godkendt. Kategori, forsidegruppe, tillæg og kode er dem fra før; formularen spørger ikke om dem. Creatoren skal være aktiv.
8. **Uændret:** login, salg, saldo, bilag og udbetalinger.

## Consequences
- Et gift, der er bestilt, men først betalt efter creatoren er taget af, bliver stadig oprettet. Det er sjældent og accepteret, for kunden har betalt.
- Links skrevet i hånden i temaet eller i Elementor til kategorien fører til butikken, men forsvinder ikke af sig selv.
- En ekstern sidecache skal tømmes, før kunderne ser ændringen.
- Produktsider svarer 404, mens produktet er en kladde.

# ADR-157: Mobilcovers har altid alle finish

## Date
2026-12-28

## Status
Besluttet af projektejeren 2026-12-28 ("Dette skal ALTID være valgt og må ikke være op til enkelte creator"). Supplerer ADR-096 (farvedesigns) og ADR-137 (variantgrænsen).

## Context
Udbydernes "farver" på et mobilcover er i virkeligheden en finish, fx Glossy og Matte. Et nyt design startede med én farve, og creatoren valgte selv resten, så kunderne ofte kun kunne få den ene finish.

## Decision
1. Et grundprodukt med mindst to farver, hvis størrelser er telefonmodeller (`PrintifyCatalog::phones()`), har altid alle farver på sine designs. Det gælder alle udbydere (`DesignerVariations::every_color()`).
2. Serveren tilføjer de manglende farver, når et design oprettes, gemmes, kopieres eller henter et andet design. Creatorens rækkefølge bevares, og resten kommer sidst. En kladde uden alle farver kan ikke indsendes (`design_stale`), før den er gemt igen.
3. I designeren er farverne markeret og låst. Rækkefølgen, og hvilket design hver finish har, er stadig creatorens valg.
4. Reglen gælder ikke, hvis alle farver i alle størrelser giver flere varianter end `DesignerVariations::MAX`. Ellers kunne et design ikke oprettes.

5. **Kun importerede kombinationer** (projektejeren 2026-12-28: "Den skal kun være præ-valgt for de kombinationer vi importerer"): en model får kun varianter i de finish, den er importeret i, også med skærmbeskyttelse (`DesignerVariations::unmade()` ud fra grundproduktets `variants`). En farve eller størrelse, importen slet ikke kender, fx fordi admin har omdøbt den, tæller som lavet. En variant i butikken uden en importeret kombination skjules og slettes ikke, næste gang produktets varianter skrives.

## Consequences
- Versioner, der allerede er godkendt eller venter på godkendelse, ændres ikke. Den manglende finish har hverken mockup eller godkendelse. De får den, når produktet ændres, sendes og godkendes.
- Et mobilcover med rigtige farver får også alle farver.

# ADR-158: Clear covers bruger Printfuls designområde pr. model

## Date
2026-12-28

## Status
Besluttet af projektejeren 2026-12-28 ("selve print området fylder ikke hele telefonen", "clear covers skal kunne designes på tværs af modeller"). Supplerer ADR-150.

## Context
Printfuls clear covers er UV-trykt og har ingen skabeloner med `role: template`. Importen behandlede dem derfor som et fotoprodukt: den målte printområdet på ét foto og brugte det til alle modeller. Printful har dog et billede pr. model (`role: primary`, `template_positioning: overlay`), som er gennemsigtigt på bagsiden og viser kant og kamera, sammen med modellens printområde.

## Decision
1. Et UV-trykt produkt, hvis størrelser er telefonmodeller, importeres som en modelside, når det har sådanne billeder. Ellers måles det som før.
2. Billederne er modellernes skabeloner (`PrintfulGuides`). Et produkt med rigtige skabeloner bruger stadig kun dem.
3. Siden er ikke `flat`: printfilen er en gennemsigtig PNG, så coveret kan ses, hvor der intet design er.
4. Glasset er tonet på nogle modeller. En pixel, der dækker under 40 %, tæller derfor som gennemsigtig.
5. Clear covers deler ikke side med Tough og Snap (projektejeren 2026-12-28).
6. Skabelonen vises hel (projektejeren 2026-12-28): hele coveret med kant og knapper, også uden for printområdet. Kun tomt hvidt længere ude skæres fra. Det hvide omkring coveret gøres gråt, så hvide og klare kanter kan ses, og det dækker designet uden for coverets hjørner.
7. Mockups af alle Printfuls telefoncovers fylder modellens printområde helt (`PrintfulMockups::model_position()`). Målene sendes i Printfuls egne hundrededele af en tomme. Før blev de rundet til hele mm, så designet blev op til 1,2 % for lille.

## Consequences
- Clear covers importeret før skal importeres igen. Knappen "Læg sammen til én side med modeller" vises ikke på dem, for deres foto og målte område er forkerte.

# ADR-159: Et design på et mobilcover har altid alle telefonmodeller

## Date
2026-12-28

## Status
Besluttet af projektejeren 2026-12-28 ("man altid skal vælge alle modeller ... så der slet ikke er valg om hvilke modeller"). Supplerer ADR-157.

## Decision
1. Er størrelserne telefonmodeller, har et design altid alle grundproduktets modeller, også når coveret kun har én finish. Serveren tilføjer de manglende, når et design oprettes, gemmes, kopieres eller henter et andet design.
2. Designeren har intet valg af modeller. Den viser kun, hvor mange der er med.
3. En kladde uden alle modeller kan ikke indsendes (`design_stale`), før den er gemt igen.
4. Som i ADR-157 gælder reglen ikke, hvis alle farver i alle modeller giver flere varianter end `DesignerVariations::MAX`.
5. Administratoren vælger stadig, hvilke modeller der importeres på grundproduktet.

## Consequences
- Versioner i butikken og versioner, der venter på godkendelse, ændres ikke, før produktet ændres og sendes igen.
- Et cover med en side pr. printmål (importeret før modelsiderne) kræver et design på hver side.

# ADR-160: Creatoren vælger telefonmodellen på hovedbilledet

## Date
2026-12-28

## Status
Ønsket af projektejeren 2026-12-28. Supplerer ADR-153 og ADR-159.

## Decision
1. Hovedbilledets model er den første af versionens størrelser. Udbyderne fotograferer allerede den første størrelse, så der er ingen ny kolonne og ingen databaseændring.
2. Alle modeller laves stadig, og butikken viser dem i grundproduktets rækkefølge. Hver models variation har sit eget billede.
3. Kun modeller, der er importeret i alle designets finish, kan vælges, så hver finish får sit billede.
4. Har grundproduktet en fast størrelse, starter nye designs på den, og produktet åbner i butikken på hovedbilledets model.

## Consequences
- Et produkt i butikken skifter model ved "Ændr design" og en ny godkendelse, for billederne skal laves igen.

---

# ADR-161: Kategoriens link følger creatorens navn

## Date
2026-12-30

## Status
Ønsket af projektejeren 2026-12-30. Ændrer ADR-077 pkt. 1 (sluggen var fast).

## Context
Når et nyt creatornavn godkendes, får produktkategorien det nye navn, men linket beholdt det gamle.

## Decision
1. Når et navn godkendes, laver WordPress en ny, unik slug ud fra navnet. Andre ændringer af kategorien rører den ikke. Et navn uden bogstaver og tal beholder den gamle.
2. Den gamle slug gemmes som term meta `_merchboard_old_slug` på kategorien (en række pr. slug). Det gælder også, når administratoren selv ændrer kortnavnet i WooCommerce, men kun for kategorier koblet til en creator.
3. En kategoriadresse, der ellers giver 404, viderestiller til kategoriens nuværende adresse (301, også med parametre i linket). En ny kategori med den gamle slug vinder derfor altid. Browsere gemmer ikke viderestillingen, for et navn kan skiftes tilbage.
4. Afinstallation med sletning af data fjerner de gemte slugs; kategorierne bliver.

## Alternatives considered
- **Ny slug uden viderestilling:** fravalgt; delte links og Googles resultater ville give 404.

## Consequences
- Kategorier, der er omdøbt før denne version, skifter ikke af sig selv. Administratoren kan rette kortnavnet i WooCommerce, og det gamle link viderestiller.
- Shortcodes og andre steder, hvor kategoriens slug er skrevet ind i hånden, skal rettes; viderestillingen gælder kun adresser.

## Related
ADR-033, ADR-077, ADR-156.

---

# ADR-162: Varenumre efter Easy Auto SKU Generators indstillinger

## Date
2026-12-30

## Status
Ønsket af projektejeren 2026-12-30.

## Context
Butikken bruger pluginet "Easy Auto SKU Generator for WooCommerce". Det laver kun varenumre i browseren (WooCommerce' redigeringsside og dets masseværktøj). Produkter, som Merch Dashboard opretter, fik derfor intet. Kildekoden til 1.3.4 er læst på wordpress.org; intet er kopieret.

## Decision
1. Mens pluginet er aktivt, giver Merch Dashboard selv varenummeret efter pluginets gemte indstillinger: præfiks + tilfældige tegn + produkt-id + suffiks (fx `CCM` + `15129` + `35988`). Hver variant får produktets nummer + pluginets skilletegn + løbenummer (fx `_var_01`; tre cifre fra 100 varianter).
2. Designprodukter får det, når de godkendes og skrives til butikken. Nye varianter fortsætter løbenummeret. Designsamlinger får det, når kladden oprettes.
3. Et varenummer, der findes, ændres aldrig. Et nummer, et andet produkt har, springes over, også et i papirkurven, og også når pluginets indstilling for ens varenumre slår WooCommerces egen kontrol fra (3.1.1).
4. Alle varianter får et nummer, også hvis pluginets "Variable product" (slår varianter fra) er slået til, for det er projektejerens ønske.
5. Designprodukter i butikken uden varenummer får et én gang i baggrunden (`merchboard_designer_skus`, højst 200 varianter pr. kørsel). Er pluginet ikke aktivt, venter jobbet.
6. Uden pluginet laves ingen varenumre. Indstillingerne læses; pluginets funktioner kaldes ikke, da de er forskellige i dets versioner. "Take previous product" understøttes ikke.
7. Produktlisten i WooCommerce har visningen "Uden varenummer" (3.1.1): alle produkter uden varenummer eller med varianter i butikken uden.

## Consequences
- Andre produkter i butikken røres ikke; dem klarer pluginets eget masseværktøj.

## Related
ADR-080, ADR-119.

---

# ADR-163: Affinity-filer læses i browseren

## Date
2026-12-30

## Status
Ønsket af projektejeren 2026-12-30.

## Context
Projektejerens mockups ligger i Affinity (`.af`): et dokument pr. produkt med en tegneflade pr. farve og side og designet som placeret dokument. PSD-importen (ADR-080) krævede en eksport pr. farve. Formatet er ikke offentliggjort, og der findes intet bibliotek til det.

## Decision
1. `assets/src/admin/affinity.ts` læser filen i administratorens browser. Den uploades aldrig. Kun de dele, der bruges, hentes fra disken, så store filer (645 MB er prøvet) fylder lidt i hukommelsen.
2. Beskrivelsen af formatet bygger på projektejerens egne filer og står i filens kommentarer. Det, læseren ikke kender, giver en fejl eller en advarsel, aldrig et forkert billede uden besked.
3. Pakningen (zstd) læses med **fzstd 0.1.1** (MIT, ingen afhængigheder), låst til versionen og kun i admin-bundlen.
4. "Importér fra PSD eller Affinity": `mb_*`-lag bruges som i en PSD. Ellers er hver tegneflade et farvefoto. Navnet er farven, efterfulgt af siden, når dokumentet har flere sider. Er sidens navn ikke udfyldt, vælger administratoren siden. Fotoene sendes gennem feltet "Farvefotos", og designets plads bliver printområdet. Tegneflader uden foto (printfiler) springes over.
5. Kun lag under det placerede design tegnes. En creators logo i dokumentet kommer aldrig med på et grundprodukt.
6. "Mockup fra PSD eller Affinity": placerede dokumenter er designet, som smart objects i en PSD.

## Consequences
- Affinity kan ændre formatet. Så siger importen, at filen ikke kan læses, og en PSD-eksport virker stadig.
- Lageffekter, justeringer og blend modes tegnes ikke. Ingen af filerne har en blend mode på fotoet, så den er ikke prøvet; et ukendt felt på et lag nævnes i teksten efter importen.
- Kun RGB med 8 bit pr. kanal. Ældre `.afphoto` og `.afdesign` er ikke prøvet og er ikke valgt i feltet.

## Related
ADR-080, ADR-099.
