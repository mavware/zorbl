@php
    /** @var \App\Models\Template|null $record */
    $record = $getRecord();
    $width = (int) ($record?->width ?? 0);
    $height = (int) ($record?->height ?? 0);
    $grid = $record?->grid;
    $styles = is_array($record?->styles) ? $record->styles : [];
@endphp

@if ($width > 0 && $height > 0 && is_array($grid) && $grid !== [])
    @php
        $maxSide = max($width, $height);
        $cellSize = min(6, 56 / $maxSide);
        $pxWidth = max(16, (int) round($width * $cellSize));
        $pxHeight = max(16, (int) round($height * $cellSize));
        $strokeWidth = round($width / $pxWidth, 4);
        $barWidth = round($strokeWidth * 2, 4);
    @endphp

    <div
        data-test="template-thumbnail"
        style="display: inline-flex; align-items: center; padding: 1px; border-radius: 0.25rem; border: 1px solid rgb(161 161 170); background: rgb(255 255 255);"
    >
        <svg
            width="{{ $pxWidth }}"
            height="{{ $pxHeight }}"
            viewBox="0 0 {{ $width }} {{ $height }}"
            shape-rendering="crispEdges"
            aria-label="{{ $record->name }} ({{ $width }}×{{ $height }})"
            role="img"
            style="display: block;"
        >
            <rect width="{{ $width }}" height="{{ $height }}" fill="rgb(255 255 255)" />

            @for ($col = 1; $col < $width; $col++)
                <line x1="{{ $col }}" y1="0" x2="{{ $col }}" y2="{{ $height }}" stroke="rgb(212 212 216)" stroke-width="{{ $strokeWidth }}" />
            @endfor

            @for ($row = 1; $row < $height; $row++)
                <line x1="0" y1="{{ $row }}" x2="{{ $width }}" y2="{{ $row }}" stroke="rgb(212 212 216)" stroke-width="{{ $strokeWidth }}" />
            @endfor

            @for ($row = 0; $row < $height; $row++)
                @for ($col = 0; $col < $width; $col++)
                    @php
                        $cell = $grid[$row][$col] ?? 0;
                        $bars = $styles["{$row},{$col}"]['bars'] ?? [];
                    @endphp

                    @if ($cell === '#')
                        <rect x="{{ $col }}" y="{{ $row }}" width="1" height="1" fill="rgb(39 39 42)" />
                    @elseif ($cell === null)
                        <rect x="{{ $col }}" y="{{ $row }}" width="1" height="1" fill="rgb(244 244 245)" />
                    @elseif (is_array($bars) && $bars !== [])
                        @if (in_array('top', $bars, true))
                            <line x1="{{ $col }}" y1="{{ $row + ($barWidth / 2) }}" x2="{{ $col + 1 }}" y2="{{ $row + ($barWidth / 2) }}" stroke="rgb(20 184 166)" stroke-width="{{ $barWidth }}" />
                        @endif
                        @if (in_array('bottom', $bars, true))
                            <line x1="{{ $col }}" y1="{{ $row + 1 - ($barWidth / 2) }}" x2="{{ $col + 1 }}" y2="{{ $row + 1 - ($barWidth / 2) }}" stroke="rgb(20 184 166)" stroke-width="{{ $barWidth }}" />
                        @endif
                        @if (in_array('left', $bars, true))
                            <line x1="{{ $col + ($barWidth / 2) }}" y1="{{ $row }}" x2="{{ $col + ($barWidth / 2) }}" y2="{{ $row + 1 }}" stroke="rgb(20 184 166)" stroke-width="{{ $barWidth }}" />
                        @endif
                        @if (in_array('right', $bars, true))
                            <line x1="{{ $col + 1 - ($barWidth / 2) }}" y1="{{ $row }}" x2="{{ $col + 1 - ($barWidth / 2) }}" y2="{{ $row + 1 }}" stroke="rgb(20 184 166)" stroke-width="{{ $barWidth }}" />
                        @endif
                    @endif
                @endfor
            @endfor
        </svg>
    </div>
@else
    <span style="color: rgb(161 161 170);">—</span>
@endif
