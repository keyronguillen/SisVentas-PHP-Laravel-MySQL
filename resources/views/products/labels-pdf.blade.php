@php
    // Alto en milímetros de las barras y margen superior que centra el contenido.
    $bars = $layout['height'] * App\Enums\LabelFormat::BARS;
    $top = ($layout['height'] - $bars - 11) / 2;
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <title>Etiquetas</title>
        <style>
            @page { margin: 0; }
            body { margin: 0; font-size: 7pt; line-height: 1; color: #000; }
            .page { position: relative; width: {{ $layout['paper'][0] }}mm; height: {{ $layout['paper'][1] - 0.5 }}mm; overflow: hidden; }
            .page + .page { page-break-before: always; }
            .label { position: absolute; width: {{ $layout['width'] }}mm; height: {{ $layout['height'] }}mm; }
            .label div { position: absolute; left: 0; width: 100%; text-align: center; white-space: nowrap; }
            .name { top: {{ $top }}mm; }
            .bars { top: {{ $top + 3.6 }}mm; }
            .bars img { height: {{ $bars }}mm; }
            .code { top: {{ $top + $bars + 4.4 }}mm; }
            .label .price { top: {{ $top + $bars + 7.4 }}mm; font-size: 10pt; font-weight: bold; }
        </style>
    </head>
    <body>
        @foreach (array_chunk($labels, $layout['columns'] * $layout['rows']) as $page)
            <div class="page">
                @foreach ($page as $position => $label)
                    <div class="label" style="left: {{ $layout['left'] + ($position % $layout['columns']) * ($layout['width'] + $layout['gap']) }}mm; top: {{ $layout['top'] + intdiv($position, $layout['columns']) * $layout['height'] }}mm">
                        <div class="name">{{ Str::limit($label['name'], (int) ($layout['width'] / 1.8), '…') }}</div>
                        <div class="bars"><img src="{{ $label['image'] }}" style="width: {{ $label['width'] }}mm"></div>
                        <div class="code">{{ $label['code'] }}</div>
                        @if ($label['price'] !== null)
                            <div class="price">{{ $label['price'] }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </body>
</html>
