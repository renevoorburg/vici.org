{* the choices of the pickers in filter_groups.tpl, once per page; needs $filter_options *}
{foreach $filter_options as $id => $options}
<datalist id="{$id}">
    {foreach $options as $key => $option}
    <option value="{$option.label|escape}" data-id="{$key|escape}" data-slug="{$option.slug|escape}"{if !empty($option.aliases)} data-aliases="{$option.aliases|json_encode|escape}"{/if}></option>
    {/foreach}
</datalist>
{/foreach}
