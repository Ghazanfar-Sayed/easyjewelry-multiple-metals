{{-- Settings > Invoice Templates (classic UI) — the designer for the retail and the wholesale
     invoice sheet. Port-era page: there is no legacy invoicetemplate.php.

     Every control group loops App\Support\InvoiceTemplate's constants, exactly as the Filament
     twin (App\Filament\Pages\InvoiceTemplates) does, so the two screens always offer the same
     options. The field names here are the same strings as the Filament state paths
     (retail[sections][logo] / retail.sections.logo), which is what makes the two provably equal.

     Two tabs rather than two pages: ~80 % of the options are shared. The nav-tabs idiom is the one
     /editrole already uses, and its Filament twin uses Tabs the way RoleForm does.

     No new JavaScript dependency: the column order travels in a visible [order] number input that
     the up/down arrows renumber, so it still works if the JS never runs. --}}
@extends('layouts.app')

@php
    use App\Support\InvoiceTemplate as T;
    // $page / $can are defined in the layout's @php block, which is NOT in scope here: Blade
    // renders a child's sections before the parent runs. Use LegacyAccess directly.
    $canGeneral = \App\Support\LegacyAccess::allows('generalset');
@endphp

@section('content')
<div class="content-wrapper">

  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-6"><h1>Settings</h1></div>
      </div>
    </div>
  </section>

  <section class="content">
    <form method="post" action="{{ url('/invoicetemplate') }}" id="templateform">
      @csrf
      <input type="hidden" name="doc" id="activedoc" value="{{ $doc }}">

      <div class="card">

        <div class="card-header">
          <h3 class="card-title">Invoice Templates</h3>
          @if ($canGeneral)
            <div class="card-tools">
              <a href="{{ url('/generalset') }}" class="btn btn-tool" title="General Settings">
                <i class="fas fa-cogs"></i> General Settings
              </a>
            </div>
          @endif
        </div>

        <div class="card-body">

          <ul class="nav nav-tabs" role="tablist">
            @foreach (T::DOCUMENTS as $key => $label)
              <li class="nav-item">
                <a class="nav-link @if ($key === $doc) active @endif" data-toggle="tab"
                   href="#tab{{ $key }}" data-doc="{{ $key }}" role="tab">
                  {{ $label }}
                  <span class="badge {{ $templates[$key]['enabled'] ? 'badge-success' : 'badge-secondary' }}">
                    {{ $templates[$key]['enabled'] ? 'My template' : 'Built-in' }}
                  </span>
                </a>
              </li>
            @endforeach
          </ul>

          <div class="tab-content pt-3">
            @foreach (T::DOCUMENTS as $key => $label)
              @php($t = $templates[$key])

              <div class="tab-pane fade @if ($key === $doc) show active @endif" id="tab{{ $key }}" role="tabpanel">

                {{-- ---------- opt in ---------- --}}
                <div class="callout callout-info">
                  <input type="hidden" name="{{ $key }}[enabled]" value="0">
                  <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input tplfield" value="1"
                           id="enabled_{{ $key }}" name="{{ $key }}[enabled]" @checked($t['enabled'])>
                    <label class="custom-control-label" for="enabled_{{ $key }}">
                      <b>Use my template for the {{ strtolower($label) }}</b>
                    </label>
                  </div>
                  <small class="text-muted">
                    Off = the built-in sheet is printed, exactly as before. Your settings below are kept either way.
                  </small>
                </div>

                {{-- ---------- page ---------- --}}
                <h5>Page</h5>
                <div class="row">
                  <div class="col-md-3">
                    <label>Paper Size</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <select class="form-control tplfield" name="{{ $key }}[paper]">
                      @foreach (T::PAPERS as $value => $text)
                        <option value="{{ $value }}" @selected($t['paper'] === $value)>{{ $text }}</option>
                      @endforeach
                    </select>
                  </div>
                  @foreach (['margin_top' => 'Margin Top (mm)', 'margin_end' => 'Margin End (mm)',
                             'margin_bottom' => 'Margin Bottom (mm)', 'margin_start' => 'Margin Start (mm)'] as $field => $text)
                    <div class="col-md-2">
                      <label>{{ $text }}</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <input type="number" min="{{ T::NUMBERS[$field][0] }}" max="{{ T::NUMBERS[$field][1] }}"
                             class="form-control tplfield" name="{{ $key }}[{{ $field }}]"
                             value="{{ $t[$field] }}" autocomplete="off">
                    </div>
                  @endforeach
                </div>
                <small class="text-muted">Margins are logical: "start" is the left edge on an English sheet and the right edge on a Persian one.</small>
                <br><br>

                {{-- ---------- typography ---------- --}}
                <h5>Typography &amp; colours</h5>
                <div class="row">
                  <div class="col-md-3">
                    <label>Font</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <select class="form-control tplfield" name="{{ $key }}[font_family]">
                      @foreach (T::FONTS as $value => $text)
                        <option value="{{ $value }}" @selected($t['font_family'] === $value)>{{ $text }}</option>
                      @endforeach
                    </select>
                    <small class="text-muted">Persian always prints in the bundled Vazirmatn font.</small>
                  </div>
                  @foreach (['font_size' => 'Font Size (pt)', 'row_height_px' => 'Row Height (px)',
                             'border_px' => 'Table Border (px)', 'min_rows' => 'Minimum Rows'] as $field => $text)
                    <div class="col-md-2">
                      <label>{{ $text }}</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <input type="number" min="{{ T::NUMBERS[$field][0] }}" max="{{ T::NUMBERS[$field][1] }}"
                             class="form-control tplfield" name="{{ $key }}[{{ $field }}]"
                             value="{{ $t[$field] }}" autocomplete="off">
                    </div>
                  @endforeach
                </div>
                <div class="row mt-2">
                  @foreach (T::COLORS as $field => [$text, $perDoc])
                    <div class="col-md-2">
                      <label>{{ $text }}</label>
                      <input type="color" class="form-control tplfield" style="height:38px;padding:3px"
                             name="{{ $key }}[colors][{{ $field }}]" value="{{ $t['colors'][$field] }}">
                    </div>
                  @endforeach
                </div>
                <br>

                {{-- ---------- sections ---------- --}}
                <h5>Sections</h5>
                <small class="text-muted d-block mb-2">
                  Switching a part off leaves it out. Switching it on never adds tax content that the
                  print language and country rules already suppress.
                </small>
                <div class="row">
                  @foreach (T::SECTIONS[$key] as $field => [$text, $help])
                    <div class="col-md-3 mb-2">
                      <input type="hidden" name="{{ $key }}[sections][{{ $field }}]" value="0">
                      <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input tplfield" value="1"
                               id="sec_{{ $key }}_{{ $field }}" name="{{ $key }}[sections][{{ $field }}]"
                               @checked(! empty($t['sections'][$field]))>
                        <label class="custom-control-label" for="sec_{{ $key }}_{{ $field }}">{{ $text }}</label>
                      </div>
                      @if ($help)<small class="text-muted">{{ $help }}</small>@endif
                    </div>
                  @endforeach
                </div>
                <br>

                {{-- ---------- customer block ---------- --}}
                <h5>Customer Block Fields</h5>
                <div class="row">
                  @foreach (T::PARTY_FIELDS as $field => $text)
                    <div class="col-md-2 mb-2">
                      <input type="hidden" name="{{ $key }}[party_fields][{{ $field }}]" value="0">
                      <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input tplfield" value="1"
                               id="pf_{{ $key }}_{{ $field }}" name="{{ $key }}[party_fields][{{ $field }}]"
                               @checked(! empty($t['party_fields'][$field]))>
                        <label class="custom-control-label" for="pf_{{ $key }}_{{ $field }}">{{ $text }}</label>
                      </div>
                    </div>
                  @endforeach
                </div>
                <br>

                {{-- ---------- columns ---------- --}}
                <h5>Item Table Columns</h5>
                <small class="text-muted d-block mb-2">
                  Use the arrows, or type an order number. A hidden column is left out of the printed
                  table and of the column totals row. The totals block under the table is separate:
                  it reads the invoice, so hiding a column never hides a total.
                </small>
                <table class="table table-sm table-bordered coltable" data-doc="{{ $key }}">
                  <thead>
                    <tr>
                      <th style="width:90px">Move</th>
                      <th style="width:80px">Order</th>
                      <th>Column</th>
                      <th>Printed Heading</th>
                      <th style="width:80px">Show</th>
                      <th style="width:130px">Align</th>
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($t['columns'] as $index => $column)
                      @php($ckey = $column['key'])
                      <tr>
                        <td class="text-center">
                          <button type="button" class="btn btn-xs btn-default colup" title="Move up"><i class="fas fa-arrow-up"></i></button>
                          <button type="button" class="btn btn-xs btn-default coldown" title="Move down"><i class="fas fa-arrow-down"></i></button>
                        </td>
                        <td>
                          <input type="number" min="1" class="form-control form-control-sm colorder tplfield"
                                 name="{{ $key }}[columns][{{ $ckey }}][order]" value="{{ $index + 1 }}">
                        </td>
                        <td>
                          <input type="hidden" name="{{ $key }}[columns][{{ $ckey }}][key]" value="{{ $ckey }}">
                          <b>{{ T::COLUMNS[$key][$ckey] }}</b>
                        </td>
                        <td>
                          <input type="text" maxlength="40" class="form-control form-control-sm tplfield"
                                 name="{{ $key }}[columns][{{ $ckey }}][label]"
                                 value="{{ $column['label'] }}" placeholder="{{ T::COLUMNS[$key][$ckey] }}">
                        </td>
                        <td class="text-center">
                          <input type="hidden" name="{{ $key }}[columns][{{ $ckey }}][visible]" value="0">
                          <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input tplfield" value="1"
                                   id="col_{{ $key }}_{{ $ckey }}"
                                   name="{{ $key }}[columns][{{ $ckey }}][visible]" @checked($column['visible'])>
                            <label class="custom-control-label" for="col_{{ $key }}_{{ $ckey }}"></label>
                          </div>
                        </td>
                        <td>
                          <select class="form-control form-control-sm tplfield" name="{{ $key }}[columns][{{ $ckey }}][align]">
                            @foreach (T::ALIGNMENTS as $value => $text)
                              <option value="{{ $value }}" @selected($column['align'] === $value)>{{ $text }}</option>
                            @endforeach
                          </select>
                        </td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>

                {{-- ---------- texts ---------- --}}
                <h5>Texts</h5>
                <div class="row">
                  @foreach (['header_note' => 'Header Note', 'footer_text' => 'Footer', 'terms' => 'Terms &amp; Conditions'] as $field => $text)
                    <div class="col-md-4">
                      <label>{!! $text !!}</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <textarea rows="3" maxlength="{{ T::TEXT_LIMITS[$field] }}" class="form-control tplfield"
                                name="{{ $key }}[{{ $field }}]">{{ $t[$field] }}</textarea>
                    </div>
                  @endforeach
                </div>
                <small class="text-muted">Plain text; line breaks are kept. HTML is printed as typed, never as markup.</small>
                <br><br>

                {{-- ---------- stamp ---------- --}}
                <h5>Stamp</h5>
                <div class="row">
                  <div class="col-md-3">
                    <label>Stamp Position</label>
                    <select class="form-control tplfield" name="{{ $key }}[stamp_align]">
                      @foreach (T::ALIGNMENTS as $value => $text)
                        <option value="{{ $value }}" @selected($t['stamp_align'] === $value)>{{ $text }}</option>
                      @endforeach
                    </select>
                  </div>
                  @foreach (['stamp_width_mm' => 'Stamp Width (mm)', 'stamp_offset_mm' => 'Stamp Offset (mm)'] as $field => $text)
                    <div class="col-md-2">
                      <label>{{ $text }}</label>
                      <input type="number" min="{{ T::NUMBERS[$field][0] }}" max="{{ T::NUMBERS[$field][1] }}"
                             class="form-control tplfield" name="{{ $key }}[{{ $field }}]"
                             value="{{ $t[$field] }}" autocomplete="off">
                    </div>
                  @endforeach
                  <div class="col-md-3">
                    <label>&nbsp;</label>
                    <div>
                      <input type="hidden" name="{{ $key }}[repeat_heading]" value="0">
                      <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input tplfield" value="1"
                               id="rh_{{ $key }}" name="{{ $key }}[repeat_heading]" @checked($t['repeat_heading'])>
                        <label class="custom-control-label" for="rh_{{ $key }}">Repeat headings on page 2</label>
                      </div>
                    </div>
                  </div>
                </div>
                <small class="text-muted">A negative offset lifts the stamp up into the blank band of the table.</small>
                <br><br>

                <button type="submit" name="reset_{{ $key }}" value="1" class="btn btn-outline-danger btn-sm"
                        onclick="return confirm('Restore the built-in {{ strtolower($label) }} template? Your changes to it are lost.');">
                  <i class="fas fa-undo"></i> Restore Defaults
                </button>
              </div>
            @endforeach
          </div>

          {{-- ---------- preview ---------- --}}
          <hr>
          <div class="row">
            <div class="col-md-6">
              <h5 class="d-inline">Preview</h5>
              <span class="badge badge-warning">Sample data &mdash; not a real invoice</span>
            </div>
            <div class="col-md-6 text-right">
              <div class="custom-control custom-switch d-inline-block mr-3">
                <input type="checkbox" class="custom-control-input" id="autopreview" checked>
                <label class="custom-control-label" for="autopreview">Auto refresh</label>
              </div>
              <button type="button" class="btn btn-sm btn-outline-primary" id="refreshpreview">
                <i class="fas fa-sync"></i> Refresh
              </button>
              <a href="{{ url('/invoicetemplate?preview='.$doc) }}" target="_blank"
                 class="btn btn-sm btn-outline-secondary" id="openpreview">
                <i class="fas fa-external-link-alt"></i> Open in new tab
              </a>
            </div>
          </div>
          <iframe id="previewframe" title="Template preview"
                  style="width:100%;height:900px;border:1px solid #ced4da;background:#e9ecef"></iframe>
        </div>

        <div class="card-footer">
          <button class="btn btn-success btn-flat" style="float:right" type="submit" name="save" value="save">Save</button>
        </div>

      </div>
    </form>
  </section>
</div>
@endsection

@push('scripts')
<script>
$(function () {

    // The active tab drives both the hidden doc field (so Save returns here) and the preview.
    $('a[data-toggle="tab"]').on('shown.bs.tab', function () {
        var doc = $(this).data('doc');
        $('#activedoc').val(doc);
        $('#openpreview').attr('href', '{{ url('/invoicetemplate') }}?preview=' + doc);
        refreshPreview();
    });

    // Reorder by swapping rows, then renumbering the visible order inputs. The [order] field is
    // what the server reads, so this works with or without the arrows.
    $(document).on('click', '.colup, .coldown', function () {
        var $row = $(this).closest('tr');
        var $swap = $(this).hasClass('colup') ? $row.prev('tr') : $row.next('tr');

        if (! $swap.length) { return; }

        $(this).hasClass('colup') ? $row.insertBefore($swap) : $row.insertAfter($swap);
        $row.closest('tbody').find('tr').each(function (i) { $(this).find('.colorder').val(i + 1); });
        refreshPreview();
    });

    var timer = null;

    function refreshPreview() {
        if (! $('#autopreview').is(':checked')) { return; }

        clearTimeout(timer);
        timer = setTimeout(function () {
            // Posts the UNSAVED form; the controller renders it over sample data and writes
            // nothing. srcdoc keeps the sheet's @page / print CSS out of this page.
            $.post('{{ url('/invoicetemplate') }}',
                $('#templateform').serialize() + '&preview=' + $('#activedoc').val(),
                function (html) { document.getElementById('previewframe').srcdoc = html; });
        }, 400);
    }

    $(document).on('change', '.tplfield', refreshPreview);
    $('#refreshpreview').on('click', function () { clearTimeout(timer); refreshPreview(); });
    $('#autopreview').on('change', refreshPreview);

    refreshPreview();
});
</script>
@endpush
