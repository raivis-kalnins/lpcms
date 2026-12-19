<?php
// LPCMS storage adapter and root-only document manager. Loaded by index.php.
if (!defined('CMS_VERSION') || !defined('DATA_FILE')) { http_response_code(404); exit; }
require_once __DIR__ . '/lpcms-hybrid.php';

function cms_storage_private_dir(): string {
  $configured = getenv('LPCMS_STORAGE_DIR');
  $docroot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: realpath(dirname(DATA_FILE));
  $dir = $configured ?: dirname($docroot) . '/.lpcms-private-' . substr(hash('sha256', DATA_FILE), 0, 16);
  if (!str_starts_with($dir, DIRECTORY_SEPARATOR) && !preg_match('/^[A-Za-z]:[\\\\\/]/', $dir))
    throw new RuntimeException('LPCMS_STORAGE_DIR must be an absolute path outside the web root.');
  $resolved = realpath($dir);
  $parent = realpath(dirname($dir));
  if ($resolved === false && $parent === false) throw new RuntimeException('The private storage parent directory must exist.');
  $candidate = $resolved ?: $parent . DIRECTORY_SEPARATOR . basename($dir);
  $root = rtrim($docroot, DIRECTORY_SEPARATOR);
  if ($candidate === $root || str_starts_with($candidate, $root . DIRECTORY_SEPARATOR)) throw new RuntimeException('Storage must be outside the document root.');
  return $candidate;
}
function cms_storage_prepare_private(): string {
  $dir = cms_storage_private_dir();
  if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) throw new RuntimeException('Create a writable private directory outside the web root and set LPCMS_STORAGE_DIR.');
  if (!is_writable($dir)) throw new RuntimeException('The private storage directory is not writable.');
  return $dir;
}
function cms_storage_encode($value, bool $pretty = false): string {
  return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | ($pretty ? JSON_PRETTY_PRINT : 0));
}
function cms_storage_decode(string $json): array {
  $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
  if (!is_array($value)) throw new RuntimeException('Expected a JSON object or array.');
  return $value;
}
function cms_storage_atomic(string $path, string $content): void {
  $temp = tempnam(dirname($path), '.lpcms-');
  if ($temp === false) throw new RuntimeException('Could not create temporary storage file.');
  try {
    @chmod($temp, 0600);
    if (file_put_contents($temp, $content) !== strlen($content) || !rename($temp, $path)) throw new RuntimeException('Could not write storage file.');
  } finally {
    if (is_file($temp)) @unlink($temp);
  }
}
function cms_storage_locked(callable $fn, bool $exclusive = true) {
  $handle = @fopen(DATA_FILE . '.lock', 'c+b');
  if (!$handle) throw new RuntimeException('Could not open storage lock.');
  try {
    if (!flock($handle, $exclusive ? LOCK_EX : LOCK_SH)) throw new RuntimeException('Could not lock storage.');
    return $fn();
  } finally { flock($handle, LOCK_UN); fclose($handle); }
}
function cms_storage_mode(): string {
  $path = cms_storage_private_dir() . '/mode.json';
  if (!file_exists($path)) return cms_hybrid_supported() ? 'hybrid' : 'json';
  $config = cms_storage_decode((string)file_get_contents($path));
  if (!in_array($config['mode'] ?? '', ['json','sqlite','hybrid'], true)) throw new RuntimeException('Invalid storage mode configuration.');
  return $config['mode'] === 'json' && cms_hybrid_supported() ? 'hybrid' : $config['mode'];
}
function cms_storage_sqlite_available(): bool {
  return class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true);
}
function cms_storage_pdo(bool $create = false): PDO {
  if (!cms_storage_sqlite_available()) throw new RuntimeException('Enable the PHP PDO_SQLITE extension.');
  $path = cms_storage_private_dir() . '/lpcms.sqlite';
  if (!$create && !is_file($path)) throw new RuntimeException('SQLite database is missing. Restore a backup before continuing.');
  if ($create) cms_storage_prepare_private();
  $db = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $db->exec('PRAGMA busy_timeout=5000');
  $db->exec('PRAGMA synchronous=FULL');
  if ($create) {
    $db->exec('PRAGMA journal_mode=WAL');
    $db->exec('CREATE TABLE IF NOT EXISTS sections (name TEXT PRIMARY KEY, payload TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS collections (path TEXT PRIMARY KEY)');
    $db->exec('CREATE TABLE IF NOT EXISTS records (path TEXT NOT NULL, position INTEGER NOT NULL, slug TEXT, sku TEXT, payload TEXT NOT NULL, PRIMARY KEY(path, position))');
    $db->exec('CREATE INDEX IF NOT EXISTS records_slug ON records(path, slug)');
    $db->exec('CREATE INDEX IF NOT EXISTS records_sku ON records(path, sku)');
    @chmod($path, 0600);
  }
  return $db;
}
function cms_storage_collections(): array {
  return ['products.items','products.categories','blog.items','pages.items','booking.bookings','booking.services','settings.forms.submissions','settings.users.items','settings.abandonedCart.carts','settings.demoIntakeAdmin.requests'];
}
function cms_storage_path_get(array $data, string $path, ?bool &$found = null) {
  $found = true;
  foreach (explode('.', $path) as $key) {
    if (!is_array($data) || !array_key_exists($key, $data)) { $found = false; return null; }
    $data = $data[$key];
  }
  return $data;
}
function cms_storage_path_set(array &$data, string $path, $value): void {
  $ref =& $data;
  foreach (explode('.', $path) as $key) { if (!is_array($ref)) throw new RuntimeException('Invalid document path.'); $ref =& $ref[$key]; }
  $ref = $value;
}
function cms_storage_is_list(array $value): bool {
  return $value === [] || array_keys($value) === range(0, count($value) - 1);
}
function cms_storage_read_sqlite(): array {
  $db = cms_storage_pdo();
  $db->beginTransaction();
  try {
    $data = [];
    foreach ($db->query('SELECT name, payload FROM sections ORDER BY rowid') as $row)
      $data[$row['name']] = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
    if (!$data) throw new RuntimeException('SQLite storage is empty.');
    $records = [];
    foreach ($db->query('SELECT path FROM collections') as $row) $records[$row['path']] = [];
    foreach ($db->query('SELECT path, payload FROM records ORDER BY path, position') as $row) {
      if (!array_key_exists($row['path'], $records)) throw new RuntimeException('Invalid SQLite collection.');
      $records[$row['path']][] = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
    }
    foreach ($records as $path => $items) cms_storage_path_set($data, $path, $items);
    $db->commit();
    return $data;
  } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
}
function cms_storage_write_sqlite(array $data, bool $create = false): void {
  $db = cms_storage_pdo($create);
  $db->beginTransaction();
  try {
    $sections = $data;
    $collections = [];
    foreach (cms_storage_collections() as $path) {
      $items = cms_storage_path_get($sections, $path, $found);
      if (!$found || !is_array($items) || !cms_storage_is_list($items)) continue;
      $collections[$path] = $items;
      cms_storage_path_set($sections, $path, []);
    }
    $db->exec('DELETE FROM sections');
    $insert = $db->prepare('INSERT INTO sections(name,payload) VALUES(?,?)');
    foreach ($sections as $key => $value) $insert->execute([(string)$key, cms_storage_encode($value)]);
    $collection = $db->prepare('INSERT OR IGNORE INTO collections(path) VALUES(?)');
    $record = $db->prepare('INSERT OR REPLACE INTO records(path,position,slug,sku,payload) VALUES(?,?,?,?,?)');
    $removeRecords = $db->prepare('DELETE FROM records WHERE path=?');
    $removeCollection = $db->prepare('DELETE FROM collections WHERE path=?');
    $trim = $db->prepare('DELETE FROM records WHERE path=? AND position>=?');
    $existing = [];
    foreach ($db->query('SELECT path,position,payload FROM records') as $row) $existing[$row['path']][(int)$row['position']] = $row['payload'];
    foreach ($db->query('SELECT path FROM collections')->fetchAll(PDO::FETCH_COLUMN) as $path) {
      if (!array_key_exists($path,$collections)) { $removeRecords->execute([$path]); $removeCollection->execute([$path]); }
    }
    foreach ($collections as $path => $items) {
      $collection->execute([$path]);
      $trim->execute([$path,count($items)]);
      foreach ($items as $i => $item) {
        $json = cms_storage_encode($item);
        if (($existing[$path][$i] ?? null) === $json) continue;
        $record->execute([$path, $i, is_array($item) && is_scalar($item['slug'] ?? null) ? (string)$item['slug'] : null, is_array($item) && is_scalar($item['sku'] ?? null) ? (string)$item['sku'] : null, $json]);
      }
    }
    $db->commit();
  } catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
}
function cms_storage_read_unlocked(): array {
  $mode = cms_storage_mode();
  if ($mode === 'sqlite') return cms_storage_read_sqlite(); // Preserve already-activated v0.12 installations.
  if ($mode === 'hybrid') return cms_hybrid_read();
  $raw = cms_hybrid_read_raw();
  if (array_key_exists('_lpcms_hybrid',$raw)) throw new RuntimeException('Hybrid storage is unavailable; PDO_SQLITE and the private database are required.');
  return $raw;
}
function cms_storage_write_unlocked(array $data): void {
  $mode = cms_storage_mode();
  if ($mode === 'sqlite') cms_storage_write_sqlite($data);
  elseif ($mode === 'hybrid') cms_hybrid_write($data);
  else cms_storage_atomic(DATA_FILE, cms_storage_encode($data, true));
}
function cms_storage_revision(array $data): string { return hash('sha256', cms_storage_encode($data)); }
function cms_storage_load(): array {
  if (!is_file(DATA_FILE) && cms_storage_mode() !== 'sqlite') {
    cms_storage_locked(function () { if (!is_file(DATA_FILE)) cms_storage_atomic(DATA_FILE,cms_storage_encode(cms_default_data(),true)); });
  }
  [$data,$cacheRevision] = cms_storage_locked(function () {
    $mode=cms_storage_mode();
    if($mode==='sqlite') { $data=cms_storage_read_sqlite(); return [$data,cms_storage_revision($data)]; }
    $raw=cms_hybrid_read_raw();
    if($mode==='json'&&isset($raw['_lpcms_hybrid'])) throw new RuntimeException('Hybrid storage is unavailable.');
    return [$mode==='hybrid'?cms_hybrid_read_from_raw($raw):$raw,cms_storage_revision($raw)];
  },false);
  $GLOBALS['cms_storage_revision'] = cms_storage_revision($data);
  $GLOBALS['cms_storage_cache_revision'] = $cacheRevision;
  return $data;
}
// Public HTML cache needs only static JSON + committed generation, not the
// full blog or catalogue. Verify the generation exists before serving.
function cms_storage_public_cache_snapshot(): ?array {
  if(!is_file(DATA_FILE))return null;
  return cms_storage_locked(function(){
    $mode=cms_storage_mode();
    if($mode==='sqlite')return null;
    $raw=cms_hybrid_read_raw();
    if(isset($raw['_lpcms_hybrid'])) {
      if($mode!=='hybrid')return null;
      cms_hybrid_db_for($raw);
    }
    $GLOBALS['cms_storage_cache_revision']=cms_storage_revision($raw);
    unset($raw['_lpcms_hybrid']);
    return $raw;
  },false);
}
function cms_storage_save(array $data): bool {
  unset($data['_lpcms_hybrid']);
  try {
    return cms_storage_locked(function () use ($data) {
      $current = cms_storage_read_unlocked();
      if (!isset($GLOBALS['cms_storage_revision']) || !hash_equals(cms_storage_revision($current), $GLOBALS['cms_storage_revision'])) return false;
      cms_storage_write_unlocked($data);
      $GLOBALS['cms_storage_revision'] = cms_storage_revision($data);
      return true;
    });
  } catch (Throwable $error) { error_log('LPCMS storage save failed: ' . $error->getMessage()); return false; }
}
function cms_storage_backup_unlocked(array $data): string {
  $id = 'backup-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(5)) . '.json';
  cms_storage_atomic(cms_storage_prepare_private() . '/' . $id, cms_storage_encode($data, true));
  return $id;
}
// Preserve complete lists (including deliberate deletions); merge only object-like maps.
function cms_storage_merge_defaults(array $defaults, array $data): array {
  foreach ($data as $key => $value) {
    if (is_array($value) && isset($defaults[$key]) && is_array($defaults[$key]) && !cms_storage_is_list($defaults[$key]) && ($value === [] || !cms_storage_is_list($value)))
      $defaults[$key] = cms_storage_merge_defaults($defaults[$key], $value);
    else $defaults[$key] = $value;
  }
  return $defaults;
}

function cms_storage_root_hash(): string {
  $configured = getenv('LPCMS_ROOT_PASSWORD_HASH');
  if ($configured !== false && $configured !== '') return $configured;
  $path = cms_storage_private_dir() . '/root.json';
  if (!is_file($path)) return '';
  $config = cms_storage_decode((string)file_get_contents($path));
  if (empty($config['hash']) || !is_string($config['hash'])) throw new RuntimeException('Root configuration is invalid.');
  return $config['hash'];
}
function cms_storage_root_super_verified(): bool {
  return !empty($_SESSION['cms_csrf']) && hash_equals((string)$_SESSION['cms_csrf'], (string)($_SESSION['cms_super_verified'] ?? ''));
}
function cms_storage_root_active(string $hash): bool {
  return $hash !== '' && !empty($_SESSION['cms_csrf']) && !empty($_SESSION['storage_root_until'])
    && $_SESSION['storage_root_until'] >= time()
    && hash_equals(hash('sha256', $hash . '|' . $_SESSION['cms_csrf']), (string)($_SESSION['storage_root_binding'] ?? ''));
}
function cms_storage_root_unlock(string $hash): void {
  $_SESSION['storage_root_until'] = time() + 900;
  $_SESSION['storage_root_binding'] = hash('sha256', $hash . '|' . $_SESSION['cms_csrf']);
}
function cms_storage_root_password(string $password): void {
  if (strlen($password) < 12 || strlen($password) > 72 || hash_equals(BREAKGLASS_PASSWORD, $password))
    throw new RuntimeException('Use a separate root password of 12–72 bytes, different from the CMS admin password.');
}
function cms_storage_root_attempt(): void {
  cms_storage_locked(function () {
    $path = cms_storage_prepare_private() . '/root-attempts.json';
    $times = is_file($path) ? cms_storage_decode((string)file_get_contents($path)) : [];
    $times = array_values(array_filter($times, fn($time) => is_int($time) && $time > time()-900));
    if (count($times) >= 5) throw new RuntimeException('Too many root login attempts. Try again in 15 minutes.');
    $times[] = time();
    cms_storage_atomic($path, cms_storage_encode($times));
  });
}
function cms_storage_root_reset_attempts(): void {
  cms_storage_locked(function () { cms_storage_atomic(cms_storage_prepare_private() . '/root-attempts.json', '[]'); });
}
function cms_storage_root_csrf(): string {
  return '<input type="hidden" name="csrf" value="' . cms_e((string)($_SESSION['cms_csrf'] ?? '')) . '">';
}
function cms_storage_root_form(string $action, string $contents, string $revision = ''): string {
  return '<form method="post" action="?admin=storage">' . cms_storage_root_csrf() . '<input type="hidden" name="action" value="' . cms_e($action) . '"><input type="hidden" name="revision" value="' . cms_e($revision) . '">' . $contents . '</form>';
}
function cms_storage_ui_language(): string {
  $candidate = (string)($_GET['lang'] ?? $_SESSION['storage_lang'] ?? 'en');
  if (!in_array($candidate,['en','lv','ru','fr','es','de','pl','lt','et','da','no','sv','fi','is'],true)) $candidate='en';
  if (isset($_GET['lang'])) $_SESSION['storage_lang']=$candidate;
  return $candidate;
}
function cms_storage_label(string $text): string {
  static $dictionary = null;
  if ($dictionary === null) {
    $file=__DIR__.'/assets/storage-i18n.json';
    $dictionary=is_file($file)?json_decode((string)file_get_contents($file),true):[];
  }
  $lang=cms_storage_ui_language();
  return htmlspecialchars((string)($dictionary[$lang][$text]??$text),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function cms_storage_root_view(): void {
  cms_storage_ui_language();
  header('Cache-Control: private, no-store, max-age=0');
  header('Pragma: no-cache');
  header('X-Robots-Tag: noindex, nofollow');
  header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
  header('X-Content-Type-Options: nosniff');
  header('Referrer-Policy: no-referrer');
  header('Content-Type: text/html; charset=utf-8');
  if (!cms_is_super_admin() || !cms_storage_root_super_verified()) { http_response_code(403); echo 'Sign out and sign in again using the Super Admin password and e-mail code at /?admin to access this manager.'; exit; }
  $local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true);
  if (!$local && empty($GLOBALS['cmsSecureCookie'])) { http_response_code(403); echo 'HTTPS is required for database administration.'; exit; }

  $message = ''; $error = ''; $hash = ''; $data = []; $active = false;
  try {
    $hash = cms_storage_root_hash();
    $active = cms_storage_root_active($hash);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
      if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['cms_csrf'], $_POST['csrf'])) throw new RuntimeException('Invalid security token.');
      $action = (string)($_POST['action'] ?? '');
      $revision = (string)($_POST['revision'] ?? '');
      if ($action === 'setup') {
        if ($hash !== '') throw new RuntimeException('Root password already configured.');
        cms_storage_root_attempt();
        if (!hash_equals(BREAKGLASS_PASSWORD, (string)($_POST['admin_password'] ?? ''))) throw new RuntimeException('Incorrect Super Admin password.');
        $password = (string)($_POST['password'] ?? '');
        cms_storage_root_password($password);
        if ($password !== (string)($_POST['confirmation'] ?? '')) throw new RuntimeException('Passwords do not match.');
        $hash = cms_storage_locked(function () use ($password) {
          if (cms_storage_root_hash() !== '') throw new RuntimeException('Root password already configured.');
          $newHash = password_hash($password, PASSWORD_DEFAULT);
          cms_storage_atomic(cms_storage_prepare_private() . '/root.json', cms_storage_encode(['hash'=>$newHash]));
          return $newHash;
        });
        cms_storage_root_reset_attempts(); cms_storage_root_unlock($hash); $message = 'Root password configured.';
      } elseif ($action === 'unlock') {
        cms_storage_root_attempt();
        $password = (string)($_POST['password'] ?? '');
        if ($hash === '' || strlen($password) > 72 || !password_verify($password, $hash)) throw new RuntimeException('Incorrect root password.');
        cms_storage_root_reset_attempts(); cms_storage_root_unlock($hash); $message = 'Database unlocked for 15 minutes.';
      } elseif ($action === 'lock') {
        unset($_SESSION['storage_root_until'], $_SESSION['storage_root_binding']);
      } else {
        if (!$active) throw new RuntimeException('Unlock the database manager first.');
        if ($action === 'export') {
          $data = cms_storage_locked(fn() => cms_storage_read_unlocked(), false);
          header('Content-Type: application/json; charset=utf-8');
          header('Content-Disposition: attachment; filename="lpcms-data-' . gmdate('Ymd-His') . '.json"');
          echo cms_storage_encode($data, true); exit;
        } elseif ($action === 'backup') {
          $message = 'Created ' . cms_storage_locked(fn() => cms_storage_backup_unlocked(cms_storage_read_unlocked()));
        } elseif ($action === 'password') {
          if (getenv('LPCMS_ROOT_PASSWORD_HASH')) throw new RuntimeException('Change the server-managed root hash in the server configuration.');
          $password = (string)($_POST['password'] ?? '');
          if (!password_verify((string)($_POST['current_password'] ?? ''), $hash)) throw new RuntimeException('Incorrect current root password.');
          cms_storage_root_password($password);
          if ($password !== (string)($_POST['confirmation'] ?? '')) throw new RuntimeException('Passwords do not match.');
          $hash = cms_storage_locked(function () use ($password, $hash) {
            if (!hash_equals($hash, cms_storage_root_hash())) throw new RuntimeException('Root password changed. Sign in again.');
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            cms_storage_atomic(cms_storage_prepare_private() . '/root.json', cms_storage_encode(['hash'=>$newHash]));
            return $newHash;
          });
          cms_storage_root_unlock($hash); $message = 'Root password changed.';
        } elseif (in_array($action, ['edit','add','delete','restore'], true)) {
          if (($_POST['confirm'] ?? '') !== 'yes') throw new RuntimeException('Confirm the change first.');
          $message = cms_storage_locked(function () use ($action, $revision) {
            $data = cms_storage_read_unlocked();
            if (!hash_equals(cms_storage_revision($data), $revision)) throw new RuntimeException('Data changed. Reload and try again.');
            if ($action === 'restore') {
              $id = (string)($_POST['backup'] ?? '');
              if (!preg_match('/^backup-[0-9]{8}-[0-9]{6}-[a-f0-9]{10}\.json$/D', $id)) throw new RuntimeException('Invalid backup.');
              $next = cms_storage_decode((string)file_get_contents(cms_storage_private_dir() . '/' . $id));
              if (!isset($next['settings']) || !is_array($next['settings'])) throw new RuntimeException('Invalid LPCMS backup.');
            } else {
              $next = $data; $path = (string)($_POST['path'] ?? '');
              $allowed = array_merge(cms_storage_collections(), array_filter(array_keys($data), fn($key) => $key !== 'version' && !str_contains((string)$key, '.')));
              if (!in_array($path, $allowed, true)) throw new RuntimeException('Unknown collection.');
              $value = cms_storage_path_get($data, $path, $found);
              if (!$found) throw new RuntimeException('Unknown document.');
              $index = (string)($_POST['index'] ?? '');
              $document = null;
              if ($action !== 'delete') {
                $json = (string)($_POST['document'] ?? '');
                if (strlen($json) > 5*1024*1024) throw new RuntimeException('Document too large.');
                $document = cms_storage_decode($json);
                if (($index !== '' || $action === 'add') && ($document === [] || cms_storage_is_list($document))) throw new RuntimeException('A record must be a non-empty JSON object.');
              }
              if ($index !== '' || $action === 'add') {
                if (!in_array($path, cms_storage_collections(), true) || !is_array($value) || !cms_storage_is_list($value)) throw new RuntimeException('Not a collection.');
                if ($action === 'add') $value[] = $document;
                elseif (!ctype_digit($index) || !array_key_exists((int)$index, $value)) throw new RuntimeException('Unknown record.');
                elseif ($action === 'delete') array_splice($value, (int)$index, 1);
                else $value[(int)$index] = $document;
                cms_storage_path_set($next, $path, $value);
              } else {
                if ($action !== 'edit' || !is_array($value)) throw new RuntimeException('Only document editing is supported here.');
                if (in_array($path, cms_storage_collections(), true) && !cms_storage_is_list($document)) throw new RuntimeException('Collection must be a JSON array.');
                cms_storage_path_set($next, $path, $document);
              }
            }
            $backup = cms_storage_backup_unlocked($data);
            $next['version'] = CMS_VERSION;
            cms_storage_write_unlocked($next);
            return 'Data saved. Previous version: ' . $backup;
          });
          cms_clear_cache();
        } elseif ($action === 'optimize') {
          $message = cms_storage_locked(function () {
            $mode = cms_storage_mode();
            if ($mode === 'sqlite') $db = cms_storage_pdo();
            elseif ($mode === 'hybrid' && cms_hybrid_generation(cms_hybrid_read_raw()) !== '') $db = cms_hybrid_pdo();
            else throw new RuntimeException('SQLite is not initialized yet. Add a blog or commerce record first.');
            $result = $db->query('PRAGMA quick_check')->fetchColumn();
            if ($result !== 'ok') throw new RuntimeException('SQLite integrity check failed.');
            $db->exec('PRAGMA optimize'); return 'SQLite integrity check passed; indexes optimized.';
          });
        } else throw new RuntimeException('Unsupported action.');
      }
      if ($message !== '') { $_SESSION['storage_flash'] = $message; header('Location: ?admin=storage', true, 303); exit; }
    }
    $active = cms_storage_root_active($hash);
    if ($active) $data = cms_storage_locked(fn() => cms_storage_read_unlocked(), false);
  } catch (Throwable $e) {
    $error = $e instanceof PDOException ? 'Database operation failed. Check the server logs.' : $e->getMessage();
    error_log('LPCMS storage manager: ' . $e->getMessage());
    $active = cms_storage_root_active($hash);
    if ($active) { try { $data = cms_storage_locked(fn() => cms_storage_read_unlocked(), false); } catch (Throwable $ignored) {} }
  }
  $message = (string)($_SESSION['storage_flash'] ?? $message); unset($_SESSION['storage_flash']);
  echo '<!doctype html><html lang="' . cms_storage_ui_language() . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>LPCMS ' . cms_storage_label('Database manager') . '</title><style>
  *{box-sizing:border-box}body{margin:0;background:#f4f6fa;color:#17263b;font:15px/1.5 system-ui,sans-serif}header{background:#17263b;color:white;padding:20px 5vw;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}header a{color:white}main{max-width:1120px;margin:auto;padding:24px}section{background:white;border:1px solid #dce3ed;border-radius:12px;padding:20px;margin-bottom:16px}h1,h2,h3,p{margin-top:0}h1{font-size:24px;margin:0}h2{font-size:19px}h3{font-size:16px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px}.actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap}label{display:block;margin:10px 0}input:not([type=checkbox]),select,textarea{width:100%;border:1px solid #b9c7d9;border-radius:8px;padding:10px;font:inherit;background:white;color:#17263b}textarea{font:13px/1.6 ui-monospace,monospace;min-height:260px;resize:vertical}button,.button{background:#245dba;color:white;border:0;border-radius:8px;padding:10px 15px;font:inherit;cursor:pointer;text-decoration:none;display:inline-block}button:disabled{opacity:.5;cursor:not-allowed}button.danger{background:#a52a35}.muted{color:#586b83}.notice,.error{padding:12px;border-radius:8px;margin-bottom:16px;background:#e5f4e9;color:#175a34}.error{background:#fde8e9;color:#912731}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:10px;border-bottom:1px solid #e3e9f0;overflow-wrap:anywhere}a{color:#245dba}.scroll{overflow:auto}.nav{display:flex;flex-wrap:wrap;gap:8px}.nav a{padding:5px 9px;border:1px solid #dce3ed;border-radius:7px;text-decoration:none}code{overflow-wrap:anywhere}
  </style><header><h1>LPCMS · ' . cms_storage_label('Database manager') . '</h1><a href="' . cms_e(cms_route_prefix()) . '">' . cms_storage_label('Back to website') . '</a></header><main>';
  if ($message !== '') echo '<div class="notice" role="status">' . cms_e($message) . '</div>';
  if ($error !== '') echo '<div class="error" role="alert">' . cms_e($error) . '</div>';
  if (!$active) {
    echo '<section><h2>' . cms_storage_label($hash === '' ? 'Set up root access' : 'Unlock database manager') . '</h2><p>' . cms_storage_label('Separate from the Super Admin login. Root access expires after 15 minutes.') . '</p>';
    if ($hash === '') echo cms_storage_root_form('setup','<label>' . cms_storage_label('Current Super Admin password') . '<input type="password" name="admin_password" required autocomplete="current-password"></label><label>' . cms_storage_label('New root password') . '<input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password"></label><label>' . cms_storage_label('Confirm root password') . '<input type="password" name="confirmation" required autocomplete="new-password"></label><button>' . cms_storage_label('Create root password') . '</button>');
    else echo cms_storage_root_form('unlock','<label>' . cms_storage_label('Root password') . '<input type="password" name="password" required autocomplete="current-password"></label><button>' . cms_storage_label('Unlock') . '</button>');
    echo '</section></main></html>'; exit;
  }
  if (!$data) { echo '<section>Storage could not be loaded. Restore from your server backup.</section></main></html>'; exit; }
  $revision = cms_storage_revision($data); $mode = cms_storage_mode();
  $engine = $mode === 'hybrid' ? 'Automatic hybrid (JSON + SQLite)' : ($mode === 'sqlite' ? 'Legacy SQLite' : 'JSON fallback');
  echo '<div class="grid"><section><h2>' . cms_storage_label('Storage engine') . '</h2><p><strong>' . cms_storage_label($engine) . '</strong></p><p class="muted">' . ($mode==='sqlite'?'Existing v0.12 SQLite installation preserved.':($mode==='hybrid'?cms_storage_label('Pages and settings stay in JSON; new blog and commerce records use SQLite.'):cms_storage_label('JSON fallback'))) . '</p><p>PDO SQLite: ' . (cms_storage_sqlite_available() ? cms_storage_label('Available') : cms_storage_label('Not installed')) . ' · ' . number_format(strlen(cms_storage_encode($data))/1024,1) . ' KB</p>';
  if ($mode === 'sqlite' || ($mode === 'hybrid' && cms_hybrid_generation(cms_hybrid_read_raw()) !== '')) echo cms_storage_root_form('optimize','<button>' . cms_storage_label('Check integrity and optimize') . '</button>');
  echo '</section><section><h2>' . cms_storage_label('Backups') . '</h2><p>' . cms_storage_label('Exports contain private CMS settings. Store them securely.') . '</p><div class="actions">' . cms_storage_root_form('backup','<button>' . cms_storage_label('Create backup') . '</button>') . cms_storage_root_form('export','<button>' . cms_storage_label('Export JSON') . '</button>') . '</div>';
  $backups = glob(cms_storage_private_dir() . '/backup-*.json') ?: []; rsort($backups);
  if ($backups) {
    $options = '';
    foreach (array_slice($backups,0,50) as $file) $options .= '<option>' . cms_e(basename($file)) . '</option>';
    echo cms_storage_root_form('restore','<label>' . cms_storage_label('Restore snapshot') . '<select name="backup">' . $options . '</select></label><label><input type="checkbox" name="confirm" value="yes" required> ' . cms_storage_label('Replace current data (a new backup is created)') . '</label><button class="danger">' . cms_storage_label('Restore backup') . '</button>',$revision);
  }
  echo '</section><section><h2>' . cms_storage_label('Root access') . '</h2>' . cms_storage_root_form('lock','<button>' . cms_storage_label('Lock manager') . '</button>');
  if (!getenv('LPCMS_ROOT_PASSWORD_HASH')) echo '<details><summary>' . cms_storage_label('Change root password') . '</summary>' . cms_storage_root_form('password','<label>' . cms_storage_label('Current root password') . '<input type="password" name="current_password" required autocomplete="current-password"></label><label>' . cms_storage_label('New root password') . '<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password"></label><label>' . cms_storage_label('Confirm') . '<input type="password" name="confirmation" required autocomplete="new-password"></label><button>Change password</button>') . '</details>';
  echo '</section></div>';
  $paths = array_values(array_filter(cms_storage_collections(), function ($path) use ($data) { $value = cms_storage_path_get($data,$path,$found); return $found && is_array($value) && cms_storage_is_list($value); }));
  $sections = array_values(array_filter(array_keys($data),fn($key)=>$key !== 'version' && is_array($data[$key]) && !str_contains((string)$key,'.')));
  $paths = array_merge($paths, $sections);
  $path = (string)($_GET['collection'] ?? ($paths[0] ?? ''));
  if (!in_array($path, $paths, true)) $path = $paths[0] ?? '';
  echo '<section><h2>' . cms_storage_label('Browse documents') . '</h2><nav class="nav">';
  foreach ($paths as $key) {
    $value = cms_storage_path_get($data,$key,$found);
    echo '<a href="?admin=storage&amp;collection=' . rawurlencode($key) . '">' . cms_e($key) . ' (' . count($value) . ')</a>';
  }
  echo '</nav></section>';
  if ($path !== '') {
    $value = cms_storage_path_get($data,$path,$found);
    echo '<section><h2>' . cms_e($path) . '</h2>';
    $isCollection = in_array($path,cms_storage_collections(),true) && cms_storage_is_list($value);
    $index = (string)($_GET['record'] ?? '');
    $query = substr((string)($_GET['q'] ?? ''),0,200);
    $base = '?admin=storage&amp;collection=' . rawurlencode($path);
    if ($isCollection && $index === '') {
      echo '<form method="get"><input type="hidden" name="admin" value="storage"><input type="hidden" name="collection" value="' . cms_e($path) . '"><label>' . cms_storage_label('Search records') . '<input name="q" value="' . cms_e($query) . '"></label><button>' . cms_storage_label('Search') . '</button></form><p></p><div class="scroll"><table><thead><tr><th>#</th><th>' . cms_storage_label('Record') . '</th><th>' . cms_storage_label('Action') . '</th></tr></thead><tbody>';
      $filtered = array_filter($value,fn($item)=>$query === '' || stripos(cms_storage_encode($item),$query) !== false);
      $page = min(max(1,(int)($_GET['page']??1)),max(1,(int)ceil(count($filtered)/50)));
      foreach (array_slice($filtered,($page-1)*50,50,true) as $i => $item) {
        $label = is_array($item) ? ($item['title'] ?? $item['name'] ?? $item['email'] ?? $item['slug'] ?? $item['code'] ?? $item['id'] ?? 'Document') : $item;
        echo '<tr><td>' . $i . '</td><td>' . cms_e(is_scalar($label) ? (string)$label : 'Document') . '</td><td><a href="' . $base . '&amp;record=' . $i . '">' . cms_storage_label('Edit') . '</a></td></tr>';
      }
      echo '</tbody></table></div><p>' . count($filtered) . ' matching records · page ' . $page . '</p><div class="actions">';
      if($page>1) echo '<a href="'.$base.'&amp;q='.rawurlencode($query).'&amp;page='.($page-1).'">' . cms_storage_label('Previous') . '</a>';
      if($page*50<count($filtered)) echo '<a href="'.$base.'&amp;q='.rawurlencode($query).'&amp;page='.($page+1).'">' . cms_storage_label('Next') . '</a>';
      echo '<a class="button" href="' . $base . '&amp;record=new">' . cms_storage_label('Add record') . '</a></div>';
    } else {
      $valid = $isCollection && ctype_digit($index) && array_key_exists((int)$index,$value);
      $adding = $isCollection && $index === 'new';
      if ($isCollection && !$valid && !$adding) echo '<p>' . cms_storage_label('Record not found.') . '</p>';
      else {
        if ($isCollection) echo '<p><a href="' . $base . '">' . cms_storage_label('Back to collection') . '</a></p>';
        $document = $adding ? '{}' : cms_storage_encode($valid ? $value[(int)$index] : $value,true);
        $hidden = '<input type="hidden" name="path" value="' . cms_e($path) . '"><input type="hidden" name="index" value="' . cms_e($valid ? $index : '') . '">';
        echo cms_storage_root_form($adding?'add':'edit',$hidden . '<label>' . cms_storage_label('JSON document') . '<textarea name="document" required spellcheck="false">' . cms_e($document) . '</textarea></label><label><input type="checkbox" name="confirm" required value="yes"> ' . cms_storage_label('Confirm write to database') . '</label><button>' . cms_storage_label('Save document') . '</button>',$revision);
        if ($valid) echo cms_storage_root_form('delete',$hidden . '<label><input type="checkbox" name="confirm" required value="yes"> ' . cms_storage_label('Confirm deletion') . '</label><button class="danger">' . cms_storage_label('Delete record') . '</button>',$revision);
      }
    }
    echo '</section>';
  }
  echo '</main></html>'; exit;
}
