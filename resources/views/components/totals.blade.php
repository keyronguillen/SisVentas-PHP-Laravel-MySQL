@props(['subtotal', 'taxRate', 'tax', 'total'])

@use('App\Support\Money')

<dl class="ms-auto grid w-full max-w-xs grid-cols-2 gap-2 text-sm tabular-nums">
    <dt class="text-zinc-500 dark:text-zinc-400">Subtotal</dt>
    <dd class="text-end">{{ Money::format($subtotal) }}</dd>
    <dt class="text-zinc-500 dark:text-zinc-400">Impuesto ({{ rtrim(rtrim(number_format((float) $taxRate, 2, ',', ''), '0'), ',') }} %)</dt>
    <dd class="text-end">{{ Money::format($tax) }}</dd>
    <dt class="text-base font-semibold">Total</dt>
    <dd class="text-end text-base font-semibold" data-test="total">{{ Money::format($total) }}</dd>
</dl>
