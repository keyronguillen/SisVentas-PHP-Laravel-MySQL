{{-- $taxes: un elemento por porcentaje, con "rate" y "tax". --}}
@props(['subtotal', 'taxes', 'total', 'currency' => null])

@use('App\Support\Money')

<dl class="ms-auto grid w-full max-w-xs grid-cols-2 gap-2 text-sm tabular-nums">
    <dt class="text-zinc-500 dark:text-zinc-400">Subtotal</dt>
    <dd class="text-end">{{ Money::format($subtotal, $currency) }}</dd>
    @foreach ($taxes as $tax)
        <dt class="text-zinc-500 dark:text-zinc-400">Impuesto ({{ Money::rate($tax['rate']) }} %)</dt>
        <dd class="text-end">{{ Money::format($tax['tax'], $currency) }}</dd>
    @endforeach
    <dt class="text-base font-semibold">Total</dt>
    <dd class="text-end text-base font-semibold" data-test="total">{{ Money::format($total, $currency) }}</dd>
</dl>
