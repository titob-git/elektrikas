<?php
// Savas lankomumo skaitiklis be slapukų ir be IP adresų.
// Saugo tik dienos sumas: data -> įvykis -> šaltinis -> įrenginys -> kiekis.
// Failas laikomas už public_html ribų.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('no'); }
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && $origin !== 'https://elektrikopagalba.lt') { http_response_code(403); exit('no'); }
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|monitor|curl|wget|python|scan/i', $ua)) { exit('skip'); }

$EVENTS  = ['view', 'call', 'viber', 'whatsapp', 'email', 'promo'];
$SOURCES = ['google', 'google_ads', 'bing', 'apple', 'alio', 'skelbiu', 'paslaugos', 'facebook', 'kita', 'tiesiogiai'];
$e = (string)($_POST['e'] ?? '');
$s = (string)($_POST['s'] ?? '');
if (!in_array($e, $EVENTS, true)) { http_response_code(400); exit('bad'); }
if (!in_array($s, $SOURCES, true)) $s = 'kita';
$d = (($_POST['d'] ?? '') === 'm') ? 'm' : 'd'; // m – telefonas, d – kompiuteris

date_default_timezone_set('Europe/Vilnius');
$dir = dirname(__DIR__, 2) . '/analitika-duomenys';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) { http_response_code(500); exit('err'); }
$file = $dir . '/hits.json';

$fp = fopen($file, 'c+');
if (!$fp) { http_response_code(500); exit('err'); }
flock($fp, LOCK_EX);
$raw = stream_get_contents($fp);
$data = $raw ? json_decode($raw, true) : [];
if (!is_array($data)) $data = [];
$day = date('Y-m-d');
$total = 0;
foreach (($data[$day] ?? []) as $ev) foreach ($ev as $src) foreach ($src as $n) $total += $n;
if ($total < 20000) {
  $data[$day][$e][$s][$d] = ($data[$day][$e][$s][$d] ?? 0) + 1;
  ftruncate($fp, 0);
  rewind($fp);
  fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE));
  fflush($fp);
}
flock($fp, LOCK_UN);
fclose($fp);
echo 'ok';
