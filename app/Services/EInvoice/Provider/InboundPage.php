<?php

namespace App\Services\EInvoice\Provider;

use App\Services\EInvoice\Inbound\InboundDocument;

/**
 * One page of received documents from EInvoiceProvider::listInbound(): summaries (a summary may lack the seller's
 * TRN, the lines …; getInbound() and the XML fill them), the cursor of the next page and whether there is one.
 * When $hasMore is false, $nextCursor is where the NEXT sync run starts (InboundSync keeps it in
 * tbl_config.einvoice_inbound_cursor). The cursor is the provider's own opaque string.
 */
class InboundPage
{
    /** @param  list<InboundDocument>  $documents */
    public function __construct(
        public readonly array $documents,
        public readonly ?string $nextCursor,
        public readonly bool $hasMore,
    ) {
    }
}
