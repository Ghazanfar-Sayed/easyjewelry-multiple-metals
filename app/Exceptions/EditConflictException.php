<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An edit form was saved after the document it shows had changed (or was deleted, or another save of
 * it was still running) since the form was opened (App\Support\EditGuard::guard()). Nothing was saved.
 */
class EditConflictException extends RuntimeException
{
    public const TITLE = 'Not saved !';
}
