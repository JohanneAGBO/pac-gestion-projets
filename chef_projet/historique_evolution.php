<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'chef_projet') {
    header('Location: ../auth/login.php');
    exit();
}

$id_chef_connecte      = $_SESSION['id'] ?? null;
$id_projet             = $_GET['id_projet'] ?? null;
$projet                = null;
$liste_projets         = [];
$historique_evolutions = [];
$docs_par_evolution    = [];

try {
    $stmt_liste = $pdo->prepare("SELECT id, code_projet, titre FROM projets WHERE id_chef_projet = :id_chef ORDER BY id DESC");
    $stmt_liste->execute(['id_chef' => $id_chef_connecte]);
    $liste_projets = $stmt_liste->fetchAll();
} catch (Exception $e) { $message_erreur = "Erreur liste : " . $e->getMessage(); }

if ($id_projet) {
    try {
        $stmt_p = $pdo->prepare("SELECT id, titre, code_projet FROM projets WHERE id = :id");
        $stmt_p->execute(['id' => $id_projet]);
        $projet = $stmt_p->fetch();

        // Sélectionne aussi l'id pour lier les documents
        $stmt_h = $pdo->prepare("SELECT id, pourcentage_avancement, statut, etape_actuelle,
                                        description_evolution, date_mise_a_jour, difficultes_rencontrees
                                 FROM evolution_projets WHERE id_projet = :id_p ORDER BY date_mise_a_jour DESC");
        $stmt_h->execute(['id_p' => $id_projet]);
        $historique_evolutions = $stmt_h->fetchAll();

        // Chargement des documents en une seule requête, groupés par id_evolution
        if (!empty($historique_evolutions)) {
            try {
                $stmt_docs = $pdo->prepare("SELECT id, id_evolution, type_doc, nom_fichier, nom_original, date_upload
                                            FROM evolution_documents WHERE id_projet = :id_p ORDER BY date_upload ASC");
                $stmt_docs->execute(['id_p' => $id_projet]);
                foreach ($stmt_docs->fetchAll() as $doc) {
                    $docs_par_evolution[$doc['id_evolution']][] = $doc;
                }
            } catch (Exception $e) { /* table pas encore créée — ok */ }
        }

    } catch (Exception $e) { $message_erreur = "Erreur historique : " . $e->getMessage(); }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historique des Évolutions | DSI PAC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=3">
    <link rel="stylesheet" href="../assets/css/sidebar.css?v=3">
    <style>
    .gallery-thumb {
        width: 76px; height: 76px;
        object-fit: cover;
        border-radius: var(--r-sm);
        border: 2px solid var(--c-200);
        cursor: pointer;
        transition: transform .18s, border-color .18s;
    }
    .gallery-thumb:hover { transform: scale(1.08); border-color: var(--c-primary); }

    .doc-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: var(--r-sm);
        border: 1px solid var(--c-200);
        background: var(--c-50);
        font-size: 0.8125rem;
        color: var(--t-secondary);
        text-decoration: none;
        font-weight: 500;
        transition: background .15s, border-color .15s, color .15s;
    }
    .doc-link:hover { background: var(--c-primary-bg); border-color: var(--c-primary); color: var(--c-primary); }

    /* Lightbox minimaliste */
    #lightbox { display:none; position:fixed; inset:0; z-index:1200; background:rgba(0,0,0,.88);
                align-items:center; justify-content:center; }
    #lightbox.open { display:flex; }
    #lightbox img { max-width:90vw; max-height:90vh; border-radius:var(--r-md); box-shadow:0 8px 40px rgba(0,0,0,.6); }
    #lightbox .lb-close { position:absolute; top:20px; right:28px; font-size:2rem; color:#fff; cursor:pointer;
                          background:none; border:none; line-height:1; opacity:.8; }
    #lightbox .lb-close:hover { opacity:1; }
    </style>
</head>
<body>

<button class="sidebar-toggler" id="sidebarToggler"><i class="bi bi-list"></i></button>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<nav class="sidebar">
    <div class="sidebar-logo-area">
        <img src="../assets/image/logo-pac.jpeg" alt="Logo PAC" class="sidebar-logo">
        <div class="sidebar-brand">
            <span class="sidebar-brand-name">PAC</span>
            <span class="sidebar-brand-role">Chef de Projet</span>
        </div>
    </div>
    <div class="sidebar-nav">
        <a href="dashboard.php" class="sidebar-link">
            <i class="bi bi-grid-fill s-icon"></i>
            <span class="s-label">Tableau de bord</span>
        </a>
        <a href="nouveau_projet.php" class="sidebar-link">
            <i class="bi bi-folder-plus s-icon"></i>
            <span class="s-label">Nouveau Projet</span>
        </a>
        <a href="mettre_a_jour_evolution.php" class="sidebar-link">
            <i class="bi bi-pencil-square s-icon"></i>
            <span class="s-label">Évaluation</span>
        </a>
        <a href="historique_evolution.php" class="sidebar-link active">
            <i class="bi bi-clock-history s-icon"></i>
            <span class="s-label">Historique Évolutions</span>
            <span class="active-dot"></span>
        </a>
    </div>
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="sidebar-avatar"><?= strtoupper(substr($_SESSION['prenom'] ?? 'C', 0, 1) . substr($_SESSION['nom'] ?? 'P', 0, 1)) ?></div>
            <span class="sidebar-user-name"><?= htmlspecialchars(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? '')) ?></span>
        </div>
        <a href="../auth/logout.php" class="btn-logout">
            <i class="bi bi-box-arrow-right"></i> Déconnexion
        </a>
    </div>
</nav>

<main class="main-content p-4">

    <div class="page-header">
        <h1 class="page-title">Historique des Évolutions</h1>
        <p class="page-sub">Consultez le récapitulatif des mises à jour, photos et factures d'un projet d'infrastructure.</p>
    </div>

    <div class="form-section mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <label class="form-label mb-0">Sélectionnez un projet</label>
            <a href="mettre_a_jour_evolution.php" class="btn btn-sm btn-outline">
                <i class="bi bi-plus-circle"></i> Ajouter une évolution
            </a>
        </div>
        <form action="" method="GET">
            <select name="id_projet" class="form-select" onchange="this.form.submit()">
                <option value="" selected disabled>— Choisissez un projet d'infrastructure PAC —</option>
                <?php foreach ($liste_projets as $l): ?>
                    <option value="<?= $l['id'] ?>" <?= ($id_projet == $l['id']) ? 'selected' : '' ?>>
                        [#<?= htmlspecialchars($l['code_projet'] ?? $l['id']) ?>] — <?= htmlspecialchars($l['titre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if ($id_projet && $projet): ?>
    <div class="pac-card">
        <div class="pac-card-header">
            <div class="d-flex align-items-center gap-3">
                <div class="metric-icon vi-indigo"><i class="bi bi-clock-history"></i></div>
                <div>
                    <h5 class="pac-card-title mb-0">Récapitulatif des mises à jour</h5>
                    <p style="font-size:0.8125rem;color:var(--t-muted);margin:2px 0 0;">
                        <?= htmlspecialchars($projet['titre']) ?> · <span style="font-weight:600;"><?= htmlspecialchars($projet['code_projet']) ?></span>
                    </p>
                </div>
            </div>
            <span class="badge-pill bp-gray"><span class="dot"></span><?= count($historique_evolutions) ?> entrée(s)</span>
        </div>

        <div class="pac-card-body">
            <?php if (!empty($historique_evolutions)): ?>
                <div class="timeline-list">
                    <?php foreach ($historique_evolutions as $index => $evo):
                        $evo_id    = (int)$evo['id'];
                        $evo_docs  = $docs_par_evolution[$evo_id] ?? [];
                        $photos    = array_filter($evo_docs, fn($d) => $d['type_doc'] === 'photo');
                        $factures  = array_filter($evo_docs, fn($d) => $d['type_doc'] === 'facture');
                    ?>
                    <div class="tl-item">
                        <div class="tl-dot <?= $index === 0 ? 'success' : '' ?>"></div>
                        <div class="tl-content">
                            <div class="tl-header">
                                <div>
                                    <div class="tl-title">
                                        Phase : <?= htmlspecialchars($evo['etape_actuelle']) ?>
                                        <?php if ($index === 0): ?>
                                            <span class="badge-pill bp-green ms-2" style="font-size:0.65rem;">Dernière m.à.j</span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap;">
                                        <span class="badge-pill bp-indigo" style="font-size:0.65rem;"><span class="dot"></span>Avancement : <?= $evo['pourcentage_avancement'] ?>%</span>
                                        <span class="badge-pill bp-gray" style="font-size:0.65rem;"><span class="dot"></span><?= htmlspecialchars($evo['statut']) ?></span>
                                        <?php if (!empty($photos)): ?>
                                        <span class="badge-pill bp-blue" style="font-size:0.65rem;"><span class="dot"></span><?= count($photos) ?> photo(s)</span>
                                        <?php endif; ?>
                                        <?php if (!empty($factures)): ?>
                                        <span class="badge-pill bp-yellow" style="font-size:0.65rem;"><span class="dot"></span><?= count($factures) ?> facture(s)</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="tl-date"><i class="bi bi-calendar3 me-1"></i>Le <?= date('d/m/Y à H:i', strtotime($evo['date_mise_a_jour'])) ?></span>
                            </div>

                            <?php if (!empty($evo['description_evolution'])): ?>
                            <div class="tl-body"><?= nl2br(htmlspecialchars($evo['description_evolution'])) ?></div>
                            <?php endif; ?>

                            <?php if (!empty($evo['difficultes_rencontrees'])): ?>
                            <div style="margin-top:10px;padding:10px 14px;border-radius:8px;background:var(--red-light);border-left:3px solid var(--red);font-size:0.8125rem;color:var(--red);">
                                <i class="bi bi-exclamation-octagon-fill me-1"></i>
                                <strong>Blocage :</strong> <?= htmlspecialchars($evo['difficultes_rencontrees']) ?>
                            </div>
                            <?php endif; ?>

                            <?php if (!empty($photos)): ?>
                            <div style="margin-top:14px;">
                                <div style="font-size:0.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:var(--t-muted);margin-bottom:8px;">
                                    <i class="bi bi-camera-fill"></i> Photos du chantier
                                </div>
                                <div style="display:flex;flex-wrap:wrap;gap:8px;">
                                    <?php foreach ($photos as $ph): ?>
                                    <img src="../uploads/photos/<?= htmlspecialchars($ph['nom_fichier']) ?>"
                                         alt="<?= htmlspecialchars($ph['nom_original']) ?>"
                                         class="gallery-thumb"
                                         title="<?= htmlspecialchars($ph['nom_original']) ?>"
                                         onclick="openLightbox(this.src)">
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if (!empty($factures)): ?>
                            <div style="margin-top:14px;">
                                <div style="font-size:0.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:var(--t-muted);margin-bottom:8px;">
                                    <i class="bi bi-receipt-cutoff"></i> Factures
                                </div>
                                <div style="display:flex;flex-wrap:wrap;gap:8px;">
                                    <?php foreach ($factures as $fac):
                                        $ext = strtolower(pathinfo($fac['nom_fichier'], PATHINFO_EXTENSION));
                                        $icon = ($ext === 'pdf') ? 'bi-file-earmark-pdf-fill' : 'bi-file-earmark-image-fill';
                                        $is_pdf = ($ext === 'pdf');
                                    ?>
                                    <?php if ($is_pdf): ?>
                                        <a href="../uploads/factures/<?= htmlspecialchars($fac['nom_fichier']) ?>"
                                           target="_blank" class="doc-link">
                                            <i class="bi <?= $icon ?>" style="color:#e74c3c;font-size:1rem;"></i>
                                            <?= htmlspecialchars($fac['nom_original']) ?>
                                            <i class="bi bi-box-arrow-up-right" style="font-size:0.7rem;opacity:.6;"></i>
                                        </a>
                                    <?php else: ?>
                                        <a href="#" class="doc-link" onclick="openLightbox('../uploads/factures/<?= htmlspecialchars($fac['nom_fichier']) ?>');return false;">
                                            <i class="bi <?= $icon ?>" style="color:#6366F1;font-size:1rem;"></i>
                                            <?= htmlspecialchars($fac['nom_original']) ?>
                                            <i class="bi bi-zoom-in" style="font-size:0.7rem;opacity:.6;"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5" style="color:var(--t-muted);">
                    <i class="bi bi-clock d-block mb-2" style="font-size: 2.5rem; opacity: 0.25;"></i>
                    Aucune mise à jour n'a encore été effectuée sur ce projet.
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php elseif ($id_projet): ?>
        <div class="alert alert-warning"><i class="bi bi-exclamation-circle"></i> Projet introuvable.</div>
    <?php endif; ?>

</main>

<!-- Lightbox -->
<div id="lightbox" onclick="closeLightbox()">
    <button class="lb-close" onclick="closeLightbox()">&times;</button>
    <img id="lightboxImg" src="" alt="Aperçu">
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<script>
function openLightbox(src) {
    document.getElementById('lightboxImg').src = src;
    document.getElementById('lightbox').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeLightbox() {
    document.getElementById('lightbox').classList.remove('open');
    document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLightbox(); });
</script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>

