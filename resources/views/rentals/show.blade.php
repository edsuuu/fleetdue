<x-layout title="Locação" layout="sidebar">
    <livewire:rentals.show :rental-id="(int) request()->route('rental')" />
</x-layout>
