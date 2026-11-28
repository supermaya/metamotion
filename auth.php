<?php
require_once __DIR__ . '/config.php';

// CORS 헤더 설정
header('Content-Type: application/json; charset=utf-8');

// 허용 도메인 화이트리스트
$allowedOrigins = [
    'https://metamotion.io',
    'https://www.metamotion.io',
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');

// OPTIONS 요청 처리
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// 로그인
if ($method === 'POST' && $action === 'login') {
    $data = json_decode(file_get_contents('php://input'), true);
    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';

    if (!is_string($email) || !is_string($password) || $email === '' || $password === '') {
        http_response_code(400);
        echo json_encode(['error' => '이메일과 비밀번호를 입력하세요.']);
        exit;
    }

    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id, email, password_hash FROM admin_users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Could not renew the session ID.');
            }
            $_SESSION['admin_id'] = $user['id'];
            $_SESSION['admin_email'] = $user['email'];

            echo json_encode([
                'success' => true,
                'email' => $user['email']
            ]);
        } else {
            http_response_code(401);
            echo json_encode(['error' => '이메일 또는 비밀번호가 올바르지 않습니다.']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => '로그인 처리 중 오류가 발생했습니다.']);
    }
    exit;
}

// 로그아웃
if ($method === 'POST' && $action === 'logout') {
    session_destroy();
    echo json_encode(['success' => true]);
    exit;
}

// 세션 확인
if ($method === 'GET' && $action === 'check') {
    if (isset($_SESSION['admin_id'])) {
        echo json_encode([
            'authenticated' => true,
            'email' => $_SESSION['admin_email']
        ]);
    } else {
        echo json_encode(['authenticated' => false]);
    }
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid request']);
?>
