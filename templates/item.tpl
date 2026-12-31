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
    {if $og_image}
    <meta property="og:image" content="{$og_image|escape}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{$og_image|escape}">
    {else}
    <meta name="twitter:card" content="summary">
    {/if}
    <meta name="twitter:title" content="{$title|escape}">
    <meta name="twitter:description" content="{$meta_description|escape}">
    {if $jsonld}
    <script type="application/ld+json">{$jsonld}</script>
    {/if}
    <meta name="citation_title" content="{$mainSite->locales[$preferredLocaleLanguage]->title|escape}">
    {if $mainSite->creator}<meta name="citation_author" content="{$mainSite->creator->getCitationName()|escape}">{/if}
    {if $mainSite->updater && (!$mainSite->creator || $mainSite->creator->getId() != $mainSite->updater->getId())}<meta name="citation_author" content="{$mainSite->updater->getCitationName()|escape}">{/if}
    
    <meta name="citation_publication_date" content="{$mainSite->createDate|date_format:"%Y-%m-%d"}">
    <meta name="citation_online_date" content="{$mainSite->updateDate|date_format:"%Y-%m-%d"}">
    <meta name="citation_public_url" content="https://vici.org/vici/{$mainSite->id}">
    <meta name="citation_access_date" content="{$smarty.now|date_format:"%Y-%m-%d"}">
{/block}

{block name=headscripts}
    {include file="include/lightbox_init.tpl"}
{/block}

{block name=main}
    <main class="item{if $mainSite->images->count() > 0} item--img{/if}{if $mainSite->images->count() > 2} item--img3{/if}{if $mainSite->images->count() > 3} item--img4{/if}">
        <div class="maincontent">
            <div id="map"></div>
            
            <div class="textualcontent">
            {if $site_is_hidden}
                <div class="vici-error">{$hidden_notice|default:"This place is hidden and only visible to its creator and administrators."}</div>
            {/if}
            
                <div class="meta-container">
                    <div class="meta-left">
                        <div class="marker-icon" id="myIcon" data-icon-type="{$mainSite->type->id}" title="{$classification_description|escape}"></div>
                    </div>
                    <div class="meta-right">
                        <div>
                            <h3>{$location_metadata|default:"Location"}</h3>
                            <ul>
                            {if $mainSite->toponym->countryName[$sessionLanguage]}
                            <li>{$mainSite->toponym->countryName[$sessionLanguage]|escape}{if $mainSite->toponym->placeName[$sessionLanguage]}, {$mainSite->toponym->placeName[$sessionLanguage]|escape}{/if}</li>
                            {/if}
                            <li>geo:{$mainSite->representativeLocation->latitude},{$mainSite->representativeLocation->longitude}</li>
                            <li>{include file="include/location_accuracy.tpl" accuracy=$mainSite->representativeLocation->qualifier}</li>
                            </ul>
                        </div>
                        {if !$mainSite->type->isContemporary}
                            <div>
                                <h3>{$period_metadata|default:"Period or year"}</h3>
                                <ul>
                                <li>{if $mainSite->period->startQualifier && $mainSite->period->endQualifier} {$mainSite->period->startQualifier} / {$mainSite->period->endQualifier}{elseif $mainSite->period->startQualifier || $mainSite->period->endQualifier} {$mainSite->period->startQualifier}{$mainSite->period->endQualifier}{else}{$not_yet_provided_label|default:"not yet provided"}{/if}</li>
                                </ul>
                            </div>
                        {/if}
                        <div>
                            <h3>{$classification_metadata|default:"Classification"}</h3>
                            <ul>
                            <li title="{$classification_description|escape}">{$classification_title|escape}</li>
                            {if !$mainSite->type->isContemporary}
                                <li>{include file="include/is_visible.tpl" isVisible=$mainSite->isVisible}</li>
                            {/if}
                            </ul>
                        </div>
                        <div class="meta-identifiers">
                            <h3>{$identifier_metadata|default:"Identifiers & tags"}</h3>
                            <ul class="identifier-list">
                            <li><a href="https://vici.org/vici/{$mainSite->id|escape}" class="hover">vici:{$mainSite->id|escape}</a></li>
                            {foreach $mainSite->identifiers as $identifier}
                            {if $identifier->uri != ''}
                            <li><a href="{$identifier->uri|escape}" class="hover">{$identifier->getQname()|escape}</a></li>
                            {else}
                            <li><span class="identifier-nolink">{$identifier->getQname()|escape}</span></li>
                            {/if}
                            {/foreach}
                            {foreach $site_tags as $tag}
                            <li class="pill-tag" data-tag-id="{$tag.ptl_tag|escape}"><a class="tag-pill" href="{$tag.page_url|escape}">{$tag.label|escape}</a></li>
                            {/foreach}
                            {if $can_add_tags}
                            <li class="pill-tag-add">
                                <button type="button" class="tag-add-toggle" id="tag-add-toggle" aria-expanded="false" aria-label="{$item_tag_edit|default:"Edit"}" title="{$item_tag_edit|default:"Edit"}">✎</button>
                                <form method="post" action="/vici/{$mainSite->id}" id="tag-add-form" class="tag-add-form" data-remove-title="{$item_tag_remove|default:"Remove tag"|escape:'html'}" data-create-label="{$item_tag_create|default:"Create new tag"|escape:'html'}" hidden>
                                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                                    <input type="text" name="add_tag" id="tag-add-input" autocomplete="off" maxlength="63" placeholder="{$item_tag_search|default:"Search tag"|escape:'html'}" aria-label="{$item_tag_search|default:"Search tag"}">
                                    <button type="submit" class="tag-add-submit" hidden>{$item_tag_save|default:"Save"}</button>
                                    <div id="tag-add-suggestions" class="tag-add-suggestions" role="listbox"></div>
                                </form>
                            </li>
                            {/if}
                            </ul>
                        </div>
                    </div>
                </div>

                {if isset($username)}
                <nav class="edit-menu">
                    <a href="/edit/{$mainSite->id}">{$edit_menu_edit|default:"Edit"}</a>
                    <a href="/edit/{$mainSite->id}/image">{$edit_menu_image|default:"Add image"}</a>
                    <a href="/edit/{$mainSite->id}/lines">{$edit_menu_lines|default:"Add lines"}</a>
                    {if $can_hide}
                    <form method="post" action="/vici/{$mainSite->id}" class="edit-menu-form">
                        <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                        <button type="submit" name="toggle_hidden" value="1" class="edit-menu-danger">{if $site_is_hidden}{$admin_unhide|default:"Unhide place"}{else}{$admin_hide|default:"Hide place"}{/if}</button>
                    </form>
                    {/if}
                </nav>
                {/if}

                <div class="lang-header-row">
                    <div class="lang-title-col">
                        <h1 id="item-title">{$mainSite->locales[$preferredLocaleLanguage]->title|escape}</h1>
                        <p id="item-summary" class="item-summary"{if $mainSite->locales[$preferredLocaleLanguage]->summary eq ''} hidden{/if}>{$mainSite->locales[$preferredLocaleLanguage]->summary|escape}</p>
                    </div>
                    <nav id="langSelBox">
                        <ul>
                            {foreach from=$mainSite->locales key=langKey item=langVal}
                                {if $langVal->description}
                                    <li class="{if $langKey == $preferredLocaleLanguage}selected{else}disabled{/if}" id="xt_{$langKey}" data-title="{$langVal->title|escape:'html'}" data-summary="{$langVal->summary|escape:'html'}">{$langKey|upper}{if isset($username)}<a class="tab-edit" href="/edittext/{$mainSite->id}/{$langKey}" title="{$item_edit_lang_text|default:"Edit this text"}" aria-label="{$item_edit_lang_text|default:"Edit this text"}">✎</a>{/if}</li>
                                {/if}
                            {/foreach}
                            {if !isset($mainSite->locales[$sessionLanguage]) || !$mainSite->locales[$sessionLanguage]->description}
                                {assign var=sessionTabTitle value=(isset($mainSite->locales[$sessionLanguage]->title) && $mainSite->locales[$sessionLanguage]->title ne '') ? $mainSite->locales[$sessionLanguage]->title : $mainSite->defaultTitle}
                                {assign var=sessionTabSummary value=(isset($mainSite->locales[$sessionLanguage]->summary) && $mainSite->locales[$sessionLanguage]->summary ne '') ? $mainSite->locales[$sessionLanguage]->summary : $mainSite->defaultSummary}
                                <li class="disabled" id="xt_{$sessionLanguage}" data-title="{$sessionTabTitle|escape:'html'}" data-summary="{$sessionTabSummary|escape:'html'}">{$sessionLanguage|upper}{if isset($username)}<a class="tab-edit" href="/edittext/{$mainSite->id}/{$sessionLanguage}" title="{$item_edit_lang_text|default:"Edit this text"}" aria-label="{$item_edit_lang_text|default:"Edit this text"}">✎</a>{/if}</li>
                            {/if}
                        </ul>
                    </nav>
                </div>

                <a href="/data-access/{$mainSite->id}" class="access-link" rel="nofollow">data access {$mainSite->id}</a>

                {foreach from=$mainSite->locales key=langKey item=langVal}
                    {if $langVal->description}
                        <article id="txt_{$langKey}" class="{if $langKey == $preferredLocaleLanguage}selected{else}disabled{/if}">
                            {$langVal->description|description_as_html}
                        </article>
                    {/if}
                {/foreach}
                {if !isset($mainSite->locales[$sessionLanguage]) || !$mainSite->locales[$sessionLanguage]->description}
                    <article id="txt_{$sessionLanguage}" class="disabled">
                        <p class="vici-hint">
                            {$item_no_lang_text|default:"There is no text in this language yet."}
                            {if isset($username)}<a href="/edittext/{$mainSite->id}/{$sessionLanguage}">{$item_add_lang_text|default:"Add the first text in this language"}</a>{/if}
                        </p>
                    </article>
                {/if}


                <div class="sitelist-container-flex">
                    {if $relevantMuseums->count() > 0 && !$site_type->isContemporary}
                        <div class="site-list">
                            <h2>{$relevant_museums_label|default:"Relevant museums"}</h2>
                            {include file="include/site_results.tpl" sites=$relevantMuseums}
                        </div>
                    {/if}
                    {if $nearbySites->count() > 0}
                        <div class="site-list">
                            <h2>{$nearby_sites_label|default:"Nearby places"}</h2>
                            {include file="include/site_results.tpl" sites=$nearbySites}
                        </div>
                    {/if}
                </div>
            </div> 

        </div> 

        {if $mainSite->images->count() > 0 || ($can_hide && isset($hidden_images) && $hidden_images|@count > 0)}
            <div class="image-column">
                {if $mainSite->images->count() > 0}
                {if !empty($image_tags)}
                {include file="include/image_tags.tpl" image_count=$mainSite->images->count()}
                {/if}
                {* all photos are in the page, for the lightbox and the tag filter; footer-item.js pages through them *}
                {$photos_per_page = 30}
                <div id="my-gallery" data-per-page="{$photos_per_page}">
                    {foreach from=$mainSite->images item=image}
                        <div class="img-brick{if $image@index >= $photos_per_page} off-page{/if}"{if isset($tags_by_image[$image->id])} data-tags="{' '|implode:$tags_by_image[$image->id]}"{/if}>
                            {include file="include/lightbox_image.tpl" image=$image imageSizeUrlPrefix="size/w800"}
                            <a class="img-info" href="/image/{$image->id|escape}" title="{if $image->license}{$image->license->shortName|escape:'html'}{else}{$image_info_label|default:"Image info"}{/if}" aria-label="{if $image->license}{$image->license->shortName|escape:'html'}{else}{$image_info_label|default:"Image info"}{/if}"><svg viewBox="0 0 18 18" width="18" height="18" aria-hidden="true"><circle cx="9" cy="9" r="8.5" fill="rgba(0,0,0,0.45)"/><path d="M9 8.5v4M9 5.5v.01" stroke="#fff" stroke-width="1.8" stroke-linecap="round" fill="none"/></svg></a>
                        </div>
                    {/foreach}
                </div>
                {if $mainSite->images->count() > $photos_per_page}
                <noscript><style>#my-gallery > .img-brick.off-page { display: inline-block; }</style></noscript>
                <nav class="pager" id="photo-pager" aria-label="{$photo_pages_label|default:"Photo pages"}" data-previous="{$search_prev|default:"Previous"}" data-next="{$search_next|default:"Next"}" hidden></nav>
                {/if}
                {/if}
                {if $can_hide && isset($hidden_images) && $hidden_images|@count > 0}
                <div class="edit-menu hidden-images-box">
                    <span>{$hidden_images_label|default:"Hidden images"}:</span>
                    {foreach from=$hidden_images item=himg}
                        <a href="/image/{$himg.img_id}" title="{$himg.imgd_title|escape:'html'}"><img src="https://images.vici.org/crop/w220xh124{$himg.img_path|escape:'html'}" width="120" alt="{$himg.imgd_title|escape:'html'}"></a>
                    {/foreach}
                </div>
                {/if}
            </div>
        {/if}

    </main>

    <div class="attributions">
        <h2>{$use_and_reuse_label|default:"Use and reuse"}</h2>
        <p>
            <strong>{$creators_label|default:"Creators"}:</strong>
            {if $mainSite->creator}
                {$added_label|default:"Entry created by"} <a href="/user/{$mainSite->creator->getId()}">{$mainSite->creator->getRealName()|escape}</a> ({$mainSite->createDate|date_format:"%Y-%m-%d"})
            {else}
                {$site_create_date_label|default:"Date added"} {$mainSite->createDate|date_format:"%Y-%m-%d"}
            {/if}
            {if $mainSite->updater && (!$mainSite->creator || $mainSite->creator->getId() != $mainSite->updater->getId())}, {$updated_label|default:"last updated by"} <a href="/user/{$mainSite->updater->getId()}">{$mainSite->updater->getRealName()|escape}</a> ({$mainSite->updateDate|date_format:"%Y-%m-%d"}){/if},
            {$with_others_label|default:"with possible contributions by others"}.
            <a href="https://creativecommons.org/licenses/by-sa/4.0/" target="_blank">CC BY-SA 4.0</a>, metadata <a href="https://creativecommons.org/publicdomain/zero/1.0/" target="_blank">CC-0</a>.<br>
            <strong>{$persistent_URI_label|default:"Persistent URI"}</strong>: <a class="underline" href="https://vici.org/vici/{$mainSite->id}">https://vici.org/vici/{$mainSite->id}</a><br>

            <strong>{$data_access_label|default:"Data downloads"}</strong>: <a href="/vici/{$mainSite->id}/kml">KML</a>, <a href="https://data.digitopia.nl/uri:http://vici.org/vici/{$mainSite->id}">RDF</a><br>

            <strong>{$suggested_citation_label|default:"Suggested citation"}</strong>:
                    {if $mainSite->creator}{$mainSite->creator->getCitationName()|escape}{/if}
                    {if $mainSite->updater && (!$mainSite->creator || $mainSite->creator->getId() != $mainSite->updater->getId())}{if $mainSite->creator}{$and_label|default:"and"} {/if}{$mainSite->updater->getCitationName()|escape}{/if}
                    ({$mainSite->updateDate|date_format:"%Y"}) {$mainSite->locales[$preferredLocaleLanguage]->title|escape}.
                    <em>Vici.org: {$atlas_tagline|default:"archaeological atlas of antiquity"}</em>.
                    <a class="underline" href="https://vici.org/vici/{$mainSite->id}">https://vici.org/vici/{$mainSite->id}</a>, {$accessed_label|default:"accessed"} {$smarty.now|date_format:"%Y-%m-%d"}.
        </p>
    </div>

{/block}

{block name=footerscripts}
    <script src="/js/tag-editor.js?v={assetv file='/js/tag-editor.js'}"></script>
    <script src="/js/footer-item.js?v={assetv file='/js/footer-item.js'}"></script>
{/block}