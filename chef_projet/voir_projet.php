<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'chef_projet') {
    header('Location: ../auth/login.php');
    exit();
}

$id_projet = $_GET['id_projet'] ?? null;
$projet    = null;

if ($id_projet) {
    try {
        $stmt = $pdo->prepare("SELECT *, DATEDIFF(NOW(), date_debut) as jours_ecoules,
                                DATEDIFF(date_fin_prevue, date_debut) as jours_totaux
                               FROM projets WHERE id = :id");
        $stmt->execute(['id' => $id_projet]);
        $projet = $stmt->fetch();
    } catch (Exception $e) {
        $erreur = "Erreur : " . $e->getMessage();
    }
}

if (!$projet) {
    header('Location: dashboard.php');
    exit();
}

$pourcentage_temps = 0;
if (!empty($projet['jours_totaux']) && $projet['jours_totaux'] > 0) {
    $pourcentage_temps = min(100, max(0, round(($projet['jours_ecoules'] / $projet['jours_totaux']) * 100)));
}

$badge_map  = ['en_attente' => 'bp-yellow', 'en_cours' => 'bp-blue', 'termine' => 'bp-green', 'suspendu' => 'bp-red'];
$badge_textes = ['en_attente' => 'En attente', 'en_cours' => 'En cours', 'termine' => 'Terminé', 'suspendu' => 'Suspendu'];
$bc = $badge_map[$projet['statut']] ?? 'bp-gray';
$st = $badge_textes[$projet['statut']] ?? $projet['statut'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiche Projet — <?= htmlspecialchars($projet['titre']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=3">
    <link rel="stylesheet" href="../assets/css/sidebar.css?v=3">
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
        <a href="historique_evolution.php" class="sidebar-link">
            <i class="bi bi-clock-history s-icon"></i>
            <span class="s-label">Historique Évolutions</span>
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
        <a href="dashboard.php" class="breadcrumb-link">
            <i class="bi bi-arrow-left"></i> Retour au tableau de bord
        </a>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
            <div>
                <h1 class="page-title"><?= htmlspecialchars($projet['titre']) ?></h1>
                <p class="page-sub">
                    <i class="bi bi-upc"></i> <?= htmlspecialchars($projet['code_projet'] ?? 'N/A') ?>
                    &nbsp;·&nbsp; <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($projet['localisation'] ?? 'Zone Portuaire') ?>
                    &nbsp;·&nbsp; <i class="bi bi-layers"></i> <?= htmlspecialchars($projet['type'] ?? 'Non spécifié') ?>
                </p>
            </div>
            <span class="badge-pill <?= $bc ?>" style="align-self:flex-start;padding:6px 14px;font-size:0.8rem;">
                <span class="dot"></span><?= $st ?>
            </span>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Statut</span>
                    <div class="mt-1">
                        <span class="badge-pill <?= $bc ?>"><span class="dot"></span><?= $st ?></span>
                    </div>
                </div>
                <div class="metric-icon vi-indigo"><i class="bi bi-activity"></i></div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Priorité</span>
                    <div class="metric-value sm"><?= htmlspecialchars($projet['priorite'] ?? 'Standard') ?></div>
                </div>
                <div class="metric-icon vi-yellow"><i class="bi bi-exclamation-triangle"></i></div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Budget Prévu</span>
                    <div class="metric-value sm"><?= number_format($projet['budget_prevu'], 0, ',', ' ') ?> F</div>
                </div>
                <div class="metric-icon vi-green"><i class="bi bi-wallet2"></i></div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Délai Consommé</span>
                    <div class="metric-value sm"><?= $projet['jours_ecoules'] <= 0 ? "Non débuté" : $projet['jours_ecoules'] . " j." ?></div>
                </div>
                <div class="metric-icon vi-red"><i class="bi bi-clock"></i></div>
            </div>
        </div>
    </div>

    <div class="pac-card mb-4">
        <div class="pac-card-header">
            <h5 class="pac-card-title"><i class="bi bi-info-circle"></i> Informations du projet</h5>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Catégorie</th>
                        <th>Prestataire</th>
                        <th>Date Début</th>
                        <th>Date Fin Prévue</th>
                        <th>Avancement Calendaire</th>
                        <th>Documents</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="td-title"><?= htmlspecialchars($projet['categorie'] ?? 'Infrastructure') ?></td>
                        <td><?= htmlspecialchars($projet['nom_prestataire'] ?? 'Non attribué') ?></td>
                        <td><?= $projet['date_debut'] ? date('d/m/Y', strtotime($projet['date_debut'])) : '—' ?></td>
                        <td><?= $projet['date_fin_prevue'] ? date('d/m/Y', strtotime($projet['date_fin_prevue'])) : '—' ?></td>
                        <td style="min-width: 160px;">
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress flex-grow-1">
                                    <div class="progress-bar" style="width: <?= $pourcentage_temps ?>%"></div>
                                </div>
                                <small style="font-weight:700;color:var(--t-muted);"><?= $pourcentage_temps ?>%</small>
                            </div>
                        </td>
                        <td>
                            <a href="upload_documents.php?id_projet=<?= $projet['id'] ?>" class="btn btn-sm btn-outline">
                                <i class="bi bi-file-earmark-arrow-up"></i> Ouvrir
                            </a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (!empty($projet['description'])): ?>
    <div class="pac-card mb-4">
        <div class="pac-card-header">
            <h5 class="pac-card-title"><i class="bi bi-text-paragraph"></i> Description du projet</h5>
        </div>
        <div class="pac-card-body">
            <div class="editorial"><?= nl2br(htmlspecialchars($projet['description'])) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <div class="d-flex gap-3 flex-wrap">
        <a href="mettre_a_jour_evolution.php?id_projet=<?= $projet['id'] ?>" class="btn btn-primary">
            <i class="bi bi-pencil-square"></i> Mettre à jour l'évolution
        </a>
        <a href="historique_evolution.php?id_projet=<?= $projet['id'] ?>" class="btn btn-outline">
            <i class="bi bi-clock-history"></i> Voir l'historique
        </a>
        <a href="modifier_projet.php?id=<?= $projet['id'] ?>" class="btn btn-ghost">
            <i class="bi bi-gear"></i> Modifier le projet
        </a>
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>

