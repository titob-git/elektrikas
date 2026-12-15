<?php
// Artūro naujų klientų žymėjimas: tik laikas ir iš kur atėjo klientas. Jokių asmens duomenų.
// a=add&s=<šaltinis> – prideda; a=undo&id=<id> – atšaukia (per 15 min.).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && $origin !== 'https://elektrikopagalba.lt') { http_response_code(403); exit('{"ok":false}'); }

$SOURCES = ['google', 'google_maps', 'google_ads', 'bing', 'apple', 'alio', 'skelbiu', 'paslaugos', 'facebook', 'svetaine', 'rekomendacija', 'nezinoma'];
$a = (string)($_POST['a'] ?? '');

date_default_timezone_set('Europe/Vilnius');
$dir = dirname(__DIR__, 2) . '/analitika-duomenys';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) { http_response_code(500); exit('{"ok":false}'); }
$file = $dir . '/klientai.json';

$fp = fopen($file, 'c+');
if (!$fp) { http_response_code(500); exit('{"ok":false}'); }
flock($fp, LOCK_EX);
$raw = stream_get_contents($fp);
$list = $raw ? json_decode($raw, true) : [];
if (!is_array($list)) $list = [];
$out = ['ok' => false];
$now = time();

if ($a === 'add') {
  $s = (string)($_POST['s'] ?? '');
  if (in_array($s, $SOURCES, true)) {
    $today = date('Y-m-d', $now);
    $n = 0;
    foreach ($list as $r) if (date('Y-m-d', $r['t']) === $today) $n++;
    if ($n < 40) {
      $id = bin2hex(random_bytes(6));
      $list[] = ['id' => $id, 't' => $now, 's' => $s];
      $out = ['ok' => true, 'id' => $id];
    } else $out = ['ok' => false, 'err' => 'limit'];
  }
} elseif ($a === 'undo') {
  $id = (string)($_POST['id'] ?? '');
  foreach ($list as $i => $r) {
    if ($r['id'] === $id && $now - $r['t'] <= 900) { array_splice($list, $i, 1); $out = ['ok' => true]; break; }
  }
}
if ($out['ok']) {
  ftruncate($fp, 0);
  rewind($fp);
  fwrite($fp, json_encode($list));
  fflush($fp);
}
flock($fp, LOCK_UN);
fclose($fp);
echo json_encode($out);
