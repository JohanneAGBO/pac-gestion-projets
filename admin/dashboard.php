<?php
session_start();
require_once '../config/connexion.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit();
}

try {
    $stmt_utilise = $pdo->query("SELECT SUM(budget_prevu) AS total_utilise FROM projets");
    $budget_utilise_annuel = $stmt_utilise->fetch()['total_utilise'] ?? 0;

    $budget_prevu_annuel = 2053562976;

    $projets_en_cours = $pdo->query("SELECT COUNT(*) FROM projets WHERE statut = 'en_cours'")->fetchColumn();
    $utilisateurs_actifs = $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE statut = 'actif'")->fetchColumn();
    $taux_moyen_global = $pdo->query("SELECT AVG(pourcentage_avancement) FROM evolution_projets")->fetchColumn() ?? 0;

    $liste_chefs = $pdo->query("SELECT id, nom, prenom FROM utilisateurs WHERE role = 'chef_projet' ORDER BY nom ASC")->fetchAll();

    $sql_projets = "SELECT p.id, p.code_projet, p.titre, p.statut, p.date_debut, p.date_fin_prevue, p.budget_prevu,
                    (SELECT ep.pourcentage_avancement FROM evolution_projets ep WHERE ep.id_projet = p.id ORDER BY ep.date_mise_a_jour DESC LIMIT 1) AS dernier_avancement
                    FROM projets p ORDER BY p.id DESC";
    $liste_projets = $pdo->query($sql_projets)->fetchAll();

} catch (Exception $e) {
    die("Erreur de base de données : " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin | Port Autonome de Cotonou</title>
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
            <span class="sidebar-brand-role">Administration</span>
        </div>
    </div>

    <div class="sidebar-search-wrap">
        <i class="bi bi-search sidebar-search-icon"></i>
        <input type="text" id="sidebarSearch" class="sidebar-search" placeholder="Rechercher...">
    </div>

    <div class="sidebar-nav">
        <a href="dashboard.php" class="sidebar-link active">
            <i class="bi bi-speedometer2 s-icon"></i>
            <span class="s-label">Dashboard</span>
            <span class="active-dot"></span>
        </a>
        <a href="gestion_utilisateurs.php" class="sidebar-link">
            <i class="bi bi-people s-icon"></i>
            <span class="s-label">Utilisateurs</span>
        </a>

        <?php if (!empty($liste_chefs)): ?>
        <button class="sidebar-group-btn" data-bs-toggle="collapse" data-bs-target="#chefSub" aria-expanded="false">
            <i class="bi bi-person-badge s-icon"></i>
            <span class="s-label">Chefs de projet</span>
            <i class="bi bi-chevron-down s-chevron"></i>
        </button>
        <div class="collapse" id="chefSub">
            <div class="sidebar-sub">
                <?php foreach ($liste_chefs as $chef): ?>
                <a href="#" class="sidebar-link">
                    <i class="bi bi-person s-icon"></i>
                    <span class="s-label"><?= htmlspecialchars($chef['prenom'] . ' ' . $chef['nom']) ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <a href="#" class="sidebar-link">
            <i class="bi bi-folder s-icon"></i>
            <span class="s-label">Projets</span>
        </a>
        <a href="#" class="sidebar-link">
            <i class="bi bi-check2-square s-icon"></i>
            <span class="s-label">Évaluations</span>
        </a>
    </div>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="sidebar-avatar"><?= strtoupper(substr($_SESSION['prenom'] ?? 'A', 0, 1) . substr($_SESSION['nom'] ?? 'D', 0, 1)) ?></div>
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
        <p class="page-sub">Espace d'administration du Port Autonome de Cotonou.</p>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Budget Prévu <?= date('Y') ?></span>
                    <div class="metric-value md"><?= number_format($budget_prevu_annuel, 0, ',', ' ') ?> <small style="font-size:0.5em;font-weight:600;">F.CFA</small></div>
                </div>
                <div class="metric-icon vi-blue"><i class="bi bi-cash-stack"></i></div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Budget Utilisé</span>
                    <div class="metric-value md"><?= number_format($budget_utilise_annuel, 0, ',', ' ') ?> <small style="font-size:0.5em;font-weight:600;">F.CFA</small></div>
                </div>
                <div class="metric-icon vi-red"><i class="bi bi-credit-card-2-front"></i></div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Projets en cours</span>
                    <div class="metric-value"><?= $projets_en_cours ?></div>
                </div>
                <div class="metric-icon vi-yellow"><i class="bi bi-cone-striped"></i></div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Utilisateurs Actifs</span>
                    <div class="metric-value"><?= $utilisateurs_actifs ?></div>
                </div>
                <div class="metric-icon vi-green"><i class="bi bi-people-fill"></i></div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Taux Moyen d'Avancement</span>
                    <div class="metric-value"><?= number_format($taux_moyen_global, 1, ',', ' ') ?>%</div>
                </div>
                <div class="metric-icon vi-indigo"><i class="bi bi-graph-up-arrow"></i></div>
            </div>
        </div>
    </div>

    <div class="pac-card">
        <div class="pac-card-header">
            <div>
                <h5 class="pac-card-title"><i class="bi bi-grid-3x3-gap"></i> Statut des Projets</h5>
                <p style="font-size:0.8125rem;color:var(--t-muted);margin:3px 0 0;">Vue globale des projets d'infrastructures du Port Autonome.</p>
            </div>
            <span class="badge-pill bp-indigo"><span class="dot"></span>Vue globale</span>
        </div>

        <div style="padding:16px 22px;border-bottom:1px solid var(--c-150);background:var(--c-50);">
            <form method="GET" action="" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label">Titre ou code projet</label>
                    <input type="text" name="recherche" class="form-control" placeholder="Rechercher..."
                           value="<?= isset($_GET['recherche']) ? htmlspecialchars($_GET['recherche']) : '' ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Statut</label>
                    <select name="filtre_statut" class="form-select">
                        <option value="">— Tous les statuts —</option>
                        <option value="en_attente" <?= (isset($_GET['filtre_statut']) && $_GET['filtre_statut'] == 'en_attente') ? 'selected' : '' ?>>En attente</option>
                        <option value="en_cours"   <?= (isset($_GET['filtre_statut']) && $_GET['filtre_statut'] == 'en_cours')   ? 'selected' : '' ?>>En cours</option>
                        <option value="termine"    <?= (isset($_GET['filtre_statut']) && $_GET['filtre_statut'] == 'termine')    ? 'selected' : '' ?>>Terminé</option>
                        <option value="suspendu"   <?= (isset($_GET['filtre_statut']) && $_GET['filtre_statut'] == 'suspendu')   ? 'selected' : '' ?>>Suspendu</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100">Filtrer</button>
                    <a href="dashboard.php" class="btn btn-outline w-100">Reset</a>
                </div>
            </form>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nom du Projet</th>
                        <th>Délai consommé</th>
                        <th>Progression</th>
                        <th class="text-end">Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($liste_projets)): ?>
                        <?php foreach ($liste_projets as $projet):
                            $pourcentage_temps = 0;
                            $delai_texte = "—";
                            if (!empty($projet['date_debut']) && !empty($projet['date_fin_prevue'])) {
                                $debut = strtotime($projet['date_debut']);
                                $fin   = strtotime($projet['date_fin_prevue']);
                                $now   = time();
                                if ($fin > $debut) {
                                    $pct = round(($now - $debut) / ($fin - $debut) * 100);
                                    $pourcentage_temps = max(0, min(100, $pct));
                                    $delai_texte = $pourcentage_temps . "% du temps";
                                }
                            }
                            $progression = $projet['dernier_avancement'] ?? 0;

                            $badge_map    = ['en_cours' => 'bp-blue', 'suspendu' => 'bp-red', 'termine' => 'bp-green', 'en_attente' => 'bp-yellow'];
                            $statut_textes = ['en_cours' => 'En cours', 'suspendu' => 'Suspendu', 'termine' => 'Terminé', 'en_attente' => 'En attente'];
                            $bc = $badge_map[$projet['statut']] ?? 'bp-gray';
                            $st = $statut_textes[$projet['statut']] ?? $projet['statut'];
                        ?>
                        <tr>
                            <td>
                                <div class="td-title"><?= htmlspecialchars($projet['titre']) ?></div>
                                <span class="td-meta">Échéance : <?= $projet['date_fin_prevue'] ? date('M. Y', strtotime($projet['date_fin_prevue'])) : 'N/A' ?></span>
                            </td>
                            <td style="color:var(--t-muted);font-weight:500;"><?= $delai_texte ?></td>
                            <td style="min-width:160px;">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1">
                                        <div class="progress-bar green" style="width:<?= $progression ?>%"></div>
                                    </div>
                                    <small style="font-weight:700;color:var(--t-muted);"><?= $progression ?>%</small>
                                </div>
                            </td>
                            <td class="text-end">
                                <span class="badge-pill <?= $bc ?>"><span class="dot"></span><?= $st ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="text-center py-5" style="color:var(--t-muted);">
                                <i class="bi bi-inbox d-block mb-2" style="font-size: 2rem; opacity: 0.3;"></i>
                                Aucun projet enregistré.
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

