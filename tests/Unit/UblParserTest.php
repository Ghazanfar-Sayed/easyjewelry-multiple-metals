<?php

namespace Tests\Unit;

use App\Services\EInvoice\Inbound\InboundDocument;
use App\Services\EInvoice\Inbound\InboundException;
use App\Services\EInvoice\Inbound\UblParser;
use App\Services\EInvoice\Inbound\UblWriter;
use Tests\TestCase;

/**
 * E-invoicing W3: reading a received PINT-AE UBL 2.1 invoice / credit note (App\Services\EInvoice\Inbound\UblParser).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Unit/UblParserTest.php
 */
class UblParserTest extends TestCase
{
    private const SHOP_TRN = '100123456700003';

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/einvoice/ubl/'.$name));
    }

    public function test_it_reads_a_pint_ae_invoice(): void
    {
        $doc = UblParser::parse($this->fixture('invoice.xml'), self::SHOP_TRN);

        $this->assertSame(InboundDocument::INVOICE, $doc->kind);
        $this->assertSame('380', $doc->typeCode);
        $this->assertSame('AN-INV-2026-0142', $doc->number);
        $this->assertSame('2026-11-18', $doc->issueDate);
        $this->assertSame('2026-12-18', $doc->dueDate);
        $this->assertSame('AED', $doc->currency);
        $this->assertSame(1.0, $doc->fxRate);
        $this->assertSame(9700.0, $doc->net);
        $this->assertSame(485.0, $doc->vat);
        $this->assertSame(10185.0, $doc->total);
        $this->assertSame([
            'trn' => '100987654300003', 'name' => 'Al Noor Gold Refinery LLC', 'address' => 'Warehouse 14, Al Quoz Industrial 3',
            'city' => 'Dubai', 'emirate' => 'DXB', 'country' => 'AE', 'peppol_id' => '0235:1009876543',
        ], $doc->seller);
        $this->assertSame(self::SHOP_TRN, $doc->buyerTrn);
        $this->assertSame('0235:1001234567', $doc->buyerPeppolId);
        $this->assertCount(2, $doc->lines);
        $this->assertSame(['description' => 'Gold bar 999.9 making charges', 'quantity' => 100.0, 'unit_code' => 'GRM', 'unit_price' => 95.0,
            'net' => 9500.0, 'vat_category' => 'S', 'vat_rate' => 5.0, 'vat' => 475.0], $doc->lines[0]);
        $this->assertSame([['charge' => false, 'reason' => 'Volume discount', 'amount' => 100.0, 'vat_category' => 'S', 'vat_rate' => 5.0]], $doc->adjustments);
        $this->assertNull($doc->previousNumber);
    }

    public function test_it_reads_a_credit_note_in_another_currency(): void
    {
        $doc = UblParser::parse($this->fixture('credit-note.xml'), self::SHOP_TRN);

        $this->assertSame(InboundDocument::CREDIT_NOTE, $doc->kind);
        $this->assertTrue($doc->isCreditNote());
        $this->assertSame('AN-CN-2026-0007', $doc->number);
        $this->assertSame('AN-INV-2026-0142', $doc->previousNumber);
        $this->assertSame('USD', $doc->currency);
        $this->assertSame(200.0, $doc->net);
        $this->assertSame(10.0, $doc->vat); // the TaxTotal in the document currency, not the AED one
        $this->assertSame(210.0, $doc->total);
        $this->assertSame(3.673, $doc->fxRate); // 36.73 AED / 10.00 USD
        $this->assertSame(20.0, $doc->lines[0]['quantity']);
        $this->assertSame('Al Noor Gold Refinery LLC', $doc->seller['name']);
    }

    public function test_it_unwraps_a_peppol_envelope(): void
    {
        $invoice = preg_replace('/^<\?xml[^>]*\?>\s*(<!--.*?-->\s*)?/s', '', $this->fixture('invoice.xml'));
        $sbd = '<?xml version="1.0" encoding="UTF-8"?><StandardBusinessDocument xmlns="http://www.unece.org/cefact/namespaces/StandardBusinessDocumentHeader">'
            .'<StandardBusinessDocumentHeader><HeaderVersion>1.0</HeaderVersion></StandardBusinessDocumentHeader>'.$invoice.'</StandardBusinessDocument>';

        $this->assertSame('AN-INV-2026-0142', UblParser::parse($sbd, self::SHOP_TRN)->number);
    }

    public function test_it_refuses_a_document_for_another_buyer(): void
    {
        try {
            UblParser::parse($this->fixture('invoice.xml'), '100999999900003');
            $this->fail('A document for another TRN was read.');
        } catch (InboundException $e) {
            $this->assertStringContainsString('not addressed to this shop', $e->getMessage());
            $this->assertStringContainsString('100123456700003', $e->getMessage());
        }

        $this->expectException(InboundException::class);
        $this->expectExceptionMessage('Enter the shop\'s TRN');
        UblParser::parse($this->fixture('invoice.xml'), '');
    }

    public function test_it_refuses_what_is_not_ubl(): void
    {
        foreach ([
            'not xml at all' => 'not an XML e-invoice',
            '<html><body>Invoice</body></html>' => 'not a PINT-AE e-invoice',
            '<Invoice xmlns="urn:example:other"><ID>1</ID></Invoice>' => 'not a PINT-AE e-invoice',
            '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><broken>' => 'not valid XML',
            '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>' => 'no number',
        ] as $xml => $message) {
            try {
                UblParser::parse($xml, self::SHOP_TRN);
                $this->fail('Read: '.$xml);
            } catch (InboundException $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $xml);
            }
        }
    }

    public function test_it_refuses_an_xxe_attempt_and_a_huge_file(): void
    {
        $xxe = '<?xml version="1.0"?><!DOCTYPE Invoice [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
            .'<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
            .'<cbc:ID>&xxe;</cbc:ID><cbc:IssueDate>2026-11-18</cbc:IssueDate></Invoice>';
        try {
            UblParser::parse($xxe, self::SHOP_TRN);
            $this->fail('An XML with a DOCTYPE was read.');
        } catch (InboundException $e) {
            $this->assertStringContainsString('DOCTYPE', $e->getMessage());
        }

        config(['einvoice.inbound.max_xml_bytes' => 1000]);
        $this->expectException(InboundException::class);
        $this->expectExceptionMessage('larger than');
        UblParser::parse($this->fixture('invoice.xml'), self::SHOP_TRN);
    }

    public function test_the_writer_and_the_parser_agree(): void
    {
        $doc = new InboundDocument(
            kind: InboundDocument::CREDIT_NOTE, number: 'CN-1', issueDate: '2026-11-21',
            seller: ['trn' => '100987654300003', 'name' => 'Supplier LLC', 'peppol_id' => '0235:1009876543', 'city' => 'Dubai', 'emirate' => 'DXB', 'country' => 'AE'],
            buyerTrn: self::SHOP_TRN, currency: 'AED', net: 100.0, vat: 5.0, total: 105.0, previousNumber: 'INV-9',
            lines: [['description' => 'Returned ring', 'quantity' => 1.0, 'unit_code' => 'H87', 'unit_price' => 100.0, 'net' => 100.0, 'vat_category' => 'S', 'vat_rate' => 5.0, 'vat' => 5.0]],
        );
        $back = UblParser::parse(UblWriter::write($doc), self::SHOP_TRN);

        $this->assertSame([InboundDocument::CREDIT_NOTE, 'CN-1', 'INV-9', 100.0, 5.0, 105.0], [$back->kind, $back->number, $back->previousNumber, $back->net, $back->vat, $back->total]);
        $this->assertSame($doc->seller, $back->seller);
        $this->assertSame($doc->lines, $back->lines);
    }
}
