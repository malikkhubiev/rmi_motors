<?php
/**
 * Скопируйте этот файл как config.php и заполните значения.
 */
return [
    'admin_password' => 'ваш-пароль',
    'site_url' => 'https://rmi.malik-khubiev.ru',
    'product' => [
        'title' => 'Хубиев Мусса Магометович',
    ],

    // MySQL из панели reg.ru
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'uXXXXXX_rmi',
        'user' => 'uXXXXXX_rmi',
        'pass' => 'пароль-от-базы',
        'charset' => 'utf8mb4',
    ],

    // Пуш в MAX: новая заявка + метрики (60 сек / клик по форме)
    'notify' => [
        'enabled' => true,
        'timezone' => 'Europe/Moscow',
        'max' => [
            'token' => 'CHANGE_ME',
            'user_id' => 0, // твой user_id после /start боту
        ],
    ],

    'metrika_counter_id' => 114172766,
    'metrika_oauth_token' => '',
    'metrika_goal' => 'payment',

    // true = баннер cookie обязателен до Метрики/трекинга; false = трекинг сразу
    'require_cookie_consent' => false,
];
