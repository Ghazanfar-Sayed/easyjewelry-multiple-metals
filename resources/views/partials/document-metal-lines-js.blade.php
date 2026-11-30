{{--
  The line pickers of a document of ONE metal (App\Support\DocumentMetal, added with "one metal per document"):
  window.ejDocumentMetal. Its pages send `metal` with every ajax/ajaxedit item (type 7) / barcode (type 8) lookup
  (ejDocumentMetal.id: '' on a Mixed document = no filter); a row of another metal comes back empty ({}), and
  ejDocumentMetal.refused() says why ("This barcode is Gold; this invoice is Silver.") and clears the line.

  Variables: $lineMetal (the document's metal id, null = Mixed / not chosen yet), $lineDocument ("invoice").
--}}
<script>
window.ejDocumentMetal = {
  id: @json($lineMetal !== null ? (int) $lineMetal : ''),
  name: @json($lineMetal !== null ? \App\Support\Metal::label($lineMetal) : ''),
  document: @json((string) ($lineDocument ?? 'document')),
  names: @json((object) \App\Support\Metal::options()),
  gold: {{ \App\Support\Metal::GOLD }},

  /** ajax/ajaxedit found nothing: it answers null as an empty object ({}) */
  missing: function (data) {
    return ! data || $.isEmptyObject(data);
  },

  /** a line's item (type 7) / barcode (type 8) lookup came back empty: it is of another metal */
  refused: function (id, type, $select) {
    var self = this;
    var what = Number(type) === 8 ? 'This barcode' : 'This item';
    var selectize = $select && $select.length ? $select.data('selectize') : null;

    if (selectize) {
      selectize.unlock();
      selectize.setValue('', true);
    }
    if (id === '' || id === null || id === undefined) {
      return;
    }

    $.ajax({
      url: @json(url('/ajax/ajaxedit')),
      method: 'get',
      data: {id: id, type: type},
      success: function (row) {
        var metal = ! self.missing(row) ? self.names[String(row.metal_type_id || self.gold)] : null;
        swal('Please try again !',
          metal ? what + ' is ' + metal + '; this ' + self.document + ' is ' + self.name + '.'
                : what + ' is not ' + self.name + '.',
          'error');
      }
    });
  }
};
</script>
