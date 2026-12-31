{* links to the pages of a list; needs PageRenderer::assignPager() *}
{if $page_count > 1}
<nav class="pager" aria-label="{$search_pages_label|default:"Result pages"}">
    {if $prev_url}<a href="{$prev_url|escape}" rel="prev">‹ {$search_prev|default:"Previous"}</a>{/if}
    {foreach $pages as $p}
    {if $p.gap}<span class="pager-gap">…</span>{/if}
    <a href="{$p.url|escape}"{if $p.number == $page} aria-current="page"{/if}>{$p.number}</a>
    {/foreach}
    {if $next_url}<a href="{$next_url|escape}" rel="next">{$search_next|default:"Next"} ›</a>{/if}
</nav>
{/if}
