<?php
namespace App\Support;

final class MongoErrors
{
    /** True when a write failed only because a unique index already holds the value (MongoDB E11000). */
    public static function isDuplicateKey(\Throwable $error): bool
    {
        for ($e = $error; $e; $e = $e->getPrevious()) {
            if ($e instanceof \MongoDB\Driver\Exception\ServerException
                && ($e->getCode() === 11000 || str_contains($e->getMessage(), 'E11000'))) {
                return true;
            }
        }
        return false;
    }
}
