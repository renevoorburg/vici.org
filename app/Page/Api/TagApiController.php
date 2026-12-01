<?php

namespace Vici\Page\Api;

use Vici\Session\Session;
use Vici\Model\Site\Tag\TagRepository;

class TagApiController
{
    private Session $session;

    public function __construct(Session $session)
    {
        $this->session = $session;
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
