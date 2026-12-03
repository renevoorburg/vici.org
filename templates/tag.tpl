{extends file="base.tpl"}

{block name=metadata}
    <meta name="description" content="{$meta_description|escape}">
    <link rel="canonical" href="{$canonical_url|escape}">
    {foreach $hreflang_alternates|default:[] as $alt}
    <link rel="alternate" hreflang="{$alt.lang|escape}" href="{$alt.url|escape}">
    {/foreach}
    <meta property="og:type" content="article">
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
            <div class="tagpage-intro">
                <h1>{$tag_title|escape}</h1>
                {if $tag_descr}<p class="tag-descr">{$tag_descr|escape}</p>{/if}
            </div>
            <div id="map"></div>
            <div class="tagpage-text">
                {$tag_text}
            </div>
        </div>
        <div class="highlights-column">
            <div class="highlights-scroll">
                <div id="selectionbox-content">
                    <!-- dynamic selection -->
                </div>
                <div class="highlights-content">
                    <h2>{$highlights_title|default:"Highlights"}:</h2>
                    <div id="highlights-items" class="space-y-3">
                        <!-- dynamic highlights -->
                    </div>
                </div>
                {if $tag_sites}
                <div class="sitelist tagpage-sites">
                    <h2>{$tag_sites_heading|default:"Places with this tag"} ({$tag_sites|@count})</h2>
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
