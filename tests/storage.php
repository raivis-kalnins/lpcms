<?php
$base = sys_get_temp_dir().'/lpcms-hybrid-test-'.bin2hex(random_bytes(6));
mkdir($base,0700); mkdir($base.'/web',0700);
$_SERVER['DOCUMENT_ROOT'] = $base.'/web';
putenv('LPCMS_STORAGE_DIR='.$base.'/private');
define('CMS_VERSION','test');
define('DATA_FILE',$base.'/web/data.json');
define('BREAKGLASS_PASSWORD','test-admin-password');
function cms_default_data(): array {
  return ['version'=>'test','settings'=>['theme'=>['color'=>'blue'],'forms'=>['submissions'=>[]],'abandonedCart'=>['carts'=>[]]],'products'=>['categories'=>[],'items'=>[['id'=>'1','slug'=>'one','category'=>'a','price'=>1.0,'title'=>'Ābols'],['id'=>'2','slug'=>'two','category'=>'b']]],'blog'=>['items'=>[['slug'=>'old-post','title'=>'Old post']]],'pages'=>['items'=>[['slug'=>'about','title'=>'About']]]];
}
require dirname(__DIR__).'/lpcms-storage.php';
function check($condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
function remove_dir($path): void { foreach(scandir($path) as $name) { if($name==='.'||$name==='..')continue; $file=$path.'/'.$name; if(is_dir($file))remove_dir($file);else unlink($file); } rmdir($path); }
try {
  check(cms_storage_sqlite_available(),'PDO_SQLITE required');
  $source=cms_storage_load();
  check($source===cms_default_data(),'Initial JSON creation');
  check(cms_storage_mode()==='hybrid','Automatic hybrid');
  check(!file_exists($base.'/private/content.sqlite'),'No SQLite initialization or migration for existing data');
  check(cms_storage_save($source),'Unchanged save');
  check(cms_hybrid_read_raw()===$source,'Legacy JSON unchanged');
  $revision=cms_storage_revision($source);
  $updated=$source;
  $new=['id'=>'3','slug'=>'new','category'=>'a','title'=>'New product','i18n'=>['lv'=>['title'=>'Jauns produkts']]];
  array_splice($updated['products']['items'],1,0,[$new]);
  $updated['blog']['items'][]=['slug'=>'new-post','title'=>'New post'];
  $updated['settings']['forms']['submissions']=[['type'=>'contact','message'=>'Hello'],['type'=>'order','message'=>'Order']];
  $updated['pages']['items'][]=['slug'=>'new-page','title'=>'New page'];
  check(cms_storage_save($updated),'Hybrid write');
  check(cms_storage_load()===$updated,'Logical snapshot identical to input including order');
  $raw=cms_hybrid_read_raw();$generation=cms_hybrid_generation($raw);
  $static=cms_storage_public_cache_snapshot();
  check(count($static['products']['items'])===2&&!isset($static['_lpcms_hybrid']),'Public cache metadata bypasses SQLite document assembly');
  $cacheRevision=$GLOBALS['cms_storage_cache_revision'];
  check($generation!=='','Atomic commit marker');
  check($raw['pages']===$updated['pages'],'Pages remain JSON');
  check($raw['products']['items']===$source['products']['items'],'Existing products not migrated');
  check($raw['blog']['items']===$source['blog']['items'],'Existing blog posts not migrated');
  check($raw['settings']['forms']['submissions']===[['type'=>'contact','message'=>'Hello']],'Contact stays JSON, order uses SQLite');
  $db=cms_hybrid_pdo();
  check((int)$db->query("SELECT COUNT(*) FROM hybrid_refs")->fetchColumn()===3,'Only three new documents are stored in SQLite');
  check($db->query("PRAGMA quick_check")->fetchColumn()==='ok','SQLite integrity');unset($db);
  $list=cms_storage_locked(fn()=>cms_hybrid_query(cms_hybrid_read_raw(),'products.items',['limit'=>1,'offset'=>1]),false);
  check($list['items']===[$new]&&$list['total']===3&&$list['hasMore'],'Paged interleaved products');
  $list=cms_storage_locked(fn()=>cms_hybrid_query(cms_hybrid_read_raw(),'products.items',['category'=>'a','limit'=>2]),false);
  check($list['items']===[$source['products']['items'][0],$new]&&$list['total']===2,'Filter over JSON and SQLite');
  $list=cms_storage_locked(fn()=>cms_hybrid_query(cms_hybrid_read_raw(),'products.items',['search'=>'NEW PRODUCT']),false);
  check($list['items']===[$new],'Search SQLite');
  $updated['pages']['items'][0]['title']='Updated page';
  check(cms_storage_save($updated),'Page-only write');
  check(cms_hybrid_generation(cms_hybrid_read_raw())===$generation,'Page-only save does not create a SQLite generation');
  cms_storage_public_cache_snapshot();check($GLOBALS['cms_storage_cache_revision']!==$cacheRevision,'Static change invalidates cache revision');
  $updated['products']['items'][0]['title']='Legacy product edited';
  check(cms_storage_save($updated),'Legacy product edit');
  check(cms_hybrid_read_raw()['products']['items'][0]['title']==='Legacy product edited','Legacy product remains JSON');
  $GLOBALS['cms_storage_revision']=$revision;
  check(!cms_storage_save($source),'Stale write rejected');
  check(cms_storage_load()===$updated,'Stale write does not change data');
  array_splice($updated['products']['items'],1,1);
  check(cms_storage_save($updated)&&cms_storage_load()===$updated,'Delete SQLite product');
  $updated['products']['items']=[];
  check(cms_storage_save($updated)&&cms_storage_load()===$updated,'Retain empty collection');
  check(cms_storage_merge_defaults(cms_default_data(),$updated)['products']['items']===[],'No revival of deleted defaults');
  $backup=cms_storage_locked(fn()=>cms_storage_backup_unlocked(cms_storage_read_unlocked()));
  check(cms_storage_decode(file_get_contents($base.'/private/'.$backup))===$updated,'Logical backup contains both sources without marker');
  // Existing v0.12.0 all-SQLite deployments are not automatically moved.
  cms_storage_write_sqlite($source,true);
  cms_storage_atomic($base.'/private/mode.json',cms_storage_encode(['mode'=>'sqlite']));
  check(cms_storage_mode()==='sqlite'&&cms_storage_load()===$source,'Legacy SQLite compatibility');
  $hash=password_hash('secure test-root 123',PASSWORD_DEFAULT);
  $_SESSION=['cms_csrf'=>'session-one'];check(!cms_storage_root_super_verified(),'Unverified Super Admin session rejected');
  $_SESSION['cms_super_verified']='session-one';cms_storage_root_unlock($hash);
  check(cms_storage_root_super_verified()&&cms_storage_root_active($hash),'Root OTP session and password');
  $_SESSION['cms_csrf']='new-session';check(!cms_storage_root_active($hash)&&!cms_storage_root_super_verified(),'Session binding');
  $_SESSION['cms_csrf']='session-one';$_SESSION['storage_root_until']=time()-1;check(!cms_storage_root_active($hash),'Root expiry');
  echo "Hybrid storage tests passed.\n";
}finally{remove_dir($base);}
