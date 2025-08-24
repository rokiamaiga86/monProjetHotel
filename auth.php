<?php
// auth.php - Gère l'inscription et la connexion des utilisateurs.
// Assurez-vous que ce fichier est enregistré en UTF-8 sans BOM.

// Inclure le fichier de connexion à la base de données. Les en-têtes CORS et la connexion $conn sont gérés là-bas.
require_once 'db_connect.php';

// Récupérer les données  de la requête POST (JSON)
$data = json_decode(file_get_contents("php://input"), true); // true pour obtenir un tableau associatif

// Vérifier si les données sont valides
if (empty($data['action'])) {
    http_response_code(400); // Bad Request
    echo json_encode(["success" => false, "message" => "Action non spécifiée."]);
    $conn->close(); // Fermer la connexion
    exit();
}

$action = $data['action'];

switch ($action) {
    case 'register':
        handleRegister($data, $conn); // Passer $conn (l'objet MySQLi) à la fonction
        break;
    case 'login':
        handleLogin($data, $conn); // Passer $conn (l'objet MySQLi) à la fonction
        break;
    default:
        http_response_code(400); // Bad Request
        echo json_encode(["success" => false, "message" => "Action invalide."]);
        break;
}

$conn->close(); // Fermer la connexion à la base de données après l'opération principale

function handleRegister($data, $conn)
{
    // Vérification si toutes les données nécessaires sont présentes
    if (empty($data['username']) || empty($data['email']) || empty($data['password'])) {
        http_response_code(400); // Bad Request
        echo json_encode(["success" => false, "message" => "Veuillez remplir tous les champs (nom d'utilisateur, email, mot de passe)."]);
        exit();
    }

    $username = trim($data['username']); // Supprimer les espaces avant/après
    $email = trim($data['email']);
    $password = $data['password'];

    // Validation basique de l'email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Format d'email invalide."]);
        exit();
    }
    // Validation de la longueur du mot de passe
    if (strlen($password) < 6) { // Exemple: minimum 6 caractères
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Le mot de passe doit contenir au moins 6 caractères."]);
        exit();
    }

    // Vérifiercationi l'email existe déjà
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    if ($stmt === false) {
        error_log("Erreur de préparation de la requête (vérification email): " . $conn->error);
        http_response_code(500); // Internal Server Error
        echo json_encode(["success" => false, "message" => "Erreur interne du serveur lors de la vérification de l'email."]);
        exit();
    }
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        http_response_code(409); // Conflict
        echo json_encode(["success" => false, "message" => "Cet email est déjà enregistré."]);
        $stmt->close();
        exit();
    }
    $stmt->close();

    $hashed_password = password_hash($password, PASSWORD_DEFAULT); // Hash du mot de passe pour la sécurité

    // Inséretion le nouvel utilisateur
    $stmt = $conn->prepare("INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)");
    if ($stmt === false) {
        error_log("Erreur de préparation de la requête (inscription): " . $conn->error);
        http_response_code(500); // Internal Server Error
        echo json_encode(["success" => false, "message" => "Erreur interne du serveur lors de l'inscription."]);
        exit();
    }
    $stmt->bind_param("sss", $username, $email, $hashed_password);

    if ($stmt->execute()) {
        http_response_code(201); // Created
        echo json_encode(["success" => true, "message" => "Inscription réussie!"]);
    } else {
        error_log("Erreur d'exécution de la requête (inscription): " . $stmt->error);
        http_response_code(500); // Internal Server Error
        echo json_encode(["success" => false, "message" => "Erreur lors de l'inscription. Veuillez réessayer."]);
    }
    $stmt->close();
    exit(); // Terminer l'exécution après l'envoi de la réponse
}

function handleLogin($data, $conn)
{
    // Vérifier si toutes les données nécessaires sont présentes
    if (empty($data['email']) || empty($data['password'])) {
        http_response_code(400); // Bad Request
        echo json_encode(["success" => false, "message" => "Veuillez entrer votre email et votre mot de passe."]);
        exit();
    }

    $email = trim($data['email']);
    $password = $data['password'];

    // Récupérer l'utilisateur par email
    $stmt = $conn->prepare("SELECT id, username, email, password_hash, created_at FROM users WHERE email = ?");
    if ($stmt === false) {
        error_log("Erreur de préparation de la requête (connexion): " . $conn->error);
        http_response_code(500); // Internal Server Error
        echo json_encode(["success" => false, "message" => "Erreur interne du serveur lors de la connexion."]);
        exit();
    }
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        // Vérifier le mot de passe
        if (password_verify($password, $user['password_hash'])) {
            // Connexion réussie, ne pas envoyer le hachage du mot de passe au frontend
            unset($user['password_hash']);
            http_response_code(200); // OK
            echo json_encode(["success" => true, "message" => "Connexion réussie!", "user" => $user]);
        } else {
            http_response_code(401); // Unauthorized
            echo json_encode(["success" => false, "message" => "Email ou mot de passe incorrect."]);
        }
    } else {
        http_response_code(401); // Unauthorized
        echo json_encode(["success" => false, "message" => "Email ou mot de passe incorrect."]);
    }
    $stmt->close();
    exit(); // Terminer l'exécution après l'envoi de la réponse
}
