# Voiding a document

An invoice, sales return, bill or purchase return is never deleted silently. When you delete one (the bin icon in the list, both screens) you must give a **reason**. The software then:

- reverses its effects as before (stock, payments, fixings);
- keeps its number, date, party, amounts, the reason, who did it and when in the **Voided Documents** register;
- keeps the whole document as it was in its audit log.

So a number is never used again, and every gap in the number sequence is explained.

**Voided Documents**: Classic *VAT → Voided Documents*, Panel *VAT Reports → Voided Documents*. Filter by the date it was voided and by branch.

A document in a **filed VAT period** cannot be voided at all, and one before the **closing date** only with the closing-date password (see *Closing the books*).
