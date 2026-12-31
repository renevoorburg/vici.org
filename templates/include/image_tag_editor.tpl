<li class="pill-tag-add">
    <button type="button" class="tag-add-toggle" id="tag-add-toggle" aria-expanded="false" aria-label="{$item_tag_edit|default:"Edit"}" title="{$item_tag_edit|default:"Edit"}">✎</button>
    <form method="post" action="{$tag_action|escape}" id="tag-add-form" class="tag-add-form" data-images data-remove-title="{$item_tag_remove|default:"Remove tag"|escape:'html'}" data-create-label="{$item_tag_create|default:"Create new tag"|escape:'html'}" hidden>
        <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
        <input type="text" name="add_tag" id="tag-add-input" autocomplete="off" maxlength="63" placeholder="{$item_tag_search|default:"Search tag"|escape:'html'}" aria-label="{$item_tag_search|default:"Search tag"}">
        <button type="submit" class="tag-add-submit" hidden>{$item_tag_save|default:"Save"}</button>
        {if $preview_editor|default:false}
        <button type="reset" class="tag-cancel">{$lib_cancel|default:"Cancel"}</button>
        {/if}
        <div id="tag-add-suggestions" class="tag-add-suggestions" role="listbox"></div>
    </form>
</li>
