# Roadmap

Overordnet plan. Hver fase er lille nok til én afgrænset Claude Code-prompt, og roadmappet må ændres løbende. Ændringer i rækkefølge eller scope noteres i [PROJECT-STATUS.md](PROJECT-STATUS.md).

**Fælles Definition of Done for alle faser:** `npm run lint` og relevante tests er grønne, security-tjeklisten ([SECURITY.md](SECURITY.md#tjekliste-pr-ændring)) er gennemgået, feature-dokumenter, PROJECT-STATUS og evt. DATABASE/DECISIONS/CHANGELOG er opdateret, ændringerne er committed i små commits og pushed, og CI er grøn.

Færdige faser er flyttet til [COMPLETED-PHASES.md](COMPLETED-PHASES.md) (2026-12-08), i rækkefølge efter fasenummer. Her står kun igangværende og kommende faser, åbne punkter fra færdige faser og de uprioriterede opgaver. Når en fase er færdig og udgivet, flyttes den til COMPLETED-PHASES.md på sin plads efter fasenummer.

## Overblik

| Status | Faser |
| --- | --- |
| Færdige | 1–80 (senest 2.16.2 med fase 80; fase 24 og 55 lukket af projektejeren 2026-12-08) i [COMPLETED-PHASES.md](COMPLETED-PHASES.md) |
| I gang | 81 (et tredje valg på grundprodukter, 2.17.0; bygget, venter på OK fra stg), 82 (Printify-billeder pr. model, 2.18.0; bygget, venter på OK fra stg), 83 (ét design på tværs af former og Printifys skabeloner; bygget, men 2.19.0 tagges ikke, se fase 84), 84 (design og tjek pr. telefonmodel med egne figurer, 2.20.0; bygget, venter på OK fra stg) |
| Kommende | 85 (Podbase som kilde til grundprodukter, 2.21.0; planlagt, kode først når projektejeren har godkendt planen). Nye faser får næste ledige nummer (86) og skrives her under overblikket |

---

## Fase 85 – Podbase som kilde til grundprodukter (projektejerens ønske 2026-12-22, version 2.21.0)

**Status:** planen er godkendt af projektejeren 2026-12-22 med én ændring: al mockup- og figurfunktionalitet bygges på forhånd ud fra Podbases filer og følger med plugin'et ("Podbase-pakken", 85.4–85.5), i stedet for at admin vælger PSD'er pr. model. Beslutningerne står i ADR-147–149. Bygget 2026-12-22 (85.1–85.7) og bumpet til 2.21.0. Venter på OK fra stg og grøn CI før tag.

**Målet:** Podbase (print on demand i Litauen) bliver en ny kilde til grundprodukter på linje med Printify, Gelato og Prodigi. I første omgang er det telefoncovers. De bygger på fase 84's modelsider, figurer og skabeloner (ADR-146), så vi laver ikke et nyt maskineri. "Se det færdige produkt" og produktbillederne kommer fra Podbases egne scener. Vi tegner aldrig selv mockups. Creators og kunder ser aldrig navnet Podbase: det står kun i wp-admin.

**Grundlag (prøven P0 2026-12-22, lavet af en anden session med projektejerens ja):**
- Podbases API har kun ordrer og et tyndt katalog: `GET /catalog` giver produkter med varianter (`PBV-…`, modelnavn, `inStock`), uden printområder, priser eller billeder. Højst 100 kald i minuttet.
- Printmålene står i et offentligt regneark (481 varianter). Tough, MagSafe, Magnetic og Snap er altid 2000×3400 px "Full file area" og trykkes rundt om kanten. Clear og MagSafe Clear har et format pr. model ved 300 dpi og er "Cut-out".
- Layout-PSD'en til Tough/Snap har én gruppe pr. model (185) med den sikre zone, kameraerne og områderne uden tryk som vektorstier. 175 af 185 kom rent ud. Clear-layoutet (41 modeller) har printfladen som et rasterlag, der skal spores.
- Scenerne til Tough (`…_TOUGH_FS.psd`, `…_TOUGH_EX.psd`) har et smart object med "design" i navnet og passer til Dashboardets PSD-scener. Clear har tre lag (base, mask, front) set lige forfra.
- Tough-filen siger 300 ppi, men målt mod Clear svarer den til cirka 500 dpi (101,6×172,7 mm inklusive kanten). Det er ikke bekræftet af Podbase.
- Testdata: regnearket som CSV og kasserne fra layout-PSD'en (`printmaal-2026-12-22.csv` og `tough-snap-figurer-2026-12-22.json`) kopieres ind i `tests/Fixtures/podbase/`.

**Afgrænsning:**
- Kun telefoncovers i 2.21.0: Tough, MagSafe Tough, Magnetic Tough, Snap, Clear og MagSafe Clear. De andre produkter (krus, plakater, AirPods, MacBook, iPad, skriveunderlag) vises i admin som "Kommer senere" og kan ikke importeres.
- Ingen ordrer: Dashboardet sender intet til Podbase. Ordren viser printfilen og `PBV-…` i wp-admin, og produktionen er manuel som hos Prodigi. Lumise-addon'et (ccmerch-udbydere 1.15.0) sender ordrer i en senere, separat opgave og læser samme nøgle.
- Ingen kald til Google: hverken pluginet eller AI-agenten henter regnearket eller filerne fra Drive-mappen (ADR-016). Projektejeren henter dem og lægger dem i en mappe uden for repoet, og et script i repoet bearbejder dem (se ADR-148).
- Ingen konto eller nøgle i denne fase. Alt testes med faste svar. Første rigtige kald sker på stg, når projektejeren har en nøgle.

### Trin

- **85.1 Konto og indstillinger:** ✅ dbc6cf08
  - `PodbaseApi`, `PodbaseAccount` og `PodbaseException` efter Prodigi-mønstret;
  - nøglen i optionen `merchboard_designer_podbase_key`, krypteret med ChatCipher i konteksten `designer-podbase`, uden autoload, og auditeret kun som "sat" eller "fjernet". Det er det format, Lumise-addon'et læser;
  - kun kaldet `GET https://open-api.podbase.com/catalog` med headeren `x-api-key`. Ved 429 stopper kaldet med beskeden "Podbase har for travlt, prøv igen om et minut", og intet prøves igen automatisk;
  - "Test forbindelsen" = `GET /catalog`;
  - afbryderen `podbase_enabled` (fra som standard) og indstillingen `podbase_full_dpi` (dpi for "Full file area", standard 500).
- **85.2 Printmål:** ✅ 0c19fc99
  - `bin/podbase-specs.mjs` laver `src/Modules/ProductDesigner/Providers/podbase-specs.json` ud fra en CSV-eksport af regnearket: pr. variant-id produkt, model, SKU, px og type (`full` eller `cutout`). Den genererede fil committes;
  - `PodbaseSpecs` læser filen og en nyere version, som admin har lagt op;
  - "Opdatér printmål" i wp-admin: admin uploader en ny CSV-eksport (højst 1 MB, kun CSV, kolonnerne tjekkes). Pluginet henter den ikke selv;
  - varianter uden printmål eller uden variant-id (fx iPhone 18 Pro i dag) bruges ikke og listes i admin;
  - mm regnes ud fra px: "Full file area" ved `podbase_full_dpi`, "Cut-out" ved 300 dpi.
- **85.3 Katalog og import:** ✅ 5813b0c9 (afvigelse: modeller, der er væk, slås fra med knappen "Tjek mod Podbase" på grundproduktet; nye modeller kræver en ny import, og lagerstatus vises ikke endnu)
  - `PodbaseCatalog::search()` og `choice()` som de andre kilder: `GET /catalog` caches i 1 time;
  - ét grundprodukt pr. Podbase-produkt, og modellerne er størrelser. Telefoncovers bliver en modelside (ADR-146 punkt 1 og 9) med et format pr. model ud fra printmålene;
  - titlen foreslås uden udbyderens navn, og admin kan rette den;
  - wrap: Tough, MagSafe, Magnetic og Snap får `model_wrap = true`, Clear `false`;
  - grundproduktet får et hvidt ark pr. side, som Prodigi (ADR-084 punkt 4), indtil der er en scene;
  - **ny import:** modeller, der er væk fra kataloget, slås fra (de skjules i butikken og slettes aldrig, som når Prodigis varianter slås fra). Nye modeller kommer til med "Mangler figur". `inStock = false` vises i admin, men slår intet fra.
- **85.4 Podbase-pakken: figurer (`template`):** ✅ 1cad318c (afvigelser: maskerne spores, når pakken laves, ikke ved importen (importen sporer kun masker, der mangler); Clears sikre zone er en afstand i mm ud fra `Print area`, ikke en sti; udskæringer spores uden tilpasning til et afrundet rektangel, så hjørnerne ikke skæres af; MagSafe-ringen på Clear MagSafe ignoreres; "Name / Logo"-feltet ignoreres. Pakken har 241 figurer til 317 varianter. Uden figur: Tough iPhone 17, 17e, SE (2022), Z Flip 7, Xiaomi 17/17 Ultra/17T/14T Pro, OnePlus 8; Clear iPhone 17e og 16e; Clear MagSafe iPhone 17-serien)
  - projektejeren henter Podbases filer fra Drive-mappen og lægger dem i `CCMerch-Elementor\podbase\filer\` (uden for repoet; filerne committes aldrig);
  - `bin/podbase-pack.mjs` læser layout-PSD'erne med `ag-psd` (samme læsekode som admins PSD-import) og skriver `src/Modules/ProductDesigner/Providers/podbase-shapes.json`, som committes og følger med plugin'et. Filen nævner ikke udbyderen udadtil (den ligger kun i plugin'ets kode);
  - **Tough/Snap:** grupperne matches med printmålenes modeller på navn (store og små bogstaver og mellemrum er ligegyldige; stavefejlene "Save area", "CAmera", "Cameera" og "Sasmung" godtages). Vektorstierne laves om fra Bézier til polygoner:
    - `Safe area for text and details` → den sikre zone som sti (`safe_path`, se ADR-148);
    - `Camera` (lag eller gruppe, fx "Ellipse 1") → huller;
    - `Non printable area` med `Screen` og `Gap` (Flip og Fold) → ekstra huller;
    - omridset er hele printfladen (Full file area med wrap).
  - **Rasterlag** (kameraet på Galaxy S24, S24 Plus, S24 Fe og S24 Ultra, og Clears `Bleed area`): scriptet gemmer lagets alfa som en lille maske i JSON-filen, og importen sporer den med `ShapeTracer` efter fase 84's regler for runde kameraøer;
  - **Clear:** `Bleed area` spores til omrids og kamerahak. `Print area` (40 px inden for) bliver den sikre zone som sti. `Info`-teksten kontrollerer mm mod printmålene;
  - scriptet skriver en rapport: hvor mange modeller der blev læst, skal spores eller mangler, og hvilke grupper der ikke passede til en model;
  - importen giver hver model sin figur fra pakken som `template`, ikke godkendt. "Godkend alle" fra fase 84 bruges. En `manual` eller godkendt figur overskrives aldrig;
  - modeller uden figur (Z Flip 3, Z Flip 4, A34, Z Flip 7, iPhone 17, Xiaomi 17T og nye modeller, som pakken ikke kender) får `plain` og "Mangler figur" (ADR-146, projektejerens svar 1). Admin kan tegne dem i editoren. En ny pakke (ny plugin-version) giver de nye modeller figurer ved næste import.
- **85.5 Podbase-pakken: scener pr. model:** ✅ 9bea2d35 (afvigelser: scenerne er 1200 px (projektejerens valg 2026-12-22), ikke 2000; Clears trykflade er en firkant tilpasset maskens kanter, så vinklede scener følger perspektivet; Tough-scener lånes også af Magnetic Tough, ikke kun MagSafe Tough (projektejerens valg for MagSafe), og en model med egen scene får aldrig en lånt; effekter (bevel, Levels) tabes og nævnes i rapporten; en model uden scene slås fra som en model, Podbase ikke har; kun modellens forside-scene bliver variationens billede, alle scener vises i "Se det færdige produkt". Pakken: 329 scener i 18 ZIP'er, i alt 305 MB, så de lægges aldrig i plugin'et. Med scene: Tough 118 af 160 modeller (MagSafe Tough låner til sine 26), Snap 14 af 69, Clear 19 af 44, Clear MagSafe 9 af 22. Podbase mangler filer til bl.a. Tough iPhone 15, 15 Pro og 13)
  - en modelside får scener pr. model (`model_scenes`, se ADR-149);
  - samme script bearbejder Podbases scener (`<Model>_TOUGH_FS/EX.psd`, `… scene1–3.psd`) med den eksisterende PSD-scene-kode og laver pr. model scene og atlas (højst 2000 px). Clears `-base`, `-mask` og `-front` PNG'er bliver en scene i samme format: baggrund, designet i maskens kasse og highlight over;
  - PSD-scene-koden udvides med det, Podbases scener kræver, prøvet mod de rigtige filer: smart object `@design`, laget "Color Fill 1" som maske over designet og effektlagene i multiply og screen. Grupperne "phone color" (GOLD, WHITE, PURPLE) giver ikke farvevalg: scriptet bruger den farve, der er synlig i filen;
  - Podbases flade `scn1–3`-PNG'er til Tough bruges ikke (de er overlag uden maske);
  - **hvor scenerne ligger:** scenerne fylder for meget til plugin-ZIP'en (i dag ca. 3–4 MB; én scene er flere MB). Scriptet laver derfor en **scenepakke** som en eller flere ZIP-filer på højst 20 MB med neutrale navne. Admin uploader dem én gang på grundproduktet, og importen fordeler scenerne på modellerne ud fra variant-id. Måler scriptet, at alle scener tilsammen er små nok (højst 10 MB), lægges de i plugin'et i stedet;
  - en model, pakken ikke har en scene til, sælges ikke og vises som "Mangler scene" (projektejerens spørgsmål 3);
  - "Se det færdige produkt" i designeren viser den valgte models scene (fase 83.3's valg "Model"). Efter indsendelse tegner creatorens browser en mockup pr. model med scene, og butikken viser dem som billeder pr. model (som fase 82.4).
- **85.6 Print og ordrer:** ✅ 80584f4a (afvigelser: alle Podbase-filer skaleres til variantens px, også Tough/Snap (2000 × 3400); masken laves i `PodbasePrint` efter `PrintFileCrop` og ud fra den godkendte figur, med hullerne gennemsigtige; en Clear-model uden godkendt figur sælges ikke, fordi pakkens figurer er skabeloner; projektejerens ønske: et valgfrit fast logo i feltet "Name / Logo", slået fra som standard, 177 px over modellens omrids (uden figur 475 px over filens bund), højst 437 × 146 px. Behandlingen sker, når printfilen hentes)
  - Tough/Snap: printfilen er ét billede af hele siden (ADR-146 punkt 7), og hver ordrelinje får sin models ramme. Wrap: kanten trykkes med;
  - **Cut-out (Clear):** ordrelinjens printfil gøres gennemsigtig uden for modellens omrids (en ny maske i `PrintFileCrop`), i modellens præcise px fra printmålene og 300 dpi;
  - ordrelinjen viser `PBV-…` og SKU i wp-admin (aldrig for creatoren eller kunden).
- **85.7 Tests, docs og udgivelse:** ✅ b6fb7cf2 + e2412f11 + bump (review: 1 fund rettet, butikkens variationer følger figurerne på Clear)
  - unit-tests (PHP) med faste svar: `GET /catalog`, 401, 429, printmål fra CSV-fixturen, import med modelside, wrap og cut-out, slåede fra modeller ved ny import, sporing af en rastermaske og cut-out-masken;
  - Jest: scriptets læsning af vektorstier, navne og stavefejl ud fra små PSD'er, som testen selv skriver med `ag-psd`, kontrolleret mod kasserne i figur-fixturen, og Clear-lagene som scene;
  - kørsel af scriptet på de rigtige filer: rapporten og et udvalg af figurer tegnet over Podbases layout-PNG'er, så projektejeren kan se dem;
  - integration (kun CI) af importen;
  - ADR-147–149, feature-dokument, ADMIN, CHANGELOG, PROJECT-STATUS og oversættelser;
  - review, bump til 2.21.0 og testpakke til stg. Tag først efter OK på stg og grøn CI. Intet på produktion uden projektejerens ja.

### Spørgsmål til projektejeren

Planen er godkendt 2026-12-22. Uden andet svar bruges forslagene i punkt 2–5.

1. **Første produkter og filer:** Tough, MagSafe Tough, Snap, Clear og MagSafe Clear. Figurerne laves for alle modeller i layout-filerne. Scener laves for de modeller, hvis scenefiler projektejeren henter; forslaget er de 20 mest solgte (iPhone 13–17 og Galaxy S23–S25). Scriptet kan først køre på rigtige filer, når de ligger i `CCMerch-Elementor\podbase\filer\`.
2. **dpi for Tough/Snap:** 500 dpi som indstilling, indtil Podbase svarer.
3. **Modeller uden scene** sælges ikke og vises som "Mangler scene".
4. **Clear uden godkendt figur** sælges ikke, fordi printfilen skal klippes efter det præcise omrids. Tough/Snap uden figur sælges med `plain` som i fase 84.
5. **Printmål uden Google:** admin uploader en ny CSV, og pluginet kalder aldrig Google (ADR-016).
6. **Licens:** Podbase har ikke svaret på, om deres scener må bruges på vores egen butik. Projektejeren afgør før produktion, om 2.21.0 må komme ud før svaret.

## Fase 84 – Design og tjek pr. telefonmodel med egne figurer ✅ (projektejerens ønske 2026-12-22, version 2.20.0, tagget på 1b82cb42)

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
- **83.4 Tests, docs og udgivelse:** tests, ADR-145, docs, oversættelser, review, bump til 2.19.0 og testpakke. Bygget og reviewet (4 fund rettet før commit f9e0c40d), bumpet til 2.19.0, upload rettet i 4a4ace06. Projektejeren testede på stg 2026-12-22: skabelonerne har tekst, og kun 51 af 92 modeller har en. Beslutning: 2.19.0 tagges ikke; fase 84 tænker designet om pr. model og udgives som 2.20.0.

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
