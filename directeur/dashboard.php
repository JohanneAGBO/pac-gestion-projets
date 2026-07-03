<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'directeur') {
    header('Location: ../auth/login.php');
    exit();
}

$filtre_etape = $_GET['etape'] ?? 'tous';

try {
    $stmt_notifs = $pdo->query("SELECT n.*, u.nom, u.prenom
                                FROM notifications n
                                JOIN utilisateurs u ON n.id_utilisateur = u.id
                                ORDER BY n.date_creation DESC LIMIT 5");
    $liste_notifications = $stmt_notifs->fetchAll();

    $budget_fixe = $pdo->query("SELECT montant FROM budget_annuel WHERE annee = " . date('Y'))->fetchColumn() ?? 0;
    $budget_utilise_annuel = $pdo->query("SELECT SUM(budget_prevu) FROM projets")->fetchColumn() ?? 0;
    $projets_en_cours = $pdo->query("SELECT COUNT(*) FROM projets WHERE statut = 'en_cours'")->fetchColumn() ?? 0;
    $taux_moyen_global = $pdo->query("SELECT AVG(pourcentage_avancement) FROM evolution_projets")->fetchColumn() ?? 0;

    $sql_projets = "SELECT id, code_projet, titre, nom_prestataire, statut, date_debut, date_fin_prevue, budget_prevu FROM projets";
    if ($filtre_etape !== 'tous') {
        $sql_projets .= " WHERE statut = :statut";
    }
    $sql_projets .= " ORDER BY id DESC";

    $stmt_projets = $pdo->prepare($sql_projets);
    if ($filtre_etape !== 'tous') {
        $stmt_projets->execute(['statut' => $filtre_etape]);
    } else {
        $stmt_projets->execute();
    }
    $liste_projets = $stmt_projets->fetchAll();

} catch (Exception $e) {
    die("Erreur de base de données : " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Directeur | Port Autonome de Cotonou</title>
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
        <a href="dashboard.php" class="sidebar-link active">
            <i class="bi bi-grid-fill s-icon"></i>
            <span class="s-label">Tableau de bord</span>
            <span class="active-dot"></span>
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
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <h1 class="page-title">Tableau de bord</h1>
                <p class="page-sub">Pilotage Stratégique — Direction Générale du PAC.</p>
            </div>
            <a href="nouveau_projet.php" class="btn btn-primary" style="white-space:nowrap;">
                <i class="bi bi-folder-plus"></i> Créer un Projet
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Budget Prévu <?= date('Y') ?></span>
                    <div class="metric-value md"><?= number_format($budget_fixe, 0, ',', ' ') ?> <small style="font-size:0.55em;font-weight:600;">F.CFA</small></div>
                </div>
                <div class="metric-icon vi-blue"><i class="bi bi-cash-stack"></i></div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Budget Engagé</span>
                    <div class="metric-value md"><?= number_format($budget_utilise_annuel, 0, ',', ' ') ?> <small style="font-size:0.55em;font-weight:600;">F.CFA</small></div>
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
                    <span class="metric-label">Taux Moyen Validé</span>
                    <div class="metric-value"><?= number_format($taux_moyen_global, 1, ',', ' ') ?><span style="font-size:1rem;font-weight:600;">%</span></div>
                </div>
                <div class="metric-icon vi-green"><i class="bi bi-graph-up-arrow"></i></div>
            </div>
        </div>
    </div>

    <div class="pac-card mb-4">
        <div class="pac-card-header">
            <h5 class="pac-card-title"><i class="bi bi-grid-3x3-gap"></i> Statut des Projets d'Infrastructures</h5>
            <div class="d-flex gap-1">
                <?php
                $filtres = ['tous' => 'Tous', 'en_attente' => 'En attente', 'en_cours' => 'En cours', 'termine' => 'Terminés'];
                foreach ($filtres as $val => $label):
                    $active = ($filtre_etape === $val);
                ?>
                <a href="?etape=<?= $val ?>"
                   class="btn btn-sm <?= $active ? 'btn-primary' : 'btn-ghost' ?>"
                   style="font-size:0.75rem;"><?= $label ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nom du Projet</th>
                        <th>Prestataire</th>
                        <th>Délai Consommé</th>
                        <th>Statut</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($liste_projets)): ?>
                        <?php foreach ($liste_projets as $projet):
                            $pourcentage_temps = 0;
                            $delai_texte = "Dates non définies";
                            if (!empty($projet['date_debut']) && !empty($projet['date_fin_prevue'])) {
                                $debut = strtotime($projet['date_debut']);
                                $fin   = strtotime($projet['date_fin_prevue']);
                                $now   = time();
                                if ($fin > $debut) {
                                    if ($now > $fin) {
                                        $pourcentage_temps = 100;
                                        $delai_texte = "Délai dépassé";
                                    } elseif ($now < $debut) {
                                        $delai_texte = "Non démarré";
                                    } else {
                                        $pourcentage_temps = round(($now - $debut) / ($fin - $debut) * 100);
                                        $delai_texte = $pourcentage_temps . "% consommé";
                                    }
                                }
                            }
                            $badge_map = ['termine' => 'bp-green', 'en_cours' => 'bp-blue', 'en_attente' => 'bp-yellow', 'suspendu' => 'bp-red'];
                            $textes    = ['termine' => 'Terminé', 'en_cours' => 'En cours', 'en_attente' => 'En attente', 'suspendu' => 'Suspendu'];
                            $bc = $badge_map[$projet['statut']] ?? 'bp-gray';
                            $st = $textes[$projet['statut']] ?? $projet['statut'];
                        ?>
                        <tr>
                            <td>
                                <div class="td-title"><?= htmlspecialchars($projet['titre']) ?></div>
                                <span class="td-meta"><?= htmlspecialchars($projet['code_projet']) ?></span>
                            </td>
                            <td><?= htmlspecialchars($projet['nom_prestataire'] ?? 'Non assigné') ?></td>
                            <td style="min-width: 200px;">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1">
                                        <div class="progress-bar <?= $pourcentage_temps > 90 ? 'red' : '' ?>" style="width: <?= $pourcentage_temps ?>%"></div>
                                    </div>
                                    <span style="font-size:0.75rem;font-weight:600;color:var(--t-muted);white-space:nowrap;min-width:90px;"><?= $delai_texte ?></span>
                                </div>
                            </td>
                            <td>
                                <span class="badge-pill <?= $bc ?>"><span class="dot"></span><?= $st ?></span>
                            </td>
                            <td class="text-end">
                                <a href="detail_projet.php?id=<?= $projet['id'] ?>" class="btn btn-sm btn-outline">
                                    <i class="bi bi-eye"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-5" style="color:var(--t-muted);">
                                <i class="bi bi-inbox d-block mb-2" style="font-size: 2rem; opacity: 0.3;"></i>
                                Aucun projet ne correspond à ce filtre.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="pac-card">
        <div class="pac-card-header">
            <h5 class="pac-card-title"><i class="bi bi-bell"></i> Activités récentes</h5>
        </div>
        <div class="pac-card-body">
            <?php if (!empty($liste_notifications)): ?>
                <div style="display:flex;flex-direction:column;gap:0;">
                    <?php foreach ($liste_notifications as $notif): ?>
                        <div style="padding:14px 0;border-bottom:1px solid var(--c-100);">
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-1">
                                <span style="font-size:0.875rem;font-weight:700;color:var(--t-primary);"><?= htmlspecialchars($notif['titre']) ?></span>
                                <small style="color:var(--t-muted);font-size:0.72rem;white-space:nowrap;"><?= date('d/m à H:i', strtotime($notif['date_creation'])) ?></small>
                            </div>
                            <p style="font-size:0.8125rem;color:var(--t-secondary);margin:0 0 5px;"><?= htmlspecialchars($notif['message']) ?></p>
                            <small style="font-size:0.72rem;font-weight:600;color:var(--c-primary);">
                                <i class="bi bi-person-circle me-1"></i>Par <?= htmlspecialchars($notif['prenom'] . ' ' . $notif['nom']) ?>
                            </small>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p style="color:var(--t-muted);font-size:0.875rem;margin:0;">Aucune activité récente.</p>
            <?php endif; ?>
        </div>
    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>


