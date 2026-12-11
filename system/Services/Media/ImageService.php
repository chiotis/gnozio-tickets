<?php

declare(strict_types=1);

namespace App\Services\Media;

/**
 * Stores uploaded images: checks they really are images, re-encodes them (which drops any
 * hidden payload and metadata), fixes phone rotation, and writes size variants:
 *   name.jpg (max 2400 px), name-480.jpg, name-960.jpg, name-1600.jpg, name-og.jpg (1200×630 crop).
 * PNGs stay PNG (logos with transparency); everything else becomes JPEG.
 * Uses GD, or Imagick when GD is missing.
 */
final class ImageService
{
    public const MAX_BYTES = 12 * 1024 * 1024;
    public const MAX_PIXELS = 40_000_000;
    public const WIDTHS = [480, 960, 1600];
    private const MAX_WIDTH = 2400;

    /** Store an image file into $dir. Returns the stored file name. Throws on invalid input. */
    public static function store(string $source, string $dir): string
    {
        if (!is_file($source) || filesize($source) > self::MAX_BYTES) {
            throw new ImageException('image.too_large');
        }
        $info = @getimagesize($source);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            throw new ImageException('image.not_image');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new ImageException('image.too_large');
        }
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
        $ext = $info[2] === IMAGETYPE_PNG ? 'png' : 'jpg';
        $name = 'img-' . bin2hex(random_bytes(5));

        if (extension_loaded('gd')) {
            self::withGd($source, $info[2], $dir . '/' . $name, $ext);
        } elseif (extension_loaded('imagick')) {
            self::withImagick($source, $dir . '/' . $name, $ext);
        } else {
            throw new \RuntimeException('GD or Imagick is required for images');
        }
        return $name . '.' . $ext;
    }

    /** Delete an image and its variants. */
    public static function delete(string $dir, string $file): void
    {
        if (!preg_match('/^img-[a-f0-9]{10}\.(jpg|png)$/', $file)) {
            return;
        }
        [$base, $ext] = explode('.', $file);
        foreach (array_merge([''], array_map(static fn ($w) => '-' . $w, self::WIDTHS), ['-og']) as $suffix) {
            @unlink($dir . '/' . $base . $suffix . '.' . $ext);
        }
    }

    private static function withGd(string $source, int $type, string $base, string $ext): void
    {
        $img = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
            IMAGETYPE_GIF => @imagecreatefromgif($source),
            default => false,
        };
        if ($img === false) {
            throw new ImageException('image.not_image');
        }
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($source);
            $orientation = is_array($exif) && isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
            $rotated = match ($orientation) {
                3 => imagerotate($img, 180, 0),
                6 => imagerotate($img, -90, 0),
                8 => imagerotate($img, 90, 0),
                default => null,
            };
            if ($rotated) {
                $img = $rotated;
            }
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $save = static function (\GdImage $im, string $path) use ($ext): void {
            if ($ext === 'png') {
                imagesavealpha($im, true);
                imagepng($im, $path, 7);
            } else {
                imageinterlace($im, true);
                imagejpeg($im, $path, 82);
            }
        };
        $resize = static function (int $tw, int $th, int $sx, int $sy, int $sw, int $sh) use ($img, $ext): \GdImage {
            $out = imagecreatetruecolor($tw, $th);
            if ($ext === 'png') {
                imagealphablending($out, false);
                imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
            } else {
                imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
            }
            imagecopyresampled($out, $img, 0, 0, $sx, $sy, $tw, $th, $sw, $sh);
            return $out;
        };

        foreach ([0 => self::MAX_WIDTH] + array_combine(self::WIDTHS, self::WIDTHS) as $suffix => $target) {
            $tw = min($w, $target);
            $th = max(1, (int) round($h * $tw / $w));
            $save($resize($tw, $th, 0, 0, $w, $h), $base . ($suffix ? '-' . $suffix : '') . '.' . $ext);
        }
        [$sx, $sy, $sw, $sh] = self::coverCrop($w, $h, 1200, 630);
        $save($resize(1200, 630, $sx, $sy, $sw, $sh), $base . '-og.' . $ext);
    }

    private static function withImagick(string $source, string $base, string $ext): void
    {
        $img = new \Imagick($source);
        $img->setImageIndex(0);
        if (method_exists($img, 'autoOrient')) {
            $img->autoOrient();
        }
        $img->stripImage();
        $img->setImageFormat($ext === 'png' ? 'png' : 'jpeg');
        $img->setImageCompressionQuality(82);
        $w = $img->getImageWidth();
        foreach ([0 => self::MAX_WIDTH] + array_combine(self::WIDTHS, self::WIDTHS) as $suffix => $target) {
            $copy = clone $img;
            $copy->thumbnailImage(min($w, $target), 0);
            $copy->writeImage($base . ($suffix ? '-' . $suffix : '') . '.' . $ext);
        }
        $og = clone $img;
        $og->cropThumbnailImage(1200, 630);
        $og->writeImage($base . '-og.' . $ext);
    }

    /** Source rectangle [x, y, w, h] that fills a target ratio, centred. */
    public static function coverCrop(int $w, int $h, int $tw, int $th): array
    {
        $ratio = $tw / $th;
        if ($w / $h > $ratio) {
            $sw = (int) round($h * $ratio);
            return [(int) (($w - $sw) / 2), 0, $sw, $h];
        }
        $sh = (int) round($w / $ratio);
        return [0, (int) (($h - $sh) / 2), $w, $sh];
    }
}
