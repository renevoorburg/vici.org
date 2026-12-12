{extends file="base.tpl"}
{block name=sitesubtitle}<h1 class="subtitle">:: <span class="subtitle-compact">{$sitesubtitle|default:"archaeological atlas"}</span><span class="subtitle-full">{$sitesubtitle_full|default:"archaeological atlas of antiquity"}</span></h1>{/block}
{block name=metadata}
    <meta name="description" content="{$meta_description|escape}">
    <link rel="canonical" href="https://vici.org/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Vici.org">
    <meta property="og:title" content="Vici.org — {$title|escape}">
    <meta property="og:description" content="{$meta_description|escape}">
    <meta property="og:url" content="https://vici.org/">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="Vici.org — {$title|escape}">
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
    <main class="homepage">  
        <div id="map"></div>

        <div class="highlights-column">
            <div class="highlights-scroll">
                {if $promo_tags|default:[]}
                <div id="promo-box">
                    <div class="promo-slides">
                        <div class="promo-label">{$promo_label|default:"Theme page"}:</div>
                        {foreach $promo_tags as $pt}
                        <a class="promo-slide{if $pt@first} promo-active{/if}{if !$pt.img} promo-slide--flat{/if}" href="{$pt.page_url|escape}">
                            {if $pt.img}
                            <img src="https://images.vici.org/crop/w440xh248{$pt.img|escape}" width="440" height="248" {if $pt@first}loading="eager"{else}loading="lazy"{/if} class="highlight-image" alt="{$pt.title|escape}">
                            <div class="promo-shade"></div>
                            {/if}
                            <div class="promo-title"><span class="promo-title-text">{$pt.title|escape} <span class="promo-arrow" aria-hidden="true">›</span></span></div>
                        </a>
                        {/foreach}
                        {if $promo_tags|@count > 1}
                        <button type="button" class="promo-nav promo-prev" title="{$promo_prev|default:"previous"}" aria-label="{$promo_prev|default:"previous"}"><svg viewBox="0 0 14 64" width="14" height="64" aria-hidden="true"><path d="M10 6L4 32l6 26" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg></button>
                        <button type="button" class="promo-nav promo-next" title="{$promo_next|default:"next"}" aria-label="{$promo_next|default:"next"}"><svg viewBox="0 0 14 64" width="14" height="64" aria-hidden="true"><path d="M4 6l6 26-6 26" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg></button>
                        {/if}
                    </div>
                </div>
                {/if}
                <div id="selectionbox-content">
                    <!-- dynamic selection -->
                </div>
                <div class="highlights-content">
                    <h2>{$highlights_title|default:"On this map"}:</h2>
                    <div id="highlights-items" class="space-y-3">
                        <!-- dynamic highlights -->
                    </div>
                </div>
            </div>
        </div>
    </main> 
{/block}

{block name=footerscripts}
    <script src="/js/mapsidebar.js?v={assetv file='/js/mapsidebar.js'}"></script>
    <script src="/js/footer-home.js?v={assetv file='/js/footer-home.js'}"></script>
{/block}
