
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

// Only POST method
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "status" => false,
        "message" => "Only POST method allowed"
    ]);
    exit;
}

// Get JSON data
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON data"
    ]);
    exit;
}

// Get student details
$full_name = trim($data["full_name"] ?? "");
$prn_no = trim($data["prn_no"] ?? "");
$email = trim($data["email"] ?? "");
$mobile = trim($data["mobile"] ?? "");
$password = $data["password"] ?? "";
$department_id = (int)($data["department_id"] ?? 0);
$class_id = (int)($data["class_id"] ?? 0);

// Validate required fields
if (
    $full_name === "" ||
    $prn_no === "" ||
    $email === "" ||
    $password === "" ||
    $department_id <= 0 ||
    $class_id <= 0
) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "All required fields must be filled"
    ]);
    exit;
}

// Validate email
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid email address"
    ]);
    exit;
}

// Password validation
if (strlen($password) < 8) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Password must be at least 8 characters"
    ]);
    exit;
}

try {

    // Check department and class
    $checkClass = $pdo->prepare("
        SELECT id FROM classes
        WHERE id = :class_id
        AND department_id = :department_id
        AND is_active = 1
    ");

    $checkClass->execute([
        "class_id" => $class_id,
        "department_id" => $department_id
    ]);

    if (!$checkClass->fetch()) {
        http_response_code(400);
        echo json_encode([
            "status" => false,
            "message" => "Invalid department or class"
        ]);
        exit;
    }

    // Hash password
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    // Insert student
    $sql = "
        INSERT INTO users
        (full_name, prn_no, email, mobile, password,
         role, department_id, class_id, is_active)
        VALUES
        (:full_name, :prn_no, :email, :mobile, :password,
         'student', :department_id, :class_id, 1)
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "full_name" => $full_name,
        "prn_no" => $prn_no,
        "email" => $email,
        "mobile" => $mobile,
        "password" => $hashedPassword,
        "department_id" => $department_id,
        "class_id" => $class_id
    ]);

    echo json_encode([
        "status" => true,
        "message" => "Student registered successfully",
        "student_id" => (int)$pdo->lastInsertId()
    ]);

} catch (PDOException $e) {

    if ($e->getCode() == "23000") {
        http_response_code(409);
        echo json_encode([
            "status" => false,
            "message" => "PRN number or email already exists"
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            "status" => false,
            "message" => "Student registration failed"
        ]);
    }
}

?>
