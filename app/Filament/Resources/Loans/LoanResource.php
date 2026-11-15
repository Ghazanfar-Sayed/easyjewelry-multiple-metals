<?php

namespace App\Filament\Resources\Loans;

use App\Filament\Resources\Loans\Pages\CreateLoan;
use App\Filament\Resources\Loans\Pages\EditLoan;
use App\Filament\Resources\Loans\Pages\ListLoans;
use App\Filament\Resources\Loans\Pages\LoanRepayments;
use App\Filament\Resources\Loans\Schemas\LoanForm;
use App\Filament\Resources\Loans\Tables\LoansTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Loan;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

use function Filament\Support\original_request;

/**
 * Filament replacement for viewloans.php (+ closedloans.php as a tab),
 * enterloan.php / editloan.php, modals/modalcloseloan.php, ajaxopenloan and
 * viewloanrepayments.php + modals/modalenterloanrepayment.php (Repayments page).
 */
class LoanResource extends Resource
{
    use HasPermissions;

    /** Role permissions loan.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'loan';

    protected static ?string $model = Loan::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Loan';

    protected static ?string $modelLabel = 'loan';

    protected static ?string $pluralModelLabel = 'Loans';

    protected static ?string $navigationLabel = 'View Loans';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'id';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewloans');
    }

    /** Legacy sidebar had "Enter Loan" (enterloan.php) next to "View Loans". */
    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        $items[] = NavigationItem::make('Enter Loan')
            ->group(static::getNavigationGroup())
            ->sort(1)
            ->url(fn () => static::getUrl('create'))
            ->isActiveWhen(fn (): bool => original_request()->routeIs(CreateLoan::getRouteName()))
            ->visible(fn () => LegacyAccess::allows('enterloan'));

        return $items;
    }

    public static function form(Schema $schema): Schema
    {
        return LoanForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LoansTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLoans::route('/'),
            'create' => CreateLoan::route('/create'),
            'edit' => EditLoan::route('/{record}/edit'),
            'repayments' => LoanRepayments::route('/{record}/repayments'),
        ];
    }
}
