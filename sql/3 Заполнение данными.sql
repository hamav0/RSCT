USE cinema;

INSERT INTO hall_layouts (id, name, seats_table_name) VALUES
(1, 'Малый зал (Стандарт + Диваны)', 'hall_layout_1'),
(2, 'Средний зал (С проходом)', 'hall_layout_2'),
(3, 'Большой зал IMAX (VIP + Диваны)', 'hall_layout_3');

INSERT INTO cinemas (id, name, address, phone) VALUES
(1, 'СББК Галерея', 'ул. Володи Головатого, 313', '+7 (861) 200-10-10'),
(2, 'СББК Красная Площадь', 'ул. им. Александра Покрышкина, 34', '+7 (861) 200-20-20');

INSERT INTO halls (id, cinema_id, hall_number, layout_id) VALUES
(1, 1, 1, 1),
(2, 1, 2, 2),
(3, 1, 3, 3),
(4, 2, 1, 2),
(5, 2, 2, 3);

INSERT INTO price_policies (id, name, price_type_1, price_type_2, price_type_3) VALUES
(1, 'Базовый тариф (Зал 1)', 400.00, 450.00, 500.00),
(2, 'Стандарт Плюс (Зал 2)', 400.00, 550.00, 500.00),
(3, 'IMAX Премиум (Зал 3)', 530.00, 660.00, 560.00);

INSERT INTO countries (id, name) VALUES (1, 'США'), (2, 'Великобритания'), (3, 'Германия'), (4, 'Япония');
INSERT INTO distributors (id, name) VALUES (1, 'Paramount Pictures'), (2, '20th Century Fox'), (3, 'Warner Bros'), (4, 'Universal Pictures'), (5, 'A24');
INSERT INTO formats (id, name) VALUES (1, '2D'), (2, '3D'), (3, 'Atmos'), (4, 'IMAX');
INSERT INTO genres (id, name) VALUES (1, 'Научная фантастика'), (2, 'Экшн'), (3, 'Приключения'), (4, 'Ужасы'), (5, 'Фэнтези'), (6, 'Комедия');
INSERT INTO actors (id, full_name) VALUES (1, 'Арнольд Шварценеггер'), (2, 'Линда Хэмилтон'), (3, 'Эдвард Ферлонг'), (4, 'Джек Блэк'), (5, 'Джейсон Момоа'), (6, 'Крис Пратт');
INSERT INTO directors (id, full_name) VALUES (1, 'Джеймс Камерон'), (2, 'Джаред Хесс'), (3, 'Кейн Парсонс'), (4, 'Аарон Хорват');

INSERT INTO releases (id, title, original_title, age_rating, duration_minutes, language, description, release_year) VALUES
(1, 'Терминатор', 'The Terminator', '18+', 107, 'Русский дубляж', 'Киборг из будущего посылается в прошлое, чтобы убить мать лидера человечества.', 1984),
(2, 'Терминатор 2: Судный день', 'Terminator 2: Judgment Day', '18+', 137, 'Русский дубляж', 'Киборг возвращается, чтобы защитить сына своего врага.', 1991),
(3, 'Майнкрафт', 'A Minecraft Movie', '12+', 105, 'Русский дубляж', 'Четверо искателей приключений попадают в кубический мир.', 2025),
(4, 'Закулисье', 'The Backrooms', '18+', 100, 'Русский дубляж', 'Таинственные пустые коридоры, из которых нет выхода.', 2026),
(5, 'Братья Супер Марио в кино', 'The Super Mario Bros. Movie', '6+', 92, 'Русский дубляж', 'Водопроводчик Марио отправляется в подземный лабиринт.', 2023);

INSERT INTO release_countries VALUES (1,1), (2,1), (3,1), (4,1), (5,1), (5,4);
INSERT INTO release_distributors VALUES (1,1), (2,2), (3,3), (4,5), (5,4);
INSERT INTO release_formats VALUES (1,1), (1,3), (2,1), (2,2), (2,3), (2,4), (3,1), (3,2), (3,4), (4,1), (4,3), (5,1), (5,2);
INSERT INTO release_genres VALUES (1,1), (1,2), (2,1), (2,2), (3,3), (3,6), (4,4), (5,3), (5,6);
INSERT INTO release_actors VALUES (1,1), (1,2), (2,1), (2,2), (2,3), (3,4), (3,5), (5,6);
INSERT INTO release_directors VALUES (1,1), (2,1), (3,2), (4,3), (5,4);

INSERT INTO sessions (id, release_id, hall_id, format_id, start_time) VALUES
(1, 3, 1, 1, CONCAT(CURDATE() + INTERVAL 1 DAY, ' 14:30:00')),
(2, 2, 3, 4, CONCAT(CURDATE() + INTERVAL 1 DAY, ' 18:00:00')),
(3, 4, 2, 3, CONCAT(CURDATE() + INTERVAL 1 DAY, ' 21:15:00')),
(4, 5, 4, 2, CONCAT(CURDATE() + INTERVAL 2 DAY, ' 12:00:00')),
(5, 1, 5, 4, CONCAT(CURDATE() + INTERVAL 2 DAY, ' 19:30:00'));

INSERT INTO session_formats (session_id, format_id) VALUES
(1, 1),
(2, 2), (2, 3), (2, 4),
(3, 1), (3, 3),
(4, 2),
(5, 3), (5, 4);

INSERT INTO session_policies (session_id, policy_id) VALUES
(1, 1),
(2, 3),
(3, 2),
(4, 2),
(5, 3);

DELIMITER ;
CALL GenerateHall1();
CALL GenerateHall2();
CALL GenerateHall3();
