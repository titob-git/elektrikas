<?php
// Google duomenų atnaujinimas /analitika puslapiui (Hostinger cron kas 30 min.): einamoji ir 4 ankstesnės savaitės.
// Naudoja servisinę paskyrą su teise TIK skaityti: Google Analytics (Viewer) ir Search Console (Restricted).
// Raktas laikomas už public_html ribų: ../../analitika-duomenys/google-key.json
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Europe/Vilnius');

const GA_PROPERTY = '569668189';
const GSC_SITE    = 'sc-domain:elektrikopagalba.lt';
const WEEKS_BACK  = 4; // trūkstamas paskutines savaites papildo automatiškai

$dir = dirname(__DIR__, 2) . '/analitika-duomenys';
$keyFile = is_file("$dir/google-key.json") ? "$dir/google-key.json" : dirname(__DIR__, 2) . '/google-key.json';
$outFile = "$dir/google.json";
$log = function ($m) { echo date('Y-m-d H:i:s') . " $m\n"; };

$key = json_decode((string)@file_get_contents($keyFile), true);
if (!$key || empty($key['private_key'])) { $log('Nėra rakto failo'); exit(1); }

function http_json($url, $body = null, $token = null, $form = false) {
  $ch = curl_init($url);
  $h = [];
  if ($token) $h[] = "Authorization: Bearer $token";
  if ($body !== null) {
    curl_setopt($ch, CURLOPT_POST, true);
    if ($form) { curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($body)); }
    else { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
  }
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
  $res = curl_exec($ch);
  $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  return [$code, json_decode((string)$res, true), $res];
}

// prieigos raktas (JWT, RS256)
$b64 = function ($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); };
$now = time();
$claims = ['iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/analytics.readonly https://www.googleapis.com/auth/webmasters.readonly',
  'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600];
$unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode($claims));
openssl_sign($unsigned, $sig, $key['private_key'], OPENSSL_ALGO_SHA256);
[$c, $tok] = http_json('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned . '.' . $b64($sig)], null, true);
if ($c !== 200 || empty($tok['access_token'])) { $log("Nepavyko gauti prieigos: $c"); exit(1); }
$T = $tok['access_token'];

$data = json_decode((string)@file_get_contents($outFile), true) ?: ['weeks' => []];
$thisMon = strtotime('monday this week');

for ($i = WEEKS_BACK; $i >= 0; $i--) {
  $s = strtotime("-$i week", $thisMon);
  $start = date('Y-m-d', $s); $end = $i === 0 ? date('Y-m-d') : date('Y-m-d', strtotime('+6 day', $s));
  $w = [];
  $ga = 'https://analyticsdata.googleapis.com/v1beta/properties/' . GA_PROPERTY . ':runReport';
  $range = [['startDate' => $start, 'endDate' => $end]];

  [$c, $r] = http_json($ga, ['dateRanges' => $range, 'metrics' => [['name' => 'activeUsers'], ['name' => 'sessions']]], $T);
  if ($c === 200) {
    $v = $r['rows'][0]['metricValues'] ?? null;
    $w['ga'] = ['users' => (int)($v[0]['value'] ?? 0), 'sessions' => (int)($v[1]['value'] ?? 0), 'events' => new stdClass(), 'sources' => new stdClass()];
    [$c2, $r2] = http_json($ga, ['dateRanges' => $range, 'dimensions' => [['name' => 'eventName']], 'metrics' => [['name' => 'eventCount']],
      'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'inListFilter' => ['values' => ['click_call', 'click_viber', 'click_whatsapp', 'click_email', 'promo_shown']]]]], $T);
    if ($c2 === 200) { $ev = []; foreach ($r2['rows'] ?? [] as $row) $ev[$row['dimensionValues'][0]['value']] = (int)$row['metricValues'][0]['value']; if ($ev) $w['ga']['events'] = $ev; }
    [$c3, $r3] = http_json($ga, ['dateRanges' => $range, 'dimensions' => [['name' => 'sessionSource']], 'metrics' => [['name' => 'sessions']], 'limit' => 20], $T);
    if ($c3 === 200) { $src = []; foreach ($r3['rows'] ?? [] as $row) $src[$row['dimensionValues'][0]['value']] = (int)$row['metricValues'][0]['value']; if ($src) $w['ga']['sources'] = $src; }
    [$c4, $r4] = http_json($ga, ['dateRanges' => $range, 'metrics' => [['name' => 'advertiserAdCost'], ['name' => 'advertiserAdClicks']]], $T);
    if ($c4 === 200) { $a = $r4['rows'][0]['metricValues'] ?? null; $cost = (float)($a[0]['value'] ?? 0); $cl = (int)($a[1]['value'] ?? 0);
      if ($cost > 0 || $cl > 0) $w['ads'] = ['cost' => round($cost, 2), 'clicks' => $cl]; }
  } else $log("GA $start: $c");

  $sc = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode(GSC_SITE) . '/searchAnalytics/query';
  [$c, $r] = http_json($sc, ['startDate' => $start, 'endDate' => $end], $T);
  if ($c === 200) {
    $row = $r['rows'][0] ?? null;
    $w['gsc'] = ['impressions' => (int)($row['impressions'] ?? 0), 'clicks' => (int)($row['clicks'] ?? 0),
      'position' => $row ? round($row['position'], 1) : null, 'queries' => []];
    [$c2, $r2] = http_json($sc, ['startDate' => $start, 'endDate' => $end, 'dimensions' => ['query'], 'rowLimit' => 15], $T);
    if ($c2 === 200) foreach ($r2['rows'] ?? [] as $q) $w['gsc']['queries'][] = [$q['keys'][0], (int)$q['clicks'], (int)$q['impressions'], round($q['position'], 1)];
    usort($w['gsc']['queries'], function ($a, $b) { return $b[2] <=> $a[2]; });
  } else $log("Search Console $start: $c");

  if ($w) { $data['weeks'][$start] = $w; $log("$start atnaujinta"); }
}
ksort($data['weeks']);
$data['updated'] = date('c');
file_put_contents($outFile, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
$log('Baigta');
