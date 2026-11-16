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
@if ($errors->any())
<script type="text/javascript">
$(document).ready(function(){
  swal("Please try again !", @json(implode("\n", $errors->all())), "error");
});
</script>
@endif
