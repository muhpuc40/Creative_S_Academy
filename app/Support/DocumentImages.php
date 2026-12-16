<?php

namespace App\Support;

/**
 * Images for printable documents (invoices, certificates) as data URIs, so the web page and the
 * PDF need no web access and private files (seal, signature) never get a public link.
 */
class DocumentImages
{
    /**
     * An SVG logo as it is. For the PDF its colour gradients become one solid colour each (the
     * middle of the gradient): the PDF engine can't draw SVG gradients and would paint them black.
     */
    public static function logo(string $path, bool $forPdf): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        $svg = (string) file_get_contents($path);

        return 'data:image/svg+xml;base64,' . base64_encode($forPdf ? self::solidGradients($svg) : $svg);
    }

    public static function logo_png(string $path, bool $forPdf): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        $svg = (string) file_get_contents($path);

        return 'data:image/png+xml;base64,' . base64_encode($forPdf ? self::solidGradients($svg) : $svg);
    }

    /** A file as a data URI, or null if it's missing. */
    public static function image(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }

        $mime = str_ends_with(strtolower($path), '.svg') ? 'image/svg+xml' : (mime_content_type($path) ?: 'image/png');

        return "data:{$mime};base64," . base64_encode((string) file_get_contents($path));
    }

    /** fill="url(#gradient)" -> the gradient's middle colour (follows xlink:href="#other-gradient"). */
    private static function solidGradients(string $svg): string
    {
        preg_match_all('/<(?:linear|radial)Gradient\b([^>]*?)(?:\/>|>(.*?)<\/(?:linear|radial)Gradient>)/s', $svg, $gradients, PREG_SET_ORDER);

        $colors = [];
        $links = [];
        foreach ($gradients as $g) {
            if (!preg_match('/\bid="([^"]+)"/', $g[1], $id)) {
                continue;
            }
            preg_match_all('/stop-color="#([0-9a-fA-F]{6})"/', $g[2] ?? '', $stops);
            if ($stops[1]) {
                [$a, $b] = [hexdec(reset($stops[1])), hexdec(end($stops[1]))];
                $mix = fn(int $shift) => intdiv((($a >> $shift) & 255) + (($b >> $shift) & 255), 2);
                $colors[$id[1]] = sprintf('#%02x%02x%02x', $mix(16), $mix(8), $mix(0));
            } elseif (preg_match('/href="#([^"]+)"/', $g[1], $link)) {
                $links[$id[1]] = $link[1];
            }
        }
        foreach ($links as $id => $target) {
            $colors[$id] ??= $colors[$target] ?? null;
        }

        return (string) preg_replace_callback('/url\(#([^)]+)\)/', fn($m) => $colors[$m[1]] ?? '#000000', $svg);
    }
}
