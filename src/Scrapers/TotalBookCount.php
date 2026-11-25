<?php
namespace App\Scrapers;

use App\Parsers\BookParser;
use App\Support\UrlResolver;
use App\Http\HttpClient;

class TotalBookCount
{
    private const BOOKS_PER_PAGE = 20;

    public function __construct(
        private HttpClient $httpClient,
        private BookParser $bookParser,
        private UrlResolver $urlResolver
    ) {
    }

    public function calculate(string $startUrl): int
    {
        $currentUrl = $startUrl;
        $totalPages = 0;
        $lastPageBookCount = 0;

        while ($currentUrl !== null) {

            // Fetch catalogue page
            $response = $this->httpClient->get($currentUrl);

            $html = $response->getBody();

            // Find next page
            $nextPageUrl = $this->bookParser->getNextPageUrl($html);

            $totalPages++;

            // Last page reached
            if ($nextPageUrl === null) {

                $books = $this->bookParser->parseListing($html);

                $lastPageBookCount = count($books);

                break;
            }

            // Resolve next page URL
            $currentUrl = $this->urlResolver->resolve(
                $nextPageUrl,
                $currentUrl
            );
        }

        return (($totalPages - 1) * self::BOOKS_PER_PAGE)
            + $lastPageBookCount;
    }
}