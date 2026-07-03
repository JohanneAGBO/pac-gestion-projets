<?php
// On inclut le fichier de connexion à la base de données
require_once '../config/connexion.php';

try {
    // 1. Informations de l'administrateur
    $nom = "Agbo";
    $prenom = "Johanne";
    $email = "admin@pac.bj";
    $mot_de_passe_clair = "PortCotonou2026"; // Ton mot de passe temporaire
    $telephone = "+229 01 00 00 00 00"; // Format Bénin
    $role = "admin";
    $statut = "actif";

    // 2. HACHAGE DU MOT DE PASSE (Obligatoire pour la sécurité)
    $mot_de_passe_hache = password_hash($mot_de_passe_clair, PASSWORD_DEFAULT);

    // 3. Préparation de la requête SQL d'insertion
    $sql = "INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe, telephone, role, statut) 
            VALUES (:nom, :prenom, :email, :mot_de_passe, :telephone, :role, :statut)";

    $stmt = $pdo->prepare($sql);
    
    // 4. Exécution avec les vraies valeurs sécurisées
    $stmt->execute([
        ':nom'          => $nom,
        ':prenom'       => $prenom,
        ':email'        => $email,
        ':mot_de_passe' => $mot_de_passe_hache, // On enregistre la version cryptée !
        ':telephone'    => $telephone,
        ':role'         => $role,
        ':statut'       => $statut
    ]);

    // Message de succès Premium
    echo "<div style='font-family: Arial, sans-serif; padding: 20px; background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; border-radius: 5px; margin: 20px auto; max-width: 600px;'>";
    echo "<h3>🚀 Succès !</h3>";
    echo "<p>Le premier compte <strong>Administrateur</strong> a été créé avec succès pour le PAC.</p>";
    echo "<ul>";
    echo "<li><strong>Identifiant :</strong> " . htmlspecialchars($email) . "</li>";
    echo "<li><strong>Mot de passe :</strong> " . htmlspecialchars($mot_de_passe_clair) . "</li>";
    echo "</ul>";
    echo "<p style='font-size: 13px; color: #6c757d;'><em>Note : Dans la base de données, le mot de passe est haché et sécurisé.</em></p>";
    echo "</div>";

} catch (PDOException $e) {
    // Si l'utilisateur existe déjà ou s'il y a un autre bug
    echo "<div style='font-family: Arial, sans-serif; padding: 20px; background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; border-radius: 5px; margin: 20px auto; max-width: 600px;'>";
    echo "<h3>❌ Erreur lors de l'initialisation</h3>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "</div>";
}