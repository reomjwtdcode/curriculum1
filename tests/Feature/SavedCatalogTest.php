<?php

namespace Tests\Feature;

use App\Services\Curriculum\Catalog\CatalogRepository;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SavedCatalogTest extends TestCase
{
    public function test_live_catalog_excludes_builtin_bsit_records_and_keeps_program_inventory(): void
    {
        Storage::fake('local');
        $catalog = app(CatalogRepository::class)->load();
        $this->assertSame([], $catalog['curricula']);
        $this->assertSame([], $catalog['subjects']);
        $this->assertCount(53, $catalog['programs']);
        $this->get('/')->assertOk()->assertDontSee('Test V1')->assertDontSee('Test V2')
            ->assertSee('data-sidebar-toggle', false)->assertSee('aria-controls="college-sidebar"', false)
            ->assertSee('data-sidebar-close', false)->assertSee('data-sidebar-backdrop', false);
        $this->getJson('/?curriculum=bsit-fictional-revision')->assertUnprocessable();
    }
}
