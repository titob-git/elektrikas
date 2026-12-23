<?php
// Google Analytics realiu laiku: aktyvūs lankytojai per paskutines 30 min. (tik sutikę su slapukais).
// Atsakymas saugomas 30 s, prieigos raktas – iki jo galiojimo pabaigos. Duomenys ir raktai – už public_html ribų.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
const GA_PROPERTY = '569668189';
$dir = dirname(__DIR__, 2) . '/analitika-duomenys';
$cache = "$dir/realtime.json";
$c = json_decode((string)@file_get_contents($cache), true);
if ($c && time() - ($c['t'] ?? 0) < 30) { echo json_encode(['ga' => $c['ga']]); exit; }

$keyFile = is_file("$dir/google-key.json") ? "$dir/google-key.json" : dirname(__DIR__, 2) . '/google-key.json';
$key = json_decode((string)@file_get_contents($keyFile), true);
if (!$key || empty($key['private_key'])) { echo json_encode(['ga' => null]); exit; }

function post_json($url, $body, $token = null, $form = false) {
  $ch = curl_init($url);
  $h = $token ? ["Authorization: Bearer $token"] : [];
  if (!$form) $h[] = 'Content-Type: application/json';
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $form ? http_build_query($body) : json_encode($body),
    CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 10]);
  $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  return [$code, json_decode((string)$r, true)];
}

$tokFile = "$dir/token.json";
$tok = json_decode((string)@file_get_contents($tokFile), true);
if (!$tok || ($tok['exp'] ?? 0) < time() + 60) {
  $b64 = function ($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); };
  $now = time();
  $claims = ['iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
    'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600];
  $u = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode($claims));
  openssl_sign($u, $sig, $key['private_key'], OPENSSL_ALGO_SHA256);
  [$code, $r] = post_json('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $u . '.' . $b64($sig)], null, true);
  if ($code !== 200 || empty($r['access_token'])) { echo json_encode(['ga' => null]); exit; }
  $tok = ['token' => $r['access_token'], 'exp' => $now + (int)($r['expires_in'] ?? 3600)];
  file_put_contents($tokFile, json_encode($tok), LOCK_EX); @chmod($tokFile, 0600);
}
[$code, $r] = post_json('https://analyticsdata.googleapis.com/v1beta/properties/' . GA_PROPERTY . ':runRealtimeReport', ['metrics' => [['name' => 'activeUsers']]], $tok['token']);
$ga = $code === 200 ? (int)($r['rows'][0]['metricValues'][0]['value'] ?? 0) : null;
file_put_contents($cache, json_encode(['t' => time(), 'ga' => $ga]), LOCK_EX);
echo json_encode(['ga' => $ga]);
