<?php

namespace Vici\API;

use PDO;
use Vici\Session\Session;
use Vici\DB\DBConnector;
use Vici\Identifiers\IdentifierTypeRepository;
use Vici\Model\Site\SiteSearch;
use Vici\Model\Site\Tag\TagSelection;

class Highlights extends APICall
{
    public Session $session;
    public DBConnector $db;
    
    public function __construct(Session $session)
    {
        parent::__construct($session);
        $this->session = $session;
        $this->db = $session->getDBConnector();
    }

    public function payload()
    {
        $lng = $this->session->getLanguage();

        if (!isset($_GET['zoom'], $_GET['bounds'])) {
            echo '{ "type": "FeatureCollection", "features": [] }';
            return;
        }
        $zoom = (int)$_GET['zoom'];
        $exclude = isset($_GET['exclude']) ? (int)$_GET['exclude'] : 0;
        $n = max(0, min(50, isset($_GET['n']) ? (int)$_GET['n'] : 2));
        $bounds = explode(",", $_GET['bounds']);
        // same numeric validation as Images.php — non-numeric parts would
        // silently cast to 0 and produce a degenerate bounding box
        if (count($bounds) !== 4 || count(array_filter($bounds, 'is_numeric')) !== 4) {
            echo '{ "type": "FeatureCollection", "features": [] }';
            return;
        }

        $minLat = (float)$bounds[0];
        $minLng = (float)$bounds[1];
        $maxLat = (float)$bounds[2];
        $maxLng = (float)$bounds[3];

        // either we focus on the center of the map or we read out the 'focus' parameter:
        $centerLat = $minLat + ($maxLat - $minLat) / 2;
        // Bounds may cross the antimeridian (west > east); their centre is
        // then on the wrapped axis rather than halfway between both values.
        $lngSpan = $maxLng >= $minLng ? $maxLng - $minLng : $maxLng - $minLng + 360;
        $centerLng = $minLng + $lngSpan / 2;
        if ($centerLng > 180) {
            $centerLng -= 360;
        }
        $lngBoundsSQL = $minLng <= $maxLng
            ? 'pnt_lng > :minlng AND pnt_lng < :maxlng'
            : '(pnt_lng > :minlng OR pnt_lng < :maxlng)';
        // strongly prefer points close to the map center, but keep a light
        // random element: squaring the distance makes far points win much
        // less often (2× farther ≈ 12.5% chance), while nearby points still
        // shuffle randomly
        $focusProvided = false;
        $coords = isset($_GET['focus']) ? explode(",", $_GET['focus']) : [];
        if (count($coords) === 2) {
            $centerLat = (float)$coords[0];
            $centerLng = (float)$coords[1];
            $focusProvided = true;
        }
        // whitelist only: the interpolated ORDER BY must never contain user input
        $orderBy = $focusProvided ? 'distance' : 'POW(distance, 2) * RAND()';

        $extraSQL = '';
        if (isset($_GET['era'])) {
            $era = $_GET['era']; 
            if (($era == 'onlyContemporary') || ($era == 'contemporaryEra')) {
                $extraSQL = ' AND (pnt_kind=8 OR pnt_kind=19)';    
            } elseif (($era == 'onlyRoman') || ($era == 'historicalEra')) {
                $extraSQL = ' AND  NOT (pnt_kind=8 OR pnt_kind=19)'; 
            }
        }
        if (isset($_GET['visibility']) && ($_GET['visibility'] == 'onlyVisible')) {
            $extraSQL .= ' AND (pnt_visible=1)';    
        }

        // theme pages (TAGS.md) restrict highlights to points carrying the tag;
        // the zoom restriction is meaningless there (the map fits all tagged
        // points, however spread out), so it is dropped for tagged requests
        $useZoomRestriction = true;
        $tagId = 0;
        if (isset($_GET['tag']) && (int)$_GET['tag'] > 0) {
            $tagId = (int)$_GET['tag'];
            $useZoomRestriction = false;
            $st = $this->db->prepare("SELECT tag_img_strict FROM tags WHERE tag_id = ?");
            $st->execute([$tagId]);
            $strictTag = (bool)$st->fetchColumn();
            $extraSQL .= ' AND pnt_id IN (' . TagSelection::siteIds($tagId, $strictTag) . ')';
        }

        // search results (/search) restrict highlights the same way
        $search = SiteSearch::fromFeed($this->db, $_GET);
        if ($search !== null) {
            $extraSQL .= ' AND pnt_id IN (' . $search->siteIdsSql() . ')';
            $useZoomRestriction = false;
        }

        //  A 'perspective' shows only markers that have a specified external identifier.
        //  Markers always link to the vici record; the GeoJSON feed swaps in
        //  the related external URL instead.
        //  Perspectives are only applied when a boundary / zoom based subset is requested.
        //  Every displayable identifier type is a valid perspective key
        //  (IDENTIFIERS.md); the filter is a uniform EXISTS on the value
        //  table, keyed on ext_key. No join or link template needed.
        $typeRepo = new IdentifierTypeRepository($this->db);
        $perspectiveKey = isset($_GET['perspective']) ? $_GET['perspective'] : '';
        $perspectiveType = $perspectiveKey !== '' ? $typeRepo->byKey($perspectiveKey) : null;
        $perspective = ($perspectiveType !== null && $perspectiveType->isDisplayable()) ? $perspectiveKey : '';
        $perspectiveRestrictSQL = $perspective !== ''
            ? " AND EXISTS (SELECT 1 FROM pnt_extid_lnk e JOIN extid_types t ON t.ext_id = e.pxl_type AND t.ext_key = '" . preg_replace('/[^a-z0-9_-]/i', '', $perspective) . "' WHERE e.pxl_pnt = pnt_id) "
            : '';

        // identifier collection pages (/identifier/{key}) restrict to points
        // carrying the identifier type — same treatment as the tag filter
        // (markers keep their internal links, zoom restriction dropped)
        $identifierKey = isset($_GET['identifier']) && is_string($_GET['identifier']) ? $_GET['identifier'] : '';
        $identifierType = $identifierKey !== '' ? $typeRepo->byKey($identifierKey) : null;
        if ($identifierType !== null && $identifierType->isDisplayable()) {
            $extraSQL .= ' AND pnt_id IN (SELECT pxl_pnt FROM pnt_extid_lnk WHERE pxl_type = ' . $identifierType->id . ')';
            $useZoomRestriction = false;
        }

        // . "(POW($centerLat - pnt_lat, 2) + POW(($centerLng - pnt_lng)*1.6, 2))/(pkind_zindex + 40*pnt_promote) AS distance "

        $zoomRestrictSQL = $useZoomRestriction ? "AND (pkind_low <= :zoom) " : '';

        // one row per point: psummaries is unique on (psum_pnt_id, psum_lang);
        // the default image is a deterministic scalar subquery instead of a
        // join + GROUP BY pnt_id (which made img_path indeterminate and breaks
        // under ONLY_FULL_GROUP_BY). The EXISTS keeps the original semantics:
        // a point qualifies when it has a default-image link even if that
        // image is hidden.
        $eligible = $tagId > 0
            ? TagSelection::highlightFilter($tagId)
            : "(pnt_promote=1 OR EXISTS (SELECT 1 FROM pnt_img_lnk pchk WHERE pchk.pil_pnt = pnt_id AND pchk.pil_dflt = 1))";
        $imgSubquery = $tagId > 0
            ? TagSelection::imagePath($tagId, $strictTag) . " AS img_path, "
            : "(SELECT i.img_path FROM pnt_img_lnk pl JOIN images i ON i.img_id = pl.pil_img AND i.img_hide = 0 "
              . "WHERE pl.pil_pnt = pnt_id AND pl.pil_dflt = 1 ORDER BY pl.pil_img LIMIT 1) AS img_path, ";

        if ($search !== null) {
            $eligible = '(pnt_promote = 1 OR ' . $search->hasImageSql() . ')';
            $imgSubquery = $search->imagePathSql() . ' AS img_path, ';
        }

        $sql  = "SELECT pnt_id, pnt_name, pnt_lng, pnt_lat, pnt_kind, pnt_dflt_short, pkind_zindex, psum_pnt_name, psum_short, "
                . $imgSubquery
                . "6371*acos(GREATEST(-1,LEAST(1,cos(radians(:clat1))*cos(radians(pnt_lat))*cos(radians(pnt_lng)-radians(:clng))+sin(radians(:clat2))*sin(radians(pnt_lat))))) AS distance "
                . "FROM points "
                . "LEFT JOIN psummaries ON pnt_id = psum_pnt_id AND psum_lang = :lang "
                . "LEFT JOIN pkinds ON pkinds.pkind_id=points.pnt_kind "
                . "WHERE (pnt_lat > :minlat) AND (pnt_lat < :maxlat) AND ($lngBoundsSQL) "
                .      "AND (pnt_hide=0) " . $zoomRestrictSQL
                .      "AND $eligible "
                .      "AND pnt_id != :exclude "
                .      $extraSQL
                .      $perspectiveRestrictSQL
                .  "ORDER BY $orderBy ASC "
                .  "LIMIT $n ";

        $params = [
            'clat1' => $centerLat, 'clat2' => $centerLat, 'clng' => $centerLng,
            'lang' => $lng,
            'minlat' => $minLat, 'maxlat' => $maxLat, 'minlng' => $minLng, 'maxlng' => $maxLng,
            'exclude' => $exclude,
        ];
        if ($useZoomRestriction) {
            $params['zoom'] = $zoom;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $sepx = '';
        echo '{ "type": "FeatureCollection",'."\n"; 
        echo '"features": ['."\n"; 

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            
            // prepare output:
            $name  = (empty($row['psum_pnt_name']) ? $row['pnt_name'] : $row['psum_pnt_name']);
            $short = (empty($row['psum_short']) ? $row['pnt_dflt_short'] : $row['psum_short']);
            $fullUrl =  $this->session->getViciBase() . '/vici/' . $row['pnt_id'] . '/' ;

            // output
            echo $sepx."  {\"type\": \"Feature\",\n";
            echo "   \"geometry\": {\"type\": \"Point\", \"coordinates\": [".(float)$row['pnt_lng'].", ".(float)$row['pnt_lat']."]},\n";
            echo "   \"properties\": {\"id\": ".(int)$row['pnt_id'].", \"url\": ".json_encode($fullUrl).", \"title\": ".json_encode($name).", \"kind\": ".(int)$row['pnt_kind'].", \"summary\": ".json_encode($short).", \"img\": ".json_encode($row['img_path'])."}\n";
            echo "  }";
            $sepx=",\n";
        };
        echo "\n]}";	

    }

}