<?php

namespace Vici\Page\Pages;

use Vici\Session\Session;
use Vici\DB\DBConnector;
use Vici\Model\Site\Tag\TagRepository;

/**
 * XML sitemap for the theme pages (TAGS.md), kept separate from the main
 * sitemap so indexing of theme pages can be followed independently.
 * Regenerated at most once per CACHE_TTL seconds, served from a file cache.
 */
class SitemapTagsPage
{
    private const CACHE_TTL = 3600;

    private DBConnector $db;
    private Session $session;

    public function __construct(Session $session)
    {
        $this->session = $session;
        $this->db = $session->getDBConnector();
    }

    public function display(): void
    {
        $dir = dirname(__DIR__, 3) . '/var';
        $cacheFile = $dir . '/sitemap-tags.xml';
        $xml = null;

        $canWriteCache = is_dir($dir) || mkdir($dir, 0775, true);
        $canWriteCache = $canWriteCache && is_writable($dir);
        if ($canWriteCache) {
            if (!is_file($cacheFile) || filemtime($cacheFile) < time() - self::CACHE_TTL) {
                $xml = $this->generate();
                $tmp = $cacheFile . '.' . getmypid();
                if (file_put_contents($tmp, $xml) === false || !rename($tmp, $cacheFile)) {
                    if (is_file($tmp)) {
                        unlink($tmp);
                    }
                }
            }
            if (is_file($cacheFile)) {
                header('Content-Type: application/xml; charset=UTF-8');
                header('Content-Length: ' . filesize($cacheFile));
                readfile($cacheFile);
                return;
            }
        }

        // no writable cache directory: generate the sitemap on the fly
        header('Content-Type: application/xml; charset=UTF-8');
        echo $xml ?? $this->generate();
    }

    private function generate(): string
    {
        $base = $this->session->getViciBase();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
             . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        $seen = [];
        foreach ((new TagRepository($this->db))->getThemeSitemapEntries() as $row) {
            if (isset($seen[$row['tl_slug']])) {
                continue;
            }
            $seen[$row['tl_slug']] = true;
            $xml .= '<url><loc>' . $base . '/tag/' . rawurlencode($row['tl_slug']) . '</loc>';
            if (!empty($row['lastmod'])) {
                $xml .= '<lastmod>' . $row['lastmod'] . '</lastmod>';
            }
            $xml .= "</url>\n";
        }
        return $xml . '</urlset>' . "\n";
    }
}
