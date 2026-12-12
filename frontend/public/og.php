<?php
// Link previews for shared Dhyana Mitra answers. WhatsApp, Facebook, Telegram… don't run the app, so .htaccess sends
// only their crawlers here for /mitra/s/{token} and /mitra/a/{code}; this asks the backend for that answer's preview
// page (question as title, Guruji's words as description, a picture of his clip). People never see this file.
$kind = ($_GET['k'] ?? '') === 'a' ? 'a' : 's';
$id = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['id'] ?? ''));
$host = 'goldenagewisdom.org';
// This file sits in /app/ (the live site, served at the domain root) or /staging/preview/ (staging).
$dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$public = $dir === '/app' ? '' : $dir;
$url = "https://{$host}{$public}/mitra/{$kind}/{$id}";
// WhatsApp shows the description line; Instagram, Facebook… show only the title, so they get the invitation there.
$app = stripos((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'whatsapp') !== false ? 'wa' : 'other';
$api = "https://{$host}/staging/backend/api/v1/mitra/og/{$kind}/{$id}?app={$app}&url=".rawurlencode($url);

$html = false;
if ($id !== '' && function_exists('curl_init')) {
    $ch = curl_init($api);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_HTTPHEADER => ['Accept: text/html']]);
    $html = curl_exec($ch);
    $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
    curl_close($ch);
    if (! $ok) {
        $html = false;
    }
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=600');
header('Vary: User-Agent');
if ($html) {
    echo $html;
} else {
    readfile(__DIR__.'/index.html'); // the site's own preview (Golden Age Wisdom · Ask Dhyana Mitra)
}
