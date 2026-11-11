<?php

namespace App\Services\VatReturnFile;

use App\Services\SiteConfig;
use App\Services\VatReturnService;
use App\Support\Emirates;
use App\Support\SoftwareIdentity;
use InvalidArgumentException;

/**
 * The VAT return file (FTA plan F13; Requirements Document §5): the return of a period as a non-editable
 * .xlsx and an .xml carrying the credentials the FTA reads to accept the file — the vendor's registration
 * number (given at certification), the vendor name, the software name and version and the taxpayer's TRN.
 *
 * The FTA has not published the file's layout or the encryption it expects, so this is the software's
 * own layout (format "EJ-VAT201-1.0") until it does. Only the writers (VatReturnFormat) know the layout:
 * the payload below is what every format carries, and the FTA's schema becomes one more writer.
 *
 * Integrity: the payload's SHA-256 is printed in both files, and the XML also carries an HMAC-SHA256 of
 * that hash with the application key, so verifyXml() detects a changed file. The .xlsx is protected
 * (sheet and workbook) with a password nobody keeps.
 */
class VatReturnFile
{
    public const FORMAT = 'EJ-VAT201-1.0';

    /** @var array<string, class-string<VatReturnFormat>> */
    public const FORMATS = ['xlsx' => XlsxVatReturn::class, 'xml' => XmlVatReturn::class];

    public function __construct(private VatReturnService $returns) {}

    /**
     * What every file of a period carries: the filed return as it was filed, or a draft worked out now
     * (marked DRAFT).
     *
     * @return array<string, mixed>
     */
    public function payload(string $from, string $to): array
    {
        $saved = $this->returns->find($from, $to);
        $filed = ($saved->status ?? null) === 'filed';
        $return = $filed
            ? json_decode($saved->boxes_json, true)
            : $this->returns->compute($from, $to, $this->returns->manual($from, $to));
        $config = app(SiteConfig::class);

        $boxes = [];
        foreach (VatReturnService::BOXES as $box => [$label]) {
            $boxes[] = ['box' => (string) $box, 'description' => $label] + array_map(fn ($v) => round((float) $v, 2), $return['boxes'][$box]);
        }

        $payload = [
            'format' => self::FORMAT,
            'credentials' => [
                'vendor_registration_number' => SoftwareIdentity::vendorRegistrationNumber(),
                'vendor_name' => SoftwareIdentity::vendorName(),
                'software_name' => SoftwareIdentity::name(),
                'software_version' => SoftwareIdentity::version(),
                'taxpayer_trn' => (string) $config->get('trn'),
            ],
            'taxpayer' => [
                'trn' => (string) $config->get('trn'),
                'name_en' => (string) $config->get('company_name'),
                'name_ar' => (string) $config->get('company_name_ar'),
                'address' => (string) $config->get('company_address'),
                'emirate' => Emirates::name((string) $config->get('emirate')),
                'tax_agency_name' => (string) $config->get('tax_agency_name'),
                'tan' => (string) $config->get('tan'),
                'tax_agent_name' => (string) $config->get('tax_agent_name'),
                'taan' => (string) $config->get('taan'),
            ],
            'period' => ['from' => $from, 'to' => $to],
            'status' => $filed ? 'FILED' : 'DRAFT',
            'filed_on' => $filed ? (string) $saved->filed_on : '',
            'fta_reference' => $filed ? (string) $saved->fta_reference : '',
            'boxes' => $boxes,
            'totals' => [
                'due' => round((float) $return['due'], 2),
                'recoverable' => round((float) $return['recoverable'], 2),
                'net' => round((float) $return['net'], 2),
            ],
            'generated_at' => now()->format('Y-m-d\TH:i:sP'),
        ];
        $payload['integrity'] = ['sha256' => self::hash($payload)];

        return $payload;
    }

    /** The file of a period in a format: [file name, content type, content]. */
    public function render(string $format, string $from, string $to): array
    {
        $writer = self::FORMATS[$format] ?? throw new InvalidArgumentException("Unknown VAT return file format: {$format}");
        $payload = $this->payload($from, $to);
        $trn = $payload['taxpayer']['trn'] !== '' ? $payload['taxpayer']['trn'] : 'NO-TRN';
        $name = sprintf('VAT201_%s_%s_%s%s.%s', $trn, $from, $to, $payload['status'] === 'DRAFT' ? '_DRAFT' : '', $format);

        $writer = new $writer;

        return [$name, $writer->contentType(), $writer->render($payload)];
    }

    /** SHA-256 of the payload without its integrity block, keys in a fixed order. */
    public static function hash(array $payload): string
    {
        unset($payload['integrity']);

        return hash('sha256', json_encode(self::sorted($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /** HMAC-SHA256 of a hash with the application key: only this installation can produce it. */
    public static function signature(string $hash): string
    {
        return hash_hmac('sha256', $hash, (string) config('app.key'));
    }

    /** The XML file is unchanged since this software wrote it. */
    public static function verifyXml(string $xml): bool
    {
        $payload = XmlVatReturn::read($xml);
        if ($payload === null) {
            return false;
        }

        $hash = self::hash($payload);

        return hash_equals($hash, (string) ($payload['integrity']['sha256'] ?? ''))
            && hash_equals(self::signature($hash), (string) ($payload['integrity']['signature'] ?? ''));
    }

    private static function sorted(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($v) => is_array($v) ? self::sorted($v) : $v, $value);
    }
}
