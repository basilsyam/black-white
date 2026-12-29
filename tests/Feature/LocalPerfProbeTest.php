<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\CatalogService;
use App\Support\CatalogInputNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LocalPerfProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe(): void
    {
        if (getenv('BW_PERF_PROBE') !== '1') {
            $this->markTestSkipped('Set BW_PERF_PROBE=1 for manual timing.');
        }
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Storage::fake('public');
        config(['media.disk' => 'public']);
        $owner = User::forceCreate(['name' => 'Test', 'username' => 'probe', 'password' => bcrypt('fake-only'), 'account_type' => 'owner', 'active' => true]);
        $payload = ['name_en' => 'Probe', 'product_type' => 'perfume', 'stock_display_mode' => 'available_label', 'variants' => []];
        for ($i = 1; $i <= 4; $i++) {
            $payload['variants'][] = ['label_en' => ($i * 10).' ml', 'retail_price' => '100', 'wholesale_price' => '80', 'stock_quantity' => 5, 'is_active' => 1];
        }
        for ($i = 1; $i <= 24; $i++) {
            $p = app(CatalogService::class)->createProduct(array_replace(CatalogInputNormalizer::normalizeLocalizedRecord(['name_en' => "Bench $i"], 'products', 'PRD'), ['product_type' => 'perfume', 'publication_status' => 'published', 'published_at' => now()->subMinute(), 'is_featured_home' => true, 'stock_display_mode' => 'available_label', 'variants' => [['sku' => "B$i", 'label_en' => '50 ml', 'label_ar' => '50', 'label_he' => '50', 'retail_price' => '10', 'wholesale_price' => '7', 'is_active' => true, 'stock_quantity' => 5]]]));
        }
        DB::enableQueryLog();
        $measure = function ($name, $fn) {
            $times = [];
            for ($j = 0; $j < 4; $j++) {
                DB::flushQueryLog();
                $start = hrtime(true);
                $res = $fn();
                $times[] = round((hrtime(true) - $start) / 1e6, 1);
                $queries = DB::getQueryLog();
                if ($name === 'upload') {
                    $res->assertRedirect();
                } else {
                    $res->assertSuccessful();
                }
            }
            $cold = array_shift($times);
            sort($times);
            fwrite(STDERR, "$name $cold $times[1] ".count($queries).' '.array_sum(array_column($queries, 'time')).' '.max(array_column($queries, 'time') ?: [0]).' '.strlen($res->getContent()).PHP_EOL);
        };
        foreach (['/', '/catalog', '/catalog/products/'.$p->id, '/cart', '/login'] as $url) {
            $measure($url, fn () => $this->get($url)->assertOk());
        }
        $this->actingAs($owner);
        foreach ([route('admin.dashboard'), '/admin/products'] as $url) {
            $measure($url, fn () => $this->get($url)->assertOk());
        }
        $measure('create', fn () => $this->postJson('/admin/products', $payload + ['internal_code' => uniqid()]));
        unset($payload['variants']);
        $measure('edit', fn () => $this->patchJson('/admin/products/'.$p->id, $payload + ['version' => $p->fresh()->version]));
        $files = [];
        for ($i = 0; $i < 4; $i++) {
            $files[] = UploadedFile::fake()->image('probe.png', 1600, 1200);
        }
        $measure('upload', function () use (&$files) {
            $id = Product::latest('id')->skip(count($files) - 1)->first()->id;

            return $this->post("/admin/products/$id/images", ['images' => [array_pop($files)]])->assertSessionHasNoErrors();
        });
    }
}
