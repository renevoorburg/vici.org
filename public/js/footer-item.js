document.addEventListener('DOMContentLoaded', function () {
    
    // Language tabs
    const tabList = document.querySelectorAll('#langSelBox li');
    const articles = document.querySelectorAll('article[id^="txt_"]');
    const titleEl = document.getElementById('item-title');
    const summaryEl = document.getElementById('item-summary');

    function select(el) {
        el.classList.add('selected');
        el.classList.remove('disabled');
    }

    function disable(el) {
        el.classList.remove('selected');
        el.classList.add('disabled');
    }

    function selectTab(lang) {
        tabList.forEach(tab => {
            if(tab.id === 'xt_' + lang) {
                select(tab);
            } else {
                disable(tab);
            }
        });
        articles.forEach(article => {
            if(article.id === 'txt_' + lang) {
                select(article);
            } else {
                disable(article);
            }
        });

        const selectedTab = document.getElementById('xt_' + lang);
        if (selectedTab && selectedTab.hasAttribute('data-title')) {
            if (titleEl) {
                titleEl.textContent = selectedTab.dataset.title;
            }
            if (summaryEl) {
                const summary = (selectedTab.dataset.summary || '').trim();
                summaryEl.textContent = summary;
                summaryEl.hidden = summary === '';
            }
        }
    }

    tabList.forEach(tab => {
        tab.addEventListener('click', function (event) {
            if (event.target.closest('a')) return;
            selectTab(this.id.replace('xt_', ''));
        });
    });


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
        extraOverlays: {
            LIMESNL: {
                name: 'Limes NL',
                url: "https://tiles.vici.org/Limes/{z}/{x}/{y}.png",
                attributions: '© Olav Odé - CC BY',
                opacity: 0.8
            }
        },
        showFilter: true,
        highlights: 0,
        lang: window.sessionLanguage,
        viciToken: window.viciToken,
        center: { lat: window.lat, lng: window.lng },
        followFocus: true,
        focus: parseInt(window.siteId),
        dimOthers: true,
        zoomlevel: 15,
        showUserGeolocation: true,
        panToUserGeolocation: false,
        showScale: "metric"
    }

    if (window.viciBase) {
        mapOptions.baseUrl = window.viciBase;
    }
    mapObj = new ViciWidget('map', mapOptions);

    document.getElementById('myIcon')?.addEventListener('click', () => mapObj.panTo(window.siteId));


});