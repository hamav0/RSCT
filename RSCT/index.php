<?php
session_start();
require __DIR__ . '/db.php';

// Справочники для панели фильтров (как LoadFilterLists в Form1.cs)
$cinemas = $pdo->query('SELECT id, name FROM cinemas ORDER BY id')->fetchAll();
$formatsList = $pdo->query('SELECT id, name FROM formats ORDER BY id')->fetchAll();
$distributorsList = $pdo->query('SELECT id, name FROM distributors ORDER BY name')->fetchAll();
$releasesList = $pdo->query('SELECT id, title FROM releases ORDER BY title')->fetchAll();
$ratingsList = $pdo->query('SELECT DISTINCT age_rating FROM releases WHERE age_rating IS NOT NULL AND age_rating != "" ORDER BY age_rating')->fetchAll(PDO::FETCH_COLUMN);
$hallNumbersList = $pdo->query('SELECT DISTINCT hall_number FROM halls ORDER BY hall_number')->fetchAll(PDO::FETCH_COLUMN);

// Считываем параметры фильтрации из GET
$dateMode = $_GET['date_mode'] ?? 'all'; // all | today | tomorrow | custom
$customDate = $_GET['custom_date'] ?? date('Y-m-d');
$cinemaId = (int)($_GET['cinema_id'] ?? 0);
$selectedTimes = $_GET['time_slot'] ?? [];
$selectedRatings = $_GET['rating'] ?? [];
$selectedHalls = array_map('intval', $_GET['hall'] ?? []);
$selectedFormats = array_map('intval', $_GET['format'] ?? []);
$selectedDists = array_map('intval', $_GET['dist'] ?? []);
$selectedReleases = array_map('intval', $_GET['release'] ?? []);

// Строим условия фильтрации по активным сеансам
$where = ['s.start_time >= NOW()'];
$params = [];

if ($dateMode === 'today') {
    $where[] = 'DATE(s.start_time) = CURDATE()';
} elseif ($dateMode === 'tomorrow') {
    $where[] = 'DATE(s.start_time) = CURDATE() + INTERVAL 1 DAY';
} elseif ($dateMode === 'custom' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customDate)) {
    $where[] = 'DATE(s.start_time) = :cdate';
    $params['cdate'] = $customDate;
}

if ($cinemaId > 0) {
    $where[] = 'h.cinema_id = :cinema_id';
    $params['cinema_id'] = $cinemaId;
}

// Время суток (Утро / День / Вечер)
if (!empty($selectedTimes) && is_array($selectedTimes)) {
    $timeConds = [];
    if (in_array('morning', $selectedTimes, true)) {
        $timeConds[] = '(HOUR(s.start_time) >= 10 AND HOUR(s.start_time) < 12)';
    }
    if (in_array('day', $selectedTimes, true)) {
        $timeConds[] = '(HOUR(s.start_time) >= 12 AND HOUR(s.start_time) < 17)';
    }
    if (in_array('evening', $selectedTimes, true)) {
        $timeConds[] = '(HOUR(s.start_time) >= 17 AND HOUR(s.start_time) < 23)';
    }
    if ($timeConds) {
        $where[] = '(' . implode(' OR ', $timeConds) . ')';
    }
}

// Возрастной рейтинг
if (!empty($selectedRatings) && is_array($selectedRatings)) {
    $placeholders = [];
    foreach ($selectedRatings as $idx => $rt) {
        $key = 'rt_' . $idx;
        $placeholders[] = ':' . $key;
        $params[$key] = $rt;
    }
    $where[] = 'r.age_rating IN (' . implode(',', $placeholders) . ')';
}

// Номера залов
if (!empty($selectedHalls)) {
    $where[] = 'h.hall_number IN (' . implode(',', $selectedHalls) . ')';
}

// Форматы сеансов (поддержка множественных форматов через session_formats)
if (!empty($selectedFormats)) {
    $fmtIds = implode(',', $selectedFormats);
    $where[] = "EXISTS (SELECT 1 FROM session_formats sf WHERE sf.session_id = s.id AND sf.format_id IN ({$fmtIds}))";
}

// Дистрибьюторы
if (!empty($selectedDists)) {
    $distIds = implode(',', $selectedDists);
    $where[] = "EXISTS (SELECT 1 FROM release_distributors rd WHERE rd.release_id = r.id AND rd.distributor_id IN ({$distIds}))";
}

// Конкретные релизы
if (!empty($selectedReleases)) {
    $relIds = implode(',', $selectedReleases);
    $where[] = "r.id IN ({$relIds})";
}

$whereSql = implode(' AND ', $where);

// Группируем по релизам, чтобы показать все фильмы в прокате и все их форматы сразу
$sql = "
    SELECT 
        r.id AS release_id,
        r.title,
        r.original_title,
        r.age_rating,
        r.duration_minutes,
        r.release_year,
        COUNT(DISTINCT s.id) AS sessions_count,
        MIN(s.start_time) AS nearest_session,
        MIN(pp.price_type_1) AS min_price,
         (SELECT GROUP_CONCAT(DISTINCT f2.name ORDER BY f2.id SEPARATOR ', ')
         FROM release_formats rf2
         JOIN formats f2 ON rf2.format_id = f2.id
         WHERE rf2.release_id = r.id) AS all_formats,
        (SELECT GROUP_CONCAT(DISTINCT g.name SEPARATOR ', ')
         FROM release_genres rg JOIN genres g ON rg.genre_id = g.id
         WHERE rg.release_id = r.id) AS genres,
        (SELECT GROUP_CONCAT(DISTINCT cn.name SEPARATOR ', ')
         FROM release_countries rc JOIN countries cn ON rc.country_id = cn.id
         WHERE rc.release_id = r.id) AS countries,
        (SELECT GROUP_CONCAT(DISTINCT d.name SEPARATOR ', ')
         FROM release_distributors rd2 JOIN distributors d ON rd2.distributor_id = d.id
         WHERE rd2.release_id = r.id) AS distributors
    FROM releases r
    JOIN sessions s ON s.release_id = r.id
    JOIN halls h ON s.hall_id = h.id
    LEFT JOIN session_policies sp ON sp.session_id = s.id
    LEFT JOIN price_policies pp ON sp.policy_id = pp.id
    WHERE {$whereSql}
    GROUP BY r.id
    ORDER BY nearest_session ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$releases = $stmt->fetchAll();

// Формируем строку GET-параметров, чтобы передать выбранный кинотеатр/дату на страницу релиза
$filterQuery = http_build_query([
    'cinema_id' => $cinemaId,
    'date_mode' => $dateMode,
    'custom_date' => $customDate,
]);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <link rel="icon" href="/favicon.ico" type="image/x-icon">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="СББК — афиша фильмов в прокате, фильтрация по форматам, залам и расписанию, онлайн-покупка билетов.">
    <title>СББК — Афиша релизов в прокате</title>
    <link rel="stylesheet" href="style.css">
    <script src="theme.js"></script>
</head>
<body>
    <header class="topbar">
        <h1><a href="index.php" style="color:white; text-decoration:none;">СББК Кино</a></h1>
        <nav aria-label="Основная навигация">
            <?php if (isset($_SESSION['user_id'])): ?>
                <span style="opacity:0.9;"><?= htmlspecialchars($_SESSION['user_email'], ENT_QUOTES, 'UTF-8') ?></span>
                <a href="profile.php">Личный кабинет</a>
                <a href="logout.php">Выйти</a>
            <?php else: ?>
                <a href="login.php">Войти</a>
                <a href="register.php">Регистрация</a>
            <?php endif; ?>
            <button type="button" id="theme-toggle" class="theme-toggle" title="Переключить тему" aria-label="Переключить тему">
                <img src="theme-icon.svg" alt="Тема">
            </button>
        </nav>
    </header>

    <main class="container" style="max-width: 1200px;">
        <h2>Сейчас в прокате</h2>

        <!-- Панель фильтров (аналог Form1.cs) -->
        <form method="get" class="filter-bar" style="flex-direction:column;">
            <div style="display:flex; flex-wrap:wrap; gap:16px; align-items:flex-end;">
                <label style="margin:0; flex:1; min-width:200px;">
                    Кинотеатр:
                    <select name="cinema_id">
                        <option value="0">Все кинотеатры</option>
                        <?php foreach ($cinemas as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $cinemaId === (int)$c['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <div style="flex:2; min-width:280px;">
                    <div style="font-weight:700; margin-bottom:6px;">Дата показа:</div>
                    <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:center;">
                        <label class="radio-inline"><input type="radio" name="date_mode" value="all" <?= $dateMode === 'all' ? 'checked' : '' ?>> Все дни</label>
                        <label class="radio-inline"><input type="radio" name="date_mode" value="today" <?= $dateMode === 'today' ? 'checked' : '' ?>> Сегодня</label>
                        <label class="radio-inline"><input type="radio" name="date_mode" value="tomorrow" <?= $dateMode === 'tomorrow' ? 'checked' : '' ?>> Завтра</label>
                        <label class="radio-inline"><input type="radio" name="date_mode" value="custom" id="rb-custom-date" <?= $dateMode === 'custom' ? 'checked' : '' ?>> Дата:</label>
                        <input type="date" name="custom_date" id="custom-date-input" value="<?= htmlspecialchars($customDate, ENT_QUOTES, 'UTF-8') ?>" style="width:auto; margin:0; padding:6px 10px;">
                    </div>
                </div>
            </div>

            <details <?= (!empty($selectedTimes) || !empty($selectedRatings) || !empty($selectedHalls) || !empty($selectedFormats) || !empty($selectedDists) || !empty($selectedReleases)) ? 'open' : '' ?>>
                <summary style="cursor:pointer; font-weight:700; color:var(--primary); user-select:none;">
                    Расширенные фильтры (время, рейтинг, форматы, залы, дистрибьюторы, названия)
                </summary>

                               <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:16px; margin-top:14px; padding-top:14px; border-top:1px solid var(--border);">
                    <div>
                        <strong>Время сеанса:</strong>
                        <label class="radio-inline" style="display:flex; margin-top:6px;"><input type="checkbox" name="time_slot[]" value="morning" <?= in_array('morning', $selectedTimes) ? 'checked' : '' ?>> Утро (10:00–12:00)</label>
                        <label class="radio-inline" style="display:flex; margin-top:6px;"><input type="checkbox" name="time_slot[]" value="day" <?= in_array('day', $selectedTimes) ? 'checked' : '' ?>> День (12:00–17:00)</label>
                        <label class="radio-inline" style="display:flex; margin-top:6px;"><input type="checkbox" name="time_slot[]" value="evening" <?= in_array('evening', $selectedTimes) ? 'checked' : '' ?>> Вечер (17:00–23:00)</label>
                    </div>

                    <div>
                        <strong>Возрастной рейтинг:</strong>
                        <?php foreach ($ratingsList as $rt): ?>
                            <label class="radio-inline" style="display:flex; margin-top:6px;">
                                <input type="checkbox" name="rating[]" value="<?= htmlspecialchars($rt, ENT_QUOTES, 'UTF-8') ?>" <?= in_array($rt, $selectedRatings) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($rt, ENT_QUOTES, 'UTF-8') ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div>
                        <strong>Форматы:</strong>
                        <?php foreach ($formatsList as $fmt): ?>
                            <label class="radio-inline" style="display:flex; margin-top:6px;">
                                <input type="checkbox" name="format[]" value="<?= (int)$fmt['id'] ?>" <?= in_array((int)$fmt['id'], $selectedFormats) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($fmt['name'], ENT_QUOTES, 'UTF-8') ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div>
                        <strong>Номер зала:</strong>
                        <?php foreach ($hallNumbersList as $hn): ?>
                            <label class="radio-inline" style="display:flex; margin-top:6px;">
                                <input type="checkbox" name="hall[]" value="<?= (int)$hn ?>" <?= in_array((int)$hn, $selectedHalls) ? 'checked' : '' ?>>
                                Зал №<?= (int)$hn ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div>
                        <strong>Дистрибьюторы:</strong>
                        <?php foreach ($distributorsList as $dist): ?>
                            <label class="radio-inline" style="display:flex; margin-top:6px;">
                                <input type="checkbox" name="dist[]" value="<?= (int)$dist['id'] ?>" <?= in_array((int)$dist['id'], $selectedDists) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($dist['name'], ENT_QUOTES, 'UTF-8') ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div>
                        <strong>Фильмы:</strong>
                        <?php foreach ($releasesList as $rel): ?>
                            <label class="radio-inline" style="display:flex; margin-top:6px;">
                                <input type="checkbox" name="release[]" value="<?= (int)$rel['id'] ?>" <?= in_array((int)$rel['id'], $selectedReleases) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($rel['title'], ENT_QUOTES, 'UTF-8') ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </details>

            <div style="display:flex; gap:10px; margin-top:6px;">
                <button type="submit" class="btn" style="margin-bottom:0;">Применить фильтры</button>
                <a href="index.php" class="btn" style="margin-bottom:0; background:#64748b;">Сбросить</a>
            </div>
        </form>

        <?php if (!$releases): ?>
            <div style="padding:24px; text-align:center; background:var(--surface-alt); border-radius:12px; border:1px solid var(--border);">
                <p style="margin:0 0 12px;">По выбранным фильтрам сеансов не найдено.</p>
                <a href="seed_sessions.php" class="btn" style="margin-bottom:0;">Сгенерировать расписание сеансов</a>
            </div>
        <?php else: ?>
            <div class="seance-grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));">
                <?php foreach ($releases as $r): ?>
                    <?php $nearestDt = new DateTime($r['nearest_session']); ?>
                    <article class="seance-card">
                        <div>
                            <div style="display:flex; flex-wrap:wrap; gap:6px; margin-bottom:10px;">
                                <span class="badge"><?= htmlspecialchars($r['age_rating'] ?? '0+', ENT_QUOTES, 'UTF-8') ?></span>
                                <?php if (!empty($r['all_formats'])): ?>
                                    <span class="badge"><?= htmlspecialchars($r['all_formats'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>

                            <h3 style="margin:0 0 4px;"><?= htmlspecialchars($r['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <?php if (!empty($r['original_title'])): ?>
                                <p class="meta-text" style="font-style:italic;"><?= htmlspecialchars($r['original_title'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>

                            <p class="meta-text">
                                <?= htmlspecialchars($r['countries'] ?? '', ENT_QUOTES, 'UTF-8') ?> · <?= (int)$r['release_year'] ?> г. · <?= (int)$r['duration_minutes'] ?> мин.
                            </p>
                            <p class="meta-text"><strong>Жанр:</strong> <?= htmlspecialchars($r['genres'] ?? '—', ENT_QUOTES, 'UTF-8') ?></p>
                            <?php if (!empty($r['distributors'])): ?>
                                <p class="meta-text"><strong>Дистрибьютор:</strong> <?= htmlspecialchars($r['distributors'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                        </div>

                        <div>
                            <hr style="border:0; border-top:1px solid var(--border); margin:12px 0;">
                            <p class="meta-text">Ближайший сеанс: <strong><?= $nearestDt->format('d.m в H:i') ?></strong> (всего: <?= (int)$r['sessions_count'] ?>)</p>
                            <p class="price" style="margin:8px 0 12px;">от <?= number_format((float)$r['min_price'], 0, ',', ' ') ?> ₽</p>

                            <a class="btn" style="width:100%; text-align:center; margin-bottom:0;" href="release.php?id=<?= (int)$r['release_id'] ?>&<?= $filterQuery ?>">
                                Подробнее и сеансы
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <footer class="footer">СББК — Система бронирования билетов в кинотеатр · 2026</footer>

<script>
const customDateInput = document.getElementById('custom-date-input');
const rbCustomDate = document.getElementById('rb-custom-date');
if (customDateInput && rbCustomDate) {
    customDateInput.addEventListener('change', () => { rbCustomDate.checked = true; });
}
</script>
</body>
</html>
