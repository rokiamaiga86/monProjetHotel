<?php
// reviews_api.php - Gère les opérations CRUD pour les avis.
// Assurez-vous que ce fichier est enregistré en UTF-8 sans BOM.

// Inclure le fichier de connexion à la base de données. Les en-têtes CORS et la connexion $conn sont gérés là-bas.
require_once 'db_connect.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGetReviews($conn);
        break;
    case 'POST':
        handlePostReview($conn);
        break;
    default:
        // Méthode non autorisée
        http_response_code(405); // Method Not Allowed
        echo json_encode(["success" => false, "message" => "Méthode non autorisée."]);
        break; // Utilisation de break au lieu de exit() pour fermer la connexion
}

$conn->close(); // Fermer la connexion

function handleGetReviews($conn)
{
    $sql = "SELECT id, author, rating, review_text, review_date FROM reviews ORDER BY review_date DESC";
    $result = $conn->query($sql);

    if ($result) {
        $reviews = [];
        while ($row = $result->fetch_assoc()) {
            $reviews[] = $row;
        }
        http_response_code(200); // OK
        echo json_encode(["success" => true, "reviews" => $reviews]);
    } else {
        error_log("Erreur de requête SQL (GET reviews): " . $conn->error);
        http_response_code(500); // Internal Server Error
        echo json_encode(["success" => false, "message" => "Erreur lors de la récupération des avis."]);
    }
    exit();
}

function handlePostReview($conn)
{
    $data = json_decode(file_get_contents("php://input"), true);

    if (empty($data['author']) || empty($data['rating']) || empty($data['reviewText'])) {
        http_response_code(400); // Bad Request
        echo json_encode(["success" => false, "message" => "Veuillez fournir un auteur, une note et un texte pour l'avis."]);
        exit();
    }

    $author = trim($data['author']);
    $rating = (int)$data['rating'];
    $reviewText = trim($data['reviewText']);

    // Valider la note
    if ($rating < 1 || $rating > 5) {
        http_response_code(400); // Bad Request
        echo json_encode(["success" => false, "message" => "La note doit être entre 1 et 5."]);
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO reviews (author, rating, review_text) VALUES (?, ?, ?)");
    if ($stmt === false) {
        error_log("Erreur de préparation de la requête (POST review): " . $conn->error);
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Erreur interne du serveur lors de la soumission de l'avis."]);
        exit();
    }

    $stmt->bind_param("sis", $author, $rating, $reviewText); // s: string, i: integer, s: string

    if ($stmt->execute()) {
        http_response_code(201); // Created
        echo json_encode(["success" => true, "message" => "Avis soumis avec succès!"]);
    } else {
        error_log("Erreur d'exécution de la requête (POST review): " . $stmt->error);
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Erreur lors de la soumission de l'avis. Veuillez réessayer."]);
    }
    $stmt->close();
    exit();
}
