{extends file="base.tpl"}

{block name=metadata}
    <meta name="description" content="{$meta_description|escape}">
    {if $meta_robots|default:''}
    <meta name="robots" content="{$meta_robots|escape}">
    {/if}
    <link rel="canonical" href="{$canonical_url|escape}">
    <meta property="og:type" content="{$og_type|default:"website"}">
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
            <div class="tagpage-intro{if $identifier_banner_img} tagpage-intro--img{/if}">
                {if $identifier_banner_img}
                <img class="tagpage-intro-img" src="https://images.vici.org/size/w1600{$identifier_banner_img|escape}" alt="">
                <div class="promo-shade"></div>
                {/if}
                <div class="tagpage-intro-inner">
                    <h1>{$identifier_title|escape}</h1>
                    {if $identifier_descr}<p class="tag-descr">{$identifier_descr|escape}</p>{/if}
                </div>
            </div>
            <div id="map"></div>
            <div class="tagpage-results">
                {if $identifier_sites->count() > 0}
                <div class="sitelist">
                    <h2>{$identifier_sites_heading|default:"Places with this identifier"} ({$identifier_sites->count()}{if !empty($site_list_notice)}+{/if})</h2>
                    {if !empty($site_list_notice)}<p class="vici-hint">{$site_list_notice|escape}</p>{/if}
                    <ul>
                        {foreach $identifier_sites as $site}
                        <li>{include file="include/site_list_item.tpl"}</li>
                        {/foreach}
                    </ul>
                </div>
                {else}
                <p class="vici-hint">{$identifier_no_sites|default:"No published places carry this identifier."}</p>
                {/if}
            </div>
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
                        {foreach $identifier_highlights|default:[] as $hl}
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
            </div>
        </div>
    </main>
{/block}

{block name=footerscripts}
    <script>
        window.identifierFilter = '{$identifier_key|escape:'javascript'}';
    </script>
    <script src="/js/mapsidebar.js?v={assetv file='/js/mapsidebar.js'}"></script>
    <script src="/js/footer-tag.js?v={assetv file='/js/footer-tag.js'}"></script>
{/block}
