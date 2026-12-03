<?php
session_start();
header('Content-Type: application/json; charset=UTF-8');
require dirname(__DIR__) . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Метод не поддерживается.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$sessionId = (int)($input['session_id'] ?? 0);
$seats = $input['seats'] ?? [];
$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$email = $userId ? ($_SESSION['user_email'] ?? '') : strtolower(trim($input['email'] ?? ''));

if ($sessionId < 1 || !is_array($seats) || count($seats) === 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Не выбраны места или сеанс.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Укажите корректный e-mail.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Получаем информацию о сеансе, таблице планировки и ценах
$stmt = $pdo->prepare("
    SELECT 
        s.id,
        hl.seats_table_name,
        COALESCE(pp.price_type_1, 400) AS price_1,
        COALESCE(pp.price_type_2, 500) AS price_2,
        COALESCE(pp.price_type_3, 550) AS price_3
    FROM sessions s
    JOIN halls h ON s.hall_id = h.id
    JOIN hall_layouts hl ON h.layout_id = hl.id
    LEFT JOIN session_policies sp ON sp.session_id = s.id
    LEFT JOIN price_policies pp ON sp.policy_id = pp.id
    WHERE s.id = :sid
    LIMIT 1
");
$stmt->execute(['sid' => $sessionId]);
$session = $stmt->fetch();

if (!$session) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Сеанс не найден.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$allowedTables = ['hall_layout_1', 'hall_layout_2', 'hall_layout_3'];
$tableName = $session['seats_table_name'];
if (!in_array($tableName, $allowedTables, true)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Ошибка планировки зала.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$prices = [
    1 => (float)$session['price_1'],
    2 => (float)$session['price_2'],
    3 => (float)$session['price_3'],
];

// Уникальный код заказа
$orderCode = 'ORD-' . date('Ymd') . '-' . random_int(1000, 9999);

try {
    $pdo->beginTransaction();

    $checkSeatStmt = $pdo->prepare("SELECT seat_id, seat_type FROM {$tableName} WHERE seat_id = :seat_id LIMIT 1");
    $insertTicketStmt = $pdo->prepare("
        INSERT INTO tickets (order_code, user_id, buyer_email, session_id, seat_id, seat_type, price)
        VALUES (:order_code, :user_id, :buyer_email, :session_id, :seat_id, :seat_type, :price)
    ");

    foreach ($seats as $rawSeatId) {
        $seatId = trim((string)$rawSeatId);

        // Проверяем, существует ли место в планировке
        $checkSeatStmt->execute(['seat_id' => $seatId]);
        $seatRow = $checkSeatStmt->fetch();
        if (!$seatRow) {
            throw new RuntimeException("Место {$seatId} не существует в этом зале.");
        }

        $seatType = (int)$seatRow['seat_type'];
        $price = $prices[$seatType] ?? $prices[1];

        // Вставка сработает только если место свободно (иначе сработает UNIQUE KEY unique_session_seat)
        $insertTicketStmt->execute([
            'order_code' => $orderCode,
            'user_id' => $userId,
            'buyer_email' => $email,
            'session_id' => $sessionId,
            'seat_id' => $seatId,
            'seat_type' => $seatType,
            'price' => $price,
        ]);
    }

    $pdo->commit();

    // Запоминаем последний заказ в сессии (чтобы гость мог скачать свой чек)
    $_SESSION['guest_orders'][] = $orderCode;

    echo json_encode([
        'ok' => true,
        'order_code' => $orderCode,
        'email' => $email,
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Код 23000 — нарушение уникальности (место успели купить секунду назад)
    if ($e->getCode() === '23000') {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'Одно из выбранных мест уже успели выкупить. Обновите схему зала.'], JSON_UNESCAPED_UNICODE);
    } else {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Ошибка базы данных при оформлении заказа.'], JSON_UNESCAPED_UNICODE);
    }
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}