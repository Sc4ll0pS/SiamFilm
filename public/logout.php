<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

Csrf::requireValid();
Auth::logout();

// Start a fresh session just to display the logout flash message
session_start();
Flash::set('info', 'ออกจากระบบเรียบร้อยแล้ว');
redirect('index.php');
