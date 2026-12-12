<div class="marker-row">
    <span class="marker-icon" data-icon-type="{$site->type->id}"></span>
    <span class="marker-text">
        <a href="/vici/{$site->id}">{if isset($site->locales[$sessionLanguage]->title) && $site->locales[$sessionLanguage]->title ne ''}{$site->locales[$sessionLanguage]->title|escape}{else}{$site->defaultTitle|escape}{/if}</a>
        <br>
        {if isset($site->locales[$sessionLanguage]->summary) && $site->locales[$sessionLanguage]->summary ne ''}{$site->locales[$sessionLanguage]->summary|escape}{else}{$site->defaultSummary|escape}{/if}
        <br>
        <span class="toponym">{$site->toponym->countryName[$sessionLanguage]|escape}{if $site->toponym->placeName[$sessionLanguage]}, {$site->toponym->placeName[$sessionLanguage]|escape}{/if}{if $site->distance !== null} ({$site->distance} km){/if}</span>
    </span>
</div>
