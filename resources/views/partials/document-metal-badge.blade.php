{{--
  The ONE metal of a document (App\Support\DocumentMetal), shown under the branch in a Classic document
  header: "Metal: Silver" ("Mixed" for an old document of several metals). Nothing when only one metal
  type exists at all, or while the metal is still to be chosen ($metalLabel null).

  $metalChangeable: a "Change" link that reopens modals/modalchoosebranchmetal at the Metal type step
  (new documents only; the page reloads, so the lines entered so far are lost — asked first).
--}}
@if ($metalLabel !== null && count(\App\Support\Metal::all()) > 1)
  <div class="documentmetal" style="clear:both;text-align:right">
    <span class="badge badge-info documentmetalbadge" style="font-size:90%">Metal: {{ $metalLabel }}</span>
    @if (! empty($metalChangeable))
      <a href="#" class="documentmetalchange small ml-1">Change</a>
    @endif
  </div>
  @if (! empty($metalChangeable))
    <script>
    $(document).ready(function () {
      $('.documentmetalchange').on('click', function (e) {
        e.preventDefault();
        // the page opens with one empty line: ask only when a line already has an item (a bill's item_id[],
        // an invoice's productdetailsid[])
        var entered = $('select[name="item_id[]"], select[name="productdetailsid[]"]').filter(function () { return !!$(this).val(); }).length;
        if (entered > 0
            && !confirm('Changing the metal reloads the page: the lines entered so far will be lost. Continue?')) {
          return;
        }
        if (window.ejBranchMetalWizard) {
          window.ejBranchMetalWizard.change();
        }
      });
    });
    </script>
  @endif
@endif
