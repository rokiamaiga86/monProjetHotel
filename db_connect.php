<?php
// db_connect.php - Gère la connexion à la base de données MySQLi.
// Assurez-vous que ce fichier est enregistré en UTF-8 sans BOM.

// Activer l'affichage de toutes les erreurs pour le débogage.
// CECI DOIT ÊTRE DÉSACTIVÉ OU RESTREINT EN PRODUCTION POUR NE PAS EXPOSER D'INFORMATIONS SENSIBLES.
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Définition des constantes de connexion à la base de données
define('DB_SERVER', 'localhost'); // L'adresse du serveur de base de données (souvent 'localhost' pour XAMPP)
define('DB_USERNAME', 'root');    // Le nom d'utilisateur de la base de données (par défaut 'root' pour XAMPP)
define('DB_PASSWORD', '');        // Le mot de passe de la base de données (par défaut vide pour XAMPP)
define('DB_NAME', 'hotel_royal_db'); // Le nom de votre base de données

// Tentative de connexion à la base de données MySQLi
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Vérification de la connexion
if ($conn->connect_error) {
    // Si la connexion échoue, loggez l'erreur et terminez le script en renvoyant du JSON.
    error_log("Échec de la connexion à MySQL: " . $conn->connect_error);
    // Assurez-vous que l'en-tête Content-Type est défini avant tout affichage.
    if (!headers_sent()) {
        header("Content-Type: application/json; charset=UTF-8");
    }
    http_response_code(500); // Internal Server Error
    echo json_encode(["success" => false, "message" => "Erreur de connexion à la base de données. Veuillez vérifier la configuration de votre base de données."]);
    exit(); // Arrête l'exécution du script immédiatement
}

// Définir l'encodage des caractères de la connexion à UTF-8 pour éviter les problèmes d'affichage des caractères spéciaux
$conn->set_charset("utf8mb4");

// Définir les en-têtes CORS pour permettre les requêtes depuis votre frontend (navigateur)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8"); // Toujours envoyer les réponses JSON en UTF-8

// Gérer les requêtes OPTIONS (pré-vol des requêtes CORS)
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

// La variable $conn est maintenant disponible pour les autres scripts qui l'incluent.
