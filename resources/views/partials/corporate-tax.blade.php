{{--
    UAE Corporate Tax computation (App\Services\CorporateTaxService::compute()), shared by the classic page
    /corporatetax, its print view and the panel's Corporate Tax page. Styled inline (no Tailwind in custom
    Filament views, and it has to print).

    $ct        the computation
    $saved     the tbl_corporate_tax row of the year, or null
    $money     fn (float): string
    $sbrInput  null (print: the election as text) or fn (): string — the attributes of the SBR checkbox
--}}
@php
  $ctTrn = trim((string) cfg('ct_trn'));
  $dmy = fn (?string $d): string => $d ? date('d/m/Y', strtotime($d)) : '';
  $cell = 'padding:6px 10px;border-bottom:1px solid rgba(128,128,128,.25);';
  $num = $cell.'text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;';
  $sub = 'padding:3px 10px 3px 28px;border-bottom:1px solid rgba(128,128,128,.12);opacity:.75;font-size:.9em;';
  $subNum = $sub.'padding-left:10px;text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;';
  $box = 'border:1px solid rgba(128,128,128,.3);border-radius:6px;padding:12px 14px;margin-top:16px;';
  $muted = 'opacity:.7;font-size:.9em;';
  $posted = $saved && $saved->posted_at;
  $journalExists = $saved && $saved->journal_id && \Illuminate\Support\Facades\DB::table('tbl_journal')->where('id', $saved->journal_id)->exists();
  $revenueShare = $ct['sbr_limit'] > 0 ? min(100, max(0, $ct['revenue'] / $ct['sbr_limit'] * 100)) : 0;
@endphp

<div class="ej-ct">
  {{-- CT TRN and period --}}
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;margin-bottom:10px">
    <div>
      <div style="font-weight:600;font-size:1.1em">Corporate Tax computation — FY {{ $ct['year'] }}</div>
      <div style="{{ $muted }}">Tax period {{ $dmy($ct['period_from']) }} – {{ $dmy($ct['period_to']) }} · all branches</div>
    </div>
    <div style="text-align:right">
      <div>Corporate Tax TRN: <b>{{ $ctTrn !== '' ? $ctTrn : '—' }}</b></div>
      @if ($ctTrn === '')
        <div style="{{ $muted }}">Not set: Settings &gt; General</div>
      @endif
    </div>
  </div>

  {{-- the computation --}}
  <table style="width:100%;border-collapse:collapse">
    <tbody>
      <tr>
        <td style="{{ $cell }}">Revenue</td>
        <td style="{{ $num }}">{{ $money($ct['revenue']) }}</td>
      </tr>
      {{-- metal types: the metal sales (less returns) of the revenue by metal — a breakdown, every metal counts --}}
      @foreach ($ct['revenue_metals'] ?? [] as $metalName => $metalRevenue)
        <tr class="ct-revenue-metal">
          <td style="{{ $sub }}font-style:italic">of which metal sales (net of returns) — {{ $metalName }}</td>
          <td style="{{ $subNum }}font-style:italic">{{ $money($metalRevenue) }}</td>
        </tr>
      @endforeach
      <tr>
        <td style="{{ $cell }}">Net profit per accounts</td>
        <td style="{{ $num }}">{{ $money($ct['accounting_profit']) }}</td>
      </tr>
      <tr>
        <td style="{{ $cell }}">+ Corporate Tax expense add-back <span style="{{ $muted }}">(not deductible)</span></td>
        <td style="{{ $num }}">{{ $money($ct['ct_expense_addback']) }}</td>
      </tr>
      <tr>
        <td style="{{ $cell }}">+ Add-backs</td>
        <td style="{{ $num }}">{{ $money($ct['addbacks_total']) }}</td>
      </tr>
      @foreach ($ct['addbacks'] as $line)
        <tr>
          <td style="{{ $sub }}">{{ $line['description'] !== '' ? $line['description'] : '(no description)' }}</td>
          <td style="{{ $subNum }}">{{ $money($line['amount']) }}</td>
        </tr>
      @endforeach
      <tr>
        <td style="{{ $cell }}">− Deductions</td>
        <td style="{{ $num }}">{{ $money(-$ct['deductions_total']) }}</td>
      </tr>
      @foreach ($ct['deductions'] as $line)
        <tr>
          <td style="{{ $sub }}">{{ $line['description'] !== '' ? $line['description'] : '(no description)' }}</td>
          <td style="{{ $subNum }}">{{ $money(-$line['amount']) }}</td>
        </tr>
      @endforeach
      <tr>
        <td style="{{ $cell }}">− Loss relief
          <span style="{{ $muted }}">(losses b/f {{ $money($ct['losses_bf']) }}, at most 75% of {{ $money(max(0, $ct['taxable_before_losses'])) }})</span></td>
        <td style="{{ $num }}">{{ $money(-$ct['loss_relief']) }}</td>
      </tr>
      <tr style="font-weight:600">
        <td style="{{ $cell }}">Taxable income
          @if ($ct['sbr_applied'])
            <span style="{{ $muted }};font-weight:normal">(Small Business Relief: nil)</span>
          @endif
        </td>
        <td style="{{ $num }}">{{ $money($ct['taxable_income']) }}</td>
      </tr>
      <tr>
        <td style="{{ $cell }}">0% band</td>
        <td style="{{ $num }}">{{ $money($ct['zero_band']) }}</td>
      </tr>
      <tr style="font-weight:700;font-size:1.05em">
        <td style="{{ $cell }}border-bottom:2px solid rgba(128,128,128,.5)">Corporate Tax due at 9%</td>
        <td style="{{ $num }}border-bottom:2px solid rgba(128,128,128,.5)">{{ $money($ct['ct_due']) }}</td>
      </tr>
    </tbody>
  </table>

  {{-- Small Business Relief --}}
  <div style="{{ $box }}">
    <div style="font-weight:600;margin-bottom:6px">Small Business Relief</div>
    <div>Revenue {{ $money($ct['revenue']) }} of the {{ $money($ct['sbr_limit']) }} limit</div>
    <div style="height:6px;border-radius:3px;background:rgba(128,128,128,.2);margin:6px 0 10px;overflow:hidden">
      <div style="height:6px;width:{{ number_format($revenueShare, 1, '.', '') }}%;background:{{ $ct['revenue'] <= $ct['sbr_limit'] ? '#28a745' : '#dc3545' }}"></div>
    </div>
    @if ($sbrInput)
      <label style="font-weight:normal;margin:0;{{ $ct['sbr_available_for_period'] ? '' : 'opacity:.6;' }}">
        <input type="checkbox" {!! $sbrInput() !!} @checked($ct['sbr_elected']) @disabled(! $ct['sbr_available_for_period'])>
        Elect Small Business Relief
      </label>
    @else
      <div>Elected: <b>{{ $ct['sbr_applied'] ? 'Yes' : 'No' }}</b></div>
    @endif
    @unless ($ct['sbr_available_for_period'])
      <div style="color:#dc3545;margin-top:4px">{{ \App\Services\CorporateTaxService::SBR_NOT_AVAILABLE }}</div>
    @endunless
    <div style="{{ $muted }};margin-top:4px">{{ $ct['sbr_reason'] }}</div>
  </div>

  {{-- the provision --}}
  <div style="{{ $box }}">
    <div style="font-weight:600;margin-bottom:6px">Provision</div>
    @if ($posted && $journalExists)
      <div>Posted {{ $money((float) $saved->ct_due) }} on {{ date('d/m/Y H:i', strtotime($saved->posted_at)) }}
        by {{ \App\Services\CorporateTaxService::userName($saved->posted_by) ?: 'user #'.$saved->posted_by }}
        · journal #{{ $saved->journal_id }} dated {{ $dmy($ct['period_to']) }}
        (Dr {{ \App\Services\CorporateTaxService::EXPENSE_ACCOUNT }}, Cr {{ \App\Services\CorporateTaxService::PAYABLE_ACCOUNT }})</div>
      @if (round((float) $saved->ct_due, 2) != round($ct['ct_due'], 2))
        <div style="color:#d39e00;margin-top:4px">The CT due is now {{ $money($ct['ct_due']) }}: post the provision again to update the journal.</div>
      @endif
    @elseif ($posted)
      <div>Posted on {{ date('d/m/Y H:i', strtotime($saved->posted_at)) }} with no Corporate Tax due: no journal.</div>
      @if ($ct['ct_due'] > 0)
        <div style="color:#d39e00;margin-top:4px">The CT due is now {{ $money($ct['ct_due']) }}: post the provision again.</div>
      @endif
    @else
      <div>Not posted</div>
    @endif
  </div>
</div>
