-- Drop the redundant pxl_norm (always LOWER(pxl_value)): uniqueness moves
-- to pxl_value itself, whose utf8mb4_general_ci collation already dedupes
-- case-insensitively. Deploy together with the code that stops writing
-- pxl_norm (SiteRepository::saveExtIds). Idempotent.
ALTER TABLE pnt_extid_lnk
    ADD UNIQUE KEY IF NOT EXISTS uq_pxl_value (pxl_pnt, pxl_type, pxl_value),
    DROP INDEX IF EXISTS uq_pxl,
    DROP COLUMN IF EXISTS pxl_norm;
