<?php
// MosBhar: saytdagi arizalar -> Telegram guruh (zaxira: email, faqat Telegram ishlamasa)
require __DIR__ . '/tg-lib.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
function out($ok, $code = 200, $x = []) { http_response_code($code); echo json_encode(['success' => $ok] + $x); exit; }

// Ulanishni tekshirish va webhook o'rnatish: /send.php?check=1
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['check'])) {
    if (!$MB_TOKEN) out(false, 200, ['step' => 'token_missing']);
    $me = tg('getMe', []); if (empty($me['ok'])) out(false, 200, ['step' => 'token_invalid']);
    if (!$MB_CHATID) {   // guruhni topish (webhook o'rnatilmasidan oldin)
        tg('deleteWebhook', []);
        foreach ((tg('getUpdates', ['limit' => 100])['result'] ?? []) as $u) {
            $m = $u['message'] ?? $u['my_chat_member'] ?? null;
            if (isset($m['chat']['id']) && in_array($m['chat']['type'], ['group', 'supergroup'])) mb_save_chat($m['chat']['id']);
        }
    }
    if (!$MB_CHATID) out(false, 200, ['step' => 'group_not_found', 'bot' => $me['result']['username']]);
    $wh = tg('setWebhook', ['url' => 'https://mosbhar.com/tg-hook.php', 'secret_token' => mb_secret(), 'allowed_updates' => ['message', 'callback_query', 'my_chat_member']]);
    if ($MB_CHATID[0] !== '-') tg('setChatMenuButton', ['chat_id' => (int)$MB_CHATID, 'menu_button' => ['type' => 'web_app', 'text' => mb_t('Панель', 'Panel'), 'web_app' => ['url' => 'https://mosbhar.com/app/']]]);
    tg('setMyCommands', ['commands' => [
        ['command' => 'menu', 'description' => mb_t('Главное меню', 'Asosiy menyu')],
        ['command' => 'new', 'description' => mb_t('Новые заявки', 'Yangi arizalar')],
        ['command' => 'list', 'description' => mb_t('Последние заявки и письма', 'Oxirgi arizalar va xatlar')],
        ['command' => 'stats', 'description' => mb_t('Статистика', 'Statistika')],
        ['command' => 'find', 'description' => mb_t('Поиск: /find телефон или компания', 'Qidirish: /find telefon yoki kompaniya')],
        ['command' => 'export', 'description' => mb_t('Выгрузка в Excel', 'Excel fayl (hammasi)')],
        ['command' => 'help', 'description' => mb_t('Помощь', 'Yordam')]]]);
    $ok = (bool)mb_send(mb_t("✅ <b>Сайт mosbhar.com подключён.</b>\nЗаявки с сайта и письма на info@mosbhar.com будут приходить сюда.\nЧтобы ответить клиенту по email — нажмите «Ответить» на его сообщение и напишите текст.", "✅ <b>mosbhar.com sayti ulandi.</b>\nSaytdagi arizalar va info@mosbhar.com ga kelgan xatlar shu yerga tushadi.\nMijozga email orqali javob berish uchun uning xabariga «Ответить / Reply» qilib yozing."));
    out($ok, 200, ['step' => $ok ? 'ok' : 'send_failed', 'webhook' => !empty($wh['ok']), 'bot' => $me['result']['username']]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, 405);
$raw = file_get_contents('php://input');
if (!$raw || strlen($raw) > 20000) out(false, 400);
$d = json_decode($raw, true); if (!is_array($d)) out(false, 400);
if (!empty($d['_hp'])) out(true);
$ip = preg_replace('/[^0-9a-f:.]/i', '', $_SERVER['REMOTE_ADDR'] ?? 'x');
$rl = sys_get_temp_dir() . '/mb_rl_' . md5($ip); $now = time();
$hits = array_filter(@json_decode(@file_get_contents($rl), true) ?: [], fn($t) => $t > $now - 3600);
if (count($hits) >= 10) out(false, 429);
$hits[] = $now; @file_put_contents($rl, json_encode(array_values($hits)));

$subject = mb_substr(trim(preg_replace('/\s+/', ' ', (string)($d['_subject'] ?? 'Заявка с сайта MosBhar'))), 0, 150);
$lines = []; $plain = []; $email = ''; $fields = [];
foreach ($d as $k => $v) {
    if ($k === '' || $k[0] === '_' || is_array($v)) continue;
    $k = mb_substr((string)$k, 0, 60); $v = trim(mb_substr((string)$v, 0, 1500)); if ($v === '') continue;
    if (!$email && filter_var($v, FILTER_VALIDATE_EMAIL)) $email = $v;
    $lines[] = '<b>' . mb_h(mb_uz($k)) . ':</b> ' . mb_h(mb_uz($v)); $plain[] = "$k: $v"; $fields[] = [$k, $v];
}
if (!$lines) out(false, 400);
$text = '📩 <b>' . mb_h(mb_uz($subject)) . "</b>\n\n" . implode("\n", $lines) . "\n\n🕒 " . date('d.m.Y H:i') . ' · mosbhar.com' .
        ($email ? mb_t("\n↩️ <i>Ответьте на это сообщение — ответ уйдёт клиенту на $email</i>", "\n↩️ <i>Shu xabarga javob yozing — javob mijozga $email manziliga boradi</i>") : mb_t("\n📞 <i>Email не указан — свяжитесь по телефону</i>", "\n📞 <i>Email ko'rsatilmagan — telefon orqali bog'laning</i>"));
$g = function (...$keys) use ($d) { foreach ($keys as $k) if (!empty($d[$k]) && is_string($d[$k])) return trim(mb_substr($d[$k], 0, 200)); return ''; };
$type = preg_match('/обратный звонок/u', $subject) ? 'call' : 'lead';
$item = ['type' => $type, 'subj' => $subject, 'co' => $g('Компания'), 'name' => $g('Контактное лицо'), 'phone' => $g('Телефон'), 'email' => $email,
         'sector' => $g('Направление'), 'prof' => $g('Профессия'), 'city' => $g('Город', 'Город объекта'), 'qty' => $g('Количество работников', 'Количество', 'Сколько работников нужно'), 'fields' => $fields];
$sent = mb_post($text, $email ? ['email' => $email, 'subject' => $subject] : null, $item);
if (!$sent) $sent = mb_mail($MB_FROM, $subject, implode("\n", $plain), $email ?: null);
out($sent, $sent ? 200 : 500);
