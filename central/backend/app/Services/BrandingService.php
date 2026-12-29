<?php

namespace App\Services;

use GdImage;

/**
 * Prépare l'identité d'une société : logo pour l'écran, logo noir et blanc
 * pour l'imprimante thermique, couleur tirée du logo et nuances du thème.
 *
 * Tout est calculé ici, au Central : les caisses n'ont pas l'extension GD et
 * ne font qu'appliquer le résultat.
 */
class BrandingService
{
    private const SCREEN_SIZE = 640;
    private const TICKET_SIZE = 608; // 38 mm imprimés à 203 dpi, en double résolution

    /** Contraste minimal du texte blanc sur un bouton (WCAG AA). */
    private const MIN_CONTRAST = 4.5;

    /**
     * Logo d'écran : marges retirées, réduit, puis réencodé en PNG. Le
     * fichier envoyé n'est jamais conservé tel quel : ce qu'il pourrait
     * contenir d'autre que l'image (métadonnées, code) disparaît.
     *
     * @return string|null contenu PNG, null si l'image est illisible
     */
    public function screenLogo(string $contents): ?string
    {
        $image = $this->load($contents, self::SCREEN_SIZE);

        return $image ? $this->png($image) : null;
    }

    /**
     * Logo du ticket : noir pur ou blanc pur. Le seuil s'adapte au logo
     * (méthode d'Otsu) pour qu'un logo jaune ou clair reste imprimé.
     */
    public function ticketLogo(string $contents): ?string
    {
        $source = $this->load($contents, self::TICKET_SIZE);
        if (!$source) {
            return null;
        }

        $w = imagesx($source);
        $h = imagesy($source);
        $useAlpha = $this->isWhiteOnTransparent($source);

        $luma = [];
        $histogram = array_fill(0, 256, 0);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                [$r, $g, $b, $a] = $this->pixel($source, $x, $y);
                // Logo blanc prévu pour un fond sombre : sa forme, en noir.
                $value = $useAlpha
                    ? 255 * (1 - $a)
                    : (0.299 * $r + 0.587 * $g + 0.114 * $b) * $a + 255 * (1 - $a);
                $luma[] = $value = (int) round($value);
                $histogram[$value]++;
            }
        }

        $threshold = min(235, max(90, $this->otsu($histogram, $w * $h)));

        $ticket = imagecreate($w, $h); // palette de 2 couleurs : PNG de quelques Ko
        imagecolorallocate($ticket, 255, 255, 255);
        $black = imagecolorallocate($ticket, 0, 0, 0);
        foreach ($luma as $i => $value) {
            if ($value <= $threshold) {
                imagesetpixel($ticket, $i % $w, intdiv($i, $w), $black);
            }
        }

        return $this->png($ticket);
    }

    /** Part de noir du logo de ticket (0 à 1), pour repérer un mauvais rendu. */
    public function inkRatio(string $ticketPng): float
    {
        $image = imagecreatefromstring($ticketPng);
        $w = imagesx($image);
        $h = imagesy($image);
        $ink = 0;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $ink += $this->pixel($image, $x, $y)[0] < 128 ? 1 : 0;
            }
        }

        return $ink / ($w * $h);
    }

    /** Logo presque blanc sur fond transparent : invisible sur les écrans clairs. */
    public function isTooLight(string $contents): bool
    {
        $image = $this->load($contents, 200);

        return $image && $this->isWhiteOnTransparent($image);
    }

    /**
     * Couleur dominante du logo, en ignorant le blanc, le noir et les gris.
     * Null pour un logo sans couleur.
     */
    public function dominantColor(string $contents): ?string
    {
        $image = $this->load($contents, 160);
        if (!$image) {
            return null;
        }

        $bins = [];
        for ($y = 0; $y < imagesy($image); $y++) {
            for ($x = 0; $x < imagesx($image); $x++) {
                [$r, $g, $b, $a] = $this->pixel($image, $x, $y);
                $max = max($r, $g, $b);
                $delta = $max - min($r, $g, $b);
                $saturation = $max ? $delta / $max : 0;
                if ($a < 0.5 || $max < 50 || $saturation < 0.35) {
                    continue;
                }
                $hue = match ($max) {
                    $r      => fmod(($g - $b) / $delta + 6, 6),
                    $g      => ($b - $r) / $delta + 2,
                    default => ($r - $g) / $delta + 4,
                } * 60;
                // Secteurs de 20° centrés sur le rouge (0°), pour ne pas le couper en deux.
                $bin = (int) floor(fmod($hue + 10, 360) / 20);
                $weight = $saturation ** 2 * ($max / 255);
                $bins[$bin] ??= [0, 0, 0, 0];
                $bins[$bin][0] += $weight;
                $bins[$bin][1] += $r * $weight;
                $bins[$bin][2] += $g * $weight;
                $bins[$bin][3] += $b * $weight;
            }
        }

        if (!$bins) {
            return null;
        }
        usort($bins, fn ($a, $b) => $b[0] <=> $a[0]);
        [$total, $r, $g, $b] = $bins[0];

        return $this->hex([$r / $total, $g / $total, $b / $total]);
    }

    /**
     * Nuances 50 → 950 du thème, au format « R G B » attendu par les
     * variables CSS des caisses.
     *
     * La nuance 600 (boutons, liens) est la couleur choisie, assombrie si
     * besoin : le texte blanc posé dessus, comme le texte de cette couleur
     * posé sur fond clair, reste lisible quelle que soit la couleur.
     */
    public function palette(string $hex): array
    {
        $base = $this->rgb($hex);

        // Un peu au-delà du minimum : 600 sert aussi de texte sur la nuance 50.
        $main = $base;
        while ($this->contrastWithWhite($main) < self::MIN_CONTRAST + 0.7) {
            $main = $this->mix($main, [0, 0, 0], 0.03);
        }

        // 500 : un ton plus clair que 600, sans descendre sous le contraste minimal.
        $light = $main;
        for ($i = 0; $i < 6; $i++) {
            $next = $this->mix($light, [255, 255, 255], 0.03);
            if ($this->contrastWithWhite($next) < self::MIN_CONTRAST) {
                break;
            }
            $light = $next;
        }

        $white = [255, 255, 255];
        $black = [0, 0, 0];

        return array_map(fn ($c) => implode(' ', array_map(fn ($v) => (int) round($v), $c)), [
            '50'  => $this->mix($main, $white, 0.95),
            '100' => $this->mix($main, $white, 0.88),
            '200' => $this->mix($main, $white, 0.75),
            '300' => $this->mix($main, $white, 0.55),
            '400' => $this->mix($main, $white, 0.30),
            '500' => $light,
            '600' => $main,
            '700' => $this->mix($main, $black, 0.18),
            '800' => $this->mix($main, $black, 0.34),
            '900' => $this->mix($main, $black, 0.48),
            '950' => $this->mix($main, $black, 0.67),
        ]);
    }

    public static function dataUrl(string $png): string
    {
        return 'data:image/png;base64,' . base64_encode($png);
    }

    public static function fromDataUrl(string $dataUrl): string
    {
        return base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1));
    }

    // ── Images ──────────────────────────────────────────────────────────────

    /** Décode, retire les marges vides et réduit à $max pixels de côté. */
    private function load(string $contents, int $max): ?GdImage
    {
        $source = @imagecreatefromstring($contents);
        if (!$source) {
            return null;
        }
        imagepalettetotruecolor($source);

        // Première réduction avant toute lecture pixel par pixel. Volontairement
        // plus grande que $max : le détourage qui suit enlève souvent beaucoup.
        $source = $this->resize($source, 0, 0, imagesx($source), imagesy($source), $max * 2);
        [$x, $y, $w, $h] = $this->contentBox($source);

        return $this->resize($source, $x, $y, $w, $h, $max);
    }

    private function resize(GdImage $source, int $x, int $y, int $w, int $h, int $max): GdImage
    {
        $scale = min(1, $max / max($w, $h));
        $newW = max(1, (int) round($w * $scale));
        $newH = max(1, (int) round($h * $scale));

        $target = imagecreatetruecolor($newW, $newH);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, $x, $y, $newW, $newH, $w, $h);

        return $target;
    }

    /** Rectangle utile : ni transparent, ni blanc (sauf logo blanc sur transparent). */
    private function contentBox(GdImage $image): array
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $keepWhite = $this->isWhiteOnTransparent($image);
        $left = $w;
        $top = $h;
        $right = $bottom = -1;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                [$r, $g, $b, $a] = $this->pixel($image, $x, $y);
                if ($a < 0.1 || (!$keepWhite && min($r, $g, $b) > 245)) {
                    continue;
                }
                $left = min($left, $x);
                $right = max($right, $x);
                $top = min($top, $y);
                $bottom = max($bottom, $y);
            }
        }

        return $right < 0 ? [0, 0, $w, $h] : [$left, $top, $right - $left + 1, $bottom - $top + 1];
    }

    private function isWhiteOnTransparent(GdImage $image): bool
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $opaque = $light = $clear = 0;
        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                [$r, $g, $b, $a] = $this->pixel($image, $x, $y);
                if ($a < 0.5) {
                    $clear++;
                } else {
                    $opaque++;
                    $light += min($r, $g, $b) > 215 ? 1 : 0;
                }
            }
        }

        return $clear > 0 && $opaque > 0 && $light / $opaque > 0.9;
    }

    /** @return array{0:int,1:int,2:int,3:float} rouge, vert, bleu, opacité (0 à 1) */
    private function pixel(GdImage $image, int $x, int $y): array
    {
        $c = imagecolorat($image, $x, $y);
        if (!imageistruecolor($image)) {
            $c = imagecolorsforindex($image, $c);

            return [$c['red'], $c['green'], $c['blue'], 1 - $c['alpha'] / 127];
        }

        return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF, 1 - (($c >> 24) & 0x7F) / 127];
    }

    /** Seuil séparant au mieux le motif du fond. */
    private function otsu(array $histogram, int $total): int
    {
        $sum = 0;
        foreach ($histogram as $value => $count) {
            $sum += $value * $count;
        }

        $best = -1;
        $first = $last = 128;
        $darkCount = $darkSum = 0;
        foreach ($histogram as $value => $count) {
            $darkCount += $count;
            $darkSum += $value * $count;
            $lightCount = $total - $darkCount;
            if (!$darkCount || !$lightCount) {
                continue;
            }
            $gap = $darkSum / $darkCount - ($sum - $darkSum) / $lightCount;
            $variance = $darkCount * $lightCount * $gap ** 2;
            if ($variance > $best) {
                $best = $variance;
                $first = $last = $value;
            } elseif ($variance == $best) {
                $last = $value; // plateau (peu de couleurs) : on visera son milieu
            }
        }

        return intdiv($first + $last, 2);
    }

    private function png(GdImage $image): string
    {
        ob_start();
        imagepng($image, null, 9);

        return ob_get_clean();
    }

    // ── Couleurs ────────────────────────────────────────────────────────────

    private function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    private function hex(array $rgb): string
    {
        return vsprintf('#%02x%02x%02x', array_map(fn ($v) => (int) round($v), $rgb));
    }

    private function mix(array $color, array $with, float $amount): array
    {
        return array_map(fn ($a, $b) => $a + ($b - $a) * $amount, $color, $with);
    }

    private function contrastWithWhite(array $rgb): float
    {
        [$r, $g, $b] = array_map(function ($v) {
            $v /= 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05);
    }
}
