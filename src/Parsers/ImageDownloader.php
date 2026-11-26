<?php

namespace App\Parsers;

class ImageDownloader
{
    private string $storageDirectory;

    private const MAX_FILE_SIZE = 5 * 1024 * 1024;

    private const SUPPORTED_FORMATS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    public function __construct(string $storageDirectory)
    {
        $this->storageDirectory = $storageDirectory;
    }

    public function download(string $imageUrl): ?string
    {
        // 1. Validate URL
        $scheme = parse_url($imageUrl, PHP_URL_SCHEME);
        $host = parse_url($imageUrl, PHP_URL_HOST);

        if (
            !in_array($scheme, ['http', 'https'], true) ||
            $host !== 'books.toscrape.com'
        ) {
            return null;
        }

        // 2. Create storage directory
        if (!is_dir($this->storageDirectory)) {
            if (
                !mkdir($this->storageDirectory, 0755, true) &&
                !is_dir($this->storageDirectory)
            ) {
                error_log("Failed to create image storage directory.");
                return null;
            }
        }

        // 3. Initialize cURL
        $ch = curl_init($imageUrl);

        if ($ch === false) {
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'BookScraper/1.0',
        ]);

        // 4. Download image
        $response = curl_exec($ch);

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        unset($ch);

        if ($response === false || $httpCode !== 200) {
            error_log("Image download failed: " . $curlError);
            return null;
        }

        // 5. Check file size
        if (strlen($response) > self::MAX_FILE_SIZE) {
            error_log("Image exceeds maximum allowed size.");
            return null;
        }

        // 6. Validate image format
        $imageInfo = getimagesizefromstring($response);

        if (
            $imageInfo === false ||
            !isset(self::SUPPORTED_FORMATS[$imageInfo[2]])
        ) {
            error_log("Unsupported or invalid image format.");
            return null;
        }

        // 7. Generate filename using actual image format
        $extension = self::SUPPORTED_FORMATS[$imageInfo[2]];
        $filename = md5($imageUrl) . '.' . $extension;

        // 8. Create destination path
        $destination = rtrim(
            $this->storageDirectory,
            DIRECTORY_SEPARATOR
        ) . DIRECTORY_SEPARATOR . $filename;

        // 9. Skip if image already exists
        if (is_file($destination) && filesize($destination) > 0) {
            return 'uploads/book-covers/' . $filename;
        }

        // 10. Save image
        if (file_put_contents($destination, $response, LOCK_EX) === false) {
            error_log("Failed to save image: " . $destination);
            return null;
        }

        // 11. Return relative path
        return 'uploads/book-covers/' . $filename;
    }
}
