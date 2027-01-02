<?php

namespace Tests\Integration;

use App\Models\HomepageSection;
use App\Models\User;
use App\Services\HomepageSectionService;
use Illuminate\Support\Facades\Artisan;

class Cu04HomepageSectionsMysqlTest extends MysqlTestCase
{
    public function test_sections_and_alias_constraints_on_mariadb(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $owner = User::forceCreate(['name' => 'CU04', 'username' => 'cu04-mysql',
            'password' => bcrypt('SecretPass123!'), 'account_type' => 'owner', 'active' => true]);
        $service = app(HomepageSectionService::class);
        $section = $service->save($owner, null, [
            'name_ar' => 'صيف', 'name_en' => 'Summer', 'name_he' => 'קיץ',
            'source' => 'mixed', 'banner_mode' => 'title', 'show_title' => true,
            'is_active' => true, 'product_limit' => 15, 'product_sort' => 'newest', 'sort_order' => 100,
        ]);
        $service->save($owner, $section, ['name_en' => 'Summer Edit']);
        $this->assertSame([$section->id], $service->resolveNames('SUMMER | קיץ | Summer Edit'));
        $this->assertSame(3, HomepageSection::whereIn('system_key', HomepageSection::CORE)->count());
    }
}
