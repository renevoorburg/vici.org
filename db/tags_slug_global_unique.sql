-- Follow-up for databases where db/tags.sql already ran before slugs
-- became globally unique. /tag/{slug} carries no language, so a slug must
-- identify exactly one label row across all languages — including sibling
-- languages of the same tag. Resolve any cross-language slug duplicates
-- manually before running this.
ALTER TABLE tag_labels
    DROP INDEX uq_tag_slug_lang,
    ADD UNIQUE KEY uq_tag_slug (tl_slug);
