<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'directeur') {
    header('Location: ../auth/login.php');
    exit();
}

try {
    $sql = "SELECT p.*,
            (SELECT pourcentage_avancement FROM evolution_projets WHERE id_projet = p.id ORDER BY date_mise_a_jour DESC LIMIT 1) as dernier_avancement
            FROM projets p ORDER BY p.date_debut DESC";
    $projets = $pdo->query($sql)->fetchAll();
} catch (Exception $e) {
    die("Erreur : " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centre de Rapports | Port Autonome de Cotonou</title>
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
        <a href="rapport.php" class="sidebar-link active">
            <i class="bi bi-file-earmark-bar-graph s-icon"></i>
            <span class="s-label">Rapports</span>
            <span class="active-dot"></span>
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
        <h1 class="page-title">Centre d'Édition des Rapports</h1>
        <p class="page-sub">Générez et téléchargez les rapports officiels au format PDF.</p>
    </div>

    <div class="pac-card">
        <div class="pac-card-header">
            <h5 class="pac-card-title"><i class="bi bi-file-earmark-pdf"></i> Liste des projets disponibles</h5>
            <span class="badge-pill bp-red"><span class="dot"></span>Export PDF</span>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Intitulé du Projet</th>
                        <th>Prestataire</th>
                        <th class="text-center">Avancement</th>
                        <th class="text-end">Rapport PDF</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($projets)): ?>
                        <?php foreach ($projets as $p):
                            $avancement = $p['dernier_avancement'] ?? 0;
                        ?>
                        <tr>
                            <td><span style="font-weight:700;color:var(--t-muted);font-size:0.8rem;">#<?= htmlspecialchars($p['code_projet']) ?></span></td>
                            <td class="td-title"><?= htmlspecialchars($p['titre']) ?></td>
                            <td><?= htmlspecialchars($p['nom_prestataire'] ?? 'Non spécifié') ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2" style="min-width: 130px;">
                                    <div class="progress flex-grow-1">
                                        <div class="progress-bar green" style="width: <?= $avancement ?>%"></div>
                                    </div>
                                    <span style="font-size:0.8rem;font-weight:700;color:var(--t-muted);"><?= $avancement ?>%</span>
                                </div>
                            </td>
                            <td class="text-end">
                                <a href="telecharger_pdf.php?id=<?= $p['id'] ?>" target="_blank"
                                   class="btn btn-sm btn-danger">
                                    <i class="bi bi-download"></i> PDF
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-5" style="color:var(--t-muted);">
                                <i class="bi bi-inbox d-block mb-2" style="font-size: 2rem; opacity: 0.3;"></i>
                                Aucun projet enregistré dans le système.
                            </td>
                        </tr>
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


