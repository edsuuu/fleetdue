@props(['label', 'columns'])

<div class="table-wrap" role="region" aria-label="{{ $label }}" tabindex="0">
    <table {{ $attributes->class('table') }}>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th scope="col">{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            {{ $slot }}
        </tbody>
    </table>
</div>
