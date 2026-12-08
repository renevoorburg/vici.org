{extends file="base.tpl"}

{block name=main}
    <main class="margin tagsadmin">
        <h1>{$extidsadmin_title|default:"Identifier types"}</h1>

        {if $admin_error}<div class="vici-error">{$admin_error|escape}</div>{/if}

        {if $type || $new_type}
            <p><a href="/extids">← {$extidsadmin_back|default:"all types"}</a></p>

            <h2>{if $type_id > 0}{$type->label|escape} <code>{$type->key|escape}</code> — {$type_use_count|escape}× {$extidsadmin_in_use|default:"in use"}{else}{$extidsadmin_new|default:"New type"}{/if}</h2>

            <form method="post" action="/extids">
                <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                <input type="hidden" name="ext_id" value="{$type_id|escape}">
                <input type="hidden" name="action" value="save">

                <label class="vici-label" for="ext_key">{$extidsadmin_key|default:"key (tag prefix, perspective name)"}</label>
                <input class="vici-input vici-input--compact" type="text" id="ext_key" name="ext_key" value="{if $type}{$type->key|escape}{/if}" pattern="[a-z0-9_-]+" required>

                <label class="vici-label" for="ext_label">{$extidsadmin_label|default:"label"}</label>
                <input class="vici-input vici-input--compact" type="text" id="ext_label" name="ext_label" value="{if $type}{$type->label|escape}{/if}" maxlength="63" required>

                <label class="vici-label" for="ext_example">{$extidsadmin_example|default:"example value (input placeholder)"}</label>
                <input class="vici-input vici-input--compact" type="text" id="ext_example" name="ext_example" value="{if $type}{$type->example|escape}{/if}" maxlength="127">

                <label class="vici-label" for="ext_notation">{$extidsadmin_notation|default:"short notation template"} <span class="vici-hint">({$extidsadmin_notation_opt|default:"optional; needs"} <code>{ldelim}id{rdelim}</code>)</span></label>
                <input class="vici-input vici-input--compact" type="text" id="ext_notation" name="ext_notation" value="{if $type}{$type->notation|escape}{/if}" maxlength="63" placeholder="RIB {ldelim}id{rdelim}">

                <label class="vici-label" for="ext_uri_template">{$extidsadmin_uri_tpl|default:"URI template"} <span class="vici-hint">({$extidsadmin_uri_opt|default:"optional, needs"} <code>{ldelim}id{rdelim}</code>)</span></label>
                <input class="vici-input vici-input--compact" type="text" id="ext_uri_template" name="ext_uri_template" value="{if $type}{$type->uriTemplate|escape}{/if}" maxlength="255" placeholder="https://example.org/entity/{ldelim}id{rdelim}">
                <p class="vici-hint">{$extidsadmin_uri_hint|default:"The one canonical URI, used for links, JSON-LD and RDF alike. When empty, the id_to_url rules derive it; a type without any URI shows a text pill and emits a schema:identifier PropertyValue. Other URL forms are only recognized on input (valid_url)."}</p>

                <label class="vici-label" for="ext_rdf_predicate">{$extidsadmin_rdf|default:"linked data predicate"}</label>
                <input class="vici-input vici-input--compact" type="text" id="ext_rdf_predicate" name="ext_rdf_predicate" value="{if $type}{$type->rdfPredicate|escape}{/if}" maxlength="255" placeholder="skos:exactMatch">

                <label class="vici-label" for="ext_status">{$extidsadmin_status|default:"status"}</label>
                <select class="vici-select" id="ext_status" name="ext_status">
                    <option value="input" {if $type && $type->status == 'input'}selected{/if}>input — {$extidsadmin_st_input|default:"enterable and shown"}</option>
                    <option value="display" {if $type && $type->status == 'display'}selected{/if}>display — {$extidsadmin_st_display|default:"shown, not enterable"}</option>
                    <option value="inactive" {if $type && $type->status == 'inactive'}selected{/if}>inactive — {$extidsadmin_st_inactive|default:"hidden"}</option>
                </select>

                <label class="vici-label" for="ext_sort">{$extidsadmin_sort|default:"sort order"}</label>
                <input class="vici-input vici-input--compact" type="number" id="ext_sort" name="ext_sort" value="{if $type}{$type->sort|escape}{else}100{/if}">

                <label class="vici-label" for="ext_patterns">{$extidsadmin_patterns|default:"patterns (JSON)"}</label>
                <textarea class="vici-input" id="ext_patterns" name="ext_patterns" rows="14" spellcheck="false">{if $type}{$type_patterns_json|escape}{/if}</textarea>
                <p class="vici-hint">{$extidsadmin_patterns_hint|default:"Keys: valid_url, valid_tag, valid_id and the rule lists url_to_tag, tag_to_url, url_to_id, id_to_url, tag_to_id — each a [regex, replacement] pair or a list of pairs, first match wins."}</p>

                <div class="extid-probe">
                    <label class="vici-label" for="extid_probe">{$extidsadmin_probe|default:"try a value"}</label>
                    <input class="vici-input vici-input--compact" type="text" id="extid_probe" placeholder="{if $type && $type->example}{$type->example|escape}{else}pleiades:12345{/if}">
                    <span class="extid-status" id="extid_probe_status" aria-live="polite"></span>
                </div>

                <input type="submit" class="vici-btn" value="{$extidsadmin_save|default:"Save"}">
                {if $type_id > 0 && $type_use_count == 0}
            </form>
            <form method="post" action="/extids" onsubmit="return confirm('{$extidsadmin_delete_confirm|default:"Delete this type?"|escape:'html'}');">
                <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                <input type="hidden" name="ext_id" value="{$type_id|escape}">
                <input type="hidden" name="action" value="delete">
                <input type="submit" class="vici-btn vici-btn--danger" value="{$extidsadmin_delete|default:"Delete"}">
            </form>
                {else}
            </form>
                {/if}
        {else}
            <p><a class="vici-btn" href="/extids?new=1">+ {$extidsadmin_new|default:"New type"}</a></p>
            <table class="stats-table">
                <thead>
                    <tr>
                        <th>{$extidsadmin_key|default:"key"}</th>
                        <th>{$extidsadmin_label|default:"label"}</th>
                        <th>{$extidsadmin_status|default:"status"}</th>
                        <th>{$extidsadmin_sort|default:"sort"}</th>
                        <th>{$extidsadmin_in_use|default:"in use"}</th>
                        <th>{$extidsadmin_rdf|default:"linked data"}</th>
                    </tr>
                </thead>
                <tbody>
                    {foreach $types as $row}
                    <tr>
                        <td><a href="/extids?id={$row.type->id|escape}"><code>{$row.type->key|escape}</code></a></td>
                        <td>{$row.type->label|escape}</td>
                        <td>{$row.type->status|escape}</td>
                        <td>{$row.type->sort|escape}</td>
                        <td>{$row.n|escape}</td>
                        <td>{if $row.type->rdfPredicate}<code>{$row.type->rdfPredicate|escape}</code>{elseif $row.type->uriTemplate}URI{else}<span class="vici-hint">propertyValue</span>{/if}</td>
                    </tr>
                    {/foreach}
                </tbody>
            </table>
        {/if}
    </main>

{if $type || $new_type}
<script>
(function () {
    // probe field: test a value against this type via /api/extid
    var input = document.getElementById('extid_probe');
    var status = document.getElementById('extid_probe_status');
    var keyField = document.getElementById('ext_key');
    if (!input || !status) return;
    var timer = null;
    function probe() {
        var value = input.value.trim();
        if (value === '') { status.textContent = ''; return; }
        status.textContent = '…';
        fetch('/api/extid?value=' + encodeURIComponent(value) + '&type=' + encodeURIComponent(keyField.value.trim()), {
            headers: { 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (input.value.trim() !== value) return;
            status.textContent = data.valid
                ? '✓ ' + data.type + ':' + data.id + (data.url ? ' → ' + data.url : '')
                : '✗';
        }).catch(function () { status.textContent = ''; });
    }
    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(probe, 350);
    });
})();
</script>
{/if}
{/block}
