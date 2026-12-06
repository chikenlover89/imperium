<?php

namespace App\Services;

use GdImage;
use RuntimeException;

/**
 * Reads a round dial gauge from a fixed-camera photo (PHP + GD).
 *
 * The camera is fixed, so the gauge centre and the MIN / MAX scale marks are
 * calibrated once (pixel coordinates). Rays are cast from the centre across the
 * scale and the angle that looks most like the needle (darkest, or reddest)
 * is converted into a value.
 */
class GaugeReader
{
    /**
     * @param array $cfg center, min_point, max_point, min_value, max_value, clockwise,
     *                   r_inner, r_outer, needle ('dark'|'red'), step_deg, decimals
     * @return array{value: float, angle: float, contrast: float, debug: ?string}
     */
    public function read(string $imageData, array $cfg, bool $debug = false): array
    {
        $img = @imagecreatefromstring($imageData);
        if (! $img) {
            throw new RuntimeException('Not an image');
        }
        $w = imagesx($img);
        $h = imagesy($img);

        [$cx, $cy] = $cfg['center'];
        $radius = hypot($cfg['min_point'][0] - $cx, $cfg['min_point'][1] - $cy);
        $aMin   = $this->angleOf($cfg['center'], $cfg['min_point']);
        $aMax   = $this->angleOf($cfg['center'], $cfg['max_point']);

        // Sweep from min to max in the needle's direction of travel
        $sweep = $cfg['clockwise'] ? fmod($aMax - $aMin + 360, 360) : fmod($aMin - $aMax + 360, 360);
        if ($sweep < 1) $sweep = 360;
        $dir = $cfg['clockwise'] ? 1 : -1;

        $r0 = $radius * $cfg['r_inner'];
        $r1 = $radius * $cfg['r_outer'];

        // Score every angle along the scale
        $scores = [];
        for ($t = 0.0; $t <= $sweep; $t += $cfg['step_deg']) {
            $a   = deg2rad($aMin + $dir * $t);
            $sum = 0;
            $n   = 0;
            for ($r = $r0; $r <= $r1; $r += 1.0) {
                $x = (int) round($cx + $r * sin($a));
                $y = (int) round($cy - $r * cos($a));
                if ($x < 0 || $y < 0 || $x >= $w || $y >= $h) continue;
                $sum += $this->pixelScore($img, $x, $y, $cfg['needle']);
                $n++;
            }
            $scores[] = [$t, $n ? $sum / $n : 0];
        }

        // Light smoothing over neighbouring angles, then take the best
        $best      = 0.0;
        $bestScore = -1;
        $k         = 2;
        $cnt       = count($scores);
        for ($i = 0; $i < $cnt; $i++) {
            $s = 0;
            $m = 0;
            for ($j = max(0, $i - $k); $j <= min($cnt - 1, $i + $k); $j++) {
                $s += $scores[$j][1];
                $m++;
            }
            $s /= $m;
            if ($s > $bestScore) {
                $bestScore = $s;
                $best      = $scores[$i][0];
            }
        }

        // Confidence: how much the needle stands out from the average ray
        $avg      = array_sum(array_column($scores, 1)) / max(1, $cnt);
        $contrast = $bestScore - $avg;

        $value = $cfg['min_value'] + ($best / $sweep) * ($cfg['max_value'] - $cfg['min_value']);
        $angle = fmod($aMin + $dir * $best + 360, 360);

        $debugJpeg = $debug ? $this->drawDebug($img, $cfg, $radius, $r0, $r1, $angle, $value) : null;
        imagedestroy($img);

        return [
            'value'    => round($value, $cfg['decimals']),
            'angle'    => round($angle, 1),
            'contrast' => round($contrast, 1),
            'debug'    => $debugJpeg,
        ];
    }

    /** Angle in degrees, clockwise from 12 o'clock, 0..360 */
    private function angleOf(array $c, array $p): float
    {
        $a = rad2deg(atan2($p[0] - $c[0], $c[1] - $p[1]));
        return fmod($a + 360.0, 360.0);
    }

    private function pixelScore(GdImage $img, int $x, int $y, string $mode): float
    {
        $rgb = imagecolorat($img, $x, $y);
        $r   = ($rgb >> 16) & 0xFF;
        $g   = ($rgb >> 8) & 0xFF;
        $b   = $rgb & 0xFF;

        if ($mode === 'red') {
            return max(0, $r - ($g + $b) / 2);
        }
        return 255 - (0.299 * $r + 0.587 * $g + 0.114 * $b); // darkness
    }

    /**
     * Draw scan rings, calibration marks and the detected needle, cropped around the gauge.
     */
    private function drawDebug(GdImage $img, array $cfg, float $radius, float $r0, float $r1, float $angle, float $value): string
    {
        [$cx, $cy] = $cfg['center'];
        $green = imagecolorallocate($img, 0, 255, 0);
        $blue  = imagecolorallocate($img, 0, 128, 255);
        $red   = imagecolorallocate($img, 255, 0, 0);

        imagesetthickness($img, 1);
        imagearc($img, $cx, $cy, (int) (2 * $r0), (int) (2 * $r0), 0, 360, $blue);
        imagearc($img, $cx, $cy, (int) (2 * $r1), (int) (2 * $r1), 0, 360, $blue);
        foreach ([$cfg['min_point'], $cfg['max_point']] as $p) {
            imagefilledellipse($img, $p[0], $p[1], 4, 4, $green);
        }
        $ar = deg2rad($angle);
        imageline($img, $cx, $cy, (int) ($cx + $radius * sin($ar)), (int) ($cy - $radius * cos($ar)), $red);

        // Crop to a square around the gauge so the dashboard thumbnail is readable
        $half = (int) ceil($radius * 1.6);
        $x0   = max(0, $cx - $half);
        $y0   = max(0, $cy - $half);
        $size = min(2 * $half, imagesx($img) - $x0, imagesy($img) - $y0);
        $crop = imagecrop($img, ['x' => $x0, 'y' => $y0, 'width' => $size, 'height' => $size]) ?: $img;
        imagestring($crop, 3, 3, 3, sprintf('%.1f', $value), $red);

        ob_start();
        imagejpeg($crop, null, 90);
        $jpeg = ob_get_clean();

        if ($crop !== $img) {
            imagedestroy($crop);
        }
        return $jpeg;
    }
}
