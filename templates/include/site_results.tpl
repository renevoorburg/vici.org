{* standard list of places; needs $sites, and PageRenderer::assignSiteResults() for the details.
   $list_meta 'added' or 'changed' adds the date and user of that event *}
<ul class="site-results">
    {foreach $sites as $site}
    {$result = $site_results[$site->id]}
    <li>
        <div class="site-result">
            <span class="marker-icon" data-icon-type="{$site->type->id}" title="{$result.type|escape}"></span>
            <div class="site-result-text">
                <h3><a href="/vici/{$site->id}">{$result.title|escape}</a></h3>
                <div class="toponym">{$result.type|escape}{if $result.toponym ne ''} · {$result.toponym|escape}{/if}{if $site->distance !== null} ({$site->distance} km){/if}</div>
                {if $list_meta|default:'' ne ''}
                {if $list_meta == 'changed'}{$meta_date = $site->updateDate}{$meta_user = $site->updater}{else}{$meta_date = $site->createDate}{$meta_user = $site->creator}{/if}
                <div class="site-result-meta">{$meta_date|date_format:'%d-%m-%Y'}{if $meta_user} · <a href="/user/{$meta_user->getId()}">{$meta_user->getRealName()|escape}</a>{/if}</div>
                {/if}
                {if $result.summary ne ''}<p>{$result.summary|escape}</p>{/if}
                {if !empty($result.tags)}
                <ul class="identifier-list">
                    {foreach $result.tags as $tag}
                    <li class="pill-tag{if !$tag.direct} pill-tag--indirect{/if}"><a class="tag-pill" href="{$tag.page_url|escape}"{if !$tag.direct} title="{$tag_indirect_hint|escape}"{/if}>{$tag.label|escape}</a></li>
                    {/foreach}
                    {if $result.more_tags > 0}<li class="site-result-more" title="{$result.more_tags_title|escape}">+{$result.more_tags}</li>{/if}
                </ul>
                {/if}
            </div>
            {if $result.img}
            <a href="/vici/{$site->id}" class="site-result-photo" tabindex="-1" aria-hidden="true"><img src="https://images.vici.org/crop/w220xh124{$result.img|escape}" width="220" height="124" loading="lazy" alt=""></a>
            {/if}
        </div>
    </li>
    {/foreach}
</ul>
