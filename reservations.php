<?php
// reservations.php - Gère les opérations CRUD pour les réservations.
// Assurez-vous que ce fichier est enregistré en UTF-8 sans BOM.

// Inclut le fichier de connexion à la base de données. Les en-têtes CORS et la connexion $conn sont gérés là-bas.
require_once 'db_connect.php';

$method = $_SERVER['REQUEST_METHOD']; // Récupère la méthode HTTP de la requête

switch ($method) {
    case 'POST':
        $data = json_decode(file_get_contents("php://input"), true); // Décode les données JSON envoyées
        handleCreateReservation($data, $conn); // Appelle la fonction pour créer une réservation
        break;
    case 'GET':
        $userId = $_GET['user_id'] ?? null; // Récupère l'ID utilisateur depuis l'URL
        if ($userId) {
            handleGetUserReservations($userId, $conn); // Récupère les réservations d'un utilisateur spécifique
        } else {
            // Retourne une erreur si l'ID utilisateur est manquant pour les requêtes GET
            http_response_code(400); // Bad Request
            echo json_encode(["success" => false, "message" => "ID utilisateur manquant pour la récupération des réservations. Pour récupérer toutes les réservations, utilisez un endpoint d'administration."]);
        }
        break;
    case 'PUT':
        $data = json_decode(file_get_contents("php://input"), true); // Décode les données JSON envoyées
        handleUpdateReservationStatus($data, $conn); // Appelle la fonction pour mettre à jour le statut
        break;
    case 'DELETE':
        // La suppression directe n'est généralement pas recommandée pour les réservations.
        // On préfère l'annulation (PUT avec statut 'Annulée').
        http_response_code(405); // Method Not Allowed
        echo json_encode(["success" => false, "message" => "La méthode DELETE n'est pas implémentée pour les réservations. Utilisez PUT pour annuler."]);
        break; // Utilisation de break au lieu de exit() pour fermer la connexion
    default:
        http_response_code(405); // Method Not Allowed
        echo json_encode(["success" => false, "message" => "Méthode non autorisée."]);
        break; // Utilisation de break au lieu de exit() pour fermer la connexion
}

$conn->close(); // Fermer la connexion à la base de données à la fin du script principal

// Fonction pour créer une nouvelle réservation
function handleCreateReservation($data, $conn)
{
    $userId = $data['userId'] ?? null;
    $roomId = $data['roomId'] ?? null;
    $roomName = $data['roomName'] ?? null;
    $checkInDate = $data['checkIn'] ?? null;
    $checkOutDate = $data['checkOut'] ?? null;
    $numberOfNights = $data['numberOfNights'] ?? null;
    $totalPrice = $data['totalPrice'] ?? null;
    $status = $data['status'] ?? 'Confirmée'; // Par défaut 'Confirmée'
    $imageUrl = $data['imageUrl'] ?? null; // L'URL de l'image de la chambre
    error_log("checkOut reçu: " . $checkOutDate);
    // Vérifie si toutes les données requises sont présentes
    if (empty($userId) || empty($roomId) || empty($roomName) || empty($checkInDate) || empty($checkOutDate) || empty($numberOfNights) || empty($totalPrice)) {
        http_response_code(400); // Bad Request
        echo json_encode(["success" => false, "message" => "Données de réservation incomplètes. Veuillez fournir toutes les informations nécessaires."]);
        exit();
    }

    // --- Validation robuste des dates ---
    $checkInDateTime = DateTime::createFromFormat('Y-m-d', $checkInDate);
    $checkOutDateTime = DateTime::createFromFormat('Y-m-d', $checkOutDate);

    // Vérifier si les dates sont valides et correspondent au format YYYY-MM-DD
    if (
        $checkInDateTime === false || $checkOutDateTime === false ||
        $checkInDateTime->format('Y-m-d') !== $checkInDate || $checkOutDateTime->format('Y-m-d') !== $checkOutDate
    ) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Format de date invalide. Utilisez YYYY-MM-DD."]);
        exit();
    }

    $today = new DateTime(date('Y-m-d')); // Date d'aujourd'hui sans l'heure

    // Vérifier si la date de départ est postérieure à la date d'arrivée
    if ($checkInDateTime >= $checkOutDateTime) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "La date de départ doit être postérieure à la date d'arrivée."]);
        exit();
    }
    // Vérifier si la date d'arrivée n'est pas dans le passé
    if ($checkInDateTime < $today) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "La date d'arrivée ne peut pas être dans le passé."]);
        exit();
    }
    // --- Fin de la validation des dates ---


    // Début de la transaction pour garantir l'atomicité des opérations
    $conn->begin_transaction();

    try {
        // 1. Vérifier la disponibilité de la chambre et la verrouiller pour la transaction
        // Utilisation de 'FOR UPDATE' pour verrouiller la ligne et éviter les conditions de concurrence
        $stmt_room_check = $conn->prepare("SELECT availability FROM rooms WHERE id = ? FOR UPDATE");
        if ($stmt_room_check === false) {
            throw new Exception("Erreur de préparation de la vérification de chambre: " . $conn->error);
        }
        // 's' car room_id est VARCHAR
        $stmt_room_check->bind_param("s", $roomId);
        $stmt_room_check->execute();
        $result_room_check = $stmt_room_check->get_result();
        $room_data = $result_room_check->fetch_assoc();
        $stmt_room_check->close();

        if (!$room_data || $room_data['availability'] <= 0) {
            // Si la chambre n'existe pas ou n'est plus disponible, annuler la transaction
            throw new Exception("Chambre non disponible ou ID de chambre invalide.");
        }

        // 2. Insérer la nouvelle réservation
        // Types de paramètres : i (int: userId), s (string: roomId), s (string: roomName),
        // s (string: checkInDate), s (string: checkOutDate), i (int: numberOfNights),
        // d (double/decimal: totalPrice), s (string: status), s (string: imageUrl)
        $stmt = $conn->prepare("INSERT INTO reservations (user_id, room_id, room_name, check_in_date, check_out_date, number_of_nights, total_price, status, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt === false) {
            throw new Exception("Erreur de préparation de la création de réservation: " . $conn->error);
        }
        $stmt->bind_param("isssisdss", $userId, $roomId, $roomName, $checkInDate, $checkOutDate, $numberOfNights, $totalPrice, $status, $imageUrl);

        if (!$stmt->execute()) {
            throw new Exception("Erreur lors de l'exécution de la création de réservation: " . $stmt->error);
        }
        $reservationId = $conn->insert_id; // Récupère l'ID de la réservation nouvellement insérée
        $stmt->close();

        // 3. Mettre à jour la disponibilité de la chambre
        $stmt_room_update = $conn->prepare("UPDATE rooms SET availability = availability - 1 WHERE id = ?");
        if ($stmt_room_update === false) {
            throw new Exception("Erreur de préparation de la mise à jour de chambre: " . $conn->error);
        }
        $stmt_room_update->bind_param("s", $roomId); // 's' pour room_id qui est VARCHAR
        if (!$stmt_room_update->execute()) {
            throw new Exception("Erreur lors de l'exécution de la mise à jour de disponibilité de la chambre: " . $stmt_room_update->error);
        }
        $stmt_room_update->close();

        $conn->commit(); // Valide la transaction si toutes les opérations ont réussi

        http_response_code(201); // Created
        echo json_encode(["success" => true, "message" => "Réservation créée avec succès !", "reservation_id" => $reservationId]);
    } catch (Exception $e) {
        $conn->rollback(); // Annule la transaction en cas d'erreur
        http_response_code(500); // Internal Server Error
        error_log("Erreur de création de réservation: " . $e->getMessage()); // Log l'erreur complète pour le débogage
        echo json_encode(["success" => false, "message" => "Erreur lors de la création de la réservation : " . $e->getMessage()]);
    }
    exit(); // Termine le script
}

// Fonction pour récupérer les réservations d'un utilisateur spécifique
function handleGetUserReservations($userId, $conn)
{
    // Prépare la requête pour récupérer les réservations de l'utilisateur
    // Joindre avec 'users' pour obtenir le nom d'utilisateur et 'rooms' pour l'image
    // L'image_url est maintenant directement dans la table reservations
    $stmt = $conn->prepare("SELECT r.id, r.user_id, r.room_id, r.room_name, r.check_in_date, r.check_out_date, r.number_of_nights, r.total_price, r.status, r.reservation_date, r.image_url, u.username AS user_username
                              FROM reservations r
                              JOIN users u ON r.user_id = u.id
                              WHERE r.user_id = ? ORDER BY r.reservation_date DESC");
    if ($stmt === false) {
        http_response_code(500);
        error_log("Erreur de préparation (GET user reservations): " . $conn->error);
        echo json_encode(["success" => false, "message" => "Erreur de préparation de la requête de récupération des réservations."]);
        exit();
    }
    $stmt->bind_param("i", $userId); // Lie l'ID utilisateur ('i' pour int)
    $stmt->execute();
    $result = $stmt->get_result();

    $reservations = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $reservations[] = $row;
        }
    }
    http_response_code(200); // OK
    echo json_encode(["success" => true, "reservations" => $reservations]);
    $stmt->close();
    exit();
}


// Fonction pour mettre à jour le statut d'une réservation (ex: annulation)
function handleUpdateReservationStatus($data, $conn)
{
    $reservationId = $data['reservationId'] ?? null;
    $userId = $data['userId'] ?? null; // Pour vérifier que l'utilisateur est bien le propriétaire de la réservation
    $status = $data['status'] ?? 'Annulée'; // Par défaut 'Annulée'
    $roomId = $data['roomId'] ?? null; // Ajouté pour mettre à jour la disponibilité de la chambre

    // Vérifie si les données requises sont présentes
    if (empty($reservationId) || empty($userId) || empty($status) || empty($roomId)) {
        http_response_code(400); // Bad Request
        echo json_encode(["success" => false, "message" => "ID de réservation, ID utilisateur, ID de chambre ou statut manquant pour la mise à jour."]);
        exit();
    }

    // Début de la transaction
    $conn->begin_transaction();

    try {
        // 1. Mettre à jour le statut de la réservation
        $stmt = $conn->prepare("UPDATE reservations SET status = ? WHERE id = ? AND user_id = ?");
        if ($stmt === false) {
            throw new Exception("Erreur de préparation de la mise à jour du statut: " . $conn->error);
        }
        $stmt->bind_param("sii", $status, $reservationId, $userId); // Lie les paramètres (s: string, i: int, i: int)

        if (!$stmt->execute()) {
            throw new Exception("Erreur lors de l'exécution de la mise à jour du statut de la réservation: " . $stmt->error);
        }

        if ($stmt->affected_rows > 0) {
            // 2. Mettre à jour la disponibilité de la chambre si c'est une annulation
            if ($status === 'Annulée') {
                $stmt_room_update = $conn->prepare("UPDATE rooms SET availability = availability + 1 WHERE id = ?");
                if ($stmt_room_update === false) {
                    throw new Exception("Erreur de préparation de la mise à jour de disponibilité (annulation): " . $conn->error);
                }
                $stmt_room_update->bind_param("s", $roomId); // 's' pour room_id qui est VARCHAR
                if (!$stmt_room_update->execute()) {
                    throw new Exception("Erreur lors de l'exécution de la mise à jour de disponibilité de la chambre: " . $stmt_room_update->error);
                }
                $stmt_room_update->close();
            }
            $conn->commit(); // Valide la transaction
            http_response_code(200); // OK
            echo json_encode(["success" => true, "message" => "Statut de la réservation mis à jour avec succès."]);
        } else {
            $conn->rollback(); // Annule la transaction
            http_response_code(404); // Not Found ou 403 Forbidden si l'utilisateur n'est pas le propriétaire
            echo json_encode(["success" => false, "message" => "Réservation non trouvée ou non autorisée."]);
        }
        $stmt->close();
    } catch (Exception $e) {
        $conn->rollback(); // Annule la transaction en cas d'erreur
        http_response_code(500); // Internal Server Error
        error_log("Erreur de mise à jour du statut de réservation: " . $e->getMessage()); // Log l'erreur complète
        echo json_encode(["success" => false, "message" => "Erreur lors de la mise à jour du statut de la réservation : " . $e->getMessage()]);
    }
    exit();
}
