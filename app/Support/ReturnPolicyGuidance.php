<?php

namespace App\Support;

use Carbon\CarbonInterface;

final class ReturnPolicyGuidance
{
    public static function late(?CarbonInterface $deliveredAt, CarbonInterface $reportedAt, string $type): ?bool
    {
        if ($deliveredAt === null) {
            return null;
        }

        return $reportedAt->greaterThan($deliveredAt->copy()->addHours(in_array($type, ['defect', 'error'], true) ? 6 : 24));
    }
}
