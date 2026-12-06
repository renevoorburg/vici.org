{extends file="base.tpl"}

{block name=main}
<main>
    <div class="vici-overlay">
    <div class="vici-card vici-card--wide">
        <a href="/vici/{$pntid}" class="vici-close" title="{$close|default:"Close"}" aria-label="{$close|default:"Close"}">×</a>
        <h1>{$textedit_title|default:"Edit text"}: {$site_title|escape} <span class="vici-hint">({$edit_lang|upper})</span></h1>

        {if $form_errors && count($form_errors) > 0}
            <div class="vici-error">
                {foreach from=$form_errors item=err}{$err|escape}<br>{/foreach}
            </div>
        {/if}

        <form class="vici-form" method="post" action="/edittext/{$pntid}/{$edit_lang}">
            <input type="hidden" name="csrf_token" value="{$csrf_token|escape}">
            <div class="vici-form-grid">
                <div class="vici-full-row"><p class="vici-hint">{$textedit_hint|default:"You are editing the text of this language version only."}</p></div>

                <label class="vici-label" for="f_title">{$textedit_label_title|default:"Title"} <span class="vici-hint">({$edit_optional|default:"optional"})</span></label>
                <input class="vici-input" type="text" id="f_title" name="f_title" value="{$f_title|escape}">

                <label class="vici-label vici-label--top" for="f_summary">{$textedit_label_summary|default:"Summary"} <span class="vici-hint">({$edit_optional|default:"optional"})</span></label>
                <textarea class="vici-textarea" id="f_summary" name="f_summary" rows="2">{$f_summary|escape}</textarea>

                <label class="vici-label vici-full-row" for="edit_full">{$textedit_label_full|default:"Full text"} <span class="vici-hint">({$edit_required|default:"required"})</span></label>
                <div class="vici-full-row"><textarea id="edit_full" name="edit_full" rows="14">{$f_text|escape}</textarea></div>
            </div>
            <input type="submit" class="vici-btn" value="{$save|default:"Save"}">
        </form>
    </div>
    </div>
</main>
{/block}
{block name=footerscripts}
<script src="/vendor/ckeditor/ckeditor/ckeditor.js"></script>
<script src="/js/edit.js?v={assetv file='/js/edit.js'}"></script>
<script>editPage();</script>
{/block}
