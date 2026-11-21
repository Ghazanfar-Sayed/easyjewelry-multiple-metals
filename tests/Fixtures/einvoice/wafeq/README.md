# Wafeq API response fixtures

HTTP fakes for `App\Services\EInvoice\Provider\WafeqProvider` (tests/Feature/EInvoiceInboundTest.php). We have no sandbox
key yet, so these are shaped from the documentation (API version 0.1.0, reference pages dated 2026-10-04), not
recorded from the API. Re-check them against the sandbox once a `pk_test_…` key exists.

| File | Shape | Documentation |
|---|---|---|
| `list-invoices-page1.json`, `list-invoices-page2.json`, `list-credit-notes.json`, `list-empty.json` | `InvoiceListResponse` {document_view, items: `InvoiceSummary`[], total, limit, offset} of `GET /invoices` (and `/credit-notes`, `/self-billing/invoices`, `/self-billing/credit-notes`) with `direction=inbound` | https://wafeq-e-invoicing-asp.readme.io/reference/list_invoices_endpoint_api_v1_invoices_get, https://wafeq-e-invoicing-asp.readme.io/reference/list_credit_notes_endpoint_api_v1_credit_notes_get |
| `invoice-detail.json`, `credit-note-detail.json` | `InvoiceDetail` of `GET /invoices/{invoice_id}` (every document type). The spec leaves `line_items` items free-form; the line fields used here (description, name, quantity, unit_code, unit_price, tax_category, tax_percent, line_extension_amount) mirror the documented `LineItem` request and are an assumption | https://wafeq-e-invoicing-asp.readme.io/reference/get_invoice_endpoint_api_v1_invoices__invoice_id__get |
| (no file) | `GET /invoices/{invoice_id}/xml`: usually `302` with `Location` = a download link valid 15 minutes, or `200 application/xml` for a queued document; may be wrapped in a Peppol `StandardBusinessDocument` | https://wafeq-e-invoicing-asp.readme.io/reference/download_invoice_xml_api_v1_invoices__invoice_id__xml_get |
| `profile.json` | `RegisteredProfile` of `GET /settings/profile` (participant_id, tin, environment, profile {legal_name, trade_name, vat_number, legal_registration, address}) | https://wafeq-e-invoicing-asp.readme.io/reference/get_registered_profile_api_v1_settings_profile_get |
| `error-401.json`, `error-403-grant.json`, `error-402-no-credit.json`, `error-429.json`, `error-422.json` | the error formats: `detail` text / `detail` object {code, message, …} / 422 `detail` list of {loc, msg, type} / 429 {"error": "Rate limit exceeded: …"} (no Retry-After). The exact 402 body is not published: `detail.document_id`, `requiredDocuments`, `availableDocuments` are named in the guide, the layout is assumed | https://wafeq-e-invoicing-asp.readme.io/docs/errors, https://wafeq-e-invoicing-asp.readme.io/docs/rate-limits, https://wafeq-e-invoicing-asp.readme.io/docs/authentication |

Headers every taxpayer call sends: `Authorization: Api-Key pk_…`, `x-ae-taxpayer-id: txpay_…`, optional
`x-ae-grant-id: tgr_…` (https://wafeq-e-invoicing-asp.readme.io/docs/authentication). Base URL
`https://api.wafeq.com/ae/v1` for Sandbox and Live; the key prefix picks the mode
(https://wafeq-e-invoicing-asp.readme.io/docs/sandbox).

The UBL files the XML downloads return are in `../ubl/` (PINT-AE, https://docs.peppol.eu/poac/ae/pint-ae/).
