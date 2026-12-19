<?php
$base=sys_get_temp_dir().'/lpcms-graphql-test-'.bin2hex(random_bytes(6));$web=$base.'/web';mkdir($base,0700);mkdir($web,0700);mkdir($web.'/assets',0700);
foreach(['index.php','lpcms-storage.php','lpcms-hybrid.php','lpcms-graphql.php'] as $file)copy(dirname(__DIR__).'/'.$file,$web.'/'.$file);
foreach(['i18n.json','storage-i18n.json'] as $file)copy(dirname(__DIR__).'/assets/'.$file,$web.'/assets/'.$file);
$_SERVER['DOCUMENT_ROOT']=$web;putenv('LPCMS_STORAGE_DIR='.$base.'/private');define('DATA_FILE',$web.'/data.json');define('CMS_VERSION','test');
function cms_default_data(): array {return ['settings'=>['defaultLang'=>'en','languages'=>[['code'=>'en'],['code'=>'lv']],'headless'=>['enabled'=>true,'graphqlEnabled'=>true],'forms'=>['submissions'=>[['type'=>'contact','message'=>'Private']]]],'pages'=>['items'=>[['slug'=>'about','title'=>'About','i18n'=>['lv'=>['title'=>'Par mums']]]]],'products'=>['items'=>[['id'=>'p1','slug'=>'legacy','title'=>'Legacy','category'=>'demo']]],'blog'=>['items'=>[]]];}
require dirname(__DIR__).'/lpcms-storage.php';
function check($condition,string $label):void{if(!$condition)throw new RuntimeException($label);}
function remove_dir($path):void{foreach(scandir($path) as $name){if($name==='.'||$name==='..')continue;$file=$path.'/'.$name;if(is_dir($file))remove_dir($file);else unlink($file);}rmdir($path);}
function query_api(string $web,string $query,array $vars=[]):array{
  $code='$_GET='.var_export(['api'=>'graphql','query'=>$query,'variables'=>$vars],true).'; $_SERVER["DOCUMENT_ROOT"]='.var_export($web,true).'; $_SERVER["REQUEST_METHOD"]="GET"; $_SERVER["REQUEST_URI"]="/?api=graphql"; $_SERVER["SCRIPT_NAME"]="/index.php"; require '.var_export($web.'/index.php',true).';';
  $out=shell_exec(escapeshellarg(PHP_BINARY).' -d display_errors=stderr -r '.escapeshellarg($code));
  return json_decode((string)$out,true,512,JSON_THROW_ON_ERROR);
}
try {
  $data=cms_storage_load();$data['products']['items'][]=['id'=>'p2','slug'=>'new','title'=>'New','category'=>'demo','i18n'=>['lv'=>['title'=>'Jauns']]];
  $data['blog']['items'][]=['slug'=>'blog','title'=>'Post','i18n'=>['lv'=>['title'=>'Raksts']]];
  check(cms_storage_save($data),'Fixture hybrid data');
  $r=query_api($web,'query Q($lang: String!, $limit: Int!) { page(slug:"about",lang:$lang){ title slug } productList(limit:$limit,offset:1,category:"demo",lang:$lang){ total hasMore items { title slug } } postList(lang:$lang){ items { title } } }',['lang'=>'lv','limit'=>1]);
  check(($r['data']['page']['title']??null)==='Par mums','Localized JSON page');
  check(($r['data']['productList']['total']??null)===2&&($r['data']['productList']['items'][0]['title']??null)==='Jauns','Localized paginated SQLite record');
  check(($r['data']['postList']['items'][0]['title']??null)==='Raksts','Localized post');
  $r=query_api($web,'{ product(slug:"new") { title } products { items { slug } } hidden:path(value:"settings.forms") }');
  check(($r['data']['product']['title']??null)==='New'&&count($r['data']['products']['items']??[])===2,'Legacy GraphQL compatibility');
  check(array_key_exists('hidden',$r['data'])&&$r['data']['hidden']===null,'Private forms are excluded');
  $r=query_api($web,'{ postList(lang:"xx") { total } }');check(isset($r['errors']),'Invalid language rejected');
  $r=query_api($web,'mutation { products { items } }');check(isset($r['errors']),'Mutations rejected');
  $dict=json_decode(file_get_contents($web.'/assets/storage-i18n.json'),true,512,JSON_THROW_ON_ERROR);
  check(count($dict)===13,'All 13 non-English languages available');
  $keys=array_keys($dict['lv']);foreach($dict as $language=>$map)check(array_keys($map)===$keys,'Complete storage UI dictionary: '.$language);
  echo "GraphQL and language integration tests passed.\n";
}finally{remove_dir($base);}
