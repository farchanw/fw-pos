<x-filament-panels::page>

    <form wire:submit.prevent="checkout" class="space-y-6">
        {{ $this->form }}

        <div class="flex justify-end">
            <x-filament::button type="submit" color="success">
                Checkout Transaction
            </x-filament::button>
        </div>
    </form>

</x-filament-panels::page>
