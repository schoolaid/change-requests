<?php

namespace Said\ChangeRequests\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Adjuntos de un ticket (imágenes o PDF; el campo se sigue llamando `images`). La BD guarda paths
 * bajo `images.path` del disco; la API devuelve URLs temporales. El disco se lee de la config en
 * cada llamada: los hosts corren Octane.
 */
class ImageStorage
{
    /**
     * Extensiones aceptadas, según el contenido del archivo (regla `mimes`). El orden sale en el
     * mensaje de error.
     */
    public const MIMES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    /** Tamaño máximo de cada archivo, en kilobytes. */
    public const MAX_KILOBYTES = 5120;

    public static function enabled(): bool
    {
        return self::diskName() !== '';
    }

    public static function maxFiles(): int
    {
        return (int) config('change-requests.images.max', 5);
    }

    /**
     * `putFile` nombra el archivo con `hashName()`, que toma la extensión del MIME del contenido:
     * un PDF queda `<hash>.pdf`, y la URL temporal conserva esa extensión.
     *
     * @param array<int, UploadedFile> $files
     * @return list<string>
     */
    public static function store(array $files): array
    {
        if ($files === [] || ! self::enabled()) {
            return [];
        }

        $paths = [];

        try {
            foreach ($files as $file) {
                $paths[] = (string) Storage::disk(self::diskName())->putFile(self::directory(), $file);
            }
        } catch (\Throwable $e) {
            self::delete($paths);

            throw $e;
        }

        return $paths;
    }

    /**
     * @param array<int, string> $paths
     */
    public static function delete(array $paths): void
    {
        if ($paths === [] || ! self::enabled()) {
            return;
        }

        Storage::disk(self::diskName())->delete($paths);
    }

    /**
     * @param array<int, string>|null $paths
     * @return list<string>
     */
    public static function temporaryUrls(?array $paths): array
    {
        if ($paths === null || $paths === [] || ! self::enabled()) {
            return [];
        }

        $expires = now()->addMinutes((int) config('change-requests.images.url_minutes', 30));
        $disk = Storage::disk(self::diskName());

        return array_values(array_map(fn (string $path): string => $disk->temporaryUrl($path, $expires), $paths));
    }

    private static function diskName(): string
    {
        return trim((string) config('change-requests.images.disk'));
    }

    private static function directory(): string
    {
        return trim((string) config('change-requests.images.path', 'uploads/change-requests'), '/');
    }
}
