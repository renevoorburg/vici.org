<?php

namespace Vici\Page\Api;

use Vici\Model\Site\Image\ImageLibraryRepository;
use Vici\Session\Session;
use Vici\Model\Site\Tag\TagRepository;
use Vici\Security\AccessControl;

class TagApiController
{
    private const MAX_BULK_TAGS = 100;

    private Session $session;

    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    public function imageTags(): void
    {
        header('Cache-Control: private, no-store');
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->session->hasUser() || !$this->session->getUser()->isTrusted()) {
            AccessControl::denyAccess();
        }
        $method = $_SERVER['REQUEST_METHOD'];
        if (!in_array($method, ['GET', 'POST'], true)) {
            http_response_code(405);
            return;
        }
        $db = $this->session->getDBConnector();
        $id = filter_var($_GET['image'] ?? null, FILTER_VALIDATE_INT);
        $visible = $db->prepare('SELECT img_id FROM images WHERE img_id=? AND img_hide=0');
        $visible->execute([$id]);
        if (!$id || !$visible->fetchColumn()) {
            http_response_code(404);
            return;
        }
        $repo = new TagRepository($db);
        if ($method === 'POST') {
            $csrf = $_POST['csrf_token'] ?? null;
            if (!is_string($csrf) || !$this->session->isCsrfTokenValid($csrf)) {
                AccessControl::denyAccess();
            }
            $add = $_POST['add_tags'] ?? [];
            $remove = $_POST['remove_tags'] ?? [];
            if (!is_array($add) || !is_array($remove) || array_filter($add, 'is_array')
                || array_filter($remove, static fn($id) => !is_string($id) || !ctype_digit($id))) {
                http_response_code(400);
                return;
            }
            $repo->editImageTags($id, $this->session->getUser()->getId(), $this->session->getLanguage(), $add, $remove);
        }
        echo json_encode($repo->getForImage($id, $this->session->getLanguageChain()), JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * POST /api/bulk-image-tags — the photo library changes the tags of the
     * selected photos. Action change takes images, add and remove (ids with
     * commas) and answers with an undo token. Action undo takes that token;
     * only the last change of the session can be undone.
     */
    public function bulkImageTags(): void
    {
        header('Cache-Control: private, no-store');
        header('Content-Type: application/json; charset=utf-8');
        $csrf = $_POST['csrf_token'] ?? null;
        if (!$this->session->hasUser() || !$this->session->getUser()->isTrusted()
            || !is_string($csrf) || !$this->session->isCsrfTokenValid($csrf)) {
            AccessControl::denyAccess();
        }
        $repo = new TagRepository($this->session->getDBConnector());
        $user = $this->session->getUser()->getId();
        try {
            $result = match ($_POST['action'] ?? null) {
                'change' => $this->changeImageTags($repo, $user),
                'undo' => $this->undoImageTags($repo, $user),
                default => throw new \InvalidArgumentException(),
            };
            echo json_encode($result);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo '{"error":"invalid"}';
        } catch (\DomainException $e) {
            http_response_code(409);
            echo '{"error":"changed"}';
        }
    }

    /** @return int[] */
    private function idList(mixed $list, int $max): array
    {
        if (!is_string($list) || preg_match('/^[1-9]\d{0,8}(,[1-9]\d{0,8})*$/D', $list) !== 1) {
            throw new \InvalidArgumentException();
        }
        $ids = array_values(array_unique(array_map('intval', explode(',', $list))));
        return count($ids) <= $max ? $ids : throw new \InvalidArgumentException();
    }

    private function changeImageTags(TagRepository $repo, int $user): array
    {
        $images = $this->idList($_POST['images'] ?? null, ImageLibraryRepository::PAGE_SIZE);
        $add = isset($_POST['add']) ? $this->idList($_POST['add'], self::MAX_BULK_TAGS) : [];
        $remove = isset($_POST['remove']) ? $this->idList($_POST['remove'], self::MAX_BULK_TAGS) : [];
        if ((!$add && !$remove) || array_intersect($add, $remove)) {
            throw new \InvalidArgumentException();
        }
        $change = $repo->changeImageTags($add, $remove, $images, $user);
        $token = bin2hex(random_bytes(8));
        $_SESSION['image_tags_undo'] = ['token' => $token] + $change;
        $changed = array_unique([...array_merge([], ...$change['added']), ...array_column($change['removed'], 'itl_img')]);
        return ['images' => count($changed), 'undo' => $token];
    }

    private function undoImageTags(TagRepository $repo, int $user): array
    {
        $change = $_SESSION['image_tags_undo'] ?? null;
        if ($change === null || $change['token'] !== ($_POST['token'] ?? null)) {
            throw new \DomainException('Nothing to undo');
        }
        $repo->undoImageTags($change, $user);
        unset($_SESSION['image_tags_undo']);
        return ['undone' => true];
    }

    /**
     * GET /api/tags?q=… — label suggestions starting at 2 characters,
     * most-used first, in the active language. GET /api/tags?all gives
     * every tag, for the editor before anything is typed. With &images the
     * counts are those of images instead of places.
     */
    public function suggest(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $forImages = isset($_GET['images']);
        if (isset($_GET['all'])) {
            $choices = (new TagRepository($this->session->getDBConnector()))
                ->getEditorChoices($this->session->getLanguageChain(), $this->session->getUser()->getId(), $forImages);
            echo json_encode($choices, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            return;
        }
        $q = trim((string)($_GET['q'] ?? ''));
        if (mb_strlen($q) < 2) {
            echo '[]';
            return;
        }
        $repo = new TagRepository($this->session->getDBConnector());
        echo json_encode($repo->suggest($q, $this->session->getLanguage(), $forImages),
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

}
