<?php

namespace App\View\Components\Ui\Forms;

use Illuminate\View\Component;
use Illuminate\View\View;

class SearchableSelect extends Component
{
    public array $choices;

    public function __construct(
        public string $id,
        public string $label,
        public string $model,
        array $options,
        public string $placeholder,
    ) {
        $this->choices = [['id' => '', 'name' => $placeholder]];
        foreach ($options as $option) {
            $this->choices[] = ['id' => (string) $option['id'], 'name' => $option['name']];
        }
    }

    public function render(): View
    {
        return view('components.ui.forms.searchable-select');
    }
}
