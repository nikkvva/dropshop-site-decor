<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Синк товаров из dropshop-core: API подменяем, настоящий dropshop-core не нужен. */
class SyncProductsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.core' => ['url' => 'http://core.test', 'key' => 'secret', 'category_ids' => ['5']]]);
    }

    private function item(int $id, array $override = []): array
    {
        return array_merge([
            'id' => $id, 'vendor_code' => 'A'.$id, 'vendor' => 'Remax',
            'name' => 'Павербанк', 'name_ua' => 'Павербанк Remax', 'description' => 'ru', 'description_ua' => 'ua',
            'price' => '500.00', 'old_price' => null, 'currency' => 'UAH', 'is_available' => true,
            'params' => ['Цвет' => 'Белый'], 'pictures' => ['https://img.test/1.jpg'],
            'group_id' => null, 'category_id' => 5,
        ], $override);
    }

    private function page(array $items, int $page, int $lastPage): array
    {
        return ['data' => $items, 'meta' => ['page' => $page, 'last_page' => $lastPage, 'total' => 0]];
    }

    public function test_it_fetches_all_pages_with_api_key(): void
    {
        Http::fake([
            'core.test/api/categories/5/products?page=1' => Http::response($this->page([$this->item(1)], 1, 2)),
            'core.test/api/categories/5/products?page=2' => Http::response($this->page([$this->item(2)], 2, 2)),
        ]);

        $this->artisan('products:sync')->assertSuccessful();

        $this->assertSame(2, Product::count());
        $product = Product::firstWhere('core_id', 1);
        $this->assertSame('Павербанк Remax', $product->name);   // берём украинское название
        $this->assertSame('ua', $product->description);
        $this->assertSame('paverbank-remax-1', $product->slug);
        $this->assertSame(['Цвет' => 'Белый'], $product->params);
        Http::assertSent(fn ($request) => $request->hasHeader('X-Api-Key', 'secret'));
    }

    public function test_it_updates_existing_and_hides_missing_products(): void
    {
        Http::fake(['core.test/*' => Http::sequence()
            ->push($this->page([$this->item(1), $this->item(2)], 1, 1))
            ->push($this->page([$this->item(1, ['price' => '450.00', 'is_available' => false])], 1, 1)),
        ]);

        $this->artisan('products:sync')->assertSuccessful();
        $this->artisan('products:sync')->assertSuccessful();

        $this->assertSame(2, Product::count());                  // пропавший товар не удалён
        $this->assertSame('450.00', Product::firstWhere('core_id', 1)->price);
        $this->assertFalse(Product::firstWhere('core_id', 1)->is_available);
        $this->assertFalse(Product::firstWhere('core_id', 2)->is_available); // пропал из категории
    }

    public function test_empty_response_changes_nothing(): void
    {
        Http::fake(['core.test/*' => Http::sequence()
            ->push($this->page([$this->item(1)], 1, 1))
            ->push($this->page([], 1, 1)),
        ]);

        $this->artisan('products:sync')->assertSuccessful();
        $this->artisan('products:sync')->assertFailed();

        $this->assertTrue(Product::firstWhere('core_id', 1)->is_available); // магазин не опустел
    }

    public function test_it_merges_several_categories(): void
    {
        config(['services.core.category_ids' => ['5', '7']]);
        Http::fake([
            'core.test/api/categories/5/products?page=1' => Http::response($this->page([$this->item(1), $this->item(2)], 1, 1)),
            // товар 2 есть в обеих категориях (например, подкатегория выбрана вместе с родителем)
            'core.test/api/categories/7/products?page=1' => Http::response($this->page([$this->item(2), $this->item(3, ['category_id' => 7])], 1, 1)),
        ]);
        Product::create(['core_id' => 9, 'slug' => 'old-9', 'name' => 'Старий', 'price' => '1.00', 'is_available' => true]);

        $this->artisan('products:sync')->expectsOutputToContain('Товаров: 3. Пропали из категорий: 1.')->assertSuccessful();

        $this->assertSame(4, Product::count());
        $this->assertSame(7, Product::firstWhere('core_id', 3)->core_category_id);
        $this->assertFalse(Product::firstWhere('core_id', 9)->is_available); // нет ни в одной категории
    }

    public function test_one_empty_category_hides_nothing(): void
    {
        config(['services.core.category_ids' => ['5', '7']]);
        Http::fake([
            'core.test/api/categories/5/products*' => Http::response($this->page([$this->item(1)], 1, 1)),
            'core.test/api/categories/7/products*' => Http::response($this->page([], 1, 1)),
        ]);
        Product::create(['core_id' => 9, 'slug' => 'old-9', 'name' => 'Старий', 'price' => '1.00', 'is_available' => true]);

        $this->artisan('products:sync')->assertFailed();

        $this->assertTrue(Product::firstWhere('core_id', 9)->is_available); // сбой одной категории не прячет товары
    }

    public function test_rename_keeps_slug(): void
    {
        Http::fake(['core.test/*' => Http::sequence()
            ->push($this->page([$this->item(1)], 1, 1))
            ->push($this->page([$this->item(1, ['name_ua' => 'Нова назва'])], 1, 1)),
        ]);

        $this->artisan('products:sync')->assertSuccessful();
        $this->artisan('products:sync')->assertSuccessful();

        $product = Product::firstWhere('core_id', 1);
        $this->assertSame('Нова назва', $product->name);
        $this->assertSame('paverbank-remax-1', $product->slug); // старая ссылка работает
    }
}
