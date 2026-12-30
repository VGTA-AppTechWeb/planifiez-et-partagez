<?php
// ══════════════════════════════════════════════════════════════
//  events/index.php
//  Page unifiée : créer/éditer un document public + (optionnel)
//  l'afficher comme événement spécial sur le calendrier avec QR.
//
//  Emplacement : <racine-calendrier>/events/index.php
//  Accès : mot de passe de l'admin (voir ../_admin.php)
// ══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../_admin.php';
admin_exiger();

define('DOCS_FILE',     CAL_DATA . '/documents.json');
define('EVENTS_FILE',   CAL_DATA . '/evenements_speciaux.json');
define('UPLOADS_DIR',   CAL_DATA . '/uploads');
define('QR_DIR',        CAL_DATA . '/qr_speciaux');

// URL publique de base (pour générer les liens view.php imprimés dans les QR codes)
$base_url = cal_url_base() . 'events';

$authed = true;
foreach ([CAL_DATA, UPLOADS_DIR, QR_DIR] as $d) {
    if (!is_dir($d)) mkdir($d, 0750, true);
}

// ── HELPERS ───────────────────────────────────────────────────
function loadDocs(): array { return cal_json_lire(DOCS_FILE); }
function loadEvents(): array { return cal_json_lire(EVENTS_FILE); }
function getDocFiles(string $id): array {
    $dir = UPLOADS_DIR . '/' . $id;
    if ($id === '' || !is_dir($dir)) return [];
    $files = [];
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') continue;
        $path = $dir . '/' . $f;
        $files[] = [
            'name' => $f,
            'size' => filesize($path),
            'url'  => '../' . cal_lien_fichier('uploads/' . $id . '/' . $f),
        ];
    }
    return $files;
}
/** Supprime l'image QR de l'événement lié à un doc et retire l'événement. */
function retirerEvenement(string $id): void {
    cal_json_maj(EVENTS_FILE, function (&$evs) use ($id) {
        foreach ($evs as $e) {
            if (($e['doc_id'] ?? '') === $id && !empty($e['image'])) {
                $f = QR_DIR . '/' . basename($e['image']);
                if (is_file($f)) unlink($f);
            }
        }
        $evs = array_values(array_filter($evs, fn($e) => ($e['doc_id'] ?? '') !== $id));
    });
}
$get = fn($k) => preg_replace('/[^a-f0-9]/', '', is_string($_GET[$k] ?? null) ? $_GET[$k] : '');

// ── ACTIONS ADMIN ─────────────────────────────────────────────

// Supprimer un doc (avec ses fichiers joints et son événement)
if (isset($_GET['delete'])) {
    admin_csrf_verifier();
    $id = $get('delete');
    if ($id !== '') {
        cal_json_maj(DOCS_FILE, function (&$docs) use ($id) {
            $docs = array_values(array_filter($docs, fn($d) => ($d['id'] ?? '') !== $id));
        });
        $dir = UPLOADS_DIR . '/' . $id;
        if (is_dir($dir)) { array_map('unlink', glob("$dir/*")); rmdir($dir); }
        retirerEvenement($id);
    }
    header('Location: index.php'); exit;
}

// Supprimer un fichier joint
if (isset($_GET['delfile'], $_GET['docid'])) {
    admin_csrf_verifier();
    $docid = $get('docid');
    $file  = basename(is_string($_GET['delfile']) ? $_GET['delfile'] : '');
    $path  = UPLOADS_DIR . '/' . $docid . '/' . $file;
    if ($docid !== '' && $file !== '' && is_file($path)) unlink($path);
    header('Location: index.php?edit=' . $docid . '#files'); exit;
}

// Retirer l'événement spécial lié à un doc (détacher du calendrier)
if (isset($_GET['detach'])) {
    admin_csrf_verifier();
    $id = $get('detach');
    if ($id !== '') retirerEvenement($id);
    header('Location: index.php?edit=' . $id); exit;
}

// ── MODE ÉDITION ──────────────────────────────────────────────
$edit_doc   = null;
$edit_files = [];
$linked_ev  = null; // événement spécial lié à ce doc

if (isset($_GET['edit'])) {
    $eid = $get('edit');
    foreach (loadDocs() as $d) {
        if ($d['id'] === $eid) { $edit_doc = $d; break; }
    }
    if ($edit_doc) {
        $edit_files = getDocFiles($edit_doc['id']);
        foreach (loadEvents() as $e) {
            if (($e['doc_id'] ?? '') === $edit_doc['id']) { $linked_ev = $e; break; }
        }
    }
}

$docs  = loadDocs();
$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<link rel="icon" type="image/png" href="../assets/icone-32.png"/>
<link rel="apple-touch-icon" href="../assets/icone-180.png"/>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Événements — Planifiez &amp; Partagez</title>
<style>
/* ── RESET & VARS ── */
:root {
  --bg:#0d0d0d; --surface:#161616; --surface2:#1e1e1e; --surface3:#252525;
  --border:#2a2a2a; --border2:#333; --border3:#3d3d3d;
  --text:#e8e8e8; --muted:#666; --muted2:#888;
  --blue:#4a9eff; --green:#3ddc84; --red:#ff5555;
  --orange:#ffaa44; --yellow:#ffd666;
  --font:'Courier New', Courier, monospace;
  --radius:4px;
}
*,*::before,*::after { box-sizing:border-box; margin:0; padding:0; }
body { background:var(--bg); color:var(--text); font-family:var(--font); font-size:15px; line-height:1.6; min-height:100vh; padding:20px 16px 80px; }

/* ── LOCKSCREEN ── */
#lockscreen { display:none; position:fixed; inset:0; background:var(--bg); z-index:9999; justify-content:center; align-items:center; flex-direction:column; gap:18px; }
#lockscreen.visible { display:flex; }
#lock-icon { font-size:52px; }
#lockscreen h1 { color:var(--muted); font-size:11px; letter-spacing:.3em; text-transform:uppercase; }
#pw-form { display:flex; gap:8px; }
#pw-input { background:var(--surface); border:1px solid var(--border); color:var(--text); font-family:var(--font); font-size:18px; padding:10px 14px; border-radius:var(--radius); width:200px; outline:none; letter-spacing:.1em; transition:border-color .15s; }
#pw-input:focus { border-color:var(--blue); }
#pw-btn { background:var(--blue); color:#000; border:none; font-family:var(--font); font-size:13px; font-weight:bold; padding:10px 16px; border-radius:var(--radius); cursor:pointer; }
#pw-error { color:var(--red); font-size:12px; min-height:16px; }

/* ── APP ── */
#app { display:none; max-width:820px; margin:0 auto; }
#app.visible { display:block; animation:fadein .2s ease; }
@keyframes fadein { from{opacity:0} to{opacity:1} }

header { display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border); padding-bottom:14px; margin-bottom:28px; flex-wrap:wrap; gap:8px; }
header h1 { font-size:19px; letter-spacing:.08em; color:var(--blue); }
header .sub { font-size:11px; color:var(--muted); letter-spacing:.15em; text-transform:uppercase; margin-top:3px; }
.logout-btn { font-size:11px; color:var(--muted); text-decoration:none; border:1px solid var(--border); padding:4px 10px; border-radius:var(--radius); transition:all .15s; }
.logout-btn:hover { color:var(--text); border-color:var(--muted); }

.section-title { font-size:10px; letter-spacing:.25em; text-transform:uppercase; color:var(--muted); border-bottom:1px solid var(--border); padding-bottom:5px; margin:26px 0 16px; display:flex; align-items:center; gap:8px; }
.section-title::after { content:''; flex:1; height:1px; background:var(--border); }

/* ── FORM ── */
.form-card { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius); padding:22px; }
.form-row { margin-bottom:15px; }
label { display:block; font-size:10px; letter-spacing:.18em; text-transform:uppercase; color:var(--muted); margin-bottom:6px; }
input[type=text], input[type=date], textarea {
  width:100%; background:var(--bg); border:1px solid var(--border); color:var(--text);
  font-family:var(--font); font-size:14px; padding:9px 12px; border-radius:var(--radius);
  outline:none; transition:border-color .15s;
}
input[type=text]:focus, input[type=date]:focus, textarea:focus { border-color:var(--blue); }
textarea { min-height:160px; resize:vertical; line-height:1.75; }
.form-actions { display:flex; gap:10px; margin-top:20px; flex-wrap:wrap; }

/* ── TOGGLE SPÉCIAL ── */
.special-toggle {
  margin-top:20px; padding:16px;
  background:linear-gradient(135deg,#151000,#0d0d0d);
  border:1px solid #3a2a00; border-radius:var(--radius);
  transition:all .2s;
}
.special-toggle.active {
  border-color:#5a4500;
  box-shadow: 0 0 0 1px #3a2a00;
}
.toggle-header {
  display:flex; align-items:center; gap:12px; cursor:pointer; user-select:none;
}
.toggle-header input[type=checkbox] { width:18px; height:18px; accent-color:var(--yellow); cursor:pointer; flex-shrink:0; }
.toggle-label { font-size:14px; font-weight:bold; color:var(--yellow); }
.toggle-sub { font-size:11px; color:#806020; margin-top:2px; }
.special-fields { display:none; margin-top:16px; padding-top:16px; border-top:1px solid #2a1e00; }
.special-fields.open { display:block; }
.form-dates { display:flex; gap:10px; flex-wrap:wrap; }
.form-dates .form-row { flex:1; min-width:130px; }

/* ── STATUT SPÉCIAL EXISTANT ── */
.linked-ev-box {
  margin-top:16px; padding:14px 16px;
  background:#0a1500; border:1px solid #1a3a10;
  border-left:4px solid var(--green); border-radius:0 var(--radius) var(--radius) 0;
  display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
}
.linked-ev-info { flex:1; }
.linked-ev-title { font-size:13px; font-weight:bold; color:var(--green); }
.linked-ev-dates { font-size:11px; color:#3a7a30; margin-top:2px; }
.linked-ev-actions { display:flex; gap:8px; }

/* ── BTNS ── */
.btn { font-family:var(--font); font-size:13px; font-weight:bold; padding:9px 18px; border-radius:var(--radius); border:none; cursor:pointer; letter-spacing:.08em; text-transform:uppercase; transition:opacity .15s; text-decoration:none; display:inline-block; }
.btn:hover { opacity:.85; }
.btn-primary { background:var(--blue); color:#000; }
.btn-yellow  { background:var(--yellow); color:#000; }
.btn-secondary { background:var(--surface2); color:var(--text); border:1px solid var(--border); }
.btn-sm { font-family:var(--font); font-size:11px; padding:4px 9px; border-radius:3px; border:1px solid var(--border); cursor:pointer; letter-spacing:.06em; text-transform:uppercase; background:none; color:var(--muted); transition:all .15s; text-decoration:none; display:inline-block; }
.btn-sm:hover { color:var(--text); border-color:var(--muted); }
.btn-sm.edit  { color:var(--blue); border-color:#1a3a6a; }
.btn-sm.edit:hover  { background:#0a1f3a; }
.btn-sm.del   { color:var(--red); border-color:#4a1a1a; }
.btn-sm.del:hover   { background:#2d0a0a; }
.btn-sm.view  { color:var(--green); border-color:#1a4a2a; }
.btn-sm.view:hover  { background:#0a2a14; }
.btn-sm.detach { color:var(--orange); border-color:#4a2a00; }
.btn-sm.detach:hover { background:#2a1500; }

/* ── QR PREVIEW ── */
#qr-preview { display:none; margin-top:18px; padding:18px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); text-align:center; }
#qr-preview.visible { display:block; }
#qr-img { margin:10px auto; display:block; border-radius:var(--radius); width:160px; height:160px; }
.qr-url-box { font-size:11px; color:var(--muted); word-break:break-all; margin-bottom:10px; }
.qr-url-box span { color:var(--blue); }
.qr-actions { display:flex; gap:10px; justify-content:center; flex-wrap:wrap; margin-top:10px; }

/* ── UPLOAD ── */
.upload-zone { border:2px dashed var(--border2); border-radius:var(--radius); padding:20px 16px; text-align:center; cursor:pointer; transition:all .2s; margin-top:8px; }
.upload-zone:hover, .upload-zone.drag { border-color:var(--blue); background:#0a1a2a; }
.upload-zone p { color:var(--muted); font-size:13px; }
.upload-zone .hint { font-size:11px; color:var(--muted2); margin-top:4px; }
#file-input { display:none; }
.upload-progress { margin-top:10px; display:none; }
.upload-progress.visible { display:block; }
.prog-bar-wrap { background:var(--surface2); border-radius:3px; height:6px; margin-top:6px; overflow:hidden; }
.prog-bar { height:100%; background:var(--blue); width:0; transition:width .3s; border-radius:3px; }
.prog-label { font-size:12px; color:var(--muted); margin-top:4px; }
#upload-items { margin-top:8px; display:flex; flex-direction:column; gap:4px; }
.upload-item { font-size:12px; color:var(--muted); padding:4px 8px; background:var(--surface2); border-radius:3px; display:flex; justify-content:space-between; }
.upload-item.ok  { color:var(--green); }
.upload-item.err { color:var(--red); }

/* ── FICHIERS JOINTS ── */
.files-grid { display:flex; flex-direction:column; gap:6px; margin-top:10px; }
.file-item { display:flex; align-items:center; gap:10px; background:var(--bg); border:1px solid var(--border); border-radius:3px; padding:8px 12px; }
.file-icon { font-size:20px; flex-shrink:0; }
.file-info { flex:1; min-width:0; }
.file-name { font-size:14px; color:var(--text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.file-size { font-size:11px; color:var(--muted); margin-top:1px; }
.file-thumb { width:52px; height:42px; object-fit:cover; border-radius:3px; flex-shrink:0; border:1px solid var(--border); }
.file-actions { display:flex; gap:6px; flex-shrink:0; }

/* ── LISTE DOCS ── */
.doc-list { display:flex; flex-direction:column; gap:10px; }
.doc-item { background:var(--surface); border:1px solid var(--border); border-left:4px solid var(--blue); border-radius:0 var(--radius) var(--radius) 0; padding:14px 16px; display:flex; align-items:flex-start; justify-content:space-between; gap:12px; flex-wrap:wrap; }
.doc-item.has-special { border-left-color:var(--yellow); }
.doc-item-info { flex:1 1 220px; min-width:0; }
.doc-item-title { font-size:16px; font-weight:bold; color:var(--text); margin-bottom:4px; }
.doc-item-meta { font-size:11px; color:var(--muted); }
.doc-item-meta span { color:var(--muted2); }
.doc-item-actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
.badge-cal { font-size:10px; padding:1px 7px; border-radius:10px; background:#1a1500; color:var(--yellow); border:1px solid #3a2a00; margin-left:4px; }
.badge-cal-off { font-size:10px; padding:1px 7px; border-radius:10px; background:var(--surface2); color:var(--muted); border:1px solid var(--border); margin-left:4px; }
.empty-state { color:var(--muted); text-align:center; padding:30px; border:1px dashed var(--border); border-radius:var(--radius); font-size:13px; }
.edit-banner { background:#0a1a2a; border:1px solid #1a3a5a; border-left:4px solid var(--blue); border-radius:0 var(--radius) var(--radius) 0; padding:10px 14px; margin-bottom:16px; font-size:13px; color:var(--blue); display:flex; justify-content:space-between; align-items:center; }

/* ── NOTIF ── */
.notif { position:fixed; top:16px; right:16px; z-index:1000; background:var(--green); color:#000; font-family:var(--font); font-size:13px; font-weight:bold; padding:10px 18px; border-radius:3px; letter-spacing:.08em; opacity:0; transition:opacity .3s; pointer-events:none; }
.notif.show { opacity:1; }
</style>
</head>
<body>

<!-- ══ LOCKSCREEN ══ -->
<div id="app" <?= $authed ? 'class="visible"' : '' ?>>

  <header>
    <div>
      <h1>📄 Gestion des événements</h1>
      <div class="sub">Documents publics · QR codes sur l'écran</div>
    </div>
    <span><a href="../admin/" class="logout-btn">⚙️ Admin</a>
    <?php if (admin_lien_deconnexion()): ?><a href="<?= e(admin_lien_deconnexion('../admin/')) ?>" class="logout-btn">Déconnexion</a><?php endif; ?></span>
  </header>

  <!-- ═══ FORMULAIRE ═══ -->
  <div class="section-title"><?= $edit_doc ? '✏️ Modifier' : '＋ Nouveau document' ?></div>

  <?php if ($edit_doc): ?>
  <div class="edit-banner">
    <span>Mode édition : <strong><?= htmlspecialchars($edit_doc['titre']) ?></strong></span>
    <a href="index.php" class="btn-sm">✕ Annuler</a>
  </div>
  <?php endif; ?>

  <div class="form-card">
    <form id="doc-form">
      <input type="hidden" id="doc-id" value="<?= htmlspecialchars($edit_doc['id'] ?? '') ?>">

      <div class="form-row">
        <label for="titre">Titre de l'événement</label>
        <input type="text" id="titre" placeholder="Forum des associations 2025…"
               value="<?= htmlspecialchars($edit_doc['titre'] ?? '') ?>" required>
      </div>

      <div class="form-row">
        <label for="contenu">Contenu (lieu, horaires, programme, contacts…)</label>
        <textarea id="contenu" placeholder="Toutes les infos utiles…"><?= htmlspecialchars($edit_doc['contenu'] ?? '') ?></textarea>
      </div>

      <!-- ── BLOC ÉVÉNEMENT SPÉCIAL ── -->
      <?php if ($linked_ev): ?>
      <!-- Déjà lié au calendrier -->
      <div class="linked-ev-box">
        <div class="linked-ev-info">
          <div class="linked-ev-title">⭐ Visible sur le calendrier</div>
          <div class="linked-ev-dates">
            Du <?= htmlspecialchars($linked_ev['debut']) ?> au <?= htmlspecialchars($linked_ev['fin']) ?>
            <?php $actif = $linked_ev['debut'] <= $today && $linked_ev['fin'] >= $today; ?>
            — <span style="color:<?= $actif ? 'var(--green)' : 'var(--muted)' ?>"><?= $actif ? '● Actif aujourd\'hui' : 'Inactif (hors période)' ?></span>
          </div>
        </div>
        <div class="linked-ev-actions">
          <a href="index.php?detach=<?= urlencode($edit_doc['id']) ?>&csrf=<?= urlencode(admin_csrf()) ?>"
             class="btn-sm detach"
             onclick="return confirm('Retirer cet événement du calendrier ?')">↗ Détacher</a>
        </div>
      </div>
      <!-- Formulaire pour modifier les dates / re-générer -->
      <div class="special-toggle active" style="margin-top:12px">
        <div class="toggle-header">
          <input type="checkbox" id="special-cb" name="sur_calendrier" value="1" checked>
          <div>
            <div class="toggle-label">⭐ Mettre à jour l'événement sur le calendrier</div>
            <div class="toggle-sub">Cochez pour modifier les dates ou regénérer le QR</div>
          </div>
        </div>
        <div class="special-fields open" id="special-fields">
          <div class="form-dates">
            <div class="form-row">
              <label>Date de début</label>
              <input type="date" id="debut" value="<?= htmlspecialchars($linked_ev['debut']) ?>">
            </div>
            <div class="form-row">
              <label>Date de fin</label>
              <input type="date" id="fin" value="<?= htmlspecialchars($linked_ev['fin']) ?>">
            </div>
          </div>
          <div class="form-row" style="margin-top:4px">
            <label>Description courte (optionnel — sous-titre sur le calendrier)</label>
            <input type="text" id="sp-desc" placeholder="Lieu, thème…"
                   value="<?= htmlspecialchars($linked_ev['description'] ?? '') ?>">
          </div>
        </div>
      </div>

      <?php else: ?>
      <!-- Pas encore lié -->
      <div class="special-toggle" id="special-toggle">
        <div class="toggle-header">
          <input type="checkbox" id="special-cb" name="sur_calendrier" value="1"
                 onchange="toggleSpecial()">
          <div>
            <div class="toggle-label">⭐ Afficher aussi sur le calendrier</div>
            <div class="toggle-sub">Génère automatiquement un QR code pointant vers ce document</div>
          </div>
        </div>
        <div class="special-fields" id="special-fields">
          <div class="form-dates">
            <div class="form-row">
              <label>Date de début</label>
              <input type="date" id="debut" value="<?= $today ?>">
            </div>
            <div class="form-row">
              <label>Date de fin</label>
              <input type="date" id="fin" value="<?= $today ?>">
            </div>
          </div>
          <div class="form-row" style="margin-top:4px">
            <label>Description courte (optionnel)</label>
            <input type="text" id="sp-desc" placeholder="Lieu, thème…">
          </div>
        </div>
      </div>
      <?php endif; ?>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary" id="save-btn">
          <?= $edit_doc ? '💾 Enregistrer' : '✚ Créer' ?>
        </button>
        <?php if ($edit_doc): ?>
        <a href="index.php" class="btn btn-secondary">Annuler</a>
        <?php endif; ?>
      </div>
    </form>

    <!-- QR CODE affiché après save -->
    <div id="qr-preview">
      <div style="font-size:10px;letter-spacing:.2em;text-transform:uppercase;color:var(--yellow);margin-bottom:8px">QR Code généré</div>
      <img id="qr-img" src="" alt="QR Code">
      <div class="qr-url-box">Lien public : <span id="qr-url-text"></span></div>
      <div class="qr-actions">
        <button class="btn btn-secondary" onclick="downloadQR()">⬇ Télécharger</button>
        <button class="btn btn-secondary" onclick="copyUrl()">📋 Copier le lien</button>
      </div>
    </div>

    <!-- FICHIERS JOINTS (mode édition seulement) -->
    <?php if ($edit_doc): ?>
    <div id="files" style="margin-top:26px">
      <div class="section-title" style="margin-top:0">📎 Fichiers joints (<?= count($edit_files) ?>)</div>

      <?php if (!empty($edit_files)): ?>
      <div class="files-grid">
        <?php foreach ($edit_files as $f):
          $ext   = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
          $isImg = in_array($ext, ['jpg','jpeg','png','gif','webp']);
          $icon  = $isImg ? '🖼️' : ($ext === 'pdf' ? '📄' : '📎');
          $sizeStr = $f['size'] > 1048576 ? round($f['size']/1048576, 1).' Mo' : round($f['size']/1024).' Ko';
        ?>
        <div class="file-item">
          <?php if ($isImg): ?>
          <img src="<?= htmlspecialchars($f['url']) ?>" class="file-thumb" alt="">
          <?php else: ?>
          <span class="file-icon"><?= $icon ?></span>
          <?php endif; ?>
          <div class="file-info">
            <div class="file-name"><?= htmlspecialchars($f['name']) ?></div>
            <div class="file-size"><?= $sizeStr ?></div>
          </div>
          <div class="file-actions">
            <a href="<?= htmlspecialchars($f['url']) ?>" target="_blank" class="btn-sm view">Voir</a>
            <a href="index.php?delfile=<?= urlencode($f['name']) ?>&docid=<?= urlencode($edit_doc['id']) ?>&csrf=<?= urlencode(admin_csrf()) ?>"
               class="btn-sm del" onclick="return confirm('Supprimer ce fichier ?')">Suppr.</a>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <div class="empty-state" style="padding:14px">Aucun fichier joint pour l'instant.</div>
      <?php endif; ?>

      <div style="margin-top:14px">
        <label>Ajouter des fichiers</label>
        <div class="upload-zone" id="upload-zone" onclick="document.getElementById('file-input').click()">
          <p>📎 Cliquez ou glissez-déposez vos fichiers ici</p>
          <p class="hint">JPG, PNG, GIF, WEBP, PDF — 10 Mo max</p>
        </div>
        <input type="file" id="file-input" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf">
        <div class="upload-progress" id="upload-progress">
          <div class="prog-bar-wrap"><div class="prog-bar" id="prog-bar"></div></div>
          <div class="prog-label" id="prog-label">Envoi en cours…</div>
        </div>
        <div id="upload-items"></div>
      </div>
    </div>
    <?php else: ?>
    <div style="margin-top:14px;padding:12px;background:var(--bg);border:1px solid var(--border);border-radius:var(--radius);font-size:12px;color:var(--muted)">
      💡 Créez d'abord le document, puis éditez-le pour ajouter des fichiers joints.
    </div>
    <?php endif; ?>
  </div>

  <!-- ═══ LISTE DOCUMENTS ═══ -->
  <div class="section-title">Documents (<?= count($docs) ?>)</div>
  <div class="doc-list">
    <?php if (empty($docs)): ?>
    <div class="empty-state">Aucun document créé.</div>
    <?php else:
      $evs_map = [];
      foreach (loadEvents() as $e) {
          if (!empty($e['doc_id'])) $evs_map[$e['doc_id']] = $e;
      }
      foreach (array_reverse($docs) as $d):
        $nf  = count(getDocFiles($d['id']));
        $lev = $evs_map[$d['id']] ?? null;
        $actif = $lev && $lev['debut'] <= $today && $lev['fin'] >= $today;
    ?>
    <div class="doc-item <?= $lev ? 'has-special' : '' ?>">
      <div class="doc-item-info">
        <div class="doc-item-title">
          <?= htmlspecialchars($d['titre']) ?>
          <?php if ($lev): ?>
            <span class="<?= $actif ? 'badge-cal' : 'badge-cal-off' ?>">
              <?= $actif ? '⭐ Calendrier' : '⭐ Expiré' ?>
            </span>
          <?php endif; ?>
        </div>
        <div class="doc-item-meta">
          Créé le <span><?= htmlspecialchars($d['created_at']) ?></span>
          <?php if (!empty($d['updated_at'])): ?> · Modifié <span><?= htmlspecialchars($d['updated_at']) ?></span><?php endif; ?>
          <?php if ($nf > 0): ?> · <span><?= $nf ?> fichier<?= $nf>1?'s':'' ?></span><?php endif; ?>
          <?php if ($lev): ?> · <span style="color:#6a5020">Du <?= htmlspecialchars($lev['debut'] ?? '') ?> au <?= htmlspecialchars($lev['fin'] ?? '') ?></span><?php endif; ?>
        </div>
      </div>
      <div class="doc-item-actions">
        <button class="btn-sm" onclick="showQRFor('<?= htmlspecialchars($d['id']) ?>')">QR</button>
        <a href="view.php?t=<?= urlencode($d['id']) ?>" target="_blank" class="btn-sm view">Voir</a>
        <a href="index.php?edit=<?= urlencode($d['id']) ?>" class="btn-sm edit">Éditer</a>
        <a href="index.php?delete=<?= urlencode($d['id']) ?>&csrf=<?= urlencode(admin_csrf()) ?>"
           class="btn-sm del"
           onclick="return confirm('Supprimer ce document<?= $lev ? ' et le retirer du calendrier' : '' ?> ?')">Suppr.</a>
      </div>
    </div>
    <?php endforeach; endif; ?>
  </div>

</div><!-- #app -->

<div class="notif" id="notif"></div>

<script src="../assets/qrcode.min.js"></script>
<script>
const CSRF        = <?= json_encode(admin_csrf()) ?>;
const BASE_URL    = <?= json_encode(rtrim($base_url, '/')) ?>;
let lastSavedId   = <?= json_encode($edit_doc ? $edit_doc['id'] : null) ?>;
const EDIT_MODE   = <?= json_encode((bool)$edit_doc) ?>;
const DOC_ID_EDIT = <?= json_encode($edit_doc ? $edit_doc['id'] : null) ?>;

// ── Afficher QR si mode édition ──
<?php if ($edit_doc): ?>
window.addEventListener('DOMContentLoaded', () => afficherQR(<?= json_encode($edit_doc['id']) ?>));
<?php endif; ?>

// ── Toggle bloc spécial ──
function toggleSpecial() {
  const cb  = document.getElementById('special-cb');
  const box = document.getElementById('special-toggle');
  const fld = document.getElementById('special-fields');
  if (!cb || !fld) return;
  fld.classList.toggle('open', cb.checked);
  box.classList.toggle('active', cb.checked);
}

// ── SAUVEGARDE ──
document.getElementById('doc-form').addEventListener('submit', async function(e) {
  e.preventDefault();

  const titre   = document.getElementById('titre').value.trim();
  const contenu = document.getElementById('contenu').value.trim();
  const id      = document.getElementById('doc-id').value;
  if (!titre) { alert('Le titre est obligatoire.'); return; }

  const surCal = document.getElementById('special-cb')?.checked ?? false;
  const debut  = document.getElementById('debut')?.value  ?? '';
  const fin    = document.getElementById('fin')?.value    ?? '';
  const spDesc = document.getElementById('sp-desc')?.value.trim() ?? '';

  const btn = document.getElementById('save-btn');
  btn.textContent = '⏳…'; btn.disabled = true;

  try {
    // 1. Sauvegarder le document
    const r = await fetch('doc_save.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': CSRF },
      body: JSON.stringify({ titre, contenu, id })
    });
    const data = await r.json();
    if (!data.ok) throw new Error(data.error || 'Erreur sauvegarde');

    lastSavedId = data.id;
    afficherQR(data.id);

    // 2. Si événement spécial demandé → appel PHP pour sauvegarder
    if (surCal && debut && fin) {
      const r2 = await fetch('save_special.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF': CSRF },
        body: JSON.stringify({
          doc_id: data.id,
          titre,
          description: spDesc,
          debut,
          fin,
          qr_png: qrPng(BASE_URL + '/view.php?t=' + encodeURIComponent(data.id))
        })
      });
      const d2 = await r2.json();
      if (!d2.ok) throw new Error(d2.error || 'Erreur événement spécial');
      showNotif('✓ Sauvegardé + ajouté au calendrier !');
    } else {
      showNotif('✓ Document sauvegardé !');
    }

    // Redirection après création
    if (!id) setTimeout(() => location.href = 'index.php?edit=' + data.id, 1200);

  } catch(err) {
    alert('Erreur : ' + err.message);
  } finally {
    btn.textContent = id ? '💾 Enregistrer' : '✚ Créer';
    btn.disabled = false;
  }
});

// ── QR CODE (dessiné dans le navigateur par assets/qrcode.min.js, aucun service extérieur) ──
// Image PNG 300×300 noir sur blanc avec marge, enregistrée par save_special.php pour l'écran
function qrPng(url) {
  const tmp = document.createElement('div');
  new QRCode(tmp, { text: url, width: 280, height: 280, colorDark: '#000000', colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.H });
  const src = tmp.querySelector('canvas');
  if (!src) return '';
  const c = document.createElement('canvas'); c.width = c.height = 300;
  const ctx = c.getContext('2d');
  ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, 300, 300); ctx.drawImage(src, 10, 10);
  return c.toDataURL('image/png');
}

let qrGenerated = false;
function afficherQR(id) {
  const url = BASE_URL + '/view.php?t=' + encodeURIComponent(id);
  document.getElementById('qr-url-text').textContent = url;
  const tmp = document.createElement('div');
  new QRCode(tmp, {
    text: url, width: 160, height: 160,
    colorDark: '#e8e8e8', colorLight: '#0d0d0d',
    correctLevel: QRCode.CorrectLevel.H
  });
  setTimeout(() => {
    const img = tmp.querySelector('img');
    const target = document.getElementById('qr-img');
    if (img) { target.src = img.src; target.style.display = 'block'; }
    document.getElementById('qr-preview').classList.add('visible');
  }, 100);
}

function showQRFor(id) {
  lastSavedId = id;
  window.scrollTo({ top: 0, behavior: 'smooth' });
  afficherQR(id);
}

function downloadQR() {
  const img = document.getElementById('qr-img');
  if (!img?.src) return;
  const a = document.createElement('a');
  a.href = img.src;
  a.download = 'qr-' + (lastSavedId || 'doc') + '.png';
  a.click();
}
function copyUrl() {
  navigator.clipboard.writeText(document.getElementById('qr-url-text').textContent)
    .then(() => showNotif('✓ Lien copié !'));
}

// ── UPLOAD FICHIERS ──
<?php if ($edit_doc): ?>
const DOC_ID = <?= json_encode($edit_doc['id']) ?>;
const uploadZone = document.getElementById('upload-zone');
const fileInput  = document.getElementById('file-input');

uploadZone?.addEventListener('dragover', e => { e.preventDefault(); uploadZone.classList.add('drag'); });
uploadZone?.addEventListener('dragleave', () => uploadZone.classList.remove('drag'));
uploadZone?.addEventListener('drop', e => { e.preventDefault(); uploadZone.classList.remove('drag'); uploadFiles(e.dataTransfer.files); });
fileInput?.addEventListener('change', () => uploadFiles(fileInput.files));

async function uploadFiles(fileList) {
  if (!fileList?.length) return;
  const items = document.getElementById('upload-items');
  const prog  = document.getElementById('upload-progress');
  const bar   = document.getElementById('prog-bar');
  const lbl   = document.getElementById('prog-label');
  items.innerHTML = '';
  prog.classList.add('visible');
  let done = 0;
  for (const file of fileList) {
    const item = document.createElement('div');
    item.className = 'upload-item';
    item.textContent = '⏳ ' + file.name;
    items.appendChild(item);
    try {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('doc_id', DOC_ID);
      const r = await fetch('doc_upload.php', { method:'POST', body:fd, headers:{ 'X-CSRF': CSRF } });
      const d = await r.json();
      if (!d.ok) throw new Error(d.error || 'Erreur');
      item.className = 'upload-item ok';
      item.textContent = '✓ ' + file.name;
    } catch(err) {
      item.className = 'upload-item err';
      item.textContent = '✗ ' + file.name + ' — ' + err.message;
    }
    done++;
    bar.style.width = Math.round(done / fileList.length * 100) + '%';
    lbl.textContent = done + ' / ' + fileList.length + ' fichier(s) traité(s)';
  }
  lbl.textContent = '✓ Terminé — rechargement…';
  setTimeout(() => location.href = 'index.php?edit=' + DOC_ID + '#files', 1000);
}
<?php endif; ?>

function showNotif(msg) {
  const n = document.getElementById('notif');
  n.textContent = msg; n.classList.add('show');
  setTimeout(() => n.classList.remove('show'), 2800);
}
</script>
</body>
</html>

