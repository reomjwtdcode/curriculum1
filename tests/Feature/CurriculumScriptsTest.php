<?php

namespace Tests\Feature;

use Tests\TestCase;

class CurriculumScriptsTest extends TestCase
{
    public function test_chair_workspaces_share_scoped_navigation_and_a_single_mobile_menu(): void
    {
        foreach (['/curricula/create', '/curricula/import', '/curricula/drafts', '/curricula/approval-status', '/curricula/programs'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-sidebar-toggle'));
            $this->assertSame(1, substr_count($html, 'data-workspace>'));
            $this->assertStringContainsString('data-workspace-navigation="true"', $html);
            $this->assertStringContainsString('aria-label="Module pages"', $html);
            $document = new \DOMDocument();
            $previousErrorSetting = libxml_use_internal_errors(true);
            try {
                $document->loadHTML($html);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previousErrorSetting);
            }
            $navigation = new \DOMXPath($document);
            $currentLinks = $navigation->query('//a[@href="'.url($url).'" and @aria-current="page"'
                .' and contains(concat(" ", normalize-space(@class), " "), " workspace-nav-link ")'
                .' and contains(concat(" ", normalize-space(@class), " "), " is-current ")]');
            $this->assertSame(1, $currentLinks->length, 'The current page must have one active sidebar link.');
            $this->assertStringNotContainsString('>Manage access<', $html);
            $this->assertStringNotContainsString('>Curriculum approvals<', $html);
        }
    }

    public function test_import_page_versions_entry_and_transitive_module_urls(): void
    {
        $html = $this->get('/curricula/import')->assertOk()->getContent();
        preg_match('/<script type="importmap">(.*?)<\/script>/s', $html, $match);
        $map = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['imports'];
        foreach (\Illuminate\Support\Facades\File::allFiles(public_path('js')) as $file) {
            $path = $file->getPathname();
            $url = asset('js/'.str_replace('\\', '/', $file->getRelativePathname()));
            $this->assertSame($url.'?v='.hash_file('sha256', $path), $map[$url]);
        }
        $this->assertStringContainsString('src="'.$map[asset('js/app.js')].'"', $html);
        $this->assertLessThan(strpos($html, 'src="'.$map[asset('js/app.js')].'"'), strpos($html, 'type="importmap"'));
    }
}
