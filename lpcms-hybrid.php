<?php
// Automatic split storage: legacy JSON remains authoritative for existing records;
// new blog / commerce documents live in SQLite. The JSON commit marker selects
// a complete immutable SQLite generation, so a failed write cannot expose half a save.
if (!defined('DATA_FILE') || !defined('CMS_VERSION')) { http_response_code(404); exit; }

function cms_hybrid_paths(): array {
  return ['blog.items','products.items','products.categories','settings.abandonedCart.carts','settings.forms.submissions'];
}
function cms_hybrid_supported(): bool {
  if (!cms_storage_sqlite_available()) return false;
  try {
    $dir = cms_storage_private_dir();
    return is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir));
  } catch (Throwable $e) { return false; }
}
function cms_hybrid_pdo(bool $create = false): PDO {
  if (!cms_storage_sqlite_available()) throw new RuntimeException('Enable PDO_SQLITE to access the hybrid database.');
  $path = cms_storage_private_dir() . '/content.sqlite';
  if (!$create && !is_file($path)) throw new RuntimeException('Hybrid database is missing; restore the matching JSON and SQLite backup.');
  if ($create) cms_storage_prepare_private();
  $db = new PDO('sqlite:' . $path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $db->exec('PRAGMA busy_timeout=5000');
  $db->exec('PRAGMA synchronous=FULL');
  if ($create) {
    $db->exec('PRAGMA journal_mode=WAL');
    $db->exec('CREATE TABLE IF NOT EXISTS hybrid_documents (digest TEXT PRIMARY KEY, slug TEXT NOT NULL, category TEXT NOT NULL, search_text TEXT NOT NULL, payload TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS hybrid_generations (id TEXT PRIMARY KEY)');
    $db->exec('CREATE TABLE IF NOT EXISTS hybrid_refs (generation TEXT NOT NULL, path TEXT NOT NULL, position INTEGER NOT NULL, digest TEXT NOT NULL, PRIMARY KEY(generation,path,position))');
    $db->exec('CREATE INDEX IF NOT EXISTS hybrid_slug ON hybrid_documents(slug)');
    $db->exec('CREATE INDEX IF NOT EXISTS hybrid_category ON hybrid_documents(category)');
    $db->exec('CREATE INDEX IF NOT EXISTS hybrid_ref_digest ON hybrid_refs(digest)');
    @chmod($path,0600);
  }
  return $db;
}
function cms_hybrid_read_raw(): array {
  return is_file(DATA_FILE) ? cms_storage_decode((string)file_get_contents(DATA_FILE)) : cms_default_data();
}
function cms_hybrid_generation(array $raw): string {
  if (!array_key_exists('_lpcms_hybrid',$raw)) return '';
  $id = $raw['_lpcms_hybrid']['generation'] ?? '';
  if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) throw new RuntimeException('Invalid hybrid commit marker.');
  return $id;
}
function cms_hybrid_db_for(array $raw): ?PDO {
  $generation = cms_hybrid_generation($raw);
  if ($generation === '') return null;
  $db = cms_hybrid_pdo();
  $check = $db->prepare('SELECT 1 FROM hybrid_generations WHERE id=?');
  $check->execute([$generation]);
  if (!$check->fetchColumn()) throw new RuntimeException('Hybrid database generation missing; restore a matching backup.');
  return $db;
}
function cms_hybrid_eligible(string $path, $item): bool {
  if (!is_array($item)) return false;
  if ($path !== 'settings.forms.submissions') return true;
  return in_array(strtolower((string)($item['type'] ?? '')),['order','quote','checkout','cart'],true);
}
function cms_hybrid_key($item): string {
  if (is_array($item)) {
    foreach (['id','code','slug','sku','token'] as $field)
      if (isset($item[$field]) && is_scalar($item[$field]) && (string)$item[$field] !== '')
        return $field . ':' . (string)$item[$field];
  }
  return 'json:' . hash('sha256',cms_storage_encode($item));
}
function cms_hybrid_rows(PDO $db,string $generation,string $path): array {
  $q=$db->prepare('SELECT r.position,d.payload FROM hybrid_refs r JOIN hybrid_documents d ON d.digest=r.digest WHERE r.generation=? AND r.path=? ORDER BY r.position');
  $q->execute([$generation,$path]); $result=[];
  foreach($q as $row) $result[(int)$row['position']]=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
  return $result;
}
function cms_hybrid_merge_list(array $legacy,array $sqlite): array {
  if (!$sqlite) return $legacy;
  $count=count($legacy)+count($sqlite); $next=[]; $i=0;
  for($p=0;$p<$count;$p++) {
    if (array_key_exists($p,$sqlite)) $next[]=$sqlite[$p];
    elseif(array_key_exists($i,$legacy)) $next[]=$legacy[$i++];
    else throw new RuntimeException('Hybrid document position is invalid.');
  }
  if($i!==count($legacy) || count($next)!==$count || max(array_keys($sqlite)) >= $count) throw new RuntimeException('Hybrid collection is inconsistent.');
  return $next;
}
function cms_hybrid_read(): array { return cms_hybrid_read_from_raw(cms_hybrid_read_raw()); }
function cms_hybrid_read_from_raw(array $raw): array {
  $generation=cms_hybrid_generation($raw);
  if($generation==='')return $raw;
  $db=cms_hybrid_db_for($raw); unset($raw['_lpcms_hybrid']);
  foreach(cms_hybrid_paths() as $path) {
    $items=cms_storage_path_get($raw,$path,$found);
    if(!$found) $items=[];
    if(!is_array($items) || !cms_storage_is_list($items)) throw new RuntimeException('Invalid hybrid collection.');
    $rows=cms_hybrid_rows($db,$generation,$path);
    if($found || $rows) cms_storage_path_set($raw,$path,cms_hybrid_merge_list($items,$rows));
  }
  return $raw;
}
function cms_hybrid_fold(string $s): string {
  return function_exists('mb_strtolower') ? mb_strtolower($s,'UTF-8') : strtolower($s);
}
function cms_hybrid_write(array $data): void {
  unset($data['_lpcms_hybrid']);
  $raw=cms_hybrid_read_raw(); $previous=cms_hybrid_generation($raw); $oldDb=cms_hybrid_db_for($raw);
  $next=$data; $sqlite=[]; $currentRows=[];
  foreach(cms_hybrid_paths() as $path) {
    $oldLegacy=cms_storage_path_get($raw,$path,$oldFound);
    if(!is_array($oldLegacy) || !cms_storage_is_list($oldLegacy)) $oldLegacy=[];
    $oldSqlite=$oldDb?cms_hybrid_rows($oldDb,$previous,$path):[];
    $currentRows[$path]=$oldSqlite;
    $legacyKeys=[]; $sqliteKeys=[]; $legacyExact=[]; $sqliteExact=[];
    foreach($oldLegacy as $item) { $key=cms_hybrid_key($item); $hash=cms_storage_revision([$item]); $legacyKeys[$key]=($legacyKeys[$key]??0)+1; $legacyExact[$hash]=($legacyExact[$hash]??0)+1; }
    foreach($oldSqlite as $item) { $key=cms_hybrid_key($item); $hash=cms_storage_revision([$item]); $sqliteKeys[$key]=($sqliteKeys[$key]??0)+1; $sqliteExact[$hash]=($sqliteExact[$hash]??0)+1; }
    $items=cms_storage_path_get($data,$path,$found);
    $sqlite[$path]=[];
    if(!$found)continue;
    if(!is_array($items) || !cms_storage_is_list($items)) throw new RuntimeException('Hybrid collections must be JSON lists: '.$path);
    // First match unchanged documents across both stores. Then match edited
    // stable identities. This prevents ownership flips on duplicate slugs.
    $owners=[];
    foreach($items as $position=>$item) {
      $key=cms_hybrid_key($item);$hash=cms_storage_revision([$item]);
      if(($legacyExact[$hash]??0)>0) { $legacyExact[$hash]--; $legacyKeys[$key]--; $owners[$position]='json'; }
      elseif(($sqliteExact[$hash]??0)>0) { $sqliteExact[$hash]--; $sqliteKeys[$key]--; $owners[$position]='sqlite'; }
    }
    $legacy=[];
    foreach($items as $position=>$item) {
      $key=cms_hybrid_key($item);$owner=$owners[$position]??'';
      if($owner==='') {
        if(($legacyKeys[$key]??0)>0){$legacyKeys[$key]--;$owner='json';}
        elseif(($sqliteKeys[$key]??0)>0){$sqliteKeys[$key]--;$owner='sqlite';}
        else $owner=cms_hybrid_eligible($path,$item)?'sqlite':'json';
      }
      if($owner==='json'||!cms_hybrid_eligible($path,$item)) $legacy[]=$item;
      else $sqlite[$path][$position]=$item;
    }
    cms_storage_path_set($next,$path,$legacy);
  }
  if($sqlite===$currentRows) {
    // A pages-only edit need not write to SQLite or create another generation.
    if($previous!=='')$next['_lpcms_hybrid']=['generation'=>$previous];
    cms_storage_atomic(DATA_FILE,cms_storage_encode($next,true)); return;
  }
  // Persist the automatic engine choice before publishing references. If a
  // later step fails, old data.json still points at the previous generation.
  $dir=cms_storage_prepare_private();
  cms_storage_atomic($dir.'/mode.json',cms_storage_encode(['mode'=>'hybrid']));
  $db=cms_hybrid_pdo(true); $id=bin2hex(random_bytes(16));
  $db->beginTransaction();
  try {
    $db->prepare('INSERT INTO hybrid_generations(id) VALUES(?)')->execute([$id]);
    $doc=$db->prepare('INSERT OR IGNORE INTO hybrid_documents(digest,slug,category,search_text,payload) VALUES(?,?,?,?,?)');
    $ref=$db->prepare('INSERT INTO hybrid_refs(generation,path,position,digest) VALUES(?,?,?,?)');
    foreach($sqlite as $path=>$rows)foreach($rows as $position=>$item){
      $payload=cms_storage_encode($item); $digest=hash('sha256',$payload);
      $slug=is_array($item)&&is_scalar($item['slug']??null)?(string)$item['slug']:'';
      $category=is_array($item)&&is_scalar($item['category']??null)?(string)$item['category']:'';
      $doc->execute([$digest,$slug,$category,cms_hybrid_fold($payload),$payload]);
      $ref->execute([$id,$path,$position,$digest]);
    }
    $db->commit();
  } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
  $next['_lpcms_hybrid']=['generation'=>$id];
  cms_storage_atomic(DATA_FILE,cms_storage_encode($next,true));
  // Garbage collection is best-effort, after the only commit point. The
  // common outer storage lock excludes readers and competing writers.
  try {
    $db->beginTransaction();
    $db->prepare('DELETE FROM hybrid_refs WHERE generation<>?')->execute([$id]);
    $db->prepare('DELETE FROM hybrid_generations WHERE id<>?')->execute([$id]);
    $db->exec('DELETE FROM hybrid_documents WHERE NOT EXISTS (SELECT 1 FROM hybrid_refs WHERE digest=hybrid_documents.digest)');
    $db->commit();
  } catch(Throwable $e) { if($db->inTransaction())$db->rollBack();error_log('LPCMS hybrid cleanup: '.$e->getMessage()); }
}
function cms_hybrid_document_positions(array $legacy,array $sqlitePositions): array {
  $set=array_fill_keys($sqlitePositions,true);$count=count($legacy)+count($sqlitePositions);$positions=[];$i=0;
  for($p=0;$p<$count;$p++)if(!isset($set[$p]))$positions[$p]=$legacy[$i++];
  if($i!==count($legacy)||($sqlitePositions&&max($sqlitePositions)>=$count))throw new RuntimeException('Hybrid positions are inconsistent.');
  return $positions;
}
function cms_hybrid_matches($item,string $category,string $search,string $slug=''): bool {
  if(!is_array($item))return false;
  if($slug!==''&&(string)($item['slug']??'')!==$slug)return false;
  if($category!==''&&(string)($item['category']??'')!==$category)return false;
  return $search===''||str_contains(cms_hybrid_fold(cms_storage_encode($item)), $search);
}
// Caller holds the storage lock. Only selected SQLite payloads are decoded;
// JSON legacy entries are filtered in memory. Global ordering is identical
// to the Admin list, even when the two physical sources interleave.
function cms_hybrid_query(array $raw,string $path,array $args): array {
  if(!in_array($path,['products.items','blog.items'],true))throw new RuntimeException('Unsupported public collection.');
  $limit=max(1,min(100,(int)($args['limit']??20)));$offset=max(0,min(10000,(int)($args['offset']??0)));
  $category=is_scalar($args['category']??null)?substr((string)$args['category'],0,200):'';
  $slug=is_scalar($args['slug']??null)?substr((string)$args['slug'],0,200):'';
  $search=is_scalar($args['search']??null)?cms_hybrid_fold(substr((string)$args['search'],0,200)):'';
  $legacy=cms_storage_path_get($raw,$path,$found);
  if(!is_array($legacy)||!cms_storage_is_list($legacy))$legacy=[];
  $generation=cms_hybrid_generation($raw);$db=cms_hybrid_db_for($raw);
  $positions=[];$sqlite=[];$totalSql=0;
  if($db){
    if($legacy){$p=$db->prepare('SELECT position FROM hybrid_refs WHERE generation=? AND path=? ORDER BY position');$p->execute([$generation,$path]);$positions=array_map('intval',$p->fetchAll(PDO::FETCH_COLUMN));}
    $from=' FROM hybrid_refs r JOIN hybrid_documents d ON r.digest=d.digest WHERE r.generation=? AND r.path=?';$params=[$generation,$path];
    if($category!==''){$from.=' AND d.category=?';$params[]=$category;}
    if($slug!==''){$from.=' AND d.slug=?';$params[]=$slug;}
    if($search!==''){$from.=' AND instr(d.search_text,?)>0';$params[]=$search;}
    $q=$db->prepare('SELECT COUNT(*)'.$from);$q->execute($params);$totalSql=(int)$q->fetchColumn();
    // Fetch at most offset+limit from SQL, not the whole document collection.
    if(!$legacy){$sqlOffset=$offset;$max=$limit;}else{$sqlOffset=0;$max=$offset+$limit;}
    $q=$db->prepare('SELECT r.position,d.payload'.$from.' ORDER BY r.position LIMIT '.(int)$max.' OFFSET '.(int)$sqlOffset);$q->execute($params);
    foreach($q as $row)$sqlite[(int)$row['position']]=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
  }
  if(!$legacy)return ['items'=>array_values($sqlite),'total'=>$totalSql,'limit'=>$limit,'offset'=>$offset,'hasMore'=>$offset+$limit<$totalSql];
  $matches=array_filter(cms_hybrid_document_positions($legacy,$positions),fn($item)=>cms_hybrid_matches($item,$category,$search,$slug));
  $total=count($matches)+$totalSql;
  $all=$matches+$sqlite;ksort($all,SORT_NUMERIC);
  return ['items'=>array_values(array_slice($all,$offset,$limit,true)),'total'=>$total,'limit'=>$limit,'offset'=>$offset,'hasMore'=>$offset+$limit<$total];
}
