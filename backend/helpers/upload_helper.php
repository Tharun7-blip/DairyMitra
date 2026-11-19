<?php
declare(strict_types=1);

/**
 * Secure File Upload Helper (Profile Photos & Milk Slip Images)
 */

if (!function_exists('handle_secure_image_upload')) {
    /**
     * Validates and stores an uploaded image safely.
     *
     * @param array<string, mixed> $file Entry from $_FILES
     * @param string $subFolder Either 'profiles' or 'slips'
     * @return array{success: bool, relative_path?: string, absolute_path?: string, mime_type?: string, size?: int, error?: string}
     */
    function handle_secure_image_upload(array $file, string $subFolder): array
    {
        $allowedFolders = ['profiles', 'slips', 'payment_screenshots', 'payment_qr'];
        if (!in_array($subFolder, $allowedFolders, true)) {
            return ['success' => false, 'error' => 'Invalid upload destination'];
        }

        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => upload_error_message($errorCode)];
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_file($tmpName)) {
            return ['success' => false, 'error' => 'Uploaded file could not be read'];
        }

        $config = require dirname(__DIR__) . '/config/app.php';
        $maxSize = (int) $config['uploads']['max_size_bytes'];
        $fileSize = (int) ($file['size'] ?? filesize($tmpName));

        if ($fileSize <= 0 || $fileSize > $maxSize) {
            $maxMb = round($maxSize / 1048576, 1);
            return ['success' => false, 'error' => "Image must be between 1 byte and {$maxMb} MB"];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = (string) $finfo->file($tmpName);
        $allowedMimeTypes = $config['uploads']['allowed_mime_types'];

        if (!isset($allowedMimeTypes[$mimeType])) {
            return ['success' => false, 'error' => 'Only JPG, PNG, and WEBP images are allowed'];
        }

        // Verify valid image dimensions to guard against spoofed binaries
        $imageInfo = @getimagesize($tmpName);
        if ($imageInfo === false) {
            return ['success' => false, 'error' => 'Uploaded file is not a valid image'];
        }

        $extension = $allowedMimeTypes[$mimeType];
        $safeFilename = sprintf('%s_%s.%s', date('Ymd_His'), bin2hex(random_bytes(8)), $extension);
        $targetDir = $config['paths']['uploads'] . DIRECTORY_SEPARATOR . $subFolder;

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
            return ['success' => false, 'error' => 'Failed to prepare upload directory'];
        }

        $targetPath = $targetDir . DIRECTORY_SEPARATOR . $safeFilename;
        $moved = is_uploaded_file($tmpName)
            ? move_uploaded_file($tmpName, $targetPath)
            : rename($tmpName, $targetPath);

        if (!$moved) {
            return ['success' => false, 'error' => 'Failed to save uploaded image'];
        }

        return [
            'success' => true,
            'relative_path' => "uploads/{$subFolder}/{$safeFilename}",
            'absolute_path' => $targetPath,
            'mime_type' => $mimeType,
            'size' => $fileSize,
        ];
    }
}

if (!function_exists('delete_uploaded_file')) {
    function delete_uploaded_file(?string $relativePath): void
    {
        if (!$relativePath) {
            return;
        }
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (!str_starts_with($normalized, 'uploads/')) {
            return;
        }

        $config = require dirname(__DIR__) . '/config/app.php';
        $publicRoot = realpath($config['paths']['public']);
        if ($publicRoot === false) {
            return;
        }

        $candidate = realpath($publicRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized));
        if ($candidate !== false && str_starts_with($candidate, $publicRoot . DIRECTORY_SEPARATOR . 'uploads') && is_file($candidate)) {
            @unlink($candidate);
        }
    }
}

if (!function_exists('upload_error_message')) {
    function upload_error_message(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded file exceeds maximum allowed size',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary upload folder is missing',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to server disk',
            UPLOAD_ERR_EXTENSION => 'Upload stopped by a PHP extension',
            default => 'Unknown file upload error',
        };
    }
}
