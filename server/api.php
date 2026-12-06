<?php
// НВО 7. клас – server API: parent accounts, the families' data, and the calls to the Claude API.
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const PRIV = __DIR__ . '/private';

function out($v, int $code = 200): void { http_response_code($code); echo json_encode($v, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $code, int $http = 400, string $msg = ''): void { out(['error' => $code, 'message' => $msg], $http); }

function cfg(): array {
  static $c = null;
  if ($c === null) {
    $c = require PRIV . '/config.php';
    if (is_file(PRIV . '/settings.php')) $c = array_merge($c, (array) require PRIV . '/settings.php');
  }
  return $c;
}
function save_settings(array $patch): void {
  $cur = is_file(PRIV . '/settings.php') ? (array) require PRIV . '/settings.php' : [];
  $new = array_merge($cur, $patch);
  $tmp = PRIV . '/settings.' . bin2hex(random_bytes(4)) . '.tmp';
  file_put_contents($tmp, "<?php\nreturn " . var_export($new, true) . ";\n", LOCK_EX);
  chmod($tmp, 0600);
  rename($tmp, PRIV . '/settings.php');
  if (function_exists('opcache_invalidate')) opcache_invalidate(PRIV . '/settings.php', true);
}

function pdo(): PDO {
  static $p = null;
  if ($p) return $p;
  $c = cfg();
  $p = new PDO($c['db_dsn'], $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $p->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
  $p->exec("CREATE TABLE IF NOT EXISTS users (id INT AUTO_INCREMENT PRIMARY KEY, uid CHAR(16) NOT NULL UNIQUE, email VARCHAR(190) NOT NULL UNIQUE, pass VARCHAR(255) NOT NULL, is_admin TINYINT NOT NULL DEFAULT 0, rev BIGINT NOT NULL DEFAULT 0, created DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $p->exec("CREATE TABLE IF NOT EXISTS sessions (token CHAR(64) PRIMARY KEY, uid CHAR(16) NOT NULL, expires DATETIME NOT NULL, INDEX(uid)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $p->exec("CREATE TABLE IF NOT EXISTS docs (uid CHAR(16) NOT NULL, path VARCHAR(250) NOT NULL, parent VARCHAR(250) NOT NULL, data MEDIUMTEXT NOT NULL, updated DATETIME(3) NOT NULL, PRIMARY KEY(uid, path), INDEX(uid, parent)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $p->exec("CREATE TABLE IF NOT EXISTS ai_log (id INT AUTO_INCREMENT PRIMARY KEY, uid CHAR(16) NOT NULL, day DATE NOT NULL, kind VARCHAR(20) NOT NULL, in_tok INT NOT NULL DEFAULT 0, out_tok INT NOT NULL DEFAULT 0, ok TINYINT NOT NULL DEFAULT 1, at DATETIME NOT NULL, INDEX(uid, day)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $p->exec("CREATE TABLE IF NOT EXISTS login_fail (ip VARCHAR(64) NOT NULL, at DATETIME NOT NULL, INDEX(ip, at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  // tables made before the charset was set: bring them to utf8mb4 so joins on uid work
  foreach (['users', 'sessions', 'docs', 'ai_log', 'login_fail'] as $t) {
    $c = $p->query("SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t'")->fetchColumn();
    if ($c && $c !== 'utf8mb4_unicode_ci') $p->exec("ALTER TABLE $t CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
  }
  return $p;
}

// ---------- sessions ----------
const COOKIE = 'nvo_s';
function set_cookie(string $v, int $exp): void {
  setcookie(COOKIE, $v, ['expires' => $exp, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}
function current_user(): ?array {
  $t = $_COOKIE[COOKIE] ?? '';
  if (!preg_match('/^[a-f0-9]{64}$/', $t)) return null;
  $s = pdo()->prepare('SELECT u.uid, u.email, u.is_admin FROM sessions s JOIN users u ON u.uid = s.uid WHERE s.token = ? AND s.expires > NOW()');
  $s->execute([hash('sha256', $t)]);
  return $s->fetch() ?: null;
}
function new_session(string $uid): void {
  $t = bin2hex(random_bytes(32));
  $exp = time() + 180 * 86400;
  pdo()->prepare('INSERT INTO sessions (token, uid, expires) VALUES (?, ?, FROM_UNIXTIME(?))')->execute([hash('sha256', $t), $uid, $exp]);
  pdo()->exec('DELETE FROM sessions WHERE expires < NOW()');
  set_cookie($t, $exp);
}
function need_user(): array { $u = current_user(); if (!$u) fail('auth', 401); return $u; }
function client_ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '?', 0, 64); }
function too_many_fails(): bool {
  $s = pdo()->prepare('SELECT COUNT(*) FROM login_fail WHERE ip = ? AND at > NOW() - INTERVAL 15 MINUTE');
  $s->execute([client_ip()]);
  return (int) $s->fetchColumn() >= 10;
}
function note_fail(): void {
  pdo()->prepare('INSERT INTO login_fail (ip, at) VALUES (?, NOW())')->execute([client_ip()]);
  pdo()->exec('DELETE FROM login_fail WHERE at < NOW() - INTERVAL 1 DAY');
  usleep(700000);
}

// ---------- documents ----------
function check_path(array $u, string $p, bool $isDoc): array {
  $root = 'data/users/' . $u['uid'];
  if (strlen($p) > 250) fail('bad_path');
  if ($p === $root) { if ($isDoc) fail('bad_path'); return [$root, '']; }
  if (!preg_match('#^' . preg_quote($root, '#') . '(/[A-Za-z0-9_.\-]{1,120})+$#', $p)) fail('permission-denied', 403);
  $i = strrpos($p, '/');
  return [substr($p, 0, $i), substr($p, $i + 1)];
}
function bump(array $u): int {
  pdo()->prepare('UPDATE users SET rev = rev + 1 WHERE uid = ?')->execute([$u['uid']]);
  return rev($u);
}
function rev(array $u): int {
  $s = pdo()->prepare('SELECT rev FROM users WHERE uid = ?'); $s->execute([$u['uid']]);
  return (int) $s->fetchColumn();
}
function get_doc(array $u, string $path): ?array {
  $s = pdo()->prepare('SELECT data FROM docs WHERE uid = ? AND path = ?'); $s->execute([$u['uid'], $path]);
  $d = $s->fetchColumn();
  return $d === false ? null : json_decode($d, true);
}
function put_doc(array $u, string $path, string $parent, $data): void {
  $j = json_encode($data, JSON_UNESCAPED_UNICODE);
  if ($j === false || strlen($j) > 8_000_000) fail('too_big');
  pdo()->prepare('INSERT INTO docs (uid, path, parent, data, updated) VALUES (?, ?, ?, ?, NOW(3)) ON DUPLICATE KEY UPDATE data = VALUES(data), updated = NOW(3)')
       ->execute([$u['uid'], $path, $parent, $j]);
}

// ---------- Claude API ----------
function today_calls(array $u): int {
  $s = pdo()->prepare('SELECT COUNT(*) FROM ai_log WHERE uid = ? AND day = CURDATE()'); $s->execute([$u['uid']]);
  return (int) $s->fetchColumn();
}
function log_ai(array $u, string $kind, int $in, int $out, bool $ok): void {
  pdo()->prepare('INSERT INTO ai_log (uid, day, kind, in_tok, out_tok, ok, at) VALUES (?, CURDATE(), ?, ?, ?, ?, NOW())')
       ->execute([$u['uid'], substr($kind, 0, 20), $in, $out, $ok ? 1 : 0]);
}

/** One streamed Messages API request. Returns [text, inTokens, outTokens, stopReason]. */
function claude_call(array $body, bool $withFallback = true): array {
  $key = cfg()['api_key'] ?? '';
  if ($key === '') fail('no_key', 503, 'Няма въведен Claude API ключ (Админ → Сървър).');
  $headers = ['content-type: application/json', 'x-api-key: ' . $key, 'anthropic-version: 2026-10-21'];
  if ($withFallback) { $headers[] = 'anthropic-beta: server-side-fallback-2026-07-01'; $body['fallbacks'] = 'default'; }
  $body['stream'] = true;

  $buf = ''; $raw = ''; $text = ''; $in = 0; $out = 0; $stop = null; $err = null;
  $ch = curl_init('https://api.anthropic.com/v1/messages');
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
    CURLOPT_TIMEOUT => 330,
    CURLOPT_CONNECTTIMEOUT => 20,
    CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$buf, &$raw, &$text, &$in, &$out, &$stop, &$err) {
      $raw .= strlen($raw) < 20000 ? $chunk : '';
      $buf .= $chunk;
      while (($i = strpos($buf, "\n")) !== false) {
        $line = rtrim(substr($buf, 0, $i), "\r"); $buf = substr($buf, $i + 1);
        if (strncmp($line, 'data:', 5) !== 0) continue;
        $e = json_decode(trim(substr($line, 5)), true);
        if (!is_array($e)) continue;
        switch ($e['type'] ?? '') {
          case 'message_start': $in += (int) ($e['message']['usage']['input_tokens'] ?? 0) + (int) ($e['message']['usage']['cache_read_input_tokens'] ?? 0); break;
          case 'content_block_delta': if (($e['delta']['type'] ?? '') === 'text_delta') $text .= $e['delta']['text']; break;
          case 'message_delta': $stop = $e['delta']['stop_reason'] ?? $stop; $out = (int) ($e['usage']['output_tokens'] ?? $out); break;
          case 'error': $err = $e['error'] ?? ['type' => 'error']; break;
        }
      }
      return strlen($chunk);
    },
  ]);
  $ok = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  $cerr = curl_error($ch);
  curl_close($ch);

  if ($ok === false) fail('network', 502, $cerr);
  if ($code !== 200) {
    $j = json_decode($raw, true);
    $m = $j['error']['message'] ?? substr($raw, 0, 300);
    if ($withFallback && $code === 400 && stripos($m, 'fallback') !== false) return claude_call(array_diff_key($body, ['fallbacks' => 1, 'stream' => 1]), false);
    $type = $j['error']['type'] ?? 'api_error';
    fail($code === 429 || $type === 'overloaded_error' ? 'rate_limited' : $type, $code === 429 ? 429 : 502, $m);
  }
  if ($err) fail(($err['type'] ?? '') === 'overloaded_error' ? 'rate_limited' : 'api_error', 502, (string) ($err['message'] ?? ''));
  return [$text, $in, $out, $stop];
}

function extract_json(string $t) {
  $t = trim($t);
  $t = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $t);
  $v = json_decode($t, true);
  if ($v !== null) return $v;
  $a = strcspn($t, '{['); $b = max(strrpos($t, '}') ?: 0, strrpos($t, ']') ?: 0);
  if ($a < strlen($t) && $b > $a) { $v = json_decode(substr($t, $a, $b - $a + 1), true); if ($v !== null) return $v; }
  return null;
}

// ---------- router ----------
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_NVO'] ?? '') !== '1') fail('bad_request', 400);
$in = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($in)) fail('bad_request');
$a = (string) ($in['a'] ?? '');

try {
  switch ($a) {
    case 'me': {
      $u = current_user();
      out($u ? ['uid' => $u['uid'], 'email' => $u['email'], 'admin' => (bool) $u['is_admin']] : ['uid' => null]);
    }
    case 'register': {
      if (too_many_fails()) fail('too_many', 429);
      $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
      $pass = (string) ($in['pass'] ?? '');
      if (!hash_equals((string) cfg()['invite'], trim((string) ($in['invite'] ?? '')))) { note_fail(); fail('bad_invite', 403, 'Грешен код за покана.'); }
      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('bad_email', 400, 'Невалиден имейл.');
      if (mb_strlen($pass) < 8) fail('short_pass', 400, 'Паролата трябва да е поне 8 знака.');
      $s = pdo()->prepare('SELECT 1 FROM users WHERE email = ?'); $s->execute([$email]);
      if ($s->fetch()) fail('exists', 409, 'Има профил с този имейл. Влез с него.');
      $first = (int) pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
      $uid = 'u' . bin2hex(random_bytes(7)) . 'x';
      $uid = substr($uid, 0, 16);
      pdo()->prepare('INSERT INTO users (uid, email, pass, is_admin, created) VALUES (?, ?, ?, ?, NOW())')
           ->execute([$uid, $email, password_hash($pass, PASSWORD_DEFAULT), $first ? 1 : 0]);
      new_session($uid);
      out(['uid' => $uid, 'email' => $email, 'admin' => $first]);
    }
    case 'login': {
      if (too_many_fails()) fail('too_many', 429, 'Твърде много опити. Опитай пак след 15 минути.');
      $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
      $s = pdo()->prepare('SELECT uid, email, pass, is_admin FROM users WHERE email = ?'); $s->execute([$email]);
      $r = $s->fetch();
      if (!$r || !password_verify((string) ($in['pass'] ?? ''), $r['pass'])) { note_fail(); fail('bad_login', 401, 'Грешен имейл или парола.'); }
      if (password_needs_rehash($r['pass'], PASSWORD_DEFAULT)) pdo()->prepare('UPDATE users SET pass = ? WHERE uid = ?')->execute([password_hash((string) $in['pass'], PASSWORD_DEFAULT), $r['uid']]);
      new_session($r['uid']);
      out(['uid' => $r['uid'], 'email' => $r['email'], 'admin' => (bool) $r['is_admin']]);
    }
    case 'logout': {
      $t = $_COOKIE[COOKIE] ?? '';
      if ($t !== '') pdo()->prepare('DELETE FROM sessions WHERE token = ?')->execute([hash('sha256', $t)]);
      set_cookie('', time() - 3600);
      out(['ok' => true]);
    }
    case 'passwd': {
      $u = need_user();
      $s = pdo()->prepare('SELECT pass FROM users WHERE uid = ?'); $s->execute([$u['uid']]);
      if (!password_verify((string) ($in['old'] ?? ''), (string) $s->fetchColumn())) fail('bad_login', 401, 'Старата парола е грешна.');
      if (mb_strlen((string) ($in['pass'] ?? '')) < 8) fail('short_pass', 400, 'Паролата трябва да е поне 8 знака.');
      pdo()->prepare('UPDATE users SET pass = ? WHERE uid = ?')->execute([password_hash((string) $in['pass'], PASSWORD_DEFAULT), $u['uid']]);
      out(['ok' => true]);
    }

    case 'delete_account': {
      $u = need_user();
      $s = pdo()->prepare('SELECT pass FROM users WHERE uid = ?'); $s->execute([$u['uid']]);
      if (!password_verify((string) ($in['pass'] ?? ''), (string) $s->fetchColumn())) fail('bad_login', 401, 'Грешна парола.');
      foreach (['docs', 'sessions', 'ai_log', 'users'] as $t) pdo()->prepare("DELETE FROM $t WHERE uid = ?")->execute([$u['uid']]);
      set_cookie('', time() - 3600);
      out(['ok' => true]);
    }
    case 'rev': { $u = need_user(); out(['rev' => rev($u)]); }
    case 'list': {
      $u = need_user();
      [$parent] = [(string) ($in['path'] ?? '')];
      check_path($u, $parent, false);
      $s = pdo()->prepare('SELECT path, data FROM docs WHERE uid = ? AND parent = ?');
      $s->execute([$u['uid'], $parent]);
      $docs = [];
      foreach ($s as $r) $docs[] = ['id' => substr($r['path'], strlen($parent) + 1), 'data' => json_decode($r['data'], true)];
      $ob = (string) ($in['orderBy'] ?? '');
      if ($ob !== '') {
        $desc = ($in['dir'] ?? 'asc') === 'desc';
        usort($docs, function ($x, $y) use ($ob, $desc) { $c = strcmp((string) ($x['data'][$ob] ?? ''), (string) ($y['data'][$ob] ?? '')); return $desc ? -$c : $c; });
      }
      $lim = (int) ($in['limit'] ?? 0);
      if ($lim > 0) $docs = array_slice($docs, 0, $lim);
      out(['rev' => rev($u), 'docs' => $docs]);
    }
    case 'set': {
      $u = need_user();
      $path = (string) ($in['path'] ?? ''); [$parent] = check_path($u, $path, true);
      if (!is_array($in['data'] ?? null)) fail('bad_data');
      put_doc($u, $path, $parent, $in['data']);
      out(['rev' => bump($u)]);
    }
    case 'update': {
      $u = need_user();
      $path = (string) ($in['path'] ?? ''); [$parent] = check_path($u, $path, true);
      $cur = get_doc($u, $path);
      if ($cur === null) fail('not-found', 404);
      if (!is_array($in['data'] ?? null)) fail('bad_data');
      put_doc($u, $path, $parent, array_merge($cur, $in['data']));
      out(['rev' => bump($u)]);
    }
    case 'del': {
      $u = need_user();
      $path = (string) ($in['path'] ?? ''); check_path($u, $path, true);
      pdo()->prepare('DELETE FROM docs WHERE uid = ? AND path = ?')->execute([$u['uid'], $path]);
      out(['rev' => bump($u)]);
    }

    case 'ai': {
      $u = need_user();
      set_time_limit(360);
      $lim = (int) cfg()['daily_ai'];
      if (today_calls($u) >= $lim) fail('daily_limit', 429, 'Дневният лимит от ' . $lim . ' заявки е изчерпан. Опитай утре.');
      $mode = ($in['mode'] ?? 'json') === 'chat' ? 'chat' : 'json';
      $kind = preg_replace('/[^a-z_]/', '', (string) ($in['kind'] ?? $mode));
      $imgs = [];
      foreach ((array) ($in['images'] ?? []) as $im) {
        $mt = (string) ($im['media_type'] ?? '');
        $d = (string) ($im['data'] ?? '');
        if (!in_array($mt, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) || $d === '' || strlen($d) > 7_000_000) fail('bad_image', 400, 'Снимката не става – опитай с JPG.');
        $imgs[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mt, 'data' => $d]];
        if (count($imgs) > 12) fail('too_many_images', 400, 'Най-много 12 снимки наведнъж.');
      }
      if ($mode === 'chat') {
        $msgs = [];
        foreach ((array) ($in['messages'] ?? []) as $m) {
          $role = ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
          $c = trim((string) ($m['content'] ?? ''));
          if ($c === '') continue;
          if ($msgs && end($msgs)['role'] === $role) { $msgs[count($msgs) - 1]['content'] .= "\n\n" . $c; continue; }
          $msgs[] = ['role' => $role, 'content' => $c];
        }
        if ($msgs && $msgs[0]['role'] === 'assistant') array_shift($msgs);
        if (!$msgs || end($msgs)['role'] !== 'user') fail('bad_messages');
        $sys = trim((string) ($in['system'] ?? ''));
        $body = ['model' => cfg()['model'], 'max_tokens' => 8000, 'output_config' => ['effort' => 'low'], 'messages' => $msgs];
        if ($sys !== '') $body['system'] = $sys;
      } else {
        $prompt = (string) ($in['prompt'] ?? '');
        if ($prompt === '' || strlen($prompt) > 200000) fail('bad_prompt');
        $content = $imgs; $content[] = ['type' => 'text', 'text' => $prompt];
        $body = [
          'model' => cfg()['model'], 'max_tokens' => 32000,
          'output_config' => ['effort' => in_array($kind, ['book', 'check'], true) ? 'high' : 'medium'],
          'system' => 'Ти работиш вътре в приложение за подготовка за НВО в 7. клас. Отговаряй САМО с един валиден JSON обект или масив, точно във формата, поискан в заявката: без обяснения преди или след него и без ```.',
          'messages' => [['role' => 'user', 'content' => $content]],
        ];
      }
      [$text, $tin, $tout, $stop] = claude_call($body);
      if ($stop === 'refusal') { log_ai($u, $kind, $tin, $tout, false); fail('refusal', 422, 'Моделът отказа тази заявка.'); }
      if ($mode === 'chat') { log_ai($u, $kind, $tin, $tout, true); out(['text' => $text]); }
      $v = extract_json($text);
      log_ai($u, $kind, $tin, $tout, $v !== null);
      if ($v === null) fail($stop === 'max_tokens' ? 'too_long' : 'bad_json', 502, 'Отговорът не беше във верния формат – опитай пак.');
      out(['value' => $v]);
    }

    case 'admin_get': {
      $u = need_user(); if (!$u['is_admin']) fail('forbidden', 403);
      $c = cfg();
      $k = (string) ($c['api_key'] ?? '');
      $rows = pdo()->query("SELECT u.email, COUNT(l.id) AS calls, COALESCE(SUM(l.in_tok),0) AS in_tok, COALESCE(SUM(l.out_tok),0) AS out_tok FROM users u LEFT JOIN ai_log l ON l.uid = u.uid AND l.day >= CURDATE() - INTERVAL 30 DAY GROUP BY u.uid ORDER BY calls DESC")->fetchAll();
      out(['has_key' => $k !== '', 'key_hint' => $k ? '…' . substr($k, -4) : '', 'invite' => $c['invite'], 'daily_ai' => (int) $c['daily_ai'], 'usage' => $rows]);
    }
    case 'admin_set': {
      $u = need_user(); if (!$u['is_admin']) fail('forbidden', 403);
      $p = [];
      if (isset($in['api_key']) && trim((string) $in['api_key']) !== '') {
        $k = trim((string) $in['api_key']);
        if (!preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,}$/', $k)) fail('bad_key', 400, 'Това не прилича на Claude API ключ (започва със sk-ant-).');
        $p['api_key'] = $k;
      }
      if (isset($in['invite']) && trim((string) $in['invite']) !== '') $p['invite'] = mb_substr(trim((string) $in['invite']), 0, 60);
      if (isset($in['daily_ai'])) $p['daily_ai'] = max(1, min(2000, (int) $in['daily_ai']));
      if ($p) save_settings($p);
      out(['ok' => true]);
    }
  }
  fail('unknown_action', 404);
} catch (PDOException $e) {
  error_log('nvo db: ' . $e->getMessage());
  fail('db', 500, 'Грешка в базата.');
}
