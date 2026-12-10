<?php

return [
    App\Providers\AppServiceProvider::class,
    ...(class_exists(Turso\Driver\Laravel\LibSQLDriverServiceProvider::class)
        ? [Turso\Driver\Laravel\LibSQLDriverServiceProvider::class]
        : []),
];
