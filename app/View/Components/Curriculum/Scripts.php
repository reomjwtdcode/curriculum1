<?php

namespace App\View\Components\Curriculum;

use Illuminate\Support\Facades\File;
use Illuminate\View\Component;
use Illuminate\View\View;

class Scripts extends Component
{
    public array $imports = [];

    public string $entryUrl;

    public function __construct()
    {
        foreach (File::allFiles(public_path('js')) as $file) {
            if ($file->getExtension() !== 'js') {
                continue;
            }
            $path = $file->getPathname();
            $url = asset('js/'.str_replace('\\', '/', $file->getRelativePathname()));
            $this->imports[$url] = $url.'?v='.hash_file('sha256', $path);
        }
        $this->entryUrl = $this->imports[asset('js/app.js')];
    }

    public function render(): View
    {
        return view('components.curriculum.scripts');
    }
}
