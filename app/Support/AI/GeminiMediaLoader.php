<?php

declare(strict_types=1);

namespace App\Support\AI;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Cargador seguro de medios visuales (imágenes y PDF) confinado a `Storage::disk('private')`
 * sin SSRF ni LFI, reutilizado por `GeminiService::analyzeImage()`.
 */
final class GeminiMediaLoader
{
    /**
     * @return array{base64: string, mime_type: string}|null
     *
     * @throws InvalidArgumentException
     */
    public static function prepareImageData(string $imagePath): ?array
    {
        $trimmed = trim($imagePath);

        if (preg_match('/^data:(image\/(?:jpeg|jpg|png|webp|gif)|application\/pdf);base64,([A-Za-z0-9+\/=\r\n]+)$/', $trimmed, $matches) === 1) {
            return [
                'base64' => preg_replace('/\s+/', '', $matches[2]) ?? $matches[2],
                'mime_type' => $matches[1],
            ];
        }

        if (
            $trimmed === ''
            || str_contains($trimmed, "\0")
            || str_contains($trimmed, '://')
            || filter_var($trimmed, FILTER_VALIDATE_URL) !== false
            || str_starts_with($trimmed, '/')
            || str_starts_with($trimmed, '\\')
            || preg_match('/^[a-zA-Z]:/', $trimmed) === 1
            || str_contains($trimmed, '..')
            || str_contains($trimmed, '\\')
        ) {
            throw new InvalidArgumentException(
                'Origen de imagen no permitido: se prohíben URLs remotas, rutas absolutas y secuencias de traversal.'
            );
        }

        $disk = Storage::disk('private');
        $privateRoot = realpath($disk->path(''));

        if ($privateRoot === false || ! $disk->exists($trimmed)) {
            throw new InvalidArgumentException('El archivo de imagen no existe en el almacenamiento privado.');
        }

        $resolvedPath = realpath($disk->path($trimmed));
        $normalizedRoot = rtrim($privateRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        if ($resolvedPath === false || ! str_starts_with($resolvedPath, $normalizedRoot) || ! is_file($resolvedPath)) {
            throw new InvalidArgumentException('Acceso denegado fuera del almacenamiento privado.');
        }

        $mimeType = mime_content_type($resolvedPath) ?: '';
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];
        if (! in_array($mimeType, $allowedMimes, true)) {
            throw new InvalidArgumentException("Tipo MIME no permitido para análisis visual: {$mimeType}.");
        }

        if ($mimeType === 'application/pdf') {
            return self::convertPdfToImage($resolvedPath);
        }

        $content = file_get_contents($resolvedPath);
        if ($content === false) {
            return null;
        }

        return [
            'base64' => base64_encode($content),
            'mime_type' => $mimeType,
        ];
    }

    /**
     * @return array{base64: string, mime_type: string}|null
     */
    public static function convertPdfToImage(string $pdfPath): ?array
    {
        if (! extension_loaded('imagick')) {
            Log::warning('Imagick extension not available for PDF conversion');

            return null;
        }

        try {
            $imagick = new \Imagick();
            $imagick->setResolution(150, 150);
            $imagick->readImage($pdfPath . '[0]');
            $imagick->setImageFormat('png');

            $imageData = $imagick->getImageBlob();
            $imagick->destroy();

            return [
                'base64' => base64_encode($imageData),
                'mime_type' => 'image/png',
            ];
        } catch (\Exception $e) {
            Log::error('Error converting PDF to image', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
