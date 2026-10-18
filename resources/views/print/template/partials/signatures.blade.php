{{-- The two signature lines, as the built-in sheets print them (logical floats so they swap on a
     right-to-left page). Callers decide whether to include this. --}}
<div class="tpl-row tpl-signatures">
    <div class="tpl-col tpl-sign">
        <span style="float:inline-start">
            &nbsp;--------------------------------------------------
            <br>
            <strong>{{ pt('Customer Signature') }}</strong>
        </span>
    </div>

    <div class="tpl-col tpl-sign">
        <span style="float:inline-end">
            --------------------------------------------------
            <br>
            <strong>{{ pt('Authorized Signatory') }}</strong>
        </span>
    </div>
</div>
