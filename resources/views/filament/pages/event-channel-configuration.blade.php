<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}

        <div style="display: flex; justify-content: flex-end; margin-top: 1.5rem;">
            <x-filament::button type="submit">
                Save Configuration
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>


