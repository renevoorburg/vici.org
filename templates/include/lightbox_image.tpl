{assign var=lb value=$image->lightboxSize()}
<a href="//images.vici.org/size/w{$lb[0]}{$image->filepath|escape:'html'}"
data-pswp-width="{$lb[0]}"
data-pswp-height="{$lb[1]}"
target="_blank"
title="{$image->title|escape:'html'}">
    <figure>
        <img src="//images.vici.org/{$imageSizeUrlPrefix}{$image->filepath|escape:'html'}"
            width="{$image->width|default:1200}"
            height="{$image->height|default:900}"
            alt="{$image->title|escape:'html'}"
            loading="lazy"
            data-caption-link="/image/{$image->id}"
            data-caption-license="{if $image->license}{$image->license->shortName|escape:'html'}{/if}"
            data-caption-creator="{if $image->isOwnWork} {if $image->uploader}{$image->uploader->getRealName()|escape:'html'}{/if}{else}{$image->creator|escape:'html'}{/if}"
            >
    </figure>
</a>
