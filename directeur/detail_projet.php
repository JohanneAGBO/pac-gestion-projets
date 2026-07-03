<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'directeur') {
    header('Location: ../auth/login.php');
    exit();
}

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: dashboard.php');
    exit();
}

$id_projet = intval($_GET['id']);

try {
    $stmt = $pdo->prepare("SELECT id, code_projet, categorie, titre, description, localisation, type, priorite, statut,
                            date_debut, date_fin_prevue, budget_prevu, nom_prestataire
                           FROM projets WHERE id = :id");
    $stmt->execute(['id' => $id_projet]);
    $projet = $stmt->fetch();
    if (!$projet) { header('Location: dashboard.php'); exit(); }

    $stmt_evo = $pdo->prepare("SELECT id, pourcentage_avancement, statut, etape_actuelle, description_evolution, date_mise_a_jour
                                FROM evolution_projets WHERE id_projet = :id ORDER BY date_mise_a_jour DESC");
    $stmt_evo->execute(['id' => $id_projet]);
    $liste_evolutions = $stmt_evo->fetchAll();

    $dernier_avancement = !empty($liste_evolutions) ? intval($liste_evolutions[0]['pourcentage_avancement']) : 0;

    // Documents (photos + factures) groupés par id_evolution
    $docs_par_evolution = [];
    try {
        $stmt_docs = $pdo->prepare("SELECT id, id_evolution, type_doc, nom_fichier, nom_original
                                    FROM evolution_documents WHERE id_projet = :id ORDER BY date_upload ASC");
        $stmt_docs->execute(['id' => $id_projet]);
        foreach ($stmt_docs->fetchAll() as $doc) {
            $docs_par_evolution[$doc['id_evolution']][] = $doc;
        }
    } catch (Exception $e) { /* table pas encore créée */ }

} catch (Exception $e) {
    die("Erreur : " . $e->getMessage());
}

$badge_map = ['termine' => 'bp-green', 'en_cours' => 'bp-blue', 'en_attente' => 'bp-yellow', 'suspendu' => 'bp-red'];
$badge_textes = ['termine' => 'Terminé', 'en_cours' => 'En cours', 'en_attente' => 'En attente', 'suspendu' => 'Suspendu'];
$statut_key = strtolower($projet['statut']);
$bc = $badge_map[$statut_key] ?? 'bp-gray';
$st = $badge_textes[$statut_key] ?? $projet['statut'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($projet['titre']) ?> | Fiche Projet</title>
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
        display: inline-flex; align-items: center; gap: 6px;
        padding: 6px 12px; border-radius: var(--r-sm);
        border: 1px solid var(--c-200); background: var(--c-50);
        font-size: 0.8125rem; color: var(--t-secondary);
        text-decoration: none; font-weight: 500;
        transition: background .15s, border-color .15s, color .15s;
    }
    .doc-link:hover { background: var(--c-primary-bg); border-color: var(--c-primary); color: var(--c-primary); }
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
            <span class="sidebar-brand-role">Direction Générale</span>
        </div>
    </div>
    <div class="sidebar-nav">
        <a href="dashboard.php" class="sidebar-link">
            <i class="bi bi-grid-fill s-icon"></i>
            <span class="s-label">Tableau de bord</span>
        </a>
        <a href="nouveau_projet.php" class="sidebar-link">
            <i class="bi bi-folder-plus s-icon"></i>
            <span class="s-label">Créer un Projet</span>
        </a>
        <a href="gestion_budget.php" class="sidebar-link">
            <i class="bi bi-wallet2 s-icon"></i>
            <span class="s-label">Budget prévu</span>
        </a>
        <a href="rapport.php" class="sidebar-link">
            <i class="bi bi-file-earmark-bar-graph s-icon"></i>
            <span class="s-label">Rapports</span>
        </a>
    </div>
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="sidebar-avatar"><?= strtoupper(substr($_SESSION['prenom'] ?? 'D', 0, 1) . substr($_SESSION['nom'] ?? 'G', 0, 1)) ?></div>
            <span class="sidebar-user-name"><?= htmlspecialchars(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? '')) ?></span>
        </div>
        <a href="../auth/logout.php" class="btn-logout">
            <i class="bi bi-box-arrow-right"></i> Déconnexion
        </a>
    </div>
</nav>

<main class="main-content p-4">

    <div class="page-header">
        <a href="dashboard.php" class="breadcrumb-link">
            <i class="bi bi-arrow-left"></i> Retour aux projets
        </a>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
            <div>
                <h1 class="page-title"><?= htmlspecialchars($projet['titre']) ?></h1>
                <p class="page-sub">
                    <i class="bi bi-hash"></i><?= htmlspecialchars($projet['code_projet']) ?>
                    <?php if ($projet['localisation']): ?>
                        &nbsp;·&nbsp;<i class="bi bi-geo-alt"></i> <?= htmlspecialchars($projet['localisation']) ?>
                    <?php endif; ?>
                </p>
            </div>
            <span class="badge-pill <?= $bc ?>" style="align-self:flex-start;padding:6px 14px;font-size:0.75rem;">
                <span class="dot"></span><?= $st ?>
            </span>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="row g-3 mb-4">
                <div class="col-sm-6">
                    <div class="metric-card">
                        <div>
                            <span class="metric-label">Budget alloué</span>
                            <div class="metric-value sm"><?= number_format($projet['budget_prevu'], 0, ',', ' ') ?> F.CFA</div>
                        </div>
                        <div class="metric-icon vi-green"><i class="bi bi-cash-stack"></i></div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="metric-card">
                        <div>
                            <span class="metric-label">Niveau d'urgence</span>
                            <div class="metric-value sm"><?= htmlspecialchars($projet['priorite'] ?? 'Moyenne') ?></div>
                        </div>
                        <div class="metric-icon vi-yellow"><i class="bi bi-exclamation-triangle"></i></div>
                    </div>
                </div>
            </div>

            <div class="pac-card mb-4">
                <div class="pac-card-header">
                    <h5 class="pac-card-title"><i class="bi bi-calendar3"></i> Calendrier</h5>
                </div>
                <div class="pac-card-body">
                    <div class="row g-3">
                        <div class="col-4">
                            <span style="font-size:0.6875rem;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:var(--t-muted);display:block;margin-bottom:4px;">Lancement</span>
                            <span style="font-weight:700;color:var(--t-primary);font-size:0.875rem;">
                                <?= $projet['date_debut'] ? date('d M Y', strtotime($projet['date_debut'])) : '—' ?>
                            </span>
                        </div>
                        <div class="col-4">
                            <span style="font-size:0.6875rem;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:var(--t-muted);display:block;margin-bottom:4px;">Échéance</span>
                            <span style="font-weight:700;color:var(--t-primary);font-size:0.875rem;">
                                <?= $projet['date_fin_prevue'] ? date('d M Y', strtotime($projet['date_fin_prevue'])) : '—' ?>
                            </span>
                        </div>
                        <div class="col-4">
                            <span style="font-size:0.6875rem;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:var(--t-muted);display:block;margin-bottom:4px;">Catégorie</span>
                            <span style="font-weight:700;color:var(--t-primary);font-size:0.875rem;">
                                <?= htmlspecialchars($projet['categorie'] ?? 'Infrastructure') ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($projet['description'])): ?>
            <div class="pac-card">
                <div class="pac-card-header">
                    <h5 class="pac-card-title"><i class="bi bi-text-paragraph"></i> Présentation & Objectifs</h5>
                </div>
                <div class="pac-card-body">
                    <div class="editorial"><?= nl2br(htmlspecialchars($projet['description'])) ?></div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="col-lg-5">
            <div class="pac-card mb-4">
                <div class="pac-card-header">
                    <h5 class="pac-card-title"><i class="bi bi-building"></i> Contractant</h5>
                </div>
                <div class="pac-card-body">
                    <div class="d-flex align-items-center gap-3">
                        <div class="metric-icon vi-cyan"><i class="bi bi-building"></i></div>
                        <div>
                            <div style="font-weight:700;color:var(--t-primary);"><?= htmlspecialchars($projet['nom_prestataire'] ?? 'Non attribué') ?></div>
                            <small style="color:var(--t-muted);">Réf. projet #<?= $projet['id'] ?></small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pac-card">
                <div class="pac-card-header">
                    <h5 class="pac-card-title"><i class="bi bi-activity"></i> Progression actuelle</h5>
                    <span style="font-size:1.3rem;font-weight:800;color:var(--t-primary);"><?= $dernier_avancement ?>%</span>
                </div>
                <div class="pac-card-body">
                    <div class="progress mb-3" style="height:8px;">
                        <div class="progress-bar" style="width: <?= $dernier_avancement ?>%"></div>
                    </div>
                    <small style="color:var(--t-muted);font-size:0.75rem;display:block;text-align:center;">
                        Dernière valeur transmise par l'équipe projet
                    </small>
                </div>
            </div>
        </div>
    </div>

    <div class="pac-card">
        <div class="pac-card-header">
            <h5 class="pac-card-title"><i class="bi bi-clock-history"></i> Historique des Mises à jour</h5>
            <span class="badge-pill bp-gray"><span class="dot"></span><?= count($liste_evolutions) ?> entrée(s)</span>
        </div>
        <div class="pac-card-body">
            <?php if (!empty($liste_evolutions)): ?>
                <div class="timeline-list">
                    <?php foreach ($liste_evolutions as $index => $evo):
                        $evo_id   = (int)$evo['id'];
                        $evo_docs = $docs_par_evolution[$evo_id] ?? [];
                        $photos   = array_filter($evo_docs, fn($d) => $d['type_doc'] === 'photo');
                        $factures = array_filter($evo_docs, fn($d) => $d['type_doc'] === 'facture');
                    ?>
                    <div class="tl-item">
                        <div class="tl-dot <?= $index === 0 ? 'success' : '' ?>"></div>
                        <div class="tl-content">
                            <div class="tl-header">
                                <div>
                                    <div class="tl-title">
                                        Étape : <?= htmlspecialchars($evo['etape_actuelle'] ?? 'Non spécifiée') ?>
                                        <?php if ($index === 0): ?>
                                            <span class="badge-pill bp-green ms-2" style="font-size:0.65rem;">Dernière m.à.j</span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="display:flex;gap:6px;margin-top:4px;flex-wrap:wrap;">
                                        <span class="badge-pill bp-indigo" style="font-size:0.65rem;display:inline-flex;">
                                            <span class="dot"></span><?= $evo['pourcentage_avancement'] ?>% réalisé
                                        </span>
                                        <?php if (!empty($photos)): ?>
                                        <span class="badge-pill bp-blue" style="font-size:0.65rem;"><span class="dot"></span><?= count($photos) ?> photo(s)</span>
                                        <?php endif; ?>
                                        <?php if (!empty($factures)): ?>
                                        <span class="badge-pill bp-yellow" style="font-size:0.65rem;"><span class="dot"></span><?= count($factures) ?> facture(s)</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="tl-date"><i class="bi bi-clock me-1"></i><?= date('d/m/Y à H:i', strtotime($evo['date_mise_a_jour'])) ?></span>
                            </div>

                            <?php if (!empty($evo['description_evolution'])): ?>
                            <div class="tl-body"><?= nl2br(htmlspecialchars($evo['description_evolution'])) ?></div>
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
                                        $ext    = strtolower(pathinfo($fac['nom_fichier'], PATHINFO_EXTENSION));
                                        $is_pdf = ($ext === 'pdf');
                                        $icon   = $is_pdf ? 'bi-file-earmark-pdf-fill' : 'bi-file-earmark-image-fill';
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
                    <i class="bi bi-info-circle d-block mb-2" style="font-size: 2rem; opacity: 0.3;"></i>
                    Aucun rapport d'évolution n'a encore été soumis pour ce projet.
                </div>
            <?php endif; ?>
        </div>
    </div>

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


