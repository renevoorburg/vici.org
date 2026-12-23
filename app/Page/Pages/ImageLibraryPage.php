<?php

namespace Vici\Page\Pages;

use Vici\Model\Site\Image\ImageLibraryRepository;
use Vici\Page\PageRenderer;
use Vici\Security\AccessControl;
use Vici\Session\Session;

class ImageLibraryPage extends PageRenderer
{
    public function __construct(Session $session)
    {
        if (!$session->hasUser() || !$session->getUser()->isTrusted()) {
            AccessControl::denyAccess();
        }
        header('Cache-Control: private, no-store');
        parent::__construct('images.tpl', $session);
        $this->assignTranslatedTemplateVars('images.tpl');
        $folder = is_string($_GET['folder'] ?? null) ? trim($_GET['folder'], '/') : 'livius';
        $parts = explode('/', $folder);
        if (!in_array($parts[0], ['livius','uploads'], true) || strlen($folder)>512
            || array_intersect($parts, ['.', '..', ''])) {
            $folder = 'livius';
            $parts = [$folder];
        }
        $status = in_array($_GET['status'] ?? '', ['unlinked','linked','all'], true)
            ? $_GET['status'] : ($folder === 'uploads' ? 'all' : 'unlinked');
        $search = is_string($_GET['find'] ?? null) ? mb_substr(trim($_GET['find']),0,100) : '';
        $repo = new ImageLibraryRepository($session->getDBConnector());
        $recursive = ($_GET['scope'] ?? '') !== 'direct';
        $result = $repo->browse($folder, $status, $search, (int)($_GET['page'] ?? 1), $recursive);
        $url = static fn(array $change) => '/images?' . http_build_query($change + [
            'folder'=>$folder, 'status'=>$status, 'find'=>$search, 'scope'=>$recursive ? null : 'direct',
        ]);
        $crumbs = [];
        foreach ($parts as $i=>$part) {
            $crumbs[] = ['name'=>$part,'url'=>$url(['folder'=>implode('/',array_slice($parts,0,$i+1)), 'scope'=>null])];
        }
        foreach ($result['folders'] as $name=>&$child) {
            $child['url'] = $url(['folder'=>$folder.'/'.$name, 'scope'=>null]);
        }
        unset($child);
        $filters = [];
        foreach (['unlinked'=>'Unlinked','linked'=>'Linked','all'=>'All photos'] as $key=>$text) {
            $filters[$key] = ['url'=>$url(['status'=>$key]),'label'=>$session->translator->get($text)];
        }
        $this->assign($result + [
            'title'=>$session->translator->get('Photo library'),
            'folder'=>$folder, 'collection'=>$parts[0], 'crumbs'=>$crumbs, 'filters'=>$filters,
            'status'=>$status, 'find'=>$search, 'clear'=>$url(['find'=>'']),
            'recursive'=>$recursive, 'scope_url'=>$url(['scope'=>$recursive ? 'direct' : null]),
            'next_folder_url'=>$result['nextFolder'] ? $url(['folder'=>$result['nextFolder']]) : null,
            'previous'=>$url(['page'=>$result['page']-1]), 'next'=>$url(['page'=>$result['page']+1]),
            'suggestions'=>$repo->suggestions($folder),
        ]);
    }
}
