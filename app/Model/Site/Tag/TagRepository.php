<?php

namespace Vici\Model\Site\Tag;

use PDO;
use Vici\DB\DBConnector;
use Vici\Model\Site\SiteCollection;

/**
 * Tags and theme pages; see TAGS.md. A label identifies exactly one tag
 * across all languages (case-insensitive via the utf8mb4_general_ci
 * collation) — within a single tag, multiple languages may share the same
 * label. tl_slug is the effective URL slug and defaults to the label.
 */
class TagRepository
{
    private DBConnector $db;

    public function __construct(DBConnector $db)
    {
        $this->db = $db;
    }

    /**
     * Normalize a slug: collapse whitespace runs into single underscores
     * and strip characters that cannot appear unencoded in a URL path.
     * Case is preserved (cf. legacy slugs like Vasio_Vocontiorum).
     */
    public static function normalizeSlug(string $slug): string
    {
        $slug = preg_replace('/\s+/u', '_', trim($slug));
        $slug = preg_replace('/[^\p{L}\p{N}_-]/u', '', $slug);
        return mb_substr($slug, 0, 63);
    }

    /**
     * Automatic tag pages live on /tag/{id}, so a generated slug must not
     * consist only of ASCII digits. Numeric labels get a readable prefix;
     * the usual uniqueSlug() pass still applies afterwards.
     */
    private static function slugBaseForLabel(string $label): string
    {
        $base = self::normalizeSlug($label);
        if ($base === '' || !preg_match('/[\p{L}\p{N}]/u', $base)) {
            throw new \RuntimeException('The label does not produce a usable slug.');
        }
        return ctype_digit($base) ? mb_substr('tag-' . $base, 0, 63) : $base;
    }

    /**
     * Autocomplete: labels starting with $prefix in any language,
     * most-used first. One row per tag — when a tag matches in several
     * languages the label in $lang wins, otherwise the alphabetically
     * first matching label. tl_lang is included so the UI can mark
     * labels in a foreign language. use_count is the number of images or
     * places with the tag, whichever is being tagged.
     */
    public function suggest(string $prefix, string $lang, bool $forImages, int $limit = 10): array
    {
        $links = $forImages ? 'img_tag_lnk l ON l.itl_tag' : 'pnt_tag_lnk l ON l.ptl_tag';
        $linked = $forImages ? 'l.itl_img' : 'l.ptl_pnt';
        $stmt = $this->db->prepare(
            "SELECT tl_label, tl_lang, use_count FROM (
                 SELECT tl.tl_label, tl.tl_lang,
                        COUNT($linked) AS use_count,
                        ROW_NUMBER() OVER (
                            PARTITION BY tl.tl_tag
                            ORDER BY (tl.tl_lang = :lang) DESC, tl.tl_label
                        ) AS pref
                 FROM tag_labels tl
                 LEFT JOIN $links = tl.tl_tag
                 WHERE tl.tl_label LIKE :prefix
                 GROUP BY tl.tl_tag, tl.tl_label, tl.tl_lang
             ) ranked
             WHERE pref = 1
             ORDER BY use_count DESC, tl_label
             LIMIT :limit"
        );
        $stmt->bindValue('lang', $lang);
        $stmt->bindValue('prefix', str_replace(['%', '_'], ['\\%', '\\_'], $prefix) . '%');
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function labelExists(string $label, string $lang): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM tag_labels WHERE tl_lang = :lang AND tl_label = :label LIMIT 1"
        );
        $stmt->execute(['lang' => $lang, 'label' => $label]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Find the tag carrying $label in any language. Labels are globally
     * unique (see the class docblock), so this identifies at most one tag.
     */
    public function findTagByLabel(string $label): ?int
    {
        $stmt = $this->db->prepare(
            "SELECT tl_tag FROM tag_labels WHERE tl_label = :label ORDER BY tl_lang LIMIT 1"
        );
        $stmt->execute(['label' => $label]);
        $tagId = $stmt->fetchColumn();
        return $tagId ? (int)$tagId : null;
    }

    /** The tag meant by an id, a slug or a label in any language; an id need not exist. */
    public function findTag(string $value): ?int
    {
        // slugs are never all digits (TAGS.md), so numbers are always ids
        if (ctype_digit($value)) {
            return (int)$value;
        }
        $row = $this->resolveSlug($value);
        return $row !== null ? (int)$row['tl_tag'] : $this->findTagByLabel($value);
    }

    private function insertLabel(int $tagId, string $lang, string $label, ?string $descr = null): void
    {
        $base = self::slugBaseForLabel($label);
        $this->db->prepare(
            "INSERT INTO tag_labels (tl_tag, tl_lang, tl_label, tl_slug, tl_descr, tl_modified)
             VALUES (:tag, :lang, :label, :slug, :descr, NOW())"
        )->execute([
            'tag' => $tagId, 'lang' => $lang, 'label' => $label,
            'slug' => $this->uniqueSlug($base), 'descr' => ($descr !== '' ? $descr : null),
        ]);
    }

    private function labelRowExists(int $tagId, string $lang): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM tag_labels WHERE tl_tag = :tag AND tl_lang = :lang LIMIT 1"
        );
        $stmt->execute(['tag' => $tagId, 'lang' => $lang]);
        return (bool)$stmt->fetchColumn();
    }

    private function slugExists(string $slug): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM tag_labels WHERE tl_slug = :slug LIMIT 1");
        $stmt->execute(['slug' => $slug]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Slugs are globally unique (the theme URL /tag/{slug} carries no
     * language), so a derived slug that is already taken gets a numeric
     * suffix. The suffix is fitted inside the 63-char column.
     */
    private function uniqueSlug(string $base): string
    {
        $slug = $base;
        for ($i = 2; $this->slugExists($slug); $i++) {
            $suffix = '-' . $i;
            $slug = mb_substr($base, 0, 63 - mb_strlen($suffix)) . $suffix;
        }
        return $slug;
    }

    /**
     * Enforce the tag invariants before writing a label row: a label
     * identifies exactly one tag across all languages (the same tag may
     * reuse a label in several languages), and a slug is globally unique —
     * even sibling languages of one tag must use different slugs.
     */
    private function assertNoConflict(int $tagId, string $lang, string $label, ?string $slug): void
    {
        $stmt = $this->db->prepare(
            "SELECT tl_tag, tl_lang FROM tag_labels
             WHERE tl_tag <> :tag AND tl_label = :label LIMIT 1"
        );
        $stmt->execute(['tag' => $tagId, 'label' => $label]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            throw new \RuntimeException(sprintf(
                'Label "%s" is already used by tag %d (%s).',
                $label, $row['tl_tag'], $row['tl_lang']
            ));
        }
        if ($slug !== null && $slug !== '') {
            $stmt = $this->db->prepare(
                "SELECT tl_tag, tl_lang FROM tag_labels
                 WHERE tl_slug = :slug AND NOT (tl_tag = :tag AND tl_lang = :lang) LIMIT 1"
            );
            $stmt->execute(['slug' => $slug, 'tag' => $tagId, 'lang' => $lang]);
            if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                throw new \RuntimeException(sprintf(
                    'Slug "%s" is already used by tag %d (%s).',
                    $slug, $row['tl_tag'], $row['tl_lang']
                ));
            }
        }
    }

    /**
     * Pick the row whose language is earliest in Session::getLanguageChain;
     * unknown languages fall back to alphabetical order after the chain.
     */
    private function preferredRow(array $rows, array $langChain): ?array
    {
        if ($rows === []) {
            return null;
        }
        $rank = array_flip($langChain);
        usort($rows, function ($a, $b) use ($rank) {
            return ($rank[$a['tl_lang']] ?? PHP_INT_MAX) <=> ($rank[$b['tl_lang']] ?? PHP_INT_MAX)
                ?: strcmp($a['tl_lang'], $b['tl_lang']);
        });
        return $rows[0];
    }

    public function link(int $tagId, int $pntId, int $userId): void
    {
        $this->db->prepare(
            "INSERT IGNORE INTO pnt_tag_lnk (ptl_tag, ptl_pnt, ptl_user) VALUES (:tag, :pnt, :user)"
        )->execute(['tag' => $tagId, 'pnt' => $pntId, 'user' => $userId]);
    }

    public function unlink(int $tagId, int $pntId): void
    {
        $this->db->prepare(
            "DELETE FROM pnt_tag_lnk WHERE ptl_tag = :tag AND ptl_pnt = :pnt"
        )->execute(['tag' => $tagId, 'pnt' => $pntId]);
    }

    public function editImageTags(int $imageId, int $userId, string $lang, array $add, array $remove): bool
    {
        $changed = false;
        foreach ($remove as $tagId) {
            $this->unlinkFromImage((int)$tagId, $imageId);
            $changed = true;
        }
        foreach ($add as $label) {
            $label = mb_substr(trim((string)$label), 0, 63);
            if (mb_strlen($label) < 2) {
                continue;
            }
            $tagId = $this->findTagByLabel($label) ?? $this->createTag($label, $lang);
            if ($tagId !== null) {
                $this->linkToImage($tagId, $imageId, $userId);
                $changed = true;
            }
        }
        return $changed;
    }

    /** @return int[] tags this user gave to places and images, the last used first */
    public function getRecentTags(int $userId, int $limit = 10): array
    {
        $stmt = $this->db->prepare(
            "SELECT tag FROM (
                 SELECT itl_tag AS tag, MAX(itl_added) AS used FROM img_tag_lnk WHERE itl_user = ? GROUP BY itl_tag
                 UNION ALL
                 SELECT ptl_tag, MAX(ptl_added) FROM pnt_tag_lnk WHERE ptl_user = ? GROUP BY ptl_tag
             ) recent GROUP BY tag ORDER BY MAX(used) DESC, tag LIMIT $limit"
        );
        $stmt->execute([$userId, $userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Every tag for the tag editor, before anything is typed: the ones this
     * user last used first, then the others by label. Rows as in suggest().
     */
    public function getEditorChoices(array $langChain, int $userId, bool $forImages): array
    {
        $counts = $this->db->query($forImages
            ? 'SELECT itl_tag, COUNT(*) FROM img_tag_lnk GROUP BY itl_tag'
            : 'SELECT ptl_tag, COUNT(*) FROM pnt_tag_lnk GROUP BY ptl_tag'
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        $options = $this->getSearchOptions($langChain);
        $recent = array_filter($this->getRecentTags($userId), fn($id) => isset($options[$id]));
        $choices = [];
        foreach ([...$recent, ...array_diff(array_keys($options), $recent)] as $id) {
            $choices[] = [
                'tag_id' => $id,
                'tl_label' => $options[$id]['label'],
                'tl_lang' => $options[$id]['lang'],
                'use_count' => (int)($counts[$id] ?? 0),
                'recent' => in_array($id, $recent, true),
            ];
        }
        return $choices;
    }

    /**
     * In how many of these places each tag occurs, by the rule of the tag
     * filter: on the place or on a visible image.
     *
     * @param int[]|null $siteIds null for all published places
     * @return array<int, int> number of places by tag id
     */
    public function countForSites(?array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }
        $sites = $siteIds === null ? 'SELECT pnt_id FROM points WHERE pnt_hide = 0'
            : implode(',', array_map('intval', $siteIds));
        return $this->db->query(
            "SELECT tag_id, COUNT(*) FROM (
                 SELECT ptl_tag AS tag_id, ptl_pnt AS site_id FROM pnt_tag_lnk WHERE ptl_pnt IN ($sites)
                 UNION
                 SELECT itl_tag, pil_pnt FROM img_tag_lnk
                 JOIN images ON img_id = itl_img AND img_hide = 0 AND img_path <> ''
                 JOIN pnt_img_lnk ON pil_img = img_id
                 WHERE pil_pnt IN ($sites)
             ) site_tags GROUP BY tag_id"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function linkToImage(int $tagId, int $imgId, int $userId): void
    {
        $this->db->prepare(
            "INSERT IGNORE INTO img_tag_lnk (itl_tag, itl_img, itl_user) VALUES (:tag, :img, :user)"
        )->execute(['tag' => $tagId, 'img' => $imgId, 'user' => $userId]);
    }

    public function unlinkFromImage(int $tagId, int $imgId): void
    {
        $this->db->prepare(
            "DELETE FROM img_tag_lnk WHERE itl_tag = :tag AND itl_img = :img"
        )->execute(['tag' => $tagId, 'img' => $imgId]);
    }

    /**
     * Give all these images some tags and take others away. Throws a
     * DomainException when an image or added tag is no longer available.
     *
     * @return array{added: array<int, int[]>, removed: list<array>} what
     *   really changed: new links as image ids by tag id, and removed rows
     */
    public function changeImageTags(array $add, array $remove, array $imageIds, int $userId): array
    {
        $images = implode(',', array_map('intval', $imageIds));
        $tags = implode(',', array_map('intval', $add));
        $this->db->beginTransaction();
        try {
            $available = fn(string $sql, array $ids) =>
                count($this->db->query($sql)->fetchAll(PDO::FETCH_COLUMN)) === count($ids);
            if (!$available("SELECT img_id FROM images WHERE img_id IN ($images) AND img_hide = 0 FOR UPDATE", $imageIds)
                || ($add && !$available("SELECT tag_id FROM tags WHERE tag_id IN ($tags) FOR UPDATE", $add))) {
                throw new \DomainException('Image or tag unavailable');
            }
            $removed = [];
            if ($remove) {
                $links = 'FROM img_tag_lnk WHERE itl_img IN (' . $images . ') AND itl_tag IN ('
                    . implode(',', array_map('intval', $remove)) . ')';
                $removed = $this->db->query("SELECT itl_tag, itl_img, itl_user, itl_added $links FOR UPDATE")
                    ->fetchAll(PDO::FETCH_ASSOC);
                $this->db->query("DELETE $links");
            }
            $insert = $this->db->prepare('INSERT IGNORE INTO img_tag_lnk (itl_tag, itl_img, itl_user) VALUES (?, ?, ?)');
            $added = [];
            foreach ($add as $tagId) {
                foreach ($imageIds as $imageId) {
                    $insert->execute([$tagId, $imageId, $userId]);
                    if ($insert->rowCount() === 1) {
                        $added[$tagId][] = $imageId;
                    }
                }
            }
            $this->db->commit();
            return ['added' => $added, 'removed' => $removed];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Undo changeImageTags(), given its result: new links go as far as this
     * user made them, removed ones return with their original user and date.
     */
    public function undoImageTags(array $change, int $userId): void
    {
        $this->db->beginTransaction();
        try {
            foreach ($change['added'] as $tagId => $imageIds) {
                $this->db->prepare('DELETE FROM img_tag_lnk WHERE itl_tag = ? AND itl_user = ?
                    AND itl_img IN (' . implode(',', array_map('intval', $imageIds)) . ')')->execute([$tagId, $userId]);
            }
            // a tag or image may have been deleted in the meantime
            $restore = $this->db->prepare(
                'INSERT IGNORE INTO img_tag_lnk (itl_tag, itl_img, itl_user, itl_added)
                 SELECT tag_id, img_id, ?, ? FROM tags JOIN images WHERE tag_id = ? AND img_id = ?'
            );
            foreach ($change['removed'] as $row) {
                $restore->execute([$row['itl_user'], $row['itl_added'], $row['itl_tag'], $row['itl_img']]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Images attached to sites carrying the tag but not carrying it
     * themselves — the candidates for linkAllSiteImages().
     */
    public function countSiteImagesWithoutTag(int $tagId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(DISTINCT l.pil_img) FROM pnt_img_lnk l
             JOIN pnt_tag_lnk p ON p.ptl_pnt = l.pil_pnt AND p.ptl_tag = :tag
             LEFT JOIN img_tag_lnk it ON it.itl_img = l.pil_img AND it.itl_tag = :tag2
             WHERE it.itl_img IS NULL"
        );
        $stmt->execute(['tag' => $tagId, 'tag2' => $tagId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Admin bulk action: gives the tag to every image attached to a
     * tagged site, as if each image were tagged on its own page.
     * INSERT IGNORE skips images already carrying the tag. Returns the
     * number of links added.
     */
    public function linkAllSiteImages(int $tagId, int $userId): int
    {
        $stmt = $this->db->prepare(
            "INSERT IGNORE INTO img_tag_lnk (itl_tag, itl_img, itl_user)
             SELECT DISTINCT :tag, l.pil_img, :user
             FROM pnt_img_lnk l
             JOIN pnt_tag_lnk p ON p.ptl_pnt = l.pil_pnt AND p.ptl_tag = :tag2"
        );
        $stmt->execute(['tag' => $tagId, 'user' => $userId, 'tag2' => $tagId]);
        return $stmt->rowCount();
    }

    /** Published places without the tag that have a visible image with it. */
    private const IMAGE_SITES_WITHOUT_TAG = "
        FROM img_tag_lnk it
        JOIN images i ON i.img_id = it.itl_img AND i.img_hide = 0 AND i.img_path <> ''
        JOIN pnt_img_lnk l ON l.pil_img = it.itl_img
        JOIN points p ON p.pnt_id = l.pil_pnt AND p.pnt_hide = 0
        LEFT JOIN pnt_tag_lnk pt ON pt.ptl_pnt = p.pnt_id AND pt.ptl_tag = it.itl_tag
        WHERE it.itl_tag = :tag AND pt.ptl_pnt IS NULL";

    /** The candidates for linkAllImageSites(). */
    public function countImageSitesWithoutTag(int $tagId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(DISTINCT p.pnt_id)' . self::IMAGE_SITES_WITHOUT_TAG);
        $stmt->execute(['tag' => $tagId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Admin bulk action, the reverse of linkAllSiteImages(): gives the tag
     * to the places of its images. Returns the number of links added.
     */
    public function linkAllImageSites(int $tagId, int $userId): int
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO pnt_tag_lnk (ptl_tag, ptl_pnt, ptl_user)
             SELECT DISTINCT it.itl_tag, p.pnt_id, :user' . self::IMAGE_SITES_WITHOUT_TAG
        );
        $stmt->execute(['tag' => $tagId, 'user' => $userId]);
        return $stmt->rowCount();
    }

    /**
     * Tags linked to a site, for the pills on the detail page.
     */
    public function getForSite(int $pntId, array $langChain): array
    {
        return $this->getForLinkTable('pnt_tag_lnk', 'ptl_tag', 'ptl_pnt', $pntId, $langChain);
    }

    /**
     * Tags linked to an image, for the pills on the image page.
     */
    public function getForImage(int $imgId, array $langChain): array
    {
        return $this->getForLinkTable('img_tag_lnk', 'itl_tag', 'itl_img', $imgId, $langChain);
    }

    /**
     * Tags of a set of images, most used first. Each pill has the ids of
     * the images that carry it in 'images'.
     */
    public function getForImages(array $imageIds, array $langChain): array
    {
        if ($imageIds === []) {
            return [];
        }
        $list = implode(',', array_map('intval', $imageIds));
        $images = [];
        foreach ($this->db->query("SELECT DISTINCT itl_tag, itl_img FROM img_tag_lnk WHERE itl_img IN ($list)")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $images[(int)$row['itl_tag']][] = (int)$row['itl_img'];
        }
        $pills = [];
        foreach ($this->getPillsForTags(array_keys($images), $langChain) as $tagId => $pill) {
            $pills[] = $pill + ['images' => $images[$tagId]];
        }
        usort($pills, fn($a, $b) => count($b['images']) <=> count($a['images']) ?: strcasecmp($a['label'], $b['label']));
        return $pills;
    }

    /**
     * Shared body for getForSite/getForImage. The label is resolved along
     * $langChain (active language, then browser preferences, then any
     * language — see Session::getLanguageChain). page_url points to the most
     * preferred curated language version when one exists, otherwise to the
     * automatic /tag/{id} page. The link table and its columns are passed
     * as literals — never user input.
     */
    private function getForLinkTable(string $linkTable, string $tagCol, string $entityCol, int $entityId, array $langChain): array
    {
        if ($langChain === []) {
            return [];
        }
        // FIELD() orders the labels per tag along the preference chain;
        // grouping per tag then picks the most preferred one. Language
        // codes are bound parameters, never interpolated into the SQL.
        $placeholders = implode(',', array_fill(0, count($langChain), '?'));
        $stmt = $this->db->prepare(
            "SELECT l.$tagCol AS tag_id, tl.tl_label AS label, tl.tl_slug AS slug,
                    tl.tl_lang AS label_lang,
                    (tl.tl_text IS NOT NULL AND tl.tl_text <> '' AND TRIM(tl.tl_text) <> '' AND tl.tl_enabled = 1 AND tl.tl_slug IS NOT NULL AND tl.tl_slug <> '') AS has_text
             FROM $linkTable l
             JOIN tag_labels tl ON tl.tl_tag = l.$tagCol
             WHERE l.$entityCol = ?
             ORDER BY l.$tagCol, FIELD(tl.tl_lang, $placeholders) = 0, FIELD(tl.tl_lang, $placeholders), tl.tl_label"
        );
        $stmt->execute(array_merge([$entityId], $langChain, $langChain));
        $result = array_values($this->pillsByTag($stmt->fetchAll(PDO::FETCH_ASSOC)));
        usort($result, fn($a, $b) => strcasecmp($a['label'], $b['label']));
        return $result;
    }

    /**
     * Reduce label rows (ordered per tag along the preference chain) to one
     * pill entry per tag: the first row gives the label; the link target is
     * the most preferred language version that actually has a theme page —
     * regardless of the label's language. Without any theme page the pill
     * links to /tag/{id}.
     */
    private function pillsByTag(array $rows): array
    {
        $byTag = [];
        foreach ($rows as $row) {
            $tagId = (int)$row['tag_id'];
            if (!isset($byTag[$tagId])) {
                $byTag[$tagId] = [
                    'ptl_tag' => $tagId,
                    'label' => $row['label'],
                    'label_lang' => $row['label_lang'],
                    'slug' => null,
                    'has_text' => 0,
                    'page_url' => '/tag/' . $tagId,
                ];
            }
            if ($row['has_text'] && !$byTag[$tagId]['has_text']) {
                $byTag[$tagId]['has_text'] = 1;
                $byTag[$tagId]['slug'] = $row['slug'];
                $byTag[$tagId]['page_url'] = '/tag/' . rawurlencode($row['slug']);
            }
        }
        return $byTag;
    }

    /**
     * Pill data (label + page url) for an arbitrary set of tags, along the
     * language preference chain. Keyed by tag id; same shape as getForSite.
     */
    public function getPillsForTags(array $tagIds, array $langChain): array
    {
        if ($tagIds === [] || $langChain === []) {
            return [];
        }
        $idPh = implode(',', array_fill(0, count($tagIds), '?'));
        $langPh = implode(',', array_fill(0, count($langChain), '?'));
        $stmt = $this->db->prepare(
            "SELECT tl.tl_tag AS tag_id, tl.tl_label AS label, tl.tl_slug AS slug,
                    tl.tl_lang AS label_lang,
                    (tl.tl_text IS NOT NULL AND tl.tl_text <> '' AND TRIM(tl.tl_text) <> '' AND tl.tl_enabled = 1 AND tl.tl_slug IS NOT NULL AND tl.tl_slug <> '') AS has_text
             FROM tag_labels tl
             WHERE tl.tl_tag IN ($idPh)
             ORDER BY tl.tl_tag, FIELD(tl.tl_lang, $langPh) = 0, FIELD(tl.tl_lang, $langPh), tl.tl_label"
        );
        $stmt->execute(array_merge(array_map('intval', $tagIds), $langChain, $langChain));
        return $this->pillsByTag($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Pills for a list of sites, keyed by site id: tags on the site itself
     * first, then those of its visible images.
     */
    public function getPillsForSites(array $siteIds, array $langChain): array
    {
        if ($siteIds === []) {
            return [];
        }
        $list = implode(',', array_map('intval', $siteIds));
        $rows = $this->db->query(
            "SELECT site_id, tag_id, MAX(direct) AS direct FROM (
                 SELECT ptl_pnt AS site_id, ptl_tag AS tag_id, 1 AS direct
                 FROM pnt_tag_lnk WHERE ptl_pnt IN ($list)
                 UNION ALL
                 SELECT pil_pnt, itl_tag, 0
                 FROM pnt_img_lnk
                 JOIN images ON img_id = pil_img AND img_hide = 0 AND img_path <> ''
                 JOIN img_tag_lnk ON itl_img = img_id
                 WHERE pil_pnt IN ($list)
             ) site_tags GROUP BY site_id, tag_id"
        )->fetchAll(PDO::FETCH_ASSOC);
        $pills = $this->getPillsForTags(array_values(array_unique(array_column($rows, 'tag_id'))), $langChain);
        $bySite = [];
        foreach ($rows as $row) {
            if (isset($pills[$row['tag_id']])) {
                $bySite[$row['site_id']][] = $pills[$row['tag_id']] + ['direct' => (int)$row['direct']];
            }
        }
        foreach ($bySite as &$sitePills) {
            usort($sitePills, fn($a, $b) => $b['direct'] <=> $a['direct'] ?: strcasecmp($a['label'], $b['label']));
        }
        return $bySite;
    }

    /**
     * Every tag with its preferred label and slug, by tag id and sorted by
     * label: the choices of the search filters. aliases has the labels in
     * the other languages, so a tag can be found in any of them.
     */
    public function getSearchOptions(array $langChain): array
    {
        $rows = $this->db->query(
            "SELECT tl_tag, tl_lang, tl_label, tl_slug FROM tag_labels"
        )->fetchAll(PDO::FETCH_ASSOC);
        $byTag = [];
        foreach ($rows as $row) {
            $byTag[$row['tl_tag']][] = $row;
        }
        $options = [];
        foreach ($byTag as $tagId => $labels) {
            $withSlug = array_filter($labels, fn($l) => (string)$l['tl_slug'] !== '');
            $preferred = $this->preferredRow($labels, $langChain);
            $label = $preferred['tl_label'];
            $options[$tagId] = [
                'label' => $label,
                'lang' => $preferred['tl_lang'],
                'aliases' => array_values(array_diff(array_unique(array_column($labels, 'tl_label')), [$label])),
                'slug' => $this->preferredRow($withSlug, $langChain)['tl_slug'] ?? (string)$tagId,
            ];
        }
        uasort($options, fn($a, $b) => strcasecmp($a['label'], $b['label']));
        return $options;
    }

    /**
     * Co-occurrence on published points: [other_tag => shared site count]
     * for the "related tags" block on /tag pages (see RelatedTags).
     */
    public function getCoOccurrences(int $tagId): array
    {
        $stmt = $this->db->prepare(
            "SELECT l2.ptl_tag, COUNT(*) AS co
             FROM pnt_tag_lnk l1
             JOIN pnt_tag_lnk l2 ON l2.ptl_pnt = l1.ptl_pnt AND l2.ptl_tag <> l1.ptl_tag
             JOIN points p ON p.pnt_id = l1.ptl_pnt AND p.pnt_hide = 0
             WHERE l1.ptl_tag = :tag
             GROUP BY l2.ptl_tag"
        );
        $stmt->execute(['tag' => $tagId]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * Published sites carrying each tag, [tag => count] — the denominator
     * for relative co-occurrence scoring.
     */
    public function getUseCounts(): array
    {
        return $this->db->query(
            "SELECT l.ptl_tag, COUNT(*) AS c
             FROM pnt_tag_lnk l
             JOIN points p ON p.pnt_id = l.ptl_pnt AND p.pnt_hide = 0
             GROUP BY l.ptl_tag"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * Theme pages of the tags in $tagIds (the tag filters) and those whose
     * tag labels match $q (substring, any language; '' matches none), for
     * the top of the search results. Per tag, slug links to the most
     * preferred language version along $langChain that actually has a
     * theme page, and display is that page's heading (tl_title or, when
     * unset, its own label) — so the result reads like the page it links
     * to. display_lang is the page's language, for marking. Tags without
     * any theme page are left out; img is the banner photo of the page.
     * Scored: a chosen tag comes first, then exact label match beats
     * prefix match, which beats substring match.
     *
     * @param int[] $tagIds
     */
    public function searchThemePages(string $q, array $langChain, array $tagIds = [], int $limit = 5): array
    {
        if ($langChain === [] || ($q === '' && $tagIds === [])) {
            return [];
        }
        $like = $q === '' ? '' : '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        $chosen = implode(',', array_map('intval', $tagIds)) ?: '0';
        $placeholders = implode(',', array_fill(0, count($langChain), '?'));
        $stmt = $this->db->prepare(
            "SELECT tl.tl_tag, tl.tl_label, tl.tl_lang, tl.tl_slug, tl.tl_descr, tl.tl_title,
                    (tl.tl_label LIKE ?) AS matched,
                    (tl.tl_text IS NOT NULL AND tl.tl_text <> '' AND TRIM(tl.tl_text) <> '' AND tl.tl_enabled = 1
                        AND tl.tl_slug IS NOT NULL AND tl.tl_slug <> '') AS has_page
             FROM tag_labels tl
             WHERE tl.tl_tag IN (
                 SELECT tl_tag FROM tag_labels WHERE tl_label LIKE ?
             ) OR tl.tl_tag IN ($chosen)
             ORDER BY tl.tl_tag, FIELD(tl.tl_lang, $placeholders)"
        );
        $stmt->execute(array_merge([$like, $like], $langChain));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $qLower = mb_strtolower($q);
        $byTag = [];
        foreach ($rows as $row) {
            $tagId = $row['tl_tag'];
            if (!isset($byTag[$tagId])) {
                $byTag[$tagId] = [
                    'tag_id' => (int)$tagId,
                    'label' => $row['tl_label'], 'label_lang' => $row['tl_lang'],
                    'title' => null, 'page_lang' => null,
                    'slug' => null, 'descr' => null,
                    'score' => in_array((int)$tagId, $tagIds, true) ? 4 : 0,
                ];
            }
            $tag = &$byTag[$tagId];
            if ($row['matched']) {
                $labelLower = mb_strtolower($row['tl_label']);
                $tag['score'] = max($tag['score'],
                    $labelLower === $qLower ? 3 :
                    (mb_strpos($labelLower, $qLower) === 0 ? 2 : 1));
            }
            if ($row['has_page'] && $tag['slug'] === null) {
                $tag['slug'] = $row['tl_slug'];
                $tag['descr'] = $row['tl_descr'];
                // like the theme page itself: tl_title wins over the label,
                // and the marker follows the language of what is shown
                $tag['title'] = trim((string)$row['tl_title']) !== ''
                    ? $row['tl_title'] : $row['tl_label'];
                $tag['page_lang'] = $row['tl_lang'];
            }
        }
        $pages = array_map(function ($t) {
            $t['display'] = $t['title'] ?? $t['label'];
            $t['display_lang'] = $t['title'] !== null ? $t['page_lang'] : $t['label_lang'];
            return $t;
        }, array_filter($byTag, fn($t) => $t['slug'] !== null));
        usort($pages, fn($a, $b) =>
            $b['score'] <=> $a['score'] ?: strcasecmp($a['display'], $b['display']));
        return array_map(fn($t) => $t + ['img' => $this->getRepresentativeImage($t['tag_id'])],
            array_slice($pages, 0, $limit));
    }

    /**
     * Prefer a tagged image on a published site eligible for this tag page.
     */
    public function getRepresentativeImage(int $tagId): ?string
    {
        $strict = $this->isImgStrict($tagId);
        $eligible = $strict ? 'it.itl_img IS NOT NULL' : '(it.itl_img IS NOT NULL OR l.pil_dflt = 1)';
        $stmt = $this->db->query(
            "SELECT i.img_path FROM points p
             JOIN pnt_img_lnk l ON l.pil_pnt = p.pnt_id
             JOIN images i ON i.img_id = l.pil_img AND i.img_hide = 0 AND i.img_path <> ''
             LEFT JOIN img_tag_lnk it ON it.itl_img = l.pil_img AND it.itl_tag = $tagId
             WHERE p.pnt_hide = 0 AND $eligible
               AND p.pnt_id IN (" . TagSelection::siteIds($tagId, $strict) . ")
             ORDER BY it.itl_img IS NULL, p.pnt_id, l.pil_dflt DESC, l.pil_img LIMIT 1"
        );
        $path = $stmt->fetchColumn();
        return $path !== false ? $path : null;
    }

    /**
     * Published sites carrying a tag, for the crawlable list on the theme
     * page. Title prefers the psummaries name in $lang, falling back to the
     * default points.pnt_name.
     */
    public function getSitesForTag(int $tagId, string $lang): array
    {
        $siteIds = TagSelection::siteIds($tagId, $this->isImgStrict($tagId));
        $stmt = $this->db->prepare(
            "SELECT p.pnt_id, COALESCE(s.psum_pnt_name, p.pnt_name) AS title
             FROM points p
             LEFT JOIN psummaries s ON s.psum_pnt_id = p.pnt_id AND s.psum_lang = :lang
             WHERE p.pnt_hide = 0 AND p.pnt_id IN ($siteIds)
             ORDER BY title, p.pnt_id LIMIT " . SiteCollection::LIST_FETCH
        );
        $stmt->execute(['lang' => $lang]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Resolve a theme-page slug to its label row. Slugs are unique per
     * language; the match is case-insensitive through the collation.
     */
    public function resolveSlug(string $slug): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT tl_tag, tl_lang, tl_label, tl_slug, tl_title, tl_descr, tl_text, tl_enabled, tl_modified
             FROM tag_labels WHERE tl_slug = :slug AND tl_slug <> '' ORDER BY tl_lang LIMIT 1"
        );
        $stmt->execute(['slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * All language versions of a tag that have theme-page text — the
     * hreflang alternates of the theme page.
     */
    public function getTextVersions(int $tagId): array
    {
        $stmt = $this->db->prepare(
            "SELECT tl_lang, tl_slug FROM tag_labels
             WHERE tl_tag = :tag AND tl_text IS NOT NULL AND tl_text <> '' AND TRIM(tl_text) <> '' AND tl_enabled = 1
               AND tl_slug IS NOT NULL AND tl_slug <> ''"
        );
        $stmt->execute(['tag' => $tagId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Preferred curated language version for redirects from /tag/{id}. */
    public function getPreferredTextVersion(int $tagId, array $langChain): ?array
    {
        return $this->preferredRow($this->getTextVersions($tagId), $langChain);
    }

    /**
     * Tags for RDF export: predicate/object when set, otherwise the labels
     * (exported as schema:keywords).
     */
    public function getForRdf(int $pntId): array
    {
        $stmt = $this->db->prepare(
            "SELECT t.tag_predicate, t.tag_object, tl.tl_label, tl.tl_lang
             FROM pnt_tag_lnk l
             JOIN tags t ON t.tag_id = l.ptl_tag
             LEFT JOIN tag_labels tl ON tl.tl_tag = l.ptl_tag
             WHERE l.ptl_pnt = :pnt"
        );
        $stmt->execute(['pnt' => $pntId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Batch variant of getForRdf() for the full-dataset RDF export:
     * returns the same rows grouped by point id.
     */
    public function getForRdfBatch(array $pntIds): array
    {
        $grouped = [];
        foreach (array_chunk($pntIds, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->db->prepare(
                "SELECT l.ptl_pnt, t.tag_predicate, t.tag_object, tl.tl_label, tl.tl_lang
                 FROM pnt_tag_lnk l
                 JOIN tags t ON t.tag_id = l.ptl_tag
                 LEFT JOIN tag_labels tl ON tl.tl_tag = l.ptl_tag
                 WHERE l.ptl_pnt IN ($placeholders)"
            );
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $grouped[(int)$row['ptl_pnt']][] = $row;
            }
        }
        return $grouped;
    }

    /**
     * Image-tag counterpart of getForRdfBatch(): for the given point ids,
     * returns tag rows for their linked images, grouped by image id.
     */
    public function getForRdfImageBatch(array $pntIds): array
    {
        $grouped = [];
        foreach (array_chunk($pntIds, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->db->prepare(
                "SELECT DISTINCT l.itl_img, t.tag_predicate, t.tag_object, tl.tl_label, tl.tl_lang
                 FROM img_tag_lnk l
                 JOIN pnt_img_lnk pil ON pil.pil_img = l.itl_img
                 JOIN tags t ON t.tag_id = l.itl_tag
                 LEFT JOIN tag_labels tl ON tl.tl_tag = l.itl_tag
                 WHERE pil.pil_pnt IN ($placeholders)"
            );
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $grouped[(int)$row['itl_img']][] = $row;
            }
        }
        return $grouped;
    }

    /**
     * Entries for the theme-page sitemap: every language version with text.
     */
    public function getThemeSitemapEntries(): array
    {
        $stmt = $this->db->query(
            "SELECT tl_slug, DATE(tl_modified) AS lastmod
             FROM tag_labels WHERE tl_text IS NOT NULL AND tl_text <> '' AND TRIM(tl_text) <> '' AND tl_enabled = 1
               AND tl_slug IS NOT NULL AND tl_slug <> ''
             ORDER BY tl_slug"
        );
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    // ---- admin ----

    /**
     * One row per (tag, label-language) for the simplified tag list shown
     * to confirmed editors. Tags without any label get a single row with
     * empty language fields. page_url is the language's own theme page
     * when it exists, otherwise the automatic /tag/{id} page.
     */
    public function listByLang(): array
    {
        $stmt = $this->db->query(
            "SELECT t.tag_id, tl.tl_lang, tl.tl_label, tl.tl_descr, tl.tl_slug,
                    (tl.tl_text IS NOT NULL AND TRIM(tl.tl_text) <> '' AND tl.tl_enabled = 1
                     AND tl.tl_slug IS NOT NULL AND tl.tl_slug <> '') AS has_theme,
                    COALESCE(u.use_count, 0) AS use_count
             FROM tags t
             LEFT JOIN tag_labels tl ON tl.tl_tag = t.tag_id
             LEFT JOIN (
                 SELECT tag_id, SUM(c) AS use_count FROM (
                     SELECT ptl_tag AS tag_id, COUNT(DISTINCT ptl_pnt) AS c
                     FROM pnt_tag_lnk GROUP BY ptl_tag
                     UNION ALL
                     SELECT itl_tag, COUNT(DISTINCT itl_img) AS c
                     FROM img_tag_lnk GROUP BY itl_tag
                 ) counts GROUP BY tag_id
             ) u ON u.tag_id = t.tag_id
             ORDER BY use_count DESC, t.tag_id, tl.tl_lang"
        );
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($rows as &$row) {
            $row['page_url'] = $row['has_theme']
                ? '/tag/' . rawurlencode($row['tl_slug'])
                : '/tag/' . $row['tag_id'];
        }
        return $rows;
    }

    public function getTag(int $tagId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT tag_id, tag_predicate, tag_object, tag_img_strict, tag_promo FROM tags WHERE tag_id = :id"
        );
        $stmt->execute(['id' => $tagId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Strict tag pages require a direct tag on places and on any images shown.
     */
    public function isImgStrict(int $tagId): bool
    {
        $stmt = $this->db->prepare("SELECT tag_img_strict FROM tags WHERE tag_id = :id");
        $stmt->execute(['id' => $tagId]);
        return (bool)$stmt->fetchColumn();
    }

    public function setImgStrict(int $tagId, bool $strict): void
    {
        $this->db->prepare("UPDATE tags SET tag_img_strict = :strict WHERE tag_id = :id")
            ->execute(['strict' => $strict ? 1 : 0, 'id' => $tagId]);
    }

    /**
     * Homepage promo box (tags.tag_promo): the tag rotates in the box
     * between the selection and the highlights. Off by default.
     */
    public function setPromo(int $tagId, bool $promo): void
    {
        $this->db->prepare("UPDATE tags SET tag_promo = :promo WHERE tag_id = :id")
            ->execute(['promo' => $promo ? 1 : 0, 'id' => $tagId]);
    }

    /**
     * Promoted tags for the homepage promo box, ordered by tag id for a
     * stable rotation. Per tag the display title and link follow the most
     * preferred language version that actually has a theme page (same
     * resolution as searchThemePages); without any theme page the promo
     * links to /tag/{id} under the preferred label. img is the
     * representative image (tag_img_strict aware).
     */
    public function getPromoTags(array $langChain): array
    {
        if ($langChain === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($langChain), '?'));
        $stmt = $this->db->prepare(
            "SELECT t.tag_id, tl.tl_label, tl.tl_slug, tl.tl_title,
                    (tl.tl_text IS NOT NULL AND tl.tl_text <> '' AND TRIM(tl.tl_text) <> ''
                        AND tl.tl_enabled = 1 AND tl.tl_slug IS NOT NULL AND tl.tl_slug <> '') AS has_text
             FROM tags t
             JOIN tag_labels tl ON tl.tl_tag = t.tag_id
             WHERE t.tag_promo = 1
             ORDER BY t.tag_id, FIELD(tl.tl_lang, $placeholders) = 0, FIELD(tl.tl_lang, $placeholders), tl.tl_label"
        );
        $stmt->execute(array_merge($langChain, $langChain));
        $byTag = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tagId = (int)$row['tag_id'];
            if (!isset($byTag[$tagId])) {
                $byTag[$tagId] = [
                    'tag_id' => $tagId,
                    'title' => $row['tl_label'],
                    'page_url' => '/tag/' . $tagId,
                ];
            }
            // a page title is shown even when that language's theme page
            // is off — the /tag/{id} fallback url keeps working
            if (!isset($byTag[$tagId]['hasTitle']) && trim((string)$row['tl_title']) !== '') {
                $byTag[$tagId]['hasTitle'] = true;
                $byTag[$tagId]['title'] = $row['tl_title'];
            }
            if ($row['has_text'] && !isset($byTag[$tagId]['themed'])) {
                $byTag[$tagId]['themed'] = true;
                $byTag[$tagId]['page_url'] = '/tag/' . rawurlencode($row['tl_slug']);
            }
        }
        $promos = [];
        foreach ($byTag as $tagId => $p) {
            $promos[] = [
                'tag_id' => $tagId,
                'title' => $p['title'],
                'page_url' => $p['page_url'],
                'img' => $this->getRepresentativeImage($tagId),
            ];
        }
        return $promos;
    }

    public function getLabels(int $tagId): array
    {
        $stmt = $this->db->prepare(
            "SELECT tl_lang, tl_label, tl_slug, tl_title, tl_descr, tl_text, tl_enabled
             FROM tag_labels WHERE tl_tag = :tag ORDER BY tl_lang"
        );
        $stmt->execute(['tag' => $tagId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Preferred display label for the automatic /tag/{id} page. */
    public function getPreferredLabel(int $tagId, array $langChain): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT tl_lang, tl_label, tl_descr FROM tag_labels WHERE tl_tag = :tag"
        );
        $stmt->execute(['tag' => $tagId]);
        return $this->preferredRow($stmt->fetchAll(PDO::FETCH_ASSOC), $langChain);
    }

    /**
     * Preferred short description for the automatic /tag/{id} page: the
     * description of the earliest language in the chain that has one, so a
     * description in another language still gets shown.
     */
    public function getPreferredDescr(int $tagId, array $langChain): ?string
    {
        $stmt = $this->db->prepare(
            "SELECT tl_lang, tl_descr FROM tag_labels
             WHERE tl_tag = :tag AND tl_descr IS NOT NULL AND tl_descr <> ''"
        );
        $stmt->execute(['tag' => $tagId]);
        $row = $this->preferredRow($stmt->fetchAll(PDO::FETCH_ASSOC), $langChain);
        return $row !== null ? (string)$row['tl_descr'] : null;
    }

    /**
     * Preferred page title for the automatic /tag/{id} page: an admin-set
     * tl_title is shown there too — the enabled flag only switches between
     * the tagged-points listing and the authored HTML below the intro.
     */
    public function getPreferredTitle(int $tagId, array $langChain): ?string
    {
        $stmt = $this->db->prepare(
            "SELECT tl_lang, tl_title FROM tag_labels
             WHERE tl_tag = :tag AND tl_title IS NOT NULL AND tl_title <> ''"
        );
        $stmt->execute(['tag' => $tagId]);
        $row = $this->preferredRow($stmt->fetchAll(PDO::FETCH_ASSOC), $langChain);
        return $row !== null ? (string)$row['tl_title'] : null;
    }

    public function getUseCount(int $tagId): int
    {
        $stmt = $this->db->prepare(
            "SELECT (SELECT COUNT(*) FROM pnt_tag_lnk WHERE ptl_tag = :tag_p)
                  + (SELECT COUNT(*) FROM img_tag_lnk WHERE itl_tag = :tag_i)"
        );
        $stmt->execute(['tag_p' => $tagId, 'tag_i' => $tagId]);
        return (int)$stmt->fetchColumn();
    }

    public function getPredicates(): array
    {
        $stmt = $this->db->query("SELECT tp_predicate, tp_note FROM tag_predicates ORDER BY tp_predicate");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function saveLabel(int $tagId, string $lang, string $label, string $slug, ?string $title, ?string $descr, ?string $text, bool $enabled = true): void
    {
        $exists = $this->labelRowExists($tagId, $lang);
        if ($slug === '') {
            if ($exists) {
                // clearing the slug of an existing row removes the theme
                // page URL for that language and frees the slug for reuse
                $slug = null;
            } else {
                // a new row always gets a slug, derived from the label,
                // with a numeric suffix when that slug is already taken
                $slug = $this->uniqueSlug(self::slugBaseForLabel($label));
            }
        } else {
            $slug = self::normalizeSlug($slug);
            if ($slug === '' || !preg_match('/[\p{L}\p{N}]/u', $slug)) {
                throw new \RuntimeException('The slug must contain at least one letter or number.');
            }
            if (ctype_digit($slug)) {
                throw new \RuntimeException('The slug may not consist only of digits.');
            }
        }
        $this->assertNoConflict($tagId, $lang, $label, $slug);
        $title = ($title !== null && trim($title) !== '' ? trim($title) : null);
        $descr = ($descr !== null && trim($descr) !== '' ? trim($descr) : null);
        $text = ($text !== null && trim($text) !== '' ? $text : null);
        $params = [
            'tag' => $tagId, 'lang' => $lang, 'label' => $label, 'slug' => $slug,
            'title' => $title, 'descr' => $descr, 'text' => $text, 'enabled' => $enabled ? 1 : 0,
        ];
        // explicit INSERT/UPDATE per primary key: ON DUPLICATE KEY UPDATE
        // would also fire on the label/slug unique keys and overwrite the
        // conflicting row, which may belong to a different tag
        if ($exists) {
            $this->db->prepare(
                "UPDATE tag_labels SET tl_label = :label, tl_slug = :slug, tl_title = :title,
                        tl_descr = :descr, tl_text = :text, tl_enabled = :enabled,
                        tl_modified = NOW()
                 WHERE tl_tag = :tag AND tl_lang = :lang"
            )->execute($params);
        } else {
            $this->db->prepare(
                "INSERT INTO tag_labels (tl_tag, tl_lang, tl_label, tl_slug, tl_title, tl_descr, tl_text, tl_enabled, tl_modified)
                 VALUES (:tag, :lang, :label, :slug, :title, :descr, :text, :enabled, NOW())"
            )->execute($params);
        }
    }

    /**
     * Trusted-user variant of saveLabel: only label and description.
     * Slug defaults to the label on insert (with a numeric suffix when the
     * derived slug is taken); slug, text and the enabled toggle of existing
     * rows stay untouched (those are admin terrain).
     */
    public function saveLabelBasics(int $tagId, string $lang, string $label, ?string $descr): void
    {
        $descr = ($descr !== null && $descr !== '' ? $descr : null);
        // the slug is only written on insert, so only then can it conflict
        $this->assertNoConflict($tagId, $lang, $label, null);
        if ($this->labelRowExists($tagId, $lang)) {
            $this->db->prepare(
                "UPDATE tag_labels SET tl_label = :label, tl_descr = :descr, tl_modified = NOW()
                 WHERE tl_tag = :tag AND tl_lang = :lang"
            )->execute(['tag' => $tagId, 'lang' => $lang, 'label' => $label, 'descr' => $descr]);
        } else {
            $base = self::slugBaseForLabel($label);
            $this->db->prepare(
                "INSERT INTO tag_labels (tl_tag, tl_lang, tl_label, tl_slug, tl_descr, tl_modified)
                 VALUES (:tag, :lang, :label, :slug, :descr, NOW())"
            )->execute([
                'tag' => $tagId, 'lang' => $lang, 'label' => $label,
                'slug' => $this->uniqueSlug($base), 'descr' => $descr,
            ]);
        }
    }

    /**
     * Create a new tag with one label. Returns the new tag id, or null
     * when the label is already in use.
     */
    public function createTag(string $label, string $lang): ?int
    {
        if ($this->findTagByLabel($label) !== null) {
            return null;
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare("INSERT INTO tags () VALUES ()")->execute();
            $tagId = (int)$this->db->lastInsertId();
            $this->insertLabel($tagId, $lang, $label);
            $this->db->commit();
            return $tagId;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function deleteLabel(int $tagId, string $lang): void
    {
        $this->db->prepare("DELETE FROM tag_labels WHERE tl_tag = :tag AND tl_lang = :lang")
            ->execute(['tag' => $tagId, 'lang' => $lang]);
    }

    public function setPredicateObject(int $tagId, ?string $predicate, ?string $object): void
    {
        $this->db->prepare(
            "UPDATE tags SET tag_predicate = :predicate, tag_object = :object WHERE tag_id = :id"
        )->execute(['predicate' => $predicate, 'object' => $object, 'id' => $tagId]);
    }

    /**
     * Merge $fromId into $intoId: move links and labels, drop the source tag.
     * Conflicting labels (same language in both) keep the target's version.
     * Linked-data metadata the target lacks is carried over from the source;
     * tag_img_strict and tag_promo are not — the target's own settings win.
     */
    public function merge(int $fromId, int $intoId): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT tag_predicate, tag_object FROM tags WHERE tag_id = :id");
            $stmt->execute(['id' => $fromId]);
            $source = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $stmt->execute(['id' => $intoId]);
            $target = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $predicate = ($target['tag_predicate'] ?? null) ?: ($source['tag_predicate'] ?? null);
            $object = ($target['tag_object'] ?? null) ?: ($source['tag_object'] ?? null);
            if (($target['tag_predicate'] ?? null) !== $predicate || ($target['tag_object'] ?? null) !== $object) {
                $this->db->prepare(
                    "UPDATE tags SET tag_predicate = :predicate, tag_object = :object WHERE tag_id = :id"
                )->execute(['predicate' => $predicate, 'object' => $object, 'id' => $intoId]);
            }

            $this->db->prepare("UPDATE IGNORE pnt_tag_lnk SET ptl_tag = :into WHERE ptl_tag = :from")
                ->execute(['into' => $intoId, 'from' => $fromId]);
            $this->db->prepare("DELETE FROM pnt_tag_lnk WHERE ptl_tag = :from")
                ->execute(['from' => $fromId]);
            $this->db->prepare("UPDATE IGNORE img_tag_lnk SET itl_tag = :into WHERE itl_tag = :from")
                ->execute(['into' => $intoId, 'from' => $fromId]);
            $this->db->prepare("DELETE FROM img_tag_lnk WHERE itl_tag = :from")
                ->execute(['from' => $fromId]);
            $this->db->prepare("UPDATE IGNORE tag_labels SET tl_tag = :into WHERE tl_tag = :from")
                ->execute(['into' => $intoId, 'from' => $fromId]);
            $this->db->prepare("DELETE FROM tag_labels WHERE tl_tag = :from")
                ->execute(['from' => $fromId]);
            $this->db->prepare("DELETE FROM tags WHERE tag_id = :from")
                ->execute(['from' => $fromId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function delete(int $tagId): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare("DELETE FROM pnt_tag_lnk WHERE ptl_tag = :id")->execute(['id' => $tagId]);
            $this->db->prepare("DELETE FROM img_tag_lnk WHERE itl_tag = :id")->execute(['id' => $tagId]);
            $this->db->prepare("DELETE FROM tag_labels WHERE tl_tag = :id")->execute(['id' => $tagId]);
            $this->db->prepare("DELETE FROM tags WHERE tag_id = :id")->execute(['id' => $tagId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
