<?php

namespace Vici\Page\Api;

use Vici\Session\Session;
use Vici\Model\Site\Tag\TagRepository;
use Vici\Security\AccessControl;

class TagApiController
{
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
     * GET /api/tags?q=… — label suggestions starting at 2 characters,
     * most-used first, in the active language.
     */
    public function suggest(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $q = trim((string)($_GET['q'] ?? ''));
        if (mb_strlen($q) < 2) {
            echo '[]';
            return;
        }
        $repo = new TagRepository($this->session->getDBConnector());
        echo json_encode($repo->suggest($q, $this->session->getLanguage()),
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

}
