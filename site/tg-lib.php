<?php
date_default_timezone_set('Europe/Moscow');   // vaqt Moskva bo'yicha
// MosBhar Telegram <-> email ko'prigi: umumiy funksiyalar. Sozlamalar sayt papkasidan tashqarida.
$MB_HOME = '/home/mosbypvx';
$MB_CFG  = "$MB_HOME/mosbhar-tg.php";          // <?php return ['token'=>'...','chat'=>''];
$MB_CHAT = "$MB_HOME/mosbhar-tg-chat.txt";
$MB_MAP  = "$MB_HOME/mosbhar-tg-map.json";     // telegram message_id -> mijoz emaili
$MB_LOG  = "$MB_HOME/mosbhar-tg-log.json";     // barcha arizalar va xatlar (statistika uchun)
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
function mb_h($s) { return htmlspecialchars((string)$s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'); }   // Telegram HTML: faqat < > & qochiriladi
// ---------- jurnal (arizalar, xatlar) ----------
function mb_log_edit($fn) {   // $fn(&$log) — qulf bilan o'zgartirish; qaytargan qiymatini qaytaradi
    global $MB_LOG; $f = fopen($MB_LOG, 'c+'); if (!$f) return null; flock($f, LOCK_EX);
    $log = json_decode(stream_get_contents($f), true) ?: ['n' => 0, 'items' => []];
    $ret = $fn($log);
    if (count($log['items']) > 5000) $log['items'] = array_slice($log['items'], -5000, null, true);
    ftruncate($f, 0); rewind($f); fwrite($f, json_encode($log, JSON_UNESCAPED_UNICODE)); flock($f, LOCK_UN); fclose($f);
    return $ret;
}
function mb_log_all() { global $MB_LOG; return (@json_decode(@file_get_contents($MB_LOG), true) ?: ['items' => []])['items']; }
function mb_log_get($id) { return mb_log_all()[(string)$id] ?? null; }
function mb_log_set($id, $patch) { return mb_log_edit(function (&$l) use ($id, $patch) { if (!isset($l['items'][(string)$id])) return null; $l['items'][(string)$id] = array_merge($l['items'][(string)$id], $patch); return $l['items'][(string)$id]; }); }
$MB_ST = ['new' => ['🆕', 'Новая', 'Yangi'], 'work' => ['🟡', 'В работе', 'Ishda'], 'done' => ['✅', 'Закрыта', 'Bajarildi'], 'rej' => ['❌', 'Отказ', 'Rad etildi']];
function mb_st($s) { global $MB_ST; $x = $MB_ST[$s] ?? $MB_ST['new']; return $x[0] . ' ' . mb_t($x[1], $x[2]); }
function mb_kb($id, $cur) {   // holat tugmalari
    global $MB_ST, $MB_CHATID; $kb = [];
    $it = mb_log_get($id);
    if (($it['type'] ?? '') !== 'out') {   // yuborilgan xatga holat kerak emas
        $row = []; foreach (['work', 'done', 'rej'] as $s) $row[] = ['text' => $MB_ST[$s][0] . ' ' . mb_t($MB_ST[$s][1], $MB_ST[$s][2]) . ($cur === $s ? ' ✓' : ''), 'callback_data' => "st:$id:$s"];
        $kb[] = $row;
    }
    if ($MB_CHATID !== '' && $MB_CHATID[0] !== '-') $kb[] = [['text' => '📱 ' . mb_t('Открыть в приложении', 'Ilovada ochish'), 'web_app' => ['url' => "https://mosbhar.com/app/?id=$id"]]];
    return ['inline_keyboard' => $kb];
}
function mb_send($text, $kb = null, $reply_to = null) {
    global $MB_CHATID; if (!$MB_CHATID) return null;
    if (mb_strlen($text) > 4000) $text = mb_substr($text, 0, 3990) . '…';
    $p = ['chat_id' => $MB_CHATID, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    if ($kb) $p['reply_markup'] = $kb; if ($reply_to) $p['reply_to_message_id'] = $reply_to;
    $r = tg('sendMessage', $p); return !empty($r['ok']) ? $r['result']['message_id'] : null;
}
// Yangi ariza/xat: jurnalga yozadi, Telegramga yuboradi, javob uchun message_id ni eslab qoladi
function mb_post($text, $rec = null, $item = null) {
    $id = null;
    if ($item) $id = mb_log_edit(function (&$l) use ($item, $text) { $id = ++$l['n']; $l['items'][(string)$id] = $item + ['id' => $id, 't' => time(), 'status' => 'new', 'html' => $text, 'replies' => 0]; return $id; });
    $mid = mb_send($text . ($id ? "\n\n<i>#$id</i>" : ''), $id ? mb_kb($id, 'new') : null);
    if ($mid && $id) mb_log_set($id, ['mid' => $mid]);
    if ($mid && $rec) mb_map_put($mid, $rec + ['id' => $id]);
    return (bool)$mid;
}
// ---------- fayllar ----------
$MB_FILES = "$MB_HOME/mosbhar-files";   // sayt papkasidan tashqarida
function mb_store_file($name, $data, $mime = '') {
    global $MB_FILES; $dir = date('Ym'); @mkdir("$MB_FILES/$dir", 0750, true);
    $name = trim(preg_replace('/[\x00-\x1f\/\\\\:*?"<>|]+/u', '_', $name)) ?: 'file';
    if (mb_strlen($name) > 120) $name = mb_substr($name, -120);
    $key = $dir . '/' . bin2hex(random_bytes(6)) . '_' . $name;
    if (file_put_contents("$MB_FILES/$key", $data) === false) return null;
    if (!$mime) $mime = (function_exists('finfo_open') ? @finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $data) : '') ?: 'application/octet-stream';
    return ['k' => $key, 'n' => $name, 's' => strlen($data), 'm' => $mime];
}
function mb_file_path($key) { global $MB_FILES; if (!preg_match('#^\d{6}/[0-9a-f]{12}_[^/]+$#u', $key)) return null; $p = "$MB_FILES/$key"; return is_file($p) ? $p : null; }
function mb_file_sig($key, $exp) { global $MB_TOKEN; return substr(hash_hmac('sha256', "$key|$exp", 'mbfile' . $MB_TOKEN), 0, 32); }
function mb_file_url($key, $ttl = 7 * 86400) { $exp = time() + $ttl; return 'https://mosbhar.com/tg-api.php?f=' . rawurlencode($key) . "&e=$exp&s=" . mb_file_sig($key, $exp); }
function tg_file($path, $name, $mime, $caption = '', $reply_to = null) {   // faylni Telegramga yuborish
    global $MB_TOKEN, $MB_CHATID; if (!$MB_TOKEN || !$MB_CHATID || filesize($path) > 49 * 1048576) return false;
    $photo = preg_match('#^image/(jpeg|png|webp)$#', $mime) && filesize($path) < 9 * 1048576;
    $p = ['chat_id' => $MB_CHATID, 'caption' => mb_substr($caption, 0, 1000), ($photo ? 'photo' : 'document') => new CURLFile($path, $mime, $name)];
    if ($reply_to) $p['reply_to_message_id'] = $reply_to;
    $ch = curl_init("https://api.telegram.org/bot$MB_TOKEN/" . ($photo ? 'sendPhoto' : 'sendDocument'));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_POST => 1, CURLOPT_TIMEOUT => 60, CURLOPT_POSTFIELDS => $p]);
    $r = json_decode((string)curl_exec($ch), true); curl_close($ch); return !empty($r['ok']);
}
function tg_download($file_id, $name = null, $mime = '') {   // Telegramdagi faylni yuklab olish (20 MB gacha)
    global $MB_TOKEN; $f = tg('getFile', ['file_id' => $file_id]); $fp = $f['result']['file_path'] ?? null; if (!$fp) return null;
    $ch = curl_init("https://api.telegram.org/file/bot$MB_TOKEN/$fp"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 60]);
    $d = curl_exec($ch); curl_close($ch); if (!$d) return null;
    return mb_store_file($name ?: basename($fp), $d, $mime);
}
function mb_fsize($b) { return $b > 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB'; }

// ---------- MIME (kelgan xatlarni o'qish) ----------
function mb_hdecode($s) { return trim((string)@iconv_mime_decode($s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')); }
function mb_split_msg($raw) {
    $raw = str_replace("\r\n", "\n", $raw); $p = strpos($raw, "\n\n");
    $h = $p === false ? $raw : substr($raw, 0, $p); $b = $p === false ? '' : substr($raw, $p + 2);
    $h = preg_replace("/\n[ \t]+/", ' ', $h); $H = [];
    foreach (explode("\n", $h) as $l) if (preg_match('/^([\w-]+):\s*(.*)$/', $l, $m)) { $k = strtolower($m[1]); $H[$k] = isset($H[$k]) ? $H[$k] : $m[2]; }
    return [$H, $b];
}
function mb_hparam($v, $name) {   // Content-Type/Disposition parametri (RFC 2231 ham)
    if (preg_match('/' . $name . '\*=([^;]+)/i', $v, $m)) { $x = trim($m[1], " \"'"); if (preg_match("/^([\w-]+)''(.*)$/", $x, $y)) return @iconv($y[1], 'UTF-8//IGNORE', rawurldecode($y[2])) ?: rawurldecode($y[2]); return rawurldecode($x); }
    if (preg_match_all('/' . $name . '\*\d+\*?=("?)([^";]*)\1/i', $v, $m)) { $x = implode('', $m[2]); if (preg_match("/^([\w-]+)''(.*)$/", $x, $y)) return @iconv($y[1], 'UTF-8//IGNORE', rawurldecode($y[2])) ?: rawurldecode($y[2]); return mb_hdecode($x); }
    if (preg_match('/' . $name . '="([^"]*)"/i', $v, $m) || preg_match('/' . $name . '=([^;\s]+)/i', $v, $m)) return mb_hdecode($m[1]);
    return '';
}
function mb_decode_body($b, $te) {
    $te = strtolower(trim($te));
    if ($te === 'base64') return base64_decode(preg_replace('/\s+/', '', $b));
    if ($te === 'quoted-printable') return quoted_printable_decode($b);
    return $b;
}
function mb_to_utf8($s, $ct) { $cs = mb_hparam($ct, 'charset') ?: 'UTF-8'; if (strcasecmp($cs, 'UTF-8') && strcasecmp($cs, 'us-ascii')) $s = @iconv($cs, 'UTF-8//IGNORE', $s) ?: $s; return $s; }
function mb_html2text($h) {
    $h = preg_replace('#<(script|style|head)[^>]*>.*?</\1>#is', '', $h);
    $h = preg_replace('#<(br|/p|/div|/tr|/h\d|/li)[^>]*>#i', "\n", $h); $h = preg_replace('#<li[^>]*>#i', '• ', $h);
    return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
}
function mb_parse_mime($raw) {   // -> ['h'=>headers, 'text'=>..., 'files'=>[[name,mime,data],...]]
    $out = ['text' => '', 'html' => '', 'files' => []];
    $walk = function ($raw, $depth) use (&$walk, &$out) {
        [$H, $b] = mb_split_msg($raw); $ct = $H['content-type'] ?? 'text/plain'; $cd = $H['content-disposition'] ?? ''; $te = $H['content-transfer-encoding'] ?? '';
        if ($depth > 8) return $H;
        if (preg_match('#^multipart/#i', $ct) && ($bd = mb_hparam($ct, 'boundary')) !== '') {
            $parts = preg_split('/^--' . preg_quote($bd, '/') . '(--)?[ \t]*$/m', $b);
            array_shift($parts); foreach ($parts as $p) { $p = ltrim($p, "\n"); if (trim($p) !== '') $walk($p, $depth + 1); }
            return $H;
        }
        if (preg_match('#^message/rfc822#i', $ct)) { $walk(mb_decode_body($b, $te), $depth + 1); return $H; }
        $fn = mb_hparam($cd, 'filename') ?: mb_hparam($ct, 'name');
        $mime = strtolower(trim(explode(';', $ct)[0]));
        if ($fn !== '' || preg_match('/^attachment/i', $cd) || !preg_match('#^text/#', $mime)) {
            $data = mb_decode_body($b, $te);
            if (strlen($data) > 0) $out['files'][] = [$fn ?: ('file.' . (explode('/', $mime)[1] ?? 'bin')), $mime, $data];
        } elseif ($mime === 'text/html') { if ($out['html'] === '') $out['html'] = mb_to_utf8(mb_decode_body($b, $te), $ct); }
        else { if ($out['text'] === '') $out['text'] = mb_to_utf8(mb_decode_body($b, $te), $ct); }
        return $H;
    };
    $out['h'] = $walk($raw, 0);
    if (trim($out['text']) === '' && $out['html'] !== '') $out['text'] = mb_html2text($out['html']);
    $out['text'] = trim(str_replace("\r", '', $out['text']));
    return $out;
}

// ---------- xat yuborish ----------
function mb_addr_list($s) { preg_match_all('/[\w.+\-]+@[\w\-]+(\.[\w\-]+)+/', (string)$s, $m); return array_values(array_unique(array_map('strtolower', $m[0]))); }
function mb_enc($s) { return '=?UTF-8?B?' . base64_encode($s) . '?='; }
function mb_mail($to, $subject, $body, $replyTo = null, $files = [], $cc = '') {
    global $MB_FROM, $MB_HOME;
    $toL = mb_addr_list($to); $ccL = mb_addr_list($cc); if (!$toL) return false;
    $sign = "\n\n--\nMosBhar International\n+7 964 572-81-77 · info@mosbhar.com · https://mosbhar.com\n";
    $text = rtrim($body) . (strpos($body, 'MosBhar International') === false ? $sign : '');
    $html = '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">' . nl2br(mb_h(rtrim($body))) .
            '<br><br><table style="border-top:2px solid #c9a24a;padding-top:8px;font-size:12.5px;color:#555"><tr><td><b style="color:#0e2a47">MosBhar International</b><br>+7 964 572-81-77 · <a href="mailto:info@mosbhar.com">info@mosbhar.com</a> · <a href="https://mosbhar.com">mosbhar.com</a></td></tr></table></div>';
    $mid = '<' . bin2hex(random_bytes(8)) . '@mosbhar.com>';
    $alt = 'alt_' . bin2hex(random_bytes(6));
    $altPart = "Content-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n" .
        "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) .
        "--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$alt--\r\n";
    $valid = array_values(array_filter($files, fn($f) => !empty($f['k']) && mb_file_path($f['k'])));
    if ($valid) {
        $mx = 'mix_' . bin2hex(random_bytes(6)); $ctype = "multipart/mixed; boundary=\"$mx\""; $body = "--$mx\r\n" . $altPart;
        foreach ($valid as $f) { $n = $f['n']; $nm = preg_match('/^[\x20-\x7e]+$/', $n) ? '"' . addcslashes($n, '"\\') . '"' : mb_enc($n);
            $body .= "--$mx\r\nContent-Type: " . ($f['m'] ?: 'application/octet-stream') . "; name=$nm\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=$nm" .
                     (preg_match('/^[\x20-\x7e]+$/', $n) ? '' : "; filename*=UTF-8''" . rawurlencode($n)) . "\r\n\r\n" . chunk_split(base64_encode(file_get_contents(mb_file_path($f['k'])))); }
        $body .= "--$mx--\r\n";
    } else { [$ctype, $body] = ["multipart/alternative; boundary=\"$alt\"", substr($altPart, strpos($altPart, "\r\n\r\n") + 4)]; }
    $hdr = "MIME-Version: 1.0\r\nContent-Type: $ctype\r\nFrom: " . mb_enc('MosBhar International') . " <$MB_FROM>\r\nReply-To: " . ($replyTo ?: $MB_FROM) . "\r\nMessage-ID: $mid\r\n" .
           ($ccL ? 'Cc: ' . implode(', ', $ccL) . "\r\n" : '') . 'Date: ' . date('r') . "\r\n";
    $ok = mail(implode(', ', $toL), mb_enc($subject), $body, $hdr, '-f' . $MB_FROM);
    if ($ok) {   // Webmail'dagi "Yuborilgan" papkasiga nusxa
        $sent = "$MB_HOME/mail/mosbhar.com/info/.Sent";
        if (is_dir("$sent/cur")) @file_put_contents("$sent/cur/" . time() . '.' . bin2hex(random_bytes(4)) . '.mosbhar:2,S',
            'To: ' . implode(', ', $toL) . "\r\nSubject: " . mb_enc($subject) . "\r\n" . $hdr . "\r\n" . $body);
    }
    return $ok;
}
// Mavjud yozuvga javob (Telegram yoki ilovadan)
function mb_reply($id, $email, $subject, $text, $by, $reply_to = null, $files = [], $cc = '') {
    global $MB_CHATID; $it = $id ? mb_log_get($id) : null;
    $subj = $subject ?: 'MosBhar'; if (!preg_match('/^(re|fw|fwd):/i', $subj)) $subj = 'Re: ' . $subj;
    $ok = mb_mail($email, $subj, $text, null, $files, $cc);
    if ($ok && $it) {
        $th = $it['thread'] ?? []; $th[] = ['dir' => 'out', 't' => time(), 'by' => $by, 'text' => mb_substr($text, 0, 8000), 'files' => $files, 'to' => $email, 'cc' => $cc, 'subj' => $subj];
        mb_log_set($id, ['thread' => $th, 'replies' => ($it['replies'] ?? 0) + 1, 'by' => $by, 'unread' => 0, 'last_t' => time()] + (empty($it['ans_t']) ? ['ans_t' => time()] : []) + ($it['status'] === 'new' ? ['status' => 'work'] : []));
        if ($it['status'] === 'new' && !empty($it['mid'])) tg('editMessageReplyMarkup', ['chat_id' => $MB_CHATID, 'message_id' => $it['mid'], 'reply_markup' => mb_kb($id, 'work')]);
    }
    $fl = implode('', array_map(fn($f) => "\n📎 " . mb_h($f['n']) . ' — ' . mb_fsize($f['s']), $files));
    $head = $ok ? '✅ <b>' . mb_t('Ответ отправлен', 'Javob yuborildi') . '</b>' : '❌ <b>' . mb_t('Не удалось отправить', "Yuborib bo'lmadi") . '</b>';
    $body = $reply_to ? '' : ($text !== '' ? "\n<blockquote>" . mb_h(mb_substr($text, 0, 400)) . '</blockquote>' : '');
    mb_send($head . "\n<b>" . mb_t('Кому', 'Kimga') . ':</b> ' . mb_h($email) . ($cc ? "\n<b>" . mb_t('Копия', 'Nusxa') . ':</b> ' . mb_h($cc) : '') . $body . $fl .
        "\n\n✍️ " . mb_h($by) . ($id ? " · <i>#$id</i>" : ''), null, $reply_to ?: ($it['mid'] ?? null));
    return $ok;
}
// Yangi xat (hamkorlarga va boshqalarga)
function mb_new_mail($to, $cc, $subject, $text, $by, $files = []) {
    $toL = mb_addr_list($to); if (!$toL || trim($subject . $text) === '') return null;
    $ok = mb_mail(implode(', ', $toL), $subject ?: '(без темы)', $text, null, $files, $cc); if (!$ok) return null;
    $id = mb_log_edit(function (&$l) use ($toL, $cc, $subject, $text, $by, $files) { $id = ++$l['n'];
        $l['items'][(string)$id] = ['id' => $id, 'type' => 'out', 't' => time(), 'last_t' => time(), 'status' => 'work', 'subj' => $subject, 'email' => $toL[0], 'name' => implode(', ', $toL), 'by' => $by, 'replies' => 1, 'ans_t' => time(),
            'thread' => [['dir' => 'out', 't' => time(), 'by' => $by, 'text' => mb_substr($text, 0, 8000), 'files' => $files, 'to' => implode(', ', $toL), 'cc' => $cc, 'subj' => $subject]], 'html' => '']; return $id; });
    $fl = implode('', array_map(fn($f) => "\n📎 " . mb_h($f['n']) . ' — ' . mb_fsize($f['s']), $files));
    $mid = mb_send('📤 <b>' . mb_t('Письмо отправлено', 'Xat yuborildi') . "</b>\n\n<b>" . mb_t('Кому', 'Kimga') . ':</b> ' . mb_h(implode(', ', $toL)) .
        ($cc ? "\n<b>" . mb_t('Копия', 'Nusxa') . ':</b> ' . mb_h(implode(', ', mb_addr_list($cc))) : '') .
        "\n<b>" . mb_t('Тема', 'Mavzu') . ':</b> ' . mb_h($subject ?: '—') .
        ($text !== '' ? "\n<blockquote>" . mb_h(mb_substr($text, 0, 700)) . '</blockquote>' : '') . $fl .
        "\n\n✍️ " . mb_h($by) . " · <i>#$id</i>", mb_kb($id, 'work'));
    if ($mid) { mb_log_set($id, ['mid' => $mid]); mb_map_put($mid, ['email' => $toL[0], 'subject' => $subject, 'id' => $id]); }
    return $id;
}
function mb_find_by_email($email) {   // shu email bilan oxirgi yozuv
    $email = strtolower($email); $best = null;
    foreach (mb_log_all() as $it) if (strtolower($it['email'] ?? '') === $email || in_array($email, mb_addr_list($it['name'] ?? ''))) $best = $it;
    return $best;
}
function tname($t) { return ['lead' => mb_t('Заявка', 'Ariza'), 'call' => mb_t('Звонок', "Qo'ng'iroq"), 'mail' => mb_t('Письмо', 'Xat'), 'out' => mb_t('Исходящее', 'Chiquvchi')][$t] ?? $t; }
function export_csv() {
    global $MB_TOKEN, $MB_CHATID; $all = mb_log_all();
    $tmp = tempnam(sys_get_temp_dir(), 'mb'); $f = fopen($tmp, 'w'); fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['#', mb_t('Дата', 'Sana'), mb_t('Тип', 'Turi'), mb_t('Статус', 'Holat'), mb_t('Компания', 'Kompaniya'), mb_t('Контакт', "Mas'ul"), mb_t('Телефон', 'Telefon'), 'Email', mb_t('Направление', "Yo'nalish"), mb_t('Профессия', 'Kasb'), mb_t('Кол-во', 'Soni'), mb_t('Город', 'Shahar'), mb_t('Тема', 'Mavzu'), mb_t('Ответов', 'Javoblar'), mb_t('Кто обработал', 'Kim ishladi')], ';');
    foreach ($all as $it) fputcsv($f, [$it['id'], date('d.m.Y H:i', $it['t']), tname($it['type']), strip_tags(mb_st($it['status'])), $it['co'] ?? '', $it['name'] ?? '', $it['phone'] ?? '', $it['email'] ?? '', $it['sector'] ?? '', $it['prof'] ?? '', $it['qty'] ?? '', $it['city'] ?? '', $it['subj'] ?? '', $it['replies'] ?? 0, $it['by'] ?? ''], ';');
    fclose($f);
    $ch = curl_init("https://api.telegram.org/bot$MB_TOKEN/sendDocument");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_POST => 1, CURLOPT_TIMEOUT => 30, CURLOPT_POSTFIELDS => [
        'chat_id' => $MB_CHATID, 'caption' => '📤 ' . mb_t('Все заявки и письма', 'Barcha arizalar va xatlar') . ' (' . count($all) . ')',
        'document' => new CURLFile($tmp, 'text/csv', 'mosbhar-arizalar-' . date('Y-m-d') . '.csv')]]);
    curl_exec($ch); curl_close($ch); @unlink($tmp);
}
