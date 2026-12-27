# Roadmap

Overordnet plan. Hver fase er lille nok til én afgrænset Claude Code-prompt, og roadmappet må ændres løbende. Ændringer i rækkefølge eller scope noteres i [PROJECT-STATUS.md](PROJECT-STATUS.md).

**Fælles Definition of Done for alle faser:** `npm run lint` og relevante tests er grønne, security-tjeklisten ([SECURITY.md](SECURITY.md#tjekliste-pr-ændring)) er gennemgået, feature-dokumenter, PROJECT-STATUS og evt. DATABASE/DECISIONS/CHANGELOG er opdateret, ændringerne er committed i små commits og pushed, og CI er grøn.

Færdige faser er flyttet til [COMPLETED-PHASES.md](COMPLETED-PHASES.md) (2026-12-08), i rækkefølge efter fasenummer. Her står kun igangværende og kommende faser, åbne punkter fra færdige faser og de uprioriterede opgaver. Når en fase er færdig og udgivet, flyttes den til COMPLETED-PHASES.md på sin plads efter fasenummer.

## Overblik

| Status | Faser |
| --- | --- |
| Færdige | 1–84 (senest 2.20.0 med fase 81–84; fase 24 og 55 lukket af projektejeren 2026-12-08) i [COMPLETED-PHASES.md](COMPLETED-PHASES.md) |
| I gang | 86 (Printfuls telefoncovers pr. model med kant og sikker zone), 87 (kopiér designs mellem koblede covers), 88 (Printful-mockups vælges på grundproduktet) og 89 (Printful-billeder pr. telefonmodel), alle i 2.22.0 |
| Kommende | 90 (nyt visuelt udtryk som CCMerch.dk med lyst og mørkt tema), bygget og bumpet til 2.23.0 (2026-12-26); stg-testen fandt en fejl i menuen (rettet i 1f6a28ba). 91 (alertdesigneren og merch-reklamen som produktdesigneren) og 92 (tag en creator af hjemmesiden) er også bygget. Fase 90–92 udgives samlet som 3.0.0; 2.23.0 og 2.24.0 tagges ikke. Nye faser får næste ledige nummer (93). Næste beslutning får ADR-157 |

---

## Fase 86 – Printfuls telefoncovers pr. model med Printfuls egne skabeloner (projektejerens ønske 2026-12-23, version 2.22.0)

**Status:** bygget 2026-12-23 (ADR-150) i 4bad65bf, review-rettelser 5c20e6d8, bump til 2.22.0 i 973fa347. Venter på projektejerens test på stg.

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
- **86.6 Tests, docs og udgivelse:** ✅ tests, ADR-150, docs, oversættelser, review og bump til 2.22.0 (973fa347); testpakke. Tag først efter OK på stg og grøn CI.

## Fase 87 – Kopiér designs mellem koblede covers (projektejerens ønske 2026-12-23, version 2.22.0)

**Status:** bygget 2026-12-23 (ADR-151). Venter på projektejerens test på stg sammen med fase 86.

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

## Fase 88 – Printful-mockups vælges på grundproduktet (projektejerens ønske 2026-12-23, version 2.22.0)

**Status:** bygget 2026-12-23 (ADR-152). Venter på projektejerens test på stg sammen med fase 86 og 87.

**Baggrund (stg-test af 2.22.0):** billederne af Tough Case for Samsung fejlede, fordi hver model har sine egne id'er for de samme mockups. Projektejerens ønsker: "flyttet mockup på printful produkter ind på produktet, så vi henter præcis hvilke mockups vi kan lave for det specifikke produkt" og "automatisk at vælge det rigtige ID kun ud fra navnet".

**Trin:**
- ✅ **88.1 Id ud fra navnet:** hver valgt mockup sendes som den stil med samme placering, kategori og vinkel, som opgavens varianter har (billeder af det blanke produkt, designs' mockups og "Se det færdige produkt"). Stile uden begrænsning bruges kun af modeller uden egne (d71be180, a3364663).
- ✅ **88.2 Valg på grundproduktet:** sektionen "Mockups" læser Printfuls mockups for produktet (gemt et døgn) og viser hvert navn én gang med "på X af Y størrelser". Admin krydser af og gemmer når som helst; rækkefølgen sættes under. Importformularen viser ikke længere listen; importen starter med standardvalget.
- ✅ **88.3 Tests og docs:** unit-tests på Printfuls rigtige opbygning, ADR-152, ADMIN, CHANGELOG og oversættelser.

## Fase 89 – Printful-billeder pr. telefonmodel (projektejerens ønske 2026-12-24, version 2.22.0)

**Status:** bygget 2026-12-24 (ADR-153). Venter på projektejerens test på stg sammen med fase 86–88.

**Baggrund (stg-test af 2.22.0):** "det ligner lidt at den på covers kun laver mockup til en "størrelse" og ikke til samtlige forskellige varianter". Mockups af et Printful-cover blev kun lavet af den første valgte model (ADR-150), og billederne af det blanke produkt af én variant pr. farve. Projektejerens valg: "Som Printify" (ADR-144) og "Med i 2.22.0".

**Trin:**
- ✅ **89.1 Butikken:** et design på et Printful-cover får en ekstra opgave pr. valgt model ud over den første. Den viser modellens variant af hver farve med printfilen i modellens ramme og hovedmockuppen (den første i rækkefølgen) med modellens egen stil-id. Billedet bliver modellens variationers billede; produktbillede og galleri er uændrede. Højst 3 opgaver ad gangen, og først når farvernes billeder er lavet. En model, Printful afviser, får farvens billede som før.
- ✅ **89.2 Kataloget:** jobbet `PrintfulModelPhotos` laver et blankt billede af hver model og farve, én model ad gangen, og creatorens katalog får "Se en model". Det startes, når importen er færdig, når hovedmockuppen eller varianterne ændres, og med "Hent billederne fra udbyderen". Admin ser "Katalogbilleder pr. model: X af Y modeller" under "Mockups".
- ✅ **89.3 Tests og docs:** unit-tests, ADR-153, API, featuredokument, ADMIN, CHANGELOG og oversættelser.

## Fase 90 – Nyt visuelt udtryk som CCMerch.dk (projektejerens ønske 2026-12-26)

**Status:** godkendt af projektejeren 2026-12-26 ("Ja, godkendt – byg hele fase 90"), bygget 2026-12-26. Udgives som 2.23.0, fordi 2.22.0 stadig venter på stg-test. Projektejerens to krav ved godkendelsen: fortjenesten i designeren er inkl. moms (som i dag), og rabatkoden på Overblik er skjult, indtil man trykker på øjet.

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
- ✅ **90.8 Tests, docs og udgivelse** (bygget og bumpet til 2.23.0; stg-testen 2026-12-26 fandt, at menugrupperne Alerts og Community Features ikke kunne lukkes, rettet i 1f6a28ba. Udgives nu som 2.24.0 sammen med fase 91, og 2.23.0 tagges ikke):
  - Jest og PHPUnit for temaer, gamle værdier og FallbackStyles;
  - ADR-154, features, CHANGELOG og oversættelser;
  - review og testpakke. Tag først efter OK på stg og grøn CI.

---

## Fase 91 – Overlay-designerne som produktdesigneren (projektejerens ønske 2026-12-26, version 2.24.0)

**Status:** godkendt af projektejeren 2026-12-26 ("Ja, godkendt – byg hele fase 91 som 2.24.0"), bygget 2026-12-26. Udgives som 2.24.0 sammen med fase 90 og menu-rettelsen fra stg-testen af 2.23.0 (1f6a28ba), så 2.23.0 aldrig tagges.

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

---

## Fase 92 – Tag en creator af hjemmesiden ("ikke live") (projektejerens ønske 2026-12-27, version 3.0.0)

**Status:** godkendt af projektejeren 2026-12-27 ("Ja, godkendt – byg hele fase 92 som 3.0.0") og bygget samme dag. Udgives som 3.0.0 sammen med fase 90 og 91; 2.24.0 tagges ikke. Tag først efter OK på stg og grøn CI.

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
- **92.6 Tests, docs og udgivelse:** Jest, unit- og integrationstests, oversættelser, review og bump til 3.0.0 er lavet. Mangler grøn CI og testpakke på stg. Tag først efter OK på stg og grøn CI.

**Afgjort af projektejeren 2026-12-27:**
1. "Tag af hjemmesiden" afvises, til åbne giveaways, gifts og præmier er afsluttet, så ingen vinder står med en præmie, der ikke kan bruges.
2. 2.24.0 går op i 3.0.0 (fase 90–92) og tagges ikke for sig selv.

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
