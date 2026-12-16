{extends file="base.tpl"}


{block name=headscripts}
    {include file="include/lightbox_init.tpl"}
{/block}

{block name=main}
    <div class="hr"></div>
    <main class="margin">

    <h1>{$image->title|escape:'html'}</h1>

    <div id="my-gallery" class="main-image">
        {include file="include/lightbox_image.tpl" image=$image imageSizeUrlPrefix="size/w800"}
    </div>

    {$image->description|escape:'html'}

    {if $image_tags || $can_add_tags}
    <div class="meta-identifiers">
        <h3>{$tags_label|default:"Tags"}</h3>
        <ul class="identifier-list">
        {foreach $image_tags as $tag}
            <li class="pill-tag" data-tag-id="{$tag.ptl_tag|escape}"><a class="tag-pill" href="{$tag.page_url|escape}">{$tag.label|escape}</a></li>
        {/foreach}
        {if $can_add_tags}
            <li class="pill-tag-add">
                <button type="button" class="tag-add-toggle" id="tag-add-toggle" aria-expanded="false" aria-label="{$item_tag_edit|default:"Edit"}" title="{$item_tag_edit|default:"Edit"}">✎</button>
                <form method="post" action="/image/{$image->id}" id="tag-add-form" class="tag-add-form" data-remove-title="{$item_tag_remove|default:"Remove tag"|escape:'html'}" data-create-label="{$item_tag_create|default:"Create new tag"|escape:'html'}" hidden>
                    <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
                    <input type="text" name="add_tag" id="tag-add-input" autocomplete="off" maxlength="63" placeholder="{$item_tag_search|default:"Search tag"|escape:'html'}" aria-label="{$item_tag_search|default:"Search tag"}">
                    <button type="submit" class="tag-add-submit" hidden>{$item_tag_save|default:"Save"}</button>
                    <div id="tag-add-suggestions" class="tag-add-suggestions" role="listbox"></div>
                </form>
            </li>
        {/if}
        </ul>
    </div>
    {/if}

    {if $can_edit}
    <nav class="edit-menu">
        <a href="/editimage/{$image->id}">{$edit_description_label|default:"Edit description"}</a>
        {if !$image->isPublished}<span class="edit-menu-status">{$hidden_label|default:"hidden"}</span>{/if}
        {if $is_admin}
        <form method="post" action="" class="edit-menu-form">
            <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
            <button type="submit" name="toggle_hidden" value="1" class="edit-menu-danger">
                {if $image->isPublished}{$hide_image_label|default:"Hide image"}{else}{$unhide_image_label|default:"Unhide image"}{/if}
            </button>
        </form>
        {/if}
    </nav>
    {/if}

    <table class="image-meta">
        <tr>
            <td>{$creator_label|default:"Creator"}</td>
            <td>{$image->getCreator()|escape:'html'}</td>
        </tr>
        {if !$image->isOwnWork && $image->source}
        <tr>
            <td>{$source_label|default:"Source"}</td>
            <td>{if $image->getSafeSource() ne ''}<a class="vici-link" href="{$image->getSafeSource()|escape:'html'}" target="_blank" rel="noopener">{$image->getSafeSource()|escape:'html'}</a>{else}{$image->source|escape:'html'}{/if}</td>
        </tr>
        {/if}
        <tr>
            <td>{$license_label|default:"License"}</td>
            <td>
            {if $image->license && $image->license->uri}
            <a class="vici-link" href="{$image->license->uri|escape:'html'}">{$image->license->name|escape:'html'}</a>
            {else}
            {if $image->license}{$image->license->name|escape:'html'}{/if}
            {/if}
            </td>
        </tr>
        {if !$image->isOwnWork && $image->attribution}
        <tr>
            <td>{$attribution_label|default:"Attribution"}</td>
            <td>{$image->attribution|escape:'html'}</td>
        </tr>
        {/if}
        <tr>
            <td>{$uploader_label|default:"Added by"}</td>
            <td>{if $image->uploader}<a class="vici-link" href="/user/{$image->uploader->getId()}">{$image->uploader->getRealName()|escape:'html'}</a>{/if}</td>
        </tr>
        <tr>
            <td>{$date_added_label|default:"Date added"}</td>
            <td>{$image->dateAdded|escape}</td>
        </tr>
    </table>



    {if $image->sites->count() > 0}
        <div class="sitelist">
            <h2>{$used_in_label|default:"Used in"}</h2>
            <ul>
                {foreach $image->sites as $site}
                    <li>
                        {include file="include/site_list_item.tpl"}
                    </li>
                {/foreach}
            </ul>
        </div>
    {/if}
    </main>
{/block}

{block name=footerscripts}
    <script src="/js/tag-editor.js?v={assetv file='/js/tag-editor.js'}"></script>
{/block}