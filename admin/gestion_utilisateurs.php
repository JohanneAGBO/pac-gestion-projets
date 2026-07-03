<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit();
}

require_once '../config/connexion.php';

$sql = "SELECT id, nom, prenom, email, telephone, role, statut FROM utilisateurs WHERE id != :id_admin ORDER BY id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute(['id_admin' => $_SESSION['id']]);
$utilisateurs = $stmt->fetchAll();

$total_agents = count($utilisateurs);
$actifs = array_reduce($utilisateurs, fn($c, $u) => $c + ($u['statut'] === 'actif' ? 1 : 0), 0);

$liste_chefs = $pdo->query("SELECT nom, prenom FROM utilisateurs WHERE role = 'chef_projet' ORDER BY nom ASC")->fetchAll();
$liste_projets_side = $pdo->query("SELECT id, titre FROM projets ORDER BY id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Utilisateurs | PAC</title>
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
        <a href="dashboard.php" class="sidebar-link">
            <i class="bi bi-speedometer2 s-icon"></i>
            <span class="s-label">Dashboard</span>
        </a>
        <a href="gestion_utilisateurs.php" class="sidebar-link active">
            <i class="bi bi-people s-icon"></i>
            <span class="s-label">Utilisateurs</span>
            <span class="active-dot"></span>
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

        <?php if (!empty($liste_projets_side)): ?>
        <button class="sidebar-group-btn" data-bs-toggle="collapse" data-bs-target="#projetSub" aria-expanded="false">
            <i class="bi bi-folder s-icon"></i>
            <span class="s-label">Projets</span>
            <i class="bi bi-chevron-down s-chevron"></i>
        </button>
        <div class="collapse" id="projetSub">
            <div class="sidebar-sub">
                <?php foreach ($liste_projets_side as $proj): ?>
                <a href="#" class="sidebar-link">
                    <i class="bi bi-folder2 s-icon"></i>
                    <span class="s-label"><?= htmlspecialchars($proj['titre']) ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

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

    <div class="page-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <h1 class="page-title">Équipe du Port Autonome</h1>
            <p class="page-sub">Contrôle des accès et affectation des rôles de l'application.</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
            <i class="bi bi-person-plus-fill"></i> Nouvel Agent
        </button>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Total Agents</span>
                    <div class="metric-value"><?= $total_agents ?></div>
                </div>
                <div class="metric-icon vi-indigo"><i class="bi bi-people"></i></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Comptes Actifs</span>
                    <div class="metric-value"><?= $actifs ?></div>
                </div>
                <div class="metric-icon vi-green"><i class="bi bi-shield-check"></i></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="metric-card">
                <div>
                    <span class="metric-label">Inactifs</span>
                    <div class="metric-value"><?= $total_agents - $actifs ?></div>
                </div>
                <div class="metric-icon vi-red"><i class="bi bi-shield-x"></i></div>
            </div>
        </div>
    </div>

    <div class="pac-card">
        <div class="pac-card-header">
            <h5 class="pac-card-title"><i class="bi bi-people"></i> Liste des agents</h5>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nom & Prénom</th>
                        <th>Email</th>
                        <th>Téléphone</th>
                        <th>Rôle</th>
                        <th>Statut</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($utilisateurs)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5" style="color:var(--t-muted);">
                                <i class="bi bi-person-vcard d-block mb-3" style="font-size: 2.5rem; opacity: 0.25;"></i>
                                Aucun agent enregistré.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($utilisateurs as $user): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <div style="width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#6366F1,#8B5CF6);color:white;font-size:0.75rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                        <?= strtoupper(substr($user['nom'], 0, 1) . substr($user['prenom'], 0, 1)) ?>
                                    </div>
                                    <span class="td-title"><?= htmlspecialchars($user['nom'] . ' ' . $user['prenom']) ?></span>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($user['email']) ?></td>
                            <td><?= htmlspecialchars($user['telephone'] ?? '—') ?></td>
                            <td>
                                <span class="badge-pill bp-indigo"><span class="dot"></span><?= htmlspecialchars($user['role']) ?></span>
                            </td>
                            <td>
                                <?php if ($user['statut'] === 'actif'): ?>
                                    <span class="badge-pill bp-green"><span class="dot"></span>Actif</span>
                                <?php else: ?>
                                    <span class="badge-pill bp-red"><span class="dot"></span>Inactif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-2">
                                    <a href="modifier.php?id=<?= $user['id'] ?>" class="btn btn-sm btn-outline" title="Modifier">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                    <a href="action_user.php?id=<?= $user['id'] ?>&action=toggle" class="btn btn-sm btn-ghost" title="Activer / Désactiver">
                                        <i class="bi bi-power"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</main>

<!-- Modal Nouvel Agent -->
<div class="modal fade" id="addUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-person-plus-fill me-2 text-primary"></i> Nouvel Agent Maritime</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="ajouter_user.php" method="POST">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nom</label>
                            <input type="text" name="nom" class="form-control" placeholder="KPADONOU" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Prénom</label>
                            <input type="text" name="prenom" class="form-control" placeholder="Jean" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" placeholder="j.kpadonou@pac.bj" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Téléphone</label>
                            <input type="text" name="telephone" class="form-control" placeholder="+229 01XXXXXXXX">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Rôle</label>
                            <select name="role" class="form-select" required>
                                <option value="" disabled selected>Choisir une fonction...</option>
                                <option value="directeur">Directeur</option>
                                <option value="chef_projet">Chef de Projet</option>
                                <option value="controleur">Contrôleur</option>
                                <option value="prestataire">Prestataire</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Mot de passe temporaire</label>
                            <input type="password" name="mot_de_passe" class="form-control" placeholder="••••••••" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Créer l'accès</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>

