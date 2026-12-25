<?php

namespace Vici\Model\Site;

use PDO;
use Vici\DB\DBConnector;
use Vici\Identifiers\IdentifierTypeRepository;
use Vici\Model\Site\Tag\TagSelection;

/**
 * One search request (TAGS.md, "Zoekfunctie"): the /search URL parameters
 * and the SQL they stand for. The page and the map feeds share this class,
 * so the list and the map always show the same selection.
 *
 * Parameters: q, type (kind name), tag and not (comma-separated slugs or
 * ids), identifier and not-identifier (comma-separated type keys). Required
 * values combine with AND; any excluded value drops the place.
 */
final class SiteSearch
{
    private const MAX_VALUES = 10;
    private const MAX_QUERY_LENGTH = 200;

    public string $query = '';
    public ?int $typeId = null;
    public ?string $typeName = null;
    /** @var int[] */
    public array $tags = [];
    /** @var int[] */
    public array $notTags = [];
    /** @var array<int, string> identifier type keys by id */
    public array $identifiers = [];
    /** @var array<int, string> */
    public array $notIdentifiers = [];
    /** @var string[] filter values that match no existing tag or type */
    public array $unknown = [];

    /** An unknown type or required value matches nothing instead of being ignored. */
    private bool $impossible = false;
    /** @var array<int, bool> tag_img_strict by tag id */
    private array $strict = [];
    private ?string $fulltext = null;

    public function __construct(private DBConnector $db, array $params)
    {
        $text = fn(string $key): string => is_string($params[$key] ?? null) ? trim($params[$key]) : '';

        $query = mb_substr($text('q'), 0, self::MAX_QUERY_LENGTH);
        $this->query = mb_strlen($query) >= 2 ? $query : '';

        if ($text('type') !== '') {
            $stmt = $db->prepare('SELECT pkind_id, pkind_name FROM pkinds WHERE pkind_name = ?');
            $stmt->execute([$text('type')]);
            if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $this->typeId = (int)$row['pkind_id'];
                $this->typeName = $row['pkind_name'];
            } else {
                $this->unknown[] = $text('type');
                $this->impossible = true;
            }
        }

        // skiptag is the former name of not
        $this->tags = $this->resolveTags($text('tag'), true);
        $this->notTags = $this->resolveTags($text('not') !== '' ? $text('not') : $text('skiptag'), false);

        $this->identifiers = $this->resolveIdentifiers($text('identifier'), true);
        $this->notIdentifiers = $this->resolveIdentifiers($text('not-identifier'), false);
    }

    /** The search of a map feed request (&search={query string}), null when absent or empty. */
    public static function fromFeed(DBConnector $db, array $get): ?self
    {
        if (!is_string($get['search'] ?? null)) {
            return null;
        }
        parse_str($get['search'], $params);
        $search = new self($db, $params);
        return $search->isEmpty() ? null : $search;
    }

    /** @return int[] */
    private function resolveTags(string $list, bool $required): array
    {
        $ids = [];
        // slugs are never all digits (TAGS.md), so numbers are always ids
        $stmt = $this->db->prepare(
            'SELECT tag_id, tag_img_strict FROM tags
             WHERE tag_id = ? OR tag_id = (SELECT MIN(tl_tag) FROM tag_labels WHERE tl_slug = ?)'
        );
        foreach (self::values($list) as $value) {
            $isId = ctype_digit($value);
            $stmt->execute([$isId ? (int)$value : 0, $isId ? null : $value]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            if ($row) {
                $ids[] = (int)$row['tag_id'];
                $this->strict[(int)$row['tag_id']] = (bool)$row['tag_img_strict'];
            } else {
                $this->unknown[] = $value;
                $this->impossible = $this->impossible || $required;
            }
        }
        return array_values(array_unique($ids));
    }

    /** @return array<int, string> */
    private function resolveIdentifiers(string $list, bool $required): array
    {
        $keys = [];
        $values = self::values($list);
        $repo = $values !== [] ? new IdentifierTypeRepository($this->db) : null;
        foreach ($values as $value) {
            $type = $repo->byKey(mb_strtolower($value));
            if ($type !== null && $type->isDisplayable()) {
                $keys[$type->id] = $type->key;
            } else {
                $this->unknown[] = $value;
                $this->impossible = $this->impossible || $required;
            }
        }
        return $keys;
    }

    /** @return string[] */
    private static function values(string $list): array
    {
        $values = array_filter(array_map('trim', explode(',', $list)), fn($v) => $v !== '' && $v !== '0');
        return array_slice(array_unique($values), 0, self::MAX_VALUES);
    }

    /** Only excluding is no search: that would list nearly every place. */
    public function isEmpty(): bool
    {
        return $this->query === '' && $this->typeId === null && $this->tags === []
            && $this->identifiers === [] && !$this->impossible;
    }

    /**
     * The canonical query string. Commas stay readable; empty values and
     * page 1 are left out.
     *
     * @param array<int, string> $slugs by tag id; a tag without one uses its id
     */
    public function queryString(array $slugs, int $page = 1): string
    {
        $list = fn(array $ids): string => implode(',', array_map(fn($id) => rawurlencode($slugs[$id] ?? (string)$id), $ids));
        $params = array_filter([
            'q' => urlencode($this->query),
            'type' => rawurlencode((string)$this->typeName),
            'tag' => $list($this->tags),
            'not' => $list($this->notTags),
            'identifier' => implode(',', array_map('rawurlencode', $this->identifiers)),
            'not-identifier' => implode(',', array_map('rawurlencode', $this->notIdentifiers)),
            'page' => $page > 1 ? (string)$page : '',
        ], fn($value) => $value !== '');
        return implode('&', array_map(fn($key, $value) => "$key=$value", array_keys($params), $params));
    }

    /** All matching published places, best match first (by name without a search term). */
    public function siteIds(): array
    {
        if ($this->isEmpty()) {
            return [];
        }
        $join = '';
        $order = 'pnt_name, pnt_id';
        if ($this->query !== '') {
            $join = 'JOIN (SELECT pnt_id AS hit_id, SUM(score) AS relevance FROM (' . $this->hitsSql() . ') h GROUP BY pnt_id) hits ON hit_id = pnt_id';
            $order = 'relevance DESC, pnt_id';
        }
        return array_map('intval', $this->db->query(
            "SELECT pnt_id FROM points $join WHERE pnt_hide = 0" . $this->filterSql() . " ORDER BY $order"
        )->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Subquery with the ids of all matches, for the map feeds. Callers filter hidden points. */
    public function siteIdsSql(): string
    {
        $hits = $this->query !== '' ? ' AND pnt_id IN (SELECT pnt_id FROM (' . $this->hitsSql() . ') h)' : '';
        return 'SELECT pnt_id FROM points WHERE pnt_hide = 0' . $hits . $this->filterSql();
    }

    private function filterSql(): string
    {
        $sql = $this->impossible ? ' AND 0' : '';
        if ($this->typeId !== null) {
            $sql .= " AND pnt_kind = $this->typeId";
        }
        foreach ($this->tags as $id) {
            $sql .= ' AND pnt_id IN (' . TagSelection::siteIds($id, $this->strict[$id]) . ')';
        }
        foreach ($this->notTags as $id) {
            $sql .= ' AND pnt_id NOT IN (' . TagSelection::siteIds($id, $this->strict[$id]) . ')';
        }
        foreach (array_keys($this->identifiers) as $id) {
            $sql .= " AND pnt_id IN (SELECT pxl_pnt FROM pnt_extid_lnk WHERE pxl_type = $id)";
        }
        foreach (array_keys($this->notIdentifiers) as $id) {
            $sql .= " AND pnt_id NOT IN (SELECT pxl_pnt FROM pnt_extid_lnk WHERE pxl_type = $id)";
        }
        return $sql;
    }

    /**
     * Photos that fit the required tags, by the rules of the tag pages. One
     * matching tag is enough: with several tags they can sit on different
     * photos of the same place.
     */
    public function imageFilterSql(): string
    {
        return $this->tags === [] ? '' : ' AND (' . implode(' OR ', array_map(
            fn($id) => TagSelection::imageFilter($id, $this->strict[$id]), $this->tags)) . ')';
    }

    /** Photo for a place (pnt_id of the outer query): one with a required tag, else the default. */
    public function imagePathSql(): string
    {
        $tags = $this->tags === [] ? '0' : implode(',', $this->tags);
        return "(SELECT i.img_path FROM pnt_img_lnk pl
                 JOIN images i ON i.img_id = pl.pil_img AND i.img_hide = 0 AND i.img_path <> ''
                 LEFT JOIN img_tag_lnk it ON it.itl_img = pl.pil_img AND it.itl_tag IN ($tags)
                 WHERE pl.pil_pnt = pnt_id AND (it.itl_img IS NOT NULL OR pl.pil_dflt = 1)
                 ORDER BY it.itl_img IS NULL, pl.pil_dflt DESC, pl.pil_img LIMIT 1)";
    }

    /** Whether imagePathSql() finds a photo; much faster than evaluating it for every match. */
    public function hasImageSql(): string
    {
        $tagged = $this->tags === [] ? '' : ' OR pil_img IN (SELECT itl_img FROM img_tag_lnk
                 WHERE itl_tag IN (' . implode(',', $this->tags) . '))';
        return "EXISTS (SELECT 1 FROM pnt_img_lnk
                 JOIN images ON img_id = pil_img AND img_hide = 0 AND img_path <> ''
                 WHERE pil_pnt = pnt_id AND (pil_dflt = 1$tagged))";
    }

    /**
     * Boolean operators (+ - * "") stay available, but MariaDB rejects
     * misplaced ones such as "roma+"; those searches run on the bare words.
     */
    private function fulltextQuery(): string
    {
        if ($this->fulltext === null) {
            $this->fulltext = $this->query;
            try {
                $this->db->query('SELECT 1 FROM tag_labels WHERE MATCH(tl_label) AGAINST ('
                    . $this->db->quote($this->query) . ' IN BOOLEAN MODE) LIMIT 1')->fetchAll();
            } catch (\PDOException) {
                $this->fulltext = trim(preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $this->query));
            }
        }
        return $this->fulltext;
    }

    /**
     * Rows of (pnt_id, score) for the search term: a UNION of fulltext
     * searches plus a place-name (toponym) match, so each leg uses its own
     * fulltext index instead of evaluating MATCH over a row product of
     * points x ptexts x psummaries x images. pnt_place has no fulltext
     * index; LIKE with OR'd terms mirrors boolean mode, which treats
     * unmarked terms as optional too.
     */
    private function hitsSql(): string
    {
        $against = 'AGAINST (' . $this->db->quote($this->fulltextQuery()) . ' IN BOOLEAN MODE)';
        $places = [];
        foreach (preg_split('/\s+/u', $this->query, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            if (mb_strlen($term) >= 2) {
                $places[] = 'pnt_place LIKE ' . $this->db->quote('%' . addcslashes($term, '%_\\') . '%');
            }
        }
        $place = $places === [] ? '0' : implode(' OR ', $places);
        return "
            SELECT pnt_id, MATCH(pnt_name, pnt_dflt_short) $against * 4 AS score
            FROM points
            WHERE MATCH(pnt_name, pnt_dflt_short) $against
            UNION ALL
            SELECT psum_pnt_id, MATCH(psum_short, psum_pnt_name) $against * 2
            FROM psummaries
            WHERE MATCH(psum_short, psum_pnt_name) $against
            UNION ALL
            SELECT ptxt_pnt_id, MATCH(ptxt_full) $against
            FROM ptexts
            WHERE MATCH(ptxt_full) $against
            UNION ALL
            SELECT l.pil_pnt, MATCH(d.imgd_title, d.imgd_description) $against
            FROM img_data d
            JOIN pnt_img_lnk l ON l.pil_img = d.imgd_imgid
            WHERE MATCH(d.imgd_title, d.imgd_description) $against
            UNION ALL
            -- tag labels in any language (a label in another language
            -- is the same tag; the pills on the detail page fall back
            -- to it too), weight below the site name (TAGS.md)
            SELECT ptl.ptl_pnt, MATCH(tl.tl_label) $against
            FROM tag_labels tl
            JOIN pnt_tag_lnk ptl ON ptl.ptl_tag = tl.tl_tag
            WHERE MATCH(tl.tl_label) $against
            UNION ALL
            SELECT pnt_id, 3
            FROM points
            WHERE pnt_place <> '' AND ($place)";
    }
}
