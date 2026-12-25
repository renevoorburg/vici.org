(() => {
    'use strict';
    const $ = selector => document.querySelector(selector);
    const library = $('.library').dataset;
    const cards = [...document.querySelectorAll('.library-grid article')];
    const checks = cards.map(card => card.querySelector('input'));
    const all = $('#select-page');
    const preview = $('#preview');
    const confirm = $('#confirm-link');
    const review = $('#review');
    const instruction = $('#target-site').textContent;
    const suggestions = JSON.parse(library.suggestions);
    let anchor = null;
    let index = 0;
    let target = null;

    const selected = () => cards.filter((card, i) => checks[i].checked);
    const pending = () => selected().filter(card => !card.dataset.links.split(',').includes(String(target.id)));
    function update() {
        const count = selected().length;
        if (all) {
            all.checked = count === cards.length;
            all.indeterminate = count > 0 && !all.checked;
            $('#selection-count').textContent = count;
        }
        const added = target ? pending().length : count;
        review.disabled = !target || !added;
        review.querySelector('span').textContent = added ? `(${added})` : count ? library.same : '';
    }

    all?.addEventListener('change', () => {
        checks.forEach(box => box.checked = all.checked);
        anchor = null;
        update();
    });
    checks.forEach((box, i) => {
        box.addEventListener('click', event => {
            if (event.shiftKey && anchor !== null) {
                checks.slice(Math.min(i, anchor), Math.max(i, anchor) + 1).forEach(c => c.checked = box.checked);
            }
            anchor = i;
            update();
        });
        cards[i].querySelector('label').addEventListener('mousedown', e => {
            if (e.shiftKey) e.preventDefault();
        });
        cards[i].querySelector('button').addEventListener('click', () => {
            showPhoto(i);
            preview.showModal();
        });
    });

    const tags = $('#preview-tags');
    const tagForm = $('#tag-add-form');
    const tagStatus = $('#preview-tags [role=status]');
    const tagControls = $('#preview-tags .pill-tag-add');
    let tagRequest = 0;

    function showTags(items) {
        tags.querySelectorAll('[data-tag-id]').forEach(pill => pill.remove());
        for (const item of items) {
            const pill = document.createElement('li');
            pill.className = 'pill-tag';
            pill.dataset.tagId = item.ptl_tag;
            const link = document.createElement('a');
            link.className = 'tag-pill';
            link.href = item.page_url;
            link.textContent = item.label;
            link.target = '_blank';
            link.rel = 'noopener';
            pill.append(link);
            tagControls.before(pill);
        }
    }

    async function loadTags(id) {
        const seq = ++tagRequest;
        tagForm.action = '/api/image-tags?image=' + id;
        tagControls.hidden = true;
        tagStatus.textContent = '…';
        showTags([]);
        try {
            const response = await fetch(tagForm.action);
            if (!response.ok || response.redirected) throw new Error();
            const items = await response.json();
            if (seq !== tagRequest) return;
            showTags(items);
            tagControls.hidden = false;
            tagStatus.textContent = items.length ? '' : '—';
        } catch {
            if (seq === tagRequest) tagStatus.textContent = library.failed;
        }
    }

    function editingTags(editing) {
        $('#preview-prev').disabled = editing || index === 0;
        $('#preview-next').disabled = editing || index === cards.length - 1;
        $('#preview .close-dialog').disabled = editing;
        tagStatus.textContent = '';
    }
    $('#tag-add-toggle').addEventListener('click', () => editingTags(true));
    tagForm.addEventListener('reset', () => editingTags(false));
    tagForm.addEventListener('submit', async e => {
        e.preventDefault();
        if (tags.inert || tagForm.hidden) return;
        tags.inert = true;
        tagStatus.textContent = '…';
        try {
            const response = await fetch(tagForm.action, {method:'POST', body:new FormData(tagForm)});
            if (!response.ok || response.redirected) throw new Error();
            const items = await response.json();
            tagForm.reset();
            showTags(items);
            tagStatus.textContent = '✓';
        } catch {
            tagStatus.textContent = library.failed;
        } finally {
            tags.inert = false;
        }
    });
    preview.addEventListener('cancel', e => {
        if (!tagForm.hidden) {
            e.preventDefault();
            if (!tags.inert) tagForm.reset();
        }
    });

    function showDetail(card) {
        $('#preview-detail').replaceChildren(...[...card.querySelector('.library-detail').children].map(el => el.cloneNode(true)));
    }
    function unlink(site, ids) {
        const body = new URLSearchParams({csrf_token: library.csrf, action: 'unlink', site});
        for (const id of ids) body.set(`selected[${id}]`, '');
        return request({}, {method: 'POST', body});
    }
    $('#preview-detail').addEventListener('click', async e => {
        const button = e.target.closest('button[data-site]');
        if (!button) return;
        const {site, name} = button.dataset;
        const card = cards[index];
        if (!window.confirm(`${library.unlink}\n\n${card.querySelector('label span').textContent} → ${name} (#${site})`)) return;
        button.disabled = true;
        try {
            await unlink(site, [card.dataset.id]);
            const links = card.dataset.links.split(',').filter(id => id !== site);
            card.dataset.links = links.join(',');
            card.querySelector(`button[data-site="${site}"]`).parentNode.remove();
            const badge = card.querySelector('.library-linked');
            if (links.length) badge.textContent = `✓ ${links.length}`;
            else badge.remove();
            if (cards[index] === card) showDetail(card);
            update();
        } catch (error) {
            button.disabled = false;
            window.alert(error.message === library.changed ? library.changed : library.failed);
        }
    });

    function showPhoto(i) {
        if (!cards[i] || !tagForm.hidden) return;
        index = i;
        const card = cards[i];
        const img = $('.preview-frame img');
        img.src = 'https://images.vici.org/size/w1600' + card.dataset.path;
        img.alt = card.querySelector('img').alt;
        showDetail(card);
        $('#preview-check').checked = checks[i].checked;
        editingTags(false);
        loadTags(card.dataset.id);
        preview.scrollTop = 0;
    }
    $('#preview-check').onchange = e => {
        checks[index].checked = e.target.checked;
        anchor = index;
        update();
    };
    $('#preview-prev').onclick = () => showPhoto(index - 1);
    $('#preview-next').onclick = () => showPhoto(index + 1);
    preview.addEventListener('keydown', e => {
        if (!tagForm.hidden) return;
        if (e.key === 'ArrowLeft') showPhoto(index - 1);
        if (e.key === 'ArrowRight') showPhoto(index + 1);
    });
    document.querySelectorAll('.library .close-dialog').forEach(button => {
        button.onclick = () => button.closest('dialog').close();
    });

    const api = '/api/image-places';
    async function request(params, options = {}) {
        const response = await fetch(api + '?' + new URLSearchParams(params), options);
        if (!response.ok || response.redirected) {
            throw new Error(response.status === 409 ? library.changed : library.failed);
        }
        return response.json();
    }
    const markers = new ol.source.Vector({wrapX: false});
    const styles = new Map();
    const view = new ol.View({center: ol.proj.fromLonLat([18, 40]), zoom: 3, maxZoom: 19});
    const map = new ol.Map({
        target: 'place-map', view,
        layers: [
            new ol.layer.Tile({source: new ol.source.XYZ({
                url: 'https://tiles.vici.org/osm/{z}/{x}/{y}.png',
                attributions: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            })}),
            new ol.layer.Vector({source: markers, style: feature => {
                const site = feature.get('site');
                const active = target?.id === site.id;
                const key = `${site.kind}:${active}`;
                if (!styles.has(key)) {
                    styles.set(key, new ol.style.Style({
                        image: new ol.style.Icon({
                            src: '/images/markers_selection.png', size: [32,37],
                            offset: [(site.kind-1)*32, active ? 37 : 0],
                            anchor: [0.5,1], scale: active ? 1.1 : 0.78
                        }),
                        zIndex: active ? 1 : 0
                    }));
                }
                return styles.get(key);
            }})
        ]
    });
    new ResizeObserver(() => map.updateSize()).observe($('#place-map'));
    const center = site => ol.proj.fromLonLat([Number(site.lng), Number(site.lat)]);
    let focus = null;
    let nearby = [];
    function renderMarkers() {
        markers.clear();
        const sites = new Map(nearby.map(site => [site.id, site]));
        for (const site of [focus, target]) {
            if (site?.lat != null && site.lng != null) sites.set(site.id,site);
        }
        for (const site of sites.values()) {
            markers.addFeature(new ol.Feature({geometry: new ol.geom.Point(center(site)), site}));
        }
    }
    function locate(site) {
        if (site.lat == null || site.lng == null) return;
        focus = site;
        view.setCenter(center(site));
        view.setZoom(Number(site.kind) === 3 ? 14 : 16);
        renderMarkers();
    }
    function title(site) {
        return `${site.name} (#${site.id})`;
    }
    function placeLink(site) {
        const link = document.createElement('a');
        link.href = '/vici/' + site.id;
        link.className = 'vici-link';
        link.target = '_blank';
        link.rel = 'noopener';
        link.title = library.open;
        link.textContent = title(site) + ' ↗';
        return link;
    }
    function choose(site) {
        target = site;
        $('#target-site').replaceChildren(site ? placeLink(site) : instruction);
        renderMarkers();
        update();
    }
    function list(container, places, heading) {
        container.replaceChildren();
        if (heading) {
            const h = document.createElement('h3');
            h.textContent = heading;
            container.append(h);
        }
        for (const site of places) {
            const row = document.createElement('div');
            row.className = 'library-place';
            const sub = document.createElement('small');
            sub.textContent = [site.town, site.country, site.refs ? `× ${site.refs}` : ''].filter(Boolean).join(' · ');
            row.append(placeLink(site), sub);
            if (site.lat != null && site.lng != null) {
                const zoom = document.createElement('button');
                zoom.textContent = library.focus;
                zoom.onclick = () => { choose(null); locate(site); };
                row.append(zoom);
            }
            const pick = document.createElement('button');
            pick.textContent = library.choose;
            pick.onclick = () => { locate(site); choose(site); };
            row.append(pick);
            container.append(row);
        }
    }

    let boundsQuery = 0;
    map.on('moveend', async () => {
        const seq = ++boundsQuery;
        const note = $('#map-note');
        nearby = [];
        renderMarkers();
        if (view.getZoom() < 9) {
            note.textContent = library.zoom;
            return;
        }
        const bounds = ol.proj.transformExtent(view.calculateExtent(map.getSize()),'EPSG:3857','EPSG:4326');
        try {
            const sites = await request({bounds:bounds.join(',')});
            if (seq !== boundsQuery) return;
            note.textContent = sites.length > 300 ? library.zoom : '';
            nearby = sites.slice(0,300);
            renderMarkers();
        } catch (e) {
            if (seq === boundsQuery) note.textContent = library.failed;
        }
    });
    map.on('singleclick', event => {
        const hits = [];
        map.forEachFeatureAtPixel(event.pixel, feature => { hits.push(feature.get('site')); });
        if (hits.length === 1) choose(hits[0]);
        if (hits.length > 1) {
            choose(null);
            list($('#search-results'), hits, library.matches);
        }
    });
    map.on('pointermove', e => {
        if (!e.dragging) map.getTargetElement().style.cursor = map.hasFeatureAtPixel(e.pixel) ? 'pointer' : '';
    });

    const search = $('#place-search');
    const entry = search.querySelector('input');
    const results = $('#search-results');
    let searchQuery = 0;
    search.onsubmit = async e => {
        e.preventDefault();
        const seq = ++searchQuery;
        choose(null);
        results.textContent = '…';
        try {
            const sites = await request({term: entry.value.trim().replace(/^#/, '')});
            if (seq !== searchQuery) return;
            if (!sites.length) results.textContent = library.empty;
            else {
                list(results, sites, library.matches);
                if (sites.length === 1) locate(sites[0]);
            }
        } catch (e) {
            if (seq === searchQuery) results.textContent = library.failed;
        }
    };
    if (suggestions.length) {
        list($('#folder-places'), suggestions);
        locate(suggestions[0]);
    } else {
        const area = library.folder.split('/')[2];
        if (area) {
            entry.value = area.replace(/^\d+/, '').replaceAll('_',' ').trim();
            if (entry.value.length >= 2) search.requestSubmit();
        }
    }

    const feedback = $('#library-message');
    const saved = JSON.parse(sessionStorage.getItem('library-feedback'));
    if (saved) {
        feedback.textContent = saved.text;
        feedback.hidden = false;
        sessionStorage.removeItem('library-feedback');
    }
    if (saved?.ids) {
        const undo = document.createElement('button');
        undo.textContent = library.undo;
        undo.onclick = async () => {
            undo.disabled = true;
            try {
                const result = await unlink(saved.site, saved.ids);
                sessionStorage.setItem('library-feedback', JSON.stringify({text: `${library.undone}: ${result.removed}`}));
                location.reload();
            } catch (e) {
                undo.disabled = false;
                window.alert(e.message === library.changed ? library.changed : library.failed);
            }
        };
        feedback.append(' ', undo);
    }
    review.onclick = () => {
        $('#confirm-summary').textContent = `${pending().length} → ${title(target)}`;
        $('#confirm-link .vici-error').textContent = '';
        confirm.showModal();
    };
    const save = $('#save-links');
    confirm.oncancel = e => { if (save.disabled) e.preventDefault(); };
    save.onclick = async () => {
        save.disabled = true;
        $('#confirm-link .close-dialog').disabled = true;
        const body = new URLSearchParams({csrf_token:library.csrf, site:target.id});
        const linking = pending();
        for (const card of linking) body.set(`selected[${card.dataset.id}]`,card.dataset.links);
        try {
            const result = await request({}, {method:'POST', body});
            sessionStorage.setItem('library-feedback', JSON.stringify({
                text: `${library.done}: ${result.added} → ${title(target)}`,
                site: target.id, ids: linking.map(card => card.dataset.id)
            }));
            location.reload();
        } catch (e) {
            $('#confirm-link .vici-error').textContent = e.message === library.changed ? library.changed : library.failed;
            save.disabled = false;
            $('#confirm-link .close-dialog').disabled = false;
        }
    };
    update();
})();
