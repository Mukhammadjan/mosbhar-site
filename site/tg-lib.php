<?php
// MosBhar Telegram <-> email ko'prigi: umumiy funksiyalar. Sozlamalar sayt papkasidan tashqarida.
$MB_HOME = '/home/mosbypvx';
$MB_CFG  = "$MB_HOME/mosbhar-tg.php";          // <?php return ['token'=>'...','chat'=>''];
$MB_CHAT = "$MB_HOME/mosbhar-tg-chat.txt";
$MB_MAP  = "$MB_HOME/mosbhar-tg-map.json";     // telegram message_id -> mijoz emaili
$MB_FROM = 'info@mosbhar.com';
$mb_cfg = is_file($MB_CFG) ? (include $MB_CFG) : [];
$MB_TOKEN = trim($mb_cfg['token'] ?? '');
$MB_CHATID = trim($mb_cfg['chat'] ?? '') ?: trim((string)@file_get_contents($MB_CHAT));
// Bot tili: /home/mosbypvx/mosbhar-tg-lang.txt ichida 'uz' yoki 'ru' (fayl bo'lmasa — ru)
$MB_LANG = trim((string)@file_get_contents("$MB_HOME/mosbhar-tg-lang.txt")) === 'uz' ? 'uz' : 'ru';
function mb_t($ru, $uz) { global $MB_LANG; return $MB_LANG === 'uz' ? $uz : $ru; }
function mb_uz($s) {   // saytdan kelgan ruscha matnni o'zbekchaga (faqat bot tili uz bo'lsa)
    global $MB_LANG; static $m = null; if ($MB_LANG !== 'uz') return $s;
    if ($m === null) $m = (include __DIR__ . '/tg-uzmap.php') ?: [];
    if (isset($m[$s])) return $m[$s];
    foreach (['MosBhar: заявка с сайта' => 'MosBhar: saytdan ariza', 'MosBhar: обратный звонок' => "MosBhar: qayta qo'ng'iroq", 'MosBhar: заказ работников' => 'MosBhar: ishchilar buyurtmasi', 'Заявка с сайта MosBhar' => 'MosBhar saytidan ariza'] as $a => $b)
        if (strpos($s, $a) === 0) return $b . substr($s, strlen($a));
    return $s;
}
function mb_secret() { global $MB_TOKEN; return substr(hash('sha256', 'mbhook' . $MB_TOKEN), 0, 48); }
function tg($method, $params) {
    global $MB_TOKEN; if (!$MB_TOKEN) return null;
    $ch = curl_init("https://api.telegram.org/bot$MB_TOKEN/$method");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_POST => 1, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($params)]);
    $r = curl_exec($ch); curl_close($ch); return $r ? json_decode($r, true) : null;
}
function mb_save_chat($id) { global $MB_CHAT, $MB_CHATID; $MB_CHATID = (string)$id; @file_put_contents($MB_CHAT, $MB_CHATID); }
function mb_map_get($mid) { global $MB_MAP; $m = @json_decode(@file_get_contents($MB_MAP), true) ?: []; return $m[(string)$mid] ?? null; }
function mb_map_put($mid, $rec) {
    global $MB_MAP; $f = fopen($MB_MAP, 'c+'); if (!$f) return; flock($f, LOCK_EX);
    $m = json_decode(stream_get_contents($f), true) ?: []; $m[(string)$mid] = $rec + ['t' => time()];
    if (count($m) > 3000) $m = array_slice($m, -3000, null, true);
    ftruncate($f, 0); rewind($f); fwrite($f, json_encode($m, JSON_UNESCAPED_UNICODE)); flock($f, LOCK_UN); fclose($f);
}
function mb_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
function mb_post($text, $rec = null) {   // guruhga xabar; email bo'lsa javob uchun eslab qoladi
    global $MB_CHATID; if (!$MB_CHATID) return false;
    if (mb_strlen($text) > 4000) $text = mb_substr($text, 0, 3990) . '…';
    $r = tg('sendMessage', ['chat_id' => $MB_CHATID, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]);
    if (!empty($r['ok']) && $rec) mb_map_put($r['result']['message_id'], $rec);
    return !empty($r['ok']);
}
function mb_mail($to, $subject, $body, $replyTo = null) {
    global $MB_FROM;
    $h = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n" .
         "From: =?UTF-8?B?" . base64_encode('MosBhar International') . "?= <$MB_FROM>\r\nReply-To: " . ($replyTo ?: $MB_FROM) . "\r\n";
    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $h, '-f' . $MB_FROM);
}
