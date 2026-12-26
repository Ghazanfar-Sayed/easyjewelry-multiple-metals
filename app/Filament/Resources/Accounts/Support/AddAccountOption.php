<?php

namespace App\Filament\Resources\Accounts\Support;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Schemas\AccountForm;
use App\Models\Account;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The "+" of an account select on a cheque form (AddPartyOption's twin): the Add Account form in a
 * modal, and the new account selected on the document, for roles with account.create.
 *
 * The select lists the accounts of the document's branch and currency on one side of the cheque:
 * the Bank ($accountType 1: bank-like accounts) or a line's Account (2: expense / income accounts).
 * The new account is made of that type (the Bank select: Bank or Cash, as the user chooses), in the
 * document's branch and currency — on the edit page, which has no branch field, the cheque's own
 * branch — or it would not show in the select's list.
 *
 * $root is the state path of the document fields seen from the select: '' at the top of the form,
 * '../../' from inside the lines repeater (the same root the select's options() closure uses).
 *
 * With $hint the select also says so underneath (for the roles that see the "+"). It is the select's
 * helper text, so a helperText() set after this replaces it.
 */
class AddAccountOption
{
    public const HINT = 'Not in the list? Click + to add a new account right here.';

    public static function on(Select $select, int $accountType, bool $hint = false, string $root = ''): Select
    {
        if ($hint) {
            $select->helperText(fn (): ?string => AccountResource::permits('create') ? self::HINT : null);
        }

        return $select
            ->createOptionModalHeading('Add Account')
            // a string model: no record, or the $record of AccountForm would be the cheque on an edit page
            ->createOptionForm(fn (Schema $schema, Get $get, ?Model $record): Schema => self::form(
                $schema,
                $accountType,
                self::branch($get, $root, $record),
                self::currency($get, $root),
            ))
            ->createOptionUsing(fn (array $data, Schema $schema, Get $get, ?Model $record): int => self::create(
                $data,
                $accountType,
                self::branch($get, $root, $record),
                self::currency($get, $root),
                $schema,
            ))
            ->createOptionAction(fn (Action $action, Get $get, ?Model $record): Action => $action
                ->tooltip(self::branch($get, $root, $record) === null ? 'Choose the branch first' : 'Add Account')
                ->modalWidth(Width::FourExtraLarge)
                ->visible(AccountResource::permits('create'))
                ->disabled(self::branch($get, $root, $record) === null));
    }

    /** The Add Account form with the document's type, branch and currency filled in and locked. */
    protected static function form(Schema $schema, int $accountType, ?int $branch, ?int $currency): Schema
    {
        $schema = AccountForm::configure($schema->model(Account::class)->operation('create'));

        // the inputs sit in the form's grid (App\Filament\Support\FormGrid)
        foreach ($schema->getFlatComponents(withActions: false, withHidden: true) as $component) {
            if (! $component instanceof Select) {
                continue;
            }

            match ($component->getName()) {
                // the money side of a cheque is a Bank or a Cash account: the user picks which
                'type' => count(self::types($accountType)) > 1
                    ? $component->default($accountType)->options(fn (): array => self::typeOptions($accountType))
                    // locked but dehydrated, so the save and the unique-name rule still see them
                    : $component->default($accountType)->disabled()->dehydrated(),
                'branch' => $component->default($branch)->disabled()->dehydrated(),
                'currency' => $component->default($currency)->disabled()->dehydrated(),
                // the detail types of the account's type only
                'subaccount' => $component->options(fn (Get $get): array => AccountResource::subAccountOptions(self::type($get('type'), $accountType))),
                default => null,
            };
        }

        return $schema;
    }

    /** The account types the "+" of that select may add. @return list<int> */
    protected static function types(int $accountType): array
    {
        return $accountType === Account::BANK ? Account::MONEY_TYPES : [$accountType];
    }

    /** @return array<int, string> */
    protected static function typeOptions(int $accountType): array
    {
        $options = [];
        foreach (self::types($accountType) as $type) {
            $options[$type] = accounttypename($type);
        }

        return $options;
    }

    /** The chosen type when the select may add it, else the select's own. */
    protected static function type(mixed $chosen, int $accountType): int
    {
        return in_array((int) $chosen, self::types($accountType), true) ? (int) $chosen : $accountType;
    }

    /** @return int the new account's id */
    protected static function create(array $data, int $accountType, ?int $branch, ?int $currency, Schema $schema): int
    {
        abort_unless(AccountResource::permits('create'), 403);

        // the locked fields are dehydrated, but the account must land in this type / branch /
        // currency whatever was posted, or the document's select would not list it
        $data['type'] = self::type($data['type'] ?? null, $accountType);
        $data['branch'] = $branch;
        $data['currency'] = $currency;

        // the mapping of the Add Account page (CreateAccount::mutateFormDataBeforeCreate)
        $columns = AccountResource::applyParentCategory($data);

        // the form's unique rule stops a duplicate; this one came in between
        $duplicate = Account::where('name', (string) ($columns['name'] ?? ''))
            ->where('type', $columns['type'])
            ->where('parentcategory', $columns['parentcategory'])
            ->where('currency', $columns['currency'])
            ->where('branch', $columns['branch'])
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages([$schema->getStatePath().'.name' => 'Duplicate Account']);
        }

        return (int) Account::create(AccountResource::applyOpening($columns, Legacy::userId()))->id;
    }

    /** The document's branch: the chosen one on create, the cheque's own on edit (the edit form has no branch field). */
    protected static function branch(Get $get, string $root, ?Model $record): ?int
    {
        $branch = (int) ($get($root.'branch') ?? 0) ?: (int) ($record?->branch ?? 0);

        return $branch > 0 ? $branch : null;
    }

    /** The document's currency (disabled but dehydrated on edit, so it is always in the state). */
    protected static function currency(Get $get, string $root): ?int
    {
        $currency = (int) ($get($root.'currency') ?? 0);

        return $currency > 0 ? $currency : null;
    }
}
