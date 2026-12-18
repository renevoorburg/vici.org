<?php

namespace Vici\Model\Site\Tag;

/**
 * "Related tags" on /tag pages (TAGS.md): tags that occur relatively often
 * alongside a tag on published points. Scored as co²/total so generic tags
 * rank below distinctive ones. The per-tag co-occurrence map and the global
 * use counts are cached as JSON under var/related-tags/; the /tags admin
 * page can clear the cache, after which it lazily regenerates.
 */
class RelatedTags
{
    private const CACHE_TTL = 21600;   // related-tag caches live 6 hours
    private const COUNTS_TTL = 86400;  // global counts change even slower
    private const MIN_CO = 3;          // below this, co-occurrence is noise
    private const MAX_RESULTS = 10;
    public const MIN_RESULTS = 1;      // even a single strong relation is worth showing

    private TagRepository $repo;
    private string $dir;

    public function __construct(TagRepository $repo)
    {
        $this->repo = $repo;
        $this->dir = dirname(__DIR__, 4) . '/var/related-tags';
    }

    /**
     * Ranked related tags: [tag => id, co, share], share being the fraction
     * of this tag's sites that also carry the other tag. Language-free;
     * labels are resolved by the caller.
     */
    public function forTag(int $tagId): array
    {
        $counts = $this->coCounts($tagId);
        if ($counts === []) {
            return [];
        }
        $totals = $this->useCounts();
        $total = $totals[$tagId] ?? 0;
        $scored = [];
        foreach ($counts as $other => $co) {
            $otherTotal = max($totals[$other] ?? 0, $co);
            $scored[] = [
                'tag' => $other,
                'co' => $co,
                'score' => $co * $co / $otherTotal,
                'share' => $total > 0 ? $co / $total : 0.0,
            ];
        }
        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        $scored = array_slice($scored, 0, self::MAX_RESULTS);
        return count($scored) >= self::MIN_RESULTS ? $scored : [];
    }

    /** Drop all related-tag caches; they regenerate lazily on next view. */
    public function clearCache(): int
    {
        $cleared = 0;
        foreach (glob($this->dir . '/*.json') ?: [] as $file) {
            if (unlink($file)) {
                $cleared++;
            }
        }
        return $cleared;
    }

    /** [other_tag => co] for this tag, from cache or freshly computed. */
    private function coCounts(int $tagId): array
    {
        $file = $this->dir . '/t' . $tagId . '.json';
        $cached = $this->read($file, self::CACHE_TTL);
        if ($cached !== null) {
            return $cached;
        }
        $counts = array_filter(
            $this->repo->getCoOccurrences($tagId),
            fn($co) => $co >= self::MIN_CO
        );
        $this->write($file, $counts);
        return $counts;
    }

    /** [tag => site count] over all tags, from cache or freshly computed. */
    private function useCounts(): array
    {
        $file = $this->dir . '/counts.json';
        $cached = $this->read($file, self::COUNTS_TTL);
        if ($cached !== null) {
            return $cached;
        }
        $totals = $this->repo->getUseCounts();
        $this->write($file, $totals);
        return $totals;
    }

    private function read(string $file, int $ttl): ?array
    {
        if (!is_file($file) || filemtime($file) < time() - $ttl) {
            return null;
        }
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    private function write(string $file, array $data): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            return;
        }
        $tmp = $file . '.' . getmypid();
        if (file_put_contents($tmp, json_encode($data)) === false || !rename($tmp, $file)) {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }
}
