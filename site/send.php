<?php
// MosBhar: заявки с сайта -> Telegram-группа (резерв: email, только если Telegram недоступен)
// Токен бота хранится ВНЕ сайта и репозитория: /home/mosbypvx/mosbhar-tg.php
//   <?php return ['token' => '123456:ABC...', 'chat' => ''];
// Если 'chat' пустой — ID группы определяется сам (по последнему сообщению боту) и кэшируется.
$CFG  = dirname(__DIR__) . '/mosbhar-tg.php';
$CHAT_CACHE = dirname(__DIR__) . '/mosbhar-tg-chat.txt';
$FALLBACK_TO = 'info@mosbhar.com';
$FROM = 'noreply@mosbhar.com';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
function out($ok, $code = 200, $extra = []) { http_response_code($code); echo json_encode(['success' => $ok] + $extra); exit; }
function tg($token, $method, $params) {
    $ch = curl_init("https://api.telegram.org/bot$token/$method");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_POST => 1, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($params)]);
    $r = curl_exec($ch); curl_close($ch);
    return $r ? json_decode($r, true) : null;
}
$cfg = is_file($CFG) ? (include $CFG) : [];
$token = trim($cfg['token'] ?? '');
$chat = trim($cfg['chat'] ?? '') ?: trim((string)@file_get_contents($CHAT_CACHE));

function find_chat($token, $cache) {
    $u = tg($token, 'getUpdates', ['limit' => 100]);
    $id = '';
    foreach (($u['result'] ?? []) as $x) {
        $m = $x['message'] ?? $x['my_chat_member'] ?? $x['channel_post'] ?? null;
        if (isset($m['chat']['id']) && in_array($m['chat']['type'], ['group', 'supergroup', 'channel'])) $id = (string)$m['chat']['id'];
    }
    if ($id) @file_put_contents($cache, $id);
    return $id;
}

// Проверка подключения: /send.php?check=1
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['check'])) {
    if (!$token) out(false, 200, ['step' => 'token_missing']);
    $me = tg($token, 'getMe', []);
    if (empty($me['ok'])) out(false, 200, ['step' => 'token_invalid']);
    if (!$chat) $chat = find_chat($token, $CHAT_CACHE);
    if (!$chat) out(false, 200, ['step' => 'group_not_found', 'bot' => $me['result']['username']]);
    $r = tg($token, 'sendMessage', ['chat_id' => $chat, 'text' => "✅ Сайт mosbhar.com подключён. Заявки будут приходить сюда."]);
    out(!empty($r['ok']), 200, ['step' => !empty($r['ok']) ? 'ok' : 'send_failed', 'bot' => $me['result']['username']]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, 405);

$raw = file_get_contents('php://input');
if (!$raw || strlen($raw) > 20000) out(false, 400);
$d = json_decode($raw, true);
if (!is_array($d)) out(false, 400);
if (!empty($d['_hp'])) out(true);                       // бот-ловушка

// не больше 10 заявок в час с одного IP
$ip = preg_replace('/[^0-9a-f:.]/i', '', $_SERVER['REMOTE_ADDR'] ?? 'x');
$rl = sys_get_temp_dir() . '/mb_rl_' . md5($ip);
$now = time();
$hits = array_filter(@json_decode(@file_get_contents($rl), true) ?: [], fn($t) => $t > $now - 3600);
if (count($hits) >= 10) out(false, 429);
$hits[] = $now; @file_put_contents($rl, json_encode(array_values($hits)));

$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$subject = mb_substr(trim(preg_replace('/\s+/', ' ', (string)($d['_subject'] ?? 'Заявка с сайта MosBhar'))), 0, 150);
$lines = []; $rows = '';
foreach ($d as $k => $v) {
    if ($k === '' || $k[0] === '_' || is_array($v)) continue;
    $k = mb_substr((string)$k, 0, 60); $v = trim(mb_substr((string)$v, 0, 1500));
    if ($v === '') continue;
    if (preg_match('/телефон|phone/iu', $k)) { $tel = preg_replace('/[^\d+]/', '', $v); $lines[] = '<b>' . $e($k) . ':</b> ' . $e($v) . ($tel ? " (tel: $tel)" : ''); }
    else $lines[] = '<b>' . $e($k) . ':</b> ' . $e($v);
    $rows .= '<tr><td style="padding:6px 12px;border:1px solid #ddd;font-weight:600">' . $e($k) . '</td><td style="padding:6px 12px;border:1px solid #ddd">' . nl2br($e($v)) . '</td></tr>';
}
if (!$lines) out(false, 400);
$text = '📩 <b>' . $e($subject) . "</b>\n\n" . implode("\n", $lines) . "\n\n🕒 " . date('d.m.Y H:i') . ' · mosbhar.com';
if (mb_strlen($text) > 4000) $text = mb_substr($text, 0, 3990) . '…';

$sent = false;
if ($token) {
    if (!$chat) $chat = find_chat($token, $CHAT_CACHE);
    if ($chat) { $r = tg($token, 'sendMessage', ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]); $sent = !empty($r['ok']); }
}
if (!$sent) {   // резерв, чтобы заявка не потерялась
    $html = '<html><body style="font-family:Arial"><h2>' . $e($subject) . '</h2><table style="border-collapse:collapse">' . $rows . '</table></body></html>';
    $h = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: =?UTF-8?B?" . base64_encode('MosBhar — сайт') . "?= <$FROM>\r\n";
    $sent = mail($FALLBACK_TO, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $h, '-f' . $FROM);
}
out($sent, $sent ? 200 : 500);
