{extends file="base.tpl"}

{block name=metadata}
    <meta name="description" content="{$meta_description|escape}">
    {if $meta_robots|default:''}
    <meta name="robots" content="{$meta_robots|escape}">
    {/if}
    <link rel="canonical" href="{$canonical_url|escape}">
    {foreach $hreflang_alternates|default:[] as $alt}
    <link rel="alternate" hreflang="{$alt.lang|escape}" href="{$alt.url|escape}">
    {/foreach}
    <meta property="og:type" content="{$og_type|default:"article"}">
    <meta property="og:site_name" content="Vici.org">
    <meta property="og:title" content="{$title|escape}">
    <meta property="og:description" content="{$meta_description|escape}">
    <meta property="og:url" content="{$canonical_url|escape}">
    <meta property="og:locale" content="{$og_locale|escape}">
    {if $og_image}
    <meta property="og:image" content="{$og_image|escape}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{$og_image|escape}">
    {else}
    <meta name="twitter:card" content="summary">
    {/if}
    <meta name="twitter:title" content="{$title|escape}">
    <meta name="twitter:description" content="{$meta_description|escape}">
    {if $article_modified}
    <meta property="article:modified_time" content="{$article_modified|escape}">
    {/if}
    {if $jsonld}
    <script type="application/ld+json">{$jsonld}</script>
    {/if}
{/block}

{block name=stylesheets}
    <link rel="stylesheet" href="/js/photoswipe/dist/photoswipe.css">
    <link rel="stylesheet" href="/js/photoswipe-dynamic-caption-plugin/photoswipe-dynamic-caption-plugin.css">
{/block}

{block name=main}
    <main class="tagpage-home">
        <div class="tagpage-leftcol">
            <div class="tagpage-intro{if $tag_banner_img} tagpage-intro--img{/if}">
                {if $tag_banner_img}
                <img class="tagpage-intro-img" src="https://images.vici.org/size/w1600{$tag_banner_img|escape}" alt="">
                <div class="promo-shade"></div>
                {/if}
                <a href="/" class="selection-close" title="{$close|default:"Close"}" aria-label="{$close|default:"Close"}"><svg viewBox="0 0 18 18" width="18" height="18" aria-hidden="true"><circle cx="9" cy="9" r="8.5" fill="rgba(0,0,0,0.5)"/><path d="M5.5 5.5l7 7M12.5 5.5l-7 7" stroke="#fff" stroke-width="1.6" stroke-linecap="round" fill="none"/></svg></a>
                <div class="tagpage-intro-inner">
                    <h1>{if $tag_is_auto && $tag_prefix|default:''}{$tag_prefix|escape} <span class="tag-heading-pill">{$tag_title|escape}</span>{else}{$tag_title|escape}{/if}</h1>
                    {if $tag_descr}<p class="tag-descr">{$tag_descr|escape}</p>{/if}
                </div>
            </div>
            <div id="map"></div>
            {if $can_add_tags}
            <p class="tag-hint"><strong>{$tag_hint_lead|escape}</strong> <span class="tag-hint-pencil" aria-hidden="true">✎</span> {$tag_hint_pre|escape} <span class="tag-hint-pill">{$tag_pill_label|escape}</span></p>
            {/if}
            {if $tag_is_auto}
            <div class="tagpage-results">
                {if $tag_sites->count() > 0}
                <div class="sitelist">
                    <h2>{$tag_sites_heading|default:"Places with this tag"} ({$tag_sites->count()}{if !empty($site_list_notice)}+{/if})</h2>
                    {if !empty($tag_sites_note)}<p class="vici-hint">{$tag_sites_note|escape}</p>{/if}
                    {if !empty($site_list_notice)}<p class="vici-hint">{$site_list_notice|escape}</p>{/if}
                    <ul>
                        {foreach $tag_sites as $site}
                        <li>{include file="include/site_list_item.tpl"}</li>
                        {/foreach}
                    </ul>
                </div>
                {else}
                <p class="vici-hint">{$tag_no_sites|default:"No published places carry this tag."}</p>
                {/if}
            </div>
            {else}
            <div class="tagpage-text">
                {$tag_text}
            </div>
            {/if}
            {if !empty($related_tags)}
            <div class="tag-related">
                <h2>{$tag_related_heading|default:"Related tags"}</h2>
                <ul class="identifier-list">
                    {foreach $related_tags as $rt}
                    <li class="pill-tag"><a class="tag-pill" href="{$rt.page_url|escape}" title="{$rt.share_title|escape}">{$rt.label|escape}</a></li>
                    {/foreach}
                </ul>
            </div>
            {/if}
        </div>
        <div class="highlights-column">
            <div class="highlights-scroll">
                <div id="selectionbox-content">
                    <!-- dynamic selection -->
                </div>
                <div class="highlights-content">
                    <h2>{$highlights_title|default:"On this map"}:</h2>
                    <div id="highlights-items" class="space-y-3">
                        {* server-rendered for crawlers / no-JS; updateHighlightsBox
                           replaces this with the interactive version once loaded *}
                        {foreach $tag_highlights|default:[] as $hl}
                        <div class="highlight-box">
                            {if $hl.img}<a href="/vici/{$hl.id}"><img src="https://images.vici.org/crop/w440xh248{$hl.img|escape}" width="440" height="248" loading="lazy" class="highlight-image" alt="{$hl.title|escape}" /></a>{/if}
                            <div class="highlight-info">
                                <div class="highlight-content">
                                    <div class="font-semibold"><a href="/vici/{$hl.id}">{$hl.title|escape}</a></div>
                                    {if $hl.summary !== ''}<div>{$hl.summary|escape}</div>{/if}
                                </div>
                                <div class="centered-flex">
                                    <div class="marker-icon" data-icon-type="{$hl.kind}"></div>
                                </div>
                            </div>
                        </div>
                        {/foreach}
                    </div>
                </div>
                {if !$tag_is_auto && $tag_sites}
                <div class="sitelist tagpage-sites">
                    <h2>{$tag_sites_heading|default:"Places with this tag"} ({$tag_sites|@count}{if !empty($site_list_notice)}+{/if})</h2>
                    {if !empty($tag_sites_note)}<p class="vici-hint">{$tag_sites_note|escape}</p>{/if}
                    {if !empty($site_list_notice)}<p class="vici-hint">{$site_list_notice|escape}</p>{/if}
                    <ul>
                        {foreach $tag_sites as $site}
                        <li><a href="/vici/{$site.pnt_id}">{$site.title|escape}</a></li>
                        {/foreach}
                    </ul>
                </div>
                {/if}
            </div>
        </div>
    </main>
{/block}

{block name=footerscripts}
    <script>
        window.tagFilter = {$tag_id};
    </script>
    <script src="/js/mapsidebar.js?v={assetv file='/js/mapsidebar.js'}"></script>
    <script src="/js/footer-tag.js?v={assetv file='/js/footer-tag.js'}"></script>
{/block}
