
<?php

header("Content-Type: application/json");

require_once dirname(__DIR__, 2) . "/config/database.php";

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

$login_id = trim($data["login_id"] ?? "");
$password = $data["password"] ?? "";

if ($login_id === "" || $password === "") {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Login ID and password required"
    ]);
    exit;
}

// Admin email OR Student PRN login
$sql = "SELECT * FROM users
        WHERE email = :email
        OR prn_no = :prn
        LIMIT 1";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    "email" => $login_id,
    "prn" => $login_id
]);

$user = $stmt->fetch();

if (!$user || !password_verify($password, $user["password"])) {
    http_response_code(401);
    echo json_encode([
        "status" => false,
        "message" => "Invalid login ID or password"
    ]);
    exit;
}

if ((int)$user["is_active"] !== 1) {
    http_response_code(403);
    echo json_encode([
        "status" => false,
        "message" => "Account inactive"
    ]);
    exit;
}

session_start();
session_regenerate_id(true);

$_SESSION["user_id"] = $user["id"];
$_SESSION["role"] = $user["role"];

unset($user["password"]);

echo json_encode([
    "status" => true,
    "message" => "Login successful",
    "user" => $user
]);

?>
