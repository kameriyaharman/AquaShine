<?php

namespace App\Support;

use App\Models\Branch;

/**
 * The branch the current request works in. Staff are fixed to their own branch;
 * the owner can switch. Null (console, public pages) means "no filter".
 */
class BranchContext
{
    private static ?int $id = null;

    public static function set(?int $id): void
    {
        self::$id = $id;
    }

    public static function id(): ?int
    {
        return self::$id;
    }

    public static function branch(): Branch
    {
        return self::$id ? Branch::findOrFail(self::$id) : Branch::orderBy('id')->firstOrFail();
    }
}
