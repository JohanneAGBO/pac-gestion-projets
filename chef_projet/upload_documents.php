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
        $stmt = $pdo->prepare("SELECT id, titre, url_contrat, url_cahier_charges FROM projets WHERE id = :id");
        $stmt->execute(['id' => $id_projet]);
        $projet = $stmt->fetch();
    } catch (Exception $e) { $message_erreur = "Erreur : " . $e->getMessage(); }
}

if (!$projet) { header('Location: dashboard.php'); exit(); }

$message_succes = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dossier_destination = "../uploads/";
    if (!is_dir($dossier_destination)) mkdir($dossier_destination, 0777, true);

    if (isset($_FILES['contrat']) && $_FILES['contrat']['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($_FILES['contrat']['name'], PATHINFO_EXTENSION);
        $nom = "contrat_" . $id_projet . "_" . time() . "." . $ext;
        if (move_uploaded_file($_FILES['contrat']['tmp_name'], $dossier_destination . $nom)) {
            $pdo->prepare("UPDATE projets SET url_contrat = :url WHERE id = :id")->execute(['url' => $nom, 'id' => $id_projet]);
            $projet['url_contrat'] = $nom;
            $message_succes = "Le contrat a été mis à jour avec succès !";
        }
    }

    if (isset($_FILES['cahier_charges']) && $_FILES['cahier_charges']['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($_FILES['cahier_charges']['name'], PATHINFO_EXTENSION);
        $nom = "cahier_" . $id_projet . "_" . time() . "." . $ext;
        if (move_uploaded_file($_FILES['cahier_charges']['tmp_name'], $dossier_destination . $nom)) {
            $pdo->prepare("UPDATE projets SET url_cahier_charges = :url WHERE id = :id")->execute(['url' => $nom, 'id' => $id_projet]);
            $projet['url_cahier_charges'] = $nom;
            $message_succes = "Le cahier des charges a été mis à jour avec succès !";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documents — <?= htmlspecialchars($projet['titre']) ?></title>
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
        <a href="voir_projet.php?id_projet=<?= $projet['id'] ?>" class="breadcrumb-link">
            <i class="bi bi-arrow-left"></i> Retour à la fiche projet
        </a>
        <h1 class="page-title">Gestion des Documents</h1>
        <p class="page-sub">
            <?= htmlspecialchars($projet['titre']) ?> &nbsp;·&nbsp; <span style="font-weight:600;">ID #<?= $projet['id'] ?></span>
        </p>
    </div>

    <?php if (!empty($message_succes)): ?>
        <div class="alert alert-success mb-4"><i class="bi bi-check-circle-fill"></i> <?= $message_succes ?></div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- Contrat -->
        <div class="col-md-6">
            <div class="pac-card h-100 d-flex flex-column" style="gap:0;">
                <div class="pac-card-header">
                    <div class="d-flex align-items-center gap-3">
                        <div class="metric-icon <?= $projet['url_contrat'] ? 'vi-red' : 'vi-yellow' ?>">
                            <i class="bi <?= $projet['url_contrat'] ? 'bi-file-earmark-pdf-fill' : 'bi-file-earmark-arrow-up' ?>"></i>
                        </div>
                        <div>
                            <h5 class="pac-card-title mb-0">Contrat du Marché</h5>
                            <span style="font-size:0.8rem;color:var(--t-muted);">Document principal</span>
                        </div>
                    </div>
                    <?php if ($projet['url_contrat']): ?>
                        <span class="badge-pill bp-green"><span class="dot"></span>Chargé</span>
                    <?php else: ?>
                        <span class="badge-pill bp-yellow"><span class="dot"></span>Manquant</span>
                    <?php endif; ?>
                </div>

                <div class="pac-card-body d-flex flex-column flex-grow-1">
                    <?php if ($projet['url_contrat']): ?>
                        <div class="doc-card mb-3">
                            <div class="doc-icon"><i class="bi bi-file-earmark-pdf-fill"></i></div>
                            <div style="flex:1;min-width:0;">
                                <div class="filename-chip"><?= htmlspecialchars($projet['url_contrat']) ?></div>
                                <div style="margin-top:6px;">
                                    <a href="../uploads/<?= htmlspecialchars($projet['url_contrat']) ?>" target="_blank" class="btn btn-sm btn-outline">
                                        <i class="bi bi-eye"></i> Consulter / Télécharger
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4 mb-3" style="color:var(--t-muted);border:1.5px dashed var(--c-200);border-radius:var(--r-md);">
                            <i class="bi bi-exclamation-circle d-block mb-1" style="font-size:1.5rem;opacity:0.4;"></i>
                            <span style="font-size:0.8125rem;">Aucun fichier associé.</span>
                        </div>
                    <?php endif; ?>

                    <form action="" method="POST" enctype="multipart/form-data" class="mt-auto">
                        <label class="form-label">Ajouter / Remplacer le contrat</label>
                        <div class="input-group">
                            <input type="file" name="contrat" class="form-control" accept=".pdf" required>
                            <button class="btn btn-primary" type="submit"><i class="bi bi-upload"></i></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Cahier des charges -->
        <div class="col-md-6">
            <div class="pac-card h-100 d-flex flex-column" style="gap:0;">
                <div class="pac-card-header">
                    <div class="d-flex align-items-center gap-3">
                        <div class="metric-icon <?= $projet['url_cahier_charges'] ? 'vi-red' : 'vi-yellow' ?>">
                            <i class="bi <?= $projet['url_cahier_charges'] ? 'bi-file-earmark-pdf-fill' : 'bi-file-earmark-arrow-up' ?>"></i>
                        </div>
                        <div>
                            <h5 class="pac-card-title mb-0">Cahier des Charges</h5>
                            <span style="font-size:0.8rem;color:var(--t-muted);">Spécifications techniques</span>
                        </div>
                    </div>
                    <?php if ($projet['url_cahier_charges']): ?>
                        <span class="badge-pill bp-green"><span class="dot"></span>Chargé</span>
                    <?php else: ?>
                        <span class="badge-pill bp-yellow"><span class="dot"></span>Manquant</span>
                    <?php endif; ?>
                </div>

                <div class="pac-card-body d-flex flex-column flex-grow-1">
                    <?php if ($projet['url_cahier_charges']): ?>
                        <div class="doc-card mb-3">
                            <div class="doc-icon"><i class="bi bi-file-earmark-pdf-fill"></i></div>
                            <div style="flex:1;min-width:0;">
                                <div class="filename-chip"><?= htmlspecialchars($projet['url_cahier_charges']) ?></div>
                                <div style="margin-top:6px;">
                                    <a href="../uploads/<?= htmlspecialchars($projet['url_cahier_charges']) ?>" target="_blank" class="btn btn-sm btn-outline">
                                        <i class="bi bi-eye"></i> Consulter / Télécharger
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4 mb-3" style="color:var(--t-muted);border:1.5px dashed var(--c-200);border-radius:var(--r-md);">
                            <i class="bi bi-exclamation-circle d-block mb-1" style="font-size:1.5rem;opacity:0.4;"></i>
                            <span style="font-size:0.8125rem;">Aucun fichier associé.</span>
                        </div>
                    <?php endif; ?>

                    <form action="" method="POST" enctype="multipart/form-data" class="mt-auto">
                        <label class="form-label">Ajouter / Remplacer le cahier des charges</label>
                        <div class="input-group">
                            <input type="file" name="cahier_charges" class="form-control" accept=".pdf" required>
                            <button class="btn btn-primary" type="submit"><i class="bi bi-upload"></i></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>

