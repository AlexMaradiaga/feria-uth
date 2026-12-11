<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;

final class FairTransaction
{
    public static function run(Closure $operation, int $attempts = 1): mixed
    {
        $connection = DB::connection();
        if ($connection->getConfig('driver') === 'libsql' && $connection->transactionLevel() > 0) {
            // The caller owns the atomic operation. Remote libSQL cannot
            // release Laravel's nested savepoint through this driver.
            return $operation();
        }

        return $connection->transaction($operation, $attempts);
    }
}
