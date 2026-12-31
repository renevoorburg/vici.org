<?php

namespace Vici\Page\Pages;

use Vici\Model\Site\Image\ImageLibraryRepository;
use Vici\Model\Site\Tag\TagRepository;
use Vici\Page\PageRenderer;
use Vici\Security\AccessControl;
use Vici\Session\Session;

class ImageLibraryPage extends PageRenderer
{
    public function __construct(Session $session)
    {
        if (!$session->hasUser() || !$session->getUser()->isTrusted()) {
            AccessControl::denyAccess();
        }
        header('Cache-Control: private, no-store');
        parent::__construct('images.tpl', $session);
        $this->assignTranslatedTemplateVars('images.tpl');
        // an empty folder is the root, with every collection
        $folder = is_string($_GET['folder'] ?? null) ? trim($_GET['folder'], '/') : '';
        $parts = $folder !== '' ? explode('/', $folder) : [];
        if (strlen($folder)>512 || array_intersect($parts, ['.', '..', ''])) {
            $folder = '';
            $parts = [];
        }
        $status = in_array($_GET['status'] ?? '', ['unlinked','linked','all'], true)
            ? $_GET['status'] : (in_array($folder, ['', 'uploads'], true) ? 'all' : 'unlinked');
        $search = is_string($_GET['find'] ?? null) ? mb_substr(trim($_GET['find']),0,100) : '';
        $repo = new ImageLibraryRepository($session->getDBConnector());
        // the root has no photos of its own
        $recursive = $folder === '' || ($_GET['scope'] ?? '') !== 'direct';
        $tagRepo = new TagRepository($session->getDBConnector());
        $tagOptions = $tagRepo->getSearchOptions($session->getLanguageChain());
        [$tags, $unknown] = $this->resolveTags('tag', $tagRepo, $tagOptions);
        [$notTags, $unknownNot] = $this->resolveTags('not', $tagRepo, $tagOptions);
        $tagged = in_array($_GET['tagged'] ?? '', ['yes','no'], true) ? $_GET['tagged'] : '';
        if ($tagged === 'no') {
            $tags = $notTags = $unknown = $unknownNot = [];
        }
        // like on /search an unknown required tag matches nothing
        $result = $repo->browse($folder, $status, $search, (int)($_GET['page'] ?? 1), $recursive,
            $unknown ? [...$tags, 0] : $tags, $notTags, $tagged);
        $tagOptions = $this->withCounts($tagOptions, $result['tagCounts']);
        $slugs = static fn(array $ids) => implode(',', array_map(static fn($id) => $tagOptions[$id]['slug'], $ids)) ?: null;
        $url = static fn(array $change) => '/images?' . str_replace('%2C', ',', http_build_query($change + [
            'folder'=>$folder ?: null, 'status'=>$status, 'find'=>$search ?: null, 'scope'=>$recursive ? null : 'direct',
            'tagged'=>$tagged ?: null, 'tag'=>$slugs($tags), 'not'=>$slugs($notTags),
        ]));
        $chips = static fn(string $target, array $ids) => array_map(static fn($id) => [
            'slug'=>$tagOptions[$id]['slug'], 'label'=>$tagOptions[$id]['label'],
            'remove_url'=>$url([$target=>$slugs(array_diff($ids, [$id]))]),
        ], $ids);
        $crumbs = [['name'=>$session->translator->get('All folders'), 'url'=>$url(['folder'=>null, 'scope'=>null])]];
        foreach ($parts as $i=>$part) {
            $crumbs[] = ['name'=>$part,'url'=>$url(['folder'=>implode('/',array_slice($parts,0,$i+1)), 'scope'=>null])];
        }
        foreach ($result['folders'] as $name=>&$child) {
            $child['url'] = $url(['folder'=>ltrim($folder.'/'.$name, '/'), 'scope'=>null]);
        }
        unset($child);
        $filters = [];
        foreach (['all'=>'All photos','linked'=>'Linked','unlinked'=>'Unlinked'] as $key=>$text) {
            $filters[$key] = ['url'=>$url(['status'=>$key]),'label'=>$session->translator->get($text)];
        }
        $taggedFilters = [];
        foreach ([''=>'all', 'yes'=>'tagged', 'no'=>'untagged'] as $key=>$text) {
            $change = ['tagged'=>$key ?: null] + match ($key) {
                'no' => ['tag'=>null, 'not'=>null],
                '' => ['tag'=>null],
                default => [],
            };
            $taggedFilters[$key] = ['url'=>$url($change), 'label'=>$session->translator->get($text)];
        }
        $this->assign($result + [
            'title'=>$session->translator->get('Photo library'),
            'folder'=>$folder, 'crumbs'=>$crumbs, 'filters'=>$filters,
            'status'=>$status, 'find'=>$search, 'clear'=>$url(['find'=>'']),
            'recursive'=>$recursive, 'scope_url'=>$url(['scope'=>$recursive ? 'direct' : null]),
            'next_folder_url'=>$result['nextFolder'] ? $url(['folder'=>$result['nextFolder']]) : null,
            'previous'=>$url(['page'=>$result['page']-1]), 'next'=>$url(['page'=>$result['page']+1]),
            'suggestions'=>$repo->suggestions($folder),
            'tagged'=>$tagged, 'tagged_filters'=>$taggedFilters,
            // a required tag implies tagged photos
            'tagged_current'=>$tags || $unknown ? 'yes' : $tagged,
            'filter_groups'=>$tagged === 'no' ? [] : [
                $this->filterGroup('tag', 'with tag', $chips('tag', $tags)),
                $this->filterGroup('not', 'excluding tag', $chips('not', $notTags)),
            ],
            'tagging_groups'=>[$this->filterGroup('apply', 'add tag', [], $tagRepo->getRecentTags($session->getUser()->getId()))],
            'filter_options'=>['search-tags'=>$tagOptions],
            'unknown_filters'=>implode(', ', [...$unknown, ...$unknownNot]),
        ]);
    }

    /**
     * The tags of a filter: slugs in any language or ids, and what was typed
     * without picking a suggestion.
     *
     * @return array{int[], string[]} tag ids and unknown values
     */
    private function resolveTags(string $target, TagRepository $repo, array $options): array
    {
        $ids = $unknown = [];
        $list = is_string($_GET[$target] ?? null) ? explode(',', $_GET[$target]) : [];
        $list[] = is_string($_GET["add-$target"] ?? null) ? $_GET["add-$target"] : '';
        foreach (array_slice(array_unique(array_filter(array_map('trim', $list))), 0, 10) as $value) {
            $id = $repo->findTag($value);
            if ($id !== null && isset($options[$id])) {
                $ids[] = $id;
            } else {
                $unknown[] = $value;
            }
        }
        return [array_values(array_unique($ids)), $unknown];
    }
}
