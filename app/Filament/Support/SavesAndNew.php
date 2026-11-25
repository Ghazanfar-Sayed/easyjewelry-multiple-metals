<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * PORT-ERA ADDITION: "Save & Close" / "Save & New" on a Filament create page (Quickbook style),
 * the panel side of App\Support\SaveAndNew.
 *
 *  - Save & Close (Ctrl+S): Filament's Create, goes to getRedirectUrl() as before;
 *  - Save & New (Ctrl+Shift+S): Filament's "Create & create another", the form is filled fresh
 *    (mount defaults) and the saved notification links to the saved document (savedRecordUrl()).
 *
 * A page that needs more than a fresh form after Save & New (a new next number, a chosen branch kept)
 * overrides afterSaveAndNew().
 */
trait SavesAndNew
{
    public function canCreateAnother(): bool
    {
        return true;
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Save & Close')->color('gray');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Save & New')->color('primary');
    }

    /** Set when this request saved a record (getCreatedNotification() runs only after a save went through). */
    protected bool $savedThisRequest = false;

    /**
     * The button last pressed was Save & New. Kept between requests (public) so a save stopped for the
     * closing-date password resumes as Save & New (GuardsClosingDateOnCreate::resumeAfterClosingPassword()).
     */
    public bool $saveAndNewPressed = false;

    /** Save & Close submits here (not straight to create()), so the last button pressed is known. */
    protected function getSubmitFormLivewireMethodName(): string
    {
        return 'saveAndClose';
    }

    public function saveAndClose(): void
    {
        $this->saveAndNewPressed = false;

        $this->create();
    }

    public function createAnother(): void
    {
        $this->saveAndNewPressed = true;
        $this->savedThisRequest = false;

        parent::createAnother();

        if ($this->savedThisRequest && $this->record === null) {
            $this->afterSaveAndNew();
        }
    }

    /** Hook after Save & New refilled the form. */
    protected function afterSaveAndNew(): void {}

    /** Where the Save & New notification links to: the resource's view page of the saved record (null: no link). */
    protected function savedRecordUrl(): ?string
    {
        $record = $this->getRecord();
        $resource = $this->getResource();

        if ($record === null || ! $resource::hasPage('view')) {
            return null;
        }

        return $resource::getUrl('view', ['record' => $record]);
    }

    /** A page with its own getCreatedNotification() builds it and returns savedNotification($itsNotification). */
    protected function getCreatedNotification(): ?Notification
    {
        return $this->savedNotification(parent::getCreatedNotification());
    }

    protected function savedNotification(?Notification $notification): ?Notification
    {
        $this->savedThisRequest = true;
        $url = $notification ? $this->savedRecordUrl() : null;

        return $url === null ? $notification : $notification->actions([
            Action::make('viewSaved')->label('View / Print')->url($url, shouldOpenInNewTab: true)->button()->size('sm'),
        ]);
    }
}
