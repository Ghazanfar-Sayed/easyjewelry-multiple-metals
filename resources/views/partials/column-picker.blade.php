{{-- "Columns": tick the columns of a table to show, as the panel's tables do (View Invoices). The choice is kept in
     this browser, and the page's Excel / CSV links (.ej-export-link) get ?cols= so the file has the columns shown.
     $table: the table's CSS selector (its <th> and <td> carry data-col); $storage: the key the choice is kept under;
     $columns: key => ['label' => …, 'hidden' => starts hidden] (e.g. App\Services\EInvoice\EInvoiceExport::REGISTER_COLUMNS). --}}
@php($pickerId = \Illuminate\Support\Str::slug($storage))
<div class="btn-group ej-colpicker" data-table="{{ $table }}" data-storage="{{ $storage }}">
  <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" data-flip="false" aria-haspopup="true" aria-expanded="false" title="Show or hide columns">
    <i class="fas fa-columns" style="color: #495057"></i> Columns
  </button>
  <div class="dropdown-menu dropdown-menu-right p-2" style="min-width: 13rem; max-height: 60vh; overflow-y: auto">
    @foreach ($columns as $key => $column)
      <div class="custom-control custom-checkbox">
        <input type="checkbox" class="custom-control-input ej-colpicker-col" id="{{ $pickerId }}-{{ $key }}" value="{{ $key }}"
          data-default="{{ $column['hidden'] ? 0 : 1 }}" @checked(! $column['hidden'])>
        <label class="custom-control-label font-weight-normal" for="{{ $pickerId }}-{{ $key }}">{{ $column['label'] }}</label>
      </div>
    @endforeach
    <div class="dropdown-divider"></div>
    <button type="button" class="btn btn-link btn-sm p-0 ej-colpicker-reset">Reset to default</button>
  </div>
</div>

@once
  @push('scripts')
  <script>
  $(function () {
    $('.ej-colpicker').each(function () {
      var $picker = $(this), $table = $($picker.data('table')), storage = String($picker.data('storage'));
      var $boxes = $picker.find('.ej-colpicker-col');
      var saved = null;
      try { saved = JSON.parse(window.localStorage.getItem(storage) || 'null'); } catch (e) { saved = null; }
      // a column added since the choice was kept starts as it does by default
      if (saved && typeof saved === 'object') {
        $boxes.each(function () { if (Object.prototype.hasOwnProperty.call(saved, this.value)) { this.checked = !! saved[this.value]; } });
      }
      function apply(keep) {
        var shown = [], choice = {};
        $boxes.each(function () {
          $table.find('[data-col="' + this.value + '"]').toggleClass('d-none', ! this.checked);
          choice[this.value] = this.checked;
          if (this.checked) { shown.push(this.value); }
        });
        // the last column shown cannot be hidden
        $boxes.prop('disabled', false);
        if (shown.length === 1) { $boxes.filter(':checked').prop('disabled', true); }
        $('.ej-export-link').each(function () {
          var url = new URL(this.href, window.location.href);
          url.searchParams.set('cols', shown.join(','));
          this.href = url.toString();
        });
        if (keep) { try { window.localStorage.setItem(storage, JSON.stringify(choice)); } catch (e) {} }
      }
      $picker.find('.dropdown-menu').on('click', function (e) { e.stopPropagation(); });
      $boxes.on('change', function () { apply(true); });
      $picker.find('.ej-colpicker-reset').on('click', function () {
        $boxes.each(function () { this.checked = String($(this).data('default')) === '1'; });
        try { window.localStorage.removeItem(storage); } catch (e) {}
        apply(false);
      });
      apply(false);
    });
  });
  </script>
  @endpush
@endonce
