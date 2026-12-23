<?php
// Savas lankomumo skaitiklis be slapukų (kaip Plausible).
// POST – įrašo įvykį; GET ?live=1 – kiek lankytojų svetainėje per paskutines 5 min.
// Unikalūs lankytojai: vienkryptis kodas iš IP + naršyklės su atsitiktine, kasdien keičiama „druska“.
// Kitą dieną druska ir kodų sąrašas ištrinami, lieka tik skaičius. IP nesaugomas.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
date_default_timezone_set('Europe/Vilnius');
$dir = dirname(__DIR__, 2) . '/analitika-duomenys';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) { http_response_code(500); exit('err'); }
$today = date('Y-m-d');

$withLock = function ($file, $fn) {
  $fp = fopen($file, 'c+'); if (!$fp) return null;
  flock($fp, LOCK_EX);
  $raw = stream_get_contents($fp);
  $data = $raw ? json_decode($raw, true) : [];
  if (!is_array($data)) $data = [];
  [$data, $ret] = $fn($data);
  ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE)); fflush($fp);
  flock($fp, LOCK_UN); fclose($fp);
  return $ret;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
  header('Content-Type: application/json; charset=utf-8');
  $live = json_decode((string)@file_get_contents("$dir/live.json"), true) ?: [];
  $n = 0; foreach ($live as $t) if (time() - $t <= 300) $n++;
  echo json_encode(['live' => $n]);
  exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('no'); }
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && $origin !== 'https://elektrikopagalba.lt') { http_response_code(403); exit('no'); }
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|monitor|curl|wget|python|scan/i', $ua)) { exit('skip'); }

$EVENTS  = ['view', 'call', 'viber', 'whatsapp', 'email', 'promo', 'consent_y', 'consent_n'];
$SOURCES = ['google', 'google_ads', 'bing', 'apple', 'alio', 'skelbiu', 'paslaugos', 'facebook', 'kita', 'tiesiogiai'];
$e = (string)($_POST['e'] ?? '');
$s = (string)($_POST['s'] ?? '');
if ($e === 'dur') { // matomas laikas sekundėmis: suma ir apsilankymų skaičius per dieną
  $t = max(0, min(3600, (int)($_POST['t'] ?? 0))); $first = ($_POST['f'] ?? '') === '1';
  if ($t > 0) $withLock("$dir/hits.json", function ($data) use ($today, $t, $first) {
    $data[$today]['_dur']['sum']['x'] = ($data[$today]['_dur']['sum']['x'] ?? 0) + $t;
    if ($first) $data[$today]['_dur']['n']['x'] = ($data[$today]['_dur']['n']['x'] ?? 0) + 1;
    return [$data, null];
  });
  exit('ok');
}
if (!in_array($e, $EVENTS, true)) { http_response_code(400); exit('bad'); }
if (!in_array($s, $SOURCES, true)) $s = 'kita';
$d = (($_POST['d'] ?? '') === 'm') ? 'm' : 'd';

// dienos druska: sukuriama kartą per dieną, senos ištrinamos
$saltFile = "$dir/salt-$today";
if (!is_file($saltFile)) { file_put_contents($saltFile, bin2hex(random_bytes(16)), LOCK_EX); @chmod($saltFile, 0600); }
foreach (glob("$dir/salt-*") ?: [] as $f) if ($f !== $saltFile) @unlink($f);
foreach (glob("$dir/seen-*.json") ?: [] as $f) if ($f !== "$dir/seen-$today.json") @unlink($f);
$ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
$ip = trim(explode(',', $ip)[0]);
$hash = substr(hash('sha256', file_get_contents($saltFile) . '|' . $ip . '|' . $ua), 0, 16);
unset($ip);

$isNew = false;
if ($e === 'view') {
  $isNew = $withLock("$dir/seen-$today.json", function ($seen) use ($hash) {
    if (isset($seen[$hash])) return [$seen, false];
    $seen[$hash] = 1; return [$seen, true];
  });
  $withLock("$dir/live.json", function ($live) use ($hash) {
    $now = time(); foreach ($live as $k => $t) if ($now - $t > 300) unset($live[$k]);
    $live[$hash] = $now; return [$live, null];
  });
}

$withLock("$dir/hits.json", function ($data) use ($today, $e, $s, $d, $isNew) {
  $total = 0;
  foreach (($data[$today] ?? []) as $k => $ev) if ($k !== '_dur') foreach ($ev as $src) foreach ($src as $n) $total += $n;
  if ($total < 20000) {
    $data[$today][$e][$s][$d] = ($data[$today][$e][$s][$d] ?? 0) + 1;
    if ($isNew) $data[$today]['visitor'][$s][$d] = ($data[$today]['visitor'][$s][$d] ?? 0) + 1;
  }
  return [$data, null];
});
echo 'ok';
