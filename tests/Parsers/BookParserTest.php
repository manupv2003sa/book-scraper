<?php

namespace Tests\Parsers;

use App\Parsers\BookParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class BookParserTest extends TestCase
{
    private BookParser $parser;

    protected function setUp(): void
    {
        $this->parser = new BookParser();
    }

    public function testParseListingReturnsBookDetails(): void
    {
        $html = '
        <article class="product_pod">
            <h3>
                <a title="A Light in the Attic"
                   href="catalogue/a-light-in-the-attic_1000/index.html">
                </a>
            </h3>

            <p class="price_color">£51.77</p>

            <p class="instock availability">
                In stock
            </p>

            <p class="star-rating Three"></p>

            <div class="image_container">
                <img src="media/image.jpg">
            </div>
        </article>';

        $books = $this->parser->parseListing($html);

        $this->assertCount(1, $books);

        $this->assertSame('A Light in the Attic', $books[0]->title);
$this->assertSame('Â£51.77', $books[0]->price);        $this->assertSame('In stock', $books[0]->availability);
        $this->assertSame('3', $books[0]->rating);
        $this->assertSame('media/image.jpg', $books[0]->imageUrl);
        $this->assertSame(
            'catalogue/a-light-in-the-attic_1000/index.html',
            $books[0]->productUrl
        );
    }

    public function testParseListingThrowsExceptionForEmptyHtml(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Product HTML is empty.');

        $this->parser->parseListing('');
    }

    public function testParseListingThrowsExceptionWhenNoBooksFound(): void
    {
        $html = '<html><body><h1>No books</h1></body></html>';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'No books found in catalogue HTML.'
        );

        $this->parser->parseListing($html);
    }

    public function testParseListingHandlesMultipleBooks(): void
    {
        $html = '
        <article class="product_pod">
            <h3><a title="Book One" href="book-one.html"></a></h3>
        </article>

        <article class="product_pod">
            <h3><a title="Book Two" href="book-two.html"></a></h3>
        </article>';

        $books = $this->parser->parseListing($html);

        $this->assertCount(2, $books);
        $this->assertSame('Book One', $books[0]->title);
        $this->assertSame('Book Two', $books[1]->title);
    }
    ///



public function testParseDetailsReturnsCorrectBookDetails(): void
{
    $html = '
    <html>
        <body>
            <ul class="breadcrumb">
                <li><a>Home</a></li>
                <li><a>Books</a></li>
                <li><a>Travel</a></li>
            </ul>

            <table>
                <tr><th>UPC</th><td>1234567890123</td></tr>
                <tr><th>Product Type</th><td>Books</td></tr>
                <tr><th>Price (excl. tax)</th><td>£10.00</td></tr>
                <tr><th>Price (incl. tax)</th><td>£12.00</td></tr>
                <tr><th>Tax</th><td>£2.00</td></tr>
                <tr><th>Number of reviews</th><td>5</td></tr>
                <tr><th>Availability</th><td>In stock</td></tr>
            </table>

            <div id="product_description"></div>
            <p>This is a test book description.</p>
        </body>
    </html>';

    $book = $this->parser->parseDetails($html);

    $this->assertSame('1234567890123', $book->upc);
    $this->assertSame('Books', $book->productType);
$this->assertSame('Â£10.00', $book->priceExclTax);
$this->assertSame('Â£12.00', $book->priceInclTax);
$this->assertSame('Â£2.00', $book->tax);
    $this->assertSame('5', $book->numReviews);
    $this->assertSame('In stock', $book->availability);
    $this->assertSame(
        'This is a test book description.',
        $book->description
    );
    $this->assertSame('Books', $book->category);
}



public function testParseDetailsThrowsExceptionForEmptyHtml(): void
{
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Product HTML is empty.');

    $this->parser->parseDetails('');
}

public function testParseDetailsThrowsExceptionWhenUpcIsMissing(): void
{
    $html = '
    <html>
        <body>
            <table>
                <tr>
                    <th>Product Type</th>
                    <td>Books</td>
                </tr>
            </table>
        </body>
    </html>';

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage(
        'Book UPC is missing from product details.'
    );

    $this->parser->parseDetails($html);
}
 
public function testParseDetailsHandlesMissingOptionalFields(): void
{
    $html = '
    <html>
        <body>
            <table>
                <tr>
                    <th>UPC</th>
                    <td>9876543210123</td>
                </tr>
            </table>
        </body>
    </html>';

    $book = $this->parser->parseDetails($html);

    $this->assertSame('9876543210123', $book->upc);
    $this->assertNull($book->productType);
    $this->assertNull($book->priceExclTax);
    $this->assertNull($book->priceInclTax);
    $this->assertNull($book->tax);
    $this->assertNull($book->numReviews);
    $this->assertNull($book->availability);
    $this->assertNull($book->description);
    $this->assertNull($book->category);
}




public function testGetNextPageUrlReturnsCorrectUrl(): void
{
    $html = '
    <html>
        <body>
            <ul class="pager">
                <li class="next">
                    <a href="page-2.html">next</a>
                </li>
            </ul>
        </body>
    </html>';

    $nextUrl = $this->parser->getNextPageUrl($html);

    $this->assertSame('page-2.html', $nextUrl);
}

public function testGetNextPageUrlReturnsNullWhenNoNextPageExists(): void
{
    $html = '
    <html>
        <body>
            <ul class="pager">
                <li class="previous">
                    <a href="page-1.html">previous</a>
                </li>
            </ul>
        </body>
    </html>';

    $nextUrl = $this->parser->getNextPageUrl($html);

    $this->assertNull($nextUrl);
}

public function testCategoryListingReturnsCategories(): void
{
    $html = '
    <html>
        <body>
            <div class="side_categories">
                <ul>
                    <li>
                        Books
                        <ul>
                            <li>
                                <a href="travel_2/index.html">Travel</a>
                            </li>
                            <li>
                                <a href="mystery_3/index.html">Mystery</a>
                            </li>
                        </ul>
                    </li>
                </ul>
            </div>
        </body>
    </html>';

    $categories = $this->parser->categoryListing($html);

    $this->assertCount(2, $categories);

    $this->assertSame(
        'travel_2/index.html',
        $categories['Travel']
    );

    $this->assertSame(
        'mystery_3/index.html',
        $categories['Mystery']
    );
}

public function testCategoryListingThrowsExceptionForEmptyHtml(): void
{
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Homepage HTML is empty.');

    $this->parser->categoryListing('');
}

public function testCategoryListingThrowsExceptionWhenNoCategoriesFound(): void
{
    $html = '<html><body><h1>Homepage</h1></body></html>';

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage(
        'No categories found in homepage HTML.'
    );

    $this->parser->categoryListing($html);
}

public function testParseCategoriesReturnsCategories(): void
{
    $html = '
    <html>
        <body>
            <ul class="nav-list">
                <li>
                    <a href="#">Books</a>
                    <ul>
                        <li>
                            <a href="travel_2/index.html">Travel</a>
                        </li>
                        <li>
                            <a href="mystery_3/index.html">Mystery</a>
                        </li>
                    </ul>
                </li>
            </ul>
        </body>
    </html>';

    $categories = $this->parser->parseCategories($html);

    $this->assertCount(2, $categories);

    $this->assertSame('Travel', $categories[0]['name']);
    $this->assertSame(
        'travel_2/index.html',
        $categories[0]['url']
    );

    $this->assertSame('Mystery', $categories[1]['name']);
    $this->assertSame(
        'mystery_3/index.html',
        $categories[1]['url']
    );
}

public function testParseCategoriesThrowsExceptionForEmptyHtml(): void
{
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Category HTML is empty.');

    $this->parser->parseCategories('');
}
    
}
