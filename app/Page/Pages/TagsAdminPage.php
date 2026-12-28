<?php

namespace Vici\Page\Pages;

use Vici\Page\PageRenderer;
use Vici\Session\Session;
use Vici\Security\AccessControl;
use Vici\DB\DBConnector;
use Vici\Model\Site\Tag\TagRepository;
use Vici\Model\Site\Tag\RelatedTags;
use Vici\I18n\Translator;

/**
 * Management page for tags (TAGS.md). Confirmed users create tags and
 * manage labels and descriptions in all languages; they may delete tags
 * that have no links. Trusted users additionally manage the strict mode
 * toggle (tag_img_strict). Admins additionally manage slugs, theme
 * texts, the visibility toggle, predicate/object, homepage promotion,
 * bulk tagging of images and places, merge and delete.
 */
class TagsAdminPage extends PageRenderer
{
    private string $template = 'tagsadmin.tpl';
    private int $cacheCleared = 0;
    private Translator $translator;

    public function __construct(Session $session)
    {
        $user = $session->hasUser() ? $session->getUser() : null;
        if ($user === null) {
            AccessControl::enforceUserAuthentication();
        }
        if (!$user->isConfirmed()) {
            AccessControl::denyAccess();
        }
        $this->translator = $session->translator;

        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);

        $repo = new TagRepository($session->getDBConnector());
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$session->isCsrfTokenValid($_POST['csrf_token'] ?? null)) {
                $error = $this->translator->get('Invalid form token. Please reload the page and try again.');
            } else {
                $error = $this->handlePost($repo, $session->getDBConnector(), $session->getAvailableLanguages(), $session->getUser()->getId());
                if ($error === null) {
                    // PRG: reload detail (or list after merge/delete, or
                    // after label edits by non-admins — their flow ends
                    // on the list)
                    $action = (string)($_POST['action'] ?? '');
                    $target = (int)($_POST['tag_id'] ?? 0);
                    if (in_array($action, ['merge', 'delete'], true)) {
                        $target = (int)($_POST['merge_into'] ?? 0);
                    }
                    $toList = $target <= 0
                        || $action === 'delete'
                        || ($action === 'save_labels' && !$this->getTemplateVars('is_admin'));
                    $query = '';
                    if (!$toList) {
                        $query = '?id=' . $target;
                    } elseif ($action === 'clear_related_cache') {
                        $query = '?cache_cleared=' . $this->cacheCleared;
                    }
                    header('Location: /tags' . $query);
                    exit;
                }
            }
        }

        if (isset($_GET['cache_cleared'])) {
            $message = sprintf(
                $session->translator->get('Related-tag caches cleared (%d files).'),
                (int)$_GET['cache_cleared']
            );
        }
        $this->assign('admin_message', $message);
        $this->assign('admin_error', $error);

        $tagId = (int)($_GET['id'] ?? 0);
        if (!empty($_GET['new'])) {
            // dedicated create page — the list page only links here
            $this->assign('tag_id', -1);
            $this->assign('create_langs', $session->getAvailableLanguages());
        } elseif ($tagId > 0) {
            $tag = $repo->getTag($tagId);
            if ($tag === null) {
                http_response_code(404);
                $this->assign('title', $session->translator->get('Tags'));
                $this->assign('tag_id', 0);
                $this->assign('tags', $this->listForList($session, $repo));
                return;
            }
            $labelsByLang = [];
            foreach ($repo->getLabels($tagId) as $row) {
                $labelsByLang[$row['tl_lang']] = $row;
            }
            $available = $session->getAvailableLanguages();
            $langs = [];
            foreach ($available as $lang) {
                $row = $labelsByLang[$lang] ?? null;
                $display = $row;
                if ($display === null) {
                    // what a visitor with this language would see: the first
                    // defined label walking the language chain from $lang on
                    foreach (array_merge([$lang], $available) as $candidate) {
                        if (isset($labelsByLang[$candidate])) {
                            $display = $labelsByLang[$candidate];
                            break;
                        }
                    }
                }
                $langs[] = ['lang' => $lang, 'row' => $row, 'display' => $display];
            }
            $this->assign('tag_id', $tagId);
            $this->assign('tag', $tag);
            $this->assign('tag_langs', $langs);
            $this->assign('predicates', $repo->getPredicates());
            $this->assign('use_count', $repo->getUseCount($tagId));
            if ($this->getTemplateVars('is_admin')) {
                $this->assign('taggable_images', $repo->countSiteImagesWithoutTag($tagId));
                $options = $repo->getSearchOptions($session->getLanguageChain());
                $this->assign('tag_name', $options[$tagId]['label'] ?? '#' . $tagId);
                unset($options[$tagId]);
                $this->assign('merge_groups', [$this->filterGroup('merge_into', 'choose tag', [], [], true)]);
                $this->assign('filter_options', ['search-tags' => $options]);
                $this->assign('taggable_sites', $repo->countImageSitesWithoutTag($tagId));
            }
        } else {
            $this->assign('tag_id', 0);
            $this->assign('tags', $this->listForList($session, $repo));
            $this->assign('create_langs', $session->getAvailableLanguages());
        }
        $this->assign('title', $session->translator->get('Tags'));
    }

    /**
     * Simplified tag list for all roles: one row per tag with the label
     * the user would see (first in the language chain) plus the other
     * language versions under a disclosure.
     */
    private function listForList(Session $session, TagRepository $repo): array
    {
        $rank = array_flip($session->getLanguageChain());
        $byTag = [];
        foreach ($repo->listByLang() as $row) {
            $byTag[$row['tag_id']][] = $row;
        }
        $tags = [];
        foreach ($byTag as $tagId => $langRows) {
            usort($langRows, function ($a, $b) use ($rank) {
                return ($rank[$a['tl_lang']] ?? PHP_INT_MAX) <=> ($rank[$b['tl_lang']] ?? PHP_INT_MAX)
                    ?: strcmp((string)$a['tl_lang'], (string)$b['tl_lang']);
            });
            $pageUrl = '/tag/' . $tagId;
            foreach ($langRows as $r) {
                if ($r['has_theme']) {
                    $pageUrl = $r['page_url'];
                    break;
                }
            }
            $tags[] = [
                'tag_id' => $tagId,
                'use_count' => $langRows[0]['use_count'],
                'page_url' => $pageUrl,
                'main' => $langRows[0],
                'others' => array_slice($langRows, 1),
            ];
        }
        return $tags;
    }

    private function handlePost(TagRepository $repo, DBConnector $db, array $languages, int $userId): ?string
    {
        $isAdmin = $this->getTemplateVars('is_admin');
        $isTrusted = $this->getTemplateVars('is_trusted');

        if (($_POST['action'] ?? '') === 'create') {
            $lang = trim((string)($_POST['create_lang'] ?? ''));
            $label = mb_substr(trim((string)($_POST['create_label'] ?? '')), 0, 63);
            if (!in_array($lang, $languages, true) || mb_strlen($label) < 2) {
                return $this->translator->get('A new tag needs a label of at least two characters and a language.');
            }
            try {
                $newId = $repo->createTag($label, $lang);
            } catch (\RuntimeException $e) {
                return $this->translateRepoError($e->getMessage());
            } catch (\Throwable $e) {
                return $this->translator->get('Could not create the tag.');
            }
            if ($newId === null) {
                return sprintf($this->translator->get('Label "%s" is already in use.'), $label);
            }
            $_POST['tag_id'] = $newId;
            return null;
        }

        if (($_POST['action'] ?? '') === 'clear_related_cache') {
            if (!$isAdmin) {
                return $this->translator->get('Only admins can rebuild caches.');
            }
            $this->cacheCleared = (new RelatedTags($repo))->clearCache();
            return null;
        }

        $tagId = (int)($_POST['tag_id'] ?? 0);
        if ($tagId <= 0 || $repo->getTag($tagId) === null) {
            return $this->translator->get('Unknown tag.');
        }

        try {
            switch ($_POST['action'] ?? '') {
                case 'save_labels':
                    return $this->saveLabels($repo, $db, $tagId, $languages, $isAdmin);

                case 'save_predicate':
                    if (!$isAdmin) {
                        return $this->translator->get('Only admins manage linked data.');
                    }
                    $predicate = trim((string)($_POST['predicate'] ?? ''));
                    $object = trim((string)($_POST['object'] ?? ''));
                    if ($predicate !== '') {
                        $valid = array_column($repo->getPredicates(), 'tp_predicate');
                        if (!in_array($predicate, $valid, true)) {
                            return $this->translator->get('Predicate is not in the managed vocabulary.');
                        }
                    }
                    if ($object !== '' && !preg_match('#^https?://\S+$#i', $object)) {
                        return $this->translator->get('Object must be a valid http(s) URI.');
                    }
                    if ($predicate === '' && $object !== '') {
                        return $this->translator->get('An object without a predicate is meaningless.');
                    }
                    if ($predicate !== '' && $object === '') {
                        return $this->translator->get('A predicate without an object is meaningless.');
                    }
                    $repo->setPredicateObject($tagId, $predicate !== '' ? $predicate : null, $object !== '' ? $object : null);
                    return null;

                case 'save_images':
                    if (!$isTrusted) {
                        return $this->translator->get('Only trusted users can change strict mode.');
                    }
                    $repo->setImgStrict($tagId, isset($_POST['img_strict']));
                    return null;

                case 'save_promo':
                    if (!$isAdmin) {
                        return $this->translator->get('Only admins manage homepage promotion.');
                    }
                    $repo->setPromo($tagId, isset($_POST['tag_promo']));
                    return null;

                case 'tag_all_images':
                    if (!$isAdmin) {
                        return $this->translator->get('Only admins can tag all images.');
                    }
                    $repo->linkAllSiteImages($tagId, $userId);
                    return null;

                case 'tag_all_sites':
                    if (!$isAdmin) {
                        return $this->translator->get('Only admins can tag all places.');
                    }
                    $repo->linkAllImageSites($tagId, $userId);
                    return null;

                case 'merge':
                    if (!$isAdmin) {
                        return $this->translator->get('Only admins can merge tags.');
                    }
                    $value = ($_POST['merge_into'] ?? '') ?: ($_POST['add-merge_into'] ?? '');
                    $into = is_string($value) ? (int)$repo->findTag(trim($value)) : 0;
                    $_POST['merge_into'] = $into;
                    if ($into <= 0 || $into === $tagId || $repo->getTag($into) === null) {
                        return $this->translator->get('Unknown target tag for merge.');
                    }
                    $repo->merge($tagId, $into);
                    return null;

                case 'delete':
                    if (!$isAdmin && $repo->getUseCount($tagId) > 0) {
                        return $this->translator->get('Only tags without any links can be deleted.');
                    }
                    $repo->delete($tagId);
                    return null;
            }
        } catch (\RuntimeException $e) {
            return $this->translateRepoError($e->getMessage());
        } catch (\Throwable $e) {
            return $this->translator->get('The operation failed. Please try again.');
        }
        return $this->translator->get('Unknown action.');
    }

    /**
     * Repository errors are sprintf'd English patterns; map them back to
     * a translation key where the message embeds values.
     */
    private function translateRepoError(string $msg): string
    {
        foreach (['Label', 'Slug'] as $field) {
            if (preg_match('/^' . $field . ' "(.*)" is already used by tag (\d+) \((\S+)\)\.$/', $msg, $m)) {
                return sprintf(
                    $this->translator->get($field . ' "%s" is already used by tag %d (%s).'),
                    $m[1], (int)$m[2], $m[3]
                );
            }
        }
        return $this->translator->get($msg);
    }

    private function saveLabels(TagRepository $repo, DBConnector $db, int $tagId, array $languages, bool $isAdmin): ?string
    {
        // Only an explicitly cleared label removes a translation.
        $languages = array_filter($languages, fn($lang) => isset($_POST['label_' . $lang]));

        // a label identifies exactly one tag across all languages —
        // validate everything before writing anything
        foreach ($languages as $lang) {
            $label = mb_substr(trim((string)($_POST['label_' . $lang] ?? '')), 0, 63);
            if ($label === '') {
                continue;
            }
            $owner = $repo->findTagByLabel($label);
            if ($owner !== null && $owner !== $tagId) {
                return sprintf($this->translator->get('Label "%s" is already used by tag %d.'), $label, $owner);
            }
        }

        // trusted users may not remove a language version that carries
        // admin-managed theme content (text or the visibility toggle)
        if (!$isAdmin) {
            $themeLangs = [];
            foreach ($repo->getLabels($tagId) as $row) {
                if (trim((string)($row['tl_text'] ?? '')) !== '' || (int)$row['tl_enabled'] === 1) {
                    $themeLangs[$row['tl_lang']] = true;
                }
            }
            foreach ($languages as $lang) {
                $label = mb_substr(trim((string)($_POST['label_' . $lang] ?? '')), 0, 63);
                if ($label === '' && isset($themeLangs[$lang])) {
                    return $this->translator->get('A language version with theme text can only be removed by an admin.');
                }
            }
        }

        $db->beginTransaction();
        try {
            foreach ($languages as $lang) {
                $label = mb_substr(trim((string)($_POST['label_' . $lang] ?? '')), 0, 63);
                if ($label === '') {
                    $repo->deleteLabel($tagId, $lang);
                    continue;
                }
                $descr = mb_substr(trim((string)($_POST['descr_' . $lang] ?? '')), 0, 255);
                if ($isAdmin) {
                    $slug = mb_substr(trim((string)($_POST['slug_' . $lang] ?? '')), 0, 63);
                    $title = mb_substr(trim((string)($_POST['title_' . $lang] ?? '')), 0, 255);
                    $text = trim((string)($_POST['text_' . $lang] ?? ''));
                    $enabled = isset($_POST['enabled_' . $lang]);
                    $repo->saveLabel($tagId, $lang, $label, $slug, $title, $descr, $text, $enabled);
                } else {
                    $repo->saveLabelBasics($tagId, $lang, $label, $descr);
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return null;
    }
}
