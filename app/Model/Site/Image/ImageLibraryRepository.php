<?php

namespace Vici\Model\Site\Image;

use PDO;
use Vici\DB\DBConnector;
use Vici\Model\Site\SiteRepository;

class ImageLibraryRepository
{
    public const PAGE_SIZE = 72;
    public const MAX_DESCRIPTION = 10000;

    public function __construct(private DBConnector $db) {}

    /**
     * Only fetch metadata for the current page. Paths are case-sensitive S3 keys.
     *
     * @param int[] $tags tags a photo must all have itself
     * @param int[] $notTags tags of which it may have none
     * @param string $tagged 'yes' or 'no' for photos with or without any tag, otherwise both
     */
    public function browse(string $folder, string $status, string $search, int $page, bool $recursive,
        array $tags = [], array $notTags = [], string $tagged = ''): array
    {
        // the empty folder is the root
        $prefix = $folder !== '' ? '/' . $folder . '/' : '/';
        $parent = str_contains($folder, '/') ? '/' . dirname($folder) . '/' : '/';
        $params = [$parent];
        $filter = '';
        if ($search !== '') {
            $filter = "AND (INSTR(i.img_path, ?) OR INSTR(d.imgd_title, ?) OR INSTR(d.imgd_creator, ?)
                OR INSTR(d.imgd_description, ?) OR EXISTS (
                    SELECT 1 FROM img_tag_lnk JOIN tag_labels ON tl_tag = itl_tag
                    WHERE itl_img = i.img_id AND INSTR(tl_label, ?)))";
            array_push($params, ...array_fill(0, 5, $search));
        }
        $join = $search !== '' ? 'JOIN img_data d ON d.imgd_imgid = i.img_id' : '';
        $stmt = $this->db->prepare(
            "SELECT i.img_id, i.img_path, l.visible
             FROM images i $join
             LEFT JOIN (SELECT pil_img, MAX(pnt_hide = 0) visible FROM pnt_img_lnk
                        JOIN points ON pnt_id = pil_pnt GROUP BY pil_img) l ON l.pil_img = i.img_id
             WHERE i.img_hide = 0 AND LOCATE(BINARY ?, BINARY i.img_path) = 1
               AND (l.pil_img IS NULL OR l.visible = 1) $filter
             ORDER BY i.img_id"
        );
        $stmt->execute($params);
        // looking these up here is much faster than joining them
        $tagLists = $this->db->query('SELECT itl_img, GROUP_CONCAT(itl_tag) FROM img_tag_lnk GROUP BY itl_img')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $folders = $paths = $siblings = $tagCounts = [];
        $taggedTotals = ['yes'=>0, 'no'=>0];
        $totals = ['unlinked'=>0, 'linked'=>0, 'all'=>0];
        while ([$id, $path, $linked] = $stmt->fetch(PDO::FETCH_NUM)) {
            $state = $linked ? 'linked' : 'unlinked';
            $inFolder = str_starts_with($path, $prefix);
            $relative = substr($path, strlen($prefix));
            $slash = $inFolder ? strpos($relative, '/') : false;
            $selected = $inFolder && ($recursive || $slash === false) && ($status === 'all' || $status === $state);
            $own = isset($tagLists[$id]) ? explode(',', $tagLists[$id]) : [];
            $matches = (!$tags || !array_diff($tags, $own)) && (!$notTags || !array_intersect($notTags, $own));
            // untagged photos are counted regardless of the tag filters,
            // which do not combine with them
            if ($selected && (!$own || $matches)) {
                $taggedTotals[$own ? 'yes' : 'no']++;
            }
            if (!$matches || $tagged === ($own ? 'no' : 'yes')) {
                continue;
            }
            if (!$inFolder) {
                // Only sibling directories, never files directly in the parent.
                $end = strpos($path, '/', strlen($parent));
                if ($end !== false) {
                    $siblings[substr($path, 1, $end - 1)] = true;
                }
                continue;
            }
            if ($slash !== false) {
                $child = substr($relative, 0, $slash);
                $folders[$child] ??= ['unlinked'=>0, 'linked'=>0, 'all'=>0];
                $folders[$child][$state]++;
                $folders[$child]['all']++;
                if (!$recursive) continue;
            }
            $totals[$state]++;
            $totals['all']++;
            if ($selected) {
                $paths[$id] = $relative;
                foreach ($own as $tagId) {
                    $tagCounts[$tagId] = ($tagCounts[$tagId] ?? 0) + 1;
                }
            }
        }
        $compare = static fn($a, $b) => strnatcasecmp($a, $b) ?: strcmp($a, $b);
        uksort($folders, $compare);
        $nextFolder = null;
        foreach ($siblings as $sibling => $_) {
            if ($compare($sibling, $folder) > 0 && ($nextFolder === null || $compare($sibling, $nextFolder) < 0)) {
                $nextFolder = $sibling;
            }
        }
        natcasesort($paths);
        $pages = max(1, (int)ceil(count($paths) / self::PAGE_SIZE));
        $page = min($pages, max(1, $page));
        $ids = array_keys(array_slice($paths, ($page-1)*self::PAGE_SIZE, self::PAGE_SIZE, true));
        $images = $this->details($ids);
        return compact('folders','totals','taggedTotals','tagCounts','images','pages','page','nextFolder');
    }

    private function details(array $ids): array
    {
        if (!$ids) return [];
        $in = implode(',', array_map('intval', $ids));
        $images = [];
        $stmt = $this->db->query(
            "SELECT img_id, img_path, imgd_title, imgd_creator, imgd_description
             FROM images JOIN img_data ON imgd_imgid=img_id
             WHERE img_id IN ($in) AND img_hide=0 ORDER BY FIELD(img_id,$in)"
        );
        foreach ($stmt as $row) {
            $row['url'] = implode('/', array_map('rawurlencode', explode('/', $row['img_path'])));
            $row['file'] = basename($row['img_path']);
            $row['imgd_description'] = trim((string)$row['imgd_description']);
            $row['places'] = [];
            $row['tags'] = [];
            $images[$row['img_id']] = $row;
        }
        foreach ($this->db->query(
            "SELECT pil_img,pnt_id,pnt_name FROM pnt_img_lnk JOIN points ON pil_pnt=pnt_id
             WHERE pil_img IN ($in) AND pnt_hide=0 ORDER BY pnt_id"
        ) as $r) {
            if (isset($images[$r['pil_img']])) {
                $images[$r['pil_img']]['places'][$r['pnt_id']] = $r['pnt_name'];
            }
        }
        foreach ($this->db->query("SELECT itl_img,itl_tag FROM img_tag_lnk WHERE itl_img IN ($in)") as $r) {
            if (isset($images[$r['itl_img']])) {
                $images[$r['itl_img']]['tags'][] = $r['itl_tag'];
            }
        }
        foreach ($images as &$image) {
            $image['links'] = implode(',', array_keys($image['places']));
        }
        return $images;
    }

    private const PLACE = 'pnt_id AS id, pnt_name AS name, pnt_lat AS lat, pnt_lng AS lng,
                           pnt_kind AS kind, pnt_country AS country, pnt_place AS town';

    /** Count only direct references from this folder, not an entire city tree. */
    public function suggestions(string $folder): array
    {
        if (substr_count($folder, '/') < 2) return [];
        $stmt = $this->db->prepare(
            'SELECT '.self::PLACE.", refs FROM points JOIN (
                SELECT pil_pnt, COUNT(*) AS refs FROM pnt_img_lnk JOIN images ON pil_img=img_id
                WHERE img_hide=0 AND BINARY LEFT(img_path, CHAR_LENGTH(img_path)-LOCATE('/', REVERSE(img_path))) = BINARY ?
                GROUP BY pil_pnt
            ) hints ON hints.pil_pnt=pnt_id
            WHERE pnt_hide=0 ORDER BY refs DESC, pnt_id LIMIT 12"
        );
        $stmt->execute(['/'.$folder]);
        return $stmt->fetchAll();
    }

    public function searchPlaces(string $term): array
    {
        if (ctype_digit($term)) {
            $stmt = $this->db->prepare('SELECT '.self::PLACE.' FROM points WHERE pnt_hide=0 AND pnt_id=?');
            $stmt->execute([(int)$term]);
        } else {
            if (mb_strlen($term) < 2) return [];
            $stmt = $this->db->prepare(
                'SELECT '.self::PLACE.' FROM points WHERE pnt_hide=0 AND
                 (INSTR(pnt_name, ?) OR pnt_id IN (SELECT psum_pnt_id FROM psummaries WHERE INSTR(psum_pnt_name, ?)))
                 ORDER BY pnt_name=? DESC, INSTR(pnt_name, ?)=1 DESC, pnt_name, pnt_id LIMIT 25'
            );
            $stmt->execute(array_fill(0, 4, $term));
        }
        return $stmt->fetchAll();
    }

    public function inView(float $west, float $south, float $east, float $north): array
    {
        $stmt = $this->db->prepare(
            'SELECT '.self::PLACE.' FROM points WHERE pnt_hide=0 AND pnt_lat BETWEEN ? AND ?
             AND pnt_lng BETWEEN ? AND ? LIMIT 301'
        );
        $stmt->execute([$south,$north,$west,$east]);
        return $stmt->fetchAll();
    }

    /** Change only the description, unless it is no longer what the editor saw. */
    public function describe(int $image, string $text, string $original): string
    {
        $clean = static fn(?string $value) => trim(str_replace(["\r\n", "\r"], "\n", (string)$value));
        $text = $clean($text);
        $this->db->beginTransaction();
        try {
            $current = $this->db->prepare(
                'SELECT imgd_description FROM img_data JOIN images ON img_id=imgd_imgid
                 WHERE imgd_imgid=? AND img_hide=0 FOR UPDATE'
            );
            $current->execute([$image]);
            $row = $current->fetch(PDO::FETCH_ASSOC);
            if (!$row || $clean($row['imgd_description']) !== $clean($original)) {
                throw new \DomainException('Description changed');
            }
            // imgd_date is the upload date, but updates itself unless set
            $this->db->prepare('UPDATE img_data SET imgd_description=?, imgd_date=imgd_date WHERE imgd_imgid=?')
                ->execute([$text, $image]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $text;
    }

    /** Recheck the visible links the editor saw, under lock, before changing anything. */
    public function link(int $site, array $selection, int $user): int
    {
        $ids = array_map('intval', array_keys($selection));
        $in = implode(',', $ids);
        $this->db->beginTransaction();
        try {
            $point = $this->db->prepare('SELECT pnt_id FROM points WHERE pnt_id=? AND pnt_hide=0 FOR UPDATE');
            $point->execute([$site]);
            if (!$point->fetchColumn()) throw new \DomainException('Place unavailable');
            $visible = $this->db->query(
                "SELECT img_id FROM images WHERE img_id IN ($in) AND img_hide=0 AND img_path<>'' ORDER BY img_id FOR UPDATE"
            )->fetchAll(PDO::FETCH_COLUMN);
            if (count($visible)!==count($ids)) throw new \DomainException('Image unavailable');

            $current = array_fill_keys($ids, []);
            $rows = $this->db->query(
                "SELECT pil_img,pil_pnt,pnt_hide FROM pnt_img_lnk JOIN points ON pnt_id=pil_pnt
                 WHERE pil_img IN ($in) ORDER BY pil_img,pil_pnt FOR UPDATE"
            );
            $hasLinks = [];
            foreach ($rows as $row) {
                $hasLinks[$row['pil_img']] = true;
                if (!$row['pnt_hide']) $current[$row['pil_img']][] = (int)$row['pil_pnt'];
            }
            $add = [];
            foreach ($current as $image=>$places) {
                $hiddenOnly = isset($hasLinks[$image]) && !$places;
                if ($hiddenOnly || implode(',', $places) !== $selection[$image]) {
                    throw new \DomainException('Links changed');
                }
                if (!in_array($site, $places, true)) $add[] = $image;
            }
            if ($add) {
                $default = $this->db->prepare('SELECT pil_img FROM pnt_img_lnk WHERE pil_pnt=? AND pil_dflt=1 FOR UPDATE');
                $default->execute([$site]);
                $needsDefault = !$default->fetchColumn();
                $insert = $this->db->prepare('INSERT INTO pnt_img_lnk (pil_pnt,pil_img,pil_dflt) VALUES (?,?,?)');
                foreach ($add as $image) {
                    $insert->execute([$site,$image,(int)$needsDefault]);
                    $needsDefault = false;
                }
                (new SiteRepository($this->db))->touchEditStamp($site,$user);
            }
            $this->db->commit();
            return count($add);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Remove only these links. A removed default photo is succeeded by another visible photo. */
    public function unlink(int $site, array $images, int $user): int
    {
        $in = implode(',', array_map('intval', $images));
        $this->db->beginTransaction();
        try {
            $point = $this->db->prepare('SELECT pnt_id FROM points WHERE pnt_id=? AND pnt_hide=0 FOR UPDATE');
            $point->execute([$site]);
            if (!$point->fetchColumn()) throw new \DomainException('Place unavailable');
            $links = $this->db->prepare(
                "SELECT pil_img,pil_dflt FROM pnt_img_lnk JOIN images ON img_id=pil_img
                 WHERE pil_pnt=? AND pil_img IN ($in) AND img_hide=0 FOR UPDATE"
            );
            $links->execute([$site]);
            $remove = $links->fetchAll(PDO::FETCH_KEY_PAIR);
            if ($remove) {
                $this->db->prepare(
                    'DELETE FROM pnt_img_lnk WHERE pil_pnt=? AND pil_img IN ('.implode(',', array_keys($remove)).')'
                )->execute([$site]);
                if (array_filter($remove)) {
                    $next = $this->db->prepare(
                        "SELECT pil_img FROM pnt_img_lnk JOIN images ON img_id=pil_img
                         WHERE pil_pnt=? AND img_hide=0 AND img_path<>'' ORDER BY pil_dflt DESC, pil_img LIMIT 1 FOR UPDATE"
                    );
                    $next->execute([$site]);
                    if ($image = $next->fetchColumn()) {
                        $this->db->prepare('UPDATE pnt_img_lnk SET pil_dflt=1 WHERE pil_pnt=? AND pil_img=?')
                            ->execute([$site,$image]);
                    }
                }
                (new SiteRepository($this->db))->touchEditStamp($site,$user);
            }
            $this->db->commit();
            return count($remove);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
