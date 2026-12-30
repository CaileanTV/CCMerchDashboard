# Feature: Produktdesigner

## Purpose
Creators designer selv deres produkter i dashboardet, og en administrator godkender dem. Virksomheden skal så ikke lave design og produkter til alle creators ([ADR-080](../DECISIONS.md), ROADMAP fase 30).

## Current status
Planlagt (fase 30, version 1.5.0; plan godkendt 2026-10-28). 30.1 (ADR'er og plan) er gjort; intet er implementeret endnu.

## User-facing functionality
- **Designeren** ligger i creator-dashboardet, i sektionen Produkter → Designer:
  - venstre værktøjslinje: Produkt, Skabeloner, Kliparts, Upload, Tekst, Former, Lag;
  - fortryd/gentag, zoom og sider (fx Front, Back, ærme);
  - farve og størrelser.
  - Ét design gælder for alle de valgte farver.
- **Pris:** creatoren vælger sin fortjeneste i procent af grundprisen eller som et fast beløb og ser kundens pris med det samme (grundpris + fortjeneste, inkl. moms).
- **Indsendelse:** creatoren sender produktet til godkendelse. Indtil admin har godkendt, er det ikke i butikken. En ændring af et godkendt produkt venter også på godkendelse; imens sælges den godkendte version uændret.
- **Status:** creatoren ser sine produkter som kladde, venter, i butikken eller afvist med admins note. Fra trin 30.14 viser sektionen Produkter også kortet "Dine designs": i butikken (pris og link), venter på godkendelse (ny eller ændring, med prisen efter godkendelse), afvist (med admins note) og taget ud af butikken. Kladder står i Designer.
- **Notifikationer** (projektejerens ønske 2026-10-28). De hører til designeren og står ikke i fase 29's katalog:
  - Typerne defineres i ProductDesigner-modulet og registreres via et filter.
  - Til/fra, eksempel og testmail ligger på designerens admin-side (fanen Notifikationer), ikke på den generelle side Notifikationer.
  - Afsendelsen genbruger fase 29's motor: mailskabelonen, klokken, køen og creatorens e-mailvalg.
  - Typerne:
  - **admin:**
    - nyt designer-produkt til godkendelse;
    - ændring af et produkt til godkendelse;
    - mockups kunne ikke laves (Printful/Gelato);
    - et godkendt produkt kunne ikke lægges i butikken;
  - **creator:**
    - produktet er sendt til godkendelse (kvittering);
    - produktet er godkendt og i butikken;
    - ændringen er godkendt;
    - produktet eller ændringen er afvist (med admins note);
    - ny pris, fordi grundprisen er ændret;
    - produktet er taget ud af butikken (fx et grundprodukt udgår).
  - Notifikationerne udløses efter commit og har dedupe som de øvrige. De indeholder aldrig printfiler eller filer, kun produktnavn, status, pris og link til dashboardet eller admin-siden.

## Designeren i dashboardet (trin 30.8)
- Sektionen **Designer** vises kun, når designeren er slået til under Settings.
- "Design et nyt produkt" viser de aktive grundprodukter; et design starter som kladde med grundproduktets navn, første farve og alle størrelser.
- Værktøjer: **Produkt** (navn, farver, "Design pr. farve", syninger og størrelser; kundens pris står i én linje i højre kolonne; fortjenesten sættes i "Send til godkendelse", fase 90), **Tekst** (godkendte Google Fonts, tykkelse, kursiv, justering, farve), **Former** (rektangel, cirkel, trekant), **Kliparts**, **Upload** (egne billeder, PNG/JPG/WebP) og **Lag** (rækkefølge, skjul, lås, slet).
- Over lærredet: sider, forhåndsvisningsfarve, zoom, fortryd/gentag og "Gem kladde". Delete sletter det valgte element; Ctrl+Z/Ctrl+Y fortryder og gentager.
- Indsendelse: se nedenfor (trin 30.9).

## Katalog, produktside og "Mine designs" (fase 65, ADR-125, 2026-12-01)

Designer har to faner. "Mine designs" vises først, når creatoren har designs; ellers "Katalog".

**Katalog**
- Et kort pr. aktivt grundprodukt med billede, navn, "Fra"-pris (laveste grundpris, også en størrelses) og farveprikker.
- Billedet er admins eget katalogbillede eller det blanke produkt i standardfarven.

**Produktside**
- Et kort åbner en produktside med siderne i den valgte farve (en side, der kun hører til nogle farver, vises kun i dem), farvevalg, størrelser, priser (grundpris, størrelsernes priser og ekstra trykområder) og admins note.
- Først "Begynd at designe" opretter kladden, og editoren åbner i den valgte farve.

**Billederne af det blanke produkt laves på forhånd af admins browser**
- Admins browser tegner hver side i hver farve (1000 px) og kortets billede (480 px), som designeren tegner, også PSD-scener. Det sker:
  - når grundproduktets side åbnes efter en gemning;
  - med "Lav alle billeder igen";
  - for alle grundprodukter med "Lav de manglende billeder" på listen.
- Status står under "Billeder i kataloget" ("12 af 12 billeder er lavet").
- Et billede er knyttet til skabelonversionen. Efter en ny skabelon vises det gamle, til det nye er lavet.
- Creators henter kun de færdige billeder, og intet tegnes i deres browser. Mangler et billede, vises produktets navn.

**Udbydernes færdige billeder (projektejerens test på stg 2026-12-01)**
- For importerede grundprodukter bestiller serveren udbyderens mockups af det blanke produkt (tomt design) i alle farver. Fase 65 bestilte kun startfarven, men fra fase 70 bestilles alle farver, fordi fx vandflasken kun havde et rigtigt foto i Lime. Det gælder for:
  - Printful (de valgte mockup-stilarter, fx AOP på model): én mockup-opgave med første variant af hver farve;
  - Gelato (de valgte positioner, fx plakatens miljøbillede): ét skjult produkt med en variant pr. farve;
  - Prodigi (de valgte scener, fx musemåtten): kun startfarven, fordi Prodigis mockups ikke kan vælge farve;
  - Printify (de valgte kameraer): ét midlertidigt produkt med alle farverne.
- En farve med andre sider end startfarven springes over og beholder de tegnede billeder.
- Højst 6 billeder gemmes pr. farve. Når udbyderen er færdig, hentes 2 farver pr. trin, så et enkelt kald ikke tager for lang tid.
- Jobbet starter, når en import er færdig. Admin kan også starte det med "Hent billederne fra udbyderen" på grundproduktet og "Hent billederne til alle" på listen. Grundprodukter med billeder fra før fase 70 tæller som forældede og laves igen med "Hent billederne til alle". De gamle billeder vises, til de nye er klar.
- Status står under "Billeder fra udbyderen" som "X af Y farver har billeder".
- Det, der laves hos Prodigi og Printify, slettes bagefter, også ved en fejl. Ved en fejl vises årsagen, og de tegnede billeder bliver.
- Produktsiden viser farvens egne billeder fra udbyderen i stedet for de tegnede sider. En farve uden billeder viser de tegnede sider. Kortet viser startfarvens første billede efter admins eget katalogbillede.

**Katalogbillede**
- Admin kan uploade et eget billede under "Katalogbillede" på grundproduktet (PNG eller JPEG, højst 2000 px). Det vises på kortet og først på produktsiden.

**"Mine designs"**
- Hvert design er et kort med billede, navn, status og knapperne Rediger/Åbn, "Kopiér design" og slet.
- Et design med mockups viser hovedbilledet. En kladde viser et lille billede af sit produktbillede, som browseren tegner efter hver gemning og kun creatoren ser. Uden billede vises grundproduktets kortbillede.

## Indsendelse (trin 30.9)
- **"Send til godkendelse"** (siden 2.24.0 "Sæt pris og send til godkendelse") i designeren (fra fase 64 også under "Se som creator", hvor admin sender i creatorens navn) åbner en popup (ADR-098): farvernes rækkefølge, det primære produktbillede i shoppen, antallet af billeder og kundens højeste pris. Creatoren trykker "Send". Er fortjenesten 0, spørger popuppen først: "Vil du lægge produktet op uden fortjeneste?" ("Ja, send uden fortjeneste" eller "Tilbage og sæt fortjeneste").
- Designet gemmes, og browseren laver filerne: en printfil (transparent PNG) pr. side med mindst ét synligt element i sidens printstørrelse og et produktbillede (JPEG) pr. side og valgt farve. De sendes én ad gangen med fremdrift ("3 af 9 filer sendt").
- Serveren tjekker mål og plads og at filerne hører til den gemte kladde. Har vi ændret grundproduktet i mellemtiden, skal designet åbnes og sendes igen.
- Designet **venter** derefter og kan ikke ændres. Creatoren kan **trække det tilbage**; så bliver det en kladde igen med samme indhold.
- **Notifikationer (30.9):** kvittering til creatoren (mail og klokke) og "nyt designer-produkt"/"ændring af designer-produkt" til admin. Til/fra, eksempel og testmail: Merch Dashboard → Produktdesigner → Designs → Notifikationer.

## Godkendelse og butikken (trin 30.10)
- Admin godkender eller afviser under **Designs**. En afvisning kræver en note; creatoren får den (mail og klokke) og ser den over designeren, og designet er en kladde igen.
- Et godkendt design lægges i butikken i baggrunden: et variabelt produkt med farve × størrelse, mockups som billeder, kategori (creatorens, ellers grundproduktets), grundproduktets produkttags (ADR-100; tags sat i hånden bevares, og ændres grundproduktets tags, opdateres produkterne i butikken i baggrunden), grundproduktets vægt på produktet og alle varianter (fase 71, ADR-130; i butikkens vægtenhed, og ændres vægten, opdateres produkterne i butikken i baggrunden) og prisen ud fra grundprisen, når det lægges i butikken (fra 30.11). Første gang udgives det; creatoren får "godkendt og i butikken".
- Går det galt (fx butikken bruger priser ekskl. moms), står årsagen under Designs med **Prøv igen**, og admin får en mail. Intet i butikken ændres halvt: næste forsøg fortsætter, hvor det stoppede. Er et forsøg gået i stå i mere end 10 minutter, kan det også prøves igen. Et nyt produkt bliver først synligt i butikken, når prisen til afregningen er gemt (review 30.15).
- **Ændringer:** et produkt i butikken har **Lav en ændring** i designeren. Ændringen sendes som et nyt design; butikken viser den godkendte version, til ændringen er godkendt. Udgåede farver/størrelser skjules (varianterne slettes aldrig).
- **Printfiler:** på ordren under hver designer-linje (den solgte version) og i boksen "Produktdesigner" på produktet. Kun admin kan hente dem.
- Pluginet skriver prisen, varianterne og billederne på designer-produkter; ret dem ikke i WooCommerce, de overskrives ved næste godkendelse.

## Ny grundpris og pensionering (trin 30.11)
- **Prisstigninger varsles 14 dage før (fase 32, ADR-094):** hæves en pris på et grundprodukt, som creators designer på, gemmes hele det nye prissæt som en planlagt ændring 14 dage frem (option `merchboard_designer_price_schedule`). Creators får notifikationen "Kommende prisstigning", og designeren viser den kommende pris i grundproduktets notis. På datoen sættes priserne, og genberegningen nedenfor kører. Prisfald gælder med det samme.
- **Ny grundpris:** gem grundproduktet med den nye pris. Produkterne i butikken får den nye pris i baggrunden; creatorens procent eller beløb bevares, og creatoren får "ny pris" (før/efter). Ordrer lagt før beholder deres pris, og et salg afregnes efter den pris, butikken havde.
- En ny pris gør ikke ventende designs forældede; det gør kun en ændret skabelon, et ændret printområde eller en omdøbt eller fjernet farve eller størrelse (fra review 30.15). En ny farve eller størrelse gør ikke.
- **Pensionér** (på grundproduktet, med afkrydsning): dets produkter tages ud af butikken (de bliver kladder og bevares til ordrehistorikken), ventende designs afvises med en note, og creatorne får besked. Det kan ikke fortrydes; brug "Tilbage til kladde", hvis du kun vil stoppe nye designs.

## Admin functionality
- **Designs (trin 30.9):** Merch Dashboard → Produktdesigner → Designs viser de ventende designs (creator, produkt, version, grundprodukt, nyt/ændring, kundens pris), ældste først. Godkend og afvis kommer i 30.10. Fanen Notifikationer kræver også `merchboard_manage_settings`.
- **Grundprodukter:**
  - kilde: egen, Printful eller Gelato;
  - farver, størrelser og grundpris inkl. moms;
  - sider med mockup-skabelon og printområde i mm og dpi.
  - Skabelonen kan importeres fra en PSD med lagene `mb_background`, `mb_color`, `mb_shading`, `mb_highlight` og `mb_print_area`. AI-filer eksporteres først til PSD.
- **Kliparts og startdesigns**, som creatorne kan bruge.
- **Kliparts med farvedele (fase 56, ADR-121):** et klipart kan gælde udvalgte grundprodukter og have dele, creatoren farver med én farve eller en gradient (palet eller frie farver). Et låst klipart fylder printområdet fra top til bund, og creatoren flytter det kun til siderne. Et klipart med dele skaleres kun proportionalt og er altid helt dækkende. Lærred, printfil og mockups tegnes af samme kode fra atlasset.
- **Implementeret (trin 30.6):** Merch Dashboard → Produktdesigner → Grundprodukter med fanen Kliparts. Skabelonen udfyldes i formularen med PNG-lag og printområde.
- **Udskæring (fase 37, ADR-099):** hver side kan få laget "Udskæring", en PNG i skabelonens størrelse (fx en mask.png med snorene på en hoodie). Hvor den er uigennemsigtig, vises produktfotoet foran designet, på lærredet og i alle mockups, browseren tegner. Printfilen er uændret, og laget gør ingen ventende designs forældede.
- **PSD-import (trin 30.7):** "Importér fra PSD" pr. side. Sådan laves PSD'en (projektejeren):
  1. Ét dokument pr. side i skabelonens størrelse (fx 2000 × 2000 px), 8 bit pr. kanal (Billede → Tilstand → 8 bit/kanal). AI-filer eksporteres først til PSD.
  2. Lagene navngives præcis: `mb_background` (fotoet uden produktets farve), `mb_color` (produktets form som maske; farves i hver produktfarve), `mb_shading` (folder og skygger, ganges på), `mb_highlight` (lys, lægges ovenpå) og eventuelt `mb_cutout` (udskæring: hvor laget er uigennemsigtigt, ligger produktet foran designet, fx snore på en hoodie; ADR-099). Mindst `mb_background` eller `mb_color` skal findes. Lagene må gerne ligge i grupper.
  3. `mb_print_area`: et fyldt rektangel, hvor designet må stå.
  4. Vælg PSD'en i feltet, tjek forhåndsvisningen efter gem, og angiv printstørrelsen i mm og dpi (fx 300 × 400 mm ved 300 dpi). Printfilen bærer sidens dpi i filen (fra 2.1.0), så den åbner i sin rigtige størrelse; ældre printfiler får dpi'en, når de hentes (`PrintFileDpi`).
  - Lagenes opacitet bruges; blend modes og lageffekter gør ikke (designeren ganger skygge og lægger highlight ovenpå selv). Flad effekter ud i laget, hvis de skal med.
- **Affinity-import (3.2.0, ADR-163):** samme felt tager en `.af`-fil fra den nuværende Affinity.
  1. Lav en tegneflade pr. farve, navngivet efter farven, fx "Navy". Viser dokumentet flere sider, tilføjes siden: "Navy Forside", "Navy Bagside", "Navy Venstre side". Tegnefladerne må gerne ligge i grupper.
  2. På hver tegneflade ligger fotoet nederst og designet ovenpå som placeret dokument. Fotoet bliver farvens baggrund, og designets plads bliver printområdet. Designet selv og lag over det kommer ikke med.
  3. Skriv sidens navn, eller lad det være tomt, og vælg siden, når importen spørger. Importér hver side for sig fra samme fil.
  4. Kontrollér de små billeder og printområdet, angiv printstørrelsen, og gem.
  - Tegnefladerne må afvige op til 5 px i bredden og højden (eller 1 %, hvis det er mere) fra hinanden og fra en gemt skabelon. Fotoet centreres, og printområdet flyttes med. En tegneflade længere fra udelades med navn.
  - Lagfelterne (fx "Udskæring" med en hoodies snore) har samme grænse: filen tilpasses i browseren, når der gemmes. Målet er skabelonens størrelse, eller den nye baggrunds. Et lag længere fra afvises af serveren.
  - Alternativt virker `mb_*`-lagene som i en PSD; `mb_print_area` må være et almindeligt rektangel.
  - RGB med 8 bit pr. kanal. Lageffekter og justeringer tegnes ikke og nævnes efter importen.
- **Godkendelse:**
  - en kø med preview af mockups og printfiler og creatorens pris;
  - godkend eller afvis med note;
  - status for anvendelsen i WooCommerce med "Prøv igen".
- **Kampagner:** navn, periode, kuponkoder og "omfatter tilbudspriser". I en kampagne deles rabatter forholdsmæssigt med creatoren.
- **Printfiler** kan hentes på designer-produktet og på ordren (den solgte version).
- **Printful og Gelato:** API-nøgler (krypteret) og kill switch i Settings.

## Designeren i creator-dashboardet (2026-10-31)
- Siden hedder Produktdesigner i menuen og har ingen synlig overskrift.
- Editoren fylder hele bredden: en topbjælke med gem og send, værktøjer til venstre, produktet i midten og til højre valgt element, trådfarver, pris og fortjeneste og vejen fra design til butik. Canvasset følger den plads, det har, og ligger på hvid baggrund som det færdige produktbillede.
- Fortjenesten sættes i boksen "Pris og fortjeneste", der viser grundpris, ekstra områder, fortjeneste og kundens pris inkl. moms. Siden fase 90 (ADR-154) står den i dialogen "Send til godkendelse" sammen med "Pris pr. farve", og "Tilbage og sæt fortjeneste" sætter fokus i feltet der. Et tomt felt regnes som 0 kr. (testen på stg af 2.24.0). Under designet viser højre kolonne kun kundens pris; uden fortjeneste står der, at prisen er udregnet fra grundprisen.
- **Opbygning (fase 90):** ikonliste med værktøjerne (Lag er et værktøj for sig), en bar med Fortryd/Gentag, ⋯-menu, "Gem kladde", "Se det færdige produkt" og "Sæt pris og send til godkendelse", en værktøjslinje over lærredet for det valgte element og sider, farver og zoom under et prikket arbejdsbord. På telefon er værktøjerne en bundlinje, og panelet åbner som et ark. På store skærme lægger "Menu" sidemenuen hen over designeren, og designeren fylder skærmens højde uden at siden scroller. Kun værktøjspanelet og højre kolonne scroller for sig, og lærredet skaleres efter både bredde og højde (testen på stg af 2.24.0).
- Creatoren får at vide, at de færdige mockups oprettes automatisk, før vi kan godkende designet, og at vi giver svar, også hvis det ikke fremstår korrekt, eller der er andre fejl.
- Produktdesigneren har egne CSS-klasser (`merchboard-product-designer`). Den delte tidligere rodklasse med OBS-overlaydesigneren og blev klippet til en mørk 16:9-boks.

## Creatorens produkter (2026-10-31, eksperimentel)
- **Navn:** "Creator Grundprodukt - Tilføjelse" (" - " fra 2026-11-08, ADR-102; uden tilføjelse "Creator Grundprodukt"). Creatoren skriver kun tilføjelsen. Navnet følger creatorens navn, også i butikken, og to produkter kan ikke hedde det samme. Efter opdateringen sætter et engangsjob " - " ind i de eksisterende produkters navne, også i butikken.
- **Vægt (fase 71, ADR-130):** grundproduktet har feltet "Vægt (kg)". Tomt ved oprettelse foreslår vægtreglerne under Produktdesigner → Indstillinger en vægt (`ord|ord = kg`, første regel, hvor et ord står i starten af et ord i navnet, vinder; et ord på 4+ bogstaver rammer også sidst i et sammensat ord). Grundprodukter uden vægt får reglernes vægt én gang efter opdateringen og igen, når reglerne ændres. Listen viser "Ingen" ved et grundprodukt uden vægt.
- **Opdater produktnavne (fase 72, ADR-131):** når admin omdøber et grundprodukt, beholder dets designerprodukter det gamle navn. Knappen "Opdater produktnavne" på grundproduktet starter et baggrundsjob, som giver alle dets designerprodukter grundproduktets nuværende navn i kladder, ventende og godkendte versioner og i butikken. Det sker 20 produkter ad gangen, under produktets lås og kun gennem writeren på vagtens bevis. Creatorens navn og tilføjelse bliver. Jobbet genkender det gamle navn ud fra grundproduktets navne i audit-loggen (oprettet og ændret), det længste først. Så et gammelt navn med " - " deles det rigtige sted. Et navn uden et kendt grundproduktnavn (fx fra før navnereglen) og et nyt navn, som et andet produkt allerede har, bliver stående og logges. Klikket audit-logges (`designer_product_names_updated`). Legacy-produkter røres aldrig.
- **Fyld/Tilpas (ADR-102):** et valgt billede kan fylde hele printfladen (kanterne beskæres) eller tilpasses, så hele billedet er inden for printfladen. Billedet centreres og drejes lige.
- **Beskrivelse:** kommer fra grundproduktet og kan ikke ændres af creatoren.
- **Annullér ændring:** en ændring af et produkt i butikken kan annulleres. Listen viser "I butikken · ændring i gang".
- **Sæt i kladde:** tager et godkendt produkt ud af butikken, og det kan sættes tilbage uden ny godkendelse.
- **Slet:** kræver ordet SLET. Designet flyttes til "Slettede designs", hvor billedet kan ses. Også afviste designs og designs på udgåede grundprodukter kan slettes.
- **Slet permanent:** fjerner designet. Har det været i butikken, bliver versioner og filer til ordrerne, men creatoren ser det aldrig igen.
- **Varianter:** en farve eller størrelse med ét valg vises på produktet uden at være et valg, og 1 × 1 er et simpelt produkt.

## Sider pr. størrelse fra kataloger og cm (2026-11-02, eksperimentel)
`BaseProductService::plan_views()` tager nu sider pr. størrelse fra alle kilder. `PrintfulCatalog::choice_v2()` laver sider for alle grupper fra `size_groups()` med `sizes` og størrelserne i navnet, så nøglerne er forskellige. `PrintifyCatalog::shape_groups()` grupperer efter printfeltets form rundet til 2 %. `CatalogImport::create()` tager en side med, når dens placering og mindst én af dens størrelser er valgt, og `flat_view()` gemmer sidens størrelser. `PrintfulMockups` laver én opgave pr. gruppe (`all:<n>`, n er gruppens nummer i `size_groups()`) med varianter i gruppens størrelser; de valgte fotos kommer fra gruppen for den første valgte størrelse, og forhåndsvisningen bruger samme gruppe. `SizeUnits` skriver tommer som hele cm i størrelser, varianter, sidenavne og "(in)" i navnet; giver to størrelser samme navn, beholdes tommerne. Formularen sender `units`, så importen omregner som siden viste.

## Printfuls katalog som oversigt (2026-11-02, eksperimentel)
`PrintfulCatalog::browse()` giver en side af den cachede, europæiske liste med søgning, kategori med underkategorier og teknik. Listen gemmer nu produkternes tekniknøgler; en liste gemt af en tidligere version uden dem hentes igen. `category_labels()` sætter hele stien af overkategorier foran, fordi navne går igen på flere niveauer. Printfuls egne billeder er 300–600 px, så de vises direkte uden små kopier. Siderne deler `BaseProductsPage::pager()` med Printify.

## Printifys katalog (2026-11-01, eksperimentel)
Kun katalogkald med `GET` (ADR-087). Oversigten går over hele kataloget, som caches i 12 timer med id, navn, mærke og første billede, fordi svaret er 5,5 MB. Kategorierne er `PrintifyCatalog::GROUPS`: mønstre på produktnavnet, hvor det første, der passer, vinder (hættetrøjer og sweatshirts før T-shirts, fordi "Sweatshirt" indeholder "tshirt"). En producents produkter læses fra `/catalog/print_providers/{id}.json` og caches pr. producent; "Kun producenter i EU" er foreningsmængden for producenterne med EU-adresse. Printify giver én adresse pr. producent, og den er ikke altid der, hvor produkterne laves: WOYC har adresse i USA og laver telefoncovers i Italien. Siden 2.16.4 kan admin derfor under "Producenter, der laver produkterne i EU" vælge et EU-land for en producent (`PrintifyCatalog::PLACES`, `do=printify_place`, ejerens valg 2026-12-21). Landet bruges af EU-filteret, kortene og producentlisten i stedet for adressens land og by. "Brug Printifys adresse igen" fjerner valget. Siden 2.16.5 tager importen alle størrelser med (op til grundproduktets 1.000) med hele navnet på op til 60 tegn (`BaseProduct::size_name()`). Før blev kun de første 60 taget med, og navne blev skåret ved 20 tegn, så WOYC's Tough Cases (92 telefonmodeller × blank/mat) mistede de nyeste modeller, fx iPhone 18, og alle med "Screen Protector", som Printify har som egne modeller. Farver er stadig højst 60, fordi Printifys midlertidige produkter til billeder har alle farver som varianter. Hvert kort viser produktets producenter med land, dem i EU først. En side bruger højst 3 sekunder på producenter, den ikke kender; resten læses af baggrundsjobbet `merchboard_designer_printify_producers`, der lægger sig i kø igen, til alle er læst (85 producenter tog flere minutter fra stg). En produktliste gemt af en version uden billeder hentes igen. Små billeder laves af `PrintifyThumbnails` (`admin-post.php?action=merchboard_printify_thumb`, én nonce pr. side) og gemmes som `<md5>.jpg` i designerens mappe. Producenterne af et produkt vises med sted, dem i EU først. Referencen er `<produkt>-<producent>`. `PrintifyCatalog::choice()` giver `flat` og `printed`: importen springer rendering over, men siderne er ikke flade, så printfiler er gennemsigtige PNG'er, og mockups tegnes i browseren. Hver side er et hvidt ark på 1000 × 1000 px med et foreløbigt printfelt i arkets midte. Printmålet er det mindste blandt varianterne ved 300 dpi. Farver starter som `#ffffff`, og et foto med farvens navn erstatter koden, når det vælges. Vælges fotos på en gemt side, vises første foto til tegning af printfeltet, og et hvidt ark vises ikke længere, når siden har farvefotos.

## Printifys fotos via et midlertidigt produkt (ADR-122, 2.5.1)
Med en butik i `merchboard_designer_printify_shop` giver `PrintifyCatalog::choice()` sider uden `flat` og `printed`, så importen kører sine runder for at tegne, måle og hente fotos som hos Gelato. Det gælder kun, når produktet har én form af printfelt.

- `render( 'marker' )` opretter et produkt i den første farve med en markørfarve pr. side.
- `render( 'blank' )` opretter et produkt i alle farver med den gennemsigtige fil. Filerne er kvadratiske PNG'er på 1000 px, lavet med GD, og skaleres med `max(1, h/b)`, så de dækker feltet. Ens bytes giver samme upload-id hos Printify, så uploads gemmes og arkiveres ikke.
- Nøglen til en render er `<butik>:<produkt>`.
- `check()` læser produktets `images` og parrer dem på kameraets navn (`camera_label`, fx `front` eller `context-1`), som er det samme for begge produkter og i alle farver. Kamera-id'et i `/mockup/<produkt>/<variant>/<kamera>/…` er det kun på nogle produkter: Sky Water Bottle har et nyt id pr. farve (stg 2026-11-23). Fotos med en `position` kommer først, derefter resten, højst 16 navne. Et størrelsesskema (`size-chart`) springes over.
- Farvekoderne måles på fotoene (`measure_hex`).
- `CatalogCleanup::forget()` sletter produkterne, når importen er færdig, fejler eller startes forfra. Det, der ikke kan slettes, logges.

## Printify-billeder pr. model (fase 82, ADR-144, 2.18.0)
Til Printify-produkter, hvor størrelserne er forskellige ting, fx 92 telefonmodeller. Det slås til under "Billeder pr. model" på grundproduktet og er slået fra som standard.

- **Vinkler:** admin vælger op til 6 vinkler i prioriteret rækkefølge. En model får den første vinkel på listen, den har, ellers Printifys standardbillede. En værdi af det tredje valg (fx "Med") uden nogen af vinklerne får standardværdiens billede af samme model, aldrig Printifys standard, så emballagen ikke bliver hovedbillede. Listen viser de vinkler, der er set på produktets billeder.
- **Kataloget:** baggrundsjobbet `PrintifyModelPhotos` laver de blanke billeder pr. model med midlertidige produkter på højst 90 varianter. Det henter 8 billeder ad gangen og sletter produktet og uploadsene bagefter. Det startes, når importen er færdig, når indstillingen ændres, og når varianterne ændres. Slås det fra, slettes billederne. Admin ser "Katalogbilleder pr. model: X af Y modeller". Produktsiden i creatorens katalog får valget "Se en model".
- **Butikken:** når farvernes mockups er klar, laver `PrintifyMockups` i samme opgave et trin `models` med de valgte farver × størrelser × værdier. Hver variation får sin models billede (`size_images`). Produktbillede og galleri er uændrede. Fejler trinnet, er versionens mockups stadig klar, og variationerne viser farvens billede.
- Billederne pr. model klippes ikke fri og har Printifys hvide baggrund.

## Rundt print og Printifys mockups (ADR-122, statusnote 2026-11-23)
- **Rundt print:** `CatalogImport::finish()` giver en Printify-side et ark (`ImageProbe::sheet`) med hele printfeltet, når `ImageProbe::print_size()` ville skære printfeltet ned til det, fotoet viser. Fotoene, der kun blev hentet for farvekoderne, slettes.
- **Visninger:** `collect()` gemmer et lille billede pr. kameranavn i første farve (`printify_thumbs`, asset-id pr. navn). Admins valg ligger i `printify_photos` (`null` = alle) og sættes med `BaseProductService::set_printify_photos()`.
- **`PrintifyMockups`** (hook `merchboard_designer_printify`, opgave `all` i `ProviderTaskRepository`):
  - opretter produktet med `print_areas` pr. farvedesign (ADR-096) og printfiler uploadet med `url`;
  - henter fotos via `PrintifyCatalog::photos()`, to farver pr. runde;
  - sidens visning er `slots[side]`;
  - til sidst `PrintifyCatalog::forget()` og `archive_upload()`.

## Hjælpelinjer og forhåndsvisning fra Printify (ADR-122, statusnote 2026-11-24)
- **Målingen:**
  - `PrintifyCatalog::render_kinds` giver `stripes` efter markøren: et produkt i første farve med `ImageProbe::stripes()` (12 farver med 30° hue imellem) i hvert printfelts form og skala 1;
  - `CatalogImport` sorterer fotoene i gruppen `stripes`. Runden `guides` (efter `download`) måler for hver rund side (`wrapped()`) og hver kameranavn i `GUIDE_VIEWS` midten med `ImageProbe::stripe_centre()` mod det tomme foto. Midten er produktets akse, interpoleret mellem stribekanterne.
- **Data:**
  - `BaseView::$guides` er en liste af `{x, label, figure}`; `figure` er visningens lille foto fra `printify_thumbs`, så importen laver de små billeder før siderne gemmes;
  - creators må hente figurerne via `BaseProduct::guide_figures()`;
  - `view_data` oversætter kendte navne (`MeDesignerController::view_name`).
- **Designeren:** `guides.ts` lægger linjerne midt mellem visningerne, også hen over arkets ender. `DesignerEditor` tegner dem i `__area` og figurerne i `__views` (`GuideViews.tsx`).
- **Stregtegninger (trin 57.19):**
  - Runden `guides` kalder `ImageProbe::drawing(tomt foto, stribefoto)` for hver målt visning. Tegningen er grå på gennemsigtig baggrund og `DRAWING_HEIGHT` (176) px høj. Den gemmes i `data['drawings']` og bliver aktiver i `printify_drawings` efter gem. Rammen og sømmen gemmes i `data['seen']`.
  - `guides` er nu `{x, label, figure, box, seam}`. `box` er printet på tegningen og `seam` arkets start, begge som andele. Ældre sider får `null`.
  - `MeDesignerController::guide_figures()` foretrækker tegningen frem for fotoet.
  - `guideFigures()` placerer figurerne: visningen med `seam` ved 0 og 1, med sømmen på kanten og rammen delt. `GuideViews` sætter højden efter pladsen under feltet (24–88 px).
  - `ImageProbe::sheet(…, room)` lader 200 px stå fri under et ark med linjer.
- **Forhåndsvisning:** `PrintifyMockups::can_preview/start_preview/preview/clean_preview` (job `merchboard_designer_printify_preview`, transient `merchboard_printify_preview_<version>`).

## Butiksbilleder uden baggrund fra Printify (trin 57.21, ADR-122, statusnote 2026-11-24)
- **Hvorfor serveren skærer selv:** Printifys mockups er JPEG'er på hvid baggrund. Hentes de som `.png`, er de stadig helt uigennemsigtige (afprøvning 5).
- **Hvordan der skæres:** `ImageProbe::cutout(foto, samme visning i en anden farve)` bruger reglen fra `removeBackground()` i browseren:
  - baggrunden er medianen af kanten;
  - en pixel er baggrund, hvis den ligger højst 40 fra den;
  - der fyldes fra kanten med 4 naboer, og kanten blødes op til alfa 160;
  - mindst 4 % af billedet skal blive tilbage;
  - kun `studio()`-fotos skæres.

  En pixel fjernes kun, hvis den også er baggrund i den anden farve.
- **I mockup-jobbet:** `PrintifyMockups::store()` gemmer hvert fotos kameranavn i opgavens `shots`.
  - Runden efter den sidste farve skærer `cut()` dem ét ad gangen, så længe der er tid. Efter 15 s går resten videre til næste runde.
  - Tælleren `cut` gemmes, før et foto skæres. Først når alle fotos er skåret, er opgaven færdig.
  - Fejler Printify i en udskæringsrunde (ikke 429), springes kun referencerne over.
  - `cut_one()` sammenligner med den farve, der ligger længst væk (mindst 100 i RGB-afstand), og hvis foto findes: en gemt farve eller en reference.
  - En lys farve (højst 80 fra hvid eller fra fotoets baggrund, eller ukendt) skæres aldrig alene. `cutout( …, $require )` afviser også en reference, der ikke kan bruges.
  - Har en lys farve ingen valgt farve langt væk, får det midlertidige produkt grundproduktets fjerneste farve som ekstra variant (`refs`). Den bruges kun til sammenligning, og dens fotos gemmes aldrig.
  - Mislykkes en udskæring, bevares fotoet. En 429 venter på `Retry-After` og prøver det samme foto igen.
  - `cutout()` springer fotos over 2048 × 2048 pixels over, og ligeså fotos, der ville kræve mere hukommelse, end PHP har tilbage (cirka 24 byte pr. pixel).
- **Hovedbilledet blandt leverandørens fotos (trin 57.22):**
  - **Hvornår:** `DesignerEditor` giver `SubmitDialog` et `provider`, når `base.previewChoice` er sand og der ikke er scener tegnet i browseren. Flaget `preview_choice` er sandt for Printful og for Printify, når `printify_photos` ikke er tom.
  - **Gentagelser og lukning:** "Prøv igen" og et tryk på en farve, der fejlede, henter farven igen. Lukkes dialogen, startes intet.
  - **Valg, der bevares:** `persist()` bevarer `_view-`, `_photo-` og `_scene-` i en valgt farve.
  - **Dialogen:** `ProviderImages.tsx` kalder `prepare()` (`showFinished`, gem og send filer) én gang. Derefter kalder den `startPreview(id, farve)` og `fetchPreview` for én farve ad gangen. Billederne vises i `ImagePicker` (`showAll`) som `<choice>:<farve>`.
  - **Når valget ikke findes:** findes det valgte ikke i en hentet farve, bliver farvens første foto valgt. Fejler hentningen, vises de tegnede billeder (`fallback`).
  - **Serveren:**
    - `POST …/preview` tager `color`;
    - `PrintifyMockups::preview` giver `choice` (`_view-<kamera>`) og `name`;
    - `PrintfulMockups::preview` giver `choice` (nøglen);
    - `MeDesignerController::named_images` sætter `label`.
  - **Kobling og gem:**
    - `PrintifyMockups::resolve_view()` skriver `_view-` om efter `shots`, når udskæringen er færdig.
    - `DesignerImages::valid` tager `_view-[a-z0-9_-]{1,24}`.
    - `persist()` gemmer et valg af leverandørens slags i en valgt farve.
- **Gennemsigtig PNG:** resultatet gemmes som `mockup.png`. `DesignerMedia` sætter `_merchboard_transparent`, når designet godkendes, og reklamen og panelet bruger billedet uden flere ændringer.

## Farvefotos i portioner (2026-11-01, eksperimentel)
En side kan have en baggrund pr. farve, og en side med 23 farver er flere filer, end PHP normalt tager i én anmodning (`max_file_uploads`, 20 som standard). Overskydende filer forsvinder uden fejl. Derfor sender browseren først formularen med første foto som baggrund og derefter fotoene i portioner til `do=color_photos`, højst 10 filer og 80 % af `wp_max_upload_size()` pr. portion. Siden findes på nøgle eller navn, fordi en ny side ikke har en nøgle i browseren, og farven findes på navnet uanset store og små bogstaver. Alle fotos skal have samme størrelse som skabelonen. En portion gemmes helt eller slet ikke, og et erstattet foto slettes. Filer fra Affinity skal først eksporteres eller udtrækkes til PNG uden creators' designs: pluginet tager kun imod PNG og kan ikke kende et design på et foto, så administratoren tjekker miniaturerne.

## Sidernes rækkefølge (2026-11-01)
Admin flytter en gemt side med pile på grundproduktet. Formularen sender siderne i den rækkefølge. Den giver ikke en ny version, så kladder og ventende designs forbliver gyldige. Fanerne i designeren følger den, og et godkendt design får sine billeder i samme rækkefølge, så første side giver hovedbilledet. Produkter i butikken ændres ikke, før en ændring af dem godkendes.

## Størrelsernes rækkefølge (2026-11-01)
Admin ændrer rækkefølgen med pile under feltet Størrelser. Designeren viser størrelserne i den rækkefølge, og et godkendt design følger grundproduktets rækkefølge, også hvis det blev gemt før ændringen. Rækkefølgen giver ikke en ny version af grundproduktet, så kladder og ventende designs forbliver gyldige. Produkter i butikken ændres ikke, før en ændring af dem godkendes.

## Fontvælger (2026-11-01)
Fontmenuen i designeren og i alert-overlayets indstillinger viser hver font i sin egen skrift. En almindelig select kan ikke det i de fleste browsere, så `FontPicker` er sin egen liste med tastaturstyring. Fontfilerne hentes først, når listen åbnes.

## Digitaliseringsgebyr (ADR-086, 2026-10-31, eksperimentel)
- **Formål:** en ny broderifil koster virksomheden et gebyr hos partneren, og creatoren betaler det.
- **Opsætning:** beløbet sættes under Produktdesigner → Gebyrer (kræver `merchboard_manage_payouts`). Det er inkl. moms, og 0 betyder intet gebyr.
- **I designeren:** creatoren ser beløbet og reglerne på en broderet side og igen ved indsendelse. Versionen beholder det beløb, creatoren så (`fee_quote`).
- **Pr. broderi (ADR-133, fase 74):** ved godkendelse får hver broderet sides printfil et gebyr, ét pr. creator og broderi. Samme fil (SHA-256) koster ikke noget igen. Samme broderi på et andet produkt koster heller ikke noget igen, også selvom printfilen har andre pixels. Det gælder også, når broderiet er op til 10 % større eller mindre. Samme broderi betyder samme tekst, skrift, farver, tråde, sting og placering i forhold til hinanden. Ændres noget af det, eller ændres størrelsen mere end 10 %, er det et nyt broderi med et nyt gebyr.
- **Opkrævning:** første ordre i en tællende status på en version med filen opkræver gebyret, uanset variant og også på creatorens egen ordre. Det sker i et job, ikke under gemningen af ordren. Gebyret bliver en negativ regulering, der straks tæller i saldoen og står på næste afregningsbilag med referencen `DIG-000001`. Saldoen kan gå i minus og modregnes i kommende optjening (ADR-054).
- **Annullering:** et opkrævet gebyr bliver stående ved refundering. Admin kan annullere det på fanen Gebyrer: en positiv regulering betaler det tilbage, og næste salg opkræver det igen. Reguleringer ændres aldrig.
- **Med creatorens egen kode (ADR-126, 2026-12-05):** bruger creatoren sin egen rabatkode, lægges gebyret på ordren ved kassen som linjen "Digitaliseringsgebyr" med beløbet inklusive moms. Indtil ordren er betalt, er gebyret reserveret til den. Når ordren tæller, står gebyret som betalt på ordren, og saldoen røres ikke. Var gebyret trukket i saldoen i mellemtiden, betales trækket tilbage. Annulleres eller refunderes ordren, venter gebyret igen.

## Sider pr. størrelse (2026-10-31, eksperimentel)
- **Formål:** to størrelser af samme produkt kan have hver sin opsætning, fx kopper på 33 cl og 44 cl med hver sin PNG, PSD og printområde. Projektejeren valgte 2026-10-31, at creatoren designer hver størrelse for sig.
- **Opsætning:** på et eget grundprodukt krydser admin størrelser af på en side under "Kun til disse størrelser". Ingen krydser betyder alle størrelser. Listen følger størrelsesfeltet, så det virker under oprettelsen. Leverandørprodukter har det ikke, fordi leverandøren laver alle sider på alle størrelser. En ændring giver en ny version af grundproduktet.
- **I designeren:** hver side er sin egen fane. Hver valgt størrelse skal have et design, og et design på en størrelse, der ikke er valgt, skal fjernes, ellers afvises indsendelsen med `design_sizes`.
- **Pris:** kun områder på samme størrelse tæller som ekstra områder. Med én fælles pris gælder størrelsen med flest områder.
- **Butik:** alle størrelsers billeder ligger i galleriet, og en variant viser billedet af sin egen størrelse.
- **Ordre:** en ordrelinje viser kun printfilerne til den solgte størrelse. Kan størrelsen ikke findes, vises alle.

## Broderi (2026-10-31, eksperimentel)
- **Broderipakker:** under Produktdesigner → Broderipakker har hver pakke et navn, et maksimum pr. side og sine tråde (kode, navn, farve). Standardpakken "Gelato" har 15 tråde og højst 6. En ændring gælder fra næste gang et design gemmes. En pakke i brug kan ikke slettes.
- **Valg af pakke:** en side vælger "Broderipakke" på grundproduktet eller ved katalogimport. Ved import fra Gelato er første pakke forudvalgt, når sidens navn indeholder "embroider". Uden pakke er siden print med frie farver. En ændret pakke på en side giver en ny version af grundproduktet, så kladder skal gemmes igen.
- **Kliparts med farvedele (ADR-121):** hver del får én tråd fra pakken, stregen og de faste dele den nærmeste. Disse tråde beholdes altid, kan ikke byttes og slås ikke sammen. Kræver kliparts alene flere tråde end sidens maksimum, kan designet ikke sendes.
- **I designeren:** hver farve bliver til nærmeste tråd, også i billeder og kliparts, og det ses med det samme. Har designet flere tråde end pakken tillader, beholdes dem, der fylder mest, og resten flyttes til den nærmeste af dem. Panelet "Trådfarver" viser trådene, og creatoren kan vælge en anden for hver. Farvevælgeren viser kun trådene, og gennemsigtighed er væk på siden.
- **Designet og filen:** designet beholder sine egne farver og gemmer kun creatorens skift (`threads`). Printfil og mockups renderes i browseren med trådfarver alene, uden halv gennemsigtighed.
- **Kontrol:** serveren tager en stikprøve af printfilen på en broderet side og afviser farver uden for pakken, flere tråde end maksimum og halv gennemsigtighed.
- **Billederne (ADR-085, ikke afprøvet i en browser):** på en broderet side tegner browseren tråden med en prøve af rigtig stingoverflade, en afrundet højde og en takket kant. Den laver billedet af hele produktet og et nærbillede på 1200 × 1200 px pr. farve. Gelatos flade billeder bruges ikke på sådan en side, og et design med kun broderede sider opretter intet produkt hos Gelato. Printful laver sine egne billeder og er uændret. "Se det færdige produkt" tegner begge billeder i første farve uden at sende noget. Nærbilledet kommer aldrig på produktet i butikken; det vises kun i godkendelsen og i dashboardet (fase 77, ADR-136).
- **Grænser:** et foto eller en gradient bliver til flade felter. Mindste tekststørrelse og tynde streger håndhæves ikke. Trådene gives ikke videre som data: ordrer produceres manuelt, og Gelato får dem via PNG'ens farver. Pakken "Gelato" passer ikke til Printfuls tråde.
- **Admins syede billede (fase 67, ADR-127):** på et ventende design under Forslag kan admin uploade et syet billede for hver broderet side og farve, fx fra Gelatos Design Maker. Det beskæres til mockuppens størrelse og bliver farvens hovedbillede, og vores tegnede nærbillede af farven fjernes. Et billede, der ligner et foto, giver en advarsel i trådpanelet og ved indsendelse, men blokerer ikke.

## Gelatos syede billeder via kladdeordrer (fase 68, ADR-128, 2026-12-07)
- **Kun broderi:** kun Gelato-designs, hvor alle brugte sider er broderede, også flere sider (ADR-134, 2.14.0). Plakater, trykte produkter og designs med både tryk og broderi berøres aldrig og vises som "ikke understøttet".
- **Fanen "Broderibilleder"** under Merch Dashboard → Forslag viser de broderede Gelato-produkter i butikken med tilstand: venter, færdig (dato), fejlet (grund) eller ikke understøttet. Fanens tal er antallet af fejlede produkter.
  - "Hent syede billeder" henter billederne til ét produkt, "Opdater alle produkter" til alle understøttede, et ad gangen med 20 sekunders mellemrum.
  - "Fortryd: billederne fra før tilbage" sætter de gamle billeder tilbage og sletter Gelatos.
- **Sådan virker det:** Merch Dashboard opretter en kladdeordre hos Gelato med en linje pr. farve og brugt side. Efter cirka 2 minutter har Gelato tegnet det syede produkt og det syede broderi alene.
  - Hver sides syede broderi bliver farvens ekstrabillede for siden.
  - Gelatos produktbillede viser altid produktet forfra. Det afløser derfor kun den første sides mockup, fx kasketten forfra. Bag og sider beholder deres egne billeder (ADR-134).
  - Siderne lægges ind én ad gangen. Butikken ændres kun, når alle farver har billeder, og billederne overskriver også admins egne.
- **Kladden:** sendes altid til CCMerch, Himmerlandsgade 22, 2. TV, 9000 Aalborg, gennemføres aldrig og slettes bagefter, også efter en fejl. Kan den ikke slettes, prøves igen i baggrunden, og ellers logges en fejl, så admin kan slette den i Gelatos dashboard.
- **Kontakt:** "Gelato-broderi" under Produktdesigner → Indstillinger står som standard til og er nødstoppet.
- **Creators og kunder** ser aldrig Gelatos navn, kun billederne.

## Gelatos syede billeder ved indsendelse og i designeren (fase 69, ADR-128, 2026-12-07)
- **Ved indsendelse:** et nyt broderet Gelato-design (alle brugte sider broderede, ADR-134) får en opgave i Gelato-mockupjobbet. Den laver kladden og spørger hvert 30. sekund (højst 40 gange). Derefter lægger den for hver farve og side det syede broderi alene på det ventende design, og på den første side også Gelatos syede billede, én side pr. trin. Alle mærkes `by: gelato`, og de tegnede billeder, de afløser, slettes.
- **Godkendelse venter:** mockup-tilstanden er "kører", indtil billederne er der, så designet kan ikke godkendes før.
- **Ved fejl** (Gelato afviser, timeout eller et ugyldigt billede) bliver tilstanden "fejlet". De tegnede billeder bliver liggende, admin får den sædvanlige besked, og "Lav mockups igen" laver en ny kladde.
- **Kladden slettes altid,** når opgaven er færdig eller fejler, og også når designet trækkes tilbage eller afgøres undervejs.
- **I designeren:** "Se det færdige produkt" for et design på broderede sider viser Gelatos syede billeder af første farve i stedet for browserens tegning: den første sides syede produkt og hver sides syede broderi. Der laves en kladde med én linje pr. side, og den slettes, så snart billederne er vist, eller efter 10 minutter uden billeder. En ny forhåndsvisning sletter en tidligere kladde, der stadig er åben. Hver forhåndsvisning tæller med i den daglige grænse. Creatoren ser aldrig Gelatos navn.
- **Kontakten** "Gelato-broderi" styrer også fase 69. Slået fra tegner browseren broderiet som før, og der laves ingen kladde.

## Afregning (ADR-080 pkt. 8)
- Kundens pris er grundpris + fortjeneste.
- Broderi ændrer ikke prisen (se "Broderi").
- **Ekstra designområder (2026-10-30):** ét område er med i grundprisen. Hvert ekstra område, creatoren bruger, lægger grundproduktets "Pris pr. ekstra designområde" oveni (0 som standard). Beløbet tilfalder virksomheden og er sikret som grundprisen. Eksempel: grundpris 150, ekstra 50, to områder og 20 % giver sikret grundpris 200, fortjeneste 40 og kundepris 240. Et område tæller, når det har mindst ét synligt objekt, og prisen i designeren følger med. Et nyt beløb når produkterne i butikken som en ny grundpris.
- **Store og små områder (projektejerens valg 2026-11-03):**
  - Hver side er et "stort" (standard) eller "lille" område. Det vælges på siden under Grundprodukter.
  - Grundproduktet har "Pris pr. ekstra stort designområde" (det hidtidige felt) og "Pris pr. ekstra lille designområde".
  - Det dyreste område, creatoren bruger, er altid med i grundprisen. Hvert andet brugt område koster prisen for et stort eller et lille område.
  - Med sider pr. størrelse gælder den størrelse, der koster mest.
  - Eksempel med grundpris 150, stort 50 og lille 20 (ærme):

    | Design | Sikret grundpris |
    | --- | --- |
    | forside + ærme | 170 |
    | forside + bagside | 200 |
    | kun ærme | 150 |
    | to ærmer | 170 |
  - Eksisterende sider er store, så eksisterende priser er uændrede.
  - Designerens prisboks viser hvert betalt område med navn og pris og nævner, hvad hver side koster som ekstra område.
  - En ny pris eller en side, der skifter mellem stort og lille, når butikken som en ny grundpris.
- **Uden for kampagner** får virksomheden altid grundprisen:
  - en rabat tages fra creatorens fortjeneste;
  - fortjenesten bliver aldrig negativ.
- **I en kampagne** deles rabatten forholdsmæssigt.
- Udbetalingen følger momsreglerne (ADR-062/064).
- Legacy-produkter afregnes som i dag (andel af prisen, ADR-049).
- **Kun virksomheden kan bringe sig under grundprisen:**
  - fortjenesten kan ikke være negativ;
  - creatorens egen rabatkode giver højst fortjenesten i rabat;
  - creatoren kan ikke sætte tilbudspriser eller oprette kuponer.
  - Kun virksomhedens egne kuponer, tilbudspriser og kampagner kan give den mindre end grundprisen.

| Eksempel (grundpris 150, fortjeneste 50, pris 200) | Creatorens fortjeneste |
| --- | --- |
| Ingen rabat | 50 |
| Creatorens egen rabatkode | 0 (rabatten er fortjenesten; virksomheden får 150) |
| 20 kr. rabat fra virksomhedens kupon, ingen kampagne | 30 |
| 80 kr. rabat fra virksomhedens kupon, ingen kampagne | 0 (virksomheden får 120; kun muligt, fordi rabatten er virksomhedens egen) |
| 20 kr. rabat i virksomhedens kampagne | 45 (50 × 180/200) |

- **Sådan regnes det (trin 30.3):** fortjenesten og udbetalingen beregnes én gang, når salget registreres, og gemmes ved salgsrækken. Saldo, statistik og afregningsbilag bruger de gemte beløb. En refundering tager fortjenesten tilbage i forhold til den refunderede andel af det betalte, så en fuldt refunderet linje altid ender på 0 for creatoren (projektejerens valg 2026-10-29, review 30.15).
- **Salg uden moms** (momsfritaget kunde, eksport): betalingen sammenlignes med grundpris og fortjeneste uden moms. Eksempel: grundpris 100 og fortjeneste 100 inkl. 25 % moms, solgt til 160 uden moms: creatoren får 80, virksomheden 80 (projektejerens valg 2026-10-29).
- **Priser:** grundprisen afrundes aldrig ned, og kundens pris er altid grundpris + fortjeneste.
- **Kampagner (trin 30.4):** admin opretter dem under Merch Dashboard → Produktdesigner → Kampagner. En ordrelinje er i en kampagne, når kampagnen kørte, da linjen blev købt, og ordren brugte en af kampagnens kuponkoder, eller kampagnen omfatter tilbudspriser, og linjen blev solgt under sin pris før kuponer. Afgørelsen tages én gang pr. ordrelinje: en senere refundering bruger samme kampagne, også hvis kampagnen er ændret. En creators egen rabatkode kan ikke være kampagnekode.

## Legacy-produkter berøres ikke (ADR-080 pkt. 7)
- **Hvilke produkter pluginet skriver til:** kun produkter, som designeren selv har oprettet. Det skal kunne ses på tre måder:
  - en række i designer-tabellen;
  - en beskyttet markør, som kun designeren kan skrive;
  - et token, der passer.
- **Alle andre produkter er legacy.** Det gælder alle eksisterende produkter og alle, der oprettes i WooCommerce på anden vis. De får aldrig ændret pris, billeder, varianter, kategori eller kobling af designeren, genprisningen eller Printful/Gelato.
- **Prisskrivning** sker ét sted (`WooCommerceDesignerWriter`) og kun på et produkt, som værnet har godkendt. En arkitekturtest fejler, hvis prisskrivning dukker op andre steder.
- **Printful og Gelato** får aldrig adgang til WooCommerce. De ser kun printfiler af designer-produkter via kortlivede URL'er.
- **Afregningen af legacy-salg** er uændret (andel af prisen, ADR-049).
- **Implementeret (trin 30.5):** markøren `_merchboard_designer_token`, `DesignerProductGuard`, `WooCommerceDesignerWriter` og arkitekturtesten `LegacyGuardArchitectureTest`.
- **Kontrol:** runtime-testen i 30.15 sammenligner alle legacy-produkter før og efter (pris, billeder, varianter, meta).

## Et tredje valg, fx skærmbeskyttelse (fase 81, ADR-143, 2026-12-22)
- **Hvad:** et grundprodukt kan have ét valg mere end farve og størrelse, fx "Skærmbeskyttelse" med "Uden" og "Med". Hver værdi har et tillæg til grundprisen og kan nøjes med nogle af størrelserne. Den første værdi er standarden, findes i alle størrelser og er altid med.
- **Admin:**
  - på grundproduktets side under "Ekstra valg": navn, værdier med tillæg og hvilke størrelser hver værdi efter den første findes i ("Alle størrelser" eller afkrydsning);
  - kontakten "Creatoren vælger, hvilke værdier et produkt har" (standard) eller "Alle produkter har alle værdier";
  - "Fjern det ekstra valg" fjerner det igen.

  En ændring giver ingen ny version. Produkterne i butikken får nye variationer og priser i baggrunden.
- **Printify-import:** har produktet størrelser som "iPhone 15" og "iPhone 15 with Screen Protector", foreslår importen valget "Skærmbeskyttelse: Uden/Med" (afkrydset). "with"-størrelserne forsvinder da fra størrelseslisten, og "Med" findes i de modeller, der havde dem. Tillægget er 0, til admin sætter det på grundproduktet. Uden afkrydsning bliver de egne størrelser som i 2.16.5.
- **Creatoren:** under "Størrelser" står valget med værdierne og deres tillæg, fx "Med (+49,00 kr.)". Når creatoren vælger, krydses værdierne af, og standarden er altid med. Ellers er alle værdier faste. Varianttælleren tæller hver værdi med.
- **Pris:** tillægget lægges til variantens grundpris, før profitten beregnes, så en procent-profit også gælder tillægget. Butikkens pris, giveaway-niveauerne og afregningen bruger samme pris.
- **Varsel (ADR-094):** når creators designer på grundproduktet, venter et højere tillæg 14 dage. Creatorerne får besked med det samme, og grundproduktets side viser den planlagte pris med "Aflys" og "Skift prisen nu". Lavere tillæg og nye værdier gælder med det samme.
- **Butikken:** produktet får en tredje egenskab med valgets navn, og kun de kombinationer, der findes, bliver til variationer. Mockups og billeder er de samme som uden valget, og ordrerne håndteres af admin ud fra ordrelinjens egenskaber.

## Alle finish på mobilcovers (ADR-157, 3.0.3, 2026-12-28)

Når størrelserne er telefonmodeller, er "farverne" en finish (Glossy, Matte), og et design har dem altid alle. `DesignerVariations::every_color()` afgør det, og `DesignerVariations::colors()` tilføjer de manglende i `DesignerDrafts`. `DesignerSubmissions::submit()` afviser en kladde uden dem med `design_stale`. REST giver `every_color` på grundproduktet, og designeren viser farverne markeret og låst (`draftColors()` udfylder en gammel kladde, når den åbnes). Produkter i butikken ændres først ved næste godkendte ændring. En model får kun de finish og den skærmbeskyttelse, den er importeret i (`DesignerVariations::unmade()`).

## Alle modeller på mobilcovers (ADR-159, 3.0.3, 2026-12-28)

Et design på et mobilcover har altid alle grundproduktets telefonmodeller. `DesignerVariations::every_size()` afgør det, `DesignerVariations::sizes()` tilføjer dem i `DesignerDrafts`, og `DesignerSubmissions::submit()` afviser en kladde uden dem med `design_stale`. REST giver `every_size`, og designeren viser antallet af modeller i stedet for en liste med valg. Admin vælger stadig modellerne, når grundproduktet importeres. Dropdownen "Telefonmodel" over lærredet er kun visning og justering pr. model.

## Telefonmodellen på hovedbilledet (ADR-160, 3.0.3, 2026-12-28)

Creatoren vælger modellen i `MainModel` (under "Telefonmodeller" og i "Sæt pris og send til godkendelse", hvor billederne laves igen ved et skift). Valget gemmes som den første af versionens `sizes`, for udbydernes farvebilleder laves altid på den første størrelse. `DesignerVariations::sizes()` bevarer den. Listen viser kun modeller, der er importeret i alle designets finish. Et nyt design starter på grundproduktets faste størrelse, hvis der er en. Har grundproduktet en fast størrelse, åbner produktet i butikken på hovedbilledets model.

## Printfuls clear covers (ADR-158, 3.0.3, 2026-12-28)

Clear covers (iPhone, Samsung og MagSafe) importeres som én modelside som de andre Printful-covers, men er deres eget grundprodukt med deres eget design. Printful har kun et gennemsigtigt billede af hver telefon (`role: primary`, `overlay`), og det bruges som modellens skabelon: hele coveret med kant, knapper og kamera ligger over designet, også uden for printområdet (`box` på skabelonen), og det hvide omkring er gjort gråt. Arket er printområdet med luft til coverets kant. Siden er ikke `flat`, så printfilen er en PNG, der beholder det gennemsigtige. Har et UV-trykt cover ingen sådanne billeder, måles det på et foto som før. Clear covers importeret før 3.0.3 kan ikke lægges sammen og skal importeres igen.

## Adgang for creators (fase 80, ADR-142, 2026-12-13)
- **Admin:** på grundproduktets side vælges under "Adgang for creators" mellem "Alle creators" (standard), "Ingen creators (skjult)" og "Udvalgte creators". De udvalgte vælges i en liste over creators, der kan søges i. Listen over grundprodukter viser "skjult for creators" eller antallet af udvalgte. Ændringen virker med det samme.
- **De udvalgte gemmes,** også når "Alle creators" eller "Ingen creators" vælges. Et skift tilbage giver samme liste.
- **Creatoren:** et grundprodukt uden adgang vises ikke i kataloget. "Kopiér design" er skjult på designs af det, og "Flyt design" tilbyder det ikke.
- **Kun nye designs spærres:** kladder, indsendelse og "Ændr design" på det, creatoren allerede har lavet, virker som før, og produkterne bliver i butikken.
- **Serveren** afviser nyt design, kopi og flytning til et grundprodukt uden adgang med 404 `base_unknown`, som for et ukendt grundprodukt.

## Produktønsker (fase 75, ADR-135, 2026-12-08)
- **Creatoren:** under Produktdesigner → fanen "Produktønsker" sender creatoren et ønske om et nyt produkt: produkttype, beskrivelse, et valgfrit link (`https`) og ét valgfrit billede (PNG, JPG eller WebP). Højst 5 ønsker i et døgn; derefter er formularen lukket, til det ældste er over et døgn gammelt.
- **Flere produkter (2.16.4):** kortet "Ønsk et nyt produkt" har linket "Se produktudvalget" til https://ccmerch.alltextiles.dk/da/home (ny fane), hvor creatoren kan finde flere produkter, vi kan lave. Teksten siger også, at det ikke er alle de produkter, vi kan lave, og at vi gerne tager imod andre ønsker og undersøger mulighederne (projektejerens ønske 2026-12-21).
- **"Mine ønsker":** creatoren ser kun sine egne ønsker med status (Sendt, Overvejes, Laves, Ikke nu, Lavet), admins note og, når det er lavet, produktets navn. Andre creatorers ønsker vises aldrig.
- **Admin:** "Forslag" → fanen "Produktønsker" viser alle ønsker med creator, billede (åbnes kun for admin) og link. Tallet på fanen er antallet af nye ønsker.
  - **Grupper (+1):** "Samme som" + "Saml" samler et ønske med et andet, og "Tag … ud" tager det ud igen. Gruppen viser, hvor mange der har ønsket det. Et ønske, der kommer ind i en gruppe, får gruppens svar.
  - **Svar:** status, note til creatorerne og evt. basisproduktet, ønsket laves som. Svaret gælder hele gruppen, og hver creator får en klokke-besked (kun når status eller note ændres).
  - **Lavet:** med et aktivt basisprodukt bliver ønsket "Lavet" med det samme. Med et basisprodukt, der stadig er en kladde, bliver det "Laves" og bliver "Lavet", når basisproduktet aktiveres. Alle i gruppen får så beskeden "Dit ønske er lavet".
- **Admin får besked** om hvert nyt ønske (klokke og mail efter indstillingerne under Produktdesigner → Notifikationer).
- **Sletning:** når en creator slettes, slettes deres ønsker og billeder.

## Broderi på et andet produkt (fase 74, ADR-133, 2026-12-07)
- **Hvem:** et design med broderede sider på et basisprodukt fra en leverandør (ikke virksomhedens egne), når et andet aktivt basisprodukt fra samme leverandør også har broderede sider. Fx tekst på en hue, der skal på en kasket.
- **"Brug på et andet produkt":** knappen på kortet under "Mine designs" og i editoren. Creatoren vælger produktet, og en ny kladde laves der.
  - Hver broderet side lander på målets side med samme navn (front til front), ellers på den første ledige broderede side. En side uden plads udelades.
  - Broderiet beholder sine mm og centreres i trykområdet. Kun et design, der ikke kan være der, gøres mindre. Mere end 10 % mindre er et nyt broderi, og creatoren får besked.
  - Tråde følger med ved samme trådpakke, og stingfarven, når målet har den. Farver og størrelser, målet har, profit og navn følger med. Trykte sider og baggrunde følger ikke med.
- **"Hent design fra et andet produkt":** i editoren hentes et af creatorens andre broderede designs ind i den åbne kladde, også fra et andet produkt af samme slags. Det erstatter kun de sider, det lander på. Kladden gemmes og åbnes igen.
- **Gebyret:** samme broderi koster ét digitaliseringsgebyr (se Digitaliseringsgebyr).

## Kopiér designs mellem koblede covers (fase 87, ADR-151, 2026-12-23)
- **Admin:** på et cover (grundprodukt med modelsider, Printify eller Printful) står "Koblede covers" med feltet "Covergruppe". Covers af samme slags får samme navn, fx "tough", også fra forskellige udbydere. Under feltet står de covers, designs kan kopieres til og fra. Uden gruppe er coveret ikke koblet.
- **Creatoren:** "Brug på et andet produkt" laver en ny kladde på et koblet cover, og "Hent design fra et andet produkt" henter et design fra samme cover eller et koblet cover ind i kladden.
  - Designet fylder det nye cover: hele printfeltet skaleres, så det netop dækker, og centreres. Kanterne kan beskæres lidt, så creatoren bør tjekke nogle modeller.
  - Baggrundsfarve, modellernes rammer (zoom og flyt) og farvedesigns følger med. Farver, størrelser, profit og navn følger med som ved broderi.
  - Creators ser kun et token for gruppen, aldrig admins navn eller udbyderen.

## Farvedesigns, produktbillede og "Kopiér design" (fase 34, ADR-096, 2026-11-07)

- **Farvedesigns:** som standard deler alle farver ét design. I farvelisten og over lærredet har hver farve et designvalg: "Fælles design", "Design 2" … eller "+ Nyt design", der starter som en kopi af farvens design. Flere farver kan dele et eget design (højst 8 egne designs). Lærredet redigerer designet for den viste farve, og linjen over lærredet viser, hvilke farver ændringerne gælder.
- **Når en farve flyttes ind i et andet design,** spørger designeren: brug måldesignet, brug farvens design (det erstatter måldesignet for alle farver i det) eller læg lagene sammen. Alt kan fortrydes.
- **Pris pr. farve:** en farve koster prisen for sit eget design, så ekstra trykområder regnes pr. farve. Designeren viser "Pris pr. farve", og overskriftsprisen er den højeste.
- **Filer og leverandører:** hvert design får sine egne printfiler. Hver farve får mockups af sit eget design, også hos Printful, Gelato og Prodigi. Ordresiden viser printfilerne for linjens farve og størrelse; kan farven ikke afgøres, vises alle med farvenavn.
- **Produktbillede:** creatoren vælger det primære produktbillede i shoppen i popuppen ved "Send til godkendelse" (ADR-098) og ser det valgte billede stort, tegnet som i butikken (klik viser det i fuld størrelse), med et galleri under, én side ad gangen. Billederne tegnes først, når de kommer til syne, så også mange billeder (fx 4 sider × 23 farver) kan bruges (projektejerens ønske 2026-11-07). Ved godkendelse bliver billedet produktets hovedbillede. På et live produkt vælges et af de godkendte billeder i et galleri og skiftes uden ny godkendelse.
- **Kopiér design:** knappen på hvert design og i designeren laver et nyt produkt med samme opsætning, også fra et design, der venter eller er afvist. Filer kopieres ikke.
- **"Vælg alle"** ved farverne, og det valgte elements **størrelse i cm** ud fra sidens printstørrelse (også mens det skaleres).

## Billeder uden baggrund (fase 51, ADR-114, 2026-11-15)
- **Silhuet:** skabelonens sider har et valgfrit lag "Silhuet (billeder uden baggrund)": en PNG i lagenes størrelse, hvis synlige pixels er produktets omrids. I en PSD hedder laget `mb_silhouette`. "Lav den ud fra baggrunden" laver den i browseren ud fra baggrundsfotoet, når baggrunden er ensfarvet. Ellers uploades den. En silhuet giver ingen ny version af basisproduktet, og designs, der venter, forbliver gyldige.
- **Omridset** er silhuetten, ellers sidens eget foto i farven, når det er en PNG med gennemsigtige pixels, ellers farvemasken. Er skabelonens fotos uploadet som PNG uden baggrund, sker det hele automatisk. En side uden omrids forbliver JPEG på hvidt.
- **Nye designs:** designeren tegner shoppens billeder uden hvidt underlag, klipper dem til omridset og sender dem som PNG (`mockup-<side>.png`). Sider uden omrids og broderiets nærbilleder er JPEG som før.
- **PSD-scenens baggrund:** PSD'ens baggrundslag ("Background"/"Baggrund", eller ét dækkende, ensfarvet bundlag) gemmes ved importen som et trin for sig og udelades i billedet uden baggrund, som når laget skjules i Photoshop før eksport. I scener importeret før dette fjernes en ensfarvet baggrund i det første billede, når det dækker hele scenen.
- **PSD-scener** (fx kopper) tegnes uden det hvide dokument, når PSD'en har gennemsigtig baggrund: et pixels alpha er, hvor meget PSD'ens billeder dækker det, og hvidt regnes ud af kanterne. Designet vises kun på produktet. En PSD uden gennemsigtige pixels forbliver JPEG. Mediebibliotekets PNG-billeder får meta `_merchboard_transparent`.
- **Eksisterende produkter** (Forslag → "Billeder uden baggrund", `merchboard_manage_designer`):
  - Hvert godkendt designer-produkt i shoppen vises med shoppens billede ved siden af det nye på ternet baggrund og en status.
  - **Automatisk:** "Brug billeder uden baggrund på alle produkter" tegner i admins browser ud fra versionens gemte printfiler og skabelonens lag og sætter billederne i shoppen med det samme, produkt for produkt. Siden skal være åben, til den er færdig.
  - **Fotos på hvidt:** et produkt, hvis skabelon ikke har et omrids, får "Fjern den hvide baggrund og lav billeder".
    - Admins browser fjerner den ensfarvede baggrund fra sidens foto og gemmer resultatet som silhuet. Basisproduktet beholder sin version.
    - Derefter laves billederne. Den automatiske kørsel gør det samme.
    - Er baggrunden ikke ensfarvet, siger siden det. Så uploades en PNG uden baggrund (fx eksporteret fra PSD'en) direkte i produktets række eller som silhuet på basisproduktet.
  - **Fejl:** hvert trin viser grunden og en kode, og siden genindlæses kun, når alt lykkedes. Uploadgrænsen (`wp_max_upload_size()`) tjekkes i browseren; en upload over `post_max_size` svarer `file_too_large`.
  - **Pr. produkt:** "Lav billeder" tegner et produkts billeder, som så venter i shop-produktets meta `_merchboard_cutouts`, til de godkendes.
  - **Godkend og brug i shoppen:** billederne kommer i mediebiblioteket og tager de gamle billeders pladser i produktbilledet, galleriet og variationerne, og versionens mockups bliver PNG'erne. Senere skift af produktbillede bruger dem. De gamle billeder bliver i mediebiblioteket.
  - **Fortryd** sætter de gamle billeder tilbage; de nye venter igen. **Kassér** sletter de ventende.
  - Alt sker under produktets lås og auditeres (`designer_cutouts_approved`, `designer_cutouts_reverted`).
  - **Leverandørfotos** (versionens `mockup_state` er `ready`, fx Printful, Gelato, Prodigi):
    - Et studiefoto, der stadig har baggrund (JPEG, eller PNG uden gennemsigtige pixels), får den ensfarvede baggrund fjernet direkte fra fotoet i admins browser.
    - Kun studiefotos tilbydes (`ImageProbe::studio()`, husket pr. fil i 30 dage): baggrunden skal være lys (mørkeste kanal mindst 200) og ensfarvet langs mindst 90 % af kanten. Miljøfotos (en person i et rum) forbliver, som de er. Browseren tjekker det samme (`not_studio`) og afviser en fritlægning, der efterlader under 4 % af billedet.
    - Resultatet er en PNG i fotoets egen størrelse. Den tegnes ikke igen ud fra skabelonen.
    - Er baggrunden ikke ensfarvet, vises `not_plain`, og fotoet forbliver, som det er.
  - **PSD-sider:** står altid som "kan laves"; har PSD'en baggrund, sendes intet.
- **Leverandører:** Printful bedes om PNG ved katalogimportens gengivelser og ved produktbillederne, og en PNG-skabelon foretrækkes. Gelato, Prodigi og Printify har intet formatvalg i de kald, vi bruger. Et billede mærkes `_merchboard_transparent` kun, når PNG'en har gennemsigtige pixels.

## Gelato-produkter med egne valg, formatgrupper og skærelinje (fase 52, ADR-115, 2026-11-21)

Gelato-skabeloner med andre valg end farve og størrelse, fx plakater med retning (Lodret/Vandret) og 29 størrelser.

- **Akser:**
  - størrelsen er katalogets `gsi_`, ellers et valg ved navn Size/Sizes/Format/Størrelse;
  - den første akse er farven (`gco_`, ellers et valg som Color/Colour/Farve) plus alle andre valg (Orientation, Paper, Frame, Material, Finish), oversat til Retning, Papir, Ramme, Materiale, Overflade og Lodret/Vandret og samlet med " / ";
  - attributnavnet i butikken følger aksen, fx "Retning" og "Størrelse". Tøj beholder "Farve";
  - varianter med samme værdier tælles og vises i importen.
- **Størrelser:**
  - op til 60 tegn. Dobbelte mellemrum samles, og `"` virker hele vejen, fx `21x29.7 cm / 8x12"`;
  - sortering: tøj XS–8XL (XXL = 2XL), alt andet efter printfladens areal;
  - højst 60 størrelser og 24 sider.
- **Printfladens navn:** Gelatos "1" hedder "Forside", andre tal "Side n".
- **Formatgrupper** (projektejerens valg):
  - de gælder, når skabelonen har andre valg end farven, eller ingen farve. For hver værdi af den første akse samles størrelserne efter printfladens form;
  - en størrelse går i den gruppe, hvis største størrelse har den nærmeste form, højst 3 % fra;
  - hver gruppe er sin egen side, fx "Lodret – format 2", med eget foto, printområde og printmål (gruppens største størrelse) og egen gengivelse hos Gelato (markør og tom pr. gruppe);
  - Fine Art Poster giver 8 grupper pr. retning, i alt 16 sider. A0–A3, 21×29,7, 50×70 og 70×100 deler ét design.
- **Retning (eget design pr. retning):**
  - en side hører til bestemte værdier (`BaseView::$colors`), og designeren viser kun de sider, der passer til den viste værdi og de valgte størrelser;
  - hver fane viser de størrelser, den dækker;
  - indsendelsen kræver et design for hver valgt kombination af værdi og størrelse (`design_sizes`) og billeder kun af sidens egne værdier;
  - creatoren kan sælge kun lodret ved kun at vælge "Lodret".
- **Printfil pr. størrelse:**
  - der er én printfil pr. side i gruppens største størrelse;
  - ordrelinjen finder siden ud fra størrelse og retning. Linkets printfil beskæres i midten til størrelsens form (højst 3 %, `PrintFileCrop`, gemt som egen fil). Den gemte fil ændres aldrig.
- **Skærelinje (bleed):**
  - bleed = (printflade − færdigt mål) / 2 pr. akse, kun mellem 0,5 og 15 mm (også med målene byttet om);
  - de færdige mål kommer fra Gelatos `GET /v3/products/{productUid}` og gemmes 30 dage. Fejl gemmes ikke;
  - bleed gemmes pr. side og størrelse (`formats`);
  - designeren viser en rød stiplet linje med hvid kant og grå nedtoning uden for, med teksten "Alt uden for den røde linje kan blive skåret af.";
  - linjen er en overlægning uden for lærredet og kommer aldrig med i design, printfil, mockups eller billeder;
  - knappen "Hent bleed fra Gelato" på et Gelato-grundprodukt henter bleed igen, også til produkter importeret før 2.3.0. Det giver ingen ny version.
- **Gelatos egne mockups:** en formatgruppes side beholder browserens billeder på Gelatos foto af gruppen, for gruppesiderne deler placering. Fra fase 53 kommer Gelatos miljøbilleder i tillæg (se nedenfor).
- **Kun Gelato:** Printful, Prodigi og Printify er uændrede.

## Plakater som i Gelato, det færdige produkt og valg af mockups (fase 54, ADR-119, 2026-11-22)

Som Lumise-addon'et "CCMerch Udbydere" 1.7.0–1.8.7 (læst, ikke kopieret).

- **Fladt ark:**
  - en plakats formatside har et genereret ark som skabelon (`ImageProbe::sheet()`), ikke Gelatos foto. Det er 1000 × 1000 px og gennemsigtigt, med et hvidt ark i printfladens forhold inkl. bleed (lang side 940 px, centreret) og blød skygge;
  - designfeltet er hele arket, og skærelinjen og bleed (`trims`) vises som før. Der er ingen hvide striber;
  - gennemsigtigheden er omridset, så billeder uden baggrund virker af sig selv;
  - importen henter ikke længere Gelatos foto af formatsiderne. Gengivelserne bruges til flade billeder, miljøer og miniaturer.
- **Formgrupper:**
  - størrelserne samles efter Gelatos færdige mål (`/v3/products/{uid}`, gemt 30 dage) inden for 1 %. Før var det printfladen inden for 3 %;
  - en vandret plakats færdige mål drejes som printfladen;
  - uden et færdigt mål bruges printfladen;
  - Fine Art Poster: 11 former pr. retning, i alt 22 formatsider og 44 gengivelser ved import.
- **Mockups fra Gelato** (grundproduktets side):
  - importen gemmer en miniature pr. plads i Gelatos billedliste (`gelato_thumbs`, i højst 320 px). Den første gruppe eller farve bruges;
  - admin sætter flueben (`gelato_photos`). Uden valg bruges alle;
  - **plakater:** den valgte flade plakat erstatter browserens flade billede, og de valgte miljøer kommer som `_scene-n`;
  - **andre Gelato-produkter:** en sides billede bruges kun, når det er valgt. Valgte ekstra billeder kommer som `_scene-n` pr. farve, hvis Gelato binder dem til farven;
  - grundprodukter importeret før 2.3.0 har ingen miniaturer og beholder browserens flade billeder.
- **"Se det færdige produkt"** (den eksisterende knap, rute og kvote på 100 pr. døgn):
  - virker nu også for Gelato-grundprodukter;
  - laver for kladdens første farve ét skjult produkt pr. brugt formatside (gruppens største størrelse), højst 4, eller ét produkt med de andre sider;
  - billederne vises, når Gelato har lavet dem: de valgte, højst 6, som data-URL'er;
  - efter 10 minutter gives der op;
  - hvert klik efterlader skjulte produkter i Gelato-butikken.

## Fælles design på tværs af plakatformater (fase 54, ADR-118, 2026-11-22)

- **Fælles design pr. retning:**
  - en plakats formatsider i samme retning deler ét design (`formats.shared[<retning>]`, gemt i referenceformatets printpixel);
  - hver tilknyttet formatside får en tilpasset kopi i `sides`, og kopien er den, der trykkes. Pris, dækning, printfiler, mockups og ordrer er derfor uændrede;
  - nye plakatdesigns starter fælles;
  - kopier laves kun til formater, hvis retning og en af størrelserne er valgt.
- **Tilpasning pr. format** (`formats.fit`), som creatoren vælger:
  - **smart:** et objekt, der dækker hele feltet, bliver ved med at dække. Andre objekter beholder deres placering i forhold til feltet og skaleres efter den korte side;
  - **fyld formatet:** hele designet dækker formatet;
  - **hele designet inden for:** hele designet er inden for formatet.
- **Redigering:**
  - en ændring på et tilknyttet format føres tilbage til masteren og ud til de andre formater;
  - "Eget design" tager formatets kopi med som udgangspunkt;
  - "Fælles design" spørger, før et eget design erstattes.
- **Størrelser:** på plakater står de grupperet pr. format, fx "Format 1 · 1:√2" (projektejerens ønske 2026-11-22):
  - uden retning i navnet, for størrelserne er de samme i begge retninger;
  - nummereret i grundproduktets rækkefølge for den første valgte retning;
  - med et flueben for hele formatet.
- **Billedformat** (`shapeOf()`):
  - formatets færdige mål, altså printfilen uden den største størrelses bleed, med kort side først;
  - det nærmeste kendte billedformat inden for 3 % (1:1, 4:5, 11:14, 3:4, 5:7, 1:√2 for A-størrelserne, 2:3, 3:5, 1:2, 5:12, 2:5, 1:3), ellers `1:<lang side>`;
  - det står også på fanerne foran størrelserne.
- **Slå fra:** fluebenet "Fælles design på tværs af formater" på grundproduktet (`share_formats` i leverandørdata, til som standard). Er det fra, får hvert format sin kopi som eget design.
- **Serveren:** `DesignValidator` beholder kun links fra formatsider til deres egen retning, tilpasningerne `fill` og `fit` (smart udelades) og fælles designs, som en side bruger.

## Ét design på tværs af former og Printifys skabeloner (fase 83, ADR-145, 2026-12-22)

- **Formgrupper:** sider med samme placering og egne størrelser (fx Tough Cases' 5 forsider over 92 modeller) deler ét design som plakaternes formater, med linket `shape:<placering>`.
  - Masteren er siden med flest modeller.
  - Standardtilpasningen er "Fyld feltet"; "Hele designet inden for" kan vælges pr. side.
  - En form kan få "Eget design" og tilbage til "Fælles design (alle modeller)".
  - En kopi laves kun til en form, hvor en af modellerne er valgt.
  - Fluebenet "Fælles design på tværs af former" på grundproduktet slår det fra.
- **Skabeloner (valgfri):** sektionen "Skabeloner til modellerne" på et Printify-grundprodukt tager et link til ZIP'en fra Printifys produktside (`https://images.printify.com/api/catalog/<24 hex>`) eller ZIP'en selv.
  - En fil hører til en model, når navn og pixelmål passer. Admin ser "Skabeloner: X af Y modeller" og listerne over modeller og filer uden match.
  - "Fjern skabeloner" sletter dem.
  - I designeren vælger creatoren "Skabelon: <model>" eller "Ingen skabelon". Skabelonen tegnes over printfeltet (multiply) og er aldrig i en fil.
- **Se det færdige produkt pr. model:** har grundproduktet formgrupper, har dialogen et valg "Model" blandt de valgte størrelser.

## Design og tjek pr. telefonmodel med egne figurer (fase 84, ADR-146, 2026-12-22)

Afløser formgrupperne og skabelonvisningen fra fase 83 på nye importer.

- **Modelside:** et Printify-produkt, hvis modeller har printfelter i flere former (fx Tough Cases), får én side med alle modeller. Siden er så bred som den bredeste model og så høj som den højeste.
- **Designeren:**
  - creatoren designer én gang på hele siden og vælger en model i listen (✓ passer, ⚠ noget skal tjekkes);
  - modellens ramme vises over printfeltet: det, modellen ikke trykker, er skygget, kamerahullerne er grå, og den sikre afstand er en rød stiplet linje;
  - "Zoom", "Vandret" og "Lodret" flytter rammen for den valgte model, og "Fyld modellen igen" nulstiller;
  - ⚠ betyder tekst eller et element under kamerahullet eller tættere på kanten end den sikre afstand. En baggrund, der dækker hele rammen, er i orden;
  - en model uden godkendt figur vises med et simpelt omrids.
- **Figurer (admin, "Figurer pr. model"):**
  - efter en import måles hver model uden figur automatisk: et midlertidigt produkt hos Printify med et måledesign, hvis billede forfra læses uden AI. Produktet slettes igen;
  - ældre modeller uden billede forfra måles på billedet "forfra og fra siden", skåret til bagsiden;
  - en usikker måling giver "Mangler figur (målingen var usikker)" med de tjek, der fejlede; en model helt uden brugbart billede giver "Mangler figur (intet billede forfra)";
  - omrids og kamerahuller tegnes som rene afrundede rektangler, når de passer; ellers følges det målte omrids;
  - admin godkender de valgte eller alle, måler igen (de valgte eller alle) og kan tegne en figur selv: omrids og huller som afrundede rektangler i mm, evt. med en anden models figur som start. Admins egen figur er godkendt med det samme og erstattes aldrig automatisk;
  - Printifys ZIP med skabeloner kan stadig læses; hver fil spores til en figur, som venter på godkendelse.
- **Egne skabeloner (kun admin):** under "Figurer pr. model" kan hver model hentes som PNG og SVG, og "Hent alle skabeloner (ZIP)" giver dem alle. Skabelonerne har modellens printstørrelse ved 300 dpi og ingen tekst, og de tegnes ud fra figurerne, så alle modeller har en, også dem Printifys ZIP mangler.
- **Wrap around:** "Printet går rundt om kanten" (Automatisk, Ja eller Nej) på grundproduktet. Med wrap er området uden for omridset lyseblåt i designeren og skabelonerne, fordi det trykkes på kanten, og noten siger det til creatoren.
- **Print og mockups:** printfilen er hele siden. En ordrelinje får sin models ramme skåret ud (med creatorens zoom og flyt), og Printify får samme billede placeret pr. model til mockups og "Se det færdige produkt".
- **Fra fase 83:** et grundprodukt med formsider viser knappen "Flet formsiderne". Kladder flyttes til den nye side, når de åbnes; allerede indsendte versioner beholder deres filer.

## Printfuls telefoncovers pr. model med Printfuls egne skabeloner (fase 86, ADR-150, 2026-12-23)
- **Import:** et Printful-cover (Tough, Snap, Clear, MagSafe til iPhone og Samsung) bliver én modelside pr. placering som Printify i fase 84. Hver model har sine printmål, og creatoren vælger modellen i dropdownen "Telefonmodel". Arket har skabelonens form, men den første models skabelon er ikke et lag.
- **Skabelon pr. model:** jobbet `PrintfulGuides` henter hver models egen skabelon fra Printful (GET, kun `files.cdn.printful.com`), skærer den til printfeltet og gemmer den som vores egen PNG. Et foto af det flade produkt bruges ikke. Admin ser "Skabeloner: x af y modeller", hvilke modeller der mangler en, og knappen "Hent skabeloner igen".
- **Designeren:** skabelonen vises over modellens ramme (kanten skraveret, det sikre printområde stiplet, kamerahullet gråt) med vores egne labels "Sikkert printområde" for enden af den stiplede linje og "Kant på cover" ved det skraverede felt. Der er ingen ✓/⚠-tjek. Skabelonen kommer aldrig i print- eller mockupfiler. En model uden skabelon får det simple omrids fra fase 84.
- **Mockups:** Printful får den første valgte models variant og printfilen skåret til modellens ramme med creatorens zoom og flyt.
- **Gamle covers:** et cover importeret før 2.22.0 lægges sammen med knappen "Læg sammen til én side med modeller". Kladder flyttes, når de åbnes, og produkter i shoppen beholder deres filer.
- **Billeder pr. model (fase 89, ADR-153):** hver valgt model får sin egen mockup af hovedmockuppen som billede af sine variationer i butikken. Den første model viser farvens billeder. Jobbet `PrintfulModelPhotos` laver hver models blanke billede til "Se en model" i kataloget. En model, Printful afviser, viser farvens billede.

## Gelatos miljøbilleder på plakater (fase 53, ADR-117, 2026-11-21)

Gelato-skabelonen kan have flere mockup-scener. Fine Art Poster har en stue med plakaten på væggen og den flade plakat, og Gelato laver ét billede pr. scene.
- **Importen** gemmer for hver formatside, hvor i Gelatos billedliste de andre scener ligger (`scenes` i leverandørdata, fx `[0]`). Siden designes på det flade billede (`slots`). Plakater importeret før 2.3.0 (stg) skal importeres igen.
- **Ved indsendelse:**
  - hver brugt formatside på en valgt retning får sit eget skjulte Gelato-produkt med én variant (gruppens største størrelse i sidens retning) og sidens printfil;
  - højst 4 produkter oprettes pr. kørsel. De polles hvert 30. sekund, højst 40 gange.
- **Billederne:**
  - Gelatos billeder på scenernes pladser gemmes som `_scene-<n>` pr. retning ved siden af browserens billeder, som aldrig erstattes;
  - på admin-siden hedder de "Miljø 1 (Lodret)" osv.
- **Godkendelse:** designet kan ikke godkendes, mens billederne laves (`running`). Fejler en side, bliver tilstanden `failed`, de andre siders miljøbilleder bliver, og admin får mailen. Designet kan så godkendes.
- **Shoppen:**
  - miljøbillederne står i galleriet efter de flade billeder;
  - variationsbillederne er de flade;
  - på et live produkt kan creatoren vælge "Miljø n" som hovedbillede;
  - miljøbilleder tilbydes ikke til "Billeder uden baggrund".
- **Gelato-butikken:** hvert produkt bliver liggende (Gelato har intet slettekald). En indsendelse med alle størrelser i begge retninger giver 16.

## Baggrundsfarve på AOP-produkter (fase 33, ADR-095, 2026-11-07)

Admin markerer et grundprodukt med "Baggrundsfarve (AOP)". Kun på de produkter har designeren fanen "Baggrund".

- **Fanen:** creatoren vælger en farve (16 standardfarver, Hex, farvevælger, RGB eller CMYK) og trykker "Brug farven". Den gælder den viste side eller alle sider ("Alle sider", sat som standard). "Fjern baggrund" fjerner den igen.
- **Lærredet og printfilen:** farven dækker hele printområdet og ligger altid bagerst.
- **Pris:** en side med kun farve printes, men koster ikke som et ekstra område.
- **Broderede sider** har ingen baggrund.
- **Duplikér lag:** knappen i lagpanelet laver en kopi af et lag lige over det, lidt forskudt, ulåst og vist. Den gælder alle grundprodukter og følger loftet på 100 elementer pr. side.

Funktionen bygger på projektejerens Lumise-snippet (31658), men er bygget direkte i designeren.

## All-over-produkter og Printful v2 (2026-10-31, eksperimentel)
- **EU først:** kataloget filtrerer på Europa og levering til Danmark, og kun varianter på lager i Europa tilbydes. Regionen "Europe" er Printfuls salgsregion og er ikke et løfte om produktion i EU. Afsenderlandet kan kun ses pr. forsendelse.
- **Fladt design:** et all-over-produkt har intet foto at måle på. Creatoren designer på syemønsteret, én side pr. del, og skal fylde delen ud til kanten. Mønsteret ligger over designet med et slør uden for delen, som hos Printful.
- **Mockups:** når designet sendes til godkendelse, får Printful alle brugte dele i én opgave og syr dem sammen. Hver side får billedet fra sin mockup-stil (Front, Back, Left, Right). En del uden design bliver hvid.
- **Printfil:** JPEG på hvid baggrund. 4200 × 5400 px er for meget til en PNG af et foto.
- **Printmål, der skifter med størrelsen** (puder): ét grundprodukt pr. gruppe af størrelser.
- **v1 som reserve:** bruges, når v2 fejler, ikke ved 429. En all-over-import kræver v2. Importens egne markør-kørsler bliver på v1, for v2 afviser en fil, hvis form afviger mere end 2 % fra printområdet.
- **Strik** (`knitwear`) tilbydes ikke endnu.
- **Tekster på mønsteret:** kommer fra Printfuls ældre skabeloner (`GET /mockup-generator/templates/{id}`) og er en del af billedet. De er på engelsk på alle sprog, og Printfuls API har ikke dansk (`da_DK` giver 400), så en dansk forklaring står under designfladen. Mønstre hentet før 2026-10-31 har ingen tekster og kræver en ny import.
- **Se det færdige produkt:** på Printful-produkter sender creatoren kladdens filer og får rigtige billeder i første farve, før designet sendes til godkendelse. Dialogen viser en ventemarkør, mens billederne laves, og nævner ingen leverandør. Der gemmes intet hos Printful, og kladden ændres ikke. Printfuls grænse er 2 opgaver i minuttet for en butik uden ordrer. Fra fase 64 vises knappen også under "Se som creator".
- **Valgte fotos:** når admin opretter et Printful-grundprodukt, vælges de mockups (fx "Men's", "Flat", "Ghost"), Printful laver af hvert design, grupperet efter stil og højst 8. De bliver produktets billeder i butikken pr. farve, og browserens mockups for den farve fjernes. Printful viser ingen billeder af stilene på forhånd, så valget sker ud fra navnet. Hvilke fotos der laves, kan ikke ændres på et eksisterende grundprodukt, men det kan deres rækkefølge. Leverandøren nævnes aldrig for creators og kunder.
- **Rækkefølge:** creatoren vælger kun farvernes rækkefølge, med pile i popuppen ved "Send til godkendelse" (ADR-098), og butikken viser dem sådan: den første farve giver produktets første billede. Fotoenes rækkefølge sætter admin under "Mockuppernes rækkefølge" på grundproduktet, og den kan ændres når som helst. Det første foto er hovedbilledet, rækkefølgen gælder for hver farve, og den bruges til designs, der sendes bagefter, og til "Se det færdige produkt".
- **Syninger:** på all-over-produkter med flere syningsfarver vælger creatoren under Produkt mellem de farver, Printful tilbyder (hvid, sort, klar). Uden valg bruges den første. Valget følger med mockups og "Se det færdige produkt", og admin ser det under Designs, på ordrelinjen og i produktets boks, for produktionen er manuel. Et ældre all-over-grundprodukt henter sine syningsfarver hos Printful, første gang designeren åbnes.
- **Mockup-PSD (kopper og lignende, eksperimentel):** en side kan få en PSD med smart objects som mockup. Admin vælger filen under "Mockup fra PSD eller Affinity" på siden, og den læses kun i browseren. Smart objects med "design" i navnet får printfilen: "højre" eller "right" viser den højre ende, "venstre" eller "left" den venstre, og andre viser midten. Udsnittet er lige så højt som printfilen og har smart objectets form. Lagene omkring designet samles i ét billede, og bøjningen gemmes som tal. Når creatoren sender et design, tegner browseren mockuppen i højst 2000 px og bruger den for hver farve. Skabelonen (design-PNG'en) bruges stadig til at designe på. Effekter, lagmasker og justeringslag tegnes ikke og nævnes ved importen. I en Affinity-fil er placerede dokumenter designet (dem med "design" i navnet, hvis nogen har det). Med fluebenet "Lad creators se denne mockup" får creatoren knappen "Se det færdige produkt" på produktet: mockuppen tegnes i browseren af designet, som det står, og der gemmes eller sendes intet.
- **Printområde:** admin tegner printområdet på skabelonen med musen under siden og flytter det ved at trække inde i det. Tallene i felterne følger med og kan stadig skrives ind.
- **Notis i designeren:** feltet "Notis i designeren" på grundproduktet vises for creators, mens de designer produktet, fx om at flere produkter kan samles i én listing. Tomt felt viser intet, og en ændring gør ingen designs forældede.
- **Pris pr. størrelse:** fluebenet "Forskellig grundpris pr. størrelse" på grundproduktet giver en tabel med et prisfelt pr. størrelse. Størrelsens navn sendes som værdi ved siden af prisen, så navne med anførselstegn (fx `8x12"`) virker. Uden flueben har alle størrelser samme grundpris, og et tomt felt bruger grundprisen. Procent regnes af hver størrelses pris, et fast beløb er ens for alle, og prisen for ekstra designområder er ens. Butikken får prisen pr. variant, creatoren ser kundeprisen pr. størrelse i designeren, og hver ordrelinje afregnes efter sin størrelse. Kan størrelsen ikke findes, bruges den højeste grundpris, så virksomheden aldrig får for lidt. En ændring når butikken i baggrunden som en ny grundpris, og et produkts pris i oversigten er stadig grundproduktets almindelige pris.
- **3D:** Printfuls 3D-visning er ikke en del af API'et. Den indlejrede designer (EDM) kræver en aftale med Printful og beskriver ingen 3D-visning, og den ville erstatte vores designer.

## Prodigi (ADR-084, kataloget afprøvet mod Prodigi 2026-11-08, mockups 2026-11-28)
- **Status:** koden ligger bag afbryderen "Prodigi". Kataloget er afprøvet med læsekald 2026-11-08. Upload og `mockups:fromConfig` er afprøvet i live og sandbox 2026-11-28 (fase 62).
- **Nøgle:** indsæt nøglen, som Prodigis dashboard viser den (et UUID). Pluginet sender den som `live_<nøgle>`. En nøgle fra sandkassens dashboard indtastes med `sandbox_` foran.
- **Grundprodukter:** alle produkter, uanset hvor de produceres (projektejerens aftale med Prodigi, 2026-11-08). Kataloget har hverken fotos eller farvekoder, så creatoren designer på et hvidt ark, og admin retter farverne.
- **Hele kataloget (fase 78, version 2.15.0, ADR-137):** et Prodigi-produkt er ét grundprodukt med alle sine SKU'er.
  - **Størrelser:** SKU'ens `attributeOptions.size` (tøj er én SKU i alle størrelser), ellers `sizeLabel` eller `attributes.size`, sorteret med `SizeOrder`.
  - **Kombinationer:** de andre valg, der varierer (ramme, glas, passepartout, kant, papir, stil …), lægges sammen med farven, fx "Sort / Ingen passepartout". Aksens navn er fx "Farve / Passepartout". Prodigis koder får læsbare navne ("bap" er "Budget art paper"), og et valg, som et andet altid afgør (papirets vægt), udelades.
  - **Formatsider (ADR-115):** har størrelserne forskellige trykmål, deler værdier med ens mål sider, og størrelser med samme form (inden for 1 %) bliver én formatside med den største størrelses mål. Grupperingen deles med Gelato (`FormatGroups`). Designeren viser mere end 8 sider i en rullemenu.
  - **Robusthed:** en SKU uden trykområde springes over. Et trykområde helt uden mål får SKU'ens mål (vægstickers), mens et med kun det ene mål udelades (dagbøgernes ryg, hvis bredde afhænger af sidetallet). Et produkt uden SKU'er får sin egen besked.
  - **Grænser:** 500 værdier, 1.000 størrelser, 200 formatsider, 5.000 mm og printfiler op til 12.000 px og 64 megapixel (dpi sænkes ned til 72). Det, der ikke kan være der, udelades og tælles; i kataloget 2026-12-11 er det 5 SKU'er (rullet lærred over 9 m² og 5 m gavepapir).
  - **Varianter:** kun de par af værdi og størrelse, Prodigi laver, bliver varianter. Creatoren kan vælge op til 2.000 (`design_variations` over det), og godkendelse og prisændringer skriver dem 200 ad gangen. Ens udseende tegnes én gang (glas og passepartout ses ikke).
  - **Genafspilning 2026-12-11:** af 273 produkter gav 266 et brugbart grundprodukt. De 6 uden SKU'er og ansigtsmasken uden trykområde afvises.
- **Mockups (fase 62, version 2.7.0):** efter indsendelse sendes printfilen til Prodigi, og der laves én mockup pr. side og SKU med `mockups:fromConfig`. Bagefter slettes mockup og fil igen.
  - **Farver:** farver, der deler en SKU (fx tøj), deler mockuppen. Den viser Prodigis egen farve, ikke nødvendigvis den valgte (projektejerens valg 2026-11-28).
  - **Ingen mockup hos Prodigi:** svarer Prodigi 422 `mockup_unavailable`, beholder siden creatorens egne billeder. Det tæller ikke som en fejl, og der sendes ingen mail. Det gjaldt fx Bella 3001-t-shirten i alle prøvede scener.
  - **Filen er ikke klar:** svarer Prodigi 409 `asset_not_ready`, spørges der igen efter 10 sekunder.
  - **Scener (trin 62.4):** under "Mockups fra Prodigi" på grundproduktet vælger admin Prodigis scener. Den første valgte erstatter sidens billede, og de andre bliver ekstra billeder i butikken. Uden valg bruges Prodigis standardscene. Er ingen valgt, bruges designerens billeder, og "Se det færdige produkt" vises ikke.
  - **Produktets egne scener (trin 78.4, ADR-137):** Prodigis API kan ikke liste scener. De kommer derfor fra projektejerens kortlægning (`prodigi-mockups/produkter-scener.json`), som plugin'et har i en kompakt udgave, `Providers/prodigi-scenes.json`. Den bygges med `node bin/prodigi-scenes.mjs <produkter-scener.json> <varianter-scener.json> [variants.json]`. Når Prodigi tilføjer varianter, kører projektejeren `node opdater.js --alle` og `node liste.js` i `prodigi-mockups/` og derefter scriptet her (trin 79.8).
    - Kortlægningen har 50 produkter med navngivne scener (pr. SKU, hvor de afhænger af SKU'en), 24 med kun et antal og 195 uden mockups eller SKU'er.
    - "Hent billeder af det blanke produkt" prøver de listede scener på startfarvens SKU. For produkter med kun et antal prøves kandidaterne, indtil antallet er nået. De scener, Prodigi laver, gemmes som `prodigi_available`, og admin vælger blandt dem med danske navne (før billederne er hentet: blandt de listede).
    - Mockups bestilles kun for valgte scener, der er listet for varianten. Afviser Prodigi en scene (422) eller et trykområde (400) for en SKU, beholder siden creatorens billede, og det huskes for SKU'en (`prodigi_refused`, højst 500).
    - Et produkt uden mockups spørges aldrig. Et produkt, listen ikke kender, får kun standardscenen.
    - Hver side bruger en SKU i en størrelse, siden hører til, og en side med sin egen SKU får sine egne former.
    - Kortlægningens parametre (color, mountColor, wrap, orientation) kan ikke sendes, fordi `fromConfig` kun tager SKU, trykområde og scene.
  - **Oprydning:** en mockup overlever sin fil hos Prodigi, så den slettes for sig. Gemte produkter fra før 2.7.0 slettes stadig.
  - **Uden baggrund (fase 63, projektejerens ønske 2026-11-28):** Prodigis mockups er studiefotos på en lys grå baggrund (ca. #e8e8e7). De gemmes i butikken som PNG uden baggrund. Formen er fast pr. SKU, printflade og scene, så designet aldrig ændrer, hvad der skæres væk.
    - **Formen:** mangler grundproduktet en form, uploader opgaven et ensfarvet referencebillede (magenta) i printfilens størrelse. Det sker med direkte upload (`POST /assets` og `PUT` til Prodigis egen upload-adresse). Opgaven laver en mockup af referencen ved siden af designets, klipper den fra kanten (samme udklipning som Printify) og gemmer formen på grundproduktet (`prodigi_masks`). Referencen og dens mockup slettes hos Prodigi bagefter.
    - **Udklipningen:** hver mockup i scenen får formens gennemsigtighed og gemmes som PNG. Et lyst motiv ved produktets kant bliver derfor stående.
    - **Lyse produkter:** en pixel, der er mere end 16 lysere end baggrunden, hører altid til produktet. Prodigis baggrund er højst 12 lysere end gennemsnittet, mens hvid ligger 23 over (målt 2026-11-28). Et hvidt produkt bliver derfor ikke skåret væk. Lysegrå produkter tæt på baggrundens farve kan stadig miste kanten.
    - **Robusthed (review 63):** en form, hvis fil er forsvundet (fx en database kopieret uden filerne), laves igen. Kan formen ikke vurderes nu (fx for lidt hukommelse), prøves den igen med næste design. En reference, der ikke er færdig efter 12 runder (ca. 6 minutter), springes over, og designets mockups gemmes med baggrund. To sider på samme printflade deler én reference.
    - **Uden form:** en scene uden baggrund (tæt på) gemmes som "ingen form" og bliver, som den er. Kan formen ikke laves, eller har mockuppen en anden størrelse end formen, beholdes billedet med baggrund. Indsendelsen fejler aldrig på grund af formen.
    - **Forhåndsvisningen** ("Se det færdige produkt") beholder baggrunden, så den er hurtig.
    - **Admin:** under "Mockups fra Prodigi" står, hvor mange former der er gemt, og "Lav formerne forfra" sletter dem, hvis Prodigi ændrer en scene. Handlingen auditeres som en ændring af grundproduktet (`prodigi_masks`).
    - **Eksisterende produkter** får ingen nye billeder automatisk. Fanen "Billeder uden baggrund" under Forslag kan klippe deres studiefotos.
- **Før indsendelse (ADR-102):** "Se det færdige produkt" laver det samme for kladdens første farve og sletter alt hos Prodigi, når billedet er hentet. Har Prodigi ingen mockup, siger dashboardet det. Opgives det, sletter et job resten efter 30 minutter.
- **Katalog (ADR-102):** fanen "Prodigis katalog" viser hele kataloget som kort med søgning, kategori og sider (48 pr. side, cachet 12 timer). Der er ingen fotos i Prodigis katalog.
- **Prodigis svar om mockups (2026-11-04, ikke bygget):** Prodigi anbefaler `POST /assets/{assetId}/mockups:fromConfig`. Det passer til vores flow: vi laver selv designet og printfilen og beder kun Prodigi om billedet. Svaret siger "v4", men endpointet findes kun i v5 (offentlig specifikation `https://www.prodigi.com/print-api/docs/openapi.yml`, version 5.0.0).
  - **Nøgle:** `X-API-Key` med `sandbox_<nøgle>` eller `live_<nøgle>` på `https://api.prodigi.com/v5`. `test_`-nøgler virker ikke. Sandkassen deler assets og gemte produkter med live-kontoen, så alt, vi sender, skal slettes igen.
  - **Asset først:**
    - enten `POST /assets:ingest` med en offentlig `https://`-URL (Prodigi afviser private og interne adresser, så det virker fra stg, ikke fra Local);
    - eller `POST /assets` med filnavn, type og størrelse og derefter `PUT` af filen til den returnerede `uploadUrl`, højst 100 MB.
    - Assettet får status `pending`, `processing`, `ready` eller `failed`.
  - **Mockup:** `mockups:fromConfig` tager kun `catalogueVariantId` (påkrævet), `printArea` (påkrævet) og `scene` (valgfri, standard `default`).
    - Der er **ingen placering eller skalering**. Assettet skal være den færdige printfil til hele printfladen, som designeren allerede laver.
    - Én mockup pr. side og farve er derfor ét kald pr. side og katalogvariant.
  - **Asynkront:** svaret er `202` med en mockup med `status` `pending`, `processing`, `completed` eller `failed`.
    - Vi skal polle `GET /assets/{assetId}/mockups/{mockupId}`, indtil den er `completed`.
    - Billedet ligger i `result.url` med `widthPx` og `heightPx`, eller hentes via `…/download` som PNG eller JPEG.
    - Mockups og assets kan slettes med `DELETE`.
  - **I forhold til i dag:** koden bruger `mockups:fromProduct`, som kræver, at vi opretter et gemt produkt, binder filen og sletter produktet igen. `fromConfig` springer det gemte produkt over: færre kald, mindre at rydde op og ingen produkter i Prodigi-kontoen. Kun assettet og mockuppen skal slettes.
  - **Stadig uvist:**
    - hvilke scener der findes (specifikationen har ingen liste over scener);
    - om tøj og andre produkter understøtter mockups;
    - om mockups koster penge;
    - hvor længe `result.url` virker;
    - om printfladens navn er det samme som katalogets `printAreas`.
  - **Grænser:** 1.000 kald i timen pr. nøgle med `Retry-After` efter `429`, som i ADR-084.
  - **Gennemgang mod vores behov (2026-11-04, Prodigi bad om eksempler):**
    - **Farve og andre attributer mangler:** én katalogvariant kan have flere kombinationer (`attributeOptions`, fx `color` på tøj og `framecolour` på rammer). Ordrer og gemte produkter sender `attributes` med, men `fromConfig` har kun `catalogueVariantId`, `printArea` og `scene`. Vi kan derfor ikke vælge farven på en mockup. Det er derfor, ADR-084 bruger et gemt produkt (`fromProduct`). Prodigi er spurgt.
    - **Andet til Prodigi:**
      - hvilke scener der findes pr. SKU;
      - om en side uden design vises blank på et produkt med flere printflader;
      - om gennemsigtighed i PNG bevares;
      - hvilke produkttyper der har mockups;
      - pris pr. mockup;
      - hvor længe `result.url` virker;
      - om polling tæller med i grænsen på 1.000 kald i timen.
    - **Gaming-måtter (projektejerens ønske 2026-11-04):** ifølge Prodigis offentlige produktside (`prodigi.com/products/technology/gaming/gaming-mats/`) er der tre SKU'er:
      - `GLOBAL-GAMINGMAT`, stor, 78,7 × 38 cm, produceret i UK;
      - `DESK-MAT-SML` og `DESK-MAT-MED`, produceret i US.
      - Dye sublimation på hvid neopren, én printflade og ingen farvevarianter, så `fromConfig` dækker mockups uden farveproblemet.
      - **Ingen af dem produceres i EU.** ADR-084 pkt. 3 kræver `EU` i `manufacturingRegions`.
      - **Beslutning 2026-11-04:** projektejeren tillader UK-produktion for gaming-måtter (statusnote på ADR-084), så `GLOBAL-GAMINGMAT` må tilbydes. US-SKU'erne er stadig udelukket. Told og moms ved levering fra UK er accepteret.
      - Importen tilbyder endnu kun `EU`. Undtagelsen bygges, når Prodigi genoptages.
      - **2026-11-08:** overflødig, for alle produkter tilbydes nu (fase 39). Alle fire måtter (`GLOBAL-GAMINGMAT`, `DESK-MAT-SML/MED/LRG`) produceres nu i både GB og US og har én printflade, `default`.
    - **Andre nyttige kald i Assets:**
      - `POST /assets/{id}/validate` tjekker opløsning og format mod variant og printflade (`resolution_low`, `aspect_mismatch`, `print_area_unfilled`);
      - `POST /assets` med `PUT` til `uploadUrl` lægger filen op uden en offentlig URL, så det også virker fra Local;
      - et gemt produkts binding (`POST /products/{id}/assets`) kan placere filen i mm (`x`, `y`, `width`, `height`, `rotation`) eller med `fillPrintArea`, `fitPrintArea` eller `stretchToPrintArea`.
  - **Gennemført i fase 62 (2026-11-28):** `fromConfig` er afprøvet, de tilladte kald i ADR-084 er opdateret med projektejerens OK, og mockup-flowet bruger `fromConfig`. `fromProduct` fejler stadig hos Prodigi (404).

## Opsætning af Printful og Gelato (projektejeren)
Nøglerne indtastes i Merch Dashboard → Produktdesigner → Indstillinger (Printful fra trin 30.12, Gelato fra 30.13). De gemmes krypteret og vises aldrig igen. Vejledningen herunder står også på Settings-siden.

**Printful** (ADR-081: kun katalog og mockups):
1. **Butik:** opret en konto på printful.com og en butik af typen "Manual order platform / API". Den må ikke være koblet til en webshop, så intet publiceres eller sælges via Printful.
2. **Token:** gå til Printfuls Developer Portal (developers.printful.com), og opret en **privat token** med adgang til **én butik** (den fra pkt. 1).
   - Med adgang til én butik skal vi ikke sende butiks-id. En konto-token kræver header'en `X-PF-Store-Id`.
   - **Scopes:** vi bruger kun kataloget (kræver intet scope) og mockup-generatoren (kræver en gyldig token). Vælg færrest muligt. Kræver portalen mindst ét scope, så vælg et skrivebeskyttet, fx `file_library/read`.
   - Vælg **ikke** `orders`, `sync_products` eller `webhooks`. Vi opretter aldrig ordrer eller produkter hos Printful.
3. **Merch Dashboard:** indsæt token'en i Produktdesigner → Indstillinger → "Printful API token", slå Printful til, og gem.
4. **Grundprodukter (fra review 30.15):** under Merch Dashboard → Produktdesigner → Grundprodukter → "Nyt grundprodukt" → "Fra Printfuls katalog" søger du på ord (fx "gildan tee") og/eller kategori og vælger produktet. Sæt flueben ved farver, størrelser og sider (forside og bagside er valgt på forhånd), angiv grundprisen inkl. moms, og vælg "Opret og importér".
   - Kladden oprettes straks. I baggrunden (et par minutter) renderer Printful produktet uden design i hver valgt farve og én gang med en farvet markør pr. side. Vi tager ét rent foto pr. farve og side og måler printområdet der, hvor markøren lander. Designeren viser altid produktets eget foto i den valgte farve; Printfuls skabelongrafik bruges ikke længere.
   - Tjek hvert printområde, og aktivér så grundproduktet. Fejler importen, står årsagen, det afviste kald og Printfuls egen besked på grundproduktet sammen med "Prøv igen", og du får en notifikation. "Vis leverandørens svar" viser Printfuls svar om produktet (uden token) til fejlfinding.
   - Printful henter vores gennemsigtige fil og markørfiler fra `wp-content/plugins/merchboard/assets/designer/`. Sitet skal derfor kunne nås fra internettet.
   - Et afvist kald (401/403) betyder, at token'en mangler adgang til butikken eller er udløbet; lav en ny med adgang til butikken fra pkt. 1.
   - Når et design på et Printful-grundprodukt sendes til godkendelse, laver Printful mockups (det tager typisk under et minut). Indtil da viser Designs creatorens egne mockups og kan ikke godkende. Fejler Printful, bruges creatorens mockups, og du får en mail.
   - Printful henter printfilen fra en kortlivet adresse på sitet. Det virker derfor kun på et site, Printful kan nå (devpage eller produktion), ikke på Local.
5. **Begrænsninger:** 120 kald pr. minut og 2–10 mockup-tasks pr. minut. Vi venter selv ved 429.

**Gelato** (ADR-082: produkt og mockups via én Gelato-skabelon pr. grundprodukt som "render-motor"):
1. **Butik:** opret en konto på gelato.com og en **ren API-butik** uden tilknyttet salgskanal (ikke Shopify eller Etsy), så produkterne aldrig publiceres. Notér butikkens id (`storeId`).
2. **API-nøgle:** gå til Developer → API Keys i Gelato-dashboardet, opret en nøgle, og kopiér den med det samme (den kan ikke ses igen). Nøglen giver adgang til ordrer, så den skal opbevares sikkert. Vi bruger den kun til skabelon-flowet.
3. **Skabelon pr. grundprodukt:** Gelato renderer kun produkter ud fra en skabelon. Under Templates laver du én skabelon af det katalogprodukt, du vil tilbyde:
   - vælg de farver og størrelser, creators må vælge imellem;
   - tilføj et **billedfelt pr. side** (fx forside og bagside), hver med **sin egen fil med sit eget navn** (fx `front.png`, `back.png`). Gelatos API finder et billedfelt på navnet, så en skabelon med to felter med samme filnavn afvises med en besked (ADR-131);
   - designet i skabelonen er ligegyldigt og vises aldrig: vi erstatter det altid med en tom fil og senere med creatorernes printfiler;
   - gem, og kopiér skabelonens **Template ID** fra dens adresse.
4. **Merch Dashboard:** indsæt nøglen i Produktdesigner → Indstillinger → "Gelato API key" og butiks-id'et i "Gelato store id", slå Gelato til, og gem.
5. **Grundprodukter (fra review 30.15):** under Merch Dashboard → Produktdesigner → Grundprodukter → "Nyt grundprodukt" → "Fra en Gelato-skabelon" indtaster du skabelonens Template ID og vælger "Hent". Gelatos API kan hverken vise skabeloner eller produktbilleder, så produktet vælges i Gelatos eget katalog, når skabelonen laves. Sæt flueben ved farver, størrelser og sider, angiv grundprisen inkl. moms, og vælg "Opret og importér".
   - Farver og størrelser tages fra katalogets attributter i hver variants `productUid` (ikke fra skabelonens egne navne), og varianterne genkendes på deres id. Omdøbning i skabelonen gør derfor intet.
   - I baggrunden opretter vi først et skjult produkt fra skabelonen med en farvet markør pr. side. Giver det et forhåndsbillede, opretter vi ét skjult produkt pr. farve med en tom fil i hvert billedfelt (et produkt hos Gelato har ét `previewUrl`). Printområdet måles på billedet, og farvekoderne måles på de rene fotos. Kun den side, forhåndsbilledet viser, får et foto; de andre udelades og nævnes på grundproduktet.
   - **Skabelonen skal (set på devpage 2026-10-30):** være et printet produkt med et navngivet billedlag pr. side og en rigtig mockup (t-shirt Gildan 5000 i DTG med mockup `new/flatlay/front` gav fotos i alle 13 farver på ca. 6 minutter). En broderet hue med et automatisk navngivet billedlag og kun `editor/front-embroidery` gav `active` uden billeder; importen stoppede så efter 10 minutter. Broderi skal virke (projektejerens krav 2026-10-30). Fem testprodukter på hue-skabelonen med forskellige filer og `fitMethod` gav heller ingen billeder, så filen er ikke årsagen. Da projektejeren valgte en standard-mockup i hue-skabelonen, gav Gelato fotos, og importen af den broderede hue blev færdig automatisk på stg 2026-10-30 (printområde 144 × 140 px, 38 × 37 mm). **Uden en valgt mockup laver Gelato ingen billeder, heller ikke for broderi.**
   - Printområdet følger det, fotoet viser: en hue med et lag på 132 × 84 mm viste kun 484 × 170 px på ombukket, så printstørrelsen blev 132 × 46 mm. Gelato klipper resten af laget væk.
   - **Broderi (fase 73, ADR-132):** Gelato syr markørerne i sine nærmeste trådfarver. På kasketten kom cyan tilbage hvid, og grøn kom tilbage olivengrøn, så siderne ikke kunne kendes på farven. En skabelon med flere sider, hvor mindst én er broderet, får derfor ét markør-produkt pr. side (`marker#<nummer>`), hvor kun den side har sin markør. Alt, der adskiller sig fra det blanke billede, tæller som den side.
   - Hver mockup-scene giver ét billede. Hver import laver ét produkt pr. farve plus markør-produktet (14 ved 13 farver), eller ét markør-produkt pr. side ved broderi, og de bliver i Gelato-butikken.
   - Tjek printområder og farvekoder, og aktivér så grundproduktet. Fejl, "Prøv igen" og "Vis leverandørens svar" virker som for Printful.
6. **Mockups:** hver indsendelse opretter et produkt i Gelato-butikken med én variant pr. valgt farve og printfilerne i billedfelterne. Billederne er koblet til varianterne, så hver farve kan få sit eget mockup på den importerede side. Det er ikke afprøvet endnu; en farve uden billede beholder creatorens mockup. Imens kan designet ikke godkendes. Fejler det, bruges creatorens mockups, og du får en mail. Produkterne bliver liggende i Gelato-butikken.

**Begge:** runtime-test kræver, at sitet kan nås fra internettet (devpage), fordi Printful og Gelato henter printfilen via en URL. Local kan ikke nås udefra.

## Technical implementation
Planen (ADR-080–082):
- **Modul:** `src/Modules/ProductDesigner/`.
- **Tabeller (migration 35):** grundprodukter, designer-produkter, versioner, filer, leverandør-tasks og kampagner.
- **Designeren** er bygget med Fabric.js (≥ 7.2, lazy) i `assets/src/dashboard/sections/designer/`.
- **Rendering:** printfiler og mockups renderes i browseren og valideres på serveren.
- **Anvendelse i WooCommerce:**
  - idempotent og kan genoptages via Action Scheduler;
  - variabelt produkt, farve × størrelse;
  - kobling med kilden `designer`.
- **Legacy-værn:**
  - markør i `ProtectedProductMeta::KEYS`;
  - `DesignerProductGuard`;
  - prisskrivning kun i `WooCommerceDesignerWriter`;
  - arkitekturtest.
- **Printful:** mockup-generator med kortlivet signeret URL til printfilen.
- **Gelato:** katalog og mockups via en Gelato-skabelon pr. grundprodukt (produkt oprettes i en ren API-butik hos Gelato).
- **Katalogimport (review 30.15):** `CatalogImport` (jobbet `merchboard_designer_import`, en lås pr. grundprodukt) med `PrintfulCatalog`/`GelatoCatalog` som `CatalogRenderer`. `ImageProbe` (PHP-udvidelsen GD) sammenligner det tomme og markør-renderingen og finder printområdet som afgrænsningsboksen for markørens farvetone. De statiske filer ligger i `assets/designer/` (`blank.png`, `marker-1.png` … `marker-6.png`). Fremdriften ligger i `import_state`/`import_data` (migration 38).
- **Baggrund pr. farve (review 30.15):** en side kan have et foto pr. farve (lagnøglen `background:<farve>`); designeren og mockups bruger farvens foto og farver ikke masken.

## Permissions
- Admin: `merchboard_manage_designer`.
- Creator: `CreatorContext` (ADR-007); kun egne produkter og filer.
- Under "Se som creator" kan kladder redigeres og (fra fase 64, projektejerens beslutning 2026-12-01) indsendes i creatorens navn. Fra 3.0.1 (projektejerens beslutning 2026-12-27) kan administratoren alt det i designeren, som creatoren selv kan, også skifte produktbillede, tage produkter ud af og ind i butikken, annullere en ændring og slette. Audit-loggen har admin som aktør og `impersonating` i konteksten.

## Known limitations
- Kopper vises fladt (ingen perspektiv eller kurve).
- Printful kan kun testes med en offentlig URL (devpage).
- Gelato-mockups kræver en skabelon i Gelatos dashboard pr. grundprodukt, og designs samler sig som produkter i Gelato-butikken.
- Katalogimporten er eksperimentel: Printful er ikke verificeret mod det rigtige API. Gelato-importen er afprøvet på devpage 2026-10-30 med en printet t-shirt; mockups fra Gelato efter indsendelse er ikke afprøvet med den. Størrelser er fælles for alle farver, også når leverandøren ikke har en størrelse i en farve. Den kræver GD på serveren og et site, leverandørerne kan nå. En side, hvis markør ikke kan ses på fotoene, udelades.
- Importens status opdateres af sig selv på grundproduktet. Baggrundsjobbet følger WP-Cron og kan køre langt sjældnere end hvert 30. sekund.
- Ordrer produceres manuelt.
- En browser skal tegne op til 7200 × 6225 px på leggings. Det er ikke testet med et stort foto.
- Prodigi er ikke afprøvet mod det rigtige API.

## Future improvements
- Perspektiv/kurve-warp til kopper.
- Et fuldt skabelonbibliotek.
- Automatisk produktion hos Printful/Gelato (kræver ny ADR).
