<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'chef_projet') {
    header('Location: ../auth/login.php');
    exit();
}

$id_chef_projet = $_SESSION['id'] ?? null;
$budget_total   = 0;
$nombre_projets = 0;
$projets        = [];

if ($id_chef_projet) {
    try {
        $stmt_stats = $pdo->prepare("SELECT COUNT(id) as total_projets, SUM(budget_prevu) as total_budget
                                     FROM projets WHERE id_chef_projet = :id_chef");
        $stmt_stats->execute(['id_chef' => $id_chef_projet]);
        $stats = $stmt_stats->fetch();
        $nombre_projets = $stats['total_projets'] ?? 0;
        $budget_total   = $stats['total_budget'] ?? 0;

        $stmt_liste = $pdo->prepare("SELECT id, titre, date_debut, date_fin_prevue, statut, nom_prestataire,
                                     DATEDIFF(NOW(), date_debut) as jours_ecoules
                                     FROM projets WHERE id_chef_projet = :id_chef ORDER BY id DESC");
        $stmt_liste->execute(['id_chef' => $id_chef_projet]);
        $projets = $stmt_liste->fetchAll();

    } catch (Exception $e) {
        die("Erreur SQL : " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Chef de Projet | DSI PAC</title>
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
        <a href="dashboard.php" class="sidebar-link active">
            <i class="bi bi-grid-fill s-icon"></i>
            <span class="s-label">Tableau de bord</span>
            <span class="active-dot"></span>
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
        <h1 class="page-title">Tableau de bord</h1>
        <p class="page-sub">Pilotage des infrastructures — Port Autonome de Cotonou.</p>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Budget Prévu (Mes Projets)</span>
                    <div class="metric-value md"><?= number_format($budget_total, 0, ',', ' ') ?> <small style="font-size:0.55em;font-weight:600;">F.CFA</small></div>
                </div>
                <div class="metric-icon vi-blue"><i class="bi bi-wallet2"></i></div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Projets Assignés</span>
                    <div class="metric-value"><?= $nombre_projets ?></div>
                </div>
                <div class="metric-icon vi-indigo"><i class="bi bi-cone-striped"></i></div>
            </div>
        </div>
    </div>

    <div class="pac-card">
        <div class="pac-card-header">
            <h5 class="pac-card-title"><i class="bi bi-folder"></i> Mes Projets</h5>
            <a href="nouveau_projet.php" class="btn btn-sm btn-primary">
                <i class="bi bi-plus-lg"></i> Nouveau projet
            </a>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nom du Projet</th>
                        <th>Prestataire</th>
                        <th>Délai Consommé</th>
                        <th>Statut</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($projets)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5" style="color:var(--t-muted);">
                                <i class="bi bi-folder-x d-block mb-2" style="font-size: 2rem; opacity: 0.3;"></i>
                                Aucun projet ne vous est assigné pour le moment.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($projets as $projet):
                            $jours = $projet['jours_ecoules'];
                            $badge_map = ['en_attente' => 'bp-yellow', 'en_cours' => 'bp-blue', 'termine' => 'bp-green', 'suspendu' => 'bp-red'];
                            $textes    = ['en_attente' => 'En attente', 'en_cours' => 'En cours', 'termine' => 'Terminé', 'suspendu' => 'Suspendu'];
                            $bc = $badge_map[$projet['statut']] ?? 'bp-gray';
                            $st = $textes[$projet['statut']] ?? $projet['statut'];
                        ?>
                        <tr>
                            <td>
                                <div class="td-title"><?= htmlspecialchars($projet['titre']) ?></div>
                                <?php if ($projet['date_fin_prevue']): ?>
                                    <span class="td-meta">Fin prévue : <?= date('d/m/Y', strtotime($projet['date_fin_prevue'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($projet['nom_prestataire'] ?? 'Non attribué') ?></td>
                            <td><?= $jours <= 0 ? 'Pas encore commencé' : $jours . ' jour(s) écoulé(s)' ?></td>
                            <td>
                                <span class="badge-pill <?= $bc ?>"><span class="dot"></span><?= $st ?></span>
                            </td>
                            <td>
                                <a href="voir_projet.php?id_projet=<?= $projet['id'] ?>" class="btn btn-sm btn-outline">
                                    <i class="bi bi-eye"></i> Détails
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>

