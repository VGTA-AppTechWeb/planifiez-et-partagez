<?php
// chat.php
// GET  ?action=messages&since=TIMESTAMP  → messages récents
// POST {action:send, author, message}    → envoyer un message
// POST {action:seen, user}               → marquer comme lu
// GET  ?action=unseen&user=Prenom        → nb messages non lus

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, no-cache");

require_once __DIR__ . '/_config.php';
acces_exiger();

$CHAT_FILE = CAL_DATA . '/chat_messages.json';
$SEEN_FILE = CAL_DATA . '/chat_seen.json';
$MAX_MSG   = 100;
$MAX_USERS = 50;

$method = $_SERVER['REQUEST_METHOD'];
$body   = $method === 'POST' ? (json_decode(file_get_contents('php://input'), true) ?: []) : [];
if (!is_array($body)) $body = [];
$s = fn($v) => is_scalar($v) ? trim((string)$v) : '';
$action = $s($_GET['action'] ?? ($body['action'] ?? 'messages'));

if ($action === 'messages') {
    $since    = (float)$s($_GET['since'] ?? 0);
    $messages = cal_json_lire($CHAT_FILE);
    $filtered = $since > 0
        ? array_values(array_filter($messages, fn($m) => ($m['ts'] ?? 0) > $since))
        : array_slice($messages, -50);
    echo json_encode(['ok' => true, 'messages' => $filtered, 'total' => count($messages)]);
    exit;
}

if ($action === 'send') {
    if (empty(cal_config()['modules']['chat'])) { http_response_code(403); echo json_encode(['error' => 'Chat désactivé']); exit; }
    // Pas de strip_tags : l'écran affiche tout en texte (échappé), « a < b » ou « <3 » restent intacts
    $author  = mb_substr($s($body['author'] ?? ''), 0, 30);
    $message = mb_substr($s($body['message'] ?? ''), 0, 500);
    if ($author === '' || $message === '') { http_response_code(400); echo json_encode(['error' => 'Auteur et message requis']); exit; }

    $now = microtime(true);
    $nouveau = ['id' => uniqid(), 'ts' => $now, 'date' => date('d/m/Y'), 'heure' => date('H:i'), 'author' => $author, 'message' => $message];
    cal_json_maj($CHAT_FILE, function (&$messages) use ($nouveau, $MAX_MSG) {
        $messages = array_values($messages);
        $messages[] = $nouveau;
        if (count($messages) > $MAX_MSG) $messages = array_slice($messages, -$MAX_MSG);
    });

    // Notifier tous sauf l'auteur
    cal_json_maj($SEEN_FILE, function (&$seen) use ($author, $now, $MAX_USERS) {
        foreach (array_keys($seen) as $u) {
            if (strtolower($u) !== mb_strtolower($author)) $seen[$u]['notified'] = true;
        }
        $seen[mb_strtolower($author)] = ['last_seen_ts' => $now, 'notified' => false];
        $seen = array_slice($seen, -$MAX_USERS, null, true);
    });

    echo json_encode(['ok' => true, 'message' => $nouveau]);
    exit;
}

if ($action === 'seen') {
    $user = mb_strtolower(mb_substr($s($body['user'] ?? $_GET['user'] ?? ''), 0, 30));
    if ($user === '') { http_response_code(400); echo json_encode(['error' => 'User requis']); exit; }
    $messages = cal_json_lire($CHAT_FILE);
    $lastTs   = $messages ? (end($messages)['ts'] ?? 0) : 0;
    cal_json_maj($SEEN_FILE, function (&$seen) use ($user, $lastTs, $MAX_USERS) {
        unset($seen[$user]);
        $seen[$user] = ['last_seen_ts' => $lastTs, 'notified' => false];
        $seen = array_slice($seen, -$MAX_USERS, null, true);
    });
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'unseen') {
    $user     = mb_strtolower(mb_substr($s($_GET['user'] ?? ''), 0, 30));
    $messages = cal_json_lire($CHAT_FILE);
    if ($user === '' || !$messages) { echo json_encode(['ok' => true, 'count' => 0, 'notified' => false]); exit; }
    $userSeen   = cal_json_lire($SEEN_FILE)[$user] ?? ['last_seen_ts' => 0, 'notified' => false];
    $lastSeenTs = $userSeen['last_seen_ts'] ?? 0;
    $count      = count(array_filter($messages, fn($m) => ($m['ts'] ?? 0) > $lastSeenTs));
    echo json_encode(['ok' => true, 'count' => $count, 'notified' => $userSeen['notified'] ?? false]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Action inconnue']);
