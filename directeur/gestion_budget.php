<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'directeur') {
    header('Location: ../auth/login.php');
    exit();
}

$message = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['montant'])) {
    $nouveau_montant = $_POST['montant'];
    $annee = date('Y');
    $pdo->prepare("INSERT INTO budget_annuel (annee, montant) VALUES (?, ?) ON DUPLICATE KEY UPDATE montant = ?")
        ->execute([$annee, $nouveau_montant, $nouveau_montant]);
    $message = "Budget mis à jour avec succès !";
}

$budget_actuel = $pdo->query("SELECT montant FROM budget_annuel WHERE annee = " . date('Y'))->fetchColumn() ?? 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion du Budget | Port Autonome de Cotonou</title>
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
        <a href="gestion_budget.php" class="sidebar-link active">
            <i class="bi bi-wallet2 s-icon"></i>
            <span class="s-label">Budget prévu</span>
            <span class="active-dot"></span>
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
        <h1 class="page-title">Gestion du Budget Annuel</h1>
        <p class="page-sub">Définir et mettre à jour l'enveloppe budgétaire globale pour <?= date('Y') ?>.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success mb-4"><i class="bi bi-check-circle-fill"></i> <?= $message ?></div>
    <?php endif; ?>

    <div class="row g-4 align-items-stretch">
        <div class="col-md-4">
            <div class="metric-card h-100">
                <div>
                    <span class="metric-label">Budget Prévu <?= date('Y') ?></span>
                    <div class="metric-value md"><?= number_format($budget_actuel, 0, ',', ' ') ?> <small style="font-size:0.55em;font-weight:600;">F.CFA</small></div>
                </div>
                <div class="metric-icon vi-blue"><i class="bi bi-cash-stack"></i></div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="form-section h-100">
                <div class="form-section-header">
                    <i class="bi bi-pencil-square"></i> Modifier le budget global
                </div>
                <p style="font-size:0.875rem;color:var(--t-muted);margin-bottom:24px;">
                    Ce montant représente l'enveloppe budgétaire totale pour l'année en cours.
                </p>
                <form method="POST">
                    <div class="mb-4">
                        <label class="form-label">Montant global (F.CFA)</label>
                        <input type="number" name="montant" class="form-control"
                               value="<?= htmlspecialchars($budget_actuel) ?>" required>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save"></i> Enregistrer
                        </button>
                        <a href="dashboard.php" class="btn btn-outline">
                            <i class="bi bi-arrow-left"></i> Retour
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>

