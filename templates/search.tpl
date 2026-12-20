{extends file="base.tpl"}



{block name=main}
    <div class="hr"></div>
    <main class="margin">

    {if $with_tag_label|default:'' or $skip_tag_label|default:''}
        <p class="vici-hint">
        {if $with_tag_label|default:''}
            {$search_withtag|default:"with tag"} <strong>{$with_tag_label|escape}</strong>
            <a href="{$clear_tag_url|escape}">&times;</a>
        {/if}
        {if $with_tag_label|default:'' and $skip_tag_label|default:''}, {/if}
        {if $skip_tag_label|default:''}
            {$search_skiptag|default:"excluding tag"} <strong>{$skip_tag_label|escape}</strong>
            <a href="{$clear_skiptag_url|escape}">&times;</a>
        {/if}
        </p>
    {/if}

    {if !empty($tag_pages)}
        <div class="sitelist">
            <h2>{$search_tagpages_label|default:"Theme pages"}</h2>
            <ul>
                {foreach from=$tag_pages item=tp}
                    <li>
                        <div class="marker-row">
                            <span class="marker-icon marker-icon--tag" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg></span>
                            <span class="marker-text">
                                <a href="/tag/{$tp.slug|escape:'url'}">{$tp.display|escape}</a>
                                {if $tp.display_lang ne $sessionLanguage} <span class="tag-lang">({$tp.display_lang})</span>{/if}
                                <br>
                                {if $tp.descr}{$tp.descr|escape}{/if}
                                <br>
                                <span class="toponym">{$search_tagpage_kind|default:"Theme page"}</span>
                            </span>
                        </div>
                    </li>
                {/foreach}
            </ul>
        </div>
    {/if}

    {if $sites->count() > 0}
        <div class="sitelist">
            <h2>{$search_results_label|default:"Found places"}</h2>
            {if !empty($site_list_notice)}<p class="vici-hint">{$site_list_notice|escape}</p>{/if}
            <ul>
                {foreach from=$sites item=site}
                    <li>
                        {include file="include/site_list_item.tpl"}
                    </li>
                {/foreach}
            </ul>
        </div>
    {/if}

    </main>
{/block}    
