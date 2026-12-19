function ViciWidget(element, options) {

    // flat collections at or below this size keep every marker at full
    // size; larger collections fall back to zoom-scaled icons.
    // Overridable per widget via options.flatLargeIconsLimit
    const FLAT_LARGE_ICONS_LIMIT = (options.flatLargeIconsLimit > 0)
        ? options.flatLargeIconsLimit : 150;

    // Globale variabele voor laatst bekende locatie
    let lastLocation = null;
    function updateLastLocation(position) {
        lastLocation = {
            longitude: position.coords.longitude,
            latitude: position.coords.latitude
        };
    }

    function getSnappedView() {
        let extent = map.getView().calculateExtent();
        let zoomlevel = map.getView().getZoom();
        let grid = getGridSize(zoomlevel);
        let rawSW = ol.proj.toLonLat([extent[0], extent[1]]);
        let rawNE = ol.proj.toLonLat([extent[2], extent[3]]);
        return {
            bounds: snap(rawSW[1], grid) + "," + snap(rawSW[0], grid) + "," + snapCeil(rawNE[1], grid) + "," + snapCeil(rawNE[0], grid),
            zoom: snapZoom(zoomlevel)
        };
    }

    function getGridSize(zoom) {
        if (zoom >= 13) return 0.125;
        if (zoom >= 10) return 0.25;
        if (zoom >= 7)  return 0.5;
        return 1.0;
    }

    function snap(val, step) {
        return Math.floor(val / step) * step;
    }
    function snapCeil(val, step) {
        return Math.ceil(val / step) * step;
    }

    function snapZoom(zoom) {
        return Math.floor(zoom + 0.5);
    }

    // escapes API-supplied text that is inserted into innerHTML below
    function esc(s) {
        return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    // use the element as an anchor but don't override absolute positioning:
    const elementStyle = document.getElementById(element).style;
    if (elementStyle.position !== "absolute") {
        elementStyle.position = "relative";
    }

    let baseUrl = (options.baseUrl) ? options.baseUrl : "https://vici.org";

    let lang =  (options.lang) ? options.lang : (navigator.language || navigator.userLanguage).substring(0, 2) ;
    if (["de", "en", "fr", "nl"].indexOf(lang) < 0) lang = "en";
    let txt = {
        de: {
            selection: "Selektion",
            more: "weiter",
            show: "anzeigen",
            Featured: "Schaukasten",
            Adjust_view: "Ansicht &auml;ndern",
            touristic_vs_archeological: "Touristische oder arch&auml;ologische Orte",
            museums_etc: "Museen und andere zeitgen&ouml;ssische Orte",
            museums_and_archeological: "Sowohl zeitgen&ouml;ssische als arch&auml;ologische Orte",
            roman_only: "Nur arch&auml;ologische Orte",
            visibility_of_sites: "Nur sichtbare oder alle Objekte zeigen",
            visible_sites: "Nur sichtbare Objekte",
            visible_and_invisible: "Alle Objekte zeigen",
            Map_background: "Hintergrund",
            satellite: "Satellitbild",
            satellite_labels: "Satellitebild mit Labels",
            pelagios: "Digital Atlas of the Roman Empire",
            osm_contribs: "OpenStreetMap-Mitwirkende",
            Look_around: "Hier umsehen"
        },
        en: {
            selection: "Selection",
            more: "more",
            show: "show",
            Featured: "Featured",
            Adjust_view: 'View settings',
            touristic_vs_archeological: 'Show tourist or archaeological places',
            museums_etc: 'Museums and other contemporary places',
            museums_and_archeological: 'Both contemporary and archaeological places',
            roman_only: 'Archaeological only',
            visibility_of_sites: 'Visibility of places to display',
            visible_sites: 'Visible places',
            visible_and_invisible: 'Both visible and invisible places',
            Map_background: 'Map background',
            satellite: 'Satellite',
            satellite_labels: 'Satellite with labels',
            pelagios: 'Digital Atlas of the Roman Empire',
            osm_contribs: 'OpenStreetMap contributors',
            Look_around: 'Look around'
        },
        fr: {
            selection: 'Sélection',
            more: 'plus',
            show: 'exposer',
            Featured: 'Pr&eacute;sent&eacute;',
            Adjust_view: 'Paramètres d\’affichage',
            touristic_vs_archeological: 'Afficher les lieux touristiques ou archéologiques',
            museums_etc: 'Musées et autres lieux contemporains',
            museums_and_archeological: 'Lieux contemporains et archéologiques',
            roman_only: 'Uniquement archéologique',
            visibility_of_sites: 'Visibilité des lieux à afficher',
            visible_sites: 'Lieux visibles',
            visible_and_invisible: 'Lieux visibles et invisibles',
            Map_background: 'Fond de carte',
            satellite: 'Satellite',
            satellite_labels: 'Satellite avec labels',
            pelagios: 'Digital Atlas of the Roman Empire',
            osm_contribs: 'les contributeurs d’OpenStreetMap',
            Look_around: 'Explorer ici'
        },
        nl: {
            selection: 'Geselecteerd',
            more: 'meer',
            show: 'toon',
            Featured: 'Uitgelicht',
            Adjust_view: 'Wat te tonen',
            touristic_vs_archeological: 'Toeristisch of archeologisch',
            museums_etc: 'Musea en andere hedendaagse plaatsen',
            museums_and_archeological: 'Hedendaagse &eacute;n archeologische plaatsen',
            roman_only: 'Enkel archeologische plaatsen',
            visibility_of_sites: 'Zichtbaarheid',
            visible_sites: 'Enkel zichtbare plaatsen of objecten',
            visible_and_invisible: 'Zichtbare en niet-zichtbare objecten',
            Map_background: 'Achtergrondkaart',
            satellite: 'Satelliet',
            satellite_labels: 'Satelliet met hedendaagse aanduidingen',
            pelagios: 'Digital Atlas of the Roman Empire',
            osm_contribs: 'OpenStreetMap-auteurs',
            Look_around: 'Kijk hier rond'
        }
    }[lang];

    options.useMaps = (options.useMaps) ? options.useMaps : ["OSM", "AWMC"];
    options.setUrl = (options.setUrl === true) ? true : false; 
    options.hasGeolocationAPI = options.useGeolocation !== false
        && ('geolocation' in navigator) && (location.protocol === 'https:');
    options.showUserGeolocation = (options.showUserGeolocation === true && options.hasGeolocationAPI) ? true : false; 
    options.panToUserGeolocation = (options.panToUserGeolocation === true && options.hasGeolocationAPI) ? true : false;

    let session;
    if (sessionStorage.getItem('session')) {
        options.panToUserGeolocation = false;   
        session = JSON.parse(sessionStorage.getItem('session'));
        session.filter = { visibility: "anyVisibility", era: "anyEra", ...(session.filter || {}) };
        session.overlays = session.overlays || [];
    } else {
        session = {
            selectedMarkerId: null,
            zoomlevel: options.zoomlevel ? options.zoomlevel : 13,
            mapId: options.defaultMap ? options.defaultMap : options.useMaps[0],
            center: { lat: 41.895, lng: 12.485},
            filter: { visibility: "anyVisibility", era: "anyEra" },
            overlays: options.enableOverlays ? options.enableOverlays : [],
        };
    }
    if (options.center) {
        session.center.lat = options.center.lat;
        session.center.lng = options.center.lng;
    }
    if (options.focus) {
        session.selectedMarkerId = options.focus;
    }
    if (options.zoomlevel) {
        session.zoomlevel = options.zoomlevel;
    }
    if (options.filter) {
        session.filter = options.filter;
    }

    if (options.setUrl) {
        let parts = decodeURIComponent(self.document.location.hash).substring(1).split("/");
        if (parts.length > 1) {
            options.panToUserGeolocation = false;
            let center = parts[1].split(",");
            session.zoomlevel = Number(parts[0]);
            session.center.lat = Number(center[0]);
            session.center.lng  = Number(center[1]);
            if (parts.length === 3) {
                session.selectedMarkerId = Number(parts[2]);
            }
        }
    }

    // mapState bundles parameters related to the state of the map that should not be stored in session storage:
    let mapState = {
        initialized : false,
        lastViewKey : null,
        lang: (function(){
            let lang =  (options.lang) ? options.lang : (navigator.language || navigator.userLanguage || 'en').substring(0, 2);
            if (['de', 'en', 'fr', 'nl'].indexOf(lang) < 0) {
                lang = 'en';
            }
            return lang;
        }()),
        langReq: '',
        numHighlights : (function(){
            if (typeof options.highlightFunc === 'function') {
                return options.highlights;
            }
            if (document.getElementById(element).clientWidth < 800) {
                return 0;
            }
            let available = Math.floor((document.getElementById(element).clientHeight - 234) / 175);
            let requested = (options.highlights) ? options.highlights : 0;
            return (requested < available) ? requested : available;
        }()),
        perspectiveParam : (function() {
            if (options.perspective) {
                return "&perspective=" + options.perspective;
            }
            return '';
        })(),
        modelParam : (function() {
            if (options.model && (options.model === "flat")) {
                return "&flat"
            } else {
                return "";
            }
        })(),
        tagParam : (options.tagFilter) ? '&tag=' + parseInt(options.tagFilter) : '',
        identifierParam : (options.identifierFilter) ? '&identifier=' + encodeURIComponent(options.identifierFilter) : '',
        requireParam : (options.focus) ? '&require=' + options.focus : '',
        alwaysLargeIcons : (options.alwaysLargeIcons === true)
    };
    mapState.langReq = (mapState.lang === (navigator.language || navigator.userLanguage || '').substring(0, 2)) ? '' : '&lang='+mapState.lang;


    //
    let defaultMaps = {
        OSM: {
            name: 'OpenStreetMap',
            url: "https://tiles.vici.org/osm/{z}/{x}/{y}.png",
            attributions: '© <a href="https://www.openstreetmap.org/copyright">' + txt["osm_contribs"] + '</a> CC BY-SA'
        },
        AWMC: {
            name: 'Ancient World Mapping Center',
            url: "https://tiles.vici.org/awmc/{z}/{x}/{y}.png",
            attributions: '© <a href="http://awmc.unc.edu/">Ancient World Mapping Center</a> CC BY 4.0',
            maxZoom: 13
        }
    };

    let mapLayers = [];

    options.useMaps.forEach(function(mapId){
        let mapData = (options.extraMaps && options.extraMaps[mapId]) ? options.extraMaps[mapId] : defaultMaps[mapId];
        mapLayers.push(new ol.layer.Tile({
            id: mapId,
            maxZoom: mapData.maxZoom ?  mapData.maxZoom : 18,
            name: mapData.name,
            source: new ol.source.XYZ({
                url: mapData.url,
                attributions: mapData.attributions
            })
        }));
    });

    let overlays = [];
    if (options.extraOverlays) {
        for (var property in options.extraOverlays) {
            if (options.extraOverlays.hasOwnProperty(property)) {
                overlays.push(new ol.layer.Tile({
                    id: property,
                    name: options.extraOverlays[property].name,
                    opacity: (options.extraOverlays[property].opacity) ? options.extraOverlays[property].opacity : 1.0,
                    source: new ol.source.XYZ({
                        url: options.extraOverlays[property].url,
                        attributions: options.extraOverlays[property].attributions
                    })
                }));
            }
        }
    }

    const view = new ol.View({
        center: ol.proj.fromLonLat([session.center.lng, session.center.lat]),
        zoom: session.zoomlevel,
        enableRotation: false,
        maxZoom: 18
    })

    let map = new ol.Map({
        layers: mapLayers,
        overlays: overlays,
        target: element,
        controls: (function(){
            let control = ol.control.defaults({
                attributionOptions: {
                    collapsible: false
                }
            });


            if (options.showScale) {
                let scaleLineControl = new ol.control.ScaleLine();
                control.extend([scaleLineControl]);
                scaleLineControl.setUnits(options.showScale);
            }
            return control;
        })(),
        view: view
    });

    // FocusLocationControl alleen definieren als geolocatie beschikbaar is
    let FocusLocationControl = null;
    if (options.showUserGeolocation) {
        FocusLocationControl = class extends ol.control.Control {
            constructor(opt_options) {
                const options = opt_options || {};

                const button = document.createElement('button');
                button.innerHTML = '◎';

                const element = document.createElement('div');
                element.className = 'focus-location ol-unselectable ol-control';
                element.appendChild(button);

                super({
                    element: element,
                    target: options.target,
                });

                button.addEventListener('click', this.handleFocusLocation.bind(this), false);
            }

            handleFocusLocation() {
                // Eerst pannen naar de laatst bekende locatie (indien beschikbaar)
                if (lastLocation) {
                    this.getMap().getView().animate({
                        center: ol.proj.fromLonLat([lastLocation.longitude, lastLocation.latitude]),
                        duration: 500
                    });
                }
                // Vraag daarna de actuele positie op
                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        updateLastLocation(position);
                        // Pannen naar de nieuwe locatie (optioneel, als je altijd wilt updaten)
                        this.getMap().getView().animate({
                            center: ol.proj.fromLonLat([lastLocation.longitude, lastLocation.latitude]),
                            duration: 500
                        });
                    },
                    (error) => {
                        // Geen foutmelding tonen
                    },
                    {
                        enableHighAccuracy: false,
                        timeout: 3000,
                        maximumAge: 0
                    }
                );
            }
        }
    }

    // FocusLocationControl pas toevoegen na succesvolle geolocatie
    let focusLocationControlInstance = null;
    if (options.showUserGeolocation && FocusLocationControl) {
        focusLocationControlInstance = new FocusLocationControl();
        navigator.geolocation.getCurrentPosition(function(position) {
            map.addControl(focusLocationControlInstance);
            updateLastLocation(position);
        });
    }

    // Slideshow button: only rendered when the page supplies slideshowFunc,
    // and only visible while at least one marker in view has photos.
    let slideshowControlEl = null;
    if (typeof options.slideshowFunc === 'function') {
        const slideshowButton = document.createElement('button');
        slideshowButton.type = 'button';
        slideshowButton.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>';
        slideshowButton.appendChild(document.createTextNode(txt["Look_around"]));
        slideshowButton.title = txt["Look_around"];
        slideshowButton.setAttribute('aria-label', txt["Look_around"]);
        slideshowButton.addEventListener('click', function() {
            const snappedView = getSnappedView();
            // the snapped bounds round outward up to 1° (cache-friendly grid
            // for marker requests); "Look around" should show strictly what
            // is on the visible map, so it uses the exact viewport extent
            const extent = map.getView().calculateExtent();
            const rawSW = ol.proj.toLonLat([extent[0], extent[1]]);
            const rawNE = ol.proj.toLonLat([extent[2], extent[3]]);
            const exactBounds = rawSW[1] + "," + rawSW[0] + "," + rawNE[1] + "," + rawNE[0];
            options.slideshowFunc(exactBounds, snappedView.zoom, session.filter, mapState.lang);
        }, false);

        slideshowControlEl = document.createElement('div');
        slideshowControlEl.className = 'slideshow-control ol-unselectable ol-control';
        slideshowControlEl.style.display = 'none';
        slideshowControlEl.appendChild(slideshowButton);
        map.addControl(new ol.control.Control({element: slideshowControlEl}));
    }

    function updateSlideshowVisibility() {
        if (!slideshowControlEl) {
            return;
        }
        const extent = map.getView().calculateExtent();
        let hasPhotos = false;
        vectorSourceMarkers.forEachFeature(function(marker) {
            if (!hasPhotos && marker.vici.display !== false && marker.vici.photos > 0
                    && ol.extent.containsCoordinate(extent, marker.getGeometry().getCoordinates())) {
                hasPhotos = true;
            }
        });
        slideshowControlEl.style.display = hasPhotos ? '' : 'none';
    }

    // see https://openlayers.org/en/latest/examples/geolocation.html
    let geotracking = null;
    if (options.showUserGeolocation) {
        const geolocation = new ol.Geolocation({
            // enableHighAccuracy must be set to true to have the heading value.
            trackingOptions: {
                enableHighAccuracy: true,
            },
            tracking: true,
            projection: view.getProjection()
        });

        const accuracyFeature = new ol.Feature();
        geolocation.on('change:accuracyGeometry', function () {
            accuracyFeature.setGeometry(geolocation.getAccuracyGeometry());
        });

        const positionFeature = new ol.Feature();
        positionFeature.setStyle(
            new ol.style.Style({
                image: new ol.style.Circle({
                    radius: 6,
                    fill: new ol.style.Fill({
                        color: '#3399CC',
                    }),
                    stroke: new ol.style.Stroke({
                        color: '#fff',
                        width: 2,
                    }),
                }),
            })
        );

        geolocation.on('change:position', function () {
            const coordinates = geolocation.getPosition();
            positionFeature.setGeometry(coordinates ? new ol.geom.Point(coordinates) : null);
        });

        geotracking = new ol.layer.Vector({
            source: new ol.source.Vector({
                features: [accuracyFeature, positionFeature],
            }),
        });
    }
    // end: see https://openlayers.org/en/latest/examples/geolocation.html


        // show selected map & check zoomlevel:
    if (options.useMaps.indexOf(session.mapId) < 0 ) {
        session.mapId = options.useMaps[0];
    }
    mapLayers.forEach(function(mapLayer){
        let selected = (session.mapId === mapLayer.get('id'));
        mapLayer.setVisible(selected);

        // correct zoomlevel in zoomed in too much:
        if (selected && mapLayer.get('maxZoom') < session.zoomlevel) {
            map.getView().setZoom(mapLayer.get('maxZoom'));
            session.zoomlevel = mapLayer.get('maxZoom');
            storeSession();
        }
    });

    // show enabled overlays:
    function setOverlayVisibility() {
        overlays.forEach(function(overlay){
            overlay.setVisible(session.overlays.indexOf(overlay.get('id')) > -1);
            overlay.changed();
        });
    }
    setOverlayVisibility();

    function buildLineStyles(opacity) {
        let styles = [];
        [['aqueduct','#0cd3f7',3],['canal','#1111FF',3],['road','#FF0000',3],['wall','#C4A548',3],['other','#f8f525',2]].forEach(function(def) {
            let kind = def[0], hex = def[1], width = def[2];
            styles[kind] = new ol.style.Style({
                stroke: new ol.style.Stroke({
                    color: 'rgba(' + parseInt(hex.substr(1,2),16) + ',' + parseInt(hex.substr(3,2),16) + ',' + parseInt(hex.substr(5,2),16) + ',' + opacity + ')',
                    width: width
                })
            });
        });
        styles['invisible'] = new ol.style.Style({
            stroke: new ol.style.Stroke({
                color: 'rgba(255,255,255,0)',
                width: 0
            })
        });
        return styles;
    }
    let lineStyles = buildLineStyles(1);
    let lineStylesDim = buildLineStyles(0.45);

    // opacity is a multiplier; uncertain icons were already faint (0.6)
    function buildMarkerIcons(opacity) {
        let icons = [];
        for (let i = 1; i < 26; i++) {
            icons[i] = {
                normal: new ol.style.Icon({
                    crossOrigin: 'anonymous',
                    src: baseUrl + '/images/markers_selection.png',
                    offset: [i*32 - 32, 0],
                    size: [32, 37],
                    anchor: [16, 36],
                    anchorXUnits: 'pixels',
                    anchorYUnits: 'pixels',
                    opacity: opacity
                }),
                uncertain: new ol.style.Icon({
                    crossOrigin: 'anonymous',
                    src: baseUrl + '/images/markers_selection.png',
                    offset: [i*32 - 32, 0],
                    size: [32, 37],
                    anchor: [16, 36],
                    anchorXUnits: 'pixels',
                    anchorYUnits: 'pixels',
                    opacity: opacity * 0.6
                }),
                selected: new ol.style.Icon({
                    crossOrigin: 'anonymous',
                    src: baseUrl + '/images/markers_selection.png',
                    offset: [i*32 - 32, 37],
                    size: [32, 37],
                    anchor: [16, 36],
                    anchorXUnits: 'pixels',
                    anchorYUnits: 'pixels',
                }),
                small: new ol.style.Icon({
                    crossOrigin: 'anonymous',
                    src: baseUrl + '/images/markers_minimal.png',
                    offset: [i*12 - 12, 0],
                    size: [12, 12],
                    opacity: opacity
                })
            }
        }
        return icons;
    }
    let markerIcons = buildMarkerIcons(1);
    // dimmed set for options.dimOthers (site detail page: only the
    // focus marker stays full-strength)
    let markerIconsDim = buildMarkerIcons(0.45);

    let vectorSourceLines = new ol.source.Vector();
    let vectorSourceMarkers = new ol.source.Vector();

    let vectorLayerLines = new ol.layer.Vector({
        source: vectorSourceLines
    });
    let vectorLayerMarkers = new ol.layer.Vector({
        source: vectorSourceMarkers
    });

    map.addLayer(vectorLayerLines);
    map.addLayer(vectorLayerMarkers);
    if (options.showUserGeolocation && geotracking) {
        map.addLayer(geotracking);
    }

    // change mouse cursor when over marker or line
    map.on('pointermove', function(evt) {
        let pixel = map.getEventPixel(evt.originalEvent);
        let hit = map.hasFeatureAtPixel(pixel, { layerFilter: function(candidate) {
                return (candidate === vectorLayerMarkers || candidate === vectorLayerLines);
            }
        });
        document.getElementById(map.getTarget()).style.cursor = hit ? 'pointer' : '';
    });

    function selectIcon(marker, selected) {

        function isContemporary(kind) {
            return ((kind == 8) || (kind == 19))
        }

        marker.vici.display=false;

        // on detail pages all markers except the focus marker are dimmed:
        let icons = (options.dimOthers && marker.vici.id !== options.focus) ? markerIconsDim : markerIcons;

        // selected Icons are always shown:
        if (selected) {
            marker.vici.display=true;
            return  icons[marker.vici.kind].selected;
        }

        // match the filter settings:
        let visibilityMatch = (session.filter.visibility === "anyVisibility") || (marker.vici.visible);
        let eraMatch =  (session.filter.era === "anyEra") ||
            ((session.filter.era === "contemporaryEra") && (isContemporary(marker.vici.kind))) ||
            ((session.filter.era === "historicalEra") && (!isContemporary(marker.vici.kind)));

        if (visibilityMatch && eraMatch) {
            // return appropriate icon for zoomlevel (unless the page forces
            // full-size icons via the alwaysLargeIcons option):
            let zoomlevel = map.getView().getZoom();
            if (mapState.alwaysLargeIcons || zoomlevel >= marker.vici.zoomSmall) {
                marker.vici.display=true;
                if (mapState.alwaysLargeIcons || zoomlevel >= marker.vici.zoomNormal) {
                    if (marker.vici.identified) {
                        return icons[marker.vici.kind].normal;
                    } else {
                        return icons[marker.vici.kind].uncertain;
                    }
                } else {
                    return icons[marker.vici.kind].small
                }
            }

        }
    }

    function selectAndSetLineStyle(lineFeature) {
        let marker = vectorSourceMarkers.getFeatureById(lineFeature.vici.markerId);
        if(marker && marker.vici.display === false) {
            lineFeature.setStyle(lineStyles['invisible']);
        } else {
            // on detail pages lines of other markers are dimmed too:
            let styles = (options.dimOthers && lineFeature.vici.markerId !== options.focus) ? lineStylesDim : lineStyles;
            lineFeature.setStyle(styles[lineFeature.vici.kind]);
        }
    }

    let geojsonAbort = null;

    function updateDataLayer() {

        // the flat model serves the whole collection in one call, ignoring
        // bounds and zoom — after the first successful load every refetch
        // (including the one triggered by the fitToData view change, and
        // each later pan/zoom) would download the same payload again
        if (options.model === 'flat' && mapState.initialized) {
            return;
        }

        // identical snapped view as the last successful fetch → same
        // payload; skip the request (and its JSON parse) entirely
        let snappedView = getSnappedView();
        let viewKey = snappedView.bounds + '|' + snappedView.zoom;
        if (mapState.lastViewKey === viewKey) {
            return;
        }

        function setFeatures(d) {

            function getOLLineGeometry(geometries) {
                for (let i in geometries) {
                    let geometry = geometries[i];
                    if (geometry.type === "LineString") {
                        let inputLine = geometry.coordinates;
                        let projectedLine = [];

                        for (let k in inputLine) {
                            projectedLine.push(ol.proj.fromLonLat([inputLine[k][0], inputLine[k][1]]));
                        }
                        return new ol.geom.LineString(projectedLine);

                    } else if (geometry.type === "MultiLineString") {
                        let inputLine = geometry.coordinates;
                        let projectedLine = [];

                        for (let k in inputLine) {
                            let singleLine = [];
                            for (let l in inputLine[k]) {
                                singleLine.push(ol.proj.fromLonLat([inputLine[k][l][0], inputLine[k][l][1]]));
                            }
                            projectedLine.push(singleLine);
                        }
                        return new ol.geom.MultiLineString(projectedLine);
                    }
                }
            }

            //add markers:
            for (let i in d.features) {
                let feature = d.features[i];

                // process Points as markers - we asume a feature always has a Point:
                if (!vectorSourceMarkers.getFeatureById(feature.id)) {

                    let marker;

                    if (feature.geometry.type === "Point") {
                        marker = new ol.Feature({
                            geometry: new ol.geom.Point(ol.proj.fromLonLat([feature.geometry.coordinates[0], feature.geometry.coordinates[1]]))
                        });
                    } else if (feature.geometry.type === "GeometryCollection") {
                        for (let j in feature.geometry.geometries) {
                            if (feature.geometry.geometries[j].type === "Point") {
                                marker = new ol.Feature({
                                    geometry: new ol.geom.Point(ol.proj.fromLonLat([feature.geometry.geometries[j].coordinates[0], feature.geometry.geometries[j].coordinates[1]]))
                                });
                                break;
                            }
                        }
                    }

                    if (marker) {
                        marker.setId(feature.id);
                        marker.vici = {
                            id: feature.id,
                            title: feature.properties.title,
                            html: feature.properties.summary,
                            kind: feature.properties.kind,
                            url: feature.properties.url, // TODO: check if this is always correct: [x] local [ ] production [ ] perspective 
                            picture: feature.properties.img,
                            zIndex: feature.properties.zindex,
                            identified: feature.properties.identified,
                            visible: (feature.properties.isvisible === 1),
                            zoomSmall: parseInt(feature.properties.zoomsmall),
                            zoomNormal: parseInt(feature.properties.zoomnormal),
                            photos: feature.properties.photos || 0
                        };

                        let isSelected = (feature.id === session.selectedMarkerId);

                        marker.setStyle(new ol.style.Style({
                            zIndex: isSelected ? marker.vici.zIndex + 15 : marker.vici.zIndex,
                            image: selectIcon(marker, (isSelected))
                        }));

                        vectorSourceMarkers.addFeature(marker);
                    }

                }

                // process lines:
                if (feature.geometry.type === "GeometryCollection") {

                    let lineGeometry;

                    if (!vectorSourceLines.getFeatureById(feature.id)) {
                        // new line:
                        let lineFeature = new ol.Feature({
                            geometry: getOLLineGeometry(feature.geometry.geometries)
                        });

                        lineFeature.vici = {
                            expire: feature.properties.line.expire,
                            markerId: feature.id,
                            kind: feature.properties.line.kind
                        };

                        lineFeature.setId(feature.id);
                        selectAndSetLineStyle(lineFeature);
                        vectorSourceLines.addFeature(lineFeature);

                    } else if (vectorSourceLines.getFeatureById(feature.id).vici.expire <= session.zoomlevel) {
                        // existing line, update geometry:
                        let lineFeature = vectorSourceLines.getFeatureById(feature.id);
                        lineFeature.setGeometry(getOLLineGeometry(feature.geometry.geometries));
                        lineFeature.vici.expire = feature.properties.line.expire;
                    }

                }


            }

            if (!mapState.initialized) {
                if (session.selectedMarkerId && !options.followFocus) {
                    updateInfobox(vectorSourceMarkers.getFeatureById(session.selectedMarkerId));
                }
                // fitToData: adapt the initial view so all loaded markers are
                // visible (theme pages use this with the flat model)
                if (options.fitToData) {
                    let extent = vectorSourceMarkers.getExtent();
                    if (extent && isFinite(extent[0])) {
                        map.getView().fit(extent, { padding: [40, 40, 40, 40], maxZoom: 12 });
                    }
                }
                mapState.initialized = true;
            }

            updateSlideshowVisibility();
        }

        // abort a still-pending request so slow/out-of-order responses on a
        // bad connection cannot overwrite newer marker state
        if (geojsonAbort) {
            geojsonAbort.abort();
        }
        geojsonAbort = new AbortController();

        fetch(baseUrl + "/geojson.php?bounds=" + snappedView.bounds + "&zoom=" + snappedView.zoom + mapState.modelParam + mapState.perspectiveParam + mapState.langReq + mapState.requireParam + mapState.tagParam + mapState.identifierParam, {
            headers: {
                'X-Vici-Token': options.viciToken
            },
            signal: geojsonAbort.signal
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('geojson.php returned ' + response.status);
            }
            return response.json();
        })
        .then(d => {
            setFeatures(d);
            mapState.lastViewKey = viewKey;
            // flat collections small enough stay readable with every
            // marker at full size; larger ones use zoom-scaled icons
            if (options.model === 'flat') {
                mapState.alwaysLargeIcons =
                    vectorSourceMarkers.getFeatures().length <= FLAT_LARGE_ICONS_LIMIT;
                redrawMarkers();
            }
        })
        .catch(err => {
            if (err && err.name === 'AbortError') {
                return; // superseded by a newer request
            }
            console.error('geojson fetch failed:', err);
        });
    }

    map.on('click', function(evt) {
        let foundFeature = null;
        map.forEachFeatureAtPixel(evt.pixel, function(feature, layer) {
            // Sla geotracking over, kies eerste vici-feature
            if (geotracking) {
                if (layer !== geotracking && feature && feature.vici) {
                    foundFeature = feature;
                    return true; // stop zoeken
                }
            } else {
                if (feature && feature.vici) {
                    foundFeature = feature;
                    return true; // stop zoeken
                }
            }
            return false;
        });

        if (foundFeature) {
            if (foundFeature.vici.markerId) {
                let marker = vectorSourceMarkers.getFeatureById(foundFeature.vici.markerId);
                updateInfobox(marker);
            } else {
                updateInfobox(foundFeature);
            }
        }
        getHighlights();
    });


    let moveendTimer;
    map.on("moveend", function() { 
        clearTimeout(moveendTimer);
        moveendTimer = setTimeout(() => {
            if (hasPrefbox()) {
                const viciform = document.getElementById('viciform');
                if (viciform) {
                    viciform.style.display = 'none';
                }
            }

            let zoomlevel = map.getView().getZoom();
            let extent = map.getView().calculateExtent();
            let center = ol.proj.toLonLat(map.getView().getCenter());

            session.center.lat = center[1];
            session.center.lng = center[0];

            if (session.selectedMarkerId && vectorSourceMarkers.getFeatureById(session.selectedMarkerId) && !options.followFocus) {
                if (! ol.extent.containsExtent(extent, vectorSourceMarkers.getFeatureById(session.selectedMarkerId).getGeometry().getExtent())) {
                    deselectMarker(vectorSourceMarkers.getFeatureById(session.selectedMarkerId));
                }
            }

            if (zoomlevel !== session.zoomlevel) {
                //we're zoomed in or out
                session.zoomlevel = zoomlevel;
                redrawMarkers();
            }
            updateDataLayer();
            getHighlights();
            updateSlideshowVisibility();
            storeSession();
        }, 500);
    });

    function redrawMarkers() {
        vectorSourceMarkers.forEachFeature(function(marker) {
            marker.setStyle(new ol.style.Style({
                zIndex: marker.vici.id === session.selectedMarkerId ? marker.vici.zIndex + 15 : marker.vici.zIndex,
                image: selectIcon(marker, marker.vici.id === session.selectedMarkerId)
            }));
        });

        // update visibility of line, based on marker visibility:
        vectorSourceLines.forEachFeature(function(lineFeature) {
            selectAndSetLineStyle(lineFeature);
        });
    }

    function deselectMarker(marker) {
        if (marker) {
            marker.setStyle(new ol.style.Style({
                zIndex: marker.vici.zIndex,
                image: selectIcon(marker, false)
            }));
        }
        session.selectedMarkerId = null;
        storeSession();
        
        if (typeof options.selectionFunc === 'function') {
            options.selectionFunc(null);
        }
        infobox.innerHTML = '';

        // update drawing of all lines to make sure connected line is hidden if required (not efficient...)
        vectorSourceLines.forEachFeature(function(lineFeature) {
            selectAndSetLineStyle(lineFeature);
        });
    }

    function selectMap(mapId) {
        mapLayers.forEach(function(mapLayer){
            let selected = (mapId === mapLayer.get('id'));
            mapLayer.setVisible(selected);

            if (selected && mapLayer.get('maxZoom') < session.zoomlevel) {
                map.getView().setZoom(mapLayer.get('maxZoom'));
                session.zoomlevel = mapLayer.get('maxZoom');
            }
        });
        session.mapId = mapId;
        storeSession();
    }

    function selectMarkerAndPan(id) {
        let marker = vectorSourceMarkers.getFeatureById(id);
        if (marker) {
            updateInfobox(marker);
            panTo(id);
        }
    }

    let highlightsAbort = null;

    function getHighlights() {
        // loads data to the highlightsArray for given bounds and zoom

        function showHighlights(d) {
            let highlights = d.features;

            if (typeof options.highlightFunc === 'function') {
                options.highlightFunc(highlights);
            } else {
                let highlightText='';
                if (highlights.length > 0) {

                    highlightText += '<div id="vici_high_close" style="float:right; width:18px; height:18px; margin-right:2px; margin-top:2px; cursor:pointer"><svg viewBox="0 0 18 18" width="18" height="18"><circle cx="9" cy="9" r="8.5" fill="rgba(0,0,0,0.5)"/><path d="M5.5 5.5l7 7M12.5 5.5l-7 7" stroke="#fff" stroke-width="1.6" stroke-linecap="round" fill="none"/></svg></div>';
                    highlightText += "<div style='font-size: 1.2em; font-weight:bold; margin-left:8px; padding-top:5px;'>"+txt["Featured"]+":</div>";

                    for (let i in highlights) {
                        let highlight = highlights[i];

                        highlightText += '<div style="padding:5px; min-height: 36px;" class="highclick" id="high_'+esc(highlight.properties.id)+'"><img src="data:image/gif;base64,R0lGODlhAQABAIAAAP//////zCH5BAEHAAAALAAAAAABAAEAAAICRAEAOw==" class="marker infomarker icon'+esc(highlight.properties.kind)+'" width="32" height="37"><div style="font-weight:bold">'+esc(highlight.properties.title)+'</div>';
                        if (highlight.properties.img) {
                            highlightText += '<div style="margin:2px 0px 0px 37px;position:relative;cursor: pointer"><img id="vici_high_image'+i+'" src="'+window.location.protocol+'//images.vici.org/crop/w220xh124'+esc(highlight.properties.img)+'" width="220" height="124" loading="lazy">';
                            highlightText += '<div style="position: absolute; bottom:3px; left:0px; width:220px; background-color: rgba(0, 60, 136, 0.7);">'+esc(highlight.properties.summary)+' [&nbsp;<a class="vici_box" href="#" id="vici_high_link'+i+'">'+txt["show"]+'</a>&nbsp;]</div>';
                            highlightText += '</div>';
                        } else {
                            highlightText += '<div style="margin-left:37px">'+esc(highlight.properties.summary)+' [&nbsp;<a class="vici_box" href="#" id="vici_high_link'+i+'">'+txt["show"]+'</a>&nbsp;]</div>';
                        }
                        highlightText += '</div>'
                    }
                }

                highlightsbox.innerHTML = highlightText;

                const closeButton = document.getElementById('vici_high_close');
                if (closeButton) {
                    closeButton.addEventListener('click', function(){
                        highlightsbox.innerHTML = '';
                    });
                }

                const highclickElements = document.querySelectorAll('.highclick');
                highclickElements.forEach(function(highclick) {
                    highclick.addEventListener('click', function(){
                        let string = this.id;
                        let id = string.substr(5, string.length-5);
                        selectMarkerAndPan(id)
                    });
                });
            }
     
        }

        if (mapState.numHighlights > 0) {
            let extent = map.getView().calculateExtent();
            let zoomlevel = map.getView().getZoom();

            // no snapping for highlights
            let SW = ol.proj.toLonLat([extent[0], extent[1]]);
            let NE = ol.proj.toLonLat([extent[2], extent[3]]);
            let bounds = SW[1] + "," + SW[0] + "," + NE[1] + "," + NE[0];

            let requrl = baseUrl + "/highlight.php?numeric" + mapState.perspectiveParam + "&bounds=" + bounds + "&zoom=" + zoomlevel + "&n=" + mapState.numHighlights + "&era=" + session.filter.era + "&visibility=" + session.filter.visibility + mapState.langReq + mapState.tagParam + mapState.identifierParam;
            
            if (session.selectedMarkerId && vectorSourceMarkers.getFeatureById(session.selectedMarkerId)) {
                let extent = ol.proj.toLonLat(vectorSourceMarkers.getFeatureById(session.selectedMarkerId).getGeometry().getExtent());
                let lat = extent[1];
                let lng = extent[0];

                requrl += "&focus=" + lat + "," + lng;
                requrl += "&exclude=" + session.selectedMarkerId;
            }

            if (highlightsAbort) {
                highlightsAbort.abort();
            }
            highlightsAbort = new AbortController();

            fetch(requrl, {
                headers: {
                    'X-Vici-Token': options.viciToken
                },
                signal: highlightsAbort.signal
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('highlight.php returned ' + response.status);
                }
                return response.json();
            })
            .then(showHighlights)
            .catch(err => {
                if (err && err.name === 'AbortError') {
                    return; // superseded by a newer request
                }
                console.error('highlight fetch failed:', err);
            });
        }
    }

    function storeSession() {
        sessionStorage.setItem('session', JSON.stringify(session));
        if (options.setUrl) {
            let url = '#' + session.zoomlevel + '/' + session.center.lat + ',' + session.center.lng;
            if (session.selectedMarkerId) {
                url += '/' + session.selectedMarkerId;
            }
            window.history.replaceState(null, 'Vici', url);
        }
    }




    ///////

    let vicistyle = "";
    vicistyle += "#" + element + " img {border:0} ";
    vicistyle += "#" + element + " #displaybox a:link {text-decoration:underline;color:#fff} ";
    vicistyle += "#" + element + " #displaybox a:visited {text-decoration:underline;color:#fff} ";
    vicistyle += "#" + element + " #displaybox a:hover{text-decoration:underline;color:#fff} ";
    vicistyle += "#" + element + " #displaybox a:active{text-decoration:underline;color:#fff} ";
    vicistyle += ".infomarker{float:left;vertical-align:text-top;margin-top:-2px;margin-right:5px;cursor:pointer} ";
    vicistyle += ".marker{width:32px;height:37px;display:inline-block} ";
    for (let i = 1; i < 26; i++) {
        vicistyle += ".icon"+i+"{background:url("+baseUrl+"/images/markers_selection.png) " + (32 - 32*i) + "px 0} ";
        vicistyle += ".iconS"+i+"{background:url("+baseUrl+"/images/markers_selection.png) " + (32 - 32*i) + "px -37px} ";
    }
    vicistyle += ".ol-rotate{top: 85px !important; left: .5em !important; right: auto !important} "; // reposition ol rotate button
    vicistyle += ".ol-scale-line{bottom: 2em !important;right: 5px !important; left: auto !important} "; 
    vicistyle += ".ol-attribution {background-color: rgba(255, 255, 255, 0.8) !important;} "; // make background visible
    vicistyle += ".ol-attribution ul {color: #333 !important; text-shadow: none !important;} "; // make text readable
    vicistyle += ".ol-attribution img {position: relative; top: 3px !important;} "; // lower the image by 3px
    vicistyle += ".ol-attribution {bottom: .5em !important; max-height: none !important;} "; // fix attribution position
    vicistyle += ".ol-attribution ul {max-width: 100% !important; overflow: visible !important; margin-bottom: 3px !important; margin-top: -3px !important;} "; // fix attribution text overflow and position
    vicistyle += ".ol-attribution li {display: inline-block !important; max-width: 100% !important;} "; // ensure attribution items are visible
    vicistyle += ".focus-location {top: 5em;left: .5em;}";
    vicistyle += ".slideshow-control {top: .5em; right: .5em; font-size: 12px; font-family: Helvetica; line-height: 120%;}";
    vicistyle += ".slideshow-control button {width: auto; height: auto; padding: 2px 8px; display: flex; align-items: center; gap: .4em; font-size: 1.2em; font-weight: bold; font-family: inherit; line-height: inherit; background-color: rgba(0,60,136,.7);}";

    let css = document.createElement("style");
    css.type = "text/css";
    if (css.styleSheet) {
        css.styleSheet.cssText = vicistyle;
    } else {
        css.appendChild(document.createTextNode(vicistyle));
    }
    document.getElementsByTagName('head')[0].appendChild(css);

    let displaybox = document.createElement('div');
    displaybox.style.position = 'absolute';
    displaybox.style.top = '6px';
    displaybox.style.right = '6px';
    displaybox.style.height = '0';
    displaybox.style.width = '270px';
    displaybox.style.color = '#fff';
    displaybox.style.fontFamily = 'Helvetica';
    displaybox.style.fontSize = '12px';
    displaybox.style.lineHeight = '120%';
    displaybox.style.zIndex = '1';
    displaybox.id = 'displaybox';

    document.getElementById(element).appendChild(displaybox);

    let infobox = document.createElement('div');
    infobox.style.width = '270px';
    infobox.style.backgroundColor = 'rgba(0, 60, 136, 0.7)';
    infobox.style.borderRadius = '2px';
    infobox.style.marginBottom = '1px';
    infobox.id = 'infobox';

    let highlightsbox = document.createElement('div');
    highlightsbox.style.width = '270px';
    highlightsbox.style.backgroundColor = 'rgba(0, 60, 136, 0.7)';
    highlightsbox.style.borderRadius = '2px';
    highlightsbox.id = 'highlightsbox';

    displaybox.appendChild(infobox);
    displaybox.appendChild(highlightsbox);


    // updates the display of selected marker
    function updateInfobox(feature) {
        // a previously selected marker is not always in the result set
        // (e.g. tag-filtered theme pages); nothing to show then
        if (!feature || !feature.vici) {
            return;
        }

        let markerData = feature.vici;
        let contents = '';

        if (mapState.initialized) {
            if ((feature.getId() === session.selectedMarkerId) && options.followFocus) {
                panTo(markerData.id);
                return;
            }
            if ((feature.getId() === session.selectedMarkerId) || options.followFocus) {
                window.location.href = markerData.url;
                return;
            }
        }
        if (session.selectedMarkerId && vectorSourceMarkers.getFeatureById(session.selectedMarkerId)) {
            let previouslySelectedMarker = vectorSourceMarkers.getFeatureById(session.selectedMarkerId);
            previouslySelectedMarker.setStyle(new ol.style.Style({
                zIndex: previouslySelectedMarker.vici.zIndex,
                image: selectIcon(previouslySelectedMarker, false)
            }));
        }

        session.selectedMarkerId = feature.getId();

        feature.setStyle(new ol.style.Style({
            zIndex: feature.getStyle().getZIndex() +15,
            image: selectIcon(feature, true)
        }));

        if(typeof options.selectionFunc === 'function') {
            options.selectionFunc(markerData);
        } else {
            contents += '<div id="vici_sel_close" style="float:right; width:18px; height:18px; margin-right:2px; margin-top:2px; cursor:pointer"><svg viewBox="0 0 18 18" width="18" height="18"><circle cx="9" cy="9" r="8.5" fill="rgba(0,0,0,0.5)"/><path d="M5.5 5.5l7 7M12.5 5.5l-7 7" stroke="#fff" stroke-width="1.6" stroke-linecap="round" fill="none"/></svg></div>';
            contents += "<div style='font-size: 1.2em; font-weight:bold; margin-left:8px; padding-top:5px;'>" + txt["selection"] + ":</div>";
            contents += '<div style="padding:5px; min-height: 36px;"><a href="'+esc(markerData.url)+'"><img src="data:image/gif;base64,R0lGODlhAQABAIAAAP//////zCH5BAEHAAAALAAAAAABAAEAAAICRAEAOw==" class="marker infomarker iconS'+esc(markerData.kind)+'" width="32" height="37"></a><div style="font-weight:bold">'+esc(markerData.title)+'</div>';
            if (markerData.picture) {
                contents+= '<div style="margin:2px 0 0 37px; position: relative"><a href="'+esc(markerData.url)+'"><img src="'+window.location.protocol+'//images.vici.org/crop/w220xh124'+esc(markerData.picture)+'" width="220" height="124" loading="lazy" style="border:0"></a>';
                contents+= '<div style="position: absolute; bottom:3px; left:0; width:220px; background-color: rgba(0, 60, 136, 0.7)">'+esc(markerData.html)+' [&nbsp;<a href="'+esc(markerData.url)+'">' + txt["more"] + '</a>&nbsp;]</div>';
                contents+= '</div>';
            } else {
                contents+= '<div style="margin-left:37px">'+esc(markerData.html)+' [&nbsp;<a href="'+esc(markerData.url)+'">' + txt["more"] + '</a>&nbsp;]</div>';
            }
            contents += '</div>';
    
            infobox.innerHTML = contents;
        }

        const closeButton = document.getElementById('vici_sel_close');
        if (closeButton) {
            closeButton.addEventListener('click', function(){
                deselectMarker(vectorSourceMarkers.getFeatureById(session.selectedMarkerId));
            });
        }

        storeSession();
    }

    function hasPrefbox() {
        return (options.showFilter || options.useMaps.length > 1 || overlays.length > 0)
    }

    // show the preference box:
    if (hasPrefbox()) {

        let html = '<div style="position:relative"><div id="vicihandle" style="width:100%; font-size: 1.2em;font-weight:bold; margin:4px 8px; cursor: pointer;padding-right:14px">&#9776; ' + txt["Adjust_view"] + '</div><div id="viciform" style="display:none; margin:4px 8px;">';

        let selectorHtml = '';
        if (options.showFilter) {
            selectorHtml = '<div style="margin-top:8px"><strong style="color:#fff">' + txt["touristic_vs_archeological"] + ':</strong></div><input type="radio" name="era" value="contemporaryEra" id="contemporaryEra"><label for="contemporaryEra"> ' + txt["museums_etc"] + '</label><br/><input type="radio" name="era" value="anyEra" id="anyEra"><label for="anyEra"> ' + txt["museums_and_archeological"] + '</label><br/><input type="radio" name="era" value="historicalEra" id="historicalEra"><label for="historicalEra"> ' + txt["roman_only"] + '</label><br/><div style="margin-top:8px"><strong style="color:#fff">' + txt["visibility_of_sites"] + ':</strong></div><input type="radio" name="visibility" value="onlyVisible" id="onlyVisible"><label for="onlyVisible"> ' + txt["visible_sites"] + '</label><br/><input type="radio" name="visibility" value="anyVisibility" id="anyVisibility"><label for="anyVisibility"> ' + txt["visible_and_invisible"] + '</label><br/>';
        }

        let mapsHtml = '';
        if (options.useMaps.length > 1) {
            mapsHtml = '<div style="margin-top:8px"><strong style="color:#fff">' + txt["Map_background"] + ':</strong></div>';
            options.useMaps.forEach(function (mapId) {
                let checked = (mapId === session.mapId) ? ' checked' : '';
                mapsHtml += '<input type="radio" name="map" value="' + mapId + '" id="' + mapId + '"' + checked + '><label for="' + mapId + '"> ' + mapLayers.find(function(layer){ return layer.get('id') === mapId }).get('name') + '</label><br/>'
            });
        }

        let overlaysHtml = '';
        if (overlays.length > 0) {
            overlaysHtml = '<div style="margin-top:8px"><strong style="color:#fff"> Overlays:</strong></div>';
            overlays.forEach(function (overlay) {
                let checked = (session.overlays.indexOf(overlay.get('id')) > -1) ? ' checked' : '';
                overlaysHtml += '<input type="checkbox" name="overlay" value="' + overlay.get('id') + '" id="' + overlay.get('id') + '"' + checked + '><label for="' + overlay.get('id') + '"> ' + overlay.get('name') + '</label><br/>'
            });
        }

        html += selectorHtml + mapsHtml + overlaysHtml + '</div></div>';

        // create html for the prefbox
        let prefbox = document.createElement('div');
        prefbox.style.position = 'absolute';
        prefbox.style.bottom = '0px';
        prefbox.style.left = '12px';
        prefbox.style.color = '#fff';
        prefbox.style.fontFamily = 'Helvetica';
        prefbox.style.fontSize = '12px';
        prefbox.style.lineHeight = '120%';
        prefbox.style.backgroundColor = 'rgba(0, 60, 136, 0.7)';
        prefbox.style.borderTopLeftRadius = '2px';
        prefbox.style.borderTopRightRadius = '2px';
        prefbox.style.zIndex = '1';

        prefbox.innerHTML = html;

        document.getElementById(element).appendChild(prefbox);

        if (options.showFilter) {
            document.getElementById(session.filter.visibility).checked = true;
            document.getElementById(session.filter.era).checked = true;
        }

        // attach eventlisteners:
        document.getElementById('vicihandle').addEventListener('click', function() {
            document.getElementById('viciform').style.display = document.getElementById('viciform').style.display === 'none' ? 'block' : 'none';
        });

        document.querySelectorAll("input[name=map]").forEach(function(radio) {
            radio.addEventListener('change', function() {
                selectMap(this.value);
            });
        });

        document.querySelectorAll("input[name=visibility]").forEach(function(radio) {
            radio.addEventListener('change', function() {
                session.filter.visibility = this.value;
                redrawMarkers();
                updateSlideshowVisibility();
                getHighlights();
                sessionStorage.setItem('session', JSON.stringify(session));
            });
        });

        document.querySelectorAll("input[name=era]").forEach(function(radio) {
            radio.addEventListener('change', function() {
                session.filter.era = this.value;
                redrawMarkers();
                updateSlideshowVisibility();
                getHighlights();
                sessionStorage.setItem('session', JSON.stringify(session));
            });
        });

        document.querySelectorAll("input[name=overlay]").forEach(function(checkbox) {
            checkbox.addEventListener('change', function() {
                let i = session.overlays.indexOf(this.id);
                if (i > -1) {
                    session.overlays.splice(i, 1);
                } else {
                    session.overlays.push(this.id);
                }
                setOverlayVisibility();
                sessionStorage.setItem('session', JSON.stringify(session));
            });
        });

    } // end show prefbox


    let panTo = function (markerid) {
        let marker = vectorSourceMarkers.getFeatureById(markerid);
        let zoomlevel = map.getView().getZoom();

        map.getView().animate({
            center: marker.getGeometry().getFirstCoordinate(),
            zoom: (marker.vici.zoomNormal > zoomlevel) ? marker.vici.zoomNormal : zoomlevel,
            duration: 1500
        });
    };

    if (options.panToUserGeolocation) {
        navigator.geolocation.getCurrentPosition((position) => {
            updateLastLocation(position);
            map.getView().animate({
                center: ol.proj.fromLonLat([lastLocation.longitude, lastLocation.latitude]),
                duration: 1500
            });
        });
    }

    // expose functions:
    return {
        panTo: panTo,
        selectMarkerAndPan: selectMarkerAndPan,
        deselectSelection: function() {
            deselectMarker(session.selectedMarkerId ? vectorSourceMarkers.getFeatureById(session.selectedMarkerId) : null);
        }
    }

}
