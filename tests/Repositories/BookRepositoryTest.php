<?php

namespace Tests\Repositories;

use App\Repositories\BookRepository;
use App\Repositories\CategoryRepository;
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class BookRepositoryTest extends DatabaseTestCase
{
    private BookRepository $repo;
    private CategoryRepository $categories;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = new BookRepository(self::$pdo);
        $this->categories = new CategoryRepository(self::$pdo);
    }

    private function countBooksInDb(): int
    {
        return (int) self::$pdo->query('SELECT COUNT(*) FROM books')->fetchColumn();
    }

    /** Inserts $count books (UPC-1 ... UPC-N, titles "Book 1" ...) */
    private function seedBooks(int $count, ?int $categoryId = null): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->repo->insert($this->makeBook([
                'upc'        => "UPC-$i",
                'title'      => "Book $i",
                'categoryId' => $categoryId,
            ]));
        }
    }

    // =====================================================
    // insert
    // =====================================================

    public function testInsertReturnsNewId(): void
    {
        $id = $this->repo->insert($this->makeBook());

        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, $this->countBooksInDb());
    }

    public function testInsertStoresAllFields(): void
    {
        $categoryId = $this->categories->create('Travel');

        $this->repo->insert($this->makeBook([
            'upc'          => 'UPC-FULL',
            'title'        => 'Full Book',
            'price'        => '51.77',
            'availability' => 'In stock',
            'rating'       => 4,
            'imageUrl'     => 'media/full.jpg',
            'productUrl'   => 'catalogue/full_1/index.html',
            'productType'  => 'Books',
            'priceExclTax' => '51.77',
            'priceInclTax' => '55.00',
            'tax'          => '3.23',
            'numReviews'   => 7,
            'description'  => 'Full description.',
            'categoryId'   => $categoryId,
        ]));

        $row = $this->repo->findByUpc('UPC-FULL');

        $this->assertSame('Full Book', $row['title']);
        $this->assertSame('51.77', $row['price']);
        $this->assertSame('In stock', $row['availability']);
        $this->assertSame(4, (int) $row['rating']);
        $this->assertSame('media/full.jpg', $row['image_url']);
        $this->assertSame('catalogue/full_1/index.html', $row['product_url']);
        $this->assertSame('Books', $row['product_type']);
        $this->assertSame('51.77', $row['price_excl_tax']);
        $this->assertSame('55.00', $row['price_incl_tax']);
        $this->assertSame('3.23', $row['tax']);
        $this->assertSame(7, (int) $row['num_reviews']);
        $this->assertSame('Full description.', $row['description']);
        $this->assertSame($categoryId, (int) $row['category_id']);
    }

    public function testInsertDuplicateUpcThrowsException(): void
    {
        $this->repo->insert($this->makeBook(['upc' => 'SAME']));

        $this->expectException(PDOException::class);

        $this->repo->insert($this->makeBook(['upc' => 'SAME']));
    }

    public function testInsertWithNonExistentCategoryThrowsException(): void
    {
        $this->expectException(PDOException::class);

        $this->repo->insert($this->makeBook(['categoryId' => 9999]));
    }

    // =====================================================
    // findByUpc / findById
    // =====================================================

    public function testFindByUpcReturnsBook(): void
    {
        $this->repo->insert($this->makeBook(['upc' => 'FIND-ME', 'title' => 'Findable']));

        $row = $this->repo->findByUpc('FIND-ME');

        $this->assertNotNull($row);
        $this->assertSame('Findable', $row['title']);
    }

    public function testFindByUpcReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->repo->findByUpc('NOPE'));
    }

    public function testFindByIdReturnsBookWithCategoryName(): void
    {
        $categoryId = $this->categories->create('Mystery');
        $id = $this->repo->insert($this->makeBook(['categoryId' => $categoryId]));

        $row = $this->repo->findById($id);

        $this->assertNotNull($row);
        $this->assertSame('Mystery', $row['category_name']);
    }

    public function testFindByIdReturnsNullCategoryNameWhenBookHasNoCategory(): void
    {
        $id = $this->repo->insert($this->makeBook());

        $row = $this->repo->findById($id);

        $this->assertNull($row['category_name']);
    }

    public function testFindByIdReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->repo->findById(9999));
    }

    // =====================================================
    // update
    // =====================================================

    public function testUpdateChangesBookFields(): void
    {
        $this->repo->insert($this->makeBook(['upc' => 'UPD', 'title' => 'Old', 'price' => '10.00']));

        $result = $this->repo->update($this->makeBook(['upc' => 'UPD', 'title' => 'New', 'price' => '20.00']));

        $this->assertTrue($result);

        $row = $this->repo->findByUpc('UPD');
        $this->assertSame('New', $row['title']);
        $this->assertSame('20.00', $row['price']);
        $this->assertSame(1, $this->countBooksInDb());
    }

    public function testUpdateUnknownUpcChangesNothing(): void
    {
        $this->repo->update($this->makeBook(['upc' => 'GHOST']));

        $this->assertSame(0, $this->countBooksInDb());
    }

    // =====================================================
    // save (insert / update / unchanged)
    // =====================================================

    public function testSaveReturnsInsertedForNewBook(): void
    {
        $this->assertSame('inserted', $this->repo->save($this->makeBook()));
        $this->assertSame(1, $this->countBooksInDb());
    }

    public function testSaveReturnsUnchangedWhenSameDataSavedAgain(): void
    {
        $this->repo->save($this->makeBook());

        $this->assertSame('unchanged', $this->repo->save($this->makeBook()));
        $this->assertSame(1, $this->countBooksInDb());
    }

    public function testSaveReturnsUpdatedWhenDataChanged(): void
    {
        $this->repo->save($this->makeBook(['title' => 'Old Title']));

        $this->assertSame('updated', $this->repo->save($this->makeBook(['title' => 'New Title'])));
        $this->assertSame('New Title', $this->repo->findByUpc('UPC-001')['title']);
        $this->assertSame(1, $this->countBooksInDb());
    }

    public function testSaveDetectsCategoryChange(): void
    {
        $categoryId = $this->categories->create('Travel');

        $this->repo->save($this->makeBook());

        $this->assertSame(
            'updated',
            $this->repo->save($this->makeBook(['categoryId' => $categoryId]))
        );
    }

    // =====================================================
    // findAll
    // =====================================================

    public function testFindAllReturnsEmptyArrayWhenNoBooks(): void
    {
        $this->assertSame([], $this->repo->findAll());
    }

    public function testFindAllReturnsNewestFirst(): void
    {
        $this->seedBooks(3);

        $books = $this->repo->findAll();

        $this->assertCount(3, $books);
        $this->assertSame('Book 3', $books[0]['title']);
        $this->assertSame('Book 1', $books[2]['title']);
    }

    // =====================================================
    // findBooks – filters
    // =====================================================

    public function testFindBooksAllReturnsEveryBook(): void
    {
        $this->seedBooks(3);

        $books = $this->repo->findBooks('all', null, 10, 0);

        $this->assertCount(3, $books);
    }

    public function testFindBooksPagination(): void
    {
        $this->seedBooks(5);

        $page1 = $this->repo->findBooks('all', null, 2, 0);
        $page2 = $this->repo->findBooks('all', null, 2, 2);
        $page3 = $this->repo->findBooks('all', null, 2, 4);

        $this->assertCount(2, $page1);
        $this->assertCount(2, $page2);
        $this->assertCount(1, $page3);

        // newest first: Book 5, Book 4 | Book 3, Book 2 | Book 1
        $this->assertSame('Book 5', $page1[0]['title']);
        $this->assertSame('Book 3', $page2[0]['title']);
        $this->assertSame('Book 1', $page3[0]['title']);
    }

    public function testFindBooksOffsetBeyondDataReturnsEmptyArray(): void
    {
        $this->seedBooks(2);

        $this->assertSame([], $this->repo->findBooks('all', null, 10, 50));
    }

    public function testFindBooksSearchMatchesTitlePartially(): void
    {
        $this->repo->insert($this->makeBook(['upc' => 'A', 'title' => 'PHP for Beginners']));
        $this->repo->insert($this->makeBook(['upc' => 'B', 'title' => 'Advanced PHP']));
        $this->repo->insert($this->makeBook(['upc' => 'C', 'title' => 'Cooking Basics']));

        $books = $this->repo->findBooks('search', 'PHP', 10, 0);

        $this->assertCount(2, $books);
    }

    public function testFindBooksSearchWithNoMatchReturnsEmptyArray(): void
    {
        $this->seedBooks(2);

        $this->assertSame([], $this->repo->findBooks('search', 'zzzz', 10, 0));
    }

    public function testFindBooksSearchTreatsQuotesSafely(): void
    {
        // SQL-injection style input must not break the query
        $this->seedBooks(2);

        $books = $this->repo->findBooks('search', "' OR '1'='1", 10, 0);

        $this->assertSame([], $books);
        $this->assertSame(2, $this->countBooksInDb());
    }

    public function testFindBooksByCategoryReturnsOnlyThoseCategories(): void
    {
        $travel = $this->categories->create('Travel');
        $mystery = $this->categories->create('Mystery');
        $poetry = $this->categories->create('Poetry');

        $this->repo->insert($this->makeBook(['upc' => 'T1', 'title' => 'Trip', 'categoryId' => $travel]));
        $this->repo->insert($this->makeBook(['upc' => 'M1', 'title' => 'Clue', 'categoryId' => $mystery]));
        $this->repo->insert($this->makeBook(['upc' => 'P1', 'title' => 'Verse', 'categoryId' => $poetry]));

        $books = $this->repo->findBooks('category', [$travel, $mystery], 10, 0);

        $this->assertCount(2, $books);

        $titles = array_column($books, 'title');
        $this->assertContains('Trip', $titles);
        $this->assertContains('Clue', $titles);
        $this->assertNotContains('Verse', $titles);
    }

    public function testFindBooksByCategoryOrdersByCategoryNameThenTitle(): void
    {
        $travel = $this->categories->create('Travel');
        $art = $this->categories->create('Art');

        $this->repo->insert($this->makeBook(['upc' => '1', 'title' => 'Zebra', 'categoryId' => $travel]));
        $this->repo->insert($this->makeBook(['upc' => '2', 'title' => 'Alpha', 'categoryId' => $travel]));
        $this->repo->insert($this->makeBook(['upc' => '3', 'title' => 'Mid', 'categoryId' => $art]));

        $books = $this->repo->findBooks('category', [$travel, $art], 10, 0);

        $this->assertSame(['Mid', 'Alpha', 'Zebra'], array_column($books, 'title'));
    }

    public function testFindBooksCombinedFiltersBySearchAndCategory(): void
    {
        $travel = $this->categories->create('Travel');
        $mystery = $this->categories->create('Mystery');

        $this->repo->insert($this->makeBook(['upc' => '1', 'title' => 'PHP Travel Guide', 'categoryId' => $travel]));
        $this->repo->insert($this->makeBook(['upc' => '2', 'title' => 'PHP Mystery', 'categoryId' => $mystery]));
        $this->repo->insert($this->makeBook(['upc' => '3', 'title' => 'Cooking Travel', 'categoryId' => $travel]));

        $books = $this->repo->findBooks(
            'combined',
            ['search' => 'PHP', 'category' => [$travel]],
            10,
            0
        );

        $this->assertCount(1, $books);
        $this->assertSame('PHP Travel Guide', $books[0]['title']);
    }

    public function testFindBooksIncludesCategoryName(): void
    {
        $travel = $this->categories->create('Travel');
        $this->repo->insert($this->makeBook(['categoryId' => $travel]));

        $books = $this->repo->findBooks('all', null, 10, 0);

        $this->assertSame('Travel', $books[0]['category_name']);
    }

    // =====================================================
    // findBooks – invalid input
    // =====================================================

    #[DataProvider('invalidFindBooksArguments')]
    public function testFindBooksThrowsExceptionForInvalidArguments(
        string $type,
        mixed $value,
        int $limit,
        int $offset
    ): void {
        $this->expectException(InvalidArgumentException::class);

        $this->repo->findBooks($type, $value, $limit, $offset);
    }

    public static function invalidFindBooksArguments(): array
    {
        return [
            'zero limit'                 => ['all', null, 0, 0],
            'negative offset'            => ['all', null, 10, -1],
            'search value not a string'  => ['search', 123, 10, 0],
            'empty category list'        => ['category', [], 10, 0],
            'category id is a string'    => ['category', ['1'], 10, 0],
            'category id is zero'        => ['category', [0], 10, 0],
            'all with a value'           => ['all', 'something', 10, 0],
            'combined not an array'      => ['combined', 'abc', 10, 0],
            'combined empty category'    => ['combined', ['search' => 'x', 'category' => []], 10, 0],
            'combined missing search'    => ['combined', ['category' => [1]], 10, 0],
            'unknown filter type'        => ['banana', null, 10, 0],
        ];
    }

    // =====================================================
    // countBooks
    // =====================================================

    public function testCountBooksAll(): void
    {
        $this->seedBooks(4);

        $this->assertSame(4, $this->repo->countBooks('all', null));
    }

    public function testCountBooksAllReturnsZeroWhenEmpty(): void
    {
        $this->assertSame(0, $this->repo->countBooks('all', null));
    }

    public function testCountBooksSearch(): void
    {
        $this->repo->insert($this->makeBook(['upc' => 'A', 'title' => 'PHP Basics']));
        $this->repo->insert($this->makeBook(['upc' => 'B', 'title' => 'PHP Advanced']));
        $this->repo->insert($this->makeBook(['upc' => 'C', 'title' => 'Cooking']));

        $this->assertSame(2, $this->repo->countBooks('search', 'PHP'));
    }

    public function testCountBooksByCategory(): void
    {
        $travel = $this->categories->create('Travel');
        $mystery = $this->categories->create('Mystery');

        $this->repo->insert($this->makeBook(['upc' => '1', 'categoryId' => $travel]));
        $this->repo->insert($this->makeBook(['upc' => '2', 'categoryId' => $travel]));
        $this->repo->insert($this->makeBook(['upc' => '3', 'categoryId' => $mystery]));

        $this->assertSame(2, $this->repo->countBooks('category', [$travel]));
        $this->assertSame(3, $this->repo->countBooks('category', [$travel, $mystery]));
    }

    public function testCountBooksCombined(): void
    {
        $travel = $this->categories->create('Travel');
        $mystery = $this->categories->create('Mystery');

        $this->repo->insert($this->makeBook(['upc' => '1', 'title' => 'PHP Travel', 'categoryId' => $travel]));
        $this->repo->insert($this->makeBook(['upc' => '2', 'title' => 'PHP Mystery', 'categoryId' => $mystery]));
        $this->repo->insert($this->makeBook(['upc' => '3', 'title' => 'Cooking', 'categoryId' => $travel]));

        $count = $this->repo->countBooks('combined', ['search' => 'PHP', 'category' => [$travel]]);

        $this->assertSame(1, $count);
    }

    public function testCountBooksCombinedThrowsExceptionForInvalidValues(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->repo->countBooks('combined', ['search' => 'PHP', 'category' => []]);
    }

    public function testCountMatchesNumberOfBooksReturnedByFindBooks(): void
    {
        $this->seedBooks(7);

        $this->assertSame(
            $this->repo->countBooks('all', null),
            count($this->repo->findBooks('all', null, 100, 0))
        );
    }

    // =====================================================
    // Foreign key behaviour
    // =====================================================

    public function testDeletingCategorySetsBookCategoryToNull(): void
    {
        $categoryId = $this->categories->create('Travel');
        $bookId = $this->repo->insert($this->makeBook(['categoryId' => $categoryId]));

        self::$pdo->exec("DELETE FROM categories WHERE id = $categoryId");

        $row = $this->repo->findById($bookId);

        $this->assertNotNull($row);
        $this->assertNull($row['category_id']);
    }
}
