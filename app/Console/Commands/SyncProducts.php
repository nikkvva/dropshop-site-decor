<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Забирает товары своих категорий (CORE_CATEGORY_IDS) из dropshop-core и обновляет таблицу products.
 * Запускается раз в час (routes/console.php).
 *
 * Товары, которые пропали из всех категорий сайта, не удаляем (на них могут ссылаться заказы),
 * а помечаем «нет в наличии».
 */
class SyncProducts extends Command
{
    protected $signature = 'products:sync';

    protected $description = 'Синхронизировать товары с dropshop-core';

    public function handle(): int
    {
        $config = config('services.core');

        if ($config['category_ids'] === []) {
            $this->error('Не задана категория: CORE_CATEGORY_IDS в .env.');

            return self::FAILURE;
        }

        $seen = []; // core_id => true: товар может прийти из двух категорий, считаем один раз

        foreach ($config['category_ids'] as $categoryId) {
            $count = $this->syncCategory($config, $categoryId, $seen);

            // пустой ответ — скорее сбой в dropshop-core, чем пустая категория: ничего не прячем
            if ($count === 0) {
                $this->error("dropshop-core не вернул ни одного товара категории {$categoryId} — ничего не прячу.");

                return self::FAILURE;
            }
        }

        $hidden = Product::whereNotIn('core_id', array_keys($seen))->where('is_available', true)->update(['is_available' => false]);

        $this->info('Товаров: '.count($seen).'. Пропали из категорий: '.$hidden.'.');

        return self::SUCCESS;
    }

    /** Все страницы одной категории. Возвращает, сколько товаров пришло. */
    private function syncCategory(array $config, string $categoryId, array &$seen): int
    {
        $count = 0;
        $page = 1;

        do {
            $response = Http::withHeaders(['X-Api-Key' => $config['key']])
                ->acceptJson()
                ->timeout(30)
                ->retry(3, 2000)
                ->get(rtrim($config['url'], '/')."/api/categories/{$categoryId}/products", ['page' => $page])
                ->throw();

            foreach ($response->json('data') ?? [] as $item) {
                $this->save($item);
                $seen[$item['id']] = true;
                $count++;
            }

            $lastPage = $response->json('meta.last_page');
            $page++;
        } while ($page <= $lastPage);

        return $count;
    }

    private function save(array $item): void
    {
        $name = $item['name_ua'] ?: $item['name'];

        $product = Product::firstOrNew(['core_id' => $item['id']]);

        // адрес задаём один раз: поставщик переименует товар — старая ссылка (и место в Google) не сломается.
        // id в конце — чтобы адрес был уникальным даже у товаров с одинаковым названием
        $product->slug ??= Str::slug($name, '-', 'uk').'-'.$item['id'];

        $product->fill([
            'name' => $name,
            'description' => $item['description_ua'] ?: $item['description'],
            'vendor' => $item['vendor'],
            'vendor_code' => $item['vendor_code'],
            'price' => $item['price'],
            'old_price' => $item['old_price'],
            'currency' => $item['currency'] ?? 'UAH',
            'is_available' => $item['is_available'],
            'params' => $item['params'],
            'pictures' => $item['pictures'],
            'group_id' => $item['group_id'],
            'core_category_id' => $item['category_id'],
        ])->save();
    }
}
