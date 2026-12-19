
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

// Get logged-in student
$stmt = $pdo->prepare("
    SELECT id, full_name, prn_no, department_id, class_id
    FROM users
    WHERE id = :user_id AND role = 'student'
");

$stmt->execute([
    "user_id" => $_SESSION["user_id"]
]);

$student = $stmt->fetch();

if (!$student || !$student["department_id"] || !$student["class_id"]) {
    http_response_code(404);
    echo json_encode([
        "status" => false,
        "message" => "Student details not found"
    ]);
    exit;
}

// Get document statistics
$sql = "
    SELECT
        COUNT(*) AS total_documents,

        SUM(
            CASE WHEN COALESCE(da.status, 'pending') = 'available'
            THEN 1 ELSE 0 END
        ) AS available_documents,

        SUM(
            CASE WHEN COALESCE(da.status, 'pending') = 'pending'
            THEN 1 ELSE 0 END
        ) AS pending_documents,

        SUM(
            CASE WHEN COALESCE(da.status, 'pending') = 'unavailable'
            THEN 1 ELSE 0 END
        ) AS unavailable_documents

    FROM required_documents rd

    LEFT JOIN document_availability da
        ON rd.id = da.required_document_id

    WHERE rd.department_id = :department_id
    AND rd.class_id = :class_id
    AND rd.is_required = 1
";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    "department_id" => $student["department_id"],
    "class_id" => $student["class_id"]
]);

$stats = $stmt->fetch();

$total = (int)$stats["total_documents"];
$available = (int)$stats["available_documents"];

$remaining = $total - $available;

$percentage = $total > 0
    ? round(($available / $total) * 100, 2)
    : 0;

// Response
echo json_encode([
    "status" => true,
    "message" => "Student dashboard fetched successfully",

    "student" => [
        "name" => $student["full_name"],
        "prn_no" => $student["prn_no"]
    ],

    "data" => [
        "total_documents" => $total,
        "available_documents" => $available,
        "pending_documents" => (int)$stats["pending_documents"],
        "unavailable_documents" => (int)$stats["unavailable_documents"],
        "remaining_documents" => $remaining,
        "completion_percentage" => $percentage
    ]
]);

?>
