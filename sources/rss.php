<?php
// Source « RSS / podcast » (générique) : lit un flux RSS 2.0 ou Atom.
// Un épisode compte pour le jour de sa date de publication ; il est « écoutable » s'il a un fichier
// audio ou vidéo joint (<enclosure>, <media:content> ou lien rel="enclosure" en Atom).
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

/** Épisodes trouvés dans le flux : liste de ['date' => 'AAAA-MM-JJ', 'ecoutable' => bool]. */
function source_rss_episodes(string $xml): array {
    $prec = libxml_use_internal_errors(true);
    $doc  = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($prec);
    if ($doc === false) return [];

    $tz = new DateTimeZone(date_default_timezone_get());
    $jour = function (string $s) use ($tz): string {
        $t = strtotime(trim($s));
        return $t ? (new DateTime('now', $tz))->setTimestamp($t)->format('Y-m-d') : '';
    };
    $items = [];
    // RSS 2.0 : <rss><channel><item>
    foreach ($doc->channel->item ?? [] as $item) {
        $dc   = $item->children('http://purl.org/dc/elements/1.1/');
        $date = $jour((string)($item->pubDate ?: $dc->date));
        if ($date === '') continue;
        $media = $item->children('http://search.yahoo.com/mrss/');
        $items[] = ['date' => $date, 'ecoutable' => isset($item->enclosure['url']) || isset($media->content)];
    }
    // Atom : <feed><entry>
    $doc->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');
    foreach ($doc->xpath('//a:entry') ?: [] as $entry) {
        $entry->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');
        $d    = $entry->xpath('a:published') ?: $entry->xpath('a:updated');
        $date = $d ? $jour((string)$d[0]) : '';
        if ($date === '') continue;
        $items[] = ['date' => $date, 'ecoutable' => (bool)$entry->xpath('a:link[@rel="enclosure"]')];
    }
    return $items;
}
