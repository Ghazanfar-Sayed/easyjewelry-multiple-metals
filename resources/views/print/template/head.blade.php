{{-- Stylesheet of the user-designed invoice sheets (Settings > Invoice Templates).

     Two parts: the CSS custom properties built from the stored template
     (App\Support\InvoiceTemplate::styles(), which emits only clamped numbers, whitelisted enums
     and #rrggbb colours that it re-validates), and the static rules below, which never interpolate
     anything - they only read var(--tpl-*). That split is what keeps a template from reaching CSS
     as markup.

     Everything is logical (padding-inline-start, text-align: start/end, border-inline-start), so
     the same markup mirrors itself when Settings > General prints Persian. --}}
{!! \App\Support\InvoiceTemplate::styles($doc, $tpl) !!}
<style>
    html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

    body {
        margin: 0;
        padding: 0;
        background-color: #DBD8D6;
        color: var(--tpl-text);
        font-family: var(--tpl-font);
        font-size: var(--tpl-size);
    }

    * { box-sizing: border-box; }

    .tpl-page {
        width: var(--tpl-page-w);
        min-height: var(--tpl-page-h);
        padding: var(--tpl-pad-top) var(--tpl-pad-end) var(--tpl-pad-bottom) var(--tpl-pad-start);
        margin: 10mm auto;
        border: 1px #D3D3D3 solid;
        border-radius: 5px;
        background: white;
        box-shadow: 0 0 5px rgba(0, 0, 0, .1);
        position: relative;
    }

    /* The gold divider. Flat, not the built-in sheets' linear-gradient(to left, ...): a gradient
       has a physical direction and would run the wrong way on a right-to-left page. */
    .tpl-rule {
        height: 5px;
        border: 2px solid var(--tpl-text);
        border-radius: 10px;
        background: var(--tpl-accent);
        margin: 6px 0;
    }

    /* Float layout, as the built-in sheets use - not flex, which prints inconsistently. */
    .tpl-row::after { content: ""; display: table; clear: both; }
    .tpl-col { float: inline-start; }

    .tpl-title { text-align: center; font-size: 1.4em; font-weight: bold; line-height: 1.3; }

    .tpl-billto {
        width: 43%;
        border: 2px solid var(--tpl-border);
        border-radius: 2%;
        padding: 1%;
        line-height: 1.5;
    }

    .tpl-meta { margin-inline-start: 8%; line-height: 2.2; }

    table.tpl-table {
        width: 100%;
        border-collapse: collapse;
        margin: 0;
    }

    /* Fixed layout so a wide template (the wholesale sheet has ten columns) can never push the
       table past the edge of the paper: the declared widths are honoured and everything else
       shares what is left. */
    table.tpl-items { table-layout: fixed; }

    .tpl-table td, .tpl-table th {
        border: var(--tpl-border-w) solid var(--tpl-border);
        padding: 2px 4px;
        vertical-align: middle;
        /* Wrap between words, and inside a word only when one word alone is too long - so a long
           description wraps without turning "Sample" into "Sam ple". */
        overflow-wrap: break-word;
        word-break: normal;
    }

    .tpl-items tbody td { height: var(--tpl-row-h); }

    .tpl-items thead td {
        background-color: var(--tpl-head-bg);
        color: var(--tpl-head-text);
        font-weight: bold;
        text-align: center;
        /* A heading wraps between its words but never inside one, so "Making Amount VAT (5%)"
           stacks onto three lines instead of printing as "Amoun t". */
        overflow-wrap: normal;
        word-break: normal;
        hyphens: none;
    }

    .tpl-total-row td { background-color: var(--tpl-head-bg); color: var(--tpl-head-text); font-weight: bold; }

    .tpl-label { background-color: var(--tpl-label-bg); font-weight: bold; text-align: center; }

    /* The totals stack sits under the end of the item table, as an invoice reads. */
    .tpl-summary, .tpl-words { width: 55%; margin-inline-start: 45%; }
    .tpl-words { width: 100%; margin-inline-start: 0; }

    .tpl-start { text-align: start; }
    .tpl-center { text-align: center; }
    .tpl-end { text-align: end; }

    /* Free text (header note, footer, terms) - Latin text inside a Persian page keeps its own
       order, which PrintLocale::styles() only grants to span/td/th/li/.row. */
    .tpl-freetext { unicode-bidi: plaintext; white-space: normal; line-height: 1.5; }

    .tpl-note { margin: 6px 0; }
    .tpl-terms { margin-top: 8px; font-size: .85em; }

    .tpl-signatures { margin-top: 18px; line-height: 1.6; }
    .tpl-sign { width: 49%; text-align: center; }

    .tpl-footer { text-align: center; line-height: 1.6; margin-top: 10px; }

    /* The stamp slot. The built-in sheets lift their stamps with hard-coded negative offsets tuned
       to a fixed table height; those cannot survive a configurable font size, row height or column
       count, so the generic sheet gives the stamp its own flow slot plus a user offset. */
    /* Zero height on purpose, like the built-in sheets' .stamp-area: the stamps overlap the sheet
       instead of taking a row of their own, so switching one on never reflows the document onto a
       second page - and switching both off leaves no gap behind. */
    .tpl-stamp-area {
        display: flex;
        justify-content: var(--tpl-stamp-align);
        align-items: flex-start;
        position: relative;
        top: var(--tpl-stamp-offset);
        height: 0;
        overflow: visible;
    }
    .tpl-stamp { visibility: hidden; }
    .tpl-stamp.on { visibility: visible; }
    .tpl-stamp img { width: var(--tpl-stamp-w); }

    .tpl-message { margin-top: 10px; line-height: 1.5; }
    .tpl-memo { margin-top: 8px; }
    .tpl-memo input { width: 98%; border: 0; font: inherit; color: inherit; background: transparent; }

    .tpl-preview-banner {
        margin: 0;
        padding: 8px 12px;
        background: #FEF3C7;
        color: #92400E;
        font-family: Arial, Helvetica, sans-serif;
        font-size: 13px;
        text-align: center;
    }

    /* Page breaks. The built-in sheets can hard-code their geometry; this one cannot, because the
       font size, the row height and the number of rows are all the user's choice. */
    .tpl-kyc-page { break-before: page; page-break-before: always; }
    .tpl-items tr { break-inside: avoid; }
    .tpl-summary, .tpl-words, .tpl-signatures { break-inside: avoid; }
    @if (! empty($tpl['repeat_heading']))
        .tpl-items thead { display: table-header-group; }
    @endif

    @media print {
        body { background: white; }
        .tpl-page {
            width: var(--tpl-page-w);
            min-height: var(--tpl-page-h);
            margin: 0;
            border: 0;
            border-radius: 0;
            box-shadow: none;
        }
        .no-print, .no-print * { display: none !important; }
    }
</style>
