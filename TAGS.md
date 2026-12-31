# Tags en themapagina's — ontwerpspecificatie

Nieuwe functionaliteit voor vici.org: gebruikers voegen gestructureerde
verrijkingen (tags) toe aan de beschrijving van een site, en beheerders
cureren thematische pagina's die nuttig zijn voor gebruikers en SEO. De
verrijkingen zijn linked-data compatible, zodat ook de RDF-export rijker
wordt.

## Tags

Gebruikers kunnen tags toevoegen aan sites (locaties). Tags kiezen ze
zelf.

- Een tag is een entiteit met een label dat meertalig kan zijn.
- Uniciteit van een label is case-insensitive en geldt over alle talen
  heen: een label identificeert precies één tag. Staat "Thermen" op tag
  A in het Nederlands, dan kan tag B niet "Thermen" hebben in een andere
  taal. Binnen één tag mogen meerdere talen wel hetzelfde label delen.
  Invoer van een label dat alleen in een andere taal bestaat gebruikt de
  bestaande tag en voegt het label in de actieve taal daaraan toe.
- Een tag kan een LD-predicaat en -object hebben, om de linked data van
  de entiteit te verrijken. Om de RDF schoon te houden wordt het
  predicaat gekozen uit een door de beheerder vastgestelde lijst
  (beheerde vocabulaire) en het object gevalideerd als URI. Predicaat en
  object worden uitsluitend door de beheerder beheerd.
- Bij invoer ziet de gebruiker na 2 of meer tekens welke tags al bestaan
  met die begintekens en hoe vaak ze gebruikt zijn (populairste boven).

## Invoer

In het bewerkscherm worden tags gekoppeld aan een plaats of afbeelding.
Invoer van een bestaand label (in welke taal dan ook) koppelt die tag;
een onbekend label maakt een nieuwe tag aan in de actieve taal. Bij
invoer ziet de gebruiker na 2 of meer tekens welke tags al bestaan met
die begintekens en hoe vaak ze gebruikt zijn (populairste boven): bij een
plaats het aantal plaatsen, bij een afbeelding het aantal afbeeldingen. Zolang
er niets is getypt, staan alle tags er: eerst de laatst gebruikte van de
gebruiker, daarna de rest op alfabet.

Alleen gebruikers met een bevestigd account kunnen tags koppelen.

In de fotoverkenner (`/images`, vertrouwde gebruikers) kunnen in één keer
bestaande tags aan alle geselecteerde foto's toegevoegd (groen) en ervan
verwijderd (rood) worden. Blauwe pillen tonen de tags van de selectie met
het aantal foto's. Groene tags blijven binnen het browsertabblad
klaarstaan, rode niet. "Ongedaan maken" draait alleen de laatste
wijziging terug; verwijderde koppelingen houden hun gebruiker en datum
(`/api/bulk-image-tags`). De foto's zijn te filteren met `tag` en
`not`, met dezelfde logica en invoer als op `/search`, maar alleen op de
tags van de foto zelf. Daarnaast is te kiezen tussen alle, getagde en
ongetagde foto's (`tagged=yes` of `tagged=no`); bij ongetagd vervallen de
tagfilters. Een geopend filterveld toont eerst de tags van de gevonden
foto's met hun aantal.

## Beheer

Tagbeheer gebeurt op de `/tags`-pagina, zichtbaar in het menu voor
bevestigde gebruikers. Bevestigde gebruikers kunnen:

- nieuwe tags aanmaken (label + taal);
- per taal het label en de korte beschrijving aanpassen;
- tags verwijderen die nergens aan gekoppeld zijn (geen plaatsen en
  geen afbeeldingen).

Vertrouwde (trusted) gebruikers kunnen daarnaast:

- de strikte modus voor plaatsen en afbeeldingen instellen (`tag_img_strict`).

Beheerders (admins) kunnen daarnaast:

- tekst voor een themapagina toevoegen (per taal);
- per taal een paginatitel instellen die op de themapagina als kop
  geldt in plaats van de tag zelf;
- per taal de slug instellen en de themapagina aan/uit zetten;
- tags samenvoegen of verwijderen;
- tags van predicaat/object voorzien;
- een tag voor promotie op de homepage aanmerken (`tag_promo`);
- in één keer alle afbeeldingen van getagde plaatsen de tag geven
  (bulk-actie onder "Afbeeldingen", rode knop met het aantal
  kandidaten; er is geen bulk-ongedaan-maken);
- omgekeerd de tag geven aan alle plaatsen van zichtbare afbeeldingen met
  de tag, ook zonder bulk-ongedaan-maken.

De slug-default is het label. De slug is globaal uniek (de URL
`/tag/{slug}` bevat geen taal); bij een conflict krijgt een automatisch
gegenereerde slug een numerieke suffix. Een slug mag niet alleen uit
ASCII-cijfers bestaan, omdat `/tag/{id}` is gereserveerd voor
automatische tag-pagina's. Hernoemen breekt bestaande URL's — er wordt
geen redirect-geschiedenis bijgehouden.

Samenvoegen/hernoemen is tevens de eerste verdediging tegen proliferatie
en spam-tags.

## Weergave op de detailpagina

Tags worden getoond bij de identifiers, samen onder "Identifiers & tags";
tags hebben een pill met een andere kleur dan identifiers. Tags zijn
klikbaar:

- heeft de tag een themapagina in een beschikbare taal (beheerder heeft
  er tekst voor geschreven), dan linkt de pill naar de meest passende
  taalversie `/tag/{slug}`;
- anders linkt de pill naar de automatische tag-pagina `/tag/{id}`.

Boven de fotokolom staan de tags van de zichtbare foto's, de meest
gebruikte eerst, met het aantal foto's (`include/image_tags.tpl`). Een klik
toont alleen de foto's met die tag, ook in de lightbox; er is één tag
tegelijk actief. Bij meer dan twintig tags staat de rest achter "+N".
De laatste pil, "ongetagd", toont de foto's die nog geen tag hebben;
alleen bevestigde gebruikers zien die, want zij kunnen taggen. Bij een actieve tag staat een
link naar zijn themapagina of, zonder eigen tekst, naar de automatische
tag-pagina. Heeft de plaats maar één foto, dan linken de pillen naar de tag-pagina.

Bij meer dan dertig foto's staan er dertig per pagina. Alle foto's zitten in
de HTML; het bladeren gebeurt in `footer-item.js`. De lightbox gaat door alle
foto's die het tagfilter overlaat, ook die op andere pagina's. Vanaf de tweede
pagina staat de plek in de URL (`#fotos-2`), behalve bij een actieve tag.

## Themapagina's

- Een curated themapagina gebruikt `/tag/{slug}` — geen taalparameter;
  de taal volgt uit het label/slug in de URL zelf (`/tag/tempel` is
  Nederlands, `/tag/temple` is Engels).
- Een curated themapagina bestaat in een taal alleen als de beheerder er
  tekst voor heeft geschreven en de pagina aan staat — zo ontstaat nooit
  dunne content.
- Een tag zonder actieve thematekst krijgt een automatische pagina op
  `/tag/{id}`: de tag als titel, een korte uitleg, dezelfde kaart,
  highlights en Look-around, plus een zichtbare lijst met getagde
  plaatsen in de standaard resultaatlayout. Deze gebruikerspagina is
  `noindex,follow` en komt niet in de themapagina-sitemap.
- Slug-URL's zonder actieve tekst redirecten tijdelijk (302) naar
  `/tag/{id}` of naar een andere actieve taalversie; `/tag/{id}`
  redirect op zijn beurt naar de meest passende slug zodra curated tekst
  bestaat.
- Standaard toont de kaart alle gepubliceerde punten met de tag op het punt zelf
  of op een gekoppelde, zichtbare afbeelding met een bestandspad.
  Een punt telt eenmaal, ongeacht het aantal treffers of het zoomniveau.
  De lijst op `/tag/{id}` toont 25 plaatsen per pagina (`?page=N`), net als
  bij identifiers en `/search` (`PageRenderer::assignPager()`); de JSON-LD
  `ItemList` volgt de pagina. Op een themapagina zijn dat maximaal 200
  plaatsen zonder paginering.
- De homepage, tag- en identifierkaarten gebruiken `light: true`.
  `geojson.php?light` geeft `points` als `[id, kind, lng, lat, flags]` en
  `kinds` met zoomgrenzen, tekenvolgorde en `contemporary` per type.
  Bit 0 van `flags` geeft zichtbaarheid aan, bit 1 een onzekere locatie.
  `&photos` voegt voor de diavoorstelling apart de punt-ID's met foto's
  toe. `&urls` voegt een URL per punt toe voor directe navigatie
  (`followFocus`). Met `&flat` en `tag` of `identifier` worden alle
  punten eenmalig geladen. De homepage laadt per gebied en zoomniveau.
- `geojson.php?lines&bounds=...&zoom=...` levert apart de lijnen per
  afgerond kaartbeeld, ook bij flat (na de eerste `fitToData`). De
  begrenzing van de lijn moet het gebied overlappen; de geometrie wordt
  niet afgeknipt. Elke lijn heeft een eigen ID en verwijst naar een
  ankerpunt, zodat ook lijnen met een punt buiten beeld aanklikbaar zijn.
  `tag`, `identifier` en `perspective` gelden voor beide lagen.
- `geojson.php?pointsOnly&focus={id}` levert de details voor de selectie
  zonder de volledige lijn opnieuw te laden. De widget bewaart deze op
  de marker. Zonder `light`, `lines` of `pointsOnly` blijft de bestaande
  gecombineerde GeoJSON beschikbaar.
- Bij punten die uitsluitend via een afbeelding overeenkomen, verschijnen
  alleen getagde afbeeldingen. Bij rechtstreeks getagde punten krijgen
  getagde afbeeldingen voorrang op de standaardafbeelding.
- In strikte modus (`tags.tag_img_strict`, standaard uit) moet het punt
  zelf de tag hebben. Een getagde afbeelding alleen is niet voldoende.
  Een getagd punt zonder getagde afbeelding blijft zichtbaar op de kaart
  en in de lijst. Alleen afbeeldingen die zelf de tag dragen verschijnen
  in de highlights, de Look-around-slideshow, de markerafbeelding en
  og:image. Een highlight toont dan de getagde default-image van de
  plek, anders een andere getagde image, anders geen afbeelding.
- Curated taalversies worden onderling verbonden met hreflang, zodra er
  teksten voor die talen bestaan.

## Promotie op de homepage

- `tags.tag_promo` (admin-toggle, standaard uit): gepromote tags
  verschijnen in een promo-box op de homepage, tussen de eventuele
  selectie en de highlights. De box toont "Themapagina:" als kopje, de
  titel van de tag (paginatitel van de meest passende themapagina, anders
  het label) en — als die er is — de representatieve afbeelding van een
  getagde plaats. De box linkt naar de meest passende themapagina of,
  als die ontbreekt, naar `/tag/{id}`.
- Bij meerdere gepromote tags krijgt de box pijltjes links/rechts en
  roteert automatisch elke 25 seconden; een handmatige klik herstart de
  timer.

## Zoekfunctie

De zoekterm doorzoekt geen tags; daarvoor zijn de tagfilters. Wel toont
de zoekpagina bovenaan de themapagina's van de vereiste tags (`tag`),
gevolgd door themapagina's waarvan het taglabel op de zoekterm lijkt.
Tags zonder themapagina staan daar niet bij. De detailpillen gebruiken de
automatische `/tag/{id}`-pagina als fallback, niet de zoekresultaten.

`/search` heeft de opzet van een tag-pagina: de kaart toont alle
resultaten, de lijst eronder is verdeeld in pagina's van 25. De filters
staan leesbaar in de URL, bijvoorbeeld
`/search?q=tempel&type=temple&tag=mithras,limes&not=replica&page=2`:

- `type` — naam van het soort plaats (`pkinds.pkind_name`), hoogstens één;
- `tag` — vereiste tags, gecombineerd met AND;
- `not` — uitgesloten tags, gecombineerd met OR: één ervan is genoeg om
  een plaats weg te laten;
- tags staan er als slug; een tag-ID mag ook;
- `identifier` en `not-identifier` — vereiste (AND) en uitgesloten (OR)
  identifiertypes, als `ext_key` (IDENTIFIERS.md), bijvoorbeeld
  `identifier=pleiades&not-identifier=dare`.

Een zoekterm is niet verplicht, maar alleen uitsluiten is geen
zoekopdracht. Tags van gekoppelde, zichtbare afbeeldingen tellen mee, voor
zowel `tag` als `not`. De strikte modus geldt alleen op de tag-pagina's.
Een vereiste tag, identifier of soort die niet bestaat, geeft geen resultaten.

Het tagveld doorzoekt de labels in alle talen, net als de tag-editor. Een
suggestie toont het label in de taal van de bezoeker, met het gevonden label
erachter als dat anders is: "mozaïek (mosaic)". Zolang er niets is getypt,
staan er de tags van de gevonden plaatsen, met het aantal plaatsen en de
meest voorkomende eerst; zonder resultaten die van alle plaatsen.

De kaart, highlights en Look-around krijgen dezelfde zoekopdracht mee als
`&search={querystring}`; `SiteSearch` verwerkt beide. De lijst toont per
plaats de tags van de plaats en haar afbeeldingen, gezochte tags eerst, en
bij voorkeur een foto met een gezochte tag. Anders dan op tag-pagina's
vallen lijst en highlights ook bij een strikte tag terug op de
standaardfoto.

Dezelfde lijstweergave (`include/site_results.tpl`) staat op `/tag/{id}`,
`/identifier/{key}`, `/vici/{id}`, `/image/{id}`, `/additions` en
`/changes`. Op een tag-pagina
staat de tag van de pagina zelf vooraan. Tags die een plaats alleen via een
gekoppelde afbeelding heeft, krijgen een lichtere pil met tooltip.

## RDF-export

- Heeft een tag een predicaat en object, dan worden die als triple
  geëxporteerd voor de site.
- Heeft een tag geen predicaat/object, dan wordt het label als
  `schema:keywords` geëxporteerd.

## Sitemaps

Themapagina's komen in een aparte sitemap, zodat de hoofdsitemap
eenvoudig blijft en indexatie van themapagina's apart te volgen is in
Search Console.

## Datamodel (schets)

- `tags` — tag_id, predicaat (uit beheerde vocabulaire, nullable),
  object-URI (nullable), tag_img_strict (alleen rechtstreeks getagde plaatsen
  en afbeeldingen), tag_promo (promotie in de homepage promo-box)
- `tag_labels` — tag_id, lang, label, slug (nullable → default label),
  titel (nullable → default label als kop van de themapagina),
  beschrijving (kort, nullable), thematekst (nullable; aanwezigheid
  bepaalt of de themapagina in die taal bestaat)
- `pnt_tag_lnk` — tag_id, pnt_id, toegevoegd door/wanneer
- `img_tag_lnk` — tag_id, img_id, toegevoegd door/wanneer; tags op
  `/image/{id}` werken identiek (zelfde pill-editor, zelfde rechten:
  confirmed users). Afbeeldingstags maken geen plaats-tags aan.
- vocabulaire-tabel voor de toegestane predicaten
