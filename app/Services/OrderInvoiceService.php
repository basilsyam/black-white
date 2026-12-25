<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderInvoice;
use App\Support\RequestSchema;
use Illuminate\Database\QueryException;

class OrderInvoiceService
{
    public function issueForOrder(Order $order): ?OrderInvoice
    {
        if (! RequestSchema::hasTable('order_invoices')) {
            return null;
        }

        $existing = OrderInvoice::where('order_id', $order->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $order->loadMissing(['items', 'deliveryRegion']);
        $issuedAt = $order->submitted_at ?? $order->created_at ?? now();
        $invoiceNumber = 'INV-'.$issuedAt->timezone('Asia/Hebron')->format('Ymd').'-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);

        $snapshot = [
            'store_name' => 'Black & White',
            'invoice_number' => $invoiceNumber,
            'order_number' => $order->order_number,
            'public_reference' => $order->public_reference,
            'order_version' => (int) ($order->version ?? 1),
            'issued_at' => $issuedAt->toIso8601String(),
            'customer_audience' => $order->customer_audience,
            'customer_name' => $order->customer_name,
            'phone' => $order->phone_e164 ?: $order->phone_normalized,
            'delivery_region' => [
                'ar' => $order->deliveryRegion?->name_ar ?? ($order->delivery_region_snapshot['name_ar'] ?? $order->delivery_region_id),
                'en' => $order->deliveryRegion?->name_en ?? ($order->delivery_region_snapshot['name_en'] ?? $order->delivery_region_id),
                'he' => $order->deliveryRegion?->name_he ?? ($order->delivery_region_snapshot['name_he'] ?? $order->delivery_region_id),
            ],
            'address' => [
                'governorate' => $order->governorate,
                'street' => $order->street,
                'building_identifier' => $order->building_identifier,
                'additional_address' => $order->additional_address,
            ],
            'items' => $order->items->map(fn ($item) => [
                'product_name' => $item->product_name,
                'variant_name' => $item->variant_name,
                'sku' => $item->sku,
                'quantity' => (int) $item->quantity,
                'line_type' => $item->line_type ?? 'standard',
                'is_gift' => $item->isGift(),
                'original_unit_price_agorot' => (int) $item->original_unit_price_agorot,
                'final_unit_price_agorot' => (int) $item->final_unit_price_agorot,
                'line_subtotal_agorot' => (int) $item->line_subtotal_agorot,
                'coupon_discount_agorot' => (int) $item->coupon_discount_agorot,
                'promotional_offer_discount_agorot' => (int) $item->promotional_offer_discount_agorot,
                'final_line_total_agorot' => (int) $item->final_line_total_agorot,
            ])->values()->all(),
            'promotional_offers' => $order->promotional_offers_snapshot ?? [],
            'original_merchandise_agorot' => (int) $order->original_merchandise_agorot,
            'offer_discount_agorot' => (int) $order->offer_discount_agorot,
            'promotional_offer_discount_agorot' => (int) $order->promotional_offer_discount_agorot,
            'merchandise_coupon_discount_agorot' => (int) $order->merchandise_coupon_discount_agorot,
            'delivery_fee_agorot' => (int) $order->delivery_fee_agorot,
            'delivery_coupon_discount_agorot' => (int) $order->delivery_coupon_discount_agorot,
            'final_total_agorot' => (int) $order->final_total_agorot,
            'payment_method' => $order->payment_method,
            'currency' => $order->currency ?? 'ILS',
        ];

        try {
            return OrderInvoice::create([
                'order_id' => $order->id,
                'invoice_number' => $invoiceNumber,
                'language' => in_array($order->language, ['ar', 'en', 'he'], true) ? $order->language : 'ar',
                'currency' => $order->currency ?? 'ILS',
                'snapshot' => $snapshot,
                'issued_at' => $issuedAt,
            ]);
        } catch (QueryException) {
            return OrderInvoice::where('order_id', $order->id)->first();
        }
    }
}
