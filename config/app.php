<?php

declare(strict_types=1);

return [
    'APP_ENV' => getenv('APP_ENV') ?: 'production',
    'ADMIN_2FA_EMAIL' => getenv('ADMIN_2FA_EMAIL') ?: 'hakienma@gmail.com',
];
