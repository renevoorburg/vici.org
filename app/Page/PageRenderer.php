<?php

namespace Vici\Page;

use Smarty;
use Vici\Session\Session;

class PageRenderer extends Smarty
{

    private Session $session;
    protected string $baseTemplate = 'base.tpl';
    
    public function __construct(string $template, Session $session)
    {
        parent::__construct();

        $this->setTemplateDir(__DIR__ . '/../../templates');
        $this->setCompileDir(__DIR__ . '/../../var/templates_compile');
        $this->setCacheDir(__DIR__ . '/../../var/templates_cache');
        $this->setConfigDir(__DIR__ . '/../../config/smarty');

        $this->session = $session;

        /* cache-busting for static assets: version = the file's mtime, so
           a changed js/css file busts immediately instead of only after
           midnight (the previous ?v=%Y%m%d scheme). Usage in templates:
           /js/vici.js?v={assetv file='/js/vici.js'} */
        $publicDir = __DIR__ . '/../../public';
        $this->registerPlugin('function', 'assetv', function (array $params) use ($publicDir) {
            $file = $params['file'] ?? '';
            if ($file === '' || $file[0] !== '/' || str_contains($file, '..')) {
                return '0';
            }
            $basePath = realpath($publicDir);
            $path = realpath($publicDir . $file);
            if ($path === false || !str_starts_with($path, $basePath . '/')) {
                return '0';
            }
            $mtime = filemtime($path);
            return $mtime !== false ? (string)$mtime : '0';
        });

        $this->setTemplate($template);
        $this->assignTranslatedTemplateVars($this->baseTemplate);
        $this->assign('availableLanguages', $this->session->getAvailableLanguages());
        // language links keep the current query string (e.g. ?q= on /search)
        $langQuery = $_GET;
        $languageUrls = [];
        foreach ($this->session->getAvailableLanguages() as $code) {
            $langQuery['lang'] = $code;
            $languageUrls[] = ['code' => $code, 'url' => '?' . http_build_query($langQuery)];
        }
        $this->assign('language_urls', $languageUrls);
        $this->assign('viciToken', $_ENV['VICITOKEN']);
        $this->assign('sessionLanguage', $this->session->getLanguage());
        $this->assign('lang', $this->session->getLanguage());
        if (isset($_ENV['VICIBASE'])) {
            $this->assign('vicibase', $_ENV['VICIBASE']);
        }
        $this->assign('is_admin',
            $this->session->hasUser() && $this->session->getUser()->isAdmin());
        $this->assign('is_trusted',
            $this->session->hasUser() && $this->session->getUser()->isTrusted());
        if ($this->session->hasUser()) {
            $user = $this->session->getUser();
            $this->assign('username', $user->getName());
            $this->assign('user_id', $user->getId());
            $this->assign('csrf_token', $this->session->getCsrfToken());
            // profile creation requires one non-hidden point (SettingsPage)
            $this->assign('can_create_profile',
                (new \Vici\Model\Site\SiteRepository($this->session->getDBConnector()))
                    ->hasVisibleCreation($user->getId()));
        }
            
    }

    public function setTemplate(string $template): self
    {
        $this->assign('template', $template);
        return $this;
    }
    
    public function setLanguage(string $language): self
    {
        $this->assign('language', $language);
        return $this;
    }
    
    public function display($template = null, $cache_id = null, $compile_id = null, $parent = null)
    {
        if ($template === null) {
            $template = $this->getTemplateVars('template');
            if ($template === null) {
                throw new \Exception('No template specified. Use setTemplate() or provide a template parameter.');
            }
        }
        
        parent::display($template, $cache_id, $compile_id, $parent);
    }

    public function setBaseTemplate(string $baseTemplate): self
    {
        $this->baseTemplate = $baseTemplate;
        return $this;
    }

    protected function assignTranslatedTemplateVars(string $template)
    {
        $baseVars = $this->getDefaultTemplateVars($template);
        
        foreach ($baseVars as $var => $defaultValue) {
            $this->assign($var, $this->session->translator->get($defaultValue));
        }
    }

    private function getDefaultTemplateVars(string $template): array 
    {
        $templateBaseName = pathinfo($template, PATHINFO_FILENAME);
        $cacheFile = $this->getCacheDir() . '/' . $templateBaseName . '_template_vars.php';

        $baseVars = [];
        $templateFile = $this->getTemplateDir()[0] . '/' . $template;
        if (!file_exists($cacheFile) || filemtime($cacheFile) < filemtime($templateFile)) {
            $baseVars = $this->createDefaultTemplateVarsCache($templateFile, $cacheFile);
        } else {
            $baseVars = include($cacheFile);
        }
        return $baseVars;
    }
    
    private function createDefaultTemplateVarsCache(string $templateFile, string $cacheFile): array
    {
        $templateDir = dirname($templateFile);
        $baseVars = [];
        $templateContent = file_get_contents($templateFile);

        // Recursief: zoek alle {include file="..."} tags
        preg_match_all('/{include file="([^"]+)"/', $templateContent, $includeMatches, PREG_SET_ORDER);
        foreach ($includeMatches as $includeMatch) {
            $includePath = $includeMatch[1];
            // Maak pad absoluut tov template-map
            $includeFile = $templateDir . '/' . $includePath;
            if (!file_exists($includeFile)) {
                // Probeer relatief aan de hoofd template dir als fallback
                $altIncludeFile = __DIR__ . '/../../../templates/' . $includePath;
                if (file_exists($altIncludeFile)) {
                    $includeFile = $altIncludeFile;
                } else {
                    continue; // Sla niet-bestaande includes over
                }
            }
            $includeVars = $this->createDefaultTemplateVarsCache($includeFile, sys_get_temp_dir() . '/vici_tpl_cache_' . md5($includeFile) . '.php');
            // Alleen toevoegen als de key nog niet bestaat (hoofdtemplate heeft voorrang)
            foreach ($includeVars as $k => $v) {
                if (!array_key_exists($k, $baseVars)) {
                    $baseVars[$k] = $v;
                }
            }
        }

        // Zoek alle Smarty variabelen met standaardwaarden
        preg_match_all('/{\$([\w_]+)\|default:"([^"]+)"[^}]*}/', $templateContent, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $baseVars[$match[1]] = $match[2];
        }
        file_put_contents($cacheFile, '<?php return ' . var_export($baseVars, true) . ';');
        return $baseVars;
    }
}
