<?php

namespace Vici\Page\Pages;

use Vici\Page\PageRenderer;
use Vici\Session\Session;

class SearchPage extends PageRenderer
{

    private Session $session;
    private string $template = 'search.tpl';

    public function __construct(Session $session)
    {
        $this->session = $session;
        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);

        $q = isset($_GET['q']) ? trim($_GET['q']) : '';
        $skipTag = (int)($_GET['skiptag'] ?? 0);
        $db = $session->getDBConnector();
        $siteRepo = new \Vici\Model\Site\SiteRepository($db);
        $tagPages = [];
        if (mb_strlen($q) < 2) {
            $sites = new \Vici\Model\Site\SiteCollection();
        } else {
            $sites = $siteRepo->search($q, $skipTag > 0 ? $skipTag : null);
            $tagRepo = new \Vici\Model\Site\Tag\TagRepository($db);
            $tagPages = $tagRepo->searchThemePages($q, $session->getLanguageChain());
            if ($skipTag > 0) {
                $row = $tagRepo->getPreferredLabel($skipTag, $session->getLanguageChain());
                $this->assign('skiptag', $skipTag);
                $this->assign('skip_tag_label', $row['tl_label'] ?? ('#' . $skipTag));
            }
        }
        $this->assign('sites', $sites);
        $this->assign('tag_pages', $tagPages);
        $this->assign('query', $q);

    }

}