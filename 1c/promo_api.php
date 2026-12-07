<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');

function reply(int $http, array $body): void {
    http_response_code($http);
    // Non-sensitive deployment marker: also visible on the normal GET method rejection.
    $body['api_revision']='site-managed-groups-v2-exclusions';
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fail(int $http, string $error, string $message): void {
    reply($http, ['ok'=>false,'error'=>$error,'message'=>$message]);
}
function success(string $state): void {
    reply(200, ['ok'=>true,'status'=>$state]);
}

// Old fixed-date metadata retains its original six-field shape and batch hash.
// New codes add [site_managed, product_group_guid, include_subgroups].
function promoFlag($v): int {
    if (!in_array($v,[true,false,0,1],true)) fail(400,'metadata','Некорректный логический параметр');
    return $v?1:0;
}
function promoDate($date): string {
    if (!is_string($date) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/',$date))
        fail(400,'date','Некорректная дата');
    [$y,$mo,$day]=array_map('intval',explode('-',$date));
    if ($y<1000 || !checkdate($mo,$day,$y)) fail(400,'date','Некорректная дата');
    return $date;
}
// Canonical sorted unique GUID list. Empty lists retain legacy metadata/hash.
function promoExclusions($value): array {
    if (!is_array($value) || array_values($value)!==$value)
        fail(400,'exclusions','Исключения должны быть списком GUID товаров');
    $result=[];
    foreach ($value as $guid) {
        if (!is_string($guid) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$guid)
            || $guid==='00000000-0000-0000-0000-000000000000')
            fail(400,'exclusions','Некорректный GUID исключенного товара');
        $result[strtolower($guid)]=true;
    }
    $result=array_keys($result);
    sort($result,SORT_STRING);
    return $result;
}
function promoStoredExclusions(array $row): array {
    if (!isset($row['excluded_product_guids'])) return [];
    $decoded=json_decode($row['excluded_product_guids'],true);
    if (!is_array($decoded)) throw new RuntimeException('Invalid stored exclusions');
    return promoExclusions($decoded);
}
function promoMetadata(array $d): ?array {
    if (!array_key_exists('metadata',$d)) return null;
    $m=$d['metadata'];
    if (!is_array($m)) fail(400,'metadata','Некорректные параметры промокода');
    $managed=promoFlag($m['site_managed']??false);
    $from=$m['valid_from']??null;
    $until=$m['valid_until']??null;
    if ($managed) {
        // Creation never assigns dates. The website is authoritative for dates
        // after allocation. A cashier may send null or its cached dates.
        if (($d['action']??'')!=='reserve' && ($from!==null || $until!==null))
            fail(400,'date','Для промокода сайта даты при создании не задаются');
        if (($from===null)!==($until===null)) fail(400,'date','Укажите обе даты или ни одной');
        if ($from!==null && promoDate($until)<promoDate($from)) fail(400,'date','Некорректный период действия');
        $from=$until=null;
    } else {
        $from=promoDate($from);$until=promoDate($until);
        if ($until<$from) fail(400,'date','Некорректный период действия');
    }
    $type=$m['promo_type']??'';
    $guid=null;$subgroups=0;$sku=null;$qty=null;$pct=null;
    if (in_array($type,['gift','gift_group'],true)) {
        $qty=$m['gift_quantity']??null;
        if (!is_numeric($qty) || !is_finite((float)$qty) || (float)$qty<=0 || (float)$qty>9999999.999
            || abs((float)$qty-round((float)$qty,3))>0.0000001)
            fail(400,'gift','Некорректное количество подарка');
        $qty=number_format((float)$qty,3,'.','');
        if ($type==='gift') {
            $sku=$m['product_sku']??'';
            if (!is_string($sku) || trim($sku)==='' || !preg_match('/\A[^\p{C}]{1,50}\z/u',$sku))
                fail(400,'gift','Некорректный код товара');
        } else {
            $guid=$m['product_group_guid']??'';
            if (!is_string($guid) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$guid)
                || $guid==='00000000-0000-0000-0000-000000000000')
                fail(400,'gift_group','Некорректный GUID группы номенклатуры');
            $guid=strtolower($guid);
            $subgroups=promoFlag($m['include_subgroups']??true);
        }
    } elseif ($type==='discount') {
        $pct=$m['discount_percent']??null;
        if (!is_numeric($pct) || !is_finite((float)$pct) || (float)$pct<=0 || (float)$pct>100
            || abs((float)$pct-round((float)$pct,2))>0.0000001)
            fail(400,'discount','Некорректный процент скидки');
        $pct=number_format((float)$pct,2,'.','');
    } else fail(400,'type','Некорректный тип промокода');
    $base=[$from,$until,$type,$pct,$sku,$qty];
    $excluded=promoExclusions($m['excluded_product_guids']??[]);
    if ($excluded && $type!=='gift_group') fail(400,'exclusions','Исключения допустимы только для подарка на выбор');
    if ($managed || $type==='gift_group') $base=array_merge($base,[$managed,$guid,$subgroups]);
    if ($excluded) $base[]=json_encode($excluded,JSON_UNESCAPED_SLASHES);
    return $base;
}
function promoStoredMetadata(array $row): array {
    $managed=(int)($row['site_managed']??0);
    $base=[$managed?null:$row['valid_from'],$managed?null:$row['valid_until'],$row['promo_type'],$row['discount_percent'],$row['product_sku'],$row['gift_quantity']];
    if ($managed || $row['promo_type']==='gift_group') {
        $base=array_merge($base,[$managed,$row['product_group_guid'],(int)$row['include_subgroups']]);
        $excluded=promoStoredExclusions($row);
        if ($excluded) $base[]=json_encode($excluded,JSON_UNESCAPED_SLASHES);
        return $base;
    }
    return $base;
}
function promoResponseMetadata(array $row): array {
    return [
        'site_managed'=>(bool)$row['site_managed'],
        'assigned'=>!(int)$row['site_managed'] || ((int)$row['user_id']>0 && $row['valid_from']!==null && $row['valid_until']!==null),
        'valid_from'=>$row['valid_from'],'valid_until'=>$row['valid_until'],
        'promo_type'=>$row['promo_type'],'discount_percent'=>$row['discount_percent'],
        'product_sku'=>$row['product_sku'],'gift_quantity'=>$row['gift_quantity'],
        'product_group_guid'=>$row['product_group_guid'],'include_subgroups'=>(bool)$row['include_subgroups'],
        'excluded_product_guids'=>promoStoredExclusions($row)
    ];
}
function promoInsertSql(?array $metadata,bool $single): string {
    if ($metadata===null) $sql='INSERT INTO promo_codes(code) VALUES (?)';
    elseif (count($metadata)===6) $sql='INSERT INTO promo_codes(code,valid_from,valid_until,promo_type,discount_percent,product_sku,gift_quantity) VALUES (?,?,?,?,?,?,?)';
    elseif (count($metadata)===9) $sql='INSERT INTO promo_codes(code,valid_from,valid_until,promo_type,discount_percent,product_sku,gift_quantity,site_managed,product_group_guid,include_subgroups) VALUES (?,?,?,?,?,?,?,?,?,?)';
    else $sql='INSERT INTO promo_codes(code,valid_from,valid_until,promo_type,discount_percent,product_sku,gift_quantity,site_managed,product_group_guid,include_subgroups,excluded_product_guids) VALUES (?,?,?,?,?,?,?,?,?,?,?)';
    return $sql.($single?' ON DUPLICATE KEY UPDATE code=code':'');
}

try {
    $cfg = require __DIR__.'/config.php';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405,'method','POST required');
    $key = $cfg['api_key'];
    if (strlen($key)<32 || $key==='REPLACE_WITH_RANDOM_SECRET_KEY' ||
        !hash_equals($key, $_SERVER['HTTP_X_API_KEY'] ?? ''))
        fail(403,'auth','Ошибка авторизации');
    $raw = file_get_contents('php://input', false, null, 0, 65537);
    if (strlen($raw)>65536) fail(413,'size','Запрос слишком большой');
    $d = json_decode($raw, true);
    if (!is_array($d)) fail(400,'json','Некорректный JSON');
    $action = $d['action'] ?? '';
    $code = $d['code'] ?? '';
    $token = $d['reservation_id'] ?? '';
    if (!is_string($action) || !in_array($action,['create','create_batch','status','reserve','release','redeem'],true))
        fail(400,'action','Неизвестная операция');
    if ($action!=='create_batch' && (!is_string($code) || !preg_match('/\A[\p{Lu}\p{N}_-]{1,10}\z/u',$code)))
        fail(400,'code','Некорректный промокод');
    if (in_array($action,['reserve','release','redeem'],true) &&
        (!is_string($token) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$token)))
        fail(400,'token','Некорректный идентификатор резерва');
    $pdo = new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',
        $cfg['username'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $metadata=in_array($action,['create','create_batch','reserve'],true) ? promoMetadata($d) : null;
    // Deploy safely before the additive SQL migration: legacy clients still work.
    $columns=$pdo->query('SHOW COLUMNS FROM promo_codes')->fetchAll(PDO::FETCH_COLUMN);
    $extended=!array_diff(['site_managed','product_group_guid','include_subgroups','user_id'],$columns);
    if ($metadata!==null && count($metadata)>6 && !$extended)
        fail(503,'migration_required','Выполните SQL обновления промокодов');
    $hasExclusions=in_array('excluded_product_guids',$columns,true);
    if ($metadata!==null && count($metadata)>9 && !$hasExclusions)
        fail(503,'migration_required','Выполните SQL добавления исключений');
    if ($action==='create_batch') {
        $id=$d['batch_id'] ?? '';
        $codes=$d['codes'] ?? null;
        if (!is_string($id) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$id))
            fail(400,'batch_id','Некорректный идентификатор партии');
        $id=strtolower($id);
        if (!is_array($codes) || count($codes)<1 || count($codes)>1000 || array_keys($codes)!==range(0,count($codes)-1))
            fail(400,'batch_size','Допустимо от 1 до 1000 кодов в партии');
        foreach ($codes as $c) {
            if (!is_string($c) || !preg_match('/\A[A-Z0-9]{1,10}\z/',$c))
                fail(400,'code','Некорректный код в партии');
        }
        if (count(array_unique($codes,SORT_STRING))!==count($codes))
            fail(400,'duplicates','Повторяющиеся коды внутри партии');
        sort($codes,SORT_STRING);
        $legacyHash=hash('sha256',json_encode($codes));
        $hash=$metadata===null ? $legacyHash : hash('sha256',json_encode([$codes,$metadata],JSON_UNESCAPED_UNICODE));
        $pdo->beginTransaction();
        // Serialize retries by the same batch ID. A committed row always means
        // that every code in this batch was inserted in the same transaction.
        $q=$pdo->prepare('INSERT INTO promo_batches(batch_id,payload_hash,code_count) VALUES (?,?,?) ON DUPLICATE KEY UPDATE batch_id=batch_id');
        $q->execute([$id,$hash,count($codes)]);
        $new=$q->rowCount()===1;
        $q=$pdo->prepare('SELECT payload_hash,code_count FROM promo_batches WHERE batch_id=? FOR UPDATE');
        $q->execute([$id]);
        $batch=$q->fetch(PDO::FETCH_ASSOC);
        if (!hash_equals($batch['payload_hash'],$hash)) {
            $pdo->rollBack();
            fail(409,'batch_mismatch','Идентификатор партии уже использован для другого набора кодов');
        }
        if ($new) {
            $insert=$pdo->prepare(promoInsertSql($metadata,false));
            foreach ($codes as $c) {
                try { $insert->execute($metadata===null ? [$c] : array_merge([$c],$metadata)); }
                catch (PDOException $e) {
                    if ((int)($e->errorInfo[1] ?? 0)===1062) {
                        $pdo->rollBack();
                        reply(409,['ok'=>false,'error'=>'code_exists','message'=>'Код уже существует в MySQL: '.$c,'code'=>$c]);
                    }
                    throw $e;
                }
            }
        }
        $pdo->commit();
        reply(200,['ok'=>true,'batch_id'=>$id,'count'=>(int)$batch['code_count'],'replayed'=>!$new]);
    }
    if ($action==='create') {
        // Idempotent registration; never reset a reserved or used promo.
        $q=$pdo->prepare(promoInsertSql($metadata,true));
        $q->execute($metadata===null ? [$code] : array_merge([$code],$metadata));
    }
    $pdo->beginTransaction();
    $extra=$extended?',site_managed,product_group_guid,include_subgroups,user_id':'';
    if ($hasExclusions) $extra.=',excluded_product_guids';
    $q=$pdo->prepare('SELECT status,reservation_id,valid_from,valid_until,promo_type,discount_percent,product_sku,gift_quantity'.$extra.' FROM promo_codes WHERE code=? FOR UPDATE');
    $q->execute([$code]);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    if (!$row) { $pdo->rollBack(); fail(404,'not_found','Промокод не зарегистрирован на сервере'); }
    $state=$row['status'];
    $owner=$row['reservation_id'];
    $isExtended=$extended&&((int)$row['site_managed']===1||$row['promo_type']==='gift_group');
    if ($action==='create' && ($isExtended||($metadata!==null&&count($metadata)>6)) && promoStoredMetadata($row)!==$metadata) {
        $pdo->rollBack();fail(409,'metadata_mismatch','Код уже зарегистрирован с другими условиями');
    }
    if ($action==='reserve') {
        if ($state==='disabled') { $pdo->rollBack(); fail(409,'disabled','Промокод отключен'); }
        if ($state==='used') { $pdo->rollBack(); fail(409,'used','Промокод уже использован'); }
        if ($state==='reserved' && $owner!==$token) { $pdo->rollBack(); fail(409,'reserved','Промокод уже зарезервирован другой кассой'); }
        if ($isExtended && (int)$row['site_managed']===1 &&
            ((int)$row['user_id']<=0 || $row['valid_from']===null || $row['valid_until']===null)) {
            $pdo->rollBack();fail(409,'not_assigned','Промокод ещё не выдан покупателю');
        }
        // Extended reservations also validate the immutable terms on a replay.
        if ($isExtended && promoStoredMetadata($row)!==$metadata) {
            $pdo->rollBack();fail(409,'metadata_mismatch','Условия промокода не совпадают с сервером');
        }
        if ($state==='active') {
            // Compare exact terms; managed dates are taken from the server.
            // Legacy test codes without metadata remain compatible.
            $stored=promoStoredMetadata($row);
            $hasMetadata=count(array_filter($stored,static function($v){return $v!==null;}))>0;
            if ($hasMetadata || $metadata!==null) {
                if ($metadata===null || $stored!==$metadata) {
                    $pdo->rollBack();
                    fail(409,'metadata_mismatch','Условия промокода не совпадают с сервером. Выполните обмен РИБ или проверьте настройки промокода.');
                }
                $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Simferopol')))->format('Y-m-d');
                if ($today<$row['valid_from'] || $today>$row['valid_until']) {
                    $pdo->rollBack();
                    fail(409,'expired','Срок действия промокода истек или еще не наступил');
                }
            }
            $q=$pdo->prepare("UPDATE promo_codes SET status='reserved',reservation_id=?,reserved_at=NOW() WHERE code=?");
            $q->execute([$token,$code]); $state='reserved';
        }
    } elseif ($action==='release') {
        if ($state==='disabled') { $pdo->rollBack(); fail(409,'disabled','Промокод отключен'); }
        if ($state==='used') { $pdo->rollBack(); fail(409,'used','Использованный промокод нельзя освободить'); }
        if ($state==='reserved') {
            if ($owner!==$token) { $pdo->rollBack(); fail(409,'owner','Резерв принадлежит другой кассе'); }
            $q=$pdo->prepare("UPDATE promo_codes SET status='active',reservation_id=NULL,reserved_at=NULL WHERE code=?");
            $q->execute([$code]); $state='active';
        }
    } elseif ($action==='redeem') {
        if ($state==='used' && $owner===$token) { /* retry after lost reply */ }
        elseif ($state==='reserved' && $owner===$token) {
            $q=$pdo->prepare("UPDATE promo_codes SET status='used',used_at=NOW() WHERE code=?");
            $q->execute([$code]); $state='used';
        } else { $pdo->rollBack(); fail(409,'owner','Нет действующего резерва этого чека'); }
    }
    $pdo->commit();
    if ($isExtended) reply(200,['ok'=>true,'status'=>$state,'metadata'=>promoResponseMetadata($row)]);
    success($state);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Promo API: '.$e->getMessage());
    fail(500,'server','Ошибка сервера промокодов');
}
