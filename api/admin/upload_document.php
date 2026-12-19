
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

// POST method
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "status" => false,
        "message" => "Only POST method allowed"
    ]);
    exit;
}

// Required document ID
$required_document_id = (int)($_POST["required_document_id"] ?? 0);

if ($required_document_id <= 0 || !isset($_FILES["document"])) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Document ID and PDF file required"
    ]);
    exit;
}

$file = $_FILES["document"];

// Upload error check
if ($file["error"] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "File upload failed"
    ]);
    exit;
}

// Maximum 10 MB
if ($file["size"] > 10 * 1024 * 1024) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Maximum file size is 10 MB"
    ]);
    exit;
}

// Check PDF MIME type
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file["tmp_name"]);

if ($mime !== "application/pdf") {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Only PDF files allowed"
    ]);
    exit;
}

// Check PDF signature
$handle = fopen($file["tmp_name"], "rb");
$signature = fread($handle, 5);
fclose($handle);

if ($signature !== "%PDF-") {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid PDF file"
    ]);
    exit;
}

try {

    // Check required document
    $check = $pdo->prepare("
        SELECT id FROM required_documents
        WHERE id = :id
    ");

    $check->execute(["id" => $required_document_id]);

    if (!$check->fetch()) {
        http_response_code(404);
        echo json_encode([
            "status" => false,
            "message" => "Required document not found"
        ]);
        exit;
    }

    // Secure storage filename
    $stored_filename = bin2hex(random_bytes(16)) . ".pdf";

    // Private upload folder
    $uploadDir = dirname(__DIR__, 2) . "/private_uploads/";

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0750, true);
    }

    $filePath = $uploadDir . $stored_filename;

    if (!move_uploaded_file($file["tmp_name"], $filePath)) {
        throw new RuntimeException("File could not be saved");
    }

    try {

        $pdo->beginTransaction();

        // Save document information
        $stmt = $pdo->prepare("
            INSERT INTO documents
            (required_document_id, uploaded_by, original_filename,
             stored_filename, file_path, file_type, file_size)
            VALUES
            (:document_id, :uploaded_by, :original_filename,
             :stored_filename, :file_path, :file_type, :file_size)
        ");

        $stmt->execute([
            "document_id" => $required_document_id,
            "uploaded_by" => $_SESSION["user_id"],
            "original_filename" => basename($file["name"]),
            "stored_filename" => $stored_filename,
            "file_path" => $filePath,
            "file_type" => $mime,
            "file_size" => $file["size"]
        ]);

        // Make document available
        $availability = $pdo->prepare("
            INSERT INTO document_availability
            (required_document_id, status, updated_by)
            VALUES (:id, 'available', :admin_id)
            ON DUPLICATE KEY UPDATE
            status = 'available',
            updated_by = :admin_id_update
        ");

        $availability->execute([
            "id" => $required_document_id,
            "admin_id" => $_SESSION["user_id"],
            "admin_id_update" => $_SESSION["user_id"]
        ]);

        $pdo->commit();

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if (file_exists($filePath)) {
            unlink($filePath);
        }

        throw $e;
    }

    echo json_encode([
        "status" => true,
        "message" => "PDF uploaded successfully",
        "stored_filename" => $stored_filename
    ]);

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Document upload failed"
    ]);
}

?>
