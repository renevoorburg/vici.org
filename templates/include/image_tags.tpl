{* tags of the images in the gallery below; needs $image_tags and $image_count.
   With several images the pills filter the gallery (footer-item.js) *}
{$max_pills = 8}
<div class="image-tags" id="image-tags">
    <ul class="identifier-list" aria-label="{$image_tags_label|default:"Tags on the photos"}">
    {foreach $image_tags as $tag}
        {if $image_count > 1}
        <li class="pill-tag"{if $tag@index >= $max_pills && $image_tags|@count > $max_pills + 1} data-more hidden{/if}><button type="button" data-tag-id="{$tag.ptl_tag}" data-tag-url="{$tag.page_url|escape}" aria-pressed="false" title="{$image_tags_filter|default:"Show only photos with this tag"}">{$tag.label|escape} <span class="image-tag-count">{$tag.images|@count}</span></button></li>
        {else}
        <li class="pill-tag"><a class="tag-pill" href="{$tag.page_url|escape}">{$tag.label|escape}</a></li>
        {/if}
    {/foreach}
    {if $image_count > 1 && $image_tags|@count > $max_pills + 1}
        <li class="image-tags-more"><button type="button" id="image-tags-more" aria-label="{$image_tags_more|default:"Show all tags"}" title="{$image_tags_more|default:"Show all tags"}">+{$image_tags|@count - $max_pills}</button></li>
    {/if}
    </ul>
    {if $image_count > 1}
    <p class="image-tags-status" id="image-tags-status" role="status" data-text="{$image_tags_status|default:"%d of %d photos"}" data-total="{$image_count}" hidden><span></span> · <a href="">{$image_tags_places|default:"Places with this tag"}</a> · <button type="button">{$image_tags_reset|default:"show all"}</button></p>
    {/if}
</div>
