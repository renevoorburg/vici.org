document.addEventListener('DOMContentLoaded', function () {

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
        const createLabel = form.dataset.createLabel || '';
        const addLi = document.querySelector('.pill-tag-add');
        const marked = new Set();   // existing tag ids pending removal
        const added = new Map();    // lowercased label → typed label, pending addition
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
            added.set(label.toLowerCase(), label);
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
                // offer creating the typed label as a new tag — also when
                // other labels are suggested, unless one matches exactly
                // (labels are globally unique; "creating" that label would
                // just link the existing tag anyway). Picking it makes a
                // normal green pending pill; the create happens server-side.
                const exact = items.some(function (item) {
                    return item.tl_label.toLowerCase() === q.toLowerCase();
                });
                if (!exact && q.length > 2 && createLabel !== '') {
                    const row = document.createElement('div');
                    row.className = 'tag-suggestion tag-suggestion--create';
                    row.setAttribute('role', 'option');
                    row.dataset.label = q;
                    row.textContent = '＋ ' + createLabel + ' "' + q + '"';
                    row.addEventListener('mousedown', function (e) {
                        e.preventDefault();
                        addPill(q);
                    });
                    box.appendChild(row);
                }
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
