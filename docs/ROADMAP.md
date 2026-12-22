# Roadmap

Overordnet plan. Hver fase er lille nok til én afgrænset Claude Code-prompt, og roadmappet må ændres løbende. Ændringer i rækkefølge eller scope noteres i [PROJECT-STATUS.md](PROJECT-STATUS.md).

**Fælles Definition of Done for alle faser:** `npm run lint` og relevante tests er grønne, security-tjeklisten ([SECURITY.md](SECURITY.md#tjekliste-pr-ændring)) er gennemgået, feature-dokumenter, PROJECT-STATUS og evt. DATABASE/DECISIONS/CHANGELOG er opdateret, ændringerne er committed i små commits og pushed, og CI er grøn.

Færdige faser er flyttet til [COMPLETED-PHASES.md](COMPLETED-PHASES.md) (2026-12-08), i rækkefølge efter fasenummer. Her står kun igangværende og kommende faser, åbne punkter fra færdige faser og de uprioriterede opgaver. Når en fase er færdig og udgivet, flyttes den til COMPLETED-PHASES.md på sin plads efter fasenummer.

## Overblik

| Status | Faser |
| --- | --- |
| Færdige | 1–80 (senest 2.16.2 med fase 80; fase 24 og 55 lukket af projektejeren 2026-12-08) i [COMPLETED-PHASES.md](COMPLETED-PHASES.md) |
| I gang | 81 (et tredje valg på grundprodukter, 2.17.0; bygget, venter på OK fra stg), 82 (Printify-billeder pr. model, 2.18.0; bygget, venter på OK fra stg), 83 (ét design på tværs af former og Printifys skabeloner, 2.19.0; bygget, venter på OK fra stg) |
| Kommende | Ingen. Nye faser får næste ledige nummer (84) og skrives her under overblikket |

---

## Fase 83 – Ét design på tværs af former og Printifys skabeloner (projektejerens ønske 2026-12-22, version 2.19.0)

**Målet:** på produkter med flere former af printfelt (fx 92 telefonmodeller i 5 former) designer creatoren én gang, og systemet tilpasser til de andre former. Printifys skabeloner kan vises over printfeltet. Beslutningen står i ADR-145.

**Projektejerens valg:**
- tilpasningen "Fyld feltet";
- "Automatisk + kan rette": en form kan få sit eget design;
- skabeloner er valgfri: uden dem bruges de automatiske billeder som i dag, ellers et ZIP-link eller en ZIP-fil.

**Trin:**
- **83.1 Ét design på tværs af formerne:** formgrupper (`ShapeGroups`), linket `shape:<placering>`, fyld som standard, eget design pr. form. ✅ (f9e0c40d)
- **83.2 Skabeloner:** link eller upload på grundproduktet, matchning på navn og pixelmål, overlay i designeren. ✅ (f9e0c40d)
- **83.3 Se det færdige produkt pr. model:** `size` på preview og valget "Model". ✅ (f9e0c40d)
- **83.4 Tests, docs og udgivelse:** tests, ADR-145, docs, oversættelser, review, bump til 2.19.0 og testpakke. Tag først efter OK på stg og grøn CI. Bygget og reviewet (4 fund rettet før commit f9e0c40d), bumpet til 2.19.0; venter på OK fra stg.

## Fase 82 – Printify-billeder pr. model (projektejerens ønske 2026-12-22, version 2.18.0)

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
- **82.5 Tests, docs og udgivelse:** tests, ADR-144, docs, oversættelser, review, bump til 2.18.0 og testpakke. Tag først efter OK på stg og grøn CI. Bygget og reviewet (11 fund rettet før commit 15f6c2fd), bumpet til 2.18.0; venter på OK fra stg.

## Fase 81 – Et tredje valg på grundprodukter, fx skærmbeskyttelse (projektejerens ønske 2026-12-22, version 2.17.0)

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
- **81.5 Tests, docs og udgivelse:** tests, ADR-143, DATABASE, feature-dokument, API, CHANGELOG, oversættelser, review, bump til 2.17.0 og testpakke. Tag først efter OK på stg og grøn CI. Bygget, reviewet og bumpet ✅ (18d22498); højere tillæg venter 14 dage som grundpriser ✅ (bf0e9202, projektejerens valg); stg-test og tag mangler.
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
