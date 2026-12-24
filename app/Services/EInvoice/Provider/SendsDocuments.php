<?php

namespace App\Services\EInvoice\Provider;

/**
 * A connector that can also send our posted documents (App\Services\EInvoice\DocumentSender drives it). Each method
 * throws the ProviderException family of EInvoiceProvider. A ProviderError with $retryable = true means the outcome
 * is not known or nothing was stored: DocumentSender then repeats the same body under the same key.
 */
interface SendsDocuments
{
    /** The Readiness targets this connector sends. @return list<string> */
    public function sendTargets(): array;

    /**
     * The request body (exact JSON text) of a tbl_einvoice row. May create the customer at the ASP.
     */
    public function prepare(object $einvoice): string;

    /** Send a prepared body; the document's id at the ASP. */
    public function submit(string $body, string $key): string;

    /** Has the ASP made the e-invoice of a sent document? A DocumentSender status, or null when nothing changed. */
    public function sentStatus(object $einvoice): ?string;
}
