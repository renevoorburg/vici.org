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
{/block}

{block name=main}
    <main class="tagpage">
        <div class="tagpage-text">
            <h1>{$tag_label|escape}</h1>
            {if $tag_descr}<p class="tag-descr">{$tag_descr|escape}</p>{/if}
            {$tag_text}
        </div>
        <div id="map" class="tagpage-map"></div>
    </main>
{/block}

{block name=footerscripts}
    <script>
        window.tagFilter = {$tag_id};
    </script>
    <script src="/js/footer-tag.js?v={$smarty.now|date_format:"%Y%m%d"}"></script>
{/block}
