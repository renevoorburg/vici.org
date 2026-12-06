<?php

namespace Vici\Page\Pages;

use Vici\Page\PageRenderer;
use Vici\Session\Session;
use Vici\Security\AccessControl;
use Vici\Identifiers\IdentifierTypeRepository;
use Vici\Identifiers\IdentifierType;

/**
 * Admin screen for the identifier type table (IDENTIFIERS.md §2.5):
 * add/edit types, manage patterns and templates as data, set status and
 * ordering. A probe field (/api/extid) tests a sample value live.
 */
class ExtIdsAdminPage extends PageRenderer
{
    private string $template = 'extidsadmin.tpl';

    public function __construct(Session $session)
    {
        $user = $session->hasUser() ? $session->getUser() : null;
        if ($user === null || !$user->isAdmin()) {
            AccessControl::denyAccess();
        }

        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);

        $repo = new IdentifierTypeRepository($session->getDBConnector());
        $error = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$session->isCsrfTokenValid($_POST['csrf_token'] ?? null)) {
                $error = 'Invalid form token. Please reload the page and try again.';
            } else {
                $error = $this->handlePost($repo);
                if ($error === null) {
                    header('Location: /extids' . (($_POST['action'] ?? '') === 'save'
                        ? '?id=' . (int)$_POST['ext_id'] : ''));
                    exit;
                }
            }
        }
        $this->assign('admin_error', $error);

        $typeId = (int)($_GET['id'] ?? $_POST['ext_id'] ?? 0);
        $type = $typeId > 0 ? $repo->byId($typeId) : null;
        // a failed save echoes the posted values back into the form
        $postedSave = $error !== null && ($_POST['action'] ?? '') === 'save';
        if ($postedSave) {
            $type = $this->typeFromPost();
            $typeId = $type->id;
        }
        $this->assign('type_id', $type !== null ? $type->id : 0);
        $this->assign('type', $type);
        if ($type !== null) {
            $counts = $repo->usageCounts();
            $this->assign('type_patterns_json', $postedSave
                ? trim((string)($_POST['ext_patterns'] ?? ''))
                : json_encode($type->patterns, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->assign('type_use_count', $counts[$type->id] ?? 0);
        }
        if ($type === null) {
            $counts = $repo->usageCounts();
            $list = [];
            foreach ($repo->all() as $t) {
                $list[] = ['type' => $t, 'n' => $counts[$t->id] ?? 0];
            }
            $this->assign('types', $list);
        }
        $this->assign('new_type', isset($_GET['new']) || ($postedSave && $typeId === 0));
        $this->assign('title', $session->translator->get('Identifier types'));
    }

    private function typeFromPost(): IdentifierType
    {
        $type = new IdentifierType();
        $type->id = (int)($_POST['ext_id'] ?? 0);
        $type->key = trim((string)($_POST['ext_key'] ?? ''));
        $type->label = trim((string)($_POST['ext_label'] ?? ''));
        $type->example = trim((string)($_POST['ext_example'] ?? '')) ?: null;
        $type->notation = trim((string)($_POST['ext_notation'] ?? '')) ?: null;
        $type->uriTemplate = trim((string)($_POST['ext_uri_template'] ?? '')) ?: null;
        $type->rdfPredicate = trim((string)($_POST['ext_rdf_predicate'] ?? '')) ?: null;
        $type->status = (string)($_POST['ext_status'] ?? IdentifierType::STATUS_INPUT);
        $type->sort = (int)($_POST['ext_sort'] ?? 0);
        $type->patterns = [];
        return $type;
    }

    private function handlePost(IdentifierTypeRepository $repo): ?string
    {
        switch ($_POST['action'] ?? '') {
            case 'save':
                $id = (int)($_POST['ext_id'] ?? 0);
                $key = trim((string)($_POST['ext_key'] ?? ''));
                $label = mb_substr(trim((string)($_POST['ext_label'] ?? '')), 0, 63);
                if (!preg_match('/^[a-z0-9_-]+$/', $key)) {
                    return 'The key must be lowercase letters, digits, - or _.';
                }
                if ($label === '') {
                    return 'A label is required.';
                }
                $existing = $repo->byKey($key);
                if ($existing !== null && $existing->id !== $id) {
                    return sprintf('Key "%s" is already in use.', $key);
                }
                $patternsRaw = trim((string)($_POST['ext_patterns'] ?? ''));
                if ($patternsRaw !== '') {
                    $decoded = json_decode($patternsRaw, true);
                    if (!is_array($decoded)) {
                        return 'The patterns field must be valid JSON (or empty).';
                    }
                    $regexError = $this->validatePatterns($decoded);
                    if ($regexError !== null) {
                        return $regexError;
                    }
                }
                $status = $_POST['ext_status'] ?? '';
                if (!in_array($status, [IdentifierType::STATUS_INPUT, IdentifierType::STATUS_DISPLAY, IdentifierType::STATUS_INACTIVE], true)) {
                    return 'Unknown status.';
                }
                $uriTpl = trim((string)($_POST['ext_uri_template'] ?? ''));
                if ($uriTpl !== '' && !str_contains($uriTpl, '{id}')) {
                    return 'The URI template must contain the {id} placeholder.';
                }
                $notation = mb_substr(trim((string)($_POST['ext_notation'] ?? '')), 0, 63);
                if ($notation !== '' && !str_contains($notation, '{id}')) {
                    return 'The notation template must contain the {id} placeholder.';
                }
                $repo->saveType([
                    'ext_id' => $id,
                    'ext_key' => $key,
                    'ext_label' => $label,
                    'ext_patterns' => $patternsRaw !== '' ? $patternsRaw : null,
                    'ext_example' => mb_substr(trim((string)($_POST['ext_example'] ?? '')), 0, 127) ?: null,
                    'ext_notation' => $notation !== '' ? $notation : null,
                    'ext_uri_template' => $uriTpl !== '' ? $uriTpl : null,
                    'ext_rdf_predicate' => mb_substr(trim((string)($_POST['ext_rdf_predicate'] ?? '')), 0, 255) ?: null,
                    'ext_status' => $status,
                    'ext_sort' => (int)($_POST['ext_sort'] ?? 0),
                ]);
                $repo->clearCache();
                $_POST['ext_id'] = $id > 0 ? $id : (int)$repo->byKey($key)->id;
                return null;

            case 'delete':
                $id = (int)($_POST['ext_id'] ?? 0);
                if (!$repo->deleteType($id)) {
                    return 'Only unused types can be deleted — set the status to inactive instead.';
                }
                $repo->clearCache();
                return null;
        }
        return 'Unknown action.';
    }

    /**
     * Every regex in the patterns JSON must compile — a malformed one would
     * save fine and then silently disable recognition. Structure mirrors
     * IdentifierType: valid_* are single patterns, *_to_* are [pattern,
     * replacement] pairs or lists of pairs.
     */
    private function validatePatterns(array $decoded): ?string
    {
        $check = function ($re): ?string {
            return is_string($re) && $re !== '' && @preg_match($re, '') === false
                ? "Invalid regex: $re"
                : null;
        };
        foreach ($decoded as $name => $value) {
            if (is_string($value)) {
                $err = $check($value);
            } elseif (is_array($value)) {
                $err = null;
                if (count($value) === count($value, COUNT_RECURSIVE)) {
                    $err = $check($value[0] ?? null);          // flat pair
                } else {
                    foreach ($value as $pair) {                 // list of pairs
                        $err = is_array($pair) ? $check($pair[0] ?? null) : null;
                        if ($err !== null) break;
                    }
                }
            } else {
                $err = "Pattern \"$name\" must be a string or a rule list.";
            }
            if ($err !== null) {
                return $err;
            }
        }
        return null;
    }
}
