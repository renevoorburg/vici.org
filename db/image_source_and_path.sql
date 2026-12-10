-- Long Wikimedia Commons source URLs and long sluggified filenames can exceed
-- the previous 255-character limits. imgd_source is purely textual metadata,
-- and img_path is a URL/path stored in the database, so both can be widened
-- safely without affecting indexes.

ALTER TABLE img_data MODIFY imgd_source TEXT;
ALTER TABLE images MODIFY img_path VARCHAR(512);
