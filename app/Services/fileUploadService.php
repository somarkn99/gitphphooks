<?php

namespace App\Services;

use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final class fileUploadService
{
    private string $disk;

    private string $baseFolder;

    public function __construct()
    {
        $this->disk = config('media.disk');
        $this->baseFolder = config('media.base_folder');
    }

    public function store(UploadedFile $file, string $folder): array
    {
        $this->validateUpload($file);

        $safeFolder = $this->sanitizeFolderPath($folder);

        $this->assertFolderAllowed($safeFolder);

        $safeFileName = $this->generateSafeFileName($file); // shell.php.png

        $path = $this->joinPaths(
            $this->baseFolder,
            $safeFolder,
            $safeFileName
        ); // upload/products/1/uuid.jpeg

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
            Log::warning('Disallowed extension detected', [
                'ip' => $request->ip(),
                'user_id' => Auth::id(),
                'requested_folder' => $folder,
                'filename' => $file->getClientOriginalName(),
                'extension' => $extension,
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize(),
                'user_agent' => $request->userAgent(),
            ]);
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

        $this->validateImageDimensionsIfImage($file, $mime); // Image Bomb
    }

    private function detectRealMimeType(UploadedFile $file): string
    {
        $path = $file->getRealPath();

        if (! is_string($path) || ! is_file($path)) {
            throw new Exception('Uploaded file path is invalid.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE); // Polyglot Files

        $mime = $finfo->file($path);

        if (! is_string($mime) || $mime === '') {
            throw new Exception('Could not detect file MIME type.');
        }

        return $mime;
    }

    private function validateImageDimensionsIfImage(UploadedFile $file, string $mime): void
    {
        if (! str_starts_with($mime, 'image/')) {
            return;
        }

        $path = $file->getRealPath();

        if (! is_string($path)) {
            throw new Exception('Invalid image path.');
        }

        $dimensions = @getimagesize($path);

        if ($dimensions === false) {
            throw new Exception('Invalid image file.');
        }

        [$width, $height] = $dimensions;

        $pixels = $width * $height;

        $maxPixels = (int) config('media.max_image_pixels', 30000);

        if ($pixels > $maxPixels) {
            throw new Exception("Image dimensions are too large. Pixels: {$pixels}.");
        }
    }

    // ../../../etc/passwd
    // etc/passwd
    private function sanitizeFolderPath(string $folder): string
    {
        $folder = trim($folder, "/\\ \t\n\r\0\x0B"); // remove whitespace characters

        $folder = str_replace('\\', '/', $folder); // replace backslashes with forward slashes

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

    private function assertFolderAllowed(string $folder): void
    {
        $allowedFolders = (array) config('media.allowed_folders', []); // product/1 prodcuts/test admin/secret

        foreach ($allowedFolders as $allowedFolder) {
            $pattern = $this->convertFolderPatternToRegex((string) $allowedFolder);

            if (preg_match($pattern, $folder) === 1) {
                return;
            }
        }

        throw new Exception("Upload folder '{$folder}' is not allowed.");
    }

    private function convertFolderPatternToRegex(string $pattern): string
    {
        $pattern = $this->sanitizeFolderPath($pattern);

        $escaped = preg_quote($pattern, '#');

        $regex = preg_replace('#\\\{[^}]+\\\}#', '[0-9]+', $escaped);

        return '#^'.$regex.'$#';
    }

    private function generateSafeFileName(UploadedFile $file): string
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());

        return Str::uuid()->toString().'.'.$extension;
    }

    private function joinPaths(string ...$parts): string
    {
        return collect($parts)
            ->map(fn (string $part) => trim($part, '/\\'))
            ->filter()
            ->implode('/');
    }

    private function reEncodeImage(string $sourcePath, string $targetPath, string $mime): void
    {
        if ($mime === 'image/jpeg') {
            $image = imagecreatefromjpeg($sourcePath);

            if ($image === false) {
                throw new Exception('Invalid JPEG image.');
            }

            imagejpeg($image, $targetPath, 90);
            imagedestroy($image);

            return;
        }

        if ($mime === 'image/png') {
            $image = imagecreatefrompng($sourcePath);

            if ($image === false) {
                throw new Exception('Invalid PNG image.');
            }

            imagepng($image, $targetPath, 9);
            imagedestroy($image);

            return;
        }

        if ($mime === 'image/webp') {
            $image = imagecreatefromwebp($sourcePath);

            if ($image === false) {
                throw new Exception('Invalid WebP image.');
            }

            imagewebp($image, $targetPath, 90);
            imagedestroy($image);

            return;
        }

        throw new Exception('Unsupported image type for re-encoding.');
    }

    private function safeExtractZip(string $zipPath, string $destination): void
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw new Exception('Could not open ZIP file.');
        }

        $destinationRealPath = realpath($destination);

        if ($destinationRealPath === false) {
            throw new Exception('Invalid extraction directory.');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);

            if ($entryName === false) {
                continue;
            }

            if (str_contains($entryName, '..')) {
                throw new Exception('Unsafe ZIP entry detected.');
            }

            if (str_starts_with($entryName, '/') || str_starts_with($entryName, '\\')) {
                throw new Exception('Absolute paths are not allowed in ZIP entries.');
            }
        }

        $zip->extractTo($destination);

        $zip->close();
    }


    // Phar Deserialization
    // phar

    archive/phar

    phar:// 


    unserialize


    Direct to S3

    
}
