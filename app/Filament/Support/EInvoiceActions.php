<?php

namespace App\Filament\Support;

use App\Filament\Resources\Support\DocumentViewActions;
use App\Services\EInvoice\DocumentSender;
use App\Services\EInvoice\PostingService;
use App\Support\EInvoiceReceivedUi;
use App\Support\EInvoiceUi;
use App\Support\Legacy;
use App\Support\PostedDocument;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * E-invoicing register (B2) in the panel: the Post action (a document's view page, a register row) and
 * "Post selected" (the register), their confirmation (App\Support\EInvoiceUi: the documents named, the
 * permanent-posting warning, the tick AND the word POST, a reason when late, the closing-date password
 * when a date is in a closed period; the submit button stays disabled until all is filled in and the
 * server checks it again), the status badge of the view pages and the status column of the lists.
 */
class EInvoiceActions
{
    // ---- the confirmation ------------------------------------------------------------------------

    /** EInvoiceUi::confirmation() of register rows (EInvoiceRegisterRow models or query rows). */
    public static function confirmationOf(iterable $rows): array
    {
        $plain = [];
        foreach ($rows as $row) {
            $plain[] = $row instanceof Model ? (object) $row->getAttributes() : $row;
        }

        return EInvoiceUi::confirmation($plain);
    }

    /** @return array<Component> */
    public static function confirmSchema(array $confirmation): array
    {
        $late = $confirmation['late'] !== [];

        return [
            View::make('filament.einvoice.confirm')->viewData(['confirmation' => $confirmation, 'warning' => EInvoiceUi::WARNING]),
            Textarea::make('late_reason')
                ->label(EInvoiceUi::lateText($confirmation) ?? 'Reason for posting late')
                ->rows(2)->maxLength(PostingService::MAX_REASON)
                ->required($late)->visible($late)
                ->live(debounce: 400),
            TextInput::make('closing_password')
                ->label('Closing-date password')
                ->helperText($confirmation['closing_message'])
                ->password()->revealable()->autocomplete('off')
                ->required($confirmation['needs_password'])->visible($confirmation['needs_password'])
                ->live(debounce: 400),
            Checkbox::make('understood')
                ->label(EInvoiceUi::TICK)
                ->accepted()
                ->validationMessages(['accepted' => 'Tick "'.EInvoiceUi::TICK.'".'])
                ->live(),
            TextInput::make('confirm_word')
                ->label('Type POST to confirm')
                ->autocomplete('off')
                ->required()
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                    if ((string) $value !== EInvoiceUi::WORD) {
                        $fail('Type POST in capital letters.');
                    }
                })
                ->live(debounce: 300)
                ->extraInputAttributes(['spellcheck' => 'false', 'style' => 'max-width:12rem']),
        ];
    }

    /** Are the tick, POST, the reason (late) and the password (closed period) all there? */
    public static function ready(array $data, array $confirmation): bool
    {
        if ($confirmation['count'] === 0 || count($confirmation['filed']) === $confirmation['count']) {
            return false;
        }

        return EInvoiceUi::confirmError($data['understood'] ?? false, $data['confirm_word'] ?? '', count($confirmation['late']), $data['late_reason'] ?? null) === null
            && (! $confirmation['needs_password'] || (string) ($data['closing_password'] ?? '') !== '');
    }

    /** The raw form data of the action being confirmed (the innermost mounted action). */
    protected static function mountedData(mixed $livewire): array
    {
        $mounted = (array) ($livewire->mountedActions ?? []);

        return (array) (end($mounted)['data'] ?? []);
    }

    /**
     * Post $keys ("type:id") with the confirmation's data; notifies the result. Every refusal keeps the
     * modal open (halt), so a closing-date password or a reason can still be given.
     */
    public static function perform(array $keys, array $data, Action $action): array
    {
        $late = count(array_filter($keys, function (string $key): bool {
            [$type, $id] = explode(':', $key, 2);

            return PostingService::needsReason($type, (int) $id);
        }));
        if (($error = EInvoiceUi::confirmError($data['understood'] ?? false, $data['confirm_word'] ?? '', $late, $data['late_reason'] ?? null)) !== null) {
            Notification::make()->danger()->title('Not posted')->body($error)->send();
            $action->halt();
        }

        $result = app(PostingService::class)->postMany($keys, Legacy::userId(), $data['late_reason'] ?? null, $data['closing_password'] ?? null);

        $notification = Notification::make()->title(EInvoiceUi::resultTitle($result))->body(nl2br(e(EInvoiceUi::resultText($result))));
        match (true) {
            $result['failed'] === [] && ! in_array(false, array_column($result['asp'] ?? [], 'ok'), true) => $notification->success(),
            $result['posted'] === [] => $notification->danger()->persistent(),
            default => $notification->warning()->persistent(),
        };
        $notification->send();
        if ($result['posted'] === []) {
            $action->halt();
        }

        return $result;
    }

    // ---- the actions -----------------------------------------------------------------------------

    /** Shared look of a Post action (single). */
    protected static function postLook(Action $action): Action
    {
        return $action
            ->label('Post')
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('danger')
            ->modalIcon(Heroicon::OutlinedLockClosed)
            ->modalIconColor('danger')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Post');
    }

    /**
     * "Post" on a document's view page ($type: invoice also for a debit note — the record decides): for
     * a draft in the register, to a user with einvoice_post. Reloads the page after posting, so the
     * Edit / Void / Memo buttons are gone.
     */
    public static function viewPageAction(string $type): Action
    {
        $confirmation = function (Model $record) use ($type): array {
            $row = EInvoiceUi::registerRow(PostedDocument::typeOfRow($type, (object) $record->getAttributes()), (int) $record->getKey());

            return self::confirmationOf($row ? [$row] : []);
        };

        return self::postLook(Action::make('einvoicePost'))
            ->visible(fn (Model $record): bool => PostingService::canPost()
                && ! PostedDocument::rowPosted($record)
                && PostedDocument::status($type, $record) !== PostedDocument::NOT_IN_REGISTER)
            ->modalHeading(fn (Model $record) => 'Post '.PostedDocument::number($type, (object) $record->getAttributes()))
            ->schema(fn (Model $record) => self::confirmSchema($confirmation($record)))
            ->modalSubmitAction(fn (Action $action, Model $record, $livewire) => $action->disabled(! self::ready(self::mountedData($livewire), $confirmation($record))))
            ->action(function (array $data, Action $action, Model $record, $livewire) use ($type): void {
                $realType = PostedDocument::typeOfRow($type, (object) $record->getAttributes());
                self::perform([$realType.':'.(int) $record->getKey()], $data, $action);
                $livewire->redirect(url()->previous());
            });
    }

    /** "Post" on a row of the register (EInvoiceRegisterRow). */
    public static function registerRowAction(): Action
    {
        return self::postLook(Action::make('post'))
            ->visible(fn (Model $record): bool => PostingService::canPost() && EInvoiceUi::isDraft((object) $record->getAttributes()))
            ->modalHeading(fn (Model $record) => 'Post '.(PostedDocument::LABELS[$record->doc_type] ?? '').' '.$record->doc_number)
            ->schema(fn (Model $record) => self::confirmSchema(self::confirmationOf([$record])))
            ->modalSubmitAction(fn (Action $action, Model $record, $livewire) => $action->disabled(! self::ready(self::mountedData($livewire), self::confirmationOf([$record]))))
            ->action(function (array $data, Action $action, Model $record): void {
                self::perform([$record->doc_type.':'.(int) $record->doc_id], $data, $action);
            });
    }

    /** "Send to ASP" / "Check status" on a posted row of the register (App\Services\EInvoice\DocumentSender). */
    public static function aspAction(): Action
    {
        $step = fn (Model $record): ?string => DocumentSender::nextStep((object) $record->getAttributes());

        return Action::make('asp')
            ->label(fn (Model $record): string => EInvoiceUi::ASP_STEPS[$step($record)] ?? '')
            ->icon(fn (Model $record) => $step($record) === 'check' ? Heroicon::OutlinedArrowPath : Heroicon::OutlinedPaperAirplane)
            ->color('success')
            ->visible(fn (Model $record): bool => PostingService::canPost() && $step($record) !== null)
            ->action(function (Model $record): void {
                $result = app(DocumentSender::class)->run((string) $record->doc_type, (int) $record->doc_id, Legacy::userId());
                $notification = Notification::make()->title($result['ok'] ? 'ASP' : 'Not done')->body($result['message']);
                ($result['ok'] ? $notification->success() : $notification->danger()->persistent())->send();
            });
    }

    /** "Post selected" of the register: the ticked drafts, one confirmation, one reason for the late ones. */
    public static function bulkAction(): BulkAction
    {
        $drafts = fn (Collection $records) => $records->filter(fn ($r) => EInvoiceUi::isDraft((object) $r->getAttributes()))->values();

        return BulkAction::make('postSelected')
            ->label('Post selected')
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('danger')
            ->visible(fn () => PostingService::canPost())
            ->modalIcon(Heroicon::OutlinedLockClosed)
            ->modalIconColor('danger')
            ->modalWidth('4xl')
            ->modalHeading(fn (Collection $records) => 'Post '.$drafts($records)->count().' document'.($drafts($records)->count() === 1 ? '' : 's'))
            ->schema(fn (Collection $records) => self::confirmSchema(self::confirmationOf($drafts($records))))
            ->modalSubmitActionLabel('Post selected')
            ->modalSubmitAction(fn (Action $action, Collection $records, $livewire) => $action->disabled(! self::ready(self::mountedData($livewire), self::confirmationOf($drafts($records)))))
            ->action(function (array $data, BulkAction $action, Collection $records) use ($drafts): void {
                self::perform($drafts($records)->map(fn ($r) => $r->doc_type.':'.(int) $r->doc_id)->all(), $data, $action);
            })
            ->deselectRecordsAfterCompletion();
    }

    // ---- badges ----------------------------------------------------------------------------------

    /** A view page's subheading: its branch and the e-invoicing badge (Draft / Due in N days / OVERDUE / Posted ...). */
    public static function subheading(string $type, Model $record): string|Htmlable|null
    {
        $branch = DocumentViewActions::branchName($record);
        $badge = EInvoiceUi::badge(PostedDocument::typeOfRow($type, (object) $record->getAttributes()), $record);
        // e-invoicing W3: the received supplier (or customer self-billed) e-invoice matched to it, or "waiting"
        $received = EInvoiceReceivedUi::receivedState($type, $record);
        $receivedHtml = $received === null ? '' : Blade::render(
            '@if ($url)<a href="{{ $url }}" title="{{ $tip }}" class="{{ $class }}">@else<span title="{{ $tip }}" class="{{ $class }}">@endif'
            .'<x-filament::badge :color="$color" :icon="$icon">{{ $label }}</x-filament::badge>@if ($url)</a>@else</span>@endif',
            [
                'url' => $received['panel_url'], 'tip' => $received['tooltip'], 'label' => $received['label'],
                'class' => $received['state'] === 'received' ? 'ej-einvoice-received' : 'ej-einvoice-waiting',
                'color' => $received['state'] === 'received' ? 'success' : 'warning',
                'icon' => $received['state'] === 'received' ? Heroicon::OutlinedInboxArrowDown : Heroicon::OutlinedClock,
            ],
        );
        if ($badge === null) {
            if ($receivedHtml === '') {
                return $branch;
            }

            return new HtmlString(Blade::render(
                '<span style="display:inline-flex;gap:.6rem;align-items:center;flex-wrap:wrap">@if ($branch !== null && $branch !== \'\')<span>{{ $branch }}</span>@endif{!! $received !!}</span>',
                ['branch' => is_string($branch) ? $branch : (string) $branch, 'received' => $receivedHtml],
            ));
        }

        return new HtmlString(Blade::render(
            '<span style="display:inline-flex;gap:.6rem;align-items:center;flex-wrap:wrap">@if ($branch !== null && $branch !== \'\')<span>{{ $branch }}</span>@endif'
            .'<span title="{{ $tip }}" class="ej-einvoice-badge"><x-filament::badge :color="$color" :icon="$icon">{{ $label }}</x-filament::badge></span>'
            // e-invoicing W0: what it goes out as, and what keeps a draft from being sent
            .'<span title="Sent as{{ $note ? \' — \'.$note : \'\' }}" class="ej-einvoice-sent"><x-filament::badge color="gray">{{ $sentAs }}</x-filament::badge></span>'
            .'@if ($notReady !== [])<span title="{{ implode(\' • \', $notReady) }}" class="ej-einvoice-notready"><x-filament::badge color="warning" icon="heroicon-o-exclamation-triangle">Not ready ({{ count($notReady) }})</x-filament::badge></span>@endif{!! $received !!}</span>',
            [
                'sentAs' => ($sending = EInvoiceUi::sending(PostedDocument::typeOfRow($type, (object) $record->getAttributes()), (int) $record->getKey()))['label'],
                'notReady' => $sending['messages'],
                'received' => $receivedHtml,
                'note' => $sending['note'],
                'branch' => is_string($branch) ? $branch : (string) $branch,
                'label' => $badge['label'],
                'tip' => $badge['tooltip'],
                'color' => PostedDocument::STATUS_COLORS[$badge['status']] ?? 'gray',
                'icon' => PostedDocument::rowPosted($record) ? Heroicon::OutlinedLockClosed : Heroicon::OutlinedDocumentText,
            ],
        ));
    }

    /** The "E-invoice" status column of a document list (shown while e-invoicing is on). */
    public static function statusColumn(string $type): TextColumn
    {
        return TextColumn::make('einvoice_status')
            ->label('E-invoice')
            ->state(function (Model $record) use ($type): ?string {
                $status = PostedDocument::status($type, $record);

                return $status === PostedDocument::NOT_IN_REGISTER ? null : $status;
            })
            ->formatStateUsing(fn (?string $state) => PostedDocument::STATUS_LABELS[$state] ?? '')
            ->badge()
            ->color(fn (?string $state) => PostedDocument::STATUS_COLORS[$state] ?? 'gray')
            ->visible(fn () => PostedDocument::enabled())
            ->toggleable();
    }
}
