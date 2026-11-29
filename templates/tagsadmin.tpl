{extends file="base.tpl"}

{block name=main}
    <main class="tagsadmin">
        <h1>{$tagsadmin_title|default:"Tags"}</h1>

        {if $admin_error}<div class="vici-error">{$admin_error|escape}</div>{/if}
        {if $admin_message}<div class="vici-message">{$admin_message|escape}</div>{/if}

        {if $tag_id > 0}
            <p><a href="/tags">← {$tagsadmin_back|default:"all tags"}</a></p>

            <h2>{$tagsadmin_tag|default:"Tag"} #{$tag_id|escape} — {$use_count|escape}× {$tagsadmin_in_use|default:"in use"}</h2>

            <form method="post" action="/tags">
                <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                <input type="hidden" name="action" value="save_labels">

                {foreach $tag_langs as $l}
                <fieldset class="taglang-block">
                    <legend>{$l.lang|escape}</legend>
                    <div class="taglang-fields">
                        <div>
                            <label class="vici-label" for="label_{$l.lang}">{$tagsadmin_label|default:"label"}</label>
                            <input class="vici-input vici-input--compact" type="text" id="label_{$l.lang}" name="label_{$l.lang}" value="{$l.row.tl_label|default:''|escape}" maxlength="63">
                        </div>
                        <div>
                            <label class="vici-label" for="slug_{$l.lang}">{$tagsadmin_slug|default:"slug"}</label>
                            <input class="vici-input vici-input--compact" type="text" id="slug_{$l.lang}" name="slug_{$l.lang}" value="{$l.row.tl_slug|default:''|escape}" maxlength="63" placeholder="{$l.row.tl_label|default:''|escape}">
                        </div>
                        <div>
                            <label class="vici-label" for="descr_{$l.lang}">{$tagsadmin_descr|default:"short description"}</label>
                            <input class="vici-input vici-input--compact" type="text" id="descr_{$l.lang}" name="descr_{$l.lang}" value="{$l.row.tl_descr|default:''|escape}" maxlength="255">
                        </div>
                        <div class="taglang-toggle">
                            <label class="vici-label" for="enabled_{$l.lang}">{$tagsadmin_enabled|default:"theme page"}</label>
                            <label><input type="checkbox" id="enabled_{$l.lang}" name="enabled_{$l.lang}" {if !$l.row || $l.row.tl_enabled}checked{/if}> {$tagsadmin_enabled_label|default:"show /tag page"}</label>
                            {if $l.row && $l.row.tl_text && $l.row.tl_enabled}
                            <a class="vici-btn vici-btn--compact" href="/tag/{$l.row.tl_slug|escape:'url'}">{$tagsadmin_view|default:"view"}</a>
                            {/if}
                        </div>
                    </div>
                    <label class="vici-label" for="text_{$l.lang}">{$tagsadmin_text|default:"theme page text"}</label>
                    <textarea class="vici-input tag-editor" id="text_{$l.lang}" name="text_{$l.lang}" rows="8">{$l.row.tl_text|default:''|escape}</textarea>
                </fieldset>
                {/foreach}
                <p class="vici-hint">{$tagsadmin_label_hint|default:"An empty label removes that language version. The slug defaults to the label; a theme page is shown only where text is present and the toggle is on."}</p>
                <input type="submit" class="vici-btn" value="{$tagsadmin_save|default:"Save labels"}">
            </form>

            <form method="post" action="/tags">
                <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                <input type="hidden" name="action" value="save_predicate">
                <h3>{$tagsadmin_ld|default:"Linked data"}</h3>
                <label class="vici-label" for="predicate">{$tagsadmin_predicate|default:"Predicate (managed vocabulary)"}</label>
                <select class="vici-select" id="predicate" name="predicate">
                    <option value="">—</option>
                    {foreach $predicates as $p}
                    <option value="{$p.tp_predicate|escape}" {if $tag.tag_predicate == $p.tp_predicate}selected{/if}>{$p.tp_predicate|escape}{if $p.tp_note} ({$p.tp_note|escape}){/if}</option>
                    {/foreach}
                </select>
                <label class="vici-label" for="object">{$tagsadmin_object|default:"Object (http(s) URI)"}</label>
                <input class="vici-input" type="text" id="object" name="object" value="{$tag.tag_object|default:''|escape}">
                <input type="submit" class="vici-btn" value="{$tagsadmin_save_ld|default:"Save linked data"}">
            </form>

            <form method="post" action="/tags">
                <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                <input type="hidden" name="action" value="merge">
                <h3>{$tagsadmin_merge|default:"Merge into another tag"}</h3>
                <input class="vici-input vici-input--compact" type="number" name="merge_into" min="1" placeholder="tag id">
                <input type="submit" class="vici-btn" value="{$tagsadmin_merge_btn|default:"Merge"}">
            </form>

            <form method="post" action="/tags" onsubmit="return confirm('{$tagsadmin_delete_confirm|default:"Delete this tag and all its links?"|escape:'html'}');">
                <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                <input type="hidden" name="action" value="delete">
                <input type="submit" class="vici-btn" value="{$tagsadmin_delete|default:"Delete tag"}">
            </form>
        {else}
            <table class="stats-table">
                <thead>
                    <tr>
                        <th>id</th>
                        <th>{$tagsadmin_labels|default:"labels"}</th>
                        <th>{$tagsadmin_descr_col|default:"descriptions"}</th>
                        <th>{$tagsadmin_uses|default:"uses"}</th>
                        <th>predicate → object</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                {foreach $tags as $t}
                    <tr>
                        <td>{$t.tag_id|escape}</td>
                        <td>{$t.labels|default:''|escape}</td>
                        <td>{$t.descriptions|default:''|escape}</td>
                        <td>{$t.use_count|escape}</td>
                        <td>{if $t.tag_predicate}{$t.tag_predicate|escape} → {$t.tag_object|escape}{/if}</td>
                        <td><a class="vici-btn vici-btn--compact" href="/tags?id={$t.tag_id|escape}">{$tagsadmin_edit|default:"edit"}</a></td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
        {/if}
    </main>
{/block}

{block name=footerscripts}
    {if $tag_id > 0}
    <script src="/vendor/ckeditor/ckeditor/ckeditor.js"></script>
    <script>
        document.querySelectorAll('textarea.tag-editor').forEach(function (el) {
            CKEDITOR.replace(el.id, {
                customConfig: '/ckeditor/config.js',
                height: "220",
                stylesSet : 'my_styles',
                toolbar: [
                    [ 'Undo', 'Redo' ], [ 'Format'],
                    [ 'Bold', 'Italic', '-', 'NumberedList', 'BulletedList'],
                    [ 'Link', 'Unlink'] , [ 'Source']
                ]
            });
        });
    </script>
    {/if}
{/block}
