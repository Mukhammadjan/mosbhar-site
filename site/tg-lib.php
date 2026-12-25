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
function mb_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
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
    global $MB_ST; $row = [];
    foreach (['work', 'done', 'rej'] as $s) $row[] = ['text' => ($cur === $s ? '• ' : '') . $MB_ST[$s][0] . ' ' . mb_t($MB_ST[$s][1], $MB_ST[$s][2]), 'callback_data' => "st:$id:$s"];
    global $MB_CHATID; $kb = [$row];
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
    $mid = mb_send(($id ? "#$id · " : '') . $text, $id ? mb_kb($id, 'new') : null);
    if ($mid && $id) mb_log_set($id, ['mid' => $mid]);
    if ($mid && $rec) mb_map_put($mid, $rec + ['id' => $id]);
    return (bool)$mid;
}
// Javob: mijozga email + jurnal (thread) + chatga tasdiq
function mb_reply($id, $email, $subject, $text, $by, $reply_to = null) {
    global $MB_CHATID; $it = $id ? mb_log_get($id) : null;
    $subj = $subject ?: 'MosBhar'; if (!preg_match('/^re:/i', $subj)) $subj = 'Re: ' . $subj;
    $ok = mb_mail($email, $subj, $text . "\n\n--\nMosBhar International\n+7 964 572-81-77 · info@mosbhar.com · https://mosbhar.com\n");
    if ($ok && $it) {
        $th = $it['thread'] ?? []; $th[] = ['dir' => 'out', 't' => time(), 'by' => $by, 'text' => mb_substr($text, 0, 4000)];
        mb_log_set($id, ['thread' => $th, 'replies' => ($it['replies'] ?? 0) + 1, 'by' => $by, 'unread' => 0] + (empty($it['ans_t']) ? ['ans_t' => time()] : []) + ($it['status'] === 'new' ? ['status' => 'work'] : []));
        if ($it['status'] === 'new' && !empty($it['mid'])) tg('editMessageReplyMarkup', ['chat_id' => $MB_CHATID, 'message_id' => $it['mid'], 'reply_markup' => mb_kb($id, 'work')]);
    }
    mb_send(($ok ? mb_t("✅ Отправлено на $email", "✅ $email manziliga yuborildi") : mb_t("❌ Не удалось отправить на $email", "❌ $email manziliga yuborib bo'lmadi")) . ' (' . mb_h($by) . ')' .
        ($reply_to ? '' : "\n" . ($id ? "#$id · " : '') . mb_h(mb_substr($text, 0, 300))), null, $reply_to ?: ($it['mid'] ?? null));
    return $ok;
}
function mb_find_by_email($email) {   // shu email bilan oxirgi yozuv
    $email = strtolower($email); $best = null;
    foreach (mb_log_all() as $it) if (strtolower($it['email'] ?? '') === $email) $best = $it;
    return $best;
}
function tname($t) { return ['lead' => mb_t('Заявка', 'Ariza'), 'call' => mb_t('Звонок', "Qo'ng'iroq"), 'mail' => mb_t('Письмо', 'Xat')][$t] ?? $t; }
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
function mb_mail($to, $subject, $body, $replyTo = null) {
    global $MB_FROM;
    $h = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n" .
         "From: =?UTF-8?B?" . base64_encode('MosBhar International') . "?= <$MB_FROM>\r\nReply-To: " . ($replyTo ?: $MB_FROM) . "\r\n";
    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $h, '-f' . $MB_FROM);
}
