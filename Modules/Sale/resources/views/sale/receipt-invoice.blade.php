{{--
    Seglo POS receipt / invoice.
    One layout for both paper sizes: 80mm thermal (default) and A4.
    The paper size is chosen on the page (remembered in the browser) or with ?size=80mm|a4.
--}}
@php
    $invConfig = session('company.invoice_configuration') ? json_decode(session('company.invoice_configuration'), true) : [];
    $invConfig = is_array($invConfig) ? $invConfig : [];

    $businessName = session('company.business_name', '');
    $outlet = $sale->outlet;
    $addressLine = trim(implode(', ', array_filter([
        $outlet->address ?? null,
    ])));
    $outletPhone = $outlet->phone ?? null;

    $cashier = $sale->user->name ?? ($sale->employee->name ?? '');
    $invoiceDate = $sale->date_time ?: ($sale->sale_date ?: $sale->created_at);

    $customer = $sale->customer;
    $customerName = $customer->name ?? __('Walk-in Customer');

    // Group identical lines (same item + price) into one row.
    $rows = [];
    foreach ($sale->saleDetails ?? [] as $detail) {
        $key = ($detail->item_id ?? 0) . '|' . $detail->menu_unit_price . '|' . $detail->menu_price_with_discount
            . (($detail->item->type ?? null) === 'Medicine_Product' ? '|' . md5((string) $detail->expiry_imei_serial) : '');
        if (!isset($rows[$key])) {
            $rows[$key] = ['detail' => $detail, 'qty' => 0, 'total' => 0, 'serials' => []];
        }
        $rows[$key]['qty'] += (float) $detail->qty;
        $rows[$key]['total'] += (float) $detail->qty * (float) $detail->menu_price_with_discount;
        if (!empty($detail->expiry_imei_serial)) {
            $rows[$key]['serials'][] = $detail->expiry_imei_serial;
        }
    }

    // Tax summary from the sale's VAT objects.
    $summaryTaxes = [];
    $vatObjects = $sale->sale_vat_objects ? json_decode($sale->sale_vat_objects, true) : [];
    foreach (is_array($vatObjects) ? $vatObjects : [] as $v) {
        $name = $v['tax_field_type'] ?? $v['tax_field_name'] ?? '';
        if ($name === '') continue;
        $summaryTaxes[$name] ??= ['amount' => 0, 'rate' => (float) ($v['tax_field_percentage'] ?? 0)];
        $summaryTaxes[$name]['amount'] += (float) ($v['tax_field_amount'] ?? 0);
    }

    $total = (float) ($sale->total_payable ?? $sale->grand_total);
    $paid = (float) $sale->paid_amount;
    $due = (float) $sale->due_amount;
    if ($due <= 0.0001) {
        $settlement = __('PAID IN FULL');
    } elseif ($paid > 0) {
        $settlement = __('PART PAYMENT');
    } else {
        $settlement = __('UNPAID');
    }

    $showLogo = session('company.inv_logo_is_show') === 'Yes' && session('company.invoice_logo');
    $requestedSize = strtolower((string) request('size', ''));
    $requestedSize = in_array($requestedSize, ['80mm', 'a4'], true) ? $requestedSize : '';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Invoice') }} {{ $sale->sale_no }}</title>
    <style id="page-size">@page { size: 80mm auto; margin: 0; }</style>
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #000;
            background: #e9ecef;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* ---------- Toolbar (screen only) ---------- */
        .toolbar {
            position: sticky; top: 0; z-index: 10;
            display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 10px;
            padding: 10px; background: #fff; border-bottom: 1px solid #ccc;
            font-size: 14px;
        }
        .toolbar label { font-weight: 600; }
        .toolbar .seg { display: inline-flex; border: 1px solid #0b7d7d; border-radius: 6px; overflow: hidden; }
        .toolbar .seg button { border: 0; background: #fff; color: #0b7d7d; padding: 7px 14px; font-weight: 600; cursor: pointer; }
        .toolbar .seg button.active { background: #0b7d7d; color: #fff; }
        .toolbar .btn { border: 0; border-radius: 6px; padding: 8px 18px; font-weight: 600; cursor: pointer; }
        .toolbar .btn-print { background: #0b7d7d; color: #fff; }
        .toolbar .btn-close { background: #e9ecef; color: #333; }
        .closing-note { width: 100%; text-align: center; font-size: 13px; color: #555; display: none; }
        .closing-note.show { display: block; }
        .closing-note a { color: #0b7d7d; font-weight: 600; cursor: pointer; }

        .sheet-wrap { padding: 16px 8px 40px; display: flex; justify-content: center; }
        .receipt { background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.15); }

        /* ---------- Receipt layout ---------- */
        .receipt { font-size: 12px; line-height: 1.35; }
        .head { text-align: center; margin-bottom: 6px; }
        .head .logo { max-height: 48px; max-width: 70%; margin-bottom: 4px; }
        .head .biz { font-size: 1.45em; font-weight: 800; letter-spacing: .3px; text-transform: uppercase; margin: 0; }
        .head .addr { margin: 2px 0 0; }
        .head .title { font-size: 1.4em; font-weight: 800; letter-spacing: 1px; margin: 4px 0 0; }

        .box { border: 1.5px solid #000; border-radius: 4px; padding: 5px 7px; margin-top: 6px; }
        .box-title { font-weight: 800; text-transform: uppercase; letter-spacing: .5px; }
        .box-title.ruled { border-bottom: 1px dashed #000; padding-bottom: 3px; margin-bottom: 3px; }

        .kv { width: 100%; border-collapse: collapse; }
        .kv td { padding: 1px 0; vertical-align: top; }
        .kv td.k { font-weight: 700; text-transform: uppercase; white-space: nowrap; padding-right: 6px; }
        .kv td.v { text-align: right; font-weight: 600; }

        .cust-name { font-weight: 800; font-size: 1.15em; }

        table.items { width: 100%; border-collapse: collapse; margin-top: 6px; border: 1.5px solid #000; }
        table.items th, table.items td { border: 1px solid #000; padding: 3px 4px; vertical-align: top; }
        table.items th { font-weight: 800; text-transform: uppercase; text-align: right; }
        table.items th:first-child, table.items td:first-child { text-align: left; }
        table.items td { text-align: right; }
        .item-name { font-weight: 800; text-transform: uppercase; }
        .sku { display: inline-block; border: 1px solid #000; border-radius: 3px; padding: 0 4px; margin-top: 2px; font-size: .85em; font-weight: 700; }
        .muted { font-size: .85em; }

        .sum { width: 100%; border-collapse: collapse; }
        .sum td { padding: 2px 0; }
        .sum td:last-child { text-align: right; font-weight: 700; }
        .sum tr.total td { border-top: 1.5px solid #000; border-bottom: 1.5px solid #000; padding: 4px 0; font-size: 1.3em; font-weight: 800; }
        .sum tr.paid td { font-weight: 700; }

        .status { display: flex; justify-content: space-between; align-items: center; font-weight: 800; text-transform: uppercase; }

        table.pay { width: 100%; border-collapse: collapse; margin-top: 3px; }
        table.pay th { text-align: left; font-weight: 800; text-transform: uppercase; border-bottom: 1px dashed #000; padding: 2px 0; }
        table.pay th:last-child, table.pay td:last-child { text-align: right; }
        table.pay td { padding: 3px 0; font-weight: 600; vertical-align: top; }

        .foot { text-align: center; margin-top: 8px; padding-top: 5px; border-top: 1px solid #000; font-size: .9em; }
        .foot .custom { margin-bottom: 4px; }

        /* ---------- 80mm thermal ---------- */
        body.paper-80 .receipt { width: 80mm; padding: 2mm 2.5mm 4mm; }

        /* ---------- A4: full printable width, two-column info boxes ---------- */
        body.paper-a4 .receipt { width: 210mm; min-height: 297mm; padding: 10mm; font-size: 13.5px; }
        body.paper-a4 .head .biz { font-size: 1.9em; }
        body.paper-a4 .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        body.paper-a4 .info-grid .box { margin-top: 6px; }
        body.paper-a4 .bottom-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; align-items: start; }
        body.paper-a4 .bottom-grid .summary-col { grid-column: 2; grid-row: 1 / span 2; }

        @media print {
            body { background: #fff; }
            .toolbar, .closing-note { display: none !important; }
            .sheet-wrap { padding: 0; display: block; }
            .receipt { box-shadow: none; }
            body.paper-80 .receipt { width: 80mm; }
            body.paper-a4 .receipt { width: 100%; min-height: 0; padding: 0; }
        }
    </style>
</head>
<body class="paper-80">

<div class="toolbar">
    <label>{{ __('Paper') }}:</label>
    <div class="seg" role="group" aria-label="{{ __('Paper size') }}">
        <button type="button" data-size="80mm">80mm {{ __('Thermal') }}</button>
        <button type="button" data-size="a4">A4</button>
    </div>
    <button type="button" class="btn btn-print" onclick="window.print()">{{ __('Print') }}</button>
    <button type="button" class="btn btn-close" onclick="window.close()">{{ __('Close') }}</button>
    <div class="closing-note" id="closingNote">
        {{ __('Closing this window in') }} <span id="closingSecs">4</span>s &middot;
        <a id="keepOpen">{{ __('Keep open to change the paper size') }}</a>
    </div>
</div>

<div class="sheet-wrap">
<div class="receipt">

    <div class="head">
        @if($showLogo)
            <img class="logo" src="{{ asset('public/uploads/site_settings/' . session('company.invoice_logo')) }}" alt="">
        @endif
        <p class="biz">{{ $businessName }}</p>
        @if($addressLine !== '')<p class="addr">{{ $addressLine }}</p>@endif
        @if($outletPhone)<p class="addr">{{ __('Tel') }}: {{ $outletPhone }}</p>@endif
        <p class="title">{{ __('INVOICE') }}</p>
    </div>

    <div class="info-grid">
        <div class="box">
            <table class="kv">
                <tr><td class="k">{{ __('Invoice Ref') }}:</td><td class="v">{{ __('Invoice No.') }} #{{ $sale->sale_no }}</td></tr>
                <tr><td class="k">{{ __('Date') }}</td><td class="v">{{ \Carbon\Carbon::parse($invoiceDate)->format('d/m/Y H:i') }}</td></tr>
                @if($cashier !== '')
                <tr><td class="k">{{ __('Cashier') }}:</td><td class="v" style="text-transform:uppercase">{{ $cashier }}</td></tr>
                @endif
            </table>
        </div>

        <div class="box">
            <div class="box-title ruled">{{ __('Customer') }}</div>
            <div class="cust-name">{{ $customerName }}</div>
            @if(!empty($customer?->address))<div>{{ $customer->address }}</div>@endif
            <div>{{ __('Mobile') }}: {{ $customer->phone ?? '' }}</div>
        </div>
    </div>

    <table class="items">
        <thead>
            <tr>
                <th>{{ __('Item') }}</th>
                <th style="width:14%">{{ __('Qty') }}</th>
                <th style="width:22%">{{ __('Price') }}</th>
                <th style="width:24%">{{ __('Total') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                @php
                    $detail = $row['detail'];
                    $item = $detail->item;
                    $unit = $item?->saleUnit?->unit_name ?: 'Pc(s)';
                @endphp
                <tr>
                    <td>
                        <div class="item-name">
                            @if($item)
                                {{ \Modules\Sale\Support\InvoiceItemDisplay::lineItemNameWithAlternative($item, $invConfig) }}
                            @else
                                {{ $detail->custom_item_name ?? '' }}
                            @endif
                        </div>
                        @if(!empty($item?->code))<span class="sku">SKU: {{ $item->code }}</span>@endif
                        @if(!empty($row['serials']))<div class="muted">{{ implode(', ', $row['serials']) }}</div>@endif
                        @if(!empty($detail->menu_note))<div class="muted">{{ $detail->menu_note }}</div>@endif
                    </td>
                    <td>{{ formatQty($row['qty']) }}<div class="muted">{{ $unit }}</div></td>
                    <td>{{ number_format((float) $detail->menu_unit_price, 2) }}</td>
                    <td>{{ number_format($row['total'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" style="text-align:center">{{ __('No items') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="bottom-grid">
        <div class="box summary-col">
            <div class="box-title">{{ __('Invoice Summary') }}</div>
            <table class="sum">
                <tr><td>{{ __('Subtotal') }}:</td><td>{{ formatAmount($sale->sub_total) }}</td></tr>
                @if((float) $sale->total_discount_amount > 0)
                <tr><td>{{ __('Discount') }}:</td><td>-{{ formatAmount($sale->total_discount_amount) }}</td></tr>
                @endif
                @foreach($summaryTaxes as $taxName => $tax)
                    @if($tax['amount'] > 0)
                    <tr><td>{{ $taxName }}{{ $tax['rate'] > 0 ? ' (' . $tax['rate'] . '%)' : '' }}:</td><td>{{ formatAmount($tax['amount']) }}</td></tr>
                    @endif
                @endforeach
                @if((float) $sale->delivery_charge > 0)
                <tr><td>{{ __('Delivery Charge') }}:</td><td>{{ formatAmount($sale->delivery_charge) }}</td></tr>
                @endif
                <tr><td>{{ __('Round Off') }}:</td><td>{{ formatAmount($sale->rounding ?? 0) }}</td></tr>
                <tr class="total"><td>{{ __('Total') }}:</td><td>{{ formatAmount($total) }}</td></tr>
                @if((float) $sale->previous_due > 0)
                <tr><td>{{ __('Previous Due') }}:</td><td>{{ formatAmount($sale->previous_due) }}</td></tr>
                @endif
                <tr class="paid"><td>{{ __('Total Paid') }}</td><td>{{ formatAmount($paid) }}</td></tr>
                @if((float) $sale->change_amount > 0)
                <tr><td>{{ __('Given') }}:</td><td>{{ formatAmount($sale->given_amount) }}</td></tr>
                <tr><td>{{ __('Change') }}:</td><td>{{ formatAmount($sale->change_amount) }}</td></tr>
                @endif
                @if($due > 0)
                <tr class="paid"><td>{{ __('Balance Due') }}</td><td>{{ formatAmount($due) }}</td></tr>
                @endif
            </table>
        </div>

        <div class="box status">
            <span>{{ __('Settlement Status') }}:</span><span>{{ $settlement }}</span>
        </div>

        @if($sale->salePayments && $sale->salePayments->count() > 0)
        <div class="box">
            <div class="box-title">{{ __('Payment Records') }}</div>
            <table class="pay">
                <thead><tr><th>{{ __('Method') }}</th><th>{{ __('Date') }}</th><th>{{ __('Amount') }}</th></tr></thead>
                <tbody>
                    @foreach($sale->salePayments as $payment)
                    <tr>
                        <td>{{ $payment->paymentMethod->name ?? ($payment->payment_name ?: __('Cash')) }}</td>
                        <td>{{ \Carbon\Carbon::parse($payment->date ?: $payment->created_at)->format('d/m/Y') }}</td>
                        <td>@include('sale::sale.partials.invoice-sale-payment-amount', ['payment' => $payment])</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    <div class="foot">
        @if(session('company.invoice_footer'))<div class="custom">{!! session('company.invoice_footer') !!}</div>@endif
        @if(session('company.term_conditions'))<div class="custom">{!! session('company.term_conditions') !!}</div>@endif
        {{ __('Thank you for your business!') }} &bull; {{ __('Generated by') }} Seglo POS &bull; {{ __('Printed') }}: {{ now()->format('d/m/Y H:i') }}
    </div>
</div>
</div>

<script>
(function () {
    var STORAGE_KEY = 'seglo_receipt_paper';
    var PAGE_CSS = {
        '80mm': '@page { size: 80mm auto; margin: 0; }',
        'a4': '@page { size: A4; margin: 8mm; }'
    };
    var requested = @json($requestedSize);
    var autoPrint = @json(request('print', '1') !== '0');
    var closeTimer = null;

    function getSaved() {
        try { return localStorage.getItem(STORAGE_KEY); } catch (e) { return null; }
    }
    function setSize(size, remember) {
        size = PAGE_CSS[size] ? size : '80mm';
        document.body.classList.toggle('paper-80', size === '80mm');
        document.body.classList.toggle('paper-a4', size === 'a4');
        document.getElementById('page-size').textContent = PAGE_CSS[size];
        document.querySelectorAll('.seg button').forEach(function (b) {
            b.classList.toggle('active', b.getAttribute('data-size') === size);
        });
        if (remember) { try { localStorage.setItem(STORAGE_KEY, size); } catch (e) {} }
    }
    function cancelAutoClose() {
        if (closeTimer) { clearInterval(closeTimer); closeTimer = null; }
        document.getElementById('closingNote').classList.remove('show');
    }

    setSize(requested || getSaved() || '80mm', false);

    document.querySelectorAll('.seg button').forEach(function (b) {
        b.addEventListener('click', function () {
            cancelAutoClose();
            setSize(b.getAttribute('data-size'), true);
        });
    });
    document.getElementById('keepOpen').addEventListener('click', cancelAutoClose);

    // After the print dialog closes, close the popup after a short countdown,
    // so the cashier can still keep it open to switch paper size and reprint.
    window.addEventListener('afterprint', function () {
        if (!window.opener) return; // only auto-close popups opened from the POS
        cancelAutoClose();
        var secs = 4;
        document.getElementById('closingSecs').textContent = secs;
        document.getElementById('closingNote').classList.add('show');
        closeTimer = setInterval(function () {
            secs -= 1;
            document.getElementById('closingSecs').textContent = secs;
            if (secs <= 0) { cancelAutoClose(); window.close(); }
        }, 1000);
    });

    if (autoPrint) {
        window.addEventListener('load', function () {
            setTimeout(function () { try { window.print(); } catch (e) {} }, 150);
        });
    }
})();
</script>
</body>
</html>
