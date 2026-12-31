{* tags of the images in the gallery below; needs $image_tags, $tags_by_image and $image_count.
   With several images the pills filter the gallery (footer-item.js); the pill for
   untagged images is only for users who can tag them ($can_add_tags) *}
{$max_pills = 20}
{$untagged = $image_count - $tags_by_image|@count}
<div class="image-tags" id="image-tags">
    <ul class="identifier-list" aria-label="{$image_tags_label|default:"Tags on the photos"}">
    {foreach $image_tags as $tag}
        {if $image_count > 1}
        <li class="pill-tag"{if $tag@index >= $max_pills} data-more hidden{/if}><button type="button" data-tag-id="{$tag.ptl_tag}" data-tag-url="{$tag.page_url|escape}" data-tag-link="{if $tag.has_text}{$image_tags_theme|default:"theme page %s"|replace:'%s':$tag.label|escape}{else}{$image_tags_elsewhere|default:"more on Vici with this tag"}{/if}" aria-pressed="false" title="{$image_tags_filter|default:"Show only photos with this tag"}">{$tag.label|escape} <span class="image-tag-count">{$tag.images|@count}</span></button></li>
        {else}
        <li class="pill-tag"><a class="tag-pill" href="{$tag.page_url|escape}" title="{if $tag.has_text}{$image_tags_theme|default:"theme page %s"|replace:'%s':$tag.label|escape}{else}{$image_tags_elsewhere|default:"more on Vici with this tag"}{/if}">{$tag.label|escape}</a></li>
        {/if}
    {/foreach}
    {if $image_count > 1 && $image_tags|@count > $max_pills}
        <li class="image-tags-more"><button type="button" id="image-tags-more" aria-label="{$image_tags_more|default:"Show all tags"}" title="{$image_tags_more|default:"Show all tags"}">+{$image_tags|@count - $max_pills}</button></li>
    {/if}
    {if $can_add_tags && $image_count > 1 && $untagged > 0}
        <li class="image-tags-none"><button type="button" data-tag-id="" aria-pressed="false" title="{$image_tags_none_hint|default:"Show only photos without tags"}">{$image_tags_none|default:"untagged"} <span class="image-tag-count">{$untagged}</span></button></li>
    {/if}
    </ul>
    {if $image_count > 1}
    <p class="image-tags-status" id="image-tags-status" role="status" data-text="{$image_tags_status|default:"%d of %d photos"}" data-total="{$image_count}" hidden><span></span> · <button type="button">{$image_tags_reset|default:"show all"}</button><span> · <a href=""></a></span></p>
    {/if}
</div>
