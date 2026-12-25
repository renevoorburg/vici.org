var mapObj;

document.addEventListener('DOMContentLoaded', function () {

    let mapOptions = {
        defaultMap: "OSM",
        useMaps: ["AWMC", "OSM", "DARE", "ESRI"],
        extraMaps: {
            DARE: {
                name: 'Digital Atlas of the Roman Empire',
                url: "https://tiles.vici.org/imperium/{z}/{x}/{y}.png",
                attributions: '© <a href="http://dare.ht.lu.se/">Johan Åhlfeldt</a>',
                maxZoom: 11
            },
            ESRI: {
                name: 'Esri WorldImagery',
                url: "https://tiles.vici.org/world/{z}/{y}/{x}",
                attributions: 'Tiles &copy; Esri &mdash; Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community'
            }
        },
        model: "flat",
        light: true,
        tagFilter: window.tagFilter,
        identifierFilter: window.identifierFilter,
        searchFilter: window.searchFilter,
        fitToData: true,
        showFilter: false,
        filter: { visibility: "anyVisibility", era: "anyEra" },
        highlights: 6,
        lang: window.sessionLanguage,
        viciToken: window.viciToken,
        showUserGeolocation: false,
        panToUserGeolocation: false,
        showScale: "metric",
        highlightFunc: updateHighlightsBox,
        selectionFunc: updateSelectionBox,
        slideshowFunc: openSlideshow
    }

    if (window.viciBase) {
        mapOptions.baseUrl = window.viciBase;
    }
    mapObj = new ViciWidget('map', mapOptions);

});
