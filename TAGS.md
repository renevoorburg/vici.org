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
- Uniciteit van een label is case-insensitive per taal ("Tempel" en
  "tempel" zijn dezelfde tag).
- Een tag kan een LD-predicaat en -object hebben, om de linked data van
  de entiteit te verrijken. Om de RDF schoon te houden wordt het
  predicaat gekozen uit een door de beheerder vastgestelde lijst
  (beheerde vocabulaire) en het object gevalideerd als URI. Predicaat en
  object worden uitsluitend door de beheerder beheerd.
- Bij invoer ziet de gebruiker na 2 of meer tekens welke tags al bestaan
  met die begintekens en hoe vaak ze gebruikt zijn (populairste boven).

## Invoer

Invoer van alleen de tag is genoeg. Na invoer van een nog niet bestaande
tag krijgt de gebruiker de mogelijkheid ook een korte beschrijving in te
voeren (gekoppeld aan de actuele taal, net als het label). Koppeling van
een tag aan predicaat/object is een beheeractie.

Alleen gebruikers met een bevestigd account kunnen tags toevoegen.

## Beheer

Beheerders kunnen:

- tekst voor een themapagina toevoegen (per taal);
- tags samenvoegen, verwijderen of hernoemen (in elke taal);
- tags van predicaat/object voorzien;
- per taal een eigen slug (naam in de URL) instellen; de default is de
  tagnaam zoals oorspronkelijk gekozen. Hernoemen breekt bestaande
  URL's — er wordt geen redirect-geschiedenis bijgehouden.

Samenvoegen/hernoemen is tevens de eerste verdediging tegen proliferatie
en spam-tags.

## Weergave op de detailpagina

Tags worden getoond bij de identifiers, samen onder "Identifiers & tags";
tags hebben een pill met een andere kleur dan identifiers. Tags zijn
klikbaar:

- heeft de tag een themapagina in de actieve taal (beheerder heeft er
  tekst voor geschreven), dan linkt de pill daarheen;
- anders linkt de pill naar de zoekresultaat-pagina voor deze tag.

## Themapagina's

- URL: `/tag/{slug}` — geen taalparameter; de taal volgt uit het label/
  slug in de URL zelf (`/tag/tempel` is Nederlands, `/tag/temple` is
  Engels).
- Een themapagina bestaat in een taal alleen als de beheerder er tekst
  voor heeft geschreven — zo ontstaat nooit dunne content. Zonder tekst
  geeft de URL een 404.
- De pagina toont de tekst plus een kaart met alleen de punten met die
  tag — "plat", dus alle punten ongeacht zoomniveau (`geojson.php`
  ondersteunt al `?flat`; er komt een filter op tag bij).
- Taalversies worden onderling verbonden met hreflang, zodra er teksten
  voor die talen bestaan.

## Zoekfunctie

De zoekfunctie gebruikt voortaan ook het tag-label (in de actuele taal),
met een lager gewicht dan de sitenaam. Dit maakt tevens dat de
zoekresultaat-pagina als fallback-target voor pills werkt.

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
  object-URI (nullable)
- `tag_labels` — tag_id, lang, label, slug (nullable → default label),
  beschrijving (kort, nullable), thematekst (nullable; aanwezigheid
  bepaalt of de themapagina in die taal bestaat)
- `pnt_tag_lnk` — tag_id, pnt_id, toegevoegd door/wanneer
- vocabulaire-tabel voor de toegestane predicaten
