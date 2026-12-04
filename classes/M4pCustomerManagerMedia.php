<?php

declare(strict_types=1);

/**
 * m4p_customermanager
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Account manager photos under img/m4p_customermanager/, one file per format of PS_IMAGE_FORMAT
 * (<name>.<format>).
 */
class M4pCustomerManagerMedia
{
    public const DIR = 'm4p_customermanager/';
    public const IMAGE_WIDTH = 320;
    public const IMAGE_MAX_BYTES = 8388608;

    /** @return string[] */
    public static function imageFormats(): array
    {
        $formats = array_filter(array_map('trim', explode(',', (string) Configuration::get('PS_IMAGE_FORMAT'))));
        $formats = array_values(array_intersect($formats, ['jpg', 'png', 'webp', 'avif']));

        return $formats ?: ['jpg'];
    }

    /**
     * Stores an image file; returns its base name, '' when it is not a usable image.
     */
    public static function storeImage(string $path): string
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $size = @getimagesize($path);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || !$size || filesize($path) > self::IMAGE_MAX_BYTES) {
            return '';
        }
        if (!self::ensureDir()) {
            return '';
        }
        $name = 'manager-' . bin2hex(random_bytes(6));
        $width = min((int) $size[0], self::IMAGE_WIDTH);
        $height = (int) round($size[1] * $width / max(1, (int) $size[0]));
        foreach (self::imageFormats() as $format) {
            if (!ImageManager::resize($path, self::path($name . '.' . $format), $width, $height, $format, true)) {
                self::delete($name);

                return '';
            }
        }

        return $name;
    }

    /** Removes every format of a stored photo. */
    public static function delete(string $name): void
    {
        if (!preg_match('/^manager-[0-9a-f]+$/', $name)) {
            return;
        }
        foreach (glob(self::path($name) . '.*') ?: [] as $file) {
            unlink($file);
        }
    }

    /** Removes all photos; used on uninstall. */
    public static function deleteAll(): void
    {
        foreach (glob(self::path('manager-*')) ?: [] as $file) {
            unlink($file);
        }
    }

    /**
     * URLs of a stored photo: 'src' for <img> (JPG or PNG) and 'formats' => [format => url] for <source>.
     *
     * @return array<string, mixed>
     */
    public static function imageSources(string $name): array
    {
        if ($name === '') {
            return [];
        }
        $formats = [];
        foreach (self::imageFormats() as $format) {
            if (is_file(self::path($name . '.' . $format))) {
                $formats[$format] = self::url($name . '.' . $format);
            }
        }
        if ($formats === []) {
            return [];
        }
        $src = $formats['jpg'] ?? $formats['png'] ?? reset($formats);
        unset($formats['jpg'], $formats['png']);

        return ['src' => $src, 'formats' => $formats];
    }

    private static function url(string $file): string
    {
        return _PS_IMG_ . self::DIR . $file;
    }

    private static function path(string $file): string
    {
        return _PS_IMG_DIR_ . self::DIR . $file;
    }

    private static function ensureDir(): bool
    {
        $dir = _PS_IMG_DIR_ . self::DIR;
        if (is_dir($dir)) {
            return true;
        }
        if (!mkdir($dir, 0755, true)) {
            return false;
        }
        $guard = _PS_IMG_DIR_ . 'index.php';
        if (is_file($guard)) {
            copy($guard, $dir . 'index.php');
        }

        return true;
    }
}
