<?php

namespace App\Support;

/**
 * Original CU03 31 columns plus the optional homepage section and product type columns.
 */
final class Cu03ExcelContract
{
    public const TEMPLATE_VERSION = 'cu03-v1';

    public const SHEET_PRODUCTS = 'المنتجات';

    public const SHEET_EXAMPLES = 'أمثلة';

    public const SHEET_INSTRUCTIONS = 'التعليمات';

    public const SHEET_REFERENCES = 'المراجع';

    /**
     * Original ordered keys followed by extension columns; row validation still applies.
     *
     * @var list<string>
     */
    public const COLUMN_KEYS = [
        'group_code',             // 01
        'sku',                    // 02
        'barcode',                // 03
        'name_ar',                // 04
        'name_en',                // 05
        'name_he',                // 06
        'brand',                  // 07
        'main_category',          // 08
        'size',                   // 09
        'retail_price',           // 10
        'wholesale_price',        // 11
        'added_quantity',         // 12
        'retail_discount',        // 13
        'wholesale_discount',     // 14
        'classification_1',       // 15
        'classification_2',       // 16
        'classification_3',       // 17
        'classification_4',       // 18
        'top_notes_ar',           // 19
        'top_notes_en',           // 20
        'top_notes_he',           // 21
        'heart_notes_ar',         // 22
        'heart_notes_en',         // 23
        'heart_notes_he',         // 24
        'base_notes_ar',          // 25
        'base_notes_en',          // 26
        'base_notes_he',          // 27
        'description_ar',         // 28
        'description_en',         // 29
        'description_he',         // 30
        'related_product_skus',   // 31
        'home_sections',          // 32, optional in older workbooks
        'product_type',           // 33, required for new products; omitted updates retain their type
    ];

    /**
     * Exact canonical header labels (dashboard-language independent order).
     *
     * @var array<string, string>
     */
    public const HEADERS = [
        'group_code' => 'رمز المجموعة',
        'sku' => 'رقم المنتج SKU',
        'barcode' => 'الباركود',
        'name_ar' => 'الاسم العربي',
        'name_en' => 'English name',
        'name_he' => 'שם המוצר בעברית',
        'brand' => 'العلامة التجارية',
        'main_category' => 'القسم الرئيسي',
        'size' => 'الحجم',
        'retail_price' => 'سعر التجزئة (₪)',
        'wholesale_price' => 'سعر الجملة (₪)',
        'added_quantity' => 'الكمية المضافة',
        'retail_discount' => 'خصم التجزئة (%)',
        'wholesale_discount' => 'خصم الجملة (%)',
        'classification_1' => 'فئة 1',
        'classification_2' => 'فئة 2',
        'classification_3' => 'فئة 3',
        'classification_4' => 'فئة 4',
        'top_notes_ar' => 'الافتتاحية (AR)',
        'top_notes_en' => 'Top Notes (EN)',
        'top_notes_he' => 'תווי פתיחה (HE)',
        'heart_notes_ar' => 'القلب (AR)',
        'heart_notes_en' => 'Heart Notes (EN)',
        'heart_notes_he' => 'תווי לב (HE)',
        'base_notes_ar' => 'القاعدة (AR)',
        'base_notes_en' => 'Base Notes (EN)',
        'base_notes_he' => 'תווי בסיס (HE)',
        'description_ar' => 'وصف المنتج (AR)',
        'description_en' => 'Product description (EN)',
        'description_he' => 'תיאור המוצר (HE)',
        'related_product_skus' => 'المنتجات المرتبطة (SKU)',
        'home_sections' => 'أقسام العرض',
        'product_type' => 'نوع المنتج',
    ];

    public static function resolveProductType(mixed $value): ?string
    {
        $norm = mb_strtolower(trim(preg_replace('/[\s\p{Z}_-]+/u', ' ', (string) ($value ?? '')) ?? ''));
        if ($norm === '') {
            return null;
        }

        return match ($norm) {
            'perfume', 'perfumes', 'عطر', 'عطور', 'العطور', 'בושם', 'בשמים' => 'perfume',
            'bakhoor', 'بخور', 'البخور', 'بَخور', 'بُخور', 'קטורת', 'בכּוּר', 'בכור' => 'bakhoor',
            'gift box', 'gift boxes', 'box', 'boxes', 'بوكس', 'بوكسات', 'البوكسات', 'صندوق هدايا', 'مארז', 'מארזים' => 'gift_box',
            default => null,
        };
    }

    public static function exportProductType(?string $type): string
    {
        return match ($type) {
            'perfume' => 'Perfume',
            'bakhoor' => 'Bakhoor',
            'gift_box' => 'Gift Box',
            default => (string) ($type ?? ''),
        };
    }

    /**
     * Neutralize spreadsheet formula injection on export.
     */
    public static function sanitizeCellValue(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && preg_match('/^[=+\-@\t\r]/', $text) === 1) {
            return "'".$text;
        }

        return $text;
    }

    public static function isSentinelN(mixed $value): bool
    {
        return is_string($value) && strcasecmp(trim($value), 'N') === 0;
    }

    /**
     * @return list<string>
     */
    public static function orderedHeaders(): array
    {
        return array_values(array_map(fn (string $key) => self::HEADERS[$key], self::COLUMN_KEYS));
    }

    public static function normalizeCellString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $text = (string) $value;
        // Trim standard & Unicode whitespace without stripping leading zeros.
        $text = preg_replace('/^[\s\p{Z}\x{200E}\x{200F}\x{FEFF}]+|[\s\p{Z}\x{200E}\x{200F}\x{FEFF}]+$/u', '', $text) ?? trim($text);

        return $text;
    }
}
