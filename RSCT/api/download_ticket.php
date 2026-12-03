<?php
session_start();
require dirname(__DIR__) . '/db.php';

$userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$userEmail = $_SESSION['user_email'] ?? '';
$guestOrders = $_SESSION['guest_orders'] ?? [];

$baseSql = "
    SELECT 
        t.id AS ticket_id,
        t.order_code,
        t.buyer_email,
        t.seat_id,
        t.seat_type,
        t.price,
        s.start_time,
        r.title AS movie_title,
        f.name AS format_name,
        h.hall_number,
        c.name AS cinema_name,
        c.address AS cinema_address
    FROM tickets t
    JOIN sessions s ON t.session_id = s.id
    JOIN releases r ON s.release_id = r.id
    JOIN formats f ON s.format_id = f.id
    JOIN halls h ON s.hall_id = h.id
    JOIN cinemas c ON h.cinema_id = c.id
";

$tickets = [];

// Вариант 1: Скачивание всего заказа сразу после покупки (по order_code)
if (isset($_GET['order_code'])) {
    $orderCode = trim((string)$_GET['order_code']);
    $stmt = $pdo->prepare($baseSql . " WHERE t.order_code = :code ORDER BY t.id ASC");
    $stmt->execute(['code' => $orderCode]);
    $rows = $stmt->fetchAll();

    // Проверка прав: заказ должен принадлежать текущему пользователю или текущей гостевой сессии
    foreach ($rows as $row) {
        $isOwner = ($userId && ($row['buyer_email'] === $userEmail)) || in_array($orderCode, $guestOrders, true);
        if ($isOwner) {
            $tickets[] = $row;
        }
    }
}
// Вариант 2: Скачивание одного билета из личного кабинета
elseif (isset($_GET['ticket_id']) && $userId) {
    $ticketId = (int)$_GET['ticket_id'];
    $stmt = $pdo->prepare($baseSql . " WHERE t.id = :tid AND (t.user_id = :uid OR t.buyer_email = :email) LIMIT 1");
    $stmt->execute(['tid' => $ticketId, 'uid' => $userId, 'email' => $userEmail]);
    $row = $stmt->fetch();
    if ($row) {
        $tickets[] = $row;
    }
}
// Вариант 3: Массовая выгрузка из личного кабинета (POST)
elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $userId) {
    $mode = $_POST['export_mode'] ?? 'tab';
    $tab = $_POST['tab'] ?? 'upcoming';

    if ($mode === 'selected') {
        $ids = array_map('intval', $_POST['ticket_ids'] ?? []);
        if ($ids) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $sql = $baseSql . " WHERE t.id IN ($placeholders) AND (t.user_id = ? OR t.buyer_email = ?) ORDER BY s.start_time ASC, t.id ASC";
            $params = array_merge($ids, [$userId, $userEmail]);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $tickets = $stmt->fetchAll();
        }
    } elseif ($mode === 'period') {
        $dateFrom = ($_POST['date_from'] ?? '') . ' 00:00:00';
        $dateTo = ($_POST['date_to'] ?? '') . ' 23:59:59';
        $sql = $baseSql . " WHERE (t.user_id = :uid OR t.buyer_email = :email) AND s.start_time BETWEEN :dfrom AND :dto ORDER BY s.start_time ASC, t.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['uid' => $userId, 'email' => $userEmail, 'dfrom' => $dateFrom, 'dto' => $dateTo]);
        $tickets = $stmt->fetchAll();
    } else {
        // Текущая вкладка
        $sql = $baseSql . " WHERE (t.user_id = :uid OR t.buyer_email = :email)";
        if ($tab === 'upcoming') {
            $sql .= " AND s.start_time >= NOW() ORDER BY s.start_time ASC, t.id ASC";
        } elseif ($tab === 'past') {
            $sql .= " AND s.start_time < NOW() ORDER BY s.start_time DESC, t.id ASC";
        } else {
            $sql .= " ORDER BY s.start_time DESC, t.id ASC";
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['uid' => $userId, 'email' => $userEmail]);
        $tickets = $stmt->fetchAll();
    }
}

if (!$tickets) {
    http_response_code(404);
    exit('Билеты не найдены или доступ запрещён.');
}

// ==========================================
// ФОРМИРОВАНИЕ ASCII-РАМКИ (52 символа, перенос из C#)
// ==========================================

function wrapTextMb(string $text, int $maxLineLength): array {
    if ($text === '') {
        return [''];
    }
    $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    $lines = [];
    $currentLine = '';

    foreach ($words as $word) {
        $candidate = $currentLine === '' ? $word : $currentLine . ' ' . $word;
        if (mb_strlen($candidate, 'UTF-8') > $maxLineLength) {
            if ($currentLine !== '') {
                $lines[] = $currentLine;
                $currentLine = '';
            }
            if (mb_strlen($word, 'UTF-8') > $maxLineLength) {
                $longWord = $word;
                while (mb_strlen($longWord, 'UTF-8') > $maxLineLength) {
                    $lines[] = mb_substr($longWord, 0, $maxLineLength, 'UTF-8');
                    $longWord = mb_substr($longWord, $maxLineLength, null, 'UTF-8');
                }
                $currentLine = $longWord;
            } else {
                $currentLine = $word;
            }
        } else {
            $currentLine = $candidate;
        }
    }
    if ($currentLine !== '') {
        $lines[] = $currentLine;
    }
    return $lines;
}

function mbStrPadRight(string $input, int $padLength): string {
    $diff = $padLength - mb_strlen($input, 'UTF-8');
    return $diff > 0 ? $input . str_repeat(' ', $diff) : $input;
}

function generateSingleTicketTxt(array $t): string {
    $totalWidth = 52;
    $innerWidth = $totalWidth - 4; // "# " и " #" занимают 4 символа
    $border = str_repeat('#', $totalWidth);

    $seatTypeNames = [1 => 'Стандарт', 2 => 'Диван', 3 => 'VIP'];
    $typeName = $seatTypeNames[(int)$t['seat_type']] ?? 'Стандарт';

    $parts = explode('_', $t['seat_id']);
    $rowNum = str_replace('s', '', $parts[0] ?? '');
    $seatNum = $parts[1] ?? '';

    $dt = new DateTime($t['start_time']);

    $rawLines = [
        'Билет № ' . $t['ticket_id'] . ' (Заказ: ' . $t['order_code'] . ')',
        '',
        'Описание:',
        'Фильм: ' . $t['movie_title'] . ' (' . $t['format_name'] . ')',
        'Дата и время: ' . $dt->format('d.m.Y, H:i'),
        'Кинотеатр: ' . $t['cinema_name'],
        'Адрес: ' . $t['cinema_address'],
        'Размещение: Зал №' . $t['hall_number'] . ', Ряд ' . $rowNum . ', Место ' . $seatNum . ' (' . $typeName . ')',
        'Покупатель: ' . $t['buyer_email'],
        'Стоимость: ' . number_format((float)$t['price'], 2, '.', '') . ' руб.',
    ];

    $out = [$border];
    foreach ($rawLines as $raw) {
        foreach (wrapTextMb($raw, $innerWidth) as $wrapped) {
            $out[] = '# ' . mbStrPadRight($wrapped, $innerWidth) . ' #';
        }
    }
    $out[] = $border;

    return implode("\r\n", $out);
}

$blocks = [];
foreach ($tickets as $ticket) {
    $blocks[] = generateSingleTicketTxt($ticket);
}

$content = "\xEF\xBB\xBF" . implode("\r\n\r\n", $blocks) . "\r\n";
$filename = 'Bilety_SBBK_' . date('Ymd_Hi') . '.txt';

header('Content-Type: text/plain; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($content));
echo $content;
exit;