<?php
session_start();

if (($_SESSION['user_id'] ?? '') == '') {
    http_response_code(403);
    exit('Доступ запрещен. Эта страница только для авторизированных.');
}