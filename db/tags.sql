-- Tags and theme pages; see TAGS.md.
-- A label identifies exactly one tag across all languages
-- (case-insensitively via utf8mb4_general_ci; enforced in application
-- code — within one tag, multiple languages may share the same label).
-- tl_slug is the effective URL slug; it defaults to the label and can be
-- overridden by an admin. It is globally unique because /tag/{slug}
-- carries no language — even sibling languages of one tag need distinct
-- slugs. A NULL slug means the language has no theme page URL. tl_text
-- holds the theme page HTML; a theme page exists for a language only
-- while tl_slug IS NOT NULL AND tl_text is non-empty AND tl_enabled=1.

CREATE TABLE IF NOT EXISTS tags (
    tag_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tag_predicate VARCHAR(255) NULL DEFAULT NULL,  -- chosen from tag_predicates
    tag_object VARCHAR(255) NULL DEFAULT NULL,     -- validated as URI by the admin UI
    tag_img_strict TINYINT(1) NOT NULL DEFAULT 0,  -- admin toggle: tag pages show only images carrying this tag
    tag_promo TINYINT(1) NOT NULL DEFAULT 0        -- admin toggle: promote in the homepage promo box
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- tag_img_strict: when on, /tag/{id} and /tag/{slug} only show images
-- that carry the tag themselves (highlights, slideshow, marker image,
-- og:image). Idempotent for existing installs.
ALTER TABLE tags
    ADD COLUMN IF NOT EXISTS tag_img_strict TINYINT(1) NOT NULL DEFAULT 0;

-- tag_promo: when on, the tag appears in the promo box on the homepage
-- between the selection and the highlights. Idempotent for existing
-- installs.
ALTER TABLE tags
    ADD COLUMN IF NOT EXISTS tag_promo TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS tag_predicates (
    tp_predicate VARCHAR(255) PRIMARY KEY,
    tp_note VARCHAR(255) NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO tag_predicates (tp_predicate, tp_note) VALUES
    ('https://schema.org/about', 'generic subject'),
    ('https://schema.org/additionalType', 'extra type/classification'),
    ('http://purl.org/dc/terms/subject', 'Dublin Core subject');

-- schema.org IRIs are emitted over https in the RDF export; repair rows
-- seeded or chosen before the https switch. tp_predicate is the PK, so
-- repoint tags first, then drop the http predicate rows (the INSERT
-- IGNORE above guarantees the https rows exist).
UPDATE tags SET tag_predicate = 'https://schema.org/about'
    WHERE tag_predicate = 'http://schema.org/about';
UPDATE tags SET tag_predicate = 'https://schema.org/additionalType'
    WHERE tag_predicate = 'http://schema.org/additionalType';
DELETE FROM tag_predicates
    WHERE tp_predicate IN ('http://schema.org/about', 'http://schema.org/additionalType');

CREATE TABLE IF NOT EXISTS tag_labels (
    tl_tag INT UNSIGNED NOT NULL,
    tl_lang VARCHAR(2) NOT NULL,
    tl_label VARCHAR(63) NOT NULL,
    tl_slug VARCHAR(63) NULL DEFAULT NULL,      -- effective URL slug; default = label; NULL = no theme page URL
    tl_title VARCHAR(255) NULL DEFAULT NULL,    -- optional theme page title; NULL = label is the heading
    tl_descr VARCHAR(255) NULL DEFAULT NULL,    -- optional short description
    tl_text MEDIUMTEXT NULL DEFAULT NULL,       -- theme page HTML for this language
    tl_enabled TINYINT(1) NOT NULL DEFAULT 0,   -- admin toggle: show the theme page
    tl_modified DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (tl_tag, tl_lang),
    UNIQUE KEY uq_tag_label_lang (tl_lang, tl_label),
    UNIQUE KEY uq_tag_slug (tl_slug),
    FULLTEXT KEY ft_tag_label (tl_label)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- slugs became nullable: clearing the slug of a language row removes the
-- theme page URL for that language and frees the slug for reuse (NULLs
-- never collide in the unique key). Idempotent for existing installs.
ALTER TABLE tag_labels MODIFY tl_slug VARCHAR(63) NULL DEFAULT NULL;

-- tl_title is the optional theme-page title; idempotent for existing
-- installs where the table already exists without the column.
ALTER TABLE tag_labels
    ADD COLUMN IF NOT EXISTS tl_title VARCHAR(255) NULL DEFAULT NULL AFTER tl_slug;

CREATE TABLE IF NOT EXISTS pnt_tag_lnk (
    ptl_tag INT UNSIGNED NOT NULL,
    ptl_pnt INT UNSIGNED NOT NULL,
    ptl_user INT UNSIGNED NOT NULL,
    ptl_added DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ptl_pnt, ptl_tag),
    KEY idx_ptl_tag (ptl_tag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- same shape as pnt_tag_lnk, for tags on images
CREATE TABLE IF NOT EXISTS img_tag_lnk (
    itl_tag INT UNSIGNED NOT NULL,
    itl_img INT UNSIGNED NOT NULL,
    itl_user INT UNSIGNED NOT NULL,
    itl_added DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (itl_img, itl_tag),
    KEY idx_itl_tag (itl_tag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
