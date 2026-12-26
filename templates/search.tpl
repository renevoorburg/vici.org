{extends file="base.tpl"}

{block name=metadata}
    <meta name="robots" content="noindex,follow">
{/block}

{block name=stylesheets}
    <link rel="stylesheet" href="/js/photoswipe/dist/photoswipe.css">
    <link rel="stylesheet" href="/js/photoswipe-dynamic-caption-plugin/photoswipe-dynamic-caption-plugin.css">
{/block}

{block name=main}
    <main class="tagpage-home">
        <div class="tagpage-leftcol">
            <div class="tagpage-intro search-intro">
                {include file="include/close_home.tpl"}
                <div class="tagpage-intro-inner">
                    <h1>{$search_heading|default:"Search places"}</h1>
                    <form action="/search" method="get" class="search-filters" id="search-filters" data-remove-title="{$search_remove_filter|default:"Remove filter"|escape}">
                        <div class="search-fields">
                            <input type="search" name="q" value="{$query|escape}" maxlength="200" placeholder="{$search_term_label|default:"Search term"|escape}" aria-label="{$search_term_label|default:"Search term"|escape}">
                            <select name="type" aria-label="{$search_type_label|default:"Type of place"|escape}">
                                <option value="">{$search_all_types|default:"all types"}</option>
                                {foreach $types as $name => $label}
                                <option value="{$name|escape}"{if $name == $type_name} selected{/if}>{$label|escape}</option>
                                {/foreach}
                            </select>
                            <button type="submit">{$search_submit|default:"search"}</button>
                        </div>
                        {foreach $filter_groups as $group}
                        <ul class="identifier-list search-tags" data-target="{$group.target}" data-options="{$group.list}" data-label="{$group.label|escape}" data-pill="{$group.pill}{if $group.excludes} search-chip--not{/if}">
                            {foreach $group.chips as $chip}
                            <li class="{$group.pill}{if $group.excludes} search-chip--not{/if}" data-slug="{$chip.slug|escape}" title="{$group.label|escape}: {$chip.label|escape}">
                                <span class="visually-hidden">{$group.label|escape}: </span>{$chip.label|escape}
                                <a class="tag-pill-remove" href="{$chip.remove_url|escape}" title="{$search_remove_filter|default:"Remove filter"|escape}" aria-label="{$search_remove_filter|default:"Remove filter"|escape}: {$chip.label|escape}">&times;</a>
                            </li>
                            {/foreach}
                            <li class="pill-tag-add">
                                <details class="search-add">
                                    <summary class="tag-add-toggle{if $group.excludes} search-toggle--not{/if}">{if $group.excludes}−{else}+{/if} {$group.label|escape}</summary>
                                    <div class="tag-add-form">
                                        <input type="text" name="add-{$group.target}" class="tag-add-input" list="{$group.list}" autocomplete="off" maxlength="63" placeholder="{$group.placeholder|escape}" aria-label="{$group.label|escape}">
                                        <div class="tag-add-suggestions" id="suggest-{$group.target}" role="listbox"></div>
                                    </div>
                                </details>
                                <input type="hidden" name="{$group.target}" value="{$group.value|escape}">
                            </li>
                        </ul>
                        {/foreach}
                        {foreach $filter_options as $id => $options}
                        <datalist id="{$id}">
                            {foreach $options as $option}
                            <option value="{$option.label|escape}" data-slug="{$option.slug|escape}"{if !empty($option.aliases)} data-aliases="{$option.aliases|json_encode|escape}"{/if}></option>
                            {/foreach}
                        </datalist>
                        {/foreach}
                    </form>
                    {if !empty($unknown_filters)}<p class="vici-error" role="status">{$search_unknown|default:"Unknown filter"}: {$unknown_filters|escape}</p>{/if}
                </div>
            </div>
            {if $total > 0}<div id="map"></div>{/if}
            <div class="tagpage-results" id="results">
                {if !empty($tag_pages)}
                <div class="search-themes">
                    <h2>{$search_tagpages_label|default:"Theme pages"}</h2>
                    <ul class="site-results">
                        {foreach $tag_pages as $tp}
                        <li>
                            <div class="site-result">
                                <span class="marker-icon marker-icon--tag" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg></span>
                                <div class="site-result-text">
                                    <h3><a href="/tag/{$tp.slug|escape:'url'}">{$tp.display|escape}</a>{if $tp.display_lang ne $sessionLanguage} <span class="tag-lang">({$tp.display_lang})</span>{/if}</h3>
                                    {if $tp.descr}<p>{$tp.descr|escape}</p>{/if}
                                </div>
                                {if $tp.img}
                                <a href="/tag/{$tp.slug|escape:'url'}" class="site-result-photo" tabindex="-1" aria-hidden="true"><img src="https://images.vici.org/crop/w220xh124{$tp.img|escape}" width="220" height="124" loading="lazy" alt=""></a>
                                {/if}
                            </div>
                        </li>
                        {/foreach}
                    </ul>
                </div>
                {/if}
                {if $total > 0}
                <h2>{$search_results_label|default:"Found places"} ({$total})</h2>
                {if $page_count > 1}<p class="vici-hint">{$range_label|escape}</p>{/if}
                {include file="include/site_results.tpl" sites=$sites}
                {include file="include/pager.tpl"}
                {elseif $is_search}
                <p class="vici-hint">{$search_none|default:"No places found"}</p>
                {else}
                <p class="vici-hint">{$search_start|default:"Enter a search term, or choose a type, tag or identifier."}</p>
                {/if}
            </div>
        </div>
        {if $total > 0}
        <div class="highlights-column">
            <div class="highlights-scroll">
                <div id="selectionbox-content">
                    <!-- dynamic selection -->
                </div>
                <div class="highlights-content">
                    <h2>{$highlights_title|default:"On this map"}:</h2>
                    <div id="highlights-items" class="space-y-3"></div>
                </div>
            </div>
        </div>
        {/if}
    </main>
{/block}

{block name=footerscripts}
    <script src="/js/search.js?v={assetv file='/js/search.js'}"></script>
    {if $total > 0}
    <script>
        window.searchFilter = '{$search_filter|escape:'javascript'}';
    </script>
    <script src="/js/mapsidebar.js?v={assetv file='/js/mapsidebar.js'}"></script>
    <script src="/js/footer-tag.js?v={assetv file='/js/footer-tag.js'}"></script>
    {/if}
{/block}
