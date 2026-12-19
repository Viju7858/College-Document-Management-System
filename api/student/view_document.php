
<?php

require_once dirname(__DIR__, 2) . "/config/database.php";

session_start();

// Student authentication
if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "student"
) {
    http_response_code(403);
    exit("Access denied");
}

// Get document ID
$document_id = (int)($_GET["id"] ?? 0);

if ($document_id <= 0) {
    http_response_code(400);
    exit("Invalid document ID");
}

// Check student and document access
$sql = "
    SELECT doc.stored_filename, doc.original_filename,
           doc.file_type, rd.document_title
    FROM documents doc

    INNER JOIN required_documents rd
        ON doc.required_document_id = rd.id

    INNER JOIN users u
        ON u.department_id = rd.department_id
        AND u.class_id = rd.class_id

    WHERE doc.id = :document_id
    AND u.id = :user_id
    AND u.role = 'student'
    AND u.is_active = 1
    AND rd.is_required IN (0, 1)

    LIMIT 1
";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    "document_id" => $document_id,
    "user_id" => $_SESSION["user_id"]
]);

$document = $stmt->fetch();

if (!$document) {
    http_response_code(404);
    exit("Document not found or access denied");
}

// Private file path
$filePath = dirname(__DIR__, 2)
    . "/private_uploads/"
    . $document["stored_filename"];

if (!is_file($filePath)) {
    http_response_code(404);
    exit("PDF file not found");
}

// Display PDF in browser
header("Content-Type: application/pdf");
header("Content-Disposition: inline; filename=\"document.pdf\"");
header("Content-Length: " . filesize($filePath));
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store");

readfile($filePath);
exit;

?>
