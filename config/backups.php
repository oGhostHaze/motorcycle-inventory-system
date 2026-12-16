<?php

return [
    'dump_binary' => env('BACKUP_DUMP_BINARY', 'mysqldump'),
    'restore_binary' => env('BACKUP_RESTORE_BINARY', 'mysql'),
    'timeout' => (int) env('BACKUP_TIMEOUT', 300),
    'minimum_free_bytes' => 104857600,
];
