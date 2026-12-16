<?php
/** Internal filesystem integration only; there is no public reward endpoint. */
function rewardSite(array $cfg): PDO {
    static $site;
    if ($site instanceof PDO) return $site;
    // Both virtual hosts are siblings in the hosting account's www directory.
    // Override only in the private, deployed API config if the layout differs.
    $path=$cfg['purchase_rewards_site_path']??dirname(__DIR__,2).'/app.pivland.ru/new4';
    if (!is_string($path)||!is_readable($path.'/pass.php')||!is_readable($path.'/loyalty_progress.php'))
        throw new RuntimeException('Reward site not installed');
    $root=$path;
    while (basename($root)!=='www' && dirname($root)!==$root) $root=dirname($root);
    if (basename($root)!=='www'||!is_readable(dirname($root).'/private/pass.php'))
        throw new RuntimeException('Reward site config unavailable');
    require_once $path.'/pass.php';
    require_once $path.'/lottery.php';
    require_once $path.'/loyalty_progress.php';
    if (DB_NAME!=='u1677858_pivland_app') throw new RuntimeException('Unexpected reward database');
    $site=lottery_db();
    return $site;
}
function rewardSyncUser(array $cfg,PDO $exchange,int $uid): void {
    if ($uid<=0) return;
    $site=rewardSite($cfg);
    loyalty_progress_sync($site,$exchange,$uid);
}
function rewardReceiptUsers(PDO $exchange,string $receiptGuid): array {
    $q=$exchange->prepare('SELECT DISTINCT c.user_id FROM loyalty_receipts r JOIN loyalty_cards_1c c
        ON c.card_guid COLLATE utf8mb4_unicode_ci=r.card_guid COLLATE utf8mb4_unicode_ci
        AND (c.owner_guid COLLATE utf8mb4_unicode_ci <=> r.owner_guid COLLATE utf8mb4_unicode_ci)
        WHERE r.receipt_guid=? AND c.is_active=1 AND c.user_id IS NOT NULL');
    $q->execute([$receiptGuid]);
    return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
}
function rewardSyncCode(array $cfg,PDO $exchange,string $code): ?int {
    $q=$exchange->prepare("SELECT user_id FROM promo_codes WHERE code=? AND site_managed=1 AND promo_type IN ('gift','gift_group')");
    $q->execute([$code]); $uid=(int)$q->fetchColumn();
    if ($uid<=0) return null;
    $site=rewardSite($cfg);
    $q=$site->prepare("SELECT 1 FROM loyalty_reward_claims WHERE user_id=? AND promo_code=? AND status='issued' LIMIT 1");
    $q->execute([$uid,$code]);
    if ($q->fetchColumn()) loyalty_progress_sync($site,$exchange,$uid);
    return $uid;
}
