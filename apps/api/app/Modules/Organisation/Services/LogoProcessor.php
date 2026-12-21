<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Support\Http\ProblemException;
use GdImage;

/**
 * Turns an uploaded logo into a clean PNG (ADR-0018): only PNG, JPEG or WebP
 * are accepted; the image is decoded and redrawn, so metadata and anything
 * hidden in the file are dropped; it is scaled to fit the maximum size.
 */
final class LogoProcessor
{
    /** Refuse images that would take too much memory to decode. */
    private const MAX_SOURCE_PIXELS = 4000 * 4000;

    private const ALLOWED = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP];

    /** @return string PNG bytes */
    public function process(string $path, int $maxPx): string
    {
        $info = @getimagesize($path);
        if ($info === false || ! in_array($info[2], self::ALLOWED, true)) {
            throw self::invalid('Upload a PNG, JPEG or WebP image.');
        }

        [$width, $height] = [$info[0], $info[1]];
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_SOURCE_PIXELS) {
            throw self::invalid('That image is too large. Use one under 4000 × 4000 pixels.');
        }

        $source = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            default => @imagecreatefromwebp($path),
        };
        if (! $source instanceof GdImage) {
            throw self::invalid('We couldn’t read that image. Try saving it again as PNG.');
        }

        $scale = min(1, $maxPx / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        if ($transparent !== false) {
            imagefill($canvas, 0, 0, $transparent);
        }
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagepng($canvas, null, 9);
        $png = (string) ob_get_clean();

        return $png;
    }

    private static function invalid(string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => ['logo' => [$message]]]);
    }
}
