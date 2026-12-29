{{-- Vuelto de un pago en efectivo que aún no se ha guardado. --}}
@props(['amount', 'received', 'currency' => null])

@php($change = App\Models\Payment::changeOf($amount, $received))

@if ($change !== null)
    <p {{ $attributes->class(['text-sm font-medium', 'text-red-700 dark:text-red-400' => (float) $change < 0]) }} role="status">{{ (float) $change < 0 ? 'Faltan' : 'Vuelto' }}: {{ App\Support\Money::format(ltrim($change, '-'), $currency) }}</p>
@endif
