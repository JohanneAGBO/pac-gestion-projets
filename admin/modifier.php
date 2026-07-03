<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit();
}

require_once '../config/connexion.php';

$id = intval($_GET['id'] ?? 0);
if ($id === 0) { header('Location: gestion_utilisateurs.php'); exit(); }

$stmt = $pdo->prepare("SELECT id, nom, prenom, email, telephone FROM utilisateurs WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();
if (!$user) { header('Location: gestion_utilisateurs.php'); exit(); }

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email     = trim($_POST['email'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');

    if (empty($email)) {
        $error = "L'email ne peut pas être vide.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "L'adresse email n'est pas valide.";
    } else {
        $pdo->prepare("UPDATE utilisateurs SET email = ?, telephone = ? WHERE id = ?")->execute([$email, $telephone, $id]);
        $success = "Informations mises à jour avec succès.";
        $stmt2 = $pdo->prepare("SELECT id, nom, prenom, email, telephone FROM utilisateurs WHERE id = ?");
        $stmt2->execute([$id]);
        $user = $stmt2->fetch();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier un utilisateur | PAC</title>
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
        <a href="#" class="sidebar-link">
            <i class="bi bi-folder s-icon"></i>
            <span class="s-label">Projets</span>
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
        <a href="gestion_utilisateurs.php" class="breadcrumb-link">
            <i class="bi bi-arrow-left"></i> Retour à la liste
        </a>
        <h1 class="page-title">Modifier un utilisateur</h1>
        <p class="page-sub">Modification de l'email et du téléphone uniquement.</p>
    </div>

    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="form-section">

                <div class="d-flex align-items-center gap-3 mb-5 p-4 rounded-3" style="background: var(--c-50); border: 1px solid var(--c-200);">
                    <div style="width:46px;height:46px;border-radius:50%;background:linear-gradient(135deg,#6366F1,#8B5CF6);color:white;font-size:0.95rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <?= strtoupper(substr($user['nom'], 0, 1) . substr($user['prenom'], 0, 1)) ?>
                    </div>
                    <div>
                        <div style="font-weight:700;color:var(--t-primary);"><?= htmlspecialchars($user['nom'] . ' ' . $user['prenom']) ?></div>
                        <small style="color:var(--t-muted);">ID : #<?= $user['id'] ?></small>
                    </div>
                </div>

                <?php if ($success): ?>
                    <div class="alert alert-success mb-4"><i class="bi bi-check-circle-fill"></i> <?= $success ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger mb-4"><i class="bi bi-exclamation-triangle-fill"></i> <?= $error ?></div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-4">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control"
                               value="<?= htmlspecialchars($user['email']) ?>" required>
                    </div>
                    <div class="mb-5">
                        <label class="form-label">Téléphone</label>
                        <input type="text" name="telephone" class="form-control"
                               value="<?= htmlspecialchars($user['telephone'] ?? '') ?>"
                               placeholder="+229 01XXXXXXXX">
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-save"></i> Enregistrer
                        </button>
                        <a href="gestion_utilisateurs.php" class="btn btn-outline w-100">Annuler</a>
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

