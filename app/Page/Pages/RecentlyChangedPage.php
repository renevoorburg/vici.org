<?php

namespace Vici\Page\Pages;

use Vici\Model\Site\SiteRepository;
use Vici\Page\PageRenderer;
use Vici\Session\Session;

class RecentlyChangedPage extends PageRenderer
{
    private string $template = 'recently.tpl';

    public function __construct(Session $session)
    {
        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);

        $sites = (new SiteRepository($session->getDBConnector()))->findRecentlyChanged();
        $this->assign('sites', $sites);
        $this->assignSiteResults($sites);
        $this->assign('list_meta', 'changed');
        $this->assign('title', $session->translator->get('Recently changed'));
        $this->assign('search_results_label', $session->translator->get('Recently changed'));
    }

}
