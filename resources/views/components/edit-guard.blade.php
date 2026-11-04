{{--
  Concurrent edit protection (App\Support\EditGuard), inside an edit <form>:
    <x-edit-guard doc="invoice" />            an edit page (id = ?id=, or :id="$id")
    <x-edit-guard doc="party" modal />        an edit modal: ajaxedit fills the token when the modal is opened
  Renders the _edit_token EnsureFreshEdit checks on save. Opening the page saves who has it open
  (tbl_edit_presence); when another user has it open already the form is read-only with "This invoice
  is opened by Ali …". partials/edit-guard removes the record when the page is closed or left.
--}}
@props(['doc', 'id' => null, 'modal' => false])
@php
    $id = $modal ? 0 : (int) ($id ?? request()->query('id'));
    $token = $modal ? '' : (string) \App\Support\EditGuard::token($doc, $id);
    $status = $token !== '' ? \App\Support\EditGuard::claim($doc, $id) : ['locked' => false, 'text' => null, 'claim' => null];
@endphp
<input type="hidden" name="{{ \App\Support\EditGuard::FIELD }}" value="{{ $token }}" data-edit-guard="{{ $doc }}" data-edit-locked="{{ $status['locked'] ? 1 : 0 }}" data-edit-claim="{{ $status['claim'] }}" @if ($modal) data-edit-modal @endif>
<div class="alert alert-danger edit-guard-banner" data-edit-guard-banner="{{ $doc }}" role="status" @if (! $status['text']) style="display:none" @endif>
    <i class="fas fa-lock mr-1"></i> <span>{{ $status['text'] }}</span>
</div>
