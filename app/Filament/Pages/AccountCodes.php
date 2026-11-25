<?php

namespace App\Filament\Pages;

use App\Support\AccountCodes as Codes;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * "Accounts > Account Numbers" (FTA plan R1.4; QuickBooks "Use account numbers"): the numbers of the
 * accounts no table holds (VAT Payable, Sales — Metal …, the party control accounts and Shareholders),
 * which an administrator may change, and "Number accounts": a suggested number for every chart
 * account without one, by account type, that the user confirms — nothing is numbered silently.
 * The page opens with "viewaccounts"; numbering accounts needs the right to edit accounts
 * (account.edit, as the Edit Account form): without it the page is read-only.
 * The classic page /accountcodes does the same (App\Support\AccountCodes holds the rules).
 */
class AccountCodes extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Accounts';

    protected static ?string $navigationLabel = 'Account Numbers';

    protected static ?string $title = 'Account Numbers';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'account-codes';

    protected string $view = 'filament.pages.account-codes';

    /** @var array<string, string> system key (':' written as '-', for the wire:model path) => the number typed */
    public array $system = [];

    /** @var list<array{id: int, name: string, type: string, code: string}>|null the suggestions shown for confirmation */
    public ?array $suggestions = null;

    /** @var array<int|string, string> account id => the number to give it (the user may change it) */
    public array $chosen = [];

    /** @var array<int|string, bool> account id => ticked */
    public array $ticked = [];

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewaccounts');
    }

    public static function isAdmin(): bool
    {
        return (bool) Auth::user()?->isAdmin();
    }

    /** May number accounts: the right to edit accounts (the Edit Account form's, AccountResource 'edit'). */
    public static function canNumber(): bool
    {
        return Codes::canNumber();
    }

    /** 'party:1' => 'party-1': a wire:model path takes no colon. */
    public static function wireKey(string $key): string
    {
        return str_replace(':', '-', $key);
    }

    public function mount(): void
    {
        $this->fillSystem(fn (array $row) => $row['code']);
    }

    /** @param  callable(array): string  $pick */
    private function fillSystem(callable $pick): void
    {
        $this->system = [];
        foreach (Codes::systemAccounts() as $key => $row) {
            $this->system[self::wireKey($key)] = $pick($row);
        }
    }

    /** @return array<string, array{label: string, default: string, code: string}> */
    public function systemAccounts(): array
    {
        return Codes::systemAccounts();
    }

    public function saveSystem(): void
    {
        abort_unless(self::isAdmin(), 403);

        $codes = [];
        foreach ($this->system as $key => $code) {
            $codes[str_replace('-', ':', (string) $key)] = (string) $code;
        }

        $problems = Codes::saveSystem($codes);
        if ($problems !== []) {
            Notification::make()->danger()->title('Nothing was saved')->body(implode(' · ', $problems))->persistent()->send();

            return;
        }

        $this->mount();
        Notification::make()->success()->title('Account numbers saved')->send();
    }

    /** Back to the default numbers (saved only on Save). */
    public function defaults(): void
    {
        $this->fillSystem(fn (array $row) => $row['default']);
    }

    public function suggest(): void
    {
        abort_unless(self::canNumber(), 403);

        $this->suggestions = Codes::suggest(Legacy::branch() ?: null);
        $this->chosen = [];
        $this->ticked = [];
        foreach ($this->suggestions as $row) {
            $this->chosen[$row['id']] = $row['code'];
            $this->ticked[$row['id']] = true;
        }
    }

    public function cancel(): void
    {
        $this->suggestions = null;
        $this->chosen = [];
        $this->ticked = [];
    }

    public function apply(): void
    {
        abort_unless(self::canNumber(), 403);

        $codes = [];
        foreach ($this->chosen as $id => $code) {
            if (! empty($this->ticked[$id])) {
                $codes[$id] = $code;
            }
        }

        $result = Codes::apply($codes);
        $this->cancel();

        $note = Notification::make()->title($result['saved'].' account'.($result['saved'] === 1 ? '' : 's').' numbered');
        if ($result['skipped'] !== []) {
            $note->warning()->body('Skipped: '.implode(' · ', $result['skipped']))->persistent();
        } else {
            $note->success();
        }
        $note->send();
    }
}
