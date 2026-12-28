<?php
declare(strict_types=1);
// Dedicated CI MySQL database only. Never use deployed config.php.
$root=dirname(__DIR__);
$db=new PDO('mysql:host=127.0.0.1;dbname=promo_ci;charset=utf8mb4','promo_ci','promo_ci_test_password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
foreach (['promo_install','promo_metadata_install','promo_site_group_install','promo_exclusions_install','promo_batch_install','promo_templates_install','promo_live_quantity_install','promo_discount_groups_install','promo_group_policies_install'] as $name) {
 $sql=file_get_contents($root.'/1c/'.$name.'.sql');
 $sql=preg_replace('/^--[^\n]*$/m','',$sql);
 foreach (explode(';',$sql) as $statement) {
  $statement=trim($statement);if($statement!==''&&!preg_match('/^SHOW\b/i',$statement)) $db->exec($statement);
 }
}
function check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$dir=sys_get_temp_dir().'/pv-promo-'.bin2hex(random_bytes(6));mkdir($dir);
copy($root.'/1c/promo_api.php',$dir.'/promo_api.php');
$key=str_repeat('t',40);
file_put_contents($dir.'/config.php','<?php return '.var_export(['host'=>'127.0.0.1','database'=>'promo_ci','username'=>'promo_ci','password'=>'promo_ci_test_password','api_key'=>$key],true).';');
// The external website reward reconciliation is not part of this test.
file_put_contents($dir.'/loyalty_rewards_bridge.php','<?php function rewardSyncCode($cfg,$pdo,$code) {return null;}');
$server=proc_open([PHP_BINARY,'-S','127.0.0.1:18766','-t',$dir],[0=>['pipe','r'],1=>['file',$dir.'/server.log','a'],2=>['file',$dir.'/server.log','a']],$pipes);
if(!is_resource($server))throw new RuntimeException('Cannot start API');
function api(array $data,int $expected=200): array {
 global $key;
 $c=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nX-API-Key: $key\r\n",'content'=>json_encode($data,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'timeout'=>5]]);
 $response=file_get_contents('http://127.0.0.1:18766/promo_api.php',false,$c);
 $body=json_decode($response,true,512,JSON_THROW_ON_ERROR);
 if(!str_contains($http_response_header[0]," $expected "))throw new RuntimeException('Unexpected HTTP: '.json_encode($body));
 return $body;
}
try {
 for($i=0;$i<30;$i++){if($s=@fsockopen('127.0.0.1',18766)){fclose($s);break;}usleep(100000);}
 $g='11111111-1111-4111-8111-111111111111';$x='22222222-2222-4222-8222-222222222222';$y='33333333-3333-4333-8333-333333333333';
 $a='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$b='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
 $db->prepare('INSERT INTO promo_group_policies(product_group_guid,excluded_product_guids) VALUES(?,?)')->execute([$g,json_encode([$x,$y])]);
 $base=['site_managed'=>true,'promo_type'=>'gift_group','product_group_guid'=>$g,'gift_quantity'=>1,'include_subgroups'=>true];
 $ma=$base+['excluded_product_guids'=>[$x]];$mb=$base+['excluded_product_guids'=>[$y]];$m2=$base+['excluded_product_guids'=>[]];
 function publish(string $guid,int $version,int $revision,array $m): array {
  return api(['action'=>'template_publish','template_guid'=>$guid,'template_version'=>$version,'expected_revision'=>$revision,'name'=>'Same group','is_active'=>true,'auto_replenish'=>true,'min_stock'=>1,'target_stock'=>2,'metadata'=>$m])['template'];
 }
 function batch(string $guid,int $v,array $m,string $code,string $id): array {
  return api(['action'=>'create_batch','batch_id'=>$id,'codes'=>[$code],'metadata'=>$m+['template_guid'=>$guid,'template_version'=>$v]]);
 }
 $ta=publish($a,1,0,$ma);$tb=publish($b,1,0,$mb);
 check($ta['current_metadata']['excluded_product_guids']===[$x]&&$tb['current_metadata']['excluded_product_guids']===[$y],'two templates same group independent despite old policy');
 check($db->query('SELECT excluded_product_guids FROM promo_group_policies')->fetchColumn()===json_encode([$x,$y]),'obsolete policy not rewritten');
 $id='44444444-4444-4444-8444-444444444444';
 batch($a,1,$ma,'CODEAAAA01',$id);batch($b,1,$mb,'CODEBBBB01','55555555-5555-4555-8555-555555555555');
 check(batch($a,1,$ma,'CODEAAAA01',$id)['replayed']===true,'idempotent batch');
 foreach([[$a,$ta],[$b,$tb]] as [$guid,$t]) api(['action'=>'template_activate','template_guid'=>$guid,'template_version'=>1,'expected_revision'=>$t['revision']]);
 // Explicitly remove the obsolete table in this disposable database only.
 $db->exec('DROP TABLE promo_group_policies');
 $old=$db->query("SELECT metadata_json,metadata_hash FROM promo_template_versions WHERE template_guid='$a' AND template_version=1")->fetch(PDO::FETCH_ASSOC);
 $ta=api(['action'=>'template_status','template_guid'=>$a])['template'];
 $ta=publish($a,2,$ta['revision'],$m2);
 batch($a,2,$m2,'CODEAAAA02','66666666-6666-4666-8666-666666666666');
 api(['action'=>'template_activate','template_guid'=>$a,'template_version'=>2,'expected_revision'=>$ta['revision']]);
 check($old===$db->query("SELECT metadata_json,metadata_hash FROM promo_template_versions WHERE template_guid='$a' AND template_version=1")->fetch(PDO::FETCH_ASSOC),'past version and hash preserved');
 $db->exec("UPDATE promo_codes SET user_id=1,valid_from='2000-01-01',valid_until='2099-12-31'");
 foreach([['CODEAAAA01',[$x]],['CODEBBBB01',[$y]],['CODEAAAA02',[]]] as [$code,$list]){
  $r=api(['action'=>'status','code'=>$code]);
  check($r['metadata']['excluded_product_guids']===$list&&$r['metadata']['effective_excluded_product_guids']===$list,'snapshot used '.$code);
 }
 $token='77777777-7777-4777-8777-777777777777';
 $reserve=['action'=>'reserve','code'=>'CODEAAAA01','reservation_id'=>$token];
 $meta=$ma+['template_guid'=>$a,'template_version'=>1,'use_effective_gift_quantity'=>true,'expected_effective_gift_quantity'=>1];
 check(api($reserve+['metadata'=>$meta+['selected_product_guid'=>$x]],409)['error']==='gift_excluded','excluded product rejected');
 check(api($reserve+['metadata'=>$meta+['selected_product_guid'=>$y]])['status']==='reserved','other template exclusion does not leak');
 check(api(['action'=>'release','code'=>'CODEAAAA01','reservation_id'=>$token])['status']==='active','release unchanged');
 check(api($reserve+['metadata'=>$meta+['selected_product_guid'=>$y]])['status']==='reserved','second reserve');
 check(api(['action'=>'redeem','code'=>'CODEAAAA01','reservation_id'=>$token])['status']==='used','redemption unchanged');
 check(api(['action'=>'status','code'=>'CODEAAAA01'])['metadata']['effective_excluded_product_guids']===[$x],'used snapshot preserved');
} finally {
 proc_terminate($server);proc_close($server);
 foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);
}
