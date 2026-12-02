# Gestructureerde identifiers in vici.org

**Probleembeschrijving en voorstel aanpak, op het niveau van designprincipes.**

* december 2026, vici.org (vici.novo-codebase)

---

## 1. Probleembeschrijving

### 1.1 Doel van identifiers in vici.org

Elke vindplaats (punt) in vici.org kan gekoppeld worden aan externe, gezaghebbende registraties: Pleiades, Livius, Romaq, DARE, Wikidata, Omnes Viae, Mithraeum. Die koppelingen dienen drie doelen:

- **vindbaarheid**: de gebruiker ziet op één plek welke externe bronnen het punt beschrijven;
- **selectie**: het moet mogelijk zijn punten te filteren op aanwezigheid van een bepaald type ("alles met een Livius-identifier");
- **interoperabiliteit**: in de linked data van vici.org worden de externe URI's opgenomen, zodat vici.org zelf vindbaar en koppelbaar is in het LOD-web.

### 1.2 Problemen in de huidige situatie

**Hard gecodeerde types.** Elke soort identifier heeft een eigen PHP-class (de "normalizers"). Validatie, invoerherkenning, URI-afleiding en presentatie staan per type in code vast. Een nieuw identifiertype betekent: nieuwe class, nieuwe index-registratie, nieuwe release.

**Inconsistente databaseopslag.** Identifierwaarden liggen op tweeërlei en onderling ongelijke wijze in de database:

- vier type-specifieke kolommen in de metadata-tabel, elk met een eigen waardeconventie (drie puur numeriek, één met een samengestelde padwaarde zoals `place=rome/…`);
- alle overige identifiers (en losse URL's) samen in één tekstveld als een aan elkaar geplakte reeks tags en URI's, die bij elke lezing opnieuw geparseerd en geclassificeerd moet worden.

Gevolg: er is geen uniforme plek om te vragen "welke identifiers heeft dit punt", geen uniforme manier om te filteren, en geen manier om een identifier van twee punten betrouwbaar te vergelijken.

**Invoer is gebruiker-onvriendelijk.** De invoer vraagt de gebruiker om URI's of korte tag-notaties (`pleiades:12345`, `livius:articles/place/…`) in één vrij tekstveld. Wie de tag-syntax niet kent, of een typevergissing maakt, krijgt alleen algemene foutmeldingen. Welke types ondersteund worden staat alleen in een hulptekst, niet in de interface zelf.

**Beheer is duur.** Het toevoegen van een identifiertype is geen beheerhandeling maar een programmeerhandeling. Daardoor blijft het aantal types beperkt tot wat ooit is gebouwd, terwijl de wereld van de oudheidkunde veel meer gangbare identifiers kent (RIB, Trismegistos, EDH/EDCS, CIL, OCRE/Nomisma en meer) die vici.org nu niet kan vastleggen.

### 1.3 Wat goed blijft en behouden moet

- De **korte tag-notatie** (`prefix:waarde`) als compacte invoer- en citatievorm; gebruikers kennen die.
- Het principe dat elk type een **patroon** kent en dat dezelfde waarde in meerdere verschijningsvormen (id, tag, URI) heen en weer vertaald kan worden.
- De **korte presentatievorm** naast de volledige URI ("Pleiades 12345" in plaats van de volledige URL).
- De opname van identifiers in de **linked data**.

## 2. Voorgestelde aanpak: types als data, niet als code

### 2.1 Kernprincipe

> Een identifiertype is geen class meer, maar een rij in een typetabel. Alle gedrag van een type (patroon, URI-afleiding, korte notatie, presentatie, linked-data-relatie, sorteervolgorde) is data in die rij. Nieuw type toevoegen = beheerder voegt een rij toe; er komt geen programmeur aan te pas.

Het systeem bestaat uit precies twee opslagonderdelen:

1. **Typetabel**: per identifiertype de definitie, met ten minste: sleutel (unieke korte naam), label, invoerpatroon, regels om van waarde naar URI te komen, template voor de korte notatie, de linked-data-relatie die gebruikt moet worden, en een actief/volgorde-indicatie voor de interface.
2. **Waardetabel**: per punt nul of meer rijen van de vorm "punt × type × waarde", met daarnaast een genormaliseerde vorm van de waarde voor vergelijken, sorteren en uniek houden. Eén identifier is dus altijd precies één rij; type-scheiding zit in de relatie naar de typetabel, nooit in het waardeformat zelf.

### 2.2 Waarom dit de problemen oplost

- **Uniform lezen**: "alle identifiers van dit punt" is één vraag over één tabel, dezelfde voor elk type. De huidige splitsing over vier kolommen en één blob verdwijnt.
- **Uniform selecteren**: "alles met een Livius" is één filter op de type-sleutel, identiek voor elk type, en met een goede index ook snel. Filteren op waarden binnen een type komt er gratis bij.
- **Nieuwe types zonder code**: RIB of Trismegistos toevoegen is een rij in de typetabel plus eventueel een labeltekst. De invoerinterface, validatie, presentatie, export en filtering kennen het nieuwe type automatisch, omdat ze allemaal tegen de typetabel aan werken.
- **Gebruikersvriendelijke invoer** (zie 2.3) en **beheer via een gewoon beheerscherm** (zie 2.5).
- **Consistentie afgedwongen door structuur**: omdat de koppeling punt×type×waarde uniek is, kunnen dubbele identifiers per type niet ontstaan, en kunnen waarden niet meer in verschillende formaten in dezelfde kolom belanden, want er is geen kolom-per-type meer.

### 2.3 Invoer: twee wegen, één uitkomst

1. **Gestuurde invoer** (nieuw, voor de gewone gebruiker): een selectbox met de actieve types, daaronder één invoerveld dat zich meebeweegt met het gekozen type: een voorbeeldwaarde als placeholder, directe patroonvalidatie (zowel in de browser als op de server), en een live voorbeeldweergave van de korte notatie en de resulterende URI. De gebruiker voert alleen de kale waarde in.
2. **Plak-invoer** (behouden, voor de gevorderde gebruiker): het huidige vrije veld waarin tags of URI's geplakt worden, met automatische typeherkenning. Deze herkenning gebruikt voortaan de patronen uit de typetabel in plaats van de classes; het werkt dus ook voor nieuwe types.

Beide wegen schrijven dezelfde rijen, dus er is geen gegevenssplitsing tussen invoermodes.

### 2.4 Presentatie en linked data

- De weergave van een identifier (korte notatie als linktekst, URI als linkdoel) wordt volledig afgeleid uit de typetabel; de volgorde van types in de objectweergave eveneens.
- De linked-data-export gebruikt per identifier de relatie die in de typetabel staat (meestal "identiek aan" voor plaats-hubs als Pleiades, "zie ook / exacte overeenkomst" voor citeerbare corpusnummers). De export bevat één generieke verwerking: loop over de identifiers van een punt, lees de relatie en de URI-afleiding uit de type-definitie. Geen per-type exportlogica.

### 2.5 Beheer

Beheerders krijgen een eenvoudig beheerscherm op de typetabel: type toevoegen of wijzigen, patroon en templates invullen, actief zetten, sorteren. Een ingebouwd "probeerveld" toont direct of een waarde valideert en hoe korte notatie en URI eruit zullen zien, zodat een nieuw type gecontroleerd kan worden zonder een punt te hoeven openen.

### 2.6 Houdbaarheid van het model

Het model moet twee categorieën uitzonderingen aankunnen zonder de genericiteit te breken:

- **Complexe URI-afleiding**: types waarbij de URI niet met één simpel sjabloon uit de waarde volgt (zoals Livius, met padwaarden en meerdere omzetregels). Oplossing: de typetabel kent naast het eenvoudige URI-sjabloon een optionele lijst omzetregels (paarjes van patroon en vervanging) die de afleiding beschrijven. Dat is data, geen code.
- **Niet-herkende URL's**: het huidige systeem bewaart ook losse externe URL's die bij geen type horen. Dat blijft mogelijk als een gereserveerd "overige" type, zodat bij migratie niets verloren gaat.

## 3. Migratie in vogelvlucht

1. **Typetabel vullen** met de huidige zeven types; de patronen en omzetregels worden één-op-één overgenomen uit de bestaande classes (niets nieuws bedenken, alleen verplaatsen van code naar data).
2. **Waarden overzetten** in een eenmalig script: de vier vaste kolommen worden rechtstreeks rijen; het plakveld wordt per fragment geclassificeerd met dezelfde patronen als nu, niet-herkende fragmenten worden "overige" rijen. Waarden die niet (meer) aan het patroon voldoen komen op een uitzonderingenlijst voor handmatige beoordeling; niets wordt stilzwijgend weggegooid.
3. **Omschakelen**: eerst de leeskant (presentatie, linked data, selectie) op de nieuwe tabellen, daarna de schrijfkant (beheer, invoer), daarna de oude kolommen en het blobveld droogleggen en als archief laten staan.
4. **Uitbreiden**: de missende identifiers (eerste golf: RIB, Trismegistos, EDH, OCRE/Nomisma, CIL) worden daarna puur als nieuwe rijen toegevoegd, inclusief hun patroon en korte notatie.

## 4. Randvoorwaarden en open punten

- **Autorisatie**: wie mag types beheersen? Voorstel: bestaande beheerdersrol, met de optie types "inactief" te zetten in plaats van te verwijderen.
- **Meerdere entiteitstypes**: identifiers hangen nu aan vindplaatsen; als dat later uitgebreid wordt naar andere entiteiten, is een extra "soort entiteit"-veld in de waardetabel nodig. De structuur blijft verder ongemoeid.
- **Patroon-beheer**: patronen zijn machtig; een fout patroon kan invoer blokkeren. Het probeerveld in het beheerscherm is de eerste vangrail; overweeg een extra controlestap voor patroonwijzigingen.
- **Caching**: de typetabel wordt vaak gelezen en verandert zelden; cache per verzoek of langer, met een vaste handeling "cache verversen" na beheerwijzigingen.
- **Herhaalbaarheid van de migratie**: het migratiescript moet herhaalbaar (idempotent) zijn, zodat het zonder risico meerdere keren gedraaid kan worden en productie-uitvoering laagdrempelig is.

## 5. Samenvatting

| | Nu | Na |
|---|---|---|
| Identifiertype | PHP-class | rij in typetabel |
| Opslag | 4 eigen kolommen + tekstblob | één uniforme waardetabel |
| Nieuw type | programmeur + release | beheerder + één rij |
| Invoer | vrij tag/URI-veld | selectbox + patroonveld, naast behouden plak-invoer |
| Selectie "alles met Livius" | per type verschillend | één uniform filter op type-sleutel |
| Korte notatie | in code per type | template in typetabel |
| Linked data | in code per type | generieke export via type-definities |

Het voorstel verandert dus niet wát vici.org met identifiers kan (al het bestaande blijft werken), maar hóe: van zeven gespecialiseerde implementaties naar één generiek, databestuurde mechanisme dat onbeperkt uitbreidbaar is zonder verdere bouw.
