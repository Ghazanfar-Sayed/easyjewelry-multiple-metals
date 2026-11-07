# Test seed data

Set `SEED_ADMIN_PASSWORD` in `.env` (and optionally `SEED_ADMIN_NAME` and
`SEED_ADMIN_EMAIL`), then run `php artisan db:seed` after migrations.
If configuration is cached, run `php artisan config:clear` first.

- Three branches: Main Branch, Branch 2, Branch 3.
- Super Admin: role 1, branch 0 (all branches). Existing password is preserved.
- 85 item definitions captured from the development database on 2026-10-05 in
  `data/items.json`. Item codes, descriptions, purities, barcode/tax flags and
  assigned categories are preserved. Categories are resolved by name, not source IDs.
- 24 fictional parties: the following eight profiles for each seeded branch.
  Names start with `TEST` and end with `B1`, `B2` or `B3`; emails use example.com,
  phone numbers use the reserved fictional 202-555-01xx range, and IDs/TRNs are dummy values.

| Profile | App type |
| --- | --- |
| Retail Customer | Retail |
| Retail Debit Customer | Retail |
| Retail Credit Customer | Retail |
| Wholesale Customer | Business |
| Gold Supplier | Business |
| Online Customer | Online |
| Equity Partner | Partners & Equities |
| Tourist Customer | Retail |

A fresh database has **no party balances**: every party's currency and metal opening
is 0 (opening date 2026-01-01). To test with an opening balance, enter it through
Party Openings like a real user, so it gets its shareholder "From" side. AED is created
if missing. Existing currencies, items, branches and parties retain their values on
reruns. Existing unrelated records are not removed. These are master-data fixtures
for exercising workflows; stock, barcodes and transaction documents must be created
through those workflows.

To seed only the catalog: `php artisan db:seed --class=ItemSeeder`.
To seed only test parties after the branches exist:
`php artisan db:seed --class=TestPartySeeder`.
