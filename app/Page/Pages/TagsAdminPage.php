<?php

namespace Vici\Page\Pages;

use Vici\Page\PageRenderer;
use Vici\Session\Session;
use Vici\Security\AccessControl;
use Vici\DB\DBConnector;
use Vici\Model\Site\Tag\TagRepository;
use Vici\Model\Site\Tag\RelatedTags;

/**
 * Management page for tags (TAGS.md). Trusted users manage labels and
 * descriptions in all languages and create new tags. Admins additionally
 * manage slugs, theme texts, the visibility toggle, predicate/object,
 * bulk image tagging, merge and delete.
 */
class TagsAdminPage extends PageRenderer
{
    private string $template = 'tagsadmin.tpl';
    private int $cacheCleared = 0;

    public function __construct(Session $session)
    {
        $user = $session->hasUser() ? $session->getUser() : null;
        if ($user === null || !$user->isTrusted()) {
            AccessControl::denyAccess();
        }

        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);

        $repo = new TagRepository($session->getDBConnector());
        $message = null;
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$session->isCsrfTokenValid($_POST['csrf_token'] ?? null)) {
                $error = 'Invalid form token. Please reload the page and try again.';
            } else {
                $error = $this->handlePost($repo, $session->getDBConnector(), $session->getAvailableLanguages(), $session->getUser()->getId());
                if ($error === null) {
                    // PRG: reload detail (or list after merge/delete)
                    $action = (string)($_POST['action'] ?? '');
                    $target = (int)($_POST['tag_id'] ?? 0);
                    if (in_array($action, ['merge', 'delete'], true)) {
                        $target = (int)($_POST['merge_into'] ?? 0);
                    }
                    $query = '';
                    if ($target > 0 && $action !== 'delete') {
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

        $tagId = (int)($_GET['id'] ?? $_POST['tag_id'] ?? 0);
        if ($tagId > 0) {
            $tag = $repo->getTag($tagId);
            if ($tag === null) {
                http_response_code(404);
                $this->assign('tag_id', 0);
                $this->assign('tags', $repo->listAll());
                return;
            }
            $labelsByLang = [];
            foreach ($repo->getLabels($tagId) as $row) {
                $labelsByLang[$row['tl_lang']] = $row;
            }
            $langs = [];
            foreach ($session->getAvailableLanguages() as $lang) {
                $langs[] = ['lang' => $lang, 'row' => $labelsByLang[$lang] ?? null];
            }
            $this->assign('tag_id', $tagId);
            $this->assign('tag', $tag);
            $this->assign('tag_langs', $langs);
            $this->assign('predicates', $repo->getPredicates());
            $this->assign('use_count', $repo->getUseCount($tagId));
            if ($this->getTemplateVars('is_admin')) {
                $this->assign('taggable_images', $repo->countSiteImagesWithoutTag($tagId));
            }
        } else {
            $this->assign('tag_id', 0);
            $this->assign('tags', $repo->listAll());
            $this->assign('create_langs', $session->getAvailableLanguages());
        }
        $this->assign('title', $session->translator->get('Tags'));
    }

    private function handlePost(TagRepository $repo, DBConnector $db, array $languages, int $userId): ?string
    {
        $isAdmin = $this->getTemplateVars('is_admin');

        if (($_POST['action'] ?? '') === 'create') {
            $lang = trim((string)($_POST['create_lang'] ?? ''));
            $label = mb_substr(trim((string)($_POST['create_label'] ?? '')), 0, 63);
            if (!in_array($lang, $languages, true) || mb_strlen($label) < 2) {
                return 'A new tag needs a label of at least two characters and a language.';
            }
            try {
                $newId = $repo->createTag($label, $lang);
            } catch (\RuntimeException $e) {
                return $e->getMessage();
            } catch (\Throwable $e) {
                return 'Could not create the tag.';
            }
            if ($newId === null) {
                return sprintf('Label "%s" is already in use.', $label);
            }
            $_POST['tag_id'] = $newId;
            return null;
        }

        if (($_POST['action'] ?? '') === 'clear_related_cache') {
            if (!$isAdmin) {
                return 'Only admins can rebuild caches.';
            }
            $this->cacheCleared = (new RelatedTags($repo))->clearCache();
            return null;
        }

        $tagId = (int)($_POST['tag_id'] ?? 0);
        if ($tagId <= 0 || $repo->getTag($tagId) === null) {
            return 'Unknown tag.';
        }

        try {
            switch ($_POST['action'] ?? '') {
                case 'save_labels':
                    return $this->saveLabels($repo, $db, $tagId, $languages, $isAdmin);

                case 'save_predicate':
                    if (!$isAdmin) {
                        return 'Only admins manage linked data.';
                    }
                    $predicate = trim((string)($_POST['predicate'] ?? ''));
                    $object = trim((string)($_POST['object'] ?? ''));
                    if ($predicate !== '') {
                        $valid = array_column($repo->getPredicates(), 'tp_predicate');
                        if (!in_array($predicate, $valid, true)) {
                            return 'Predicate is not in the managed vocabulary.';
                        }
                    }
                    if ($object !== '' && !preg_match('#^https?://\S+$#i', $object)) {
                        return 'Object must be a valid http(s) URI.';
                    }
                    if ($predicate === '' && $object !== '') {
                        return 'An object without a predicate is meaningless.';
                    }
                    $repo->setPredicateObject($tagId, $predicate !== '' ? $predicate : null, $object !== '' ? $object : null);
                    return null;

                case 'save_images':
                    $repo->setImgStrict($tagId, isset($_POST['img_strict']));
                    return null;

                case 'save_promo':
                    if (!$isAdmin) {
                        return 'Only admins manage homepage promotion.';
                    }
                    $repo->setPromo($tagId, isset($_POST['tag_promo']));
                    return null;

                case 'tag_all_images':
                    if (!$isAdmin) {
                        return 'Only admins can tag all images.';
                    }
                    $repo->linkAllSiteImages($tagId, $userId);
                    return null;

                case 'merge':
                    if (!$isAdmin) {
                        return 'Only admins can merge tags.';
                    }
                    $into = (int)($_POST['merge_into'] ?? 0);
                    if ($into <= 0 || $into === $tagId || $repo->getTag($into) === null) {
                        return 'Unknown target tag for merge.';
                    }
                    $repo->merge($tagId, $into);
                    return null;

                case 'delete':
                    if (!$isAdmin) {
                        return 'Only admins can delete tags.';
                    }
                    $repo->delete($tagId);
                    return null;
            }
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        } catch (\Throwable $e) {
            return 'The operation failed. Please try again.';
        }
        return 'Unknown action.';
    }

    private function saveLabels(TagRepository $repo, DBConnector $db, int $tagId, array $languages, bool $isAdmin): ?string
    {
        // a label identifies exactly one tag across all languages —
        // validate everything before writing anything
        foreach ($languages as $lang) {
            $label = mb_substr(trim((string)($_POST['label_' . $lang] ?? '')), 0, 63);
            if ($label === '') {
                continue;
            }
            $owner = $repo->findTagByLabel($label);
            if ($owner !== null && $owner !== $tagId) {
                return sprintf('Label "%s" is already in use by tag %d.', $label, $owner);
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
                    return 'A language version with theme text can only be removed by an admin.';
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
                $descr = trim((string)($_POST['descr_' . $lang] ?? ''));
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
