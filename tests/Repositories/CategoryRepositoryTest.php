<?php

namespace Tests\Repositories;

use App\Repositories\CategoryRepository;
use PDOException;
use Tests\DatabaseTestCase;

class CategoryRepositoryTest extends DatabaseTestCase
{
    private CategoryRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = new CategoryRepository(self::$pdo);
    }

    private function countCategories(): int
    {
        return (int) self::$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    }

    // ---------- create ----------

    public function testCreateReturnsNewId(): void
    {
        $id = $this->repo->create('Travel');

        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, $this->countCategories());
    }

    public function testCreateDuplicateNameThrowsException(): void
    {
        $this->repo->create('Travel');

        $this->expectException(PDOException::class);

        $this->repo->create('Travel');
    }

    // ---------- findByName ----------

    public function testFindByNameReturnsCategory(): void
    {
        $id = $this->repo->create('Mystery');

        $category = $this->repo->findByName('Mystery');

        $this->assertNotNull($category);
        $this->assertSame('Mystery', $category['name']);
        $this->assertSame($id, (int) $category['id']);
    }

    public function testFindByNameReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->repo->findByName('Does Not Exist'));
    }

    public function testFindByNameIsCaseInsensitive(): void
    {
        // utf8mb4_unicode_ci collation ignores case
        $this->repo->create('Travel');

        $this->assertNotNull($this->repo->findByName('travel'));
    }

    // ---------- findOrCreate ----------

    public function testFindOrCreateCreatesWhenMissing(): void
    {
        $id = $this->repo->findOrCreate('Poetry');

        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, $this->countCategories());
    }

    public function testFindOrCreateReturnsExistingIdWithoutDuplicate(): void
    {
        $first = $this->repo->findOrCreate('Poetry');
        $second = $this->repo->findOrCreate('Poetry');

        $this->assertSame($first, $second);
        $this->assertSame(1, $this->countCategories());
    }

    // ---------- findAll ----------

    public function testFindAllReturnsEmptyArrayWhenNoCategories(): void
    {
        $this->assertSame([], $this->repo->findAll());
    }

    public function testFindAllReturnsAllCategories(): void
    {
        $this->repo->create('Travel');
        $this->repo->create('Mystery');
        $this->repo->create('Poetry');

        $categories = $this->repo->findAll();

        $this->assertCount(3, $categories);

        $names = array_column($categories, 'name');
        $this->assertContains('Travel', $names);
        $this->assertContains('Mystery', $names);
        $this->assertContains('Poetry', $names);
    }

    // ---------- findById ----------

    public function testFindByIdReturnsCategory(): void
    {
        $id = $this->repo->create('Travel');

        $category = $this->repo->findById($id);

        $this->assertNotNull($category);
        $this->assertSame('Travel', $category['name']);
    }

    public function testFindByIdReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->repo->findById(9999));
    }

    // ---------- updateUrl ----------

    public function testUpdateUrlSavesUrl(): void
    {
        $id = $this->repo->create('Travel');

        $this->assertNull($this->repo->findById($id)['url']);

        $this->repo->updateUrl($id, 'catalogue/category/books/travel_2/index.html');

        $this->assertSame(
            'catalogue/category/books/travel_2/index.html',
            $this->repo->findById($id)['url']
        );
    }

    public function testUpdateUrlForUnknownIdChangesNothing(): void
    {
        $id = $this->repo->create('Travel');

        $this->repo->updateUrl(9999, 'some/url.html');

        $this->assertNull($this->repo->findById($id)['url']);
    }
}
