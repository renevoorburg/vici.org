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

    // Tags of the selection: blue ones are on it, red ones will be removed,
    // green ones (the picker) added. Green ones stay chosen until removed.
    const MAX_TAGS = 20;
    const tagSelection = $('#tag-picker');
    const tagPicker = tagSelection.pickers[0];
    const tagButton = $('#tag-photos');
    const tagError = $('#panel-tags .vici-error');
    const tagRow = tagSelection.querySelector('.search-tags');
    const tagLabels = new Map(tagPicker.options.map(tag => [tag.id, tag.label]));
    const marked = new Set();
    let allTags = false;
    const tagsOf = card => card.dataset.tags.split(',').filter(Boolean);
    const chosenTags = () => tagPicker.slugs().map(slug => tagPicker.options.find(tag => tag.slug === slug));
    const toTag = () => {
        const ids = chosenTags().map(tag => tag.id);
        return selected().filter(card => {
            const own = tagsOf(card);
            return ids.some(id => !own.includes(id)) || own.some(id => marked.has(id));
        });
    };
    function showSelectionTags() {
        const counts = new Map();
        selected().forEach(card => tagsOf(card).forEach(id => counts.set(id, (counts.get(id) || 0) + 1)));
        const chosen = chosenTags().map(tag => tag.id);
        // a mark counts only for what is in view: on the selection and not chosen
        marked.forEach(id => { if (!counts.has(id) || chosen.includes(id)) marked.delete(id); });
        const own = [...counts].filter(([id]) => tagLabels.has(id) && !chosen.includes(id))
            .sort(([a, m], [b, n]) => n - m || tagLabels.get(a).localeCompare(tagLabels.get(b)));
        const pills = own.slice(0, allTags ? own.length : MAX_TAGS).map(([id, count]) => {
            const pill = document.createElement('li');
            pill.className = 'pill-tag selection-tag' + (marked.has(id) ? ' tag-pill--marked' : '');
            pill.dataset.tagId = id;
            const name = document.createElement('span');
            name.textContent = tagLabels.get(id);
            const number = document.createElement('span');
            number.className = 'image-tag-count';
            number.textContent = count;
            const x = document.createElement('button');
            x.type = 'button';
            x.className = 'tag-pill-remove';
            x.textContent = '\u00d7';
            x.title = marked.has(id) ? library.keepTag : library.removeFrom;
            x.setAttribute('aria-label', `${x.title}: ${tagLabels.get(id)}`);
            x.addEventListener('click', () => {
                if (!marked.delete(id)) marked.add(id);
                update();
                tagRow.querySelector(`[data-tag-id="${id}"] button`).focus();
            });
            pill.append(name, number, x);
            return pill;
        });
        if (own.length > pills.length) {
            const more = document.createElement('li');
            more.className = 'selection-tag';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'tag-pill-remove';
            button.textContent = `+${own.length - pills.length}`;
            button.title = library.allTags;
            button.setAttribute('aria-label', library.allTags);
            button.addEventListener('click', () => {
                allTags = true;
                update();
                tagRow.querySelectorAll('.selection-tag button')[MAX_TAGS].focus();
            });
            more.append(button);
            pills.push(more);
        }
        tagRow.querySelectorAll('.selection-tag').forEach(pill => pill.remove());
        tagRow.prepend(...pills);
    }
    async function saveTags(params) {
        const body = new URLSearchParams({csrf_token: library.csrf, ...params});
        const response = await fetch('/api/bulk-image-tags', {method: 'POST', body});
        if (!response.ok || response.redirected) {
            throw new Error(response.status === 409 ? library.changed : library.failed);
        }
        return response.json();
    }
    function finish(message) {
        sessionStorage.setItem('library-feedback', JSON.stringify(message));
        location.reload();
    }

    function update() {
        const count = selected().length;
        showSelectionTags();
        $('#tagged-count').textContent = count ? `(${count})` : '';
        const tagging = toTag().length;
        tagButton.disabled = !tagging;
        tagButton.querySelector('span').textContent = tagging ? `(${tagging})`
            : count && chosenTags().length ? library.sameTags : '';
        if (all) {
            all.checked = count === cards.length;
            all.indeterminate = count > 0 && !all.checked;
            $('#selection-count').textContent = count;
        }
        const added = target ? pending().length : count;
        review.disabled = !target || !added;
        review.querySelector('span').textContent = added ? `(${added})` : count ? library.same : '';
    }

    for (const id of JSON.parse(sessionStorage.getItem('library-tags')) || []) {
        const tag = tagPicker.options.find(option => option.id === id);
        if (tag) tagPicker.add(tag, false);
    }
    tagSelection.addEventListener('pickerchange', () => {
        sessionStorage.setItem('library-tags', JSON.stringify(chosenTags().map(tag => tag.id)));
        update();
    });
    tagSelection.addEventListener('submit', e => e.preventDefault());
    tagButton.addEventListener('click', async () => {
        tagButton.disabled = true;
        tagError.textContent = '';
        const chosen = chosenTags();
        const params = {action: 'change', images: toTag().map(card => card.dataset.id).join(',')};
        if (chosen.length) params.add = chosen.map(tag => tag.id).join(',');
        if (marked.size) params.remove = [...marked].join(',');
        try {
            const {images, undo} = await saveTags(params);
            const names = [...chosen.map(tag => `+ ${tag.label}`), ...[...marked].map(id => `− ${tagLabels.get(id)}`)];
            finish({text: `${library.tagged}: ${images} (${names.join(', ')})`, undo: images ? undo : null});
        } catch (error) {
            tagError.textContent = error.message === library.changed ? library.changed : library.failed;
            update();
        }
    });

    const tabs = [...document.querySelectorAll('.library-tabs [role=tab]')];
    function openTab(tab) {
        for (const other of tabs) {
            other.setAttribute('aria-selected', String(other === tab));
            other.tabIndex = other === tab ? 0 : -1;
            $('#' + other.getAttribute('aria-controls')).hidden = other !== tab;
        }
        sessionStorage.setItem('library-tab', tab.id);
    }
    tabs.forEach((tab, i) => {
        tab.addEventListener('click', () => openTab(tab));
        tab.addEventListener('keydown', e => {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            openTab(tabs[1 - i]);
            tabs[1 - i].focus();
        });
    });
    openTab(tabs.find(tab => tab.id === sessionStorage.getItem('library-tab')) || tabs[0]);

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

    let taggingPhoto = false;
    let describing = false;
    function lockPreview() {
        const editing = taggingPhoto || describing;
        $('#preview-prev').disabled = editing || index === 0;
        $('#preview-next').disabled = editing || index === cards.length - 1;
        $('#preview .close-dialog').disabled = editing;
    }
    function editingTags(editing) {
        taggingPhoto = editing;
        lockPreview();
        tagStatus.textContent = '';
    }
    tagForm.addEventListener('tageditstart', () => editingTags(true));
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
            items.forEach(item => tagLabels.set(String(item.ptl_tag), item.label));
            cards[index].dataset.tags = items.map(item => item.ptl_tag).join(',');
            update();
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
        } else if (describing) {
            e.preventDefault();
            leaveDescription();
        }
    });

    function showDetail(card) {
        $('#preview-detail').replaceChildren(...[...card.querySelector('.library-detail').children].map(el => el.cloneNode(true)));
    }

    // The description is edited in place; the form moves into the detail.
    const describeForm = $('#describe-form');
    const describeText = describeForm.querySelector('textarea');
    const describeError = describeForm.querySelector('.vici-error');
    const storedText = () => cards[index].querySelector('.library-description').textContent;
    let describeFrom = '';
    function editDescription(editing) {
        describing = editing;
        describeForm.hidden = !editing;
        describeError.textContent = '';
        $('#preview-detail .library-description').hidden = editing;
        $('#preview-detail .library-describe').hidden = editing;
        lockPreview();
        if (editing) {
            describeText.value = storedText();
            describeFrom = describeText.value;
            $('#preview-detail .library-describe').after(describeForm);
            describeForm.scrollIntoView({block: 'nearest'});
            describeText.focus();
        } else {
            $('#preview-detail .library-describe').focus();
        }
    }
    // Escape never throws away typed text
    function leaveDescription() {
        if (!describeForm.inert && describeText.value === describeFrom) editDescription(false);
    }
    $('#preview-detail').addEventListener('click', e => {
        if (e.target.closest('.library-describe')) editDescription(true);
    });
    describeForm.addEventListener('keydown', e => {
        if (e.key !== 'Escape' || e.isComposing) return;
        e.preventDefault();
        leaveDescription();
    });
    describeForm.addEventListener('reset', e => {
        e.preventDefault();
        editDescription(false);
    });
    describeForm.addEventListener('submit', async e => {
        e.preventDefault();
        if (describeForm.inert) return;
        describeForm.inert = true;
        describeError.textContent = '';
        try {
            const body = new URLSearchParams({
                csrf_token: library.csrf, image: cards[index].dataset.id,
                description: describeText.value, original: storedText()
            });
            const response = await fetch('/api/image-description', {method: 'POST', body});
            if (!response.ok || response.redirected) {
                throw new Error(response.status === 409 ? library.descriptionChanged : library.failed);
            }
            const {description} = await response.json();
            cards[index].querySelector('.library-description').textContent = description;
            $('#preview-detail .library-description').textContent = description;
            editDescription(false);
        } catch (error) {
            describeError.textContent = error.message === library.descriptionChanged ? library.descriptionChanged : library.failed;
        } finally {
            describeForm.inert = false;
        }
    });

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
            button.parentNode.remove();
            update();
        } catch (error) {
            button.disabled = false;
            window.alert(error.message === library.changed ? library.changed : library.failed);
        }
    });

    function showPhoto(i) {
        if (!cards[i] || !tagForm.hidden || describing) return;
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
        if (!tagForm.hidden || describing) return;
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
        $('#target-site').replaceChildren(site ? placeLink(site) : document.createTextNode(instruction));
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
            finish({
                text: `${library.done}: ${result.added} → ${title(target)}`,
                site: target.id, ids: linking.map(card => card.dataset.id)
            });
        } catch (e) {
            $('#confirm-link .vici-error').textContent = e.message === library.changed ? library.changed : library.failed;
            save.disabled = false;
            $('#confirm-link .close-dialog').disabled = false;
        }
    };
    update();

    const feedback = $('#library-message');
    const saved = JSON.parse(sessionStorage.getItem('library-feedback'));
    if (saved) {
        feedback.textContent = saved.text;
        feedback.hidden = false;
        sessionStorage.removeItem('library-feedback');
    }
    if (saved?.ids || saved?.undo) {
        const undo = document.createElement('button');
        undo.textContent = library.undo;
        undo.onclick = async () => {
            undo.disabled = true;
            try {
                if (saved.ids) {
                    const result = await unlink(saved.site, saved.ids);
                    finish({text: `${library.undone}: ${result.removed}`});
                } else {
                    await saveTags({action: 'undo', token: saved.undo});
                    finish({text: library.tagsUndone});
                }
            } catch (e) {
                undo.disabled = false;
                window.alert(e.message === library.changed ? library.changed : library.failed);
            }
        };
        // no strings in append() and the like: some browser extensions
        // intercept those and expect an element
        feedback.append(undo);
    }
})();
