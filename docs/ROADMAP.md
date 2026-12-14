# Roadmap

Overordnet plan. Hver fase er lille nok til én afgrænset Claude Code-prompt, og roadmappet må ændres løbende. Ændringer i rækkefølge eller scope noteres i [PROJECT-STATUS.md](PROJECT-STATUS.md).

**Fælles Definition of Done for alle faser:** `npm run lint` og relevante tests er grønne, security-tjeklisten ([SECURITY.md](SECURITY.md#tjekliste-pr-ændring)) er gennemgået, feature-dokumenter, PROJECT-STATUS og evt. DATABASE/DECISIONS/CHANGELOG er opdateret, ændringerne er committed i små commits og pushed, og CI er grøn.

Færdige faser er flyttet til [COMPLETED-PHASES.md](COMPLETED-PHASES.md) (2026-12-08), i rækkefølge efter fasenummer. Her står kun igangværende og kommende faser, åbne punkter fra færdige faser og de uprioriterede opgaver. Når en fase er færdig og udgivet, flyttes den til COMPLETED-PHASES.md på sin plads efter fasenummer.

## Overblik

| Status | Faser |
| --- | --- |
| Færdige | 1–79 (senest 2.16.0 med fase 78 og 79; fase 24 og 55 lukket af projektejeren 2026-12-08) i [COMPLETED-PHASES.md](COMPLETED-PHASES.md) |
| I gang | 80 (creatorernes adgang til grundprodukter, 2.16.1; bygget, venter på OK fra stg) |
| Kommende | Ingen. Nye faser får næste ledige nummer (81) og skrives her under overblikket |

---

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
