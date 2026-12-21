<span class="marker-row">
    <div class="marker-icon" data-icon-type="{$site->type->id}"></div>
    <span class="marker-text">
        <a href="/vici/{$site->id}">{if isset($site->locales[$sessionLanguage]->title) && $site->locales[$sessionLanguage]->title ne ''}{$site->locales[$sessionLanguage]->title}{else}{$site->defaultTitle}{/if}</a>
        <br>
        {if isset($site->locales[$sessionLanguage]->summary) && $site->locales[$sessionLanguage]->summary ne ''}{$site->locales[$sessionLanguage]->summary}{else}{$site->defaultSummary}{/if}
        <br>
        <span class="toponym">{$site->toponym->countryName[$sessionLanguage]}{if $site->toponym->placeName[$sessionLanguage]}, {$site->toponym->placeName[$sessionLanguage]}{/if}</span>
        
            <div class="sitelistmetadata">
        {if ($site->updateDate|date_format:"%Y-%m-%d") ne ($site->createDate|date_format:"%Y-%m-%d")}
            {$last_edit_date_label|default:"Last edit"} {$site->updateDate|date_format:"%Y-%m-%d"}{if $site->updater} {$by_label|default:"by"} {$site->updater->getRealName()}{/if}
            <br>
        {/if}
        {$site_create_date_label|default:"Date added"} {$site->createDate|date_format:"%Y-%m-%d"}{if $site->creator} {$by_label|default:"by"} {$site->creator->getRealName()}{/if}
            </div>
    </span>
</span>
