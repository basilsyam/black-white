<?php

namespace App\Support;

use Carbon\CarbonInterface;

final class ReturnPolicyGuidance
{
    public static function late(?CarbonInterface $deliveredAt, CarbonInterface $reportedAt, string $type, ?string $reasonCategory = null): ?bool
    {
        if ($deliveredAt === null || $reasonCategory === 'store_error') {
            return null;
        }

        $hours = ($type === 'defect' || $type === 'error' || $reasonCategory === 'defect') ? 6 : 24;

        return $reportedAt->greaterThan($deliveredAt->copy()->addHours($hours));
    }
}
