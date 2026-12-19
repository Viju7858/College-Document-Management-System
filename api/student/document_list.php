
<?php

header("Content-Type: application/json");

require_once dirname(__DIR__, 2) . "/config/database.php";

session_start();

// Student authentication
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "student") {
    http_response_code(403);
    echo json_encode([
        "status" => false,
        "message" => "Student access denied"
    ]);
    exit;
}

// Get student department and class
$stmt = $pdo->prepare("
    SELECT department_id, class_id
    FROM users
    WHERE id = :user_id
    AND role = 'student'
    AND is_active = 1
");

$stmt->execute([
    "user_id" => $_SESSION["user_id"]
]);

$student = $stmt->fetch();

if (!$student) {
    http_response_code(404);
    echo json_encode([
        "status" => false,
        "message" => "Student not found"
    ]);
    exit;
}

// Fetch required documents
$sql = "
    SELECT
        rd.id,
        rd.document_title,
        rd.description,
        rd.deadline,
        rd.is_required,
        COALESCE(da.status, 'pending') AS status,

        CASE
            WHEN EXISTS (
                SELECT 1
                FROM documents doc
                WHERE doc.required_document_id = rd.id
            )
            THEN 1
            ELSE 0
        END AS has_file

    FROM required_documents rd

    LEFT JOIN document_availability da
        ON rd.id = da.required_document_id

    WHERE rd.department_id = :department_id
    AND rd.class_id = :class_id

    ORDER BY rd.created_at DESC
";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    "department_id" => $student["department_id"],
    "class_id" => $student["class_id"]
]);

$documents = $stmt->fetchAll();

foreach ($documents as &$document) {
    $document["id"] = (int)$document["id"];
    $document["is_required"] = (int)$document["is_required"];
    $document["has_file"] = (bool)$document["has_file"];
}

unset($document);

echo json_encode([
    "status" => true,
    "message" => "Documents fetched successfully",
    "total_documents" => count($documents),
    "documents" => $documents
]);

?>
