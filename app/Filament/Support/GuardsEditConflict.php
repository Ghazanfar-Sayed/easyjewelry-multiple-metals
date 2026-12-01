<?php

namespace App\Filament\Support;

use App\Exceptions\EditConflictException;
use App\Support\EditGuard;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Concurrent edit protection on a Filament edit page (App\Support\EditGuard):
 * - edit lock: opening the page saves who has the record open; when another user had it open already
 *   the form and Save are disabled ("This invoice is opened by Ali … reload the page") — nothing is
 *   checked in the background, the user reloads. Closing / leaving the page (or a save that leaves it)
 *   removes the record;
 * - the token taken when the form was filled: a save after the record changed — or was deleted — is
 *   refused (afterValidate, so it runs before GuardsClosingDateOnEdit's beforeSave and before anything
 *   is written), and so is a save while someone else holds the lock.
 *
 * The document is the EditGuard::DOCS entry of the record's table; a page editing another part of a
 * row overrides editGuardDoc(). A page with its own afterSave() calls refreshEditGuard(saved: true) from it.
 */
trait GuardsEditConflict
{
    public ?string $editToken = null;

    /** Another user holds the edit lock: the form is read-only. */
    public bool $editLocked = false;

    /** This page's claim code (EditGuard::claim()), quoted when it gives the claim back. */
    public ?string $editClaim = null;

    protected function editGuardDoc(): ?string
    {
        return EditGuard::docForTable($this->getRecord()->getTable());
    }

    protected function editGuardId(): int
    {
        return (int) $this->getRecord()->getKey();
    }

    public function defaultForm(Schema $schema): Schema
    {
        return parent::defaultForm($schema)->disabled(fn (): bool => $this->editLocked);
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->disabled(fn (): bool => $this->editLocked);
    }

    protected function afterFill(): void
    {
        if (! ($doc = $this->editGuardDoc())) {
            return;
        }
        $this->editToken = EditGuard::token($doc, $this->editGuardId());
        $status = EditGuard::claim($doc, $this->editGuardId());
        $this->editLocked = $status['locked'];
        $this->editClaim = $status['claim'];
    }

    protected function afterValidate(): void
    {
        if (! ($doc = $this->editGuardDoc())) {
            return;
        }

        try {
            EditGuard::guard($doc, $this->editGuardId(), $this->editToken);
        } catch (EditConflictException $e) {
            Notification::make()->danger()->title(EditConflictException::TITLE)->body($e->getMessage())->persistent()->send();
            $this->halt();
        }
    }

    protected function afterSave(): void
    {
        $this->refreshEditGuard(saved: true);
    }

    /**
     * A fresh token after a save (the next save compares with it). A save that leaves the page (to the
     * list / the print) gives the claim back at once; one that stays keeps it.
     */
    public function refreshEditGuard(bool $saved = false): void
    {
        if (! ($doc = $this->editGuardDoc())) {
            return;
        }
        $this->editToken = EditGuard::token($doc, $this->editGuardId());

        if ($saved && filled($this->getRedirectUrl())) {
            EditGuard::leave($doc, $this->editGuardId());
            $this->editClaim = null;
        }
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (! ($doc = $this->editGuardDoc())) {
            return null;
        }

        // the page gives its claim back when it is left (only its own claim: a reload keeps the new one)
        $leave = 'const c = document.querySelector(\'meta[name="csrf-token"]\'); if (! $wire.editClaim || ! c || ! navigator.sendBeacon) { return; } '
            .'const d = new FormData(); d.append(\'_token\', c.content); d.append(\'token\', $wire.editToken); d.append(\'claim\', $wire.editClaim); d.append(\'leave\', \'1\'); '
            .'navigator.sendBeacon('.json_encode(route('admin.ajax.ajaxeditpresence')).', d);';
        // while the page holds the claim it renews it (EditGuard::touch()), so it does not go stale
        $touch = 'setInterval(() => { const c = document.querySelector(\'meta[name="csrf-token"]\'); if (! $wire.editClaim || ! c) { return; } '
            .'const d = new FormData(); d.append(\'_token\', c.content); d.append(\'token\', $wire.editToken); d.append(\'claim\', $wire.editClaim); d.append(\'touch\', \'1\'); '
            .'fetch('.json_encode(route('admin.ajax.ajaxeditpresence')).', { method: \'POST\', body: d, credentials: \'same-origin\' }); }, '.(EditGuard::HEARTBEAT * 1000).')';
        $html = '<span x-data x-init="'.e($touch).'" x-on:pagehide.window="'.e($leave).'"></span>';

        if ($this->editLocked && ($status = EditGuard::status($doc, $this->editGuardId()))['locked']) {
            $html .= EditGuardField::bannerStyle().'<span class="eg-banner eg-locked" role="status">'.e($status['text']).'</span>';
        }

        return new HtmlString($html);
    }
}
