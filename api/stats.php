<?php
// Savaitinė suvestinė /analitika puslapiui: savas skaitiklis, klientai ir Google duomenys (iš savaitinio atnaujinimo).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
date_default_timezone_set('Europe/Vilnius');
$dir = dirname(__DIR__, 2) . '/analitika-duomenys';
$read = function ($f) use ($dir) { $p = "$dir/$f"; if (!is_file($p)) return []; $j = json_decode((string)file_get_contents($p), true); return is_array($j) ? $j : []; };
$hits = $read('hits.json');
$clients = $read('klientai.json');
$google = $read('google.json');

$monday = function ($ts) { return strtotime('monday this week', $ts); };
$thisMon = $monday(time());
$N = 12;
$weeks = [];
for ($i = $N - 1; $i >= 0; $i--) {
  $start = strtotime("-$i week", $thisMon);
  $key = date('Y-m-d', $start);
  $weeks[$key] = ['start' => $key, 'end' => date('Y-m-d', strtotime('+6 day', $start)), 'current' => $i === 0,
    'own' => new stdClass(), 'clients' => new stdClass(), 'google' => $google['weeks'][$key] ?? null];
}
$weekOf = function ($dateStr) use ($monday) { return date('Y-m-d', $monday(strtotime($dateStr . ' 12:00'))); };

foreach ($hits as $day => $events) {
  $w = $weekOf($day);
  if (!isset($weeks[$w])) continue;
  $own = (array)$weeks[$w]['own'];
  foreach ($events as $e => $srcs) foreach ($srcs as $s => $devs) foreach ($devs as $d => $n) {
    $own[$e]['src'][$s] = ($own[$e]['src'][$s] ?? 0) + $n;
    $own[$e]['dev'][$d] = ($own[$e]['dev'][$d] ?? 0) + $n;
    $own[$e]['total'] = ($own[$e]['total'] ?? 0) + $n;
  }
  $weeks[$w]['own'] = $own;
}
foreach ($clients as $c) {
  $w = date('Y-m-d', $monday($c['t']));
  if (!isset($weeks[$w])) continue;
  $cl = (array)$weeks[$w]['clients'];
  $cl[$c['s']] = ($cl[$c['s']] ?? 0) + 1;
  $weeks[$w]['clients'] = $cl;
}
echo json_encode([
  'now' => date('c'),
  'google_updated' => $google['updated'] ?? null,
  'clients_total' => count($clients),
  'weeks' => array_values($weeks),
], JSON_UNESCAPED_UNICODE);
