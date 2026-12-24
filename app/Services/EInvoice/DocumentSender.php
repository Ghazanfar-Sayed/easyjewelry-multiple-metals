<?php

namespace App\Services\EInvoice;

use App\Services\EInvoice\Provider\EInvoiceProvider;
use App\Services\EInvoice\Provider\ProviderError;
use App\Services\EInvoice\Provider\ProviderException;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\EInvoice\Provider\SendsDocuments;
use App\Support\PostedDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends posted documents (tbl_einvoice) to the ASP, when the configured connector can (SendsDocuments): right after
 * posting (PostingService::postMany()) and with "Send to ASP" on the register for the ones that did not get through.
 *
 * tbl_einvoice.fta_status: ready → sending → sent (in the ASP's software; the e-invoice is generated there) →
 * generated / cancelled (seen by "Check status"), or failed (asp_error says why; it can be sent again).
 *
 * A document never gets there twice: one try at a time holds the row ('sending'), and a try without a clear answer
 * keeps its body and idempotency key, which the next try repeats.
 */
class DocumentSender
{
    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const GENERATED = 'generated';

    public const CANCELLED = 'cancelled';

    /** A 'sending' older than this was cut off (minutes): it may be tried again. */
    private const STALE_MINUTES = 5;

    /** The configured connector when it sends documents and is set up, or null. */
    public static function provider(): (EInvoiceProvider&SendsDocuments)|null
    {
        try {
            $provider = ProviderFactory::make();

            return $provider instanceof SendsDocuments && $provider->isConfigured() ? $provider : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Does this document go to the ASP? */
    public static function sends(string $type, object $row): bool
    {
        $provider = self::provider();

        return $provider !== null && in_array(Readiness::sendTarget($type, $row), $provider->sendTargets(), true);
    }

    /** "send" / "check": what the register offers for a posted row, or null. */
    public static function nextStep(object $row): ?string
    {
        $status = (string) ($row->fta_status ?? '');
        if ($status === '' || self::provider() === null) {
            return null;
        }
        if (in_array($status, [self::SENT, self::GENERATED], true)) {
            return 'check';
        }
        $header = PostedDocument::row((string) $row->doc_type, (int) $row->doc_id);

        return $status !== self::CANCELLED && $header !== null && self::sends((string) $row->doc_type, $header) ? 'send' : null;
    }

    /** nextStep() of a document, done. @return array{ok: bool, message: string, stop: bool} */
    public function run(string $type, int $id, int $userId): array
    {
        $row = DB::table('tbl_einvoice')->where('doc_type', $type)->where('doc_id', $id)->first();

        return match ($row === null ? null : self::nextStep($row)) {
            'send' => $this->send((int) $row->id, $userId),
            'check' => $this->check($row),
            default => self::result(false, 'This document is not one to send to the ASP.'),
        };
    }

    /**
     * Send one document. 'stop' = the ASP cannot be reached or refuses everything now: do not try the next one.
     *
     * @return array{ok: bool, message: string, stop: bool}
     */
    public function send(int $einvoiceId, int $userId): array
    {
        $provider = self::provider();
        if ($provider === null) {
            return self::result(false, 'The ASP is not connected.', true);
        }

        $row = DB::transaction(function () use ($einvoiceId) {
            $row = DB::table('tbl_einvoice')->where('id', $einvoiceId)->lockForUpdate()->first();
            $busy = $row !== null && $row->fta_status === self::SENDING && $row->asp_tried_at > date('Y-m-d H:i:s', strtotime('-'.self::STALE_MINUTES.' minutes'));
            if ($row === null || $busy || ! in_array($row->fta_status, [PostingService::FTA_READY, self::FAILED, self::SENDING], true)) {
                return null;
            }
            $this->update($row, ['fta_status' => self::SENDING, 'asp_tried_at' => date('Y-m-d H:i:s')]);

            return $row;
        });
        if ($row === null) {
            return self::result(false, 'This document is being sent or was sent already.');
        }

        try {
            // a try to another ASP says nothing about this one
            $repeat = $row->asp_key !== null && $row->asp_provider === $provider->name();
            $body = $repeat ? $row->asp_request : $provider->prepare($row);
            $key = $repeat ? $row->asp_key : $row->uuid.'-'.Str::random(8);
            // stored before the call: when the answer is lost, the next try repeats exactly this
            $this->update($row, ['asp_provider' => $provider->name(), 'asp_key' => $key, 'asp_request' => $body]);
            $documentId = $provider->submit($body, $key);
        } catch (Throwable $e) {
            $unclear = ! $e instanceof ProviderException || ($e instanceof ProviderError && $e->retryable);
            $message = $e instanceof ProviderException ? $e->getMessage() : 'Unexpected error, see the log.';
            if (! $e instanceof ProviderException) {
                report($e);
            }
            $this->update($row, ['fta_status' => self::FAILED, 'asp_error' => mb_substr($message, 0, 1000)]
                + ($unclear ? [] : ['asp_key' => null, 'asp_request' => null]));

            return self::result(false, $row->doc_number.' is not in the ASP\'s software: '.$message, $unclear || ! $e instanceof ProviderError);
        }

        $this->update($row, ['fta_status' => self::SENT, 'asp_document_id' => $documentId, 'asp_error' => null,
            'asp_sent_at' => date('Y-m-d H:i:s'), 'asp_sent_by' => $userId]);

        return self::result(true, $row->doc_number.' is in the ASP\'s software: generate its e-invoice there.');
    }

    /** Ask the ASP about a sent document: still there, and its e-invoice status when the ASP reports one. @return array{ok: bool, message: string, stop: bool} */
    private function check(object $row): array
    {
        try {
            $status = $row->asp_provider === ProviderFactory::configuredName() ? self::provider()?->sentStatus($row) : null;
        } catch (ProviderException $e) {
            return self::result(false, $e->getMessage());
        }
        if ($status !== null && $status !== $row->fta_status) {
            $this->update($row, ['fta_status' => $status]);
        }

        return self::result(true, $row->doc_number.': '.match ($status) {
            self::GENERATED => 'the e-invoice is generated.',
            self::CANCELLED => 'the e-invoice was cancelled in the ASP\'s software.',
            self::SENT => 'it is in the ASP\'s software. The ASP does not report whether its e-invoice is generated: check that there.',
            default => 'the ASP gave no status.',
        });
    }

    private function update(object $row, array $values): void
    {
        DB::table('tbl_einvoice')->where('id', $row->id)->update($values + ['updated_at' => date('Y-m-d H:i:s')]);
    }

    /** @return array{ok: bool, message: string, stop: bool} */
    private static function result(bool $ok, string $message, bool $stop = false): array
    {
        return ['ok' => $ok, 'message' => $message, 'stop' => $stop];
    }
}
