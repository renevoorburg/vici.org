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

    /**
     * GET /api/tags?labels=a,b,c — validation for the edit form's live
     * check: which comma-separated labels do not exist. Mirrors the
     * EditPage rules exactly: segments shorter than 2 characters are
     * skipped, lookup is global across languages.
     */
    public function validate(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $repo = new TagRepository($this->session->getDBConnector());
        $unknown = [];
        foreach (explode(',', (string)($_GET['labels'] ?? '')) as $label) {
            $label = mb_substr(trim($label), 0, 63);
            if (mb_strlen($label) >= 2 && $repo->findTagByLabel($label) === null) {
                $unknown[] = $label;
            }
        }
        echo json_encode(['unknown' => $unknown],
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
