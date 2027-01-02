<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function adjust(
        User $actor,
        ProductVariant $variant,
        string $type,
        int $quantity,
        string $reason,
        ?string $idempotencyKey = null
    ): InventoryMovement {
        if (! in_array($type, ['addition', 'reduction', 'correction'], true)) {
            throw ValidationException::withMessages([
                'movement_type' => __('catalog.validation.invalid_movement_type'),
            ]);
        }

        return $this->applyMovement($actor, $variant, $type, $quantity, $reason, $idempotencyKey);
    }

    public const ORDER_DEDUCTION_TYPES = [
        'order_deduction',
        'order_increase_deduction',
        'order_replacement_deduction',
        'order_reconfirmation_deduction',
    ];

    public const ORDER_RESTORATION_TYPES = [
        'order_restoration',
        'order_decrease_restoration',
        'order_replacement_restoration',
        'order_cancellation_restoration',
        'order_reversal_restoration',
    ];

    public function deductForOrder(
        User $actor,
        ProductVariant $variant,
        int $quantity,
        string $reason,
        ?string $idempotencyKey = null,
        ?int $orderId = null,
        ?int $orderItemId = null,
        string $movementType = 'order_deduction'
    ): InventoryMovement {
        if (! in_array($movementType, self::ORDER_DEDUCTION_TYPES, true)) {
            throw ValidationException::withMessages([
                'movement_type' => __('catalog.validation.invalid_movement_type'),
            ]);
        }

        return $this->applyMovement($actor, $variant, $movementType, $quantity, $reason, $idempotencyKey, $orderId, $orderItemId);
    }

    public function restoreForOrder(
        User $actor,
        ProductVariant $variant,
        int $quantity,
        string $reason,
        ?string $idempotencyKey = null,
        ?int $orderId = null,
        ?int $orderItemId = null,
        string $movementType = 'order_restoration'
    ): InventoryMovement {
        if (! in_array($movementType, self::ORDER_RESTORATION_TYPES, true)) {
            throw ValidationException::withMessages([
                'movement_type' => __('catalog.validation.invalid_movement_type'),
            ]);
        }

        return $this->applyMovement($actor, $variant, $movementType, $quantity, $reason, $idempotencyKey, $orderId, $orderItemId);
    }

    private function applyMovement(
        User $actor,
        ProductVariant $variant,
        string $type,
        int $quantity,
        string $reason,
        ?string $idempotencyKey,
        ?int $orderId = null,
        ?int $orderItemId = null
    ): InventoryMovement {
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = InventoryMovement::where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $this->verifyReplay($existing, $actor, $variant, $type, $quantity, $reason);
            }
        }

        try {
            return DB::transaction(function () use ($actor, $variant, $type, $quantity, $reason, $idempotencyKey, $orderId, $orderItemId) {
                if ($idempotencyKey !== null && $idempotencyKey !== '') {
                    $existing = InventoryMovement::where('idempotency_key', $idempotencyKey)->first();
                    if ($existing !== null) {
                        return $this->verifyReplay($existing, $actor, $variant, $type, $quantity, $reason);
                    }
                }

                /** @var ProductVariant $locked */
                $locked = ProductVariant::withTrashed()
                    ->whereKey($variant->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $previous = $locked->stock_quantity;
                $reserved = $this->reservedQuantityForVariant($locked->id);

                [$delta, $resulting] = match (true) {
                    $type === 'addition' || in_array($type, self::ORDER_RESTORATION_TYPES, true) => $this->computeAddition($previous, $quantity),
                    $type === 'reduction' || in_array($type, self::ORDER_DEDUCTION_TYPES, true) => $this->computeReduction($previous, $quantity, $type === 'reduction' ? $reserved : 0),
                    $type === 'correction' => $this->computeCorrection($previous, $quantity, $reserved),
                };

                $locked->update([
                    'stock_quantity' => $resulting,
                    'version' => $locked->version + 1,
                ]);

                if (($type === 'addition' || in_array($type, self::ORDER_RESTORATION_TYPES, true)) && $resulting > 0) {
                    $product = $locked->product()->lockForUpdate()->first();
                    if ($product !== null && $product->is_coming_soon) {
                        $product->update(['is_coming_soon' => false]);
                    }
                }

                return InventoryMovement::create([
                    'product_id' => $locked->product_id,
                    'variant_id' => $locked->id,
                    'order_id' => $orderId,
                    'order_item_id' => $orderItemId,
                    'previous_quantity' => $previous,
                    'quantity_change' => $delta,
                    'resulting_quantity' => $resulting,
                    'movement_type' => $type,
                    'reason' => trim($reason),
                    'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                    'user_id' => $actor->id,
                    'created_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $existing = InventoryMovement::where('idempotency_key', $idempotencyKey)->first();
                if ($existing !== null) {
                    return $this->verifyReplay($existing, $actor, $variant, $type, $quantity, $reason);
                }
            }

            throw $exception;
        }
    }

    private function verifyReplay(
        InventoryMovement $movement,
        User $actor,
        ProductVariant $variant,
        string $type,
        int $quantity,
        string $reason
    ): InventoryMovement {
        $appliedQuantity = $type === 'correction'
            ? $movement->resulting_quantity
            : abs($movement->quantity_change);

        abort_unless(
            (int) $movement->variant_id === (int) $variant->id
            && (int) $movement->user_id === (int) $actor->id
            && $movement->movement_type === $type
            && (int) $appliedQuantity === $quantity
            && $movement->reason === trim($reason),
            409,
            __('accounts.conflict')
        );

        return $movement;
    }

    /**
     * @return array{int, int}
     */
    private function computeAddition(int $previous, int $quantity): array
    {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => __('catalog.validation.positive_quantity'),
            ]);
        }

        return [$quantity, $previous + $quantity];
    }

    public function reservedQuantityForVariant(int $variantId): int
    {
        return $this->reservedQuantitiesForVariants([$variantId])[$variantId] ?? 0;
    }

    /**
     * @param  array<int, int>  $variantIds
     * @return array<int, int>
     */
    public function reservedQuantitiesForVariants(array $variantIds): array
    {
        // Pending orders do not reserve stock. Confirmed quantities are already
        // deducted atomically from stock, so subtracting them again is incorrect.
        return [];
    }

    /**
     * @return array{int, int}
     */
    private function computeReduction(int $previous, int $quantity, int $reserved = 0): array
    {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => __('catalog.validation.positive_quantity'),
            ]);
        }

        $resulting = $previous - $quantity;
        if ($resulting < 0) {
            throw ValidationException::withMessages([
                'quantity' => __('catalog.validation.negative_inventory'),
            ]);
        }
        if ($reserved > 0 && $resulting < $reserved) {
            throw ValidationException::withMessages([
                'quantity' => __('catalog.validation.below_reserved', ['reserved' => $reserved]),
            ]);
        }

        return [-$quantity, $resulting];
    }

    /**
     * @return array{int, int}
     */
    private function computeCorrection(int $previous, int $targetQuantity, int $reserved = 0): array
    {
        if ($targetQuantity < 0) {
            throw ValidationException::withMessages([
                'quantity' => __('catalog.validation.negative_inventory'),
            ]);
        }
        if ($reserved > 0 && $targetQuantity < $reserved) {
            throw ValidationException::withMessages([
                'quantity' => __('catalog.validation.below_reserved', ['reserved' => $reserved]),
            ]);
        }

        $delta = $targetQuantity - $previous;
        if ($delta === 0) {
            throw ValidationException::withMessages([
                'quantity' => __('catalog.validation.no_stock_change'),
            ]);
        }

        return [$delta, $targetQuantity];
    }
}
