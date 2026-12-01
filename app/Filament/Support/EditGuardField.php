<?php

namespace App\Filament\Support;

use App\Exceptions\EditConflictException;
use App\Support\EditGuard;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Concurrent edit protection for an edit that happens in a modal action rather than on an edit page
 * (App\Support\EditGuard; the pages use GuardsEditConflict): opening the modal saves who has the record
 * open; when another user had it open already the modal is read-only (Save disabled, "… is opened by
 * Ali") — the user opens it again to check; closing it removes the record. A hidden field carries the
 * token taken when the modal was filled, and the action's save refuses a record that changed since then.
 *
 *   EditGuardField::configure(Action::make(...), 'party_opening')
 *       ->fillForm(fn ($record) => EditGuardField::fill([...], 'party_opening', $record->getKey()))
 *       ->schema([..., EditGuardField::make()])
 *       ->action(function (array $data, $record, Action $action) { EditGuardField::guard($action, 'party_opening', $record->getKey(), $data); ... })
 */
class EditGuardField
{
    public const NAME = 'edit_guard_token';

    public static function make(): Hidden
    {
        return Hidden::make(self::NAME);
    }

    /**
     * The lock banner in the modal description and Save disabled while somebody else holds the record.
     *
     * @template T of Action
     *
     * @param  T  $action
     * @return T
     */
    public static function configure(Action $action, string $doc): Action
    {
        return $action
            ->modalDescription(fn ($record) => $record ? self::banner($doc, $record->getKey()) : null)
            ->modalSubmitAction(fn (Action $action, $record) => $action->disabled($record !== null && EditGuard::lockedBy($doc, $record->getKey()) !== null));
    }

    /** The modal's fill data with the token of the record as it is now; opening the modal claims the record. */
    public static function fill(array $data, string $doc, int|string $id): array
    {
        $data[self::NAME] = EditGuard::token($doc, $id);
        EditGuard::claim($doc, $id);

        return $data;
    }

    /** Halts the action (nothing saved) with a notification when somebody else holds the record or it changed since the modal opened. */
    public static function guard(Action $action, string $doc, int|string $id, array $data): void
    {
        try {
            EditGuard::guard($doc, $id, $data[self::NAME] ?? null);
        } catch (EditConflictException $e) {
            Notification::make()->danger()->title(EditConflictException::TITLE)->body($e->getMessage())->persistent()->send();
            $action->halt();
        }
        EditGuard::leave($doc, $id);
    }

    /** The lock banner colours, light and dark (edit modals and GuardsEditConflict's page subheading). */
    public static function bannerStyle(): string
    {
        return '<style>.eg-banner{display:inline-block;padding:.35rem .7rem;border-radius:.5rem;font-weight:600}'
            .'.eg-locked{background:rgba(239,68,68,.12);color:rgb(185,28,28)}.dark .eg-locked{background:rgba(239,68,68,.18);color:rgb(252,165,165)}</style>';
    }

    protected static function banner(string $doc, int|string $id): HtmlString
    {
        $status = EditGuard::status($doc, $id);
        $token = (string) EditGuard::token($doc, $id);
        $claim = (string) EditGuard::claimCode($doc, $id);

        // one request per event: closing the modal (or leaving the page) removes its record
        $alpine = '{ '
            .'send(extra) { const c = document.querySelector(\'meta[name="csrf-token"]\'); if (! c) { return Promise.resolve(); } '
            .'const d = new FormData(); d.append(\'_token\', c.content); d.append(\'token\', '.json_encode($token).'); Object.entries(extra).forEach(([k, v]) => d.append(k, v)); '
            .'return fetch('.json_encode(route('admin.ajax.ajaxeditpresence')).', { method: \'POST\', body: d, credentials: \'same-origin\', keepalive: true }); }, '
            .'leave() { if ('.json_encode($claim).') { this.send({ leave: 1, claim: '.json_encode($claim).' }); } }, '
            // while the modal is open it renews its claim (EditGuard::touch()), so it does not go stale
            .'beat() { const t = setInterval(() => { if (! this.$el.isConnected || ! this.$el.offsetParent) { clearInterval(t); return; } '
            .'if ('.json_encode($claim).') { this.send({ touch: 1, claim: '.json_encode($claim).' }); } }, '.(EditGuard::HEARTBEAT * 1000).'); } }';

        $html = '<span x-data="'.e($alpine).'" x-init="beat()" x-on:pagehide.window="leave()" '
            .'x-on:modal-closed.window="setTimeout(() => { if (! $el.offsetParent) { leave(); } }, 300)">';
        if ($status['locked']) {
            $html .= self::bannerStyle().'<span class="eg-banner eg-locked" role="status">'.e($status['text']).'</span>';
        }

        return new HtmlString($html.'</span>');
    }
}
