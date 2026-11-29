<?php

namespace Vici\Model\Site\Tag;

use PDO;
use Vici\DB\DBConnector;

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
     * Autocomplete: labels starting with $prefix in $lang, most-used first.
     */
    public function suggest(string $prefix, string $lang, int $limit = 10): array
    {
        $stmt = $this->db->prepare(
            "SELECT tl.tl_label, COUNT(l.ptl_pnt) AS use_count
             FROM tag_labels tl
             LEFT JOIN pnt_tag_lnk l ON l.ptl_tag = tl.tl_tag
             WHERE tl.tl_lang = :lang AND tl.tl_label LIKE :prefix
             GROUP BY tl.tl_tag, tl.tl_label
             ORDER BY use_count DESC, tl.tl_label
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
            "SELECT tl_tag FROM tag_labels WHERE tl_label = :label LIMIT 1"
        );
        $stmt->execute(['label' => $label]);
        $tagId = $stmt->fetchColumn();
        return $tagId ? (int)$tagId : null;
    }

    private function insertLabel(int $tagId, string $lang, string $label, ?string $descr = null): void
    {
        $this->db->prepare(
            "INSERT INTO tag_labels (tl_tag, tl_lang, tl_label, tl_slug, tl_descr, tl_modified)
             VALUES (:tag, :lang, :label, :slug, :descr, NOW())"
        )->execute([
            'tag' => $tagId, 'lang' => $lang, 'label' => $label,
            'slug' => self::normalizeSlug($label), 'descr' => ($descr !== '' ? $descr : null),
        ]);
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

    /**
     * Tags linked to a site, for the pills on the detail page. The label is
     * resolved along $langChain (active language, then browser preferences,
     * then any language — see Session::getLanguageChain). has_text signals
     * whether a theme page exists in the label's language.
     */
    public function getForSite(int $pntId, array $langChain): array
    {
        if ($langChain === []) {
            return [];
        }
        // FIELD() orders the labels per tag along the preference chain;
        // grouping per tag then picks the most preferred one
        $order = implode(',', array_map(
            fn($l) => "'" . str_replace("'", '', $l) . "'",
            $langChain
        ));
        $stmt = $this->db->prepare(
            "SELECT l.ptl_tag, tl.tl_label AS label, tl.tl_slug AS slug,
                    tl.tl_lang AS label_lang,
                    (tl.tl_text IS NOT NULL AND tl.tl_text <> '' AND tl.tl_enabled = 1) AS has_text
             FROM pnt_tag_lnk l
             JOIN tag_labels tl ON tl.tl_tag = l.ptl_tag
             WHERE l.ptl_pnt = :pnt
             ORDER BY l.ptl_tag, FIELD(tl.tl_lang, $order)"
        );
        $stmt->execute(['pnt' => $pntId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $seen = [];
        $result = [];
        foreach ($rows as $row) {
            if (isset($seen[$row['ptl_tag']])) {
                continue;
            }
            $seen[$row['ptl_tag']] = true;
            $result[] = $row;
        }
        usort($result, fn($a, $b) => strcasecmp($a['label'], $b['label']));
        return $result;
    }

    /**
     * Resolve a theme-page slug to its label row. Slugs are unique per
     * language; the match is case-insensitive through the collation.
     */
    public function resolveSlug(string $slug): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT tl_tag, tl_lang, tl_label, tl_slug, tl_descr, tl_text, tl_enabled
             FROM tag_labels WHERE tl_slug = :slug LIMIT 1"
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
             WHERE tl_tag = :tag AND tl_text IS NOT NULL AND tl_text <> '' AND tl_enabled = 1"
        );
        $stmt->execute(['tag' => $tagId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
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
     * Entries for the theme-page sitemap: every language version with text.
     */
    public function getThemeSitemapEntries(): array
    {
        $stmt = $this->db->query(
            "SELECT tl_slug, DATE(tl_modified) AS lastmod
             FROM tag_labels WHERE tl_text IS NOT NULL AND tl_text <> '' AND tl_enabled = 1
             ORDER BY tl_slug"
        );
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    // ---- admin ----

    public function listAll(): array
    {
        $stmt = $this->db->query(
            "SELECT t.tag_id, t.tag_predicate, t.tag_object,
                    COUNT(DISTINCT l.ptl_pnt) AS use_count,
                    GROUP_CONCAT(DISTINCT CONCAT(tl.tl_label, ' (', tl.tl_lang, ')') ORDER BY tl.tl_lang SEPARATOR ', ') AS labels,
                    GROUP_CONCAT(DISTINCT IF(tl.tl_descr IS NOT NULL AND tl.tl_descr <> '',
                        CONCAT(tl.tl_descr, ' (', tl.tl_lang, ')'), NULL)
                        ORDER BY tl.tl_lang SEPARATOR ', ') AS descriptions
             FROM tags t
             LEFT JOIN pnt_tag_lnk l ON l.ptl_tag = t.tag_id
             LEFT JOIN tag_labels tl ON tl.tl_tag = t.tag_id
             GROUP BY t.tag_id
             ORDER BY use_count DESC, t.tag_id"
        );
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function getTag(int $tagId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT tag_id, tag_predicate, tag_object FROM tags WHERE tag_id = :id"
        );
        $stmt->execute(['id' => $tagId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getLabels(int $tagId): array
    {
        $stmt = $this->db->prepare(
            "SELECT tl_lang, tl_label, tl_slug, tl_descr, tl_text, tl_enabled
             FROM tag_labels WHERE tl_tag = :tag ORDER BY tl_lang"
        );
        $stmt->execute(['tag' => $tagId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPredicates(): array
    {
        $stmt = $this->db->query("SELECT tp_predicate, tp_note FROM tag_predicates ORDER BY tp_predicate");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function saveLabel(int $tagId, string $lang, string $label, string $slug, ?string $descr, ?string $text, bool $enabled = true): void
    {
        $this->db->prepare(
            "INSERT INTO tag_labels (tl_tag, tl_lang, tl_label, tl_slug, tl_descr, tl_text, tl_enabled, tl_modified)
             VALUES (:tag, :lang, :label, :slug, :descr, :text, :enabled, NOW())
             ON DUPLICATE KEY UPDATE
               tl_label = VALUES(tl_label), tl_slug = VALUES(tl_slug),
               tl_descr = VALUES(tl_descr), tl_text = VALUES(tl_text),
               tl_enabled = VALUES(tl_enabled),
               tl_modified = NOW()"
        )->execute([
            'tag' => $tagId, 'lang' => $lang, 'label' => $label,
            'slug' => self::normalizeSlug($slug),
            'descr' => ($descr !== null && $descr !== '' ? $descr : null),
            'text' => ($text !== null && trim($text) !== '' ? $text : null),
            'enabled' => $enabled ? 1 : 0,
        ]);
    }

    /**
     * Trusted-user variant of saveLabel: only label and description.
     * Slug defaults to the label on insert; slug, text and the enabled
     * toggle of existing rows stay untouched (those are admin terrain).
     */
    public function saveLabelBasics(int $tagId, string $lang, string $label, ?string $descr): void
    {
        $this->db->prepare(
            "INSERT INTO tag_labels (tl_tag, tl_lang, tl_label, tl_slug, tl_descr, tl_modified)
             VALUES (:tag, :lang, :label, :slug, :descr, NOW())
             ON DUPLICATE KEY UPDATE
               tl_label = VALUES(tl_label), tl_descr = VALUES(tl_descr),
               tl_modified = NOW()"
        )->execute([
            'tag' => $tagId, 'lang' => $lang, 'label' => $label,
            'slug' => self::normalizeSlug($label),
            'descr' => ($descr !== null && $descr !== '' ? $descr : null),
        ]);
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
        $this->db->prepare("INSERT INTO tags () VALUES ()")->execute();
        $tagId = (int)$this->db->lastInsertId();
        $this->insertLabel($tagId, $lang, $label);
        return $tagId;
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
     */
    public function merge(int $fromId, int $intoId): void
    {
        $this->db->prepare("UPDATE IGNORE pnt_tag_lnk SET ptl_tag = :into WHERE ptl_tag = :from")
            ->execute(['into' => $intoId, 'from' => $fromId]);
        $this->db->prepare("DELETE FROM pnt_tag_lnk WHERE ptl_tag = :from")
            ->execute(['from' => $fromId]);
        $this->db->prepare("UPDATE IGNORE tag_labels SET tl_tag = :into WHERE tl_tag = :from")
            ->execute(['into' => $intoId, 'from' => $fromId]);
        $this->db->prepare("DELETE FROM tag_labels WHERE tl_tag = :from")
            ->execute(['from' => $fromId]);
        $this->db->prepare("DELETE FROM tags WHERE tag_id = :from")
            ->execute(['from' => $fromId]);
    }

    public function delete(int $tagId): void
    {
        $this->db->prepare("DELETE FROM pnt_tag_lnk WHERE ptl_tag = :id")->execute(['id' => $tagId]);
        $this->db->prepare("DELETE FROM tag_labels WHERE tl_tag = :id")->execute(['id' => $tagId]);
        $this->db->prepare("DELETE FROM tags WHERE tag_id = :id")->execute(['id' => $tagId]);
    }
}
