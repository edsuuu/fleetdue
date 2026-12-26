<x-layout title="Retirada" layout="counter">
    <livewire:availability.timeline :rental-id="(int) request()->route('rental')" />

    <livewire:pickup.form :rental-id="(int) request()->route('rental')" />
</x-layout>
