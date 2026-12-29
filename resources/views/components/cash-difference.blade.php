@props(['session', 'amount'])

@php($value = (float) $amount)

<span @class(['font-medium', 'text-red-700 dark:text-red-400' => $value < 0, 'text-amber-700 dark:text-amber-400' => $value > 0])>{{ $value === 0.0 ? 'Cuadra' : ($value < 0 ? 'Falta ' : 'Sobra ').$session->money(ltrim($amount, '-')) }}</span>
