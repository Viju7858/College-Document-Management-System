
<?php

header("Content-Type: application/json");

require_once dirname(__DIR__, 2) . "/config/database.php";

session_start();

// Admin authentication
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
    http_response_code(403);
    echo json_encode([
        "status" => false,
        "message" => "Access denied"
    ]);
    exit;
}

// POST method check
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "status" => false,
        "message" => "Only POST method allowed"
    ]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON data"
    ]);
    exit;
}

// Get data
$department_id = (int)($data["department_id"] ?? 0);
$class_id = (int)($data["class_id"] ?? 0);
$title = trim($data["document_title"] ?? "");
$description = trim($data["description"] ?? "");
$deadline = $data["deadline"] ?? null;
$is_required = $data["is_required"] ?? 1;

// Validation
if ($department_id <= 0 || $class_id <= 0 || $title === "") {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Department, class and document title are required"
    ]);
    exit;
}

if (!in_array($is_required, [0, 1], true)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid required document value"
    ]);
    exit;
}

if ($deadline !== null) {
    $date = DateTime::createFromFormat("Y-m-d", $deadline);

    if (!$date || $date->format("Y-m-d") !== $deadline) {
        http_response_code(400);
        echo json_encode([
            "status" => false,
            "message" => "Invalid deadline format. Use YYYY-MM-DD"
        ]);
        exit;
    }
}

try {

    // Verify department and class
    $check = $pdo->prepare("
        SELECT id
        FROM classes
        WHERE id = :class_id
        AND department_id = :department_id
        AND is_active = 1
    ");

    $check->execute([
        "class_id" => $class_id,
        "department_id" => $department_id
    ]);

    if (!$check->fetch()) {
        http_response_code(400);
        echo json_encode([
            "status" => false,
            "message" => "Invalid department or class"
        ]);
        exit;
    }

    // Insert document and availability together
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO required_documents
        (department_id, class_id, document_title,
         description, deadline, is_required, created_by)
        VALUES
        (:department_id, :class_id, :title,
         :description, :deadline, :is_required, :created_by)
    ");

    $stmt->execute([
        "department_id" => $department_id,
        "class_id" => $class_id,
        "title" => $title,
        "description" => $description,
        "deadline" => $deadline,
        "is_required" => $is_required,
        "created_by" => $_SESSION["user_id"]
    ]);

    $documentId = (int)$pdo->lastInsertId();

    // Default availability: pending
    $availability = $pdo->prepare("
        INSERT INTO document_availability
        (required_document_id, status, updated_by)
        VALUES (:document_id, 'pending', :admin_id)
    ");

    $availability->execute([
        "document_id" => $documentId,
        "admin_id" => $_SESSION["user_id"]
    ]);

    $pdo->commit();

    echo json_encode([
        "status" => true,
        "message" => "Required document added successfully",
        "document_id" => $documentId
    ]);

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to add required document"
    ]);
}

?>
