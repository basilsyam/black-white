<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\TestCase;

class InternationalPhoneTest extends TestCase
{
    public function test_local_and_pasted_numbers_normalize_without_duplicate_codes(): void
    {
        self::assertSame('+970599123456', PhoneNumber::normalizeWithCallingCode('+970', '0599 123 456', 'PS'));
        self::assertSame('+970599123456', PhoneNumber::normalizeWithCallingCode('+970', '+970599123456', 'PS'));
        self::assertSame('+970599123456', PhoneNumber::normalizeWithCallingCode('+970', '00970599123456', 'PS'));
        self::assertSame('+970599123456', PhoneNumber::normalizeWithCallingCode('+970', '970599123456', 'PS'));
        self::assertSame('+970599123456', PhoneNumber::normalizeWithCallingCode('+970', '+970970599123456', 'PS'));
        self::assertSame('+442071234567', PhoneNumber::normalizeWithCallingCode('+44', '020 7123 4567', 'GB'));
        self::assertSame('+442071234567', PhoneNumber::normalizeWithCallingCode('+970', '+442071234567', 'PS'));
        self::assertNull(PhoneNumber::normalizeWithCallingCode('+44', '123', 'GB'));
        self::assertNull(PhoneNumber::normalizeWithCallingCode('+970', '0599123456', 'GB'));
        self::assertGreaterThan(200, count(PhoneNumber::regions()));
        self::assertSame(['PS', 'IL'], array_slice(array_keys(PhoneNumber::regions()), 0, 2));
    }
}
