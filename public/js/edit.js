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

function initExtIdChecker() {
    var container = document.getElementById('extids');
    if (!container) return;
    var okText = container.dataset.extidOk || 'Recognized identifier';
    var errText = container.dataset.extidError || 'Unrecognized identifier';

    container.querySelectorAll('input[name^="extid"]').forEach(function (input) {
        var status = input.parentElement.querySelector('.extid-status');
        if (!status) return;
        var timer = null;

        function setStatus(cls, symbol, title) {
            status.className = 'extid-status ' + cls;
            status.textContent = symbol;
            status.title = title;
        }

        function check() {
            var value = input.value.trim();
            if (value === '') {
                setStatus('', '', '');
                return;
            }
            setStatus('extid-status--pending', '…', '');
            fetch('/api/extid?value=' + encodeURIComponent(value), {
                headers: { 'Accept': 'application/json' }
            }).then(function (r) { return r.json(); }).then(function (data) {
                if (input.value.trim() !== value) return;
                if (data.valid) {
                    setStatus('extid-status--ok', '✓', okText + (data.url ? ' → ' + data.url : ''));
                } else {
                    setStatus('extid-status--error', '✗', errText);
                }
            }).catch(function () {
                setStatus('', '', '');
            });
        }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(check, 400);
        });
        input.addEventListener('blur', check);

        if (input.value.trim() !== '') {
            check();
        }
    });
}

// New (not yet saved) tags typed in the input show live as pills, exactly
// like already-linked ones. Clicking such a pill removes the segment from
// the input entirely — it was never in the database, so there is no
// "marked for removal" state as with the existing pills.
function initTagPills() {
    var input = document.getElementById('frm_tags');
    var container = document.querySelector('.tag-current');
    if (!input || !container) return;
    var tagbox = document.getElementById('tagbox');
    var removeText = (tagbox && tagbox.dataset.tagsRemove) || 'Click to remove';

    function render() {
        container.querySelectorAll('.tag-pill--new').forEach(function (p) { p.remove(); });
        input.value.split(',').forEach(function (part, idx) {
            var label = part.trim();
            if (label === '') return;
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
                var parts = input.value.split(',');
                parts[idx] = '';
                input.value = parts.map(function (s) { return s.trim(); })
                    .filter(function (s) { return s !== ''; }).join(', ');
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
        });
    }

    input.addEventListener('input', render);
    render();
}

// Live validation for the tags input, like the identifier checker: green ✓
// when every comma-separated label is an existing tag, red ✗ with the
// unknown ones listed otherwise. Empty input shows nothing.
function initTagChecker() {
    var input = document.getElementById('frm_tags');
    if (!input) return;
    var status = input.parentElement.querySelector('.extid-status');
    if (!status) return;
    var tagbox = document.getElementById('tagbox');
    var okText = (tagbox && tagbox.dataset.tagsOk) || 'All tags exist';
    var errText = (tagbox && tagbox.dataset.tagsError) || 'Unknown tags';
    var timer = null;

    function setStatus(cls, symbol, title) {
        status.className = 'extid-status ' + cls;
        status.textContent = symbol;
        status.title = title;
    }

    function check() {
        var value = input.value.trim();
        if (value === '') {
            setStatus('', '', '');
            return;
        }
        setStatus('extid-status--pending', '…', '');
        fetch('/api/tags?labels=' + encodeURIComponent(value), {
            headers: { 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (input.value.trim() !== value) return;
            if (data.unknown.length === 0) {
                setStatus('extid-status--ok', '✓', okText);
            } else {
                setStatus('extid-status--error', '✗', errText + ': ' + data.unknown.join(', '));
            }
        }).catch(function () {
            setStatus('', '', '');
        });
    }

    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(check, 400);
    });
    input.addEventListener('blur', check);

    if (input.value.trim() !== '') {
        check();
    }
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
        var parts = input.value.split(',');
        parts[parts.length - 1] = ' ' + label;
        input.value = parts.join(',').replace(/^,\s*/, '').trim() + ' ';
        box.innerHTML = '';
        input.dispatchEvent(new Event('input'));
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
                row.textContent = item.tl_label + ' (' + item.use_count + '×)';
                row.addEventListener('click', function () { replaceLastSegment(item.tl_label); });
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
