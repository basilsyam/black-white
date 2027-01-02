<?php

use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Run only against the named, isolated QA database.
require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$db = DB::connection();
if ($db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'black_white_cu03_isolated_20261231') {
    throw new RuntimeException('Refusing to write outside the isolated CU03 QA database.');
}

$db->beginTransaction();
try {
    $product = Product::create([
        'internal_code' => 'CU03-SMOKE', 'group_code' => 'GROUP-001', 'audience' => 'wholesale',
        'product_type' => 'perfume', 'name_ar' => 'عطر', 'name_en' => 'Perfume', 'name_he' => 'בושם',
        'slug_ar' => 'cu03-smoke-ar', 'slug_en' => 'cu03-smoke-en', 'slug_he' => 'cu03-smoke-he',
        'publication_status' => 'draft',
    ]);
    $variant = $product->variants()->create([
        'sku' => '000123', 'barcode' => '001234567890',
        'label_ar' => '50 مل', 'label_en' => '50 ml', 'label_he' => '50 מ״ל',
        'retail_price_agorot' => null, 'wholesale_price_agorot' => 10000,
        'wholesale_discount_bps' => 1000, 'stock_quantity' => 0,
    ]);
    if ($variant->refresh()->retail_price_agorot !== null || $variant->sku !== '000123' || $variant->barcode !== '001234567890') {
        throw new RuntimeException('CU03 identity or nullable retail price failed on MariaDB.');
    }
    echo "MariaDB isolated insert/nullable retail/leading-zero identifiers passed.\n";
} finally {
    $db->rollBack();
}
