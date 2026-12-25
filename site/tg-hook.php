<?php
// Telegram webhook: javob -> email, holat tugmalari, menyu, statistika, qidiruv, Excel
require __DIR__ . '/tg-lib.php';
header('Content-Type: application/json');
if (!$MB_TOKEN || !hash_equals(mb_secret(), $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '')) { http_response_code(403); exit('{}'); }
$u = json_decode(file_get_contents('php://input'), true) ?: [];
if (isset($u['my_chat_member']['chat']) && in_array($u['my_chat_member']['chat']['type'], ['group', 'supergroup']) && !$MB_CHATID)
    mb_save_chat($u['my_chat_member']['chat']['id']);

$MB_CTX = (string)($u['callback_query']['message']['chat']['id'] ?? ($u['message']['chat']['id'] ?? ''));
function team_list() {   // /team — faqat egasi uchun
    $t = mb_team(); $rows = []; $kb = [];
    foreach ($t as $id => $p) { $rows[] = '👤 <b>' . mb_h($p['name'] ?? $id) . '</b>' . (!empty($p['u']) ? ' @' . mb_h($p['u']) : '') . " · <code>$id</code>"; $kb[] = [['text' => '❌ ' . mb_t('Убрать ', "Olib tashlash: ") . ($p['name'] ?? $id), 'callback_data' => "del:$id"]]; }
    mb_say('👥 <b>' . mb_t('Команда', 'Jamoa') . "</b>\n\n" . ($rows ? implode("\n", $rows) : mb_t('Пока только вы.', 'Hozircha faqat siz.')) .
        "\n\n<i>" . mb_t('Чтобы добавить сотрудника, пусть он откроет бота и нажмёт Start — вам придёт кнопка «Добавить».', "Xodim qo'shish uchun u botni ochib Start bossin — sizga «Qo'shish» tugmasi keladi.") . '</i>', $kb ? ['inline_keyboard' => $kb] : null);
}
function who($f) { return trim(($f['first_name'] ?? '') . ' ' . ($f['last_name'] ?? '')) ?: ('@' . ($f['username'] ?? '?')); }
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
        [['text' => '🌐 ' . mb_t('Язык: RU → UZ', "Til: UZ → RU"), 'callback_data' => 'lang'], ['text' => '❓ ' . mb_t('Помощь', 'Yordam'), 'callback_data' => 'help']],
        [['text' => '📱 ' . mb_t('Открыть приложение', 'Ilovani ochish'), 'web_app' => ['url' => 'https://mosbhar.com/app/']]]]];
}
function show_menu() {
    $all = mb_log_all(); $c = ['new' => 0, 'work' => 0]; $today = 0; $t0 = strtotime('today');
    foreach ($all as $it) { if (isset($c[$it['status']])) $c[$it['status']]++; if ($it['t'] >= $t0) $today++; }
    mb_say('🏠 <b>MosBhar — ' . mb_t('панель заявок', 'arizalar paneli') . "</b>\n\n" .
        mb_t("🆕 Новых: <b>{$c['new']}</b>\n🟡 В работе: <b>{$c['work']}</b>\n📅 Сегодня: <b>$today</b>\n📦 Всего: <b>" . count($all) . '</b>',
             "🆕 Yangi: <b>{$c['new']}</b>\n🟡 Ishda: <b>{$c['work']}</b>\n📅 Bugun: <b>$today</b>\n📦 Jami: <b>" . count($all) . '</b>'), menu_kb());
}
function show_list($kind) {
    $all = array_reverse(mb_log_all());
    $f = array_values(array_filter($all, fn($it) => $kind === 'all' || ($kind === 'mail' ? $it['type'] === 'mail' : $it['status'] === $kind)));
    $title = ['new' => mb_t('Новые', 'Yangi arizalar'), 'work' => mb_t('В работе', 'Ishdagilar'), 'all' => mb_t('Последние', 'Oxirgilari'), 'mail' => mb_t('Письма', 'Xatlar')][$kind] ?? '';
    if (!$f) { mb_say("📭 <b>$title</b>\n\n" . mb_t('Пока пусто.', "Hozircha bo'sh."), ['inline_keyboard' => [[['text' => '🏠 ' . mb_t('Меню', 'Menyu'), 'callback_data' => 'menu']]]]); return; }
    $f = array_slice($f, 0, 15); $rows = []; $btn = [];
    foreach ($f as $it) { $rows[] = line($it); $btn[] = ['text' => "#{$it['id']}", 'callback_data' => "op:{$it['id']}"]; }
    $kb = array_chunk($btn, 5); $kb[] = [['text' => '🏠 ' . mb_t('Меню', 'Menyu'), 'callback_data' => 'menu']];
    mb_say("📋 <b>$title</b> (" . count($f) . ")\n\n" . implode("\n\n", $rows) . "\n\n" . mb_t('👇 Нажмите номер, чтобы открыть', '👇 Ochish uchun raqamni bosing'), ['inline_keyboard' => $kb]);
}
function open_item($id) {
    $it = mb_log_get($id); if (!$it) { mb_say('⚠️ #' . (int)$id . mb_t(' не найдено', ' topilmadi')); return; }
    $extra = "\n\n" . mb_t('Статус: ', 'Holat: ') . mb_st($it['status']) . (!empty($it['by']) ? ' (' . mb_h($it['by']) . ')' : '') .
             ($it['replies'] ? mb_t("\nОтветов по email: ", "\nEmail javoblar: ") . $it['replies'] : '');
    global $MB_CTX;
    $mid = mb_say(str_replace(['&apos;', '&quot;'], ["'", '"'], $it['html'] ?? '') . $extra . "\n\n<i>#$id</i>", mb_kb($id, $it['status']));
    if ($mid && !empty($it['email'])) mb_map_put($MB_CTX, $mid, ['email' => $it['email'], 'subject' => $it['subj'], 'id' => $id]);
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
    mb_say($txt, ['inline_keyboard' => [[['text' => '📤 Excel', 'callback_data' => 'export'], ['text' => '🏠 ' . mb_t('Меню', 'Menyu'), 'callback_data' => 'menu']]]]);
}
function help() {
    mb_say(mb_t(
        "❓ <b>Как пользоваться</b>\n\n• Новая заявка с сайта или письмо на info@ приходит сюда.\n• <b>Ответить клиенту по email:</b> нажмите «Ответить» на сообщение и напишите текст — письмо уйдёт от info@mosbhar.com. Можно прикрепить фото или файл.\n• Кнопки под заявкой меняют статус: 🟡 В работе, ✅ Закрыта, ❌ Отказ.\n• /menu — меню, /new — новые, /list — последние, /stats — статистика, /find текст — поиск, /export — Excel.",
        "❓ <b>Qanday ishlatiladi</b>\n\n• Saytdan yangi ariza yoki info@ ga xat kelsa, shu yerga tushadi.\n• <b>Mijozga email orqali javob:</b> xabarni bosib «Ответить / Reply» qiling va matn yozing — xat info@mosbhar.com nomidan ketadi. Rasm yoki fayl ham biriktirsa bo'ladi.\n• Ariza tagidagi tugmalar holatni o'zgartiradi: 🟡 Ishda, ✅ Bajarildi, ❌ Rad etildi.\n• /menu — menyu, /new — yangilar, /list — oxirgilar, /stats — statistika, /find matn — qidirish, /export — Excel."),
        ['inline_keyboard' => [[['text' => '🏠 ' . mb_t('Меню', 'Menyu'), 'callback_data' => 'menu']]]]);
}

// ---------- tugmalar ----------
if ($cq = $u['callback_query'] ?? null) {
    $m = $cq['message'] ?? []; $data = $cq['data'] ?? '';
    if (!mb_is_admin($m['chat']['id'] ?? '')) { tg('answerCallbackQuery', ['callback_query_id' => $cq['id']]); exit('{}'); }
    $note = '';
    if (preg_match('/^st:(\d+):(work|done|rej)$/', $data, $x)) {
        $it = mb_log_get($x[1]);
        if ($it) { $ns = $it['status'] === $x[2] ? 'new' : $x[2];   // qayta bosilsa — bekor
            mb_log_set($x[1], ['status' => $ns, 'by' => who($cq['from']), 'st_t' => time()] + (empty($it['ans_t']) && $ns !== 'new' ? ['ans_t' => time()] : []));
            mb_kb_update($x[1], $ns);
            $note = "#{$x[1]}: " . mb_st($ns); }
    } elseif (preg_match('/^ls:(new|work|all|mail)$/', $data, $x)) show_list($x[1]);
    elseif (preg_match('/^op:(\d+)$/', $data, $x)) open_item($x[1]);
    elseif (preg_match('/^add:(\d+)$/', $data, $x) && mb_is_owner($MB_CTX)) {
        $pend = @json_decode(@file_get_contents("$MB_HOME/mosbhar-tg-pending.json"), true) ?: []; $p = $pend[$x[1]] ?? ['name' => $x[1]];
        $t = mb_team(); $t[$x[1]] = ['name' => $p['name'], 'u' => $p['u'] ?? '', 'added' => time()]; mb_team_save($t);
        tg('editMessageText', ['chat_id' => $MB_CTX, 'message_id' => $m['message_id'], 'parse_mode' => 'HTML', 'text' => '✅ <b>' . mb_h($p['name']) . '</b> ' . mb_t('добавлен в команду. Теперь ему приходят все заявки и письма.', "jamoaga qo'shildi. Endi unga ham barcha arizalar va xatlar keladi.")]);
        mb_setup_member($x[1]); mb_send(mb_welcome($p['name']), ['inline_keyboard' => [[['text' => '📱 ' . mb_t('Открыть панель', 'Panelni ochish'), 'web_app' => ['url' => 'https://mosbhar.com/app/']]]]], null, $x[1]);
        $note = '✅';
    } elseif (preg_match('/^del:(\d+)$/', $data, $x) && mb_is_owner($MB_CTX)) {
        $t = mb_team(); $nm = $t[$x[1]]['name'] ?? $x[1]; unset($t[$x[1]]); mb_team_save($t);
        tg('setChatMenuButton', ['chat_id' => (int)$x[1], 'menu_button' => ['type' => 'default']]);
        $note = mb_t('Удалён: ', 'Olib tashlandi: ') . $nm; team_list();
    } elseif ($data === 'stats') stats();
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
if (!mb_is_admin($m['chat']['id'])) {   // jamoada yo'q odam
    if (($m['chat']['type'] ?? '') === 'private') {
        $f = $m['from']; $nm = who($f); $uid = (string)$f['id'];
        tg('sendMessage', ['chat_id' => $uid, 'parse_mode' => 'HTML', 'text' => "<b>MosBhar International</b>\n" . mb_t('Рабочий бот компании. Доступ выдаёт администратор — запрос отправлен.', "Kompaniyaning ish boti. Kirishni administrator beradi — so'rov yuborildi.") . "\n\n🌐 https://mosbhar.com\n📞 +7 964 572-81-77\n✉️ info@mosbhar.com"]);
        if (strpos($m['text'] ?? '', '/start') === 0) {   // egasiga xabar: qo'shishmi?
            $pf = "$MB_HOME/mosbhar-tg-pending.json"; $pend = @json_decode(@file_get_contents($pf), true) ?: []; $pend[$uid] = ['name' => $nm, 'u' => $f['username'] ?? '', 't' => time()]; @file_put_contents($pf, json_encode($pend, JSON_UNESCAPED_UNICODE));
            mb_send('🔔 <b>' . mb_t('Новый человек открыл бота', 'Botni yangi odam ochdi') . "</b>\n👤 " . mb_h($nm) . (!empty($f['username']) ? ' @' . mb_h($f['username']) : '') . "\n🆔 <code>$uid</code>\n\n" . mb_t('Добавить в команду? Он будет получать все заявки и письма.', "Jamoaga qo'shasizmi? Unga ham barcha arizalar va xatlar keladi."),
                ['inline_keyboard' => [[['text' => '➕ ' . mb_t('Добавить', "Qo'shish"), 'callback_data' => "add:$uid"]]]], null, $MB_CHATID);
        }
    }
    exit('{}');
}
if (!empty($m['migrate_to_chat_id'])) { mb_save_chat($m['migrate_to_chat_id']); exit('{}'); }
$txt = trim($m['text'] ?? $m['caption'] ?? ''); $re = $m['reply_to_message'] ?? null;
$tgfiles = [];   // javobga biriktirilgan rasm/fayl
if (!empty($m['photo'])) { $ph = end($m['photo']); $tgfiles[] = [$ph['file_id'], 'photo_' . date('Ymd_His') . '.jpg', 'image/jpeg']; }
foreach (['document', 'video', 'audio', 'voice', 'animation'] as $k) if (!empty($m[$k])) $tgfiles[] = [$m[$k]['file_id'], $m[$k]['file_name'] ?? ($k . '_' . date('Ymd_His') . ($k === 'voice' ? '.ogg' : '')), $m[$k]['mime_type'] ?? ''];

if (!$re && $txt !== '' && $txt[0] === '/') {
    $cmd = strtolower(preg_replace('/@\w+$/', '', strtok($txt, ' '))); $arg = trim(substr($txt, strlen(strtok($txt, ' '))));
    if ($cmd === '/start') {
        $t = mb_team(); $nm = $t[$MB_CTX]['name'] ?? who($m['from']);
        mb_setup_member($MB_CTX);
        mb_say(mb_welcome($nm), ['inline_keyboard' => [[['text' => '📱 ' . mb_t('Открыть панель', 'Panelni ochish'), 'web_app' => ['url' => 'https://mosbhar.com/app/']]]]]);
        show_menu();
        if (!mb_is_owner($MB_CTX) && empty($t[$MB_CTX]['seen'])) { $t[$MB_CTX]['seen'] = time(); mb_team_save($t);
            mb_send('✅ <b>' . mb_h($nm) . '</b> ' . mb_t('открыл бота и подключён.', 'botni ochdi va ulandi.'), null, null, $MB_CHATID); }
    }
    elseif ($cmd === '/menu') show_menu();
    elseif ($cmd === '/team' && mb_is_owner($MB_CTX)) team_list();
    elseif ($cmd === '/new') show_list('new');
    elseif ($cmd === '/list') show_list('all');
    elseif ($cmd === '/stats') stats();
    elseif ($cmd === '/export') export_csv();
    elseif ($cmd === '/help') help();
    elseif ($cmd === '/find') {
        if ($arg === '') { mb_say(mb_t('Напишите: /find 900123 или /find СтройИнвест', 'Shunday yozing: /find 900123 yoki /find StroyInvest')); exit('{}'); }
        $q = mb_strtolower($arg); $qd = preg_replace('/\D/', '', $arg); $res = [];
        foreach (array_reverse(mb_log_all()) as $it) {
            $hay = mb_strtolower(implode(' ', [$it['co'] ?? '', $it['name'] ?? '', $it['email'] ?? '', $it['subj'] ?? '', $it['phone'] ?? '']));
            if (mb_strpos($hay, $q) !== false || ($qd && strlen($qd) >= 4 && strpos(preg_replace('/\D/', '', $it['phone'] ?? ''), $qd) !== false)) $res[] = $it;
            if (count($res) >= 10) break;
        }
        if (!$res) mb_say('🔍 ' . mb_t('Ничего не найдено', 'Hech narsa topilmadi') . ': ' . mb_h($arg));
        else mb_say('🔍 <b>' . mb_h($arg) . "</b>\n\n" . implode("\n\n", array_map('line', $res)), ['inline_keyboard' => array_chunk(array_map(fn($it) => ['text' => "#{$it['id']}", 'callback_data' => "op:{$it['id']}"], $res), 5)]);
    }
    exit('{}');
}

// javob -> email
if (!$re || ($txt === '' && !$tgfiles) || empty($re['from']['is_bot'])) exit('{}');
$rec = mb_map_get($MB_CTX, $re['message_id']);
if (!$rec) { mb_say(mb_t('⚠️ У этого сообщения нет email клиента — ответ не отправлен.', "⚠️ Bu xabarda mijoz emaili yo'q — javob yuborilmadi."), null, $m['message_id']); exit('{}'); }
$files = []; foreach ($tgfiles as [$fid, $fn, $fm]) { $f = tg_download($fid, $fn, $fm); if ($f) $files[] = $f; }
if ($tgfiles && count($files) < count($tgfiles)) mb_say(mb_t('⚠️ Файл больше 20 МБ — Telegram не даёт его скачать. Отправьте через приложение.', "⚠️ Fayl 20 MB dan katta — Telegram uni yuklab berolmaydi. Ilova orqali yuboring."), null, $m['message_id']);
mb_reply($rec['id'] ?? null, $rec['email'], $rec['subject'] ?? 'Заявка', $txt, who($m['from']), $m['message_id'], $files);
exit('{}');
