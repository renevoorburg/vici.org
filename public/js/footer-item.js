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

    // inline tag editing (confirmed users): the "✎ Edit" pill switches the
    // tag row into edit mode. The input is only a picker — typing shows
    // suggestions and choosing one turns it into a green pending pill; it
    // never stays in the field. × on an existing pill marks it red for
    // removal (clicking again unmarks), × on a green pill cancels the
    // addition. Nothing changes until Save (or Enter) posts the marked
    // removals and pending additions in one go. Escape cancels everything.
    (function () {
        const toggle = document.getElementById('tag-add-toggle');
        const form = document.getElementById('tag-add-form');
        if (!toggle || !form) return;
        const input = document.getElementById('tag-add-input');
        const box = document.getElementById('tag-add-suggestions');
        const submitBtn = form.querySelector('.tag-add-submit');
        const removeTitle = form.dataset.removeTitle || 'Remove tag';
        const addLi = document.querySelector('.pill-tag-add');
        const marked = new Set();   // existing tag ids pending removal
        const added = new Set();    // new labels pending addition
        let timer = null;

        // saving makes sense only once something is pending
        function updateSubmitVisibility() {
            submitBtn.hidden = marked.size === 0 && added.size === 0;
        }

        function makeX(onClick) {
            const x = document.createElement('button');
            x.type = 'button';
            x.className = 'tag-pill-remove';
            x.textContent = '×';
            x.title = removeTitle;
            x.addEventListener('click', onClick);
            return x;
        }

        function toggleMark(li) {
            const id = li.dataset.tagId;
            if (marked.has(id)) {
                marked.delete(id);
                li.classList.remove('tag-pill--marked');
            } else {
                marked.add(id);
                li.classList.add('tag-pill--marked');
            }
            updateSubmitVisibility();
        }

        // the pill carrying a label already linked to the site, if any
        function findLinkedPill(label) {
            const lower = label.toLowerCase();
            let found = null;
            document.querySelectorAll('.pill-tag[data-tag-id]').forEach(function (li) {
                const a = li.querySelector('a');
                if (a && a.textContent.trim().toLowerCase() === lower) {
                    found = li;
                }
            });
            return found;
        }

        // a picked suggestion becomes a green pending pill — it never
        // stays in the picker input. Re-picking a pill that is marked for
        // removal simply cancels that removal: the net change is zero and
        // the original pill turns plain blue again.
        function addPill(label) {
            label = label.trim();
            input.value = '';
            box.innerHTML = '';
            if (label === '') {
                return;
            }
            const existing = findLinkedPill(label);
            if (existing) {
                if (marked.has(existing.dataset.tagId)) {
                    toggleMark(existing);
                }
                input.focus();
                return;
            }
            if (added.has(label.toLowerCase())) {
                input.focus();
                return;
            }
            added.add(label.toLowerCase());
            const li = document.createElement('li');
            li.className = 'pill-tag pill-tag--new';
            li.appendChild(document.createTextNode(label));
            li.appendChild(makeX(function () {
                added.delete(label.toLowerCase());
                li.remove();
                updateSubmitVisibility();
                input.focus();
            }));
            addLi.parentNode.insertBefore(li, addLi);
            updateSubmitVisibility();
            input.focus();
        }

        function open() {
            toggle.hidden = true;
            toggle.setAttribute('aria-expanded', 'true');
            form.hidden = false;
            updateSubmitVisibility();
            input.focus();
            document.querySelectorAll('.pill-tag[data-tag-id]').forEach(function (li) {
                li.appendChild(makeX(function () { toggleMark(li); }));
            });
        }
        function close() {
            form.hidden = true;
            toggle.hidden = false;
            toggle.setAttribute('aria-expanded', 'false');
            box.innerHTML = '';
            input.value = '';
            marked.clear();
            added.clear();
            document.querySelectorAll('.pill-tag .tag-pill-remove').forEach(function (x) { x.remove(); });
            document.querySelectorAll('.pill-tag.tag-pill--marked').forEach(function (li) {
                li.classList.remove('tag-pill--marked');
            });
            document.querySelectorAll('.pill-tag--new').forEach(function (li) { li.remove(); });
        }
        function suggest() {
            const q = input.value.trim();
            if (q.length < 2) {
                box.innerHTML = '';
                return;
            }
            fetch('/api/tags?q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json' }
            }).then(function (r) { return r.json(); }).then(function (items) {
                if (input.value.trim() !== q) return;
                box.innerHTML = '';
                items.forEach(function (item) {
                    const row = document.createElement('div');
                    row.className = 'tag-suggestion';
                    row.setAttribute('role', 'option');
                    row.dataset.label = item.tl_label;
                    row.textContent = item.tl_label + ' (' + item.use_count + '×)'
                        + (item.tl_lang && item.tl_lang !== window.sessionLanguage ? ' · ' + item.tl_lang : '');
                    row.addEventListener('mousedown', function (e) {
                        // keep focus in the input so the blur handler does not
                        // clear the suggestions before the selection is applied
                        e.preventDefault();
                        addPill(item.tl_label);
                    });
                    box.appendChild(row);
                });
            }).catch(function () {});
        }

        toggle.addEventListener('click', open);
        form.addEventListener('submit', function () {
            // pending additions and marked removals travel as arrays
            added.forEach(function (label) {
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'add_tags[]';
                hiddenInput.value = label;
                form.appendChild(hiddenInput);
            });
            marked.forEach(function (id) {
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'remove_tags[]';
                hiddenInput.value = id;
                form.appendChild(hiddenInput);
            });
        });
        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(suggest, 300);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                close();
            } else if (e.key === 'Enter') {
                // the field is a picker, not a value — Enter selects the
                // first suggestion instead of submitting the form
                e.preventDefault();
                const first = box.querySelector('.tag-suggestion');
                if (first) addPill(first.dataset.label);
            }
        });
        input.addEventListener('blur', function () {
            setTimeout(function () { box.innerHTML = ''; }, 200);
        });
    })();

});