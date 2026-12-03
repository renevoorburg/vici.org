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
        $base = rtrim($session->getViciBase(), '/');
        $canonicalUrl = $base . '/tag/' . rawurlencode($row['tl_slug']);

        $urlsByLang = [];
        foreach ($repo->getTextVersions($tagId) as $v) {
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

        $this->assign('show_footer_arrow', true);

        // the content language is the label's language, not the UI language
        // an admin-set tl_title replaces the tag label as the page heading
        $pageTitle = trim((string)($row['tl_title'] ?? '')) !== '' ? $row['tl_title'] : $row['tl_label'];
        $sites = $repo->getSitesForTag($tagId, $row['tl_lang']);
        $tag = $repo->getTag($tagId);
        $imagePath = $repo->getRepresentativeImage($tagId);
        $ogImage = $imagePath !== null ? 'https://images.vici.org/auto' . $imagePath : null;
        $modified = !empty($row['tl_modified']) ? date('Y-m-d\TH:i:sP', strtotime($row['tl_modified'])) : null;
        $ogLocales = ['en' => 'en_US', 'nl' => 'nl_NL', 'de' => 'de_DE', 'fr' => 'fr_FR'];
        $ogLocale = $ogLocales[$row['tl_lang']] ?? ($row['tl_lang'] . '_' . strtoupper($row['tl_lang']));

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
        // the tag's linked-data object identifies the entity this page is
        // about (e.g. a Wikidata item); additionalType is a classification
        // rather than a subject, so it maps to its own property
        if (!empty($tag['tag_object'])) {
            if (in_array($tag['tag_predicate'] ?? '', [
                'https://schema.org/additionalType',
                'http://schema.org/additionalType',
            ], true)) {
                $jsonLd['additionalType'] = $tag['tag_object'];
            } else {
                $jsonLd['about'] = ['@type' => 'Thing', '@id' => $tag['tag_object']];
            }
        }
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
        $jsonLdJson = json_encode($jsonLd,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($jsonLdJson === false) {
            $jsonLdJson = '{}';
        }

        $this->assign('lang', $row['tl_lang']);
        $this->assign('title', $pageTitle);
        $this->assign('tag_title', $pageTitle);
        $this->assign('tag_descr', $row['tl_descr']);
        $this->assign('tag_text', self::sanitizeThemeHtml($row['tl_text']));   // admin-authored HTML, sanitized
        $this->assign('tag_id', $tagId);
        $this->assign('tag_sites', $sites);
        $this->assign('tag_sites_heading', (new Translator($row['tl_lang']))->get('Places with this tag'));
        $this->assign('meta_description', $metaDescription);
        $this->assign('canonical_url', $canonicalUrl);
        $this->assign('hreflang_alternates', $hreflangAlternates);
        $this->assign('og_image', $ogImage);
        $this->assign('og_locale', $ogLocale);
        $this->assign('article_modified', $modified);
        $this->assign('jsonld', $jsonLdJson);
    }

    /**
     * Whitelist sanitizer for admin-authored theme HTML: keeps basic rich
     * text (headings, emphasis, lists, quotes, links, images, tables) and
     * strips scripts, embedded content, event handlers and inline styles.
     */
    private static function sanitizeThemeHtml(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $doc->loadHTML('<meta charset="UTF-8"><div id="theme-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        $root = $doc->getElementById('theme-root');
        if ($root === null) {
            return '';
        }
        self::sanitizeThemeChildren($root);
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    private static function sanitizeThemeChildren(\DOMNode $parent): void
    {
        $allowed = [
            'p' => true, 'h1' => true, 'h2' => true, 'h3' => true, 'h4' => true,
            'h5' => true, 'h6' => true, 'strong' => true, 'em' => true, 'b' => true,
            'i' => true, 'u' => true, 's' => true, 'small' => true, 'ul' => true,
            'ol' => true, 'li' => true, 'br' => true, 'hr' => true, 'blockquote' => true,
            'q' => true, 'cite' => true, 'code' => true, 'pre' => true, 'sup' => true,
            'sub' => true, 'span' => true, 'div' => true, 'a' => true, 'img' => true,
            'figure' => true, 'figcaption' => true, 'table' => true, 'thead' => true,
            'tbody' => true, 'tr' => true, 'td' => true, 'th' => true, 'dl' => true,
            'dt' => true, 'dd' => true,
        ];
        $drop = [
            'script' => true, 'style' => true, 'iframe' => true, 'object' => true,
            'embed' => true, 'link' => true, 'meta' => true, 'base' => true,
            'form' => true, 'input' => true, 'button' => true, 'textarea' => true,
            'select' => true, 'option' => true, 'video' => true, 'audio' => true,
            'source' => true, 'track' => true,
        ];

        $nodes = $parent->childNodes;
        for ($i = $nodes->length - 1; $i >= 0; $i--) {
            $child = $nodes->item($i);
            if ($child instanceof \DOMElement) {
                // sanitize descendants before unwrapping disallowed elements,
                // so their children are cleaned before being moved out
                self::sanitizeThemeChildren($child);

                $tag = strtolower($child->tagName);
                if (isset($drop[$tag])) {
                    $parent->removeChild($child);
                    continue;
                }
                if (!isset($allowed[$tag])) {
                    while ($child->firstChild !== null) {
                        $parent->insertBefore($child->firstChild, $child);
                    }
                    $parent->removeChild($child);
                    continue;
                }

                $allowedAttrs = ['class' => true, 'id' => true, 'title' => true];
                if ($tag === 'a') {
                    $allowedAttrs += ['href' => true, 'target' => true, 'rel' => true];
                } elseif ($tag === 'img') {
                    $allowedAttrs += ['src' => true, 'alt' => true, 'width' => true, 'height' => true];
                } elseif ($tag === 'td' || $tag === 'th') {
                    $allowedAttrs += ['colspan' => true, 'rowspan' => true];
                }
                for ($a = $child->attributes->length - 1; $a >= 0; $a--) {
                    $attr = $child->attributes->item($a);
                    $name = strtolower($attr->name);
                    if (!isset($allowedAttrs[$name]) || strpos($name, 'on') === 0 || $name === 'style') {
                        $child->removeAttribute($attr->name);
                        continue;
                    }
                    if (($tag === 'a' && $name === 'href') || ($tag === 'img' && $name === 'src')) {
                        if (!self::isSafeUrl($attr->value)) {
                            $child->removeAttribute($attr->name);
                        }
                    } elseif ($tag === 'a' && $name === 'target') {
                        if (!in_array(strtolower($attr->value), ['_blank', '_self', '_parent', '_top'], true)) {
                            $child->removeAttribute($attr->name);
                        }
                    } elseif (($tag === 'td' || $tag === 'th') && ($name === 'colspan' || $name === 'rowspan')) {
                        if (!ctype_digit($attr->value)) {
                            $child->removeAttribute($attr->name);
                        }
                    } elseif ($tag === 'img' && ($name === 'width' || $name === 'height')) {
                        if (!ctype_digit($attr->value)) {
                            $child->removeAttribute($attr->name);
                        }
                    }
                }
                if ($tag === 'a' && strtolower($child->getAttribute('target')) === '_blank') {
                    $rel = $child->getAttribute('rel');
                    if (stripos($rel, 'noopener') === false) {
                        $child->setAttribute('rel', trim(($rel !== '' ? $rel . ' ' : '') . 'noopener'));
                    }
                }
            } elseif ($child instanceof \DOMText || $child instanceof \DOMEntityReference) {
                // text is escaped by saveHTML() on output
            } else {
                $parent->removeChild($child);
            }
        }
    }

    private static function isSafeUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }
        if ($url[0] === '/' || $url[0] === '#' || $url[0] === '?') {
            return true;
        }
        return preg_match('#^(https?|mailto|tel):#i', $url) === 1;
    }
}
