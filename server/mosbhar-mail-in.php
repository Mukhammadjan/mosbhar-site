#!/usr/local/bin/php -q
<?php
// info@mosbhar.com ga kelgan xat -> Telegram guruh. cPanel Forwarder: info@ -> |/home/mosbypvx/mosbhar-mail-in.php
require '/home/mosbypvx/public_html/tg-lib.php';
$raw = stream_get_contents(STDIN); if (!$raw) exit(0);
[$head, $body] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2), 2, '');
$head = preg_replace("/\r?\n[ \t]+/", ' ', $head);
$hd = function ($n) use ($head) { return preg_match('/^' . $n . ':\s*(.*)$/mi', $head, $x) ? trim(iconv_mime_decode($x[1], 2, 'UTF-8')) : ''; };
$from = $hd('From'); $subj = $hd('Subject') ?: mb_t('(без темы)', '(mavzusiz)');
preg_match('/[\w.+\-]+@[\w\-]+\.[\w.\-]+/', $hd('Reply-To') ?: $from, $em); $email = strtolower($em[0] ?? '');
if (!$email || preg_match('/mosbhar\.com$|mailer-daemon|no-?reply/i', $email)) exit(0);   // o'zimizniki va avtomatik xatlar
function part_text($ct, $te, $b) {
    if (stripos($te, 'base64') !== false) $b = base64_decode($b); elseif (stripos($te, 'quoted') !== false) $b = quoted_printable_decode($b);
    $cs = preg_match('/charset="?([\w\-]+)/i', $ct, $c) ? $c[1] : 'UTF-8';
    if (strcasecmp($cs, 'UTF-8')) $b = @iconv($cs, 'UTF-8//IGNORE', $b) ?: $b;
    if (stripos($ct, 'html') !== false) $b = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/div)[^>]*>/i', "\n", $b)), ENT_QUOTES, 'UTF-8');
    return $b;
}
function find_text($ct, $te, $b) {
    if (preg_match('/multipart\/[^;]+;.*boundary="?([^";]+)"?/is', $ct, $x)) {
        $best = '';
        foreach (explode('--' . $x[1], $b) as $p) {
            [$ph, $pb] = array_pad(preg_split("/\r?\n\r?\n/", ltrim($p), 2), 2, '');
            $ph = preg_replace("/\r?\n[ \t]+/", ' ', $ph);
            $pct = preg_match('/^Content-Type:\s*(.*)$/mi', $ph, $y) ? $y[1] : ''; $pte = preg_match('/^Content-Transfer-Encoding:\s*(.*)$/mi', $ph, $z) ? $z[1] : '';
            if (!$pct || preg_match('/^Content-Disposition:\s*attachment/mi', $ph)) continue;
            $t = find_text($pct, $pte, $pb);
            if ($t !== '' && (stripos($pct, 'text/plain') !== false || $best === '')) { $best = $t; if (stripos($pct, 'text/plain') !== false) break; }
        }
        return $best;
    }
    return stripos($ct, 'text/') !== false || $ct === '' ? part_text($ct, $te, $b) : '';
}
$text = find_text($hd('Content-Type'), $hd('Content-Transfer-Encoding'), $body);
$text = preg_split('/\r?\n(On .+wrote:|-----Original Message|.{0,80}пишет:|>)/u', $text, 2)[0];   // eski iqtibosni kesish
$text = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $text)));
if (mb_strlen($text) > 3000) $text = mb_substr($text, 0, 3000) . '…';
$att = preg_match('/Content-Disposition:\s*attachment/i', $raw) ? mb_t("\n📎 <i>Во вложении есть файлы — откройте письмо в Webmail</i>", "\n📎 <i>Xatda ilova fayllar bor — Webmail'da oching</i>") : '';
$msg = mb_t("✉️ <b>Письмо на info@mosbhar.com</b>\n<b>От:</b> ", "✉️ <b>info@mosbhar.com ga xat</b>\n<b>Kimdan:</b> ") . mb_h($from) . mb_t("\n<b>Тема:</b> ", "\n<b>Mavzu:</b> ") . mb_h($subj) . "\n\n" . mb_h($text) . $att .
        mb_t("\n\n↩️ <i>Ответьте на это сообщение — ответ уйдёт на $email</i>", "\n\n↩️ <i>Shu xabarga javob yozing — javob $email manziliga boradi</i>");
$prev = mb_find_by_email($email);
if ($prev) {   // mavjud suhbatning davomi
    $ns = in_array($prev['status'], ['done', 'rej']) ? 'work' : $prev['status'];
    $th = $prev['thread'] ?? []; $th[] = ['dir' => 'in', 't' => time(), 'by' => $from, 'text' => mb_substr($text, 0, 4000), 'subj' => $subj];
    mb_log_set($prev['id'], ['thread' => $th, 'unread' => 1, 'status' => $ns, 'last_t' => time()]);
    $mid = mb_send("#{$prev['id']} · " . $msg, mb_kb($prev['id'], $ns), $prev['mid'] ?? null);
    if ($mid) mb_map_put($mid, ['email' => $email, 'subject' => $subj, 'id' => $prev['id']]);
} else mb_post($msg, ['email' => $email, 'subject' => $subj],
        ['type' => 'mail', 'subj' => $subj, 'name' => $from, 'email' => $email, 'text' => mb_substr($text, 0, 300), 'unread' => 1,
         'thread' => [['dir' => 'in', 't' => time(), 'by' => $from, 'text' => mb_substr($text, 0, 4000), 'subj' => $subj]]]);
exit(0);
