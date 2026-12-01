<?php

namespace App\Services\Photos;

use App\Exceptions\InvalidImageException;
use finfo;
use GdImage;

/**
 * Decodes an untrusted upload and re-encodes it as a clean JPEG.
 *
 * Re-encoding from decoded pixels drops EXIF/GPS metadata and any trailing
 * payload, so nothing from the original file container is ever stored.
 */
class ImageNormalizer
{
    private const array ALLOWED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function normalize(string $bytes): NormalizedImage
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';

        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw new InvalidImageException('Only JPEG, PNG and WebP images are supported.');
        }

        $info = @getimagesizefromstring($bytes);

        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new InvalidImageException('The image could not be read. It may be corrupted.');
        }

        [$width, $height] = $info;
        $min = (int) config('facematch.photos.min_dimension');
        $max = (int) config('facematch.photos.max_dimension');

        if (min($width, $height) < $min) {
            throw new InvalidImageException("The image is too small. The shortest side must be at least {$min} pixels.");
        }

        if (max($width, $height) > $max) {
            throw new InvalidImageException("The image is too large. The longest side must be at most {$max} pixels.");
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw new InvalidImageException('The image could not be read. It may be corrupted.');
        }

        $image = $this->applyOrientation($image, $mime === 'image/jpeg' ? $this->orientation($bytes) : 1);
        $normalized = $this->resize($image, (int) config('facematch.photos.normalized_max_side'));
        $thumbnail = $this->resize($normalized, (int) config('facematch.photos.thumbnail_size'));

        return new NormalizedImage(
            bytes: $this->encode($normalized, 90),
            thumbnailBytes: $this->encode($thumbnail, 82),
            width: imagesx($normalized),
            height: imagesy($normalized),
        );
    }

    private function orientation(string $bytes): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));

        return is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    }

    private function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            $image = $rotated instanceof GdImage ? $rotated : $image;
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    /**
     * Fit the image within a square of the given side, flattened onto white.
     */
    private function resize(GdImage $image, int $maxSide): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxSide / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $canvas;
    }

    private function encode(GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }
}
