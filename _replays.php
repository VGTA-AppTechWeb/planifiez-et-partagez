<?php
// Replays : télécharge la page (ou le flux) de chaque émission suivie et lit l'état des épisodes.
// Lancé par l'outil lui-même au plus une fois par heure (réglage taches_auto), par le bouton de l'admin,
// ou par un cron facultatif :  */15 * * * * php /chemin/vers/calendrier-ecran/_replays.php
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
require_once __DIR__ . '/_config.php';
foreach (array_keys(CAL_SOURCES) as $type) require_once __DIR__ . '/sources/' . $type . '.php';

function cal_log(string $msg): void {
    $log = CAL_REPLAYS . '/recuperation.log';
    $lines = is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [];
    $lines[] = '[' . date('Y-m-d H:i:s') . "] $msg";
    file_put_contents($log, implode("\n", array_slice($lines, -200)) . "\n");
}

/** Télécharge une adresse avec le User-Agent réglé dans config.php. */
function cal_telecharger(string $url, int $delai = 20): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => $delai, CURLOPT_ENCODING => '',
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_USERAGENT  => (string)cal_install()['user_agent'],
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/rss+xml,application/atom+xml,application/xml,text/calendar,*/*;q=0.8',
                               'Accept-Language: fr-FR,fr;q=0.9'],
    ]);
    $data = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return ['data' => is_string($data) ? $data : '', 'code' => $code, 'err' => $err];
}

/** Épisodes d'un contenu téléchargé, selon le type de source de l'émission. */
function cal_episodes(string $source, string $contenu): array {
    $f = 'source_' . $source . '_episodes';
    return function_exists($f) ? $f($contenu) : [];
}

/** Récupère toutes les émissions. Renvoie [nom => 'ok' | 'format non reconnu' | 'erreur …']. */
function cal_recuperer_replays(): array {
    $c = cal_config();
    if (!is_dir(CAL_REPLAYS)) mkdir(CAL_REPLAYS, 0750, true);
    $res = [];
    if (empty($c['modules']['replays'])) return $res;

    foreach ($c['emissions'] as $em) {
        $nom = (string)($em['nom'] ?? ''); $url = (string)($em['url'] ?? '');
        if ($nom === '' || !preg_match('#^https?://#i', $url)) continue;
        $r = cal_telecharger($url);
        if ($r['data'] === '' || $r['code'] >= 400) {
            $res[$nom] = trim("erreur HTTP {$r['code']} {$r['err']}");
            cal_log("  ✗ $nom : {$res[$nom]}");
            continue;
        }
        file_put_contents(cal_fichier_emission($nom), $r['data']);
        // Page lue mais aucun épisode reconnu : le site a peut-être changé de présentation
        $res[$nom] = cal_episodes($em['source'], $r['data']) ? 'ok' : 'format non reconnu';
        cal_log(($res[$nom] === 'ok' ? '  ✓ ' : '  ⚠ ') . "$nom : {$res[$nom]} (" . strlen($r['data']) . ' octets)');
    }
    $ok = count(array_filter($res, fn($r) => $r === 'ok'));
    cal_log("=== Terminé : $ok/" . count($res) . ' OK ===');
    file_put_contents(CAL_REPLAYS . '/last_fetch.json',
        json_encode(['timestamp' => gmdate('Y-m-d\TH:i:s'), 'ok' => $ok, 'total' => count($res), 'detail' => $res], JSON_UNESCAPED_UNICODE));
    return $res;
}

/** État des émissions prévues un jour donné (pour l'écran). */
function cal_etat_replays(string $date): array {
    $c   = cal_config();
    $dow = (int)date('N', strtotime($date)); // 1 = lundi … 7 = dimanche
    $lf  = cal_json_lire(CAL_REPLAYS . '/last_fetch.json');
    $out = ['date' => $date, 'emissions' => [], 'last_fetch' => $lf['timestamp'] ?? null, 'error' => ''];
    if (!is_dir(CAL_REPLAYS)) { $out['error'] = "Les replays n'ont pas encore été récupérés."; return $out; }

    foreach ($c['emissions'] as $em) {
        if (!in_array($dow, array_map('intval', (array)($em['jours'] ?? [])), true)) continue;
        $nom = (string)$em['nom'];
        $f   = cal_fichier_emission($nom);
        $ligne = ['titre' => $nom, 'ecoutable' => null, 'ecoutables' => 0, 'total' => 0];
        if (!is_file($f)) { $out['emissions'][] = $ligne + ['statut' => 'FICHIER MANQUANT']; continue; }
        $tous  = cal_episodes($em['source'], (string)file_get_contents($f));
        $jour  = array_values(array_filter($tous, fn($i) => $i['date'] === $date));
        $total = count($jour);
        $ok    = count(array_filter($jour, fn($i) => $i['ecoutable']));
        $ligne = ['titre' => $nom, 'ecoutable' => $total > 0 ? $ok > 0 : null, 'ecoutables' => $ok, 'total' => $total];
        $ligne['statut'] = !$tous ? 'FORMAT INCONNU'
            : ($total === 0 ? 'INCONNU' : ($ok === $total ? 'ÉCOUTABLE' : ($ok === 0 ? 'NON ÉCOUTABLE' : 'PARTIEL')));
        $out['emissions'][] = $ligne;
    }
    return $out;
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    cal_json_maj(CAL_TACHES, function (&$t) { $t['derniere'] = time(); $t['origine'] = 'cron'; });
    foreach (cal_recuperer_replays() as $nom => $r) echo "$nom : $r\n";
}
