<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class CurriculumScripts extends Component
{
    public array $imports = [];

    public string $entryUrl;

    public function __construct()
    {
        foreach (glob(public_path('js/*.js')) as $path) {
            $url = asset('js/'.basename($path));
            $this->imports[$url] = $url.'?v='.hash_file('sha256', $path);
        }
        $this->entryUrl = $this->imports[asset('js/app.js')];
    }

    public function render(): View
    {
        return view('components.curriculum-scripts');
    }
}
