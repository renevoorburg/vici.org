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


    // Image tags: filter the gallery on one tag at a time
    const imageTags = document.getElementById('image-tags');
    const tagStatus = document.getElementById('image-tags-status');
    if (imageTags && tagStatus) {
        const bricks = document.querySelectorAll('#my-gallery > .img-brick');
        const pills = imageTags.querySelectorAll('button[data-tag-id]');

        function filterImages(pill) {
            let shown = 0;
            bricks.forEach(brick => {
                brick.hidden = pill !== null
                    && !(brick.dataset.tags || '').split(' ').includes(pill.dataset.tagId);
                shown += brick.hidden ? 0 : 1;
            });
            pills.forEach(other => other.setAttribute('aria-pressed', String(other === pill)));
            tagStatus.hidden = pill === null;
            if (pill) {
                const numbers = [shown, tagStatus.dataset.total];
                tagStatus.querySelector('span').textContent = tagStatus.dataset.text.replace(/%d/g, () => numbers.shift());
                // the pill for untagged photos has no tag page
                const link = tagStatus.querySelector('a');
                link.parentElement.hidden = !pill.dataset.tagUrl;
                link.href = pill.dataset.tagUrl || '';
                link.textContent = pill.dataset.tagLink || '';
            }
        }

        pills.forEach(pill => pill.addEventListener('click', () =>
            filterImages(pill.getAttribute('aria-pressed') === 'true' ? null : pill)));
        tagStatus.querySelector('button').addEventListener('click', () => {
            const active = imageTags.querySelector('button[aria-pressed="true"]');
            filterImages(null);
            active?.focus();
        });
        document.getElementById('image-tags-more')?.addEventListener('click', event => {
            const more = imageTags.querySelectorAll('li[data-more]');
            more.forEach(item => { item.hidden = false; });
            event.currentTarget.parentElement.remove();
            more[0].querySelector('button').focus();
        });
    }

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