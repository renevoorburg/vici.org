<?php

namespace Vici\API;

use PDO;
use Vici\Session\Session;
use Vici\DB\DBConnector;
use Vici\Identifiers\IdentifierTypeRepository;
use Vici\Model\Site\SiteSearch;
use Vici\Model\Site\Tag\TagSelection;
use Vici\Service\ReverseGeocoder;

class Images extends APICall
{
    private const MAX_IMAGES = 300;

    public Session $session;
    public DBConnector $db;

    public function __construct(Session $session)
    {
        parent::__construct($session);
        $this->session = $session;
        $this->db = $session->getDBConnector();
    }

    public function headers()
    {
        header("Content-Type: application/json");
        header("Cache-Control: private, no-store");
        header("Expires: 0");
    }

    public function payload()
    {
        if (!isset($_GET['zoom'], $_GET['bounds']) || !is_string($_GET['bounds']) || !is_numeric($_GET['zoom'])) {
            echo '{"images":[]}';
            return;
        }
        $zoom = (int)$_GET['zoom'];
        $bounds = explode(',', $_GET['bounds']);
        if (count($bounds) !== 4 || count(array_filter($bounds, 'is_numeric')) !== 4) {
            echo '{"images":[]}';
            return;
        }
        $minLat = (float)$bounds[0];
        $minLng = (float)$bounds[1];
        $maxLat = (float)$bounds[2];
        $maxLng = (float)$bounds[3];
        $centerLat = $minLat + ($maxLat - $minLat) / 2;
        $centerLng = $minLng + ($maxLng - $minLng) / 2;

        $reqLang = $_GET['lang'] ?? '';
        $lang = in_array($reqLang, ['de', 'en', 'fr', 'nl'], true)
            ? $reqLang
            : $this->session->getLanguage();

        // same era/visibility semantics as the map filter (see Highlights.php):
        $filterSQL = '';
        $era = $_GET['era'] ?? '';
        if (($era === 'onlyContemporary') || ($era === 'contemporaryEra')) {
            $filterSQL = ' AND (p2.pnt_kind=8 OR p2.pnt_kind=19)';
        } elseif (($era === 'onlyRoman') || ($era === 'historicalEra')) {
            $filterSQL = ' AND NOT (p2.pnt_kind=8 OR p2.pnt_kind=19)';
        }
        if (($_GET['visibility'] ?? '') === 'onlyVisible') {
            $filterSQL .= ' AND (p2.pnt_visible=1)';
        }

        // theme pages (TAGS.md) restrict the slideshow to points carrying the
        // tag; the zoom restriction is meaningless there (the map fits all
        // tagged points, however spread out), so it is dropped. A strict tag
        // additionally requires the image itself to carry the tag.
        $useZoomRestriction = true;
        if (isset($_GET['tag']) && (int)$_GET['tag'] > 0) {
            $tagId = (int)$_GET['tag'];
            $useZoomRestriction = false;
            $st = $this->db->prepare("SELECT tag_img_strict FROM tags WHERE tag_id = ?");
            $st->execute([$tagId]);
            $filterSQL .= ' AND ' . TagSelection::imageFilter($tagId, (bool)$st->fetchColumn());
        }

        // search results (/search): photos of the matching places
        $search = SiteSearch::fromFeed($this->db, $_GET);
        if ($search !== null) {
            $useZoomRestriction = false;
            $filterSQL .= ' AND p2.pnt_id IN (' . $search->siteIdsSql() . ')' . $search->imageFilterSql();
        }

        // identifier collection pages (/identifier/{key}): the slideshow is
        // likewise limited to points carrying the identifier type
        if (isset($_GET['identifier']) && is_string($_GET['identifier']) && $_GET['identifier'] !== '') {
            $identifierType = (new IdentifierTypeRepository($this->db))->byKey($_GET['identifier']);
            if ($identifierType !== null && $identifierType->isDisplayable()) {
                $filterSQL .= ' AND p2.pnt_id IN (SELECT pxl_pnt FROM pnt_extid_lnk WHERE pxl_type = ' . $identifierType->id . ')';
                $useZoomRestriction = false;
            }
        }
        $zoomRestrictSQL = $useZoomRestriction ? ' AND k2.pkind_low <= :zoom' : '';

        // pnt_img_lnk can link one image to multiple points; the derived
        // table pins each image to its closest in-view point (not merely
        // the lowest point id), so the center-weighted ordering below is
        // meaningful and slides stay unique and in-scope.
        $sql = "SELECT p.pnt_id, pnt_name, pnt_kind, pnt_country, pnt_place,
                pnt_dflt_short, s.psum_pnt_name, s.psum_short,
                i.img_id, i.img_path,
                d.imgd_title, d.imgd_width, d.imgd_height,
                d.imgd_creator, d.imgd_ownwork,
                lic.license_abbr, acc.acc_realname,
                l.distance
            FROM (
                SELECT img_id, pnt_id, distance
                FROM (
                    SELECT cand.*,
                           ROW_NUMBER() OVER (PARTITION BY img_id ORDER BY distance) AS rn
                    FROM (
                        SELECT pil.pil_img AS img_id, pil.pil_pnt AS pnt_id,
                               6371*acos(GREATEST(-1,LEAST(1,cos(radians(:clat1))*cos(radians(p2.pnt_lat))*cos(radians(p2.pnt_lng)-radians(:clng))+sin(radians(:clat2))*sin(radians(p2.pnt_lat))))) AS distance
                        /* points-first so the (pnt_lat, pnt_lng) index serves the
                           bounding-box scan; starting from images scanned every
                           image in the database on each request */
                        FROM points p2
                        JOIN pnt_img_lnk pil ON pil.pil_pnt = p2.pnt_id
                        JOIN images i2 ON i2.img_id = pil.pil_img AND i2.img_hide = 0 AND i2.img_path != ''
                        LEFT JOIN pkinds k2 ON k2.pkind_id = p2.pnt_kind
                        WHERE p2.pnt_hide = 0
                            AND p2.pnt_lat > :minLat AND p2.pnt_lat < :maxLat
                            AND p2.pnt_lng > :minLng AND p2.pnt_lng < :maxLng"
                            . $zoomRestrictSQL . $filterSQL . "
                    ) cand
                ) ranked
                WHERE rn = 1) l
            JOIN points p ON p.pnt_id = l.pnt_id
            JOIN images i ON i.img_id = l.img_id AND i.img_hide = 0 AND i.img_path != ''
            LEFT JOIN img_data d ON d.imgd_imgid = i.img_id
            LEFT JOIN licenses lic ON lic.license_id = d.imgd_license
            LEFT JOIN accounts acc ON acc.acc_id = d.imgd_uploader
            LEFT JOIN psummaries s ON p.pnt_id = s.psum_pnt_id AND s.psum_lang = :lang
            /* strongly prefer points near the map center while RAND() keeps
               nearby slides lightly shuffled: cubing the distance gives a
               point 2× farther away only a ~6% pairwise win chance */
            ORDER BY POW(distance, 3) * RAND()
            LIMIT :limit";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue('clat1', $centerLat);
        $stmt->bindValue('clat2', $centerLat);
        $stmt->bindValue('clng', $centerLng);
        $stmt->bindValue('lang', $lang);
        $stmt->bindValue('minLat', $minLat);
        $stmt->bindValue('maxLat', $maxLat);
        $stmt->bindValue('minLng', $minLng);
        $stmt->bindValue('maxLng', $maxLng);
        if ($useZoomRestriction) {
            $stmt->bindValue('zoom', $zoom, PDO::PARAM_INT);
        }
        $stmt->bindValue('limit', self::MAX_IMAGES + 1, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $truncated = count($rows) > self::MAX_IMAGES;
        if ($truncated) {
            array_pop($rows);
        }

        $images = [];
        foreach ($rows as $row) {
            // same toponym as include/site_results.tpl: localized country + place
            $toponym = ReverseGeocoder::countryNameFor($row['pnt_country'] ?? '', $lang);
            if (!empty($row['pnt_place'])) {
                $toponym .= ($toponym !== '' ? ', ' : '') . $row['pnt_place'];
            }
            $images[] = [
                'id' => (int)$row['img_id'],
                'path' => $row['img_path'],
                'w' => (int)$row['imgd_width'],
                'h' => (int)$row['imgd_height'],
                'title' => $row['imgd_title'] ?? '',
                'creator' => $row['imgd_ownwork'] ? ($row['acc_realname'] ?? '') : ($row['imgd_creator'] ?? ''),
                'license' => $row['license_abbr'] ?? '',
                'siteId' => (int)$row['pnt_id'],
                'siteTitle' => $row['psum_pnt_name'] ?: $row['pnt_name'],
                'siteSummary' => $row['psum_short'] ?: ($row['pnt_dflt_short'] ?? ''),
                'siteToponym' => $toponym,
                'kind' => (int)$row['pnt_kind'],
            ];
        }

        echo json_encode(
            ['images' => $images, 'truncated' => $truncated],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }
}
