<?php

declare(strict_types=1);

namespace App\Services;

use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class SecureFileUploadService
{
    private string $disk;

    private string $baseFolder;

    public function __construct()
    {
        $this->disk = (string) config('media.disk', 'public');
        $this->baseFolder = trim((string) config('media.base_folder', 'uploads'), '/');
    }

    /**
     * Store an uploaded file securely.
     *
     * @return array{
     *     path: string,
     *     url: string,
     *     mime: string,
     *     size: int
     * }
     *
     * @throws Exception
     */
    public function store(UploadedFile $file, string $folder): array
    {
        $this->validateUpload($file);

        $safeFolder = $this->sanitizeFolderPath($folder);

        $this->assertFolderAllowed($safeFolder);

        $safeFileName = $this->generateSafeFileName($file);

        $path = $this->joinPaths(
            $this->baseFolder,
            $safeFolder,
            $safeFileName
        );

        $mime = $this->detectRealMimeType($file);

        $stream = fopen($file->getRealPath(), 'rb');

        if ($stream === false) {
            throw new Exception('Could not open uploaded file.');
        }

        try {
            Storage::disk($this->disk)->put($path, $stream, [
                'ContentType' => $mime,
                'CacheControl' => 'public, max-age=31536000',
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return [
            'path' => $path,
            'url' => Storage::disk($this->disk)->url($path),
            'mime' => $mime,
            'size' => (int) $file->getSize(),
        ];
    }

    /**
     * Validate uploaded file using size, extension, and real MIME type.
     *
     * @throws Exception
     */
    private function validateUpload(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw new Exception('Invalid uploaded file.');
        }

        $maxSizeKb = (int) config('media.max_upload_size_kb', 5120);

        if ($maxSizeKb > 0 && ceil($file->getSize() / 1024) > $maxSizeKb) {
            throw new Exception("File is too large. Maximum allowed size is {$maxSizeKb} KB.");
        }

        $extension = strtolower((string) $file->getClientOriginalExtension());

        if ($extension === '') {
            throw new Exception('File extension is missing.');
        }

        $allowedExtensions = (array) config('media.allowed_extensions', []);

        if (! in_array($extension, $allowedExtensions, true)) {
            throw new Exception("File extension '.{$extension}' is not allowed.");
        }

        $disallowedExtensions = (array) config('media.disallowed_extensions', []);

        if (in_array($extension, $disallowedExtensions, true)) {
            throw new Exception("File extension '.{$extension}' is forbidden.");
        }

        $mime = $this->detectRealMimeType($file);

        $allowedMimes = (array) config('media.allowed_mime_types', []);

        if (! in_array($mime, $allowedMimes, true)) {
            throw new Exception("File MIME type '{$mime}' is not allowed.");
        }

        if ($mime === 'image/svg+xml' || $extension === 'svg') {
            throw new Exception('SVG files are not allowed.');
        }
    }

    /**
     * Detect real MIME type from file content, not from client headers.
     *
     * @throws Exception
     */
    private function detectRealMimeType(UploadedFile $file): string
    {
        $path = $file->getRealPath();

        if (! is_string($path) || ! is_file($path)) {
            throw new Exception('Uploaded file path is invalid.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        $mime = $finfo->file($path);

        if (! is_string($mime) || $mime === '') {
            throw new Exception('Could not detect file MIME type.');
        }

        return $mime;
    }

    /**
     * Normalize folder path and remove traversal segments.
     */
    private function sanitizeFolderPath(string $folder): string
    {
        $folder = trim($folder, "/\\ \t\n\r\0\x0B");

        $folder = str_replace('\\', '/', $folder);

        $segments = explode('/', $folder);

        $safeSegments = [];

        foreach ($segments as $segment) {
            $segment = trim($segment);

            if ($segment === '' || $segment === '.' || $segment === '..') {
                continue;
            }

            $safeSegments[] = $segment;
        }

        return implode('/', $safeSegments);
    }

    /**
     * Allow uploads only to configured folders.
     *
     * @throws Exception
     */
    private function assertFolderAllowed(string $folder): void
    {
        $allowedFolders = (array) config('media.allowed_folders', []);

        foreach ($allowedFolders as $allowedFolder) {
            $pattern = $this->convertFolderPatternToRegex((string) $allowedFolder);

            if (preg_match($pattern, $folder) === 1) {
                return;
            }
        }

        throw new Exception("Upload folder '{$folder}' is not allowed.");
    }

    /**
     * Convert folder pattern like products/{id} to regex.
     */
    private function convertFolderPatternToRegex(string $pattern): string
    {
        $pattern = $this->sanitizeFolderPath($pattern);

        $escaped = preg_quote($pattern, '#');

        $regex = preg_replace('#\\\{[^}]+\\\}#', '[0-9]+', $escaped);

        return '#^'.$regex.'$#';
    }

    /**
     * Generate random filename to prevent dangerous original names.
     */
    private function generateSafeFileName(UploadedFile $file): string
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());

        return Str::uuid()->toString().'.'.$extension;
    }

    /**
     * Join paths safely.
     */
    private function joinPaths(string ...$parts): string
    {
        return collect($parts)
            ->map(fn (string $part) => trim($part, '/\\'))
            ->filter()
            ->implode('/');
    }
}
