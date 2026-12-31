<?php

namespace Vici\Page;

use Smarty;
use Vici\Model\Site\SiteCollection;
use Vici\Model\Site\SiteRepository;
use Vici\Model\Site\Tag\TagRepository;
use Vici\Model\Site\Tag\TagSelection;
use Vici\Session\Session;

class PageRenderer extends Smarty
{

    protected const PAGE_SIZE = 25;
    private const MAX_RESULT_PILLS = 5;

    private Session $session;
    protected string $baseTemplate = 'base.tpl';
    
    public function __construct(string $template, Session $session)
    {
        parent::__construct();

        $this->setTemplateDir(__DIR__ . '/../../templates');
        $this->setCompileDir(__DIR__ . '/../../var/templates_compile');
        $this->setCacheDir(__DIR__ . '/../../var/templates_cache');
        $this->setConfigDir(__DIR__ . '/../../config/smarty');

        $this->session = $session;

        /* cache-busting for static assets: version = the file's mtime, so
           a changed js/css file busts immediately instead of only after
           midnight (the previous ?v=%Y%m%d scheme). Usage in templates:
           /js/vici.js?v={assetv file='/js/vici.js'} */
        $publicDir = __DIR__ . '/../../public';
        $this->registerPlugin('function', 'assetv', function (array $params) use ($publicDir) {
            $file = $params['file'] ?? '';
            if ($file === '' || $file[0] !== '/' || str_contains($file, '..')) {
                return '0';
            }
            $basePath = realpath($publicDir);
            $path = realpath($publicDir . $file);
            if ($path === false || !str_starts_with($path, $basePath . '/')) {
                return '0';
            }
            $mtime = filemtime($path);
            return $mtime !== false ? (string)$mtime : '0';
        });

        $this->setTemplate($template);
        $this->assignTranslatedTemplateVars($this->baseTemplate);
        $this->assign('availableLanguages', $this->session->getAvailableLanguages());
        // language links keep the current query string (e.g. ?q= on /search)
        $langQuery = $_GET;
        $languageUrls = [];
        foreach ($this->session->getAvailableLanguages() as $code) {
            $langQuery['lang'] = $code;
            $languageUrls[] = ['code' => $code, 'url' => '?' . http_build_query($langQuery)];
        }
        $this->assign('language_urls', $languageUrls);
        $this->assign('viciToken', $_ENV['VICITOKEN']);
        $this->assign('sessionLanguage', $this->session->getLanguage());
        $this->assign('lang', $this->session->getLanguage());
        if (isset($_ENV['VICIBASE'])) {
            $this->assign('vicibase', $_ENV['VICIBASE']);
        }
        $this->assign('is_admin',
            $this->session->hasUser() && $this->session->getUser()->isAdmin());
        $this->assign('is_trusted',
            $this->session->hasUser() && $this->session->getUser()->isTrusted());
        $this->assign('is_confirmed',
            $this->session->hasUser() && $this->session->getUser()->isConfirmed());
        if ($this->session->hasUser()) {
            $user = $this->session->getUser();
            $this->assign('username', $user->getName());
            $this->assign('user_id', $user->getId());
            $this->assign('csrf_token', $this->session->getCsrfToken());
            // profile creation requires one non-hidden point (SettingsPage)
            $this->assign('can_create_profile',
                (new \Vici\Model\Site\SiteRepository($this->session->getDBConnector()))
                    ->hasVisibleCreation($user->getId()));
        }
            
    }

    protected function limitSiteList(array &$sites): void
    {
        if (count($sites) > SiteCollection::LIST_LIMIT) {
            unset($sites[SiteCollection::LIST_LIMIT]);
            $this->assign('site_list_notice', sprintf(
                $this->session->translator->get('Only the first %d places are listed.'),
                SiteCollection::LIST_LIMIT
            ));
        }
    }

    /**
     * One picker of include/filter_groups.tpl.
     *
     * @param string $target URL parameter; not… excludes, …identifier picks identifier types
     * @param array<array{slug: string, label: string, remove_url: string}> $chips applied values
     * @param int[]|null $firstTags null on a filter; a field that picks from all tags lists these first
     * @param bool $single at most one value
     */
    protected function filterGroup(string $target, string $label, array $chips, ?array $firstTags = null, bool $single = false): array
    {
        $isIdentifier = str_ends_with($target, 'identifier');
        return [
            'target' => $target,
            'label' => $this->session->translator->get($label),
            'excludes' => str_starts_with($target, 'not'),
            'list' => $isIdentifier ? 'search-identifiers' : 'search-tags',
            'pill' => $isIdentifier ? 'pill-identifier' : 'pill-tag',
            'placeholder' => $this->session->translator->get($isIdentifier ? 'Identifier type' : 'Search tag'),
            'chips' => $chips,
            'value' => implode(',', array_column($chips, 'slug')),
            'first' => $firstTags,
            'single' => $single,
        ];
    }

    /** Options for include/filter_options.tpl with the number of results per option. */
    protected function withCounts(array $options, array $counts): array
    {
        foreach ($options as $id => &$option) {
            $option['count'] = (int)($counts[$id] ?? 0);
        }
        return $options;
    }

    /**
     * What include/pager.tpl and the range above the list show: the first
     * and last page and those around the current one; gap marks a jump.
     *
     * @param callable(int): string $url URL of a page by number
     * @return int the current page, from ?page= and within range
     */
    protected function assignPager(int $total, callable $url): int
    {
        $pageCount = max(1, (int)ceil($total / self::PAGE_SIZE));
        $page = is_string($_GET['page'] ?? null) ? (int)$_GET['page'] : 1;
        $page = max(1, min($pageCount, $page));
        $offset = ($page - 1) * self::PAGE_SIZE;

        $pages = [];
        $previous = 0;
        for ($number = 1; $number <= $pageCount; $number++) {
            if ($number === 1 || $number === $pageCount || abs($number - $page) <= 2) {
                $pages[] = [
                    'number' => $number,
                    'url' => $url($number) . '#results',
                    'gap' => $number > $previous + 1,
                ];
                $previous = $number;
            }
        }
        $this->assign('page', $page);
        $this->assign('page_count', $pageCount);
        $this->assign('pages', $pages);
        $this->assign('prev_url', $page > 1 ? $url($page - 1) . '#results' : null);
        $this->assign('next_url', $page < $pageCount ? $url($page + 1) . '#results' : null);
        $this->assign('range_label', sprintf($this->session->translator->get('%d–%d of %d'),
            $offset + 1, min($offset + self::PAGE_SIZE, $total), $total));
        return $page;
    }

    /**
     * What include/site_results.tpl shows per site besides the site itself,
     * by site id. Several lists on one page can be passed together.
     *
     * @param iterable<\Vici\Model\Site\Site> $sites
     * @param string|null $imageSql photo choice, the default photo when null
     * @param int[] $firstTags tags to show first, so they are never cut off
     */
    protected function assignSiteResults(iterable $sites, ?string $imageSql = null, array $firstTags = []): void
    {
        $byId = [];
        foreach ($sites as $site) {
            $byId[$site->id] = $site;
        }
        $db = $this->session->getDBConnector();
        $translator = $this->session->translator;
        $lang = $this->session->getLanguage();
        $images = (new SiteRepository($db))->getListImages(array_keys($byId), $imageSql ?? TagSelection::imagePath(0, false));
        $pills = (new TagRepository($db))->getPillsForSites(array_keys($byId), $this->session->getLanguageChain());

        $results = [];
        foreach ($byId as $id => $site) {
            $locale = $site->locales->getByLanguage($lang);
            $title = trim((string)$locale?->title) ?: (string)$site->defaultTitle;
            $summary = trim((string)$locale?->summary) ?: trim((string)$site->defaultSummary);

            $tags = $pills[$id] ?? [];
            usort($tags, fn($a, $b) =>
                in_array($b['ptl_tag'], $firstTags, true) <=> in_array($a['ptl_tag'], $firstTags, true));
            $cut = array_slice($tags, self::MAX_RESULT_PILLS);

            $results[$id] = [
                'title' => $title,
                'summary' => $summary === trim($title) ? '' : $summary,
                'type' => $translator->get($site->type->title),
                'toponym' => implode(', ', array_filter([
                    $site->toponym->countryName[$lang], $site->toponym->placeName[$lang]])),
                'img' => $images[$id] ?? null,
                'tags' => array_slice($tags, 0, self::MAX_RESULT_PILLS),
                'more_tags' => count($cut),
                'more_tags_title' => implode(', ', array_column($cut, 'label')),
            ];
        }
        $this->assign('tag_indirect_hint', $translator->get('Tag on a linked image'));
        $this->assign('site_results', $results);
    }

    public function setTemplate(string $template): self
    {
        $this->assign('template', $template);
        return $this;
    }
    
    public function setLanguage(string $language): self
    {
        $this->assign('language', $language);
        return $this;
    }
    
    public function display($template = null, $cache_id = null, $compile_id = null, $parent = null)
    {
        if ($template === null) {
            $template = $this->getTemplateVars('template');
            if ($template === null) {
                throw new \Exception('No template specified. Use setTemplate() or provide a template parameter.');
            }
        }
        
        parent::display($template, $cache_id, $compile_id, $parent);
    }

    public function setBaseTemplate(string $baseTemplate): self
    {
        $this->baseTemplate = $baseTemplate;
        return $this;
    }

    protected function assignTranslatedTemplateVars(string $template)
    {
        $baseVars = $this->getDefaultTemplateVars($template);
        
        foreach ($baseVars as $var => $defaultValue) {
            $this->assign($var, $this->session->translator->get($defaultValue));
        }
    }

    private function getDefaultTemplateVars(string $template): array 
    {
        $templateBaseName = pathinfo($template, PATHINFO_FILENAME);
        $cacheFile = $this->getCacheDir() . '/' . $templateBaseName . '_template_vars.php';

        $baseVars = [];
        $templateFile = $this->getTemplateDir()[0] . '/' . $template;
        // the cache also holds the variables of included templates, so a change
        // in any template makes it stale
        $templateDir = $this->getTemplateDir()[0];
        $changed = max(array_map('filemtime', array_merge(
            glob($templateDir . '/*.tpl'), glob($templateDir . '/include/*.tpl'))));
        if (!file_exists($cacheFile) || filemtime($cacheFile) <= $changed) {
            $baseVars = $this->createDefaultTemplateVarsCache($templateFile, $cacheFile);
        } else {
            $baseVars = include($cacheFile);
        }
        return $baseVars;
    }
    
    private function createDefaultTemplateVarsCache(string $templateFile, string $cacheFile): array
    {
        $templateDir = dirname($templateFile);
        $baseVars = [];
        $templateContent = file_get_contents($templateFile);

        // Recursief: zoek alle {include file="..."} tags
        preg_match_all('/{include file="([^"]+)"/', $templateContent, $includeMatches, PREG_SET_ORDER);
        foreach ($includeMatches as $includeMatch) {
            $includePath = $includeMatch[1];
            // Maak pad absoluut tov template-map
            $includeFile = $templateDir . '/' . $includePath;
            if (!file_exists($includeFile)) {
                // Probeer relatief aan de hoofd template dir als fallback
                $altIncludeFile = __DIR__ . '/../../../templates/' . $includePath;
                if (file_exists($altIncludeFile)) {
                    $includeFile = $altIncludeFile;
                } else {
                    continue; // Sla niet-bestaande includes over
                }
            }
            $includeVars = $this->createDefaultTemplateVarsCache($includeFile, sys_get_temp_dir() . '/vici_tpl_cache_' . md5($includeFile) . '.php');
            // Alleen toevoegen als de key nog niet bestaat (hoofdtemplate heeft voorrang)
            foreach ($includeVars as $k => $v) {
                if (!array_key_exists($k, $baseVars)) {
                    $baseVars[$k] = $v;
                }
            }
        }

        // Zoek alle Smarty variabelen met standaardwaarden
        preg_match_all('/{\$([\w_]+)\|default:"([^"]+)"[^}]*}/', $templateContent, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $baseVars[$match[1]] = $match[2];
        }
        file_put_contents($cacheFile, '<?php return ' . var_export($baseVars, true) . ';');
        return $baseVars;
    }

    /**
     * Whitelist sanitizer for editor-authored HTML: keeps basic rich text
     * (headings, emphasis, lists, quotes, links, images, tables) and strips
     * scripts, embedded content, event handlers and inline styles.
     */
    protected static function sanitizeRichHtml(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $doc->loadHTML('<meta charset="UTF-8"><div id="rich-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        $root = $doc->getElementById('rich-root');
        if ($root === null) {
            return '';
        }
        self::sanitizeRichChildren($root);
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    private static function sanitizeRichChildren(\DOMNode $parent): void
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
                self::sanitizeRichChildren($child);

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
                } elseif ($tag === 'cite') {
                    $allowedAttrs += ['href' => true];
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
                    if (($tag === 'a' && $name === 'href') || ($tag === 'cite' && $name === 'href') || ($tag === 'img' && $name === 'src')) {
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
        if ($url === '' || preg_match('/[\x00-\x20<>"\']/', $url) === 1) {
            return false;
        }
        if ($url[0] === '/' || $url[0] === '#' || $url[0] === '?') {
            return true;
        }
        return preg_match('#^(https?|mailto|tel):#i', $url) === 1;
    }
}
