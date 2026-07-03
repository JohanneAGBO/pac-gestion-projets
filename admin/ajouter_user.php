<?php
session_start();

// 1. Protection de la page : réservé à l'admin connecté
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit();
}

// 2. Vérification que les données viennent bien du formulaire en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once '../config/connexion.php';

    // Récupération et sécurisation des données saisies
    $nom = trim($_POST['nom']);
    $prenom = trim($_POST['prenom']);
    $email = trim($_POST['email']);
    $telephone = trim($_POST['telephone']);
    $role = trim($_POST['role']);
    $mot_de_passe = trim($_POST['mot_de_passe']);

    // Par défaut, un compte créé par l'admin est directement actif
    $statut = 'actif'; 

    // 3. Vérifier si l'adresse email n'est pas déjà utilisée dans la base
    $check_sql = "SELECT id FROM utilisateurs WHERE email = :email LIMIT 1";
    $check_stmt = $pdo->prepare($check_sql);
    $check_stmt->execute(['email' => $email]);

    if ($check_stmt->fetch()) {
        // L'email existe déjà, on renvoie vers la page avec un message d'erreur
        header('Location: gestion_utilisateurs.php?error=email_exists');
        exit();
    }

    // 4. Hachage sécurisé du mot de passe temporaire (comme dans la Partie 2)
    $mot_de_passe_hache = password_hash($mot_de_passe, PASSWORD_DEFAULT);

    // 5. Insertion de l'agent dans la base de données
    $sql = "INSERT INTO utilisateurs (nom, prenom, email, telephone, role, mot_de_passe, statut) 
            VALUES (:nom, :prenom, :email, :telephone, :role, :mot_de_passe, :statut)";
    
    $stmt = $pdo->prepare($sql);
    
    $execution = $stmt->execute([
        'nom' => $nom,
        'prenom' => $prenom,
        'email' => $email,
        'telephone' => $telephone,
        'role' => $role,
        'mot_de_passe' => $mot_de_passe_hache, // On stocke la version hachée
        'statut' => $statut
    ]);

    // 6. Redirection vers la liste des utilisateurs avec un message de succès
    if ($execution) {
        header('Location: gestion_utilisateurs.php?success=user_added');
    } else {
        header('Location: gestion_utilisateurs.php?error=insert_failed');
    }
    exit();
} else {
    // Si quelqu'un essaie d'accéder au fichier directement sans le formulaire
    header('Location: gestion_utilisateurs.php');
    exit();
}
?>