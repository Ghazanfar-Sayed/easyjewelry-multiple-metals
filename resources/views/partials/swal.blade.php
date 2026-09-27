{{-- Flash SweetAlert popup: the legacy pages echoed <script>swal(...)</script> after a failed POST --}}
@if (session('swal'))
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
