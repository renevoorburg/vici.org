<?php

namespace Vici\Page\Pages;

use Vici\Identifiers\IdentifierTypeRepository;
use Vici\Model\Site\SiteRepository;
use Vici\Model\Site\SiteSearch;
use Vici\Model\Site\SiteTypeRepository;
use Vici\Model\Site\Tag\TagRepository;
use Vici\Page\PageRenderer;
use Vici\Session\Session;

/**
 * Search results in the layout of the tag pages: a map with every match
 * above a paged list (TAGS.md, "Zoekfunctie").
 */
class SearchPage extends PageRenderer
{
    private const PAGE_SIZE = 25;

    private Session $session;
    private TagRepository $tagRepo;
    /** @var array<string, string> labels of the identifier types by key */
    private array $identifierLabels = [];
    private string $template = 'search.tpl';
    /** @var array<int, string> tag slugs in the visitor's language */
    private array $slugs;

    public function __construct(Session $session)
    {
        $this->session = $session;
        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);
        $this->assign('js_translations', $session->translator->getTranslationsJson(['more', 'show on map', 'Close', 'more info'], 'markerdef.'));

        $db = $session->getDBConnector();
        $this->tagRepo = new TagRepository($db);
        $tagOptions = $this->tagRepo->getSearchOptions($session->getLanguageChain());
        $this->slugs = array_column(array_map(
            fn($id, $option) => [$id, $option['slug']], array_keys($tagOptions), $tagOptions), 1, 0);

        foreach ((new IdentifierTypeRepository($db))->all() as $type) {
            if ($type->isDisplayable()) {
                $this->identifierLabels[$type->key] = $type->label;
            }
        }

        [$params, $added] = $this->addTypedValues($_GET);
        $search = new SiteSearch($db, $params);
        if ($added && $search->unknown === []) {
            header('Location: ' . $this->url($search), true, 302);
            exit;
        }

        $ids = $search->siteIds();
        $pageCount = max(1, (int)ceil(count($ids) / self::PAGE_SIZE));
        $page = is_string($_GET['page'] ?? null) ? (int)$_GET['page'] : 1;
        $page = max(1, min($pageCount, $page));
        $offset = ($page - 1) * self::PAGE_SIZE;
        $sites = (new SiteRepository($db))->findByIds(array_slice($ids, $offset, self::PAGE_SIZE));

        $title = $session->translator->get('Search places');
        $this->assign('title', $search->query !== '' ? $title . ': ' . $search->query : $title);
        $this->assign('query', $search->query);
        $this->assign('is_search', !$search->isEmpty());
        $this->assign('total', count($ids));
        $this->assign('sites', $sites);
        $this->assignSiteResults($sites, $search->imagePathSql(), $search->tags);
        $this->assign('tag_pages', $search->query !== '' && $page === 1
            ? $this->tagRepo->searchThemePages($search->query, $session->getLanguageChain()) : []);
        $this->assign('search_filter', $search->queryString([]));
        $this->assign('unknown_filters', implode(', ', $search->unknown));

        $this->assignFilters($search, $tagOptions, new SiteTypeRepository($db));
        $this->assignPager($search, $page, $pageCount, $offset, count($ids));
    }

    /**
     * The form has a text field per filter for one more value: a tag by
     * label in any language or by slug, an identifier type by label or key.
     * The result is folded into the filter itself, so these fields never
     * show up in the final URL.
     *
     * @return array{array, bool} parameters, and whether the form was used
     */
    private function addTypedValues(array $params): array
    {
        $added = false;
        foreach (['tag', 'not', 'identifier', 'not-identifier'] as $target) {
            $typed = $params["add-$target"] ?? null;
            if (!is_string($typed)) {
                continue;
            }
            $added = true;
            $typed = trim($typed);
            if ($typed !== '') {
                $value = str_ends_with($target, 'identifier')
                    ? array_search(mb_strtolower($typed), array_map('mb_strtolower', $this->identifierLabels), true)
                    : $this->tagRepo->findTagByLabel($typed);
                $list = is_string($params[$target] ?? null) ? $params[$target] : '';
                $params[$target] = ltrim($list . ',' . ($value ?: str_replace(',', ' ', $typed)), ',');
            }
        }
        return [$params, $added];
    }

    private function url(SiteSearch $search, int $page = 1): string
    {
        $query = $search->queryString($this->slugs, $page);
        return '/search' . ($query !== '' ? '?' . $query : '');
    }

    private function assignFilters(SiteSearch $search, array $tagOptions, SiteTypeRepository $typeRepo): void
    {
        $types = [];
        foreach ($typeRepo->getAll() as $type) {
            $types[$type->title] = $this->session->translator->get($type->title);
        }
        asort($types, SORT_FLAG_CASE | SORT_STRING);

        $identifierOptions = [];
        foreach ($this->identifierLabels as $key => $label) {
            $identifierOptions[] = ['label' => $label, 'slug' => $key];
        }

        $groups = [];
        foreach ([
            ['tag', 'tags', 'with tag'],
            ['not', 'notTags', 'excluding tag'],
            ['identifier', 'identifiers', 'with identifier'],
            ['not-identifier', 'notIdentifiers', 'excluding identifier'],
        ] as [$target, $property, $label]) {
            $isIdentifier = str_ends_with($target, 'identifier');
            $chips = [];
            foreach ($search->$property as $key => $value) {
                $without = clone $search;
                unset($without->$property[$key]);
                $chips[] = [
                    'slug' => $isIdentifier ? $value : ($this->slugs[$value] ?? (string)$value),
                    'label' => $isIdentifier ? $this->identifierLabels[$value] : ($tagOptions[$value]['label'] ?? '#' . $value),
                    'remove_url' => $this->url($without),
                ];
            }
            $groups[] = [
                'target' => $target,
                'label' => $this->session->translator->get($label),
                'excludes' => str_starts_with($target, 'not'),
                'list' => $isIdentifier ? 'search-identifiers' : 'search-tags',
                'pill' => $isIdentifier ? 'pill-identifier' : 'pill-tag',
                'placeholder' => $this->session->translator->get($isIdentifier ? 'Identifier type' : 'Search tag'),
                'chips' => $chips,
                'value' => implode(',', array_column($chips, 'slug')),
            ];
        }

        $this->assign('types', $types);
        $this->assign('type_name', (string)$search->typeName);
        $this->assign('filter_groups', $groups);
        $this->assign('filter_options', ['search-tags' => $tagOptions, 'search-identifiers' => $identifierOptions]);
    }

    /** First, last and the pages around the current one; gap marks a jump. */
    private function assignPager(SiteSearch $search, int $page, int $pageCount, int $offset, int $total): void
    {
        $pages = [];
        $previous = 0;
        for ($number = 1; $number <= $pageCount; $number++) {
            if ($number === 1 || $number === $pageCount || abs($number - $page) <= 2) {
                $pages[] = [
                    'number' => $number,
                    'url' => $this->url($search, $number) . '#results',
                    'gap' => $number > $previous + 1,
                ];
                $previous = $number;
            }
        }
        $this->assign('page', $page);
        $this->assign('page_count', $pageCount);
        $this->assign('pages', $pages);
        $this->assign('prev_url', $page > 1 ? $this->url($search, $page - 1) . '#results' : null);
        $this->assign('next_url', $page < $pageCount ? $this->url($search, $page + 1) . '#results' : null);
        $this->assign('range_label', sprintf($this->session->translator->get('%d–%d of %d'),
            $offset + 1, min($offset + self::PAGE_SIZE, $total), $total));
    }
}
