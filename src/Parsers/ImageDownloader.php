<?php
namespace App\Parsers;

class ImageDownloader
{
    private string $storageDirectory;
    private const MAX_FILE_SIZE = 5 * 1024 * 1024; // 5 MB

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

        // 2. Generate a unique filename based on URL
        $filename = md5($imageUrl) . '.jpg';

        // 3. Create storage directory
        if (!is_dir($this->storageDirectory)) {
            if (
                !mkdir($this->storageDirectory, 0755, true) &&
                !is_dir($this->storageDirectory)
            ) {
                return null;
            }
        }

        // 4. Create destination path
        $destination = rtrim(
            $this->storageDirectory,
            DIRECTORY_SEPARATOR
        ) . DIRECTORY_SEPARATOR . $filename;

        // 5. Skip if image already exists
        if (is_file($destination) && filesize($destination) > 0) {
            return 'uploads/book-covers/' . $filename;
        }

        // 6. Initialize cURL
        $ch = curl_init($imageUrl);

        if ($ch === false) {
            return null;
        }

        $imageData = '';

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'BookScraper/1.0',
        ]);

        // 7. Download image
        $response = curl_exec($ch);

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $curlError = curl_error($ch);

        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            error_log("Image download failed: " . $curlError);
            return null;
        }

        $imageData = $response;

        // 8. Check file size
        if (strlen($imageData) > self::MAX_FILE_SIZE) {
            error_log("Image exceeds maximum allowed size.");
            return null;
        }

        // 9. Validate image data
        $imageInfo = getimagesizefromstring($imageData);

        if (
            $imageInfo === false ||
            $imageInfo[2] !== IMAGETYPE_JPEG
        ) {
            error_log("Invalid JPEG image received.");
            return null;
        }

        // 10. Save image locally
        if (file_put_contents($destination, $imageData, LOCK_EX) === false) {
            error_log("Failed to save image: " . $destination);
            return null;
        }

        // 11. Return relative path
        return 'uploads/book-covers/' . $filename;
    }
}
