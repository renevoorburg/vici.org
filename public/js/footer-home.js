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
                attributions: 'Tiles © Esri &mdash; and the GIS User Community'
            }
        },
        extraOverlays: {
            LIMESNL: {
                name: 'Limes NL',
                url: "https://tiles.vici.org/Limes/{z}/{x}/{y}.png",
                attributions: '© Olav Odé - CC BY',
                opacity: 0.8
            }
        },

        viciToken: window.viciToken,
        showFilter: true,
        highlights: 6,
        lang: window.sessionLanguage,
        setUrl: true,
        showScale: "metric",
        showUserGeolocation: true,
        panToUserGeolocation: true,
        highlightFunc: updateHighlightsBox,
        selectionFunc: updateSelectionBox,
        slideshowFunc: openSlideshow
    }

    if (window.viciBase) {
        mapOptions.baseUrl = window.viciBase;
    }
    mapObj = new ViciWidget('map', mapOptions);
});
