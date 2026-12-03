USE cinema;

DELIMITER //
DROP PROCEDURE IF EXISTS GenerateHall1;
CREATE PROCEDURE GenerateHall1()
BEGIN
    DECLARE seatSize INT DEFAULT 37;
    DECLARE standardGap INT DEFAULT 12;
    DECLARE sofaGap INT DEFAULT 4;
    DECLARE aisleWidth INT DEFAULT 2 * (37 + 12);
    DECLARE r INT DEFAULT 1;
    DECLARE totalRows INT DEFAULT 7;
    DECLARE xFlag INT DEFAULT 0;
    DECLARE s INT;
    DECLARE seatsInRow INT;
    DECLARE currentPosX INT;
    DECLARE basePosY INT;
    DECLARE sType INT;
    DECLARE nextGap INT;

    DELETE FROM hall_layout_1;

    WHILE r <= totalRows DO
        SET s = 1;
        SET seatsInRow = CASE r WHEN 4 THEN 13 WHEN 5 THEN 13 WHEN 6 THEN 13 WHEN 7 THEN 16 ELSE 11 END;
        SET standardGap = 12;
        SET currentPosX = 100 + (CASE r WHEN 7 THEN 0 ELSE 1 END) * (seatSize + standardGap) + 10;
        SET basePosY = 100 + (r - 1) * (seatSize + standardGap) + 6;

        WHILE s <= seatsInRow DO
            SET standardGap = 12;
            IF s = 12 AND r > 3 AND r < 7 THEN
                SET currentPosX = currentPosX + aisleWidth;
            END IF;

            SET sType = 1;
            IF r = 7 THEN SET sType = 2; END IF;
            IF s BETWEEN 6 AND 7 THEN SET sType = 2; END IF;

            INSERT INTO hall_layout_1 (seat_id, seat_type, coord_x, coord_y)
            VALUES (CONCAT('s', r, '_', s), sType, currentPosX, basePosY);

            IF r = 7 THEN SET standardGap = standardGap * 2; END IF;
            IF sType = 2 AND xFlag = 0 THEN
                SET nextGap = sofaGap;
                SET xFlag = 1;
            ELSE
                SET nextGap = standardGap;
                SET xFlag = 0;
            END IF;

            SET currentPosX = currentPosX + seatSize + nextGap;
            SET s = s + 1;
        END WHILE;
        SET r = r + 1;
    END WHILE;
END //
DROP PROCEDURE IF EXISTS GenerateHall2;
CREATE PROCEDURE GenerateHall2()
BEGIN
    DECLARE seatSize INT DEFAULT 37;
    DECLARE standardGap INT DEFAULT 12;
    DECLARE sofaGap INT DEFAULT 4;
    DECLARE aisleWidth INT DEFAULT 2 * (37 + 12);
    DECLARE r INT DEFAULT 1;
    DECLARE totalRows INT DEFAULT 9;
    DECLARE xFlag INT DEFAULT 0;
    DECLARE s INT;
    DECLARE seatsInRow INT;
    DECLARE currentPosX INT;
    DECLARE basePosY INT;
    DECLARE sType INT;
    DECLARE nextGap INT;

    DELETE FROM hall_layout_2;

    WHILE r <= totalRows DO
        SET s = 1;
        SET seatsInRow = CASE r WHEN 7 THEN 17 WHEN 8 THEN 17 WHEN 9 THEN 20 ELSE 15 END;
        SET standardGap = 12;
        SET currentPosX = 100 + (CASE WHEN r > 6 THEN 0 ELSE 4 END) * (seatSize + standardGap);
        SET basePosY = 100 + (r - 1) * (seatSize + standardGap) + 6;

        WHILE s <= seatsInRow DO
            SET standardGap = 12;
            IF s = 3 AND r > 6 AND r < 9 THEN
                SET currentPosX = currentPosX + aisleWidth;
            END IF;

            SET sType = 1;
            IF r = 9 THEN SET sType = 2;
            ELSEIF r IN (7, 8) AND s BETWEEN 9 AND 10 THEN SET sType = 2;
            ELSEIF s BETWEEN 7 AND 8 AND r NOT IN (7, 8) THEN SET sType = 2;
            END IF;

            INSERT INTO hall_layout_2 (seat_id, seat_type, coord_x, coord_y)
            VALUES (CONCAT('s', r, '_', s), sType, currentPosX, basePosY);

            IF r = 9 THEN SET standardGap = standardGap * 2; END IF;
            IF sType = 2 AND xFlag = 0 THEN
                SET nextGap = sofaGap;
                SET xFlag = 1;
            ELSE
                SET nextGap = standardGap;
                SET xFlag = 0;
            END IF;

            SET currentPosX = currentPosX + seatSize + nextGap;
            SET s = s + 1;
        END WHILE;
        SET r = r + 1;
    END WHILE;
END //
DROP PROCEDURE IF EXISTS GenerateHall3;
CREATE PROCEDURE GenerateHall3()
BEGIN
    DECLARE seatSize INT DEFAULT 37;
    DECLARE standardGap INT DEFAULT 12;
    DECLARE sofaGap INT DEFAULT 30;
    DECLARE r INT DEFAULT 1;
    DECLARE totalRows INT DEFAULT 15;
    DECLARE xFlag INT DEFAULT 0;
    DECLARE s INT;
    DECLARE seatsInRow INT;
    DECLARE currentPosX INT;
    DECLARE basePosY INT;
    DECLARE sType INT;
    DECLARE curveOffset INT;
    DECLARE nextGap INT;

    DELETE FROM hall_layout_3;

    WHILE r <= totalRows DO
        SET s = 1;
        SET seatsInRow = CASE r WHEN 14 THEN 28 WHEN 15 THEN 24 WHEN 1 THEN 22 WHEN 2 THEN 26 WHEN 3 THEN 28 ELSE 40 END;
        SET standardGap = 12;
        SET currentPosX = 100 + (CASE r WHEN 1 THEN 10 WHEN 2 THEN 8 WHEN 3 THEN 7 ELSE 0 END) * (seatSize + standardGap) + (CASE WHEN r > 13 THEN 15 ELSE 0 END);
        SET basePosY = 156 + (CASE WHEN r > 3 THEN 20 ELSE 0 END) + (r - 1) * (seatSize + standardGap) + (CASE WHEN r = 15 THEN 40 ELSE 0 END);

        WHILE s <= seatsInRow DO
            SET standardGap = 12;
            SET sType = 1;
            IF r > (totalRows - 2) THEN SET sType = 2;
            ELSEIF r = 6 AND s BETWEEN 17 AND 24 THEN SET sType = 3;
            ELSEIF r IN (7, 8, 9) AND s BETWEEN 15 AND 26 THEN SET sType = 3;
            ELSEIF r IN (10, 11) AND s BETWEEN 13 AND 28 THEN SET sType = 3;
            ELSEIF r IN (12, 13) AND s BETWEEN 11 AND 30 THEN SET sType = 3;
            END IF;

            SET curveOffset = 0;
            IF r <= 3 THEN
                IF r = 1 AND s BETWEEN 1 AND 7 THEN SET curveOffset = (8 - s) * 8;
                ELSEIF r = 1 AND s BETWEEN 16 AND 22 THEN SET curveOffset = (s - 15) * 8;
                ELSEIF r = 2 AND s BETWEEN 1 AND 8 THEN SET curveOffset = (9 - s) * 7;
                ELSEIF r = 2 AND s BETWEEN 19 AND 26 THEN SET curveOffset = (s - 18) * 7;
                ELSEIF r = 3 AND s BETWEEN 1 AND 8 THEN SET curveOffset = (9 - s) * 7;
                ELSEIF r = 3 AND s BETWEEN 21 AND 28 THEN SET curveOffset = (s - 20) * 7;
                END IF;
            END IF;

            INSERT INTO hall_layout_3 (seat_id, seat_type, coord_x, coord_y)
            VALUES (CONCAT('s', r, '_', s), sType, currentPosX, basePosY - curveOffset);

            IF r > 13 THEN SET standardGap = standardGap * 4 - 14; END IF;
            IF sType = 2 AND xFlag = 0 THEN
                SET nextGap = sofaGap;
                SET xFlag = 1;
            ELSE
                SET nextGap = standardGap;
                SET xFlag = 0;
            END IF;

            SET currentPosX = currentPosX + seatSize + nextGap;
            SET s = s + 1;
        END WHILE;
        SET r = r + 1;
    END WHILE;
END //

DELIMITER ;
