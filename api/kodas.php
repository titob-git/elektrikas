<?php
// Nuolaidos kodų registras. Saugo tik kodą, laiką ir įrenginio tipą.
// Failas laikomas už public_html ribų, todėl iš interneto nepasiekiamas.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('no'); }
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && $origin !== 'https://elektrikopagalba.lt') { http_response_code(403); exit('no'); }
$k = (string)($_POST['k'] ?? '');
if (!preg_match('/^SV(15|20)-\d{4}-[A-Z2-9]{3}$/', $k)) { http_response_code(400); exit('bad'); }
$d = (($_POST['d'] ?? '') === 'telefonas') ? 'telefonas' : 'kompiuteris';

date_default_timezone_set('Europe/Vilnius');
$dir = dirname(__DIR__, 2) . '/kodu-registras';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) { http_response_code(500); exit('err'); }
$file = $dir . '/kodai.csv';

$fp = fopen($file, 'c+');
if (!$fp) { http_response_code(500); exit('err'); }
flock($fp, LOCK_EX);
$data = stream_get_contents($fp);
if ($data === '') {
  fwrite($fp, "\xEF\xBB\xBF" . "Išduota;Kodas;Galioja iki;Įrenginys;Panaudotas;Kam pritaikyta;Pastabos\r\n");
}
$today = date('Y-m-d');
if (substr_count($data, "\n" . $today . ' ') >= 150) { flock($fp, LOCK_UN); fclose($fp); exit('limit'); }
if (strpos($data, ';' . $k . ';') === false) {
  $now = time();
  fseek($fp, 0, SEEK_END);
  fwrite($fp, date('Y-m-d H:i:s', $now) . ';' . $k . ';' . date('Y-m-d H:i:s', $now + 30 * 86400) . ';' . $d . ";;;\r\n");
  fflush($fp);
}
flock($fp, LOCK_UN);
fclose($fp);
echo 'ok';
