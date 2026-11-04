<?php

namespace App\Filament\Support;

use App\Exceptions\EditConflictException;
use App\Support\EditGuard;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Renderless;

/**
 * Concurrent edit protection on a Filament edit page (App\Support\EditGuard): the token is taken when
 * the form is filled, and a save after the record changed — or was deleted — since then is refused
 * (afterValidate, so it runs before GuardsClosingDateOnEdit's beforeSave and before anything is
 * written). The subheading shows who else has the record open, refreshed every minute.
 *
 * The document is the EditGuard::DOCS entry of the record's table; a page editing another part of a
 * row overrides editGuardDoc(). A page with its own afterSave() calls refreshEditGuard() from it.
 */
trait GuardsEditConflict
{
    public ?string $editToken = null;

    protected function editGuardDoc(): ?string
    {
        return EditGuard::docForTable($this->getRecord()->getTable());
    }

    protected function editGuardId(): int
    {
        return (int) $this->getRecord()->getKey();
    }

    protected function afterFill(): void
    {
        $this->refreshEditGuard();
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
        $this->refreshEditGuard();
    }

    /** A fresh token after the form was filled or saved (the page stays open: the next save compares with this). */
    public function refreshEditGuard(): void
    {
        if (! ($doc = $this->editGuardDoc())) {
            return;
        }
        $this->editToken = EditGuard::token($doc, $this->editGuardId());
        EditGuard::touch($doc, $this->editGuardId());
    }

    /** Called every minute by the subheading: keeps this user's presence and answers the banner text. */
    #[Renderless]
    public function editHeartbeat(): ?string
    {
        if (! ($doc = $this->editGuardDoc())) {
            return null;
        }
        EditGuard::touch($doc, $this->editGuardId());

        return EditGuard::presenceText($doc, $this->editGuardId());
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (! ($doc = $this->editGuardDoc())) {
            return null;
        }
        $text = EditGuard::presenceText($doc, $this->editGuardId());

        return new HtmlString(
            '<span x-data="{ text: '.e(json_encode($text)).' }" x-init="setInterval(() => $wire.editHeartbeat().then(t => text = t), 60000)">'
            .'<span x-show="text" x-text="text" role="status" style="display:inline-block;padding:.35rem .7rem;border-radius:.5rem;'
            .'background:rgba(245,158,11,.15);color:rgb(180,83,9);font-weight:500"'.($text ? '' : ' x-cloak').'>'.e((string) $text).'</span>'
            .'</span>'
        );
    }
}
