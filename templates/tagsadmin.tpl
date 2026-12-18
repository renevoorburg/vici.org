{extends file="base.tpl"}

{block name=main}
    <main class="margin tagsadmin">
        <h1>{$tagsadmin_title|default:"Tags"}</h1>

        {if $admin_error}<div class="vici-error">{$admin_error|escape}</div>{/if}
        {if $admin_message}<div class="vici-message">{$admin_message|escape}</div>{/if}

        {if $tag_id == -1}
            <p><a href="/tags">← {$tagsadmin_back|default:"all tags"}</a></p>

            <h2>{$tagsadmin_create|default:"New tag"}</h2>
            <form method="post" action="/tags" class="vici-form-grid tagsadmin-create">
                <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                <input type="hidden" name="action" value="create">
                <label class="vici-label" for="create_label">{$tagsadmin_label|default:"label"}</label>
                <input class="vici-input" type="text" id="create_label" name="create_label" maxlength="63" required>
                <label class="vici-label" for="create_lang">{$tagsadmin_lang|default:"language"}</label>
                <select class="vici-select" id="create_lang" name="create_lang">
                    {foreach $create_langs as $cl}
                    <option value="{$cl|escape}"{if $cl == $lang} selected{/if}>{$cl|escape}</option>
                    {/foreach}
                </select>
                <div class="vici-grid-field"><input type="submit" class="vici-btn" value="{$tagsadmin_create_btn|default:"Create tag"}"></div>
            </form>
        {elseif $tag_id > 0}
            <p><a href="/tags">← {$tagsadmin_back|default:"all tags"}</a></p>

            <h2>{$tagsadmin_tag|default:"Tag"} <a href="/tag/{$tag_id|escape}">#{$tag_id|escape}</a> — {$use_count|escape}× {$tagsadmin_in_use|default:"in use"}</h2>

            <p class="vici-hint">{$tagsadmin_labels_intro|default:"A label is not needed in every language. Fields left empty fall back to the value shown in grey. The short description defines the tag; it appears under the title on the tag page."}</p>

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
                            <input class="vici-input vici-input--compact" type="text" id="label_{$l.lang}" name="label_{$l.lang}" value="{$l.row.tl_label|default:''|escape}" placeholder="{$l.display.tl_label|default:''|escape}" maxlength="63">
                        </div>
                        {if $is_admin}
                        <div>
                            <label class="vici-label" for="slug_{$l.lang}">{$tagsadmin_slug|default:"slug"}</label>
                            <input class="vici-input vici-input--compact" type="text" id="slug_{$l.lang}" name="slug_{$l.lang}" value="{$l.row.tl_slug|default:''|escape}" maxlength="63" placeholder="{$l.row.tl_label|default:''|escape}">
                        </div>
                        <div>
                            <label class="vici-label" for="title_{$l.lang}">{$tagsadmin_pagetitle|default:"page title"}</label>
                            <input class="vici-input vici-input--compact" type="text" id="title_{$l.lang}" name="title_{$l.lang}" value="{$l.row.tl_title|default:''|escape}" maxlength="255" placeholder="{$l.row.tl_label|default:''|escape}">
                        </div>
                        {/if}
                        <div>
                            <label class="vici-label" for="descr_{$l.lang}">{$tagsadmin_descr|default:"short description"}</label>
                            <input class="vici-input vici-input--compact" type="text" id="descr_{$l.lang}" name="descr_{$l.lang}" value="{$l.row.tl_descr|default:''|escape}" placeholder="{$l.display.tl_descr|default:''|escape}" maxlength="255">
                        </div>
                        {if $is_admin}
                        <div class="taglang-toggle">
                            <label class="vici-label" for="enabled_{$l.lang}">{$tagsadmin_enabled|default:"theme page"}</label>
                            <label><input type="checkbox" id="enabled_{$l.lang}" name="enabled_{$l.lang}" {if $l.row && $l.row.tl_enabled}checked{/if}> {$tagsadmin_enabled_label|default:"show /tag page"}</label>
                            {if $l.row && $l.row.tl_text && $l.row.tl_enabled && $l.row.tl_slug}
                            <a class="vici-btn vici-btn--compact" href="/tag/{$l.row.tl_slug|escape:'url'}">{$tagsadmin_view|default:"view"}</a>
                            {/if}
                        </div>
                        {/if}
                    </div>
                    {if $is_admin}
                    <label class="vici-label" for="text_{$l.lang}">{$tagsadmin_text|default:"theme page text"}</label>
                    <textarea class="vici-input tag-editor" id="text_{$l.lang}" name="text_{$l.lang}" rows="8">{$l.row.tl_text|default:''|escape}</textarea>
                    {/if}
                </fieldset>
                {/foreach}
                <p class="vici-hint">{if $is_admin}{$tagsadmin_label_hint|default:"An empty label removes that language version. Clearing the slug of an existing language removes its theme page URL and frees the slug; a new language with an empty slug gets one derived from the label. A theme page is shown only where a slug and text are present and the toggle is on. The optional page title replaces the tag label as the page heading."}{else}{$tagsadmin_label_hint_trusted|default:"An empty label removes that language version."}{/if}</p>
                <input type="submit" class="vici-btn" value="{$tagsadmin_save|default:"Save labels"}">
            </form>

            {if $is_trusted}
            <section class="tagsadmin-section">
                <h3>{$tagsadmin_images|default:"Images"}</h3>
                <form method="post" action="/tags">
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                    <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                    <input type="hidden" name="action" value="save_images">
                    <label><input type="checkbox" id="img_strict" name="img_strict" {if $tag.tag_img_strict}checked{/if}> {$tagsadmin_img_strict|default:"only show images carrying this tag"}</label>
                    <p class="vici-hint">{$tagsadmin_img_strict_hint|default:"When on, the tag page only shows images that carry the tag themselves — in the highlights, the look-around slideshow and the marker image. When off, images of any tagged place may appear."}</p>
                    <input type="submit" class="vici-btn" value="{$tagsadmin_save_images|default:"Save images"}">
                </form>
                {if $is_admin}
                <form method="post" action="/tags" onsubmit="return confirm('{$tagsadmin_tag_all_images_confirm|default:"Give this tag to all images of tagged places?"|escape:'html'}');">
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                    <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                    <input type="hidden" name="action" value="tag_all_images">
                    <p class="vici-hint">{$tagsadmin_tag_all_images_hint|default:"Adds this tag to every image attached to a tagged place — as if you tagged each image on its own page. There is no bulk undo."}</p>
                    <input type="submit" class="vici-btn vici-btn--danger" value="{$tagsadmin_tag_all_images|default:"Give all images this tag"} ({$taggable_images|default:0})"{if !$taggable_images} disabled{/if}>
                </form>
                {/if}
            </section>
            {/if}

            {if $is_admin}
            <section class="tagsadmin-section">
                <h3>{$tagsadmin_promo|default:"Homepage"}</h3>
                <form method="post" action="/tags">
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                    <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                    <input type="hidden" name="action" value="save_promo">
                    <label><input type="checkbox" id="tag_promo" name="tag_promo" {if $tag.tag_promo}checked{/if}> {$tagsadmin_promo_label|default:"promote this tag on the homepage"}</label>
                    <p class="vici-hint">{$tagsadmin_promo_hint|default:"When on, this tag rotates in the promo box on the homepage between the selection and the highlights, linking to its theme page."}</p>
                    <input type="submit" class="vici-btn" value="{$tagsadmin_save_promo|default:"Save promotion"}">
                </form>
            </section>

            <section class="tagsadmin-section">
                <h3>{$tagsadmin_ld|default:"Linked data"}</h3>
                <form method="post" action="/tags">
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                    <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                    <input type="hidden" name="action" value="save_predicate">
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
            </section>

            <section class="tagsadmin-section">
                <h3>{$tagsadmin_merge|default:"Merge into another tag"}</h3>
                <form method="post" action="/tags" onsubmit="return confirm('{$tagsadmin_merge_confirm|default:"Merge this tag into the target and delete it?"|escape:'html'}');">
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                    <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                    <input type="hidden" name="action" value="merge">
                    <input class="vici-input vici-input--compact" type="number" name="merge_into" min="1" placeholder="tag id">
                    <input type="submit" class="vici-btn" value="{$tagsadmin_merge_btn|default:"Merge"}">
                </form>
                <form method="post" action="/tags" onsubmit="return confirm('{$tagsadmin_delete_confirm|default:"Delete this tag and all its links?"|escape:'html'}');">
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                    <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                    <input type="hidden" name="action" value="delete">
                    <input type="submit" class="vici-btn vici-btn--danger" value="{$tagsadmin_delete|default:"Delete tag"}">
                </form>
            </section>
            {/if}
            {if !$is_admin && $use_count == 0}
            <section class="tagsadmin-section">
                <h3>{$tagsadmin_delete|default:"Delete tag"}</h3>
                <form method="post" action="/tags" onsubmit="return confirm('{$tagsadmin_delete_confirm_unused|default:"Delete this tag?"|escape:'html'}');">
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                    <input type="hidden" name="tag_id" value="{$tag_id|escape}">
                    <input type="hidden" name="action" value="delete">
                    <input type="submit" class="vici-btn vici-btn--danger" value="{$tagsadmin_delete|default:"Delete tag"}">
                </form>
            </section>
            {/if}
        {else}
            <nav class="edit-menu"><a href="/tags?new=1">{$tagsadmin_create|default:"New tag"}</a></nav>

            {if $is_admin}
            <section class="tagsadmin-section">
                <h3>{$tagsadmin_cache|default:"Related tags"}</h3>
                <form method="post" action="/tags">
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                    <input type="hidden" name="action" value="clear_related_cache">
                    <input type="submit" class="vici-btn vici-btn--compact" value="{$tagsadmin_cache_btn|default:"Rebuild related-tag caches"}">
                    <span class="vici-hint">{$tagsadmin_cache_hint|default:"Related tags on /tag pages are file-cached; this clears the cache so they regenerate on the next view."}</span>
                </form>
            </section>
            {/if}

            <div class="table-scroll">
            <table class="stats-table{if !$is_admin} tags-overview{/if}">
                <thead>
                    <tr>
                        {if $is_admin}<th>id</th>{/if}
                        <th>{$tagsadmin_tag|default:"Tag"}</th>
                        <th>{$tagsadmin_descr_col|default:"descriptions"}</th>
                        {if $is_admin}<th>{$tagsadmin_titles_col|default:"titles"}</th>{/if}
                        <th>{$tagsadmin_uses|default:"uses"}</th>
                        {if $is_admin}<th>predicate → object</th>{/if}
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                {foreach $tags as $t}
                    <tr>
                        {if $is_admin}
                        <td><a href="/tag/{$t.tag_id|escape}" title="{$tagsadmin_view_tag|default:"view tag page"}">{$t.tag_id|escape}</a></td>
                        <td>{$t.labels|default:''|escape}</td>
                        {else}
                        <td>
                            <ul class="identifier-list"><li class="pill-tag"><a class="tag-pill" href="{$t.page_url|escape}">{if $t.main.tl_label}{$t.main.tl_label|escape}{else}#{$t.tag_id|escape}{/if}</a></li></ul>
                            {if $t.main.tl_lang}<span class="tag-lang">{$t.main.tl_lang|escape}</span>{/if}
                            {if $t.others}
                            <details class="tag-langs-more">
                                <summary>+{$t.others|@count|escape}</summary>
                                {foreach $t.others as $o}
                                <div class="tag-lang-row">
                                    <ul class="identifier-list"><li class="pill-tag"><a class="tag-pill" href="{$o.page_url|escape}">{$o.tl_label|escape}</a></li></ul>
                                    <span class="tag-lang">{$o.tl_lang|escape}</span>
                                    {if $o.tl_descr}<span class="tag-lang-descr">{$o.tl_descr|escape}</span>{/if}
                                </div>
                                {/foreach}
                            </details>
                            {/if}
                        </td>
                        {/if}
                        {if $is_admin}<td>{$t.descriptions|default:''|escape}</td>{else}<td>{$t.main.tl_descr|default:''|escape}</td>{/if}
                        {if $is_admin}<td>{$t.titles|default:''|escape}</td>{/if}
                        <td class="tag-uses">{$t.use_count|escape}</td>
                        {if $is_admin}<td>{if $t.tag_predicate}{$t.tag_predicate|escape} → {$t.tag_object|escape}{/if}</td>{/if}
                        <td>
                            <a class="tag-add-toggle tag-edit-pill" href="/tags?id={$t.tag_id|escape}" title="{$tagsadmin_edit|default:"edit"|escape}" aria-label="{$tagsadmin_edit|default:"edit"|escape}">✎</a>
                            {if $t.use_count == 0}
                            <form method="post" action="/tags" class="tag-del-form" onsubmit="return confirm('{$tagsadmin_delete_confirm_unused|default:"Delete this tag?"|escape:'html'}');">
                                <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                                <input type="hidden" name="tag_id" value="{$t.tag_id|escape}">
                                <input type="hidden" name="action" value="delete">
                                <button type="submit" class="tag-del-btn" title="{$tagsadmin_delete|default:"Delete tag"|escape}" aria-label="{$tagsadmin_delete|default:"Delete tag"|escape}"><svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 4h12M5.5 4V2.5a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1V4m3 0l-.8 9.1a1 1 0 0 1-1 .9H4.3a1 1 0 0 1-1-.9L2.5 4"/><path d="M6.5 7v4M9.5 7v4"/></svg></button>
                            </form>
                            {/if}
                        </td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
            </div>
        {/if}
    </main>
{/block}

{block name=footerscripts}
    {if $tag_id > 0 && $is_admin}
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
