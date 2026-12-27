<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('');
}

Csrf::requireValid();
Auth::logout();

session_start();
Flash::set('info', t('auth.logout_success'));
redirect('');
