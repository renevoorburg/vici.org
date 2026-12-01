-- Bounding-box lookups (Highlights.php, Images.php, GeoJSON.php) filter on
-- pnt_lat/pnt_lng, but the only composite index covering those columns
-- (dupidx) leads with pnt_name, so it cannot serve a lat/lng range scan.
-- Without this index every slideshow/highlight request scans either all
-- images (~44k) or all points of the matching kinds (~100k).
ALTER TABLE points
    ADD INDEX idx_points_latlng (pnt_lat, pnt_lng);
