<?php
// rooms.php - Gère la récupération et la mise à jour des informations sur les chambres.
// Assurez-vous que ce fichier est enregistré en UTF-8 sans BOM.

// Inclure le fichier de connexion à la base de données. Les en-têtes CORS et la connexion $conn sont gérés là-bas.
require_once 'db_connect.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGetRooms($conn);
        break;
    case 'PUT':
        $data = json_decode(file_get_contents("php://input"), true);
        handleUpdateRoomAvailability($data, $conn);
        break;
    default:
        http_response_code(405); // Method Not Allowed
        echo json_encode(["success" => false, "message" => "Méthode non autorisée."]);
        break;
}

$conn->close(); // Fermer la connexion à la base de données

function handleGetRooms($conn)
{
    // Récupère toutes les chambres. La colonne 'images' sera décodée en JSON par PHP.
    $sql = "SELECT id, name, description, price, availability, images FROM rooms";
    $result = $conn->query($sql);

    if ($result) {
        $rooms = [];
        while ($row = $result->fetch_assoc()) {
            // Décode la chaîne JSON de la colonne 'images' en tableau PHP.
            // Utilise '?? []' pour s'assurer que c'est un tableau vide si la décodification échoue ou est nulle.
            $row['images'] = json_decode($row['images'], true) ?? [];
            $rooms[] = $row;
        }
        http_response_code(200); // OK
        echo json_encode(["success" => true, "rooms" => $rooms]);
    } else {
        error_log("Erreur de requête SQL (GET rooms): " . $conn->error);
        http_response_code(500); // Internal Server Error
        echo json_encode(["success" => false, "message" => "Erreur lors de la récupération des chambres."]);
    }
    exit();
}

function handleUpdateRoomAvailability($data, $conn)
{
    $roomId = $data['roomId'] ?? null;
    $change = $data['change'] ?? 0; // +1 pour augmenter, -1 pour diminuer

    if (empty($roomId) || !is_numeric($change)) {
        http_response_code(400); // Bad Request
        echo json_encode(["success" => false, "message" => "ID de chambre ou modification de disponibilité invalide."]);
        exit();
    }

    // Assurer que change est un entier (-1 ou 1)
    $change = (int)$change;
    if ($change !== 1 && $change !== -1) {
        http_response_code(400); // Bad Request
        echo json_encode(["success" => false, "message" => "La modification de disponibilité doit être +1 ou -1."]);
        exit();
    }

    // Utilisation de GREATEST pour éviter une disponibilité négative (si $change est -1)
    $stmt = $conn->prepare("UPDATE rooms SET availability = GREATEST(0, availability + ?) WHERE id = ?");
    if ($stmt === false) {
        error_log("Erreur de préparation de la requête (PUT rooms): " . $conn->error);
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Erreur interne du serveur lors de la mise à jour de disponibilité."]);
        exit();
    }

    // Le premier paramètre est un entier (i), le second est une chaîne (s) pour l'ID de la chambre (VARCHAR)
    $stmt->bind_param("is", $change, $roomId);

    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            http_response_code(200); // OK
            echo json_encode(["success" => true, "message" => "Disponibilité de la chambre mise à jour."]);
        } else {
            // Si affected_rows est 0, cela peut signifier que la chambre n'exisate pas ou la disponibilité ne change pas
            http_response_code(404); // Not Found ou 400 Bad Request si l'ID n'existe pas
            echo json_encode(["success" => false, "message" => "Chambre non trouvée ou aucune modification effectuée (vérifiez la disponibilité actuelle)."]);
        }
    } else {
        error_log("Erreur d'exécution de la requête (PUT rooms): " . $stmt->error);
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Erreur lors de la mise à jour de la disponibilité."]);
    }
    $stmt->close();
    exit();
}
