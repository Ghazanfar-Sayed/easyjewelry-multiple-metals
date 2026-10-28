{{-- The script of the TradeAnalysis pages: DataTables in the server's order with the export buttons ($title,
     $columns = the exported column indexes), the date pickers, and the Filter button. --}}
<script>
$(document).ready(function(){

    $('#table').DataTable({
        "scrollX": true,
        dom: 'Bfrtip',
        paging: false,
        "order": [],
        buttons: ['copy', 'csv', 'excel', 'pdf', 'print'].map(function (extend) {
            return { extend: extend, className: 'btn btn-secondary', exportOptions: {columns: @json($columns)}, title: @json($title), footer: true };
        })
    });

    $('#fromdate,#todate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy',
    });

   $("#filterbydate").on("click", function () {
    var query = {};
    $('#fromdate,#todate').each(function () {
        query[this.id] = $(this).val();
    });
    $('[data-filter]').each(function () {
        query[$(this).data('filter')] = $(this).val();
    });
    window.location = window.location.pathname + "?" + $.param(query);
   });

});
</script>
