<?php

namespace Vici\Model\Site;

use PDO;
use Vici\DB\DBConnector;
use Vici\Model\Site\Image\ImageCollection;
use Vici\Model\Site\Image\ImageRepository;
use Vici\Model\Site\Identifier\IdentifierCollection;
use Vici\Model\Site\Identifier\IdentifierRepository;
use Vici\Model\Site\Line\LineCollection;
use Vici\Model\Site\Line\LineRepository;
use Vici\Model\Site\SiteCollection;
use Vici\Model\User\UserRepository;
use Vici\Model\License\LicenseRepository;
use Vici\Model\Site\SiteTypeRepository;
use Vici\Model\Site\Locale\LocaleCollection;
use Vici\Model\Site\Locale\LocaleRepository;

class SiteRepository
{
    private const BASE_COLUMNS = "
        p.pnt_id, 
        p.pnt_name, 
        p.pnt_dflt_short, 
        p.pnt_kind, 
        p.pnt_lat, 
        p.pnt_lng,
        p.pnt_country,
        p.pnt_place,
        p.pnt_visible AS isVisible, 
        p.pnt_hide AS isPublished, 
        m.pmeta_loc_accuracy AS locationAccuracy, 
        m.pmeta_startyr AS startYear, 
        m.pmeta_endyr AS endYear, 
        m.pmeta_startyr_str AS startQualifier, 
        m.pmeta_endyr_str AS endQualifier,
        m.pmeta_creator AS creator,
        m.pmeta_editor AS updater,
        m.pmeta_create_date AS createDate,
        m.pmeta_edit_date AS updateDate
    ";

    private static function getBaseSelect(): string {
        return "SELECT DISTINCT " . self::BASE_COLUMNS . 
            " FROM points p LEFT JOIN pmetadata m ON p.pnt_id = m.pmeta_pnt_id ";
    }

    private DBConnector $db;
    private SiteTypeRepository $typeRepo;
    private LocaleRepository $localeRepo;
    private UserRepository $userRepo;
    private LicenseRepository $licenseRepo;
    private IdentifierRepository $identifierRepo;
    private LineRepository $lineRepo;
    private ?ImageRepository $imageRepo = null;

    public function __construct(DBConnector $db)
    {
        $this->db = $db;
        $this->typeRepo = new SiteTypeRepository($this->db);
        $this->localeRepo = new LocaleRepository($this->db);
        $this->userRepo = new UserRepository($this->db);
        $this->licenseRepo = new LicenseRepository($this->db);
        $this->identifierRepo = new IdentifierRepository($this->db);
        $this->lineRepo = new LineRepository($this->db);
        /* imageRepo is not set at this point to prevent circular dependency with SiteRepository */
    }

    public function findById(int $id): ?Site
    {
        $stmt = $this->db->prepare(
            self::getBaseSelect() . " WHERE p.pnt_id = :id"
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $site = new Site();
        $site->id = $id;
        $site->defaultTitle = $row['pnt_name'];
        $site->defaultSummary = $row['pnt_dflt_short'];
        return $this->mapRowToSite($row, $id);
    }

    public function findNearbySites(float $lat, float $lng, ?int $excludeId = null, int $number = 5): SiteCollection
    {
        $number = (int) $number;
        $latDelta = 25 / 111.0;
        $lngDelta = min(25 / (111.0 * max(cos(deg2rad($lat)), 0.1)), 180.0);
        $excludeSql = $excludeId !== null ? 'AND pnt_id != ?' : '';
        // the GREATEST/LEAST clamp keeps acos() from returning NULL for
        // near-identical points, where fp error can push the argument just
        // over 1 — an unclamped acos silently drops the closest sites entirely
        $query = self::getBaseSelect() . "
            WHERE pnt_hide = 0
            $excludeSql
            AND pnt_lat BETWEEN ? AND ? AND pnt_lng BETWEEN ? AND ?
            AND 6371*acos(GREATEST(-1,LEAST(1,cos(radians(?))*cos(radians(pnt_lat))*cos(radians(pnt_lng)-radians(?))+sin(radians(?))*sin(radians(pnt_lat))))) < ?
            ORDER BY acos(GREATEST(-1,LEAST(1,cos(radians(?))*cos(radians(pnt_lat))*cos(radians(pnt_lng)-radians(?))+sin(radians(?))*sin(radians(pnt_lat)))))
            LIMIT $number";
        $stmt = $this->db->prepare($query);
        $params = $excludeId !== null ? [$excludeId] : [];
        $stmt->execute(array_merge($params, [
            $lat - $latDelta, $lat + $latDelta, $lng - $lngDelta, $lng + $lngDelta,
            $lat, $lng, $lat, 25, $lat, $lng, $lat
        ]));
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $sites = [];
        foreach ($result as $row) {
            $site = $this->mapRowToSite($row, $row['pnt_id']);
            $site->distance = round(self::distanceKm($lat, $lng,
                (float)$row['pnt_lat'], (float)$row['pnt_lng']) * 2) / 2;
            $sites[] = $site;
        }
        return new SiteCollection($sites);
    }

    private static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r1 = deg2rad($lat1);
        $r2 = deg2rad($lat2);
        return 6371 * acos(max(-1.0, min(1.0,
            cos($r1) * cos($r2) * cos(deg2rad($lng2 - $lng1)) + sin($r1) * sin($r2))));
    }

    public function findRelevantMuseums(float $lat, float $lng): SiteCollection
    {
        $latDelta = 25 / 111.0;
        $lngDelta = min(25 / (111.0 * max(cos(deg2rad($lat)), 0.1)), 180.0);
        $stmt = $this->db->prepare(
            self::getBaseSelect() . "
            JOIN pnt_img_lnk l ON l.pil_pnt = p.pnt_id
            WHERE p.pnt_kind = 8 AND l.pil_img IN (
                SELECT pil_img  
                FROM points
                JOIN pmetadata ON pnt_id = pmeta_pnt_id
                JOIN pnt_img_lnk ON pil_pnt=pnt_id
                WHERE 
                    pnt_hide=0 AND 
                    pnt_kind != 8 AND 
                    pnt_lat BETWEEN ? AND ? AND pnt_lng BETWEEN ? AND ? AND
                    6371*acos(GREATEST(-1,LEAST(1,cos(radians(?))*cos(radians(pnt_lat))*cos(radians(pnt_lng)-radians(?))+sin(radians(?))*sin(radians(pnt_lat))))) < ?
            ) 
            ORDER BY acos(GREATEST(-1,LEAST(1,cos(radians(?))*cos(radians(pnt_lat))*cos(radians(pnt_lng)-radians(?))+sin(radians(?))*sin(radians(pnt_lat)))))"
        );
        $stmt->execute([
            $lat - $latDelta, $lat + $latDelta, $lng - $lngDelta, $lng + $lngDelta,
            $lat, $lng, $lat, 25, $lat, $lng, $lat
        ]);
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $sites = [];
        foreach ($result as $row) {
            $sites[] = $this->mapRowToSite($row, $row['pnt_id']);
        }
        return new SiteCollection($sites);
    }

    public function findByImage(int $imageId, bool $isPublished = true): SiteCollection
    {
        $publishedSql = $isPublished ? 'AND p.pnt_hide = 0' : '';
        $stmt = $this->db->prepare(
            self::getBaseSelect() . " 
            WHERE p.pnt_id IN (SELECT pil_pnt FROM pnt_img_lnk WHERE pil_img = :imageId)
            $publishedSql"
        );
        $stmt->execute(['imageId' => $imageId]);
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $sites = [];
        foreach ($result as $row) {
            $sites[] = $this->mapRowToSite($row, $row['pnt_id']);
        }
        return new SiteCollection($sites);
    }

    /** Published sites carrying a tag, for the automatic /tag/{id} list. */
    public function findByTag(int $tagId): SiteCollection
    {
        $stmt = $this->db->prepare(
            self::getBaseSelect() . "
            JOIN pnt_tag_lnk l ON l.ptl_pnt = p.pnt_id
            WHERE l.ptl_tag = :tag AND p.pnt_hide = 0
            ORDER BY p.pnt_name, p.pnt_id LIMIT " . SiteCollection::LIST_FETCH
        );
        $stmt->execute(['tag' => $tagId]);
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $sites = [];
        foreach ($result as $row) {
            $sites[] = $this->mapRowToSite($row, $row['pnt_id']);
        }
        return new SiteCollection($sites);
    }

    /**
     * Published sites carrying an identifier of the given type, for the
     * /identifier/{key} collection page. A site can hold several values
     * under one type, hence the IN-subquery rather than a join (which
     * would emit the site once per value).
     */
    public function findByIdentifierType(int $typeId): SiteCollection
    {
        $stmt = $this->db->prepare(
            self::getBaseSelect() . "
            WHERE p.pnt_hide = 0
              AND p.pnt_id IN (SELECT pxl_pnt FROM pnt_extid_lnk WHERE pxl_type = :type)
            ORDER BY p.pnt_name, p.pnt_id LIMIT " . SiteCollection::LIST_FETCH
        );
        $stmt->execute(['type' => $typeId]);
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $sites = [];
        foreach ($result as $row) {
            $sites[] = $this->mapRowToSite($row, $row['pnt_id']);
        }
        return new SiteCollection($sites);
    }

    /**
     * Optional tag filters for the tagging workflow: $onlyTag limits to
     * places carrying that tag, $skipTag excludes places carrying it
     * (/search?q=…&tag={id}&skiptag={id}).
     */
    public function search(string $query, ?int $onlyTag = null, ?int $skipTag = null): SiteCollection
    {
        // UNION of fulltext searches plus a place-name (toponym) match:
        // each leg uses its own fulltext index instead of evaluating
        // MATCH over a row product of points x ptexts x psummaries x images.
        // pnt_place has no fulltext index; LIKE with OR'd terms mirrors
        // boolean mode, which treats unmarked terms as optional too.
        $terms = array_values(array_filter(
            preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY),
            fn($t) => mb_strlen($t) >= 2
        ));
        $placeClause = '0';
        $placeParams = [];
        if ($terms) {
            $placeClause = implode(' OR ', array_fill(0, count($terms), "pnt_place LIKE ? ESCAPE '\\\\'"));
            foreach ($terms as $t) {
                $placeParams[] = '%' . addcslashes($t, '%_\\') . '%';
            }
        }
        $sql = "
            SELECT 
                " . self::BASE_COLUMNS . ",
                rs.relevance_score
            FROM points p
            LEFT JOIN pmetadata m ON p.pnt_id = m.pmeta_pnt_id
            INNER JOIN (
                SELECT pnt_id, SUM(score) AS relevance_score FROM (
                    SELECT pnt_id, MATCH(pnt_name, pnt_dflt_short) AGAINST (? IN BOOLEAN MODE) * 4 AS score
                    FROM points
                    WHERE pnt_hide = 0 AND MATCH(pnt_name, pnt_dflt_short) AGAINST (? IN BOOLEAN MODE)
                    UNION ALL
                    SELECT psum_pnt_id, MATCH(psum_short, psum_pnt_name) AGAINST (? IN BOOLEAN MODE) * 2
                    FROM psummaries
                    WHERE MATCH(psum_short, psum_pnt_name) AGAINST (? IN BOOLEAN MODE)
                    UNION ALL
                    SELECT ptxt_pnt_id, MATCH(ptxt_full) AGAINST (? IN BOOLEAN MODE)
                    FROM ptexts
                    WHERE MATCH(ptxt_full) AGAINST (? IN BOOLEAN MODE)
                    UNION ALL
                    SELECT l.pil_pnt, MATCH(d.imgd_title, d.imgd_description) AGAINST (? IN BOOLEAN MODE)
                    FROM img_data d
                    JOIN pnt_img_lnk l ON l.pil_img = d.imgd_imgid
                    WHERE MATCH(d.imgd_title, d.imgd_description) AGAINST (? IN BOOLEAN MODE)
                    UNION ALL
                    -- tag labels in any language (a label in another language
                    -- is the same tag; the pills on the detail page fall back
                    -- to it too), weight below the site name (TAGS.md)
                    SELECT ptl.ptl_pnt, MATCH(tl.tl_label) AGAINST (? IN BOOLEAN MODE)
                    FROM tag_labels tl
                    JOIN pnt_tag_lnk ptl ON ptl.ptl_tag = tl.tl_tag
                    WHERE MATCH(tl.tl_label) AGAINST (? IN BOOLEAN MODE)
                    UNION ALL
                    SELECT pnt_id, 3
                    FROM points
                    WHERE pnt_hide = 0 AND pnt_place <> '' AND ({$placeClause})
                ) s
                GROUP BY pnt_id
            ) rs ON p.pnt_id = rs.pnt_id
            WHERE pnt_hide = 0
            " . ($onlyTag !== null
                ? "AND p.pnt_id IN (SELECT ptl_pnt FROM pnt_tag_lnk WHERE ptl_tag = ?)"
                : "") . "
            " . ($skipTag !== null
                ? "AND p.pnt_id NOT IN (SELECT ptl_pnt FROM pnt_tag_lnk WHERE ptl_tag = ?)"
                : "") . "
            ORDER BY rs.relevance_score DESC, p.pnt_id
            LIMIT " . SiteCollection::LIST_FETCH;
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$query, $query, $query, $query, $query, $query, $query, $query, $query, $query, ...$placeParams, ...($onlyTag !== null ? [$onlyTag] : []), ...($skipTag !== null ? [$skipTag] : [])]);
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $sites = [];
        foreach ($result as $row) {
            $sites[] = $this->mapRowToSite($row, $row['pnt_id']);
        }
        return new SiteCollection($sites);
    }

    public function findRecentlyAdded(int $limit = 25): SiteCollection
    {
        $stmt = $this->db->prepare(
            self::getBaseSelect() . "
            WHERE pnt_hide=0
            ORDER BY m.pmeta_create_date DESC
            LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $sites = [];
        foreach ($result as $row) {
            $sites[] = $this->mapRowToSite($row, $row['pnt_id']);
        }
        return new SiteCollection($sites);
    }

    public function findRecentlyChanged(int $limit = 25): SiteCollection
    {
        $stmt = $this->db->prepare(
            self::getBaseSelect() . "
            WHERE pnt_hide=0 AND m.pmeta_edit_date > m.pmeta_create_date
            ORDER BY m.pmeta_edit_date DESC
            LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $sites = [];
        foreach ($result as $row) {
            $sites[] = $this->mapRowToSite($row, $row['pnt_id']);
        }
        return new SiteCollection($sites);
    }



    private function isTagImgStrict(int $tagId): bool
    {
        $stmt = $this->db->prepare("SELECT tag_img_strict FROM tags WHERE tag_id = :id");
        $stmt->execute(['id' => $tagId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Highlights for a tag page, server-side rendered into the sidebar so
     * the column is not empty for crawlers and no-JS visitors. Mirrors the
     * tag-filtered selection of API\Highlights: non-hidden points carrying
     * the tag that are promoted or have a default image.
     */
    public function getTagHighlights(int $tagId, string $lang, int $limit = 6): array
    {
        // strict tags show only images carrying the tag; a site's highlight
        // image is then its tagged default image, else any tagged image
        $strict = $this->isTagImgStrict($tagId);
        $imgSubquery = $strict
            ? "(SELECT i.img_path FROM pnt_img_lnk pl
                 JOIN images i ON i.img_id = pl.pil_img AND i.img_hide = 0 AND i.img_path <> ''
                 WHERE pl.pil_pnt = pnt_id
                   AND pl.pil_img IN (SELECT itl_img FROM img_tag_lnk WHERE itl_tag = :tagi)
                 ORDER BY pl.pil_dflt DESC, pl.pil_img LIMIT 1) AS img_path"
            : "(SELECT i.img_path FROM pnt_img_lnk pl
                 JOIN images i ON i.img_id = pl.pil_img AND i.img_hide = 0 AND i.img_path <> ''
                 WHERE pl.pil_pnt = pnt_id AND pl.pil_dflt = 1
                 ORDER BY pl.pil_img LIMIT 1) AS img_path";
        $stmt = $this->db->prepare(
            "SELECT pnt_id, pnt_name, pnt_kind, pnt_dflt_short, psum_pnt_name, psum_short,
                    $imgSubquery
             FROM points
             LEFT JOIN psummaries ON pnt_id = psum_pnt_id AND psum_lang = :lang
             WHERE pnt_hide = 0
               AND pnt_id IN (SELECT ptl_pnt FROM pnt_tag_lnk WHERE ptl_tag = :tag)
               AND ((pnt_promote = 1) OR EXISTS (
                     SELECT 1 FROM pnt_img_lnk pchk
                     WHERE pchk.pil_pnt = pnt_id AND pchk.pil_dflt = 1))
             ORDER BY pnt_promote DESC, pnt_id
             LIMIT :limit"
        );
        $stmt->bindValue('lang', $lang);
        $stmt->bindValue('tag', $tagId, PDO::PARAM_INT);
        if ($strict) {
            $stmt->bindValue('tagi', $tagId, PDO::PARAM_INT);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $highlights = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $highlights[] = [
                'id' => (int)$row['pnt_id'],
                'title' => $row['psum_pnt_name'] !== null && $row['psum_pnt_name'] !== ''
                    ? $row['psum_pnt_name'] : $row['pnt_name'],
                'summary' => $row['psum_short'] !== null && $row['psum_short'] !== ''
                    ? $row['psum_short'] : $row['pnt_dflt_short'],
                'kind' => (int)$row['pnt_kind'],
                'img' => $row['img_path'],
            ];
        }
        return $highlights;
    }

    /**
     * Highlights for an /identifier/{key} page, server-side rendered like
     * getTagHighlights: non-hidden points carrying the identifier type
     * that are promoted or have a default image. Identifiers have no
     * strict-images variant.
     */
    public function getIdentifierHighlights(int $typeId, string $lang, int $limit = 6): array
    {
        $stmt = $this->db->prepare(
            "SELECT pnt_id, pnt_name, pnt_kind, pnt_dflt_short, psum_pnt_name, psum_short,
                    (SELECT i.img_path FROM pnt_img_lnk pl
                     JOIN images i ON i.img_id = pl.pil_img AND i.img_hide = 0 AND i.img_path <> ''
                     WHERE pl.pil_pnt = pnt_id AND pl.pil_dflt = 1
                     ORDER BY pl.pil_img LIMIT 1) AS img_path
             FROM points
             LEFT JOIN psummaries ON pnt_id = psum_pnt_id AND psum_lang = :lang
             WHERE pnt_hide = 0
               AND pnt_id IN (SELECT pxl_pnt FROM pnt_extid_lnk WHERE pxl_type = :type)
               AND ((pnt_promote = 1) OR EXISTS (
                     SELECT 1 FROM pnt_img_lnk pchk
                     WHERE pchk.pil_pnt = pnt_id AND pchk.pil_dflt = 1))
             ORDER BY pnt_promote DESC, pnt_id
             LIMIT :limit"
        );
        $stmt->bindValue('lang', $lang);
        $stmt->bindValue('type', $typeId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $highlights = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $highlights[] = [
                'id' => (int)$row['pnt_id'],
                'title' => $row['psum_pnt_name'] !== null && $row['psum_pnt_name'] !== ''
                    ? $row['psum_pnt_name'] : $row['pnt_name'],
                'summary' => $row['psum_short'] !== null && $row['psum_short'] !== ''
                    ? $row['psum_short'] : $row['pnt_dflt_short'],
                'kind' => (int)$row['pnt_kind'],
                'img' => $row['img_path'],
            ];
        }
        return $highlights;
    }

    /** Has this user created at least one non-hidden point? Gates profile creation. */
    public function hasVisibleCreation(int $userId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM points p JOIN pmetadata m ON p.pnt_id = m.pmeta_pnt_id
             WHERE pnt_hide = 0 AND m.pmeta_creator = :uid LIMIT 1"
        );
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public function findByCreator(int $userId, int $limit = 10): SiteCollection
    {
        $stmt = $this->db->prepare(
            self::getBaseSelect() . "
            WHERE pnt_hide=0 AND m.pmeta_creator = :uid
            ORDER BY m.pmeta_create_date DESC
            LIMIT :limit"
        );
        $stmt->bindValue('uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $sites = [];
        foreach ($result as $row) {
            $sites[] = $this->mapRowToSite($row, $row['pnt_id']);
        }
        return new SiteCollection($sites);
    }

    private function mapRowToSite(array $row, int $id): Site
    {
        $site = new Site();
        $site->id = $id;
        $site->defaultTitle = $row['pnt_name'];
        $site->defaultSummary = $row['pnt_dflt_short'];
        $site->isVisible = (bool)$row['isVisible'];
        $site->isPublished = !(bool)$row['isPublished'];  // column is pnt_hide

        $site->type = $this->typeRepo->getById((int)$row['pnt_kind']);

        $site->representativeLocation = new Point();
        $site->representativeLocation->latitude = (float)$row['pnt_lat'];
        $site->representativeLocation->longitude = (float)$row['pnt_lng'];
        $site->representativeLocation->qualifier = $row['locationAccuracy'] ?? '';  # 'fixes' some rare ? data errors

        $site->period = new Period();
        $site->period->startYear = $row['startYear'];
        $site->period->endYear = $row['endYear'];
        $site->period->startQualifier = $row['startQualifier'];
        $site->period->endQualifier = $row['endQualifier'];

        $locales = $this->localeRepo->getBySiteId($id);
        $site->locales = new LocaleCollection($locales, $site->defaultTitle, $site->defaultSummary);

        $site->toponym = new Toponym($row['pnt_country'] ?? '', $row['pnt_place'] ?? '');

        $identifierRepo = $this->identifierRepo;
        $lineRepo = $this->lineRepo;
        $userRepo = $this->userRepo;
        $licenseRepo = $this->licenseRepo;
        $imageRepo = $this->getImageRepo();

        $site->images = new ImageCollection();
        $site->images->setLazyLoader(function(ImageCollection $collection) use ($site, $imageRepo) {
            $images = $imageRepo->findBySite($site->id);
            $collection->addLoadedItems(iterator_to_array($images));
        });

        $site->identifiers = new IdentifierCollection();
        $site->identifiers->setLazyLoader(function(IdentifierCollection $collection) use ($site, $identifierRepo) {
            $identifiers = $identifierRepo->findBySite($site->id);
            $collection->addLoadedItems(iterator_to_array($identifiers));
        });

        $site->lines = new LineCollection();
        $site->lines->setLazyLoader(function(LineCollection $collection) use ($site, $lineRepo, $userRepo, $licenseRepo) {
            $lines = $lineRepo->getLinesForSite($site->id);
            $collection->addLoadedItems(iterator_to_array($lines));

            if (count($lines) > 0) {
                $uploader = null;
                $license = null;
                foreach ($lines as $line) {
                    if ($line->uploaderId !== null) {
                        $uploader = $userRepo->findById($line->uploaderId);
                        $license = $licenseRepo->findById($line->licenseId);
                        break;
                    }
                }
                $collection->uploader = $uploader;
                $collection->license = $license;
            }
        });

        $site->creator = $row['creator'] !== null ? $userRepo->findById((int)$row['creator']) : null;
        $site->updater = $row['updater'] !== null ? $userRepo->findById((int)$row['updater']) : null;
        $site->createDate = $row['createDate'];
        $site->updateDate = $row['updateDate'];
        return $site;
    }

    private function getImageRepo(): ImageRepository
    {
        if ($this->imageRepo === null) {
            $this->imageRepo = new ImageRepository($this->db);
        }
        return $this->imageRepo;
    }

    /**
     * Persist a site edit in one transaction over points, pmetadata,
     * psummaries and ptexts (same write model as the legacy editor).
     * Rows are only updated when values actually changed; editor and
     * edit_date fields are only bumped on a real change.
     *
     * @return int the site id
     */
    public function save(\Vici\Model\Site\Edit\SiteFormData $data, int $userId, string $lang): int
    {
        $this->db->beginTransaction();
        try {
            $this->savePoint($data);
            $id = (int)$data->id;
            $changed = $this->saveMetadata($id, $data, $userId);
            $changed = $this->saveExtIds($id, $data) || $changed;
            $changed = $this->saveSummary($id, $data, $lang) || $changed;
            $changed = $this->saveText($id, $data, $userId, $lang) || $changed;
            if ($changed && $data->id !== null) {
                $this->touchEditStamp($id, $userId);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $id;
    }

    /* pass the site's current published state; toggles pnt_hide */
    public function setHidden(int $siteId, bool $currentlyPublished, ?int $userId = null): void
    {
        if ($userId === null) {
            $this->db->prepare("UPDATE points SET pnt_hide = :hide WHERE pnt_id = :id")
                ->execute(['hide' => $currentlyPublished ? 1 : 0, 'id' => $siteId]);
            return;
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare("UPDATE points SET pnt_hide = :hide WHERE pnt_id = :id")
                ->execute(['hide' => $currentlyPublished ? 1 : 0, 'id' => $siteId]);
            $this->db->prepare("UPDATE pmetadata SET pmeta_editor = :editor, pmeta_edit_date = NOW() WHERE pmeta_pnt_id = :id")
                ->execute(['editor' => $userId, 'id' => $siteId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Bump pmeta_editor/edit_date so the site shows up in 'recently changed'.
     * Called when any part of the site data changed, and after uploads.
     */
    public function touchEditStamp(int $siteId, int $userId): void
    {
        $this->db->prepare("UPDATE pmetadata SET pmeta_editor = :editor, pmeta_edit_date = NOW() WHERE pmeta_pnt_id = :id")
            ->execute(['editor' => $userId, 'id' => $siteId]);
    }

    /**
     * Save only the text of one language version (title, summary and full
     * text), leaving point and metadata untouched. Used by the lightweight
     * per-language editor. Rows are only updated on a real change; the
     * site's edit stamp is bumped accordingly.
     *
     * @return bool whether anything changed
     */
    public function saveLocaleText(int $siteId, string $lang, string $title, string $summary, string $description, int $userId): bool
    {
        $this->db->beginTransaction();
        try {
            $summaryChanged = $this->saveLocaleSummary($siteId, $lang, $title, $summary);
            $textChanged = $this->saveLocaleFullText($siteId, $lang, $description, $userId);
            $changed = $summaryChanged || $textChanged;
            if ($changed) {
                $this->touchEditStamp($siteId, $userId);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $changed;
    }

    private function saveLocaleSummary(int $siteId, string $lang, string $title, string $summary): bool
    {
        $values = [
            'psum_pnt_name' => $title,
            'psum_short' => $summary,
        ];
        $where = 'psum_pnt_id = :pnt_id AND psum_lang = :lang';
        $params = ['pnt_id' => $siteId, 'lang' => $lang];

        if ($this->rowExists('psummaries', $where, $params)) {
            if ($title === '' && $summary === '') {
                $this->db->prepare("DELETE FROM psummaries WHERE $where")->execute($params);
                return true;
            }
            return $this->updateIfChanged('psummaries', $values, $where, $params);
        }
        if ($title === '' && $summary === '') {
            return false;
        }
        $this->db->prepare(
            "INSERT INTO psummaries (psum_pnt_id, psum_lang, psum_pnt_name, psum_short)
             VALUES (:pnt_id, :lang, :psum_pnt_name, :psum_short)"
        )->execute($params + $values);
        return true;
    }

    private function saveLocaleFullText(int $siteId, string $lang, string $description, int $userId): bool
    {
        $values = ['ptxt_full' => $description];
        $where = 'ptxt_pnt_id = :pnt_id AND ptxt_lang = :lang';
        $params = ['pnt_id' => $siteId, 'lang' => $lang];

        if ($this->rowExists('ptexts', $where, $params)) {
            if ($description === '') {
                $this->db->prepare("DELETE FROM ptexts WHERE $where")->execute($params);
                return true;
            }
            $changed = $this->updateIfChanged('ptexts', $values, $where, $params);
            if ($changed) {
                $this->db->prepare("UPDATE ptexts SET ptxt_editor = :editor, ptxt_edit_date = NOW() WHERE $where")
                    ->execute(['editor' => $userId] + $params);
            }
            return $changed;
        }
        if ($description === '') {
            return false;
        }
        $this->db->prepare(
            "INSERT INTO ptexts (ptxt_pnt_id, ptxt_lang, ptxt_full, ptxt_editor, ptxt_edit_date)
             VALUES (:pnt_id, :lang, :ptxt_full, :editor, NOW())"
        )->execute($params + $values + ['editor' => $userId]);
        return true;
    }

    private function savePoint(\Vici\Model\Site\Edit\SiteFormData $data): bool
    {
        $geocoder = new \Vici\Service\ReverseGeocoder((float)$data->lat, (float)$data->lng);
        $values = [
            'pnt_name' => $data->title,
            'pnt_kind' => $data->kind,
            'pnt_visible' => $data->isVisible,
            'pnt_lat' => $data->lat,
            'pnt_lng' => $data->lng,
            'pnt_dflt_short' => $data->summary,
            'pnt_country' => $geocoder->getCountryCode() ?: null,
            'pnt_place' => $geocoder->getNearbyPlace() ?: null,
        ];

        if ($data->id === null) {
            $stmt = $this->db->prepare(
                "INSERT INTO points (pnt_name, pnt_kind, pnt_visible, pnt_lat, pnt_lng, pnt_dflt_short, pnt_country, pnt_place)
                 VALUES (:pnt_name, :pnt_kind, :pnt_visible, :pnt_lat, :pnt_lng, :pnt_dflt_short, :pnt_country, :pnt_place)"
            );
            $stmt->execute($values);
            $data->id = (int)$this->db->lastInsertId();
            return true;
        }

        return $this->updateIfChanged('points', $values, 'pnt_id = :id', ['id' => $data->id]);
    }

    private function saveMetadata(int $siteId, \Vici\Model\Site\Edit\SiteFormData $data, int $userId): bool
    {
        // the pmeta_extids/pmeta_<type> columns were dropped by
        // bin/cleanup_extids.php — identifiers live in pnt_extid_lnk
        // (see saveExtIds; IDENTIFIERS.md §3)
        $values = [
            'pmeta_loc_accuracy' => $data->locationAccuracy,
            'pmeta_startyr' => $data->startYear,
            'pmeta_endyr' => $data->endYear,
            'pmeta_startyr_str' => $data->startYearStr,
            'pmeta_endyr_str' => $data->endYearStr,
        ];

        $stmt = $this->db->prepare("SELECT pmeta_id, pmeta_creator FROM pmetadata WHERE pmeta_pnt_id = :id LIMIT 1");
        $stmt->execute(['id' => $siteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $values['pmeta_pnt_id'] = $siteId;
            $values['pmeta_creator'] = $userId;
            $values['pmeta_editor'] = $userId;
            $values['pmeta_create_date'] = date('Y-m-d H:i:s');
            $values['pmeta_edit_date'] = date('Y-m-d H:i:s');
            $cols = implode(', ', array_keys($values));
            $placeholders = ':' . implode(', :', array_keys($values));
            $this->db->prepare("INSERT INTO pmetadata ($cols) VALUES ($placeholders)")->execute($values);
            return true;
        }

        return $this->updateIfChanged('pmetadata', $values, 'pmeta_id = :id', ['id' => $row['pmeta_id']]);
    }

    /**
     * Replace the site's identifier set in pnt_extid_lnk (delete-all +
     * insert, see IDENTIFIERS.md §2.3). Compares current vs posted first so
     * an unchanged set leaves the row — and the edit stamp — untouched.
     */
    private function saveExtIds(int $siteId, \Vici\Model\Site\Edit\SiteFormData $data): bool
    {
        $typeRepo = new \Vici\Identifiers\IdentifierTypeRepository($this->db);

        $stmt = $this->db->prepare(
            "SELECT t.ext_key, l.pxl_value FROM pnt_extid_lnk l
             JOIN extid_types t ON t.ext_id = l.pxl_type
             WHERE l.pxl_pnt = :id ORDER BY t.ext_key, l.pxl_value"
        );
        $stmt->execute(['id' => $siteId]);
        $current = array_map(
            fn($r) => $r['ext_key'] . ' ' . mb_strtolower($r['pxl_value']),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
        $wanted = array_map(
            fn($r) => $r['key'] . ' ' . mb_strtolower($r['id']),
            $data->extIdRows
        );
        sort($current);
        sort($wanted);
        if ($current === $wanted) {
            return false;
        }

        // resolve every posted key to its type before deleting, so a type
        // deleted mid-request aborts the write (rollback) instead of
        // silently dropping identifiers
        $resolved = [];
        foreach ($data->extIdRows as $row) {
            $type = $typeRepo->byKey($row['key']);
            if ($type === null) {
                throw new \RuntimeException('Unknown identifier type: ' . $row['key']);
            }
            $resolved[] = [$type->id, $row['id']];
        }

        $this->db->prepare("DELETE FROM pnt_extid_lnk WHERE pxl_pnt = :id")
            ->execute(['id' => $siteId]);
        $ins = $this->db->prepare(
            "INSERT IGNORE INTO pnt_extid_lnk (pxl_pnt, pxl_type, pxl_value)
             VALUES (:pnt, :type, :value)"
        );
        foreach ($resolved as [$typeId, $value]) {
            $ins->execute([
                'pnt' => $siteId,
                'type' => $typeId,
                'value' => $value,
            ]);
        }
        return true;
    }

    private function saveSummary(int $siteId, \Vici\Model\Site\Edit\SiteFormData $data, string $lang): bool
    {
        $values = [
            'psum_pnt_name' => $data->title,
            'psum_short' => $data->summary,
        ];
        $where = 'psum_pnt_id = :pnt_id AND psum_lang = :lang';
        $params = ['pnt_id' => $siteId, 'lang' => $lang];

        if ($this->rowExists('psummaries', $where, $params)) {
            return $this->updateIfChanged('psummaries', $values, $where, $params);
        }
        $this->db->prepare(
            "INSERT INTO psummaries (psum_pnt_id, psum_lang, psum_pnt_name, psum_short)
             VALUES (:pnt_id, :lang, :psum_pnt_name, :psum_short)"
        )->execute($params + $values);
        return true;
    }

    private function saveText(int $siteId, \Vici\Model\Site\Edit\SiteFormData $data, int $userId, string $lang): bool
    {
        $values = ['ptxt_full' => $data->annotation];
        $where = 'ptxt_pnt_id = :pnt_id AND ptxt_lang = :lang';
        $params = ['pnt_id' => $siteId, 'lang' => $lang];

        if ($this->rowExists('ptexts', $where, $params)) {
            $changed = $this->updateIfChanged('ptexts', $values, $where, $params);
            if ($changed) {
                $this->db->prepare("UPDATE ptexts SET ptxt_editor = :editor, ptxt_edit_date = NOW() WHERE $where")
                    ->execute(['editor' => $userId] + $params);
            }
            return $changed;
        }
        $this->db->prepare(
            "INSERT INTO ptexts (ptxt_pnt_id, ptxt_lang, ptxt_full, ptxt_editor, ptxt_edit_date)
             VALUES (:pnt_id, :lang, :ptxt_full, :editor, NOW())"
        )->execute($params + $values + ['editor' => $userId]);
        return true;
    }

    private function rowExists(string $table, string $where, array $params): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM $table WHERE $where LIMIT 1");
        $stmt->execute($params);
        return (bool)$stmt->fetch();
    }

    /**
     * UPDATE only the columns whose values differ from the current row.
     * Returns true when an update was executed.
     */
    private function updateIfChanged(string $table, array $values, string $where, array $params): bool
    {
        $stmt = $this->db->prepare("SELECT * FROM $table WHERE $where LIMIT 1");
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }

        $changed = [];
        foreach ($values as $col => $value) {
            $current = $row[$col];
            if ((string)$current !== (string)$value) {
                if (!($current === null && ($value === null || $value === ''))) {
                    $changed[$col] = $value;
                }
            }
        }

        if (count($changed) === 0) {
            return false;
        }

        $set = implode(', ', array_map(fn($col) => "$col = :set_$col", array_keys($changed)));
        $bind = [];
        foreach ($changed as $col => $value) {
            $bind['set_' . $col] = $value;
        }
        $this->db->prepare("UPDATE $table SET $set WHERE $where")->execute($bind + $params);
        return true;
    }

}
