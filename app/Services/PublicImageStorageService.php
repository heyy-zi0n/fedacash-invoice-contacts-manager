<?php

namespace App\Services;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PublicImageStorageService
{
    public const MAX_DIMENSION = 10000;

    public function __construct(
        private readonly SvgSanitizerService $svgSanitizer
    ) {}

    /**
     * Centralized first-stage Laravel validation rules for company logo and contact profile image uploads.
     *
     * @return list<string>
     */
    public static function validationRules(bool $required = true): array
    {
        return [
            $required ? 'required' : 'nullable',
            'file',
            'max:2048',
            'extensions:jpg,jpeg,png,svg',
            'mimetypes:image/jpeg,image/png,image/svg+xml,image/svg,text/xml,application/xml,text/plain',
        ];
    }

    /**
     * Validate actual file content (JPG, PNG, or sanitized SVG) and store the new file on the public disk
     * BEFORE starting the database transaction.
     *
     * Inside the database transaction, the caller callback locks the target row with lockForUpdate(),
     * reads the authoritative previous image path from the locked row, updates the database reference
     * to the new path, and returns the previous image path.
     *
     * If the transaction fails, the newly stored file is immediately deleted and the exception is rethrown.
     * Only after the transaction commits is the superseded file deleted (non-fatally).
     *
     * @param  Closure(string): (?string)  $transactionalPersistCallback
     * @throws ValidationException
     * @throws Throwable
     */
    public function storeAndReplace(
        UploadedFile $file,
        string $directory,
        string $fieldName,
        Closure $transactionalPersistCallback
    ): string {
        $newPath = $this->validateAndStore($file, $directory, $fieldName);

        try {
            /** @var ?string $previousPath */
            $previousPath = DB::transaction(function () use ($transactionalPersistCallback, $newPath): ?string {
                return $transactionalPersistCallback($newPath);
            });
        } catch (Throwable $exception) {
            $this->deleteFile($newPath);

            throw $exception;
        }

        if (is_string($previousPath) && $previousPath !== '' && $previousPath !== $newPath) {
            $this->deleteFile($previousPath);
        }

        return $newPath;
    }

    /**
     * Delete a stored file from the public disk non-fatally.
     * Filesystem exceptions are caught and logged as warnings so a cleanup error never fails
     * an HTTP request after its database transaction has already committed.
     */
    public function deleteFile(?string $storagePath): void
    {
        if (! is_string($storagePath) || trim($storagePath) === '') {
            return;
        }

        try {
            Storage::disk('public')->delete($storagePath);
        } catch (Throwable $exception) {
            Log::warning('Failed to delete obsolete public storage file.', [
                'path' => $storagePath,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Build a root-relative public URL for a stored file path.
     */
    public static function toRelativeUrl(?string $storagePath): ?string
    {
        if (! is_string($storagePath) || trim($storagePath) === '') {
            return null;
        }

        return '/storage/'.ltrim($storagePath, '/');
    }

    /**
     * Perform deep content validation on an UploadedFile and store it with a server-generated ULID filename.
     *
     * @throws ValidationException
     */
    public function validateAndStore(UploadedFile $file, string $directory, string $fieldName): string
    {
        $realPath = $file->getRealPath();

        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            $this->fail($fieldName, 'The uploaded image file could not be read.');
        }

        $detectedMime = strtolower((string) $file->getMimeType());
        $clientExtension = strtolower($file->getClientOriginalExtension());
        $targetDirectory = trim($directory, '/');
        $baseName = strtolower((string) Str::ulid());

        // Determine if file is SVG vs Raster (JPG/PNG)
        $isSvgCandidate = (in_array($detectedMime, ['image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain'], true)
            && $clientExtension === 'svg')
            || in_array($detectedMime, ['image/svg+xml', 'image/svg'], true);

        if ($isSvgCandidate) {
            $rawContent = (string) file_get_contents($realPath);
            $sanitizedSvg = $this->svgSanitizer->sanitize($rawContent, $fieldName);
            $relativePath = "{$targetDirectory}/{$baseName}.svg";

            $stored = Storage::disk('public')->put($relativePath, $sanitizedSvg);
            if (! $stored) {
                $this->fail($fieldName, 'Failed to store the validated SVG image.');
            }

            return $relativePath;
        }

        if (! in_array($detectedMime, ['image/jpeg', 'image/png'], true)) {
            $this->fail($fieldName, 'The uploaded file must be a valid JPG, PNG, or SVG image.');
        }

        $imageInfo = @getimagesize($realPath);

        if (! is_array($imageInfo) || count($imageInfo) < 3) {
            $this->fail($fieldName, 'The uploaded file is not a valid raster image.');
        }

        [$width, $height, $imageType] = $imageInfo;

        if ($width <= 0 || $height <= 0 || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            $this->fail($fieldName, 'The uploaded image has invalid dimensions.');
        }

        $extension = match ($imageType) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            default => null,
        };

        if ($extension === null) {
            $this->fail($fieldName, 'The uploaded image content does not match a valid JPG or PNG file.');
        }

        $relativePath = "{$targetDirectory}/{$baseName}.{$extension}";
        $rawBytes = (string) file_get_contents($realPath);

        $stored = Storage::disk('public')->put($relativePath, $rawBytes);
        if (! $stored) {
            $this->fail($fieldName, 'Failed to store the uploaded image.');
        }

        return $relativePath;
    }

    /**
     * Throw a standardized Laravel ValidationException for the given upload field.
     *
     * @throws ValidationException
     */
    private function fail(string $fieldName, string $message): never
    {
        throw ValidationException::withMessages([
            $fieldName => [$message],
        ]);
    }
}
