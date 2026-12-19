<?php

header("Content-Type: application/json");

require_once dirname(__DIR__, 2) . "/config/database.php";

session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin") {
  http_response_code(403);
  echo json_encode([
    "status" => false,
    "message" => "Access denied"
  ]);
  exit;
}

// Total students
$totalStudents = $pdo->query(
  "SELECT COUNT(*) FROM users WHERE role = 'student'"
)->fetchColumn();

// Total required documents
$totalDocuments = $pdo->query(
  "SELECT COUNT(*) FROM required_documents"
)->fetchColumn();

// Available documents
$availableDocuments = $pdo->query(
  "SELECT COUNT(*) FROM document_availability WHERE status = 'available'"
)->fetchColumn();

// Pending documents
$pendingDocuments = $pdo->query(
  "SELECT COUNT(*) FROM document_availability WHERE status = 'pending'"
)->fetchColumn();

// Unavailable documents
$unavailableDocuments = $pdo->query(
  "SELECT COUNT(*) FROM document_availability WHERE status = 'unavailable'"
)->fetchColumn();

// Department-wise student statistics
$departmentQuery = "
    SELECT
        d.department_name,
        COUNT(u.id) AS total_students
    FROM departments d
    LEFT JOIN users u
        ON d.id = u.department_id
        AND u.role = 'student'
    GROUP BY d.id, d.department_name
    ORDER BY d.department_name
";

$departmentStmt = $pdo->query($departmentQuery);
$departmentStats = $departmentStmt->fetchAll();


// Recent document uploads

$recentUploadsQuery = "
    SELECT
        doc.id,
        rd.document_title,
        u.full_name AS uploaded_by,
        doc.original_filename,
        doc.uploaded_at
    FROM documents doc
    INNER JOIN required_documents rd
        ON doc.required_document_id = rd.id
    INNER JOIN users u
        ON doc.uploaded_by = u.id
    ORDER BY doc.uploaded_at DESC
    LIMIT 5
";

$recentUploadsStmt = $pdo->query($recentUploadsQuery);
$recentUploads = $recentUploadsStmt->fetchAll();


echo json_encode([
  "status" => true,
  "message" => "Dashboard statistics fetched successfully",
  "data" => [
    "total_students" => (int) $totalStudents,
    "total_documents" => (int) $totalDocuments,
    "available_documents" => (int) $availableDocuments,
    "pending_documents" => (int) $pendingDocuments,
    "unavailable_documents" => (int) $unavailableDocuments,
    "department_statistics" => $departmentStats,
    "recent_uploads" => $recentUploads
  ]
]);

?>