<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}
        
        <div style="margin-top: 16px;">
            <button type="submit" class="btn-suzipo-save">
                Сохранить
            </button>
        </div>
    </form>
</x-filament-panels::page>