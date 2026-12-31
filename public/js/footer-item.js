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


    // Many photos: show them per page. All of them stay in the page and only
    // get the class off-page, so the lightbox still goes through every photo
    // that the tag filter (hidden) leaves.
    const gallery = document.getElementById('my-gallery');
    const photoPager = document.getElementById('photo-pager');
    const PHOTO_HASH = /^#fotos-(\d+)$/;
    let filtered = false;

    const matchingPhotos = () => Array.from(gallery.querySelectorAll('.img-brick:not([hidden])'));

    function showPhotoPage(page, keepUrl = false) {
        if (!photoPager) return;
        const photos = matchingPhotos();
        const perPage = Number(gallery.dataset.perPage);
        const count = Math.max(1, Math.ceil(photos.length / perPage));
        page = Math.min(Math.max(1, page), count);
        photos.forEach((photo, i) => photo.classList.toggle('off-page', Math.floor(i / perPage) !== page - 1));

        const link = (number, text) => {
            const a = document.createElement('a');
            a.href = '#fotos-' + number;
            a.dataset.page = number;
            a.textContent = text;
            return a;
        };
        const items = [];
        if (page > 1) items.push(link(page - 1, '\u2039 ' + photoPager.dataset.previous));
        let previous = 0;
        for (let number = 1; number <= count; number++) {
            if (number !== 1 && number !== count && Math.abs(number - page) > 2) continue;
            if (number > previous + 1) {
                const gap = document.createElement('span');
                gap.className = 'pager-gap';
                gap.textContent = '\u2026';
                items.push(gap);
            }
            const item = link(number, number);
            if (number === page) item.setAttribute('aria-current', 'page');
            items.push(item);
            previous = number;
        }
        if (page < count) items.push(link(page + 1, photoPager.dataset.next + ' \u203a'));
        photoPager.replaceChildren(...items);
        photoPager.hidden = count === 1;

        // the first page has no hash, and a page of filtered photos has none
        // either: it would lead to other photos
        if (!keepUrl) {
            const hash = page > 1 && !filtered ? '#fotos-' + page : '';
            history.replaceState(history.state, '', location.pathname + location.search + hash);
        }
    }
    const pageFromUrl = () => showPhotoPage(Number(location.hash.match(PHOTO_HASH)?.[1] || 1), true);

    if (photoPager) {
        pageFromUrl();
        window.addEventListener('hashchange', pageFromUrl);
        photoPager.addEventListener('click', event => {
            const link = event.target.closest('a');
            if (!link || event.metaKey || event.ctrlKey || event.shiftKey) return;
            event.preventDefault();
            showPhotoPage(Number(link.dataset.page));
            gallery.parentElement.scrollIntoView();
            photoPager.querySelector('[aria-current]')?.focus({preventScroll: true});
        });
        // after the lightbox, continue at the photo that was last in view
        gallery.addEventListener('lightboxclose', event => {
            const photo = event.target.closest('.img-brick');
            if (photo.classList.contains('off-page')) {
                showPhotoPage(Math.floor(matchingPhotos().indexOf(photo) / Number(gallery.dataset.perPage)) + 1);
                photo.scrollIntoView({block: 'center'});
            }
        });
    }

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
            filtered = pill !== null;
            showPhotoPage(1);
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