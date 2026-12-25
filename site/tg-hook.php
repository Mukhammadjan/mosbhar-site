<?php
// Telegram webhook: guruhdagi "Ответить" -> mijozga email (info@mosbhar.com nomidan)
require __DIR__ . '/tg-lib.php';
header('Content-Type: application/json');
if (!$MB_TOKEN || !hash_equals(mb_secret(), $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '')) { http_response_code(403); exit('{}'); }
$u = json_decode(file_get_contents('php://input'), true) ?: [];
if (isset($u['my_chat_member']['chat']) && in_array($u['my_chat_member']['chat']['type'], ['group', 'supergroup']) && !$MB_CHATID)
    mb_save_chat($u['my_chat_member']['chat']['id']);
$m = $u['message'] ?? null;
if (!$m || (string)$m['chat']['id'] !== $MB_CHATID) exit('{}');
// guruh supergroup'ga aylansa — yangi ID
if (!empty($m['migrate_to_chat_id'])) { mb_save_chat($m['migrate_to_chat_id']); exit('{}'); }
$re = $m['reply_to_message'] ?? null; $txt = trim($m['text'] ?? $m['caption'] ?? '');
if (!$re || $txt === '' || empty($re['from']['is_bot'])) exit('{}');
$rec = mb_map_get($re['message_id']);
if (!$rec) { tg('sendMessage', ['chat_id' => $MB_CHATID, 'reply_to_message_id' => $m['message_id'], 'text' => mb_t('⚠️ У этого сообщения нет email клиента — ответ не отправлен.', "⚠️ Bu xabarda mijoz emaili yo'q — javob yuborilmadi.")]); exit('{}'); }
$subj = $rec['subject'] ?? 'Заявка'; if (!preg_match('/^re:/i', $subj)) $subj = 'Re: ' . $subj;
$body = $txt . "\n\n--\nMosBhar International\n+7 964 572-81-77 · info@mosbhar.com · https://mosbhar.com\n";
$ok = mb_mail($rec['email'], $subj, $body);
$who = trim(($m['from']['first_name'] ?? '') . ' ' . ($m['from']['last_name'] ?? ''));
tg('sendMessage', ['chat_id' => $MB_CHATID, 'reply_to_message_id' => $m['message_id'],
   'text' => $ok ? mb_t("✅ Отправлено на {$rec['email']}", "✅ {$rec['email']} manziliga yuborildi") . ($who ? " ($who)" : '') : mb_t("❌ Не удалось отправить на {$rec['email']}", "❌ {$rec['email']} manziliga yuborib bo'lmadi")]);
exit('{}');
