{{-- Fotos da vistoria em grade. O conteúdo extra de cada uma (legenda, botão) vem do slot "item". --}}
<ul {{ $attributes->class('photo-grid') }}>
    {{ $slot }}
</ul>
