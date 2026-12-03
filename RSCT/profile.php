<?php
session_start();
require __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$email = $_SESSION['user_email'] ?? '';
$tab = $_GET['tab'] ?? 'upcoming'; // upcoming | past | all

// Загружаем билеты пользователя (по user_id ИЛИ по совпадению email)
$sql = "
    SELECT 
        t.id AS ticket_id,
        t.order_code,
        t.seat_id,
        t.seat_type,
        t.price,
        t.purchased_at,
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
    WHERE (t.user_id = :uid OR t.buyer_email = :email)
";

if ($tab === 'upcoming') {
    $sql .= " AND s.start_time >= NOW() ORDER BY s.start_time ASC, t.id ASC";
} elseif ($tab === 'past') {
    $sql .= " AND s.start_time < NOW() ORDER BY s.start_time DESC, t.id ASC";
} else {
    $tab = 'all';
    $sql .= " ORDER BY s.start_time DESC, t.id ASC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute([
    'uid' => $userId,
    'email' => $email,
]);
$tickets = $stmt->fetchAll();

$seatTypeNames = [
    1 => 'Стандарт',
    2 => 'Диван',
    3 => 'VIP',
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <link rel="icon" href="/favicon.ico" type="image/x-icon">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="СББК — личный кабинет зрителя, история покупок и выгрузка электронных билетов в формате TXT.">
    <title>СББК — Личный кабинет</title>
    <link rel="stylesheet" href="style.css">
    <script src="theme.js"></script>
</head>
<body>
    <header class="topbar">
        <h1><a href="index.php" style="color:white; text-decoration:none;">СББК Кино</a></h1>
        <nav aria-label="Основная навигация">
            <button type="button" id="theme-toggle" class="theme-toggle" title="Переключить тему" aria-label="Переключить тему">
                <img src="theme-icon.svg" alt="Тема">
            </button>
            <a href="index.php" style="margin-right:15px;">Расписание сеансов</a>
            <a href="logout.php">Выйти</a>
        </nav>
    </header>

    <main class="container" style="max-width: 1100px;">
        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:16px; margin-bottom:20px;">
            <div>
                <h1>Личный кабинет</h1>
                <p style="margin:4px 0; color:#4b5563;">
                    Пользователь: <strong><?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?></strong> (ID: #<?= $userId ?>)
                </p>
            </div>
            <a class="btn" style="margin-bottom:0;" href="index.php">+ Купить новый билет</a>
        </div>

        <!-- Вкладки (как в TabControl из FormMyTickets.cs) -->
        <div class="tabs-bar">
            <a href="profile.php?tab=upcoming" class="tab-link <?= $tab === 'upcoming' ? 'active' : '' ?>">Актуальные</a>
            <a href="profile.php?tab=past" class="tab-link <?= $tab === 'past' ? 'active' : '' ?>">В прошлом</a>
            <a href="profile.php?tab=all" class="tab-link <?= $tab === 'all' ? 'active' : '' ?>">Все билеты</a>
        </div>

        <?php if (!$tickets): ?>
            <div style="padding:24px; background:#f9fafb; border:1px solid #e5e7eb; border-radius:10px; text-align:center;">
                <p style="margin:0 0 12px 0; color:#6b7280;">В этой категории пока нет билетов.</p>
                <a class="btn" style="margin-bottom:0;" href="index.php">Перейти к выбору сеанса</a>
            </div>
        <?php else: ?>
            <!-- Форма массовой выгрузки чеков (TXT) -->
            <form method="post" action="api/download_ticket.php" id="export-form">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($tab, ENT_QUOTES, 'UTF-8') ?>">

                <div class="export-panel">
                    <div style="font-weight:bold; margin-bottom:10px;">Параметры выгрузки чеков (TXT):</div>
                    <div style="display:flex; flex-wrap:wrap; gap:18px; align-items:center;">
                        <label class="radio-inline">
                            <input type="radio" name="export_mode" value="tab" checked> Все (текущая вкладка)
                        </label>
                        <label class="radio-inline">
                            <input type="radio" name="export_mode" value="selected"> Выбранные (галочки)
                        </label>
                        <label class="radio-inline">
                            <input type="radio" name="export_mode" value="period" id="rb-period"> За период:
                        </label>
                        <div style="display:flex; gap:8px; align-items:center;">
                            <input type="date" name="date_from" id="date-from" style="width:auto; margin:0; padding:6px 10px;">
                            <span>—</span>
                            <input type="date" name="date_to" id="date-to" style="width:auto; margin:0; padding:6px 10px;">
                        </div>

                        <button type="submit" class="btn" style="margin:0 0 0 auto; background:#15803d;">
                            Скачать чеки (.TXT)
                        </button>
                    </div>
                </div>

                <div style="overflow-x:auto;">
                    <table>
                        <thead>
                            <tr>
                                <th style="width:36px; text-align:center;">
                                    <input type="checkbox" id="check-all" style="width:auto; margin:0;" title="Выделить все">
                                </th>
                                <th>Заказ</th>
                                <th>Фильм / Формат</th>
                                <th>Дата и время</th>
                                <th>Кинотеатр и зал</th>
                                <th>Место</th>
                                <th>Цена</th>
                                <th>Чек</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tickets as $t): ?>
                                <?php
                                    $dt = new DateTime($t['start_time']);
                                    $parts = explode('_', $t['seat_id']);
                                    $rowNum = str_replace('s', '', $parts[0] ?? '');
                                    $seatNum = $parts[1] ?? '';
                                    $typeName = $seatTypeNames[(int)$t['seat_type']] ?? 'Стандарт';
                                ?>
                                <tr>
                                    <td style="text-align:center;">
                                        <input type="checkbox" name="ticket_ids[]" value="<?= (int)$t['ticket_id'] ?>" class="ticket-cb" style="width:auto; margin:0;">
                                    </td>
                                    <td><strong><?= htmlspecialchars($t['order_code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td>
                                        <strong><?= htmlspecialchars($t['movie_title'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                        <span style="font-size:12px; color:#6b7280;"><?= htmlspecialchars($t['format_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td><?= $dt->format('d.m.Y в H:i') ?></td>
                                    <td>
                                        <?= htmlspecialchars($t['cinema_name'], ENT_QUOTES, 'UTF-8') ?><br>
                                        <span style="font-size:12px; color:#6b7280;">Зал №<?= (int)$t['hall_number'] ?></span>
                                    </td>
                                    <td>
                                        Ряд <strong><?= htmlspecialchars($rowNum, ENT_QUOTES, 'UTF-8') ?></strong>,
                                        Место <strong><?= htmlspecialchars($seatNum, ENT_QUOTES, 'UTF-8') ?></strong><br>
                                        <span style="font-size:12px; color:#6b7280;"><?= $typeName ?></span>
                                    </td>
                                    <td><strong><?= number_format((float)$t['price'], 0, ',', ' ') ?> ₽</strong></td>
                                    <td>
                                        <a href="api/download_ticket.php?ticket_id=<?= (int)$t['ticket_id'] ?>">Скачать .txt</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        <?php endif; ?>
    </main>

    <footer class="footer">СББК — Система бронирования билетов в кинотеатр · 2026</footer>

<script>
// Выделение всех чекбоксов
const checkAll = document.getElementById('check-all');
if (checkAll) {
    checkAll.addEventListener('change', () => {
        document.querySelectorAll('.ticket-cb').forEach(cb => {
            cb.checked = checkAll.checked;
        });
    });
}

// Автовыбор радиокнопки "За период" при клике в календарь
const rbPeriod = document.getElementById('rb-period');
['date-from', 'date-to'].forEach(id => {
    const el = document.getElementById(id);
    if (el && rbPeriod) {
        el.addEventListener('change', () => { rbPeriod.checked = true; });
    }
});

// Проверка перед отправкой формы экспорта
const exportForm = document.getElementById('export-form');
if (exportForm) {
    exportForm.addEventListener('submit', (e) => {
        const mode = document.querySelector('input[name="export_mode"]:checked').value;
        if (mode === 'selected') {
            const checkedCount = document.querySelectorAll('.ticket-cb:checked').length;
            if (checkedCount === 0) {
                e.preventDefault();
alert('Вы не отметили галочками ни одного билета!');
}
} else if (mode === 'period') {
const dFrom = document.getElementById('date-from').value;
const dTo = document.getElementById('date-to').value;
if (!dFrom || !dTo) {
e.preventDefault();
alert('Укажите начальную и конечную дату периода.');
}
}
});
}