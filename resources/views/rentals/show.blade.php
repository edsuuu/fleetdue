<x-layout title="Locação" layout="counter">
    <livewire:availability.timeline :rental-id="(int) request()->route('rental')" />

    <livewire:rentals.show :rental-id="(int) request()->route('rental')" />
</x-layout>
