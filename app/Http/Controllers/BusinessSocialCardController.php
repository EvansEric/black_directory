<?php

namespace App\Http\Controllers;

use App\Models\Business;
use GdImage;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use RuntimeException;

class BusinessSocialCardController extends Controller
{
    public function __invoke(Business $business): Response
    {
        abort_unless($business->isPubliclyVisible(), 404);
        $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
        abort_unless(extension_loaded('gd') && function_exists('imagettftext') && is_readable($font), 503, 'Social-card rendering is unavailable.');

        $image = imagecreatetruecolor(1200, 630);
        if ($image === false) {
            throw new RuntimeException('Unable to allocate social-card image.');
        }
        $background = imagecolorallocate($image, 15, 23, 42);
        $white = imagecolorallocate($image, 248, 250, 252);
        $muted = imagecolorallocate($image, 203, 213, 225);
        $gold = imagecolorallocate($image, 245, 158, 11);
        if ($background === false || $white === false || $muted === false || $gold === false) {
            throw new RuntimeException('Unable to allocate social-card colors.');
        }
        imagefill($image, 0, 0, $background);
        imagefilledrectangle($image, 0, 0, 18, 630, $gold);
        $this->drawText($image, 'NOIR DIRECTORY', $font, 25, 80, 110, $gold, 1030);
        $this->drawText($image, $business->name, $font, 55, 80, 280, $white, 1030);
        $this->drawText($image, $business->category.' | '.$business->location, $font, 28, 80, 365, $muted, 1030);
        $this->drawText($image, 'Discover local Black-owned businesses', $font, 25, 80, 540, $gold, 1030);

        if (! ob_start()) {
            throw new RuntimeException('Unable to buffer social-card image.');
        }
        $written = imagepng($image);
        $content = ob_get_clean();
        if (! $written) {
            throw new RuntimeException('Unable to encode social-card image.');
        }

        return response($content)->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'public, max-age=300')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    private function drawText(GdImage $image, string $text, string $font, int $size, int $x, int $y, int $color, int $maxWidth): void
    {
        $text = Str::limit(preg_replace('/[\x00-\x1f\x7f]/u', ' ', $text) ?? '', 100);
        do {
            $bounds = imagettfbbox($size, 0, $font, $text);
            if ($bounds === false) {
                throw new RuntimeException('Unable to measure social-card text.');
            }
            if ($maxWidth >= $bounds[2] - $bounds[0]) {
                break;
            }
            $size--;
        } while ($size > 14);

        while ($maxWidth < $bounds[2] - $bounds[0] && mb_strlen($text) > 1) {
            $text = mb_substr($text, 0, -2).'…';
            $bounds = imagettfbbox($size, 0, $font, $text);
            if ($bounds === false) {
                throw new RuntimeException('Unable to measure social-card text.');
            }
        }
        if (imagettftext($image, $size, 0, $x, $y, $color, $font, $text) === false) {
            throw new RuntimeException('Unable to render social-card text.');
        }
    }
}
