<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors','0');
function receiptReply(int $status,array $body): void {
    http_response_code($status); echo json_encode($body,JSON_UNESCAPED_UNICODE); exit;
}
function receiptText(array $d,string $k,int $max,bool $required=false): ?string {
    $v=$d[$k]??null;
    if ($v===null||$v==='') {if ($required) throw new InvalidArgumentException($k);return null;}
    if (!is_string($v)||!preg_match('/\A[^\p{C}]{1,'.$max.'}\z/u',$v)) throw new InvalidArgumentException($k);
    return $v;
}
function receiptGuid(array $d,string $k,bool $required=false): ?string {
    $v=receiptText($d,$k,36,$required);
    if ($v!==null&&(!preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i',$v)||$v==='00000000-0000-0000-0000-000000000000')) throw new InvalidArgumentException($k);
    return $v===null?null:strtolower($v);
}
function receiptMoney(array $d,string $k): string {
    $v=$d[$k]??null;
    if (!is_numeric($v)||!is_finite((float)$v)||abs((float)$v)>9999999999999.99) throw new InvalidArgumentException($k);
    return number_format((float)$v,2,'.','');
}
function receiptFlag(array $d,string $k): int {
    $v=$d[$k]??null;
    if(!in_array($v,[0,1,true,false],true)) throw new InvalidArgumentException($k);
    return (int)$v;
}
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') receiptReply(405,['ok'=>false,'error'=>'method']);
    $cfg=require __DIR__.'/config.php';
    $key=$cfg['loyalty_receipts_key']??'';
    if (!is_string($key)||strlen($key)<32||$key==='REPLACE_WITH_RANDOM_SECRET_KEY'||!hash_equals($key,$_SERVER['HTTP_X_API_KEY']??'')) receiptReply(403,['ok'=>false,'error'=>'auth']);
    $raw=file_get_contents('php://input',false,null,0,131073);
    if ($raw===false||strlen($raw)>131072) receiptReply(413,['ok'=>false,'error'=>'size']);
    $d=json_decode($raw,true);
    if (!is_array($d)||($d['action']??'')!=='upsert_receipt') throw new InvalidArgumentException('action');
    $date=receiptText($d,'receipt_date',19,true);
    // Normalize both ISO and localized 1C dates, including single-digit hours.
    if (preg_match('/\A(\d{1,2})\.(\d{1,2})\.(\d{4}) (\d{1,2}):(\d{1,2}):(\d{1,2})\z/',$date,$m)) {
        [$day,$month,$year,$hour,$minute,$second]=array_map('intval',array_slice($m,1));
    } elseif (preg_match('/\A(\d{4})-(\d{1,2})-(\d{1,2}) (\d{1,2}):(\d{1,2}):(\d{1,2})\z/',$date,$m)) {
        [$year,$month,$day,$hour,$minute,$second]=array_map('intval',array_slice($m,1));
    } else {
        throw new InvalidArgumentException('receipt_date');
    }
    if ($year<1000 || !checkdate($month,$day,$year) || $hour>23 || $minute>59 || $second>59)
        throw new InvalidArgumentException('receipt_date');
    $date=sprintf('%04d-%02d-%02d %02d:%02d:%02d',$year,$month,$day,$hour,$minute,$second);
    $fields=['receipt_guid','receipt_number','receipt_date','card_guid','card_number','owner_guid','owner_name','store_guid','store_name','bonus_accrued','bonus_spent','total_amount','tobacco_amount','is_return','is_cancelled'];
    $row=[receiptGuid($d,'receipt_guid',true),receiptText($d,'receipt_number',50),$date,receiptGuid($d,'card_guid',true),receiptText($d,'card_number',100),receiptGuid($d,'owner_guid'),receiptText($d,'owner_name',255),receiptGuid($d,'store_guid',true),receiptText($d,'store_name',150,true),receiptMoney($d,'bonus_accrued'),receiptMoney($d,'bonus_spent'),receiptMoney($d,'total_amount'),receiptMoney($d,'tobacco_amount'),receiptFlag($d,'is_return'),receiptFlag($d,'is_cancelled')];
    $pdo=new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',$cfg['username'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    // Versioned snapshots: an older retry must never resurrect a cancelled receipt.
    $revision=$d['receipt_revision']??0;
    if (!is_int($revision)||$revision<0||$revision>9007199254740991) throw new InvalidArgumentException('receipt_revision');
    $original=receiptGuid($d,'original_receipt_guid');
    if ($original!==null&&($row[13]!==1||$original===$row[0])) throw new InvalidArgumentException('original_receipt_guid');
    // Keep old senders working until the migration is installed.
    $versioned=(bool)$pdo->query("SHOW COLUMNS FROM loyalty_receipts LIKE 'receipt_revision'")->fetch();
    if (!$versioned&&($revision>0||$original!==null)) receiptReply(503,['ok'=>false,'error'=>'migration_required']);
    if ($versioned) {
        $fields[]='original_receipt_guid'; $row[]=$original;
    }
    // Optional authenticated item payload. Older senders remain compatible.
    if (array_key_exists('items',$d)) {
        if (!is_array($d['items'])||count($d['items'])>1000) throw new InvalidArgumentException('items');
        $items=[];
        foreach($d['items'] as $item) {
            if (!is_array($item)) throw new InvalidArgumentException('items');
            $code=trim(receiptText($item,'code',100,true));
            if ($code==='') throw new InvalidArgumentException('items.code');
            $qty=$item['quantity']??null;
            if (!is_numeric($qty)||!is_finite((float)$qty)||abs((float)$qty)>1000000) throw new InvalidArgumentException('items.quantity');
            if ((float)$qty>0) $items[]=['code'=>$code,'quantity'=>(float)$qty];
        }
        // Do not break existing receipt export before the separate SQL migration.
        if ($pdo->query("SHOW COLUMNS FROM loyalty_receipts LIKE 'lottery_items_json'")->fetch()) {
            $fields[]='lottery_items_json';
            $row[]=json_encode($items,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        }
    }
    if ($versioned) { $fields[]='receipt_revision'; $row[]=$revision; }
    $updates=[];
    foreach(array_slice($fields,1) as $f) {
        // MySQL evaluates assignments left-to-right: receipt_revision MUST be last.
        $updates[]=$f.'='.($versioned?'IF(VALUES(receipt_revision)>receipt_revision OR (VALUES(receipt_revision)=0 AND receipt_revision=0),VALUES('.$f.'),'.$f.')':'VALUES('.$f.')');
    }
    $q=$pdo->prepare('INSERT INTO loyalty_receipts ('.implode(',',$fields).') VALUES ('.implode(',',array_fill(0,count($fields),'?')).') ON DUPLICATE KEY UPDATE '.implode(',',$updates));
    $pdo->beginTransaction();
    $q->execute($row);
    if ($versioned&&$revision>0) {
        $audit=$pdo->prepare('INSERT INTO loyalty_receipt_history (receipt_guid,receipt_revision,payload_json) VALUES (?,?,?) ON DUPLICATE KEY UPDATE receipt_guid=receipt_guid');
        $audit->execute([$row[0],$revision,json_encode($d,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    }
    $pdo->commit();
    receiptReply(200,['ok'=>true,'receipt_guid'=>$row[0]]);
} catch(InvalidArgumentException $e) {
    receiptReply(400,['ok'=>false,'error'=>'invalid_field','field'=>$e->getMessage()]);
} catch(Throwable $e) {
    error_log('loyalty receipt import failed: '.get_class($e));
    receiptReply(500,['ok'=>false,'error'=>'server']);
}
