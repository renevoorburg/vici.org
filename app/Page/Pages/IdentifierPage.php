<?php

namespace Vici\Page\Pages;

use Vici\Page\PageRenderer;
use Vici\Session\Session;
use Vici\Identifiers\IdentifierType;
use Vici\Identifiers\IdentifierTypeRepository;
use Vici\Model\Site\SiteRepository;
use Vici\Model\Site\Identifier\IdentifierRepository;

/**
 * Identifier collection page (/identifier/{key}): like the automatic
 * /tag/{id} page, but the map and listing show only the points carrying
 * the given identifier type (IDENTIFIERS.md). There are no curated
 * texts and no related-tags section; the page title is the type key.
 */
class IdentifierPage extends PageRenderer
{
    private string $template = 'identifier.tpl';

    public function __construct(Session $session)
    {
        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);
        $this->assign('js_translations', $session->translator->getTranslationsJson(['more', 'show on map', 'Close', 'more info'], 'markerdef.'));

        $typeRepo = new IdentifierTypeRepository($session->getDBConnector());
        $requestedKey = rawurldecode(trim((string)$session->getRequestedItemRaw()));
        $type = $requestedKey !== '' ? $typeRepo->byKey($requestedKey) : null;

        // inactive types get no public page; unknown keys 404 as well
        if ($type === null || !$type->isDisplayable()) {
            $this->renderNotFound($session);
            return;
        }

        $this->renderCollectionPage($session, $type);
    }

    private function renderNotFound(Session $session): void
    {
        http_response_code(404);
        $this->setTemplate('notfound.tpl');
        $this->assign('title', $session->translator->get('Page not found'));
        $this->assign('notfound_message', $session->translator->get('Page not found'));
    }

    private function renderCollectionPage(Session $session, IdentifierType $type): void
    {
        $siteRepo = new SiteRepository($session->getDBConnector());
        $identifierRepo = new IdentifierRepository($session->getDBConnector());
        $lang = $session->getLanguage();
        $base = rtrim($session->getViciBase(), '/');
        $ids = $siteRepo->findIdsByIdentifierType($type->id);
        $pageUrl = fn(int $number) => '/identifier/' . rawurlencode($type->key) . ($number > 1 ? '?page=' . $number : '');
        $page = $this->assignPager(count($ids), $pageUrl);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $sites = $siteRepo->findByIds(array_slice($ids, $offset, self::PAGE_SIZE));
        $canonicalUrl = $base . $pageUrl($page);

        $pageTitle = $type->key;
        $intro = $session->translator->get('The map below shows the places carrying this identifier.');
        $metaDescription = mb_strimwidth($pageTitle . ' — ' . $intro, 0, 160, '');
        $imagePath = $identifierRepo->getRepresentativeImage($type->id);
        $ogImage = $imagePath !== null ? 'https://images.vici.org/crop/w1200xh630' . $imagePath : null;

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
        $this->assign('title', $pageTitle);
        $this->assign('identifier_key', $type->key);
        $this->assign('identifier_title', $pageTitle);
        $this->assign('identifier_descr', $intro);
        $this->assign('identifier_sites', $sites);
        $this->assign('total', count($ids));
        $this->assignSiteResults($sites);
        $this->assign('identifier_sites_heading', $session->translator->get('Places with this identifier'));
        $this->assign('identifier_no_sites', $session->translator->get('No published places carry this identifier.'));
        $this->assign('identifier_highlights', $siteRepo->getIdentifierHighlights($type->id, $lang));
        $this->assign('identifier_banner_img', $imagePath);
        $this->assign('meta_description', $metaDescription);
        $this->assign('meta_robots', 'noindex,follow');
        $this->assign('canonical_url', $canonicalUrl);
        $this->assign('hreflang_alternates', []);
        $this->assign('og_type', 'website');
        $this->assign('og_image', $ogImage);
        $this->assign('og_locale', $this->ogLocale($lang));
        $this->assign('jsonld', $this->encodeJsonLd($jsonLd));
    }

    private function ogLocale(string $lang): string
    {
        $ogLocales = ['en' => 'en_US', 'nl' => 'nl_NL', 'de' => 'de_DE', 'fr' => 'fr_FR'];
        return $ogLocales[$lang] ?? ($lang . '_' . strtoupper($lang));
    }

    private function encodeJsonLd(array $jsonLd): string
    {
        $json = json_encode($jsonLd,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        return $json === false ? '{}' : $json;
    }
}
