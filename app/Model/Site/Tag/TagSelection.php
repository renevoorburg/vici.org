<?php

namespace Vici\Model\Site\Tag;

/** Shared SQL for tag pages and their map feeds. Callers filter hidden points. */
final class TagSelection
{
    public static function siteIds(int $tagId): string
    {
        return "SELECT site_id FROM (
                    SELECT ptl_pnt AS site_id FROM pnt_tag_lnk WHERE ptl_tag = $tagId
                    UNION
                    SELECT pil_pnt FROM img_tag_lnk
                    JOIN images ON img_id = itl_img
                    JOIN pnt_img_lnk ON pil_img = img_id
                    WHERE itl_tag = $tagId AND img_hide = 0 AND img_path <> ''
                ) tag_sites";
    }

    /** Only directly tagged places can contribute untagged photos. */
    public static function imageFilter(int $tagId, bool $strict): string
    {
        $tagged = "pil_img IN (SELECT itl_img FROM img_tag_lnk WHERE itl_tag = $tagId)";
        if ($strict) {
            return $tagged;
        }
        return "($tagged OR pil_pnt IN (SELECT ptl_pnt FROM pnt_tag_lnk WHERE ptl_tag = $tagId))";
    }

    public static function highlightFilter(int $tagId): string
    {
        return "(pnt_promote = 1 OR EXISTS (
                    SELECT 1 FROM pnt_img_lnk
                    JOIN images ON img_id = pil_img
                    WHERE pil_pnt = pnt_id AND (pil_dflt = 1 OR
                        (img_hide = 0 AND img_path <> '' AND " . self::imageFilter($tagId, true) . "))
                ))";
    }

    /** Prefer a matching photo, falling back to the default only for non-strict tags. */
    public static function imagePath(int $tagId, bool $strict): string
    {
        $eligible = $strict ? 'it.itl_img IS NOT NULL' : '(it.itl_img IS NOT NULL OR pl.pil_dflt = 1)';
        return "(SELECT i.img_path FROM pnt_img_lnk pl
                 JOIN images i ON i.img_id = pl.pil_img AND i.img_hide = 0 AND i.img_path <> ''
                 LEFT JOIN img_tag_lnk it ON it.itl_img = pl.pil_img AND it.itl_tag = $tagId
                 WHERE pl.pil_pnt = pnt_id AND $eligible
                 ORDER BY it.itl_img IS NULL, pl.pil_dflt DESC, pl.pil_img LIMIT 1)";
    }
}
