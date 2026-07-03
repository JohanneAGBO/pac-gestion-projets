<?php
session_start();
require_once '../config/connexion.php';

header('Content-Type: application/json');

if (empty($_SESSION['id'])) {
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit();
}

$role = strtolower($_SESSION['role'] ?? '');
$uid  = (int)$_SESSION['id'];

try {
    if (in_array($role, ['admin', 'directeur'])) {
        $pdo->exec("UPDATE notifications SET statut_lecture = 'lu' WHERE statut_lecture = 'non_lu'");
    } else {
        $pdo->prepare("UPDATE notifications SET statut_lecture = 'lu' WHERE id_utilisateur = ? AND statut_lecture = 'non_lu'")
            ->execute([$uid]);
    }
    echo json_encode(['ok' => true]);
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
