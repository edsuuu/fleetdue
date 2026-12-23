@props(['cents' => null])

<span {{ $attributes->class('money') }}>{{ is_null($cents) ? '—' : \App\Domain\Money::format($cents) }}</span>
