<?php

namespace Vici\API;

use PDO;
use Vici\Session\Session;
use Vici\DB\DBConnector;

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
        $centerLng = $minLng + ($maxLng - $minLng) / 2;
        // strongly prefer points close to the map center, but keep a light
        // random element: squaring the distance makes far points win much
        // less often (2× farther ≈ 12.5% chance), while nearby points still
        // shuffle randomly
        $orderby = "POW(distance, 2) * RAND()";
        $coords = isset($_GET['focus']) ? explode(",", $_GET['focus']) : [];
        if (count($coords) === 2) {
            $centerLat = (float)$coords[0];
            $centerLng = (float)$coords[1];
            $orderby = "distance";
        }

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
        if (isset($_GET['tag']) && (int)$_GET['tag'] > 0) {
            $extraSQL .= ' AND pnt_id IN (SELECT ptl_pnt FROM pnt_tag_lnk WHERE ptl_tag = ' . (int)$_GET['tag'] . ')';
            $useZoomRestriction = false;
        }

        //  A 'perspective' shows only markers that have a specified external identifier.
        //  Links to the related external site are added to the output. 
        //  Perspectives are only applied when a boundary / zoom based subset is requested.
        $perspective = (isset($_GET['perspective']) ? $_GET['perspective'] : '');
        $perspectivePointJoinSQL = ($perspective ? " LEFT JOIN pmetadata ON pnt_id=pmeta_pnt_id " : "");

        // TODO some stuff similar to geojson.php, should move to NormalizersIndex

        // set specific (SQL) modifiers for when using a perspective: 
        $perspectiveArr = array ( 
            ''         => array ( "",                         "",                          ""),
            'pleiades' => array ( " AND pmeta_pleiades > 0 ", ", pmeta_pleiades AS extid ", "http://pleiades.stoa.org/places/$1"),
            'livius'   => array ( " AND pmeta_livius > '' ",  ", pmeta_livius AS extid ",   "http://livius.org/place/$1"),
            'mithraeum'=> array ( " AND pmeta_mithraeum > '' ",  ", pmeta_mithraeum AS extid ",   "http://livius.org/place/$1"),
            'romaq'    => array ( " AND pmeta_romaq > 0 ",    ", pmeta_romaq AS extid ",    "http://romaq.org/the-project/aqueducts/article/$1"),
            'dare'     => array ( " AND pmeta_dare > 0 ",     ", pmeta_dare AS extid ",     "https://dh.gu.se/dare/#/atlas/places/$1")
        );
        if (!isset($perspectiveArr[$perspective])) {
            $perspective = '';
            $perspectivePointJoinSQL = "";
        }
        $perspectiveRestrictSQL = $perspectiveArr[$perspective][0];
        $perspectiveSelectSQL   = $perspectiveArr[$perspective][1];
        $perspectiveLinkTempl   = $perspectiveArr[$perspective][2];

        // . "(POW($centerLat - pnt_lat, 2) + POW(($centerLng - pnt_lng)*1.6, 2))/(pkind_zindex + 40*pnt_promote) AS distance "

        $zoomRestrictSQL = $useZoomRestriction ? "AND (pkind_low <= :zoom) " : '';

        $sql  = "SELECT pnt_id, pnt_name, pnt_lng, pnt_lat, pnt_kind, pnt_dflt_short, pkind_zindex, psum_pnt_name, psum_short, img_path, "
                . "6371*acos(GREATEST(-1,LEAST(1,cos(radians(:clat1))*cos(radians(pnt_lat))*cos(radians(pnt_lng)-radians(:clng))+sin(radians(:clat2))*sin(radians(pnt_lat))))) AS distance "
                . $perspectiveSelectSQL
                . "FROM points "
                . "LEFT JOIN psummaries ON pnt_id = psum_pnt_id AND psum_lang = :lang "
                . "LEFT JOIN pkinds ON pkinds.pkind_id=points.pnt_kind "
                . "LEFT JOIN pnt_img_lnk ON pnt_id=pil_pnt AND pil_dflt=1 "
                . "LEFT JOIN images ON pil_img=img_id AND img_hide=0 "
                . $perspectivePointJoinSQL
                . "WHERE (pnt_lat > :minlat) AND (pnt_lat < :maxlat) AND (pnt_lng > :minlng) AND (pnt_lng < :maxlng) "
                .      "AND (pnt_hide=0) " . $zoomRestrictSQL
                .      "AND ((pnt_promote=1) OR (pil_dflt=1)) "
                .      "AND pnt_id != :exclude "
                .      $extraSQL
                .      $perspectiveRestrictSQL
                .  "GROUP BY pnt_id "
                .  "ORDER BY $orderby ASC "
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
            $kind = $row['pnt_kind'];
            // $fullUrl = $perspective 
            //     ? str_replace('$1', str_replace('=', '/', $row['extid']), $perspectiveLinkTempl) 
            //     : ViciCommon::$url_base.$row['pnt_id']."/".ViciCommon::urlencodeVici(str_replace(' ', '_', $row['pnt_name'])).$lng->getLangGET('?');

            $fullUrl =  $this->session->getViciBase() . '/vici/' . $row['pnt_id'] . '/' ;

            $kindStr = $row['pnt_kind'];

            // output
            echo $sepx."  {\"type\": \"Feature\",\n"; 
            echo "   \"geometry\": {\"type\": \"Point\", \"coordinates\": [".$row['pnt_lng'].", ".$row['pnt_lat']."]},\n";
            echo "   \"properties\": {\"id\": ".$row['pnt_id'].", \"url\": \"".$fullUrl."\", \"title\": ".json_encode($name).", \"kind\": $kindStr, \"summary\": ".json_encode($short).", \"img\": ".json_encode($row['img_path'])."}\n";
            echo "  }";
            $sepx=",\n";
        };
        echo "\n]}";	

    }

}