{{-- Flash SweetAlert popup: the legacy pages echoed <script>swal(...)</script> after a failed POST --}}
@if (session('swal') && ! empty(session('swal')['url']))
{{-- with a link: the page the record is changed from (e.g. the Corporate Tax provision journal) --}}
<script type="text/javascript">
$(document).ready(function(){
  swal({ title: @json(session('swal')['title'] ?? ''), text: @json(session('swal')['text'] ?? ''), icon: @json(session('swal')['icon'] ?? 'error'),
    buttons: { cancel: 'Close', open: { text: @json(session('swal')['link'] ?? 'Open'), value: 'open' } } })
    .then(function (value) { if (value === 'open') { window.location.href = @json(session('swal')['url']); } });
});
</script>
@elseif (session('swal'))
<script type="text/javascript">
$(document).ready(function(){
  swal(@json(session('swal')['title'] ?? ''), @json(session('swal')['text'] ?? ''), @json(session('swal')['icon'] ?? 'error'));
});
</script>
@endif
@if (session(\App\Support\SaveAndNew::NOTICE))
{{-- Save & New (App\Support\SaveAndNew): a notice that does not block the next entry, with a link to the saved document --}}
@php($ejSaved = session(\App\Support\SaveAndNew::NOTICE))
<div id="ej-saved-notice" role="status" style="position:fixed;top:60px;right:16px;z-index:2000;max-width:calc(100vw - 32px);background:#00a65a;color:#fff;padding:10px 14px;border-radius:3px;box-shadow:0 2px 8px rgba(0,0,0,.25);font-size:14px">
  <i class="fa fa-check"></i> {{ $ejSaved['text'] ?? 'Saved' }}
  @if (! empty($ejSaved['url']))
    &nbsp;<a href="{{ $ejSaved['url'] }}" target="_blank" rel="noopener" style="color:#fff;text-decoration:underline;font-weight:bold">{{ $ejSaved['link'] ?? 'View / Print' }}</a>
  @endif
  <a href="#" onclick="this.parentNode.remove();return false" aria-label="Close" style="color:#fff;margin-left:10px">&times;</a>
</div>
<script type="text/javascript">setTimeout(function () { var n = document.getElementById('ej-saved-notice'); if (n) { n.remove(); } }, 10000);</script>
@endif
@if ($errors->any())
<script type="text/javascript">
$(document).ready(function(){
  swal("Please try again !", @json(implode("\n", $errors->all())), "error");
});
</script>
@endif
