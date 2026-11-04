{{--
  Concurrent edit protection (App\Support\EditGuard), inside an edit <form>:
    <x-edit-guard doc="invoice" />            an edit page (id = ?id=, or :id="$id")
    <x-edit-guard doc="party" modal />        an edit modal: ajaxedit fills the token when the modal is opened
  Renders the _edit_token EnsureFreshEdit checks on save and the "Ali also has this invoice open" banner;
  partials/edit-guard keeps the banner and the presence row up to date while the form is open.
--}}
@props(['doc', 'id' => null, 'modal' => false])
@php
    $id = $modal ? 0 : (int) ($id ?? request()->query('id'));
    $token = $modal ? '' : (string) \App\Support\EditGuard::token($doc, $id);
    if ($token !== '') {
        \App\Support\EditGuard::touch($doc, $id);
    }
    $banner = $token !== '' ? \App\Support\EditGuard::presenceText($doc, $id) : null;
@endphp
<input type="hidden" name="{{ \App\Support\EditGuard::FIELD }}" value="{{ $token }}" data-edit-guard="{{ $doc }}" @if ($modal) data-edit-modal @endif>
<div class="alert alert-warning edit-guard-banner" data-edit-guard-banner="{{ $doc }}" role="status" @if (! $banner) style="display:none" @endif>
    <i class="fas fa-user-edit mr-1"></i> <span>{{ $banner }}</span>
</div>
