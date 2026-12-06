-- Structured external identifiers; see IDENTIFIERS.md.
-- Two tables: a type table (one row per identifier type — pattern,
-- URI derivation, notation and RDF relation are data, not code) and a
-- value table (point × type × value). The pattern/rule payloads are
-- seeded by bin/migrate_extids.php, which reads them verbatim from the
-- legacy normalizer classes — keeping them out of this file avoids
-- double-escaping regexes through JSON and SQL string literals.

CREATE TABLE IF NOT EXISTS extid_types (
    ext_id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ext_key           VARCHAR(31)  NOT NULL,            -- unique key = tag prefix = perspective key ('livius')
    ext_label         VARCHAR(63)  NOT NULL,            -- display name in the UI
    ext_patterns      TEXT         NULL,                -- JSON: valid_url/valid_tag/valid_id + url_to_tag/tag_to_url/url_to_id/id_to_url
    ext_example       VARCHAR(127) NULL,                -- sample value for input placeholder and admin test field
    ext_notation      VARCHAR(63)  NULL,                -- short display template with {id}; NULL → 'key:id' ('RIB {id}' → 'RIB 159')
    ext_uri_template  VARCHAR(255) NULL,                -- canonical IRI template with {id} placeholder; NULL → derived display URL is used
    ext_rdf_predicate VARCHAR(255) NULL,                -- e.g. skos:exactMatch; NULL + no URI → sdo:identifier PropertyValue route
    ext_status        ENUM('input','display','inactive') NOT NULL DEFAULT 'input',
    ext_sort          SMALLINT     NOT NULL DEFAULT 0,
    UNIQUE KEY uq_ext_key (ext_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS pnt_extid_lnk (
    pxl_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pxl_pnt   INT UNSIGNED NOT NULL,                    -- points.pnt_id
    pxl_type  INT UNSIGNED NOT NULL,                    -- extid_types.ext_id
    pxl_value VARCHAR(255) NOT NULL,                    -- canonical id form ('12345', 'Q1636859', 'place=rome/rome-photos')
    pxl_norm  VARCHAR(255) NOT NULL,                    -- normalized value for dedupe/compare
    pxl_added DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pxl (pxl_pnt, pxl_type, pxl_norm),
    KEY idx_pxl_type (pxl_type, pxl_pnt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
