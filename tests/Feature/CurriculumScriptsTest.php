<?php

namespace Tests\Feature;

use Tests\TestCase;

class CurriculumScriptsTest extends TestCase
{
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
