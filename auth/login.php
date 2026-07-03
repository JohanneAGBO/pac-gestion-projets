<?php
session_start();

if (isset($_SESSION['role'])) {
    redirigerSelonRole($_SESSION['role']);
}

require_once '../config/connexion.php';

$erreur = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $mot_de_passe = trim($_POST['mot_de_passe']);

    if (!empty($email) && !empty($mot_de_passe)) {
        $sql = "SELECT * FROM utilisateurs WHERE email = :email LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if ($user && $user['statut'] === 'actif') {
            if (password_verify($mot_de_passe, $user['mot_de_passe'])) {
                $_SESSION['id']     = $user['id'];
                $_SESSION['nom']    = $user['nom'];
                $_SESSION['prenom'] = $user['prenom'];
                $_SESSION['role']   = $user['role'];
                $_SESSION['photo']  = $user['photo_profil'];
                redirigerSelonRole($user['role']);
            } else {
                $erreur = "Mot de passe incorrect.";
            }
        } else {
            $erreur = "Aucun compte actif trouvé avec cet email.";
        }
    } else {
        $erreur = "Veuillez remplir tous les champs.";
    }
}

function redirigerSelonRole($role) {
    switch ($role) {
        case 'admin':       header('Location: ../admin/dashboard.php');      break;
        case 'directeur':   header('Location: ../directeur/dashboard.php');  break;
        case 'chef_projet': header('Location: ../chef_projet/dashboard.php');break;
        case 'controleur':  header('Location: ../controleur/dashboard.php'); break;
        case 'prestataire': header('Location: ../prestataire/dashboard.php');break;
        default:            header('Location: login.php?error=role_inconnu');break;
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion — Système de Suivi PAC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=3">
</head>
<body class="login-bg">

<div class="login-card">

    <div class="login-logo-ring">
        <img src="../assets/image/logo-pac.jpeg" alt="Logo PAC">
    </div>

    <h1 class="login-title">PORT AUTONOME DE COTONOU</h1>
    <p class="login-sub">Système de Suivi & Évaluation des Projets d'Infrastructures</p>

    <?php if (!empty($erreur)): ?>
        <div class="alert alert-danger mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <?= htmlspecialchars($erreur) ?>
        </div>
    <?php endif; ?>

    <form action="login.php" method="POST">
        <div class="mb-4">
            <label class="field-label" for="email">Adresse Email</label>
            <div class="input-icon-wrap">
                <i class="bi bi-envelope"></i>
                <input type="email" name="email" id="email" class="form-control"
                       placeholder="agent@pac.bj" required autocomplete="email">
            </div>
        </div>

        <div class="mb-5">
            <label class="field-label" for="mot_de_passe">Mot de passe</label>
            <div class="input-icon-wrap">
                <i class="bi bi-lock"></i>
                <input type="password" name="mot_de_passe" id="mot_de_passe" class="form-control"
                       placeholder="••••••••" required autocomplete="current-password">
            </div>
        </div>

        <button type="submit" class="btn-login">
            <i class="bi bi-box-arrow-in-right"></i> Se connecter
        </button>
    </form>

</div>

<p style="text-align:center; margin-top: 24px; font-size: 0.75rem; color: rgba(255,255,255,0.2);">
    &copy; <?= date('Y') ?> Port Autonome de Cotonou — DSI
</p>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
