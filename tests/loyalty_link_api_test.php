<?php
declare(strict_types=1);
// Only CI's disposable MySQL service: never use deployed configuration.
$root=dirname(__DIR__);
$db=new PDO('mysql:host=127.0.0.1;dbname=promo_ci;charset=utf8mb4','promo_ci','promo_ci_test_password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE loyalty_cards_1c(id INT PRIMARY KEY,card_guid CHAR(36) UNIQUE,owner_guid CHAR(36),user_id INT NULL,is_active TINYINT,barcode VARCHAR(100),phone VARCHAR(40) NULL,cashback_percent DECIMAL(5,2),bonus_balance DECIMAL(15,2)) ENGINE=InnoDB");
$db->exec("CREATE TABLE loyalty_link_codes(card_id INT PRIMARY KEY,code_hash BINARY(32) UNIQUE,owner_guid CHAR(36),shop_guid CHAR(36),expires_at DATETIME,consumed_at DATETIME NULL) ENGINE=InnoDB");
$db->exec("CREATE TABLE loyalty_link_log(id INT AUTO_INCREMENT PRIMARY KEY,card_id INT,event_type VARCHAR(32),created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$owner='11111111-2222-4333-8444-555555555555';
$shop='22222222-2222-4222-8222-222222222222';
$other='33333333-3333-4333-8333-333333333333';
$cards=[];
$q=$db->prepare('INSERT INTO loyalty_cards_1c VALUES(?,?,?,?,?,?,?,?,?)');
foreach ([[null,1,'legacy-1',null,$owner],['',1,'legacy-2',null,$owner],['+79000000000',1,'legacy-3',null,$owner],[null,0,'legacy-4',null,$owner],[null,1,'legacy-5',7,$owner],[null,1,'',null,$owner],[null,1,'legacy-7',null,null]] as $i=>[$phone,$active,$barcode,$uid,$ownerGuid]) {
    $id=$i+1;$guid=sprintf('44444444-4444-4444-8444-%012d',$id);$cards[$id]=$guid;
    $q->execute([$id,$guid,$ownerGuid,$uid,$active,$barcode,$phone,4,125.50]);
}
$dir=sys_get_temp_dir().'/pv-link-'.bin2hex(random_bytes(6));mkdir($dir);
foreach (['loyalty_link_api.php','loyalty_registration_code.php'] as $file) copy($root.'/1c/'.$file,$dir.'/'.$file);
$key=str_repeat('k',40);$pepper=str_repeat('p',40);
file_put_contents($dir.'/config.php','<?php return '.var_export(['host'=>'127.0.0.1','database'=>'promo_ci','username'=>'promo_ci','password'=>'promo_ci_test_password','loyalty_cashier_key'=>$key,'loyalty_link_pepper'=>$pepper],true).';');
$server=proc_open([PHP_BINARY,'-S','127.0.0.1:18767','-t',$dir],[0=>['pipe','r'],1=>['file',$dir.'/server.log','a'],2=>['file',$dir.'/server.log','a']],$pipes);
if(!is_resource($server))throw new RuntimeException('Cannot start API');
function check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function api(array $data,int $expected=200): array {
    global $key;
    $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nX-API-Key: $key\r\n",'content'=>json_encode($data,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'timeout'=>5]]);
    $response=file_get_contents('http://127.0.0.1:18767/loyalty_link_api.php',false,$ctx);
    $body=json_decode($response,true,512,JSON_THROW_ON_ERROR);
    if(!str_contains($http_response_header[0]," $expected "))throw new RuntimeException('Unexpected HTTP: '.json_encode($body));
    return $body;
}
try {
    for($i=0;$i<30;$i++){if($s=@fsockopen('127.0.0.1',18767)){fclose($s);break;}usleep(100000);}
    $before=$db->query('SELECT * FROM loyalty_cards_1c ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach([1,2,3] as $id){
        $base=['card_guid'=>$cards[$id],'owner_guid'=>$owner];
        check(api($base+['action'=>'status'])===['ok'=>true,'linked'=>false],"card $id status without requiring phone");
        $r=api($base+['action'=>'issue','shop_guid'=>$shop]);
        check($r['ok']===true&&preg_match('/\A[0-9]{4}\z/',$r['code'])===1&&$r['expires_in']===900,"card $id four-digit code issued");
        $row=$db->query("SELECT owner_guid,shop_guid,code_hash FROM loyalty_link_codes WHERE card_id=$id")->fetch(PDO::FETCH_ASSOC);
        check($row['owner_guid']===$owner&&$row['shop_guid']===$shop&&hash_equals(hash_hmac('sha256','link-v3:'.$r['code'],$pepper,true),$row['code_hash']),"card $id code belongs to existing owner and shop");
    }
    foreach([4,6,7] as $id) check(api(['card_guid'=>$cards[$id],'owner_guid'=>$owner,'action'=>'status'],409)['error']==='card_unavailable',"unavailable card $id rejected");
    check(api(['card_guid'=>$cards[1],'owner_guid'=>$other,'action'=>'issue','shop_guid'=>$shop],409)['error']==='owner_mismatch','wrong owner rejected');
    check(api(['card_guid'=>$cards[5],'owner_guid'=>$owner,'action'=>'status'])['linked']===true,'linked card status retained');
    check(api(['card_guid'=>$cards[5],'owner_guid'=>$owner,'action'=>'issue','shop_guid'=>$shop],409)['error']==='already_linked','linked card cannot receive code');
    check($before===$db->query('SELECT * FROM loyalty_cards_1c ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'code issuance preserves card, owner, phone, balance and cashback');
} finally {
    proc_terminate($server);proc_close($server);
    foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);
}
