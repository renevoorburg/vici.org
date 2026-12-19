<?php

namespace Vici\API;

use PDO;
use Vici\Session\Session;
use Vici\DB\DBConnector;
use Vici\Geometries\Line;
use Vici\Identifiers\IdentifierTypeRepository;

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

        //  A 'perspective' shows only markers that have a specified external identifier.
        //  Links to the related external site are added to the output.
        //  Perspectives are only applied when a boundary / zoom based subset is requested.
        //  Every displayable identifier type is a valid perspective key
        //  (IDENTIFIERS.md): the filter is uniform, keyed on ext_key.
        $typeRepo = new IdentifierTypeRepository($this->db);
        $perspectiveKey = $_GET['perspective'] ?? '';
        $perspectiveType = $perspectiveKey !== '' ? $typeRepo->byKey($perspectiveKey) : null;
        $perspective = ($perspectiveType !== null && $perspectiveType->isDisplayable())
                ? $perspectiveKey : '';

        // Set general SQL modifiers for when we are using a perspective on the data:
        // the EXISTS form needs no join; keys are confined to [a-z0-9_-] before
        // interpolation. extid selects the first stored value for the point.
        $perspectiveLineJoinSQL = "";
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
        if (isset($_GET['focus'])) {
            $focusPointRestrictSQL = 'AND pnt_id='.(int)$_GET['focus'];
            $focusLineRestrictSQL =  'AND line_pnt_id='.(int)$_GET['focus'];
        }

        // theme pages (TAGS.md) show only points carrying a given tag:
        $tagId = isset($_GET['tag']) ? (int)$_GET['tag'] : 0;
        $tagPointRestrictSQL = $tagId > 0 ? " AND pnt_id IN (SELECT ptl_pnt FROM pnt_tag_lnk WHERE ptl_tag = $tagId) " : '';
        $tagLineRestrictSQL  = $tagId > 0 ? " AND line_pnt_id IN (SELECT ptl_pnt FROM pnt_tag_lnk WHERE ptl_tag = $tagId) " : '';
        // a strict tag page shows no untagged images: the marker image is
        // only included when the image itself carries the tag. Like the
        // highlights, it falls back from the tagged default image to any
        // other tagged image of the point
        $tagImgStrictSQL = '';
        $imgSelect = 'img_path';
        $imgJoins = "LEFT JOIN pnt_img_lnk ON pnt_id=pil_pnt AND pil_dflt=1 "
                  . "LEFT JOIN images ON pil_img=img_id AND img_hide=0 ";
        if ($tagId > 0) {
            $st = $this->db->prepare("SELECT tag_img_strict FROM tags WHERE tag_id = ?");
            $st->execute([$tagId]);
            if ((bool)$st->fetchColumn()) {
                $tagImgStrictSQL = " AND img_id IN (SELECT itl_img FROM img_tag_lnk WHERE itl_tag = $tagId) ";
                $imgSelect = "(SELECT i.img_path FROM pnt_img_lnk pl "
                    . "JOIN images i ON i.img_id = pl.pil_img AND i.img_hide = 0 AND i.img_path <> '' "
                    . "WHERE pl.pil_pnt = pnt_id "
                    . "AND pl.pil_img IN (SELECT itl_img FROM img_tag_lnk WHERE itl_tag = $tagId) "
                    . "ORDER BY pl.pil_dflt DESC, pl.pil_img LIMIT 1) AS img_path";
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

        $showZoomedArea = !isset($_GET['focus']) && isset($_GET['zoom']) && isset($_GET['bounds']);
        // flat+tag (and flat+identifier) serve a collection page: the filtered
        // set is small, so skip the bounds restriction to guarantee every
        // matching point is included (needed for the initial fit-to-data view)
        if (isset($_GET['flat']) && ($tagId > 0 || $identifierTypeId > 0)) {
            $showZoomedArea = false;
        }

        // First we deal with the lines:
        if ($showZoomedArea) {
            $zoom = (int)$_GET['zoom'];
            $bounds = explode(",", $_GET['bounds']);
            $minLat = (float)$bounds[0];
            $minLng = (float)$bounds[1];
            $maxLat = (float)$bounds[2];
            $maxLng = (float)$bounds[3];  
            
            //  line query for the given view:       
            $sql  = "SELECT line_id, line_pnt_id, line_kind, line_note, pldata_tozoom, pldata_points "
                    . "FROM points "
                    . "LEFT JOIN plines ON line_pnt_id=pnt_id "
                    . "LEFT JOIN pline_data ON line_id=pldata_pline_id "
                    . $perspectiveLineJoinSQL
                    . "WHERE pnt_hide=0 AND line_hide=0 AND $zoom >= pldata_fromzoom AND $zoom < pldata_tozoom "
                    . $perspectiveRestrictSQL
                    . $tagLineRestrictSQL
                    . $identifierLineRestrictSQL
                    . "AND (($minLat < line_ne_lat) AND ($maxLat > line_sw_lat) AND ($minLng < line_ne_lng) AND ($maxLng > line_sw_lng)) ";
        } else {
            // line query everything:
            $sql  = "SELECT line_id, line_pnt_id, line_kind, line_note, pldata_tozoom, pldata_points "
                    . "FROM points "
                    . "LEFT JOIN plines ON line_pnt_id=pnt_id "
                    . "LEFT JOIN pline_data ON line_id=pldata_pline_id "
                    . "WHERE pnt_hide=0 AND line_hide=0 AND pldata_tozoom=99 "
                    . $focusLineRestrictSQL
                    . $tagLineRestrictSQL
                    . $identifierLineRestrictSQL;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute();

        $linedata = array();
        $lines = array();   // TODO  =ugly but fast and simple??

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $requiredPointsArr[$row['line_pnt_id']] = true;

            if (! array_key_exists($row['line_pnt_id'], $lines)) {
                $lines[$row['line_pnt_id']] = new Line();
            }

            $lines[$row['line_pnt_id']]->points[] = $row['pldata_points'];
            $lines[$row['line_pnt_id']]->expire = $row['pldata_tozoom'];
            $lines[$row['line_pnt_id']]->kind = $row['line_kind'];

        }

        // points:

        $isFlat = isset($_GET['flat']);
        $zoomRestrictSQL = ($isFlat || !$showZoomedArea) ? "" : "AND pkind_low <= $zoom ";

        if ($showZoomedArea) {
            // create SQL to assure all points related to selected lines (code above) are included:
            $additionalPointsSQL = "";
        //    foreach($requiredPointsArr as $line_pnt_id => $ignored) {
        //        $additionalPointsSQL .= " OR pnt_id=$line_pnt_id";
        //    }

            if (!empty($requiredPointsArr)) {
                $additionalPointsSQL = " OR pnt_id IN (". implode(",", array_keys($requiredPointsArr)) . ")";
            }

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
                    . "AND pnt_lat > $minLat AND pnt_lat < $maxLat AND pnt_lng > $minLng AND pnt_lng < $maxLng "
                    .$zoomRestrictSQL
                    .$perspectiveRestrictSQL
                    .$tagPointRestrictSQL
                    .$identifierPointRestrictSQL
                    .$additionalPointsSQL ;
        } else {
            $sql  = "SELECT pnt_id, pnt_name, pnt_kind, pnt_lat, pnt_lng, pnt_visible, pnt_dflt_short, pnt_promote, pkind_low, pkind_high, pkind_zindex, psum_pnt_name, psum_short, " . $imgSelect . ", pmeta_loc_accuracy, "
                    . "COALESCE(img_counts.img_count, 0) AS img_count "
                    . "FROM points " 
                    . "LEFT JOIN pkinds ON pkind_id=pnt_kind "
                    . $imgJoins
                    . "LEFT JOIN pmetadata ON pnt_id=pmeta_pnt_id "
                    . "LEFT JOIN (SELECT pil_pnt, COUNT(*) AS img_count FROM pnt_img_lnk JOIN images ON img_id = pil_img AND img_hide = 0 AND img_path <> '' " . $tagImgStrictSQL . "GROUP BY pil_pnt) img_counts ON img_counts.pil_pnt = pnt_id "
                    . "LEFT JOIN psummaries ON pnt_id=psum_pnt_id AND psum_lang='".$lng."' "
                    . "WHERE pnt_hide=0 "
                    . $focusPointRestrictSQL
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

}
