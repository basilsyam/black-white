<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderStatusService
{
    public function createCustom(array $data): OrderStatus
    {
        $code = Str::slug((string) ($data['code'] ?? $data['name_en']), '_');
        if ($code === '' || OrderStatus::withTrashed()->where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'code' => __('order.workflow.status_code_taken'),
            ]);
        }

        $semantics = $data['fulfillment_semantics'] ?? 'follow_up';
        if (! in_array($semantics, ['follow_up', 'confirmed'], true)) {
            throw ValidationException::withMessages([
                'fulfillment_semantics' => __('order.workflow.invalid_custom_semantics'),
            ]);
        }

        return OrderStatus::create([
            'code' => $code,
            'is_core' => false,
            'fulfillment_semantics' => $semantics,
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'name_he' => $data['name_he'],
            'sort_order' => (int) ($data['sort_order'] ?? 100),
            'is_visible' => (bool) ($data['is_visible'] ?? true),
        ]);
    }

    public function updateStatus(OrderStatus $status, array $data): OrderStatus
    {
        $payload = [
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'name_he' => $data['name_he'],
            'sort_order' => (int) ($data['sort_order'] ?? $status->sort_order),
        ];

        if (! $status->is_core) {
            $payload['is_visible'] = (bool) ($data['is_visible'] ?? $status->is_visible);
        }

        $status->update($payload);

        return $status->refresh();
    }

    public function archiveCustom(OrderStatus $status): void
    {
        if ($status->is_core) {
            throw ValidationException::withMessages([
                'status' => __('order.workflow.core_status_protected'),
            ]);
        }

        $status->delete();
    }

    public function restoreCustom(int $statusId): OrderStatus
    {
        $status = OrderStatus::withTrashed()->findOrFail($statusId);
        $status->restore();

        return $status;
    }

    public function deleteCustom(OrderStatus $status): void
    {
        if ($status->is_core) {
            throw ValidationException::withMessages([
                'status' => __('cu04.core_protected'),
            ]);
        }

        $inUse = Order::where('status', $status->code)->exists()
            || DB::table('order_histories')->where('status', $status->code)->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'status' => __('catalog.brand_in_use'),
            ]);
        }

        $status->forceDelete();
    }

    public function labelForCode(string $code, ?string $locale = null): string
    {
        $status = OrderStatus::withTrashed()->where('code', $code)->first();

        return $status?->localized('name', $locale) ?? $code;
    }
}
