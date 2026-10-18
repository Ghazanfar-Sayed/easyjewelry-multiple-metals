{{-- The branch footer, reproducing the built-in sheets' line: branch address, mobile number,
     e-mail and the company website from Settings > General. Callers decide whether to include
     this; the user's own footer text is printed by body.blade.php above it. --}}
<div class="tpl-rule" style="height:2px;border-width:1px"></div>

<div class="tpl-footer">
    @if (($rowbranch->address ?? '') != ''): {{ $rowbranch->address }}<br>@endif
    @if (($rowbranch->mobile_number ?? '') != '')&nbsp;&nbsp;&nbsp;: {{ $rowbranch->mobile_number }}@endif
    @if (($rowbranch->email ?? '') != '')&nbsp;&nbsp;&nbsp;: {{ $rowbranch->email }}@endif
    @if (cfg('website') != '')&nbsp;&nbsp;&nbsp;: {{ cfg('website') }}@endif
</div>
