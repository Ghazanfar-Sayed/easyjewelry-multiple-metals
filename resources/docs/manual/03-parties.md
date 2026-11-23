# Parties

Customers and suppliers are *parties*. Their tax details decide which tax code a document line gets and what prints on a tax invoice.

## Tax details of a party

Open the party (Classic *Parties*, add or edit; Panel *Parties*), section **Tax**:

| Field | When to fill it |
| --- | --- |
| Country | Always. A party outside the UAE makes a sale an export (ZR) or a GCC supply (IG), and a purchase an import. |
| Emirate | For UAE parties. |
| VAT registered | Tick when the party has a UAE TRN. |
| TRN | Required when VAT registered: exactly 15 digits. It prints on your tax invoice to them. |
| Reverse-charge declaration (date, expiry, reference) | For a registered dealer buying gold under the reverse charge (Cabinet Decision 127 of 2024). Sales to them while it is valid are coded RC. |
| Self-billing agreement (reference, from, to) | When you issue the supplier's tax invoice yourself (self-billing), agreed with the FTA. |

The party list has a filter **Tax details incomplete**: use it to find registered parties without a TRN, or parties without a country.

## Good to know

- A VAT-registered party without a valid TRN is refused when you save.
- Changing a party's TRN or country does not change documents already saved: each line keeps the tax code it was given (see *Tax codes*).
