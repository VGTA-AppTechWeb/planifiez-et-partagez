<?php
// Source « ici.fr » (exemple d'adaptateur pour une page web) : lit la page d'une émission sur ici.fr
// et repère, pour chaque épisode, sa date et si le bouton de lecture est actif.
// Pour un autre site, copiez ce fichier (ex. sources/monsite.php), adaptez les expressions et
// ajoutez le type dans CAL_SOURCES (_config.php).
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

/** Épisodes trouvés dans la page : liste de ['date' => 'AAAA-MM-JJ', 'ecoutable' => bool]. */
function source_ici_episodes(string $html): array {
    // Un bloc par épisode : « details svelte » (structure actuelle), sinon « IciCard » (ancienne structure)
    $parts = preg_split('/(?=<div[^>]*class="[^"]*details[^"]*svelte[^"]*")/i', $html);
    array_shift($parts);
    if (!$parts) {
        $parts = preg_split('/(?=<div[^>]*class="[^"]*IciCard[^"]*")/i', $html);
        array_shift($parts);
    }
    $items = [];
    foreach ($parts as $bloc) {
        $date = source_ici_date($bloc);
        if ($date === '') continue; // sans date : ignoré (évite les faux positifs)
        $items[] = ['date' => $date, 'ecoutable' => source_ici_ecoutable($bloc)];
    }
    return $items;
}

function source_ici_date(string $bloc): string {
    $iso = function (string $s): string {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T/', $s)) return '';
        try { return (new DateTime($s))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d'); }
        catch (Exception $e) { return ''; }
    };
    // A : <p class="date …"><time datetime="2026-04-09T04:40:00Z">
    if (preg_match('/<p[^>]*class="[^"]*date[^"]*"[^>]*>.*?<time[^>]+datetime="([^"]+)"/si', $bloc, $m) && ($d = $iso($m[1])) !== '') return $d;
    // B : certaines pages affichent la date en texte (« Le 11/04/2026 ») sans balise <time>
    if (preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $bloc, $m)) return "$m[3]-$m[2]-$m[1]";
    // C : n'importe quel <time datetime> ISO du bloc
    if (preg_match_all('/<time[^>]+datetime="([^"]+)"/i', $bloc, $all)) {
        foreach ($all[1] as $s) if (($d = $iso($s)) !== '') return $d;
    }
    return '';
}

/** Écoutable = bouton de lecture présent, ni désactivé ni marqué « non disponible ». */
function source_ici_ecoutable(string $bloc): bool {
    if (!preg_match('/<button[^>]*IciPlayButton[^>]*>/i', $bloc, $b)) return false;
    $label = preg_match('/aria-label="([^"]*)"/i', $b[0], $al) ? mb_strtolower($al[1]) : '';
    return !preg_match('/aria-disabled="true"/i', $b[0])
        && !preg_match('/\bdisabled\b/i', $b[0])
        && !str_contains($label, 'non disponible');
}
