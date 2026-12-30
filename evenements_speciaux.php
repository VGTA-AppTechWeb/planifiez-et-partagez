<?php
// ══════════════════════════════════════════════════════════════
//  evenements_speciaux.php
//  GET  → retourne les événements spéciaux (appelé par index.html)
//  POST → admin : créer / modifier / supprimer
// ══════════════════════════════════════════════════════════════
require_once __DIR__ . '/_config.php';

define('DATA_FILE',  CAL_DATA . '/evenements_speciaux.json');
define('IMG_DIR',    CAL_DATA . '/qr_speciaux');

function loadEvents(): array { return cal_json_lire(DATA_FILE); }

// ── API GET (appelée par index.html) ──
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['admin'])) {
    acces_exiger();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    // Ne retourner que les événements actifs (non expirés)
    $today = date('Y-m-d');
    $actifs = array_values(array_filter(loadEvents(), fn($e) => ($e['fin'] ?? '') >= $today));
    echo json_encode(['events' => $actifs]);
    exit;
}

// ── ADMIN (mot de passe de l'admin, voir _admin.php) ──
require_once __DIR__ . '/_admin.php';
admin_exiger();
$authed = true;
if (!is_dir(IMG_DIR)) mkdir(IMG_DIR, 0750, true);

// Supprimer
if (isset($_GET['delete'])) {
    admin_csrf_verifier();
    $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$_GET['delete']);
    if ($id !== '') cal_json_maj(DATA_FILE, function (&$evs) use ($id) {
        foreach ($evs as $e) {
            if (($e['id'] ?? '') === $id && !empty($e['image'])) {
                $f = cal_fichier_depuis_lien($e['image']);
                if ($f !== '') unlink($f);
            }
        }
        $evs = array_values(array_filter($evs, fn($e) => ($e['id'] ?? '') !== $id));
    });
    header('Location: evenements_speciaux.php?admin'); exit;
}

// Créer / modifier (POST admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_csrf_verifier();
    $txt     = fn($k) => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    $id      = preg_replace('/[^a-zA-Z0-9_\-]/', '', $txt('id'));
    $titre   = mb_substr($txt('titre'), 0, 200);
    $desc    = mb_substr($txt('description'), 0, 500);
    $debut   = cal_date($txt('debut'));
    $fin     = cal_date($txt('fin'));

    if ($titre !== '' && $debut && $fin) {
        $newId = $id ?: 'sp_' . bin2hex(random_bytes(4));
        $imgPath = '';
        // Image (QR ou autre) : vraie image, 10 Mo maximum
        $f = $_FILES['image'] ?? null;
        if (is_array($f) && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] <= 10 * 1024 * 1024) {
            $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
            $ext = $types[(string)mime_content_type($f['tmp_name'])] ?? '';
            if ($ext && move_uploaded_file($f['tmp_name'], IMG_DIR . '/' . $newId . '.' . $ext)) {
                foreach (glob(IMG_DIR . '/' . $newId . '.*') ?: [] as $ancien) if ($ancien !== IMG_DIR . '/' . $newId . '.' . $ext) unlink($ancien);
                $imgPath = cal_lien_fichier('qr_speciaux/' . $newId . '.' . $ext);
            }
        }
        cal_json_maj(DATA_FILE, function (&$evs) use ($id, $newId, $titre, $desc, $debut, $fin, $imgPath) {
            foreach ($evs as &$e) {
                if ($id && ($e['id'] ?? '') === $id) {
                    $e['titre'] = $titre; $e['description'] = $desc; $e['debut'] = $debut; $e['fin'] = $fin;
                    if ($imgPath) $e['image'] = $imgPath;
                    return;
                }
            }
            unset($e);
            if (!$id) $evs[] = ['id' => $newId, 'titre' => $titre, 'description' => $desc, 'debut' => $debut, 'fin' => $fin, 'image' => $imgPath];
        });
    }
    header('Location: evenements_speciaux.php?admin'); exit;
}

$evs      = loadEvents();
$edit_ev  = null;
if (isset($_GET['edit'])) {
    $eid = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$_GET['edit']);
    foreach ($evs as $e) { if ($e['id'] === $eid) { $edit_ev = $e; break; } }
}
$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Événements spéciaux — Planifiez &amp; Partagez</title>
<link rel="icon" type="image/png" href="assets/icone-32.png"/>
<link rel="stylesheet" href="evenements_speciaux.css"/>
</head>
<body>

<div id="app" <?= $authed ? 'class="visible"' : '' ?>>
  <header>
    <div>
      <h1>⭐ Événements Spéciaux</h1>
      <div class="sub">Affiché sur le calendrier si date active</div>
    </div>
    <span><a href="admin/" class="logout-btn">⚙️ Admin</a>
    <?php if (admin_lien_deconnexion()): ?><a href="<?= e(admin_lien_deconnexion('admin/')) ?>" class="logout-btn">Déconnexion</a><?php endif; ?></span>
  </header>

  <div class="section-title"><?= $edit_ev ? '✏️ Modifier' : '＋ Nouvel événement spécial' ?></div>

  <?php if ($edit_ev): ?>
  <div class="edit-banner">
    <span>Mode édition : <strong><?= htmlspecialchars($edit_ev['titre']) ?></strong></span>
    <a href="evenements_speciaux.php?admin" class="btn-sm">✕ Annuler</a>
  </div>
  <?php endif; ?>

  <div class="form-card">
    <form method="POST" action="evenements_speciaux.php?admin" enctype="multipart/form-data">
      <?= admin_csrf_champ() ?>
      <input type="hidden" name="id" value="<?= htmlspecialchars($edit_ev['id'] ?? '') ?>">

      <div class="form-row">
        <label>Titre de l'événement</label>
        <input type="text" name="titre" placeholder="Forum des associations…" required value="<?= htmlspecialchars($edit_ev['titre'] ?? '') ?>">
      </div>

      <div class="form-row">
        <label>Description courte (optionnel)</label>
        <textarea name="description" placeholder="Sous-titre ou lieu…"><?= htmlspecialchars($edit_ev['description'] ?? '') ?></textarea>
      </div>

      <div class="form-dates">
        <div class="form-row">
          <label>Date de début</label>
          <input type="date" name="debut" required value="<?= htmlspecialchars($edit_ev['debut'] ?? $today) ?>">
        </div>
        <div class="form-row">
          <label>Date de fin</label>
          <input type="date" name="fin" required value="<?= htmlspecialchars($edit_ev['fin'] ?? $today) ?>">
        </div>
      </div>

      <div class="form-row">
        <label>Image QR code (JPG, PNG, WEBP)</label>
        <?php if (!empty($edit_ev['image'])): ?>
        <div style="margin-bottom:8px;display:flex;align-items:center;gap:10px">
          <img src="<?= htmlspecialchars($edit_ev['image']) ?>" style="width:60px;height:60px;object-fit:cover;border-radius:3px;border:1px solid var(--border)">
          <span style="font-size:12px;color:var(--muted2)">Image actuelle — uploadez-en une nouvelle pour la remplacer</span>
        </div>
        <?php endif; ?>
        <label class="upload-zone" for="img-input">
          <p>📎 Cliquez pour choisir un QR code ou une image</p>
        </label>
        <input type="file" id="img-input" name="image" accept=".jpg,.jpeg,.png,.gif,.webp" onchange="previewImg(this)">
        <div id="img-preview"><img id="img-prev-src" src="" alt="Aperçu"></div>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $edit_ev ? '💾 Enregistrer' : '✚ Créer' ?></button>
        <?php if ($edit_ev): ?>
        <a href="evenements_speciaux.php?admin" class="btn btn-secondary">Annuler</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <div class="section-title">Événements (<?= count($evs) ?>)</div>
  <div class="ev-list">
    <?php if (empty($evs)): ?>
    <div class="empty-state">Aucun événement spécial créé.</div>
    <?php else: ?>
    <?php foreach (array_reverse($evs) as $e):
      $actif = $e['debut'] <= $today && $e['fin'] >= $today;
    ?>
    <div class="ev-item <?= !$actif ? 'expired' : '' ?>">
      <div class="ev-info">
        <div class="ev-title">
          <?= htmlspecialchars($e['titre']) ?>
          <span class="<?= $actif ? 'badge-actif' : 'badge-expire' ?>"><?= $actif ? '● Actif' : 'Expiré' ?></span>
        </div>
        <div class="ev-dates">Du <?= htmlspecialchars($e['debut']) ?> au <?= htmlspecialchars($e['fin']) ?></div>
        <?php if (!empty($e['description'])): ?>
        <div class="ev-desc"><?= htmlspecialchars($e['description']) ?></div>
        <?php endif; ?>
      </div>
      <?php if (!empty($e['image'])): ?>
      <img src="<?= htmlspecialchars($e['image']) ?>" class="ev-qr" alt="QR">
      <?php endif; ?>
      <div class="ev-actions">
        <a href="evenements_speciaux.php?admin&edit=<?= urlencode($e['id']) ?>" class="btn-sm edit">Éditer</a>
        <a href="evenements_speciaux.php?admin&delete=<?= urlencode($e['id']) ?>&csrf=<?= urlencode(admin_csrf()) ?>" class="btn-sm del" onclick="return confirm('Supprimer cet événement ?')">Suppr.</a>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<script>
function previewImg(input) {
  if (!input.files || !input.files[0]) return;
  const reader = new FileReader();
  reader.onload = e => {
    document.getElementById('img-prev-src').src = e.target.result;
    document.getElementById('img-preview').style.display = 'block';
  };
  reader.readAsDataURL(input.files[0]);
}
</script>
</body>
</html>
