<?php
// Isolated integration test: does not touch installed site data.
$base = sys_get_temp_dir().'/lpcms-test-'.bin2hex(random_bytes(6));
mkdir($base,0700); mkdir($base.'/web',0700);
$_SERVER['DOCUMENT_ROOT'] = $base.'/web';
putenv('LPCMS_STORAGE_DIR='.$base.'/private');
define('CMS_VERSION','test');
define('DATA_FILE',$base.'/web/data.json');
define('BREAKGLASS_PASSWORD','test-admin-password');
function cms_default_data(): array {
  return ['version'=>'test','settings'=>['theme'=>['color'=>'blue'],'forms'=>['submissions'=>[]],'users'=>['items'=>[]]],'products'=>['items'=>[['slug'=>'one','sku'=>'SKU-1','price'=>1.0,'title'=>'Ābols'],['slug'=>'two','sku'=>'SKU-2']]],'pages'=>['items'=>[]]];
}
require dirname(__DIR__).'/lpcms-storage.php';
function check($condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
function remove_dir($path): void { foreach(scandir($path) as $name) { if($name==='.'||$name==='..')continue; $file=$path.'/'.$name; if(is_dir($file))remove_dir($file);else unlink($file); } rmdir($path); }
try {
  $source=cms_storage_load();
  check($source===cms_default_data(),'JSON creation');
  check(cms_storage_mode()==='json','Default mode');
  check(cms_storage_save($source),'JSON save');
  $revision=cms_storage_revision($source);
  check(cms_storage_sqlite_available(),'PDO_SQLITE required for this test');
  cms_storage_migrate('sqlite',$revision);
  check(cms_storage_mode()==='sqlite','SQLite mode');
  check(cms_storage_load()===$source,'Lossless migration');
  $db=cms_storage_pdo();
  check((int)$db->query("SELECT count(*) FROM records WHERE path='products.items'")->fetchColumn()===2,'Separate document rows');
  check($db->query("PRAGMA quick_check")->fetchColumn()==='ok','SQLite integrity');
  unset($db);
  $changed=$source; $changed['products']['items'][0]['price']=4.5; array_pop($changed['products']['items']);
  $changed['settings']['forms']['submissions'][]=['email'=>'test@example.invalid'];
  check(cms_storage_save($changed),'SQLite update');
  check(cms_storage_load()===$changed,'SQLite update/read');
  $GLOBALS['cms_storage_revision']=$revision;
  check(!cms_storage_save($source),'Stale write rejected');
  $current=cms_storage_load();
  $changed['products']['items']=[];
  check(cms_storage_save($changed),'Delete final record');
  check(cms_storage_load()===$changed,'Empty collection retained');
  check(cms_storage_merge_defaults(cms_default_data(),$changed)['products']['items']===[],'Defaults do not revive removed records');
  cms_storage_migrate('json',cms_storage_revision($changed));
  check(cms_storage_mode()==='json' && cms_storage_load()===$changed,'JSON round-trip');
  check(count(glob($base.'/private/backup-*.json'))===2,'Both migrations backed up');
  $hash=password_hash('secure test-root 123',PASSWORD_DEFAULT);
  $_SESSION=['cms_csrf'=>'session-one']; check(!cms_storage_root_super_verified(),'Unverified Super Admin session rejected');
  $_SESSION['cms_super_verified']='session-one'; check(cms_storage_root_super_verified(),'OTP verified session accepted'); cms_storage_root_unlock($hash);
  check(cms_storage_root_active($hash),'Root unlocked');
  $_SESSION['cms_csrf']='new-session'; check(!cms_storage_root_active($hash),'Root bound to login session'); check(!cms_storage_root_super_verified(),'Old OTP proof rejected');
  $_SESSION['cms_csrf']='session-one'; $_SESSION['storage_root_until']=time()-1;
  check(!cms_storage_root_active($hash),'Root expires');
  echo "Storage integration tests passed.\n";
} finally { remove_dir($base); }
