{* the choices of the pickers in filter_groups.tpl, once per page; needs $filter_options.
   With a count per option the pickers open with the options in use, most used first *}
{foreach $filter_options as $id => $options}
<datalist id="{$id}">
    {foreach $options as $key => $option}
    <option value="{$option.label|escape}" data-id="{$key|escape}" data-slug="{$option.slug|escape}"{if isset($option.count)} data-count="{$option.count}"{/if}{if !empty($option.aliases)} data-aliases="{$option.aliases|json_encode|escape}"{/if}></option>
    {/foreach}
</datalist>
{/foreach}
