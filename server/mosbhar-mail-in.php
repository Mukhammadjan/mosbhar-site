#!/usr/local/bin/php -q
<?php
// info@mosbhar.com ga kelgan xat (fayllari bilan) -> jurnal + Telegram.
// cPanel Forwarder: info@ -> |/home/mosbypvx/mosbhar-mail-in.php
require '/home/mosbypvx/public_html/tg-lib.php';
$raw = stream_get_contents(STDIN); if (!$raw || strlen($raw) > 60 * 1048576) exit(0);
$P = mb_parse_mime($raw); $H = $P['h'];
$from = mb_hdecode($H['from'] ?? ''); $subj = mb_hdecode($H['subject'] ?? '') ?: mb_t('(без темы)', '(mavzusiz)');
$email = (mb_addr_list(($H['reply-to'] ?? '') ?: $from))[0] ?? '';
if (!$email || preg_match('/@mosbhar\.com$|mailer-daemon|postmaster|no-?reply/i', $email)) exit(0);
if (preg_match('/^(auto-replied|auto-generated)/i', $H['auto-submitted'] ?? '')) exit(0);
$cc = implode(', ', array_diff(mb_addr_list(($H['to'] ?? '') . ',' . ($H['cc'] ?? '')), ['info@mosbhar.com']));
$text = $P['text'];
$text = preg_split('/\n(On .{5,200}wrote:|-----Original Message|-{2,} ?Исходное сообщение|.{0,120}(пишет|написал\(а\)):\s*$|>)/um', $text, 2)[0];   // eski iqtiboslarni kesish
$text = trim(preg_replace("/\n{3,}/", "\n\n", $text));
$files = [];
foreach (array_slice($P['files'], 0, 15) as [$n, $m, $d]) { if (strlen($d) < 200 && preg_match('#^image/#', $m)) continue; $f = mb_store_file($n, $d, $m); if ($f) $files[] = $f; }

$msg = mb_t("✉️ <b>Письмо на info@mosbhar.com</b>\n<b>От:</b> ", "✉️ <b>info@mosbhar.com ga xat</b>\n<b>Kimdan:</b> ") . mb_h($from) .
       ($cc ? mb_t("\n<b>Копия:</b> ", "\n<b>Nusxa:</b> ") . mb_h($cc) : '') . mb_t("\n<b>Тема:</b> ", "\n<b>Mavzu:</b> ") . mb_h($subj) . "\n\n" . mb_h(mb_substr($text, 0, 2500)) .
       ($files ? "\n" . implode('', array_map(fn($f) => "\n📎 " . mb_h($f['n']) . ' — ' . mb_fsize($f['s']), $files)) : '') .
       mb_t("\n\n↩️ <i>Ответьте на это сообщение — ответ уйдёт на $email</i>", "\n\n↩️ <i>Shu xabarga javob yozing — javob $email manziliga boradi</i>");
$entry = ['dir' => 'in', 't' => time(), 'by' => $from, 'text' => mb_substr($text, 0, 8000), 'subj' => $subj, 'files' => $files, 'cc' => $cc];
$prev = mb_find_by_email($email); $mids = []; $id = null;
if ($prev) {   // mavjud suhbatning davomi
    $id = $prev['id']; $ns = in_array($prev['status'], ['done', 'rej']) ? 'work' : $prev['status'];
    $th = $prev['thread'] ?? []; $th[] = $entry;
    mb_log_set($id, ['thread' => $th, 'unread' => 1, 'status' => $ns, 'last_t' => time()]);
    $mids = mb_send($msg . "\n\n<i>#$id</i>", mb_kb($id, $ns), mb_mids($prev));
} else {
    $id = mb_log_edit(function (&$l) use ($from, $email, $subj, $text, $entry, $msg) { $id = ++$l['n'];
        $l['items'][(string)$id] = ['id' => $id, 'type' => 'mail', 't' => time(), 'last_t' => time(), 'status' => 'new', 'subj' => $subj, 'name' => $from, 'email' => $email,
            'text' => mb_substr($text, 0, 300), 'unread' => 1, 'replies' => 0, 'thread' => [$entry], 'html' => $msg]; return $id; });
    $mids = mb_send($msg . "\n\n<i>#$id</i>", mb_kb($id, 'new'));
    if ($mids) mb_log_set($id, ['mids' => $mids, 'mid' => reset($mids)]);
}
if ($mids) { mb_map_many($mids, ['email' => $email, 'subject' => $subj, 'id' => $id]);
    foreach (array_slice($files, 0, 10) as $f) tg_file(mb_file_path($f['k']), $f['n'], $f['m'], '', $mids); }
exit(0);
