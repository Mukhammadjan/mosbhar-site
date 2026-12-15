<?php
// MosBhar: заявки с сайта -> email
$TO = ['info@mosbhar.com'];   // получатели заявок (копия — через переадресацию в cPanel)
$FROM = 'noreply@mosbhar.com';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
function out($ok, $code = 200) { http_response_code($code); echo json_encode(['success' => $ok]); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, 405);
$raw = file_get_contents('php://input');
if (!$raw || strlen($raw) > 20000) out(false, 400);
$d = json_decode($raw, true);
if (!is_array($d)) out(false, 400);
if (!empty($d['_hp'])) out(true);                       // бот-ловушка

// простое ограничение: не больше 10 заявок в час с одного IP
$ip = preg_replace('/[^0-9a-f:.]/i', '', $_SERVER['REMOTE_ADDR'] ?? 'x');
$rl = sys_get_temp_dir() . '/mb_rl_' . md5($ip);
$now = time();
$hits = array_filter(@json_decode(@file_get_contents($rl), true) ?: [], fn($t) => $t > $now - 3600);
if (count($hits) >= 10) out(false, 429);
$hits[] = $now; @file_put_contents($rl, json_encode(array_values($hits)));

$clean = fn($v) => trim(preg_replace('/[\r\n]+/', ' ', (string)$v));
$subject = mb_substr($clean($d['_subject'] ?? 'Заявка с сайта MosBhar'), 0, 150);
$rows = ''; $reply = '';
foreach ($d as $k => $v) {
    if ($k === '' || $k[0] === '_' || is_array($v)) continue;
    $k = mb_substr((string)$k, 0, 60); $v = mb_substr((string)$v, 0, 3000);
    if ($k === 'Email клиента' && filter_var($v, FILTER_VALIDATE_EMAIL)) $reply = $v;
    $rows .= '<tr><td style="padding:6px 12px;border:1px solid #ddd;background:#f6f7f9;font-weight:600">' . htmlspecialchars($k) .
             '</td><td style="padding:6px 12px;border:1px solid #ddd">' . nl2br(htmlspecialchars($v)) . '</td></tr>';
}
if ($rows === '') out(false, 400);
$html = '<html><body style="font-family:Arial,sans-serif"><h2 style="color:#0e2a47">' . htmlspecialchars($subject) .
        '</h2><table style="border-collapse:collapse">' . $rows . '</table><p style="color:#888;font-size:12px">Отправлено с сайта mosbhar.com · ' . date('d.m.Y H:i') . '</p></body></html>';

$headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n" .
           "From: =?UTF-8?B?" . base64_encode('MosBhar — сайт') . "?= <$FROM>\r\n" .
           ($reply ? "Reply-To: $reply\r\n" : '');
$ok = mail(implode(', ', $TO), '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers, '-f' . $FROM);
out($ok, $ok ? 200 : 500);
