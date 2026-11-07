<?php

namespace App\Filament\Resources\Schemes\Actions;

use App\Filament\Resources\Schemes\SchemeResource;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\LegacyActions;
use App\Filament\Support\LegacyOptions;
use App\Models\Scheme;
use App\Models\SchemeDetail;
use App\Services\Deletion\LegacyDeleter;
use App\Support\ClosingDate;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The participant actions of schemeparticipants.php / schemeparticipantdetail.php:
 *  - Add Participant  = the party dropdown + modaladdschemepayment with no participant
 *                       (creates the tbl_scheme_details row, its first payment and bumps tbl_scheme.count);
 *  - Add Payment      = modaladdschemepayment for an existing participant;
 *  - Close            = POST closeparticipant (optional bonus payment + expense, status 1);
 *  - Open             = ajaxdelete type 25 (drops the bonus rows, status 0).
 * Payments, closes and reopens in a closed period need the closing-date password (App\Support\ClosingDate).
 */
class ParticipantActions
{
    /** Not cached: the Add Payment row action changes it and the table re-renders in the same request. */
    public static function paid(SchemeDetail $participant): float
    {
        return (float) DB::table('tbl_transaction_currency')->where('schemedetailsidpaid', $participant->id)->sum('amount');
    }

    /** ModaladdschemepaymentController::store — returns the participant id. */
    public static function receivePayment(Scheme $scheme, int $party, ?int $participant, array $data): int
    {
        $count = (int) $scheme->count + 1;

        return DB::transaction(function () use ($scheme, $party, $participant, $data, $count) {
            $details_id = 0;

            if ($participant === null) {
                $details_id = DB::table('tbl_scheme_details')->insertGetId([
                    'scheme_id' => $scheme->id,
                    'party' => $party,
                    'count_id' => $count,
                    'status' => 0,
                ]);

                $memo = 'Paid Scheme '.$scheme->name.' Participant #'.$count;
            } else {
                $memo = 'Paid Scheme '.$scheme->name.' Participant #'.fetchschemecountid($participant);
            }

            DB::table('tbl_transaction_currency')->insert([
                'type' => 2,
                'date' => todbdate($data['datereceivepayment'] ?? null, '1970-01-01'),
                'party' => $party,
                'currency' => 1,
                'method' => (int) $data['methodreceivepayment'],
                'memo' => $memo,
                'transactionrefnumber' => $memo,
                'bank_account' => (int) $data['bankreceivepayment'],
                'amount' => (float) $scheme->amount,
                'schemedetailsidpaid' => $participant === null ? $details_id : $participant,
                'creator' => Legacy::userId(),
                'branch' => $scheme->branch,
            ]);

            if ($participant === null) {
                DB::table('tbl_scheme')->where('id', $scheme->id)->increment('count');
            }

            return $participant === null ? $details_id : $participant;
        });
    }

    /** SchemeparticipantdetailController::store (closeparticipant) */
    public static function closeParticipant(Scheme $scheme, int $party, int $participant, array $data): void
    {
        DB::transaction(function () use ($scheme, $party, $participant, $data) {
            // closed already (a second tab / another user): no second bonus payout
            if ((int) DB::table('tbl_scheme_details')->where('id', $participant)->lockForUpdate()->value('status') === 1) {
                return;
            }

            if ((float) ($data['closebonusamount'] ?? 0) != 0) {
                $memo = 'Bonus for Closed Scheme #'.$scheme->id.' Participant #'.$participant;

                $inserted = DB::table('tbl_transaction_currency')->insert([
                    'type' => 2,
                    'date' => date('Y-m-d', strtotime('today')),
                    'party' => $party,
                    'currency' => 1,
                    'memo' => $memo,
                    'transactionrefnumber' => $memo,
                    'bank_account' => (int) ($data['closepaymentbank'] ?? 0),
                    'amount' => (float) ($data['closebonusamount'] ?? 0),
                    'closeschemedetailsidpaid' => $participant,
                    'creator' => Legacy::userId(),
                    'branch' => $scheme->branch,
                ]);

                if ($inserted) {
                    // Legacy bound :creator and :branch, columns tbl_expense does not have, so its
                    // PDO execute() failed silently and no expense row was ever written; the same
                    // statement is attempted here and a schema error is ignored, as in legacy.
                    try {
                        DB::table('tbl_expense')->insert([
                            'date' => date('Y-m-d', strtotime('today')),
                            'taxtype' => 2,
                            'expense_account' => 19,
                            'currency' => 1,
                            'exchangerate' => 1,
                            'memo' => $memo,
                            'bank_account' => (int) ($data['closepaymentbank'] ?? 0),
                            'subtotal' => (float) ($data['closebonusamount'] ?? 0),
                            'total' => (float) ($data['closebonusamount'] ?? 0),
                            'creator' => Legacy::userId(),
                            'closeschemedetailsidpaid' => $participant,
                            'branch' => $scheme->branch,
                        ]);
                    } catch (QueryException $e) {
                        Log::warning('closeparticipant: tbl_expense insert skipped (legacy schema mismatch): '.$e->getMessage());
                    }
                }
            }

            DB::table('tbl_scheme_details')->where('id', $participant)->update(['status' => 1]);
        });
    }

    /** The participant an action works on: the fixed one (payments page header) or the table row. */
    protected static function participant(?SchemeDetail $fixed, mixed $record): ?SchemeDetail
    {
        return $fixed ?? ($record instanceof SchemeDetail ? $record : null);
    }

    /** The date / method / bank fields of modaladdschemepayment.php (date read-only for role 2) + the closing-date password. */
    protected static function paymentFields(Scheme $scheme): array
    {
        return [
            LegacyActions::datePicker('datereceivepayment', 'Date', LegacyOptions::dateReadOnly()),
            LegacyActions::methodSelect('methodreceivepayment', 'Method'),
            LegacyActions::bankSelect($scheme->branch, 'bankreceivepayment', 'Bank'),
            ClosingDateFields::passwordField(),
        ];
    }

    /** Closing date of a payment / close (dated $date, the scheme's branch). */
    protected static function closingAllows(Scheme $scheme, mixed $date, array $data): bool
    {
        return ClosingDateFields::authorize(ClosingDate::at($date, $scheme->branch), $data['closing_password'] ?? null);
    }

    /** Header action of the participants page: the "Add Participant" party dropdown + first payment. */
    public static function addParticipant(Scheme $scheme): Action
    {
        $full = fn () => fetchschemeparticipant($scheme->id) >= (int) $scheme->maxparticipants;

        return Action::make('addParticipant')
            ->authorize(fn () => SchemeResource::permits('edit'))
            ->label('Add Participant')
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('warning')
            ->disabled($full)
            ->tooltip(fn () => $full() ? 'Maximum participants reached' : null)
            ->modalHeading('Receive Payment')
            ->modalDescription(fn () => 'Scheme amount: '.number_format((float) $scheme->amount, (int) cfg('amount_accuracy')).' '.fetchcurrencyabb(1))
            ->modalSubmitActionLabel('Save')
            ->modalWidth('2xl')
            ->schema(array_merge([
                Select::make('party')
                    ->label('Party')
                    ->options(fn () => LegacyOptions::parties($scheme->branch, 1))
                    ->placeholder('Select Party')
                    ->searchable()
                    ->required(),
            ], self::paymentFields($scheme)))
            ->action(function (array $data, Action $action) use ($scheme) {
                if (! self::closingAllows($scheme, $data['datereceivepayment'] ?? null, $data)) {
                    $action->halt();
                }
                self::receivePayment($scheme->refresh(), (int) $data['party'], null, $data);
                Notification::make()->success()->title('Participant added')->send();
            });
    }

    /** Row action: modaladdschemepayment for an existing participant. */
    public static function addPayment(Scheme $scheme, ?SchemeDetail $fixed = null): Action
    {
        return Action::make('addPayment')
            ->authorize(fn () => SchemeResource::permits('edit'))
            ->label('Add Payment')
            ->icon(Heroicon::OutlinedPlus)
            ->color('success')
            ->visible(fn ($record = null) => (int) (self::participant($fixed, $record)?->status ?? 0) === 0)
            ->modalHeading('Receive Payment')
            ->modalDescription(fn () => 'Scheme amount: '.number_format((float) $scheme->amount, (int) cfg('amount_accuracy')).' '.fetchcurrencyabb(1))
            ->modalSubmitActionLabel('Save')
            ->modalWidth('2xl')
            ->schema(self::paymentFields($scheme))
            ->action(function (array $data, Action $action, $record = null) use ($scheme, $fixed) {
                if (! self::closingAllows($scheme, $data['datereceivepayment'] ?? null, $data)) {
                    $action->halt();
                }
                $participant = self::participant($fixed, $record);
                self::receivePayment($scheme->refresh(), (int) $participant->party, (int) $participant->id, $data);
                Notification::make()->success()->title('Payment saved')->send();
            });
    }

    /** Row action: POST closeparticipant (bonus amount + bank). */
    public static function close(Scheme $scheme, ?SchemeDetail $fixed = null): Action
    {
        return Action::make('closeParticipant')
            ->authorize(fn () => SchemeResource::permits('edit'))
            ->label('Close')
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('success')
            ->visible(fn ($record = null) => (int) (self::participant($fixed, $record)?->status ?? 0) === 0)
            ->modalHeading('Close Participant')
            ->modalSubmitActionLabel('Close')
            ->modalWidth('lg')
            ->schema([
                LegacyActions::amountInput('closebonusamount', 'Bonus Amount'),
                LegacyActions::bankSelect($scheme->branch, 'closepaymentbank', 'Bank'),
                ClosingDateFields::passwordField(),
            ])
            ->action(function (array $data, Action $action, $record = null) use ($scheme, $fixed) {
                // the bonus payout is dated today
                if ((float) ($data['closebonusamount'] ?? 0) != 0 && ! self::closingAllows($scheme, date('Y-m-d'), $data)) {
                    $action->halt();
                }
                $participant = self::participant($fixed, $record);
                self::closeParticipant($scheme, (int) $participant->party, (int) $participant->id, $data);
                Notification::make()->success()->title('Participant closed')->send();
            });
    }

    /** Row action: ajaxdelete type 25 — reopen the participant. */
    public static function reopen(?SchemeDetail $fixed = null): Action
    {
        return Action::make('reopenParticipant')
            ->authorize(fn () => SchemeResource::permits('edit'))
            ->label('Open')
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('danger')
            ->visible(fn ($record = null) => (int) (self::participant($fixed, $record)?->status ?? 0) === 1)
            ->requiresConfirmation()
            ->modalHeading('Are you sure?')
            ->modalDescription('You want to open the scheme participant back !')
            ->schema(fn ($record = null) => ClosingDateFields::deleteSchema(LegacyDeleter::SCHEME_PARTICIPANT_REOPEN, self::participant($fixed, $record)?->id))
            ->action(function (array $data, Action $action, $record = null) use ($fixed) {
                $participant = self::participant($fixed, $record);
                if (! ClosingDateFields::authorizeDelete(LegacyDeleter::SCHEME_PARTICIPANT_REOPEN, $participant->id, $data['closing_password'] ?? null)) {
                    $action->halt();
                }
                app(LegacyDeleter::class)->deleteByType(LegacyDeleter::SCHEME_PARTICIPANT_REOPEN, (int) $participant->id);
                Notification::make()->success()->title('Participant opened')->send();
            });
    }
}
