<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A write to a document posted for e-invoicing (App\Support\PostedDocument::guard()), or a post the
 * register refuses (App\Services\EInvoice\PostingService). A RuntimeException, so the void paths that
 * already turn one into a message (AjaxController::ajaxvoid, LegacyDeleter::void) show it as it is.
 */
class PostedDocumentException extends RuntimeException
{
    public const TITLE = 'Posted document';
}
