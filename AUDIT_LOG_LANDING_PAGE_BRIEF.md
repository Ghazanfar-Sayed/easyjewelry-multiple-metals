# Build brief: Easy Jewelry "Audit Log" feature landing page

**Audience of this file:** an AI frontend agent (or a frontend developer) who will design and build
the page. Everything you need is here: product facts, the story, every section with final copy,
sample data for the UI mockups, visual direction, and acceptance criteria.

**Rules for you, the agent:**

1. **Product facts in §2 are the source of truth.** Never claim a capability that is not listed there.
   §2.4 lists claims that are false and must never appear on the page.
2. **Use the copy in §5 as written.** You may shorten a line so it fits a layout. Do not add new
   claims, statistics, customer names, logos or testimonials.
3. **Build the product mockups in HTML/CSS** with the sample data in §6. Do not use screenshots,
   stock photos of jewelry, or AI-generated images of the product.
4. Anything in `{{DOUBLE_BRACES}}` is a placeholder the site owner fills in. Leave it visible and
   easy to find. Do not invent a value for it.

---

## 1. Goal of the page

|  |  |
| --- | --- |
| **Product** | Easy Jewelry: accounting, inventory, billing and metal-account software for gold and jewelry businesses (retail, wholesale, multi-branch). |
| **Feature** | **Audit Log**: an automatic record of who added, edited, deleted or printed invoices, bills, returns, fixings, metal and cash vouchers, items and opening balances, with the exact old and new values. |
| **Primary goal** | Visitor books a demo (`{{DEMO_URL}}`). |
| **Secondary goal** | Visitor contacts sales (`{{CONTACT_URL}}`, e.g. WhatsApp or email). |
| **Primary visitor** | Owner or managing partner of a jewelry shop or gold trading business. Often runs 2 or more branches, cannot be at every counter, and has found a missing invoice or a strange rate at least once. |
| **Secondary visitors** | Branch managers, the in-house accountant, the external auditor or tax consultant the owner forwards the link to. |
| **The one feeling to leave** | "Nothing in my books can change quietly any more, and I can check it in two minutes a day." |

### Why this feature matters in jewelry specifically

In most retail, a wrong number on an invoice costs a few units of currency. In jewelry it is
weighed in grams of gold and multiplied by a gold rate. Half a gram, a rate typed a few points
lower, or a making charge cut to zero is real money, every time. The documents are also edited
far more than in normal retail: rates are fixed after the sale, weights are corrected, old gold
is exchanged, metal accounts with suppliers and customers run for months. Every one of those
edits is a chance for an honest mistake or a dishonest one, and without a log you cannot tell
which.

---

## 2. Product facts (source of truth)

### 2.1 What is recorded

Every time someone **adds**, **edits**, **deletes** or **prints** a covered record, Easy Jewelry
saves one event with:

- **Who**: the user who did it.
- **When**: date and time.
- **Where**: the branch.
- **Which record**: type, number, reference, document date, customer / supplier / party, total
  (amount, or weight for metal documents), currency.
- **What changed**: a list of every changed field as *field · before · after*, plus a one-line
  plain-language summary, e.g.
  `Gold gram rate: 492.4000 -> 486.1500; Bangle 22K [BG30118] - Gross weight: 24.350 -> 23.850`.
- **Full snapshots**: the complete record as it was *before* the action and as it was *after*,
  including every item line and every payment.

Details that matter:

- **Deleted records keep a full snapshot**: header, all item lines, all payments, as they were at
  the moment of deletion.
- **Saving without changing anything records nothing.** The log only has real changes in it.
- **Numbers are compared at the company's own decimal settings** (amounts, weights and rates each
  have their own precision), so rounding noise never shows up as a change.
- **Item lines are compared line by line**: a line can show as *added*, *removed* or *changed*,
  and a changed line shows exactly which columns changed (quantity, purity, gross weight, pure
  weight, unit making, making, subtotal, VAT, total). Lines show their barcode when they have one.
- **Payments are compared too**: payment and VAT-payment rows by method (Cash, Credit/Debit Card,
  Zelle, Cheque, Bank Wire) and account, shown as *added*, *removed* or *changed amount*.
- Staff do nothing extra. There is no "log this" button, no approval step, no extra click.

### 2.2 What is covered (15 record types)

| Record type (as named in the product) | Added | Edited | Deleted | Printed |
| --- | :-: | :-: | :-: | :-: |
| Sales invoices | ✓ | ✓ | ✓ | ✓ |
| Sales return credit notes | ✓ | ✓ | ✓ | ✓ |
| Purchase bills (metal purchases) | ✓ | ✓ | ✓ | ✓ |
| Purchase return debit notes | ✓ | ✓ | ✓ | ✓ |
| Metal payment / receipt vouchers | ✓ | ✓ | ✓ | ✓ |
| Currency payment / receipt vouchers | ✓ | ✓ | ✓ | ✓ |
| Metal exchanges (old gold in / new gold out) | ✓ | ✓ | ✓ | |
| Metal fixings (rate fixing) | ✓ | ✓ | ✓ | |
| Bank transfers | ✓ | ✓ | ✓ | |
| Cheques & expenses | ✓ | ✓ | ✓ | |
| Journals | ✓ | ✓ | ✓ | |
| Metal openings (opening stock) | ✓ | ✓ | ✓ | |
| Items (karat, purity, category, barcode and tax settings) | ✓ | ✓ | ✓ | |
| Party opening balances | | ✓ | | |
| Account opening balances | | ✓ | | |

Examples of fields tracked, by record type (use these in copy and mockups, they are real):

- **Invoices and bills**: date, reference, customer / supplier, type (Fix / Unfix), hedge, tax,
  term, currency, exchange rate, gold oz rate, gold gram rate, metal exchange rate, quantity,
  gross weight, pure weight, making, subtotal, VAT, round off, total, credit, salesman /
  purchaser, memo, every item line, every payment.
- **Fixings**: date, reference, party, type, currency, exchange rate, gold oz rate, gold gram
  rate, metal exchange rate, pure weight, amount, linked document, memo.
- **Metal exchanges**: party, out / in quantity, out / in gross weight, out / in pure weight,
  out / in making, pure in/out difference, entered by, memo.
- **Items**: item code, karat, description, category, standard purity, actual purity,
  barcodeable, taxable.
- **Cheques & expenses**: party, expense account, tax, currency, exchange rate, subtotal, VAT,
  total, linked document, memo, entered by.
- **Journals**: from account, to account, currency, exchange rate, amount, memo.

### 2.3 Where you see it

1. **Company-wide Audit Log** (one screen for everything, like the QuickBooks Audit Log):
   - Opens on **Today** by default.
   - **"Date changed" filter**: Today, Yesterday, This week, Last week, Last 7 days, This month,
     Last month, Last 30 days, This year, Custom dates.
   - Filters: **User**, **Event type** (record type), **Action** (Added / Edited / Deleted /
     Printed), **Search** (name, reference, change text, or document number).
   - **Summary grid** above the list: event counts per record type × action, with totals.
     Clicking a count filters the list to exactly those events.
   - List columns: Date changed, User, Action (coloured badge), Event (e.g. "Invoice #10482" +
     reference, links to that record's full history), Name, Date, Amount, Branch, What changed.
   - Export the list to **Copy, CSV, Excel, PDF or Print** (classic interface).
2. **Per-record history**: a **Log** button on every row of the covered lists and an **Audit Log**
   button on each record's page open the full timeline of that one record.
3. **Event detail page** for every event:
   - Title: record + number + action badge, user, time, branch.
   - **"What changed"** table: *Field · Before · After*. Old value bold red on a light red
     background, new value bold green on a light green background.
   - **Before / after snapshot** of all header fields side by side; changed rows highlighted.
   - **Items** table: lines marked *added* (green row), *removed* (red row, struck through) or
     *changed* (changed cells show old value above new value).
   - **Payments** table with the same added / removed / changed marking.
   - Buttons: *Open the document* (print view, when it still exists), *Record history*, *All*.
   - Works in light and dark mode.
4. Available in **both Easy Jewelry interfaces** (the classic screens and the new panel).

### 2.4 Access and limits

- **Admins only.** Only users with the Admin role can open any audit screen.
- **Branch-aware.** An admin assigned to a branch sees only that branch's events. Items are
  shared master data, so item events are visible to all admins.
- **No screen in Easy Jewelry edits or deletes an audit entry.**
- **History starts the day the Audit Log is switched on.** Older records appear in the log after
  their next edit, print or delete.

### 2.5 Claims that are false. Never write them

| Do not claim | Why |
| --- | --- |
| "Tamper-proof", "immutable", "blockchain", "cryptographically sealed", "cannot be altered by anyone" | Entries are not editable from the app, but someone with direct database access could change them. Say: "No screen in Easy Jewelry can edit or delete an audit entry." |
| Real-time alerts, notifications, emails, WhatsApp messages when something changes | Not built. The owner reviews the log. |
| Tracks logins, page views, who *looked at* a record, IP addresses, devices | Only Added / Edited / Deleted / Printed. |
| One-click undo, restore or rollback from the log | Not built. The log shows the old values so the record can be corrected by hand. |
| "AI fraud detection", "anomaly detection", "risk scoring" | Not built. |
| Any certification or compliance guarantee (FTA, ZATCA, VAT-compliant, SOC 2, ISO) | Not certified. You may say it gives the accountant or auditor a dated record of changes. |
| "Every screen" / "everything in the software" is tracked | Only the 15 record types in §2.2. Metal transfers, for example, are not in the log. |
| History for records from before the log was switched on | See §2.4. |
| Numbers about customers ("500+ jewelers trust…"), money saved, fraud reduced, time saved | No data. Use none. |
| Retention periods ("kept for 7 years") | No retention setting exists; do not promise a period. |

---

## 3. Pain points (use in §5.3 and §5.7)

Each pain point is written as the question the owner actually asks, then why it happens, then the
Audit Log answer. Use them in this order of importance.

| # | The owner's question | What is really going on | What the Audit Log shows |
| --- | --- | --- | --- |
| 1 | "Who changed the gold rate on this invoice after the customer left?" | Rates (gram, ounce, exchange, metal exchange) are typed by hand. A few points lower on a heavy piece is hundreds in margin. | Edited event: *Gold gram rate: 492.4000 → 486.1500*, by whom, at what time, at which branch. |
| 2 | "Where did half a gram go?" | Gross and pure weights are edited after the sale "to correct the scale". At gold prices, 0.5 g is real money. | Line-level change: *Bangle 22K [BG30118] – Gross weight: 24.350 → 23.850*. |
| 3 | "Invoice number 10475 is missing. Was it deleted?" | A sale is rung up, cash is taken, the invoice is deleted at closing. | Deleted event with the full snapshot: customer, every item, every payment, total, who deleted it and when. |
| 4 | "Why is the making charge zero on this bangle?" | Making charges are the easiest unofficial discount. | *Making: 365.25 → 0.00* on the exact line. |
| 5 | "Why does the customer have a second copy of this invoice?" | Reprints are used to hand out duplicate receipts or to show an edited version. | Every print is an event. Three prints of the same invoice on one day stand out. |
| 6 | "Who changed the purity of this item?" | Changing an item's actual purity (e.g. 0.875 → 0.860) silently re-values pure weight on everything that uses it. | Item edited: *Actual purity: 0.875 → 0.860*, by whom, when. |
| 7 | "The fixing rate doesn't match what we agreed with the supplier." | Fixings and metal accounts run for months; disputes come down to "what did the document say on that day". | Every version of the fixing, with the oz rate, gram rate, pure weight and amount before and after each edit. |
| 8 | "Our opening balances don't match last year's closing." | Party and account opening balances get "adjusted" to make a ledger agree. | Every edit to a party or account opening balance, old and new. |
| 9 | "This cash payment became a card payment." | Payment rows on invoices and bills are changed or removed after the fact. | *Payment removed: Cash / Main Cash / 3,250.00*, *Payment added: Credit/Debit Card / …*. |
| 10 | "I have three branches and I can't be at every counter." | The owner finds problems weeks later, during stock count or reconciliation. | Today's summary grid: how many invoices were added, edited, deleted and printed at every branch, in one screen. |
| 11 | "The accountant / auditor is asking who approved this change." | There is no record, so it becomes one person's word against another's. | Export the log to Excel, CSV or PDF for the period they ask about. |
| 12 | "Everyone says it wasn't them." | Without a record, honest staff are suspected along with the dishonest. | A clear name and time on every change, which protects the people who did nothing wrong. |

---

## 4. Benefits and advantages

### 4.1 Core benefits (headline level)

1. **Protect your margin.** Rate, weight, purity and making-charge edits can't happen unnoticed.
2. **Deleted never means gone.** Every deleted invoice, bill, return, voucher or fixing keeps a
   full copy of what it said.
3. **Answers in minutes, not days.** Filter by day, user, record type or action, and open the
   exact change. No more reconciling paper copies against the system.
4. **People behave differently when changes are on the record.** The log works as a deterrent
   without accusing anyone.
5. **Fair to your staff.** Honest mistakes are visible and explainable; nobody is blamed for
   someone else's edit.
6. **Ready when your accountant or auditor asks.** Dated, exportable history of changes to sales,
   purchases, returns, payments and balances.
7. **No extra work for anyone.** It runs on every save, delete and print. Staff do nothing
   different.
8. **No noise.** Saves with no real change aren't logged, and numbers are compared at your own
   decimal settings.

### 4.2 Advantages over the usual alternatives

| Usual approach | Its problem | Easy Jewelry Audit Log |
| --- | --- | --- |
| Trusting staff and checking at stock count | You find out weeks later and can't say who or when | Every change is dated and named the moment it happens |
| Paper copies / carbon books | Can be thrown away; no record of edits in the system | Deleted records keep a full snapshot in the system |
| Generic software "last modified by" field | Shows only the last person, not what changed | Every version, every field, old and new value |
| Generic audit logs that store raw database changes | Unreadable to an owner ("col_7 changed from 0 to 1") | Plain labels in jewelry terms: gross weight, pure weight, purity, making, gold gram rate |
| Asking the developer to dig in the database | Slow, costly, technical | One screen for the owner, filtered in two clicks |

### 4.3 Benefits by role (use in §5.8)

- **Owner / partner**: two-minute daily check of every branch; margin protection; leverage in
  disputes with staff, customers and suppliers.
- **Branch manager (admin)**: sees their own branch's activity; can answer the owner's questions
  with evidence instead of guesses.
- **Accountant / finance**: knows exactly which invoices, vouchers, journals and opening balances
  changed after a period was reconciled, and from what.
- **External auditor / tax consultant**: an exportable, dated history of changes to sales,
  purchases, returns and payments.
- **Sales and counter staff**: a fair record. When something is questioned, the log shows who
  actually did it.

---

## 5. Page structure and final copy

Build the sections in this order. Section IDs are the anchors used by the nav.

### 5.0 SEO and meta

```html
<title>Audit Log for Jewelry Businesses | Easy Jewelry</title>
<meta name="description" content="See who added, edited, deleted or printed every invoice, bill, fixing, voucher and item in your jewelry business, with the old and new value of every gram, rate and making charge.">
```

- Open Graph / Twitter: same title and description, `og:image` = `{{OG_IMAGE_URL}}` (1200×630).
- Add `FAQPage` JSON-LD built from §5.10.
- One `<h1>` (the hero headline). Sections use `<h2>`.
- Search phrases the copy already covers naturally (do not keyword-stuff): jewelry software audit
  log, jewelry accounting audit trail, gold shop software, who edited invoice, deleted invoice
  history, gold rate change history, jewelry POS audit trail.

### 5.1 Navigation (sticky, compact)

- Left: `{{LOGO}}` + "Easy Jewelry".
- Links: How it works (`#how`), Features (`#features`), What's covered (`#coverage`), Use cases
  (`#stories`), FAQ (`#faq`).
- Right: primary button **Book a demo** → `{{DEMO_URL}}`.
- Mobile: links collapse into a menu button; the demo button stays visible.

### 5.2 Hero (`#top`)

- Eyebrow: **AUDIT LOG**
- H1: **Every gram, every rate, every edit. On the record.**
- Subhead: **Easy Jewelry records who added, edited, deleted or printed your invoices, bills,
  fixings, vouchers and items, and shows exactly what changed: old value in red, new value in
  green.**
- Primary CTA: **Book a demo** → `{{DEMO_URL}}`
- Secondary CTA: **See an edit, line by line** → `#how`
- Under the CTAs, three short proof points with small icons:
  - 15 record types tracked
  - Added, edited, deleted and printed
  - Nothing extra for your staff to do

- **Hero visual (right side on desktop, below the copy on mobile):** the *Event detail* mockup
  (§6.1): "Invoice #10482 · Edited" with the What-changed table. This is the most important
  visual on the page. It must look like real software, not an illustration.

Alternative headlines (for A/B testing, keep the same subhead):

- "Know who changed the gold rate. And when. And from what."
- "Nothing in your books changes quietly any more."

### 5.3 Pain section (`#problem`)

- H2: **Questions every jewelry owner has asked**
- Intro: **In jewelry, a small edit is never small. It's weighed in grams and multiplied by the
  gold rate.**
- 6 cards (pain points 1, 2, 3, 4, 5, 6 from §3). Each card: the question in quotes as the title,
  one sentence of "what's really going on" as body. No answer on the card; the answer comes in the
  next sections.
- Closing line under the cards: **Without a record, every one of these turns into a guess.**

### 5.4 How it works (`#how`)

- H2: **How it works**
- Three steps in a row (stacked on mobile), connected by a thin line:
  1. **Your team works as usual.** Invoices, bills, fixings and vouchers are saved, edited,
     deleted and printed exactly as today. No extra clicks.
  2. **Every change is captured.** Easy Jewelry stores who did it, when, at which branch, and a
     full copy of the record before and after.
  3. **You see exactly what changed.** Open the Audit Log, pick a day, and read every change in
     plain words, old value in red, new value in green.
- Below the steps, a large version of the detail mockup (§6.1, full: header snapshot + items
  table with an *added*, a *removed* and a *changed* line). Caption: **One edit, field by field,
  line by line.**

### 5.5 Feature deep-dives (`#features`)

Alternate text-left / mockup-right and the reverse. Six blocks:

1. **Before and after, for every field**
   Body: **Rates, weights, purity, making, VAT, totals, payments, memo. Every field that changed
   is listed with its old and new value, so you never compare two printouts by hand again.**
   Mockup: What-changed table (§6.1).

2. **Line by line, down to the barcode**
   Body: **See which item line was added, removed or changed, with its barcode, quantity, purity,
   gross and pure weight, and making. A changed line shows the old value above the new one.**
   Mockup: Items table (§6.2).

3. **Deleted never means gone**
   Body: **When an invoice, bill, return, voucher or fixing is deleted, the log keeps a full copy
   of it: customer, every item, every payment, the total, and who deleted it.**
   Mockup: Deleted event card (§6.3) with a red "Deleted" badge and the snapshot.

4. **Every print counts**
   Body: **Invoices, bills, returns and payment and receipt vouchers record every print. Three
   prints of one invoice on one afternoon is a question worth asking.**
   Mockup: three stacked "Printed" events for the same invoice (§6.4).

5. **Your whole business on one screen**
   Body: **The company-wide Audit Log opens on today. A summary shows how many records were added,
   edited, deleted and printed, by type. Click any number to see exactly those events. Filter by
   date, user, type or action, or search by name, reference or change.**
   Mockup: summary grid + event list (§6.5). Make this one interactive (§7.2).

6. **Every record has its own history**
   Body: **A Log button on every invoice, bill, fixing and voucher list opens that record's full
   timeline: when it was added, every edit, every print, and the delete if there was one.**
   Mockup: vertical timeline for Invoice #10482 (§6.6).

Small feature strip under the blocks (icon + one line each, 4 across, 2×2 on mobile):

- **Admins only**: only admins can open the log.
- **Branch-aware**: branch admins see their own branch.
- **Export**: Excel, CSV, PDF or print, for your accountant.
- **No noise**: saving without a change records nothing.

### 5.6 What's covered (`#coverage`)

- H2: **What the Audit Log covers**
- Intro: **Sales, purchases, returns, metal, cash, bank, items and opening balances. Fifteen
  record types, each with the actions that apply to it.**
- Render the table from §2.2 as a styled grid: one row per record type, four columns of action
  chips (Added green, Edited amber, Deleted red, Printed blue). Empty cells stay empty (no "✗").
- On mobile: one card per record type with its chips in a row.
- Below: **Tracked in jewelry terms**: a chip cloud of real field names: Gross weight · Pure
  weight · Purity · Karat · Making · Unit making · Gold gram rate · Gold oz rate · Metal exchange
  rate · Exchange rate · Fix / Unfix · Hedge · VAT · Round off · Payments · Barcode · Memo ·
  Salesman · Opening balance.

### 5.7 Stories (`#stories`)

- H2: **What it looks like on a real day**
- Four story cards. Each: title, 2–3 sentence story, and a mini "log line" in monospace showing
  the event that solved it. **These are illustrative scenarios, not customer stories.** Add a
  small caption under the section: *Illustrative examples.*

1. **The 511 dirham discount nobody approved**
   *A bangle sold in the afternoon was edited at 16:42: the gram rate came down, half a gram came
   off the weight, and the making charge was cut. The total dropped by 511.67 AED. The owner saw
   it in the next morning's "Edited" count.*
   Log line: `16:42 · sara.k · Invoice #10482 · Edited · Gold gram rate: 492.4000 -> 486.1500; Bangle 22K [BG30118] - Gross weight: 24.350 -> 23.850; Total: 11,915.64 -> 11,403.97`

2. **The invoice that disappeared before opening time**
   *A 3,250 AED cash sale from the evening before was deleted at 09:31 the next morning, before the
   owner came in. The log kept the full invoice: the customer, both rings, the cash payment, and
   the user who deleted it.*
   Log line: `09:31 · cashier2 · Invoice #10475 · Deleted · Invoice deleted`

3. **One item, a quieter purity**
   *Someone changed an item's actual purity from 0.875 to 0.860. Every pure-weight figure using it
   moved with it. The item's history showed who and when.*
   Log line: `10:15 · ahmed · Item #214 (Ring 21K) · Edited · Actual purity: 0.875 -> 0.860`

4. **The fixing everyone remembered differently**
   *The supplier said the fixing was agreed at one ounce rate; the books said another. The fixing's
   history showed both versions, and who changed it, two days after it was entered.*
   Log line: `15:18 · purchasing · Fixing #881 · Edited · Gold oz rate: 3,982.5000 -> 3,968.0000; Amount: 61,129.62 -> 60,907.05`

### 5.8 Built for everyone who answers for the numbers (`#roles`)

- H2: **Built for everyone who answers for the numbers**
- Five compact cards from §4.3: Owner, Branch manager, Accountant, Auditor, Counter staff. Each
  card: role name + one-sentence benefit. The counter-staff card matters: it reframes the log as
  fair, not as surveillance.

### 5.9 Without vs with (`#compare`)

- H2: **Before the Audit Log, and after**
- Two-column comparison (stack on mobile):

| Without an audit log | With Easy Jewelry Audit Log |
| --- | --- |
| You notice a missing invoice at month end | You see "Deleted 1" in today's summary |
| "Who changed this?" ends in an argument | Name, time and branch on every change |
| A deleted bill is gone | A full copy of it, items and payments included |
| You compare two printouts to find the difference | Old value in red, new value in green |
| Reprints are invisible | Every print is an event |
| The auditor gets explanations | The auditor gets an export |

### 5.10 FAQ (`#faq`)

Accordion, one open at a time, keyboard accessible. Use these exact questions and answers:

1. **What exactly does the Audit Log record?**
   Every time someone adds, edits, deletes or prints a covered record, it saves who did it, when,
   at which branch, the field-by-field changes, and a full copy of the record before and after.
2. **Which records are covered?**
   Sales invoices, sales return credit notes, purchase bills, purchase return debit notes, metal
   and currency payment and receipt vouchers, metal exchanges, metal fixings, bank transfers,
   cheques and expenses, journals, metal openings, items, and party and account opening balances.
3. **Do my staff need to do anything?**
   No. It runs automatically on every save, delete and print. There are no extra clicks and no
   approvals.
4. **Who can see the Audit Log?**
   Only admins. An admin assigned to a branch sees that branch's events.
5. **Can someone delete or edit an entry in the log?**
   No screen in Easy Jewelry can edit or delete an audit entry, and only admins can open the log.
6. **Can I see what a deleted invoice looked like?**
   Yes. The log keeps a full copy: the customer, every item line, every payment and the total, as
   they were when it was deleted.
7. **Can I restore a deleted record from the log?**
   The log shows exactly what the record said, so you can re-enter or correct it. It does not
   restore records automatically.
8. **If someone opens an invoice and saves it without changing anything, is that logged?**
   No. Only real changes are recorded, and numbers are compared at your own decimal settings, so
   rounding never shows up as a change.
9. **What about invoices created before the Audit Log was switched on?**
   History starts on the day it's switched on. Older records appear in the log after their next
   edit, print or delete.
10. **Can I give the log to my accountant or auditor?**
    Yes. Export any filtered view to Excel, CSV or PDF, or print it.
11. **Does it work across branches?**
    Yes. The company-wide log shows every branch, with the branch on every event, and you can
    review one branch at a time.

### 5.11 Final CTA (`#demo`)

- H2: **See your own day on the record.**
- Body: **We'll walk you through the Audit Log with an invoice edit, a delete and a reprint, so you
  know exactly what you'll see every morning.**
- Primary: **Book a demo** → `{{DEMO_URL}}`
- Secondary text link: **Or talk to us** → `{{CONTACT_URL}}`

### 5.12 Footer

`{{LOGO}}`, "Easy Jewelry", links `{{PRODUCT_URL}}`, `{{CONTACT_URL}}`, `{{PRIVACY_URL}}`,
© `{{YEAR}}` `{{COMPANY_LEGAL_NAME}}`. Nothing else.

---

## 6. Mockup specs and sample data

All mockups are HTML/CSS components styled as a clean app window (thin border, small title bar
with the screen name, no fake browser chrome with real URLs). Use the sample data below exactly:
the numbers are internally consistent (22K = 0.916 purity, VAT 5%).

Conventions used by the real product (copy them):

- Dates `12/Oct/2026`, times `16:42`, date-time `12/Oct/2026 16:42`.
- Amounts 2 decimals with thousands separators (`11,915.64`), weights 3 decimals in grams
  (`24.350`), rates 4 decimals (`492.4000`).
- Line titles: `Description [BARCODE]`, e.g. `Bangle 22K [BG30118]`.
- Changed line field label: `Bangle 22K [BG30118] - Gross weight`.
- Badges: **Added** green, **Edited** amber, **Deleted** red, **Printed** blue.
- Currency in samples: **AED**. Rates are illustrative, not live prices. Do not "update" them.
- All people, usernames and customers are fictional. Do not replace them with real names.

### 6.1 Event detail: "Invoice #10482 · Edited" (hero + §5.4 + §5.5-1)

Header: `Invoice #10482` + amber badge `Edited`
Meta line: `sara.k · 12/Oct/2026 16:42 · Main Branch`
Buttons (non-functional, visual only): `Open invoice`, `Invoice history`.

**What changed** (legend top-right: `old value` in red style, `new value` in green style):

A single-line invoice (one bangle), so header and line figures agree.

| Field | Before | After |
| --- | --- | --- |
| Gold gram rate | 492.4000 | 486.1500 |
| Gross weight | 24.350 | 23.850 |
| Pure weight | 22.305 | 21.847 |
| Making | 365.25 | 240.00 |
| Subtotal | 11,348.23 | 10,860.92 |
| VAT | 567.41 | 543.05 |
| Total | 11,915.64 | 11,403.97 |
| Bangle 22K [BG30118] - Gross weight | 24.350 | 23.850 |
| Bangle 22K [BG30118] - Pure weight | 22.305 | 21.847 |
| Bangle 22K [BG30118] - Making | 365.25 | 240.00 |
| Bangle 22K [BG30118] - Subtotal | 11,348.23 | 10,860.92 |
| Bangle 22K [BG30118] - VAT | 567.41 | 543.05 |
| Bangle 22K [BG30118] - Total | 11,915.64 | 11,403.97 |

The hero may show the first 5 rows plus a faded "+8 more changes" row. The §5.4 version shows all.

**Items** (for the §5.4 full version): one *changed* row, Bangle 22K [BG30118], Qty 1, Purity
0.916, G.Weight 24.350 / 23.850, P.Weight 22.305 / 21.847, Making 365.25 / 240.00, Total
11,915.64 / 11,403.97 (old value above new in each changed cell).

**Header snapshot (Before / After)** for §5.4, changed rows highlighted:
Date `12/Oct/2026` = `12/Oct/2026`; Reference `INV-10482` =; Customer `Walk-in customer` =;
Type `Fix` =; Tax `Tax` =; Currency `AED` =; Gold gram rate *changed*; Gross weight *changed*;
Pure weight *changed*; Making *changed*; Subtotal *changed*; VAT *changed*; Total *changed*;
Salesman `sara.k` =.

### 6.2 Items table: "Invoice #10479 · Edited" (§5.5-2)

A second invoice, used to show all three line states. Window title: `Invoice #10479 · Edited`,
meta `omar.b · 12/Oct/2026 13:52 · Second Branch`. Gold gram rate 486.1500 (unchanged), VAT 5%.

Columns: Change · Item · Qty · Purity · G.Weight · P.Weight · Making · Total

| Change | Item | Qty | Purity | G.Weight | P.Weight | Making | Total |
| --- | --- | --- | --- | --- | --- | --- | --- |
| changed (amber) | Ring 22K [RG20907] | 1 | 0.916 | ~~6.420~~ → **6.120** | ~~5.881~~ → **5.606** | 150.00 | ~~3,159.50~~ → **3,019.13** |
| removed (red row, struck through) | Chain 18K [CH40211] | 1 | 0.750 | 8.120 | 6.090 | 120.00 | 3,234.68 |
| added (green row) | Chain 18K [CH40212] | 1 | 0.750 | 8.050 | 6.038 | 120.00 | 3,208.14 |
| (unchanged) | Earrings 22K [ER11007] | 1 | 0.916 | 4.200 | 3.847 | 95.00 | 2,063.48 |

In a changed cell, render the old value (red style) above the new value (green style), not with
arrows; the arrows above are only for this brief. Unchanged cells in a changed row are plain.

### 6.3 Deleted event (§5.5-3)

Header: `Invoice #10475` + red badge `Deleted`
Meta: `cashier2 · 12/Oct/2026 09:31 · Main Branch` (the invoice itself is dated the evening
before)
Panel title: **Invoice at the time it was deleted**
Fields: Date `11/Oct/2026`, Reference `INV-10475`, Customer `Walk-in customer`, Total
`3,250.00 AED`.
Items: `Ring 22K [RG20931]` G.Weight `3.110`; `Ring 22K [RG20944]` G.Weight `3.280`.
Payments: `Payment: Cash / Main Cash / 3,250.00`.

### 6.4 Printed events (§5.5-4)

Three rows, same record:

| Date changed | User | Action | Event |
| --- | --- | --- | --- |
| 12/Oct/2026 17:30 | ahmed | Printed | Invoice #10466 |
| 12/Oct/2026 11:04 | ahmed | Printed | Invoice #10466 |
| 12/Oct/2026 11:02 | ahmed | Printed | Invoice #10466 |

### 6.5 Company-wide Audit Log: summary + list (§5.5-5, interactive)

Filter bar (visual; the "Date changed" select shows **Today**): Date changed · User (All users) ·
Event type (All) · Action (All) · Search.

Section title: `Summary — Today: 12/Oct/2026`

Summary grid (empty cells stay empty):

| Event type | Added | Edited | Deleted | Printed | Total |
| --- | --: | --: | --: | --: | --: |
| Invoice | 38 | 6 | 1 | 52 | 97 |
| Sales Return Credit Note | 2 | | | 2 | 4 |
| Bill | 4 | 1 | | 4 | 9 |
| Fixing | 7 | 2 | | | 9 |
| Currency Transaction | 21 | | | 21 | 42 |
| Item | | 1 | | | 1 |
| **All** | **72** | **10** | **1** | **79** | **162** |

Event list (newest first). Columns: Date changed · User · Action · Event · Name · Amount · Branch ·
What changed.

| Date changed | User | Action | Event | Name | Amount | Branch | What changed |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 12/Oct/2026 17:30 | ahmed | Printed | Invoice #10466 / INV-10466 | Walk-in customer | 7,804.10 AED | Main Branch | Invoice printed |
| 12/Oct/2026 16:42 | sara.k | Edited | Invoice #10482 / INV-10482 | Walk-in customer | 11,403.97 AED | Main Branch | *(full summary, see below)* |
| 12/Oct/2026 15:18 | purchasing | Edited | Fixing #881 / FX-881 | Golden Crest Trading (sample) | 60,907.05 AED | Main Branch | Gold oz rate: 3,982.5000 -> 3,968.0000; Amount: 61,129.62 -> 60,907.05 |
| 12/Oct/2026 13:52 | omar.b | Edited | Invoice #10479 / INV-10479 | Walk-in customer | 8,290.75 AED | Second Branch | Ring 22K [RG20907] - Gross weight: 6.420 -> 6.120; Ring 22K [RG20907] - Pure weight: 5.881 -> 5.606; Line removed: Chain 18K [CH40211] … ; Line added: Chain 18K [CH40212] … |
| 12/Oct/2026 14:05 | maryam | Added | Bill #3307 / BL-3307 | Golden Crest Trading (sample) | 48,915.30 AED | Main Branch | Bill added |
| 12/Oct/2026 12:40 | omar.b | Added | Currency Transaction #5521 | Walk-in customer | 2,000.00 AED | Second Branch | Currency transaction added |
| 12/Oct/2026 11:04 | ahmed | Printed | Invoice #10466 / INV-10466 | Walk-in customer | 7,804.10 AED | Main Branch | Invoice printed |
| 12/Oct/2026 11:02 | ahmed | Printed | Invoice #10466 / INV-10466 | Walk-in customer | 7,804.10 AED | Main Branch | Invoice printed |
| 12/Oct/2026 10:15 | ahmed | Edited | Item #214 | Ring 21K | Actual purity 0.875 | — | Actual purity: 0.875 -> 0.860 |
| 12/Oct/2026 09:31 | cashier2 | Deleted | Invoice #10475 / INV-10475 | Walk-in customer | 3,250.00 AED | Main Branch | Invoice deleted |

Full "What changed" text of the #10482 row, in the product's own format. Store it whole in the
data, show the first ~160 characters in the cell with an ellipsis, and the full text in a tooltip
(the real product does the same):

`Gold gram rate: 492.4000 -> 486.1500; Gross weight: 24.350 -> 23.850; Pure weight: 22.305 -> 21.847; Making: 365.25 -> 240.00; Subtotal: 11,348.23 -> 10,860.92; VAT: 567.41 -> 543.05; Total: 11,915.64 -> 11,403.97; Bangle 22K [BG30118] - Gross weight: 24.350 -> 23.850; Bangle 22K [BG30118] - Pure weight: 22.305 -> 21.847; Bangle 22K [BG30118] - Making: 365.25 -> 240.00; Bangle 22K [BG30118] - Subtotal: 11,348.23 -> 10,860.92; Bangle 22K [BG30118] - VAT: 567.41 -> 543.05; Bangle 22K [BG30118] - Total: 11,915.64 -> 11,403.97`

The list is a sample, so it does not need to add up to the grid totals. Add a muted line under it:
`Showing 10 of 162 events`.

### 6.6 Record timeline (§5.5-6)

Vertical timeline for **Invoice #10482**, newest at top:

- `12/Oct/2026 16:42` · sara.k · **Edited** · "Gold gram rate: 492.4000 -> 486.1500; …"
- `12/Oct/2026 13:20` · sara.k · **Printed** · "Invoice printed"
- `12/Oct/2026 13:19` · sara.k · **Added** · "Invoice added"

---

## 7. Interactions and motion

### 7.1 Principles

- Motion explains change; it is never decoration. Total animated time per element ≤ 600 ms.
- Respect `prefers-reduced-motion: reduce`: show the final state, no transitions.
- No parallax, no auto-playing carousels, no scroll-jacking, no cursor effects.

### 7.2 Specific interactions

1. **Hero diff reveal** (once, on load): What-changed rows appear one by one (stagger ~70 ms).
   In each row the *Before* value appears first, then gets a quick strike-through, then the
   *After* value fades in with its green background.
2. **Interactive summary grid (§5.5-5)**: clicking a count (e.g. Invoice × Edited) filters the
   sample event list client-side to matching rows, shows an active-filter chip ("Invoice ·
   Edited ✕"), and highlights the clicked cell. Clicking the record-type name filters by type
   only. The ✕ clears. Counts in the grid don't change (they describe the whole day).
3. **Row click → detail drawer**: clicking an event row in that list opens a side drawer (bottom
   sheet on mobile) with the matching detail mockup when one exists (#10482 → §6.1, #10475 →
   §6.3, Item #214 → a small one-row What-changed table). Rows without a detail open a drawer
   that just repeats the row's summary. Drawer: focus trapped, `Esc` closes, focus returns to
   the row.
4. **Section reveal on scroll**: fade + 8 px rise, once per section, via `IntersectionObserver`.
5. **FAQ accordion**: native `<details>/<summary>` or an equivalent with `aria-expanded`.

Do not trigger `alert()`, `confirm()` or `prompt()` anywhere.

---

## 8. Visual direction

### 8.1 Concept: "the assay ledger"

The precision of a jeweler's scale and hallmark, crossed with the calm of a well-kept ledger.
Warm ivory paper, deep ink, gold used sparingly as a signature, and the product's red/green
before-after colours as the only loud colours on the page. It should feel trustworthy and
expensive, not flashy. Numbers are the hero: weights, rates and totals set in a monospaced face
with tabular figures.

Motif: a small **hallmark stamp**, a rounded rectangle with a thin double border, used for the
eyebrow labels ("AUDIT LOG", section numbers) and once, larger, in the final CTA. Optional: a
very faint engraved hairline pattern behind the hero (≤ 4% opacity).

Avoid: photos of models wearing jewelry, gold-bar stock images, glitter, heavy gradients, glass
blur, neon, "cyber-security" padlock/shield imagery (this is about accountability, not hackers),
purple/blue SaaS gradients.

### 8.2 Design tokens

Define on `:root`, redefine for dark mode under `@media (prefers-color-scheme: dark)` and an
explicit `[data-theme="dark"]` override. Give `body` an explicit background.

```css
:root {
  /* surfaces */
  --paper: #FAF7F0;        /* page background, warm ivory */
  --surface: #FFFFFF;      /* cards, mockup windows */
  --surface-2: #F3EEE3;    /* subtle bands, table headers */
  --line: #E4DCCB;         /* borders, hairlines */

  /* text */
  --ink: #16181D;          /* headings, body */
  --ink-2: #4E525C;        /* secondary text */
  --ink-3: #7A7E87;        /* captions, muted */

  /* brand */
  --gold: #B8892B;         /* accents, icons, large text only */
  --gold-ink: #8A6519;     /* gold for small text / links (AA on --paper) */
  --gold-soft: #F4E9CC;    /* hallmark fill, highlight bands */

  /* product semantics: copy of the real app's audit colours */
  --old-fg: #B91C1C;  --old-bg: #FEF2F2;   /* before / removed / Deleted */
  --new-fg: #15803D;  --new-bg: #F0FDF4;   /* after / added / Added */
  --edit-fg: #B45309; --edit-bg: #FFFBEB;  /* Edited / changed */
  --print-fg: #0369A1; --print-bg: #F0F9FF; /* Printed */

  /* type */
  --font-display: "Fraunces", Georgia, serif;
  --font-body: "Instrument Sans", system-ui, sans-serif;
  --font-num: "JetBrains Mono", ui-monospace, monospace;

  /* shape */
  --radius-sm: 6px; --radius: 10px; --radius-lg: 16px;
  --shadow-window: 0 1px 0 rgba(22,24,29,.04), 0 12px 32px -12px rgba(22,24,29,.18);
}

@media (prefers-color-scheme: dark) {
  :root:not([data-theme="light"]) {
    --paper: #0F1114; --surface: #171A1F; --surface-2: #1E2228; --line: #2B3038;
    --ink: #ECE8DF; --ink-2: #B4B7BE; --ink-3: #8A8E97;
    --gold: #D9B45E; --gold-ink: #E2C27A; --gold-soft: #2A2416;
    --old-fg: #FCA5A5; --old-bg: rgba(127,29,29,.35);
    --new-fg: #86EFAC; --new-bg: rgba(20,83,45,.35);
    --edit-fg: #FCD34D; --edit-bg: rgba(120,53,15,.35);
    --print-fg: #7DD3FC; --print-bg: rgba(12,74,110,.35);
    --shadow-window: 0 12px 32px -12px rgba(0,0,0,.6);
  }
}
:root[data-theme="dark"] { /* same values as the dark block above */ }
```

### 8.3 Typography

- Load from Google Fonts with `display=swap`: Fraunces (display, 400–600, optical sizing on),
  Instrument Sans (400, 500, 600), JetBrains Mono (400, 500).
- Scale (desktop / mobile): H1 64 / 40 px, line-height 1.05, Fraunces 500, slight negative
  tracking; H2 40 / 30 px; H3 22 / 20 px; body 18 / 16 px, line-height 1.6; captions 14 px.
- All numbers inside mockups, log lines and the coverage counts: `--font-num` with
  `font-variant-numeric: tabular-nums`, right-aligned in tables.
- Max line length for body text: ~65 characters.

### 8.4 Layout

- Content max width 1200 px; text columns max 680 px. 12-column grid on desktop.
- Section vertical padding 120 px desktop / 72 px mobile.
- Side gutter at least 16 px on phones. No horizontal page scroll at 360 px width.
- Mockup tables: horizontal scroll *inside* their window on small screens, or (for What-changed)
  restack each row as a card: field name on top, Before and After side by side below.
- Alternate section backgrounds between `--paper` and `--surface-2` for rhythm; never more than
  two background tones.

### 8.5 Component notes

- **Old / new value chips** (exactly like the product): bold text, `--old-fg` on `--old-bg` /
  `--new-fg` on `--new-bg`, padding `0 .3rem`, radius 4 px.
- **Removed line**: row background `--old-bg`, text struck through at 75% opacity.
- **Added line**: row background `--new-bg`.
- **Action badges**: small pill, uppercase-free label (`Added`, `Edited`, `Deleted`, `Printed`),
  colours from the semantic tokens.
- **App window**: `--surface`, 1 px `--line` border, `--radius-lg`, `--shadow-window`, a 36 px
  title bar showing the screen name ("Audit Log", "Invoice #10482 · Edited") in `--ink-3`.
- **Buttons**: primary = `--ink` background, `--paper` text, with a 1 px `--gold` inner ring on
  hover; secondary = transparent with `--line` border. Min height 44 px.

---

## 9. Accessibility

- WCAG 2.2 AA contrast for all text, in both themes. Check `--gold` is never used for small text
  (use `--gold-ink`).
- **Never rely on colour alone for before/after.** Old values also get a visually hidden
  "Before:" prefix and strike-through where struck; new values get "After:". Line states also have
  the text badge (*added*, *removed*, *changed*). Action badges always carry the word.
- Real `<table>` elements with `<th scope>` for all tabular mockups; give each a `<caption>`
  (can be visually hidden) such as "Sample: changes to Invoice 10482".
- Mark decorative mockups that duplicate nearby text with appropriate labels, but keep their
  table text readable by screen readers (it *is* the content).
- Visible focus ring (2 px `--gold-ink` outline, 2 px offset) on every interactive element.
- The drawer and accordion are fully keyboard operable; `Esc` closes the drawer.
- `lang="en"` on `<html>`. Use CSS logical properties (`margin-inline`, `padding-inline`,
  `inset-inline-start`) so an Arabic (RTL) version can be added later. Do not translate now.

---

## 10. Technical requirements

- **Default stack**: one static page, semantic HTML + CSS (custom properties) + a small vanilla JS
  file for the interactions in §7. If the target site already uses a framework (e.g. Next.js,
  Astro, Laravel Blade), use it, keeping the same sections and component boundaries.
- Sample data from §6 lives in one JS/JSON object, and the mockups render from it, so the owner
  can edit numbers in one place.
- No tracking scripts unless `{{ANALYTICS_SNIPPET}}` is provided. If it is, fire events:
  `cta_demo_click` (with section id), `contact_click`, `faq_open` (question index),
  `demo_grid_filter` (type, action), `demo_row_open` (event id).
- Performance budget: JS ≤ 50 KB gzipped, no runtime dependency heavier than that, LCP < 2.5 s
  on a mid-range phone, CLS < 0.05 (reserve space for the hero mockup), Lighthouse ≥ 90 in all
  four categories.
- External scripts only from a pinned, exact version on a public CDN (no `@latest`).
- Works in the last two versions of Chrome, Safari, Firefox and Edge, and on iOS Safari.
- Print stylesheet: hide nav, drawer and animations; keep text and mockup tables.

### Suggested file structure (static default)

```
audit-log/
  index.html
  styles.css
  app.js          # interactions (§7.2) + renders mockups from data.js
  data.js         # all sample data from §6
  og-image.png    # only if provided as {{OG_IMAGE_URL}}; otherwise omit
```

---

## 11. Voice and wording

- Write like an experienced jeweler talking to another owner: plain, specific, calm, confident.
- Use the industry's words correctly: *gross weight*, *pure weight*, *purity*, *karat*, *making
  (charges)*, *gold gram rate*, *gold oz rate*, *fixing*, *Fix / Unfix*, *metal exchange*,
  *metal account*, *opening balance*, *voucher*, *credit note*, *debit note*.
- Prefer concrete examples (a rate, a gram, an invoice number) over adjectives.
- Frame the log as **fairness and clarity**, not surveillance. Never imply staff are thieves;
  the copy talks about "changes", "mistakes" and "questions", and lets the reader draw the
  conclusion.
- Banned words: revolutionary, game-changing, seamless, cutting-edge, military-grade,
  bank-grade, AI-powered, blockchain, immutable, tamper-proof, 100%, guaranteed.
- Sentence case for headings. No exclamation marks.

### Glossary (so you don't mangle the domain)

| Term | Meaning |
| --- | --- |
| Gross weight (G.Weight) | Total weight of the piece in grams, stones included. |
| Pure weight (P.Weight) | Weight of pure gold in the piece = gross weight × purity. |
| Purity | Fraction of pure gold, e.g. 0.916 for 22K, 0.875 for 21K, 0.750 for 18K. |
| Karat | Purity grade: 24K, 22K, 21K, 18K… |
| Making (charges) | Labour/design charge on top of the gold value. |
| Gold gram / oz rate | Price of pure gold per gram / per troy ounce used on the document. |
| Fixing | Locking the gold rate for metal that was sold or bought unfixed. |
| Fix / Unfix | A document priced at a fixed rate now, or settled in metal and fixed later. |
| Hedge | Whether the document's metal position is hedged. |
| Metal exchange | Customer or supplier trades old gold in against new gold out. |
| Metal / currency voucher | Receipt or payment of metal (by weight) or money. |
| Opening balance | The balance a party or account starts with in the system. |

---

## 12. Placeholders to fill (keep them visible)

| Placeholder | Used in |
| --- | --- |
| `{{LOGO}}` | Nav, footer |
| `{{DEMO_URL}}` | Nav, hero, final CTA |
| `{{CONTACT_URL}}` | Final CTA, footer |
| `{{PRODUCT_URL}}` | Footer |
| `{{PRIVACY_URL}}` | Footer |
| `{{COMPANY_LEGAL_NAME}}`, `{{YEAR}}` | Footer |
| `{{OG_IMAGE_URL}}` | Meta |
| `{{ANALYTICS_SNIPPET}}` | Optional |

---

## 13. Acceptance checklist

The page is done when every line is true:

- [ ] All sections from §5 exist in order, with the copy from §5 (shortened only where needed).
- [ ] No sentence contradicts §2, and nothing from §2.5 appears anywhere (search the built page
      for: tamper, immutable, blockchain, alert, notif, restore, undo, AI, certified, compliant,
      login, IP).
- [ ] No invented customers, logos, testimonials, statistics or prices.
- [ ] Hero shows the §6.1 mockup built in HTML/CSS; numbers match §6.1 exactly.
- [ ] Before/after colours match the tokens in §8.2 in both light and dark mode, and before/after
      is also conveyed without colour.
- [ ] The coverage grid lists exactly the 15 record types and actions of §2.2.
- [ ] The interactive summary grid filters the event list and the clear chip resets it.
- [ ] Event rows open the drawer; `Esc` closes it and focus returns to the row.
- [ ] The same event shows the same numbers and times everywhere it appears (story, list,
      detail, drawer).
- [ ] Works at 360 px, 768 px, 1280 px and 1920 px without horizontal page scroll.
- [ ] `prefers-reduced-motion` disables all motion.
- [ ] Lighthouse ≥ 90 (Performance, Accessibility, Best Practices, SEO) on mobile.
- [ ] FAQPage JSON-LD validates and matches the visible FAQ.
- [ ] All `{{PLACEHOLDERS}}` are still visible or filled with owner-provided values.
- [ ] No `alert()`, `confirm()` or `prompt()` calls.
