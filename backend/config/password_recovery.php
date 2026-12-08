<?php

return [
    // Deployment alone must never send email.
    'enabled' => (bool) env('PASSWORD_RECOVERY_ENABLED', false),
    'mailer' => 'hp_otp',
];
