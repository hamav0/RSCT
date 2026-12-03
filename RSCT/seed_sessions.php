<?php
require __DIR__ . '/db.php';

// ==========================================
// ПАРАМЕТРЫ ГЕНЕРАЦИИ СЕАНСОВ
// ==========================================
$CONFIG = [
    'days_ahead'        => 5,      // На сколько дней вперёд генерировать расписание
    'cleaning_minutes'  => 15,     // Перерыв на уборку зала после окончания фильма
    'clear_future'      => isset($_GET['clear']) && $_GET['clear'] == '1',
    'templates' => [
        // layout_id: 1 = Малый (2D), 2 = Средний (2D/3D), 3 = Большой (2D/3D + Atmos/IMAX)
        // ID форматов: 1=2D, 2=3D, 3=Atmos, 4=IMAX
        1 => [
            ['time' => '10:30', 'release_id' => 3, 'formats' => array(2, 3),    'policy_id' => 1],
            ['time' => '13:15', 'release_id' => 5, 'formats' => array(2, 3),    'policy_id' => 1],
            ['time' => '16:00', 'release_id' => 1, 'formats' => array(2, 3),    'policy_id' => 1],
            ['time' => '19:00', 'release_id' => 4, 'formats' => array(2, 3),    'policy_id' => 1],
            ['time' => '21:30', 'release_id' => 2, 'formats' => array(2, 3),    'policy_id' => 1],
        ],
        2 => [
            ['time' => '11:00', 'release_id' => 5, 'formats' => array(2, 3),    'policy_id' => 2],
            ['time' => '14:00', 'release_id' => 3, 'formats' => array(2, 3),    'policy_id' => 2],
            ['time' => '17:10', 'release_id' => 4, 'formats' => array(2, 3),    'policy_id' => 2],
            ['time' => '20:15', 'release_id' => 2, 'formats' => array(2, 3),    'policy_id' => 2],
        ],
        3 => [
            ['time' => '11:30', 'release_id' => 3, 'formats' => array(2, 3), 'policy_id' => 3],
            ['time' => '14:40', 'release_id' => 5, 'formats' => array(2, 3), 'policy_id' => 3],
            ['time' => '17:50', 'release_id' => 2, 'formats' => array(2, 3), 'policy_id' => 3],
            ['time' => '21:10', 'release_id' => 1, 'formats' => array(2, 3), 'policy_id' => 3],
        ],
    ]
];

function addSessionSafe(PDO $pdo, int $releaseId, int $hallId, string $startTimeStr, array $hallFormatIds, int $policyId, int $cleaningMin): array
{
    $stmtRel = $pdo->prepare('SELECT title, duration_minutes FROM releases WHERE id = :id LIMIT 1');
    $stmtRel->execute(['id' => $releaseId]);
    $release = $stmtRel->fetch();

    if (!$release || (int)$release['duration_minutes'] <= 0) {
        return ['ok' => false, 'msg' => "Релиз ID={$releaseId} не найден или хронометраж = 0."];
    }

    // Получаем разрешённые форматы для данного релиза
    $stmtAllowed = $pdo->prepare('SELECT format_id FROM release_formats WHERE release_id = :rid ORDER BY format_id ASC');
    $stmtAllowed->execute(['rid' => $releaseId]);
    $allowedFormats = array_map('intval', $stmtAllowed->fetchAll(PDO::FETCH_COLUMN));

    // Оставляем только те форматы слота, которые поддерживает сам релиз
        $validFormats = array_values(array_intersect($hallFormatIds, $allowedFormats));
    if (empty($validFormats)) {
        $validFormats = !empty($allowedFormats) ? array($allowedFormats[0]) : array(1);
    }

    $duration = (int)$release['duration_minutes'] + $cleaningMin;
    $newStart = new DateTime($startTimeStr);
    $newEnd = (clone $newStart)->modify("+{$duration} minutes");

    // Проверка наложения с предыдущим сеансом в зале
    $stmtPrev = $pdo->prepare("
        SELECT s.start_time, r.duration_minutes
        FROM sessions s
        JOIN releases r ON s.release_id = r.id
        WHERE s.hall_id = :hall_id AND s.start_time <= :start_time
        ORDER BY s.start_time DESC LIMIT 1
    ");
    $stmtPrev->execute(['hall_id' => $hallId, 'start_time' => $newStart->format('Y-m-d H:i:s')]);
    if ($prev = $stmtPrev->fetch()) {
        $prevDur = (int)$prev['duration_minutes'] + $cleaningMin;
        $prevEnd = (new DateTime($prev['start_time']))->modify("+{$prevDur} minutes");
        if ($newStart < $prevEnd) {
            return ['ok' => false, 'msg' => "Пропуск ({$startTimeStr}, зал {$hallId}): наложение на предыдущий сеанс."];
        }
    }

    // Проверка наложения со следующим сеансом в зале
    $stmtNext = $pdo->prepare("
        SELECT s.start_time
        FROM sessions s
        WHERE s.hall_id = :hall_id AND s.start_time > :start_time
        ORDER BY s.start_time ASC LIMIT 1
    ");
    $stmtNext->execute(['hall_id' => $hallId, 'start_time' => $newStart->format('Y-m-d H:i:s')]);
    if ($next = $stmtNext->fetch()) {
        $nextStart = new DateTime($next['start_time']);
        if ($newEnd > $nextStart) {
            return ['ok' => false, 'msg' => "Пропуск ({$startTimeStr}, зал {$hallId}): конец сеанса задевает следующий."];
        }
    }

    $mainFormat = $validFormats[0];
    $stmtIns = $pdo->prepare('INSERT INTO sessions (release_id, hall_id, format_id, start_time) VALUES (:rid, :hid, :fid, :st)');
    $stmtIns->execute([
        'rid' => $releaseId,
        'hid' => $hallId,
        'fid' => $mainFormat,
        'st'  => $newStart->format('Y-m-d H:i:s'),
    ]);
    $sessionId = (int)$pdo->lastInsertId();

    $stmtFmt = $pdo->prepare('INSERT IGNORE INTO session_formats (session_id, format_id) VALUES (:sid, :fid)');
    foreach ($validFormats as $fid) {
        $stmtFmt->execute(['sid' => $sessionId, 'fid' => (int)$fid]);
    }

    $stmtPol = $pdo->prepare('INSERT IGNORE INTO session_policies (session_id, policy_id) VALUES (:sid, :pid)');
    $stmtPol->execute(['sid' => $sessionId, 'pid' => $policyId]);

    return ['ok' => true, 'msg' => "Добавлен сеанс #{$sessionId}: «{$release['title']}» ({$startTimeStr}, зал ID={$hallId})"];
}

if ($CONFIG['clear_future']) {
    $pdo->exec('DELETE FROM sessions WHERE start_time >= NOW()');
}

$halls = $pdo->query('SELECT id, cinema_id, hall_number, layout_id FROM halls ORDER BY id')->fetchAll();
$added = 0;
$skipped = 0;
$logs = [];

for ($d = 0; $d < $CONFIG['days_ahead']; $d++) {
    $dateStr = (new DateTime())->modify("+{$d} days")->format('Y-m-d');

    foreach ($halls as $hall) {
        $layoutId = (int)$hall['layout_id'];
        $hallId = (int)$hall['id'];
        $daySchedule = $CONFIG['templates'][$layoutId] ?? [];

        foreach ($daySchedule as $slot) {
            $rotatedReleaseId = (($slot['release_id'] + $d - 1) % 5) + 1;
            $dtString = $dateStr . ' ' . $slot['time'] . ':00';

            $res = addSessionSafe(
                $pdo,
                $rotatedReleaseId,
                $hallId,
                $dtString,
                $slot['formats'],
                $slot['policy_id'],
                $CONFIG['cleaning_minutes']
            );

            if ($res['ok']) {
                $added++;
            } else {
                $skipped++;
            }
            $logs[] = $res['msg'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Генератор сеансов СББК</title>
    <link rel="stylesheet" href="style.css">
    <script src="theme.js"></script>
</head>
<body>
<div class="container">
    <h1>Генератор расписания сеансов</h1>
    <p>Добавлено новых сеансов: <strong><?= $added ?></strong> · Пропущено (уже занято/прошло): <strong><?= $skipped ?></strong></p>
    <p>
        <a class="btn" href="index.php">Перейти на главную (Афиша)</a>
        <a class="btn" style="background:#b91c1c;" href="seed_sessions.php?clear=1" onclick="return confirm('Очистить будущие сеансы и сгенерировать заново?');">Пересоздать расписание заново</a>
    </p>
    <div style="max-height:400px; overflow:auto; background:var(--surface-alt); padding:12px; border-radius:8px; border:1px solid var(--border); font-family:monospace; font-size:13px;">
        <?php foreach ($logs as $line): ?>
            <div><?= htmlspecialchars($line, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>
