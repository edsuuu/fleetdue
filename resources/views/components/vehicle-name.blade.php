@props(['value'])

{{-- "T-Cross" e "Mercedes-Benz" não quebram no hífen. Acima de 13 letras a palavra não cabe na coluna mais estreita e quebra como as outras. --}}
{!! preg_replace('/(?<!\S)(?=\S*-)\S{1,13}(?!\S)/u', '<span class="whitespace-nowrap">$0</span>', e($value)) !!}
