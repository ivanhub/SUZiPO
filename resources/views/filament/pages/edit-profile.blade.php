<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}
        
        <div style="margin-top: 16px; display: flex; gap: 10px;">
            <button type="submit" class="btn-suzipo-save" style="padding: 10px 24px; border-radius: 10px; font-size: 13px; font-weight: 600; background-color: #FFD100; color: #111827; border: none; cursor: pointer;">
                Сохранить
            </button>
        </div>
    </form>
</x-filament-panels::page>