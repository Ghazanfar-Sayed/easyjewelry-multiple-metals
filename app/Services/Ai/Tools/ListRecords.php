<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\Blocklist;
use App\Services\Ai\ResultStore;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The agent's controlled access to records (no SQL from the model): a fixed list of record sets,
 * each with fixed columns, the user's permission for that kind of record, their branch, and — for
 * users without "documents of all users" — only the documents they entered. Filters are values,
 * never SQL; every sum, count and currency conversion is done here by the database query Laravel
 * builds, never by the model.
 */
class ListRecords extends Tool
{
    /**
     * record set => definition:
     *  from        [table, alias]; joins: [table alias, first, second] (left joins)
     *  permission  role permission needed (LegacyAccess::can; role 1 passes)
     *  columns     alias => [sql, source table.column (for the Blocklist) or null]
     *  date / branch / creator / party / text: the columns the filters use
     *  type        [column, [value => label]] for the fix / unfix ... filter
     *  amount      the sql of the money figure min_amount and the sort use
     *  sums        alias => sql summed by group_by; groups: group_by => sql of the group label
     *  currency    true when amounts are in the document currency (groups then split by currency)
     */
    private const SETS = [
        'sales_invoices' => [
            'label' => 'Sales invoices', 'permission' => 'invoice.view',
            'from' => ['tbl_invoice', 'd'],
            'joins' => [['tbl_party as p', 'p.id', 'd.party'], ['tbl_branch as b', 'b.id', 'd.branch'], ['tbl_salesman as s', 's.id', 'd.salesman']],
            'columns' => [
                'id' => ['d.id', null], 'ref' => ['d.invoicerefnumber', 'tbl_invoice.invoicerefnumber'], 'date' => ['d.date', null],
                'customer' => ['p.party_name', 'tbl_party.party_name'], 'type' => ["CASE d.invoicetype WHEN 2 THEN 'Fix' ELSE 'Unfix' END", null],
                'qty' => ['d.totalquantity', null], 'gross_g' => ['d.totalgweight', null], 'pure_g' => ['d.totalpweight', null],
                'making_base' => ['d.totalmaking * d.exchangerate', null], 'before_vat_base' => ['d.subtotal * d.exchangerate', null],
                'vat_base' => ['d.vat * d.exchangerate', null], 'total_base' => ['d.total * d.exchangerate', null],
                'salesman' => ['s.name', null], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => 'p.party_name', 'text' => ['d.invoicerefnumber', 'd.memo'],
            'type' => ['d.invoicetype', ['unfix' => 1, 'fix' => 2]], 'amount' => 'd.total * d.exchangerate',
            'sums' => ['qty' => 'd.totalquantity', 'gross_g' => 'd.totalgweight', 'pure_g' => 'd.totalpweight', 'before_vat_base' => 'd.subtotal * d.exchangerate', 'vat_base' => 'd.vat * d.exchangerate', 'total_base' => 'd.total * d.exchangerate'],
            'groups' => ['customer' => 'p.party_name', 'salesman' => 's.name', 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')", 'type' => "CASE d.invoicetype WHEN 2 THEN 'Fix' ELSE 'Unfix' END"],
        ],
        'purchase_bills' => [
            'label' => 'Purchase bills', 'permission' => 'bill.view',
            'from' => ['tbl_bill', 'd'],
            'joins' => [['tbl_party as p', 'p.id', 'd.party'], ['tbl_branch as b', 'b.id', 'd.branch']],
            'columns' => [
                'id' => ['d.id', null], 'ref' => ['d.billrefnumber', 'tbl_bill.billrefnumber'], 'date' => ['d.date', null],
                'supplier' => ['p.party_name', 'tbl_party.party_name'], 'type' => ["CASE d.billtype WHEN 2 THEN 'Fix' ELSE 'Unfix' END", null],
                'qty' => ['d.totalquantity', null], 'gross_g' => ['d.totalgweight', null], 'pure_g' => ['d.totalpweight', null],
                'making_base' => ['d.totalmaking * d.exchangerate', null], 'before_vat_base' => ['d.subtotal * d.exchangerate', null],
                'vat_base' => ['d.vat * d.exchangerate', null], 'total_base' => ['d.total * d.exchangerate', null], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => 'p.party_name', 'text' => ['d.billrefnumber'],
            'type' => ['d.billtype', ['unfix' => 1, 'fix' => 2]], 'amount' => 'd.total * d.exchangerate',
            'sums' => ['qty' => 'd.totalquantity', 'gross_g' => 'd.totalgweight', 'pure_g' => 'd.totalpweight', 'before_vat_base' => 'd.subtotal * d.exchangerate', 'vat_base' => 'd.vat * d.exchangerate', 'total_base' => 'd.total * d.exchangerate'],
            'groups' => ['supplier' => 'p.party_name', 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')", 'type' => "CASE d.billtype WHEN 2 THEN 'Fix' ELSE 'Unfix' END"],
        ],
        'sales_returns' => [
            'label' => 'Sales returns', 'permission' => 'sales_return.view',
            'from' => ['tbl_sales_return', 'd'],
            'joins' => [['tbl_party as p', 'p.id', 'd.party'], ['tbl_branch as b', 'b.id', 'd.branch']],
            'columns' => [
                'id' => ['d.id', null], 'ref' => ['d.salesreturnrefnumber', null], 'date' => ['d.date', null], 'customer' => ['p.party_name', 'tbl_party.party_name'],
                'type' => ["CASE d.salesreturntype WHEN 2 THEN 'Fix' ELSE 'Unfix' END", null], 'reason' => ['d.reason', null],
                'gross_g' => ['d.totalgweight', null], 'pure_g' => ['d.totalpweight', null], 'total_base' => ['d.total * d.exchangerate', null], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => 'p.party_name', 'text' => ['d.salesreturnrefnumber', 'd.reason'],
            'type' => ['d.salesreturntype', ['unfix' => 1, 'fix' => 2]], 'amount' => 'd.total * d.exchangerate',
            'sums' => ['gross_g' => 'd.totalgweight', 'pure_g' => 'd.totalpweight', 'total_base' => 'd.total * d.exchangerate'],
            'groups' => ['customer' => 'p.party_name', 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')"],
        ],
        'purchase_returns' => [
            'label' => 'Purchase returns', 'permission' => 'purchase_return.view',
            'from' => ['tbl_purchase_return', 'd'],
            'joins' => [['tbl_party as p', 'p.id', 'd.party'], ['tbl_branch as b', 'b.id', 'd.branch']],
            'columns' => [
                'id' => ['d.id', null], 'ref' => ['d.purchasereturnrefnumber', null], 'date' => ['d.date', null], 'supplier' => ['p.party_name', 'tbl_party.party_name'],
                'type' => ["CASE d.purchasereturntype WHEN 2 THEN 'Fix' ELSE 'Unfix' END", null], 'reason' => ['d.reason', null],
                'gross_g' => ['d.totalgweight', null], 'pure_g' => ['d.totalpweight', null], 'total_base' => ['d.total * d.exchangerate', null], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => 'p.party_name', 'text' => ['d.purchasereturnrefnumber', 'd.reason'],
            'type' => ['d.purchasereturntype', ['unfix' => 1, 'fix' => 2]], 'amount' => 'd.total * d.exchangerate',
            'sums' => ['gross_g' => 'd.totalgweight', 'pure_g' => 'd.totalpweight', 'total_base' => 'd.total * d.exchangerate'],
            'groups' => ['supplier' => 'p.party_name', 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')"],
        ],
        'money_received' => [
            'label' => 'Money received', 'permission' => 'transaction_currency.view', 'where' => [['d.type', 2], ['d.to_party', 0]], 'currency' => true,
            'from' => ['tbl_transaction_currency', 'd'],
            'joins' => [['tbl_party as p', 'p.id', 'd.party'], ['tbl_branch as b', 'b.id', 'd.branch'], ['tbl_currency as c', 'c.id', 'd.currency'], ['tbl_account as a', 'a.id', 'd.bank_account']],
            'columns' => [
                'id' => ['d.id', null], 'ref' => ['d.transactionrefnumber', null], 'date' => ['d.date', null], 'party' => ['p.party_name', 'tbl_party.party_name'],
                'method' => ["CASE d.method WHEN 1 THEN 'Cash' WHEN 2 THEN 'Card' WHEN 3 THEN 'Zelle' WHEN 4 THEN 'Cheque' WHEN 5 THEN 'Bank Wire' WHEN 6 THEN 'PDC' ELSE '' END", null],
                'account' => ['a.name', null], 'amount' => ['d.amount', null], 'currency' => ['c.currency_abbreviation', null], 'memo' => ['d.memo', 'tbl_transaction_currency.memo'], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => 'p.party_name', 'text' => ['d.transactionrefnumber', 'd.memo'], 'amount' => 'd.amount',
            'sums' => ['amount' => 'd.amount'],
            'groups' => ['party' => 'p.party_name', 'method' => 'd.method', 'account' => 'a.name', 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')"],
        ],
        'money_paid' => [
            'label' => 'Money paid', 'permission' => 'transaction_currency.view', 'where' => [['d.type', 1], ['d.to_party', 0]], 'currency' => true,
            'from' => ['tbl_transaction_currency', 'd'],
            'joins' => [['tbl_party as p', 'p.id', 'd.party'], ['tbl_branch as b', 'b.id', 'd.branch'], ['tbl_currency as c', 'c.id', 'd.currency'], ['tbl_account as a', 'a.id', 'd.bank_account']],
            'columns' => [
                'id' => ['d.id', null], 'ref' => ['d.transactionrefnumber', null], 'date' => ['d.date', null], 'party' => ['p.party_name', 'tbl_party.party_name'],
                'method' => ["CASE d.method WHEN 1 THEN 'Cash' WHEN 2 THEN 'Card' WHEN 3 THEN 'Zelle' WHEN 4 THEN 'Cheque' WHEN 5 THEN 'Bank Wire' WHEN 6 THEN 'PDC' ELSE '' END", null],
                'account' => ['a.name', null], 'amount' => ['d.amount', null], 'currency' => ['c.currency_abbreviation', null], 'memo' => ['d.memo', 'tbl_transaction_currency.memo'], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => 'p.party_name', 'text' => ['d.transactionrefnumber', 'd.memo'], 'amount' => 'd.amount',
            'sums' => ['amount' => 'd.amount'],
            'groups' => ['party' => 'p.party_name', 'account' => 'a.name', 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')"],
        ],
        'expenses' => [
            'label' => 'Cheques / expenses', 'permission' => 'cheque.view', 'currency' => true,
            'from' => ['tbl_expense_main', 'd'],
            'joins' => [['tbl_party as p', 'p.id', 'd.party'], ['tbl_branch as b', 'b.id', 'd.branch'], ['tbl_currency as c', 'c.id', 'd.currency'], ['tbl_account as a', 'a.id', 'd.expense_account']],
            'columns' => [
                'id' => ['d.id', null], 'date' => ['d.date', null], 'expense_account' => ['a.name', null], 'payee' => ['p.party_name', 'tbl_party.party_name'],
                'before_vat' => ['d.subtotal', null], 'vat' => ['d.vat', null], 'total' => ['d.total', null], 'currency' => ['c.currency_abbreviation', null],
                'memo' => ['d.memo', 'tbl_expense_main.memo'], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => 'p.party_name', 'text' => ['d.memo', 'a.name'], 'amount' => 'd.total',
            'sums' => ['before_vat' => 'd.subtotal', 'vat' => 'd.vat', 'total' => 'd.total'],
            'groups' => ['expense_account' => 'a.name', 'payee' => 'p.party_name', 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')"],
        ],
        'journals' => [
            'label' => 'Journals', 'permission' => 'journal.view', 'currency' => true,
            'from' => ['tbl_journal', 'd'],
            'joins' => [['tbl_account as fa', 'fa.id', 'd.from_account'], ['tbl_account as ta', 'ta.id', 'd.to_account'], ['tbl_party as fp', 'fp.id', 'd.from_party'], ['tbl_party as tp', 'tp.id', 'd.to_party'], ['tbl_currency as c', 'c.id', 'd.currency'], ['tbl_branch as b', 'b.id', 'd.branch']],
            'columns' => [
                'id' => ['d.id', null], 'date' => ['d.date', null], 'from_account' => ['fa.name', null], 'from_party' => ['fp.party_name', null],
                'to_account' => ['ta.name', null], 'to_party' => ['tp.party_name', null], 'amount' => ['d.amount', null], 'currency' => ['c.currency_abbreviation', null],
                'memo' => ['d.memo', 'tbl_journal.memo'], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => "CONCAT_WS(' ', fp.party_name, tp.party_name)", 'text' => ['d.memo'], 'amount' => 'd.amount',
            'sums' => ['amount' => 'd.amount'],
            'groups' => ['from_account' => 'fa.name', 'to_account' => 'ta.name', 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')"],
        ],
        'metal_fixings' => [
            'label' => 'Metal fixings', 'permission' => 'fix_metal.view', 'currency' => true,
            'from' => ['tbl_fix_metal', 'd'],
            'joins' => [['tbl_party as p', 'p.id', 'd.party'], ['tbl_currency as c', 'c.id', 'd.currency'], ['tbl_branch as b', 'b.id', 'd.branch']],
            'columns' => [
                'id' => ['d.id', null], 'ref' => ['d.fixingrefnumber', null], 'date' => ['d.date', null], 'party' => ['p.party_name', 'tbl_party.party_name'],
                'type' => ["CASE d.type WHEN 1 THEN 'Sell' ELSE 'Buy' END", null], 'pure_g' => ['d.pweight', null], 'rate_per_g' => ['d.metalgrate', null],
                'amount' => ['d.amount', null], 'currency' => ['c.currency_abbreviation', null], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => 'p.party_name', 'text' => ['d.fixingrefnumber', 'd.memo'],
            'type' => ['d.type', ['buy' => 0, 'sell' => 1]], 'amount' => 'd.amount',
            'sums' => ['pure_g' => 'd.pweight', 'amount' => 'd.amount'],
            'groups' => ['party' => 'p.party_name', 'type' => "CASE d.type WHEN 1 THEN 'Sell' ELSE 'Buy' END", 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')"],
        ],
        'stock_pieces' => [
            'label' => 'Barcoded pieces in stock', 'permission' => 'barcode.view', 'where' => [['d.available', 0], ['d.layaway', 0]],
            'from' => ['tbl_item_barcode', 'd'],
            'joins' => [['tbl_item as i', 'i.id', 'd.item_id'], ['tbl_branch as b', 'b.id', 'd.branch'], ['tbl_location as l', 'l.id', 'd.location']],
            'columns' => [
                'barcode' => ['d.barcode', null], 'item' => ['i.item_code', null], 'karat' => ['i.karat', null], 'description' => ['d.description', null],
                'purity' => ['d.purity', null], 'gross_g' => ['d.gweight', null], 'pure_g' => ['d.pweight', null], 'location' => ['l.code', null], 'branch' => ['b.name', null],
            ],
            'branch' => 'd.branch', 'text' => ['d.barcode', 'd.description', 'i.item_code'], 'type' => ['i.karat', null],
            'sums' => ['gross_g' => 'd.gweight', 'pure_g' => 'd.pweight'],
            'groups' => ['karat' => 'i.karat', 'item' => 'i.item_code', 'branch' => 'b.name', 'location' => 'l.code'],
        ],
        'parties' => [
            'label' => 'Customers, suppliers and other parties', 'permission' => 'party.view',
            'from' => ['tbl_party', 'd'],
            'joins' => [['tbl_party_type as t', 't.id', 'd.type'], ['tbl_branch as b', 'b.id', 'd.branch'], ['tbl_currency as c', 'c.id', 'd.currency']],
            'columns' => [
                'id' => ['d.id', null], 'name' => ['d.party_name', 'tbl_party.party_name'], 'type' => ['t.name', null], 'currency' => ['c.currency_abbreviation', null],
                'nationality' => ['d.nationality', 'tbl_party.nationality'], 'trn' => ['d.trn', 'tbl_party.trn'], 'branch' => ['b.name', null],
            ],
            'branch' => 'd.branch', 'party' => 'd.party_name', 'text' => ['d.party_name', 'd.description'],
            'sums' => [],
            'groups' => ['type' => 't.name', 'nationality' => 'd.nationality', 'branch' => 'b.name'],
        ],
        'orders' => [
            'label' => 'Customer orders', 'permission' => 'order.view',
            'from' => ['tbl_order', 'd'],
            'joins' => [['tbl_party as p', 'p.id', 'd.party'], ['tbl_branch as b', 'b.id', 'd.branch']],
            'columns' => [
                'id' => ['d.id', null], 'date' => ['d.date', null], 'customer' => ['p.party_name', 'tbl_party.party_name'],
                'details' => ['d.details', 'tbl_order.details'], 'status' => ['d.status', null], 'branch' => ['b.name', null],
            ],
            'date' => 'd.date', 'branch' => 'd.branch', 'creator' => 'd.creator', 'party' => 'p.party_name', 'text' => ['d.details'],
            'sums' => [],
            'groups' => ['customer' => 'p.party_name', 'status' => 'd.status', 'branch' => 'b.name', 'month' => "DATE_FORMAT(d.date, '%Y-%m')"],
        ],
    ];

    public function name(): string
    {
        return 'list_records';
    }

    public function description(): string
    {
        $sets = [];
        foreach (self::SETS as $name => $set) {
            $sets[] = $name.' ('.$set['label'].'; columns: '.implode(', ', array_keys($set['columns'])).'; group_by: '.implode('|', array_keys($set['groups'])).')';
        }

        return 'List or summarise records of the company: '.implode('; ', $sets).'. '
            .'*_base columns are in the base currency (converted at each document\'s own rate); other amounts are in the document currency shown next to them. '
            .'Use group_by for totals per customer / month / ... — the sums are calculated by the system, never add numbers yourself. '
            .'Filters are optional (null = no filter). The full result is saved as a result id; you see the first rows and the system-calculated totals. '
            .'Balances, profit, VAT and stock values come from run_report / business_summary, not from here.';
    }

    protected function properties(): array
    {
        return [
            'records' => ['type' => 'string', 'enum' => array_keys(self::SETS)],
            ...self::periodProperties(),
            'party' => ['type' => 'string', 'description' => 'part of a party name, or a party id such as 1347; "" = any'],
            'text' => ['type' => 'string', 'description' => 'part of a reference number, memo or description; "" = any'],
            'type' => ['type' => 'string', 'description' => 'fix | unfix (documents), buy | sell (fixings), a karat such as 22K (stock_pieces); "" = any'],
            'min_amount' => ['type' => 'number', 'description' => 'only records of at least this amount; 0 = any'],
            'group_by' => ['type' => 'string', 'description' => 'one of the record set\'s group_by values; "" = one row per record'],
            'sort' => ['type' => 'string', 'enum' => ['', 'newest', 'oldest', 'largest', 'smallest'], 'description' => '"" = newest (largest for group_by)'],
            'limit' => ['type' => 'integer', 'description' => 'rows to keep; 0 = 500 (reports print all kept rows)'],
        ];
    }

    public function status(array $input): string
    {
        $set = self::SETS[$input['records'] ?? ''] ?? null;

        return 'Listing '.mb_strtolower($set['label'] ?? 'records').'…';
    }

    public function run(array $input, ToolContext $context): string
    {
        $name = (string) ($input['records'] ?? '');
        $set = self::SETS[$name] ?? throw new RuntimeException("Unknown record set \"$name\".");

        if (! LegacyAccess::can($set['permission'])) {
            throw new RuntimeException("This user's role may not see {$set['label']} (permission {$set['permission']}). Tell the user to ask an admin for it.");
        }

        [$table, $alias] = $set['from'];
        $query = DB::table($table.' as '.$alias);
        foreach ($set['joins'] as [$join, $first, $second]) {
            $query->leftJoin($join, $first, '=', $second);
        }
        foreach ($set['where'] ?? [] as [$column, $value]) {
            $query->where($column, $value);
        }

        // isolation: the user's branch, and their own documents unless they may see everyone's
        $branch = $context->branch(isset($input['branch']) ? (int) $input['branch'] : null);
        if ($branch !== null) {
            $query->where($set['branch'], $branch);
        }
        if (isset($set['creator']) && ! Legacy::seesAllUsers()) {
            $query->where($set['creator'], Legacy::userId());
        }

        $period = null;
        if (isset($set['date'])) {
            $period = $context->period($input['from'] ?? null, $input['to'] ?? null);
            $query->whereBetween($set['date'], $period);
        }
        if (filled($input['party'] ?? null) && isset($set['party'])) {
            $party = trim((string) $input['party']);
            if (preg_match('/^#?\s*(\d+)$/', $party, $m)) {
                // a party id (tbl_party.id) — tells apart parties that share a name
                $query->where(function (Builder $q) use ($set, $m) {
                    foreach (self::partyIdColumns($set) as $column) {
                        $q->orWhere($column, (int) $m[1]);
                    }
                });
            } else {
                $query->whereRaw($set['party'].' LIKE ?', ['%'.self::like($party).'%']);
            }
        }
        if (filled($input['text'] ?? null)) {
            $like = '%'.self::like((string) $input['text']).'%';
            $query->where(function (Builder $q) use ($set, $like) {
                foreach ($set['text'] as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }
        if (filled($input['type'] ?? null) && isset($set['type'])) {
            [$column, $values] = $set['type'];
            $type = mb_strtolower(trim((string) $input['type']));
            if ($values === null) {
                $query->where($column, strtoupper($type));
            } elseif (array_key_exists($type, $values)) {
                $query->where($column, $values[$type]);
            } else {
                throw new RuntimeException('type must be one of: '.implode(', ', array_keys($values)).'.');
            }
        }
        if ((float) ($input['min_amount'] ?? 0) > 0 && isset($set['amount'])) {
            $query->whereRaw($set['amount'].' >= ?', [(float) $input['min_amount']]);
        }

        if (filled($input['sort'] ?? null) && ! in_array($input['sort'], ['newest', 'oldest', 'largest', 'smallest'], true)) {
            throw new RuntimeException('sort must be one of: newest, oldest, largest, smallest.');
        }
        $limit = max(1, min((int) ($input['limit'] ?? 0) ?: 500, (int) config('ai.limits.max_rows')));
        $groupBy = $input['group_by'] ?? null;
        $blocked = Blocklist::make();

        if (filled($groupBy)) {
            $groupSql = $set['groups'][$groupBy] ?? throw new RuntimeException("group_by for $name must be one of: ".implode(', ', array_keys($set['groups'])).'.');
            $select = ["$groupSql AS `$groupBy`"];
            $groups = [$groupSql];
            if ($set['currency'] ?? false) {
                $select[] = 'c.currency_abbreviation AS `currency`';
                $groups[] = 'c.currency_abbreviation';
            }
            $select[] = 'COUNT(*) AS `records`';
            foreach ($set['sums'] as $sumAlias => $sql) {
                $select[] = "ROUND(SUM($sql), 3) AS `$sumAlias`";
            }
            $query->selectRaw(implode(', ', $select))->groupByRaw(implode(', ', $groups));
            $sortKey = array_key_last($set['sums']) ?? 'records';
            match ($input['sort'] ?? null) {
                'smallest' => $query->orderBy($sortKey),
                'newest', 'oldest' => $query->orderByRaw($groupSql.(($input['sort'] ?? '') === 'newest' ? ' DESC' : ' ASC')),
                default => $query->orderByDesc($sortKey),
            };
        } else {
            $select = [];
            foreach ($set['columns'] as $columnAlias => [$sql, $source]) {
                if ($source !== null && $blocked->columnBlocked(...explode('.', $source, 2))) {
                    continue;
                }
                $select[] = (str_contains($sql, ' ') ? 'ROUND('.$sql.', 3)' : $sql)." AS `$columnAlias`";
            }
            $query->selectRaw(implode(', ', $select));
            match ($input['sort'] ?? null) {
                'oldest' => isset($set['date']) ? $query->orderBy($set['date']) : $query->orderBy($set['from'][1].'.id'),
                'largest' => isset($set['amount']) ? $query->orderByRaw($set['amount'].' DESC') : $query->orderByDesc($set['from'][1].'.id'),
                'smallest' => isset($set['amount']) ? $query->orderByRaw($set['amount'].' ASC') : $query->orderBy($set['from'][1].'.id'),
                default => isset($set['date']) ? $query->orderByDesc($set['date']) : $query->orderByDesc($set['from'][1].'.id'),
            };
        }

        $found = $query->limit($limit + 1)->get();
        $columns = $found->isNotEmpty() ? array_keys((array) $found->first()) : [];
        $rows = $found->map(fn ($r) => array_values((array) $r))->all();
        $truncated = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        $title = $set['label'].($groupBy ? ' by '.$groupBy : '').($period ? ' '.$period[0].' to '.$period[1] : '')
            .($branch !== null ? ' (branch '.fetchbranchname($branch).')' : '');
        $result = $context->results->put($title, 'list:'.$name, $columns, $rows, $truncated);

        return ResultStore::preview($result);
    }

    /**
     * The tbl_party.id column(s) behind a set's party filter: "p.party_name" → p.id, the parties set's
     * own d.id, both ends of a metal transfer (fp / tp).
     *
     * @return array<int, string>
     */
    private static function partyIdColumns(array $set): array
    {
        preg_match_all('/\b([a-z]+)\.party_name\b/', $set['party'], $m);

        return array_map(fn ($alias) => $alias.'.id', $m[1]);
    }

    private static function like(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_substr(trim($value), 0, 100));
    }
}
