<?php
declare(strict_types=1);
require_once __DIR__.'/loyalty_registration_code.php';
// Test stage: cashier confirms the candidate exists in its local 1C database.
// Tokens share the existing link-code table and hash namespace to prevent collisions.
// An all-node RIB readiness protocol is still required before production rollout.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors','0');
function newCardReply(int $status,array $body): void {
    http_response_code($status);
    echo json_encode($body,JSON_UNESCAPED_UNICODE);
    exit;
}
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') newCardReply(405,['ok'=>false,'error'=>'method']);
    $cfg=require __DIR__.'/config.php';
    $key=$cfg['loyalty_cashier_key']??'';
    $pepper=$cfg['loyalty_link_pepper']??'';
    if (!is_string($key)||strlen($key)<32||$key==='REPLACE_WITH_RANDOM_SECRET_KEY'||
        !hash_equals($key,$_SERVER['HTTP_X_API_KEY']??'')) newCardReply(403,['ok'=>false,'error'=>'auth']);
    if (!is_string($pepper)||strlen($pepper)<32||$pepper==='REPLACE_WITH_RANDOM_SECRET_KEY'||$pepper===$key)
        newCardReply(500,['ok'=>false,'error'=>'configuration']);
    $raw=file_get_contents('php://input',false,null,0,4097);
    if ($raw===false||strlen($raw)>4096) newCardReply(413,['ok'=>false,'error'=>'size']);
    $d=json_decode($raw,true);
    if (!is_array($d)||!in_array($d['action']??'', ['candidate','issue'],true))
        newCardReply(400,['ok'=>false,'error'=>'request']);
    if ($d['action']==='issue') {
        $guid=$d['card_guid']??null;$barcode=$d['barcode']??null;
        $shop=cashierRegistrationShop($d['shop_guid']??null);
        if (!$shop) newCardReply(400,['ok'=>false,'error'=>'shop_required']);
        if (!is_string($guid)||!preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i',$guid)||
            !is_string($barcode)||!preg_match('/\A78236527777[0-9]{5}\z/',$barcode))
            newCardReply(400,['ok'=>false,'error'=>'request']);
    }
    $pdo=new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',$cfg['username'],$cfg['password'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->exec("SET time_zone = '+00:00'");
    $sql="SELECT c.id,c.card_guid,c.barcode
        FROM loyalty_card_reserve r JOIN loyalty_cards_1c c ON c.id=r.card_id
        WHERE r.state IN ('pending','ready') AND c.user_id IS NULL AND c.owner_guid IS NULL
          AND c.is_active=0 AND c.card_number=c.barcode
          AND NOT EXISTS (SELECT 1 FROM loyalty_link_codes t WHERE t.card_id=c.id AND t.consumed_at IS NULL AND t.expires_at>NOW())
        ORDER BY c.barcode,c.id LIMIT 1";
    if ($d['action']==='candidate') {
        $c=$pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
        if (!$c) newCardReply(409,['ok'=>false,'error'=>'no_cards']);
        newCardReply(200,['ok'=>true,'card_guid'=>$c['card_guid'],'barcode'=>$c['barcode']]);
    }
    if ((int)$pdo->query("SELECT GET_LOCK('pivland_new_card_issue',5)")->fetchColumn()!==1)
        newCardReply(503,['ok'=>false,'error'=>'busy']);
    // Free expired short codes before locking a candidate. The audit log is separate.
    $pdo->exec('DELETE FROM loyalty_link_codes WHERE expires_at<=NOW()');
    $pdo->beginTransaction();
    $c=$pdo->query($sql.' FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
    if (!$c||strtolower($c['card_guid'])!==strtolower($guid)||$c['barcode']!==$barcode) {
        $pdo->rollBack();newCardReply(409,['ok'=>false,'error'=>'candidate_changed']);
    }
    $id=(int)$c['id'];
    $q=$pdo->prepare("SELECT COUNT(*) FROM loyalty_link_log WHERE event_type='new_card_code' AND created_at>=DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
    $q->execute();
    if ((int)$q->fetchColumn()>=30) {
        $pdo->rollBack();newCardReply(429,['ok'=>false,'error'=>'issue_limit']);
    }
    $q=$pdo->prepare('DELETE FROM loyalty_link_codes WHERE card_id=? AND (consumed_at IS NOT NULL OR expires_at<=NOW())');
    $q->execute([$id]);
    $q=$pdo->prepare('INSERT INTO loyalty_link_codes(card_id,code_hash,owner_guid,shop_guid,expires_at) VALUES (?,?,?,?,DATE_ADD(NOW(),INTERVAL 15 MINUTE))');
    $inserted=false;
    for ($i=0;$i<12;$i++) {
        [$code,$hash]=cashierRegistrationCode($pepper);
        // Zero owner GUID marks a new-card token; old card linking rejects it.
        try {$q->execute([$id,$hash,'00000000-0000-0000-0000-000000000000',$shop]);$inserted=true;break;}
        catch(PDOException $e){if ((int)($e->errorInfo[1]??0)!==1062) throw $e;}
    }
    if (!$inserted) {$pdo->rollBack();newCardReply(503,['ok'=>false,'error'=>'try_again']);}
    $q=$pdo->prepare("UPDATE loyalty_card_reserve SET state='ready',ready_at=COALESCE(ready_at,NOW()) WHERE card_id=? AND state IN ('pending','ready')");
    $q->execute([$id]);
    $q=$pdo->prepare("INSERT INTO loyalty_link_log(card_id,event_type) VALUES (?,'new_card_code')");
    $q->execute([$id]);
    $pdo->commit();
    $pdo->query("SELECT RELEASE_LOCK('pivland_new_card_issue')");
    newCardReply(200,['ok'=>true,'code'=>$code,'expires_in'=>900]);
} catch(Throwable $e) {
    if(isset($pdo)&&$pdo->inTransaction()) $pdo->rollBack();
    error_log('new card code failed: '.get_class($e));
    newCardReply(500,['ok'=>false,'error'=>'server']);
}
