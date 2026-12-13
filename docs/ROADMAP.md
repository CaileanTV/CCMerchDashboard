# Roadmap

Overordnet plan. Hver fase er lille nok til én afgrænset Claude Code-prompt, og roadmappet må ændres løbende. Ændringer i rækkefølge eller scope noteres i [PROJECT-STATUS.md](PROJECT-STATUS.md).

**Fælles Definition of Done for alle faser:** `npm run lint` og relevante tests er grønne, security-tjeklisten ([SECURITY.md](SECURITY.md#tjekliste-pr-ændring)) er gennemgået, feature-dokumenter, PROJECT-STATUS og evt. DATABASE/DECISIONS/CHANGELOG er opdateret, ændringerne er committed i små commits og pushed, og CI er grøn.

Færdige faser er flyttet til [COMPLETED-PHASES.md](COMPLETED-PHASES.md) (2026-12-08), i rækkefølge efter fasenummer. Her står kun igangværende og kommende faser, åbne punkter fra færdige faser og de uprioriterede opgaver. Når en fase er færdig og udgivet, flyttes den til COMPLETED-PHASES.md på sin plads efter fasenummer.

## Overblik

| Status | Faser |
| --- | --- |
| Færdige | 1–77 (senest 2.14.1 med fase 77; fase 24 og 55 lukket af projektejeren 2026-12-08) i [COMPLETED-PHASES.md](COMPLETED-PHASES.md) |
| I gang | 78 (bygget; 2.15.0 venter på OK fra stg) og 79 (Prodigi: kun varianter med mockups, produktionssted, mockups rigtigt første gang) |
| Kommende | 80 (creatorernes adgang til grundprodukter, 2.16.1). Nye faser får næste ledige nummer (81) og skrives her under overblikket |

---

## Fase 78 – Hele Prodigis katalog som grundprodukter, med alle varianter (projektejerens ønske 2026-12-11)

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

## Fase 79 – Prodigi: kun varianter med mockups, produktionssted EU før GB, og rigtige mockups og designfelt ved første oprettelse (projektejerens ønske 2026-12-12)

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
- **79.7 stg (aldrig live).**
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

## Fase 80 – Creatorernes adgang til grundprodukter (projektejerens ønske 2026-12-13, version 2.16.1)

**Målet:** et aktivt grundprodukt kan være åbent for alle creatorer, skjult for alle eller kun åbent for udvalgte creatorer. Beslutningen står i ADR-142.

**Projektejerens valg:** når en creator mister adgang, spærres kun nye designs. Kladder, indsendelse og "Ændr design" på det, creatoren allerede har lavet, virker som i dag, og produkterne bliver i butikken.

**Trin:**
- **80.1 Data:** migration 64. Kolonnen `creator_access` (`all`, `none`, `chosen`; standard `all`) på grundprodukterne og tabellen `merchboard_designer_base_creators` (grundprodukt, creator). Ryddes med creatoren og ved afinstallation. ✅ (d59ea2ca)
- **80.2 Admin:** på grundproduktet vælges "Alle creatorer", "Ingen (skjult)" eller "Udvalgte creatorer" med en liste over creatorer. Listen over grundprodukter viser adgangen. ✅ (d59ea2ca)
- **80.3 Creatorer:** grundprodukter uden adgang vises ikke i kataloget. Nyt design, "Dupliker" og "Flyt design" til dem afvises. Et grundprodukt, creatoren allerede har designs på, bliver i listen, så kladderne kan redigeres. ✅ (d59ea2ca)
- **80.4 Tests, docs og udgivelse:** integrationstests i CI, Jest, ADR-142, DATABASE, feature-dokument, CHANGELOG, oversættelser, bump til 2.16.1 og testpakke. Tag først efter OK på stg og grøn CI. Bygget og bumpet ✅ (d59ea2ca, e63dfed3); stg-test og tag mangler.

---

## Åbne punkter fra færdige faser

- **Fase 20:** performancekravet (queries målt på realistisk datamængde) er åbent.
- **Fase 22:** næste trin er tjekket 2026-12-08 og lavet, bortset fra ét punkt. Creatoren kan ikke se sin egen standardmarkup: rapportens `pricing.default_markup_percent` i `GET /me` og teksten i Profile blev aldrig bygget. Profit pr. produkt, ordre og periode vises (ADR-050). Skal kun bygges, hvis projektejeren ønsker det.
- **Fase 25:** retention for alert-data med kundens frivillige brugernavn (fornavnet gemmes ikke siden migration 19); information til kunderne om, at brugernavnet kan vises i overlay, chat (Twitch, Kick og YouTube) og creatorens egne bots og webhooks; GDPR-forbeholdet for Google Fonts (ADR-067).
- **Fase 49.2:** Twitch-opsætningen i udviklerkonsollen (extension, allowlists, testkanal, EULA- og privatlivs-URL, hemmeligheden) er projektejerens opgave og ikke markeret færdig.

---

## Senere (uprioriteret)

Gennemgået mod koden 2026-12-08. Det, der allerede er lavet, er fjernet fra listen: manuelle udbetalinger med afregningsbilag (PDF) og CSV-eksport af genberegninger (fase 23–24, ADR-062–064), CVR-opslag til creatorens stamdata (fase 42) og virksomhedsoplysninger på bilagene (ADR-062 K09), alerts med webhooks og HMAC (fase 25), virksomhedens kampagner (fase 30), logo og temaer (fase 21) og Community Features punkt 1–3. Hver ny ekstern tjeneste kræver projektejerens godkendelse og en ADR; Dinero og Google Drive er fravalgt (ADR-016).

| Område | Hvad mangler |
| --- | --- |
| Udbetaling via betalingsudbyder | Udbetalinger laves i dag manuelt af en administrator. En integration med en betalingsudbyder er en ekstern tjeneste |
| Kampagner pr. creator | Tidsbegrænsede kampagner eller drops, som creatoren selv styrer. Virksomhedens egne kampagner findes |
| Support | Henvendelser fra creators til virksomheden i dashboardet |
| Rapporter | Admin-rapporter på tværs af creators med CSV-eksport. I dag findes salget pr. creator, ordrehistorikken og eksport af genberegninger |
| Security hardening | Generel rate limiting på `/me`-endpoints (kun enkelte har en grænse, fx produktønsker), GDPR-eksport og -sletning for resten af pluginets data (Twitch-gifting og Twitch-subscribers har dem, fase 43–44), styles uden `unsafe-inline` i CSP og et samlet security-review |
| Test | Playwright E2E mod Playground i CI |
| Teams | Flere brugere pr. creator |
| Brand-font | Self-hosted brand-font i dashboardet |
| Alerts: creatorens eget format | Projektejerens ønske 2026-10-23, ikke prioriteret: creatoren vælger selv, om chatbotten skriver én besked pr. ordrelinje eller én pr. ordre (i dag administratorens valg for alle), og kan gøre det samme med selve alerten i overlayet: én alert pr. ordre, fx "$UserName har købt merch", der skifter (cycler) mellem billederne af de købte varer. Kræver design af skabelon, varighed og billedskift, når det prioriteres |
| Community Features | Punkt 4 og 5 nedenfor |

### Community Features (MitCCMerch)

Projektejerens ønske 2026-11-09. En ny menu "Community Features" i creator-dashboardet (MitCCMerch) med funktioner, som Fourthwall tilbyder sine creators (Fourthwalls hjælpesider læst 2026-11-09). Hver funktion planlægges som sin egen fase med ADR, når den prioriteres. **Status 2026-12-08:** punkt 1–3 er bygget og udgivet (fase 43–47 og 48 i 2.0.0–2.2.0); de står med projektejerens valg i [COMPLETED-PHASES.md](COMPLETED-PHASES.md#community-features-mitccmerch-punkt-13-bygget). Tilbage er punkt 4 og 5, som ikke er prioriteret.

**Fælles regler (projektejerens):**
- **Gavekort tæller ikke som fortjeneste:** en gavekortkode, som en giveaway eller et gift udløser, fratrækkes creatorens fortjeneste, så den ikke tælles to gange.
- **Kører gennem CCMerch-chatbotten:** giveaways og gifts styres i chatten af CCMerch-chatbotten (ADR-066 for Twitch, og senere de andre platforme, chatbotten kender: YouTube og Kick).
  - Det kan ikke bruges med en creators separate chatbot.
  - Det virker også, selvom almindelige alert-beskeder i chatten er slået fra.

**4. Rabat til YouTube-medlemmer (eventuelt)**
- **Hos Fourthwall:** findes ikke. Ingen af Fourthwalls sider nævner YouTube-kanalmedlemskaber.
- **Hos os:**
  - Det skal undersøges, om YouTube Data API lader en kunde bevise sit medlemskab af creatorens kanal. API'et lister kun medlemmer for kanalens ejer, og adgangen kræver særlig godkendelse fra Google.
  - Kræver en ADR og projektejerens godkendelse af kundens login med Google.

**5. YouTube Product Shelf og andre platform-integrationer**
- **Hos Fourthwall:**
  - **YouTube Product Shelf:** kræver YouTube Partner Program, mindst 500 abonnenter og at kanalen ikke er "Made for Kids". Kanalens ejer forbinder selv og vælger butikken i YouTube Studio. Google godkender produkterne på 3–5 dage. Op til 30 produkter i butiksvalget og 60 tags pr. video. YouTube er ved at udfase hylden under videoer, og produkter kan ikke vises som element på en slutskærm.
  - **Andre integrationer:** TikTok Shop (kun US-sælgerkonto) og Instagram/Facebook Shop (Business-konto og Commerce Manager).
- **Hos os:**
  - YouTube Shopping forbinder en kanal med en godkendt butiksplatform via Google Merchant Center. WooCommerce kan forbindes gennem Googles egen udvidelse "Google for WooCommerce". Butikken er virksomhedens, så det skal afklares, hvordan en creators kanal kan vise netop creatorens produkter, og om Google tillader det.
  - Ekstern tjeneste: kræver ADR og projektejerens godkendelse, ligesom hver af de andre platforme.
