<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Registry of every permission a role can be given (the role form shows them, LegacyAccess::can()
 * checks them). They are stored one row per permission in tbl_role_permission:
 *
 *  - resource actions   "<subject>.<action>"  e.g. invoice.print, cheque.delete
 *  - other pages        "page.<legacy page>"  e.g. page.dailyreport (reports, settings, Shopify ...)
 *  - special            see SPECIAL           e.g. documents.all_users
 *
 * Each resource action lists the legacy pages it opens. When a role is saved, tbl_role.allowedurls is
 * rewritten from its permissions ("viewinvoices.php,invoice.php,..."), so every check that still
 * reads allowedurls (the allowed.url middleware, LegacyAccess::allows(), the print controllers)
 * follows the new permissions without being changed.
 *
 * Role 1 (Admin) is the super admin: it has every permission and is never stored.
 */
class Permissions
{
    public const ACTIONS = [
        'view' => 'View',
        'create' => 'Create',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'print' => 'Print',
        // Metal Revaluation step 7: applying a draft to stock is its own authority.
        'approve' => 'Approve & Post',
    ];

    /** Non-admin roles only see / print the documents they created, unless they have this. */
    public const ALL_USERS = 'documents.all_users';

    /** AI Assistant: sees the AI cost of every user on the AI Usage page (without it: only their own). */
    public const AI_USAGE_ALL = 'ai.usage_all';

    /** FTA plan R1.1: may give a line of an invoice / return / bill another tax code than the rules (TaxCodeOverride). */
    public const TAX_CODE_OVERRIDE = TaxCodeOverride::PERMISSION;

    /** E-invoicing register: may post a tax document (final for everyone; App\Services\EInvoice\PostingService). */
    public const EINVOICE_POST = 'einvoice_post';

    /** E-invoicing W3: may match / ignore / upload / fetch received supplier e-invoices (App\Services\EInvoice\Inbound\InboundMatcher). */
    public const EINVOICE_INBOUND = 'einvoice_inbound';

    public const SPECIAL = [
        self::ALL_USERS => 'Documents of all users — list and print invoices, bills, layaways and transactions entered by every user (without it: only the user\'s own)',
        self::TAX_CODE_OVERRIDE => 'Tax codes: change the tax code of a line — pick another code than the VAT rules for one line of an invoice, sales return, bill or purchase return, with a reason (audited)',
        self::EINVOICE_POST => 'Post tax documents — post invoices, debit notes, bills, expenses, credit notes and debit notes for e-invoicing. Posting is final: nobody, administrators included, can edit, delete, void or unpost a posted document',
        self::EINVOICE_INBOUND => 'Manage received e-invoices — fetch and upload supplier e-invoices, match them to bills, expenses and purchase returns (self-billed ones from customers to sales invoices and sales returns), create those from them, ignore and restore them (viewing them needs only the VAT reports)',
        self::AI_USAGE_ALL => 'AI Assistant: costs of all users — the AI Usage page shows every user\'s spending (without it: only the user\'s own)',
    ];

    /**
     * subject => [label, sidebar group, [action => legacy pages (without ".php") the action opens]].
     * An action without pages is a button inside the panel (delete, print sheet, modal forms).
     * Ordered like the sidebar (AdminPanelProvider::GROUPS).
     */
    public const RESOURCES = [
        'position' => ['Positions', 'Trading', [
            'view' => ['viewpositions', 'closedpositions'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'scheme' => ['Schemes', 'Scheme', [
            'view' => ['viewschemes', 'schemeparticipants', 'schemeparticipantdetail'],
            'create' => ['createscheme'],
            'edit' => [],
            'delete' => [],
        ]],
        'loan' => ['Loans', 'Loan', [
            'view' => ['viewloans', 'viewloanrepayments', 'closedloans'],
            'create' => ['enterloan'],
            'edit' => ['editloan'],
            'delete' => [],
        ]],
        'invoice' => ['Invoices', 'Metal Sales', [
            'view' => ['viewinvoices', 'viewinvoice', 'viewinvoice1'],
            'create' => ['createinvoice', 'createinvoice1', 'createinvoice2', 'createinvoicewholesale'],
            'edit' => ['editinvoice', 'editinvoice1', 'editinvoice2'],
            'delete' => [],
            'print' => ['invoice', 'invoice1', 'invoice2', 'hedgevoucher'],
        ]],
        'sales_return' => ['Sales Return Credit Notes', 'Sales Return Credit Notes', [
            'view' => ['viewsalesreturns', 'viewsalesreturn'],
            'create' => ['entersalesreturn', 'entersalesreturn1', 'entersalesreturn2'],
            'edit' => ['editsalesreturn'],
            'delete' => [],
            'print' => [],
        ]],
        'bill' => ['Bills', 'Metal Purchases', [
            'view' => ['viewbills', 'viewbill', 'viewbillwholesale'],
            'create' => ['enterbill', 'enterbill1', 'enterbillwholesale'],
            'edit' => ['editbill', 'editbillwholesale'],
            'delete' => [],
            'print' => ['bill', 'billremovedpart', 'billhedgevoucher'],
        ]],
        'layaway' => ['Layaways', 'Metal Layaway', [
            'view' => ['viewlayaways', 'viewlayawaypayments'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'purchase_return' => ['Purchase Return Debit Notes', 'Purchase Return Debit Notes', [
            'view' => ['viewpurchasereturns', 'viewpurchasereturn'],
            'create' => ['enterpurchasereturn'],
            'edit' => ['editpurchasereturn'],
            'delete' => [],
            'print' => [],
        ]],
        'transfer_metal' => ['Metal Transfers', 'Metal Transfers', [
            'view' => ['viewtransfersmt'],
            'create' => [],
            'delete' => [],
        ]],
        'exchange_metal' => ['Metal Exchanges', 'Metal Exchanges', [
            'view' => ['viewexchangesem', 'viewexchangemetal'],
            'create' => ['exchangemetal'],
            'edit' => ['editexchangemetal'],
            'delete' => [],
        ]],
        'metal_revaluation' => ['Metal Revaluations', 'Metal Revaluations', [
            'view' => ['viewmetalrevaluations', 'viewmetalrevaluation'],
            'create' => ['metalrevaluation', 'metalrevaluationnonbarcode'],
            // a draft is edited / deleted in place; a POSTED revaluation is immutable and is
            // corrected by entering a new one, so these two only ever reach a draft
            'edit' => [],
            'delete' => [],
            'approve' => [],
            'print' => ['metalrevaluationreport'],
        ]],
        'location' => ['Locations', 'Inventory Locations', [
            'view' => ['viewlocations', 'viewlocations1'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'item' => ['Items', 'Metal Items', [
            'view' => ['viewitems', 'viewnonbarcodes'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'item_category' => ['Item Categories', 'Metal Items', [
            'view' => ['viewitemcategories'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'vat_code' => ['VAT Codes', 'VAT Codes', [
            'view' => ['viewvatcodes'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'fix_metal' => ['Fixings', 'Metal Fixings', [
            'view' => ['viewfixings', 'viewfixing'],
            'create' => ['fixmetal'],
            'edit' => ['editfixing'],
            'delete' => [],
            // the Sales / Purchase Fixing Hedge Voucher (/fixinghedgevoucher, /admin/print/hedge-voucher/...)
            'print' => [],
        ]],
        // Purchase Fixing voucher (new, WinGold Next inspired; no legacy file)
        'purchase_fixing' => ['Fixings & Premium', 'Metal Fixings', [
            'view' => ['viewpurchasefixings', 'viewpurchasefixing'],
            'create' => ['purchasefixing'],
            'edit' => ['editpurchasefixing'],
            'delete' => [],
            // the A4 voucher print (/purchasefixingprint)
            'print' => ['purchasefixingprint'],
        ]],
        // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
        // 'sold_metal_fixing' => ['Sales Fixings', 'Metal Fixings', [
        //     'view' => ['salesfixings', 'salesfixings1', 'salesfixing2', 'salesfixings3'],
        //     'create' => [],
        //     'delete' => [],
        // ]],
        'barcode' => ['Barcodes', 'Metal Barcodes', [
            'view' => ['viewbarcodes'],
            'print' => ['barcodeitemsshow', 'barcodeitemsshow1'],
        ]],
        'metal_stocktaking' => ['Stocktakings', 'Metal Stocktakings', [
            'view' => ['viewstocktakings', 'viewstocktaking'],
            'create' => ['newstocktaking'],
            'edit' => ['editstocktaking'],
            'delete' => [],
        ]],
        'transaction_metal' => ['Metal Transactions', 'Metal Transactions', [
            'view' => ['viewtransactionsm', 'viewtransactionm'],
            'create' => ['entertransactionm'],
            'edit' => ['edittransactionm'],
            'delete' => [],
            'print' => ['voucherm'],
        ]],
        'transaction_currency' => ['Currency Transactions', 'Currency Transactions', [
            'view' => ['viewtransactionsc', 'viewtransactionsc1', 'viewtransactionc'],
            'create' => ['entertransactionc'],
            'edit' => ['edittransactionc'],
            'delete' => [],
            'print' => ['voucherc'],
        ]],
        'order' => ['Orders', 'Orders', [
            'view' => ['vieworders'],
            'create' => ['enterorder'],
            'edit' => ['editorder'],
            'delete' => [],
        ]],
        'bank_transfer' => ['Bank Transfers', 'Bank Transfers', [
            'view' => ['viewtransfersbt', 'viewtransferbt'],
            'create' => ['entertransferbt'],
            'edit' => ['edittransferbt'],
            'delete' => [],
            // the printable voucher (/banktransferprint, /admin/print/bank-transfer/{id})
            'print' => ['banktransferprint'],
        ]],
        'reminder' => ['Reminders', 'Reminders', [
            'view' => ['viewreminders'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'party' => ['Parties', 'Parties', [
            'view' => ['viewparties'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'party_type' => ['Party Types', 'Parties', [
            'view' => ['viewpartytypes'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'cheque' => ['Cheques', 'Cheques', [
            'view' => ['viewexpenses', 'viewexpenses1', 'viewexpense', 'viewexpense1'],
            'create' => ['enterexpense', 'enterexpense1'],
            'edit' => ['editexpense', 'editexpense1'],
            'delete' => [],
            // the printable voucher (/chequeprint, /admin/print/cheque/{id})
            'print' => ['chequeprint'],
        ]],
        // Income Debit / Credit (App\Support\IncomeDocument): the printable Tax Invoice / Credit Note (/incomeprint, /admin/print/income/{id})
        'income' => ['Income Debit / Credit', 'Cheques', [
            'view' => ['viewincomes', 'viewincome'],
            'create' => ['enterincome'],
            'edit' => ['editincome'],
            'delete' => [],
            'print' => ['incomeprint'],
        ]],
        'journal' => ['Journals', 'Journals', [
            'view' => ['viewjournals', 'viewjournal'],
            'create' => ['enterjournal'],
            'edit' => ['editjournal'],
            'delete' => [],
            // the printable journal voucher (/journalprint, /admin/print/journal/{id})
            'print' => ['journalprint'],
        ]],
        'opening' => ['Metal Openings', 'Openings', [
            'view' => ['viewopeningsm', 'viewopening'],
            'create' => ['openmetal'],
            'edit' => ['editopening'],
            'delete' => [],
            // the Purchase / Sales Fixing Hedge Voucher of a hedged opening
            'print' => [],
        ]],
        'account' => ['Accounts & Sub Accounts', 'Accounts', [
            'view' => ['viewaccounts'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'user' => ['Users', 'Users', [
            'view' => ['viewusers'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'salesman' => ['Salesmen', 'Users', [
            'view' => ['viewsalesmen'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'branch' => ['Branches', 'Settings', [
            'view' => ['viewbranches'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'metal_type' => ['Metal Types', 'Settings', [
            'view' => ['viewmetaltypes'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'currency' => ['Currencies', 'Settings', [
            'view' => ['viewcurrencies'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
        'field' => ['Shopify Fields', 'Shopify', [
            'view' => ['viewfields'],
            'create' => [],
            'edit' => [],
            'delete' => [],
        ]],
    ];

    /**
     * Legacy role 2 (Salesman) could open these lists but the buttons were disabled for it; the
     * migration does not grant them when it converts the old allowedurls (see seedFromLegacyPages()).
     */
    public const SALESMAN_DENIED = [
        'invoice.delete', 'party.edit', 'party.delete',
        'purchase_return.edit', 'purchase_return.delete',
    ];

    /**
     * Classic UI modal forms (modals/<name>.php): the element id their buttons open and the permission
     * their POST handler (/modals/<name>, EnsureModalPermission) needs. Modals not listed (own
     * password / picture, attachments, Shopify details) stay open to every logged-in user.
     */
    public const MODALS = [
        'modaladdaccount' => ['addaccountmodal', 'account.create'],
        'modaladdsubaccount' => ['addsubaccountmodal', 'account.create'],
        'modaleditaccount' => ['editaccountmodal', 'account.edit'],
        'modaleditaccountopening' => ['editaccountopeningmodal', 'account.edit'],
        'modaladdbranch' => ['addbranchmodal', 'branch.create'],
        'modaleditbranch' => ['editbranchmodal', 'branch.edit'],
        'modaladdcurrency' => ['addcurrencymodal', 'currency.create'],
        'modaleditcurrency' => ['editcurrencymodal', 'currency.edit'],
        'modaladdfield' => ['addfieldmodal', 'field.create'],
        'modaleditfield' => ['editfieldmodal', 'field.edit'],
        'modaladditem' => ['additemmodal', 'item.create'],
        'modaledititem' => ['edititemmodal', 'item.edit'],
        'modaladditemcategory' => ['additemcategorymodal', 'item_category.create'],
        'modaledititemcategory' => ['edititemcategorymodal', 'item_category.edit'],
        'modaladdmetaltype' => ['addmetaltypemodal', 'metal_type.create'],
        'modaleditmetaltype' => ['editmetaltypemodal', 'metal_type.edit'],
        'modaladdvatcode' => ['addvatcodemodal', 'vat_code.create'],
        'modaleditvatcode' => ['editvatcodemodal', 'vat_code.edit'],
        'modaladdlocation' => ['addlocationmodal', 'location.create'],
        'modaleditlocation' => ['editlocationmodal', 'location.edit'],
        'modalchangelocation' => ['changelocationmodal', 'location.edit'],
        'modalchecklocation' => ['checklocationmodal', 'location.edit'],
        'modaladdparty' => ['addpartymodal', 'party.create'],
        'modaladdparty1' => ['addpartymodal', 'party.create'],
        'modaleditparty' => ['editpartymodal', 'party.edit'],
        'modaladdpartytype' => ['addpartytypemodal', 'party_type.create'],
        'modaleditpartytype' => ['editpartytypemodal', 'party_type.edit'],
        'modaleditpartyopening' => ['editpartyopeningmodal', 'party.edit'],
        'modaladdreminder' => ['addremindermodal', 'reminder.create'],
        'modaleditreminder' => ['editremindermodal', 'reminder.edit'],
        'modaladdschemepayment' => ['receivepaymentmodal', 'scheme.edit'],
        'modaladduser' => ['addusermodal', 'user.create'],
        'modaledituser' => ['editusermodal', 'user.edit'],
        'modalgeneratepassword' => ['generatepasswordmodal', 'user.edit'],
        'modaladdsalesman' => ['addsalesmanmodal', 'salesman.create'],
        'modaleditsalesman' => ['editsalesmanmodal', 'salesman.edit'],
        'modalenterlayaway' => ['enterlayawaymodal', 'layaway.create'],
        'modalenterlayawaypayment' => ['enterlayawaypaymentmodal', 'layaway.edit'],
        'modalenterloanrepayment' => ['enterloanrepaymentmodal', 'loan.edit'],
        'modalcloseloan' => ['closeloanmodal', 'loan.edit'],
        'modalopenposition' => ['openpositionmodal', 'position.create'],
        'modalcloseposition' => ['closepositionmodal', 'position.edit'],
        // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
        // 'modalsalesfixing' => ['salesfixingmodal', 'sold_metal_fixing.create'],
        'modaltransfermetal' => ['transfermetlamodal', 'transfer_metal.create'],
        'modaltransfermetalmultiple' => ['transfermetalmultiplemodal', 'transfer_metal.create'],
    ];

    /** Classic pages that show a resource's records without being one of its permission pages. */
    public const PAGE_SUBJECTS = [
        'partyopenings' => 'party',
        'accountopenings' => 'account',
        'viewchecksbylocation' => 'location',
        'viewitemsbylocation' => 'location',
    ];

    /** Role management (classic UI): admin only, never offered as a page permission. */
    public const ADMIN_ONLY_PAGES = ['viewroles', 'editrole'];

    public const PAGE_PREFIX = 'page.';

    public static function key(string $subject, string $action): string
    {
        return $subject.'.'.$action;
    }

    /**
     * The resource whose records a classic page lists or shows (its "view" pages, plus PAGE_SUBJECTS),
     * or null for entry forms, reports and settings. The layout disables that resource's Edit / Delete /
     * Print buttons the role does not have on these pages.
     */
    public static function viewSubjectOf(string $page): ?string
    {
        foreach (self::RESOURCES as $subject => [, , $actions]) {
            if (in_array($page, $actions['view'] ?? [], true)) {
                return $subject;
            }
        }

        return self::PAGE_SUBJECTS[$page] ?? null;
    }

    /**
     * Where a role without a hard-wired landing page starts in the classic UI: the daily report, else
     * the first list it may open (sidebar order), else null.
     */
    public static function landingPage(): ?string
    {
        $candidates = ['dailyreport'];
        foreach (self::RESOURCES as [, , $actions]) {
            if (isset($actions['view'][0])) {
                $candidates[] = $actions['view'][0];
            }
        }

        foreach ($candidates as $page) {
            if (LegacyAccess::allows($page)) {
                return $page;
            }
        }

        return null;
    }

    /**
     * Role form state (both UIs) -> permission names.
     *
     * @param  array{resources?: array<string, array<string>>, pages?: array<string>, special?: array<string>}  $data
     * @return array<string>
     */
    public static function fromForm(array $data): array
    {
        $permissions = [];
        foreach ((array) ($data['resources'] ?? []) as $subject => $actions) {
            foreach ((array) $actions as $action) {
                $permissions[] = self::key((string) $subject, (string) $action);
            }
        }

        return [...$permissions, ...array_values((array) ($data['pages'] ?? [])), ...array_values((array) ($data['special'] ?? []))];
    }

    /**
     * Permission names -> role form state.
     *
     * @param  array<string>  $permissions
     * @return array{resources: array<string, array<string>>, pages: array<string>, special: array<string>}
     */
    public static function toForm(array $permissions): array
    {
        $resources = array_fill_keys(array_keys(self::RESOURCES), []);
        $pages = [];
        $special = [];

        foreach ($permissions as $permission) {
            if (isset(self::SPECIAL[$permission])) {
                $special[] = $permission;
            } elseif (str_starts_with($permission, self::PAGE_PREFIX)) {
                $pages[] = $permission;
            } else {
                [$subject, $action] = array_pad(explode('.', $permission, 2), 2, '');
                if (isset($resources[$subject])) {
                    $resources[$subject][] = $action;
                }
            }
        }

        return ['resources' => $resources, 'pages' => $pages, 'special' => $special];
    }

    /**
     * Short description of a role's permissions: "Invoices: View, Print", "3 other page(s)", ...
     *
     * @param  array<string>  $permissions
     * @return array<string>
     */
    public static function summary(array $permissions): array
    {
        $form = self::toForm($permissions);
        $out = [];

        foreach ($form['resources'] as $subject => $actions) {
            if ($actions !== []) {
                $labels = array_intersect_key(self::ACTIONS, array_flip($actions));
                $out[] = self::RESOURCES[$subject][0].': '.implode(', ', $labels);
            }
        }
        if ($form['pages'] !== []) {
            $out[] = count($form['pages']).' other page(s)';
        }
        if (in_array(self::ALL_USERS, $form['special'], true)) {
            $out[] = 'Documents of all users';
        }

        return $out ?: ['Nothing'];
    }

    /**
     * Page permission options of the role form, plus any stored page that no longer has a route
     * (so saving the role does not drop it silently).
     *
     * @param  array<string>  $stored
     * @return array<string, string>
     */
    public static function pageOptions(array $stored = []): array
    {
        $options = self::pagePermissions();

        foreach ($stored as $permission) {
            if (str_starts_with($permission, self::PAGE_PREFIX) && ! isset($options[$permission])) {
                $options[$permission] = substr($permission, strlen(self::PAGE_PREFIX)).' (no route)';
            }
        }

        return $options;
    }

    /** @return array<string, string> action => label, for one subject */
    public static function actionsOf(string $subject): array
    {
        return array_intersect_key(self::ACTIONS, self::RESOURCES[$subject][2] ?? []);
    }

    /** @return array<string> every "<subject>.<action>" */
    public static function resourcePermissions(): array
    {
        $out = [];
        foreach (self::RESOURCES as $subject => [, , $actions]) {
            foreach (array_keys($actions) as $action) {
                $out[] = self::key($subject, $action);
            }
        }

        return $out;
    }

    /** @return array<string, string> legacy page => the resource permission that opens it */
    public static function claimedPages(): array
    {
        $out = [];
        foreach (self::RESOURCES as $subject => [, , $actions]) {
            foreach ($actions as $action => $pages) {
                foreach ($pages as $page) {
                    $out[$page] = self::key($subject, $action);
                }
            }
        }

        return $out;
    }

    /**
     * The legacy pages that no resource action covers (reports, settings, Shopify ...), from the
     * GET routes of the allowed.url group in routes/web.php.
     *
     * @return array<string, string> "page.<name>" => "<name>"
     */
    public static function pagePermissions(): array
    {
        static $options = null;

        if ($options !== null) {
            return $options;
        }

        $claimed = self::claimedPages();
        $options = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if (! $name || isset($claimed[$name]) || in_array($name, self::ADMIN_ONLY_PAGES, true) || ! in_array('GET', $route->methods(), true)) {
                continue;
            }
            if (! in_array('allowed.url', $route->gatherMiddleware(), true)) {
                continue;
            }
            $options[self::PAGE_PREFIX.$name] = $name;
        }

        ksort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    /** @return array<string> every legacy page name behind the allowed.url middleware */
    public static function allPages(): array
    {
        return array_values(array_unique([
            ...array_keys(self::claimedPages()),
            ...array_values(self::pagePermissions()),
            ...self::ADMIN_ONLY_PAGES,
        ]));
    }

    /** True for anything the role form can store. */
    public static function exists(string $permission): bool
    {
        if (isset(self::SPECIAL[$permission]) || str_starts_with($permission, self::PAGE_PREFIX)) {
            return true;
        }

        [$subject, $action] = array_pad(explode('.', $permission, 2), 2, '');

        return isset(self::RESOURCES[$subject][2][$action]);
    }

    /**
     * The tbl_role.allowedurls value for a set of permissions ("a.php,b.php").
     *
     * @param  array<string>  $permissions
     */
    public static function allowedUrlsFor(array $permissions): string
    {
        $pages = [];
        foreach ($permissions as $permission) {
            if (str_starts_with($permission, self::PAGE_PREFIX)) {
                $pages[] = substr($permission, strlen(self::PAGE_PREFIX));

                continue;
            }
            [$subject, $action] = array_pad(explode('.', $permission, 2), 2, '');
            foreach (self::RESOURCES[$subject][2][$action] ?? [] as $page) {
                $pages[] = $page;
            }
        }

        $pages = array_values(array_unique($pages));
        sort($pages, SORT_NATURAL);

        return implode(',', array_map(fn ($p) => $p.'.php', $pages));
    }

    /**
     * Permissions equivalent to a legacy allowedurls list, used once to convert the existing roles:
     *
     *  - an action is granted when the role could open one of its pages;
     *  - an action without pages (delete, edit / create through a modal, print sheets that had no
     *    page of their own) was available to everyone who could open the list, so it follows "view";
     *  - Salesman (role 2) does not get SALESMAN_DENIED, which the legacy lists disabled for it;
     *  - every other page becomes "page.<name>".
     *
     * @param  array<string>  $pages  legacy page names, with or without ".php"
     * @return array<string>
     */
    public static function seedFromLegacyPages(array $pages, int $roleId): array
    {
        $pages = array_flip(array_filter(array_map(fn ($p) => preg_replace('/\.php$/', '', trim((string) $p)), $pages)));
        $claimed = self::claimedPages();
        $granted = [];

        foreach (self::RESOURCES as $subject => [, , $actions]) {
            $canView = (bool) array_intersect_key(array_flip($actions['view'] ?? []), $pages);

            foreach ($actions as $action => $actionPages) {
                $has = $actionPages === []
                    ? $canView
                    : (bool) array_intersect_key(array_flip($actionPages), $pages);

                if ($has) {
                    $granted[] = self::key($subject, $action);
                }
            }
        }

        if ($roleId === 2) {
            $granted = array_diff($granted, self::SALESMAN_DENIED);
        }

        foreach (array_keys($pages) as $page) {
            if (! isset($claimed[$page]) && $page !== '' && $page !== 'all') {
                $granted[] = self::PAGE_PREFIX.$page;
            }
        }

        return array_values(array_unique($granted));
    }
}
