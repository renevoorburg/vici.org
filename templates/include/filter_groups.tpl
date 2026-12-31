{* pickers for tags or identifier types; needs $groups from PageRenderer::filterGroup(),
   filter_options.tpl and search.js, in a form.search-filters *}
{foreach $groups as $group}
<ul class="identifier-list search-tags" data-target="{$group.target}" data-options="{$group.list}" data-label="{$group.label|escape}" data-pill="{$group.pill}{if $group.excludes} search-chip--not{/if}"{if $group.first !== null} data-first="{$group.first|json_encode|escape}"{/if}{if $group.single} data-single{/if}>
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
