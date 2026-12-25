<?php
// MosBhar Mini App API. Kirish: Telegram initData (imzo tekshiriladi), faqat ruxsat etilgan foydalanuvchi.
require __DIR__ . '/tg-lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
function J($x, $code = 200) { http_response_code($code); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$MB_TOKEN) J(['error' => 'bad'], 400);
$in = json_decode(file_get_contents('php://input'), true) ?: [];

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
    if ($last) { $o['snippet'] = mb_substr($last['text'] ?? '', 0, 120); $o['last_dir'] = $last['dir']; }
    return $o;
};
$a = $in['a'] ?? '';
if ($a === 'me') {
    $all = mb_log_all(); $c = ['new' => 0, 'work' => 0, 'unread' => 0];
    foreach ($all as $it) { if (isset($c[$it['status']])) $c[$it['status']]++; if (!empty($it['unread'])) $c['unread']++; }
    J(['lang' => $MB_LANG, 'name' => $by, 'counts' => $c, 'total' => count($all)]);
}
if ($a === 'list') {
    $st = $in['status'] ?? 'all'; $q = mb_strtolower(trim($in['q'] ?? '')); $qd = preg_replace('/\D/', '', $q); $out = [];
    foreach (array_reverse(mb_log_all()) as $it) {
        if ($st === 'mail' && $it['type'] !== 'mail') continue;
        if (!in_array($st, ['all', 'mail']) && $it['status'] !== $st) continue;
        if ($q !== '') { $hay = mb_strtolower(implode(' ', [$it['co'] ?? '', $it['name'] ?? '', $it['email'] ?? '', $it['subj'] ?? '', $it['phone'] ?? '', $it['prof'] ?? '', $it['sector'] ?? '', '#' . $it['id']]));
            if (mb_strpos($hay, $q) === false && !($qd && strlen($qd) >= 3 && strpos(preg_replace('/\D/', '', $it['phone'] ?? ''), $qd) !== false)) continue; }
        $out[] = $light($it); if (count($out) >= 200) break;
    }
    J(['items' => $out]);
}
if ($a === 'item') {
    $it = mb_log_get((int)($in['id'] ?? 0)); if (!$it) J(['error' => 'notfound'], 404);
    if (!empty($it['unread'])) mb_log_set($it['id'], ['unread' => 0]);
    $o = $light($it); $o['fields'] = array_map(fn($f) => [mb_uz($f[0]), mb_uz($f[1])], $it['fields'] ?? []);
    if (!$o['fields'] && !empty($it['html'])) $o['fields'] = array_values(array_filter(array_map(function ($l) { $l = trim(html_entity_decode(strip_tags($l), ENT_QUOTES | ENT_HTML5, 'UTF-8')); return strpos($l, ':') ? array_map('trim', explode(':', $l, 2)) : null; }, explode("\n", $it['html']))));
    if ($it['type'] === 'mail') $o['fields'] = [];
    $o['thread'] = $it['thread'] ?? []; $o['st_t'] = $it['st_t'] ?? null; $o['ans_t'] = $it['ans_t'] ?? null;
    J($o);
}
if ($a === 'status') {
    $id = (int)($in['id'] ?? 0); $s = $in['s'] ?? ''; if (!in_array($s, ['new', 'work', 'done', 'rej'])) J(['error' => 'bad'], 400);
    $it = mb_log_get($id); if (!$it) J(['error' => 'notfound'], 404);
    mb_log_set($id, ['status' => $s, 'by' => $by, 'st_t' => time()] + (empty($it['ans_t']) && $s !== 'new' ? ['ans_t' => time()] : []));
    if (!empty($it['mid'])) tg('editMessageReplyMarkup', ['chat_id' => $MB_CHATID, 'message_id' => $it['mid'], 'reply_markup' => mb_kb($id, $s)]);
    J(['ok' => true]);
}
if ($a === 'reply') {
    $id = (int)($in['id'] ?? 0); $txt = trim((string)($in['text'] ?? '')); $it = mb_log_get($id);
    if (!$it || empty($it['email']) || $txt === '' || mb_strlen($txt) > 4000) J(['error' => 'bad'], 400);
    $th = $it['thread'] ?? []; $subj = null; for ($i = count($th) - 1; $i >= 0; $i--) if (!empty($th[$i]['subj'])) { $subj = $th[$i]['subj']; break; }
    J(['ok' => mb_reply($id, $it['email'], ($it['type'] === 'mail' && $subj) ? $subj : ($it['subj'] ?? 'MosBhar'), $txt, $by)]);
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
