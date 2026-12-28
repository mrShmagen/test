# Test registration v3
 
1. Pause code issuance. Run `1c/loyalty_registration_v3.sql` once in the test loyalty schema; it invalidates only unused legacy codes.
2. Upload updated `loyalty_new_card_api.php`, `loyalty_link_api.php` and new `loyalty_registration_code.php` to the test cashier API. Preserve the private API configuration and secret.
3. Replace the changed procedures in the RMK form extension using `1c/НоваяКартаРМК.txt` and `1c/ПривязкаКартыРМК.txt` or the consolidated extension module. Preserve local cashier API key; do not overwrite it with the placeholder. Update all test RIB nodes using the existing extension deployment procedure.
4. Existing buttons work unchanged. The new card command calls the server with the current `Объект.ТорговыйОбъект`; the issue request includes its GUID. No phone prompt. A four-digit code is generated as text so leading zeroes survive. The old status call stays compatible.
5. Map all retail object GUIDs in site Admin > Shops; apply site DB migration and test. Issuing a code alone does not create a site account.
