
CKEDITOR.plugins.addExternal( 'vicicite', '/ckeditor/plugins/vicicite/');
CKEDITOR.plugins.addExternal( 'viciquote', '/ckeditor/plugins/viciquote/');

CKEDITOR.editorConfig = function( config )
{
	config.contentsCss = '/ckeditor/css/ck.css';
	config.extraAllowedContent = 'cite[href](reference); blockquote; p(vici-panel)';
    config.format_tags = 'p;h2;h3';
    config.forcePasteAsPlainText = true;
    config.versionCheck = false;
};

CKEDITOR.stylesSet.add( 'my_styles', [
    { name : 'Attention panel', element : 'p', attributes : { 'class' : 'vici-panel' }}
]);
