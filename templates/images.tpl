{extends file="base.tpl"}

{block name=stylesheets}
    <link rel="stylesheet" href="/css/images.css?v={assetv file='/css/images.css'}">
{/block}

{block name=main}
<main class="library" data-folder="{$folder|escape}" data-csrf="{$csrf_token|escape}"
      data-suggestions="{$suggestions|@json_encode|escape}"
      data-empty="{$lib_no_places|default:"No places found"}"
      data-failed="{$lib_failed|default:"Something went wrong. Please try again."}"
      data-changed="{$lib_changed|default:"The selection changed. Reload the page and check the links."}"
      data-zoom="{$lib_zoom|default:"Zoom in to see nearby places"}"
      data-matches="{$lib_matches|default:"Search results"}"
      data-same="{$lib_same|default:"Already linked"}"
      data-open="{$lib_open|default:"View place"}"
      data-focus="{$lib_focus|default:"Show on map"}"
      data-choose="{$lib_choose|default:"Choose place"}"
      data-done="{$lib_done|default:"Photos linked"}"
      data-unlink="{$lib_unlink_confirm|default:"Remove this link?"}"
      data-undo="{$lib_undo|default:"Undo"}"
      data-undone="{$lib_undone|default:"Links removed"}"
      data-description-changed="{$lib_description_changed|default:"The description was changed in the meantime. Copy your text and reload the page."}"
      data-tagged="{$lib_tagged|default:"Tags updated"}"
      data-same-tags="{$lib_same_tags|default:"Already tagged"}"
      data-tags-undone="{$lib_tags_undone|default:"Tag changes undone"}"
      data-remove-from="{$lib_remove_from|default:"Remove from the selected photos"}"
      data-keep-tag="{$lib_keep_tag|default:"Do not remove"}"
      data-all-tags="{$lib_all_tags|default:"Show all tags"}">
    <div class="library-bar">
        <h1>{$library_menu|default:"Photo library"}</h1>
        <nav class="library-crumbs">
            {foreach $crumbs as $crumb}
            <a href="{$crumb.url|escape}">{$crumb.name|escape}</a>
            {/foreach}
        </nav>
        <form method="get" action="/images" class="library-search">
            <input type="hidden" name="folder" value="{$folder|escape}">
            <input type="hidden" name="status" value="{$status|escape}">
            {if !$recursive}<input type="hidden" name="scope" value="direct">{/if}
            {if $tagged ne ''}<input type="hidden" name="tagged" value="{$tagged}">{/if}
            {foreach $filter_groups as $group}{if $group.value ne ''}<input type="hidden" name="{$group.target}" value="{$group.value|escape}">{/if}{/foreach}
            <input type="search" class="vici-input" name="find" maxlength="100" value="{$find|escape}"
                   placeholder="{$lib_search|default:"Title, file, creator or tag"}" aria-label="{$lib_search}">
            <button class="vici-btn">{$search_placeholder|default:"search"}</button>
        </form>
    </div>
    <div id="library-message" role="status" hidden></div>
    <div class="library-body">
        <aside class="library-tree">
            <details open>
                <summary>{$lib_folders|default:"Folders"} ({$folders|@count})</summary>
                <div class="library-folders">
                    {if $crumbs|@count > 1}
                        <a href="{$crumbs[count($crumbs)-2].url|escape}">&larr; {$lib_parent|default:"Parent folder"}</a>
                        {if $next_folder_url}
                        <a class="library-next-folder" href="{$next_folder_url|escape}" title="{$nextFolder|escape}">{$lib_next_folder|default:"Next folder"} &rarr;</a>
                        {/if}
                    {/if}
                    {foreach $folders as $name=>$child}
                    <a href="{$child.url|escape}" title="{$name|escape}">
                        <span>{$name|escape}</span><small>{$child[$status]}</small>
                    </a>
                    {/foreach}
                </div>
            </details>
        </aside>
        <section class="library-photos">
            <div class="library-filters">
                {foreach $filters as $key=>$filter}
                <a href="{$filter.url|escape}" {if $status == $key}aria-current="page"{/if}>{$filter.label|escape} <b>{$totals[$key]}</b></a>
                {/foreach}
                {if $folders && $folder ne ''}
                    <a class="library-scope" href="{$scope_url|escape}">{if $recursive}{$lib_direct|default:"Only this folder"}{else}{$lib_recursive|default:"Include subfolders"}{/if}</a>
                {/if}
            </div>
            <form action="/images" method="get" class="search-filters" data-remove-title="{$search_remove_filter|default:"Remove filter"|escape}">
                <input type="hidden" name="folder" value="{$folder|escape}">
                <input type="hidden" name="status" value="{$status|escape}">
                <input type="hidden" name="find" value="{$find|escape}">
                {if !$recursive}<input type="hidden" name="scope" value="direct">{/if}
                {if $tagged ne ''}<input type="hidden" name="tagged" value="{$tagged}">{/if}
                <nav class="library-tagged" aria-label="{$tags_label|default:"Tags"}">
                    <span>{$tags_label|default:"Tags"}:</span>
                    {foreach $tagged_filters as $key=>$filter}
                    <a href="{$filter.url|escape}"{if $tagged_current === $key} aria-current="true"{/if}>{$filter.label|escape}{if $key ne ''} <b>{$taggedTotals[$key]}</b>{/if}</a>
                    {/foreach}
                </nav>
                {if $find ne ''}
                <ul class="identifier-list library-find">
                    <li>{$search_term_label|default:"Search term"}: {$find|escape} <a class="tag-pill-remove" href="{$clear|escape}" title="{$search_remove_filter|default:"Remove filter"|escape}" aria-label="{$search_remove_filter|default:"Remove filter"|escape}: {$find|escape}">&times;</a></li>
                </ul>
                {/if}
                {include file="include/filter_groups.tpl" groups=$filter_groups}
                <button class="vici-btn">{$search_placeholder|default:"search"}</button>
            </form>
            {include file="include/filter_options.tpl"}
            {if $unknown_filters ne ''}<p class="vici-error" role="status">{$search_unknown|default:"Unknown filter"}: {$unknown_filters|escape}</p>{/if}
            {if $images}
            <div class="library-actions">
                <label title="{$lib_shift|default:"Shift-click to select a range"}"><input type="checkbox" id="select-page"> {$lib_page|default:"Select this page"}</label>
                <span aria-live="polite"><b id="selection-count">0</b> {$lib_selected|default:"selected"}</span>
                <a class="library-jump" href="#place-panel">{$lib_panel|default:"Place or tags"} &rarr;</a>
                <nav>
                    {if $page > 1}<a href="{$previous|escape}" aria-label="{$lib_prev|default:"Previous"}">&larr;</a>{/if}
                    {$page} / {$pages}
                    {if $page < $pages}<a href="{$next|escape}" aria-label="{$lib_next|default:"Next"}">&rarr;</a>{/if}
                </nav>
            </div>
            <div class="library-grid">
                {foreach $images as $id=>$img}
                <article data-id="{$id}" data-links="{$img.links|escape}" data-tags="{','|implode:$img.tags}" data-path="{$img.url|escape}">
                    <label title="{$img.img_path|escape}">
                        <input type="checkbox" value="{$id}" aria-label="{$img.file|escape}">
                        <img loading="lazy" src="https://images.vici.org/crop/w220xh124{$img.url|escape}" alt="{$img.imgd_title|escape}">
                        <span>{$img.file|escape}</span>
                    </label>
                    <button type="button" class="library-expand" aria-label="{$lib_preview|default:"Enlarge photo"}" title="{$lib_preview}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10V3h7M14 3h7v7M3 14v7h7M14 21h7v-7"/></svg>
                    </button>
                    <div class="library-detail" hidden>
                        <a class="vici-link" href="/image/{$id}" target="_blank" rel="noopener">#{$id} &middot; {$img.imgd_title|escape} &#8599;</a>
                        <p>{$img.imgd_creator|escape}</p>
                        <p class="library-description">{$img.imgd_description|escape}</p>
                        <button type="button" class="tag-add-toggle library-describe" aria-label="{$edit_description_label|default:"Edit description"}" title="{$edit_description_label|default:"Edit description"}">&#9998;</button>
                        <small>{$img.img_path|escape}</small>
                        {foreach $img.places as $placeId=>$name}
                        <div class="library-photo-place"><a class="vici-link" href="/vici/{$placeId}" target="_blank" rel="noopener">{$name|escape} &#8599;</a> <button type="button" data-site="{$placeId}" data-name="{$name|escape}">{$lib_unlink|default:"Unlink"}</button></div>
                        {/foreach}
                    </div>
                    {if $img.places}<small class="library-linked">&#10003; {$img.places|@count}</small>{/if}
                </article>
                {/foreach}
            </div>
            {if $pages > 1}
            <nav class="library-pages">
                {if $page > 1}<a href="{$previous|escape}" rel="prev">&larr; {$lib_prev|default:"Previous"}</a>{/if}
                <span>{$page} / {$pages}</span>
                {if $page < $pages}<a href="{$next|escape}" rel="next">{$lib_next|default:"Next"} &rarr;</a>{/if}
            </nav>
            {/if}
            {else}
                <p class="library-empty">{$lib_empty|default:"No photos match these filters."}</p>
            {/if}
        </section>
        <aside id="place-panel">
            <div class="library-tabs" role="tablist">
                <button type="button" role="tab" id="tab-place" aria-controls="panel-place" aria-selected="true">{$lib_tab_place|default:"Place"}</button>
                <button type="button" role="tab" id="tab-tags" aria-controls="panel-tags" aria-selected="false" tabindex="-1">{$tags_label|default:"Tags"}</button>
            </div>
            <div id="panel-tags" role="tabpanel" aria-labelledby="tab-tags" hidden>
                <h2>{$lib_selection_tags|default:"Tags of the selected photos"} <span id="tagged-count"></span></h2>
                <p class="vici-hint">{$lib_tags_hint|default:"Green tags are added, red ones removed. Green tags stay ready for the next photos, also on other pages and in other folders."}</p>
                <form class="search-filters" id="tag-picker" data-remove-title="{$item_tag_remove|default:"Remove tag"|escape}">
                    {include file="include/filter_groups.tpl" groups=$tagging_groups}
                </form>
                <button type="button" class="vici-btn" id="tag-photos" disabled>{$lib_tag_photos|default:"Update tags"} <span></span></button>
                <p class="vici-error" role="alert"></p>
            </div>
            <div id="panel-place" role="tabpanel" aria-labelledby="tab-place">
            <h2>{$lib_places|default:"Choose a place"}</h2>
            <form class="library-search" id="place-search">
                <input class="vici-input" type="search" maxlength="100" required placeholder="{$lib_term|default:"Place name or Vici ID"}" aria-label="{$lib_term}">
                <button class="vici-btn">{$search_placeholder|default:"search"}</button>
            </form>
            <div id="place-map" tabindex="0"></div>
            <p class="vici-hint" id="map-note"></p>
            <div id="link-panel">
                <div id="target-site" aria-live="polite">{$lib_instruction|default:"Select photos and choose a specific monument on the map or in the list."}</div>
                <button class="vici-btn" id="review" disabled>{$lib_link|default:"Link photos"} <span></span></button>
            </div>
            <div id="search-results" aria-live="polite"></div>
            {if $suggestions}
            <h3>{$lib_references|default:"Linked photos in this folder"}</h3>
            <div id="folder-places"></div>
            {/if}
            </div>
        </aside>
    </div>
    <dialog id="preview" aria-label="{$lib_preview}">
        <div class="preview-frame"><img alt=""></div>
        <div class="preview-controls">
            <button id="preview-prev" aria-label="{$lib_prev|default:"Previous"}">&larr;</button>
            <label><input id="preview-check" type="checkbox"> {$lib_select|default:"Select photo"}</label>
            <button id="preview-next" aria-label="{$lib_next|default:"Next"}">&rarr;</button>
            <button class="close-dialog">{$lib_close|default:"Close"}</button>
        </div>
        <div id="preview-tags">
            <h3>{$tags_label|default:"Tags"}</h3>
            <ul class="identifier-list">
                {include file="include/image_tag_editor.tpl" tag_action="/api/image-tags" preview_editor=true}
            </ul>
            <span role="status"></span>
        </div>
        <div id="preview-detail"></div>
        <form id="describe-form" hidden>
            <textarea class="vici-textarea" name="description" rows="5" maxlength="10000" aria-label="{$description_label|default:"Description"}"></textarea>
            <button class="vici-btn">{$item_tag_save|default:"Save"}</button>
            <button type="reset">{$lib_cancel|default:"Cancel"}</button>
            <span class="vici-error" role="alert"></span>
        </form>
    </dialog>
    <dialog id="confirm-link" aria-labelledby="confirm-title">
        <h2 id="confirm-title">{$lib_confirm|default:"Confirm links"}</h2>
        <p id="confirm-summary"></p>
        <p class="vici-hint">{$lib_keep|default:"Existing links and default photos will be preserved."}</p>
        <div class="preview-controls">
            <button class="close-dialog">{$lib_cancel|default:"Cancel"}</button>
            <button class="vici-btn" id="save-links">{$lib_link|default:"Link photos"}</button>
        </div>
        <p class="vici-error" role="alert"></p>
    </dialog>
</main>
{/block}

{block name=footerscripts}
    <script src="/js/tag-editor.js?v={assetv file='/js/tag-editor.js'}"></script>
    <script src="/js/search.js?v={assetv file='/js/search.js'}"></script>
    <script src="/js/images.js?v={assetv file='/js/images.js'}"></script>
{/block}
