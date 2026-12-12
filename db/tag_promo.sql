-- tags.tag_promo: admin toggle to promote a tag in the homepage promo
-- box (between the selection and the highlights). Off by default.
-- Idempotent for existing installs.
ALTER TABLE tags
    ADD COLUMN IF NOT EXISTS tag_promo TINYINT(1) NOT NULL DEFAULT 0;
