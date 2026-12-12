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

    // promo box: rotate the promoted theme pages; prev/next step
    // manually and restart the interval
    const promoBox = document.getElementById('promo-box');
    if (promoBox) {
        const slides = promoBox.querySelectorAll('.promo-slide');
        if (slides.length > 1) {
            let current = 0;
            let timer;
            const show = function (i) {
                slides[current].classList.remove('promo-active');
                current = (i + slides.length) % slides.length;
                slides[current].classList.add('promo-active');
            };
            const restart = function () {
                clearInterval(timer);
                timer = setInterval(function () { show(current + 1); }, 15000);
            };
            promoBox.querySelector('.promo-prev').addEventListener('click', function () {
                show(current - 1);
                restart();
            });
            promoBox.querySelector('.promo-next').addEventListener('click', function () {
                show(current + 1);
                restart();
            });
            restart();
        }
    }
});
