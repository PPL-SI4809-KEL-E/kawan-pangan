<?php

return [
    'superadmin_email' => env('SUPERADMIN_EMAIL'),
    'superadmin_password' => env('SUPERADMIN_PASSWORD'),

    // PSKE-147 · Kata sandi akun demo untuk `php artisan kawan:data-demo`.
    'demo_password' => env('DEMO_PASSWORD'),
];
