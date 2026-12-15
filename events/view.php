<?php
// ══════════════════════════════════════════════════════════════
//  view.php — Lecture publique d'un document + fichiers joints
// ══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../_config.php';
define('UPLOADS_DIR', CAL_DATA . '/uploads');

$token = preg_replace('/[^a-f0-9]/', '', is_string($_GET['t'] ?? null) ? $_GET['t'] : '');
$doc   = null;

if ($token !== '') {
    foreach (cal_json_lire(CAL_DATA . '/documents.json') as $d) {
        if (($d['id'] ?? '') === $token) { $doc = $d; break; }
    }
}
if (!$doc) http_response_code(404);

// Fichiers joints
$files = [];
if ($doc) {
    $dir = UPLOADS_DIR . '/' . $doc['id'];
    if (is_dir($dir)) {
        foreach (scandir($dir) as $f) {
            if ($f === '.' || $f === '..') continue;
            $path = $dir . '/' . $f;
            $ext  = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            $files[] = [
                'name'  => $f,
                'ext'   => $ext,
                'size'  => filesize($path),
                'url'   => '../' . cal_lien_fichier('uploads/' . $doc['id'] . '/' . $f),
                'isImg' => in_array($ext, ['jpg','jpeg','png','gif','webp']),
                'isPdf' => $ext === 'pdf',
            ];
        }
    }
}

function fmtSize(int $b): string {
    return $b > 1048576 ? round($b/1048576,1).' Mo' : round($b/1024).' Ko';
}
function rend(string $t): string {
    return nl2br(htmlspecialchars($t, ENT_QUOTES, 'UTF-8'));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="icon" type="image/png" href="../assets/icone-32.png"/>
<title><?= $doc ? htmlspecialchars($doc['titre']).' — Info Événement' : 'Document introuvable' ?></title>
<style>
:root {
  --bg:#0d0d0d; --surface:#111; --surface2:#161616;
  --border:#222; --border2:#2e2e2e;
  --text:#e8e8e8; --muted:#555; --muted2:#777;
  --blue:#4a9eff; --green:#3ddc84; --yellow:#ffd666;
  --font:'Courier New', Courier, monospace;
}
*,*::before,*::after { box-sizing:border-box; margin:0; padding:0; }
body {
  background:var(--bg); color:var(--text); font-family:var(--font);
  font-size:16px; line-height:1.7; min-height:100vh;
  display:flex; flex-direction:column; align-items:center;
  padding:28px 16px 60px;
}

.card {
  width:100%; max-width:700px;
  background:var(--surface);
  border:1px solid var(--border2);
  border-top:4px solid var(--yellow);
  border-radius:0 0 8px 8px;
  animation:fadein .35s ease;
}
@keyframes fadein { from{opacity:0;transform:translateY(8px)} to{opacity:1;transform:none} }

/* ── HEADER ── */
.card-header {
  padding:24px 28px 18px;
  border-bottom:1px solid var(--border);
  background:linear-gradient(135deg,#131300,#0d0d0d);
}
.card-label {
  font-size:10px; letter-spacing:.3em; text-transform:uppercase;
  color:var(--yellow); margin-bottom:10px; display:flex; align-items:center; gap:6px;
}
.card-label::before { content:''; display:inline-block; width:18px; height:2px; background:var(--yellow); }
.card-title { font-size:26px; font-weight:bold; letter-spacing:.02em; line-height:1.25; }
.card-meta { font-size:11px; color:var(--muted); margin-top:10px; letter-spacing:.05em; }
.card-meta span { color:var(--muted2); }

/* ── BODY ── */
.card-body {
  padding:26px 28px;
  font-size:15px; line-height:1.85;
  color:#d0d0d0;
  white-space:pre-wrap; word-break:break-word;
  border-bottom:1px solid var(--border);
}

/* ── FICHIERS ── */
.files-section { padding:20px 28px; }
.files-title {
  font-size:10px; letter-spacing:.25em; text-transform:uppercase;
  color:var(--muted); margin-bottom:14px;
  display:flex; align-items:center; gap:8px;
}
.files-title::after { content:''; flex:1; height:1px; background:var(--border); }

.files-grid { display:flex; flex-direction:column; gap:8px; }

/* Images en galerie */
.img-gallery { display:grid; grid-template-columns:repeat(auto-fill,minmax(140px,1fr)); gap:8px; margin-bottom:12px; }
.img-thumb {
  aspect-ratio:4/3; overflow:hidden; border-radius:4px;
  border:1px solid var(--border2); cursor:pointer;
  transition:border-color .2s, transform .15s;
  background:var(--surface2);
}
.img-thumb:hover { border-color:var(--blue); transform:scale(1.02); }
.img-thumb img { width:100%; height:100%; object-fit:cover; display:block; }

/* Autres fichiers */
.file-item {
  display:flex; align-items:center; gap:12px;
  background:var(--surface2); border:1px solid var(--border);
  border-radius:4px; padding:10px 14px;
  text-decoration:none; color:var(--text);
  transition:border-color .15s, background .15s;
}
.file-item:hover { border-color:var(--blue); background:#0a1a2a; }
.file-icon { font-size:22px; flex-shrink:0; }
.file-info { flex:1; min-width:0; }
.file-name { font-size:14px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.file-size { font-size:11px; color:var(--muted); margin-top:2px; }
.file-dl { font-size:11px; color:var(--blue); flex-shrink:0; }

/* ── LIGHTBOX ── */
#lightbox {
  display:none; position:fixed; inset:0; z-index:1000;
  background:rgba(0,0,0,.93); justify-content:center; align-items:center;
  cursor:pointer;
}
#lightbox.open { display:flex; }
#lightbox img { max-width:92vw; max-height:90vh; border-radius:4px; box-shadow:0 0 40px rgba(0,0,0,.8); }
#lb-close {
  position:fixed; top:16px; right:20px; color:#fff; font-size:28px;
  cursor:pointer; opacity:.7; font-family:var(--font); line-height:1;
}
#lb-close:hover { opacity:1; }

/* ── FOOTER ── */
.card-footer {
  padding:12px 28px;
  font-size:10px; color:var(--muted); letter-spacing:.12em; text-transform:uppercase;
  display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;
  background:var(--surface2); border-radius:0 0 8px 8px;
}
.live-dot {
  display:inline-block; width:6px; height:6px;
  background:var(--green); border-radius:50%; margin-right:5px; vertical-align:middle;
  animation:pulse 2.5s ease-in-out infinite;
}
@keyframes pulse { 0%,100%{box-shadow:0 0 0 0 rgba(61,220,132,.5)} 50%{box-shadow:0 0 0 5px rgba(61,220,132,0)} }

/* ── 404 ── */
.notfound { text-align:center; padding:60px 20px; color:var(--muted); }
.notfound .code { font-size:72px; font-weight:bold; color:#1a1a1a; letter-spacing:.1em; }
.notfound p { font-size:14px; margin-top:12px; color:var(--muted2); }

@media(max-width:480px) {
  .card-header,.card-body,.files-section { padding:16px; }
  .card-title { font-size:20px; }
  .img-gallery { grid-template-columns:repeat(auto-fill,minmax(110px,1fr)); }
}
</style>
</head>
<body>

<?php if ($doc): ?>

<div class="card">
  <div class="card-header">
    <div class="card-label">Info événement</div>
    <div class="card-title"><?= htmlspecialchars($doc['titre']) ?></div>
    <div class="card-meta">
      Publié le <span><?= htmlspecialchars($doc['created_at']) ?></span>
      <?php if (!empty($doc['updated_at'])): ?>
        &nbsp;·&nbsp; Mis à jour le <span><?= htmlspecialchars($doc['updated_at']) ?></span>
      <?php endif; ?>
    </div>
  </div>

  <div class="card-body"><?= rend($doc['contenu']) ?></div>

  <?php if (!empty($files)): ?>
  <div class="files-section">
    <div class="files-title">📎 Fichiers joints (<?= count($files) ?>)</div>

    <?php
    $imgs  = array_filter($files, fn($f) => $f['isImg']);
    $other = array_filter($files, fn($f) => !$f['isImg']);
    ?>

    <?php if (!empty($imgs)): ?>
    <div class="img-gallery">
      <?php foreach ($imgs as $f): ?>
      <div class="img-thumb" onclick="openLightbox('<?= htmlspecialchars($f['url']) ?>')">
        <img src="<?= htmlspecialchars($f['url']) ?>" alt="<?= htmlspecialchars($f['name']) ?>" loading="lazy">
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($other)): ?>
    <div class="files-grid">
      <?php foreach ($other as $f): ?>
      <a href="<?= htmlspecialchars($f['url']) ?>" target="_blank" class="file-item" download>
        <span class="file-icon"><?= $f['isPdf'] ? '📄' : '📎' ?></span>
        <div class="file-info">
          <div class="file-name"><?= htmlspecialchars($f['name']) ?></div>
          <div class="file-size"><?= fmtSize($f['size']) ?></div>
        </div>
        <span class="file-dl">⬇ Télécharger</span>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </div>
  <?php endif; ?>

  <div class="card-footer">
    <span><span class="live-dot"></span>Document toujours à jour</span>
    <span>Lecture seule · Accès public</span>
  </div>
</div>

<!-- LIGHTBOX -->
<div id="lightbox" onclick="closeLightbox()">
  <span id="lb-close" onclick="closeLightbox()">✕</span>
  <img id="lb-img" src="" alt="">
</div>

<script>
function openLightbox(src) {
  document.getElementById('lb-img').src = src;
  document.getElementById('lightbox').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeLightbox() {
  document.getElementById('lightbox').classList.remove('open');
  document.getElementById('lb-img').src = '';
  document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLightbox(); });
</script>

<?php else: ?>
<div class="notfound">
  <div class="code">404</div>
  <p>Ce document n'existe pas ou a été supprimé.</p>
</div>
<?php endif; ?>

</body>
</html>
