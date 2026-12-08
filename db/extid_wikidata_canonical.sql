-- Wikidata: one canonical URI (http://www.wikidata.org/entity/Q…) for links,
-- JSON-LD sameAs and RDF alike. Input stays forgiving: wiki/ or entity/,
-- http(s), www./m. or bare host, a wikidata: tag or a bare q/Q number — all
-- reduce to the stored id 'Q123'. Regexes use # delimiters and [.] so the
-- statement needs no backslash escaping. Idempotent.
UPDATE extid_types SET
    ext_uri_template = 'http://www.wikidata.org/entity/{id}',
    ext_patterns = JSON_OBJECT(
        'valid_url',  '#^https?://(?:www[.]|m[.])?wikidata[.]org/(?:entity|wiki)/[Qq][1-9][0-9]*/?$#',
        'valid_tag',  '#^(?:wikidata:?(?:entity)?=?)?[Qq][1-9][0-9]*$#i',
        'valid_id',   '#^Q[1-9][0-9]*$#',
        'tag_to_id',  JSON_ARRAY('#^(?:wikidata:?(?:entity)?=?)?[Qq]([1-9][0-9]*)$#i', 'Q$1'),
        'url_to_tag', JSON_ARRAY('#^https?://(?:www[.]|m[.])?wikidata[.]org/(?:entity|wiki)/[Qq]([1-9][0-9]*)/?$#', 'wikidata:Q$1'),
        'tag_to_url', JSON_ARRAY('#^(?:wikidata:?(?:entity)?=?)?[Qq]([1-9][0-9]*)$#i', 'http://www.wikidata.org/entity/Q$1'),
        'url_to_id',  JSON_ARRAY('#^http://www[.]wikidata[.]org/entity/Q([1-9][0-9]*)$#', 'Q$1'),
        'id_to_url',  JSON_ARRAY('#^Q([1-9][0-9]*)$#', 'http://www.wikidata.org/entity/Q$1'),
        'html_pattern', '#^(?:[Qq][1-9][0-9]*|https?://.+)$#'
    )
WHERE ext_key = 'wikidata';
