<?php
declare(strict_types=1);
// Only called by authenticated cashier endpoints. Same hash namespace as site.
function cashierRegistrationShop($value): ?string {
    if (!is_string($value)||!preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i',$value)||strtolower($value)==='00000000-0000-0000-0000-000000000000') return null;
    return strtolower($value);
}
function cashierRegistrationCode(string $pepper): array {
    $code=str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT);
    return [$code,hash_hmac('sha256','link-v3:'.$code,$pepper,true)];
}
