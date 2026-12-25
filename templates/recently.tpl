{extends file="base.tpl"}



{block name=main}
    <div class="hr"></div>
    <main class="margin">

    {if $sites->count() > 0}
        <div class="site-list">
            <h2>{$search_results_label|default:"Recently added"}</h2>
            {include file="include/site_results.tpl" sites=$sites}
        </div>
    {/if}

    </main>
{/block}
