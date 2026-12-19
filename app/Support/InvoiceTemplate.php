<?php

namespace App\Support;

use App\Services\SiteConfig;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Settings > Invoice Templates: the user-designed retail and wholesale invoice sheets.
 *
 * Shaped like App\Support\PrintLocale - static accessors over cfg(), defaults equal to the legacy
 * behaviour, no model and no container. Two tbl_config columns hold one JSON template per document
 * (one global template each: no per-branch templates and no named templates).
 *
 * OPT-IN: while a document's "enabled" is false - the state of every existing install, and of any
 * stored JSON that cannot be decoded - the built-in sheets print byte for byte as before. The
 * generic sheet (resources/views/print/template/*) is used only once the user switches one on.
 *
 * Both settings screens (classic /invoicetemplate and the panel's Invoice Templates) build their
 * controls by looping the constants below and write through normalize() + save(), so the two
 * cannot offer different options or store different JSON.
 *
 * SECURITY: a template is structured data, never code. Labels and free text are printed through
 * {{ }} / freeText() (nl2br(e())), colours must match #rrggbb, fonts and enums are whitelisted and
 * every number is clamped, so nothing a user types can reach CSS or HTML as markup. This project
 * has no Blade::render / compileString anywhere and this class does not introduce one.
 */
class InvoiceTemplate
{
    /** Document key => its name in both UIs. */
    public const DOCUMENTS = [
        'retail' => 'Retail invoice',
        'wholesale' => 'Wholesale invoice',
    ];

    /** Document key => the tbl_config column holding its JSON. */
    public const COLUMN_OF = [
        'retail' => 'invoice_retail_template',
        'wholesale' => 'invoice_wholesale_template',
    ];

    /** Paper sizes offered by the designer. */
    public const PAPERS = [
        'A4' => 'A4 (210 x 297 mm)',
        'A5' => 'A5 (148 x 210 mm)',
        'Letter' => 'Letter (8.5 x 11 in)',
        'Legal' => 'Legal (8.5 x 14 in)',
    ];

    /** Paper size => [width, height] in mm, portrait. */
    public const PAPER_MM = [
        'A4' => [210, 297],
        'A5' => [148, 210],
        'Letter' => [215.9, 279.4],
        'Legal' => [215.9, 355.6],
    ];

    /**
     * Operating-system fonts only: print/layout.blade.php loads no CDN on purpose (a sheet must
     * print on an offline machine). "auto" keeps what the print language needs - in Persian
     * PrintLocale::styles() forces the bundled Vazirmatn with !important in any case.
     */
    public const FONTS = [
        'auto' => 'Match print language (recommended)',
        'Tahoma' => 'Tahoma',
        'Arial' => 'Arial',
        'Verdana' => 'Verdana',
        'Georgia' => 'Georgia',
        'Times New Roman' => 'Times New Roman',
        'Courier New' => 'Courier New',
    ];

    /** Logical alignments - never left/right, so the sheet mirrors itself in Persian. */
    public const ALIGNMENTS = [
        'start' => 'Start',
        'center' => 'Center',
        'end' => 'End',
    ];

    /** Customer-block fields the user can leave out. */
    public const PARTY_FIELDS = [
        'party_name' => 'Name',
        'party_contact' => 'Contact number',
        'party_email' => 'E-mail',
        'party_trn' => 'Customer TRN',
        'party_address' => 'Address',
    ];

    /** Colour options: key => [label, legacy default per document]. */
    public const COLORS = [
        'text' => ['Text', ['retail' => '#000000', 'wholesale' => '#000000']],
        'border' => ['Table border', ['retail' => '#000000', 'wholesale' => '#000000']],
        'accent' => ['Accent (the gold rule)', ['retail' => '#DAA520', 'wholesale' => '#DAA520']],
        'heading_bg' => ['Column heading fill', ['retail' => '#DCDCDC', 'wholesale' => '#808080']],
        'heading_text' => ['Column heading text', ['retail' => '#000000', 'wholesale' => '#000000']],
        'label_bg' => ['Totals label fill', ['retail' => '#DCDCDC', 'wholesale' => '#FFFFFF']],
    ];

    /**
     * Canonical column names per document. The designer shows these so a user who renamed
     * "Weight" to "Grams" can still tell which column a row is; the printed heading is the
     * user's label, falling back to the name here.
     */
    public const COLUMNS = [
        'retail' => [
            'sn' => 'S/N',
            'qty' => 'QTY',
            'description' => 'Description',
            'karat' => 'Karat',
            'weight' => 'Weight',
            'purity' => 'Purity',
            'pweight' => 'Pure Weight',
            'makingrate' => 'Making Rate',
            'makingamount' => 'Making Amount',
            'vat' => 'VAT',
            'linesubtotal' => 'Subtotal',
            'amount' => 'Amount',
        ],
        'wholesale' => [
            'sn' => 'S/N',
            'description' => 'Desc',
            'quantity' => 'QTY',
            'gweight' => 'Gross Weight',
            'purity' => 'Purity',
            'pweight' => 'Pure Weight',
            'metalamount' => 'Metal Amount',
            'makingrate' => 'Making Rate',
            'makingamount' => 'Making Amount',
            'makingvat' => 'Making Amount VAT (5%)',
            'totalmaking' => 'Total Making Amount',
            'linesubtotal' => 'Subtotal',
            'linetotal' => 'Total',
        ],
    ];

    /** Columns switched on in a fresh template = exactly what the built-in sheet prints, in order. */
    public const DEFAULT_COLUMNS = [
        'retail' => ['qty', 'description', 'karat', 'weight', 'amount'],
        'wholesale' => ['sn', 'description', 'gweight', 'purity', 'pweight', 'metalamount',
            'makingrate', 'makingamount', 'makingvat', 'totalmaking'],
    ];

    /**
     * Toggleable parts of each sheet: key => [label, helper text].
     *
     * A flag can only ever HIDE something. What prints is "user flag AND locale gate", so the
     * UAE-only content (the TRNs, the reverse-charge declaration, the Arabic captions) and the
     * VAT lines keep their PrintLocale::vat() / showVat() / arabic() guards either way.
     */
    public const SECTIONS = [
        'retail' => [
            'logo' => ['Logo', 'The wide logo from Settings > General.'],
            'arabic_logo' => ['Arabic logo', 'Only when an Arabic wide logo has been uploaded.'],
            'document_title' => ['Document title', '"Tax Invoice" in the UAE, otherwise "Invoice".'],
            'party_block' => ['Customer block', 'The "Bill To" box.'],
            'meta_block' => ['Invoice details block', 'Invoice number, date and salesman.'],
            'company_trn' => ['Company TRN', 'Printed in the UAE only.'],
            'header_note' => ['Header note', 'Your text above the item table.'],
            'gold_rate_line' => ['Gold rate line', 'The per-ounce and per-gram rate.'],
            'summary' => ['Totals block', 'The Weight / Subtotal / VAT / Total stack.'],
            'vat_lines' => ['VAT lines', 'Subtotal and VAT, where the document carries VAT.'],
            'stamp' => ['Stamp', 'The STAMP button and the slot it prints in.'],
            'paid_stamp' => ['Paid stamp', 'The Paid button and the slot it prints in.'],
            'memo' => ['Memo box', 'The editable memo stored on the invoice.'],
            'customer_message' => ['Customer message', 'The thank-you lines under the totals.'],
            'signatures' => ['Signature lines', ''],
            'terms' => ['Terms and conditions', 'Your text below the signatures.'],
            'footer' => ['Branch footer', 'Branch address and contact details.'],
            'kyc' => ['KYC page', 'The second page with the customer declaration.'],
        ],
        'wholesale' => [
            'logo' => ['Logo', 'The wide logo from Settings > General.'],
            'arabic_logo' => ['Arabic logo', 'Only when an Arabic wide logo has been uploaded.'],
            'company_name' => ['Company name', 'Printed under the logo.'],
            'document_title' => ['Document title', '"Tax Invoice" in the UAE, otherwise "Invoice".'],
            'party_block' => ['Customer block', 'The "Bill To" box.'],
            'meta_block' => ['Invoice details block', 'Type, number, date and due date.'],
            'company_trn' => ['Company TRN', 'Printed in the UAE only.'],
            'header_note' => ['Header note', 'Your text above the item table.'],
            'gold_rate_line' => ['Gold rate line', 'The per-ounce and per-gram rate.'],
            'totals_row' => ['Column totals row', 'The grey row that totals each column.'],
            'summary' => ['Totals block', 'The six amount lines.'],
            'vat_lines' => ['VAT lines', 'The VAT line, where the document carries VAT.'],
            'declaration' => ['FTA declaration', 'The reverse-charge text. UAE only.'],
            'amount_in_words' => ['Amount in words', 'The Debited / Credited rows.'],
            'stamp' => ['Stamp', 'The STAMP button and the slot it prints in.'],
            'paid_stamp' => ['Paid stamp', 'The Paid button and the slot it prints in.'],
            'signatures' => ['Signature lines', ''],
            'terms' => ['Terms and conditions', 'Your text below the signatures.'],
            'footer' => ['Branch footer', 'Branch address and contact details.'],
        ],
    ];

    /** Free-text fields and the maximum length stored. */
    public const TEXT_LIMITS = ['header_note' => 500, 'footer_text' => 500, 'terms' => 2000];

    /** Numeric options: key => [min, max, default per document]. */
    public const NUMBERS = [
        'margin_top' => [0, 40, ['retail' => 10, 'wholesale' => 10]],
        'margin_end' => [0, 40, ['retail' => 10, 'wholesale' => 10]],
        'margin_bottom' => [0, 40, ['retail' => 10, 'wholesale' => 10]],
        'margin_start' => [0, 40, ['retail' => 10, 'wholesale' => 10]],
        'font_size' => [7, 14, ['retail' => 12, 'wholesale' => 9]],
        'border_px' => [0, 3, ['retail' => 2, 'wholesale' => 1]],
        'row_height_px' => [14, 48, ['retail' => 40, 'wholesale' => 20]],
        // The legacy filler rows. Retail's "while ($count <= 0)" pads an EMPTY invoice with exactly
        // one blank row and nothing otherwise, so 1 - not 0 - is the byte-equivalent default.
        'min_rows' => [0, 20, ['retail' => 1, 'wholesale' => 8]],
        'stamp_width_mm' => [10, 90, ['retail' => 44, 'wholesale' => 44]],
        'stamp_offset_mm' => [-90, 90, ['retail' => 0, 'wholesale' => 0]],
    ];

    /** Resolved option arrays, memoised per request. */
    protected static array $cache = [];

    public static function isDocument(mixed $doc): bool
    {
        return is_string($doc) && array_key_exists($doc, self::DOCUMENTS);
    }

    /** Clear the per-request cache. save() / reset() call it. */
    public static function flush(): void
    {
        self::$cache = [];
    }

    // ---------------------------------------------------------------- registries

    /**
     * The item-table columns of a document.
     *
     * key => [
     *   'align'  => logical alignment,
     *   'format' => text|int|weight|amount - what the designer tells the user it is formatted with,
     *   'value'  => fn (array|object $row, array $ctx): string - already formatted, plain text,
     *   'total'  => null|fn (object $invoice, array $ctx): string - the cell in the grey totals row,
     * ]
     *
     * $ctx = ['iteration' => int, 'wacc' => int, 'aacc' => int, 'currencyabb' => string,
     *         'invoice' => object, 'totalgweight' => float]
     *
     * The user's stored template only overrides a column's heading, visibility, alignment and
     * order - never the value - so a template can never inject an expression.
     */
    public static function columnRegistry(string $doc): array
    {
        return $doc === 'wholesale' ? self::wholesaleColumns() : self::retailColumns();
    }

    /**
     * invoice.php's five columns, reproduced exactly: a row whose gweight is 0 prints "-" for karat
     * and weight, and a missing tbl_item prints no karat at all.
     *
     * The six extra columns read the raw tbl_invoice_details row, which both invoice controllers
     * now pass as $row['details']; they are off in a fresh template, so no printed sheet changes.
     */
    protected static function retailColumns(): array
    {
        $amount = fn (mixed $v, array $c) => number_format((float) $v, $c['aacc']);
        $weight = fn (mixed $v, array $c) => number_format((float) $v, $c['wacc']);
        $detail = fn (array $row, string $field) => $row['details']->{$field} ?? null;

        return [
            'sn' => ['align' => 'center', 'format' => 'int', 'width' => 5,
                'value' => fn ($row, $c) => (string) $c['iteration'], 'total' => null],
            'qty' => ['align' => 'center', 'format' => 'int', 'width' => 7,
                'value' => fn ($row, $c) => (string) ($row['quantity'] ?? ''), 'total' => null],
            'description' => ['align' => 'center', 'format' => 'text', 'width' => 34,
                'value' => fn ($row, $c) => (string) ($row['description'] ?? ''), 'total' => null],
            'karat' => ['align' => 'center', 'format' => 'text',
                'value' => fn ($row, $c) => ! empty($row['noweight'])
                    ? '-'
                    : (($row['karat'] ?? null) !== null ? $row['karat'].pt('K') : ''),
                'total' => null],
            'weight' => ['align' => 'center', 'format' => 'weight',
                'value' => fn ($row, $c) => ! empty($row['noweight'])
                    ? '-'
                    : number_format((float) ($row['gweight'] ?? 0), $c['wacc']).' '.pt('g'),
                'total' => fn ($inv, $c) => number_format((float) $c['totalgweight'], $c['wacc']).' '.pt('g')],
            'purity' => ['align' => 'center', 'format' => 'weight',
                'value' => fn ($row, $c) => ($v = $detail($row, 'purity')) === null ? '' : $weight($v, $c),
                'total' => null],
            'pweight' => ['align' => 'center', 'format' => 'weight',
                'value' => fn ($row, $c) => ($v = $detail($row, 'pweight')) === null ? '' : $weight($v, $c),
                'total' => fn ($inv, $c) => number_format((float) ($inv->totalpweight ?? 0), $c['wacc'])],
            'makingrate' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($row, $c) => ($v = $detail($row, 'unitmaking')) === null ? '' : $amount($v, $c),
                'total' => null],
            'makingamount' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($row, $c) => ($v = $detail($row, 'totalmaking')) === null ? '' : $amount($v, $c),
                'total' => fn ($inv, $c) => number_format((float) ($inv->subtotalmaking ?? 0), $c['aacc'])],
            'vat' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($row, $c) => ($v = $detail($row, 'vat')) === null ? '' : $amount($v, $c),
                'total' => fn ($inv, $c) => number_format((float) ($inv->vat ?? 0), $c['aacc'])],
            'linesubtotal' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($row, $c) => ($v = $detail($row, 'subtotal')) === null ? '' : $amount($v, $c),
                'total' => fn ($inv, $c) => number_format((float) ($inv->subtotal ?? 0), $c['aacc'])],
            'amount' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($row, $c) => number_format((float) ($row['total'] ?? 0), $c['aacc']),
                'total' => fn ($inv, $c) => number_format((float) ($inv->total ?? 0), $c['aacc'])],
        ];
    }

    /**
     * The wholesale sheet's ten columns plus three that were never printed, reproduced from
     * resources/views/print/invoice-wholesale.blade.php. These iterate the raw tbl_invoice_details
     * rows, so every field is available. Legacy formats Purity with the WEIGHT accuracy.
     */
    protected static function wholesaleColumns(): array
    {
        $amount = fn (mixed $v, array $c) => number_format((float) $v, $c['aacc']);
        $weight = fn (mixed $v, array $c) => number_format((float) $v, $c['wacc']);

        return [
            'sn' => ['align' => 'center', 'format' => 'int', 'width' => 5,
                'value' => fn ($r, $c) => (string) $c['iteration'], 'total' => null],
            'description' => ['align' => 'start', 'format' => 'text', 'width' => 20,
                'value' => fn ($r, $c) => (string) ($r->description ?? ''), 'total' => null],
            'quantity' => ['align' => 'center', 'format' => 'int', 'width' => 7,
                'value' => fn ($r, $c) => (string) ($r->quantity ?? ''), 'total' => null],
            'gweight' => ['align' => 'center', 'format' => 'weight',
                'value' => fn ($r, $c) => $weight($r->gweight ?? 0, $c),
                'total' => fn ($inv, $c) => $weight($inv->totalgweight ?? 0, $c)],
            'purity' => ['align' => 'center', 'format' => 'weight',
                'value' => fn ($r, $c) => $weight($r->purity ?? 0, $c), 'total' => null],
            'pweight' => ['align' => 'center', 'format' => 'weight',
                'value' => fn ($r, $c) => $weight($r->pweight ?? 0, $c),
                'total' => fn ($inv, $c) => $weight($inv->totalpweight ?? 0, $c)],
            'metalamount' => ['align' => 'center', 'format' => 'amount',
                // the stones are apart from the metal (App\Support\Stones)
                'value' => fn ($r, $c) => $amount((float) ($r->subtotal ?? 0) - (float) ($r->totalmaking ?? 0) - (float) ($r->stone_value ?? 0), $c),
                'total' => fn ($inv, $c) => $amount((float) ($inv->subtotal ?? 0) - (float) ($inv->subtotalmaking ?? 0) - (float) ($inv->totalstonevalue ?? 0), $c)],
            'makingrate' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($r, $c) => $amount($r->unitmaking ?? 0, $c), 'total' => null],
            'makingamount' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($r, $c) => $amount($r->totalmaking ?? 0, $c),
                'total' => fn ($inv, $c) => $amount($inv->subtotalmaking ?? 0, $c)],
            'makingvat' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($r, $c) => $amount($r->vat ?? 0, $c),
                'total' => fn ($inv, $c) => $amount($inv->vat ?? 0, $c)],
            'totalmaking' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($r, $c) => $amount((float) ($r->vat ?? 0) + (float) ($r->totalmaking ?? 0), $c),
                // the header totalmaking also carries the stones (App\Support\MakingVat)
                'total' => fn ($inv, $c) => $amount((float) ($inv->totalmaking ?? 0) - (float) ($inv->totalstonevalue ?? 0), $c)],
            'linesubtotal' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($r, $c) => $amount($r->subtotal ?? 0, $c),
                'total' => fn ($inv, $c) => $amount($inv->subtotal ?? 0, $c)],
            'linetotal' => ['align' => 'center', 'format' => 'amount',
                'value' => fn ($r, $c) => $amount($r->total ?? 0, $c),
                'total' => fn ($inv, $c) => $amount($inv->total ?? 0, $c)],
        ];
    }

    /**
     * The label/value rows under the item table.
     *
     * Not individually configurable: they are driven by the "summary" and "vat_lines" section
     * flags plus the locale gate, because they read tbl_invoice rather than the lines - hiding
     * the Making Amount COLUMN must not hide the Making Amount TOTAL.
     *
     * key => ['label', 'value' => closure, 'gate' => null|'vat', 'currency' => bool]
     */
    public static function summaryRegistry(string $doc): array
    {
        $amount = fn (mixed $v, array $c) => number_format((float) $v, $c['aacc']);

        if ($doc === 'wholesale') {
            return [
                'makingamount' => ['label' => 'Making Amount', 'gate' => null, 'currency' => true,
                    'value' => fn ($inv, $c) => $amount($inv->subtotalmaking ?? 0, $c)],
                'makingvat' => ['label' => 'Making Amount VAT (5%)', 'gate' => 'vat', 'currency' => true,
                    'value' => fn ($inv, $c) => $amount($inv->vat ?? 0, $c)],
                'totalmaking' => ['label' => 'Total Making Amount', 'gate' => null, 'currency' => true,
                    'value' => fn ($inv, $c) => $amount((float) ($inv->totalmaking ?? 0) - (float) ($inv->totalstonevalue ?? 0), $c)],
                'totalmetal' => ['label' => 'Total Metal Amount', 'gate' => null, 'currency' => true,
                    'value' => fn ($inv, $c) => $amount((float) ($inv->subtotal ?? 0) - (float) ($inv->subtotalmaking ?? 0) - (float) ($inv->totalstonevalue ?? 0), $c)],
                'totalparty' => ['label' => 'Total Party Amount', 'gate' => null, 'currency' => true,
                    'value' => fn ($inv, $c) => $amount($inv->totalmaking ?? 0, $c)],
                'totalinvoice' => ['label' => 'Total Invoice Amount', 'gate' => null, 'currency' => true,
                    'value' => fn ($inv, $c) => $amount($inv->total ?? 0, $c)],
            ];
        }

        return [
            'weight' => ['label' => 'Weight', 'gate' => null, 'currency' => false,
                'value' => fn ($inv, $c) => number_format((float) $c['totalgweight'], $c['wacc']).' '.pt('g')],
            'subtotal' => ['label' => 'Subtotal', 'gate' => 'vat', 'currency' => true,
                'value' => fn ($inv, $c) => $amount($inv->subtotal ?? 0, $c)],
            'vat' => ['label' => 'VAT', 'gate' => 'vat', 'currency' => true,
                'value' => fn ($inv, $c) => $amount($inv->vat ?? 0, $c)],
            'total' => ['label' => 'Total', 'gate' => null, 'currency' => true,
                'value' => fn ($inv, $c) => $amount($inv->total ?? 0, $c)],
        ];
    }

    // ---------------------------------------------------------------- defaults

    /** The option array that reproduces the built-in sheet of $doc. */
    public static function defaults(string $doc): array
    {
        $doc = self::isDocument($doc) ? $doc : 'retail';

        $numbers = [];
        foreach (self::NUMBERS as $key => [, , $perDoc]) {
            $numbers[$key] = $perDoc[$doc];
        }

        $colors = [];
        foreach (self::COLORS as $key => [, $perDoc]) {
            $colors[$key] = $perDoc[$doc];
        }

        $sections = [];
        foreach (self::SECTIONS[$doc] as $key => $meta) {
            $sections[$key] = true;
        }

        $partyFields = [];
        foreach (self::PARTY_FIELDS as $key => $label) {
            // Legacy prints no customer address on either sheet.
            $partyFields[$key] = $key !== 'party_address';
        }

        return [
            // false => the built-in sheet prints, byte for byte as before
            'enabled' => false,
            'paper' => 'A4',
            'font_family' => 'auto',
            'repeat_heading' => true,
            'stamp_align' => 'start',
            'colors' => $colors,
            'sections' => $sections,
            'party_fields' => $partyFields,
            'header_note' => '',
            'footer_text' => '',
            'terms' => '',
            'columns' => self::defaultColumns($doc),
        ] + $numbers;
    }

    /** The default column list: the legacy columns first and in legacy order, the rest off. */
    protected static function defaultColumns(string $doc): array
    {
        $registry = self::columnRegistry($doc);
        $columns = [];

        foreach (self::DEFAULT_COLUMNS[$doc] as $key) {
            $columns[] = ['key' => $key, 'label' => null, 'visible' => true,
                'align' => $registry[$key]['align']];
        }

        foreach ($registry as $key => $spec) {
            if (! in_array($key, self::DEFAULT_COLUMNS[$doc], true)) {
                $columns[] = ['key' => $key, 'label' => null, 'visible' => false,
                    'align' => $spec['align']];
            }
        }

        return $columns;
    }

    // ---------------------------------------------------------------- reading

    /** The stored template of $doc merged over defaults(), normalised, memoised per request. */
    public static function config(string $doc): array
    {
        $doc = self::isDocument($doc) ? $doc : 'retail';

        if (! array_key_exists($doc, self::$cache)) {
            self::$cache[$doc] = self::normalize($doc, cfg(self::COLUMN_OF[$doc]));
        }

        return self::$cache[$doc];
    }

    /** Has the user switched their own template on for $doc? The print controllers branch on this. */
    public static function enabled(string $doc): bool
    {
        return self::isDocument($doc) && self::config($doc)['enabled'] === true;
    }

    /** The three extra view variables the generic sheet needs. */
    public static function viewData(string $doc, bool $preview = false): array
    {
        return ['doc' => $doc, 'tpl' => self::config($doc), 'preview' => $preview];
    }

    // ---------------------------------------------------------------- normalising

    /**
     * Any stored or posted value -> a complete, safe option array.
     *
     * Accepts a JSON string, null, the classic POST shape or the Filament repeater shape, so the
     * read path, both save paths and the live preview all share one implementation. Pure and
     * DB-free, hence unit-testable (tests/Unit/InvoiceTemplateTest.php).
     *
     * Anything unexpected degrades to defaults() - i.e. to "print the built-in sheet" - because a
     * print path must never fail on bad configuration.
     */
    public static function normalize(string $doc, mixed $raw): array
    {
        $doc = self::isDocument($doc) ? $doc : 'retail';
        $defaults = self::defaults($doc);

        if (is_string($raw)) {
            try {
                $raw = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return $defaults;
            }
        }

        if (! is_array($raw)) {
            return $defaults;
        }

        $out = $defaults;

        $out['paper'] = array_key_exists((string) ($raw['paper'] ?? ''), self::PAPERS)
            ? (string) $raw['paper'] : $defaults['paper'];

        $out['font_family'] = array_key_exists((string) ($raw['font_family'] ?? ''), self::FONTS)
            ? (string) $raw['font_family'] : $defaults['font_family'];

        $out['stamp_align'] = array_key_exists((string) ($raw['stamp_align'] ?? ''), self::ALIGNMENTS)
            ? (string) $raw['stamp_align'] : $defaults['stamp_align'];

        $out['repeat_heading'] = (bool) ($raw['repeat_heading'] ?? $defaults['repeat_heading']);

        foreach (self::NUMBERS as $key => [$min, $max, $perDoc]) {
            $value = array_key_exists($key, $raw) ? (int) $raw[$key] : $perDoc[$doc];
            $out[$key] = max($min, min($max, $value));
        }

        foreach (self::COLORS as $key => [, $perDoc]) {
            $value = (string) ($raw['colors'][$key] ?? '');
            $out['colors'][$key] = preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1
                ? strtoupper($value) : $perDoc[$doc];
        }

        foreach (self::SECTIONS[$doc] as $key => $meta) {
            $out['sections'][$key] = array_key_exists($key, (array) ($raw['sections'] ?? []))
                ? (bool) $raw['sections'][$key] : $defaults['sections'][$key];
        }

        foreach (self::PARTY_FIELDS as $key => $label) {
            $out['party_fields'][$key] = array_key_exists($key, (array) ($raw['party_fields'] ?? []))
                ? (bool) $raw['party_fields'][$key] : $defaults['party_fields'][$key];
        }

        foreach (self::TEXT_LIMITS as $key => $limit) {
            $out[$key] = self::cleanText($raw[$key] ?? '', $limit);
        }

        $out['columns'] = self::normalizeColumns($doc, $raw['columns'] ?? null);

        // "Enabled" only ever means "renderable": a template with no visible column would print an
        // empty table, so enabled() stays false until at least one column is on.
        $visible = array_filter($out['columns'], fn (array $c) => $c['visible']);
        $out['enabled'] = (bool) ($raw['enabled'] ?? false) && $visible !== [];

        return $out;
    }

    /**
     * The column list, from either UI's shape.
     *
     * Classic posts   ['qty' => ['key'=>'qty','order'=>'2','label'=>...,'visible'=>'1',...], ...]
     * Filament posts  ['<uuid>' => ['key'=>'qty','label'=>...,'visible'=>true,...], ...] (ordered)
     * and a stored template is already a list. An explicit [order] wins over array order, so the
     * server never depends on POST ordering and both screens produce identical JSON.
     */
    protected static function normalizeColumns(string $doc, mixed $raw): array
    {
        $registry = self::columnRegistry($doc);

        if (! is_array($raw) || $raw === []) {
            return self::defaultColumns($doc);
        }

        $rows = [];
        $position = 0;

        foreach ($raw as $outerKey => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            // The key may travel in the entry (both UIs send it) or only as the outer array key.
            $key = (string) ($entry['key'] ?? $outerKey);

            if (! array_key_exists($key, $registry) || array_key_exists($key, $rows)) {
                continue;   // unknown column, or a duplicate - first occurrence wins
            }

            $label = self::cleanText($entry['label'] ?? '', 40);

            $rows[$key] = [
                'order' => array_key_exists('order', $entry) ? (int) $entry['order'] : $position,
                'column' => [
                    'key' => $key,
                    // null when blank or unchanged, so the stored blob stays small and a future
                    // wording change to a built-in heading still reaches existing templates.
                    'label' => ($label === '' || $label === self::COLUMNS[$doc][$key]) ? null : $label,
                    'visible' => (bool) ($entry['visible'] ?? false),
                    'align' => array_key_exists((string) ($entry['align'] ?? ''), self::ALIGNMENTS)
                        ? (string) $entry['align'] : $registry[$key]['align'],
                ],
            ];

            $position++;
        }

        if ($rows === []) {
            return self::defaultColumns($doc);
        }

        // Stable sort on the posted order.
        $ordered = array_values($rows);
        usort($ordered, function (array $a, array $b) {
            return $a['order'] <=> $b['order'];
        });

        $columns = array_map(fn (array $r) => $r['column'], $ordered);

        // A column added by a later release is appended switched OFF, so it never appears on a
        // customer's invoice without the user asking for it.
        $seen = array_column($columns, 'key');
        foreach ($registry as $key => $spec) {
            if (! in_array($key, $seen, true)) {
                $columns[] = ['key' => $key, 'label' => null, 'visible' => false,
                    'align' => $spec['align']];
            }
        }

        // Never leave the user with a sheet that has no columns at all.
        if (array_filter($columns, fn (array $c) => $c['visible']) === []) {
            return self::defaultColumns($doc);
        }

        return $columns;
    }

    /** Trim, drop control characters except newlines, normalise newlines, cap the length. */
    protected static function cleanText(mixed $value, int $limit): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $text = str_replace(["\r\n", "\r"], "\n", (string) $value);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';

        return mb_substr(trim($text), 0, $limit);
    }

    // ---------------------------------------------------------------- writing

    /** Normalise and store one document's template. The only writer; both UIs go through it. */
    public static function save(string $doc, mixed $raw): void
    {
        if (! self::isDocument($doc)) {
            return;
        }

        $options = self::normalize($doc, $raw);

        DB::table('tbl_config')->where('id', 1)->update([
            self::COLUMN_OF[$doc] => json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        app(SiteConfig::class)->refresh();   // cfg() caches the row for the request
        self::flush();                       // and so does this class
    }

    /** Back to the built-in sheet: forget the stored template of $doc. */
    public static function reset(string $doc): void
    {
        if (! self::isDocument($doc)) {
            return;
        }

        DB::table('tbl_config')->where('id', 1)->update([self::COLUMN_OF[$doc] => null]);

        app(SiteConfig::class)->refresh();
        self::flush();
    }

    // ---------------------------------------------------------------- preview

    /** The synthetic invoice the designer previews on. No query, so it works on an empty database. */
    public static function sample(string $doc): array
    {
        return InvoiceTemplateSample::for($doc);
    }

    /**
     * The sheet of $doc rendered from $raw (a saved template, or the unsaved state of a designer)
     * over the sample invoice.
     *
     * Reads nothing and writes nothing: no recordInvoiceAudit(), no tbl_invoice query, and the
     * memo box renders read-only without its .memoinvoice class, so the preview cannot POST to
     * /ajax/ajaxupdateinvoicememo and log an edit against invoice 0.
     *
     * $chrome = false for the designer's iframe (no print toolbar), true to open it in a tab.
     * "enabled" is forced on, so a template that is still switched off can be previewed.
     */
    public static function renderPreview(string $doc, mixed $raw, bool $chrome = false): View
    {
        $doc = self::isDocument($doc) ? $doc : 'retail';

        $tpl = self::normalize($doc, $raw);
        $tpl['enabled'] = true;

        return view('print.template.sheet', self::sample($doc) + [
            'doc' => $doc,
            'tpl' => $tpl,
            'preview' => true,
            'chrome' => $chrome,
        ]);
    }

    // ---------------------------------------------------------------- rendering helpers

    /**
     * A printed heading: the user's text when they typed one, else the built-in English default -
     * both through pt(), so the defaults keep their lang/fa/print.php translation and a custom
     * heading prints as typed until someone adds it to the dictionary (pt() returns its argument
     * when there is no entry).
     */
    public static function label(?string $custom, string $default): string
    {
        $custom = trim((string) $custom);

        return pt($custom !== '' ? $custom : $default);
    }

    /** The printed heading of one column of the active list. */
    public static function columnLabel(string $doc, array $column): string
    {
        return self::label($column['label'] ?? null, self::COLUMNS[$doc][$column['key']] ?? '');
    }

    /**
     * A free-text block as it is printed: escaped, with newlines kept. Together with styles() this
     * is the only place the generic sheet uses {!! !!}.
     */
    public static function freeText(?string $text): HtmlString
    {
        return new HtmlString(nl2br(e((string) $text), false));
    }

    /** The visible columns of $tpl, in order, each with its resolved heading and registry spec. */
    public static function activeColumns(string $doc, array $tpl, ?object $invoice = null): array
    {
        $registry = self::columnRegistry($doc);
        $active = [];

        foreach ($tpl['columns'] ?? [] as $column) {
            $key = $column['key'] ?? null;

            if (! $key || empty($column['visible']) || ! array_key_exists($key, $registry)) {
                continue;
            }

            $active[] = $column + [
                'heading' => self::columnLabel($doc, $column),
                'spec' => $registry[$key],
            ];
        }

        return $invoice !== null && self::hasStones($invoice) ? self::withStoneColumns($doc, $active) : $active;
    }

    /** Whether the invoice carries stones (App\Support\Stones): its sheets then print the stone columns. */
    public static function hasStones(object $invoice): bool
    {
        return (float) ($invoice->totalstoneweight ?? 0) > 0 || (float) ($invoice->totalstonevalue ?? 0) > 0;
    }

    /**
     * An invoice with stones prints Stone Wt and Stone Value right after the gross weight (at the end when the
     * template hides the weight). Part of the sheet's structure, not a template option: a template only decides
     * what an invoice WITHOUT stones shows, and a sheet never hides the stones an invoice charged.
     *
     * @param  list<array<string, mixed>>  $active
     * @return list<array<string, mixed>>
     */
    protected static function withStoneColumns(string $doc, array $active): array
    {
        $amount = fn (mixed $v, array $c) => number_format((float) $v, $c['aacc']);
        $weight = fn (mixed $v, array $c) => number_format((float) $v, $c['wacc']);
        // retail lines are the print's row arrays with the raw tbl_invoice_details row under 'details'
        $field = fn ($line, string $name) => is_array($line) ? ($line['details']->{$name} ?? null) : ($line->{$name} ?? null);

        $stones = [
            ['key' => 'stoneweight', 'visible' => true, 'align' => 'center', 'heading' => pt('Stone Wt'),
                'spec' => ['align' => 'center', 'format' => 'weight',
                    'value' => fn ($line, $c) => ($v = $field($line, 'stone_weight')) === null ? '' : $weight($v, $c),
                    'total' => fn ($inv, $c) => $weight($inv->totalstoneweight ?? 0, $c)]],
            ['key' => 'stonevalue', 'visible' => true, 'align' => 'center', 'heading' => pt('Stone Value'),
                'spec' => ['align' => 'center', 'format' => 'amount',
                    'value' => fn ($line, $c) => ($v = $field($line, 'stone_value')) === null ? '' : $amount($v, $c),
                    'total' => fn ($inv, $c) => $amount($inv->totalstonevalue ?? 0, $c)]],
        ];

        $after = $doc === 'wholesale' ? 'gweight' : 'weight';
        $position = count($active);
        foreach ($active as $i => $column) {
            if (($column['key'] ?? null) === $after) {
                $position = $i + 1;
                break;
            }
        }
        array_splice($active, $position, 0, $stones);

        return $active;
    }

    /**
     * The label/value totals rows that print, honouring the section flags and the locale.
     *
     * "vat_lines" off hides the VAT rows; on still defers to PrintLocale::showVat(), so outside the
     * UAE a document without VAT keeps printing lines that add up.
     */
    public static function activeSummary(string $doc, array $tpl, mixed $vatAmount, ?object $invoice = null): array
    {
        if (empty($tpl['sections']['summary'])) {
            return [];
        }

        $showVat = ! empty($tpl['sections']['vat_lines']) && PrintLocale::showVat($vatAmount);
        $rows = [];

        foreach (self::summaryRegistry($doc) as $key => $spec) {
            if ($spec['gate'] === 'vat' && ! $showVat) {
                continue;
            }

            // an invoice with stones adds its untaxed stone value just before the closing total (App\Support\Stones)
            if ($invoice !== null && self::hasStones($invoice) && in_array($key, ['total', 'totalparty'], true)) {
                $rows['stonevalue'] = ['label' => 'Stone Value', 'gate' => null, 'currency' => true,
                    'value' => fn ($inv, $c) => number_format((float) ($inv->totalstonevalue ?? 0), $c['aacc'])];
            }

            $rows[$key] = $spec;
        }

        return $rows;
    }

    /**
     * The <style> block of the generic sheet: CSS custom properties only.
     *
     * Every value here is a clamped number, a whitelisted enum or a #rrggbb colour that
     * normalize() has already validated, and each is re-checked below, so no user string can
     * reach the stylesheet. Margins become .page padding, never @page margin - the sheets set
     * "@page { margin: 0 }" precisely to keep the browser's own header and footer off the paper.
     */
    public static function styles(string $doc, array $tpl): string
    {
        $paper = array_key_exists($tpl['paper'] ?? '', self::PAPER_MM) ? $tpl['paper'] : 'A4';
        [$width, $height] = self::PAPER_MM[$paper];

        $num = function (string $key) use ($tpl, $doc): int {
            [$min, $max, $perDoc] = self::NUMBERS[$key];

            return max($min, min($max, (int) ($tpl[$key] ?? $perDoc[$doc])));
        };

        $color = function (string $key) use ($tpl, $doc): string {
            $value = (string) ($tpl['colors'][$key] ?? '');

            return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1
                ? $value : self::COLORS[$key][1][$doc];
        };

        // "auto" and Persian both fall back to the legacy stack; PrintLocale::styles() overrides
        // the family with Vazirmatn (!important) for right-to-left pages in any case.
        $family = (string) ($tpl['font_family'] ?? 'auto');
        $family = ($family === 'auto' || ! array_key_exists($family, self::FONTS))
            ? 'Tahoma, Arial, Helvetica, sans-serif'
            : "'".$family."', Tahoma, Arial, Helvetica, sans-serif";

        $align = array_key_exists($tpl['stamp_align'] ?? '', self::ALIGNMENTS) ? $tpl['stamp_align'] : 'start';
        $stampAlign = ['start' => 'flex-start', 'center' => 'center', 'end' => 'flex-end'][$align];

        $css = ':root{'
            .'--tpl-page-w:'.$width.'mm;'
            .'--tpl-page-h:'.$height.'mm;'
            .'--tpl-pad-top:'.$num('margin_top').'mm;'
            .'--tpl-pad-bottom:'.$num('margin_bottom').'mm;'
            .'--tpl-pad-start:'.$num('margin_start').'mm;'
            .'--tpl-pad-end:'.$num('margin_end').'mm;'
            .'--tpl-font:'.$family.';'
            .'--tpl-size:'.$num('font_size').'pt;'
            .'--tpl-row-h:'.$num('row_height_px').'px;'
            .'--tpl-border-w:'.$num('border_px').'px;'
            .'--tpl-stamp-w:'.$num('stamp_width_mm').'mm;'
            .'--tpl-stamp-offset:'.$num('stamp_offset_mm').'mm;'
            .'--tpl-stamp-align:'.$stampAlign.';'
            .'--tpl-text:'.$color('text').';'
            .'--tpl-border:'.$color('border').';'
            .'--tpl-accent:'.$color('accent').';'
            .'--tpl-head-bg:'.$color('heading_bg').';'
            .'--tpl-head-text:'.$color('heading_text').';'
            .'--tpl-label-bg:'.$color('label_bg').';'
            .'}'
            .'@page{size:'.$paper.' portrait;margin:0;}';

        return '<style>'.$css.'</style>';
    }
}
