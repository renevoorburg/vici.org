<?php

namespace Vici\Page\Pages;

use Vici\I18n\Translator;
use Vici\Page\PageRenderer;
use Vici\Session\Session;
use Vici\Model\Site\Tag\TagRepository;

/**
 * Theme page for a tag (see TAGS.md): /tag/{slug}. The slug's label row
 * determines the content language. The page exists only while the admin
 * has written text for that language and has not disabled it — otherwise
 * a 404.
 */
class TagThemePage extends PageRenderer
{
    private string $template = 'tag.tpl';

    public function __construct(Session $session)
    {
        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);
        $this->assign('js_translations', $session->translator->getTranslationsJson(['more', 'show on map', 'Close', 'more info'], 'markerdef.'));

        $slug = rawurldecode(trim((string)$session->getRequestedItemRaw()));
        $repo = new TagRepository($session->getDBConnector());
        $row = $repo->resolveSlug($slug);

        if ($row === null || empty($row['tl_text']) || empty($row['tl_enabled'])) {
            http_response_code(404);
            $this->setTemplate('notfound.tpl');
            $this->assign('title', $session->translator->get('Page not found'));
            $this->assign('notfound_message', $session->translator->get('Page not found'));
            return;
        }

        $tagId = (int)$row['tl_tag'];
        $canonicalUrl = 'https://vici.org/tag/' . rawurlencode($row['tl_slug']);

        $urlsByLang = [];
        foreach ($repo->getTextVersions($tagId) as $v) {
            $urlsByLang[$v['tl_lang']] = 'https://vici.org/tag/' . rawurlencode($v['tl_slug']);
        }
        $hreflangAlternates = [];
        foreach ($urlsByLang as $lang => $url) {
            $hreflangAlternates[] = ['lang' => $lang, 'url' => $url];
        }
        $defaultLang = isset($urlsByLang['en']) ? 'en' : array_key_first($urlsByLang);
        if ($defaultLang !== null) {
            $hreflangAlternates[] = ['lang' => 'x-default', 'url' => $urlsByLang[$defaultLang]];
        }

        $metaDescription = $row['tl_descr'] ?? '';
        if ($metaDescription === '') {
            $metaDescription = trim((string)preg_replace('/\s+/', ' ',
                html_entity_decode(strip_tags($row['tl_text']), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }
        $metaDescription = mb_strimwidth($metaDescription, 0, 160, '');
        if ($metaDescription === '') {
            $metaDescription = $row['tl_label'] . ' — Vici.org';
        }

        $this->assign('show_footer_arrow', true);

        // the content language is the label's language, not the UI language
        $this->assign('lang', $row['tl_lang']);
        $this->assign('title', $row['tl_label']);
        $this->assign('tag_label', $row['tl_label']);
        $this->assign('tag_descr', $row['tl_descr']);
        $this->assign('tag_text', $row['tl_text']);   // admin-authored HTML, rendered raw
        $this->assign('tag_id', $tagId);
        $this->assign('tag_sites', $repo->getSitesForTag($tagId, $row['tl_lang']));
        $this->assign('tag_sites_heading', (new Translator($row['tl_lang']))->get('Sites with this tag'));
        $this->assign('meta_description', $metaDescription);
        $this->assign('canonical_url', $canonicalUrl);
        $this->assign('hreflang_alternates', $hreflangAlternates);
    }
}
