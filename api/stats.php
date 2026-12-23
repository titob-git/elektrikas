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
// ---- pasirinktas laikotarpis (7 / 28 / 90 d.) su tokiu pat ankstesniu palyginimui ----
$N = (int)($_GET['d'] ?? 28); if (!in_array($N, [7, 28, 90], true)) $N = 28;
$agg = function ($from, $to) use ($hits, $clients) {
  $o = ['visitors' => 0, 'views' => 0, 'contacts' => 0, 'clients' => 0, 'consent_y' => 0, 'consent_n' => 0, 'durSum' => 0, 'durN' => 0,
        'contact' => [], 'source' => [], 'visitorSource' => [], 'contactSource' => [], 'device' => [], 'clientSource' => []];
  foreach ($hits as $day => $events) {
    if ($day < $from || $day > $to) continue;
    foreach ($events as $e => $srcs) foreach ($srcs as $src => $devs) foreach ($devs as $dv => $n) {
      if ($e === 'visitor') { $o['visitors'] += $n; $o['visitorSource'][$src] = ($o['visitorSource'][$src] ?? 0) + $n; $o['device'][$dv] = ($o['device'][$dv] ?? 0) + $n; }
      elseif ($e === 'view') { $o['views'] += $n; $o['source'][$src] = ($o['source'][$src] ?? 0) + $n; }
      elseif (in_array($e, ['call', 'viber', 'whatsapp', 'email'], true)) { $o['contacts'] += $n; $o['contact'][$e] = ($o['contact'][$e] ?? 0) + $n; $o['contactSource'][$src] = ($o['contactSource'][$src] ?? 0) + $n; }
      elseif ($e === 'consent_y' || $e === 'consent_n') $o[$e] += $n;
      elseif ($e === '_dur') { if ($src === 'sum') $o['durSum'] += $n; elseif ($src === 'n') $o['durN'] += $n; }
    }
  }
  foreach ($clients as $c) { $d = date('Y-m-d', $c['t']); if ($d < $from || $d > $to) continue; $o['clients']++; $o['clientSource'][$c['s']] = ($o['clientSource'][$c['s']] ?? 0) + 1; }
  $o['duration'] = $o['durN'] ? round($o['durSum'] / $o['durN']) : null;
  foreach (['contact', 'source', 'visitorSource', 'contactSource', 'device', 'clientSource'] as $k) { arsort($o[$k]); $o[$k] = (object)$o[$k]; }
  return $o;
};
$today = date('Y-m-d');
$curFrom = date('Y-m-d', strtotime('-' . ($N - 1) . ' day'));
$prvFrom = date('Y-m-d', strtotime('-' . (2 * $N - 1) . ' day')); $prvTo = date('Y-m-d', strtotime("-$N day"));
$daily = [];
for ($i = $N - 1; $i >= 0; $i--) {
  $d = date('Y-m-d', strtotime("-$i day")); $v = 0; $w = 0; $k = 0;
  foreach (($hits[$d]['visitor'] ?? []) as $src) foreach ($src as $n) $v += $n;
  foreach (($hits[$d]['view'] ?? []) as $src) foreach ($src as $n) $w += $n;
  foreach (['call', 'viber', 'whatsapp', 'email'] as $e) foreach (($hits[$d][$e] ?? []) as $src) foreach ($src as $n) $k += $n;
  $daily[] = [$d, $v, $w, $k, $google['daily']['ga'][$d] ?? null, $google['daily']['gsc'][$d] ?? null];
}
$live = json_decode((string)@file_get_contents("$dir/live.json"), true) ?: [];
$liveN = 0; foreach ($live as $t) if (time() - $t <= 300) $liveN++;
$period = ['days' => $N, 'from' => $curFrom, 'to' => $today, 'prevFrom' => $prvFrom, 'prevTo' => $prvTo,
  'own' => ['cur' => $agg($curFrom, $today), 'prev' => $agg($prvFrom, $prvTo)], 'daily' => $daily,
  'google' => $google['periods'][$N] ?? null];

echo json_encode([
  'now' => date('c'),
  'google_updated' => $google['updated'] ?? null,
  'clients_total' => count($clients),
  'weeks' => array_values($weeks),
  'live' => $liveN,
  'period' => $period,
], JSON_UNESCAPED_UNICODE);
