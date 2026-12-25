<?php
// Telegram webhook: javob -> email, holat tugmalari, menyu, statistika, qidiruv, Excel
require __DIR__ . '/tg-lib.php';
header('Content-Type: application/json');
if (!$MB_TOKEN || !hash_equals(mb_secret(), $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '')) { http_response_code(403); exit('{}'); }
$u = json_decode(file_get_contents('php://input'), true) ?: [];
if (isset($u['my_chat_member']['chat']) && in_array($u['my_chat_member']['chat']['type'], ['group', 'supergroup']) && !$MB_CHATID)
    mb_save_chat($u['my_chat_member']['chat']['id']);

function who($f) { return trim(($f['first_name'] ?? '') . ' ' . ($f['last_name'] ?? '')) ?: ('@' . ($f['username'] ?? '?')); }
function tname($t) { return ['lead' => mb_t('Заявка', 'Ariza'), 'call' => mb_t('Звонок', "Qo'ng'iroq"), 'mail' => mb_t('Письмо', 'Xat')][$t] ?? $t; }
function ago($t) { $d = time() - $t; if ($d < 3600) return max(1, intdiv($d, 60)) . mb_t(' мин', ' daq'); if ($d < 86400) return intdiv($d, 3600) . mb_t(' ч', ' soat'); return date('d.m H:i', $t); }
function dur($s) { if ($s < 3600) return max(1, round($s / 60)) . mb_t(' мин', ' daqiqa'); if ($s < 86400) return round($s / 3600, 1) . mb_t(' ч', ' soat'); return round($s / 86400, 1) . mb_t(' дн', ' kun'); }
function line($it) {
    $main = $it['co'] ?: ($it['name'] ?: ($it['email'] ?: $it['phone']));
    $sub = array_filter([$it['sector'] ?? '', $it['prof'] ?? '', ($it['qty'] ?? '') ? ($it['qty'] . mb_t(' чел', ' kishi')) : '', ($it['phone'] ?? '') !== $main ? ($it['phone'] ?? '') : '']);
    return mb_st($it['status']) . " · <b>#{$it['id']}</b> " . tname($it['type']) . ' · ' . mb_h(mb_uz($main ?: '—')) .
           ($sub ? "\n      " . mb_h(implode(' · ', array_map('mb_uz', $sub))) : '') . ' · <i>' . ago($it['t']) . '</i>';
}
function menu_kb() {
    return ['inline_keyboard' => [
        [['text' => '🆕 ' . mb_t('Новые', 'Yangilar'), 'callback_data' => 'ls:new'], ['text' => '🟡 ' . mb_t('В работе', 'Ishdagilar'), 'callback_data' => 'ls:work']],
        [['text' => '📋 ' . mb_t('Последние 15', 'Oxirgi 15 ta'), 'callback_data' => 'ls:all'], ['text' => '✉️ ' . mb_t('Письма', 'Xatlar'), 'callback_data' => 'ls:mail']],
        [['text' => '📊 ' . mb_t('Статистика', 'Statistika'), 'callback_data' => 'stats'], ['text' => '📤 Excel', 'callback_data' => 'export']],
        [['text' => '🌐 ' . mb_t('Язык: RU → UZ', "Til: UZ → RU"), 'callback_data' => 'lang'], ['text' => '❓ ' . mb_t('Помощь', 'Yordam'), 'callback_data' => 'help']]]];
}
function show_menu() {
    $all = mb_log_all(); $c = ['new' => 0, 'work' => 0]; $today = 0; $t0 = strtotime('today');
    foreach ($all as $it) { if (isset($c[$it['status']])) $c[$it['status']]++; if ($it['t'] >= $t0) $today++; }
    mb_send('🏠 <b>MosBhar — ' . mb_t('панель заявок', 'arizalar paneli') . "</b>\n\n" .
        mb_t("🆕 Новых: <b>{$c['new']}</b>\n🟡 В работе: <b>{$c['work']}</b>\n📅 Сегодня: <b>$today</b>\n📦 Всего: <b>" . count($all) . '</b>',
             "🆕 Yangi: <b>{$c['new']}</b>\n🟡 Ishda: <b>{$c['work']}</b>\n📅 Bugun: <b>$today</b>\n📦 Jami: <b>" . count($all) . '</b>'), menu_kb());
}
function show_list($kind) {
    $all = array_reverse(mb_log_all());
    $f = array_values(array_filter($all, fn($it) => $kind === 'all' || ($kind === 'mail' ? $it['type'] === 'mail' : $it['status'] === $kind)));
    $title = ['new' => mb_t('Новые', 'Yangi arizalar'), 'work' => mb_t('В работе', 'Ishdagilar'), 'all' => mb_t('Последние', 'Oxirgilari'), 'mail' => mb_t('Письма', 'Xatlar')][$kind] ?? '';
    if (!$f) { mb_send("📭 <b>$title</b>\n\n" . mb_t('Пока пусто.', "Hozircha bo'sh."), ['inline_keyboard' => [[['text' => '🏠 ' . mb_t('Меню', 'Menyu'), 'callback_data' => 'menu']]]]); return; }
    $f = array_slice($f, 0, 15); $rows = []; $btn = [];
    foreach ($f as $it) { $rows[] = line($it); $btn[] = ['text' => "#{$it['id']}", 'callback_data' => "op:{$it['id']}"]; }
    $kb = array_chunk($btn, 5); $kb[] = [['text' => '🏠 ' . mb_t('Меню', 'Menyu'), 'callback_data' => 'menu']];
    mb_send("📋 <b>$title</b> (" . count($f) . ")\n\n" . implode("\n\n", $rows) . "\n\n" . mb_t('👇 Нажмите номер, чтобы открыть', '👇 Ochish uchun raqamni bosing'), ['inline_keyboard' => $kb]);
}
function open_item($id) {
    $it = mb_log_get($id); if (!$it) { mb_send('⚠️ #' . (int)$id . mb_t(' не найдено', ' topilmadi')); return; }
    $extra = "\n\n" . mb_t('Статус: ', 'Holat: ') . mb_st($it['status']) . (!empty($it['by']) ? ' (' . mb_h($it['by']) . ')' : '') .
             ($it['replies'] ? mb_t("\nОтветов по email: ", "\nEmail javoblar: ") . $it['replies'] : '');
    $mid = mb_send("#$id · " . $it['html'] . $extra, mb_kb($id, $it['status']));
    if ($mid && !empty($it['email'])) mb_map_put($mid, ['email' => $it['email'], 'subject' => $it['subj'], 'id' => $id]);
}
function stats() {
    $all = mb_log_all(); $now = time(); $t0 = strtotime('today');
    $per = ['today' => $t0, '7' => $now - 7 * 86400, '30' => $now - 30 * 86400, 'all' => 0];
    $cnt = []; foreach ($per as $k => $from) { $cnt[$k] = ['lead' => 0, 'call' => 0, 'mail' => 0]; foreach ($all as $it) if ($it['t'] >= $from) $cnt[$k][$it['type']] = ($cnt[$k][$it['type']] ?? 0) + 1; }
    $st = ['new' => 0, 'work' => 0, 'done' => 0, 'rej' => 0]; $sec = []; $city = []; $resp = []; $workers = 0; $days = [];
    for ($i = 6; $i >= 0; $i--) $days[date('d.m', $t0 - $i * 86400)] = 0;
    foreach ($all as $it) {
        $st[$it['status']] = ($st[$it['status']] ?? 0) + 1;
        if (!empty($it['sector'])) $sec[mb_uz($it['sector'])] = ($sec[mb_uz($it['sector'])] ?? 0) + 1;
        if (!empty($it['city'])) $city[mb_uz($it['city'])] = ($city[mb_uz($it['city'])] ?? 0) + 1;
        if (!empty($it['ans_t'])) $resp[] = $it['ans_t'] - $it['t'];
        $workers += (int)preg_replace('/\D/', '', $it['qty'] ?? '');
        $dk = date('d.m', $it['t']); if (isset($days[$dk]) && $it['type'] !== 'mail') $days[$dk]++;
    }
    arsort($sec); arsort($city);
    $row = fn($c) => mb_t("заявки {$c['lead']} · звонки {$c['call']} · письма {$c['mail']}", "ariza {$c['lead']} · qo'ng'iroq {$c['call']} · xat {$c['mail']}");
    $mx = max(1, max($days)); $chart = '';
    foreach ($days as $d => $n) $chart .= "<code>$d</code> " . ($n ? str_repeat('▇', (int)ceil($n / $mx * 10)) : '·') . " $n\n";
    $tot = count($all); $closed = $st['done'] + $st['rej'];
    $txt = '📊 <b>' . mb_t('Статистика', 'Statistika') . "</b>\n\n" .
        '📅 ' . mb_t('Сегодня: ', 'Bugun: ') . $row($cnt['today']) . "\n" .
        '🗓 ' . mb_t('7 дней: ', '7 kun: ') . $row($cnt['7']) . "\n" .
        '📆 ' . mb_t('30 дней: ', '30 kun: ') . $row($cnt['30']) . "\n" .
        '📦 ' . mb_t('Всего: ', 'Jami: ') . $row($cnt['all']) . "\n\n" .
        '<b>' . mb_t('По статусам', "Holat bo'yicha") . "</b>\n" . implode("\n", array_map(fn($s, $n) => mb_st($s) . ": $n", array_keys($st), $st)) . "\n" .
        ($tot ? mb_t('Обработано: ', 'Ishlov berilgan: ') . round(($tot - $st['new']) / $tot * 100) . '%' . "\n" : '') .
        ($resp ? '⏱ ' . mb_t('Среднее время первого ответа: ', "Birinchi javobgacha o'rtacha vaqt: ") . dur(array_sum($resp) / count($resp)) . "\n" : '') .
        ($workers ? '👷 ' . mb_t('Запрошено работников всего: ', "So'ralgan ishchilar jami: ") . $workers . "\n" : '') .
        ($sec ? "\n<b>" . mb_t('Топ направлений', "Eng ko'p so'ralgan yo'nalishlar") . "</b>\n" . implode("\n", array_map(fn($k, $v) => '• ' . mb_h($k) . " — $v", array_keys(array_slice($sec, 0, 5, true)), array_slice($sec, 0, 5, true))) . "\n" : '') .
        ($city ? "\n<b>" . mb_t('Города', 'Shaharlar') . "</b>\n" . implode("\n", array_map(fn($k, $v) => '• ' . mb_h($k) . " — $v", array_keys(array_slice($city, 0, 5, true)), array_slice($city, 0, 5, true))) . "\n" : '') .
        "\n<b>" . mb_t('Заявки за 7 дней', 'Oxirgi 7 kun (ariza + qo\'ng\'iroq)') . "</b>\n" . $chart;
    mb_send($txt, ['inline_keyboard' => [[['text' => '📤 Excel', 'callback_data' => 'export'], ['text' => '🏠 ' . mb_t('Меню', 'Menyu'), 'callback_data' => 'menu']]]]);
}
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
function help() {
    mb_send(mb_t(
        "❓ <b>Как пользоваться</b>\n\n• Новая заявка с сайта или письмо на info@ приходит сюда.\n• <b>Ответить клиенту по email:</b> нажмите «Ответить» на сообщение и напишите текст — письмо уйдёт от info@mosbhar.com.\n• Кнопки под заявкой меняют статус: 🟡 В работе, ✅ Закрыта, ❌ Отказ.\n• /menu — меню, /new — новые, /list — последние, /stats — статистика, /find текст — поиск, /export — Excel.",
        "❓ <b>Qanday ishlatiladi</b>\n\n• Saytdan yangi ariza yoki info@ ga xat kelsa, shu yerga tushadi.\n• <b>Mijozga email orqali javob:</b> xabarni bosib «Ответить / Reply» qiling va matn yozing — xat info@mosbhar.com nomidan ketadi.\n• Ariza tagidagi tugmalar holatni o'zgartiradi: 🟡 Ishda, ✅ Bajarildi, ❌ Rad etildi.\n• /menu — menyu, /new — yangilar, /list — oxirgilar, /stats — statistika, /find matn — qidirish, /export — Excel."),
        ['inline_keyboard' => [[['text' => '🏠 ' . mb_t('Меню', 'Menyu'), 'callback_data' => 'menu']]]]);
}

// ---------- tugmalar ----------
if ($cq = $u['callback_query'] ?? null) {
    $m = $cq['message'] ?? []; $data = $cq['data'] ?? '';
    if ((string)($m['chat']['id'] ?? '') !== $MB_CHATID) { tg('answerCallbackQuery', ['callback_query_id' => $cq['id']]); exit('{}'); }
    $note = '';
    if (preg_match('/^st:(\d+):(work|done|rej)$/', $data, $x)) {
        $it = mb_log_get($x[1]);
        if ($it) { $ns = $it['status'] === $x[2] ? 'new' : $x[2];   // qayta bosilsa — bekor
            mb_log_set($x[1], ['status' => $ns, 'by' => who($cq['from']), 'st_t' => time()] + (empty($it['ans_t']) && $ns !== 'new' ? ['ans_t' => time()] : []));
            tg('editMessageReplyMarkup', ['chat_id' => $MB_CHATID, 'message_id' => $m['message_id'], 'reply_markup' => mb_kb($x[1], $ns)]);
            $note = "#{$x[1]}: " . mb_st($ns); }
    } elseif (preg_match('/^ls:(new|work|all|mail)$/', $data, $x)) show_list($x[1]);
    elseif (preg_match('/^op:(\d+)$/', $data, $x)) open_item($x[1]);
    elseif ($data === 'stats') stats();
    elseif ($data === 'export') export_csv();
    elseif ($data === 'help') help();
    elseif ($data === 'menu') show_menu();
    elseif ($data === 'lang') { global $MB_HOME, $MB_LANG; $MB_LANG = $MB_LANG === 'uz' ? 'ru' : 'uz'; @file_put_contents("$MB_HOME/mosbhar-tg-lang.txt", $MB_LANG); $note = $MB_LANG === 'uz' ? "Til: o'zbekcha" : 'Язык: русский'; show_menu(); }
    tg('answerCallbackQuery', ['callback_query_id' => $cq['id'], 'text' => $note]);
    exit('{}');
}

// ---------- xabarlar ----------
$m = $u['message'] ?? null;
if (!$m) exit('{}');
if ((string)$m['chat']['id'] !== $MB_CHATID) {   // begona odam
    if (($m['chat']['type'] ?? '') === 'private') tg('sendMessage', ['chat_id' => $m['chat']['id'], 'text' => "MosBhar International — https://mosbhar.com\n+7 964 572-81-77 · info@mosbhar.com"]);
    exit('{}');
}
if (!empty($m['migrate_to_chat_id'])) { mb_save_chat($m['migrate_to_chat_id']); exit('{}'); }
$txt = trim($m['text'] ?? $m['caption'] ?? ''); $re = $m['reply_to_message'] ?? null;

if (!$re && $txt !== '' && $txt[0] === '/') {
    $cmd = strtolower(preg_replace('/@\w+$/', '', strtok($txt, ' '))); $arg = trim(substr($txt, strlen(strtok($txt, ' '))));
    if (in_array($cmd, ['/start', '/menu'])) show_menu();
    elseif ($cmd === '/new') show_list('new');
    elseif ($cmd === '/list') show_list('all');
    elseif ($cmd === '/stats') stats();
    elseif ($cmd === '/export') export_csv();
    elseif ($cmd === '/help') help();
    elseif ($cmd === '/find') {
        if ($arg === '') { mb_send(mb_t('Напишите: /find 900123 или /find СтройИнвест', 'Shunday yozing: /find 900123 yoki /find StroyInvest')); exit('{}'); }
        $q = mb_strtolower($arg); $qd = preg_replace('/\D/', '', $arg); $res = [];
        foreach (array_reverse(mb_log_all()) as $it) {
            $hay = mb_strtolower(implode(' ', [$it['co'] ?? '', $it['name'] ?? '', $it['email'] ?? '', $it['subj'] ?? '', $it['phone'] ?? '']));
            if (mb_strpos($hay, $q) !== false || ($qd && strlen($qd) >= 4 && strpos(preg_replace('/\D/', '', $it['phone'] ?? ''), $qd) !== false)) $res[] = $it;
            if (count($res) >= 10) break;
        }
        if (!$res) mb_send('🔍 ' . mb_t('Ничего не найдено', 'Hech narsa topilmadi') . ': ' . mb_h($arg));
        else mb_send('🔍 <b>' . mb_h($arg) . "</b>\n\n" . implode("\n\n", array_map('line', $res)), ['inline_keyboard' => array_chunk(array_map(fn($it) => ['text' => "#{$it['id']}", 'callback_data' => "op:{$it['id']}"], $res), 5)]);
    }
    exit('{}');
}

// javob -> email
if (!$re || $txt === '' || empty($re['from']['is_bot'])) exit('{}');
$rec = mb_map_get($re['message_id']);
if (!$rec) { mb_send(mb_t('⚠️ У этого сообщения нет email клиента — ответ не отправлен.', "⚠️ Bu xabarda mijoz emaili yo'q — javob yuborilmadi."), null, $m['message_id']); exit('{}'); }
$subj = $rec['subject'] ?? 'Заявка'; if (!preg_match('/^re:/i', $subj)) $subj = 'Re: ' . $subj;
$body = $txt . "\n\n--\nMosBhar International\n+7 964 572-81-77 · info@mosbhar.com · https://mosbhar.com\n";
$ok = mb_mail($rec['email'], $subj, $body);
$by = who($m['from']);
if ($ok && !empty($rec['id'])) { $it = mb_log_get($rec['id']);
    if ($it) { mb_log_set($rec['id'], ['replies' => ($it['replies'] ?? 0) + 1, 'by' => $by] + (empty($it['ans_t']) ? ['ans_t' => time()] : []) + ($it['status'] === 'new' ? ['status' => 'work'] : []));
        if ($it['status'] === 'new' && !empty($it['mid'])) tg('editMessageReplyMarkup', ['chat_id' => $MB_CHATID, 'message_id' => $it['mid'], 'reply_markup' => mb_kb($rec['id'], 'work')]); } }
mb_send($ok ? mb_t("✅ Отправлено на {$rec['email']}", "✅ {$rec['email']} manziliga yuborildi") . " ($by)" : mb_t("❌ Не удалось отправить на {$rec['email']}", "❌ {$rec['email']} manziliga yuborib bo'lmadi"), null, $m['message_id']);
exit('{}');
