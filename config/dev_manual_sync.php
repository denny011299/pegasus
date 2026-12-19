<?php

return [
    // Live (APP_ENV=production) selalu ditolak di DevManualSyncGate, meski flag ini true.
    'enabled' => filter_var(env('DEV_MANUAL_SYNC', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
    'password' => (string) env('DEV_MANUAL_SYNC_PASSWORD', ''),
];
