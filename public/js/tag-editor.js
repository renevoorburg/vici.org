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
        // only this row: a page can have more tag fields (the photo library)
        const addLi = toggle.closest('.pill-tag-add');
        const row = addLi.parentNode;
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
            row.querySelectorAll('.pill-tag[data-tag-id]').forEach(function (li) {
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
            row.insertBefore(li, addLi);
            updateSubmitVisibility();
            input.focus();
        }

        function open() {
            toggle.setAttribute('aria-expanded', 'true');
            form.hidden = false;
            updateSubmitVisibility();
            input.focus();
            row.querySelectorAll('.pill-tag[data-tag-id]').forEach(function (li) {
                li.appendChild(makeX(function () { toggleMark(li); }));
            });
            // the counterpart of the form's reset event
            form.dispatchEvent(new Event('tageditstart'));
            suggest();
        }
        function close() {
            clearTimeout(timer);
            form.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
            box.innerHTML = '';
            input.value = '';
            marked.clear();
            added.clear();
            row.querySelectorAll('.pill-tag .tag-pill-remove').forEach(function (x) { x.remove(); });
            row.querySelectorAll('.pill-tag.tag-pill--marked').forEach(function (li) {
                li.classList.remove('tag-pill--marked');
            });
            row.querySelectorAll('.pill-tag--new').forEach(function (li) { li.remove(); });
        }
        let choices = null; // every tag, fetched once per page
        async function suggest() {
            const q = input.value.trim();
            if (q.length === 1) {
                box.innerHTML = '';
                return;
            }
            try {
                if (q === '') {
                    choices ??= await load('all');
                }
                const items = q === '' ? choices.filter(isFree) : await load('q=' + encodeURIComponent(q));
                if (input.value.trim() === q && !form.hidden && document.activeElement === input) {
                    showSuggestions(items, q);
                }
            } catch (error) {
                // no suggestions; typing tries again
            }
        }
        async function load(query) {
            const response = await fetch('/api/tags?' + query + ('images' in form.dataset ? '&images' : ''), {headers: {'Accept': 'application/json'}});
            if (!response.ok || response.redirected) {
                throw new Error();
            }
            return response.json();
        }
        // not on the item yet, or marked for removal
        function isFree(item) {
            const pill = row.querySelector('.pill-tag[data-tag-id="' + item.tag_id + '"]');
            return (!pill || marked.has(pill.dataset.tagId)) && !added.has(item.tl_label.toLowerCase());
        }
        function addSuggestion(label, text, className = '') {
            const option = document.createElement('div');
            option.className = 'tag-suggestion ' + className;
            option.setAttribute('role', 'option');
            option.dataset.label = label;
            option.textContent = text;
            option.addEventListener('mousedown', () => addPill(label));
            box.appendChild(option);
        }
        function showSuggestions(items, q) {
            box.innerHTML = '';
            items.forEach(function (item, i) {
                addSuggestion(item.tl_label, item.tl_label + ' (' + item.use_count + '×)'
                    + (item.tl_lang && item.tl_lang !== window.sessionLanguage ? ' · ' + item.tl_lang : ''),
                    q === '' && i > 0 && items[i - 1].recent && !item.recent ? 'tag-suggestion--rest' : '');
            });
            // offer creating the typed label as a new tag — also when
            // other labels are suggested, unless one matches exactly
            // (labels are globally unique; "creating" that label would
            // just link the existing tag anyway). Picking it makes a
            // normal green pending pill; the create happens server-side.
            const exact = items.some(item => item.tl_label.toLowerCase() === q.toLowerCase());
            if (!exact && q.length > 2 && createLabel !== '') {
                addSuggestion(q, '＋ ' + createLabel + ' "' + q + '"', 'tag-suggestion--create');
            }
            box.scrollTop = 0;
            box.scrollIntoView({block: 'nearest'});
        }

        // the pencil stays in view and also cancels
        toggle.addEventListener('click', () => form.hidden ? open() : form.reset());
        form.addEventListener('reset', close);
        form.addEventListener('formdata', function (event) {
            // Used by native form submissions and the library's in-place save.
            added.forEach(label => event.formData.append('add_tags[]', label));
            marked.forEach(id => event.formData.append('remove_tags[]', id));
        });
        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(suggest, 300);
        });
        // the list closes after a choice; a click opens it for the next one
        input.addEventListener('click', suggest);
        // keep the focus in the input: blur closes the list
        box.addEventListener('mousedown', event => event.preventDefault());
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                form.reset();
            } else if (e.key === 'Enter') {
                // the field is a picker, not a value — Enter selects the
                // first suggestion for what was typed instead of
                // submitting the form
                e.preventDefault();
                const first = box.querySelector('.tag-suggestion');
                if (first && input.value.trim() !== '') addPill(first.dataset.label);
            }
        });
        input.addEventListener('blur', function () {
            setTimeout(function () { box.innerHTML = ''; }, 200);
        });
    })();

});
