<?php

namespace Vici\Page\Pages;

use Vici\Page\PageRenderer;
use Vici\Session\Session;
use Vici\Model\Site\SiteRepository;

/**
 * Lightweight editor for a single language version of a site's text
 * (title, summary and full text) — no metadata. Reachable via the pencil
 * in each language tab on the detail page: /edittext/{id}/{lang}.
 */
class TextEditPage extends PageRenderer
{
    private Session $session;
    private string $template = 'textedit.tpl';
    private array $errors = [];

    public function __construct(Session $session)
    {
        $this->session = $session;
        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);

        if (!$session->hasUser() || !$session->getUser()->isConfirmed()) {
            http_response_code(404);
            $this->setTemplate('notfound.tpl');
            $this->assign('title', $this->session->translator->get('Place not found.'));
            $this->assign('notfound_message', $this->session->translator->get('Place not found.'));
            return;
        }

        $siteRepo = new SiteRepository($session->getDBConnector());
        $site = $siteRepo->findById($session->getRequestedItem());

        $user = $session->getUser();
        $isAdmin = $user->isAdmin();
        $isCreator = $site !== null && $site->creator !== null
            && $site->creator->getId() === $user->getId();
        $lang = $session->getRequestedVariant();

        if ($site === null
            || (!$site->isPublished && !($isAdmin || ($isCreator && $user->isConfirmed())))
            || !in_array($lang, $session->getAvailableLanguages(), true)) {
            http_response_code(404);
            $this->setTemplate('notfound.tpl');
            $this->assign('title', $this->session->translator->get('Place not found.'));
            $this->assign('notfound_message', $this->session->translator->get('Place not found.'));
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handlePost($site, $lang, $siteRepo);
        }

        $this->assignFormVars($site, $lang);
    }

    private function handlePost($site, string $lang, SiteRepository $siteRepo): void
    {
        if (!$this->session->hasUser() || !$this->session->getUser()->isConfirmed()) {
            http_response_code(404);
            exit;
        }
        if (!$this->session->isCsrfTokenValid($_POST['csrf_token'] ?? null)) {
            $this->errors[] = 'Invalid form token. Please reload the page and try again.';
            return;
        }

        $title = trim((string)($_POST['f_title'] ?? ''));
        $summary = trim((string)($_POST['f_summary'] ?? ''));
        $description = self::sanitizeRichHtml(trim((string)($_POST['edit_full'] ?? '')));
        $plainDescription = trim((string)preg_replace(
            '/[\s\x{00a0}]+/u',
            ' ',
            html_entity_decode(strip_tags($description), ENT_QUOTES | ENT_HTML5, 'UTF-8')
        ));

        if ($plainDescription === '') {
            $this->errors[] = 'The full text may not be empty.';
        }
        if ($title !== '' && mb_strlen($title) < 3) {
            $this->errors[] = 'Title should be at least 3 characters.';
        }
        if ($summary !== '' && mb_strlen($summary) < 5) {
            $this->errors[] = 'Summary should be at least 5 characters.';
        }
        if ($this->errors !== []) {
            return;
        }

        $siteRepo->saveLocaleText($site->id, $lang, $title, $summary, $description, $this->session->getUser()->getId());
        header('Location: /vici/' . $site->id);
        exit;
    }

    private function assignFormVars($site, string $lang): void
    {
        $posted = $_SERVER['REQUEST_METHOD'] === 'POST';
        $locale = $site->locales[$lang] ?? null;

        $preferredLang = $site->locales->preferredLocaleLanguage($this->session->getLanguageChain());
        $preferredLocale = $site->locales[$preferredLang] ?? null;
        $siteTitle = $preferredLocale !== null && $preferredLocale->title !== ''
            ? $preferredLocale->title
            : $site->locales->getFirstTitle();
        if ($siteTitle === '') {
            $siteTitle = $site->defaultTitle;
        }

        $this->assign('title', $this->session->translator->get('Edit text') . ' — ' . $siteTitle);
        $this->assign('pntid', $site->id);
        $this->assign('edit_lang', $lang);
        $this->assign('site_title', $siteTitle);

        // new language versions get the point's default title/summary as a
        // starting point for translation (locales already carry those defaults)
        $this->assign('f_title', $posted ? trim((string)($_POST['f_title'] ?? '')) : ($locale->title ?? $site->defaultTitle));
        $this->assign('f_summary', $posted ? trim((string)($_POST['f_summary'] ?? '')) : ($locale->summary ?? $site->defaultSummary));
        $this->assign('f_text', $posted ? trim((string)($_POST['edit_full'] ?? '')) : ($locale->description ?? ''));

        $this->assign('form_errors', array_map(
            fn($e) => $this->session->translator->get($e),
            $this->errors
        ));
    }
}
