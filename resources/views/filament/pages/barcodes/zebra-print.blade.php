{{--
  Port of includes/barcodeprintingsetup.php (ported partial
  resources/views/partials/barcodeprintingsetup.blade.php) for the Filament panel.

  The label is built as ZPL in the browser and pushed to the Zebra Browser Print
  agent running on the operator's PC (public/plugins/BarcodePrinting/*.js); there is
  no server side to this, so the legacy JavaScript is reproduced verbatim — only the
  jQuery row scraping became plain DOM reads of the same `each*` classes, which the
  Filament pages render on their own rows.

  generatezplandprint() is byte-for-byte the legacy ZPL: two labels per ^XA…^XZ
  block (odd tag = left label, even tag = right label).

  Expects: $printScope — CSS selector of the element holding the rows (default '#ej-labels').
--}}
@php
    $printScope = $printScope ?? '#ej-labels';
@endphp

<script type="text/javascript" src="{{ asset('plugins/BarcodePrinting/BrowserPrint-3.0.216.min.js') }}"></script>
<script type="text/javascript" src="{{ asset('plugins/BarcodePrinting/BrowserPrint-Zebra-1.0.216.min.js') }}"></script>
<script type="text/javascript">
var selected_device;
var devices = [];

// The legacy setup alerted on page load when Zebra Browser Print was not running (a blank
// alert) or could not list printers; the printer dropdown shows that status instead.
function setPrinterStatus(html_select, text)
{
    html_select.innerHTML = '';
    var option = document.createElement("option");
    option.text = text;
    option.value = '';
    option.disabled = true;
    option.selected = true;
    html_select.add(option);
}

function addPrinterOption(html_select, device)
{
    // drop the status line once there is a printer to show
    if (html_select.options.length && html_select.options[0].disabled) {
        html_select.remove(0);
    }
    devices.push(device);
    var option = document.createElement("option");
    option.text = device.name;
    option.value = device.uid;
    html_select.add(option);
}

function setup()
{
    var html_select = document.getElementById("selected_device");
    if (!html_select || html_select.dataset.ejReady === "1") {
        return;
    }
    html_select.dataset.ejReady = "1";
    setPrinterStatus(html_select, "Looking for printers...");

    // Get the default device from the application as a first step. Discovery takes longer to complete.
    BrowserPrint.getDefaultDevice("printer", function (device) {
        // null = Browser Print is running but has no default printer
        if (device) {
            selected_device = device;
            addPrinterOption(html_select, device);
        }

        // Discover any other devices available to the application
        BrowserPrint.getLocalDevices(function (device_list) {
            for (var i = 0; i < device_list.length; i++) {
                var other = device_list[i];
                if (!selected_device || other.uid != selected_device.uid) {
                    addPrinterOption(html_select, other);
                }
            }
            if (!selected_device) {
                if (devices.length) {
                    selected_device = devices[0];
                } else {
                    setPrinterStatus(html_select, "No printer found in Zebra Browser Print");
                }
            }
        }, function (error) {
            console.warn("Zebra Browser Print: could not list printers", error);
            if (!selected_device) {
                setPrinterStatus(html_select, "No printer found in Zebra Browser Print");
            }
        }, "printer");
    }, function (error) {
        console.warn("Zebra Browser Print not reachable", error);
        setPrinterStatus(html_select, "No printer - is Zebra Browser Print running?");
    })
}

function writeToSelectedPrinter(dataToWrite)
{
    if (!selected_device) {
        alert("No printer selected. Is Zebra Browser Print running?");
        return;
    }
    selected_device.send(dataToWrite, undefined, errorCallback);
}

var errorCallback = function (errorMessage) {
    alert("Error: " + errorMessage);
}

function onDeviceSelected(selected)
{
    for (var i = 0; i < devices.length; ++i) {
        if (selected.value == devices[i].uid) {
            selected_device = devices[i];
            return;
        }
    }
}

/** Value of the first element matching `selector` inside `row` ('' when absent). */
function ejRowValue(row, selector)
{
    var el = row.querySelector(selector);
    return el ? (el.value || '') : '';
}

/** The legacy location resolution: the selected option text of .itemsubdetaillocation (0 = none). */
function ejRowLocation(row)
{
    var select = row.querySelector('.itemsubdetaillocation');
    if (select && select.value != 0 && select.value) {
        return select.options[select.selectedIndex].text;
    }

    var fallback = row.querySelector('.eachitemsubdetaillocation');
    if (fallback && fallback.value != 0 && fallback.value
        && fallback.options[fallback.selectedIndex].text != "-") {
        return fallback.options[fallback.selectedIndex].text;
    }

    return "";
}

function generatezplandprint()
{
    var scope = document.querySelector({!! json_encode($printScope) !!});
    if (!scope) {
        return;
    }

    var checked = scope.querySelectorAll('input.ej-label-check:checked');
    var labelzpl = '';
    var tag = 1;
    var totaltag = checked.length;

    if (totaltag === 0) {
        alert("Select at least one barcode to print.");
        return;
    }

    checked.forEach(function (checkbox) {
        var tr = checkbox.closest('tr');
        var location = ejRowLocation(tr);
        var barcode = ejRowValue(tr, '.eachbarcode');
        var remarks = ejRowValue(tr, '.eachremarks');
        var gweighttag = ejRowValue(tr, '.eachgweighttag');
        var item_code = ejRowValue(tr, '.eachitem_code');

        if (tag % 2 == 1) {
            labelzpl += '^XA';
            labelzpl += '^CF0,21^FWN^BY1,2,35^FO109,130^BCN,N,N^FD' + barcode + '^FS^FO130,175^FD' + barcode + '^FS^FWI^FO235,230,1^FD' + remarks + '^FS^FO155,230,1^FD' + location + '^FS^FO235,253,1^FD' + gweighttag + ' g^FS^FO235,275,1^FD' + item_code + '^FS';

            if (tag == totaltag) {
                labelzpl += '^XZ';
            }
        } else {
            labelzpl += '^FWN^BY1,2,35^FO609,45^BCN,N,N^FD' + barcode + '^FS^FO630,90^FD' + barcode + '^FS^FWI^FO730,135,1^FD' + remarks + '^FS^FO650,135,1^FD' + location + '^FS^FO730,158,1^FD' + gweighttag + ' g^FS^FO730,180,1^FD' + item_code + '^FS';
            labelzpl += '^XZ';
        }

        tag++;
    });

    console.log(labelzpl);

    writeToSelectedPrinter(labelzpl);
}

/** The legacy .btnselectdeselect toggle. */
function ejToggleLabelChecks(button)
{
    var scope = document.querySelector({!! json_encode($printScope) !!});
    if (!scope) {
        return;
    }

    var check = button.value != 1;
    scope.querySelectorAll('input.ej-label-check').forEach(function (box) { box.checked = check; });
    button.value = check ? 1 : 0;
    button.textContent = check ? 'Deselect all' : 'Select all';
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setup);
} else {
    setup();
}
</script>

<style>
    .ej-bt { width: 100%; border-collapse: collapse; font-size: .8125rem; }
    .ej-bt th, .ej-bt td { padding: .3rem .45rem; border: 1px solid rgba(128, 128, 128, .25); vertical-align: middle; white-space: nowrap; }
    .ej-bt thead th { text-align: left; font-weight: 600; background: rgba(128, 128, 128, .08); }
    .ej-bt tr.ej-bt-total td { font-weight: 700; background: rgba(128, 128, 128, .08); }
    .ej-bt td.ej-bt-right { text-align: right; font-weight: 600; }
    .ej-bt input[type="text"], .ej-bt select {
        width: 100%; min-width: 6rem; padding: .2rem .4rem; font-size: .8125rem;
        border: 1px solid rgba(128, 128, 128, .4); border-radius: .375rem;
        background: transparent; color: inherit;
    }
    .ej-bt input[readonly] { opacity: .75; }
    .ej-bt-scroll { overflow-x: auto; }
    .ej-zebra { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
    .ej-zebra select { min-width: 14rem; padding: .35rem .5rem; border: 1px solid rgba(128, 128, 128, .4); border-radius: .5rem; background: transparent; color: inherit; }
</style>
