<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Support\Legacy;

/**
 * Base class for every ported page controller.
 *
 * $this->vars() gives the same variables the legacy includes/header.php and
 * config/main.php defined ($sessionbranch, $weight_accuracy, $rowuser, ...),
 * so a controller can `extract($this->vars())` and keep the original names.
 */
abstract class PageController extends Controller
{
    protected function vars(): array
    {
        return Legacy::vars();
    }

    /** Branch id from ?branch=, validated like the legacy validatepermission(). */
    protected function branchFromRequest(?string $key = 'branch'): int
    {
        $branch = (int) request()->query($key, Legacy::branch());
        validatepermission(Legacy::sessionBranch(), $branch);

        return $branch;
    }
}
