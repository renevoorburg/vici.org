-- Optional theme-page title per language (TAGS.md). When set, the admin
-- uses it as the heading of /tag/{slug} instead of the tag label itself.
-- NULL keeps the label as the heading.
ALTER TABLE tag_labels
    ADD COLUMN IF NOT EXISTS tl_title VARCHAR(255) NULL DEFAULT NULL AFTER tl_slug;
