-- MySQL 5.7 / u1677858_1c. API v9 uses existing snapshots; no DDL or data rewrite.
-- Verify before/after API upload. No changes to codes, hashes, versions or reserves.
SELECT t.template_guid,t.name,v.template_version,
       JSON_EXTRACT(v.metadata_json,'$[7]') AS group_guid,
       JSON_EXTRACT(v.metadata_json,'$[9]') AS version_exclusions
FROM promo_templates t JOIN promo_template_versions v ON v.template_guid=t.template_guid
ORDER BY t.name,v.template_version;
SELECT template_guid,template_version,COUNT(*) AS codes
FROM promo_codes GROUP BY template_guid,template_version;
-- promo_group_policies intentionally stays intact but API v9 never reads/writes it.
