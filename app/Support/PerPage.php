<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The "records per page" choice on the long list pages (Emails, Audit log).
 */
class PerPage
{
    public const DEFAULT = 50;

    /**
     * @var list<int>
     */
    public const OPTIONS = [25, 50, 100, 250];

    /**
     * The `perPage` query value when it is one of the options, otherwise the default.
     */
    public static function fromRequest(Request $request): int
    {
        $requested = (int) $request->query('perPage');

        return in_array($requested, self::OPTIONS, true) ? $requested : self::DEFAULT;
    }
}
