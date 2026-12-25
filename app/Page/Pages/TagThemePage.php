<?php

namespace Vici\Page\Pages;

use Vici\I18n\Translator;
use Vici\Page\PageRenderer;
use Vici\Session\Session;
use Vici\Model\Site\SiteRepository;
use Vici\Model\Site\Tag\TagRepository;
use Vici\Model\Site\Tag\RelatedTags;
use Vici\Model\Site\Tag\TagSelection;

/**
 * Tag landing page (see TAGS.md): curated theme texts live on /tag/{slug};
 * tags without enabled text get an automatic collection page on /tag/{id}.
 */
class TagThemePage extends PageRenderer
{
    private string $template = 'tag.tpl';
    private TagRepository $tagRepo;
    private SiteRepository $siteRepo;

    public function __construct(Session $session)
    {
        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);
        $this->assign('js_translations', $session->translator->getTranslationsJson(['more', 'show on map', 'Close', 'more info'], 'markerdef.'));

        $this->tagRepo = new TagRepository($session->getDBConnector());
        $this->siteRepo = new SiteRepository($session->getDBConnector());
        $requestedItem = rawurldecode(trim((string)$session->getRequestedItemRaw()));

        // Numeric path segments are reserved for the automatic tag pages.
        if (ctype_digit($requestedItem)) {
            $this->renderAutomaticPage($session, (int)$requestedItem);
            return;
        }

        $row = $this->tagRepo->resolveSlug($requestedItem);
        if ($row === null) {
            $this->renderNotFound($session);
            return;
        }

        $tagId = (int)$row['tl_tag'];
        if (trim((string)($row['tl_text'] ?? '')) === '' || (int)$row['tl_enabled'] !== 1) {
            $version = $this->tagRepo->getPreferredTextVersion($tagId, $session->getLanguageChain());
            $this->redirect('/tag/' . ($version !== null ? rawurlencode($version['tl_slug']) : $tagId));
        }

        $this->renderThemePage($session, $row);
    }

    private function renderNotFound(Session $session): void
    {
        http_response_code(404);
        $this->setTemplate('notfound.tpl');
        $this->assign('title', $session->translator->get('Page not found'));
        $this->assign('notfound_message', $session->translator->get('Page not found'));
    }

    private function redirect(string $url): void
    {
        header('Location: ' . $url, true, 302);
        exit;
    }

    private function renderThemePage(Session $session, array $row): void
    {
        $tagId = (int)$row['tl_tag'];
        $base = rtrim($session->getViciBase(), '/');
        $canonicalUrl = $base . '/tag/' . rawurlencode($row['tl_slug']);

        $urlsByLang = [];
        foreach ($this->tagRepo->getTextVersions($tagId) as $v) {
            $urlsByLang[$v['tl_lang']] = $base . '/tag/' . rawurlencode($v['tl_slug']);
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
            $metaDescription = (trim((string)($row['tl_title'] ?? '')) !== '' ? $row['tl_title'] : $row['tl_label']) . ' — Vici.org';
        }

        // the content language is the label's language, not the UI language
        // an admin-set tl_title replaces the tag label as the page heading
        $pageTitle = trim((string)($row['tl_title'] ?? '')) !== '' ? $row['tl_title'] : $row['tl_label'];
        $sites = $this->tagRepo->getSitesForTag($tagId, $row['tl_lang']);
        $this->limitSiteList($sites);
        $tag = $this->tagRepo->getTag($tagId);
        $ogImage = $this->representativeImage($tagId);
        $modified = !empty($row['tl_modified']) ? date('Y-m-d\TH:i:sP', strtotime($row['tl_modified'])) : null;

        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $pageTitle,
            'url' => $canonicalUrl,
            'inLanguage' => $row['tl_lang'],
            'isPartOf' => ['@type' => 'WebSite', 'name' => 'Vici.org', 'url' => $base],
        ];
        if ($metaDescription !== '') {
            $jsonLd['description'] = $metaDescription;
        }
        if ($modified !== null) {
            $jsonLd['dateModified'] = $modified;
        }
        if ($ogImage !== null) {
            $jsonLd['image'] = $ogImage;
        }
        $this->addTagEntity($jsonLd, $tag);
        if ($sites !== []) {
            $itemList = [];
            foreach ($sites as $pos => $site) {
                $itemList[] = [
                    '@type' => 'ListItem',
                    'position' => $pos + 1,
                    'url' => $base . '/vici/' . $site['pnt_id'],
                    'name' => $site['title'],
                ];
            }
            $jsonLd['mainEntity'] = [
                '@type' => 'ItemList',
                'numberOfItems' => count($sites),
                'itemListElement' => $itemList,
            ];
        }

        $hintLabel = $this->tagRepo->getPreferredLabel($tagId, $session->getLanguageChain());
        $this->assignContribHint($session, trim((string)($hintLabel['tl_label'] ?? $row['tl_label'])), !empty($tag['tag_img_strict']));

        $this->assign('show_footer_arrow', true);
        $this->assign('tag_is_auto', false);
        $this->assign('lang', $row['tl_lang']);
        $this->assign('title', $pageTitle);
        $this->assign('tag_title', $pageTitle);
        $this->assign('tag_descr', $row['tl_descr']);
        $this->assign('tag_text', self::sanitizeRichHtml($row['tl_text']));   // admin-authored HTML, sanitized
        $this->assign('tag_id', $tagId);
        $this->assign('tag_sites', $sites);
        $this->assignRelatedTags($session, $tagId);
        $themeTranslator = new Translator($row['tl_lang']);
        $this->assign('tag_sites_heading', $themeTranslator->get('Places with this tag'));
        if (empty($tag['tag_img_strict'])) {
            $this->assign('tag_sites_note', $themeTranslator->get('A place appears here when the tag is on the place itself or on a linked image.'));
        }
        $this->assign('tag_highlights', $this->siteRepo->getTagHighlights($tagId, $row['tl_lang']));
        $this->assign('tag_banner_img', $this->tagRepo->getRepresentativeImage($tagId));
        $this->assign('meta_description', $metaDescription);
        $this->assign('canonical_url', $canonicalUrl);
        $this->assign('hreflang_alternates', $hreflangAlternates);
        $this->assign('og_type', 'article');
        $this->assign('og_image', $ogImage);
        $this->assign('og_locale', $this->ogLocale($row['tl_lang']));
        $this->assign('article_modified', $modified);
        $this->assign('jsonld', $this->encodeJsonLd($jsonLd));
    }

    private function renderAutomaticPage(Session $session, int $tagId): void
    {
        $tag = $this->tagRepo->getTag($tagId);
        if ($tag === null) {
            $this->renderNotFound($session);
            return;
        }
        $version = $this->tagRepo->getPreferredTextVersion($tagId, $session->getLanguageChain());
        if ($version !== null) {
            $this->redirect('/tag/' . rawurlencode($version['tl_slug']));
        }

        $lang = $session->getLanguage();
        $langChain = $session->getLanguageChain();
        $label = $this->tagRepo->getPreferredLabel($tagId, $langChain);
        $labelText = trim((string)($label['tl_label'] ?? ''));
        $pillLabel = $labelText !== '' ? $labelText : 'Tag ' . $tagId;
        $strict = (bool)$tag['tag_img_strict'];
        $this->assignContribHint($session, $pillLabel, $strict);
        // lowercase prefix — except German, where nouns are capitalized
        $tagWord = $session->translator->get('Tag');
        $tagPrefix = ($lang === 'de' ? $tagWord : mb_strtolower($tagWord)) . ':';
        // an admin-set title becomes the page heading (plain, no pill);
        // the enabled flag only switches the body between the tagged-points
        // listing and the authored HTML
        $displayTitle = $this->tagRepo->getPreferredTitle($tagId, $langChain);
        $tagTitle = $displayTitle ?? $pillLabel;
        $pageTitle = $displayTitle ?? ($labelText !== '' ? $tagPrefix . ' ' . $labelText : $pillLabel);
        // show the tag's own description when any language version has one,
        // even when it is not in the session language
        $intro = $this->tagRepo->getPreferredDescr($tagId, $langChain)
            ?? $session->translator->get($strict
                ? 'The map only shows places tagged directly.'
                : 'The map shows places where the place or a linked image carries this tag.');
        $base = rtrim($session->getViciBase(), '/');
        $ids = $this->siteRepo->findIdsByTag($tagId);
        $pageUrl = fn(int $number) => '/tag/' . $tagId . ($number > 1 ? '?page=' . $number : '');
        $page = $this->assignPager(count($ids), $pageUrl);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $sites = $this->siteRepo->findByIds(array_slice($ids, $offset, self::PAGE_SIZE));
        $canonicalUrl = $base . $pageUrl($page);
        $metaDescription = mb_strimwidth($pageTitle . ' — ' . $intro, 0, 160, '');
        $ogImage = $this->representativeImage($tagId);

        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $pageTitle,
            'url' => $canonicalUrl,
            'inLanguage' => $lang,
            'isPartOf' => ['@type' => 'WebSite', 'name' => 'Vici.org', 'url' => $base],
            'description' => $metaDescription,
        ];
        if ($ogImage !== null) {
            $jsonLd['image'] = $ogImage;
        }
        $this->addTagEntity($jsonLd, $tag);
        if (count($sites) > 0) {
            $itemList = [];
            foreach ($sites as $pos => $site) {
                $locale = $site->locales->getByLanguage($lang);
                $siteTitle = $locale !== null && trim($locale->title) !== ''
                    ? $locale->title
                    : $site->defaultTitle;
                $itemList[] = [
                    '@type' => 'ListItem',
                    'position' => $offset + $pos + 1,
                    'url' => $base . '/vici/' . $site->id,
                    'name' => $siteTitle,
                ];
            }
            $jsonLd['mainEntity'] = [
                '@type' => 'ItemList',
                'numberOfItems' => count($ids),
                'itemListElement' => $itemList,
            ];
        }

        $this->assign('show_footer_arrow', true);
        $this->assign('tag_is_auto', true);
        $this->assign('title', $pageTitle);
        $this->assign('tag_title', $tagTitle);
        if ($displayTitle === null && $labelText !== '') {
            $this->assign('tag_prefix', $tagPrefix);
        }
        $this->assign('tag_descr', $intro);
        $this->assign('tag_id', $tagId);
        $this->assign('tag_sites', $sites);
        $this->assign('total', count($ids));
        $this->assignSiteResults($sites, TagSelection::imagePath($tagId, $strict), [$tagId]);
        $this->assignRelatedTags($session, $tagId);
        $this->assign('tag_sites_heading', $session->translator->get('Places with this tag'));
        if (!$strict) {
            $this->assign('tag_sites_note', $session->translator->get('A place appears here when the tag is on the place itself or on a linked image.'));
        }
        $this->assign('tag_no_sites', $session->translator->get('No published places carry this tag.'));
        $this->assign('tag_highlights', $this->siteRepo->getTagHighlights($tagId, $lang));
        $this->assign('tag_banner_img', $this->tagRepo->getRepresentativeImage($tagId));
        $this->assign('meta_description', $metaDescription);
        $this->assign('meta_robots', 'noindex,follow');
        $this->assign('canonical_url', $canonicalUrl);
        $this->assign('hreflang_alternates', []);
        $this->assign('og_type', 'website');
        $this->assign('og_image', $ogImage);
        $this->assign('og_locale', $this->ogLocale($lang));
        $this->assign('article_modified', null);
        $this->assign('jsonld', $this->encodeJsonLd($jsonLd));
    }

    /**
     * "Related tags" at the bottom of the page: tags occurring relatively
     * often alongside this one (RelatedTags scores and caches the picks);
     * labels/urls resolve along the session language chain.
     */
    private function assignRelatedTags(Session $session, int $tagId): void
    {
        $scored = (new RelatedTags($this->tagRepo))->forTag($tagId);
        if ($scored === []) {
            return;
        }
        $pills = $this->tagRepo->getPillsForTags(array_column($scored, 'tag'), $session->getLanguageChain());
        $related = [];
        foreach ($scored as $row) {
            $pill = $pills[$row['tag']] ?? null;
            if ($pill === null) {
                continue;
            }
            $pill['share_title'] = sprintf(
                $session->translator->get('on %d%% of places with this tag'),
                (int)round(100 * $row['share'])
            );
            $related[] = $pill;
        }
        if (count($related) >= RelatedTags::MIN_RESULTS) {
            $this->assign('related_tags', $related);
        }
    }

    private function assignContribHint(Session $session, string $pillLabel, bool $strict): void
    {
        $user = $session->hasUser() ? $session->getUser() : null;
        $canAddTags = $user !== null && $user->isConfirmed();
        $this->assign('can_add_tags', $canAddTags);
        if (!$canAddTags) {
            return;
        }
        $translator = $session->translator;
        $this->assign('tag_hint_lead', $translator->get('Add a place to this map?'));
        $this->assign('tag_hint_pre', $translator->get($strict
            ? 'Tag the place itself with'
            : 'Tag the place or a linked image with'));
        $this->assign('tag_pill_label', $pillLabel);
    }

    private function representativeImage(int $tagId): ?string
    {
        $imagePath = $this->tagRepo->getRepresentativeImage($tagId);
        return $imagePath !== null ? 'https://images.vici.org/crop/w1200xh630' . $imagePath : null;
    }

    private function ogLocale(string $lang): string
    {
        $ogLocales = ['en' => 'en_US', 'nl' => 'nl_NL', 'de' => 'de_DE', 'fr' => 'fr_FR'];
        return $ogLocales[$lang] ?? ($lang . '_' . strtoupper($lang));
    }

    /**
     * The tag's linked-data object identifies the entity this page is about;
     * additionalType is a classification rather than a subject, so it maps
     * to its own property.
     */
    private function addTagEntity(array &$jsonLd, ?array $tag): void
    {
        if (empty($tag['tag_object'])) {
            return;
        }
        if (in_array($tag['tag_predicate'] ?? '', [
            'https://schema.org/additionalType',
            'http://schema.org/additionalType',
        ], true)) {
            $jsonLd['additionalType'] = $tag['tag_object'];
        } else {
            $jsonLd['about'] = ['@type' => 'Thing', '@id' => $tag['tag_object']];
        }
    }

    private function encodeJsonLd(array $jsonLd): string
    {
        $json = json_encode($jsonLd,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        return $json === false ? '{}' : $json;
    }
}
