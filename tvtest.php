<?php
// TEST TEMPORANEO (da rimuovere): verifica se l'IP di questo server e'
// accettato da AnimeUnity/vixcloud e YouTube per lo streaming.
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');

$SAFARI = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Safari/605.1.15';

function grab($url, $hdr = [], $range = null, $body = null) {
  $ch = curl_init($url);
  if ($range) $hdr[] = 'Range: bytes=' . $range;
  if ($body !== null) {
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
  }
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 5,
    CURLOPT_TIMEOUT => 25,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_HTTPHEADER => $hdr,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => 0,
    CURLOPT_ENCODING => '',
  ]);
  $resp = curl_exec($ch);
  $out = [
    'code' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
    'len'  => strlen((string)$resp),
    'body' => (string)$resp,
    'err'  => curl_error($ch),
  ];
  curl_close($ch);
  return $out;
}
function brief($r, $keep = 0) {
  $o = ['code' => $r['code'], 'len' => $r['len']];
  if (!empty($r['err'])) $o['err'] = $r['err'];
  if ($keep) $o['head'] = substr($r['body'], 0, $keep);
  return $o;
}

$out = [];
$out['ip'] = trim(@file_get_contents('https://api.ipify.org') ?: '?');

// ---------- ANIMEUNITY ----------
$AU = ['User-Agent: ' . $SAFARI];
$home = grab('https://animeunity.cv/', $AU);
$out['au_home'] = brief($home);
$out['au_home']['cf'] = stripos($home['body'], 'cloudflare') !== false || stripos($home['body'], 'Just a moment') !== false || stripos($home['body'], 'Attention Required') !== false;

$ep = grab('https://animeunity.cv/anime/8206-tohai-ura-rate-mahjong-tohai-roku/113072', $AU);
$out['au_episode'] = brief($ep);
$emb = null;
if (preg_match('#https://vixcloud\.cc/embed/(\d+)\?token=([0-9a-f]{8,})&expires=(\d+)#i', $ep['body'], $m)) {
  $emb = $m;
}
if ($emb) {
  $embedUrl = "https://vixcloud.cc/embed/{$emb[1]}?token={$emb[2]}&expires={$emb[3]}&canPlayFHD=1&skin=animeunity2";
  $e = grab($embedUrl, ['User-Agent: ' . $SAFARI, 'Referer: https://animeunity.cv/']);
  $out['au_embed'] = brief($e, 0);
  $pl = null;
  if (preg_match('#(https://[^\s"\'<>]+?/playlist/[^"\'\s<>]+?m3u8\?[^"\'\s<>]+)#i', $e['body'], $m2)) $pl = $m2[1];
  if ($pl) {
    $u = $pl; if (strpos($u, 'h=1') === false) $u .= (strpos($u, '?') === false ? '?' : '&') . 'h=1';
    $p = grab($u, ['User-Agent: ' . $SAFARI, 'Referer: https://vixcloud.cc/', 'Origin: https://vixcloud.cc']);
    $out['au_m3u8'] = brief($p, 200);
    if (preg_match("#window\.downloadUrl\s*=\s*'([^']+)'#", $e['body'], $m3)) {
      $d = grab($m3[1], ['User-Agent: ' . $SAFARI, 'Referer: https://vixcloud.cc/'], '0-200000');
      $out['au_mp4'] = brief($d, 0);
    }
  }
} else {
  $out['au_embed'] = 'embedUrl non trovata nella pagina episodio';
}

// ---------- YOUTUBE (come il server del Mac: consenso + cookie + visitor) ----------
$cookies = [];
$ch = curl_init('https://www.youtube.com/watch?v=jNQXAC9IVRw');
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_TIMEOUT => 25,
  CURLOPT_SSL_VERIFYPEER => false,
  CURLOPT_SSL_VERIFYHOST => 0,
  CURLOPT_HTTPHEADER => ['User-Agent: ' . $SAFARI, 'Accept-Language: en-US,en;q=0.5', 'Cookie: CONSENT=YES+cb.20240101-00-p0.en+FX+100'],
  CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$cookies) {
    if (stripos($line, 'set-cookie:') === 0) {
      $cookies[] = explode(';', trim(substr($line, 11)))[0];
    }
    return strlen($line);
  },
]);
$html = (string)curl_exec($ch);
curl_close($ch);
$cookieHdr = implode('; ', $cookies);
$visitor = '';
if (preg_match('/"VISITOR_DATA"\s*:\s*"([^"]{20,})"/', $html, $mv)) $visitor = str_replace('\\u003d', '=', $mv[1]);
$out['yt_session'] = ['html_len' => strlen($html), 'cookies' => count($cookies), 'visitor' => substr($visitor, 0, 20)];

$plBody = json_encode([
  'context' => ['client' => [
    'clientName' => 'VISIONOS', 'clientVersion' => '1.02',
    'osName' => 'visionOS', 'osVersion' => '1.3',
    'hardwareModel' => 'AppleTV', 'deviceMake' => 'Apple',
    'userAgent' => $SAFARI, 'hl' => 'it', 'gl' => 'IT',
  ]],
  'videoId' => 'yGKMvHVnj_A',
  'playbackContext' => ['contentPlaybackContext' => ['html5Preference' => 'HTML5_PREF_WANTS']],
  'contentCheckOk' => true,
  'racyCheckOk' => true,
]);
$hdr = [
  'Content-Type: application/json',
  'User-Agent: ' . $SAFARI,
  'Origin: https://www.youtube.com',
  'X-Youtube-Client-Name: 101',
  'X-Youtube-Client-Version: 1.02',
];
if ($visitor) $hdr[] = 'X-Goog-Visitor-Id: ' . $visitor;
if ($cookieHdr) $hdr[] = 'Cookie: ' . $cookieHdr;
$p = grab('https://www.youtube.com/youtubei/v1/player?key=AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8', $hdr, null, $plBody);
$j = json_decode($p['body'], true);
$st = $j['playabilityStatus']['status'] ?? ('http' . $p['code']);
$hls = !empty($j['streamingData']['hlsManifestUrl']);
$out['yt_player'] = ['status' => $st, 'reason' => substr($j['playabilityStatus']['reason'] ?? '', 0, 140), 'hls' => $hls, 'len' => $p['len']];
if (!empty($p['err'])) $out['yt_player']['err'] = $p['err'];

if ($hls) {
  $master = grab($j['streamingData']['hlsManifestUrl'], ['User-Agent: ' . $SAFARI]);
  $out['yt_master'] = brief($master, 120);
  if (preg_match('#(https://[^\s"]+?/manifest\.m3u8\?[^\s"]+)#', $master['body'], $m4)) {
    $v = grab($m4[1], ['User-Agent: ' . $SAFARI]);
    $out['yt_variant'] = brief($v, 0);
    if (preg_match('#(https://[^\s"]+?)\r?\n#', $v['body'], $m5) && strpos($m5[1], 'http') === 0) {
      $s = grab($m5[1], ['User-Agent: ' . $SAFARI], '0-300000');
      $out['yt_segment'] = brief($s, 0);
    }
  }
}

// ---------- fallback: player con token OAuth (usato solo qui, mai salvato) ----------
$in = json_decode(file_get_contents('php://input'), true);
$tok = is_array($in) && !empty($in['t']) ? $in['t'] : '';
if ($tok && !$hls) {
  $hdr2 = [
    'Content-Type: application/json',
    'User-Agent: ' . $SAFARI,
    'Origin: https://www.youtube.com',
    'X-Youtube-Client-Name: 101',
    'X-Youtube-Client-Version: 1.02',
    'Authorization: Bearer ' . $tok,
  ];
  if ($cookieHdr) $hdr2[] = 'Cookie: ' . $cookieHdr;
  $pa = grab('https://www.youtube.com/youtubei/v1/player?key=AIzaSyAO_FJ2SlqU8Q4STEHLGCilw_Y9_11qcW8', $hdr2, null, $plBody);
  $ja = json_decode($pa['body'], true);
  $sta = $ja['playabilityStatus']['status'] ?? ('http' . $pa['code']);
  $hlsa = !empty($ja['streamingData']['hlsManifestUrl']);
  $out['yt_auth_player'] = ['status' => $sta, 'reason' => substr($ja['playabilityStatus']['reason'] ?? '', 0, 140), 'hls' => $hlsa];
  if ($hlsa) {
    $ma = grab($ja['streamingData']['hlsManifestUrl'], ['User-Agent: ' . $SAFARI]);
    $out['yt_auth_master'] = brief($ma, 120);
    if (preg_match('#(https://[^\s"]+?/manifest\.m3u8\?[^\s"]+)#', $ma['body'], $m6)) {
      $va = grab($m6[1], ['User-Agent: ' . $SAFARI]);
      $out['yt_auth_variant'] = brief($va, 0);
      if (preg_match('#(https://[^\s"]+?)\r?\n#', $va['body'], $m7) && strpos($m7[1], 'http') === 0) {
        $sa = grab($m7[1], ['User-Agent: ' . $SAFARI], '0-300000');
        $out['yt_auth_segment'] = brief($sa, 0);
      }
    }
  }
}

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
