<?php

namespace App\Filament\Resources\Incomes;

use App\Filament\Resources\Incomes\Pages\CreateIncome;
use App\Filament\Resources\Incomes\Pages\EditIncome;
use App\Filament\Resources\Incomes\Pages\ListIncomes;
use App\Filament\Resources\Incomes\Pages\ViewIncome;
use App\Filament\Resources\Incomes\Schemas\IncomeForm;
use App\Filament\Resources\Incomes\Tables\IncomesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\IncomeMain;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Income Debit / Credit in the panel (port-era, no legacy file; App\Support\IncomeDocument): the twin of
 * the Classic /viewincomes, /enterincome, /viewincome and /editincome, built like the cheque resource
 * (App\Filament\Resources\Expenses) and listed right after it in the Cheques group.
 *
 * The form only collects the document; IncomeDocument::error() checks it and IncomeDocument::save()
 * computes every VAT and total on the server and writes it.
 */
class IncomeResource extends Resource
{
    use HasPermissions;

    /** Role permissions income.view / .create / .edit / .delete / .print (App\Support\Permissions). */
    protected static string $permission = 'income';

    protected static ?string $model = IncomeMain::class;

    protected static ?string $slug = 'incomes';

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Cheques';

    protected static ?string $modelLabel = 'income document';

    protected static ?string $pluralModelLabel = 'Income Debit / Credit';

    protected static ?string $navigationLabel = 'Income Debit / Credit';

    /** Right after View Cheques (1). */
    protected static ?int $navigationSort = 2;

    /** Like the Classic sidebar: admins, or roles whose allowedurls include viewincomes. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewincomes');
    }

    public static function form(Schema $schema): Schema
    {
        return IncomeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return IncomesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIncomes::route('/'),
            'create' => CreateIncome::route('/create'),
            'view' => ViewIncome::route('/{record}'),
            'edit' => EditIncome::route('/{record}/edit'),
        ];
    }
}
