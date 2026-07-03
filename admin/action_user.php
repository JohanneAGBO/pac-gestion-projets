<?php
session_start();

// 1. Protection de la page : réservé uniquement à l'admin connecté
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit();
}

// 2. Vérification de la présence des paramètres requis dans l'URL (ID et Action)
if (isset($_GET['id']) && isset($_GET['action']) && $_GET['action'] === 'toggle') {
    require_once '../config/connexion.php';
    
    $id = intval($_GET['id']);

    // Éviter que l'admin ne se désactive lui-même par accident
    if ($id === intval($_SESSION['id'])) {
        header('Location: gestion_utilisateurs.php?error=self_toggle');
        exit();
    }

    // 3. Récupérer le statut actuel de l'utilisateur
    $sql_status = "SELECT statut FROM utilisateurs WHERE id = :id LIMIT 1";
    $stmt_status = $pdo->prepare($sql_status);
    $stmt_status->execute(['id' => $id]);
    $user = $stmt_status->fetch();

    if ($user) {
        // Déterminer le nouveau statut
        $nouveau_statut = ($user['statut'] === 'actif') ? 'inactif' : 'actif';

        // 4. Mettre à jour le statut en base de données
        $sql_update = "UPDATE utilisateurs SET statut = :statut WHERE id = :id";
        $stmt_update = $pdo->prepare($sql_update);
        $execution = $stmt_update->execute([
            'statut' => $nouveau_statut,
            'id' => $id
        ]);

        // 5. Redirection avec un message de succès adapté
        if ($execution) {
            $msg = ($nouveau_statut === 'actif') ? 'status_activated' : 'status_deactivated';
            header("Location: gestion_utilisateurs.php?success=" . $msg);
        } else {
            header('Location: gestion_utilisateurs.php?error=update_failed');
        }
        exit();
    } else {
        header('Location: gestion_utilisateurs.php?error=user_not_found');
        exit();
    }
} else {
    // Si les paramètres requis ne sont pas dans l'URL
    header('Location: gestion_utilisateurs.php');
    exit();
}
?>