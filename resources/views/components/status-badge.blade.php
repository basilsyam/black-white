@props(['status', 'label' => null])
@php
    $key = strtolower(trim((string) $status));
    $tone = match ($key) {
        'delivered', 'paid', 'active', 'published', 'valid', 'approved', 'confirmed', 'completed' => 'visible',
        'canceled', 'cancelled', 'no_agreement', 'unpaid', 'failed', 'invalid', 'expired', 'stopped', 'out', 'out_of_stock' => 'hidden',
        'new', 'pending', 'scheduled', 'preparing', 'out_for_delivery', 'contacted', 'awaiting_response', 'partial', 'low', 'draft' => 'scheduled',
        default => 'neutral',
    };

    $resolved = $label;
    if ($resolved === null) {
        foreach ([
            "order.statuses.{$key}",
            "order.payment_statuses.{$key}",
            "catalog.statuses.{$key}",
            "f07.{$key}",
            "cu03.import.statuses.{$key}",
        ] as $cand) {
            $t = __($cand);
            if ($t !== $cand) {
                $resolved = $t;
                break;
            }
        }
    }
    $resolved ??= (string) $status;
@endphp
<span {{ $attributes->merge(['class' => "cu04-badge cu04-badge--{$tone}"]) }}>{{ $resolved }}</span>
