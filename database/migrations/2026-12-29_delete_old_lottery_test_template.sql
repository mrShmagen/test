-- TEST ONLY: u1677858_1c; stop old 1C jobs, export the two template tables first.
-- Select and save NEW template in website admin BEFORE executing.
-- Never delete any code or shared policy; do not disable foreign key checks.
SET @old_guid='e7f228a9-f290-11f1-bbb0-3c64cfca2fe6';
START TRANSACTION;
SELECT template_guid,name,current_version,active_version FROM promo_templates
 WHERE template_guid=@old_guid FOR UPDATE;
-- Lock matching code range so concurrent insertion cannot bypass the check.
SELECT code FROM promo_codes WHERE template_guid=@old_guid FOR UPDATE;
-- Site selection must no longer point to this GUID (including welcome config).
SELECT setting_key,setting_value FROM u1677858_pivland_app.settings
 WHERE LOCATE(@old_guid,LOWER(setting_value))>0 FOR UPDATE;
SELECT id,gift_template_guid FROM u1677858_pivland_app.loyalty_levels
 WHERE gift_template_guid=@old_guid FOR UPDATE;
SET @safe_to_delete=(
  EXISTS(SELECT 1 FROM promo_templates WHERE template_guid=@old_guid)
  AND NOT EXISTS(SELECT 1 FROM promo_codes WHERE template_guid=@old_guid)
  AND NOT EXISTS(SELECT 1 FROM u1677858_pivland_app.settings WHERE LOCATE(@old_guid,LOWER(setting_value))>0)
  AND NOT EXISTS(SELECT 1 FROM u1677858_pivland_app.loyalty_levels WHERE gift_template_guid=@old_guid)
);
DELETE FROM promo_template_versions WHERE template_guid=@old_guid AND @safe_to_delete=1;
DELETE FROM promo_templates WHERE template_guid=@old_guid AND @safe_to_delete=1;
SELECT @safe_to_delete AS deleted_allowed,ROW_COUNT() AS deleted_templates;
COMMIT;
