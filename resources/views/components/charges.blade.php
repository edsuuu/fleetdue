@props(['lines', 'total'])

{{-- Recibo do fechamento: a prévia na devolução e o que ficou gravado na ficha são a mesma lista. --}}
<ul {{ $attributes->class('receipt') }}>
    @foreach ($lines as $line)
        <li>
            <span class="receipt-what">
                {{ $line['description'] }}
                <span class="soft mono">{{ $line['quantity'] }} × <x-money :cents="$line['unit_cents']" /></span>
            </span>
            <x-money :cents="$line['total_cents']" />
        </li>
    @endforeach
    <li class="receipt-total"><strong>Total devido</strong> <strong><x-money :cents="$total" /></strong></li>
</ul>
