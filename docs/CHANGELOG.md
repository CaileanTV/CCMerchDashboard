# Changelog

Større ændringer: features, databaseændringer, arkitekturændringer, breaking changes og større bugfixes. Formatet følger [Keep a Changelog](https://keepachangelog.com/da/1.1.0/), og versionering følger [SemVer](https://semver.org/).

## [Unreleased]

## [3.2.0] - 2026-12-30

Ingen databaseændringer.

- **Tilføjet:** et grundprodukts side kan importeres fra en Affinity-fil (`.af`), ligesom fra en PSD (ADR-163). Har dokumentet en tegneflade pr. farve, fx "Navy Forside", udfyldes alle sidens farver og printområdet på én gang. `mb_*`-lag og mockups med et placeret design virker også. Filen læses i browseren og uploades aldrig, og designene i den kommer ikke med.
- **Ændret:** et farvefoto eller en tegneflade må altid afvige op til 5 px i bredden og højden fra sidens størrelse, også på små billeder (før kun 1 %). Er 1 % mere end 5 px, gælder 1 % stadig. Fotoet centreres, og printområdet fra en Affinity-fil flyttes med.
- **Rettet:** et lag, fx udskæringen med en hoodies snore, der er få pixels fra sidens størrelse, afvises ikke længere. Det tilpasses og centreres, når der gemmes, med samme grænse som farvefotos.
- **Rettet:** når en creators navn blev ændret med et godkendt kategoriforslag, beholdt creatorens designprodukter det gamle navn. Nu følger de med, i kladder, ventende og godkendte versioner og i butikken, ligesom når admin ændrer navnet på creatoren.
- **Rettet:** et produkt fra før et navneskift (creatorens eller grundproduktets) viser aldrig det gamle navn som creatorens tilføjelse, når det åbnes igen. Produkter, der allerede har et gammelt navn, rettes automatisk én gang efter opdateringen, også afviste designs og produkter i butikken.
- **Ændret:** to designprodukter, der hed det samme før et navneskift, får begge det nye navn. Før blev det ene sprunget over.
- **Rettet:** knappen "Brug på et andet produkt" stak ud over kortet under "Mine designs".
- **Ændret:** når et grundprodukt får nyt navn, får dets designprodukter automatisk det nye navn i baggrunden, også i butikken. Før skulle admin selv trykke på "Opdater produktnavne". Creatorens navn og tilføjelse bliver. Knappen findes stadig.
- **Rettet:** åbnede en creator en kladde, hvis gemte navn var skrevet anderledes end grundproduktets (fx "Zip Hoodie" og "Zip-Hoodie", eller et tidligere navn), stod hele det gemte navn i navnefeltet og kom med efter det nye: "Cai_TV Zip-Hoodie - Cai_TV Zip Hoodie". Feltet er nu tomt, når der ikke er skrevet noget, og ellers står kun creatorens egen tilføjelse. Navne, der allerede er blevet dobbelte, rettes, når designet gemmes, eller med "Opdater produktnavne" på grundproduktet.
- **Rettet:** farvefotos kan igen tilføjes til en side, der allerede er gemt. De blev målt mod printområdets størrelse i stedet for skabelonens og derfor afvist.

## [3.1.1] - 2026-12-30

Ingen databaseændringer.

- **Tilføjet:** visningen "Uden varenummer" over WooCommerces produktliste, med antal. Den viser alle produkter uden varenummer og dem, hvor varianter mangler et (med hvor mange).
- **Ændret:** et nyt varenummer kontrolleres altid mod alle produkter og varianter, også i papirkurven, og også når Easy Auto SKU Generator tillader ens varenumre.
- **Rettet:** når et navn, en anden kategori også har, godkendes igen, beholder kategorien sit link (`navn-2`) i stedet for at få det næste nummer.

## [3.1.0] - 2026-12-30

Ingen databaseændringer.

- **Ændret:** når en creators nye navn godkendes, følger produktkategoriens link med (ADR-161). Før stod det gamle navn stadig i linket. Gamle links viderestiller til det nye, også når administratoren selv retter kortnavnet på en creators kategori i WooCommerce.
- **Tilføjet:** designprodukter og designsamlinger får automatisk varenummer, når de oprettes, og hver variant får sit eget (ADR-162). Formatet følger indstillingerne i "Easy Auto SKU Generator for WooCommerce", som skal være aktivt. Designprodukter i butikken uden varenummer får et i baggrunden efter opdateringen. Eksisterende varenumre ændres aldrig.

## [3.0.6] - 2026-12-30

Rettelse. Ingen databaseændringer.

- **Rettet:** "Se det færdige produkt" og mockups af Printfuls telefoncovers (fx MagSafe Tough Case) fejlede siden 3.0.3 for nogle modeller. Printfuls katalog runder printfeltet af (5,71"), men Printful tjekker mod det præcise felt (5,7067"), så designet var 0,003" for bredt og blev afvist. Designet sendes nu med den mindste størrelse, kataloget kan være rundet af fra (0,005" mindre, under 0,13 mm). Det kan ikke ses.

## [3.0.5] - 2026-12-30

Rettelse. Ingen databaseændringer.

- **Ændret:** når "Se det færdige produkt" ikke kan startes, skriver loggen nu udbyderens eget svar og hvilket kald der blev afvist, for alle udbydere (før kun for Printify). Det skal vise, hvorfor Printful afviser preview af MagSafe Tough Case på live (2026-12-30, loggen sagde kun "printful_failed"). API-nøgler logges aldrig.

## [3.0.4] - 2026-12-29

Rettelse. Ingen databaseændringer.

- **Rettet:** Prodigis mockups af et design (fx musemåtten) endte som "Printudbyderen kunne ikke lave mockups", når Prodigi var længe om dem. Jobbet gav op efter 40 runder, og mens Prodigi lavede printfilens forhåndsbilleder, varede hver runde kun 10 sekunder, så det kunne slutte efter cirka 7 minutter. Nu venter det op til 30 minutter. Bliver nogle scener stadig ikke færdige, bruges dem, der blev færdige, og creatorens billede bliver stående for resten. Mockups fejler kun, hvis ingen af designets scener blev færdige.
- **Rettet:** Prodigi lavede aldrig forhåndsbilleder af designets printfil (testen på stg 2026-12-29: printfilen var modtaget, men "asset_not_ready" i 30 minutter), så der kom ingen mockups. Til mockups henter Prodigi nu en kopi af printfilen lagt på hvid baggrund uden gennemsigtighed og højst 3000 px på den lange led. Et sådant ark gav alle seks scener af musemåtten på cirka 20 sekunder. Ordrernes printfil er uændret. Har administratoren valgt "gennemsigtigt ark" for grundproduktet, sendes printfilen som før.
- **Ændret:** når Prodigis mockups opgives, skriver loggen, hvad der manglede: SKU, scene og status for hver mockup, der ikke blev færdig, eller printfilernes status hos Prodigi.

## [3.0.3] - 2026-12-28

Ingen databaseændringer.

- **Ændret:** mobilcovers har altid alle "farver" (finish, fx Glossy og Matte), så kunden kan vælge (ADR-157). Creatoren kan ikke slå nogen fra. En telefonmodel kan kun købes i de finish (og med den skærmbeskyttelse), den er importeret i. Reglen gælder nye designs, kopier og kladder, når de gemmes. Produkter i butikken får den manglende finish, næste gang de ændres og godkendes.
- **Ændret:** et design på et mobilcover laves altid til alle importerede telefonmodeller (ADR-159). Creatoren vælger ikke længere modeller; designeren viser kun, hvor mange der er med. Kladder får de manglende modeller, når de åbnes og gemmes.
- **Tilføjet:** creatoren kan vælge, hvilken telefonmodel produktets hovedbillede i butikken viser (ADR-160). Valget står under "Telefonmodeller" og ved hovedbilledet, når designet sendes til godkendelse.
- **Rettet:** Printfuls clear covers importeres med hver models rigtige designområde (ADR-158). Før blev printområdet målt på ét foto og brugt til alle modeller. Nu har de én side, hvor ét design passer til alle modeller, og hver model viser hele sit cover med kant, knapper og kamera oven på designet på en grå baggrund. Printfilen beholder det gennemsigtige. Clear covers, der er importeret før, skal importeres igen.
- **Rettet:** designet fylder nu hele printområdet på mockups af Printfuls telefoncovers. Før var det op til 1,2 % for lille, så der kunne ses en smal tom stribe til højre og i bunden. Printfilerne var rigtige.

## [3.0.2] - 2026-12-27

Ingen databaseændringer.

- **Ændret:** "Se som creator" virker nu også for aktive creators uden en tilknyttet WordPress-bruger, så en administrator kan rette deres produkter og oplysninger. En inaktiv creator skal stadig aktiveres først.

## [3.0.1] - 2026-12-27

Rettelse. Ingen databaseændringer.

- **Rettet:** under "Se som creator" kan en administrator nu alt det i produktdesigneren, som creatoren selv kan. Før blev det afvist med "Det lykkedes ikke. Prøv igen." at skifte produktbillede, sætte et produkt som kladde eller tilbage i butikken, annullere en ændring og slette. Loggen viser, at det var administratoren. Udbetalinger, aftalen, stamdata, forbindelser til platforme og hemmelige nøgler er stadig creatorens egne.

## [3.0.0] - 2026-12-27

Nyt udseende (fase 90 og 91), og en creator kan tages af hjemmesiden (fase 92). Ingen databaseændringer. Afløser testpakkerne 2.23.0 og 2.24.0, som ikke blev udgivet.

- **Tilføjet:** en administrator kan tage en creator af hjemmesiden og sætte dem tilbage (fase 92, ADR-156). Creatorens produkter bliver kladder, kategorien skjules for kunderne og fører til butikken, og rabatkoden er på pause. Merch-reklamen, `!merch`, Twitch-panelet, sub-rabatten og nye giveaways og gifts stopper. Intet slettes, og kun det, der var i butikken, kommer tilbage. Ordrer, saldo og udbetalinger er uændrede. Det afvises, mens der er åbne giveaways, gifts eller præmier, der ikke er brugt.
- **Tilføjet:** creatoren får besked (klokke og mail) med en valgfri note, ser det øverst i dashboardet og kan anmode om at gå live igen.
- **Ændret:** en creator, der ikke er live, kan ikke selv lægge et skjult design i butikken.

- **Ændret:** dashboardet ligner CCMerch.dk (fase 90, ADR-154): fonten Jost (ligger i pluginnet og hentes aldrig fra Google), petrol som hovedfarve, skiferblå overskrifter, runde knapper og kort med 16 px hjørner. Login- og tilmeldingssiden har samme farver og skrift.
- **Ændret:** temaerne er nu Lys, Mørk og Følg enheden, valgt med tre kort under Profil. De fem farvede mørke temaer udgår; et gemt farvet mørkt tema vises som Mørk uden at creatoren skal gøre noget.
- **Ændret:** menuen har navn og "Log ud" nederst, og topbaren har menu, logo og klokke.
- **Tilføjet:** Overblik har et velkomstbånd med status, rabatkoden bag et øje (den vises først, når man klikker) og "Lav et nyt design". Nøgletallene viser ændringen mod forrige periode og en lille søjlerække. Der er en graf over salg pr. dag med forrige periode stiplet, "Bedst sælgende", "Kræver opmærksomhed" (afviste designs og kladder) og "Seneste ordrer".
- **Ændret:** produktdesigneren har fået ny opbygning. Værktøjerne står som ikoner, og Lag er et værktøj for sig. De sjældne handlinger ligger i en ⋯-menu, og det valgte element har en værktøjslinje over lærredet. Sider, farver og zoom står under lærredet. På store skærme viger sidemenuen for designeren, og på telefon er værktøjerne en bundlinje med panelet som et ark.
- **Ændret:** pris og fortjeneste (inkl. moms, samme beregning) sættes i "Send til godkendelse". Designerens højre kolonne viser kun kundens pris; uden fortjeneste står der, at prisen er udregnet fra grundprisen.
- **Ændret:** Produkter vises som kort som i shoppen.
- **Ændret:** alertdesigneren er bygget som produktdesigneren (fase 91, ADR-155). Baren har status, Fortryd og Gentag, en ⋯-menu med Hjælp, Browserkilde og Designs, Afspil og Test alert. Værktøjerne (Merch alert, Variationer, Oplæsning, Tekst, Animation og Placering) står som ikoner med ét panel ad gangen. Lærredet ligger på et arbejdsbord og kan vises på en mørk stream, lyst eller gennemsigtigt. Den variation, der rettes, står over lærredet. Det gælder også den globale alert og standard-overlays i wp-admin.
- **Ændret:** merch-reklamen er bygget på samme måde. Baren har "Vis reklamen i min stream", Gemt/Ikke gemt, "Vis nu" og "Gem". Værktøjerne er Design, Produkter, Pille, Timing og Udseende, og forhåndsvisningen ligger på arbejdsbordet med OBS-linket under. "Nyt link" ligger under ⋯.
- **Rettet (testen på stg af 2.23.0):** menugrupperne Alerts og Community Features kunne ikke lukkes igen.
- **Rettet (testen på stg af 2.24.0):** på PC åbnede "Menu" i designerne telefonens menu i fuld bredde over siden. Nu lægger den sidemenuen hen over designeren fra venstre; et klik udenfor, Escape eller et valg i menuen lukker den.
- **Rettet (testen på stg af 2.24.0):** i designerne skulle man scrolle både på siden og i panelerne. På PC fylder de tre designere nu skærmens højde, og siden scroller ikke. Kun et langt værktøjspanel eller produktdesignerens højre kolonne scroller for sig. Produktet på lærredet skaleres også efter højden, og produktdesigneren har tre kolonner ned til 1200 px.
- **Ændret:** produktdesignerens knap "Send til godkendelse" hedder nu "Sæt pris og send til godkendelse", fordi prisen sættes i dialogen.
- **Ændret:** et tomt felt "Din fortjeneste" regnes som 0 kr. Prisen vises med det samme i stedet for "–" og "Angiv en fortjeneste på mindst 0.", og kladden gemmes med fortjeneste 0.

## [2.22.0] - 2026-12-23

Ny funktion. Ingen databaseændringer.

- **Tilføjet:** Printfuls telefoncovers pr. model (fase 86, ADR-150). Tough, Snap, Clear og MagSafe til iPhone og Samsung har én side med alle modeller som Printifys covers i 2.20.0. Creatoren vælger modellen i en dropdown og ser modellens egen skabelon over designet: kanten på coveret skraveret, det sikre printområde stiplet og kamerahullet gråt, med teksterne "Sikkert printområde" og "Kant på cover" ved stregerne. Ingen ✓/⚠-tjek på disse covers. Skabelonerne hentes efter importen, og admin kan hente dem igen. Mockups får den valgte models variant og printfilen skåret til modellens ramme. Covers, der er importeret før, lægges sammen med knappen "Læg sammen til én side med modeller", og kladder flyttes med. Modelnavne gemmes hele i stedet for de første 20 tegn.
- **Tilføjet:** kopiér designs mellem koblede covers (fase 87, ADR-151). Admin giver covers af samme slags samme covergruppe under "Koblede covers", også på tværs af udbydere. Creatoren bruger "Brug på et andet produkt" og "Hent design fra et andet produkt" på coveret. Designet fylder det nye cover med baggrundsfarve og modellernes rammer.
- **Rettet (testen på stg):** billederne af det blanke produkt, mockups og "Se det færdige produkt" på Printfuls covers fejlede for andre modeller end den, mockup-stilene blev valgt på (fx Tough Case for Samsung: "style_ids are not available for catalog variant"). Hver model har sine egne stil-id'er for de samme billeder. Nu sendes stilen med samme placering, kategori og vinkel, som modellens variant har. Stile uden begrænsning til bestemte modeller bruges kun af modeller, der ikke har egne. Billederne af det blanke produkt sender nu den fotograferede models eget printmål i stedet for det største af alle modeller ("Printfile width … cannot exceed print area width").
- **Tilføjet:** billeder pr. telefonmodel på Printful-covers (fase 89, ADR-153). Hver model får sin egen mockup som billede af sine variationer i butikken, og kataloget får "Se en model" med hver models blanke billede. Før viste alle modeller den første models billede.
- **Nyt (testen på stg):** i wp-admin står scenen og vinklen (fx "Lifestyle 2 / Front") under hvert billede af det blanke Printful-produkt. Creators ser det ikke. Billeder hentet før skal hentes igen med "Hent billederne fra udbyderen" for at få navnet.
- **Tilføjet:** Printful-mockups vælges på grundproduktet (fase 88, ADR-152). Sektionen "Mockups" henter de mockups, Printful kan lave af netop det produkt, og viser hvert navn én gang med "på X af Y størrelser". Valget kan ændres når som helst. Importformularen viser ikke længere listen.
- **Ændret:** hjælpeteksten under designfladen nævner ikke længere den stiplede ramme og det flade, syede mønster, som ikke passer til alle produkter.

## [2.21.1] - 2026-12-23

Opdatering uden nye funktioner. Ingen databaseændringer. Afløser testpakken 2.21.0, som ikke blev udgivet.

- **Ændret:** samme funktioner som 2.20.0. Det, der kun var med i testpakken 2.21.0, er fjernet igen. Versionen er højere end 2.21.0, så en side med testpakken kan opdateres direkte.
- **Rettet (testen på stg):** grundprodukter fra en kilde, som kun testpakken 2.21.0 kendte, gjorde listen over grundprodukter ulæselig ("Produktdesignerens data kunne ikke læses"), også når de var pensioneret. Nu springes de over.

## [2.20.0] - 2026-12-22

Ny funktion. Ingen databaseændringer. Afløser 2.19.0, som ikke blev udgivet.

- **Tilføjet:** design og tjek pr. telefonmodel med egne figurer (fase 84, ADR-146). Afløser formsiderne fra 2.19.0, som ikke blev udgivet. Produkter med flere former af printfelt, fx Tough Cases, har én side med alle modeller. Creatoren designer én gang, vælger en model og ser dens omrids, kamerahul og sikre zone. Rammen kan zoomes og flyttes pr. model, og ✓/⚠ viser, om tekst ligger under kamerahullet eller for tæt på kanten. Figurerne måles automatisk efter importen ud fra udbyderens billeder af et måledesign (uden AI), spores fra en ZIP med skabeloner eller tegnes af admin. Admin godkender dem under "Figurer pr. model". Ordrelinjens printfil skæres til modellens ramme. Grundprodukter fra 2.19.0 kan flettes til én modelside, og kladder flyttes med, når de åbnes. Admin kan hente vores egne skabeloner (PNG/SVG uden tekst, 300 dpi) for hver model eller alle som ZIP. Covers med tryk rundt om kanten (wrap around) vises med kanten markeret.
- **Rettet (testen på stg):** ældre modeller (iPhone 8–15, Galaxy S20–S23, Pixel 6/7) fik ingen figur, fordi Printify ikke har et billede forfra af dem. Nu måles de på billedet forfra og fra siden. Kanterne på målte figurer var takkede og er nu rene afrundede rektangler. En usikker måling viser, hvad der fejlede, og målene i mm vises rigtigt. Tryk "Mål figurer igen" efter opdateringen. Fotos taget lidt på skrå og en midterlinje, der afviger lidt, giver ikke længere "usikker". Knapper og porte langs kanten bliver ikke længere til huller, hjørnerne får den rigtige rundhed (kantede covers som S22 Ultra var for runde), og kameraøer med en blitz eller L-form tegnes som hos Printify (pille med rund blitz, L med runde ender) i stedet for ujævne. Den tilladte afvigelse følger linjernes afstand, så høje modeller som iPhone 17 Pro kan måles.

## [2.19.0] - 2026-12-22

Ny funktion. Ingen databaseændringer.

- **Tilføjet:** ét design på tværs af formerne på produkter med flere former af printfelt, fx telefonmodeller (fase 83, ADR-145). Designet fylder hver form automatisk, centreret, og en form kan få sit eget design. Valgfri skabeloner fra Printify (link eller ZIP) vises over printfeltet pr. model. "Se det færdige produkt" kan vise en valgt model.

## [2.18.0] - 2026-12-22

Ny funktion. Ingen databaseændringer.

- **Tilføjet:** billeder pr. model på Printify-grundprodukter, fx hver telefonmodel (fase 82, ADR-144). Kontakten "Billeder pr. model" er slået fra som standard. Admin sætter en prioriteret liste af vinkler, og hver model får den første vinkel, den har. Kataloget får et valg "Se en model", og hver variation i butikken får sin models billede. "Med skærmbeskyttelse" viser glas-bundtet eller modellen uden beskyttelse, aldrig emballagen.
- **Rettet:** "Se det færdige produkt" og butikkens mockups på Printify-produkter med flere former af printfelt, fx 5 på Tough Cases (projektejerens fund 2026-12-22). Alle formernes sider blev sendt som "front" til én variant, og det afviste Printify. Nu får hver variant kun siden til sin størrelse. En afvist preview logges med Printifys svar.

## [2.17.0] - 2026-12-22

Ny funktion. Schema-version 65.

- **Tilføjet:** et tredje valg på grundprodukter ud over farve og størrelse, fx "Skærmbeskyttelse: Uden/Med" (fase 81, ADR-143). Hver værdi har sit eget tillæg til grundprisen og kan nøjes med nogle størrelser. Kun de kombinationer, der findes, bliver til variationer i butikken. Creatoren vælger værdierne som standard; admin kan vælge "Alle produkter har alle værdier". Printify-importen foreslår valget ud fra modeller "with Screen Protector". Et højere tillæg på et grundprodukt, som creators designer på, venter 14 dage, og creatorerne får besked, som ved grundpriser.
- **Database:** migration 65 tilføjer `merchboard_designer_bases.extra_choice` og `merchboard_designer_versions.extras`.

## [2.16.5] - 2026-12-22

Rettelse. Ingen databaseændring (schema-version 64).

- **Rettet:** Printify-importen tog kun de første 60 størrelser med og skar navnene ved 20 tegn. WOYC's Tough Cases har 92 telefonmodeller i blank og mat, så de nyeste modeller (fx iPhone 18) og alle modeller "with Screen Protector" manglede, og to afskårne navne blev til ét. Nu kommer alle størrelser med under deres fulde navn (op til 60 tegn), og admin vælger dem ved importen som før. Et grundprodukt, der allerede er importeret, ændres ikke: importér produktet igen for at få de nye modeller.

## [2.16.4] - 2026-12-21

Mindre opdatering. Ingen databaseændring (schema-version 64).

- **Tilføjet:** Printify giver én adresse pr. producent, og den er ikke altid der, hvor produkterne laves. WOYC har adresse i USA og laver telefoncovers i Italien, så dens produkter manglede med "Kun producenter i EU". Admin kan nu på Printify-kataloget vælge et EU-land for en producent under "Producenter, der laver produkterne i EU". EU-filteret, kortene og producentlisten bruger landet i stedet for adressen, og "Brug Printifys adresse igen" fjerner valget.
- **Tilføjet:** kortet "Ønsk et nyt produkt" under Produktønsker linker til produktudvalget på ccmerch.alltextiles.dk (ny fane) og siger, at det ikke er alle de produkter, vi kan lave, og at andre ønsker er velkomne.
- **Test:** en integrationstest lod Twitch-udvidelsen stå slået til, så gifting-testen fejlede i nogle rækkefølger (release-kørslen for 2.16.2).

## [2.16.3] - 2026-12-21

Rettelser til giveaways. Ingen databaseændring (schema-version 64).

- **Rettet:** en vinder med et direkte giveaway-link (uden Twitch-login) fik ikke gavekoden i kurven og så ikke beskeden med koden, fordi WooCommerce-sessionen ikke var startet. Vinderen betalte derfor fuld pris. Sessionen startes nu, når linket indløses.
- **Rettet:** gavekoden blev kun lagt i kurven én gang. Tog vinderen den første variant ud og valgte en anden størrelse eller farve, kom koden ikke med igen, så den kun virkede på den første variant. Koden bliver nu i sessionen, til den er brugt, og lægges kun i kurven, når WooCommerce godtager den.
- **Tilføjet:** når produktets varianter koster forskelligt (fx en kop i to størrelser), vælger creatoren under "Dækker op til", hvilken variant giveawayen dækker. Prisen bliver den variants grundpris + 50 kr. Vinderen kan vælge alle varianter op til den pris og betaler selv forskellen for en dyrere.

## [2.16.2] - 2026-12-17

Rettelse. Ingen databaseændring (schema-version 64). Bygger på 2.16.1, som ikke er tagget endnu.

- **Rettet:** Printful afviste billederne af nogle produkter med små trykfelter (stg 17.12.: "Printfile width: 1.26 inches cannot exceed print area width: 1.2533333333333 inches"). Grundproduktet gemmer Printfuls trykfelt i hele mm, og 31,83 mm blev rundet op til 32 mm. Billedlaget sendes nu i printfilens form (Printful afviser også et lag med en anden form end filen, "File ratio was: 2.45"), så stort det kan være inden for det mindste trykfelt, de hele mm kan stå for, og centreret i det. Det bliver højst ca. en mm mindre. Det gælder både creatorens mockups og billederne af det blanke produkt.

## [2.16.1] - 2026-12-13

Fase 80 (ADR-142). Migration 64 (schema-version 64): kolonnen `creator_access` på grundprodukterne og tabellen `merchboard_designer_base_creators`.

- **Tilføjet:** hvert grundprodukt kan være åbent for alle creators (standard, som før), skjult for alle eller kun åbent for udvalgte creators. Admin vælger det under "Adgang for creators" på grundproduktets side, med en liste over creators, der kan søges i. Listen over grundprodukter viser "skjult for creators" eller antallet af udvalgte. De udvalgte gemmes, også når "Alle creators" eller "Ingen creators" vælges.
- **Ændret:** en creator uden adgang ser ikke grundproduktet i kataloget og kan ikke starte et nyt design, kopiere et design eller flytte et design til det. Kladder, indsendelse og "Ændr design" på det, creatoren allerede har lavet, virker som før, og produkterne bliver i butikken.

## [2.16.0] - 2026-12-12

Fase 79 (ADR-138–ADR-141). Ingen databaseændring (schema-version 63). Bygger på 2.15.0, som ikke er tagget endnu.

- **Ændret:** kun Prodigi-varianter, som projektejerens mockup-liste giver mockups, kan importeres og bruges. Produkter uden vises ikke i importlisten. De fravalgte varianter vises i admin med årsag, og ældre grundprodukter beholder deres varianter.
- **Tilføjet:** produktionssted for Prodigi (standard EU, så GB): i indstillingerne, i importlisten og på hvert grundprodukt, med tilstandene "Kun de valgte" og "Foretræk de valgte". Varianter uden for valget skjules for creatoren og i butikken, men slettes aldrig. Et pristilbud uden ordre viser, hvor Prodigi ville lave en variant til Danmark.
- **Tilføjet:** hver SKU kan slås til eller fra manuelt på grundproduktet, uanset produktionsstedet. Valget bliver stående, når stedet ændres.
- **Ændret:** Prodigis mockups laves på den SKU, der laves på det højest prioriterede sted, og på det trykområde, listen angiver. Ved afvisning prøves SKU'ens andre områder. En afvisning gælder kun den side, den skete på.
- **Ændret:** et tomt svar fra Prodigi på billederne af det blanke produkt prøves igen efter 10 min, 30 min og 2 timer. Timeout, 5xx, 429 og 409 prøves igen med stigende ventetid. Admin viser, hvor langt jobbet er, og hvornår der spørges igen.
- **Ændret:** grundproduktets leverandørdata skrives med compare-and-set, så to samtidige job ikke overskriver hinanden.
- **Tilføjet:** admin ser, hvad en Prodigi-import udelod: sider ud over seks, for store trykområder, formatgrupper ud over grænsen og en SKU-liste, der blev afkortet. Prodigis sider viser "Uden bleed".
- **Tilføjet:** grundproduktets side i wp-admin viser leverandørens billeder af det blanke produkt pr. farve med scenens navn, de samme som creatoren ser i kataloget. Et klik åbner billedet i fuld størrelse.
- **Tilføjet:** mens leverandøren laver billederne af det blanke produkt, viser grundproduktet en bjælke med hvor langt jobbet er og ca. hvor lang tid der er tilbage, regnet ud fra jobbets eget tempo. Den opdateres hvert 10. sekund, og siden genindlæses, når billederne er klar.
- **Rettet:** Prodigi kan lade en mockup stå på "processing" uden nogensinde at lave billedet. Det skete for notesbogens Angled i 15 minutter, også ved et direkte kald. Billederne af det blanke produkt venter nu kun ca. 10 trin på en scene og bruger derefter de scener, Prodigi blev færdig med, i stedet for at løbe ud i timeout. Ved timeout står Prodigis sidste status for hver scene i loggen og i statuslinjen.
- **Tilføjet:** diagnose af billederne af det blanke produkt. Grundproduktet viser, hvad leverandøren svarede trin for trin: arket, hver mockup, arkets status og hver scenes status, med tidspunkter. Ens svar samles i én linje med antal. Prodigi-grundprodukter har knappen "Test med synligt ark", der beder om de samme mockups af et farvet ark i stedet for det gennemsigtige. Det viser, hvad Prodigi gør færdigt. Testbillederne gemmes aldrig og slettes hos Prodigi.
- **Ændret:** arket til Prodigi-billederne af et blankt produkt i flere størrelser har nu trykfladen fra den SKU, der laves billeder af (A5 for spiralnotesbogen), i stedet for den største størrelses (A4). Det var ikke årsagen til, at notesbogens billeder aldrig blev færdige: Prodigi beskærer selv til trykfladen, og to prøver med A5-ark hang også.
- **Rettet:** Prodigi-billederne af spiralnotesbogen blev aldrig færdige. Prodigi gør aldrig mockups færdige af de kvadrerede notesbøger (NB-GRAPH, NB-GRAPH-A4), mens den linjerede (NB-LINED) er færdig på 20 sekunder med samme ark og kald. Det viste fem direkte prøver den 12.12. Er ingen scene færdig efter ca. 10 forsøg, skifter billederne til næste SKU af produktet (op til 2 gange) på samme ark, og den hængende SKU huskes på grundproduktet. Senere billeder og creatorernes mockups springer den over. Hænger alle en farves SKU'er, låner farven samme størrelse fra en anden farve (notesbogens omslag er det samme). Grundproduktet viser de SKU'er, der springes over, og diagnosen viser skiftet.
- **Ændret:** Prodigi-billederne af et blankt produkt laves som standard på et hvidt ark. Prodigi tegnede det gennemsigtige ark sort på notesbogen. Ved knappen "Hent billeder fra leverandøren" kan administratoren vælge "Ark til billederne: Hvid / Gennemsigtigt" pr. grundprodukt.
- **Rettet:** forhåndsvisningen af en kladde i dashboardet fejlede, når Prodigi ikke svarede inden for 15 sekunder på et mockup-kald, selvom Prodigi lavede mockuppen alligevel (stg 13.12.). Et kald uden svar, en 5xx eller en 409 får nu forhåndsvisningen til at vente lidt og spørge igen, højst 3 gange i træk. Mockups, som Prodigi lavede uden at svare, findes i assetets liste og genbruges i stedet for at blive lavet igen. Dem, ingen bruger, slettes bagefter. Det samme gælder creatorens mockups ved indsendelse.

## [2.15.0] - 2026-12-11

Fase 78 (ADR-137): hele Prodigis katalog som grundprodukter, med alle varianter. Ingen databaseændring (schema-version 63).

- **Ændret:** et Prodigi-produkt importeres som ét grundprodukt med alle dets størrelser. Tøj får alle størrelser, og ramme, glas, passepartout, kant og papir lægges sammen med farven, fx "Sort / Ingen passepartout". Har størrelserne forskellige trykmål, bliver de formatsider som Gelatos plakater, og designeren viser mange sider i en rullemenu. Eksisterende grundprodukter røres ikke.
- **Ændret:** SKU'er uden trykområde springes over i stedet for at afvise produktet, et trykområde uden mål får produktets mål, og et produkt uden SKU'er hos Prodigi siger det.
- **Ændret:** grundprodukter kan have op til 500 farvekombinationer, 1.000 størrelser og 200 formatsider, og tryk op til 5.000 mm. Printfiler må være op til 12.000 px og 64 megapixel. Printful, Gelato og Printify er uændrede.
- **Tilføjet:** creatoren kan vælge op til 2.000 varianter af et design. Dashboardet tæller varianterne og kan søge i lange lister. Godkendelse og prisændringer skriver varianterne i portioner på 200, og kun de kombinationer, Prodigi laver, bliver varianter.
- **Ændret:** farver, der ser ens ud (fx med og uden glas), tegnes én gang i kataloget og ved indsendelse.
- **Ændret:** Prodigis mockup-scener kommer fra projektejerens kortlægning af Prodigis produkter. "Hent billeder af det blanke produkt" finder produktets scener, admin vælger blandt dem med danske navne, og mockups bestilles kun for scener, varianten har. En scene, Prodigi afviser, huskes for SKU'en, og produkter uden mockups spørges aldrig. Hver side bruger en SKU i en størrelse, siden hører til. Grundprodukter fra før 2.15 (fx musemåtten) beholder de valgte scener, til billederne af det blanke produkt er hentet igen.

## [2.14.1] - 2026-12-08

Fase 77 (ADR-136). Ingen databaseændring (schema-version 63).

- **Ændret:** broderiets nærbilleder (broderiet alene, fx `_close-front-embroidery` på kasketten) kommer ikke længere på produkterne i butikken. De vises stadig i godkendelsen og i dashboardet. Produkter, der allerede er i butikken, får deres billeder skrevet om én gang efter opdateringen.

## [2.14.0] - 2026-12-08

Fase 74 (ADR-133), 75 (ADR-135) og 76 (ADR-134). Schema-version 63.

- **Tilføjet:** "Brug på et andet produkt" under "Mine designs" og i editoren. Et broderet design, fx tekst på en hue, bliver en ny kladde på et andet produkt fra samme leverandør, fx kasketten, i samme mm. Front lander på front. En side uden plads udelades, og et design, der ikke kan være der, gøres mindre, og creatoren får besked.
- **Tilføjet:** "Hent design fra et andet produkt" i editoren: et af creatorens andre broderede designs hentes ind på de samme sider i den åbne kladde.
- **Ændret:** digitaliseringsgebyret følger broderiet, ikke kun printfilen. Samme broderi på et andet produkt, også op til 10 % større eller mindre, koster ikke et nyt gebyr. Gebyrer fra før får broderiets form ved creatorens næste godkendelse.
- **Ændret:** Gelatos syede billeder virker nu også for designs broderet på flere sider, fx kasketten med front, bag og sider. Hver side får sit syede broderi som ekstrabillede, og den første side får Gelatos syede produktbillede. Gelato tegner kun produktet forfra, så bag og sider beholder deres egne produktbilleder. Gælder "Hent syede billeder", nye designs ved indsendelse og "Se det færdige produkt".
- **Tilføjet:** produktønsker. Under Produktdesigner → "Produktønsker" sender en creator ønsker om nye produkter (produkttype, beskrivelse, et link og ét billede, højst 5 pr. døgn) og følger deres status. Kun admin ser alle ønsker, på den nye fane "Produktønsker" under "Forslag", hvor samme ønske fra flere creatorer samles (+1) og besvares på én gang. Creatorerne får en klokke-besked ved svar og igen, når basisproduktet, ønsket laves som, bliver aktivt.
- **Database:** migration 62 tilføjer `content_shape` til digitaliseringsgebyrerne, og migration 63 opretter `merchboard_product_wishes`.

## [2.13.1] - 2026-12-07

Fase 73 (ADR-132). Ingen schemaændring.

- **Rettet:** en broderet Gelato-skabelon med flere sider, fx kasketten med front, bag og to sider, mistede sider ved importen. Gelato syr markørerne i sine egne trådfarver, så bagsidens markør kom tilbage hvid og højre sides blev læst som venstre. Hver side får nu sit eget markør-produkt og findes uanset trådfarven. Trykte skabeloner importeres som før.

## [2.13.0] - 2026-12-07

Fase 70 (ADR-129), 71 (ADR-130) og 72 (ADR-131): katalogfotos i alle farver, vægt pr. basisprodukt og opdaterede produktnavne. Schema-version 61.

- **Rettet:** billederne på kortene under "Mine designs" og billedet af et slettet design blev sendt som JSON i stedet for som billedet selv, så browseren viste et brudt billede (siden 2.10.0). De sendes nu som billedet, ligesom uploads.

### Fase 70: leverandørens katalogfotos i alle farver (ADR-129)

- **Ændret:** "Hent fotos fra leverandøren" laver fotos af det blanke produkt i hver farve, ikke kun startfarven. Kataloget viser hver farves egne fotos. Printful, Gelato og Printify bestiller alle farver i samme kald; Prodigi kan kun startfarven. Fotos fra 2.12 vises, indtil de nye er hentet.

### Fase 71: vægt pr. basisprodukt (ADR-130)

- **Tilføjet:** feltet "Vægt (kg)" på basisproduktet og vægtregler under Produktdesigner → Indstillinger, forudfyldt med projektejerens tabel. Et nyt basisprodukt uden vægt får reglernes forslag, og basisprodukter uden vægt får den én gang efter opdateringen og igen, når reglerne ændres.
- **Tilføjet:** vægten skrives på designerproduktet og alle varianter i butikkens vægtenhed, ved godkendelse og i baggrunden for produkter, der allerede er i butikken. Legacy-produkter røres ikke.
- **Database:** migration 61 tilføjer `weight_grams` til basisprodukterne.

### Fase 72: opdater produktnavne (ADR-131)

- **Tilføjet:** knappen "Opdater produktnavne" på basisproduktet giver alle dets designerprodukter basisproduktets nuværende navn, også i butikken. Creatorens navn og tilføjelse bliver. Klikket audit-logges.
- **Tilføjet:** en Gelato-skabelon, hvor flere trykområder har et billede med samme navn, afvises med en klar besked i stedet for at importere én side.

### Review af fase 70–72 (rettet før testpakken)

- **Rettet:** et job med katalogfotos regnes som hængt efter 30 minutter uden et trin, ikke 30 minutter efter start, så en lang hentning af mange farver ikke startes oven i sig selv.
- **Rettet:** fotos af en farve, som en ny hentning ikke laver, fjernes, og Printful-fotos uden kendt variant går til startfarven som før.
- **Rettet:** nye vægtregler starter udfyldningen forfra, også når en tidligere udfyldning er i gang, og udfyldningen overskriver aldrig en vægt, admin har gemt imens.
- **Rettet:** vægtreglernes længde tæller et linjeskift som ét tegn og tjekkes i den gemte form, så gyldige regler aldrig stille erstattes af standardreglerne.
- **Rettet:** Gelato-vagten tæller kun brugbare trykområder og sammenligner navne som tekst. "Opdater produktnavne" siger det, når ingen designerprodukter bruger basisproduktet.

## [2.12.0] - 2026-12-07

Fase 67 (ADR-127), 68 og 69 (ADR-128): retvisende broderibilleder og Gelatos syede billeder via kladdeordrer. Ingen schemaændring. Reviewet (fund rettet før testpakken).

### Fase 67: mere retvisende broderibilleder (ADR-127)

- **Tilføjet:** på et ventende design under Forslag kan admin uploade Gelatos syede billede fra Design Maker for hver broderet side og farve. Billedet bliver farvens hovedbillede og skaleres og beskæres fra midten til mockuppens størrelse. Vores tegnede nærbillede af den farve fjernes, og godkendelsen tager billedet med i butikken.
- **Tilføjet:** et billede på en broderet side, der ligner et foto (mange farvetoner), giver en advarsel i trådpanelet og ved indsendelse. Advarslen blokerer ikke. "Se det færdige produkt" siger, at et tegnet broderi kun er vejledende.

### Fase 68: Gelatos syede billeder til godkendte broderede produkter (ADR-128)

- **Tilføjet:** fanen "Broderibilleder" under Merch Dashboard → Forslag viser de broderede Gelato-produkter i butikken. "Hent syede billeder" (ét produkt) og "Opdater alle produkter" henter Gelatos ægte syede billeder via en kladdeordre: produktet med broderiet bliver farvens hovedbillede, og broderiet alene bliver farvens ekstrabillede i stedet for vores tegnede nærbillede. Billederne kommer direkte på produktet, også over admins egne, og "Fortryd" sætter de gamle tilbage. Kun produkter med broderi på én side; plakater og trykte produkter berøres aldrig.
- **Sikkerhed:** en kladde sendes altid til CCMerchs egen adresse, gennemføres aldrig og slettes bagefter, også efter en fejl. Klienten kan kun oprette kladder; der findes intet kald, der gør en kladde til en ordre. En kladde, der ikke kan slettes, prøves igen i baggrunden.
- **Tilføjet:** kontakten "Gelato-broderi" under designerens indstillinger (til som standard) stopper hentningen.

### Fase 69: Gelatos syede billeder ved indsendelse og i designeren (ADR-128)

- **Tilføjet:** et nyt broderet Gelato-design (én broderet side) får Gelatos syede billeder via en kladdeordre, før det kan godkendes. Pr. farve afløser produktet med broderiet den tegnede mockup, og broderiet alene afløser det tegnede nærbillede. Fejler Gelato, bliver de tegnede billeder, og "Lav mockups igen" prøver igen.
- **Tilføjet:** "Se det færdige produkt" i designeren viser Gelatos syede billeder af første farve i stedet for browserens tegning, når designet er på én broderet side. Kladden slettes, så snart billederne er vist.
- **Sikkerhed:** kladden slettes altid, også efter fejl, timeout, et tilbagetrukket design og en forhåndsvisning, der aldrig blev færdig. Kontakten "Gelato-broderi" stopper også dette.

## [2.11.0] - 2026-12-05

Fase 66 (ADR-126) og rettelsen af kategoriforslag. Ingen schemaændring. Reviewet (fund rettet før testpakken).

### Fase 66: digitaliseringsgebyret ved kassen (ADR-126)

- **Tilføjet:** køber en creator sit eget produkt med sin egen rabatkode, lægges et ventende digitaliseringsgebyr på ordren ved kassen som linjen "Digitaliseringsgebyr", med beløbet inklusive moms. Indtil ordren er betalt, er gebyret reserveret til den, så en anden kurv ikke også får linjen. Gebyret står derefter som betalt på ordren og trækkes ikke i saldoen. Var det trukket i saldoen i mellemtiden af en anden ordre, betales trækket tilbage. Annulleres eller refunderes ordren, venter gebyret igen. Uden koden virker alt som før.
- **Ændret:** fanen Gebyrer viser "Betalt på ordren (creatorens egen kode)" og linker til ordren, og teksten i designeren forklarer reglen.

### Rettet

- **Godkendte kategoriforslag blev ikke vist (projektejeren på live 2026-12-05):** et godkendt logo blev gemt på kategorien, men admin, shop og dashboard viste stadig det gamle. Godkendelsen skriver i en transaktion, og en anden forespørgsel kunne i mellemtiden lægge de gamle værdier i sitets vedvarende object cache, hvor de blev liggende. Efter hver godkendelse glemmes kategoriens cache nu, så de nye værdier vises. Det gælder alle felter og også godkendelser fra før go-live.

## [2.10.0] - 2026-12-01

Fase 65 (ADR-125). Schemaændring: migration 57–60. Reviewet (fund rettet før testpakken).

### Fase 65: katalog og "Mine designs" med billeder (ADR-125)

- **Tilføjet, katalog:** "Design et nyt produkt" er nu et gitter af kort. Hvert kort har et billede af det blanke produkt i standardfarven (eller admins eget katalogbillede), navn, laveste pris og farver.
- **Tilføjet, produktside:** et kort åbner en produktside med siderne i den valgte farve, farver, størrelser, priser og admins note. Først "Begynd at designe" opretter kladden, og kladden starter i den valgte farve.
- **Tilføjet, forudlavede billeder:**
  - Admins browser tegner billederne af det blanke produkt én gang, når grundproduktet gemmes, og fra listen for alle grundprodukter, der mangler billeder.
  - Creators henter kun de færdige billeder. Intet tegnes i creatorens browser.
- **Tilføjet, katalogbillede:** admin kan uploade, udskifte og fjerne et eget billede på grundproduktet (PNG eller JPEG, højst 2000 px, auditeret).
- **Ændret, "Mine designs":** "Mine designs" og "Katalog" er nu faner. Hvert design er et kort med hovedbillede, eller for en kladde et lille billede, der gemmes ved hver gemning og kun ses af creatoren.
- **Tilføjet, udbydernes billeder (projektejerens test på stg 2026-12-01):** kataloget viser udbyderens færdige produktbilleder af det blanke produkt i startfarven:
  - Printful (fx AOP) med de valgte mockup-stilarter;
  - Gelato (fx plakater) med miljøbilleder;
  - Prodigi (fx musemåtter) med scenerne;
  - Printify med de valgte kameraer.

  Billederne bestilles i baggrunden, når en import er færdig, og med "Hent billederne fra udbyderen" eller "Hent billederne til alle". Det, der laves hos Prodigi og Printify, slettes bagefter. De andre farver og egne grundprodukter viser de tegnede billeder.
- **Database:** migration 57 (`catalog_image`), 58 (`blank_images`) og 60 (`provider_photos`) på grundprodukter, og 59 (`draft_preview`) på designerprodukter.

## [2.9.0] - 2026-12-01

Fase 64: tre hasteopdateringer (ADR-075, ADR-080 og ADR-084). Ingen schemaændring. Reviewet (fund rettet før commit).

### Fase 64: tre hasteopdateringer (version 2.9.0)

- **Rettet, Prodigi:** et kald, der aldrig får svar (timeout eller afbrudt forbindelse), fik før designets mockups til at fejle med det samme og uden årsag i loggen (set på live 2026-12-01, version 56, 59 og 60). Nu logges årsagen (uden nøglen), kaldet prøves igen efter 30 sekunder, højst 3 gange i træk, og `fromConfig` venter op til 30 sekunder.
- **Tilføjet, "Lav mockups igen":** et ventende design, hvis mockups er fejlet, kan få dem lavet forfra fra Forslag. Det auditeres som `designer_mockups_restarted`. Printful og Gelato lukker nu deres åbne opgaver, når de fejler, så knappen virker med det samme (review). Teksterne siger nu "printudbyderen" i stedet for "Printful eller Gelato".
- **Ændret, "Se som creator":** admin kan sende et design til godkendelse i creatorens navn (før var det afvist). Designet lander i den normale kø, og audit-loggen nævner admin.

## [2.8.0] - 2026-11-29

Fase 63 (ADR-084) og en rettelse af katalogimporten under cron. Ingen schemaændring. Reviewet (fund rettet før commit).

### Fase 63: Prodigis mockups uden baggrund (ADR-084)

- **Tilføjet:** Prodigis mockups gemmes i butikken som PNG uden den lysegrå studiebaggrund. Udklipningen følger en fast form pr. SKU, printflade og scene, så designet aldrig ændrer, hvad der skæres væk.
- **Formen:** første gang en scene bruges, uploader opgaven et ensfarvet referencebillede (`POST /assets` + `PUT`, nyt tilladt kald kun til Prodigis egne værter) og laver en mockup af det. Formen gemmes på grundproduktet. Referencen og dens mockup slettes igen hos Prodigi.
- **Uden fejl:** kan formen ikke laves, eller har scenen ingen baggrund (tæt på), beholdes billedet, som det er. Indsendelsen fejler aldrig på grund af formen.
- **Admin:** "Mockups fra Prodigi" på grundproduktet viser antallet af gemte former og kan lave dem forfra (auditeret).
- **Uændret:** "Se det færdige produkt" beholder baggrunden.

### Rettet

- **Katalogimport kørt af cron:** en import, som Action Schedulers cron-kørsel afslutter (uden bruger), fejlede med `not_authorized`, fordi miniaturerne af udbyderens billeder blev gemt efter skiftet tilbage fra administratoren, der startede importen. Fejlen fandtes siden 2.3.0 og blev set på live 2026-11-28 (grundprodukt 5). På stg og i testene kørte jobbet med administratorens session. Nu gemmes miniaturer og stregtegninger også som den administrator. En ny integrationstest kører importen uden bruger.

## [2.7.0] - 2026-11-28

Fase 62 (ADR-084). Ingen schemaændring. Reviewet (tre fund rettet før commit).

### Fase 62: Prodigis mockups via `fromConfig` (ADR-084)

- **Ændret:** mockups fra Prodigi, både efter indsendelse og ved "Se det færdige produkt", laves nu med `mockups:fromConfig`: én pr. side og SKU. Pluginet gemmer ikke længere produkter, varianter og bindinger hos Prodigi. Det gamle `fromProduct` fejler stadig hos Prodigi (404).
- **Farver:** farver, der deler en SKU, deler mockuppen i Prodigis egen farve (projektejerens valg).
- **Prodigis svar:**
  - 409 `asset_not_ready` giver et nyt forsøg efter 10 sekunder.
  - 422 `mockup_unavailable` beholder creatorens egne billeder uden fejl og uden mail.
  - En forhåndsvisning uden billeder siger det i dashboardet.
  - Billedet til en `completed` mockup findes først 5–26 sekunder senere. Svarer billedets adresse 404, prøver pluginet igen ved næste kig i stedet for at fejle.
- **Scener (trin 62.4):** admin vælger Prodigis scener under "Mockups fra Prodigi" på grundproduktet: forfra, skråt, forfra med tastatur og mus, skråt med tastatur og mus og tæt på. Den første erstatter sidens billede, og de andre bliver ekstra billeder i butikken. Er ingen valgt, bruges designerens billeder.
- **Oprydning:** mockups slettes for sig, for de overlever deres fil hos Prodigi. Gemte produkter fra før 2.7.0 slettes stadig.

## [2.6.2] - 2026-11-27

Fase 61 (ADR-124). Ingen schemaændring. Reviewet (to fund rettet før commit).

### Fase 61: admin retter creatorens designerprodukter (ADR-124)

- **Admin:** afsnittet "Designerprodukter" på creatorens redigeringsside (`merchboard_manage_designer`):
  - omdøb tilføjelsen i produktets navn, også i butikken med det samme;
  - slet en kladde, der aldrig har været i butikken;
  - kassér en ændring af et produkt i butikken.

  Audit `designer_product_renamed`, `designer_draft_deleted_by_admin` og `designer_change_discarded_by_admin`.
- **Samme navn:** en creator kan gemme og indsende et produkt med et navn, som et andet produkt har, efter at have bekræftet det med "Brug samme navn" (`same_name` i `PATCH /me/designer/products/{id}`).

## [2.6.1] - 2026-11-25

Rettelse i designeren. Ingen schemaændring.

- **Rettet:** fontvælgeren i designerens egenskabspanel krympede til knappens bredde, så fontlisten var for smal til at læse. Den fylder nu hele rækken, og listen er mindst lige så bred som knappen og så bred som det længste fontnavn (højst 320 px).

## [2.6.0] - 2026-11-25

Fase 58, 59 og 60 (ADR-123). Schema-version 56. Reviewet (rettelser ed70391); stg-testen følger DEVELOPMENT "Release 2.6.0".

### Fase 60: placering og vinkel i designeren

- **Snap:** et element, der drejes på tegnefladen, falder på plads ved hver 45° (inden for ca. 5°).
- **Vinkelfelt:** "Vinkel (°)" i egenskabspanelet. Ét træk eller én indtastning er ét fortryd-trin. Feltet er låst for låste elementer og kliparts, der kun kan flyttes sidelæns.
- **Placering:** knapperne "Centrér vandret", "Centrér lodret", "Venstre", "Højre", "Top" og "Bund" bruger det drejede elements kasse og bevarer vinklen.
- **Kant på tekst:** afkrydsning, farve og tykkelse. Kanten tegnes bag bogstaverne, både på tegnefladen og i printfilen, og vises ikke på broderede sider.

### Fase 59: standardvariant ud fra hovedbilledet

- **I butikken** åbner et nyt designerprodukt på en valgt variant:
  - farve: grundproduktets faste farve, ellers farven på creatorens hovedbillede;
  - størrelse: den eneste størrelse, ellers grundproduktets faste størrelse, ellers ingen, så kunden vælger.
- **Skift af hovedbillede:** skifter creatoren hovedbillede på et produkt i butikken, følger den forudvalgte farve med uden en ny godkendelse.
- **Admin:** "Forudvalgt i butikken" på grundproduktet med en fast farve og størrelse. En ændring auditeres i `designer_base_changed` og giver ingen ny version.
- **Database:** migration 56 (`AddDesignerBaseDefaults`) giver `merchboard_designer_bases.default_color` og `default_size`. Eksisterende produkter får standarden ved næste godkendelse eller skift af hovedbillede.

### Fase 58: creatorens takkebesked på følgesedlen (ADR-123)

- **Profil:** kortet "Takkebesked på følgesedlen" med til/fra og en tekst på højst 300 tegn i 6 linjer, uden links. Én besked pr. creator, uden godkendelse.
- **Filter:** `apply_filters( 'merchboard_packing_slip_notes', array(), $order )` giver et følgeseddel-plugin én besked pr. aktiv creator i ordren: `{creator_id, name, text}`. Se [features/thank-you-note.md](features/thank-you-note.md).
- **Data:** creator-meta `thank_you_note`. Audit `thank_you_note_changed` logger kun de ændrede felter, aldrig teksten.

## [2.5.2] - 2026-11-24

Kritisk rettelse. Ingen schemaændring.

- **Rettet:** et design kunne ikke gemmes ("Designet indeholder noget, der ikke kan bruges …"), når et element var drejet mod uret og noget andet blev ændret bagefter, fx en tekst, der blev gjort større.
  - Tegnefladen omregnede en vinkel som −24° til −384°, og serveren tager kun −360° til 360°. Hver ændring læser alle elementer tilbage, så det drejede element fik den forkerte vinkel.
  - Vinklen gemmes nu altid mellem −180° og 180°. Fejlen fandtes også før 2.5.x.

## [2.5.1] - 2026-11-23

Fase 57 (ADR-122). Ingen schemaændring. Reviewet; runtime-testen sker på stg.

### Fase 57: fotos og printfelter fra Printify (ADR-122)

- **Automatisk opsætning:** med en Printify-butik til fotos henter en import ét foto pr. farve og side og måler printfelter og farvekoder. Det sker via et midlertidigt produkt, som slettes igen og aldrig udgives.
- **Indstilling:** feltet "Printify-butik til fotos" (audit `printify_shop`). Uden butik giver importen hvide ark som før.
- **Oprydning:** et midlertidigt produkt, Printify ikke ville slette, prøves igen ved næste import.
- **Rundt print:** en flaske eller et krus designes på et ark med hele printfeltet, ikke kun det, forsidefotoet viser.
- **Mockups fra Printify:** admin vælger visninger (Front, Back, Context 1 …) på grundproduktet. Printify laver dem af hvert indsendt design i hver valgt farve, og godkendelsen venter imens.
- **Rettet:** fotos fra Printify parres på kameraets navn, fordi kamera-id'et skifter pr. farve på nogle varer.
- **Hjælpelinjer:** på et rundt print viser designeren stiplede linjer og et lille billede af hver visning (forside, sider, bagside) under printfeltet, målt ved importen som i Printifys editor.
- **"Se det færdige produkt" for Printify:** creatoren ser Printifys mockups af kladden. Det tæller i dagskvoten.
- **Stregtegninger under linjerne:** som i Printifys editor viser designeren en stregtegning af hver visning med en grøn ramme om den del af printet, man ser derfra. Bagsiden står i begge ender med hver sin halvdel. Importen tegner dem selv ud fra Printifys fotos.
- **Rettet:** Printifys små fotos slettes nu med grundproduktet.

### Efter stg-testen 2026-11-24

- **Clipartens farver uden forsinkelse (fase 56):** før blev hele clipartet tegnet i fuld størrelse (op til 16 mio. pixels) ved hver musebevægelse i farvefeltet, så designeren hakkede og først indhentede ændringerne, når man slap. Nu gælder:
  - der tegnes højst én ændring pr. skærmbillede;
  - mens man trækker, tegnes clipartet i skærmstørrelse (22 ms mod 245 ms før);
  - når man slipper, tegnes det én gang i fuld størrelse;
  - de tegnede billeder fylder højst 256 MB.
- **Printifys butiksbilleder uden baggrund (fase 57):** Printifys studiefotos af et indsendt design, altså fotos på en lys, ensfarvet baggrund, gemmes nu som PNG uden baggrunden. Fotos i et rum eller på farvet baggrund er uændrede.
  - Printify kan ikke selv levere dem uden baggrund, så serveren skærer dem ud med samme regel som browseren.
  - En lys vare sammenlignes med samme foto i en mørk farve, så en hvid trøje ikke forsvinder. Om nødvendigt laver Printify en mørk farve, kun til sammenligning.
  - Godkendelsen venter, til alle fotos er skåret ud.
- **Hovedbilledet blandt de rigtige fotos (fase 57):** når et design sendes til godkendelse, viser "Primært produktbillede i shoppen" nu de rigtige fotos af designet fra Printify eller Printful, ikke kun de tegnede billeder (for flasken det flade ark).
  - Creatoren vælger farve og visning: forside, bagside, venstre side, højre side eller miljø. Det valgte foto bliver butikkens hovedbillede.
  - Hver farve tæller i dagskvoten, hver gang dialogen åbnes. Kan fotoene ikke laves, vises de tegnede billeder med en "Prøv igen"-knap.
  - Gælder grundprodukter fra Printful og fra Printify med visninger til butikken. Gelato og Prodigi bruger de tegnede billeder som før.
- **Rettet:** et miljøfoto valgt som hovedbillede på et produkt i butikken gik tabt, når produktet blev ændret og kladden gemt.
- **Se det færdige produkt:** billederne har nu visningens navn.
- **Tests:** unit-testene får 512 MB lokalt, fordi billedtestene en gang imellem løb tør for PHP's standard på 128 MB. CI havde ingen grænse.

## [2.5.0] - 2026-11-23

Fase 55 og 56 (ADR-120, ADR-121). Schema-version 55 (migration 53–55). Fase 56 er reviewet og runtime-testet på Local; fase 55 er bygget og testet automatisk, men dens andet review og runtime-test er udsat efter projektejerens valg.

### Fase 56: kliparts til udvalgte produkter med farvedele

- **Kliparts med farvedele:** admin uploader en PSD på fanen Kliparts. Lag, hvis navn begynder med "farvet lag", bliver dele, som creatoren farver med én farve eller en gradient i to farver med vinkel. Stregen og de øvrige lag ændres aldrig. PSD'en bages i admins browser, sammenlignes med dens eget billede og uploades aldrig; der gemmes en forhåndsvisning og et atlas.
- **Produkter, palet og lås:** et klipart gælder alle eller udvalgte grundprodukter, frie farver eller en palet. Et låst klipart fylder printområdet fra top til bund i midten, og creatoren flytter det kun til siderne. Kun produktlisten kan rettes senere (audit `designer_clipart_changed`).
- **Advarsler ved upload:** hvor et låst klipart kun når bredden, hvor det printes under sidens dpi, og hvilke tråde broderi låser.
- **Designeren:** biblioteket viser kun produktets kliparts, et farvepanel pr. del, laget får klipartets navn, og et farvetræk er ét fortryd-trin. Lærred og printfil bruger serverens regler, så printfilen altid er det gemte design.
- **Broderi:** delene får én tråd hver, stregen og de faste dele den nærmeste. Trådene beholdes altid, kan ikke byttes og slås aldrig sammen. Kræver kliparts alene flere tråde, end siden kan have, kan designet ikke sendes.
- **Fjern i stedet for slet:** et fjernet klipart bliver i de design og kopier, der bruger det. Nye design kan ikke vælge det (audit `designer_clipart_retired`).
- **Godkendelse:** et ventende design viser sine kliparts med status, dele, lås og de valgte farver.
- **Rettet:** godkendelseskøen hentede ikke designet, så printfiler til farvedesigns fik id i stedet for farvenavne.
- **For store uploads:** stoppes i browseren og sendes ellers tilbage til fanen Kliparts med årsagen i stedet for "linket er udløbet".
- **Database:** migration 55 med kolonnerne `definition` og `retired_at` på designerens filer.
- **Fundet i runtime-testen og rettet:** et farvetræk blev ikke ét fortryd-trin i browsere, der ikke giver farvefeltet fokus, og et nyt låst klipart mistede sit valg, mens dets atlas blev hentet.

### Fase 55: samlinger af designs

- **Samlinger af designs:** en samling fra CCMerch Design-samling er ikke creatorens produkt, får ingen ny creator-tilknytning og er aldrig selv en varelinje, gave eller giveaway. Eksisterende tilknytninger røres ikke.
- **Twitch-panelet og merch-reklamen** viser hvert design, også når en samling skjuler det.
- **Gave og giveaway:** giveren vælger designet, og indløsningen åbner samlingen med det valgt. Giveaway-vælgeren har intet forvalg og viser alle produkter.
- **Meta (ændret adfærd):** intet produkt med en creator synkroniseres længere til Meta, heller ikke ældre, og heller ingen samling med et creator-design. Intet slettes fra kataloget af os. Før gjaldt det kun designerens produkter.
- **Anmodninger om samlinger:** `GET`/`POST /me/collections`, fanen "Samlinger" på "Forslag", audit, oprydning, når en creator slettes, og tre notifikationer (ny anmodning, klar, afvist).
- **Kladde og udgivelse:** en godkendt anmodning bliver én kladde, også hvis den gentages. Tilføjelse til en udgivet samling kræver et andet klik, og en anmodning er klar, når samlingen er udgivet med designs.
- **"Dine produkter":** kortet "Samlinger" med "Anmod om samling" og status, og samlingens navn på samlede produkter.
- **Gemte valg af en samling:** Twitch-panelet og merch-reklamen viser dens designs i stedet. Sub-rabatten ser bort fra den, og siden kan stadig gemmes.
- **En samling ændret til et almindeligt produkt** kan sælges: ændringen registreres, og for ældre ændringer har fanen "Samlinger" knappen "Ikke længere en samling".
- **Afvis og delvis tilføjelse:** "Afvis" rydder det op, som godkendelsen lagde i en ikke-udgivet samling. En tilføjelse er klar, når alle designs er inde, eller lukkes som delvist udført.
- **Frit valg på en samling:** koster alle designs det samme, kan en hel samling gives som gave eller giveaway, og vinderen vælger design. Designs og priser låses ved købet, og koden gælder kun dem.
- **Database:** migration 54 med kolonnen `free_choice` på gaver og giveaways (frit valg af design).
- **Database:** migration 53 med tabellerne til anmodninger om samlinger.

## [2.3.0] - 2026-11-22

Fase 52, 53 og 54 (ADR-115, ADR-117, ADR-118). Ingen schemaændring.

### Added

- **Plakater som i Gelato (fase 54, ADR-119):**
  - plakater designes på et fladt hvidt ark i printfladens præcise form inkl. bleed, som i Gelatos editor;
  - formgrupper efter Gelatos færdige mål inden for 1 % (Fine Art Poster: 11 pr. retning);
  - "Se det færdige produkt" giver Gelatos eget billede af kladden;
  - shoppens flade billede kommer fra Gelato;
  - admin vælger, hvilke af Gelatos mockups og miljøer der bruges.
- **Fælles design på tværs af plakatformater (fase 54, ADR-118):**
  - en plakats formater i samme retning deler ét design. Det tilpasses automatisk til hvert format, og creatoren vælger tilpasningen pr. format: smart, fyld formatet eller hele designet inden for;
  - en ændring på et af formaterne gælder dem alle;
  - et format kan få sit eget design og senere komme tilbage til det fælles;
  - størrelserne vælges pr. format ("Format 1 · 1:√2", med billedformat og uden retning), med "hele formatet" på én gang;
  - admin kan slå det fra pr. grundprodukt ("Fælles design på tværs af formater").

- **Gelatos miljøbilleder på plakater (fase 53, ADR-117):**
  - hver indsendt plakat får Gelatos billeder af skabelonens scener, fx plakaten på en væg, pr. brugt formatside og retning, i tillæg til de flade billeder;
  - godkendelsen venter på dem;
  - i shoppen står de efter de flade billeder og kan vælges som hovedbillede ("Miljø n").

- **Gelato-produkter med egne valg (fase 52, ADR-115):**
  - akser fra skabelonens valg, fx Retning × Størrelse, med danske attributnavne;
  - formatgrupper med 3 % tolerance, så alle størrelser kommer med;
  - eget design pr. retning;
  - printfil beskåret til hver størrelses form ved ordren;
  - rød skærelinje med bleed fra Gelatos produkt-API i designeren;
  - knappen "Hent bleed fra Gelato".

### Changed

- **Grundprodukter:** størrelsesnavne op til 60 tegn (før 20), højst 60 størrelser og 24 sider (før 30 og 8).
- **Gelato-importen:**
  - størrelserne sorteres;
  - printflade "1" hedder "Forside";
  - dubletter tælles og vises.
- **Pris pr. størrelse på grundproduktet:** felterne står i en tabel med valuta, så mange størrelser (fx plakatens 29) står på række.

### Fixed

- **Designeren på mobil:** et langt produktnavn gjorde siden bredere end skærmen. Nu afkortes navnet.
- **Test:** en billedtest kunne opbruge PHP's hukommelse (128 MB) i nogle testrækkefølger.
- **Designfeltet på plakater (formatgrupper) går helt ud til plakatens kant** (projektejerens test på stg 2026-11-21). Før lå der en hvid stribe af plakaten rundt om feltet:
  - målingen skar 1 % af markøren væk i hver kant mod løse pixels og så kun på hver 4. pixel;
  - feltet blev lagt inden i markøren.

  Nu måles markørens egne kanter på pixel, og feltet dækker markøren. Andre produkter måles som før. Allerede importerede plakater får det nye felt ved en ny import, eller feltet kan rettes under siden.
- **"Prøv igen" på en Gelato-import med formatgrupper** (fx Fine Art Poster) glemte grupperne. Alle 16 sider blev sendt i én gengivelse med kun 6 markører, og importen fejlede straks med "Gelato svarede med noget, der ikke kan bruges", uden at Gelato blev kaldt (stg 2026-11-21).
- **Pris pr. størrelse:** en størrelse med et almindeligt anførselstegn (fx plakatens `21x29.7 cm / 8x12"`) mistede sin pris ved gem, fordi formularen sendes som multipart, og der skrives `"` i et feltnavn som `%22`. Størrelsens navn sendes nu som værdi.

## [2.2.1] - 2026-11-21

Sikkerhedsrettelser efter sikkerhedstjekket af ccmerch.dk 2026-11-21 (ADR-116). Ingen schemaændring.

### Security

- **M1, overlay-feedet:** højst 2 samtidige long-polls pr. overlay-id (MySQL named lock); en tredje svarer straks uden at vente. Højst 120 feed-forespørgsler i minuttet pr. besøgsadresse på tværs af id'er. Gælder også det globale overlay.
- **M2, merch-reklamens status:** id'et slås op før rate limit, så gættede id'er ikke skriver transients pr. id. Ukendte id'er tælles pr. besøgsadresse (højst 30 i minuttet, derefter 429).
- **M3, kvoter pr. creator:** højst 100 forhåndsvisninger (mockup-kald hos leverandøren) pr. døgn med svaret 429 `preview_quota` og en tydelig besked i designeren. Upload-pladsen er sænket fra 1 GB til 500 MB. Selvoprettelsen er uændret (projektejerens valg).
- **L1, CVR-opslag:** højst 4 pr. creator pr. døgn (før 10). Creators, der ikke er live, deler højst 20 af sitets 40, og tællingen er atomisk (named lock).
- **L2, Twitch EventSub:** en chatbesked, Twitch leverer igen, kører ikke `merchboard_twitch_chat_message` igen.
- **L4, overlay-feedet:** en cursor går aldrig længere tilbage end de nyeste 20 alerts, så historikken ikke kan bladres igennem.
- **L5, klient-IP:** én fælles `ClientIp` til alle rate limits. `CF-Connecting-IP` bruges kun, når forespørgslen kommer fra Cloudflares IP-intervaller (filter `merchboard_trusted_proxy_ranges`); ellers `REMOTE_ADDR`. Bruges af tilmeldingsformularen, overlay-feedene og merch-reklamens status.

## [2.2.0] - 2026-11-15

Fase 48 (ADR-111), fase 49 (ADR-112), fase 50 (ADR-113) og fase 51 (ADR-114): community features i shoppen, Twitch Extension-panelet, merch-reklamen med `!merch` og produktdesignerens billeder uden baggrund. Schemaændring 51 → 52. Opdateringen står i DEVELOPMENT.md ("Release 2.2.0").

### Added

- **Ny gave-boks på produktsiden** (Twitch gifting): et kort i Twitch-lilla med Twitch-ikonet og et rødt, pulserende LIVE-mærke, "<Creator> er live på Twitch lige nu" med link til kanalen, en antalsvælger og en stor knap.
- **Flere gaver pr. køb (1–10):** hver gave får sin egen lodtrækning, vinder og kode og trækkes én ad gangen ("gave 2 af 3"). Fragten er 50 kr. pr. gave. Creatoren får én klokke pr. køb med antallet.
- **Twitch-subscriber-rabatten på produktsiden:** under prisen står rabatten pr. tier, højeste først, og at den trækkes automatisk efter login med Twitch i kurven.
- **Moderne Twitch-kort i kurv og kasse:** tier-chips, en Twitch-knap, avatar og en status-pille. Kortet står lige over produkterne i kurven og lige over "Faktureringsoplysninger" i kassen. Shortcodes `[merchboard_twitch_card]` og `[merchboard_twitch_discount_line]` til page builders.
- **Twitch Extension** (fase 49, ADR-112): shoppens egen Twitch Extension viser creatorens produkter i et panel under streamen. Panelet viser billede og navn og en valgfri pille med creatorens tekst, fx "Skriv !merch i chatten". Det har ingen pris, intet link og intet køb, fordi Twitch ikke tillader det.
  - **Creatoren** vælger op til 12 produkter og deres rækkefølge under Community Features → Twitch Extension og ser en forhåndsvisning og en guide.
  - **Admin** slår funktionen til under Indstillinger → Community (fra som standard) og indtaster extensionens Client ID, hemmelighed (krypteret, eller `MERCHBOARD_TWITCH_EXTENSION_SECRET` i `wp-config.php`) og installationslink.
  - **Endpoint:** `GET /merchboard/v1/twitch-extension/panel` kræver extensionens JWT.
  - **ZIP til Twitch:** `npm run twitch-extension -- --site <url>`.
  - Extensionen skal oprettes og godkendes hos Twitch, før creators kan bruge den.
- **Merch-reklame i streamen** (fase 50, ADR-113): creatoren designer en reklame med op til 12 produkter uden baggrund, som vises i OBS som sin egen browser source hvert 1.–60. minut i 5–60 sekunder.
  - **Designs:** Spotlight, Hylde, Karrusel, Kort i hjørnet og Tre i front (de yderste på skrå).
  - **Udseende:** en pille med egen tekst (fx "Skriv !merch i chatten"), animationer ind og ud, accentfarve og lyst eller mørkt kort. Creatoren vælger, om produkterne og pillen gløder i accentfarven, og om pillen har gradient eller én farve.
  - **Billederne:** shoppens billeder. Et billede uden baggrund fra produktdesigneren står frit, andre ligger i en flise. Creatoren vælger intet om baggrunden.
  - **I dashboardet:** forhåndsvisning, "Vis nu" og nyt OBS-link.
  - **Admin:** global knap under Indstillinger → Community (fra som standard).
- **Merch-reklamens valg efter testen på stg:**
  - designet "Stak" med en skyder for, hvor spredt produkterne ligger;
  - pillen over produktbilledet i den nederste tredjedel og pillens størrelse (lille, mellem, stor);
  - produktnavnene kan slås fra;
  - OBS-linkets navn vælges under Indstillinger → Community (standard `merch_ad`, auditeret); det første navn `merchboard_merch_ad` og op til 10 tidligere navne virker fortsat.
- **Produktbilleder uden baggrund** (fase 51, ADR-114):
  - **Omridset:** er skabelonens foto en PNG uden baggrund, er det selv produktets omrids. Ellers bruges et valgfrit lag "Silhuet" (som "Lav den ud fra baggrunden" kan lave i browseren fra et ensfarvet foto) eller farvemasken.
  - **Nye designs:** shoppens billeder er PNG uden baggrund på sider med et omrids og på PSD-scener med gennemsigtig baggrund (fx kopper). Sider uden omrids, PSD'er med baggrund og broderiets nærbilleder er JPEG som før.
  - **Eksisterende produkter:** fanen Forslag → "Billeder uden baggrund" viser hvert godkendt produkt med shoppens billede ved siden af det nye.
    - "Brug billeder uden baggrund på alle produkter" laver billederne i admins browser og sætter dem i shoppen med det samme, på det gamle billedes plads i produktet, galleriet og variationerne.
    - Står skabelonens foto på hvidt (fx kopper), fjernes den hvide baggrund først, så produktet får et omrids ("Fjern den hvide baggrund og lav billeder"). Den automatiske kørsel gør det også.
    - Det enkelte produkt kan også laves og godkendes for sig. "Fortryd" sætter de gamle billeder tilbage, og "Kassér" dropper de ventende.
    - Det auditeres (`designer_cutouts_approved`, `designer_cutouts_reverted`).
    - Studiefotos fra leverandøren (Printful, Gelato, Prodigi) på en lys, ensfarvet baggrund får baggrunden fjernet direkte fra fotoet og bliver PNG i fotoets egen størrelse. Miljøfotos (fx en person i et rum) forbliver, som de er.
  - **Leverandører:** Printful bedes om PNG ved katalogimport og produktbilleder, og PNG-skabeloner foretrækkes.
  - **Merch-reklamen** bruger et sådant billede, som det er.
- **`!merch` i chatbotten** (fase 50): på Alerts → Chatbot slår creatoren kommandoen til og skriver svaret med `$Link` (creatorens kategoriside, ellers shoppen). Botten svarer på Twitch og Kick med en pause pr. kanal.
- **Twitch Extension: vilkår og privatlivspolitik:** `/?merchboard_extension=terms` og `=privacy` (engelsk og dansk), som Twitch kræver.
- **Database:** migration 52 tilføjer `merchboard_gifts.order_unit` og erstatter den unikke nøgle på `order_id` med (`order_id`, `order_unit`). Eksisterende gaver får 1 og virker uændret.

### Changed

- En gavekurv viser ikke længere Twitch-kortet, for gaver købes uden rabat.
- Merch-reklamens karrusel gentager produkterne, så den kører uden tomme pladser. "Vis nu" viser reklamen, også mens den er slået fra, og dashboardet siger, at browser source er gennemsigtig mellem visningerne.
- Designerens forhåndsvisning af et design vælger en mockup, også når den er en PNG.
- Dashboardets CSP tillader rammer fra sitet selv (`frame-src 'self'`) til forhåndsvisningen af merch-reklamen.
- Kick-chatbeskeder udløser nu `merchboard_kick_chat_message` (én gang pr. besked), så kommandoer virker på Kick.
- Opt-in-afinstallation sletter også merch-reklamens billeder og Twitch Extension-opsætningen.

## [2.1.1] - 2026-11-12

Admin vælger navnet i community features' offentlige links. Ingen schemaændring.

### Added

- **Linknavn** under Indstillinger → Community: navnet i de offentlige links fra gifting og giveaways (og senere links af samme slags), fx `https://ccmerch.dk/?gave=…` i stedet for `?merchboard_gift_claim=…`. Standarden er det hidtidige navn, så intet ændrer sig, før admin vælger. Links, der allerede er givet videre, virker stadig: det oprindelige navn og op til 10 tidligere navne læses fortsat. Navne, som WordPress eller shoppen selv bruger, afvises. Ændringen auditeres (`settings_updated`).

## [2.1.0] - 2026-11-12

Fase 47: Giveaways, hvor creatoren giver sine egne produkter væk, plus to tekstrettelser. Schemaændring 50 → 51 (tabellen `merchboard_giveaways` og `giveaway_id` på gaver og payout-adjustments). Opdateringen står i DEVELOPMENT.md ("Release 2.1.0").

### Added

- **Giveaways** (fase 47, ADR-110): creatoren giver et af sine egne produkter væk, trukket af botten i Twitch-chatten eller som et link fra creatorens eget giveaway-system med en "Indløs"-knap uden Twitch-login. Creatoren betaler grundprisen og 50 kr. i fragt: fra saldoen, når koden bruges (reserveret indtil da), eller i shoppen. Global knap under Indstillinger → Community (fra som standard). Holdes adskilt fra Twitch gifting.
- **Database:** migration 51 opretter `merchboard_giveaways`, lader en gave høre til en giveaway i stedet for en ordre (`merchboard_gifts.giveaway_id`) og tilføjer `giveaway_id` på `merchboard_payout_adjustments`.
- **Saldo:** `GET /me/payouts/balance` har feltet `held` (reserveret til giveaways), som trækkes fra den tilgængelige saldo.
- **Gave- og giveaway-ordrer gennemføres automatisk**, når de er betalt (status "Gennemført" med en ordrenote): de betaler for en kode, der gives videre, og det er vinderens egen ordre, der sendes. Ingen manuel markering.
- "Opret og betal i shoppen" og "Betal i shoppen" åbner kassen i en ny fane, så creatoren beholder Giveaways-siden; listen opdateres, når creatoren vender tilbage.

### Fixed

- **Printfilernes DPI:** produktdesignerens printfiler havde ingen opløsning i filen, så de åbnede som 72 dpi (295 mm ved 300 dpi blev vist som 1229 mm). Nye printfiler får sidens dpi skrevet ind (PNG `pHYs`, JPEG JFIF). Eksisterende printfiler får sidens dpi fra baseproduktet, når de hentes i admin eller af en printleverandør; de gemte filer, designs og baseprodukter ændres ikke, og intet skal slettes eller laves om.

### Changed

- Gaveknappen på produktsiden hedder på dansk "Giv som gave på streamen" (før "Giv som gave i streamen").
- De danske tekster skriver "Twitch subscriber rabat" og "Twitch gifting" uden bindestreger (før "Twitch-subscriber-rabat" og "Twitch-gifting").

## [2.0.0] - 2026-11-11

Fase 43 og 44, de første Community Features: rabat til creatorens Twitch-subscribers og Twitch-gaver i creatorens stream. Kunder kan nu logge ind med Twitch i butikken. Schemaændring 48 → 50 (`merchboard_sales_tax.sub_discount` og tabellen `merchboard_gifts`). Opdateringen står i DEVELOPMENT.md ("Release 2.0.0").

### Added

- **Kundens Twitch-login (ADR-106):** i kurv og checkout kan kunden logge ind med Twitch (også uden konto). Tokenet ligger kun krypteret i kundens session; en kundekonto husker kun Twitch-navnet.
- **Rabat til Twitch-subscribers (ADR-106):** under Community Features → Twitch subscriber discount laver creatoren kampagner med en procent pr. tier (op til 2 decimaler), for alle egne produkter eller udvalgte, med valgfri periode, og vælger, om gifted subs tæller. Højst creatorens laveste fortjeneste på kampagnens produkter. Kortet i kurven vises kun, når kurven har creatorens varer, og creatoren har rabat slået til.
- **Rabatten i kurven:** bedste rabat vinder pr. linje (sub-rabatten fylder kun op til sin egen størrelse ud over andre koder). Abonnementet tjekkes igen før ordren. Ordresiden i admin viser Twitch-konto, tier og procent.
- **Twitch-gaver (ADR-107):** mens creatoren er live, kan seere købe et produkt som gave til chatten (fast gave-fragt 50 kr., navn i annonceringen eller anonym). Botten annoncerer gaven, trækker en vinder blandt dem, der skriver `!enter`, og vinderen henter gaven med Twitch-login og en engangskode (produktet plus op til 50 kr. af fragten). 24 timers frist, højst 3 lodtrækninger, derefter går koden til køberen. Creator og moderatorer styrer med `!gift start`, `!gift pause` og `!gift resume`.
- **Siden Twitch gifting** i MitCCMerch: til/fra, vinduets længde, dansk eller engelsk i chatten, pause, "Start ventende gaver" og listen over gaver.
- **Bekræftelse i chatten:** botten bekræfter dem, der skriver `!enter`, i én samlet besked højst hvert 10. sekund (også "Allerede med"). Creatoren kan slå det fra.
- **Påmindelser:** botten minder chatten om `!enter`, når halvdelen og en fjerdedel af tiden er tilbage, og 10 sekunder før tilmeldingen lukker; over 75 sekunder også ved tre fjerdedele. Påmindelser, lukning og vinder kommer til tiden, også når ingen skriver i chatten.
- **Spænding før vinderen:** når vinduet lukker, skriver botten "Tilmeldingen er lukket!" og offentliggør vinderen 10 sekunder senere.
- **Gavesiden:** vinderens link åbner en side med præmien og knappen "Log ind med Twitch"; gaven hentes lige efter login.
- **Testtilstand for Twitch-gifting:** en administrator kan på creatorens redigeringsside lade creatoren regnes som live, så gaver kan testes uden en stream. Siden advarer, mens den er slået til.
- **Globale knapper (ADR-108):** fanen Indstillinger → Community slår rabatten til Twitch-subscribers og Twitch-gifting til og fra for hele butikken. Begge er slået fra som standard. Gifting slået fra er en pause: åbne lodtrækninger trækkes færdigt, og ventende gaver venter.
- **Fælles Twitch-forbindelse:** begge community-sider har en til/fra-knap og et kort med Twitch-forbindelsen, der siger, at den samme forbindelse bruges af alle Community Features og af alert-chatbotten. Efter forbindelsen kommer creatoren tilbage til siden. Rabatten til Twitch-subscribers har fået en samlet til/fra-knap over kampagnerne.
- **Notifikationer:** creatoren i klokken, når en gave er købt og hentet; administratoren på e-mail, når en gave går tilbage til køberen. Køberen får e-mails i WooCommerces design.

### Changed

- **Alertdesigneren (ADR-109):** fem layouts. Med billedet øverst, til venstre, til højre eller som baggrund er billede og tekst én boks uden ekstra rammer; i Frit er de hver deres boks, uden ramme udenom. Lærredet viser fortsat hele skærmen (1920 × 1080), men fylder mindre på siden. Gamle designs ser ud som før.
- **Regnskab (ADR-106 pkt. 7):** Twitch-subscriber-rabatten betales fuldt af creatorens fortjeneste på alle produkttyper. Gamle ordrer er uændrede.
- Ordresiden for en gave-ordre advarer mod refundering, når gaven er trukket. En refundering annullerer kun en gave uden vinder.

## [1.8.0] - 2026-11-09

Fase 41 og 42: MitCCMerchs egen login-skærm med logoer, favicon og app-ikon, og creatorens egne stamdata til afregning, som kræves før første udbetaling, med CPR for privatpersoner og opslag i CVR-registret. Ingen schemaændring (schema-version 48). Opdateringen står i DEVELOPMENT.md ("Release 1.8.0").

### Added

- **Egen login-skærm (ADR-103):** `wp-login.php` får MitCCMerchs eget udseende, når man logger ind til dashboardet: login, glemt adgangskode (også kvitteringen), ny adgangskode og logget ud. WordPress står fortsat for hele login, så 2FA, CAPTCHA og sikkerhedsplugins virker som før. Andre logins er uændrede.
- **Fanen "Branding" under Indstillinger:** layout (delt skærm eller centreret kort), baggrundsbillede og -farve, tekst- og knapfarve med kontrastkontrol, tekster til de fire skærme, links ("Bliv creator" som knap og support), login-logo, logostørrelse i MitCCMerch (lille, mellem, stor), lys plade bag logoet (fra som standard), logo til mørke temaer, favicon, app-ikon og app-navn. Standardfarven er logoets teal.
- **Favicon og app-ikon:** i MitCCMerch og på login; app-ikonet bruges, når MitCCMerch lægges på telefonens hjemskærm (web-manifest).
- **Stamdata til afregning (ADR-104):** creatoren udfylder selv navn, adresse og CVR-nummer under Udbetalinger. De gælder straks uden bekræftelse, og administratorerne får en notifikation. Første udbetaling kræver udfyldte stamdata.
- **CPR for privatpersoner:** uden CVR-nummer angiver creatoren CPR-nummeret i stamdata. Det gemmes krypteret, vises aldrig igen for creatoren og følger krypteret med hver udbetaling, hvor kopien slettes, når udbetalingen er behandlet; kun administratorer med begge betalingsrettigheder kan se det, og hver visning logges. En infoboks forklarer hvorfor og anbefaler at oprette en PMV (gratis).
- **"Udfyld fra CVR-nummer" (ADR-105):** navn og adresse hentes fra CVR-registret via cvrapi.dk (kræver virksomhedsnavn og kontakt-e-mail under Indstillinger).
- **Vejledning til indberetning:** ved CPR-nummeret i admin står en kort vejledning til at indberette B-honoraret i eIndkomst (felt 36) uden regnskabsprogram, med links til Skattestyrelsen.

### Changed

- Dashboardets "Log ud" fører til den brandede "Du er logget ud"-side.
- Det globale logo er flyttet fra fanen "Generelt" til fanen "Branding".

## [1.7.7] - 2026-11-09

Hurtig opdatering efter projektejerens krav: produkter fra produktdesigneren synkroniseres ikke til Facebook/Meta. Ingen schemaændring (schema-version 48). Opdateringen står i DEVELOPMENT.md ("Release 1.7.7").

### Fixed

- **Designerprodukter holdes ude af Meta-kataloget (ADR-080 statusnote):** "Facebook for WooCommerce" (Meta for WooCommerce) synkroniserer ikke længere produkter fra produktdesigneren til Facebook og Instagram. Designerprodukter, der allerede ligger hos Meta, får sync slået fra og slettes fra kataloget én gang efter opdateringen. Alle andre produkter synkroniseres som før.

## [1.7.6] - 2026-11-08

Fase 39 og 40: printfiler til leverandørerne virker igen (kritisk), "Fyld/Tilpas" i designeren, " - " i produktnavne og Prodigi med en rigtig nøgle. Ingen schemaændring (schema-version 48). Opdateringen står i DEVELOPMENT.md ("Release 1.7.6").

### Fixed

- **Printfiler til leverandørerne (kritisk, ADR-096 statusnote):** fra 1.7.0 til 1.7.5 matchede linket til printfilerne aldrig en rute, så Printful, Gelato og Prodigi fik 404 på hver printfil, og deres mockups efter indsendelse fejlede (browserens billeder blev brugt). Linket virker igen.
- **Prodigi-nøglen:** nøglen kan indsættes, som Prodigis dashboard viser den; pluginet sætter selv `live_` foran.
- **Prodigis katalog:** alle produkter tilbydes. Filteret ledte efter `EU`, som Prodigi aldrig sender, og fandt intet.

### Added

- **Fyld/Tilpas (ADR-102):** et valgt billede i designeren kan fylde hele printfladen eller tilpasses, så hele billedet er inden for den.
- **Prodigis katalog som oversigt (ADR-102):** hele kataloget som kort med søgning, kategori og sider.
- **Prodigis forhåndsvisning (ADR-102, eksperimentel):** "Se det færdige produkt" for Prodigi-grundprodukter. Prodigis mockup-tjeneste fejler endnu på Prodigis side, så den giver ingen billeder, før Prodigi har rettet det.

### Changed

- **" - " i produktnavne (ADR-102):** et navn med creatorens tilføjelse hedder nu "Creator Grundprodukt - Tilføjelse". Et engangsjob opdaterer de eksisterende produkter, også navnet i butikken.
- Dialogen "Se det færdige produkt" venter op til 5 minutter.

## [1.7.5] - 2026-11-08

Fase 38: rettelse af go-live uden overkategori og kategoriforslag før go-live. Ingen schemaændring (schema-version 48). Projektejeren tester på staging før tag. Opdateringen står i DEVELOPMENT.md ("Release 1.7.5").

### Fixed

- **Go-live uden overkategori (ADR-101):** go-live kunne ikke godkendes uden en overkategori under Indstillinger → Aftale. Overkategorien er nu valgfri, og uden en får creatoren sin egen kategori på øverste niveau.

### Added

- **Kategoriforslag før go-live (ADR-101):** et forslag til creatorens kategori kan godkendes, før creatoren er live. Det venter som "godkendt" og skrives på kategorien, når den oprettes ved go-live. Fanen Kategoriforslag viser dem under "Godkendt, venter på go-live" med "Skriv på kategorien", og creatoren ser "Godkendt – vises, når din shop går live."

### Changed

- Bannerteksten i dashboardet siger, at banneret vises i sin helhed og ikke beskæres.
- **"Godkend alle" sender én mail:** creatoren får én notifikation, der nævner alle de godkendte felter, i stedet for én pr. forslag.

## [1.7.4] - 2026-11-08

Fase 37: udskæring på en side og produkttags fra grundproduktet. Schema-version 48 (migration 48 kører automatisk; ingen manuelle trin). Projektejeren tester på staging før tag. Opdateringen står i DEVELOPMENT.md ("Release 1.7.4").

### Added

- **Udskæring (ADR-099):** hver side på et grundprodukt kan få laget "Udskæring", en PNG i skabelonens størrelse (fx en mask.png med snorene på en hoodie). Hvor den er uigennemsigtig, ligger produktet foran designet, på designerens lærred og i alle mockups, browseren tegner. Printfilen er uændret, og ventende designs bliver ikke forældede. PSD-import læser `mb_cutout`.
- **Produkttags (ADR-100):** grundproduktet har feltet "Produkttags" med de eksisterende WooCommerce-produkttags. Designerprodukterne får dem ved godkendelse, og ændres de, får produkterne i butikken dem i baggrunden. Tags sat i hånden i WooCommerce bevares. Creators ser dem ikke.

### Changed

- CI kører ikke på commits, der kun ændrer docs eller `.md`-filer; et tag kører stadig alle checks (projektejerens valg).

## [1.7.3] - 2026-11-08

Fase 36: "Send til godkendelse" som popup. Ingen schemaændring og ingen serverændring (schema-version 47; ingen migration og ingen manuelle trin). Fase 36 er reviewet uafhængigt og testet af projektejeren på Local 2026-11-08. Opdateringen står i DEVELOPMENT.md ("Release 1.7.3").

### Changed

- **"Send til godkendelse" åbner en popup (ADR-098):** creatoren vælger farvernes rækkefølge og det primære produktbillede i shoppen (galleriet) og ser antal billeder og den højeste kundepris. Er fortjenesten 0, spørger popuppen først: "Ja, send uden fortjeneste" eller "Tilbage og sæt fortjeneste".
- **Produktfanen i designeren:** uden pile og produktbillede, med "Design pr. farve" ved flere farver. Indholdet blev skåret af til højre; det er rettet.
- **Live produkter:** det store billede under "Produktbillede" viser "Hovedbillede i shoppen: …".

### Fixed

- Tastetryk i en popup i dashboardet nåede siden bag den, så fx Delete og Ctrl+Z kunne ændre designet under en popup.

## [1.7.2] - 2026-11-08

Tekster på tilmeldingssiden (ROADMAP 35.7). Ingen schemaændring (schema-version 47; ingen migration og ingen manuelle trin). Opdateringen står i DEVELOPMENT.md ("Release 1.7.2").

### Changed

- **Tilmeldingen henvender sig også til foreninger og communities:** overskriften er "Opret dig som creator eller forening/community", navnefeltet "Creatornavn/Navn på forening/community", og spørgsmålet hedder "Hvad beskriver dig/jer bedst?" i stedet for "Vises på forsiden". Fejlbeskederne for navn og valg følger med. Valgene, `ccm_front_group` og fanen Go-live er uændrede.

## [1.7.1] - 2026-11-08

Fase 35: creatoren vælger "Vises på forsiden" ved tilmeldingen. Ingen schemaændring (schema-version 47; ingen migration og ingen manuelle trin). Fase 35 er reviewet uafhængigt og runtime-testet på Local 2026-11-08. Opdateringen står i DEVELOPMENT.md ("Release 1.7.1").

### Added

- **"Vises på forsiden" ved tilmeldingen (fase 35, ADR-097):** creatoren vælger "Content creator" (forudvalgt) eller "Forening & Community". Valget kan kun ændres af administratoren: på fanen Go-live (forudvalgt med creatorens valg) og bagefter på kategorien i WooCommerce. Ved go-live skrives det som bannerpluginets term meta `ccm_front_group` på creatorens nye kategori (eller en genbrugt tom kategori, som ingen creator har). Kategorier, creatoren allerede har, manuelt tilknyttede kategorier og andre creators kategorier røres aldrig. Audit: `front_group` i `creator_signed_up` og `go_live_approved`, og `creator_front_group_changed` ved en ændring på "Prøv igen".

## [1.7.0] - 2026-11-07

Fase 34: farvedesigns, valgfrit produktbillede, "Kopiér design", "Vælg alle" og størrelse i cm i produktdesigneren, samt to sikkerhedsrettelser fra CodeRabbit (PR #11 og #13). Schema-version 47 (migration 47 ved opdatering fra 1.6.0; ingen manuelle trin i databasen). Fase 34 er reviewet uafhængigt og runtime-testet på Local 2026-11-07. Opdateringen står i DEVELOPMENT.md ("Release 1.7.0").

### Added

- **Farvedesigns (fase 34, ADR-096):** enkelte farver på samme produkt kan få deres eget design, fx sort og hvid med ét design og orange med et andet. Som standard deler alle farver ét design; creatoren giver en farve "+ Nyt design" eller lader flere farver dele et. Når en farve samles med et andet design, vælger creatoren, hvordan de flettes. Hver farve får sin egen pris, egne printfiler og mockups (også hos leverandørerne), og ordresiden viser printfilerne for linjens farve.
- **Produktbillede (fase 34, schema-version 47):** creatoren vælger, hvilket mockup (farve + side) der er produktets hovedbillede, og kan skifte det på et live produkt uden ny godkendelse. Det valgte billede vises stort (klik viser det i fuld størrelse) med et galleri under, én side ad gangen; i designeren tegnes billederne, når de kommer til syne, så også 4 sider × 23 farver kan bruges, og et live produkt viser de godkendte billeder. Audit `designer_primary_image_changed`.
- **Kopiér design (fase 34):** et nyt produkt med samme opsætning som et eksisterende, også før det er godkendt.
- **Vælg alle farver** og elementets **størrelse i cm** i designeren.
- **Sikkerhed:** en admin, der ser dashboardet som en creator, kan ikke få lavet en webhook-hemmelighed med en hemmelighed, der ikke er tekst (PR #11), og en Twitch-, Kick- eller YouTube-forbindelse kan ikke gøres færdig, efter creatorens adgang er fjernet (PR #13).

### Fixed

- **Designeren gik ned, når et element blev valgt** (fx en ny cirkel): størrelsen i cm blev formateret med WordPress' sprogkode `da_DK`, som browseren ikke tager imod. Fundet af projektejeren på Local før udgivelsen.

### Changed

- **Migration 47:** `merchboard_designer_versions.primary_image` og en længere opgavenøgle hos leverandørerne. Butikken gemmer grundprisen pr. farve og størrelse for produkter med farvedesigns; en nedgradering til 1.6 understøttes ikke for dem.

## [1.6.0] - 2026-11-07

Fase 32 og 33: creators opretter sig selv, aftalepapiret, "gå live", 14 dages prisvarsel med "Ændre pris nu", baggrundsfarve på AOP-produkter og "Duplikér lag". Schema-version 46 (migration 45 og 46 ved opdatering fra 1.5.0; ingen manuelle trin i databasen). Selvoprettelse er slået fra som standard. Fase 32 og 33 er reviewet og runtime-testet på Local 2026-11-06–07. Opdateringen står i DEVELOPMENT.md ("Release 1.6.0").

### Added

- **Baggrundsfarve på AOP-produkter (fase 33, schema-version 46, ADR-095):** admin sætter fluebenet "Baggrundsfarve (AOP)" på et grundprodukt, fx en jersey. Kun dér har designeren fanen "Baggrund" med 16 standardfarver, Hex, farvevælger, RGB og CMYK, "Alle sider" (de sider med tryk, der hører til de valgte størrelser), "Brug farven" og "Fjern baggrund". Farven dækker hele printområdet under designet, også i printfilen, mockups og "Se det færdige produkt". En side med kun farve printes, men koster ikke som et ekstra område. Broderede sider har ingen baggrund. Bygget direkte i designeren ud fra projektejerens Lumise-snippet.
- **Duplikér lag:** en knap i lagpanelet laver en kopi af et lag lige over det, lidt forskudt.
- **14 dages prisvarsel (fase 32, ADR-094):** hæver admin en pris (grundpris, pris pr. størrelse, ekstra stort eller lille område, eller en side fra lille til stor) på et grundprodukt, som creators designer på, gælder netop de priser, der stiger, først om 14 dage; resten af ændringen gælder med det samme. Creators får notifikationen "Kommende prisstigning", designeren viser den kommende pris, og admin kan annullere ændringen på grundproduktet. Med "Ændre pris nu" sætter admin priserne med det samme, både når datoen er nået, men priserne ikke er sat automatisk endnu, og før datoen (varslet tilsidesættes efter en advarsel). På datoen sættes kun de planlagte priser, så en lavere pris, der er gemt i mellemtiden, bliver stående, og designer-produkterne i butikken genberegnes som før. Prisfald gælder med det samme. Audit `designer_price_scheduled`, `designer_price_schedule_cancelled` og `designer_price_applied`.
- **Gå live (fase 32, ADR-091, ADR-093):** en creator, der ikke er live, ser "Du er ikke live endnu" øverst i dashboardet og kan anmode om at gå live, når aftalen er accepteret. Admin ser anmodningen under Forslag → Go-live med kanal-link og accepteret aftaleversion og godkender med kategorinavn og tillæg eller afviser med en note. Ved godkendelse bliver creatoren live, pluginet opretter creatorens produktkategori under overkategorien og kobler den, tillægget sættes, og godkendte designs, der har ventet, lægges i butikken. En eksisterende kategori med samme navn bruges kun, hvis den er tom. Kunne kategorien ikke oprettes, kan admin prøve igen; kunne tillægget ikke sættes, kommer designs alligevel i butikken, og admin får besked. Notifikationer: "Anmodning om at gå live" (admin), "Du er live i butikken" og "Anmodning om at gå live afvist" (creator). Audit `go_live_requested`, `go_live_approved` og `go_live_declined`.
- **Selvoprettelse (fase 32, ADR-091):** når admin slår det til under Indstillinger → Aftale (fra som standard, og kun med en udgivet aftale), kan alle oprette sig som creator på `/<dashboard-slug>/opret` med creatornavn, brugernavn, e-mail, kanal-link, "Jeg er fyldt 18 år" og accept af aftalen. Pluginet opretter en bruger uden rolle; mailen "Bekræft din e-mail og vælg en adgangskode" bruger WordPress' eget link (gyldigt i 24 timer, derefter "Glemt din adgangskode?"), og først når adgangskoden er valgt, får brugeren creator-rollen, og admin får "Ny creator har oprettet sig". Er e-mailen eller brugernavnet i brug, siger siden det og beder om at logge ind først. En logget ind bruger kobles med det samme. Honeypot, mindst 3 sekunder til formularen og højst 5 oprettelser i timen pr. adresse (kun en nøglet hash gemmes) og 3 pr. e-mail. Ubekræftede oprettelser fjernes med deres bruger efter 7 dage. Audit `creator_signed_up`, `creator_signup_verified` og `creator_signup_expired`.
- **Aftalepapir (fase 32, ADR-092):** Indstillinger → Aftale med et dansk udkast skrevet ud fra den hidtidige samarbejdsaftale, firmaoplysninger som pladsholdere (udfyldt i den udgivne version, så den accepterede tekst ikke ændrer sig), kladde og udgivne versioner med antal accepter. Creators, der har oprettet sig selv, ser aftalen øverst i dashboardet, bekræfter at være fyldt 18 år og accepterer den; indtil da kan de ikke anmode om udbetaling. En væsentlig ny version skal accepteres igen, en mindre meddeles kun (notifikationen "Ny version af aftalen"). Eksisterende creators og creators oprettet af admin accepterer intet. Audit `agreement_published` og `agreement_accepted`.
- **Creators, der ikke er live (fase 32, schema-version 45, ADR-091):** grundlaget for selvoprettelse. En creator, der har oprettet sig selv, er aktiv i dashboardet, men når ikke butikken, før admin godkender, at creatoren går live: ingen produktkategori, ingen produktkobling, ingen rabatkode og ingen oplæsning. Et godkendt design venter uden WooCommerce-produkt ("Godkendt · kommer i butikken, når du går live"). Eksisterende creators og creators oprettet af admin er live som før. Migration 45 opretter også tabellerne til aftalepapiret, oprettelser og go-live-anmodninger; aftaletabellerne bevares ved afinstallation.

### Fixed

- **Farvefotos forsvandt:** valgte man en sides farvefotos, og et enkelt foto var bare 1 px anderledes (fx projektejerens JN-mockups, hvor Aske og Oliven er 1000 × 1001 og resten 1001 × 1001), blev hele udvalget afvist, og fotoene forsvandt igen. Fotos op til 1 % fra sidens størrelse tilpasses nu, centreret på gennemsigtig baggrund. Fotos længere fra udelades med navn, mens resten uploades. Et filnavn med sidens navn ("Aske Forside.png") giver farven uden siden ("Aske").
- **Grundprodukternes datoer:** siden migration 44 (1.5.0) gemte en ændring af et grundprodukt `updated_at` (og en oprettelse også `created_at`) som 0000-00-00, fordi listen over feltformater var forskudt. Formaterne følger nu kolonnenavnene, og migration 46 giver de berørte rækker tidspunktet for opdateringen.

## [1.5.0] - 2026-11-04

Fase 30 og 31: produktdesigneren (eksperimentel, slået fra som standard), alert-designer 2.0 med variationer og oplæsning, sletteanmodninger, salgsmails inkl. moms og udfyldning af manglende prisbilleder (ADR-090). Schema-version 44 (migration 35–44 ved opdatering fra 1.4.0; ingen manuelle trin i databasen). Fase 30 og 31 er reviewet og runtime-testet på Local og stg 2026-11-03–04. Opdateringen står i DEVELOPMENT.md ("Release 1.5.0").

### Added

- **Alert-designer 2.0 (fase 31, ADR-088):** creatorens alert-side er én designer i fuld bredde med topbjælke, sidepanel og lærred i StreamElements' stil. Alle paneler og grupper af felter foldes ud og sammen. Alerten er én boks med fire layouts (billede over tekst, ved siden af, tekst på billedet, Fri); eksisterende alerts bliver til Fri og ser ud som før. Nye tekststile (gennemsigtighed, linjehøjde, bogstav- og ordafstand, lige margener, retning, kursiv, understregning, store/små bogstaver, kontur, skygge til/fra, margen), fremhævning af de indsatte værdier, talformat, længste brugernavn, lydstyrke, varighed op til 90 s, alertens egen ind- og ud-animation og tekstens timing. Lærredet tegnes af overlayets egen renderer, så forhåndsvisningen er det, OBS viser.
- **Variationer (ADR-088):** højst 10 andre udseender af alerten med betingelser (mindstebeløb, mindste antal, kategorier) og egen lyd; et køb vises med en tilfældigt valgt, matchende variation. Testalerten viser den variation, der redigeres.
- **Designs samlet i ét produkt:** over "Mine designs" i produktdesigneren står, at creatoren kan kontakte os for at få flere designs samlet i ét produkt, hvor kunden vælger mellem dem (fx flere T-shirt-designs); det gælder alle typer produkter (projektejerens ønske 2026-11-03).
- **Oplæsning af alerts (ADR-089):** med Google Cloud Text-to-Speech (standardstemmer). Administratoren slår det til under Settings → Alerts med API-nøgle og månedligt loft; creatoren vælger stemme, lydstyrke, forsinkelse og mindstebeløb.

- **Printful v2 og EU (ADR-081):** kataloget viser kun produkter, der sælges i Europa og kan sendes til Danmark, og kun varianter på lager i Europa tilbydes. Fejler v2 (undtagen 429), bruges v1 som reserve, og admin får besked. Mockups af designs går via v2.
- **All-over-produkter (ADR-081):** produkter i teknikkerne `cut-sew` og `sublimation` designes på det flade syemønster, og Printful syr designet sammen til mockups efter indsendelse. Alle brugte dele går i samme mockup-opgave. Printfilen er en JPEG på hvid. Skifter printmålet med størrelsen, laves ét grundprodukt pr. gruppe af størrelser.
- **Se det færdige produkt:** creatoren kan se rigtige billeder af et design, før det sendes til godkendelse. Dialogen viser en ventemarkør.
- **Valgte mockups:** admin vælger ved oprettelsen af et Printful-grundprodukt, hvilke billeder Printful laver af hvert design. De bliver produktets billeder i butikken.
- **Rækkefølge:** creatoren vælger farvernes rækkefølge i designeren. Admin sætter og ændrer mockuppernes rækkefølge på grundproduktet, og det første foto bliver hovedbilledet.
- **Syninger:** creatoren vælger syningsfarve på all-over-produkter. Valget ses på mockups og hos admin under Designs og på ordren.
- **Mockup-PSD (eksperimentel):** en side kan få en PSD med smart objects, og designet bøjes så automatisk rundt om fx en kop i mockuppen.
- **Printområde med musen:** admin kan tegne printområdet direkte på skabelonen.
- **Notis i designeren (schema-version 41):** en tekst pr. grundprodukt, som creators ser, mens de designer.
- **Pris pr. størrelse (schema-version 42):** et flueben på grundproduktet giver forskellig grundpris pr. størrelse, fra butikkens varianter til afregningen af hver ordrelinje.
- **Broderi, der ligner broderi (ADR-085, eksperimentel):** en broderet side vises med rigtig stingoverflade på produktbilledet og på et nyt nærbillede pr. farve, i stedet for et fladt billede. Et design med kun broderede sider opretter intet produkt hos Gelato. "Se det færdige produkt" virker på disse produkter.
- **Forslag:** alt, der venter på admins godkendelse, er samlet på "Merch Dashboard → Forslag" som faner med et rødt tal: kategoriforslag, sletteanmodninger, designs til godkendelse og udbetalingsanmodninger. De gamle menupunkter er væk, og deres adresser fører til fanerne.
- **Størrelser samlet i ét grundprodukt (eksperimentel):** Printful- og Printify-produkter, hvor printmålet følger størrelsen, bliver ét grundprodukt med sider pr. størrelse i stedet for ét pr. størrelse. Printful laver mockups pr. gruppe af størrelser på en variant i gruppens egen størrelse.
- **Tommer til cm (eksperimentel):** størrelser i tommer importeres i hele cm, medmindre tommer vælges.
- **Rettet:** Printfuls skrivebordsmåtte i 16″×32″ kunne ikke importeres, fordi printfilen blev større end designeren tager; den får nu en lavere opløsning.
- **Printfuls katalog som oversigt (eksperimentel):** hele det europæiske katalog vises med det samme, 48 pr. side, og kan afgrænses med søgning, kategori (med overkategori, da navne går igen) og teknik. Kortene kan klikkes direkte.
- **Printifys katalog (eksperimentel, ADR-087):** produkter kan hentes ind fra hele Printifys katalog med farver, størrelser og printområder. Kataloget vises som en oversigt med billeder, kategorier, producentfilter og "Kun producenter i EU". Kun læsning: Printify laver hverken mockups eller ordrer, og egne fotos lægges på bagefter. Slået fra som standard.
- **Farvefotos (eksperimentel):** alle en sides PNG-fotos kan vælges på én gang på grundproduktet. Filnavnet kobler fotoet til farven, nye farver kommer selv på listen, og printfeltet kan tegnes på første foto, før der gemmes. Fotos sendes i små portioner, så PHP's grænse på antal filer ikke taber nogen.
- **Sidernes rækkefølge:** pile på grundproduktet flytter en side, uden at den skal oprettes igen. Fanerne i designeren og billederne på designs, der godkendes herefter, følger med.
- **Størrelsernes rækkefølge:** pile på grundproduktet ændrer rækkefølgen uden at taste størrelserne om. Den gælder i designeren og for designs, der godkendes herefter.
- **Fontvælger:** fontmenuen i designeren og i alert-overlayet viser hver font i sin egen skrift.
- **Digitaliseringsgebyr (schema-version 43, ADR-086, eksperimentel):** ny fane Gebyrer under Produktdesigner. En ny broderifil koster creatoren et gebyr, som står i designeren og trækkes fra kontoen ved første køb af varen, også på creatorens egen ordre. Kontoen kan gå i minus, og beløbet modregnes i kommende fortjeneste. Admin kan annullere et opkrævet gebyr.
- **Sider pr. størrelse (eksperimentel):** en side på et eget grundprodukt kan høre til bestemte størrelser, så fx to kopstørrelser har hver sin opsætning og hvert sit design. Prisen tæller kun områder på samme størrelse, varianten viser sin egen størrelses billede, og ordrelinjen viser kun den solgte størrelses printfil.
- **Tekster på syemønstre:** all-over-mønstre viser Printfuls tekster ("Safe Print Area", "Folding line"), og en dansk forklaring står under designfladen.
- **Prodigi (ADR-084, ikke afprøvet mod Prodigi):** ny kilde med katalog og mockups bag sin egen afbryder, der er slået fra. Kun produkter produceret i EU tilbydes, og der sendes aldrig ordrer.
- **Produktdesigner (fase 30, ADR-080–082), fundament:** tabellerne til grundprodukter, designer-produkter, versioner, filer, leverandør-tasks og kampagner (schema-version 35), rettigheden `merchboard_manage_designer` og kill switches for produktdesigneren, Printful og Gelato under Settings (alle fra som standard). Designeren kommer i de følgende trin.
- **Produktdesigner, afregning (ADR-080 pkt. 8):** et designer-produkt afregnes med sikret grundpris. Virksomheden får altid grundprisen, en rabat tages fra creatorens fortjeneste (aldrig under 0), og creatorens egen rabatkode giver højst fortjenesten i rabat. Fortjeneste og udbetaling gemmes pr. salgsrække (schema-version 36). Legacy-produkter afregnes uændret.
- **Produktdesigner, kampagner (ADR-080 pkt. 9):** ny admin-side Merch Dashboard → Kampagner. I virksomhedens egne kampagner (kuponkoder og/eller tilbudspriser i en periode) deles rabatten på designer-produkter forholdsmæssigt med creatoren; uden for kampagner får virksomheden fortsat grundprisen. En creators egen rabatkode kan ikke være kampagnekode.
- **Produktdesigner, legacy-værn (ADR-080 pkt. 7):** en beskyttet markør på designer-produkter, et værn, der kun godkender produkter med række, markør og matchende token, og én writer, som er det eneste sted, der opretter produkter og skriver priser. En arkitekturtest sikrer, at legacy-produkter aldrig berøres.
- **Produktdesigner, grundprodukter (ADR-080 pkt. 2):** ny admin-side Merch Dashboard → Grundprodukter med grundpris, farver, størrelser og sider (PNG-lag og printområde i px, mm og dpi) samt kliparts. Filerne ligger privat i `uploads/merchboard-designer/`; på nginx skal mappen nægtes adgang (SECURITY.md).
- **Produktdesigner, PSD-import:** en side af et grundprodukt kan udfyldes fra en PSD med lagene `mb_background`, `mb_color`, `mb_shading`, `mb_highlight` og `mb_print_area`. PSD'en læses i browseren og uploades aldrig. Ny runtime-JS-afhængighed: ag-psd 31.0.3 (MIT), kun i admin.
- **Produktdesigner, designeren:** ny sektion "Designer" i creatorens dashboard (når designeren er slået til): creatoren starter et design på et aktivt grundprodukt, tilføjer tekst, former, kliparts og egne billeder pr. side, vælger farver, størrelser og fortjeneste og ser kundens pris; kladden gemmes. Indsendelse til godkendelse kommer i næste trin. Ny runtime-JS-afhængighed: Fabric 7.4.0 (MIT), indlæst kun i designeren.
- **Produktdesigner, indsendelse:** "Send til godkendelse" i designeren. Browseren laver en printfil pr. side og et produktbillede pr. farve, og designet venter på godkendelse (højst ét ad gangen pr. produkt). Creatoren kan trække det tilbage. Ny admin-side Merch Dashboard → Designs med de ventende designs og designerens notifikationer (kvittering til creatoren, "nyt produkt" og "ændring" til admin). Notifikationsmotoren tager nu typer fra andre moduler (`merchboard_notification_types`). Et grundprodukts side må højst give en printfil på 8000 × 8000 px.
- **Produktdesigner, godkendelse:** under Merch Dashboard → Designs ser admin mockups og printfiler og godkender eller afviser med en note. Et godkendt design bliver et variabelt WooCommerce-produkt (farve × størrelse, mockups som billeder, creatorens pris) koblet til creatoren; en fejl kan prøves igen. Creatoren kan lave en ændring af et produkt i butikken; butikken beholder den godkendte version, til ændringen er godkendt. Ordrelinjen husker den solgte version, og admin henter printfilen på ordren. Nye notifikationer: godkendt, ændring godkendt, afvist med note og (til admin) kunne ikke lægges i butikken.
- **Produktdesigner, ny grundpris og pensionering (schema-version 37):** en ny grundpris når designer-produkterne i butikken i baggrunden (creatorens procent eller beløb bevares), og creatoren får "ny pris". Et salg afregnes efter den pris, butikken havde. En ny pris gør ikke længere ventende designs forældede. "Pensionér" på et grundprodukt tager dets produkter ud af butikken (de bevares til ordrehistorikken), afviser dets ventende designs og giver creatorne besked; det kan ikke fortrydes.
- **Produktdesigner, Printful:** Printful-token (krypteret) og opsætningsvejledning under Settings → Produktdesigner, "Importér fra Printful" på Grundprodukter (et katalogprodukt bliver en kladde med farver, størrelser og sider) og mockups fra Printfuls mockup-generator, når et design på et Printful-grundprodukt sendes til godkendelse. Fejler Printful, bruges mockups fra creatorens browser, og admin får besked.
- **Produktdesigner, afregning (review):** en refundering af et designer-produkt tager creatorens fortjeneste tilbage forholdsmæssigt, så en fuldt refunderet linje altid ender på 0. Et salg uden moms (momsfritaget kunde, eksport) sammenlignes med grundpris og fortjeneste uden moms. I en kampagne får creatoren aldrig mere end sin fortjeneste.
- **Settings med faner:** Merch Dashboard → Settings er delt i fanerne Generelt, Salg og udbetalinger, Alerts og Produktdesigner. Efter gem kommer man tilbage til samme fane.
- **Produktdesigner, creatorens Produkter:** sektionen Produkter viser "Dine designs": designer-produkter i butikken (pris og link), til godkendelse (ny eller ændring), afvist med admins note og taget ud af butikken, med en knap til designeren.
- **Produktdesigner, Gelato:** Gelato-API-nøgle (krypteret), butiks-id og opsætningsvejledning under Settings → Produktdesigner, "Importér fra Gelato" på Grundprodukter (en Gelato-skabelon bliver en kladde med farver, størrelser og en side pr. billedfelt) og mockups fra Gelato, når et design på et Gelato-grundprodukt sendes til godkendelse: der oprettes et produkt fra skabelonen i Gelato-butikken, og dets billeder bliver designets mockups. Fejler Gelato, bruges mockups fra creatorens browser, og admin får besked.
- **Produktdesigner, grundprodukter fra kataloget (eksperimentel, schema-version 38):** "Nyt grundprodukt" kan vælge produktet direkte i Printfuls katalog (søgning på ord og kategori) eller i et Gelato-katalog med én skabelon som render-motor. Farver, størrelser og sider vælges med flueben. Leverandøren renderer produktet uden design i hver farve og med en markør pr. side i baggrunden; printområdet måles automatisk, og designeren viser ét rent foto pr. farve (ny baggrund pr. farve på hver side). Gelatos farver og størrelser kommer fra kataloget, farvekoderne måles, og Gelato-mockups placeres pr. side. En fejlet import viser årsag, kald og leverandørens besked med "Prøv igen", og admin får notifikationen "Grundprodukt kunne ikke importeres"; "Vis leverandørens svar" hjælper med fejlfinding. Kræver PHP-udvidelsen GD.

- **Sletteanmodninger (schema-version 40, ADR-083):** en creator kan bede om at få slettet et produkt, der er lavet uden for produktdesigneren. Anmodningen går til manuel behandling under Merch Dashboard → Removal requests, produktet bliver i butikken imens, og pluginet sletter det aldrig selv.
- **Grundprodukter fra Gelato:** katalogmenuen er væk. Kilden hedder "Fra en Gelato-skabelon" og beder kun om skabelon-id'et, for det er skabelonen, der bestemmer produktet.
- **Creatorens rabatkode oprettes automatisk:** har en creator aldrig haft en rabatkode, opretter systemet den første, når creatoren trykker "Vis rabatkode" eller "Nulstil". En kode, admin har afsluttet, kommer ikke tilbage på den måde.
- **Produktdesigner, creatorens produkter (eksperimentel):** en startet ændring vises ikke længere som kladde og kan annulleres. Et produkt kan sættes i kladde og tilbage i butikken uden ny godkendelse. Slet kræver ordet SLET og flytter designet til "Slettede designs", hvor det kan ses igen og slettes permanent; hvad der har været i butikken, beholder versioner og filer til ordrerne. Navnet er creatorens navn + grundproduktet + en valgfri tilføjelse, to produkter kan ikke hedde det samme, og beskrivelsen kommer fra grundproduktet. Lag har fået egen boks.
- **Produktdesigner, varianter (eksperimentel):** en farve eller størrelse med ét valg er ikke en variant, og én af hver giver et simpelt produkt.
- **Fonte:** administreres under Indstillinger → Fonte og deles af alerts og designeren. Otte standardfonte er klar uden nøgle.
- **E-mailnotifikationer på profilen:** navne og beskrivelser er skrevet til creatoren.
- **Produktdesigner, creator-dashboard (eksperimentel):** ny opsætning med topbjælke og tre kolonner, ingen synlig overskrift, og menupunktet hedder Produktdesigner. Fortjenesten er altid synlig, og creatoren får at vide, at mockups oprettes før godkendelse, og at vi giver svar ved fejl. Rettet: editoren delte CSS med OBS-overlaydesigneren og blev klippet til en mørk boks. Rettet: fotos fra Gelato mistede deres gennemsigtige baggrund ved import, så den blev sort; allerede importerede fotos kræver en ny import.
- **Produktdesigner, samlet admin:** Designs, Grundprodukter, Kliparts, Kampagner, Broderipakker, Notifikationer og designerens indstillinger ligger nu som faner under ét menupunkt, Produktdesigner. Fanen i Indstillinger er væk, og gamle adresser, også i sendte mails, fører til den rigtige fane.
- **Produktdesigner, broderi (eksperimentel):** en side kan broderes med en broderipakke, som admin sætter op under Produktdesigner → Broderipakker og vælger pr. side, også ved katalogimport. Pakken "Gelato" har de 15 tråde og højst 6 pr. side. Designerens farver bliver til nærmeste tråd, creatoren kan vælge en anden tråd for hver, og printfilen holder kun trådfarver. Serveren afviser en printfil, der ikke holder sig til pakken. Andre sider og produkter er uændrede.
- **Produktdesigner, ekstra designområder (eksperimentel, schema-version 39):** ét designområde er med i grundprisen, og hvert ekstra område koster et fast beløb oveni, som sættes på grundproduktet. Beløbet tilfalder virksomheden, og designeren viser det i prisen. "Nyt grundprodukt" fra Gelato viser billedlagenes mål med en påmindelse om at tjekke, at de fylder hele området.
- **Store og små designområder (schema-version 44, eksperimentel):** hver side på et grundprodukt er et stort (standard) eller et lille område, valgt på siden, og grundproduktet har en pris pr. ekstra stort og pr. ekstra lille område. Det dyreste område, creatoren bruger, er med i grundprisen, og hvert andet brugt område lægger sin pris oveni som sikret grundpris for virksomheden. Designeren viser prisen (projektejerens valg 2026-11-03).
- **Udfyld manglende prisbilleder (ADR-090):** har en creator salg, hvis udbetaling er ukendt, fordi ordrelinjens prisbillede mangler momsstatus eller helt mangler, viser creatorens side under "Priser" linjerne med, hvad der sker med hver, og udbetalingen som ikke momsregistreret og som momsregistreret. Efter et flueben udfylder admin dem: momsstatus efter creatorens momshistorik på salgsdatoen, ellers "ikke momsregistreret" (eller én valgt status for alle), og et manglende prisbillede får den andel, der gælder nu. Afregnede linjer, designer-produkter, linjer uden gemt moms og salg før afregningsstarten røres ikke. Én transaktion under creatorens lås, audit `sales_line_pricing_backfilled`. Siden Udbetalinger linker dertil. Ingen migration.

### Removed

- **Admins opsætning af creator-siden (25.9.6):** fanen "Creator-siden" under Alerts, dens route og bundle; den faste designer erstatter den (ADR-088).

### Changed

- **Salgsmails viser beløb inkl. moms:** mailen og klokken "Nyt salg" til creatoren viser salget, prisen og ændringer i salget inkl. moms (fx 330,00 kr. i stedet for 264,00 kr.), som kunden betalte.
- **Momsstatus er altid kendt på nye ordrelinjer:** en ny ordrelinjes prisbillede får "ikke momsregistreret", medmindre creatoren er registreret som momsregistreret, så dens udbetaling aldrig bliver ukendt af den grund.
- **Beskrivelser fra leverandører:** en HTML-tag efterlader nu et mellemrum, så ord ikke klistres sammen (fx "GeneralTo").

- **Produktdesigner:** "Importér fra Printful" (produkt-id) og "Importér fra Gelato" (skabelon-id med skabelonens forhåndsvisning som baggrund) er erstattet af katalogvalget. Printfuls layout-skabeloner bruges ikke længere.

## [1.4.0] - 2026-10-28

Fase 29: notifikationer på mail i butikkens design og ved en klokke i creatorens dashboard, en admin-side til at slå hver notifikation til og fra, og administrator-mails. Schema-version 34 (migration 34 opretter `merchboard_notifications` ved opdatering fra 1.3.x; ingen manuelle trin). Fase 29 er reviewet og runtime-testet på Local 2026-10-28. Opdateringen står i DEVELOPMENT.md ("Release 1.4.0").

### Added

- **Notifikationer (fase 29, ADR-079):** grundlaget for notifikationer på mail i butikkens design (WooCommerce' farver, logo, skrift og afsender) og ved en klokke i dashboardet, med et katalog over 36 notifikationer til creators og administratoren. Ny admin-side Merch Dashboard → Notifikationer med til/fra pr. notifikation og kanal, eksempel på hver mail, testmail og log. I creatorens dashboard en klokke øverst med en rød boble med antal ulæste og et panel med notifikationerne som tekst, og under Profil kortet "E-mailnotifikationer", hvor creatoren kan slå mails fra, der ikke er vigtige. Notifikationerne udløses af salg, udbetalinger, afregningsbilag, kategoriforslag, rabatkoden, kontoen, priser, nyheder og alerts (chatbot, webhooks, YouTube-vilkår og API-nøgler). Administratoren får mails om nye udbetalinger, kategoriforslag, åbne sager og fejl. Én gang i døgnet får creatoren besked, når mere kan udbetales. Schema-version 34.

## [1.3.1] - 2026-10-26

Rettelse til 1.3.0. Ingen databaseændringer (schema-version 33). Opdateringen står i DEVELOPMENT.md ("Release 1.3.1").

### Fixed

- **Foreslåede billeder i Profile:** et foreslået logo, banner eller mobilbanner blev vist som et knækket billede i creatorens dashboard, fordi browseren blokerede det (dashboardets sikkerhedspolitik tillader ikke `blob:`-billeder). Billedet vises nu som en `data:`-adresse, som politikken tillader; politikken er uændret. Fundet af projektejeren på ccmerch.dk (`(blocked:csp)`). Administratorens visning og butikken var ikke berørt.

## [1.3.0] - 2026-10-26

Fase 28: creatoren foreslår ændringer til sin produktkategori (navn, beskrivelse, logo, bannere, link og sociale links i CCMerch Kategoribannere), og en administrator godkender hver ændring, før den vises i butikken. Pluginet opretter og styrer creatorens rabatkode, hvis rabat er præcis creatorens fortjeneste på egne produkter. Schema-version 33 (migration 32–33 kører ved opdatering fra 1.2.0; bioer og sociale links bliver ventende forslag). Fase 28 er reviewet og runtime-testet på Local 2026-10-26. Opdateringen står i DEVELOPMENT.md ("Release 1.3.0").

### Added

- **Creatorens kategori (fase 28, ADR-077):** Profile i dashboardet viser creatorens produktkategori, som butikken viser den, og creatoren foreslår navn, beskrivelse, logo, banner og mobilbanner med link og sociale links (Instagram, TikTok, YouTube, X, Facebook, Kick og Twitch) i bannerpluginet CCMerch Kategoribannere. Intet ændres, før en administrator har godkendt det på den nye admin-side "Category proposals" (kø pr. creator, nu og foreslået side om side, godkend, afvis med note, godkend alle; antal ventende i menuen). Billeder venter ikke-offentligt; logoet skal være kvadratisk og skaleres ned til 1000 × 1000 px. Schema-version 32–33.

- **Creatorens rabatkode (fase 28, trin 28.5, ADR-078):** "Opret rabatkode" på creatorens side opretter koden og en WooCommerce-kupon, hvis rabat er præcis creatorens fortjeneste på hvert af creatorens egne produkter (forskellige andele pr. produkt) og intet på andre creators' varer; kan ikke kombineres med andre kuponer. En ny kode gør den gamle ugyldig med det samme. Creatoren kan selv nulstille koden i "Din rabatkode" ("Nulstil og generér ny rabatkode", højst 3 nye koder inden for 24 timer; `POST /me/discount-code/reset`). Koden er navn + 6 tilfældige tegn.

### Changed

- **Rabatkoder (fase 28, trin 28.5, ADR-078):** manuel registrering af en eksisterende kupon er fjernet. Koder registreret før 1.3.0 virker som før, indtil en ny kode oprettes.
- **Profile (fase 28):** "Bio" er blevet til kategoriens beskrivelse, og de sociale links ligger på kategorien. Ved opdateringen bliver creatorernes bioer og links ventende forslag; "Websted" og links uden for platformenes domæner udgår.

### Fixed

- **Review før 1.3.0 (fase 28, trin 28.6):**
  - "Godkend alle" godkender kun de kategoriforslag, admin har set; et billede, der kom til bagefter, venter.
  - En godkendelse, der fejler, mister ikke længere det foreslåede billede.
  - `\` i kategoriens navn og beskrivelse bevares.
  - Et `http://`-link i kategorien (fra bannerpluginet) gør ikke længere Profile og Overview ugyldige.
  - Ikke-gemte ændringer i profilformularen bevares efter en upload.
  - "Genberegn" på en ordre med creatorens kode efter en nulstilling fordeler ikke længere rabatten på andre creators' varer.
  - En kupon, der ikke kunne flyttes til papirkurven, tolkes ikke længere som gennemført.
  - Et andet plugins `rest_pre_serve_request`-filter, der returnerer `null`, får ikke længere alle REST-kald til at fejle.

## [1.2.0] - 2026-10-25

Fase 27: importværktøjerne er fjernet, og administratorer kan se som en creator og slette creators. Schema-version 31 (migration 30–31 kører ved opdatering fra 1.1.0). Fase 27 er reviewet og runtime-testet på Local 2026-10-25. Opdateringen står i DEVELOPMENT.md ("Release 1.2.0").

### Added

- **Slet en creator (fase 27, trin 27.3, ADR-076):** "Slet" på Creators-listen med en bekræftelsesside (creatorens navn skrives som bekræftelse). En creator uden salg, udbetalinger eller afregningsbilag slettes helt; en creator med historik bevares anonymt som "Slettet creator #id" (schema-version 31). Produktkoblinger, kategori, rabatkode, alerts og brugerens creator-rolle fjernes; den økonomiske historik og audit-loggen bevares. Afvist mens en udbetaling venter.

- **"Se som creator" (fase 27, trin 27.2, ADR-075):** en administrator med `merchboard_manage_creators` kan åbne creator-dashboardet som en aktiv creator og handle der i højst en time (knap på creatorens side og række-handling i listen). Dashboardet viser en bjælke med "Stop med at se som creatoren". Udbetalinger, gavekortkoder, chatbot-forbindelse, YouTube-vilkår og nye hemmeligheder er afvist, og OBS-URL'en vises ikke. Start, slut og alle ændringer under sessionen auditeres.

### Removed

- **Importværktøjerne (fase 27, trin 27.1):** fanen "Import" fra MerchAlert og undermenuen "Import fra Product Vendors" er fjernet, nu hvor de er kørt i produktion. De importerede og migrerede data, de gamle OBS-links og audit-posterne bevares. Schema-version 30 sletter værktøjernes optioner.

## [1.1.0] - 2026-10-25

Alerts (fase 25: MerchAlert integreret i Merch Dashboard med overlay til OBS, lyde, chatbots til Twitch, Kick og YouTube, historik, nyheder, alert-API og webhooks) og migreringen fra WooCommerce Product Vendors (fase 26). Schema-version 29 (migration 18–29 kører ved opdatering fra 1.0.1). Fase 25 er godkendt af projektejeren 2026-10-24 og runtime-testet (71 punkter); alert-API og webhooks er endeligt godkendt 2026-10-25 efter SparkyBot-tjekket. Fase 26 er runtime-testet på Local 2026-10-25. Produktionsproceduren står i DEVELOPMENT.md ("Release 1.1.0").

### Added

- **Produktbilledet i webhooks og alert-API (fase 25, trin 25.12.5, ADR-073 pkt. 11):** JSON-webhooks og `GET /alerts/api/events` sender `image` med URL'en til produktets billede i butikkens produktstørrelse; Discord-webhooks viser billederne under beskeden. Alert-API og webhooks er endeligt godkendt efter SparkyBot-tjekket (25.12.3).
- **Review af migreringen fra Product Vendors (fase 26, trin 26.4, ADR-074 pkt. 12):** tørkørslen viser, hvad produktkategorien gør ved andre produkter, og foreslår kun en kategori med vendorens egne produkter; en genkørsel kobler aldrig igen, hvad administratoren har fjernet; vendors, hvis administratorer ikke har en Product Vendors-rolle, springes over og vises; deaktiverede creators vises. Kun én kørsel ad gangen, en afbrudt kørsel genoptages, og rollefjernelsen gælder kun den bruger, migreringen koblede, og kræver `promote_user` pr. bruger. "Flyt vendors" deaktiveres, når et valg ændres uden en ny tørkørsel.
- **Produktkategori ved migreringen fra Product Vendors (fase 26, trin 26.2.1, ADR-074 pkt. 11):** migreringen kobler også en produktkategori pr. vendor til creatoren, så nye produkter og nye salg kobles automatisk. Tørkørslen foreslår den kategori, flest af vendorens produkter ligger i, og man kan vælge en anden eller ingen; en creators eksisterende kategori bevares, og en anden creators kategori flyttes aldrig.
- **Fjern Product Vendors-roller (fase 26, trin 26.3, ADR-074):** efter migreringen fjerner afsnittet "Fjern Product Vendors-rollerne" PV's tre roller fra de markerede migrerede brugere, så de kun har Merch Dashboard-adgang; andre roller røres ikke. Advarer, hvis en bruger også administrerer en vendor, der ikke er migreret. Kræver bekræftelse og `promote_users`; audit `vendor_roles_removed`.
- **Migrering fra WooCommerce Product Vendors (fase 26, trin 26.2, ADR-074):** knappen "Flyt vendors" under tørkørslen flytter vendors til Merch Dashboard: creator (ny eller brugerens eksisterende), brugerkobling, afregningsstart = migreringens tidspunkt for nye creators og kobling af vendorens frie produkter. Kræver backup-bekræftelse og samme tørkørsel; en genkørsel tilføjer kun det, der mangler. Audit `vendor_imported` og `vendor_import_completed`; optionen `merchboard_vendor_import` slettes ved opt-in-afinstallation.
- **Migrering fra WooCommerce Product Vendors, tørkørsel (fase 26, trin 26.1, ADR-074):** undermenuen Merch Dashboard → Import fra Product Vendors viser, mens Product Vendors er aktivt, hvad migreringen vil gøre pr. vendor: ny creator eller brugerens eksisterende creator, valg af bruger, når en vendor har flere administratorer, produkter, der kobles eller bliver stående hos en anden creator, og afregningsstart. Product Vendors læses gennem sit eget API, og intet skrives endnu.
- **Adgang pr. creator til alert-API'en (fase 25, trin 25.12.4, ADR-073):** administratoren giver hver creator adgang til API-nøgler og webhooks hver for sig direkte på Merch Dashboard → Alerts → API (slået fra som standard). Creators, der allerede havde nøgler eller webhooks, beholdt adgangen (schema-version 28).
- **Webhooks til creatorens egne bots og Discord (fase 25, trin 25.12.2, ADR-073):**
  - **Formater:** under Alerts → Webhooks (egen side ved siden af Alerts → API-nøgler) kan creators tilføje op til 3 webhooks. JSON-formatet er én signeret hændelse pr. betalt ordre i SparkyBots format, og Discord-formatet skriver chatbeskeden i en kanal.
  - **Signeringsnøgle:** den indsættes fra modtageren, eller Merch Dashboard laver en.
  - **Levering:** ét forsøg pr. levering via Action Scheduler og pause efter 10 fejl i træk. Der er også test, genoptag og leveringslog.
  - **Admin:** administratoren kan slå en creators webhooks fra.
  - **Database:** schema-version 27.
- **Alert-API til creatorens egne bots (fase 25, trin 25.12.1, ADR-073):** creators kan oprette API-nøgler under Alerts → API-nøgler og hente deres købs-alerts til egne bots med `GET /merchboard/v1/alerts/api/events` (cursor, én hændelse pr. ordrelinje, ingen persondata ud over det frivillige brugernavn). Nøgler vises én gang og gemmes som hash; testhændelser og gensendelser markeres. Administratoren slår API'en til under Merch Dashboard → Alerts → API (slået fra som standard) og kan tilbagekalde en creators nøgler. Schema-version 26.
- **Nyheder til creators (fase 25, trin 25.11, ADR-072):** undermenuen Merch Dashboard → Nyheder, hvor administratoren skriver beskeder med enkel formatering (fed, kursiv, lister og links), forhåndsviser, udgiver, retter og trækker tilbage og kan se, hvilke creators der har set og lukket hver besked. Alle aktive creators ser den nyeste besked én gang som popup i dashboardet og alle beskeder på den nye side "Nyheder". Schema-version 25.
- **Beløb i alerts (fase 25, tilføjelse efter trin 25.10.1):** alert-tekster og chatbeskeder kan vise `$Price` (pris pr. stk.), `$LineTotal` (pris × antal) og `$Total` (alt fra creatoren i ordren): det kunden betalte inkl. moms efter rabat, i butikkens valuta. `$OrderNumber` er fjernet og viser intet. Under teksterne forklarer "Hvad betyder variablerne?" hver variabel. Schema-version 24 gemmer beløbene, når en ordre betales; ældre alerts viser dem tomme. MerchAlerts `$Amount` bliver `$Total`.
- **Import fra MerchAlert (fase 25, trin 25.10.1, ADR-065 pkt. 10):** fanen "Import" under Merch Dashboard → Alerts flytter alerts fra det gamle plugin MerchAlert én gang efter en tørkørsel og en bekræftelse (backup): hver creators overlay med samme OBS-URL, indstillinger og lyde, alert-historikken (uden kundernes fornavne), chatbottens skabelon, til/fra og sendte beskeder, det globale overlay (slået fra), de godkendte fonte og Google Fonts-nøglen, lydgrænserne og brugernavnsfeltet. En MerchAlert-creator matches på sin produktkategori; creators uden match vises og springes over. MerchAlerts data læses kun. En ny kørsel tilføjer kun det, der mangler, og bevarer creatorens senere ændringer. Twitch-logins flyttes ikke. Ingen migration.
- **Opsætning af creator-siden (fase 25, trin 25.9.6):** fanen "Creator-siden" under Merch Dashboard → Alerts, hvor administratoren bestemmer, hvordan creatorernes side "Overlay-indstillinger" ser ud: kortene i fuld bredde øverst eller i venstre eller højre kolonne og deres rækkefølge, felternes rækkefølge i hvert kort og om kortet "Designs" er kompakt (forhåndsvisningen skjult, til creatoren åbner den). Træk og slip eller knapper; gemmes automatisk; "Nulstil til standard". Alle kort og felter bliver på siden, og designeren står altid nederst. Ingen migration.
- **Creatorens egne designs (fase 25, tilføjelse efter trin 25.9.5):** kortet "Designs" øverst under Alerts → Overlay-indstillinger. Creatoren gemmer sit overlays nuværende design (udseende, tekster og lyde) under et navn, fx ét til hver del af en stream, og kan senere tage det i brug, overskrive det med det nuværende design, omdøbe og slette det. Højst 10 designs pr. creator; kun creatoren selv ser og bruger dem. Standard-overlays vælges fra samme kort. Overlay-URL'en bliver altid. Ingen migration.
- **Standard-overlays (fase 25, trin 25.9.5):** administratoren kan designe og navngive standard-overlays under Merch Dashboard → Alerts → "Standard-overlays". Creators ser dem med en forhåndsvisning under Alerts → Overlay-indstillinger og kan kopiere en ind i deres eget overlay som udgangspunkt (udseende og tekster); deres lyde og overlay-URL bliver.
- **Globalt overlay (fase 25, trin 25.9.4):** fanen "Globalt overlay" under Merch Dashboard → Alerts giver et selvstændigt OBS-overlay, der viser alle creators alerts, med egen URL, testalert, "Afspil seneste ordre", designer, lyde og billeder (de samme kort som creators). Det er slået fra som standard og totalt adskilt fra creators' overlays. MerchAlerts globale overlay-URL virker videre efter importen.
- **Ordrelog for alerts (fase 25, trin 25.9.3):** fanen "Ordrelog" er nu den første fane under Merch Dashboard → Alerts. Den viser statuskort og ordrerne med alerts for i dag, de seneste 24 timer eller alle, på tværs af creators, med varer og chatbottens udfald pr. platform. Kun visning; "Opdatér" henter de seneste ordrer. Schema-version 23 tilføjer to indekser.
- **Grænser for lydfiler (fase 25, trin 25.9.2):** administratoren vælger i Settings → Alerts den største lydfil (100 KB–500 MB, standard 10 MB) og den længste lyd (1 sekund–60 minutter, standard 30 sekunder), som i MerchAlert. Grænserne gælder for nye uploads fra creators og til lydbiblioteket; lyde, der allerede er uploadet, bliver. Creatorens dashboard og lydbiblioteket viser de aktuelle grænser. Administratoren kan desuden give en enkelt creator egne grænser på creatorens redigeringsside, fx ved særlige behov; tomme felter betyder standardgrænserne. Kortet "Sounds" i creatorens dashboard fortæller, at creatoren kan kontakte os for at anmode om andre grænser.
- **Brugernavn i checkout (fase 25, trin 25.9.1, ADR-065 pkt. 9):** et valgfrit felt i både klassisk og blok-checkout, hvor kunden kan angive det brugernavn, der vises i creatorens alert og chat. Slået fra som standard og kun vist, mens alerts er slået til, og kurven indeholder en creators produkt. Kunden sætter først flueben i "Vis mit brugernavn i creatorens livestream (overlay og chat). Det vises offentligt."; først da kommer feltet frem, og kun da bruges navnet. Alerten sendes stadig uden afkrydsning, men anonymt. Label og afkrydsningstekst kan redigeres i Settings → Alerts. Højst 50 tegn; gemt som ordre-meta via WooCommerce CRUD (HPOS) og slettet ved opt-in-afinstallation.
- **Privatlivspolitik og vilkår for YouTube-chatbotten (fase 25, trin 25.8.5, ADR-071):** offentlige sider under dashboardets adresse (`legal/youtube`, `legal/youtube-privacy`, `legal/youtube-terms`, på dansk med `/da`) til Googles krav. Teksterne redigeres under Merch Dashboard → Alerts → "YouTube-vilkår" (engelsk og dansk, med et komplet udkast). Pladsholderne `[COMPANY]`, `[CVR]`, `[ADDRESS]` og `[EMAIL]` udfyldes fra indstillingerne, når siderne vises: de nye felter virksomhedsnavn og kontakt-e-mail (Settings → "Virksomhedsoplysninger"), afregningsbilagenes CVR-nummer og WooCommerces butiksadresse. Teksterne offentliggøres, når alle oplysninger er udfyldt. Creatoren skal sætte kryds ved privatlivspolitikken og vilkårene, før botten tilføjes, og administratoren, før bot-kontoen logges ind; godkendelsen gemmes med version og auditeres. En ny version stopper YouTube-beskeder, indtil den er godkendt.
- **YouTube-chatbot (fase 25, trin 25.8.4, ADR-070, schema-version 22):** YouTube er tredje platform i den fælles chatbot. Administratoren gemmer en Google-app (Client ID og Secret fra et Google Cloud-projekt med YouTube Data API v3) og logger ind med bottens Google-konto; creatoren tilføjer botten til sin YouTube-kanal under Alerts → Chatbot (`youtube.readonly`). Botten skriver i livestreamens chat med sin egen kanal (højst 200 tegn). Er creatoren ikke live, når ordren kommer, tjekkes én gang til efter 5 minutter; er creatoren stadig ikke live, springes ordrens beskeder over (projektejerens beslutning 2026-10-21: så få API-kald som muligt, højst to live-tjek pr. ordre). Live-tjek sker kun, når der er noget at sende; ved opbrugt kvote venter beskeder til midnat Pacific Time. Bottens og creatorens Google-tokens gemmes krypteret og tilbagekaldes ved "Fjern botten"/"Afbryd botten". Admin-fanen "Chatbot" viser YouTubes indlejrede live-chat. Migration 22 gør kanalkolonnerne bredere (`broadcaster_id` 64, `broadcaster_login` 100 tegn). `KickTokens` er erstattet af den fælles `CreatorTokens`. En besked, YouTube afviser (fx i en privat livestream), logges med Googles fejltekst og forklares for creatoren og administratoren.
- **Kick-chatbot og fælles chatbot-motor (fase 25, trin 25.8.2, ADR-069, schema-version 21):** chatbotten virker nu ens på Twitch og Kick. Creatoren får et kort pr. platform under Alerts → Chatbot og tilføjer botten til sin Kick-kanal ved at godkende `chat:write` hos Kick (OAuth 2.1 med PKCE); skabelonen er fælles, og beskeder slås til og fra pr. platform. Kick sender som appens bot (`type: "bot"`) med creatorens eget token, som gemmes krypteret, fornyes automatisk og tilbagekaldes ved "Fjern botten". Admin-fanen "Chatbot" har en Kick-sektion (app, bottens navn, redirect- og webhook-URL) og viser kanaler og chatvinduer for begge platforme; Kicks webhook verificeres med RSA og Kicks offentlige nøgle. Migration 21 gør kanaler, beskedlog og chatlog platformsbevidste (eksisterende Twitch-data bevares). Ruterne under `/me/alerts/chatbot` har nu platformen i stien, og admin-chatten er `/alerts/chat/{platform}/{creator}`.
- **Twitch-chatbot (fase 25, trin 25.8, ADR-066, schema-version 20):** botten skriver i creatorens Twitch-chat, når nogen køber creatorens merch, og opfylder Twitchs krav til chatbot-badge og chat-identitet: beskeder sendes med Send Chat Message og et app access token, og botten lytter via en EventSub-webhook. Admin-fanen Merch Dashboard → Alerts → "Chatbot": Twitch-app (Client ID og Secret), log ind med bot-kontoen, beskedform (én pr. ordrelinje eller én pr. ordre med tilpasselig produktliste), rate limit, kanalerne og et chatvindue med "Send som botten" (Twitchs indlejrede chat, hvor webhooks ikke kan modtages). Creatoren tilføjer selv botten til sin kanal under Alerts → Chatbot, slår beskeder til og fra, retter skabelonen og sender en testbesked. Afsendelsen går gennem Action Scheduler med beskedlog (ingen dobbelte beskeder) og kø efter Twitchs rate limit; gensend fra historikken sender også chatbeskeden. Migration 20 tilføjer `merchboard_alert_chatbot`, `merchboard_alert_chat_messages` og `merchboard_alert_chat_log` (24 timer, 200 pr. kanal). Kun alert-variablerne (beløbene kom med tilføjelsen efter trin 25.10.1, se "Beløb i alerts"). Opt-in-afinstallation sletter tabellerne og de to nye options.
- **Alert-historik (fase 25, trin 25.7):** siden Alerts → Historik viser creatorens ordrer med alerts (10 pr. side), med "Gensend alert" og "Gensend ordre", "Anonymisér brugernavne" (gemmes for brugeren) og knappen "Stop alle alerts", der med det samme fjerner alerten på streamen og tømmer køen. Ruterne `GET /me/alerts/history`, `POST …/alerts/{id}/resend`, `POST …/orders/{id}/resend`, `POST /me/alerts/stop` og `GET`/`PATCH /me/alerts/preferences`. Overlayet genindlæser sig nu straks, når dets indstillinger gemmes.
- **Tekst rundt om billedet (fase 25, trin 25.6.11):** hovedteksten kan placeres "Rundt om billedet" i stedet for i sin tekstboks: teksten løber langs en ramme om produktbilledet og glider rundt, med eller mod uret og i fire hastigheder, gentaget hele vejen rundt eller én gang. Virker med animationer og tekstfyld; eksemplet og designeren viser det. Indstillingen `text_frame`.
- **Tekst med baggrund (fase 25, trin 25.6.10):** "Tekstfyld" pr. tekst: en gradient eller et mønster (regnbue, nordlys, solnedgang, hav, ild, guld, slikstriber, matrix) eller et billede fylder bogstaverne, stille, glidende eller faldende; også sammen med animationerne. Kortet "Billeder til tekst" til egne billeder (PNG, JPG, GIF eller WebP; animerede GIF'er bevæger sig) og admin-fanen "Images" med et billedbibliotek, som creators kan vælge fra. Ruterne `POST`/`DELETE /me/alerts/overlay/images` og indstillingen `text_fills`.
- **Tekstanimationer (fase 25, trin 25.6.9):** kortet "Animationer": vælg for hoved- og sekundærteksten hver for sig, hvordan teksten kommer ind (12 animationer, fx skrivemaskine, split, bølge, 3D-spin), en effekt mens den vises (10, fx neonglød, glitch, dansende skygge, smeltende) og hvordan den forsvinder (10), med farve og hastighed. Et eksempel i kortet afspiller det valgte i loop, og "Afspil animation" i designeren viser det på overlayet, også før det er gemt. Egne implementeringer inspireret af kendte CSS-teksteffekter. Indstillingen `animations` i `PATCH /me/alerts/overlay`.
- **Navne på bibliotekslyde (fase 25, trin 25.6.7):** administratoren kan give en lyd i lydbiblioteket et navn ved upload eller med "Omdøb"; creators ser navnet. Omdøbning auditeres.
- **Alertens længde efter lyden (fase 25, trin 25.6.8):** "Vis alerten så længe lyden spiller" under Timing: en alert med lyd vises præcis så længe lyden varer. `display_from_sound` i `PATCH /me/alerts/overlay`.
- **Designeren: flere lag og justering (fase 25, trin 25.6.6):** Shift-, Ctrl- eller Cmd-klik vælger flere bokse, som flyttes sammen; knapper til venstre-, højre-, top- og bundjustering og centrering vandret og lodret, i forhold til lærredet eller de valgte elementer. Fortryd og gentag med Ctrl+Z og Ctrl+Shift+Z (eller knapperne "Fortryd" og "Gentag"). Boksen til sekundær tekst vises kun, når sekundær tekst er slået til, og designeren kan ikke længere slå sekundær tekst fra ved en fejl.
- **Tekststørrelse i alert-boksene (fase 25, trin 25.6.5):** ny indstilling "Tekststørrelse i boksene": fast størrelse (som før), formindsk teksten så den passer i boksen (skriftstørrelsen er den største), eller lad boksen vokse med teksten (nedad, eller opad når boksen er i den nederste halvdel af skærmen; billedet flytter så op sammen med hovedteksten). Indstillingen `text_fit` i `PATCH /me/alerts/overlay`; overlay og designer viser det samme.
- **Købs-alerts, fundament (fase 25, trin 25.2, ADR-065, schema-version 18):** nyt modul `Alerts` (integrationen af MerchAlert), som startes sammen med WooCommerce-modulet. Når en ordre bliver betalt (`processing` eller `completed`), registreres én alert pr. produktlinje for den aktive creator, produktet er tilknyttet (`ProductCreatorLink`; kategori-mappingen slår dermed alerts til), i den nye tabel `merchboard_alert_events` (migration 18; unik pr. ordrelinje og creator, så status-skiftet fra processing til completed ikke giver dubletter). Alerten gemmer ordrenummer, produkt, variation, antal, billede, kategorier og kundens frivillige brugernavn (fornavnet gemmes ikke; migration 19 fjernede kolonnen igen, se Changed) (`_merchboard_alert_username`, med MerchAlerts `_ccmerch_username` som fallback). **Slået fra som standard:** en administrator med den nye capability `merchboard_manage_alerts` (`RoleManager::VERSION` 6) slår alerts til under Settings → Alerts (audit `settings_updated`), og der registreres intet, mens MerchAlert er aktivt. Endnu intet overlay, ingen dashboard-sektion og ingen chatbot (trin 25.3–25.10). Danske oversættelser. Testet automatisk, ikke runtime-verificeret.
- **Alert-overlay for OBS (fase 25, trin 25.3, ADR-065, schema-version 19):** en offentlig overlay-side på `/merchboard-alerts/overlay/{id}/` (og MerchAlerts `/ccmerch-alert/creator-overlay/{id}/`, så eksisterende OBS-opsætninger virker efter importen, kun når MerchAlert ikke er aktivt) viser creatorens nye alerts med MerchAlerts udseende og animation. Det hemmelige overlay-ID (128 bit) er adgangen. Siden long-poller det offentlige feed `GET merchboard/v1/alerts/overlay/{id}/feed` (cursor på alert-id, så ingen alert springes over eller vises to gange; højst 60 forespørgsler pr. overlay pr. minut; 404 for ukendt ID og inaktiv creator). Ny tabel `merchboard_alert_overlays` (migration 19); overlay-indstillingerne har MerchAlerts nøgler og standarder, men CSS-værdier valideres strengt. Skabelonerne erstattes i ét gennemløb. Nyt TypeScript-bundle `build/overlay.js` uden React. Overlays oprettes først fra creatorens dashboard (trin 25.4). Danske oversættelser. Testet automatisk, ikke runtime-verificeret.
- **Sektionen "Alerts" i creator-dashboardet (fase 25, trin 25.4, ADR-065):** creatoren opretter sit overlay, får browser source-URL'en til OBS (kopiér, åbn), kan oprette en ny URL (den gamle holder op med at virke; kræver bekræftelse), sende en testalert med et tilfældigt af sine publicerede produkter og ændre overlayets tekst, sekundære tekst, tekststil, boks, billedkvalitet og timing. Nye REST-routes `GET`/`POST`/`PATCH /me/alerts/overlay`, `POST /me/alerts/overlay/regenerate` og `POST /me/alerts/overlay/test`. Audit `alert_overlay_created` og `alert_overlay_id_regenerated` (uden ID'er). Testalerts leveres gennem overlayets feed og gemmes ikke. Sektionen siger til, når købs-alerts er slået fra, eller MerchAlert stadig er aktivt. Danske oversættelser. Testet automatisk, ikke runtime-verificeret.
- **Overlay-designer og alert-fonte (fase 25, trin 25.5, ADR-065 og ADR-067):** i sektionen "Alerts" placerer og skalerer creatoren billede, hovedtekst og sekundær tekst på et 1920 × 1080-lærred (pointer eller egenskabspanel, snap-to-grid, gem og nulstil layout) og vælger en font blandt dem, administratoren har godkendt. Ny admin-undermenu Merch Dashboard → Alerts med fanen "Fonts": Google Fonts API-nøgle (vises aldrig igen), katalog fra Google Fonts (gemmes i 30 dage), godkend og fjern fonte (audit). Godkendte fonte indlæses fra Google Fonts i dashboardet og på overlay-siden; dashboard-shellens og overlay-sidens CSP tillader `fonts.googleapis.com` (styles) og `fonts.gstatic.com` (fontfiler), GDPR-forbehold i ADR-067. En font, der fjernes, indlæses ingen steder (overlayet viser standardfonten). `PATCH /me/alerts/overlay` tager også `font_family` og `layout`, og svaret har `layout`, `font_approved` og `fonts`. Fontbiblioteket ligger i options og en transient (ingen migration) og slettes ved opt-in-afinstallation. Danske oversættelser. Testet automatisk, ikke runtime-verificeret.
- **Alert-lyde (fase 25, trin 25.6, ADR-065):** i sektionen "Alerts" slår creatoren lyde til og fra og uploader, erstatter, afspiller og sletter en standardlyd og en lyd pr. af sine kategorier (MP3, WAV eller OGG, højst 10 MB og 30 sekunder; filen skal kunne læses som lyd). Overlayet afspiller kategoriens lyd (også for underkategorier) eller standardlyden. Den første lyd slår lyde til, og kortet bekræfter, at lyden er gemt. OBS afspiller lyden automatisk uden klik; en almindelig browserfane kan blokere lyd, medmindre autoplay er tilladt for sitet. Nye routes `POST`/`DELETE /me/alerts/overlay/sounds/{slot}`, `audio_enabled` i `PATCH /me/alerts/overlay`, `audio` i svaret og `sound` i feedet. Filerne ligger i mediebiblioteket med creatoren som ejer; kun ejerens filer afspilles, vises eller slettes, og en erstattet eller fjernet lyd slettes. Dashboardets CSP tillader lyd fra sitet selv (`media-src 'self'`). Danske oversættelser. Testet automatisk, ikke runtime-verificeret.
- **Lydbibliotek (fase 25, trin 25.6.3):** fanen "Sounds" under Merch Dashboard → Alerts, hvor administratoren uploader og fjerner lyde (højst 50; audit). Creators kan vælge en lyd fra biblioteket i stedet for at uploade deres egen (`POST /me/alerts/overlay/sounds/{slot}` med JSON `library`); `audio.library` i svaret. Testet automatisk, ikke runtime-verificeret.

### Fixed

- **Chatbot-forbindelse (Twitch, Kick, YouTube):** svaret fra platformens login (OAuth) godtages kun i den browser og med det login, der startede det. Et link med en andens state kan ikke længere forbinde en fremmed kanal (25.13).
- **Webhooks, ét køb én gang:** et køb sendes kun én gang til hver webhook, selv om ordren skifter fra "behandles" til "gennemført" (25.13).
- **Webhooks, leveringslog:** loggen sletter ikke længere ventende leveringer, når den beskærer til de nyeste 50 (25.13).
- **Discord:** kundens brugernavn kan ikke formatere beskeden (Discords markdown escapes), og Discord-adressens hint viser kun værten, aldrig slutningen af adressen (25.13).
- **Webhooks, tests:** højst 10 tests pr. minut pr. creator; ellers 429 (25.13).
- **Chatbot i ordre-tilstand:** en besked, der er afvist eller sprunget over, sendes ikke igen af et senere job (25.13).
- **Chatbot, token-fornyelse:** kan platformen ikke nås, mens tokenet fornyes, prøves beskeden igen i stedet for at blive tabt (25.13).
- **Audit:** chatbot-formatet gemmes i samme transaktion som audit-loggen, og to samtidige "opret overlay" giver kun én audit-linje (25.13).
- **Dashboard, webhooks:** en ny signeringsnøgle bliver stående, indtil creatoren lukker den, også efter en test (25.13).
- **Alert-API:** `X-MerchBoard-Key` bruges også, når sitet selv sender en Basic-`Authorization`-header (25.13).
- **Webhooks, SSRF:** værten slås op før hver levering, og leveringen afvises, medmindre alle dens adresser er offentlige; forbindelsen låses til den tjekkede adresse (ingen DNS rebinding). Creatoren ser en årsag i ord (privat netværk, kunne ikke nås, intet svar i tide, adressen kan ikke læses) i stedet for transportens fejltekst, som går til den tekniske log (25.13).
- **Afinstallation med opt-in:** alerts' uploadede lyde og billeder slettes nu (aldrig MerchAlerts filer, som importen overtog), og ventende chat- og webhook-jobs i Action Scheduler annulleres (25.13).
- **Alerts, rettigheder:** servicerne for det globale overlay, opsætningen af creator-siden, standard-overlays, importen og chat-abonnementerne tjekker selv `merchboard_manage_alerts` (25.13).
- **Chatbot, testbeskeder:** højst 10 pr. minut pr. creator; ellers 429 (25.13).
- **Historik, gensend:** virker pr. kanal (overlay, API, webhooks og chatbot hver for sig); "Opsæt dit overlay først" kommer kun, når ingen kanal er sat op (25.13).
- **OBS-overlay:** siden beholder sin cursor, når den genindlæser sig efter en ændring af indstillingerne, så køb i mellemtiden ikke tabes. Efter "Stop alle alerts" forsvinder alerts, der allerede var hentet; køb, der ikke var hentet, vises stadig (25.13).
- **Import fra MerchAlert:** importerede alerts vises ikke længere som nye køb i creatorens overlay, det globale overlay eller alert-API'en; historikken beholder dem. Importens markering og audit-post skrives i én transaktion. Schema-version 29 tilføjer kolonnen `imported` til `merchboard_alert_events` (25.13).
- **Designerens tekststørrelse:** forhåndsvisningen fulgte ikke den valgte tekststørrelse (den blev nulstillet til sidens standardstørrelse, når teksten blev tilpasset). Nu bruger forhåndsvisningen størrelsen fra kortene, som overlayet gør.
- **YouTube-chatbot, live-tjekket:** når YouTube afviste tjekket af, om creatoren er live, fik creatorens testbesked en generisk 409 uden årsag, og en opbrugt kvote blev ikke opdaget. Nu logges Googles fejlkode og -tekst, en opbrugt kvote lader beskederne vente til næste kvotedøgn (uden kald i mellemtiden), og manglende adgang til livestreams forklares for creator og admin.
- **Chatbot, én besked pr. ordrelinje:** en linje, der var droppet, fejlet eller sprunget over, blev taget igen af næste job (fx blev en droppet Twitch-linje sendt en gang til), før ordrens øvrige linjer kom med. Køen springer nu afsluttede linjer over.

### Changed

- **Overlay-indstillinger gemmes automatisk:** knappen "Gem overlayindstillinger" er erstattet af automatisk gem: hver ændring gemmes kort efter den sidste (tekstfelter, når der holdes en lille pause), og ugyldige felter markeres uden at blive gemt (projektejerens ønske 2026-10-23). Designerens layout gemmes også automatisk ("Gem layout" er fjernet), og hvert gem viser pop-up'en "Indstillingerne er gemt.". Alerts-sektionens pop-ups stabler over hinanden uden at overlappe (højst tre), og hvert gem får sin egen pop-up; kommer en fjerde, lukker den ældste synligt, mens den nyeste kommer ind.
- **Undermenuen "Alerts" (fase 25, trin 25.6.4):** "Alerts" i creator-dashboardets menu åbner og lukker nu og indeholder "Overlay-indstillinger" (den hidtidige side, samme URL) og "Historik" (fyldes i trin 25.7). Dashboard-sektioner kan generelt have en menugruppe (`group`, `group_label` i filteret `merchboard_dashboard_sections`).
- **Sektionen "Alerts" side om side (fase 25, trin 25.6.1):** kortene står i to balancerede kolonner på brede skærme uden luft mellem kortene, så der skal scrolles mindre.
- **Skjult OBS-URL (fase 25, trin 25.6.2):** overlay-URL'en vises maskeret, indtil creatoren trykker "Show URL"; kopiér og åbn virker uden at vise den.
- **"Browser source" i stedet for "OBS" (projektejerens ønske 2026-10-19):** teksterne i sektionen "Alerts" og på admin-siden Alerts taler om browser source og lydmixet i dit streamingprogram i stedet for OBS og OBS-mixeren.
- **Ingen knap til lyd på overlay-siden:** OBS afspiller lyden automatisk; knappen "Click to turn on the alert sound" fra 25.6 er fjernet igen (projektejerens ønske).
- **Alerts viser kun kundens brugernavn (projektejerens beslutning 2026-10-19, ADR-065 og ADR-039, statusnoter):** kundens fornavn læses og gemmes ikke længere; migration 19 fjerner kolonnen `customer_first_name` fra `merchboard_alert_events`. `$FirstName` og `$UserName` giver begge det frivillige brugernavn fra checkout eller "Anonymous".
- PHPCS kører med `memory_limit` 512M (`phpcs.xml.dist`), fordi cachen for hele kodebasen ikke længere kan gemmes inden for PHP's standard på 128M.

## [1.0.1] - 2026-10-18

Rettelse: ordrer, som en creator købte med sin egen rabatkode, talte som almindelige salg. Creatoren fik salg, fortjeneste og kommission af den rabatterede pris. Implementeret efter projektejerens tilladelse 2026-10-18 (trin a og b af det godkendte design; ADR-068). Testet automatisk; runtime-test på Merch Dashboard Local udestår og skal gennemføres før produktion.

### Added
- **Creatorens egen rabatkode (ADR-068, schema-version 17):** nye tabeller `merchboard_creator_codes` (registreringer, bevares permanent) og `merchboard_order_exclusions` (én afgørelse pr. ordre og creator) i migration 17. Begge bevares ved opt-in-afinstallation.
- **Admin:**
  - Afsnittet "Rabatkode" på creatorens side (`merchboard_manage_creator_pricing`) registrerer, skifter og afslutter koden.
  - Kuponen skal findes og må ikke være en gavekortkode. Den behøver ikke at være begrænset til en e-mailadresse, så alle ordrer med koden udelukkes, uanset hvem der køber.
  - Afsnittet viser historik og advarer ved afvigelser.
  - Audit: `creator_code_registered` og `creator_code_ended`.
- **Creator:** kortet "Din rabatkode" i profilen. Koden er skjult, indtil creatoren trykker "Vis rabatkode", og hentes først da (`GET /me/discount-code`).
- **Ordrehistorik:** markering "Udelukket – creator-rabatkode" eller "Åben sag – creator-rabatkode", en liste over alle udelukkede ordrer med filter på åbne sager og en forklaring på ordrens side.

### Changed
- **Synkroniseringen af sales ledgeren:**
  - Bruger en ordre en kode, hvis registrering gjaldt, da ordren blev oprettet, udelukkes kodens creators linjer varigt og får ingen ledger-rækker. Andre creators' linjer i samme ordre tæller normalt i salg, fortjeneste, payout og ordrehistorik.
  - Eksisterende rækker ændres ikke. Salgsstatistik, fortjeneste, creatorens ordreliste, payout-saldo og nye afregningsbilag udelader dem gennem ét fælles filter; afregnede rækker tæller fortsat i saldoen.
  - Er den creators linjer allerede afregnet, bliver det en åben sag uden automatisk tilbageholdelse (trin c er ikke bygget).
  - Ukendte kupondata giver en fejlet synkronisering (fail closed). Audit: `order_excluded_by_creator_code` (uden aktør).
- **Ældre ordrer:** ordrer oprettet før en kodes registrering omfattes ikke.
- **Backfill:** rapporterer en ordre, hvor alle linjer er udelukket, som "Skipped, not counted"; andre creators' linjer registreres.
- `AuditTrail::record_system_on_connection()` skriver systemhændelser på låsens forbindelse.

## [1.0.0] - 2026-10-18

Version 1.0.0 er valgt af projektejeren 2026-10-18. Den samler faserne 17–24 siden v0.1.0 (schema-version 16). Afregningsbilaget med skabelonversion 6 er valideret efter en samtale med SKAT og er tilladt, og Payouts med bank og PayPal må bruges i produktion (projektejerens beslutning 2026-10-18, ADR-062). **Fortsat uafklaret:** G1–G3 (payout-gavekort), R3 og ADR-059 samt en retention-politik for audit-records (se PROJECT-STATUS.md); bilagene er ikke vurderet af revisor eller advokat. Kræver PHP ≥ 8.2 og WordPress ≥ 6.7; WooCommerce ≥ 10.3 er valgfrit.

### Added
- **Rettelsesbilag (ADR-062 K10 og K15, R1):** en administrator med `merchboard_manage_payouts` kan på en gennemført payouts side udstede et rettelsesbilag for en fejl, administratoren har vurderet som væsentlig (påkrævet bekræftelse; intet vurderes automatisk, ingen beløbsgrænse). Rettelsesbilaget (skabelonversion 5) nummereres ud fra originalen (`AFR-000001-K1`, `-K2`, …; intet nummer af `AFR`-serien bruges), retter altid det seneste bilag i kæden og angiver henvisningen til originalen, beløbene før og efter rettelsen og forskellen for kommissionen med moms og uden moms (momsen beregnes til bilagets sats), det uændrede udbetalte beløb, årsagen og parterne, som de er registreret nu. Alt gemmes i snapshottet (`correction`); originalbilaget, tidligere rettelsesbilag, udbetalingen, ledgeren, saldoen og senere bilag ændres aldrig, og forskellen afregnes ikke automatisk. Gentagne, forældede, ufuldstændige eller uændrede rettelser og bilag fra en anden payout afvises uden skrivning; et ændret visningsnavn eller en ændret aktuel momsstatus alene gør ikke en rettelse gyldig, og en kæde har højst 100 rettelsesbilag (`correction_limit`). **Momskategorier:** de korrigerede beløb skal holde sig inden for de momskategorier, originalens afregnede rækker har efter momsstatus ved salget (aldrig creatorens aktuelle status); ellers afvises rettelsen med `correction_vat_status`, før noget skrives. Formularen viser kun originalens kategorier, og et gemt rettelsesbilag uden for dem vises ikke med beløb og har ingen PDF. I et bilag med begge kategorier er fordelingen administratorens ansvar. Rettelsesbilagets PDF viser creatorens momsstatus som status, da rettelsesbilaget blev udstedt. Audit `settlement_document_corrected` med beløb, men uden årsagens tekst. PDF for administrator og creator (`?correction=K1`), visning i admin og i creatorens dashboard (`corrections[].amounts`); et rettelsesbilag, der ikke stemmer med sin kæde, vises ikke med beløb og har ingen PDF. Originalens PDF nævner rettelsen. Korrigerende bilag udstedt efter D11 a (uden beløb) bevares og vises som før, men kan ikke længere udstedes. Ingen migration. Danske oversættelser. **Ikke valideret** af revisor, SKAT eller advokat (ADR-062, forbehold 3, 4 og 8); regulering af mindre fejl og gavekortdokumenter er ikke implementeret.
- **Stamdata på afregningsbilaget (ADR-062 K09, R1):** nye afregningsbilag (skabelonversion 4) identificerer begge parter: creatorens juridiske navn, adresse og CVR/SE-nummer, når et findes, og den udstedende virksomheds CVR-nummer, ud over de hidtidige oplysninger. En administrator med `merchboard_manage_payouts` registrerer creatorens stamdata under "Stamdata til afregningsbilag" på creatorens side (creatormeta `billing_details`) og virksomhedens CVR-nummer under Settings → Payouts (`company_cvr`); alle felter er valgfrie, og CVR/SE-numre er otte cifre. Audit `creator_billing_details_changed` (kun feltnavne) og `payout_settings_changed`. Stamdata kopieres ind i bilagets snapshot ved udstedelsen og vises i PDF'en, i admin og i creatorens dashboard (`master_data` i `GET /me/payouts/{id}/settlement-document`); manglende data vises som "Ikke registreret" og udfyldes aldrig senere. Senere ændringer ændrer aldrig udstedte bilag, og bilag med skabelonversion 1–3 ændres ikke. Ingen migration. Danske oversættelser. **Ikke valideret** af revisor, SKAT eller advokat, herunder om feltlisten opfylder formkravene til selvfakturering (ADR-062, forbehold 3).
- **Historik over creatorens momsstatus (ADR-062 K06, R1, schema-version 16):** ny tabel `merchboard_creator_vat_history` (migration 16). En ændring af momsstatus registreres under "Priser" på creatorens side med "Gælder fra", "Kontrolleret", dokumentationsreference og begrundelse; registreringer ændres og slettes aldrig, og en rettelse er en ny registrering. Historikken vises med administrator og tidspunkt og markerer den registrering, der gælder i dag; den gældende status for nye ordrelinjer er den, historikken giver for i dag. Ingen datoer i fremtiden. Kræver `merchboard_manage_creator_pricing`; audit `creator_vat_history_recorded` uden referencens og begrundelsens tekst. Ordrelinjer, afregningsbilag (også moms af kommissionen), payouts og reguleringer genberegnes aldrig. Eksisterende creators får ingen opdigtet historik. Tabellen bevares ved opt-in-afinstallation. Danske oversættelser. **Ikke valideret** af revisor eller SKAT (ADR-062, forbehold).
- **Moms af kommissionen på afregningsbilaget (ADR-062 K05 og K12, R1):** nye afregningsbilag (skabelonversion 3) deler kommissionen i kommission ekskl. moms, moms (25 %) og kommission inkl. moms for salg, hvor creatoren var momsregistreret på salgstidspunktet; salg uden momsregistrering har ingen moms af kommissionen. Kommission, saldo og udbetalinger er uændrede. Opdelingen gemmes i bilagets snapshot (`commission_vat`), vises i PDF'en, i admin og i creatorens dashboard (`commission_vat` i `GET /me/payouts/{id}/settlement-document`) adskilt fra momsen på salget, og PDF'en kontrollerer den mod de afregnede rækker. Bilag med skabelonversion 1 og 2 ændres ikke. Ingen migration. Danske oversættelser. **Ikke valideret** af revisor eller SKAT (ADR-062, forbehold); R1's øvrige krav er ikke implementeret.
- **Genberegning og regulering af afregnede payouts (ADR-063, R2 trin 2):**
  - Ny admin-side "Recalculations" (`merchboard_manage_payouts`). Afregnede rækker for creators, der ikke var momsregistrerede, genberegnes alene ved at fjerne 20 %-fradraget; alle andre gemte værdier bevares. Rækker, der ikke kan genskabes af deres gemte input, og payouts uden bilag vurderes manuelt.
  - Forhåndsvisning, godkendelse eller afvisning, udførelse og afslutning er særskilte, auditerede trin. Kun én genberegning er åben ad gangen; tidligere genberegninger bevares, og en afvist kan genåbnes som en ny forhåndsvisning. Ændres grundlaget efter forhåndsvisning eller godkendelse, udføres intet.
  - Udførelsen skriver én regulering pr. post under creatorens lås; dubletkontrol pr. post og pr. række, og en fejl stopper udførelsen uden dobbeltregulering. Reguleringen indgår i saldoen og afregnes på creatorens næste afregningsbilag (linjen "Reguleringer" i bilaget, PDF, admin og dashboard). En negativ regulering modregnes i det disponible beløb, og resten står som udestående. Tidligere creators rapporteres kun.
  - Schema-version 14 (`CreatePayoutRecalculationTables`; ny kolonne `adjustment_amount` på afregningsbilag, 0 for eksisterende). Danske oversættelser. **Ikke til produktion:** runtime- og browsertest på Local mangler; den juridiske ret til modregning er ikke valideret.
- **Eksport af genberegninger (ADR-062 punkt 9, R2 trin 3):** "Opret eksport" på genberegningssiden gemmer `items.csv`, `rows.csv`, `timeline.csv`, `manifest.json` (reference, tidspunkt, filtre, komplet eller filtreret, versioner, checksums, sammenligning med forrige eksport, kendte begrænsninger) og `SHA256SUMS` (kontrol med `sha256sum -c` eller `Get-FileHash`). Eksporter gemmes uændret og erstatter aldrig hinanden; en fil udleveres kun, når hele eksporten består sin integritetskontrol. Oprettelse og download auditeres. Ny tabel `merchboard_payout_recalculation_exports` (schema-version 15, `CreatePayoutRecalculationExportsTable`; en selvstændig migration, fordi version 14 allerede var kørt på Local uden tabellen). Danske oversættelser.
- **Afregningsbilag som PDF (ADR-060, note 2026-10-16):** creatoren ("Hent PDF" i "Udbetalinger", `GET /me/payouts/{id}/settlement-document/pdf`) og admin ("Hent PDF" på payout-siden) kan hente bilaget som en A4-PDF i faktura-lignende layout: bilagsnummer, dato, udsteder og modtager, periode, valuta, betalingsmetode med maskeret modtager, opgørelse (overført + kommission − udbetalt = overføres), afregnede rækker med totaler, korrektioner og sidetal. PDF'en dannes ved hver hentning ud fra det gemte bilag og gemmes aldrig; den laves af en minimal egen PDF-generator (`PdfWriter`, ingen ny afhængighed, ADR-004). Stemmer bilaget ikke med sine rækker, dannes ingen PDF. Nye bilag (skabelonversion 2) har i stedet for mærket "Foreløbigt, ikke godkendt af revisor/SKAT" en neutral oplysning om skat og indberetning; ældre bilag bevarer deres mærkning. Ingen migration. Danske oversættelser. **Ikke til produktion:** R1–R4 (bl.a. formelle krav ved selvfakturering og moms af kommission) er fortsat uafklarede.
- **Fritekstvagt for payouts (efter ADR-059):** referencen ved "Registrér som udbetalt" og begrundelsen ved "Afvis" afvises, hvis de indeholder en e-mailadresse, en IBAN med gyldig checksum eller payoutens eget kontonummer; intet gemmes, og værdien gengives aldrig i besked, redirect, log eller audit. Danske oversættelser.
- **Admin-synlighed for payouts (fase 24, trin 24.2):** fanen "Saldi" under Payouts med frigivet optjening, reserveret, udbetalt, saldo, disponibelt (vist i brugerfladen som ‘Tilgængelig’) og udestående pr. creator og valuta (ukendt vises aldrig som 0), og kolonnen "Afregning" i Order history med antal afregnede rækker og bilagsnumre (link til udbetalingen kun med `merchboard_manage_payouts`). Kun læsning. Danske oversættelser.
- **Fase 23, trin 23.9:** dokumentationen gennemgået og rettet (MODULES, SECURITY, TESTING, USER-ROLES, ROADMAP og rapportens status); runtime-test af payouts og afregningsbilag på Merch Dashboard Local med syntetiske data og oprydning til baseline.
- **Afregningsbilag (fase 23, trin 23.8, ADR-060):** ved hver gennemført payout (manuel overførsel eller gavekort) dannes i samme transaktion et uforanderligt afregningsbilag på creatorens vegne (omvendt fakturering) med fortløbende nummer `AFR-000001`, de afregnede salgsrækker som snapshot, kommission, overført saldo og udbetalt beløb. Hver salgsrække afregnes højst én gang; ukendt saldo blokerer. Korrigerende bilag med henvisning (service; admin-formular senere). Afregningsstarten låses ved første bilag, og ordrer i et bilag kan ikke slettes. Creatoren ser og udskriver egne bilag i "Udbetalinger"; admin ser dem på payout-siden. Mærket "Foreløbigt, ikke godkendt af revisor/SKAT". Schema-version 11. Danske oversættelser. **Ikke til produktion:** R1–R4, G1–G3 og ADR-059 er uafklarede.
- **Payout-gavekort (fase 23, trin 23.7, ADR-057):** metoden "Gavekort" for creators, når et tilgængeligt gavekortplugin er valgt under Settings → Payouts (standard: intet). Admin opretter kortet manuelt i pluginet og registrerer koden på payouten; Merch Dashboard validerer under creator-låsen, at det er ét ubrugt, aktivt kort med payoutens beløb og valuta, som ikke er knyttet til en anden payout, og gennemfører derefter payouten (audit `payout_gift_card_registered` uden kode). Creatoren ser kortet live med maskeret kode, "Vis" og "Kopiér" (`GET /me/payouts/{id}/gift-card`, `no-store`). Første adapter: YITH WooCommerce Gift Cards 4.38.x (kun læsning). Schema-version 10. Danske oversættelser. **Ikke til produktion:** G1–G3, R1 og ADR-059 er uafklarede.
- **Admin "Payouts" (fase 23, trin 23.6):** kø og historik over creatorernes payout-anmodninger (maskeret modtager), afvisning med begrundelse og registrering af en manuel overførsel (bekræftelse påkrævet, valgfri reference). Fulde bank-/PayPal-oplysninger kun med `merchboard_view_payout_details`, på eksplicit anmodning og audit-logget. Manglende dækning eller ukendt saldo afviser registreringen til manuel behandling. Advarsel uden gyldig `MERCHBOARD_PAYOUT_KEY`. Danske oversættelser.
- **Dashboardsektionen "Udbetalinger" (fase 23, trin 23.5):** saldo pr. valuta (ukendt saldo vises som ukendt, aldrig 0), karensperiode, afregningsstart og metodestatus; anmodning om udbetaling via bankoverførsel eller PayPal (beløb eller hele beløbet, idempotency-nøgle); egne anmodninger med status, maskeret destination og afvisningsbegrundelse; annullering af ventende anmodninger i to trin. Serverens afvisninger vises som faste tekster. `ApiError` har et valgfrit `reason`. Danske oversættelser.
- **REST `/me/payouts` (fase 23, trin 23.4):** `GET /me/payouts` (egne payouts, pagineret), `GET /me/payouts/balance` (saldo pr. valuta; ukendt saldo uden beløb), `POST /me/payouts` (anmodning med idempotency-nøgle) og `POST /me/payouts/{id}/cancel`. Kun maskerede betalingsoplysninger, `Cache-Control: no-store, private`, creator kun via `CreatorContext`; al logik i payout-services fra trin 23.3.
- **Payouts: datamodel, reservation og kryptering (fase 23, trin 23.3, ADR-055/056/058, schema-version 9):**
  - **Database:** migration 9 med `merchboard_payouts` (statusser `pending`/`completed`/`rejected`/`cancelled`, `UNIQUE(creator_id, idempotency_key)`), `merchboard_payout_secrets` (krypterede oplysninger, fjernes når payouten ikke længere venter) og `merchboard_creators.payout_start_at` (afregningsstart, NULL = hele historikken).
  - **Services:** anmodning med idempotency-nøgle, loft på 3 ventende og 10 nye pr. døgn, saldokontrol under en lås pr. creator; annullering; afvisning med begrundelse; registrering af gennemført overførsel med ny saldokontrol (manuel behandling, hvis saldoen ikke længere dækker); audit-logget visning af fulde oplysninger. Ukendt saldo blokerer og er aldrig 0.
  - **Kryptering:** sodium `secretbox` med `MERCHBOARD_PAYOUT_KEY` (32 bytes, base64) i `wp-config.php`; uden gyldig nøgle er bank og PayPal utilgængelige. Kun maskerede oplysninger uden for den krypterede tabel.
  - **Adgang og audit:** `merchboard_manage_payouts` og `merchboard_view_payout_details` for administratorer (`RoleManager::VERSION` 5); audit-actions `payout_requested`, `payout_cancelled`, `payout_rejected`, `payout_completed`, `payout_details_viewed`, `payout_start_changed` og `payout_settings_changed` uden konti, e-mails, referencer eller begrundelsestekst.
  - **Admin:** "Payouts" i Settings (karensperiode, standard 14 dage) og "Payout settlement start" på creatorens redigeringsside. Danske oversættelser. Endnu ingen REST, dashboard eller payout-administration.
- **Optjent payout (fase 23, trin 23.2, ADR-054):** `LedgerCreatorPayouts` beregner creatorens optjente payout pr. valuta som Σ `RealizedPayout` (ADR-049) i én forespørgsel på pluginets egne tabeller. Med afregningsstart (parameter) hører hver række til vinduet ud fra salgsrækken i samme ordrelinje og cyklus (D1); negative rækker tæller straks, positive efter karens (standard 14 dage, D2). Ukendte rækker blokerer valutaens beløb og er aldrig 0. Endnu ingen REST, visning, payouts eller migration.
- **Salg inkl. moms (fase 22, ADR-053):** Overview, Sales og admin-afsnittet Sales viser salget inkl. moms (rækkens beløb ekskl. moms + dens gemte faktiske moms) i stedet for nettosalg ekskl. moms. Mangler en række i perioden gemt moms (ældre salg før schema-version 7), vises beløbene ekskl. moms med tydelig mærkning og en forklaring; manglende moms regnes aldrig som 0. `/me/sales` får additive felter (`*_incl_vat`, `vat`), cacheformat `v3`. Danske oversættelser.
- **Sletning af en testordres historik (fase 22, ADR-052):** på ordrens side i "Order history" kan en administrator med den nye capability `merchboard_delete_order_history` (`RoleManager::VERSION` 4) slette Merch Dashboards gemte historik for én ordre (ledger, cyklusser, gemt moms og profit-snapshots), når WooCommerce-ordren ligger i papirkurven eller er slettet. Bekræftelse med indtastet ordre-ID, nonce pr. ordre, én transaktion under ledgerens ordrelås med audit `order_history_deleted`; ordren forsvinder fra creatorens salg og profit. WooCommerce ændres aldrig. Udtrykkelig undtagelse fra append-only-reglerne. Danske oversættelser.
- **Admin-ordrehistorik (fase 22, ADR-051):** undermenuen "Order history" (kun med WooCommerce, `merchboard_manage_creators`) viser sales ledgeren pr. ordre: server-side pagineret liste med ordre-ID, ledger-datoer, creators, valuta, hændelser/linjer, gemt nettobeløb, momsdata og profitstatus, filtre på ordre-ID, creator og profitstatus, og en detalje pr. ordre med WooCommerce-status, cyklusser, ordrelinjer med snapshot og alle ledger-hændelser med gemt moms og profit eller årsagen til, at den er ukendt (`ProfitDiagnosis`). Kun læsning, ingen kundedata, ingen nye tabeller. Ingen slettehandling: ordrehistorikken er append-only og slettes aldrig (projektejerens beslutning 2026-10-09). Som standard skjules ordrer uden profitdata (fx fra før snapshots og moms blev gemt) med en notits og linket "Vis alle ordrer"; kun visningen ændres (2026-10-10). Danske oversættelser.
- **Creator-profit i dashboardet (fase 22, ADR-050):** kolonnen **Profit** i Products (pr. produkt inkl. variationer, al tid, pr. valuta; "Intet salg" uden salg) og Orders (linjens profit og ordrens samlede profit med refunds, reversals og korrektioner), og nøgletallet **Profit** i Sales for den valgte periode og i Overview for de samme 30 dage som Overviews salgstal (samme `/me/sales`-kald og samme profitobjekt). Profit følger ADR-049 og er adskilt fra salgstal og udbetaling. Mangler historiske data, vises "Ufuldstændig" eller "Ukendt", aldrig 0. API: `profit` i `/me/products`, `profit`, `order_profit` og `order_lines` i `/me/orders`, og `currencies[].profit` i `/me/sales` (`{ currency, status, amount }`). Én aggregering (`LedgerCreatorProfits`) på pluginets egne tabeller med én forespørgsel pr. kald, testet lig summen af `RealizedProfit` pr. række. `/me/sales`-cachens format er `v2`. Danske oversættelser.
- **Creator pricing (fase 22, ADR-048/049, schema-version 6–8):** creatorens profit er en andel af WooCommerce-salgsprisen, som allerede er den endelige kundepris inkl. creator-profit og moms.
  - **Formel:** creator-profit = salgspris × markup %. Udbetaling = profit for momsregistrerede og profit × 80 % for ikke-momsregistrerede. Eksempel: 100,00 / 20 % → 20,00; udbetaling 20,00 eller 16,00.
  - **Ingen prisskrivning:** Merch Dashboard skriver aldrig en WooCommerce-pris (regular, sale eller `_price`) og har ingen prisfiltre.
  - **Admin:** afsnittet "Pricing" på creatorens redigeringsside med creatorens markup (0–100 %, standard 0), "Momsregistreret" (Ja/Nej, standard Nej) og produktmarkup pr. parent-produkt, som erstatter creatorens markup ("Brug creatorens markup"). Produkttabellen viser WooCommerces priser skrivebeskyttet og et eksempel på profit og udbetaling. Kræver `merchboard_manage_creator_pricing`, og `edit_product` for produktmarkup. Danske oversættelser.
  - **Historik:** hver ny produktlinje med creator får et uforanderligt snapshot (`woocommerce_new_order_item`) med andel, kilde (creator eller produkt), butikkens prisdecimaler og momsstatus. Senere ændringer af markup, momsstatus, pris eller ejer ændrer aldrig historikken.
  - **Realiseret profit og udbetaling** (`SalesProfit`) pr. sales ledger-række ud fra det betalte beløb inkl. moms (`net_amount` + rækkens faktiske moms), med fortegn for refunds, reversals og korrektioner, eksakt heltalsberegning afrundet til butikkens præcision. Ukendt uden snapshot eller gemt moms; ingen backfill.
  - **Database:** migration 6 (`merchboard_creators.default_markup_bps`, `merchboard_pricing_overrides`, `merchboard_sales_line_pricing`), migration 7 (`vat_registered` på creators og snapshots, append-only `merchboard_sales_tax` med den faktiske moms pr. ledger-række) og migration 8 (andel, kilde og prisdecimaler i snapshottet, `merchboard_pricing_overrides` med `markup_bps`, `merchboard_item_pricing` droppet). `merchboard_sales` er uændret.
  - **Capability og audit:** `merchboard_manage_creator_pricing` for administratorer (`RoleManager::VERSION` 3); audit-actions `creator_markup_changed`, `creator_vat_status_changed`, `product_markup_set` og `product_markup_removed`.
  - **Rettet før frigivelse (2026-10-09):** den første model (grundpris + profit som WooCommerce' regular price med "Anvend", afvigelse/drift og fast profit pr. produkt, ADR-045/046) er trukket tilbage og fjernet. Dens audit-actions (`creator_pricing_applied`, `creator_pricing_drift_overwritten`, `product_fixed_profit_set`/`_removed`) skrives ikke længere, men findes i enum'en af hensyn til eksisterende audit-historik.
  - Opt-in-uninstall sletter pricing-tabellerne (også den udgåede `merchboard_item_pricing`) og nulstiller aldrig WooCommerce-priser.
- **Salgsstatistik (fase 20, ADR-040):** read-modellen `SalesStatistics` (`LedgerSalesStatistics`) på sales ledgeren alene: totaler (`sales`, `adjustments`, `net_sales = sales + adjustments`, `units`, `orders` = unikke ordrer med salg i perioden), serie pr. dag, ISO-uge eller kalendermåned og produkter grupperet på parent, altid pr. valuta uden omregning eller samlet total. Perioder beregnes i PHP i sitets tidszone (sommertid-sikkert, intet `CONVERT_TZ()`).
- **`GET /merchboard/v1/me/sales` (fase 20, ADR-040):** kun med WooCommerce; `from`, `to` (inklusive) og `interval`, standard de seneste 30 dage pr. dag; højst 5 år og 366 delperioder (400 `merchboard_invalid_period`); tæt serie, højst 100 produkter med `truncated` og aktuelt produktnavn med fallback til ledger-navnet. Beløb som decimalstrenge, ingen kundedata. Der findes intet `/me/overview`.
- **Caching af salgsstatistik (fase 20, ADR-040 pkt. 10):** WordPress' object cache (gruppe `merchboard_sales`, 15 minutter) med en generation pr. creator, der fornyes efter hver committet ledger-skrivning med nye rækker. Ingen transients, intet i databasen, ingen offentlig hook.
- **Salg i creator-dashboardet (fase 20, ADR-040/041):** Overview viser nøgletallene "Nettosalg (ekskl. moms)", enheder og ordrer for de seneste 30 dage pr. valuta. Den nye sektion **Sales** viser en valgt periode og et interval med nøgletal, en egen SVG-søjlegraf (ingen chart-bibliotek, beløb skaleres uden floats) og altid en semantisk tabel med samme tal.
- **Sales på creatorens redigeringsside (fase 20, ADR-040 pkt. 13 og statusnote 2026-10-07):** server-renderet afsnit med de seneste 30 dage pr. valuta (nettosalg, enheder, ordrer og daglig serie), kun for `merchboard_manage_creators`, med samme definitioner og cache som `/me/sales`.
- **Sales-benchmark (fase 20, trin 8):** opt-in test-fixture (`tests/Integration/Benchmark`, gruppen `benchmark`) med et syntetisk datasæt. ADR-040's ydelseskrav (p95 < 200 ms uden cache) er ikke erklæret opfyldt, fordi repoet ikke har et volumenmål; målt kapacitet er cirka 40.000 ledger-rækker pr. creator pr. år (se ROADMAP).
- **Danske oversættelser (fase 20):** strengene fra Overview-nøgletallene, Sales-sektionen og admin Sales.
- **REST-paginering for liste-routes (fase 19, trin 1):** `RestController::pagination_args()` (`page` ≥ 1, standard 1; `per_page` 1-100, standard 20) og `paginated()` med et rent JSON-array og headerne `X-WP-Total` og `X-WP-TotalPages`, samt `Core\Http\Pagination`. Ugyldige værdier giver 400 `rest_invalid_param`, total 0 giver 0 sider, og en side efter sidste side giver 200 med `[]`. Konventionen står i API.md og bruges af `/me/products` og `/me/orders`.
- **Creator-produkter (fase 19, trin 2 og 6, ADR-039):** `GET /merchboard/v1/me/products` (kun med WooCommerce) med creator'ens produkter med status `publish` og `private`, sorteret efter navn: navn, status, den aktive WooCommerce-pris som strenge med `tax: "store_setting"` (min/max for variable produkter), lagerstatus og en thumbnail med samme origin. Sektionen **Products** i creator-dashboardet viser dem pagineret, med prisen præcis som sendt.
- **Creator-ordrelinjer (fase 19, trin 3, 4 og 7, ADR-039):** read-modellen `SalesOrderLines` på sales ledgeren (creator-filter i SQL, én række pr. ordrelinje, saldo, markeringerne `refunded` og `counted`) og `GET /merchboard/v1/me/orders` (kun med WooCommerce), som beriger de viste linjer via WooCommerce CRUD (højst ét opslag pr. ordre og produkt): ordrenummer, status, `trashed`/`deleted` og produktnavn med fallback til ordrelinjens gemte navn. Sektionen **Orders** viser linjerne pagineret med markeringerne som tekst. Ingen kundedata, ingen land og ingen beløb.
- **Liste-fundament i dashboardet (fase 19, trin 5):** `requestList()` (validerer body og `X-WP-Total`/`X-WP-TotalPages`), `usePagedApi` og komponenterne `Table` og `Pagination`. WooCommerce-modulet registrerer sektionerne Products og Orders efter Overview (`DashboardSectionRegistration`).
- **Danske oversættelser (fase 19, trin 9):** 38 nye strenge fra Products, Orders og pagineringen.
- **Backfill af sales ledgeren (fase 18, trin 7, ADR-038 statusnote "ROADMAP trin 7"):** WP-CLI-kommandoen `wp merchboard sales-backfill` (`dry-run`, `start`, `status`, `resume`, `--batch-size`) registrerer historiske WooCommerce-ordrer, der endnu ikke har ledger-historik, side for side via Action Scheduler. Eksisterende historik ændres aldrig, ikke-tællende ordrer får ingen rækker, og der sker ingen genberegning eller afstemning. Dry-run skriver intet og viser kun tællinger. Én kørsel ad gangen, ingen automatisk retry; en fejlet side kan genoptages med `resume`, mens en kørsel afbrudt ved deaktivering startes forfra (idempotent). Ny audit-action `sales_backfill_completed` med kun tællinger. Ventende backfill-jobs annulleres ved deaktivering og uninstall. Danske oversættelser.
- **Tællende ordrestatusser kan vælges (fase 18, trin 6, ADR-038 S1–S14):** sektionen "Sales ledger" på Merch Dashboard → Settings (kun `merchboard_manage_settings`, kun med WooCommerce) med egen formular, nonce og notices. Valgbare er alle statusser, WooCommerce registrerer under en `wc-`-nøgle (også fra andre plugins, også med `_`, højst 17 tegn uden `wc-`), undtagen `pending`, `failed`, `cancelled`, `refunded`, `checkout-draft` og `trash`; andre registrerede statusser vises som "Not supported" med årsag; en tællende status, der ikke længere er registreret, vises som "ikke registreret" og kan beholdes eller fravælges, men ikke tilføjes igen. Listen gemmes som nøglen `counted_order_statuses` i `merchboard_settings` (standard `processing`, `completed`), uden `wc-`, uden dubletter og sorteret; en tom liste afvises, og en uændret liste skriver intet. En ændring auditeres som `settings_updated` atomisk med optionen og gælder fra næste synkronisering af en ordre, også eksisterende ordrer; intet genberegnes, og historikken ændres aldrig. Afvisningslisten håndhæves også ved læsning, og ugyldige eller tomme gemte værdier giver standarden. Settings-siden har fået udvidelsespunktet `merchboard_settings_sections`. Danske oversættelser.
- **Salgsregistrering fra WooCommerce (fase 18, trin 5, ADR-038):** ordrer i status `processing` eller `completed` med produkter koblet til en creator registreres i sales ledgeren ved gemning, refund, annullering, sletning af refunds og permanent sletning af ordren. Fejl stopper aldrig WooCommerce, men sætter ordremetaen `_merchboard_ledger_failure` (fejlkode, tidspunkter og antal, ingen persondata) og logges; den ryddes efter en vellykket synkronisering og slettes ved opt-in-uninstall. Runtime-verificeret med WooCommerce 10.3.8 i både HPOS og legacy.
- **Schema-version 5 (fase 18, ADR-037/038):** nye append-only tabeller `{prefix}merchboard_sales` (ledger med `UNIQUE(event_key)`, `KEY(creator_id, occurred_at)`, `KEY(order_id)`, `KEY(refund_id)`) og `{prefix}merchboard_sales_cycles` (`UNIQUE(order_id, cycle, event)`). Migration 4 → 5 kører automatisk ved aktivering eller opdatering. `SalesRepository` gemmer og læser rækker under en navngiven lås pr. ordre og i én transaktion; der registreres endnu intet salg.
- **WooCommerce-modul (fase 17, trin 2, ADR-030):** modulet indlæses kun med et aktivt WooCommerce ≥ 10.3 (header `WC requires at least: 10.3`). Med en ældre version forbliver modulet slået fra, og brugere, der må aktivere plugins, ser en neutral notice; uden WooCommerce sker intet. Creator-rollen får ingen produktrettigheder.
- **Produktkoblinger (fase 17, trin 3-4, ADR-030/032):** `ProductCreatorLink` er den eneste skrivevej for `_merchboard_creator_id` på parent-produkter: `edit_product` pr. produkt, en eksisterende aktiv creator ved nye koblinger, ingen varianter, papirkurv eller auto-draft, og en eksisterende kobling erstattes kun ved eksplicit overtagelse. Audit-actions `product_creator_linked`/`product_creator_unlinked` skrives i samme transaktion. Afsnittet "Products" på creatorens redigeringsside lister, søger (navn, varenummer og direkte produktkategori), kobler, overtager og fjerner produkter. WooCommerce-produktskærmen viser og redigerer ikke relationen.
- **Creator i produktlisten (fase 17, trin 5, ADR-032):** skrivebeskyttet kolonne "Creator" og et creator-filter i WooCommerce' produktliste, kun for `merchboard_manage_creators`.
- **Beskyttet produktmeta (fase 17, trin 6, ADR-034):** deny-by-default på metadata-laget for `_merchboard_creator_id` og `_merchboard_creator_link_source`; kun en eksplicit, engangs-`ProtectedMetaWrite` for ét produkt kan skrive. Tydelige afvisninger ved WooCommerce REST (400), variant-generering og CSV-import; "Duplicate" kopierer ikke koblingen.
- **Schema-version 4 (fase 17, ADR-033):** ny tabel `{prefix}merchboard_creator_categories` (`term_id` PRIMARY KEY, `creator_id` KEY, `created_at` UTC, `created_by` nullable) til creator ↔ produktkategori-mappingen. Migration 3 → 4 kører automatisk ved aktivering eller opdatering. Nye audit-actions `creator_category_linked` og `creator_category_unlinked`.
- **Kategori-afstemning (fase 17, trin 8, ADR-033):** `CreatorCategoryReconciler` kobler produkter til creators ud fra deres direkte, mappede produktkategorier. Tilstandsbaseret og idempotent; manuelle koblinger røres aldrig, tvetydige produkter får ingen kobling, og inaktive creators får ingen nye. Kaldes automatisk via Action Scheduler (se nedenfor). Product meta `_merchboard_creator_link_source` (`admin` | `category`) skrives nu sammen med `_merchboard_creator_id`.
- **Fuld kategori-afstemning (fase 17, trin 9, ADR-033):** `CategoryReconciliationBatch` afstemmer alle relevante produkter i batches med ét `run_id` pr. kørsel, en tørkørsel uden bivirkninger og audit-actionen `category_sync_completed`, når alle batches er færdige.
- **Automatisk kategori-afstemning (fase 17, trin 9b, ADR-033):** kategoriændringer på produkter, gendannelse fra papirkurven, sletning af mappede kategorier, mapping-ændringer og genaktivering af creators sætter deduplikerede Action Scheduler-jobs i kø (gruppe `merchboard`). Jobs kører i batches på 100 og gentages højst 3 gange ved fejl. Nyt domæne-event `merchboard_creator_status_changed`. Uden Action Scheduler sættes intet i kø (logges).
- **Mapping-UI (fase 17, trin 10, ADR-033):** sektionen "Produktkategori" på creatorens redigeringsside. En kategori mappes efter en tørkørsel og eksplicit bekræftelse. En mapping fjernes efter en tørkørsel med det obligatoriske valg "Fjern kategoristyrede tilknytninger" eller "Behold som manuelle tilknytninger" (massekonvertering til manuelle tilknytninger med samme creator). Mappings til slettede kategorier vises og kan ryddes op med samme valg. Danske oversættelser.
- **Kolonnen "Produktkategorier" i Creators-listen (fase 17, trin 11):** skrivebeskyttet visning af creatorens mappede produktkategorier; mappings til slettede kategorier vises som "Slettet kategori". Creators-listen har fået udvidelsespunkterne `merchboard_creators_list_columns`, `merchboard_creators_list_items` og `merchboard_creators_list_column`.
- **Oprindelse og "Keep as manual" i creatorens produktafsnit (fase 17, trin 12a, ADR-033):** hvert tilknyttet produkt viser "Manuel" eller "Produktkategori" (med de mappede kategorier og afstemningens vurdering), og en kategori-tilknytning kan beholdes som manuel efter eksplicit bekræftelse. Creatoren bevares; kun oprindelsen ændres, med audit.
- **Remove afvises for kategori-styrede produkttilknytninger (fase 17, trin 13a, ADR-033 pkt. 5):** `ProductCreatorLink::unlink()` afviser med `category_managed`, og produktafsnittet tilbyder i stedet "Keep as manual". Manuelle tilknytninger fjernes som før.
- **Værktøj til fuld kategori-afstemning (fase 17, ADR-033):** "Kategoriafstemning" på Creators-listen (kun `merchboard_manage_creators`, intet nyt menupunkt): tørkørsel med tællinger, forventede ændringer og "Kræver opmærksomhed" (tvetydige produkter, inaktive creators og produkter, der ikke kunne vurderes), eksplicit bekræftelse og asynkron kørsel via Action Scheduler. En forældet tørkørsel starter intet. Nye udvidelsespunkter på Creators-siden: `merchboard_creators_list_tools` og `merchboard_creators_view_<action>`. Danske oversættelser.
- **Manuelle afvigelser i "Kræver opmærksomhed" (fase 17, ADR-033):** kategoriafstemningens tørkørsel viser manuelle tilknytninger, hvis produktkategorier peger på en anden (aktiv eller inaktiv) creator eller på flere creators. Kun diagnostisk: den manuelle tilknytning vinder og ændres ikke. Danske oversættelser.
- **Audit-log-labels (fase 17, trin 14):** produkt- og kategori-hændelser vises læsbart i Merch Dashboard → Audit log: produkter og produktkategorier med navn og ID, oprindelse, årsag, valg, hvem der udløste en afstemning, forkortet kørsels-id og afstemningens optællinger på én linje. Danske oversættelser.
- **Sletning af beskyttet produktmeta ved opt-in-uninstall (ADR-036):** vagten tillader kun sletning af de to nøgler, og kun når WordPress afinstallerer Merch Dashboard med opt-in til sletning af data. `Uninstaller` sletter dem via WordPress' meta-API før tabellerne og opt-in.

### Changed
- **Moms fratrækkes udbetalingen til ikke-momsregistrerede creators (ADR-064, 2026-10-18):**
  - For salg, hvor creatoren ikke var momsregistreret (ordrelinjens snapshot), er udbetalingen creatorens andel af salgsprisen ekskl. salgets faktiske moms; momsregistrerede creators får fortsat hele profitten inkl. moms. Gælder alle ikke-afregnede rækker, saldoen, payout-anmodninger og nye afregningsbilag (`calculation_version` `adr064-adr054-v1`). Udstedte bilag og udførte reguleringer ændres ikke. Ingen migration.
  - Nye afregningsbilag har skabelonversion 6: når der er trukket moms fra, viser PDF'en, admin og creatorens dashboard kommissionen af disse salg inkl. moms, den fratrukne moms og det udbetalte beløb (snapshot `vat_deduction`, felt `vat_deduction` i `GET /me/payouts/{id}/settlement-document`).
  - Nye genberegninger (R2, ADR-063) er spærret (`recalculation_disabled`); eksisterende kan afsluttes. Admin-teksten om momsstatus og eksemplet på udbetaling er opdateret.
- **20 %-reduktionen er fjernet (ADR-063, R2 trin 1):**
  - Udbetalingen er nu hele creator-profitten, også for ikke-momsregistrerede creators. Det gælder saldoen, nye afregningsbilag (`calculation_version` `adr063-adr054-v1`) og eksemplerne i admin.
  - Rækker, der allerede indgår i et afregningsbilag, tæller fortsat med den udbetaling, der er gemt i bilaget. Udstedte bilag ændres ikke, og historiske afregninger reguleres ikke automatisk, kun via genberegningen (R2 trin 2, se Added).
  - Ingen migration. Danske oversættelser.
- **Bevaret historik ved afinstallation (ADR-059, B2):** opt-in-afinstallationen bevarer payouts, afregningsbilag med rækker og tællere, audit-loggen og creators (arkiveret: inaktive og uden WordPress-bruger); de krypterede betalingsoplysninger slettes altid. En ventende payout eller en fejlet optælling afbryder afinstallationen, før noget slettes. Opbevaringsperioden er uafklaret (R3). Danske oversættelser.
- **Overview (fase 20):** nøgletalskortene "Revenue", "Orders" og "Products sold" med "Sales data coming soon" er erstattet af rigtige tal fra `/me/sales` ("Net sales (excl. VAT)", "Units", "Orders").
- **`SalesRepository::write()` (fase 20):** invaliderer salgscachen for creators med indsatte rækker efter COMMIT.
- **Audit-loggen viser lister i indstillinger (fase 18, trin 6):** `previous_value` og `value` vises som "a, b", når værdien er en flad liste af skalarer, og en tom liste som "—". Indlejrede og associative arrays vises fortsat som "…"; al anden visning er uændret.
- **Vagten for beskyttet produktmeta er en core-service (ADR-035):** den registreres i `Plugin::register_hooks()` og beskytter nøglerne også uden (eller med en for gammel) WooCommerce. `ProtectedMetaEntryPoints` bliver i WooCommerce-modulet.
- `CreatorCategoryService::unlink()` kræver nu et eksplicit valg (`remove_links` eller `keep_as_manual`, ADR-033 pkt. 10). Valget auditeres i `creator_category_unlinked`.
- Manuelle produktkoblinger gemmer nu oprindelsen `admin`. Kilden `backfill` (ADR-031) er fjernet; ældre koblinger uden oprindelse behandles som manuelle.
- **Tooling:** `composer analyse` kører PHPStan med `--memory-limit=2G`. Grænsen gælder pr. parallel worker, og 1G var for lidt på CI's runner med få kerner.

### Fixed
- **Testforurening (fase 19, trin 4):** en unit-test for ordre-read-modellen definerede WooCommerce-funktioner globalt i den fælles testproces, så `UninstallerTest` kunne fejle afhængigt af den tilfældige testrækkefølge. Rettet uden ændring af produktionskode.
- Integrationstesten for migration 4 sammenligner kolonnetyper uden heltals-display-bredde, så den består på både MariaDB og MySQL 8.0.19+ (CI).

### Verifikation
- **Products og Orders i Merch Dashboard Local (fase 19, trin 8, 2026-10-06):** 42 runtime-checks med syntetiske data og HPOS (adgang, sektioner, produkter, ordrelinjer, privacy, paginering og dashboard-shellen over HTTP). Ikke testet: browser-UI (intet browserværktøj) og legacy-ordrelager.
- **Sales ledger i Merch Dashboard Local (fase 18, trin 8, 2026-10-01):** regression af Q4-scenarierne (refunds, sletning af refunds via admin, papirkurv, gendannelse, permanent sletning, forældet refund-cache, fejlmarkør og teknisk log) og et samspilsscenarie mellem backfill og live-hooks på `00fb066`, bestået i HPOS og legacy. Ingen ændring af adfærden.
- **Uninstall-verifikation (ADR-036):** integrationstests for alle uninstall-scenarier (opt-in/opt-out, manglende eller forkert `WP_UNINSTALL_PLUGIN`, skrivninger i vinduet, idempotens og logning uden værdier). Ingen ændring af uninstall-adfærden.

## [0.1.0] - 2026-09-25

Første udgave (MVP): admin opretter og administrerer creators, og en creator logger ind, ser sit overview og redigerer sin profil i creator-dashboardet. Dansk oversættelse følger med. Kræver PHP ≥ 8.2 og WordPress ≥ 6.7. WooCommerce er valgfrit. Punkterne nedenfor er samlet over faserne 1-16 og MVP-checkpointet.

### Added
- Projektfundament: Composer (PSR-4 `MerchBoard\`), PHPCS/WPCS, PHPStan level 8, `@wordpress/scripts` (ESLint/Prettier), WordPress Playground-dev-miljø med WooCommerce og GitHub Actions CI.
- Plugin-entry `merchboard.php` (kun header).
- Dokumentation: arkitektur, security- og rollemodel, datamodel, API-, frontend-, admin- og WooCommerce-design, roadmap (20 faser), ADR 001-016 og AI-udviklingsregler.
- Project Isolation omfatter eksterne services og connectors. Dinero og Google Drive er eksplicit fravalgt (ADR-016).
- **Plugin bootstrap (fase 2):** versionstjek (PHP ≥ 8.2, WP ≥ 6.7) med admin notice i stedet for fatal error, egen PSR-4-autoloader, `Plugin` med modul-boot på `plugins_loaded` (filter `merchboard_modules`, action `merchboard_loaded`), `Container`, `Module`-interface, WooCommerce HPOS-kompatibilitetserklæring og `uninstall.php`-skelet.
- PHPUnit 11 + Brain Monkey med 38 unit-tests. CI kører PHPUnit og et PHP 7.2-syntakstjek.
- **Databasefundament (fase 3):** tabel `merchboard_creators`, versionerede migrationer (`merchboard_db_version`, ADR-019), `Installer` (activation hook og versionstjek ved opdateringer), `Creator`/`CreatorStatus`/`CreatorRepository` og `CreatorsModule` (ADR-020). 113 unit-tests.
- **Logging og fejlhåndtering (fase 4):** `Logger`-abstraktion med WooCommerce-logger (source `merchboard`) og `error_log()`-fallback, tærskel fra `WP_DEBUG`/filter `merchboard_log_level`, sanitization af context (`LogContext`) og `DatabaseException::context()`. Migrationsfejl logges via Logger. ADR-021.
- **Roller og capabilities (fase 5):** rolle `merchboard_creator` (`read` + `merchboard_access_dashboard`), admin-capabilities `merchboard_manage`, `merchboard_manage_creators` og `merchboard_manage_settings`, samt `Capabilities` og `RoleManager` med idempotent sync ved aktivering og opdatering (ADR-022).
- **Creator-administration og audit trail (fase 6):** admin-side "Merch Dashboard → Creators" (liste, opret/rediger, aktivér/deaktivér, tilknyt/frakobl WordPress-bruger), `CreatorService`, `Transaction`, `AuditTrail`/`AuditRepository`/`AuditAction` (ADR-023).
- **Release-pipeline (fase 16):** Et tag `vX.Y.Z` kører alle CI-tjek og bygger derefter plugin-ZIP'en med `bin/package.mjs`. Resultatet er en draft-release på GitHub med ZIP, SHA-256 og release notes fra CHANGELOG. `npm run package -- --tag` afviser tags, der ikke matcher versionen eller `HEAD`, og pakken afvises også, hvis header, `MERCHBOARD_VERSION` og `package.json` ikke har samme SemVer-version. Procedure for versions-bump, release og staging (`devpage.ccmerch.dk`, manuel upload). ADR-028.
- **Distributionspakke (MVP-checkpoint):** `npm run package` bygger den installérbare `dist/merchboard-mvp-<version>.zip` med `bin/package.mjs`. Pakken bygges fra en allowlist med rodmappen `merchboard/` (`merchboard.php`, `uninstall.php`, `src/`, `templates/`, `languages/`, `assets/js/`, `build/`) og uden `vendor/`, kilder, tests eller konfiguration. Den er deterministisk og fejler ved manglende eller forbudte filer og ved runtime-filer, der afviger fra `HEAD`. `.distignore` og `export-ignore` er bragt i sync med allowlisten.
- **Dashboard overview → MVP (fase 15):** Overview-sektion (velkomst, status, profil-resumé og KPI-kort med "Salgsdata kommer snart"), sektion-registry `DashboardSections` med filter `merchboard_dashboard_sections` og capability pr. sektion, samt dansk oversættelse af alle UI-strenge (`languages/`, `load_plugin_textdomain()`, `wp_set_script_translations()`, `npm run i18n` med `wp-cli/i18n-command`).
- **REST-fundament, `/me` og Profile (fase 14):** `Core\Http\RestController`, `GET /merchboard/v1/me` (`display_name`, `status`), `GET`/`PATCH /merchboard/v1/me/profile` (display name, bio, sociale links med faste platforme), migration 3 `merchboard_creatormeta`, `CreatorProfileService` med validering, whitelist og audit `creator_updated`, samt Profile-sektion i dashboardet (formular, validering og toast). Creator-navnet i topbaren kommer fra `GET /me`.
- **Dashboard frontend-fundament (fase 13):** Creator-dashboardet er en React-app i TypeScript (strict, ADR-027), bygget med `@wordpress/scripts` (`npm run build`/`start`/`typecheck`/`test:js`). Den har layout (topbar, sidebar, mobil-nav, skip link), en router med deep links og query-fallback, bootstrap-data med runtime-validering, API-klient til `merchboard/v1` med typed resultat, `useApi`, kernekomponenter og design tokens. `DashboardAssets` registrerer bygget, og shellen udskriver kun bundlen og dens WordPress-dependencies med CSP-nonce. Jest-, typetjek-, stylelint- og build-trin i CI.
- **Creator dashboard: route og sikker shell (fase 12):** `Modules/Dashboard` med konfigurerbar route (default `/creator-dashboard/`, deep links), `ShellController` med auth-gate via `CreatorContext` (login-redirect, 403 "access not active", shell uden theme og JavaScript) og security headers inkl. CSP. Dashboard-slug under Merch Dashboard → Settings (validering, audit). `Deactivator` og ugyldiggørelse af rewrite rules. For rene creators (ADR-026): login-redirect inkl. WooCommerce, blokering af wp-admin, skjult admin bar og Application Passwords slået fra.
- **Audit log (fase 11):** Merch Dashboard → Audit log (read-only, `WP_List_Table`, filtre på hændelse, creator og periode, læsbar context, slettede brugere og creators håndteres, link til WooCommerce' tekniske logs), `AuditRepository::paginate()` med `AuditFilter`, ny capability `merchboard_view_logs` til administrator og seneste aktivitet på Overview.
- **Admin-shell, Overview og brugervalg (fase 10):** topmenu "Merch Dashboard" med `merchboard_manage` og Overview (creator-tal og systemstatus), søgbart brugervalg (login-felt, AJAX-forslag via `admin-ajax.php`, ingen e-mail), profil-link i creator-formularen og infoboks på brugerprofilen. Første JavaScript-fil `assets/js/creator-user-search.js` (vanilla, ingen build).
- **Lifecycle og permanent sletning (fase 9):** Merch Dashboard → Settings med opt-in "Delete all Merch Dashboard data when the plugin is deleted" (default fra, `merchboard_manage_settings`, nonce, skrevet bekræftelse `DELETE`, audit `settings_updated`). `uninstall.php` sletter kun ved opt-in og kun pluginets egne tabeller, options, rolle og capabilities for det aktuelle site (`Uninstaller`, `SchemaEraser`, ADR-025).
- **Creator access og brugerrelation (fase 8):** `Modules/Access` med `CreatorContext` (adgang = capability `merchboard_access_dashboard` + aktiv, koblet creator-record), reaktion på `deleted_user` (creator bevares, frakobles og deaktiveres, systemaudit med actor NULL, én transaktion), `AuditTrail::record_system()` og `CreatorRepository::release_user()`.
- **Database-hardening og MySQL/MariaDB-verifikation (fase 7):** integrationstests mod rigtig WordPress og database (`npm run test:integration`, portabel MariaDB 10.11.19 lokalt, CI-job mod runnerens MySQL), `TransactionSupport` (engine-tjek) og admin-notice ved ikke-transaktionelle tabeller (ADR-024).

### Changed
- **Navngivning (ADR-018):** Den midlertidige konvention `ccmerch` / `CCMerch\` / `ccmerch-dashboard` / "CC Merch Dashboard" er erstattet af `merchboard` / `MerchBoard\` / `merchboard` / "Merch Dashboard" i al kode, konfiguration og dokumentation. Hovedfilen hedder nu `merchboard.php`. Ingen datamigration, fordi der ikke fandtes persistent data. Punkterne ovenfor bruger allerede de nye navne.
- **Arkitektur:** Runtime bruger pluginets egen autoloader i stedet for Composers `vendor/autoload.php`. Den distribuerede plugin indeholder ikke `vendor/` (ADR-017, erstatter en del af ADR-004).
- Activation/deactivation-hooks og text domain-loading er flyttet fra fase 2 til fase 3, 4 og 15, hvor de får en funktion.
- `bin/composer.mjs` aktiverer manglende PHP-extensions via en projekt-lokal ini (`PHP_INI_SCAN_DIR`), så de også gælder for Composer-scripts.

### Fixed (MVP-checkpoint)
- Creator-dashboardet startede ikke ("The dashboard could not be started."), når webstedets titel var tom. En tom `site_name` i bootstrap-data accepteres nu, fordi den kun bruges til visning. Feltet skal stadig findes og være en streng, og sidetitlen udelader ` · ` uden titel.

### Fixed (fase 14)
- En udløbet nonce (`rest_cookie_invalid_nonce`) vises nu som udløbet session i stedet for "ingen adgang".

### Fixed (fase 13)
- `docs/FRONTEND.md` var blevet ødelagt af fase 12's docs-script (filens start indsat midt i rewrite-afsnittet) og er skrevet om.

### Fixed (fase 12)
- `CreatorRepository::find_by_user_id()` kaster nu `DatabaseException`, når forespørgslen fejler, i stedet for at returnere "ingen creator". Adgangen var i forvejen nægtet, men fejlen blev ikke logget.

### Changed (fase 3)
- Statusmodel for creators er `active`/`inactive` (tidligere planlagt `active`/`suspended`/`archived`). `user_id` er nullable (tidligere planlagt `NOT NULL`). `merchboard_creatormeta` flyttet til fase 14. ADR-020.
- Uninstall bevarer eksplicit alle data. Opt-in-sletning kommer i fase 9.
- `bin/composer.mjs` fjerner andre ini-filer i sin egen `.tools/php-ini/`-mappe, så extensions ikke indlæses to gange (en forældet lokal ini fra før ADR-018 gav "Module already loaded"-advarsler).

### Changed (fase 4)
- ADR-021 erstatter ADR-012: ingen `merchboard_logs`-tabel. Audit trail planlagt som `merchboard_audit_log` i fase 6.
- Migrationsfejl skrives ikke længere direkte med `error_log()`, men via Logger med renset diagnostik. Admin-noticen henviser til loggen uden detaljer.

### Changed (fase 5)
- Udskudt fra den oprindelige fase 5-plan: `merchboard_view_logs` → fase 11, meta-capabilities via `map_meta_cap` → fase 8, rolle-oprydning ved uninstall → fase 9.
- Creator-rollens display name er "Merch Dashboard Creator" (tidligere planlagt "Creator").

### Changed (fase 6)
- Creator-admin-UI flyttet frem fra fase 10. `deleted_user`-hook flyttet fra fase 6 til fase 8.
- Tilknytning af en bruger giver rollen `merchboard_creator` som ekstra rolle, og frakobling fjerner den.
- PHPCS: `EscapeOutput.ExceptionNotEscaped` er slået fra projekt-bredt (exception-beskeder renderes aldrig; dokumenteret i regelsættet).

### Changed (fase 11)
- `RoleManager::VERSION` 1 → 2: administratorer får `merchboard_view_logs` ved næste request. Uninstall fjerner den også (via `Capabilities::all()`).

### Changed (fase 10)
- Topmenuens slug er nu `merchboard` (Overview), og menu-capability er `merchboard_manage` (før `merchboard_manage_creators`). Creators (`merchboard-creators`) og Settings (`merchboard-settings`) er uændrede URL'er som submenuer.
- Creator-formularens brugerfelt er ændret fra en select med op til 500 brugere (`user_id`) til et login-felt (`user`: login, `#id` eller tomt). `UserAccounts::choices()` er erstattet af `search()`, `find_by_login()` og `login()`.

### Changed (fase 9)
- `uninstall.php` sletter ikke længere "intet": ved eksplicit opt-in sletter den Merch Dashboards egne data. Uden opt-in bevares alt som hidtil.
- Nyt audit-action `settings_updated`.
- Roadmap-fase 9 er omdøbt til "Lifecycle, settings og permanent sletning". Overview er flyttet til fase 10, og settings-tabs kommer, når de får indhold.

### Changed (fase 8)
- Roadmap-fase 8 er omdøbt til "Creator access og brugerrelation". Login-redirect, wp-admin-blokering, admin bar og application passwords er flyttet til fase 12, og meta-capabilities til fase 14.
- Audit-context for `creator_user_unlinked`/`creator_deactivated` kan nu indeholde `reason: user_deleted`. Ingen ny action og ingen schemaændring.

### Changed (fase 7)
- **Migrationslås:** atomisk `INSERT IGNORE` i stedet for `add_option()` (som ikke er en lås på MySQL/MariaDB), compare-and-swap ved overtagelse af forladte låse og ejer-token ved frigivelse. Låsens værdi er nu `<tid>:<token>`. Ældre værdier (kun tid) læses stadig.
- **Fail closed:** `Transaction` skriver intet, hvis en plugin-tabel ligger på en engine uden transaktioner. Tidligere ville ændringen bestå uden audit-record (ADR-023's konsekvens er ændret af ADR-024).
- **Audit-context** gemmes som ASCII-JSON, og ugyldig UTF-8 eller ikke-endelige tal erstattes i stedet for at gemme en tom context.
- Roadmap-fase 7 er omdøbt fra "Integrationstest-infrastruktur" til "Database-hardening og MySQL/MariaDB-verifikation". Integrationstestene bruger en egen let bootstrap i stedet for `wp-phpunit`.

### Database
- **Fase 9:** ny option `merchboard_settings` (autoload, array). Ingen schemaændring.
- **Schema-version 1:** ny tabel `{prefix}merchboard_creators` (`id`, `user_id` nullable UNIQUE, `display_name`, `status`, `created_at`, `updated_at`; UTC). Nye options `merchboard_db_version` (autoload) og `merchboard_db_migration_lock` (midlertidig). Transient `merchboard_db_migration_failed`.
- **Roller (fase 5):** rolle `merchboard_creator` og administrator-capabilities i WordPress' `wp_user_roles`. Ny option `merchboard_roles_version` (autoload). Ingen schemaændring.
- **Schema-version 2 (fase 6):** ny tabel `{prefix}merchboard_audit_log` (`id`, `created_at`, `action`, `actor_user_id` nullable, `creator_id` nullable, `context` JSON). Migration 1 → 2 kører automatisk ved aktivering eller opdatering.
- **Schema-version 3 (fase 14):** ny tabel `{prefix}merchboard_creatormeta` (standard WordPress meta-tabel: `meta_id`, `merchboard_creator_id`, `meta_key`, `meta_value`) til whitelistede profilfelter (bio, sociale links).
