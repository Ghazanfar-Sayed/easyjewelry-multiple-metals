<?php

namespace App\Filament\Resources\Layaways;

use App\Filament\Resources\Layaways\Pages\LayawayPayments;
use App\Filament\Resources\Layaways\Pages\ListLayaways;
use App\Filament\Resources\Layaways\Tables\LayawaysTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\LegacyActions;
use App\Filament\Support\LegacyOptions;
use App\Models\Layaway;
use App\Support\ClosingDate;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for viewlayaways.php + modals/modalenterlayaway.php
 * (create modal) and viewlayawaypayments.php + modalenterlayawaypayment.php
 * (Payments page).
 */
class LayawayResource extends Resource
{
    use HasPermissions;

    /** Role permissions layaway.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'layaway';

    protected static ?string $model = Layaway::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Layaway';

    protected static ?string $modelLabel = 'layaway';

    protected static ?string $pluralModelLabel = 'Layaways';

    protected static ?string $navigationLabel = 'View Layaways';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'id';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewlayaways');
    }

    /**
     * Enter Layaway (modals/modalenterlayaway.php): date (read-only for role 2),
     * party of currency 1 in the user's branch, an available barcode of the
     * user's branch (getavailableitems($branch, 2)) and the price.
     */
    public static function form(Schema $schema): Schema
    {
        $branch = Legacy::branch();

        return $schema
            ->columns(2)
            ->components([
                LegacyActions::datePicker('enterlayawaydate', 'Date', LegacyOptions::dateReadOnly()),

                Select::make('enterlayawayparty')
                    ->label('Party')
                    ->options(fn () => LegacyOptions::parties($branch, 1))
                    ->placeholder('Select Party')
                    ->searchable()
                    ->required(),

                Select::make('itemdetailsidenterlayaway')
                    ->label('Item')
                    ->placeholder('Select Barcode')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => LegacyOptions::searchAvailableBarcodes($branch, $search))
                    ->getOptionLabelUsing(fn ($value) => DB::table('tbl_item_barcode')->where('id', (int) $value)->value('barcode'))
                    ->required()
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) use ($branch) {
                        if (! LegacyOptions::availableBarcodeQuery($branch)->where('id', (int) $value)->exists()) {
                            $fail('The barcode is no longer available.');
                        }
                    }),

                LegacyActions::amountInput('priceenterlayaway', 'Price'),

                ClosingDateFields::passwordField(),
            ]);
    }

    /** Closing date of a new layaway: its date in the branch of its barcode. */
    public static function closingChecks(array $data): array
    {
        return ClosingDate::at($data['enterlayawaydate'] ?? null, (int) DB::table('tbl_item_barcode')->where('id', (int) ($data['itemdetailsidenterlayaway'] ?? 0))->value('branch'));
    }

    /** ModalenterlayawayController::store (saveenterlayaway) */
    public static function createLayaway(array $data): Model
    {
        $itemdetailsid = (int) ($data['itemdetailsidenterlayaway'] ?? 0);

        return DB::transaction(function () use ($data, $itemdetailsid) {
            $rowitem = DB::table('tbl_item_barcode')->select('branch')->where('id', $itemdetailsid)->first();

            $id = DB::table('tbl_layaway')->insertGetId([
                'date' => todbdate($data['enterlayawaydate'] ?? null, '1970-01-01'),
                'party' => (int) ($data['enterlayawayparty'] ?? 0),
                'item_details_id' => $itemdetailsid,
                'price' => (float) ($data['priceenterlayaway'] ?? 0),
                'branch' => $rowitem?->branch,
                'creator' => Legacy::userId(),
            ]);

            DB::table('tbl_item_barcode')->where('id', $itemdetailsid)->update(['layaway' => 1]);

            return Layaway::query()->findOrFail($id);
        });
    }

    public static function table(Table $table): Table
    {
        return LayawaysTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLayaways::route('/'),
            'payments' => LayawayPayments::route('/{record}/payments'),
        ];
    }
}
