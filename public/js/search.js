// Search filters. Tags and identifier types are picked like in the tag editor of the place and
// image pages: a dashed pill opens a small input with suggestions, and a
// picked value becomes a pill. Submitting goes straight to the readable URL.
// Without this script, or for a value the list does not know, the form
// submits and the server does the same.
// A form without an action only picks: its page listens to 'pickerchange' and
// reads form.pickers (the photo library).
document.querySelectorAll('form.search-filters').forEach(form => {
    // a list this short is shown in full as soon as the input opens
    const SHOW_ALL_LIMIT = 20;
    // like the database: case and accents make no difference
    const searchKey = text => text.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    const optionLists = new Map(Array.from(document.querySelectorAll('datalist'), list => [list.id, Array.from(list.children,
        option => ({
            id: option.dataset.id,
            label: option.value,
            slug: option.dataset.slug,
            // in how many results it occurs, when the page knows
            count: 'count' in option.dataset ? Number(option.dataset.count) : null,
            // the label itself first, then those in other languages
            names: [option.value, ...JSON.parse(option.dataset.aliases || '[]')].map(name => ({name, key: searchKey(name)}))
        }))]));
    // legio-i-minervia is found by "min" as well
    const startsWord = (label, text) => label.startsWith(text)
        || [' ', '-', '_', '('].some(separator => label.includes(separator + text));
    // the best matching name of an option: one starting with the text beats a
    // later word, and then the label itself beats another language
    function findMatch(tag, text) {
        const name = tag.names.find(({key}) => key.startsWith(text)) || tag.names.find(({key}) => startsWord(key, text));
        return name && {tag, name: name.name, rank: (name.key.startsWith(text) ? 0 : 2) + (name === tag.names[0] ? 0 : 1)};
    }
    const groups = Array.from(form.querySelectorAll('.search-tags'), setUpGroup);

    function setUpGroup(list) {
        const {target, label} = list.dataset;
        const options = optionLists.get(list.dataset.options);
        const showAll = options.length <= SHOW_ALL_LIMIT;
        const addItem = list.querySelector('.pill-tag-add');
        const details = addItem.querySelector('details');
        const input = addItem.querySelector('.tag-add-input');
        const box = addItem.querySelector('.tag-add-suggestions');
        let active = -1;
        let shown = [];
        // a picker of tags to add, not a filter: the ids to list first
        const firstIds = 'first' in list.dataset ? JSON.parse(list.dataset.first).map(String) : null;
        const isFirst = tag => firstIds !== null && firstIds.includes(tag.id);
        // what to offer before anything is typed: when adding everything,
        // when filtering what occurs in the results
        function initial() {
            if (firstIds) {
                const first = firstIds.map(id => options.find(tag => tag.id === id)).filter(Boolean);
                return [...first, ...options.filter(tag => !first.includes(tag))];
            }
            return showAll ? options : options.filter(tag => tag.count > 0).sort((a, b) => b.count - a.count);
        }

        input.removeAttribute('list');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', box.id);

        function slugs() {
            return Array.from(list.querySelectorAll('li[data-slug]'), pill => pill.dataset.slug);
        }
        const sync = () => {
            form.elements[target].value = slugs().join(',');
            form.dispatchEvent(new Event('pickerchange'));
        };

        function setActive(index) {
            active = index;
            Array.from(box.children).forEach((row, i) => row.setAttribute('aria-selected', String(i === active)));
            const row = box.children[active];
            if (row) {
                input.setAttribute('aria-activedescendant', row.id);
                row.scrollIntoView({block: 'nearest'});
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function showSuggestions(matches) {
            box.replaceChildren(...matches.map(({tag, name}, i) => {
                const row = document.createElement('div');
                row.className = 'tag-suggestion';
                if (i > 0 && input.value.trim() === '' && isFirst(matches[i - 1].tag) && !isFirst(tag)) {
                    row.classList.add('tag-suggestion--rest');
                }
                row.id = box.id + '-' + i;
                row.setAttribute('role', 'option');
                row.textContent = tag.label + (name !== tag.label ? ` (${name})` : '');
                if (firstIds === null && tag.count !== null) {
                    const count = document.createElement('small');
                    count.textContent = ' ' + tag.count;
                    row.append(count);
                }
                row.addEventListener('mousedown', () => add(tag));
                return row;
            }));
            input.setAttribute('aria-expanded', String(matches.length > 0));
            shown = matches;
            // nothing typed: Enter searches, unless an arrow key picked a row
            setActive(matches.length > 0 && input.value.trim() !== '' ? 0 : -1);
        }

        function suggest() {
            const text = searchKey(input.value);
            const chosen = slugs();
            const free = tag => !chosen.includes(tag.slug);
            if (text === '') {
                showSuggestions(initial().filter(free).map(tag => ({tag, name: tag.label})));
                return;
            }
            const matches = options
                .filter(free)
                .map(tag => findMatch(tag, text))
                .filter(Boolean)
                // the list is sorted by label already
                .sort((a, b) => a.rank - b.rank);
            showSuggestions(matches.slice(0, showAll ? SHOW_ALL_LIMIT : 10));
        }

        function add(tag, focus = true) {
            input.value = '';
            showSuggestions([]);
            if (!slugs().includes(tag.slug)) {
                const pill = document.createElement('li');
                pill.className = 'search-chip--pending ' + list.dataset.pill;
                pill.dataset.slug = tag.slug;
                pill.title = label + ': ' + tag.label;
                const hidden = document.createElement('span');
                hidden.className = 'visually-hidden';
                hidden.textContent = label + ': ';
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'tag-pill-remove';
                remove.title = form.dataset.removeTitle;
                remove.setAttribute('aria-label', form.dataset.removeTitle + ': ' + tag.label);
                remove.textContent = '\u00d7';
                remove.addEventListener('click', () => {
                    pill.remove();
                    details.open = false;
                    sync();
                });
                pill.append(hidden, document.createTextNode(tag.label), remove);
                addItem.before(pill);
                sync();
            }
            // the field of a single value is hidden once it has one
            if (focus && 'single' in list.dataset) {
                form.querySelector('[type=submit]').focus();
            } else if (focus) {
                input.focus();
            }
        }

        // x on an applied filter searches again at once, with whatever else changed
        list.querySelectorAll('a.tag-pill-remove').forEach(link => link.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey) {
                return;
            }
            event.preventDefault();
            link.closest('li').remove();
            sync();
            form.requestSubmit();
        }));

        details.addEventListener('toggle', () => {
            if (details.open) {
                input.focus();
                suggest();
            }
        });
        input.addEventListener('input', suggest);
        // the list closes after a choice; a click opens it for the next one
        input.addEventListener('click', suggest);
        // keep the focus in the input, so blur does not close the list first
        box.addEventListener('mousedown', event => event.preventDefault());
        input.addEventListener('blur', () => {
            showSuggestions([]);
            if (input.value.trim() === '') {
                details.open = false;
            }
        });
        input.addEventListener('keydown', event => {
            const count = box.children.length;
            if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && count > 0) {
                event.preventDefault();
                setActive(event.key === 'ArrowDown' ? (active + 1) % count : (active <= 0 ? count : active) - 1);
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault();
                add(shown[active].tag);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                input.value = '';
                details.open = false;
                details.querySelector('summary').focus();
            }
        });

        return {target, options, input, slugs, add};
    }

    form.pickers = groups;
    if (!form.hasAttribute('action')) {
        return;
    }
    const pickerFields = groups.flatMap(({target}) => [target, 'add-' + target]);
    form.addEventListener('submit', event => {
        for (const {options, input, add} of groups) {
            const text = searchKey(input.value);
            const tag = options.find(candidate => candidate.names.some(({key}) => key === text));
            if (tag) {
                add(tag);
            } else if (text !== '') {
                return; // the server looks it up, in every language
            }
        }
        event.preventDefault();
        const params = [
            ...Array.from(new FormData(form)).filter(([name]) => !pickerFields.includes(name))
                .map(([name, value]) => [name, encodeURIComponent(value.trim()).replace(/%20/g, '+')]),
            ...groups.map(({target, slugs}) => [target, slugs().map(encodeURIComponent).join(',')])
        ].filter(([, value]) => value !== '').map(pair => pair.join('='));
        window.location.href = form.getAttribute('action') + (params.length ? '?' + params.join('&') : '');
    });
});
