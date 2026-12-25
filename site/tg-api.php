<?php
// MosBhar Mini App API. Kirish: Telegram initData (imzo tekshiriladi), faqat ruxsat etilgan foydalanuvchi.
require __DIR__ . '/tg-lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
function J($x, $code = 200) { http_response_code($code); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; }
// --- fayl yuklab olish (imzolangan havola, 7 kun) ---
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['f'])) {
    $k = (string)$_GET['f']; $e = (int)($_GET['e'] ?? 0);
    if (!$MB_TOKEN || $e < time() || !hash_equals(mb_file_sig($k, $e), (string)($_GET['s'] ?? '')) || !($p = mb_file_path($k))) { http_response_code(404); exit('Not found'); }
    $n = preg_replace('/^[0-9a-f]{12}_/', '', basename($k)); $mime = (function_exists('mime_content_type') ? @mime_content_type($p) : '') ?: 'application/octet-stream';
    $inline = preg_match('#^(image/(jpeg|png|gif|webp)|application/pdf|text/plain)$#', $mime);
    header_remove('Content-Type'); header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: sandbox'); header('Cache-Control: private, max-age=86400');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename=\"" . preg_replace('/[^\x20-\x7e]|"/', '_', $n) . "\"; filename*=UTF-8''" . rawurlencode($n));
    readfile($p); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$MB_TOKEN) J(['error' => 'bad'], 400);
$in = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/') === 0 ? $_POST : (json_decode(file_get_contents('php://input'), true) ?: []);

// --- initData tekshiruvi ---
parse_str($_SERVER['HTTP_X_INIT_DATA'] ?? '', $D);
$hash = $D['hash'] ?? ''; unset($D['hash']); ksort($D);
$dcs = implode("\n", array_map(fn($k, $v) => "$k=$v", array_keys($D), $D));
$secret = hash_hmac('sha256', $MB_TOKEN, 'WebAppData', true);
if (!$hash || !hash_equals(hash_hmac('sha256', $dcs, $secret), $hash)) J(['error' => 'auth'], 401);
if (time() - (int)($D['auth_date'] ?? 0) > 7 * 86400) J(['error' => 'expired'], 401);
$user = json_decode($D['user'] ?? '{}', true); $uid = (string)($user['id'] ?? '');
$by = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: ('@' . ($user['username'] ?? $uid));
$allowed = $uid !== '' && $uid === $MB_CHATID;
if (!$allowed && $uid !== '' && strpos($MB_CHATID, '-') === 0) {   // guruh a'zolari
    $cf = sys_get_temp_dir() . '/mb_mem_' . md5($MB_CHATID . $uid);
    if (is_file($cf) && time() - filemtime($cf) < 600) $allowed = file_get_contents($cf) === '1';
    else { $r = tg('getChatMember', ['chat_id' => $MB_CHATID, 'user_id' => (int)$uid]);
        $allowed = in_array($r['result']['status'] ?? '', ['creator', 'administrator', 'member']); @file_put_contents($cf, $allowed ? '1' : '0'); }
}
if (!$allowed) J(['error' => 'denied'], 403);

$light = function ($it) {
    $k = ['id', 'type', 'status', 't', 'co', 'name', 'phone', 'email', 'sector', 'prof', 'qty', 'city', 'subj', 'unread', 'replies', 'by', 'last_t'];
    $o = array_intersect_key($it, array_flip($k)); $o['n_thread'] = count($it['thread'] ?? []);
    foreach (['sector', 'prof', 'city'] as $f) if (!empty($o[$f])) $o[$f] = mb_uz($o[$f]);
    if (!empty($o['subj'])) $o['subj'] = mb_uz($o['subj']);
    $th = $it['thread'] ?? []; $last = $th ? $th[count($th) - 1] : null;
    if ($last) { $o['snippet'] = mb_substr($last['text'] ?? '', 0, 120) ?: (!empty($last['files']) ? '📎 ' . $last['files'][0]['n'] : ''); $o['last_dir'] = $last['dir']; }
    $o['nf'] = array_sum(array_map(fn($x) => count($x['files'] ?? []), $th));
    return $o;
};
$a = $in['a'] ?? '';
if ($a === 'me') {
    $all = mb_log_all(); $c = ['new' => 0, 'work' => 0, 'unread' => 0];
    foreach ($all as $it) { if (in_array($it['type'], ['lead', 'call']) && isset($c[$it['status']])) $c[$it['status']]++; if (!empty($it['unread'])) $c['unread']++; }
    $mb = function ($v) { $v = trim((string)$v); $n = (float)$v; $u = strtolower(substr($v, -1)); return (int)($n * ($u === 'g' ? 1073741824 : ($u === 'm' ? 1048576 : ($u === 'k' ? 1024 : 1)))); };
    $lim = min(25 * 1048576, $mb(ini_get('upload_max_filesize')) ?: PHP_INT_MAX, $mb(ini_get('post_max_size')) ?: PHP_INT_MAX);
    $mail = 0; foreach ($all as $it) if (!empty($it['unread'])) $mail++;
    J(['lang' => $MB_LANG, 'name' => $by, 'counts' => $c, 'total' => count($all), 'maxup' => $lim, 'maxfiles' => (int)ini_get('max_file_uploads')]);
}
if ($a === 'list') {
    $st = $in['status'] ?? 'all'; $q = mb_strtolower(trim($in['q'] ?? '')); $qd = preg_replace('/\D/', '', $q); $out = [];
    foreach (array_reverse(mb_log_all()) as $it) {
        $box = $in['box'] ?? '';
        if ($box !== '') { $th = $it['thread'] ?? []; if (!$th && !in_array($it['type'], ['mail', 'out'])) continue;
            $dirs = array_column($th, 'dir');
            if ($box === 'in' && !in_array('in', $dirs)) continue; if ($box === 'out' && !in_array('out', $dirs)) continue; if ($box === 'unread' && empty($it['unread'])) continue; }
        elseif ($st === 'mail' && $it['type'] !== 'mail') continue;
        if (($in['kind'] ?? '') === 'leads' && !in_array($it['type'], ['lead', 'call'])) continue;
        if (!in_array($st, ['all', 'mail']) && $it['status'] !== $st) continue;
        if ($q !== '') { $hay = mb_strtolower(implode(' ', [$it['co'] ?? '', $it['name'] ?? '', $it['email'] ?? '', $it['subj'] ?? '', $it['phone'] ?? '', $it['prof'] ?? '', $it['sector'] ?? '', '#' . $it['id']]));
            if (mb_strpos($hay, $q) === false && !($qd && strlen($qd) >= 3 && strpos(preg_replace('/\D/', '', $it['phone'] ?? ''), $qd) !== false)) continue; }
        $out[] = $light($it); if (count($out) >= 300) break;
    }
    if (($in['box'] ?? '') !== '') usort($out, fn($a, $b) => ($b['last_t'] ?? $b['t']) <=> ($a['last_t'] ?? $a['t']));
    J(['items' => $out]);
}
if ($a === 'item') {
    $it = mb_log_get((int)($in['id'] ?? 0)); if (!$it) J(['error' => 'notfound'], 404);
    if (!empty($it['unread'])) mb_log_set($it['id'], ['unread' => 0]);
    $o = $light($it); $o['fields'] = array_map(fn($f) => [mb_uz($f[0]), mb_uz($f[1])], $it['fields'] ?? []);
    if (!$o['fields'] && !empty($it['html'])) $o['fields'] = array_values(array_filter(array_map(function ($l) { $l = trim(html_entity_decode(strip_tags($l), ENT_QUOTES | ENT_HTML5, 'UTF-8')); return strpos($l, ':') ? array_map('trim', explode(':', $l, 2)) : null; }, explode("\n", $it['html']))));
    if ($it['type'] === 'mail') $o['fields'] = [];
    $o['thread'] = array_map(function ($m) { $m['files'] = array_map(fn($f) => ['n' => $f['n'], 's' => $f['s'], 'm' => $f['m'], 'u' => mb_file_url($f['k'])], array_values(array_filter($m['files'] ?? [], fn($f) => mb_file_path($f['k'] ?? '')))); return $m; }, $it['thread'] ?? []);
    $o['st_t'] = $it['st_t'] ?? null; $o['ans_t'] = $it['ans_t'] ?? null;
    J($o);
}
if ($a === 'status') {
    $id = (int)($in['id'] ?? 0); $s = $in['s'] ?? ''; if (!in_array($s, ['new', 'work', 'done', 'rej'])) J(['error' => 'bad'], 400);
    $it = mb_log_get($id); if (!$it) J(['error' => 'notfound'], 404);
    mb_log_set($id, ['status' => $s, 'by' => $by, 'st_t' => time()] + (empty($it['ans_t']) && $s !== 'new' ? ['ans_t' => time()] : []));
    if (!empty($it['mid'])) tg('editMessageReplyMarkup', ['chat_id' => $MB_CHATID, 'message_id' => $it['mid'], 'reply_markup' => mb_kb($id, $s)]);
    J(['ok' => true]);
}
// --- xat yuborish: javob (id bor) yoki yangi xat; fayllar bilan ---
function up_files() {
    $out = []; $F = $_FILES['files'] ?? null; if (!$F) return $out;
    $n = is_array($F['name']) ? count($F['name']) : 0; $total = 0;
    for ($i = 0; $i < $n && $i < 15; $i++) {
        if ($F['error'][$i] !== UPLOAD_ERR_OK) J(['error' => 'upload', 'code' => $F['error'][$i], 'name' => $F['name'][$i]], 400);
        $total += $F['size'][$i]; if ($total > 25 * 1048576) J(['error' => 'toobig'], 400);
        $f = mb_store_file($F['name'][$i], file_get_contents($F['tmp_name'][$i]), $F['type'][$i] ?: ''); if ($f) $out[] = $f;
    }
    return $out;
}
if ($a === 'reply' || $a === 'send') {
    $id = (int)($in['id'] ?? 0); $txt = trim((string)($in['text'] ?? '')); $cc = trim((string)($in['cc'] ?? ''));
    if (mb_strlen($txt) > 20000) J(['error' => 'bad'], 400);
    $files = up_files();
    if (!empty($in['fwd_id']) && ($fi = mb_log_get((int)$in['fwd_id']))) {   // yo'naltirish: asl xatdagi fayllar ham
        foreach (array_reverse($fi['thread'] ?? []) as $m) if (!empty($m['files'])) { foreach ($m['files'] as $f) if (mb_file_path($f['k'] ?? '')) $files[] = $f; break; }
    }
    if ($id) {
        $it = mb_log_get($id); if (!$it) J(['error' => 'notfound'], 404);
        $to = trim((string)($in['to'] ?? '')) ?: ($it['type'] === 'out' ? ($it['name'] ?? $it['email']) : $it['email']);
        if (!mb_addr_list($to) || ($txt === '' && !$files)) J(['error' => 'bad'], 400);
        $th = $it['thread'] ?? []; $subj = trim((string)($in['subject'] ?? ''));
        if ($subj === '') { for ($i = count($th) - 1; $i >= 0; $i--) if (!empty($th[$i]['subj'])) { $subj = $th[$i]['subj']; break; } }
        J(['ok' => mb_reply($id, $to, $subj ?: ($it['subj'] ?? 'MosBhar'), $txt, $by, null, $files, $cc)]);
    }
    $to = (string)($in['to'] ?? ''); $subj = trim((string)($in['subject'] ?? ''));
    if (!mb_addr_list($to) || ($txt === '' && !$files)) J(['error' => 'bad'], 400);
    $nid = mb_new_mail($to, $cc, $subj, $txt, $by, $files);
    J(['ok' => (bool)$nid, 'id' => $nid]);
}
if ($a === 'contacts') {   // ilgari yozishgan manzillar
    $c = [];
    foreach (mb_log_all() as $it) foreach (array_merge([$it['email'] ?? ''], mb_addr_list($it['name'] ?? '')) as $e) { $e = strtolower(trim($e)); if (!$e || strpos($e, '@mosbhar.com')) continue;
        $nm = trim(preg_replace('/<[^>]*>|"/', '', $it['type'] === 'mail' ? ($it['name'] ?? '') : ($it['co'] ?: ($it['name'] ?? ''))));
        $c[$e] = ['e' => $e, 'n' => (strpos($nm, '@') === false ? $nm : '') ?: ($c[$e]['n'] ?? ''), 't' => max($it['last_t'] ?? $it['t'], $c[$e]['t'] ?? 0)]; }
    usort($c, fn($a, $b) => $b['t'] <=> $a['t']);
    J(['items' => array_slice(array_values($c), 0, 300)]);
}
if ($a === 'stats') {
    $all = mb_log_all(); $now = time(); $t0 = strtotime('today'); $per = ['today' => $t0, 'd7' => $now - 7 * 86400, 'd30' => $now - 30 * 86400, 'all' => 0];
    $cnt = []; foreach ($per as $k => $from) { $cnt[$k] = ['lead' => 0, 'call' => 0, 'mail' => 0]; foreach ($all as $it) if ($it['t'] >= $from) $cnt[$k][$it['type']]++; }
    $st = ['new' => 0, 'work' => 0, 'done' => 0, 'rej' => 0]; $sec = []; $city = []; $resp = []; $workers = 0; $days = [];
    for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', $t0 - $i * 86400)] = 0;
    foreach ($all as $it) {
        $st[$it['status']]++;
        if (!empty($it['sector'])) { $k = mb_uz($it['sector']); $sec[$k] = ($sec[$k] ?? 0) + 1; }
        if (!empty($it['city'])) { $k = mb_uz($it['city']); $city[$k] = ($city[$k] ?? 0) + 1; }
        if (!empty($it['ans_t'])) $resp[] = $it['ans_t'] - $it['t'];
        $workers += (int)preg_replace('/\D/', '', $it['qty'] ?? '');
        $dk = date('Y-m-d', $it['t']); if (isset($days[$dk]) && $it['type'] !== 'mail') $days[$dk]++;
    }
    arsort($sec); arsort($city);
    J(['cnt' => $cnt, 'st' => $st, 'sec' => array_slice($sec, 0, 8, true), 'city' => array_slice($city, 0, 8, true), 'resp' => $resp ? array_sum($resp) / count($resp) : null,
       'workers' => $workers, 'days' => $days, 'total' => count($all), 'conv' => count($all) ? round($st['done'] / count($all) * 100) : 0]);
}
if ($a === 'lang') { $l = ($in['lang'] ?? '') === 'uz' ? 'uz' : 'ru'; @file_put_contents("$MB_HOME/mosbhar-tg-lang.txt", $l); J(['ok' => true, 'lang' => $l]); }
if ($a === 'export') { export_csv(); J(['ok' => true]); }
J(['error' => 'unknown'], 400);
