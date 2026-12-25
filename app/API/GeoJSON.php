<?php

namespace Vici\API;

use PDO;
use Vici\Session\Session;
use Vici\DB\DBConnector;
use Vici\Geometries\Line;
use Vici\Identifiers\IdentifierType;
use Vici\Identifiers\IdentifierTypeRepository;
use Vici\Model\Site\SiteSearch;
use Vici\Model\Site\Tag\TagSelection;

class GeoJSON extends APICall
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
        $linesOnly = isset($_GET['lines']);
        $split = $linesOnly || isset($_GET['light']) || isset($_GET['pointsOnly']);
        if ($split && (isset($_GET['tag']) && !filter_var($_GET['tag'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            || isset($_GET['require']) && !is_string($_GET['require']))) {
            $this->invalidRequest();
            return;
        }

        //  A 'perspective' shows only markers that have a specified external identifier.
        //  Links to the related external site are added to the output.
        //  Perspectives are only applied when a boundary / zoom based subset is requested.
        //  Every displayable identifier type is a valid perspective key
        //  (IDENTIFIERS.md): the filter is uniform, keyed on ext_key.
        $typeRepo = new IdentifierTypeRepository($this->db);
        $perspectiveKey = $_GET['perspective'] ?? '';
        $perspectiveType = is_string($perspectiveKey) && $perspectiveKey !== '' ? $typeRepo->byKey($perspectiveKey) : null;
        $perspective = ($perspectiveType !== null && $perspectiveType->isDisplayable())
                ? $perspectiveKey : '';

        // Set general SQL modifiers for when we are using a perspective on the data:
        // the EXISTS form needs no join; keys are confined to [a-z0-9_-] before
        // interpolation. extid selects the first stored value for the point.
        $perspectivePointJoinSQL = " LEFT JOIN pmetadata ON pnt_id=pmeta_pnt_id ";
        $perspectiveRestrictSQL = "";
        $perspectiveSelectSQL = "";
        if ($perspective) {
            $safeKey = preg_replace('/[^a-z0-9_-]/i', '', $perspective);
            $perspectiveRestrictSQL = " AND EXISTS (SELECT 1 FROM pnt_extid_lnk e JOIN extid_types t ON t.ext_id = e.pxl_type AND t.ext_key = '$safeKey' WHERE e.pxl_pnt = pnt_id) ";
            $perspectiveSelectSQL   = " , (SELECT l.pxl_value FROM pnt_extid_lnk l JOIN extid_types t ON t.ext_id = l.pxl_type AND t.ext_key = '$safeKey' WHERE l.pxl_pnt = pnt_id LIMIT 1) AS extid ";
        }

        // 'include' points are added non-the-less
        $requiredPointsArr = array();
        if (isset($_GET['require'])) {
            foreach (explode(",", $_GET['require']) as $value) {
                $requiredPointsArr[intval($value)] = true;
            }
        }

        // when called with focus param only restrict query to show just one point & its lines:
        $focusLineRestrictSQL = '';
        $focusPointRestrictSQL = '';
        $focusImageRestrictSQL = '';
        if (isset($_GET['focus'])) {
            $focusPointRestrictSQL = 'AND pnt_id='.(int)$_GET['focus'];
            $focusLineRestrictSQL =  'AND line_pnt_id='.(int)$_GET['focus'];
            $focusImageRestrictSQL = ' AND pil_pnt=' . (int)$_GET['focus'] . ' ';
        }

        $tagId = isset($_GET['tag']) ? (int)$_GET['tag'] : 0;
        $tagPointRestrictSQL = '';
        $tagLineRestrictSQL = '';
        $tagImgStrictSQL = '';
        $imgSelect = 'img_path';
        $imgJoins = "LEFT JOIN pnt_img_lnk ON pnt_id=pil_pnt AND pil_dflt=1 "
                  . "LEFT JOIN images ON pil_img=img_id AND img_hide=0 ";
        if ($tagId > 0) {
            $st = $this->db->prepare("SELECT tag_img_strict FROM tags WHERE tag_id = ?");
            $st->execute([$tagId]);
            $strict = $st->fetchColumn();
            if ($split && $strict === false) {
                $this->invalidRequest();
                return;
            }
            $tagSites = TagSelection::siteIds($tagId, (bool)$strict);
            $tagPointRestrictSQL = " AND pnt_id IN ($tagSites) ";
            $tagLineRestrictSQL = " AND line_pnt_id IN ($tagSites) ";
            if (!$linesOnly) {
                $tagImgStrictSQL = ' AND ' . TagSelection::imageFilter($tagId, (bool)$strict) . ' ';
                $imgSelect = TagSelection::imagePath($tagId, (bool)$strict) . ' AS img_path';
                $imgJoins = '';
            }
        }

        // search results (/search) map the whole result, not just one page
        $search = SiteSearch::fromFeed($this->db, $_GET);
        if (isset($_GET['search']) && $search === null) {
            $this->invalidRequest();
            return;
        }
        if ($search !== null) {
            $searchSites = $search->siteIdsSql();
            $tagPointRestrictSQL .= " AND pnt_id IN ($searchSites) ";
            $tagLineRestrictSQL .= " AND line_pnt_id IN ($searchSites) ";
            if (!$linesOnly) {
                $tagImgStrictSQL .= $search->imageFilterSql() . ' ';
                $imgSelect = $search->imagePathSql() . ' AS img_path';
                $imgJoins = '';
            }
        }

        // identifier collection pages (/identifier/{key}) restrict the map
        // to points carrying the given identifier type; unlike 'perspective'
        // the markers keep their internal /vici/ links, so this is a plain
        // restrict on the value table without a join or URL swap
        $identifierTypeId = 0;
        if (isset($_GET['identifier']) && is_string($_GET['identifier'])) {
            $identifierType = $typeRepo->byKey($_GET['identifier']);
            if ($identifierType !== null && $identifierType->isDisplayable()) {
                $identifierTypeId = $identifierType->id;
            }
        }
        $identifierPointRestrictSQL = $identifierTypeId > 0
            ? " AND pnt_id IN (SELECT pxl_pnt FROM pnt_extid_lnk WHERE pxl_type = $identifierTypeId) " : '';
        $identifierLineRestrictSQL = $identifierTypeId > 0
            ? " AND line_pnt_id IN (SELECT pxl_pnt FROM pnt_extid_lnk WHERE pxl_type = $identifierTypeId) " : '';

        if ($split && ((isset($_GET['identifier']) && !$identifierTypeId) ||
                       (isset($_GET['perspective']) && $perspective === ''))) {
            $this->invalidRequest();
            return;
        }
        if ($linesOnly) {
            $this->viewportLines($tagLineRestrictSQL . $identifierLineRestrictSQL . $perspectiveRestrictSQL,
                $perspective ? $perspectiveType : null);
            return;
        }

        $showZoomedArea = !isset($_GET['focus']) && isset($_GET['zoom']) && isset($_GET['bounds']);
        // Collection maps fit the entire result, independent of the initial viewport.
        if (isset($_GET['flat']) && ($tagId > 0 || $identifierTypeId > 0 || $search !== null)) {
            $showZoomedArea = false;
        }

        if ($showZoomedArea) {
            $zoom = (int)$_GET['zoom'];
            $bounds = explode(",", $_GET['bounds']);
            $minLat = (float)$bounds[0];
            $minLng = (float)$bounds[1];
            $maxLat = (float)$bounds[2];
            $maxLng = (float)$bounds[3];
        }

        $lines = [];
        if (!$split) {
            $where = $focusLineRestrictSQL . $tagLineRestrictSQL . $identifierLineRestrictSQL;
            $lines = $this->legacyLines($where . ($showZoomedArea ? $perspectiveRestrictSQL : ''), $zoom ?? 0, $bounds ?? []);
            foreach ($lines as $id => $line) {
                $requiredPointsArr[$id] = true;
            }
        }

        // points:
        $isFlat = isset($_GET['flat']);
        $areaSQL = '';
        if ($showZoomedArea) {
            $area = "pnt_lat > $minLat AND pnt_lat < $maxLat AND pnt_lng > $minLng AND pnt_lng < $maxLng";
            if (!$isFlat) {
                $area .= " AND pkind_low <= $zoom";
            }
            if ($requiredPointsArr) {
                $area .= " OR pnt_id IN (" . implode(",", array_keys($requiredPointsArr)) . ")";
            }
            $areaSQL = " AND ($area) ";
        }
        if (isset($_GET['light'])) {
            $where = $focusPointRestrictSQL . $tagPointRestrictSQL . $identifierPointRestrictSQL . $perspectiveRestrictSQL . $areaSQL;
            $this->lightPoints($where, $tagImgStrictSQL, $perspective ? $perspectiveType : null);
            return;
        }
        if ($showZoomedArea) {
            $sql  = "SELECT pnt_id, pnt_name, pnt_kind, pnt_lat, pnt_lng, pnt_visible, pnt_dflt_short, pnt_promote, pkind_low, pkind_high, pkind_zindex, psum_pnt_name, psum_short, " . $imgSelect . ", pmeta_loc_accuracy, "
                    . "COALESCE(img_counts.img_count, 0) AS img_count "
                    .$perspectiveSelectSQL
                    . "FROM points " 
                    . "LEFT JOIN pkinds ON pkind_id=pnt_kind "
                    . $imgJoins
                    . "LEFT JOIN (SELECT pil_pnt, COUNT(*) AS img_count FROM pnt_img_lnk JOIN images ON img_id = pil_img AND img_hide = 0 AND img_path <> '' " . $tagImgStrictSQL . "GROUP BY pil_pnt) img_counts ON img_counts.pil_pnt = pnt_id "
                    //. "LEFT JOIN pmetadata ON pnt_id=pmeta_pnt_id "
                    . "LEFT JOIN psummaries ON pnt_id=psum_pnt_id AND psum_lang='".$lng."' "
                    .$perspectivePointJoinSQL
                    . "WHERE pnt_hide=0 "
                    . $areaSQL
                    .$perspectiveRestrictSQL
                    .$tagPointRestrictSQL
                    .$identifierPointRestrictSQL;
        } else {
            // A light marker's detail request must keep its perspective URL.
            $focusedPerspective = isset($_GET['focus']) && $perspective;
            $sql  = "SELECT pnt_id, pnt_name, pnt_kind, pnt_lat, pnt_lng, pnt_visible, pnt_dflt_short, pnt_promote, pkind_low, pkind_high, pkind_zindex, psum_pnt_name, psum_short, " . $imgSelect . ", pmeta_loc_accuracy, "
                    . "COALESCE(img_counts.img_count, 0) AS img_count "
                    . ($focusedPerspective ? $perspectiveSelectSQL : '')
                    . "FROM points " 
                    . "LEFT JOIN pkinds ON pkind_id=pnt_kind "
                    . $imgJoins
                    . "LEFT JOIN pmetadata ON pnt_id=pmeta_pnt_id "
                    . "LEFT JOIN (SELECT pil_pnt, COUNT(*) AS img_count FROM pnt_img_lnk JOIN images ON img_id = pil_img AND img_hide = 0 AND img_path <> '' " . $tagImgStrictSQL . $focusImageRestrictSQL . "GROUP BY pil_pnt) img_counts ON img_counts.pil_pnt = pnt_id "
                    . "LEFT JOIN psummaries ON pnt_id=psum_pnt_id AND psum_lang='".$lng."' "
                    . "WHERE pnt_hide=0 "
                    . $focusPointRestrictSQL
                    . ($focusedPerspective ? $perspectiveRestrictSQL : '')
                    . $tagPointRestrictSQL
                    . $identifierPointRestrictSQL;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute();

        if ($stmt->errorCode() !== '00000') {
            // Handle query error
            echo "{\"type\":\"FeatureCollection\",\"features\":[],\"error\":\"Database query failed\"}";
            exit;
        }

        $sepx = "";
        echo "{\"type\":\"FeatureCollection\",\"features\":[";

        while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            // prepare output:
            $name = (empty($row['psum_pnt_name']) ? $row['pnt_name'] : $row['psum_pnt_name']);
            $short = (empty($row['psum_short']) ? $row['pnt_dflt_short'] : $row['psum_short']);
            $kind = $row['pnt_kind'];

            $viciUrl = $this->session->getViciBase() . '/vici/' . $row['pnt_id'] . '/';
            $fullUrl = $perspective && !empty($row['extid'])
                ? ($perspectiveType->uri($row['extid']) ?: $viciUrl)
                : $viciUrl;
            
            // write output:
            echo $sepx . "{\"type\":\"Feature\",";
            echo "\"id\":",$row['pnt_id'],",";
            echo "\"geometry\":{";

            $point = "\"type\":\"Point\",\"coordinates\":[" . $row['pnt_lng'] . "," . $row['pnt_lat'] . "]";

        if (array_key_exists($row['pnt_id'], $lines)) {
            echo "\"type\": \"GeometryCollection\",\"geometries\":[";
            echo "{" . $point . "},";
            if (count($lines[$row['pnt_id']]->points) > 1) {
                echo '{"type": "MultiLineString", "coordinates": ' . json_encode(Line::flipMultiLine($lines[$row['pnt_id']]->points)) . '}';
            } else {
                echo '{"type": "LineString", "coordinates": ' . json_encode(Line::flipLine(json_decode($lines[$row['pnt_id']]->points[0]))) . '}';
            }
            echo "]";
            } else {
                echo $point;
            }
            echo "},";


            echo "\"properties\":{";
        //    echo "\"id\":",$row['pnt_id'],",";
            echo "\"url\":",json_encode($fullUrl),",";
            echo "\"title\":",json_encode($name),",";
            echo "\"kind\":",$kind,",";
            if ($isFlat) {
                echo "\"zoomsmall\":1,";
            } else {
                echo "\"zoomsmall\":",$row['pkind_low'],",";
            }
            echo "\"zoomnormal\":",$row['pkind_high'],",";
            echo "\"zindex\":",$row['pkind_zindex'],",";
            echo "\"isvisible\":",$row['pnt_visible'],",";
            echo "\"identified\":",($row['pmeta_loc_accuracy']=='5'?"false":"true"),",";

            if (array_key_exists($row['pnt_id'], $lines)) {
                echo '"line": {';
                echo '"kind":' . Line::kindStr($lines[$row['pnt_id']]->kind) . ',';
                echo '"expire": ' . $lines[$row['pnt_id']]->expire;
                echo '},';
            }

            echo "\"summary\":",json_encode($short);
            echo ",\"photos\":", (int)$row['img_count'];
            if ($row['img_path']) {
                echo ",\"img\":", json_encode($row['img_path']);
            }
            echo "}}";
            $sepx=",";
        }
            
        echo "]}";
    }

    private function invalidRequest(): void
    {
        http_response_code(400);
        echo '{"error":"Invalid map parameters"}';
    }

    private function lineRows(string $where, int $zoom, array $bounds, string $extra = ''): \PDOStatement
    {
        $range = 'pldata_tozoom = 99';
        if ($bounds) {
            [$south, $west, $north, $east] = array_map('floatval', $bounds);
            $range = "$zoom >= pldata_fromzoom AND $zoom < pldata_tozoom
                AND $south < line_ne_lat AND $north > line_sw_lat
                AND $west < line_ne_lng AND $east > line_sw_lng";
        }
        return $this->db->query("SELECT line_id, line_pnt_id, line_kind, pldata_tozoom, pldata_points $extra
            FROM plines JOIN pline_data ON line_id = pldata_pline_id
            JOIN points ON pnt_id = line_pnt_id
            JOIN pkinds ON pkind_id = pnt_kind
            WHERE pnt_hide = 0 AND line_hide = 0 AND $range $where");
    }

    private function legacyLines(string $where, int $zoom, array $bounds): array
    {
        $stmt = $this->lineRows($where, $zoom, $bounds);
        $lines = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = $row['line_pnt_id'];
            $lines[$id] ??= new Line();
            $lines[$id]->points[] = $row['pldata_points'];
            $lines[$id]->expire = $row['pldata_tozoom'];
            $lines[$id]->kind = $row['line_kind'];
        }
        return $lines;
    }

    private function viewportLines(string $where, ?IdentifierType $perspective): void
    {
        $bounds = is_string($_GET['bounds'] ?? null) ? explode(',', $_GET['bounds']) : [];
        $zoom = filter_var($_GET['zoom'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 30]]);
        if ($zoom === false || count($bounds) !== 4 || count(array_filter($bounds, 'is_numeric')) !== 4 ||
            $bounds[0] < -90 || $bounds[2] > 90 || $bounds[1] < -180 || $bounds[3] > 180 ||
            $bounds[0] >= $bounds[2] || $bounds[1] >= $bounds[3] || isset($_GET['focus'])) {
            $this->invalidRequest();
            return;
        }
        $extra = ', pnt_kind, pnt_lng, pnt_lat, pnt_visible, pkind_low, pkind_ismodern';
        if (isset($_GET['urls']) && $perspective) {
            $extra .= " , (SELECT pxl_value FROM pnt_extid_lnk WHERE pxl_pnt = pnt_id
                           AND pxl_type = $perspective->id LIMIT 1) AS extid";
        }
        $stmt = $this->lineRows($where, $zoom, $bounds, $extra);
        $anchors = [];
        $sep = '';
        echo '{"lines":[';
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $coords = json_decode($row['pldata_points'], true);
            if (!$coords || count($coords) < 2) {
                continue;
            }
            $id = (int)$row['line_pnt_id'];
            if (!isset($anchors[$id])) {
                $anchor = [(int)$row['pnt_kind'], (float)$row['pnt_lng'], (float)$row['pnt_lat'],
                    (bool)$row['pnt_visible'], (int)$row['pkind_low'], (bool)$row['pkind_ismodern']];
                if (isset($_GET['urls'])) {
                    $url = isset($row['extid']) ? $perspective->uri($row['extid']) : null;
                    $anchor[] = $url ?: rtrim($this->session->getViciBase(), '/') . "/vici/$id/";
                }
                $anchors[$id] = $anchor;
            }
            echo $sep, '[', (int)$row['line_id'], ',', $id, ',', Line::kindStr($row['line_kind']),
                ',', json_encode(Line::flipLine($coords)), ']';
            $sep = ',';
        }
        echo '],"anchors":', json_encode((object)$anchors, JSON_INVALID_UTF8_SUBSTITUTE), '}';
    }

    /** Compact point rows: [id, kind, longitude, latitude, flags, optional URL]. */
    private function lightPoints(string $where, string $strictImages, ?IdentifierType $perspective): void
    {
        $kinds = [];
        $stmt = $this->db->query('SELECT pkind_id, pkind_low, pkind_high, pkind_zindex, pkind_ismodern FROM pkinds');
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $kinds[$row['pkind_id']] = [
                'zoomSmall' => isset($_GET['flat']) ? 1 : (int)$row['pkind_low'],
                'zoomNormal' => (int)$row['pkind_high'],
                'zIndex' => (int)$row['pkind_zindex'],
                'contemporary' => (bool)$row['pkind_ismodern'],
            ];
        }

        $urls = isset($_GET['urls']);
        $extra = '';
        if ($urls && $perspective) {
            $extra .= " , (SELECT pxl_value FROM pnt_extid_lnk WHERE pxl_pnt = pnt_id
                           AND pxl_type = $perspective->id LIMIT 1) AS extid";
        }
        if (isset($_GET['photos'])) {
            // Only slideshow-enabled widgets need to know which sites have photos.
            $extra .= " , EXISTS (SELECT 1 FROM pnt_img_lnk JOIN images ON img_id = pil_img
                          WHERE pil_pnt = pnt_id AND img_hide = 0 AND img_path <> '' $strictImages) AS has_photo";
        }
        $stmt = $this->db->query("SELECT pnt_id, pnt_kind, pnt_lng, pnt_lat, pnt_visible, pmeta_loc_accuracy $extra
            FROM points JOIN pkinds ON pkind_id = pnt_kind
            LEFT JOIN pmetadata ON pmeta_pnt_id = pnt_id WHERE pnt_hide = 0 $where");
        $base = rtrim($this->session->getViciBase(), '/');
        $photos = [];
        echo '{"kinds":', json_encode((object)$kinds), ',"points":[';
        $sep = '';
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = (int)$row['pnt_id'];
            $flags = (int)$row['pnt_visible'] | ($row['pmeta_loc_accuracy'] == 5 ? 2 : 0);
            $point = [$id, (int)$row['pnt_kind'], (float)$row['pnt_lng'], (float)$row['pnt_lat'], $flags];
            if ($urls) {
                $url = isset($row['extid']) ? $perspective->uri($row['extid']) : null;
                $point[] = $url ?: "$base/vici/$id/";
            }
            if (!empty($row['has_photo'])) {
                $photos[] = $id;
            }
            echo $sep, json_encode($point, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            $sep = ',';
        }
        echo ']';
        if (isset($_GET['photos'])) {
            echo ',"photos":', json_encode($photos);
        }
        echo '}';
    }
}
