<?php
declare(strict_types=1);
// Central 1C only. Pending cards are not available for customer issuance.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors','0');
function reserveReply(int $status,array $body): void {
    http_response_code($status);
    echo json_encode($body,JSON_UNESCAPED_UNICODE);
    exit;
}
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') reserveReply(405,['ok'=>false,'error'=>'method']);
    $cfg=require __DIR__.'/config.php';
    $key=$cfg['loyalty_import_key']??'';
    if (!is_string($key)||strlen($key)<32||$key==='REPLACE_WITH_RANDOM_SECRET_KEY'||
        !hash_equals($key,$_SERVER['HTTP_X_API_KEY']??'')) reserveReply(403,['ok'=>false,'error'=>'auth']);
    $raw=file_get_contents('php://input',false,null,0,524289);
    if ($raw===false||strlen($raw)>524288) reserveReply(413,['ok'=>false,'error'=>'size']);
    $d=json_decode($raw,true);
    if (!is_array($d)||!in_array($d['action']??'', ['status','upsert_reserve'],true))
        reserveReply(400,['ok'=>false,'error'=>'action']);
    $rows=[];
    if ($d['action']==='upsert_reserve') {
        $cards=$d['cards']??null;
        if (!is_array($cards)||!array_is_list($cards)||count($cards)<1||count($cards)>200)
            reserveReply(400,['ok'=>false,'error'=>'cards']);
        $guids=[];$barcodes=[];
        foreach ($cards as $c) {
            if (!is_array($c)) reserveReply(400,['ok'=>false,'error'=>'card']);
            $guid=$c['card_guid']??null;$barcode=$c['barcode']??null;
            $program=$c['loyalty_program']??null;
            if (!is_string($guid)||!preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i',$guid)||
                $guid==='00000000-0000-0000-0000-000000000000'||
                !is_string($barcode)||!preg_match('/\A78236527777[0-9]{5}\z/',$barcode)||
                ($c['card_number']??null)!==$barcode||!empty($c['owner_guid'])||
                !in_array($c['is_active']??null,[0,false],true)||
                !in_array($program,[null,'','Кешбэк'],true))
                reserveReply(400,['ok'=>false,'error'=>'invalid_reserve_card']);
            $guid=strtolower($guid);
            if (isset($guids[$guid])||isset($barcodes[$barcode]))
                reserveReply(400,['ok'=>false,'error'=>'duplicate_in_batch']);
            $guids[$guid]=true;$barcodes[$barcode]=true;
            $rows[]=[$guid,$barcode,$program===''?null:$program];
        }
    }
    $pdo=new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',$cfg['username'],$cfg['password'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->exec("SET time_zone = '+00:00'");
    if ($d['action']==='status') {
        $q=$pdo->query("SELECT
            COALESCE(SUM(r.state='pending' AND c.user_id IS NULL AND c.owner_guid IS NULL AND c.is_active=0),0) AS pending,
            COALESCE(SUM(r.state='ready' AND c.user_id IS NULL AND c.owner_guid IS NULL AND c.is_active=0),0) AS ready,
            COALESCE(SUM(r.state='issued'),0) AS issued,
            COALESCE(SUM(r.state='blocked'),0) AS blocked
            FROM loyalty_card_reserve r JOIN loyalty_cards_1c c ON c.id=r.card_id");
        $s=array_map('intval',$q->fetch(PDO::FETCH_ASSOC));
        $s['available']=$s['pending']+$s['ready']; // inventory only, not issuable count
        reserveReply(200,['ok'=>true]+$s);
    }
    // Serialize reserve imports. Existing card records and reserve state are never reset.
    if ((int)$pdo->query("SELECT GET_LOCK('pivland_loyalty_reserve_import',10)")->fetchColumn()!==1)
        reserveReply(503,['ok'=>false,'error'=>'busy']);
    $pdo->beginTransaction();
    $find=$pdo->prepare('SELECT id,card_guid,barcode,card_number,owner_guid,user_id,is_active FROM loyalty_cards_1c WHERE card_guid=? OR barcode=? OR card_number=? FOR UPDATE');
    $insert=$pdo->prepare('INSERT INTO loyalty_cards_1c(card_guid,card_number,barcode,loyalty_program,is_active) VALUES (?,?,?,?,0)');
    $getState=$pdo->prepare('SELECT state FROM loyalty_card_reserve WHERE card_id=? FOR UPDATE');
    $register=$pdo->prepare('INSERT INTO loyalty_card_reserve(card_id) VALUES (?)');
    $added=0;$existing=0;
    foreach ($rows as [$guid,$barcode,$program]) {
        $find->execute([$guid,$barcode,$barcode]);$matches=$find->fetchAll(PDO::FETCH_ASSOC);
        if (count($matches)>1) throw new DomainException('card_conflict');
        if (!$matches) {
            $insert->execute([$guid,$barcode,$barcode,$program]);$id=(int)$pdo->lastInsertId();
        } else {
            $c=$matches[0];$id=(int)$c['id'];
            if (strtolower($c['card_guid'])!==$guid||$c['barcode']!==$barcode||$c['card_number']!==$barcode)
                throw new DomainException('card_conflict');
            $getState->execute([$id]);$state=$getState->fetchColumn();
            if ($state!==false) {$existing++;continue;}
            if ($c['user_id']!==null||$c['owner_guid']!==null||(int)$c['is_active']!==0)
                throw new DomainException('not_empty_card');
        }
        $register->execute([$id]);$added++;
    }
    $pdo->commit();
    $pdo->query("SELECT RELEASE_LOCK('pivland_loyalty_reserve_import')");
    reserveReply(200,['ok'=>true,'count'=>count($rows),'added'=>$added,'existing'=>$existing]);
} catch (Throwable $e) {
    if(isset($pdo)&&$pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof DomainException) reserveReply(409,['ok'=>false,'error'=>$e->getMessage()]);
    error_log('reserve import failed: '.get_class($e));
    reserveReply(500,['ok'=>false,'error'=>'server']);
}
