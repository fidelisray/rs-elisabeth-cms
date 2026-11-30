<?php

declare(strict_types=1);

namespace App\Services\Export;

/**
 * Pembangun grafik vektor SVG 1.1 murni (base64 data URI) untuk DomPDF.
 * Menggunakan primitif dasar SVG tanpa CSS eksternal agar render presisi di php-svg-lib.
 */
class ExecutivePdfSvgChartBuilder
{
    /**
     * Grafik batang horizontal untuk distribusi kategori, SLA, prioritas, atau skor unit.
     *
     * @param  list<array{label: string, value: int|float, display: string, color?: string}>  $items
     * @param  array{width?: int, label_width?: int, value_width?: int, max_value?: int|float|null, empty_label?: string}  $options
     */
    public function buildHorizontalBarsSvg(array $items, array $options = []): string
    {
        $width = max(360, (int) ($options['width'] ?? 520));
        $labelWidth = (int) ($options['label_width'] ?? 168);
        $valueWidth = (int) ($options['value_width'] ?? 92);
        $barWidth = max(120, $width - $labelWidth - $valueWidth - 16);

        if ($items === []) {
            $emptyLabel = $this->escapeXml((string) ($options['empty_label'] ?? 'Belum ada data pada periode ini.'));
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="48" viewBox="0 0 '.$width.' 48">'
                .'<rect x="0" y="0" width="'.$width.'" height="48" rx="4" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1"/>'
                .'<text x="'.(int) ($width / 2).'" y="28" text-anchor="middle" font-family="DejaVu Sans, sans-serif" font-size="10" fill="#475569">'.$emptyLabel.'</text>'
                .'</svg>';

            return $this->toDataUri($svg);
        }

        $maxRaw = $options['max_value'] ?? null;
        $computedMax = 0.0;
        foreach ($items as $item) {
            $computedMax = max($computedMax, (float) $item['value']);
        }
        $maxValue = $maxRaw !== null ? max(1.0, (float) $maxRaw) : max(1.0, $computedMax);

        $rowHeight = 26;
        $topPad = 8;
        $bottomPad = 6;
        $height = $topPad + (count($items) * $rowHeight) + $bottomPad;

        $parts = [
            '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'">',
        ];

        $barX = $labelWidth + 8;
        $valueX = $barX + $barWidth + 8;

        foreach (array_values($items) as $index => $item) {
            $y = $topPad + ($index * $rowHeight);
            $label = $this->escapeXml($this->truncate((string) $item['label'], 28));
            $display = $this->escapeXml((string) $item['display']);
            $color = $this->sanitizeHexColor((string) ($item['color'] ?? '#095988'));
            $value = max(0.0, (float) $item['value']);
            $ratio = min(1.0, $value / $maxValue);
            $fillWidth = $value > 0 ? max(3, (int) round($barWidth * $ratio)) : 0;

            $parts[] = '<text x="'.$labelWidth.'" y="'.($y + 13).'" text-anchor="end" font-family="DejaVu Sans, sans-serif" font-size="9.5" fill="#1e293b">'.$label.'</text>';
            $parts[] = '<rect x="'.$barX.'" y="'.($y + 3).'" width="'.$barWidth.'" height="13" rx="3" fill="#e2e8f0"/>';

            if ($fillWidth > 0) {
                $parts[] = '<rect x="'.$barX.'" y="'.($y + 3).'" width="'.$fillWidth.'" height="13" rx="3" fill="'.$color.'"/>';
            }

            $parts[] = '<text x="'.$valueX.'" y="'.($y + 13).'" text-anchor="start" font-family="DejaVu Sans, sans-serif" font-size="9.5" font-weight="bold" fill="#0f172a">'.$display.'</text>';
        }

        $parts[] = '</svg>';

        return $this->toDataUri(implode('', $parts));
    }

    /**
     * Grafik tren skor kepuasan (%) dengan bar volume responden (n) dan garis target mutu opsional.
     *
     * @param  list<array{label: string, percent: ?int, count: int}>  $points
     * @param  array{width?: int, height?: int, empty_label?: string}  $options
     */
    public function buildTrendChartSvg(array $points, ?int $targetPercent = null, array $options = []): string
    {
        $width = max(420, (int) ($options['width'] ?? 520));
        $height = max(165, (int) ($options['height'] ?? 190));

        $hasAnyData = false;
        $maxCount = 1;
        foreach ($points as $point) {
            if (($point['count'] ?? 0) > 0) {
                $hasAnyData = true;
                $maxCount = max($maxCount, (int) $point['count']);
            }
        }

        if ($points === [] || ! $hasAnyData) {
            $emptyLabel = $this->escapeXml((string) ($options['empty_label'] ?? 'Belum ada data tren pada periode ini.'));
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="60" viewBox="0 0 '.$width.' 60">'
                .'<rect x="0" y="0" width="'.$width.'" height="60" rx="4" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1"/>'
                .'<text x="'.(int) ($width / 2).'" y="34" text-anchor="middle" font-family="DejaVu Sans, sans-serif" font-size="10" fill="#475569">'.$emptyLabel.'</text>'
                .'</svg>';

            return $this->toDataUri($svg);
        }

        $padLeft = 40;
        $padRight = 18;
        $padTop = 22;
        $padBottom = 34;
        $plotW = $width - $padLeft - $padRight;
        $plotH = $height - $padTop - $padBottom;

        $parts = [
            '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'">',
            '<rect x="0" y="0" width="'.$width.'" height="'.$height.'" fill="#ffffff"/>',
        ];

        // Garis kisi horizontal 0%..100%
        foreach ([0, 25, 50, 75, 100] as $tick) {
            $y = $padTop + $plotH - (int) round(($tick / 100) * $plotH);
            $stroke = $tick === 0 ? '#94a3b8' : '#e2e8f0';
            $parts[] = '<line x1="'.$padLeft.'" y1="'.$y.'" x2="'.($padLeft + $plotW).'" y2="'.$y.'" stroke="'.$stroke.'" stroke-width="1"/>';
            $parts[] = '<text x="'.($padLeft - 6).'" y="'.($y + 3).'" text-anchor="end" font-family="DejaVu Sans, sans-serif" font-size="8.5" fill="#475569">'.$tick.'%</text>';
        }

        // Garis target mutu RS opsional
        if ($targetPercent !== null && $targetPercent >= 1 && $targetPercent <= 100) {
            $targetY = $padTop + $plotH - (int) round(($targetPercent / 100) * $plotH);
            $parts[] = '<line x1="'.$padLeft.'" y1="'.$targetY.'" x2="'.($padLeft + $plotW).'" y2="'.$targetY.'" stroke="#0f766e" stroke-width="1.2" stroke-dasharray="4,3"/>';
            $parts[] = '<text x="'.($padLeft + $plotW).'" y="'.($targetY - 3).'" text-anchor="end" font-family="DejaVu Sans, sans-serif" font-size="8" font-weight="bold" fill="#0f766e">Target '.$targetPercent.'%</text>';
        }

        $pointCount = count($points);
        $stepX = $pointCount > 1 ? $plotW / ($pointCount - 1) : 0;
        $slotWidth = $pointCount > 0 ? $plotW / $pointCount : $plotW;
        $barW = max(6, min(22, (int) round($slotWidth * 0.45)));
        $labelStride = max(1, (int) ceil($pointCount / 9));

        $segments = [];
        $currentSegment = [];
        $circles = [];

        foreach (array_values($points) as $i => $point) {
            $x = $pointCount === 1
                ? $padLeft + (int) round($plotW / 2)
                : $padLeft + (int) round($i * $stepX);

            $count = max(0, (int) ($point['count'] ?? 0));
            if ($count > 0) {
                // Batasi tinggi bar volume hingga 38% area plot agar tidak menabrak garis skor.
                $barH = max(3, (int) round(($count / $maxCount) * ($plotH * 0.38)));
                $barY = $padTop + $plotH - $barH;
                $barLeft = max($padLeft, min($padLeft + $plotW - $barW, $x - (int) round($barW / 2)));
                $parts[] = '<rect x="'.$barLeft.'" y="'.$barY.'" width="'.$barW.'" height="'.$barH.'" rx="2" fill="#bfdbfe" fill-opacity="0.75"/>';
            }

            $percent = $point['percent'] ?? null;
            if ($percent !== null) {
                $clamped = max(0, min(100, (int) $percent));
                $y = $padTop + $plotH - (int) round(($clamped / 100) * $plotH);
                $currentSegment[] = $x.','.$y;
                $circles[] = [
                    'x' => $x,
                    'y' => $y,
                    'percent' => $clamped,
                    'show_value' => $pointCount <= 12 || $i === $pointCount - 1 || ($i % $labelStride === 0),
                ];
            } elseif ($currentSegment !== []) {
                $segments[] = $currentSegment;
                $currentSegment = [];
            }

            if ($i === 0 || $i === $pointCount - 1 || ($i % $labelStride === 0)) {
                $xLabel = $this->escapeXml($this->truncate((string) $point['label'], 12));
                $parts[] = '<text x="'.$x.'" y="'.($padTop + $plotH + 15).'" text-anchor="middle" font-family="DejaVu Sans, sans-serif" font-size="8" fill="#475569">'.$xLabel.'</text>';
            }
        }

        if ($currentSegment !== []) {
            $segments[] = $currentSegment;
        }

        foreach ($segments as $segment) {
            if (count($segment) >= 2) {
                $parts[] = '<polyline fill="none" stroke="#095988" stroke-width="2" points="'.implode(' ', $segment).'"/>';
            }
        }

        foreach ($circles as $circle) {
            $parts[] = '<circle cx="'.$circle['x'].'" cy="'.$circle['y'].'" r="3.2" fill="#095988" stroke="#ffffff" stroke-width="1"/>';
            if ($circle['show_value']) {
                $labelY = max($padTop + 9, $circle['y'] - 7);
                $parts[] = '<text x="'.$circle['x'].'" y="'.$labelY.'" text-anchor="middle" font-family="DejaVu Sans, sans-serif" font-size="7.5" font-weight="bold" fill="#07476e">'.$circle['percent'].'%</text>';
            }
        }

        // Legenda ringkas di bagian bawah
        $legendY = $height - 6;
        $parts[] = '<rect x="'.$padLeft.'" y="'.($legendY - 7).'" width="10" height="6" rx="1" fill="#095988"/>';
        $parts[] = '<text x="'.($padLeft + 14).'" y="'.$legendY.'" font-family="DejaVu Sans, sans-serif" font-size="8" fill="#334155">Skor Jawaban Positif (%)</text>';
        $parts[] = '<rect x="'.($padLeft + 135).'" y="'.($legendY - 7).'" width="10" height="6" rx="1" fill="#bfdbfe"/>';
        $parts[] = '<text x="'.($padLeft + 149).'" y="'.$legendY.'" font-family="DejaVu Sans, sans-serif" font-size="8" fill="#334155">Volume Responden (n)</text>';

        $parts[] = '</svg>';

        return $this->toDataUri(implode('', $parts));
    }

    private function toDataUri(string $svg): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function truncate(string $value, int $maxChars): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $value));
        if (mb_strlen($clean) <= $maxChars) {
            return $clean;
        }

        return rtrim(mb_substr($clean, 0, max(1, $maxChars - 1))).'…';
    }

    private function sanitizeHexColor(string $color): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : '#095988';
    }
}
