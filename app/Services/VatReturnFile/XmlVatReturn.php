<?php

namespace App\Services\VatReturnFile;

use DOMDocument;
use DOMElement;
use Throwable;

/**
 * The VAT return file as XML (FTA plan F13), the software's own layout "EJ-VAT201-1.0" until the FTA
 * publishes its schema:
 *
 *   <VATReturn format="…">
 *     <Credentials> VendorRegistrationNumber, VendorName, SoftwareName, SoftwareVersion, TaxpayerTRN
 *     <Taxpayer> TRN, NameEn, NameAr, Address, Emirate, TaxAgencyName, TAN, TaxAgentName, TAAN
 *     <Period from to/>  <Status/> <FiledOn/> <FTAReference/>
 *     <Boxes> <Box id description amount vat adjustment/> …
 *     <Totals due recoverable net/>  <GeneratedAt/>
 *     <Integrity> <Hash algorithm="SHA-256"/> <Signature algorithm="HMAC-SHA256"/>
 */
class XmlVatReturn implements VatReturnFormat
{
    private const CREDENTIALS = [
        'vendor_registration_number' => 'VendorRegistrationNumber',
        'vendor_name' => 'VendorName',
        'software_name' => 'SoftwareName',
        'software_version' => 'SoftwareVersion',
        'taxpayer_trn' => 'TaxpayerTRN',
    ];

    private const TAXPAYER = [
        'trn' => 'TRN', 'name_en' => 'NameEn', 'name_ar' => 'NameAr', 'address' => 'Address', 'emirate' => 'Emirate',
        'tax_agency_name' => 'TaxAgencyName', 'tan' => 'TAN', 'tax_agent_name' => 'TaxAgentName', 'taan' => 'TAAN',
    ];

    public function contentType(): string
    {
        return 'application/xml';
    }

    public function render(array $payload): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $root = $dom->appendChild($dom->createElement('VATReturn'));
        $root->setAttribute('format', $payload['format']);

        $group = function (string $name, array $values, array $map) use ($dom, $root): void {
            $element = $root->appendChild($dom->createElement($name));
            foreach ($map as $key => $tag) {
                $element->appendChild($dom->createElement($tag))->appendChild($dom->createTextNode((string) $values[$key]));
            }
        };
        $text = fn (string $tag, string $value) => $root->appendChild($dom->createElement($tag))->appendChild($dom->createTextNode($value));

        $group('Credentials', $payload['credentials'], self::CREDENTIALS);
        $group('Taxpayer', $payload['taxpayer'], self::TAXPAYER);

        $period = $root->appendChild($dom->createElement('Period'));
        $period->setAttribute('from', $payload['period']['from']);
        $period->setAttribute('to', $payload['period']['to']);
        $text('Status', $payload['status']);
        $text('FiledOn', $payload['filed_on']);
        $text('FTAReference', $payload['fta_reference']);

        $boxes = $root->appendChild($dom->createElement('Boxes'));
        foreach ($payload['boxes'] as $box) {
            $element = $boxes->appendChild($dom->createElement('Box'));
            $element->setAttribute('id', $box['box']);
            $element->setAttribute('description', $box['description']);
            foreach (['amount', 'vat', 'adjustment'] as $column) {
                $element->setAttribute($column, self::number($box[$column]));
            }
        }

        $totals = $root->appendChild($dom->createElement('Totals'));
        foreach (['due', 'recoverable', 'net'] as $column) {
            $totals->setAttribute($column, self::number($payload['totals'][$column]));
        }
        $text('GeneratedAt', $payload['generated_at']);

        $hash = $payload['integrity']['sha256'];
        $integrity = $root->appendChild($dom->createElement('Integrity'));
        $integrity->appendChild($dom->createElement('Hash', $hash))->setAttribute('algorithm', 'SHA-256');
        $integrity->appendChild($dom->createElement('Signature', VatReturnFile::signature($hash)))->setAttribute('algorithm', 'HMAC-SHA256');

        return $dom->saveXML();
    }

    /** The payload of a file this class wrote (with the integrity block as read), or null when it is not one. */
    public static function read(string $xml): ?array
    {
        try {
            $dom = new DOMDocument;
            if (! @$dom->loadXML($xml, LIBXML_NONET)) {
                return null;
            }
            $root = $dom->documentElement;
            if ($root === null || $root->nodeName !== 'VATReturn') {
                return null;
            }

            $child = fn (DOMElement $parent, string $tag): ?DOMElement => $parent->getElementsByTagName($tag)->item(0);
            $values = function (string $group, array $map) use ($root, $child): array {
                $element = $child($root, $group);
                $out = [];
                foreach ($map as $key => $tag) {
                    $out[$key] = (string) ($element ? $child($element, $tag)?->textContent : '');
                }

                return $out;
            };

            $boxes = [];
            foreach ($child($root, 'Boxes')?->getElementsByTagName('Box') ?? [] as $box) {
                $boxes[] = [
                    'box' => $box->getAttribute('id'),
                    'description' => $box->getAttribute('description'),
                    'amount' => round((float) $box->getAttribute('amount'), 2),
                    'vat' => round((float) $box->getAttribute('vat'), 2),
                    'adjustment' => round((float) $box->getAttribute('adjustment'), 2),
                ];
            }
            $totals = $child($root, 'Totals');
            $integrity = $child($root, 'Integrity');

            return [
                'format' => $root->getAttribute('format'),
                'credentials' => $values('Credentials', self::CREDENTIALS),
                'taxpayer' => $values('Taxpayer', self::TAXPAYER),
                'period' => ['from' => (string) $child($root, 'Period')?->getAttribute('from'), 'to' => (string) $child($root, 'Period')?->getAttribute('to')],
                'status' => (string) $child($root, 'Status')?->textContent,
                'filed_on' => (string) $child($root, 'FiledOn')?->textContent,
                'fta_reference' => (string) $child($root, 'FTAReference')?->textContent,
                'boxes' => $boxes,
                'totals' => [
                    'due' => round((float) $totals?->getAttribute('due'), 2),
                    'recoverable' => round((float) $totals?->getAttribute('recoverable'), 2),
                    'net' => round((float) $totals?->getAttribute('net'), 2),
                ],
                'generated_at' => (string) $child($root, 'GeneratedAt')?->textContent,
                'integrity' => [
                    'sha256' => (string) ($integrity ? $child($integrity, 'Hash')?->textContent : ''),
                    'signature' => (string) ($integrity ? $child($integrity, 'Signature')?->textContent : ''),
                ],
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private static function number(float|int $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
