# Gestructureerde identifiers in vici.org

**Probleembeschrijving en voorstel aanpak, op het niveau van designprincipes.**

* december 2026, vici.org (vici.novo-codebase)

---

## 1. Probleembeschrijving

### 1.1 Doel van identifiers in vici.org

Elke vindplaats (punt) in vici.org kan gekoppeld worden aan externe, gezaghebbende registraties: Pleiades, Livius, Romaq, DARE, Wikidata, Omnes Viae, Mithraeum. Die koppelingen dienen drie doelen:

- **vindbaarheid**: de gebruiker ziet op één plek welke externe bronnen het punt beschrijven;
- **selectie**: het moet mogelijk zijn punten te filteren op aanwezigheid van een bepaald type ("alles met een Livius-identifier"). Dit bestaat nu al als *perspective* (`geojson.php?perspective=livius`) en moet dus behouden blijven;
- **interoperabiliteit**: in de linked data van vici.org worden de externe URI's opgenomen, zodat vici.org zelf vindbaar en koppelbaar is in het LOD-web.

### 1.2 Problemen in de huidige situatie

**Hard gecodeerde types.** Elke soort identifier heeft een eigen PHP-class (de "normalizers"). Validatie, invoerherkenning, URI-afleiding en presentatie staan per type in code vast. Een nieuw identifiertype betekent: nieuwe class, nieuwe index-registratie, nieuwe release.

**Inconsistente databaseopslag.** Identifierwaarden liggen op tweeërlei en onderling ongelijke wijze in de database:

- vijf type-specifieke kolommen in de metadata-tabel, elk met een eigen waardeconventie (vier puur numeriek, één met een samengestelde padwaarde zoals `place=rome/…`);
- alle overige identifiers (en losse URL's) samen in één tekstveld als een aan elkaar geplakte reeks `<span>`-fragmenten met tags en URI's, die bij elke lezing opnieuw geparseerd en geclassificeerd moet worden.

Ook de *perspective*-selectie in `geojson.php` is hard gecodeerd: een array met per type een eigen kolomnaam in SQL-fragmenten, beperkt tot vijf types — Wikidata en Omnesviae kunnen geen perspective zijn.

Gevolg: er is geen uniforme plek om te vragen "welke identifiers heeft dit punt", geen uniforme manier om te filteren, en geen manier om een identifier van twee punten betrouwbaar te vergelijken.

**Invoer is gebruiker-onvriendelijk.** De invoer vraagt de gebruiker om URI's of korte tag-notaties (`pleiades:12345`, `livius:articles/place/…`) in één vrij tekstveld. Wie de tag-syntax niet kent, of een typevergissing maakt, krijgt alleen algemene foutmeldingen. Welke types ondersteund worden staat alleen in een hulptekst, niet in de interface zelf.

**Beheer is duur.** Het toevoegen van een identifiertype is geen beheerhandeling maar een programmeerhandeling. Daardoor blijft het aantal types beperkt tot wat ooit is gebouwd, terwijl de wereld van de oudheidkunde veel meer gangbare identifiers kent (RIB, Trismegistos, EDH/EDCS, CIL, OCRE/Nomisma en meer) die vici.org nu niet kan vastleggen.

### 1.3 Wat goed blijft en behouden moet

- De **korte tag-notatie** (`prefix:waarde`) als compacte invoer- en citatievorm; gebruikers kennen die.
- Het principe dat elk type een **patroon** kent en dat dezelfde waarde in meerdere verschijningsvormen (id, tag, URI) heen en weer vertaald kan worden.
- De **korte presentatievorm** naast de volledige URI ("Pleiades 12345" in plaats van de volledige URL).
- De opname van identifiers in de **linked data**.
- De **perspective-mechanisme** in `geojson.php`: `?perspective=livius` toont alleen punten met een Livius-identifier én linkt de markers naar de externe site. Dit is een bestaande feature die functioneel behouden moet blijven — onder het nieuwe model wordt hij bovendien *generiek*: `?perspective=<typesleutel>` werkt dan voor elk invoerbaar type, niet alleen de vijf hard gecodeerde.

## 2. Voorgestelde aanpak: types als data, niet als code

### 2.1 Kernprincipe

> Een identifiertype is geen class meer, maar een rij in een typetabel. Alle gedrag van een type (patroon, URI-afleiding, korte notatie, presentatie, linked-data-relatie, sorteervolgorde) is data in die rij. Nieuw type toevoegen = beheerder voegt een rij toe; er komt geen programmeur aan te pas.

Het systeem bestaat uit precies twee opslagonderdelen:

1. **Typetabel**: per identifiertype de definitie, met ten minste: sleutel (unieke korte naam / tag-prefix), label, invoerpatroon voor de kale waarde, template naar de **canonieke URI** (**nullable**; complexe types leiden hem af via omzetregels, zie 2.6), herkenningspatronen voor andere URL-vormen bij invoer, template/regels voor de korte notatie, de linked-data-relatie die gebruikt moet worden, een voorbeeldwaarde (voor placeholder en het probeerveld), en een status- plus volgorde-indicatie voor de interface. De status kent drie standen: *invoerbaar* (in de dropdown en plak-invoer), *alleen-weergave* (wel getoond en geëxporteerd, niet kiesbaar bij invoer), *inactief*.
2. **Waardetabel**: per punt nul of meer rijen van de vorm "punt × type × waarde", uniek op die drie (hoofdletterongevoelig via de collatie van de waardekolom). Eén identifier is dus altijd precies één rij; type-scheiding zit in de relatie naar de typetabel, nooit in het waardeformat zelf.

**Eén URI per identifier.** Er is geen onderscheid tussen een "presentatie-URL" en een "canonieke URI": de link op de pagina, `sameAs` in JSON-LD, de RDF-export en de perspective-markerlinks gebruiken allemaal dezelfde canonieke URI (`IdentifierType::uri()`). Andere URL-vormen van dezelfde bron (bijv. Wikidata `https://www.wikidata.org/wiki/Q123`, of zonder `www.`) zijn alleen relevant bij invoer: ze worden herkend, tot de kale waarde teruggebracht, en daarna altijd als canonieke URI getoond (Wikidata: `http://www.wikidata.org/entity/Q123`).

Een belangrijke ontwerpbeslissing: **een URI is een eigenschap van het type, geen systeemeis**. Types zonder URI-template zijn gewone, eersteklas types — ze tonen een tekst-pill in plaats van een link en volgen een andere RDF-route (zie 2.4). Daarmee kunnen corpusnummers zonder resolveerbare URI (zoals CIL, EDCS of Archis) consistent meedoen.

### 2.2 Waarom dit de problemen oplost

- **Uniform lezen**: "alle identifiers van dit punt" is één vraag over één tabel, dezelfde voor elk type. De huidige splitsing over vier kolommen en één blob verdwijnt.
- **Uniform selecteren**: "alles met een Livius" is één filter op de type-sleutel, identiek voor elk type, en met een goede index ook snel. Filteren op waarden binnen een type komt er gratis bij.
- **Nieuwe types zonder code**: RIB of Trismegistos toevoegen is een rij in de typetabel plus eventueel een labeltekst. De invoerinterface, validatie, presentatie, export en filtering kennen het nieuwe type automatisch, omdat ze allemaal tegen de typetabel aan werken.
- **Gebruikersvriendelijke invoer** (zie 2.3) en **beheer via een gewoon beheerscherm** (zie 2.5).
- **Consistentie afgedwongen door structuur**: omdat de koppeling punt×type×waarde uniek is, kunnen dubbele identifiers per type niet ontstaan, en kunnen waarden niet meer in verschillende formaten in dezelfde kolom belanden, want er is geen kolom-per-type meer.

### 2.3 Invoer: twee wegen, één uitkomst

1. **Gestuurde invoer** (nieuw, voor de gewone gebruiker): een selectbox met de *invoerbare* types, daaronder één invoerveld dat zich meebeweegt met het gekozen type: een voorbeeldwaarde als placeholder, directe patroonvalidatie (zowel in de browser als op de server), en een live voorbeeldweergave van de korte notatie en de resulterende URI. De gebruiker kiest dus eerst de soort identifier uit een lijstje — willekeurige identifiers zijn niet meer in te voeren. Het waardeveld is vergevingsgezind: het accepteert de kale waarde, maar herkent ook een geplakte volledige URL of tag en extraheert daar zelf de waarde uit.
2. **Plak-invoer** (behouden, voor de gevorderde gebruiker): het huidige vrije veld waarin tags of URI's geplakt worden, met automatische typeherkenning. Deze herkenning gebruikt voortaan de patronen uit de typetabel in plaats van de classes; het werkt dus ook voor nieuwe types. **Gedragswijziging**: niet-herkende fragmenten worden nu geweigerd met een melding, in plaats van stilletjes opgeslagen (en toch niet getoond) zoals nu gebeurt.

**Op `/edit` verandert het scherm daarmee van vorm.** Nu staan er altijd elf invoervelden in de pagina (waarvan er doorgaans tien leeg zijn) — een lange, intimiderende lijst. Voortaan toont het scherm alleen de identifiers die het punt daadwerkelijk heeft, elk met verwijderknop; eronder één toevoegregel (type-dropdown + waardeveld) om er telkens één bij te zetten. Leeg is leeg; er verschijnt geen leeg raster.

Beide wegen schrijven dezelfde rijen, dus er is geen gegevenssplitsing tussen invoermodes.

**Schermschets `/edit`.** De lijst volgt de conventie van de tag-pill-editor (× verwijdert, één form = één waarheid; geen aparte pending-state):

```
Externe identifiers                                    [?]

  Pleiades    pleiades:12345                    ↗  [×]
  Wikidata    wikidata:Q1636859                 ↗  [×]
  Livius      livius:place=rome/rome-photos     ↗  [×]

  +  [ — kies type — ▾ ]  [ waarde ____________ ]
        ↳ placeholder & patroon volgen het gekozen type;
          live-preview: "→ wikidata:Q123 · http://www.wikidata.org/entity/Q123"
```

- Elke bestaande rij draagt verborgen `extid_type[]`/`extid_value[]`; × verwijdert de rij uit de DOM — bij submit is hij weg.
- De `<option>`s dragen `data-pattern`/`data-example`/`data-urltpl`: type kiezen zet de placeholder en het `pattern`-attribuut (gratis HTML5-validatie), de preview toont tag + afgeleide URL.
- `+` of Enter voegt een rij toe en houdt focus — meerdere invoeren achter elkaar kan zonder muisklikken.
- Server-kant: parallelle arrays valideren per paar tegen de typerij, dan simpel *delete-all + insert* — geen diff-logica nodig.

### 2.4 Presentatie en linked data

- De weergave van een identifier (korte notatie als linktekst, canonieke URI als linkdoel) wordt volledig afgeleid uit de typetabel; de volgorde van types in de objectweergave eveneens. Een type zonder URI toont een tekst-pill in plaats van een link.
- De linked-data-export bevat één generieke verwerking zonder per-type uitzonderingen; de emissievorm volgt direct uit de type-rij:
  - **URI-template aanwezig** → `{rdf_predicate} <afgeleide-uri>` — meestal `skos:exactMatch` voor plaats-hubs als Pleiades, `skos:closeMatch` of `rdfs:seeAlso` voor citeerbare corpora. (Dit verfijnt de huidige export die nu alles als `skos:exactMatch` uitstuurt.) De export gebruikt dezelfde canonieke URI als de pagina.
  - **Geen URI-template** → `sdo:identifier [ a sdo:PropertyValue ; sdo:propertyID "sleutel" ; sdo:value "waarde" ]`. Dat is de schema.org-manier voor niet-URI-identifiers en houdt type en waarde apart queryable, zodat ook "alles met een RIB" op LOD-niveau selecteerbaar blijft.
- Elk toonbaar type heeft een verzamelpagina op `/identifier/{key}` (bijv. `/identifier/pleiades`), opgebouwd als de automatische `/tag/{id}`-pagina: kaart, plaatsenlijst en highlights beperkt tot punten met dat type. De kaart vraagt `geojson.php`, `highlight.php` en `images.php` met `&identifier={key}`; anders dan bij `perspective` blijven de markerlinks intern (`/vici/{id}`). De paginatitel is de `ext_key`; er zijn geen bewerkte teksten en geen verwante-tags-sectie.

### 2.5 Beheer

Beheerders krijgen een eenvoudig beheerscherm op de typetabel: type toevoegen of wijzigen, patroon en templates invullen, actief zetten, sorteren. Een ingebouwd "probeerveld" toont direct of een waarde valideert en hoe korte notatie en URI eruit zullen zien, zodat een nieuw type gecontroleerd kan worden zonder een punt te hoeven openen.

### 2.6 Houdbaarheid van het model

Het model moet twee categorieën uitzonderingen aankunnen zonder de genericiteit te breken:

- **Complexe URI-afleiding**: types waarbij de URI niet met één simpel sjabloon uit de waarde volgt (zoals Livius, met padwaarden en meerdere omzetregels). Oplossing: de typetabel kent naast het eenvoudige URI-sjabloon een optionele lijst omzetregels (paarjes van patroon en vervanging) die de afleiding beschrijven. Dat is data, geen code.
- **Niet-herkende fragmenten**: de blob bevat ook losse fragmenten die bij geen type horen (losse URL's, onbekende prefixes, notities, rommel). Die worden **niet** gemigreerd en krijgen geen eigen plek — identifier-junk hoeven we niet te organiseren. Ze verschijnen op de uitzonderingenlijst van het migratiescript en blijven bovendien bewaard in de oude kolom die als archief blijft staan. Bekende prefixen krijgen wel een eigen type: `archis` komt al in bestaande data voor en wordt een echt type (zonder URI-template → PropertyValue-route). Wikipedia is nadrukkelijk **geen** identifiertype; `wikipedia:*`-fragmenten en wikipedia-URL's worden niet gemigreerd.

## 3. Migratie in vogelvlucht

De migratie is een klus op zich — niet een `INSERT … SELECT` maar een classificatie-klus, omdat de brondata heterogeen en deels ongevalideerd is:

1. **Typetabel vullen** met de huidige zeven types plus `archis`; de patronen en omzetregels worden één-op-één overgenomen uit de bestaande classes (niets nieuws bedenken, alleen verplaatsen van code naar data).
2. **Waarden overzetten** in een eenmalig script. Waarom dit niet straightforward is:
   - de vijf vaste kolommen hebben elk een eigen conventie (vier ints, één `place=rome/…`-padwaarde) en moeten per kolom de eigen omzetregels volgen;
   - de blob is `<span>`-gescheiden en bevat fragmenten in wisselende vormen: `prefix:waarde`, `prefix=waarde` (`wikidata=Q123`), kale URL's, en rommel (spaties, lege spans, mogelijk annotaties);
   - de blob bevat prefixen zonder normalizer (`archis: …` komt op tientallen punten voor) die nu zelfs niet getoond worden — die landen onder het nieuwe `archis`-type;
   - kolomwaarde wint bij duplicaat (zoals `ExternalIdentifiers::withDbParams` nu ook doet); normalisatie op de waarde voorkomt dubbele rijen;
   - niet-herkende fragmenten (inclusief wikipedia-links) worden **niet** opgeslagen: ze komen op de uitzonderingenlijst voor handmatige beoordeling en de bronkolom blijft als archief bestaan — niets gaat echt verloren;
   - het script draait eerst als dry-run met rapport (aantallen per type, uitzonderingen), daarna pas schrijvend; het moet idempotent zijn.
3. **Omschakelen**: eerst de leeskant op de nieuwe tabellen — dat zijn meerdere consumenten: objectweergave (`item.tpl`), linked data (`RDF.php` + JSON-LD `sameAs`), de perspective-selectie (`geojson.php?perspective=…`, die generiek wordt), en het live-herkenningsendpoint (`/api/extid` check) — daarna de schrijfkant (beheer, invoer), daarna de oude kolommen en het blobveld droogleggen. *Uitgevoerd:* de migratie heeft gedraaid, het eenmalige script en de legacy-normalizerklassen zijn verwijderd; `bin/cleanup_extids.php` dropt de archiefkolommen (`pmeta_extids` + vijf typekolommen) na een veiligheidscheck.
4. **Uitbreiden**: de missende identifiers (eerste golf: RIB, Trismegistos, EDH, OCRE/Nomisma, CIL) worden daarna puur als nieuwe rijen toegevoegd, inclusief hun patroon en korte notatie.

## 4. Randvoorwaarden en open punten

- **Autorisatie**: wie mag types beheersen? Voorstel: bestaande beheerdersrol, met de optie types "inactief" te zetten in plaats van te verwijderen.
- **Meerdere entiteitstypes**: identifiers hangen nu aan vindplaatsen; als dat later uitgebreid wordt naar andere entiteiten, is een extra "soort entiteit"-veld in de waardetabel nodig. De structuur blijft verder ongemoeid.
- **Patroon-beheer**: patronen zijn machtig; een fout patroon kan invoer blokkeren. Het probeerveld in het beheerscherm is de eerste vangrail; overweeg een extra controlestap voor patroonwijzigingen.
- **Caching**: de typetabel wordt vaak gelezen en verandert zelden; cache per verzoek of langer, met een vaste handeling "cache verversen" na beheerwijzigingen.
- **Herhaalbaarheid van de migratie**: het migratiescript moet herhaalbaar (idempotent) zijn, zodat het zonder risico meerdere keren gedraaid kan worden en productie-uitvoering laagdrempelig is.
- **Meerdere waarden per type**: de vier vaste kolommen laten nu hooguit één identifier per type toe (één Pleiades, één Livius); de waardetabel staat er per definitie meerdere toe (uniek is punt×type×waarde). Is dat gewenst of moet een per-type maximum de oude beperking nabootsen? Voorstel: meerdere toestaan — het datamodel wordt er eenvormiger van en er zijn legitieme gevallen (bijv. een site met twee Wikidata-entiteiten).
- **Eerste golf nieuwe types**: RIB, Trismegistos, EDH, OCRE/Nomisma en CIL, plus `archis` (al aanwezig in bestaande data). Daarbij geldt: niet elk type heeft een canonieke URI — CIL en EDCS zijn corpusnummers zonder resolveerbare URI, Archis' URI-stabiliteit moet nog worden vastgesteld; die types draaien op de PropertyValue-route tot er een template is.
- **Eén canonieke URI** *(besloten)*: geen aparte presentatie-URL. Afwijkende URL-vormen (Wikidata `wiki/` vs `entity/`, `http`/`https`, met/zonder `www.`) worden uitsluitend via `valid_url`/`url_to_id` bij invoer herkend en naar de canonieke URI omgezet (`db/extid_wikidata_canonical.sql`).

## 5. Samenvatting

| | Nu | Na |
|---|---|---|
| Identifiertype | PHP-class | rij in typetabel |
| Opslag | 4 eigen kolommen + tekstblob | één uniforme waardetabel |
| Nieuw type | programmeur + release | beheerder + één rij |
| Invoer | 11 altijd-lege velden | bestaande identifiers + dropdown-toevoeging |
| Willekeurige waarden | opgeslagen, nooit getoond | geweigerd bij invoer én bij migratie (rapport) |
| Selectie "alles met Livius" | per type verschillend | één uniform filter op type-sleutel |
| Korte notatie | in code per type | template in typetabel |
| Linked data | in code per type | generieke export: exactMatch/IRI óf PropertyValue |
| Types zonder URI | niet mogelijk | eersteklas type, PropertyValue-route |

Het voorstel verandert dus niet wát vici.org met identifiers kan (al het bestaande blijft werken), maar hóe: van zeven gespecialiseerde implementaties naar één generiek, databestuurde mechanisme dat onbeperkt uitbreidbaar is zonder verdere bouw.
