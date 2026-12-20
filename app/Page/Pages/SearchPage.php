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
        $onlyTag = (int)($_GET['tag'] ?? 0);
        $skipTag = (int)($_GET['skiptag'] ?? 0);
        $db = $session->getDBConnector();
        $siteRepo = new \Vici\Model\Site\SiteRepository($db);
        $tagPages = [];
        if (mb_strlen($q) < 2) {
            $sites = new \Vici\Model\Site\SiteCollection();
        } else {
            $sites = $siteRepo->search($q, $onlyTag > 0 ? $onlyTag : null, $skipTag > 0 ? $skipTag : null);
            $this->limitSiteList($sites);
            $tagRepo = new \Vici\Model\Site\Tag\TagRepository($db);
            $tagPages = $tagRepo->searchThemePages($q, $session->getLanguageChain());
            // filtered searches get a hint line naming the filters, with a
            // removal link per filter that keeps the other one intact
            $url = function (?int $tag, ?int $skip) use ($q) {
                $p = ['q' => $q];
                if ($tag) {
                    $p['tag'] = $tag;
                }
                if ($skip) {
                    $p['skiptag'] = $skip;
                }
                return '/search?' . http_build_query($p);
            };
            if ($onlyTag > 0) {
                $row = $tagRepo->getPreferredLabel($onlyTag, $session->getLanguageChain());
                $this->assign('with_tag_label', $row['tl_label'] ?? ('#' . $onlyTag));
                $this->assign('clear_tag_url', $url(null, $skipTag));
            }
            if ($skipTag > 0) {
                $row = $tagRepo->getPreferredLabel($skipTag, $session->getLanguageChain());
                $this->assign('skip_tag_label', $row['tl_label'] ?? ('#' . $skipTag));
                $this->assign('clear_skiptag_url', $url($onlyTag, null));
            }
        }
        $this->assign('sites', $sites);
        $this->assign('tag_pages', $tagPages);
        $this->assign('query', $q);

    }

}