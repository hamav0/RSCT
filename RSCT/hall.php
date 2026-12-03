<?php
session_start();
require __DIR__ . '/db.php';

$sessionId = (int)($_GET['session_id'] ?? 0);
if ($sessionId < 1) {
    http_response_code(400);
    exit('Некорректный ID сеанса.');
}

// 1. Загружаем информацию о сеансе, фильме, зале и тарифах
$stmt = $pdo->prepare("
    SELECT 
        s.id AS session_id,
        s.release_id,
        s.start_time,
        r.title AS movie_title,
        r.age_rating,
        r.duration_minutes,
        r.description,
        COALESCE(
            (SELECT GROUP_CONCAT(DISTINCT f2.name ORDER BY f2.id SEPARATOR ' · ')
             FROM session_formats sf
             JOIN formats f2 ON sf.format_id = f2.id
             WHERE sf.session_id = s.id),
            f.name
        ) AS format_name,
        h.id AS hall_id,
        h.hall_number,
        hl.id AS layout_id,
        hl.seats_table_name,
        c.name AS cinema_name,
        c.address AS cinema_address,
        COALESCE(pp.price_type_1, 400) AS price_1,
        COALESCE(pp.price_type_2, 500) AS price_2,
        COALESCE(pp.price_type_3, 550) AS price_3
    FROM sessions s
    JOIN releases r ON s.release_id = r.id
    JOIN halls h ON s.hall_id = h.id
    JOIN hall_layouts hl ON h.layout_id = hl.id
    JOIN cinemas c ON h.cinema_id = c.id
    JOIN formats f ON s.format_id = f.id
    LEFT JOIN session_policies sp ON sp.session_id = s.id
    LEFT JOIN price_policies pp ON sp.policy_id = pp.id
    WHERE s.id = :sid
    LIMIT 1
");

$stmt->execute(['sid' => $sessionId]);
$session = $stmt->fetch();

if (!$session) {
    http_response_code(404);
    exit('Сеанс не найден.');
}

// 2. Безопасная проверка имени таблицы планировки (защита от SQL-инъекций)
$allowedTables = ['hall_layout_1', 'hall_layout_2', 'hall_layout_3'];
$tableName = $session['seats_table_name'];
if (!in_array($tableName, $allowedTables, true)) {
    exit('Ошибка конфигурации планировки зала.');
}

// 3. Получаем все места зала + статус занятости на этот сеанс
$seatsSql = "
    SELECT 
        l.seat_id,
        l.seat_type,
        l.coord_x,
        l.coord_y,
        CASE WHEN t.id IS NOT NULL THEN 1 ELSE 0 END AS is_sold
    FROM {$tableName} l
    LEFT JOIN tickets t ON t.seat_id = l.seat_id AND t.session_id = :sid
";
$stmtSeats = $pdo->prepare($seatsSql);
$stmtSeats->execute(['sid' => $sessionId]);
$seats = $stmtSeats->fetchAll();

$isLoggedIn = isset($_SESSION['user_id']);
$userEmail = $_SESSION['user_email'] ?? '';
$startDt = new DateTime($session['start_time']);
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <link rel="icon" href="/favicon.ico" type="image/x-icon">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="СББК — интерактивная схема зрительного зала, выбор мест и оформление билетов на сеанс.">
    <title>СББК — <?= htmlspecialchars($session['movie_title'], ENT_QUOTES, 'UTF-8') ?> (Зал №<?= (int)$session['hall_number'] ?>)</title>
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
            <?php if ($isLoggedIn): ?>
                <span style="margin-right:15px; opacity:0.9;"><?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?></span>
                <a href="profile.php" style="margin-right:15px;">Личный кабинет</a>
                <a href="logout.php">Выйти</a>
            <?php else: ?>
                <a href="login.php" style="margin-right:15px;">Войти</a>
                <a href="register.php">Регистрация</a>
            <?php endif; ?>
        </nav>
    </header>

    <main class="container" style="max-width: 1150px;">
        <p><a href="release.php?id=<?= (int)$session['release_id'] ?>">← Назад к описанию фильма и выбору сеанса</a></p>

        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:16px;">
            <div>
                <span class="badge"><?= htmlspecialchars($session['format_name'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($session['age_rating'] ?? '0+', ENT_QUOTES, 'UTF-8') ?></span>
                <h1 style="margin-top:8px;"><?= htmlspecialchars($session['movie_title'], ENT_QUOTES, 'UTF-8') ?></h1>
                <p style="margin:4px 0; color:#4b5563;">
                    <strong><?= htmlspecialchars($session['cinema_name'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($session['cinema_address'], ENT_QUOTES, 'UTF-8') ?>) ·
                    Зал №<?= (int)$session['hall_number'] ?> ·
                    <strong><?= $startDt->format('d.m.Y в H:i') ?></strong>
                </p>
            </div>

            <!-- Легенда цен -->
            <div class="legend-box">
                <div class="legend-item"><span class="seat-sample type-1"></span> Стандарт — <strong><?= (int)$session['price_1'] ?> ₽</strong></div>
                <div class="legend-item"><span class="seat-sample type-2"></span> Диван (за 1 место) — <strong><?= (int)$session['price_2'] ?> ₽</strong></div>
                <?php if ((int)$session['layout_id'] === 3): ?>
                    <div class="legend-item"><span class="seat-sample type-3"></span> VIP — <strong><?= (int)$session['price_3'] ?> ₽</strong></div>
                <?php endif; ?>
                <div class="legend-item"><span class="seat-sample sold">X</span> Занято</div>
            </div>
        </div>

        <!-- Панель масштабирования -->
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <span style="font-size:14px; color:#6b7280;">Кликните по свободным местам для выбора (диваны выбираются парой)</span>
            <div>
                <button type="button" class="zoom-btn" id="btn-zoom-out" title="Уменьшить">−</button>
                <span id="zoom-level" style="margin:0 8px; font-weight:bold;">100%</span>
                <button type="button" class="zoom-btn" id="btn-zoom-in" title="Увеличить">+</button>
            </div>
        </div>

        <!-- Интерактивное полотно зала -->
        <div class="hall-viewport">
            <div id="hall-canvas" class="hall-canvas"></div>
        </div>

        <!-- Панель оформления заказа -->
        <div class="checkout-bar">
            <div>
                <div id="selected-info" style="font-weight:bold; font-size:16px;">Места не выбраны</div>
                <div id="total-price-text" style="font-size:22px; font-weight:bold; color:#1f4e79; margin-top:4px;">Итого: 0 руб.</div>
            </div>

            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:12px;">
                <?php if (!$isLoggedIn): ?>
                    <div>
                        <input type="email" id="guest-email" placeholder="Введите ваш e-mail для билета" style="margin-top:0; width:260px;">
                        <div style="font-size:12px; color:#6b7280; margin-top:3px;">Или <a href="login.php">войдите в аккаунт</a></div>
                    </div>
                <?php endif; ?>

                <button type="button" id="btn-buy" class="btn" style="margin-bottom:0; font-size:16px; padding:14px 28px;" disabled>
                    Купить билеты
                </button>
            </div>
        </div>

        <div id="order-message" style="margin-top:16px;"></div>
    </main>

    <footer class="footer">СББК — Система бронирования билетов в кинотеатр · 2026</footer>

    <script>
        const SESSION_ID = <?= (int)$session['session_id'] ?>;
        const LAYOUT_ID = <?= (int)$session['layout_id'] ?>;
        const IS_LOGGED_IN = <?= $isLoggedIn ? 'true' : 'false' ?>;
        const USER_EMAIL = <?= json_encode($userEmail) ?>;
        const PRICES = {
            1: <?= (float)$session['price_1'] ?>,
            2: <?= (float)$session['price_2'] ?>,
            3: <?= (float)$session['price_3'] ?>
        };
        const SEATS_DATA = <?= json_encode($seats, JSON_UNESCAPED_UNICODE) ?>;

        const BASE_SEAT_SIZE = 37;
        let scale = LAYOUT_ID === 3 ? 0.65 : 0.95; // Для большого зала IMAX сразу ставим удобный масштаб
        let selectedSeats = new Set();
        const seatsMap = {};
        SEATS_DATA.forEach(s => {
            seatsMap[s.seat_id] = s;
        });

        const canvas = document.getElementById('hall-canvas');
        const btnBuy = document.getElementById('btn-buy');
        const selectedInfo = document.getElementById('selected-info');
        const totalPriceText = document.getElementById('total-price-text');
        const orderMessage = document.getElementById('order-message');

        function renderHall() {
            canvas.innerHTML = '';
            if (SEATS_DATA.length === 0) return;

            let minX = Infinity,
                maxX = -Infinity,
                minY = Infinity,
                maxY = -Infinity;
            const rowsY = {};

            SEATS_DATA.forEach(s => {
                const x = Number(s.coord_x);
                const y = Number(s.coord_y);
                if (x < minX) minX = x;
                if (x > maxX) maxX = x;
                if (y < minY) minY = y;
                if (y > maxY) maxY = y;

                const rowKey = s.seat_id.split('_')[0];
                if (!rowsY[rowKey] || y < rowsY[rowKey]) {
                    rowsY[rowKey] = y;
                }
            });

            const offsetTop = 65; // Место сверху под дугу ЭКРАН
            const colLeftX = Math.max(10, (minX - 55) * scale);
            const colRightX = (maxX + BASE_SEAT_SIZE + 20) * scale;
            const screenWidth = colRightX - colLeftX;

            // 1. Рисуем ЭКРАН (как в GenerateBackground из C#)
            const screenEl = document.createElement('div');
            screenEl.className = 'cinema-screen';
            screenEl.textContent = 'Э К Р А Н';
            screenEl.style.left = colLeftX + 'px';
            screenEl.style.top = (minY * scale + offsetTop - 50) + 'px';
            screenEl.style.width = screenWidth + 'px';
            canvas.appendChild(screenEl);

            // 2. Рисуем номера рядов слева и справа
            Object.entries(rowsY).forEach(([rowKey, rawY]) => {
                const rowNum = rowKey.replace('s', '');
                const topPos = (rawY * scale + offsetTop + (BASE_SEAT_SIZE * scale) * 0.22) + 'px';

                const lblLeft = document.createElement('div');
                lblLeft.className = 'row-label';
                lblLeft.textContent = rowNum;
                lblLeft.style.left = colLeftX + 'px';
                lblLeft.style.top = topPos;

                const lblRight = document.createElement('div');
                lblRight.className = 'row-label';
                lblRight.textContent = rowNum;
                lblRight.style.left = colRightX + 'px';
                lblRight.style.top = topPos;

                canvas.appendChild(lblLeft);
                canvas.appendChild(lblRight);
            });
                        // 3. Рисуем кресла
            SEATS_DATA.forEach(seat => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.dataset.id = seat.seat_id;
                btn.className = 'seat-btn type-' + seat.seat_type;
                if (LAYOUT_ID === 3 && Number(seat.seat_type) === 1) {
                    btn.classList.add('imax-std');
                }

                const sizePx = Math.round(BASE_SEAT_SIZE * scale);
                btn.style.width = sizePx + 'px';
                btn.style.height = sizePx + 'px';
                btn.style.left = Math.round(Number(seat.coord_x) * scale) + 'px';
                btn.style.top = Math.round(Number(seat.coord_y) * scale + offsetTop) + 'px';
                btn.style.fontSize = Math.max(9, Math.round(11 * scale)) + 'px';

                const parts = seat.seat_id.split('_');
                const rowNum = parts[0].replace('s', '');
                const seatNum = parts[1];

                if (Number(seat.is_sold) === 1) {
                    btn.classList.add('sold');
                    btn.textContent = 'X';
                    btn.disabled = true;
                    btn.title = 'Ряд ' + rowNum + ', Место ' + seatNum + ' (Занято)';
                } else {
                    btn.title = 'Ряд ' + rowNum + ', Место ' + seatNum + ' — ' + PRICES[seat.seat_type] + ' ₽';
                    if (selectedSeats.has(seat.seat_id)) {
                        btn.classList.add('selected');
                        btn.textContent = seatNum;
                    }
                    btn.addEventListener('click', () => onSeatClick(seat.seat_id));
                }

                canvas.appendChild(btn);
            });

            canvas.style.width = Math.round(colRightX + 60) + 'px';
            canvas.style.height = Math.round((maxY + BASE_SEAT_SIZE) * scale + offsetTop + 40) + 'px';
            document.getElementById('zoom-level').textContent = Math.round(scale * 100) + '%';
        }

        function onSeatClick(seatId) {
            const seat = seatsMap[seatId];
            if (!seat || Number(seat.is_sold) === 1) return;

            const willSelect = !selectedSeats.has(seatId);
            toggleSingleSeat(seatId, willSelect);

            // Если диван (тип 2) — синхронно выбираем соседа
            if (Number(seat.seat_type) === 2) {
                const neighborId = findSofaNeighbor(seatId);
                if (neighborId && seatsMap[neighborId] && Number(seatsMap[neighborId].is_sold) === 0) {
                    toggleSingleSeat(neighborId, willSelect);
                }
            }

            renderHall();
            updateCheckoutBar();
        }

        function toggleSingleSeat(seatId, select) {
            if (select) {
                selectedSeats.add(seatId);
            } else {
                selectedSeats.delete(seatId);
            }
        }

        function findSofaNeighbor(seatId) {
            const parts = seatId.split('_');
            const rowPrefix = parts[0];
            const num = parseInt(parts[1], 10);
            const currentX = Number(seatsMap[seatId].coord_x);

            const idLeft = rowPrefix + '_' + (num - 1);
            const idRight = rowPrefix + '_' + (num + 1);

            const distLeft = seatsMap[idLeft] && Number(seatsMap[idLeft].seat_type) === 2
                ? Math.abs(currentX - Number(seatsMap[idLeft].coord_x)) : Infinity;
            const distRight = seatsMap[idRight] && Number(seatsMap[idRight].seat_type) === 2
                ? Math.abs(Number(seatsMap[idRight].coord_x) - currentX) : Infinity;

            if (distLeft < distRight && distLeft < 75) return idLeft;
            if (distRight < distLeft && distRight < 75) return idRight;
            return null;
        }

        function updateCheckoutBar() {
            if (selectedSeats.size === 0) {
                selectedInfo.textContent = 'Места не выбраны';
                totalPriceText.textContent = 'Итого: 0 руб.';
                btnBuy.disabled = true;
                return;
            }

            let total = 0;
            const labels = [];
            selectedSeats.forEach(id => {
                const s = seatsMap[id];
                total += PRICES[Number(s.seat_type)] || 0;
                const p = id.split('_');
                labels.push('Ряд ' + p[0].replace('s', '') + ', место ' + p[1]);
            });

            selectedInfo.textContent = 'Выбрано (' + selectedSeats.size + '): ' + labels.join('; ');
            totalPriceText.textContent = 'Итого: ' + total.toLocaleString('ru-RU') + ' руб.';
            btnBuy.disabled = false;
        }

        // Зум
        document.getElementById('btn-zoom-in').addEventListener('click', () => {
            scale = Math.min(1.6, +(scale + 0.15).toFixed(2));
            renderHall();
        });
        document.getElementById('btn-zoom-out').addEventListener('click', () => {
            scale = Math.max(0.45, +(scale - 0.15).toFixed(2));
            renderHall();
        });

        // Покупка билетов
        btnBuy.addEventListener('click', async () => {
            if (selectedSeats.size === 0) return;

            let email = USER_EMAIL;
            if (!IS_LOGGED_IN) {
                const inputEl = document.getElementById('guest-email');
                email = (inputEl ? inputEl.value : '').trim();
                if (!email || !email.includes('@')) {
                    orderMessage.innerHTML = '<div class="error-box">Пожалуйста, введите корректный e-mail для получения билета.</div>';
                    return;
                }
            }

            btnBuy.disabled = true;
            btnBuy.textContent = 'Оформляем заказ...';
            orderMessage.innerHTML = '';

            try {
                const res = await fetch('api/buy_tickets.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        session_id: SESSION_ID,
                        seats: Array.from(selectedSeats),
                        email: email
                    })
                });
                const data = await res.json();

                if (!res.ok || !data.ok) {
                    throw new Error(data.error || 'Не удалось оформить покупку.');
                }

                // Помечаем купленные места как проданные прямо на экране
                selectedSeats.forEach(id => {
                    if (seatsMap[id]) seatsMap[id].is_sold = 1;
                });
                selectedSeats.clear();
                renderHall();
                updateCheckoutBar();

                const profileLink = IS_LOGGED_IN
                    ? '<a href="profile.php" style="margin-left:15px;">Перейти в личный кабинет →</a>'
                    : '';

                orderMessage.innerHTML =
                    '<div class="success-box">' +
                    '<strong>Оплата прошла успешно!</strong> Номер заказа: <strong>' + data.order_code + '</strong>.<br>' +
                    'Билеты закреплены за адресом <strong>' + data.email + '</strong>.<br><br>' +
                    '<a class="btn" style="margin-bottom:0;" href="api/download_ticket.php?order_code=' + encodeURIComponent(data.order_code) + '">' +
                    'Скачать билеты (.TXT)' +
                    '</a>' +
                    profileLink +
                    '</div>';
            } catch (err) {
                orderMessage.innerHTML = '<div class="error-box">Ошибка: ' + err.message + '</div>';
                btnBuy.disabled = false;
            } finally {
                btnBuy.textContent = 'Купить билеты';
            }
        });

        renderHall();
    </script>
</body>
</html>
