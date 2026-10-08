<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class SearchableSelect extends Component {
    public array $choices;
    public string $optionsKey;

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
        // Reinitialize Alpine's options when a dependent filter changes the available list.
        $this->optionsKey = md5(json_encode($this->choices, JSON_THROW_ON_ERROR));
    }

    public function render(): View {
        return view('components.searchable-select');
    }
}
