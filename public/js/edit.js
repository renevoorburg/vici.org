function editPage() {

    editorObj = CKEDITOR.replace( 'edit_full',
        {
            customConfig: '/ckeditor/config.js',
            height: "260",
            stylesSet : 'my_styles',
            extraPlugins : 'vicicite,viciquote',
            toolbar :
                [
                    [ 'Undo', 'Redo' ], [ 'Format'],
                    [ 'Bold', 'Italic', '-', 'NumberedList', 'BulletedList'], ['ViciQuote'], [ 'ViciCite' ],
                    [ 'Link', 'Unlink'] , [ 'Source']
                ]
        });

    CKEDITOR.stylesSet.add( 'my_styles',
        [
            // Block-level styles
            { name : 'Subheading 1', element : 'h2', styles : { 'font-size' : '1.4em', 'font-weight' : 'normal', 'border-bottom': '1px solid #AAA'} },
            { name : 'Subheading 2' , element : 'h3', styles : { 'font-weight' : 'bold' , 'font-size' : '1.2em' }}
        ]);
}

function MapWidget(canvas, positionField, lng, lat, markerType) {
    let baseUrl = window.location.origin;

    let defaultMaps = {
        OSM: {
            name: "OpenStreetMap",
            url: "https://tiles.vici.org/osm/{z}/{x}/{y}.png",
            attributions: "© <a href=\"https://www.openstreetmap.org/copyright\">Open Streetmap Contributors</a> CC BY-SA"
        },
        ESRI: {
            name: "Esri WorldImagery",
            url: "https://tiles.vici.org/world/{z}/{y}/{x}",
            attributions: "Tiles &copy; Esri &mdash; Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community"
        }
    };

    let session = {};
    try {
        session = JSON.parse(sessionStorage.getItem("session")) || {};
    } catch (e) {}
    let selectedMap = (session.mapId === "ESRI") ? "ESRI" : "OSM";

    let mapLayer = new ol.layer.Tile({
        source: new ol.source.XYZ(defaultMaps[selectedMap])
    })

    let markerIconStyleSets = [];
    for (let i = 1; i < 26; i++) {
        markerIconStyleSets[i] = {
            normal: new ol.style.Icon({
                crossOrigin: 'anonymous',
                src: baseUrl + '/images/markers_selection.png',
                offset: [i*32 - 32, 0],
                size: [32, 37],
                anchor: [16, 36],
                anchorXUnits: 'pixels',
                anchorYUnits: 'pixels'
            })
        }
    }

    var markerIcon = new ol.Feature({geometry: new ol.geom.Point(ol.proj.fromLonLat([lng, lat]))});
    setMarkerIcon(markerType);

    var vectorLayer = new ol.layer.Vector({
        source: new ol.source.Vector({features: [markerIcon],})
    });

    var map = new ol.Map({
        target: canvas,
        layers: [mapLayer, vectorLayer],
        view: new ol.View({
            center: ol.proj.fromLonLat([lng, lat]),
            zoom: 14
        })
    })

    var dragInteraction = new ol.interaction.Modify({
        features: new ol.Collection([markerIcon]),
        pixelTolerance: 40,
        style: null
    });
    map.addInteraction(dragInteraction);

    // show new coordinates in form:
    markerIcon.on('change',function(){
        document.getElementById(positionField).value = [
            ol.proj.toLonLat(this.getGeometry().getCoordinates())[1],
            ol.proj.toLonLat(this.getGeometry().getCoordinates())[0]
        ].join(', ');
    },markerIcon);

    // exports
    function moveMarker(str) {
        var parts = str.split(",").map(function (s) { return s.trim(); });
        if (parts.length !== 2) return false;
        var lat = Number(parts[0]);
        var lng = Number(parts[1]);
        if (isNaN(lat) || isNaN(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
            return false;
        }
        markerIcon.setGeometry(
            new ol.geom.Point(ol.proj.fromLonLat([lng, lat]))
        );
        map.getView().animate({
            center: markerIcon.getGeometry().getCoordinates(),
            duration: 400
        });
    }

    function setMarkerIcon(id) {
        if (markerIconStyleSets[id]) {
            markerIcon.setStyle(
                new ol.style.Style(
                    { image: markerIconStyleSets[id].normal } )
            );
        }
    }

    function setZoom(z) {
        map.getView().setZoom(z);
    }

    return {
        moveMarker:     moveMarker,
        setMarkerIcon:  setMarkerIcon,
        setZoom:        setZoom
    }
}

// The identifier list: each row carries hidden extid_type[]/extid_value[]
// inputs — the DOM is the state, the form submit is the only truth.
// Removal deletes the row; the add-row validates via /api/extid (scoped to
// the chosen type first, then unscoped so a pasted URL can switch type).
function initExtIdEditor() {
    var list = document.getElementById('extid-rows');
    var typeSel = document.getElementById('extid-add-type');
    var valueIn = document.getElementById('extid-add-value');
    var addBtn = document.getElementById('extid-add-btn');
    var status = document.getElementById('extid-add-status');
    var container = document.getElementById('extids');
    if (!list || !typeSel || !valueIn || !addBtn) return;
    var okText = (container && container.dataset.extidOk) || 'Recognized identifier';
    var errText = (container && container.dataset.extidError) || 'Unrecognized identifier';
    var timer = null;

    function setStatus(cls, text) {
        status.className = 'extid-status ' + cls;
        status.textContent = text;
        status.title = text;
    }

    // pick a type → the field mirrors its placeholder and pattern
    function applyType() {
        var opt = typeSel.options[typeSel.selectedIndex];
        valueIn.placeholder = (opt && opt.dataset.example) || 'id';
        valueIn.setAttribute('pattern', (opt && opt.dataset.pattern) || '.*');
    }
    typeSel.addEventListener('change', function () {
        applyType();
        valueIn.focus();
    });

    function removeRow(row) {
        row.remove();
    }
    list.addEventListener('click', function (e) {
        var btn = e.target.closest('.extid-remove');
        if (btn) removeRow(btn.closest('.extid-row'));
    });

    function hasRow(key, id) {
        var qname = (key + ':' + id).toLowerCase();
        var found = false;
        list.querySelectorAll('.extid-row').forEach(function (row) {
            var k = row.querySelector('input[name="extid_type[]"]').value;
            var v = row.querySelector('input[name="extid_value[]"]').value;
            if ((k + ':' + v).toLowerCase() === qname) found = true;
        });
        return found;
    }

    function appendRow(typeKey, id, url, display) {
        var li = document.createElement('li');
        li.className = 'extid-row extid-row--new';
        li.innerHTML =
            '<input type="hidden" name="extid_type[]" value="">' +
            '<input type="hidden" name="extid_value[]" value="">' +
            '<span class="extid-qname"></span>' +
            (url ? ' <a class="hover extid-link" target="_blank" rel="noopener">↗</a>' : '') +
            ' <button type="button" class="extid-remove" aria-label="×">×</button>';
        li.querySelector('input[name="extid_type[]"]').value = typeKey;
        li.querySelector('input[name="extid_value[]"]').value = id;
        li.querySelector('.extid-qname').textContent = display || (typeKey + ':' + id);
        if (url) {
            var a = li.querySelector('.extid-link');
            a.href = url;
            a.title = url;
        }
        list.appendChild(li);
    }

    function check(scoped, done) {
        var typeKey = scoped ? typeSel.value : '';
        var url = '/api/extid?value=' + encodeURIComponent(valueIn.value.trim())
                + (typeKey ? '&type=' + encodeURIComponent(typeKey) : '');
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(done)
            .catch(function () { setStatus('', ''); });
    }

    function livePreview() {
        var value = valueIn.value.trim();
        if (value === '' || typeSel.value === '') { setStatus('', ''); return; }
        check(true, function (data) {
            if (data.valid && data.id) {
                setStatus('extid-status--ok', '✓ ' + (data.display || data.type + ':' + data.id) + (data.url ? ' → ' + data.url : ''));
            } else {
                setStatus('', '');
            }
        });
    }

    function add() {
        var value = valueIn.value.trim();
        if (value === '') { valueIn.focus(); return; }
        setStatus('extid-status--pending', '…');
        check(true, function (data) {
            if (!data.valid) {
                // pasted a tag/URL of another type? retry unscoped
                check(false, function (data2) {
                    if (data2.valid && data2.id) {
                        finish(data2);
                    } else {
                        setStatus('extid-status--error', '✗ ' + errText);
                    }
                });
                return;
            }
            finish(data);
        });
    }
    function finish(data) {
        if (hasRow(data.type, data.id)) {
            setStatus('extid-status--error', '✗ ' + data.type + ':' + data.id);
            return;
        }
        appendRow(data.type, data.id, data.url || '', data.display || '');
        setStatus('extid-status--ok', '✓ ' + okText);
        valueIn.value = '';
        valueIn.focus();
    }

    addBtn.addEventListener('click', add);
    valueIn.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); add(); }
    });
    valueIn.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(livePreview, 350);
    });
    applyType();
}

// New (not yet saved) tags are picked through the input, which is only a
// picker: typing shows suggestions and choosing one turns it into a
// green pill — it never stays in the field. Clicking such a pill removes
// it again (it was never in the database). Re-picking an existing pill
// that is marked for removal (checkbox checked) simply unmarks it — the
// net change is zero and the pill turns plain blue again. At submit the
// pending labels are merged into the input so the server keeps receiving
// one comma-separated field, saved by the form-wide save button.
function initTagPills() {
    var input = document.getElementById('frm_tags');
    var container = document.querySelector('.tag-current');
    if (!input || !container) return;
    var tagbox = document.getElementById('tagbox');
    var removeText = (tagbox && tagbox.dataset.tagsRemove) || 'Click to remove';
    var form = input.closest('form');
    var committed = [];            // pending addition labels, original case
    input._committedTags = committed;

    function committedHas(label) {
        return committed.some(function (l) { return l.toLowerCase() === label.toLowerCase(); });
    }

    // the server-rendered pill carrying this label, if any
    function existingPill(label) {
        var lower = label.toLowerCase();
        var found = null;
        container.querySelectorAll('.tag-pill:not(.tag-pill--new)').forEach(function (p) {
            if (p.textContent.replace(/×\s*$/, '').trim().toLowerCase() === lower) {
                found = p;
            }
        });
        return found;
    }

    function commit(label) {
        label = label.trim();
        input.value = '';
        if (label === '') return;
        var existing = existingPill(label);
        if (existing) {
            var cb = existing.querySelector('input[type="checkbox"]');
            if (cb && cb.checked) cb.checked = false;
            return;
        }
        if (committedHas(label)) return;
        committed.push(label);
        var pill = document.createElement('span');
        pill.className = 'tag-pill tag-pill--edit tag-pill--new';
        pill.title = removeText;
        pill.setAttribute('role', 'button');
        pill.setAttribute('tabindex', '0');
        pill.appendChild(document.createTextNode(label));
        var x = document.createElement('span');
        x.className = 'tag-pill-x';
        x.setAttribute('aria-hidden', 'true');
        x.textContent = '×';
        pill.appendChild(x);
        function remove() {
            committed.splice(committed.indexOf(label), 1);
            pill.remove();
            input.dispatchEvent(new Event('input'));
            input.focus();
        }
        pill.addEventListener('click', remove);
        pill.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                remove();
            }
        });
        container.appendChild(pill);
        input.dispatchEvent(new Event('input'));
        input.focus();
    }
    input._commitTag = commit;

    input.addEventListener('input', function () {
        // the field is a picker, not a value — commas are meaningless
        if (input.value.indexOf(',') !== -1) {
            input.value = input.value.replace(/,+/g, '');
        }
    });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            // Enter selects the first suggestion instead of submitting
            e.preventDefault();
            var first = document.querySelector('#tag_suggestions .tag-suggestion');
            if (first) first.click();
        }
    });
    if (form) {
        form.addEventListener('submit', function () {
            input.value = committed.join(', ');
        });
    }

    // a reposted form (validation error elsewhere) arrives with the tags
    // still comma-separated in the input — move them into pills
    input.value.split(',').forEach(commit);
    input.value = '';
}

// Autocomplete for the tags input: suggestions after 2+ characters for the
// last comma-separated segment, most-used first. Clicking a suggestion
// replaces the segment being typed.
function initTagSuggest() {
    var input = document.getElementById('frm_tags');
    var box = document.getElementById('tag_suggestions');
    if (!input || !box) return;
    var timer = null;

    function lastSegment() {
        var parts = input.value.split(',');
        return parts[parts.length - 1].trim();
    }

    function replaceLastSegment(label) {
        input.value = '';
        box.innerHTML = '';
        if (typeof input._commitTag === 'function') {
            input._commitTag(label);
        } else {
            input.value = label;
        }
        input.focus();
    }

    function suggest() {
        var q = lastSegment();
        if (q.length < 2) {
            box.innerHTML = '';
            return;
        }
        fetch('/api/tags?q=' + encodeURIComponent(q), {
            headers: { 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (items) {
            if (lastSegment() !== q) return;
            box.innerHTML = '';
            items.forEach(function (item) {
                var row = document.createElement('div');
                row.className = 'tag-suggestion';
                row.textContent = item.tl_label + ' (' + item.use_count + '×)'
                    + (item.tl_lang && item.tl_lang !== window.sessionLanguage ? ' · ' + item.tl_lang : '');
                row.addEventListener('mousedown', function (e) {
                    // keep focus in the input so the blur handler does not
                    // clear the suggestions before the selection is applied
                    e.preventDefault();
                    replaceLastSegment(item.tl_label);
                });
                box.appendChild(row);
            });
        }).catch(function () {});
    }

    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(suggest, 300);
    });
    input.addEventListener('blur', function () {
        setTimeout(function () { box.innerHTML = ''; }, 200);
    });
}
