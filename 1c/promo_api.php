<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');

function reply(int $http, array $body): void {
    http_response_code($http);
    // Non-sensitive deployment marker: also visible on the normal GET method rejection.
    $body['api_revision']='promo-templates-v8-discount-checkout';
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
// Group filters are immutable per issued discount code at this stage.
// Store sorted unique GUID lists; null columns denote legacy metadata.
function promoGroupList($value): array {
    if (!is_array($value)||count($value)>200) fail(400,'groups','Допустимо до 200 групп в списке');
    return promoExclusions($value);
}
function promoStoredGroupList(array $row,string $field): array {
    if (!isset($row[$field])) return [];
    $decoded=json_decode($row[$field],true,512,JSON_THROW_ON_ERROR);
    return promoGroupList($decoded);
}
function promoHasGroupRules(array $row): bool {
    return isset($row['allowed_group_guids'])||isset($row['excluded_group_guids'])||($row['promo_type']??null)==='welcome_discount';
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
    } elseif (in_array($type,['discount','welcome_discount'],true)) {
        $pct=$m['discount_percent']??null;
        if (!is_numeric($pct) || !is_finite((float)$pct) || (float)$pct<=0 || (float)$pct>100
            || abs((float)$pct-round((float)$pct,2))>0.0000001)
            fail(400,'discount','Некорректный процент скидки');
        $pct=number_format((float)$pct,2,'.','');
    } else fail(400,'type','Некорректный тип промокода');
    $allowedGroups=promoGroupList($m['allowed_group_guids']??[]);
    $excludedGroups=promoGroupList($m['excluded_group_guids']??[]);
    $excluded=promoExclusions($m['excluded_product_guids']??[]);
    $discountType=in_array($type,['discount','welcome_discount'],true);
    if (($allowedGroups||$excludedGroups)&&!$discountType)
        fail(400,'groups','Списки групп допустимы только для скидок');
    if ($excluded && $type!=='gift_group'&&!$discountType)
        fail(400,'exclusions','Исключения недопустимы для этого типа');
    if ($type==='welcome_discount') {
        if (!$managed||!$allowedGroups) fail(400,'welcome','Приветственная скидка требует групп товаров и срока, назначаемого сайтом');
        $q=$m['gift_quantity']??null;
        if (!is_numeric($q)||(float)$q!==2.0) fail(400,'welcome_quantity','Количество приветственной скидки строго 2');
        $qty='2.000';
    }
    $newRules=$discountType&&($allowedGroups||$excludedGroups||$excluded||$type==='welcome_discount');
    if ($newRules) $subgroups=promoFlag($m['include_subgroups']??true);
    $base=[$from,$until,$type,$pct,$sku,$qty];
    if ($newRules) return array_merge($base,[$managed,null,$subgroups,
        $excluded?json_encode($excluded,JSON_UNESCAPED_SLASHES):null,
        json_encode($allowedGroups,JSON_UNESCAPED_SLASHES),json_encode($excludedGroups,JSON_UNESCAPED_SLASHES)]);
    if ($managed || $type==='gift_group') $base=array_merge($base,[$managed,$guid,$subgroups]);
    if ($excluded) $base[]=json_encode($excluded,JSON_UNESCAPED_SLASHES);
    return $base;
}
function promoStoredMetadata(array $row): array {
    $managed=(int)($row['site_managed']??0);
    $base=[$managed?null:$row['valid_from'],$managed?null:$row['valid_until'],$row['promo_type'],$row['discount_percent'],$row['product_sku'],$row['gift_quantity']];
    if (promoHasGroupRules($row)) {
        $excluded=promoStoredExclusions($row);
        return array_merge($base,[$managed,null,(int)$row['include_subgroups'],
            $excluded?json_encode($excluded,JSON_UNESCAPED_SLASHES):null,
            json_encode(promoStoredGroupList($row,'allowed_group_guids'),JSON_UNESCAPED_SLASHES),
            json_encode(promoStoredGroupList($row,'excluded_group_guids'),JSON_UNESCAPED_SLASHES)]);
    }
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
        'effective_gift_quantity'=>$row['effective_gift_quantity']??$row['gift_quantity'],
        'product_group_guid'=>$row['product_group_guid'],'include_subgroups'=>(bool)$row['include_subgroups'],
        'excluded_product_guids'=>promoStoredExclusions($row),
        'effective_excluded_product_guids'=>$row['effective_excluded_product_guids']??promoStoredExclusions($row),
        'allowed_group_guids'=>promoStoredGroupList($row,'allowed_group_guids'),
        'excluded_group_guids'=>promoStoredGroupList($row,'excluded_group_guids'),
        'template_guid'=>$row['template_guid']??null,'template_version'=>isset($row['template_version'])?(int)$row['template_version']:null
    ];
}

/* Versioned template registry. Publishing and activating are separate. */
function templateGuid($v): string {
    if (!is_string($v)||!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$v)||strtolower($v)==='00000000-0000-0000-0000-000000000000')
        fail(400,'template_guid','Некорректный GUID шаблона');
    return strtolower($v);
}
function templateInt($v,int $min,int $max,string $field): int {
    if (!is_int($v)&&!is_string($v)) fail(400,'template_parameter','Некорректное поле '.$field);
    $i=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if ($i===false) fail(400,'template_parameter','Некорректное поле '.$field);
    return $i;
}
function templateRef(array $d): ?array {
    $m=$d['metadata']??null;
    if (!is_array($m)||(!array_key_exists('template_guid',$m)&&!array_key_exists('template_version',$m))) return null;
    return [templateGuid($m['template_guid']??null),templateInt($m['template_version']??null,1,9999999999,'template_version')];
}
function templateStoredRef(array $r): ?array {
    return isset($r['template_guid'])?[(string)$r['template_guid'],(int)$r['template_version']]:null;
}
function templateJSON(array $v): string {return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
function templateAbort(PDO $p,int $http,string $error,string $message): void {
    if ($p->inTransaction()) $p->rollBack();
    fail($http,$error,$message);
}
function templateRow(PDO $p,string $guid,bool $lock=false): ?array {
    $q=$p->prepare('SELECT * FROM promo_templates WHERE template_guid=?'.($lock?' FOR UPDATE':''));
    $q->execute([$guid]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function templateVersionRow(PDO $p,string $guid,int $version): ?array {
    $q=$p->prepare('SELECT metadata_json,metadata_hash FROM promo_template_versions WHERE template_guid=? AND template_version=?');
    $q->execute([$guid,$version]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function templateStock(PDO $p,string $guid,int $version): int {
    if ($version<1) return 0;
    $q=$p->prepare("SELECT COUNT(*) FROM promo_codes WHERE template_guid=? AND template_version=? AND status='active'
       AND user_id IS NULL AND reservation_id IS NULL AND site_managed=1 AND valid_from IS NULL AND valid_until IS NULL");
    $q->execute([$guid,$version]);return (int)$q->fetchColumn();
}
function templateState(PDO $p,array $r): array {
    $guid=$r['template_guid'];$current=(int)$r['current_version'];$active=(int)($r['active_version']??0);
    $v=templateVersionRow($p,$guid,$current);
    if (!$v) throw new RuntimeException('Template version missing');
    $m=json_decode($v['metadata_json'],true,512,JSON_THROW_ON_ERROR);
    $terms=['site_managed'=>true,'valid_from'=>null,'valid_until'=>null,'promo_type'=>$m[2],
        'discount_percent'=>$m[3],'product_sku'=>$m[4],'gift_quantity'=>$m[5],
        'product_group_guid'=>$m[7],'include_subgroups'=>(bool)$m[8],
        'excluded_product_guids'=>isset($m[9])?json_decode($m[9],true,512,JSON_THROW_ON_ERROR):[]];
    if (count($m)===12) {
        $terms['allowed_group_guids']=json_decode($m[10],true,512,JSON_THROW_ON_ERROR);
        $terms['excluded_group_guids']=json_decode($m[11],true,512,JSON_THROW_ON_ERROR);
    }
    return ['template_guid'=>$guid,'name'=>$r['name'],'is_active'=>(bool)$r['is_active'],
        'auto_replenish'=>(bool)$r['auto_replenish'],'min_stock'=>(int)$r['min_stock'],'target_stock'=>(int)$r['target_stock'],
        'current_version'=>$current,'active_version'=>$active?:null,'revision'=>(int)$r['revision'],
        'current_metadata'=>$terms,'current_free'=>templateStock($p,$guid,$current),'active_free'=>templateStock($p,$guid,$active)];
}
// The current assortment exclusion list belongs to the group, not a coupon.
// Keep immutable historical code metadata and batch hashes unchanged.
function groupPolicy(PDO $p,string $guid,bool $lock=false): ?array {
    $q=$p->prepare('SELECT excluded_product_guids FROM promo_group_policies WHERE product_group_guid=?'.($lock?' FOR UPDATE':''));
    $q->execute([$guid]);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    return $row?promoStoredExclusions($row):null;
}
function groupTermsExclusions(array $terms): array {
    return isset($terms[9])?promoExclusions(json_decode($terms[9],true,512,JSON_THROW_ON_ERROR)):[];
}
function groupPublishPolicy(PDO $p,array $terms,?array $previous): void {
    if ($terms[2]!=='gift_group') return;
    $guid=$terms[7];$excluded=groupTermsExclusions($terms);
    // Seed on first publication (including an exact retry of a pre-migration
    // template). Never let an unchanged stale template overwrite a shared rule.
    $q=$p->prepare('INSERT INTO promo_group_policies(product_group_guid,excluded_product_guids) VALUES (?,?) ON DUPLICATE KEY UPDATE product_group_guid=product_group_guid');
    $q->execute([$guid,templateJSON($excluded)]);
    $actual=groupPolicy($p,$guid,true);
    $sameGroup=$previous!==null&&$previous[2]==='gift_group'&&$previous[7]===$guid;
    if (!$sameGroup) {
        if ($actual!==$excluded)
            templateAbort($p,409,'group_policy_conflict','У группы уже есть общий список исключений. Укажите его в новом шаблоне; изменять список можно через существующий шаблон.');
        return;
    }
    if (groupTermsExclusions($previous)!==$excluded && $actual!==$excluded) {
        $q=$p->prepare('UPDATE promo_group_policies SET excluded_product_guids=? WHERE product_group_guid=?');
        $q->execute([templateJSON($excluded),$guid]);
    }
}
function templateHandle(PDO $p,string $action,array $d): void {
    $guid=templateGuid($d['template_guid']??null);
    if ($action==='template_status') {
        $p->beginTransaction();$r=templateRow($p,$guid,true);
        if (!$r) templateAbort($p,404,'template_not_found','Шаблон не зарегистрирован');
        $state=templateState($p,$r);$p->commit();reply(200,['ok'=>true,'template'=>$state]);
    }
    $expected=templateInt($d['expected_revision']??null,0,PHP_INT_MAX-1,'expected_revision');
    $version=templateInt($d['template_version']??null,1,9999999999,'template_version');
    if ($action==='template_publish') {
        $name=$d['name']??null;
        if (!is_string($name)||!preg_match('/\A[^\p{C}]{1,150}\z/u',trim($name))) fail(400,'template_name','Укажите название шаблона (до 150 символов)');
        $name=trim($name);$enabled=promoFlag($d['is_active']??false);$auto=promoFlag($d['auto_replenish']??false);
        $min=templateInt($d['min_stock']??0,0,999999,'min_stock');$target=templateInt($d['target_stock']??0,0,999999,'target_stock');
        if ($target<$min||($auto&&($min<1||$target<=$min))) fail(400,'template_stock','Для автопополнения задайте минимум больше 0 и целевой запас больше минимума');
        $terms=promoMetadata($d);
        if (!$terms||($terms[6]??0)!==1||templateRef($d)!==null) fail(400,'template_metadata','Шаблон должен задавать условия без дат');
        $json=templateJSON($terms);$hash=hash('sha256',$json);
        $p->beginTransaction();
        $q=$p->prepare('INSERT INTO promo_templates(template_guid,name) VALUES (?,?) ON DUPLICATE KEY UPDATE template_guid=template_guid');$q->execute([$guid,$name]);
        $r=templateRow($p,$guid,true);$current=(int)$r['current_version'];
        $v=$current?templateVersionRow($p,$guid,$current):null;
        if ($current&&!$v) throw new RuntimeException('Template version missing');
        $same=$v&&hash_equals($v['metadata_hash'],$hash)&&$v['metadata_json']===$json;
        $sameConfig=$r['name']===$name&&(int)$r['is_active']===$enabled&&(int)$r['auto_replenish']===$auto&&(int)$r['min_stock']===$min&&(int)$r['target_stock']===$target;
        $previous=$v?json_decode($v['metadata_json'],true,512,JSON_THROW_ON_ERROR):null;
        if ($current===$version&&$same&&$sameConfig) {
            groupPublishPolicy($p,$terms,$previous);
            $state=templateState($p,$r);$p->commit();reply(200,['ok'=>true,'template'=>$state,'replayed'=>true]);
        }
        if ((int)$r['revision']!==$expected) templateAbort($p,409,'template_revision','Шаблон изменился. Получите актуальную версию');
        if ($version!==($same?$current:$current+1)) templateAbort($p,409,'template_version','Некорректный номер версии шаблона');
        if (!$same) {
            $q=$p->prepare('INSERT INTO promo_template_versions(template_guid,template_version,metadata_json,metadata_hash) VALUES (?,?,?,?)');
            $q->execute([$guid,$version,$json,$hash]);
        }
        groupPublishPolicy($p,$terms,$previous);
        $q=$p->prepare('UPDATE promo_templates SET name=?,is_active=?,auto_replenish=?,min_stock=?,target_stock=?,current_version=?,revision=revision+1 WHERE template_guid=?');
        $q->execute([$name,$enabled,$auto,$min,$target,$version,$guid]);
        $state=templateState($p,templateRow($p,$guid,true));$p->commit();reply(200,['ok'=>true,'template'=>$state,'replayed'=>false]);
    }
    // Call only after intended cash registers can redeem the new codes.
    $p->beginTransaction();$r=templateRow($p,$guid,true);
    if (!$r) templateAbort($p,404,'template_not_found','Шаблон не зарегистрирован');
    if (!(int)$r['is_active']||(int)$r['current_version']!==$version) templateAbort($p,409,'template_version','Можно активировать только текущую версию включенного шаблона');
    // New types may be issued after activation; old RMKs remain blocked by
    // the explicit rmk_discount_rules_v1 check in reserve.
    $v=templateVersionRow($p,$guid,$version);
    if (!$v) throw new RuntimeException('Template version missing');
    if ((int)$r['active_version']!==$version) {
        if ((int)$r['revision']!==$expected) templateAbort($p,409,'template_revision','Шаблон изменился');
        if (templateStock($p,$guid,$version)<1) templateAbort($p,409,'template_empty','Нет свободных промокодов новой версии');
        $q=$p->prepare('UPDATE promo_templates SET active_version=?,revision=revision+1 WHERE template_guid=?');$q->execute([$version,$guid]);
    }
    $state=templateState($p,templateRow($p,$guid,true));$p->commit();reply(200,['ok'=>true,'template'=>$state]);
}
function templateCheckNewCode(PDO $p,?array $ref,?array $metadata): void {
    if ($ref===null) return;
    if (!$p->inTransaction()) throw new LogicException('Template transaction required');
    [$guid,$version]=$ref;$r=templateRow($p,$guid,true);
    if (!$r||!(int)$r['is_active']||(int)$r['current_version']!==$version) templateAbort($p,409,'template_version','Новые коды создаются по текущей версии включенного шаблона');
    $v=templateVersionRow($p,$guid,$version);
    if (!$v||$metadata===null||$v['metadata_json']!==templateJSON($metadata)) templateAbort($p,409,'template_metadata','Условия не совпадают с опубликованной версией шаблона');
}

function promoInsertSql(?array $metadata,bool $single,?array $ref=null): string {
    if ($metadata===null) $sql='INSERT INTO promo_codes(code) VALUES (?)';
    elseif (count($metadata)===6) $sql='INSERT INTO promo_codes(code,valid_from,valid_until,promo_type,discount_percent,product_sku,gift_quantity) VALUES (?,?,?,?,?,?,?)';
    elseif (count($metadata)===9) $sql='INSERT INTO promo_codes(code,valid_from,valid_until,promo_type,discount_percent,product_sku,gift_quantity,site_managed,product_group_guid,include_subgroups) VALUES (?,?,?,?,?,?,?,?,?,?)';
    elseif (count($metadata)===12) $sql='INSERT INTO promo_codes(code,valid_from,valid_until,promo_type,discount_percent,product_sku,gift_quantity,site_managed,product_group_guid,include_subgroups,excluded_product_guids,allowed_group_guids,excluded_group_guids) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)';
    else $sql='INSERT INTO promo_codes(code,valid_from,valid_until,promo_type,discount_percent,product_sku,gift_quantity,site_managed,product_group_guid,include_subgroups,excluded_product_guids) VALUES (?,?,?,?,?,?,?,?,?,?,?)';
    if ($ref!==null) {
        $sql=str_replace(') VALUES (',',template_guid,template_version) VALUES (',$sql);
        $sql=substr($sql,0,-1).',?,?)';
    }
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
    if (!is_string($action) || !in_array($action,['create','create_batch','status','reserve','release','redeem','template_publish','template_status','template_activate','disable','enable','delete'],true))
        fail(400,'action','Неизвестная операция');
    $templateAction=in_array($action,['template_publish','template_status','template_activate'],true);
    if (!$templateAction && $action!=='create_batch' && (!is_string($code) || !preg_match('/\A[\p{Lu}\p{N}_-]{1,10}\z/u',$code)))
        fail(400,'code','Некорректный промокод');
    if (in_array($action,['reserve','release','redeem'],true) &&
        (!is_string($token) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$token)))
        fail(400,'token','Некорректный идентификатор резерва');
    $pdo = new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',
        $cfg['username'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $metadata=in_array($action,['create','create_batch','reserve','enable'],true) ? promoMetadata($d) : null;
    // Deploy safely before the additive SQL migration: legacy clients still work.
    $columns=$pdo->query('SHOW COLUMNS FROM promo_codes')->fetchAll(PDO::FETCH_COLUMN);
    $extended=!array_diff(['site_managed','product_group_guid','include_subgroups','user_id'],$columns);
    if ($metadata!==null && count($metadata)>6 && !$extended)
        fail(503,'migration_required','Выполните SQL обновления промокодов');
    $hasExclusions=in_array('excluded_product_guids',$columns,true);
    if ($metadata!==null && count($metadata)>9 && !$hasExclusions)
        fail(503,'migration_required','Выполните SQL добавления исключений');
    $hasGroupLists=!array_diff(['allowed_group_guids','excluded_group_guids'],$columns);
    $groupMeta=$action==='template_publish'?promoMetadata($d):$metadata;
    if ($groupMeta!==null&&count($groupMeta)===12&&!$hasGroupLists)
        fail(503,'migration_required','Выполните SQL списков групп скидок');
    $hasTemplates=!array_diff(['template_guid','template_version'],$columns);
    if ($templateAction) {
        if (!$hasTemplates||!$extended||!$hasExclusions) fail(503,'migration_required','Выполните SQL шаблонов');
        templateHandle($pdo,$action,$d);
    }
    $ref=in_array($action,['create','create_batch','reserve','enable'],true)?templateRef($d):null;
    if ($ref!==null && (!$hasTemplates||!$extended||!$hasExclusions)) fail(503,'migration_required','Выполните SQL шаблонов');
    if ($ref!==null && ($metadata[6]??0)!==1) fail(400,'template_metadata','Код шаблона должен иметь срок, устанавливаемый сайтом');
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
        $hash=$metadata===null ? $legacyHash : hash('sha256',json_encode($ref===null?[$codes,$metadata]:[$codes,$metadata,$ref],JSON_UNESCAPED_UNICODE));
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
            templateCheckNewCode($pdo,$ref,$metadata);
            $insert=$pdo->prepare(promoInsertSql($metadata,false,$ref));
            foreach ($codes as $c) {
                try { $insert->execute(array_merge([$c],$metadata??[],$ref??[])); }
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
    $hasReservedQuantity=in_array('reserved_gift_quantity',$columns,true);
    // Acquire template lock before the code lock, in the same order as
    // publication and website issuance. The preliminary read is outside the transaction.
    $quantityTemplateGuid=null;
    if ($hasTemplates && in_array($action,['status','reserve'],true)) {
        $q=$pdo->prepare("SELECT template_guid FROM promo_codes WHERE code=? AND promo_type IN ('gift','gift_group')");
        $q->execute([$code]);$quantityTemplateGuid=$q->fetchColumn()?:null;
    }
    $rewardExpectedOwner=null;
    if ($extended && $action==='reserve' && $quantityTemplateGuid!==null) {
        require_once __DIR__.'/loyalty_rewards_bridge.php';
        // Reconcile before acquiring any exchange locks; the reward transaction
        // acquires the site user lock and promo row itself.
        $rewardExpectedOwner=rewardSyncCode($cfg,$pdo,$code);
    }
    $pdo->beginTransaction();
    $quantityTemplate=$quantityTemplateGuid!==null?templateRow($pdo,$quantityTemplateGuid,true):null;
    if ($action==='create') {
        if ($ref!==null) {
            // Lock in template -> code order. Existing codes can be retried after version changes.
            templateRow($pdo,$ref[0],true);
            $existing=$pdo->prepare('SELECT code FROM promo_codes WHERE code=? FOR UPDATE');
            $existing->execute([$code]);
            if (!$existing->fetchColumn()) templateCheckNewCode($pdo,$ref,$metadata);
        }
        $q=$pdo->prepare(promoInsertSql($metadata,true,$ref));
        $q->execute(array_merge([$code],$metadata??[],$ref??[]));
    }
    $extra=$extended?',site_managed,product_group_guid,include_subgroups,user_id':'';
    if ($hasExclusions) $extra.=',excluded_product_guids';
    if ($hasTemplates) $extra.=',template_guid,template_version';
    if ($hasReservedQuantity) $extra.=',reserved_gift_quantity';
    if ($hasGroupLists) $extra.=',allowed_group_guids,excluded_group_guids';
    $q=$pdo->prepare('SELECT status,reservation_id,valid_from,valid_until,promo_type,discount_percent,product_sku,gift_quantity'.$extra.' FROM promo_codes WHERE code=? FOR UPDATE');
    $q->execute([$code]);
    $row=$q->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $pdo->rollBack();
        if (in_array($action,['disable','delete'],true)) reply(200,['ok'=>true,'status'=>'missing']);
        fail(404,'not_found','Промокод не зарегистрирован на сервере');
    }
    $state=$row['status'];
    $owner=$row['reservation_id'];
    $isExtended=$extended&&((int)$row['site_managed']===1||$row['promo_type']==='gift_group'||promoHasGroupRules($row));
    if ($action==='reserve'&&promoHasGroupRules($row)&&($d['metadata']['rmk_discount_rules_v1']??false)!==true)
        templateAbort($pdo,409,'rmk_upgrade_required','Новая скидка пока не поддерживается РМК');
    // All lifecycle operations share the code row lock with website issuance and POS.
    if (in_array($action,['disable','enable','delete'],true)) {
        if (!$extended) templateAbort($pdo,503,'migration_required','Требуются поля владельца и режима срока');
        $assigned=$row['user_id']!==null ||
            ((int)$row['site_managed']===1 && ($row['valid_from']!==null || $row['valid_until']!==null));
        if ($action==='enable') {
            if (templateStoredRef($row)!==$ref || promoStoredMetadata($row)!==$metadata)
                templateAbort($pdo,409,'metadata_mismatch','Нельзя восстановить код: условия в 1С и MySQL отличаются');
            // Idempotent retry: a prior successful enable may already be followed
            // by issuance, reserve or redemption. Never change those states.
            if (in_array($state,['active','reserved','used'],true)) {
                $pdo->commit();reply(200,['ok'=>true,'status'=>$state,'changed'=>false]);
            }
            if ($state!=='disabled'||$assigned||$owner!==null)
                templateAbort($pdo,409,'assigned','Нельзя восстановить выданный или зарезервированный код');
            $q=$pdo->prepare("UPDATE promo_codes SET status='active' WHERE code=?");
            $q->execute([$code]);$pdo->commit();
            reply(200,['ok'=>true,'status'=>'active','changed'=>true]);
        }
        // Keep used rows and their historical ownership, dates and receipt reserve.
        if ($state==='used') {
            $pdo->commit();reply(200,['ok'=>true,'status'=>'used','changed'=>false,'history_preserved'=>true]);
        }
        if ($state==='reserved'||$owner!==null)
            templateAbort($pdo,409,'reserved','Промокод зарезервирован на кассе. Удаление запрещено');
        if ($assigned) templateAbort($pdo,409,'assigned','Промокод выдан покупателю. Удаление запрещено');
        if (!in_array($state,['active','disabled'],true))
            templateAbort($pdo,409,'state','Неизвестный статус промокода');
        if ($action==='disable') {
            if ($state==='active') {
                $q=$pdo->prepare("UPDATE promo_codes SET status='disabled' WHERE code=?");$q->execute([$code]);
            }
            $pdo->commit();reply(200,['ok'=>true,'status'=>'disabled','changed'=>$state==='active']);
        }
        $q=$pdo->prepare('DELETE FROM promo_codes WHERE code=?');$q->execute([$code]);
        $pdo->commit();reply(200,['ok'=>true,'status'=>'deleted','changed'=>true]);
    }
    if (in_array($action,['create','reserve'],true) && templateStoredRef($row)!==$ref) {
        templateAbort($pdo,409,'template_mismatch','Шаблон или версия промокода не совпадают с сервером');
    }
    if ($action==='create' && ($isExtended||($metadata!==null&&count($metadata)>6)) && promoStoredMetadata($row)!==$metadata) {
        $pdo->rollBack();fail(409,'metadata_mismatch','Код уже зарегистрирован с другими условиями');
    }
    // Quantity is live per template, independently of the historical code
    // metadata. Do not copy quantities between different products/groups/types.
    $templateGift=$isExtended&&isset($row['template_guid'])&&in_array($row['promo_type'],['gift','gift_group'],true);
    if ($templateGift && in_array($action,['status','reserve'],true)) {
        if (!$hasReservedQuantity)
            templateAbort($pdo,503,'migration_required','Выполните SQL актуального количества подарка');
        if ($quantityTemplateGuid!==$row['template_guid']||!$quantityTemplate)
            templateAbort($pdo,409,'template_metadata','Шаблон подарка недоступен. Повторите операцию');
        $quantity=(string)$row['gift_quantity'];
        if (in_array($state,['reserved','used'],true)) {
            // Existing reservations keep the accepted quantity, including retries.
            $quantity=(string)($row['reserved_gift_quantity']??$row['gift_quantity']);
        } else {
            $v=templateVersionRow($pdo,$quantityTemplateGuid,(int)$quantityTemplate['current_version']);
            if (!$v) throw new RuntimeException('Template current version missing');
            $terms=json_decode($v['metadata_json'],true,512,JSON_THROW_ON_ERROR);
            $sameProduct=$terms[2]===$row['promo_type'] &&
                ($row['promo_type']==='gift_group'?$terms[7]===$row['product_group_guid']:$terms[4]===$row['product_sku']);
            if ($sameProduct) $quantity=(string)$terms[5];
        }
        $row['effective_gift_quantity']=$quantity;
        if ($action==='reserve'&&$state==='active') {
            if (($d['metadata']['use_effective_gift_quantity']??false)!==true)
                templateAbort($pdo,409,'quantity_update_required','Обновите РМК для получения актуального количества подарка');
            $expectedQuantity=$d['metadata']['expected_effective_gift_quantity']??null;
            if ($expectedQuantity!==null&&(!is_numeric($expectedQuantity)||!is_finite((float)$expectedQuantity)||
                abs((float)$expectedQuantity-(float)$quantity)>0.0000001))
                templateAbort($pdo,409,'gift_quantity_changed','Количество подарка изменилось. Введите промокод повторно');
        }
    }
    // Resolve current group policy under lock before a new reservation.
    // Once reserved, a checkout may finish on the policy accepted at reserve.
    if ($isExtended && $row['promo_type']==='gift_group' && in_array($action,['status','reserve'],true)) {
        $policy=groupPolicy($pdo,$row['product_group_guid'],$action==='reserve');
        $effective=$policy??promoStoredExclusions($row);
        $row['effective_excluded_product_guids']=$effective;
        if ($action==='reserve'&&$state==='active') {
            $selected=$d['metadata']['selected_product_guid']??null;
            if ($policy!==null||$selected!==null) {
                if (!is_string($selected)||!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$selected)||$selected==='00000000-0000-0000-0000-000000000000')
                    templateAbort($pdo,409,'group_selection_required','Обновите РМК и выберите подарок повторно');
                if (in_array(strtolower($selected),$effective,true))
                    templateAbort($pdo,409,'gift_excluded','Этот товар исключен из подарков. Выберите другой.');
            }
        }
    }
    if ($action==='reserve') {
        if ($rewardExpectedOwner!==null && (int)$row['user_id']!==$rewardExpectedOwner)
            templateAbort($pdo,409,'not_assigned','Назначение подарка изменилось. Проверьте личный кабинет.');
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
            if ($extended && (int)$row['site_managed']===1) {
                $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Simferopol')))->format('Y-m-d');
                if ($today<$row['valid_from'] || $today>$row['valid_until'])
                    templateAbort($pdo,409,'expired','Срок действия промокода истек или еще не наступил');
            }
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
            if ($templateGift) {
                $q=$pdo->prepare("UPDATE promo_codes SET status='reserved',reservation_id=?,reserved_at=NOW(),reserved_gift_quantity=? WHERE code=?");
                $q->execute([$token,$row['effective_gift_quantity'],$code]);
            } else {
                $q=$pdo->prepare("UPDATE promo_codes SET status='reserved',reservation_id=?,reserved_at=NOW() WHERE code=?");
                $q->execute([$token,$code]);
            }
            $state='reserved';
        }
    } elseif ($action==='release') {
        if ($state==='disabled') { $pdo->rollBack(); fail(409,'disabled','Промокод отключен'); }
        if ($state==='used') { $pdo->rollBack(); fail(409,'used','Использованный промокод нельзя освободить'); }
        if ($state==='reserved') {
            if ($owner!==$token) { $pdo->rollBack(); fail(409,'owner','Резерв принадлежит другой кассе'); }
            $q=$pdo->prepare("UPDATE promo_codes SET status='active',reservation_id=NULL,reserved_at=NULL".($hasReservedQuantity?",reserved_gift_quantity=NULL":"")." WHERE code=?");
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
    // Complete/undo a pending return only after the actual cash operation
    // commits. The operation must remain idempotent even if reconciliation fails.
    if ($extended && in_array($action,['release','redeem'],true) && (int)$row['site_managed']===1 && in_array($row['promo_type'],['gift','gift_group'],true)) {
        try {
            require_once __DIR__.'/loyalty_rewards_bridge.php';
            rewardSyncCode($cfg,$pdo,$code);
        } catch (Throwable $e) { error_log('Reward post-checkout sync failed: '.get_class($e)); }
    }
    if ($isExtended) reply(200,['ok'=>true,'status'=>$state,'metadata'=>promoResponseMetadata($row)]);
    success($state);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Promo API: '.$e->getMessage());
    fail(500,'server','Ошибка сервера промокодов');
}
