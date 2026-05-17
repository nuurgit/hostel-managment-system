<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, GET");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Isku xidhka Database-ka
$host = "localhost";
$db_name = "hms_db";
$username = "root";
$password = "";
$conn = null;

try {
    $conn = new PDO("mysql:host=" . $host . ";dbname=" . $db_name, $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $exception) {
    echo json_encode(["status" => "error", "message" => "Database connection failed: " . $exception->getMessage()]);
    exit();
}

// Akhriso xogta soo gashay (JSON)
$data = json_decode(file_get_contents("php://input"), true);
$action = isset($_GET['action']) ? $_GET['action'] : '';

switch($action) {
    
    // --- 1. LOGIN SYSTEM ---
    case 'login':
        $user = $data['username'];
        $pass = $data['password'];
        $type = $data['type']; // admin, staff, ama student

        if ($type === 'admin' && $pass === '1234') { // Admin-ka guud ee code-ka ku dhex jiray
            echo json_encode(["status" => "success", "role" => "admin", "name" => "System Admin"]);
        } 
        elseif ($type === 'staff') {
            $stmt = $conn->prepare("SELECT * FROM staff WHERE username = :u");
            $stmt->execute(['u' => $user]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && password_verify($pass, $row['password'])) {
                echo json_encode(["status" => "success", "role" => $row['role'], "name" => $row['name']]);
            } else {
                echo json_encode(["status" => "error", "message" => "Username ama Password khaldan!"]);
            }
        } 
        elseif ($type === 'student') {
            $stmt = $conn->prepare("SELECT * FROM students WHERE student_id = :id");
            $stmt->execute(['id' => $user]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && $pass === $row['password']) { // Ama password_verify haddii aad hash garayso
                echo json_encode(["status" => "success", "role" => "student", "student_data" => $row]);
            } else {
                echo json_encode(["status" => "error", "message" => "ID ama Password khaldan!"]);
            }
        }
        break;

    // --- 2. GET ALL DATA ---
    case 'get_dashboard_data':
        // Soo qaad ardayda
        $stmt = $conn->prepare("SELECT * FROM students ORDER BY id DESC");
        $stmt->execute();
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // U samee payment history arday kasta
        foreach($students as &$s) {
            $st = $conn->prepare("SELECT amount, payment_date AS date FROM payment_history WHERE student_id = :id");
            $st->execute(['id' => $s['student_id']]);
            $s['history'] = $st->fetchAll(PDO::FETCH_ASSOC);
            $s['paid'] = (float)$s['paid'];
            $s['room'] = (int)$s['room'];
        }

        // Soo qaad dayactirka
        $stmt = $conn->prepare("SELECT * FROM maintenance ORDER BY id DESC");
        $stmt->execute();
        $maint = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Soo qaad shaqaalaha
        $stmt = $conn->prepare("SELECT id, name, username, role FROM staff ORDER BY id DESC");
        $stmt->execute();
        $staff = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            "status" => "success",
            "students" => $students,
            "maintenance" => $maint,
            "staff" => $staff
        ]);
        break;

    // --- 3. STUDENT CRUD ---
    case 'add_student':
        if($conn->prepare("SELECT id FROM students WHERE room = ?")->execute([$data['room']]) && $conn->prepare("SELECT id FROM students WHERE room = ?")->fetch()) {
            echo json_encode(["status" => "error", "message" => "Qolkan waa la degan yahay!"]);
            break;
        }
        $pass = $data['id'] . "123"; // Password-ka koowaad
        $stmt = $conn->prepare("INSERT INTO students (student_id, name, room, phone, password) VALUES (:id, :n, :r, :p, :pass)");
        $stmt->execute(['id' => $data['id'], 'n' => $data['name'], 'r' => $data['room'], 'p' => $data['phone'], 'pass' => $pass]);
        echo json_encode(["status" => "success"]);
        break;

    case 'edit_student':
        $stmt = $conn->prepare("UPDATE students SET name = :n, room = :r, phone = :p WHERE student_id = :id");
        $stmt->execute(['n' => $data['name'], 'r' => $data['room'], 'p' => $data['phone'], 'id' => $data['id']]);
        echo json_encode(["status" => "success"]);
        break;

    case 'delete_student':
        $stmt = $conn->prepare("DELETE FROM students WHERE student_id = :id");
        $stmt->execute(['id' => $data['id']]);
        echo json_encode(["status" => "success"]);
        break;

    // --- 4. PAYMENTS ---
    case 'add_payment':
        $id = $data['id'];
        $amount = (float)$data['amount'];

        // Cusboonaysii lacagta ardayga bixiyay
        $stmt = $conn->prepare("UPDATE students SET paid = paid + :amt WHERE student_id = :id");
        $stmt->execute(['amt' => $amount, 'id' => $id]);

        // Ku dar shaxda taariikhda lacagaha
        $stmt2 = $conn->prepare("INSERT INTO payment_history (student_id, amount) VALUES (:id, :amt)");
        $stmt2->execute(['id' => $id, 'amt' => $amount]);

        echo json_encode(["status" => "success"]);
        break;

    // --- 5. MAINTENANCE ---
    case 'add_maintenance':
        $stmt = $conn->prepare("INSERT INTO maintenance (room, issue) VALUES (:r, :i)");
        $stmt->execute(['r' => $data['room'], 'i' => $data['issue']]);
        echo json_encode(["status" => "success"]);
        break;

    case 'solve_maintenance':
        $stmt = $conn->prepare("UPDATE maintenance SET status = 'Solved' WHERE id = :id");
        $stmt->execute(['id' => $data['id']]);
        echo json_encode(["status" => "success"]);
        break;

    // --- 6. STAFF ACCOUNT CRUD ---
    case 'add_staff':
        $hashed_pass = password_hash($data['password'], PASSWORD_BCRYPT);
        $stmt = $conn->prepare("INSERT INTO staff (name, username, password, role) VALUES (:n, :u, :p, :r)");
        try {
            $stmt->execute(['n' => $data['name'], 'u' => $data['username'], 'p' => $hashed_pass, 'r' => $data['role']]);
            echo json_encode(["status" => "success"]);
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => "Username-kan horey ayaa loo isticmaalay!"]);
        }
        break;

    case 'delete_staff':
        $stmt = $conn->prepare("DELETE FROM staff WHERE id = :id");
        $stmt->execute(['id' => $data['id']]);
        echo json_encode(["status" => "success"]);
        break;

    default:
        echo json_encode(["status" => "error", "message" => "Invalid action!"]);
        break;
}
?>