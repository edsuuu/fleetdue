<x-layout title="Devolução" layout="counter">
    <livewire:availability.timeline :rental-id="(int) request()->route('rental')" />

    <livewire:return.form :rental-id="(int) request()->route('rental')" />
</x-layout>
