<!doctype html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('order.invoice.title') }} — {{ $invoice->invoice_number }}</title>
    <style>
        :root { color-scheme: light; }
        body {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            color: #111;
            background: #f5f5f3;
            margin: 0;
            padding: 1.5rem 1rem;
            line-height: 1.5;
        }
        .invoice-sheet {
            max-width: 820px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #d9d6cf;
            padding: 2rem;
            border-radius: 6px;
        }
        .invoice-actions {
            max-width: 820px;
            margin: 0 auto 1rem;
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
            flex-wrap: wrap;
        }
        .invoice-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.55rem 1.1rem;
            border: 1px solid #111;
            background: #111;
            color: #fff;
            font-size: 0.95rem;
            cursor: pointer;
            text-decoration: none;
            border-radius: 4px;
        }
        .invoice-btn--secondary {
            background: #fff;
            color: #111;
        }
        .invoice-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 1rem;
            border-bottom: 2px solid #111;
            padding-bottom: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        .invoice-brand h1 { margin: 0 0 0.25rem; font-size: 1.5rem; letter-spacing: 0.04em; }
        .invoice-meta { text-align: start; font-size: 0.92rem; }
        .invoice-meta p { margin: 0.2rem 0; }
        .invoice-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
            padding: 0.9rem 1rem;
            background: #faf9f6;
            border: 1px solid #e6e3dc;
            border-radius: 4px;
        }
        .invoice-grid h2 { margin: 0 0 0.4rem; font-size: 0.95rem; color: #444; }
        .invoice-grid p { margin: 0.2rem 0; font-size: 0.92rem; }
        .invoice-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 1.5rem;
            font-size: 0.92rem;
        }
        .invoice-table th,
        .invoice-table td {
            border-bottom: 1px solid #e2dfd7;
            padding: 0.65rem 0.5rem;
            text-align: start;
            vertical-align: top;
        }
        .invoice-table th {
            background: #f4f2ec;
            font-weight: 600;
            border-top: 1px solid #d9d6cf;
            border-bottom: 1px solid #111;
        }
        .invoice-gift-tag {
            display: inline-block;
            font-size: 0.78rem;
            padding: 0.1rem 0.45rem;
            border: 1px solid #111;
            border-radius: 3px;
            margin-inline-start: 0.35rem;
        }
        .invoice-summary {
            max-width: 340px;
            margin-inline-start: auto;
            border-top: 1px solid #d9d6cf;
            padding-top: 0.75rem;
        }
        .invoice-summary-row {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.28rem 0;
            font-size: 0.95rem;
        }
        .invoice-summary-row--total {
            border-top: 2px solid #111;
            margin-top: 0.4rem;
            padding-top: 0.55rem;
            font-weight: 700;
            font-size: 1.08rem;
        }
        .invoice-notice {
            margin-top: 1.25rem;
            padding: 0.75rem 1rem;
            border: 1px solid #b98900;
            background: #fffbeb;
            border-radius: 4px;
            font-size: 0.9rem;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .invoice-actions { display: none !important; }
            .invoice-sheet { border: none; padding: 0; max-width: 100%; border-radius: 0; }
        }
    </style>
</head>
<body>
    <div class="invoice-actions">
        <button type="button" class="invoice-btn" onclick="window.print()">{{ __('order.invoice.print_button') }}</button>
    </div>

    <main class="invoice-sheet">
        <header class="invoice-header">
            <div class="invoice-brand">
                <h1><bdi dir="ltr">{{ $snapshot['store_name'] ?? 'Black & White' }}</bdi></h1>
                <p>{{ __('order.invoice.title') }}</p>
            </div>
            <div class="invoice-meta">
                <p><strong>{{ __('order.invoice.number') }}:</strong> <bdi dir="ltr">{{ $invoice->invoice_number }}</bdi></p>
                <p><strong>{{ __('order.order_number') }}:</strong> <bdi dir="ltr">{{ $snapshot['public_reference'] ?? $order->public_reference }}</bdi></p>
                <p><strong>{{ __('order.invoice.issued_at') }}:</strong> <bdi dir="ltr">{{ $invoice->issued_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</bdi></p>
            </div>
        </header>

        <section class="invoice-grid">
            <div>
                <h2>{{ __('order.invoice.customer_section') }}</h2>
                <p><bdi dir="auto">{{ $snapshot['customer_name'] ?? $order->customer_name }}</bdi></p>
                <p><bdi dir="ltr">{{ $snapshot['phone'] ?? ($order->phone_e164 ?: $order->phone_normalized) }}</bdi></p>
            </div>
            <div>
                <h2>{{ __('order.invoice.delivery_section') }}</h2>
                @php($regionLabel = $snapshot['delivery_region'][$locale] ?? $snapshot['delivery_region']['ar'] ?? $order->delivery_region_id)
                <p><bdi dir="auto">{{ $regionLabel }}</bdi></p>
                <p><bdi dir="auto">
                    {{ implode(' - ', array_filter([
                        $snapshot['address']['governorate'] ?? null,
                        $snapshot['address']['street'] ?? null,
                        $snapshot['address']['building_identifier'] ?? null,
                        $snapshot['address']['additional_address'] ?? null,
                    ])) }}
                </bdi></p>
            </div>
            <div>
                <h2>{{ __('order.invoice.payment_section') }}</h2>
                @if (!empty($snapshot['payment_method']))
                    <p>{{ __('phone.payment_method') }}: {{ __('phone.payment_methods.'.$snapshot['payment_method']) }}</p>
                @endif
                <p>{{ __('ui.common.payment_status') }}: <strong>{{ __('tracking.payments.'.$order->payment_status) }}</strong></p>
            </div>
        </section>

        <table class="invoice-table">
            <thead>
                <tr>
                    <th>{{ __('order.product') }}</th>
                    <th>{{ __('order.variant') }}</th>
                    <th>{{ __('order.quantity') }}</th>
                    <th>{{ __('ui.common.unit_price') }}</th>
                    <th>{{ __('order.total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach (($snapshot['items'] ?? []) as $item)
                    <tr>
                        <td>
                            <bdi dir="auto">{{ $item['product_name'] }}</bdi>
                            @if (!empty($item['is_gift']))
                                <span class="invoice-gift-tag">{{ __('promotional_offers.cart.gift_badge') }}</span>
                            @endif
                        </td>
                        <td><bdi dir="auto">{{ $item['variant_name'] }}</bdi></td>
                        <td><bdi dir="ltr">{{ $item['quantity'] }}</bdi></td>
                        <td>
                            @if (!empty($item['is_gift']))
                                <bdi dir="ltr">0.00 ₪</bdi>
                            @else
                                <bdi dir="ltr">{{ \App\Support\Money::fromAgorot((int) $item['final_unit_price_agorot']) }} ₪</bdi>
                            @endif
                        </td>
                        <td>
                            @if (!empty($item['is_gift']))
                                <bdi dir="ltr">0.00 ₪</bdi>
                            @else
                                <bdi dir="ltr">{{ \App\Support\Money::fromAgorot((int) $item['final_line_total_agorot']) }} ₪</bdi>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if (!empty($snapshot['promotional_offers']))
            <section class="invoice-grid">
                <div>
                    <h2>{{ __('order.invoice.offers_section') }}</h2>
                    @foreach ($snapshot['promotional_offers'] as $offer)
                        <p>
                            <bdi dir="auto">{{ $offer['name_'.$locale] ?? $offer['name_ar'] ?? $offer['name_en'] ?? '' }}</bdi>
                            — <bdi dir="ltr">-{{ \App\Support\Money::fromAgorot((int) ($offer['discount_agorot'] ?? 0)) }} ₪</bdi>
                        </p>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="invoice-summary">
            <div class="invoice-summary-row">
                <span>{{ __('phone.subtotal') }}</span>
                <span><bdi dir="ltr">{{ \App\Support\Money::fromAgorot((int) ($snapshot['original_merchandise_agorot'] ?? 0)) }} ₪</bdi></span>
            </div>
            @php($totalDiscount = (int) ($snapshot['offer_discount_agorot'] ?? 0) + (int) ($snapshot['promotional_offer_discount_agorot'] ?? 0) + (int) ($snapshot['merchandise_coupon_discount_agorot'] ?? 0) + (int) ($snapshot['delivery_coupon_discount_agorot'] ?? 0))
            @if ($totalDiscount > 0)
                <div class="invoice-summary-row">
                    <span>{{ __('phone.discount') }}</span>
                    <span><bdi dir="ltr">-{{ \App\Support\Money::fromAgorot($totalDiscount) }} ₪</bdi></span>
                </div>
            @endif
            <div class="invoice-summary-row">
                <span>{{ __('phone.delivery') }}</span>
                <span><bdi dir="ltr">{{ \App\Support\Money::fromAgorot((int) ($snapshot['delivery_fee_agorot'] ?? 0)) }} ₪</bdi></span>
            </div>
            <div class="invoice-summary-row invoice-summary-row--total">
                <span>{{ __('order.total') }}</span>
                <span><bdi dir="ltr">{{ \App\Support\Money::fromAgorot((int) ($snapshot['final_total_agorot'] ?? 0)) }} ₪</bdi></span>
            </div>
        </section>

        @if ((int) ($snapshot['final_total_agorot'] ?? 0) !== (int) $order->final_total_agorot)
            <div class="invoice-notice" role="status">
                {{ __('order.invoice.order_modified_notice', ['current_total' => \App\Support\Money::fromAgorot((int) $order->final_total_agorot)]) }}
            </div>
        @endif
    </main>
</body>
</html>
