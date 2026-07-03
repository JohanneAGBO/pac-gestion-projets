<?php
// 1. On démarre la session pour y avoir accès
session_start();

// 2. On vide toutes les variables de session
$_SESSION = array();

// 3. On détruit complètement la session sur le serveur
session_destroy();

// 4. On redirige proprement vers la page de connexion
header('Location: login.php');
exit();