<?php
session_start();
require __DIR__ . '/db.php';

$releaseId = (int)($_GET['id'] ?? 0);
if ($releaseId < 1) {
    http_response_code(400);
    exit('Некорректный ID релиза.');
}

// 1. Загружаем полную информацию о релизе
$stmt = $pdo->prepare("
    SELECT 
        r.*,
        (SELECT GROUP_CONCAT(DISTINCT g.name SEPARATOR ', ') FROM release_genres rg JOIN genres g ON rg.genre_id = g.id WHERE rg.release_id = r.id) AS genres,
        (SELECT GROUP_CONCAT(DISTINCT cn.name SEPARATOR ', ') FROM release_countries rc JOIN countries cn ON rc.country_id = cn.id WHERE rc.release_id = r.id) AS countries,
        (SELECT GROUP_CONCAT(DISTINCT d.name SEPARATOR ', ') FROM release_distributors rd JOIN distributors d ON rd.distributor_id = d.id WHERE rd.release_id = r.id) AS distributors,
        (SELECT GROUP_CONCAT(DISTINCT a.full_name SEPARATOR ', ') FROM release_actors ra JOIN actors a ON ra.actor_id = a.id WHERE ra.release_id = r.id) AS actors,
        (SELECT GROUP_CONCAT(DISTINCT dir.full_name SEPARATOR ', ') FROM release_directors rdir JOIN directors dir ON rdir.director_id = dir.id WHERE rdir.release_id = r.id) AS directors
    FROM releases r
    WHERE r.id = :id
    LIMIT 1
");
$stmt->execute(['id' => $releaseId]);
$release = $stmt->fetch();

if (!$release) {
    http_response_code(404);
    exit('Релиз не найден.');
}

// 2. Загружаем все доступные сеансы для этого релиза
$cinemaId = (int)($_GET['cinema_id'] ?? 0);
$cinemas = $pdo->query('SELECT id, name FROM cinemas ORDER BY id')->fetchAll();

$sqlSessions = "
    SELECT 
        s.id AS session_id,
        s.start_time,
        h.hall_number,
        c.id AS cinema_id,
        c.name AS cinema_name,
        c.address AS cinema_address,
        COALESCE(pp.price_type_1, 400) AS min_price,
        (SELECT GROUP_CONCAT(DISTINCT f.name ORDER BY f.id SEPARATOR ' · ')
         FROM session_formats sf
         JOIN formats f ON sf.format_id = f.id
         WHERE sf.session_id = s.id) AS formats_str
    FROM sessions s
    JOIN halls h ON s.hall_id = h.id
    JOIN cinemas c ON h.cinema_id = c.id
    LEFT JOIN session_policies sp ON sp.session_id = s.id
    LEFT JOIN price_policies pp ON sp.policy_id = pp.id
    WHERE s.release_id = :rid AND s.start_time >= NOW()
";
$params = ['rid' => $releaseId];

if ($cinemaId > 0) {
    $sqlSessions .= " AND c.id = :cid";
    $params['cid'] = $cinemaId;
}
$sqlSessions .= " ORDER BY s.start_time ASC, c.id ASC";

$stmtSess = $pdo->prepare($sqlSessions);
$stmtSess->execute($params);
$sessions = $stmtSess->fetchAll();

$grouped = [];
foreach ($sessions as $s) {
    $dateKey = (new DateTime($s['start_time']))->format('d.m.Y');
    $cinemaKey = $s['cinema_name'] . ' (' . $s['cinema_address'] . ')';
    $grouped[$dateKey][$cinemaKey][] = $s;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <link rel="icon" href="/favicon.ico" type="image/x-icon">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="СББК — информация о фильме «<?= htmlspecialchars($release['title'], ENT_QUOTES, 'UTF-8') ?>», актёрский состав, описание и расписание сеансов.">
    <title>СББК — <?= htmlspecialchars($release['title'], ENT_QUOTES, 'UTF-8') ?></title>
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
            <?php if (isset($_SESSION['user_id'])): ?>
                <span style="opacity:0.9;"><?= htmlspecialchars($_SESSION['user_email'], ENT_QUOTES, 'UTF-8') ?></span>
                <a href="profile.php">Личный кабинет</a>
                <a href="logout.php">Выйти</a>
            <?php else: ?>
                <a href="login.php">Войти</a>
                <a href="register.php">Регистрация</a>
            <?php endif; ?>
        </nav>
    </header>

    <main class="container" style="max-width: 1100px;">
        <p><a href="index.php">← Назад к афише</a></p>

        <section style="background:var(--surface-alt); padding:24px; border-radius:14px; border:1px solid var(--border); margin-bottom:28px;">
            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin-bottom:10px;">
                <span class="badge"><?= htmlspecialchars($release['age_rating'] ?? '0+', ENT_QUOTES, 'UTF-8') ?></span>
                <span class="badge"><?= (int)$release['release_year'] ?> г.</span>
                <span class="badge"><?= (int)$release['duration_minutes'] ?> мин.</span>
                <?php if (!empty($release['language'])): ?>
                    <span class="badge"><?= htmlspecialchars($release['language'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
            </div>

            <h1><?= htmlspecialchars($release['title'], ENT_QUOTES, 'UTF-8') ?></h1>
            <?php if (!empty($release['original_title'])): ?>
                <p style="margin:0 0 16px; color:var(--text-muted); font-size:16px; font-style:italic;">
                    <?= htmlspecialchars($release['original_title'], ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>

            <?php if (!empty($release['description'])): ?>
                <p style="line-height:1.6; margin-bottom:18px;"><?= nl2br(htmlspecialchars($release['description'], ENT_QUOTES, 'UTF-8')) ?></p>
            <?php endif; ?>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px; font-size:14px; border-top:1px solid var(--border); padding-top:14px;">
                <div><strong>Страна:</strong> <?= htmlspecialchars($release['countries'] ?? 'Не указано', ENT_QUOTES, 'UTF-8') ?></div>
                <div><strong>Жанр:</strong> <?= htmlspecialchars($release['genres'] ?? 'Не указано', ENT_QUOTES, 'UTF-8') ?></div>
                <div><strong>Режиссёр:</strong> <?= htmlspecialchars($release['directors'] ?? 'Не указано', ENT_QUOTES, 'UTF-8') ?></div>
                <div><strong>Дистрибьютор:</strong> <?= htmlspecialchars($release['distributors'] ?? 'Не указано', ENT_QUOTES, 'UTF-8') ?></div>
                <div style="grid-column: 1 / -1;"><strong>В главных ролях:</strong> <?= htmlspecialchars($release['actors'] ?? 'Не указано', ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </section>

        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; margin-bottom:18px;">
            <h2 style="margin:0;">Расписание сеансов</h2>
            <form method="get" style="display:flex; align-items:center; gap:10px;">
                <input type="hidden" name="id" value="<?= $releaseId ?>">
                <select name="cinema_id" onchange="this.form.submit()" style="margin:0; width:auto;">
                    <option value="0">Все кинотеатры</option>
                    <?php foreach ($cinemas as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $cinemaId === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <?php if (!$grouped): ?>
            <p style="color:var(--text-muted);">На выбранный кинотеатр доступных сеансов пока нет.</p>
        <?php else: ?>
            <?php foreach ($grouped as $dateLabel => $cinemasBlock): ?>
                <div style="margin-bottom:24px; border:1px solid var(--border); border-radius:12px; overflow:hidden;">
                    <div style="background:var(--primary); color:#fff; padding:10px 18px; font-weight:700;">
                        Дата: <?= htmlspecialchars($dateLabel, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <div style="padding:16px 18px;">
                        <?php foreach ($cinemasBlock as $cinemaTitle => $sessList): ?>
                            <div style="margin-bottom:16px;">
                                <div style="font-weight:700; margin-bottom:10px;"><?= htmlspecialchars($cinemaTitle, ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="display:flex; flex-wrap:wrap; gap:12px;">
                                    <?php foreach ($sessList as $item): ?>
                                        <?php $timeStr = (new DateTime($item['start_time']))->format('H:i'); ?>
                                        <a href="hall.php?session_id=<?= (int)$item['session_id'] ?>" class="session-slot">
                                            <div style="font-size:18px; font-weight:700;"><?= $timeStr ?></div>
                                            <div style="font-size:12px; color:var(--text-muted);">
                                                <?= htmlspecialchars($item['formats_str'] ?: '2D', ENT_QUOTES, 'UTF-8') ?> · Зал №<?= (int)$item['hall_number'] ?>
                                            </div>
                                            <div style="font-size:13px; font-weight:700; color:var(--primary); margin-top:4px;">
                                                от <?= (int)$item['min_price'] ?> ₽
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

    <footer class="footer">СББК — Система бронирования билетов в кинотеатр · 2026</footer>
</body>
</html>
