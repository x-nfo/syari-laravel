<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Sample article that exercises every content-builder block type so the admin
 * builder and the React renderer can be verified without touching production data.
 */
class DemoArticleSeeder extends Seeder
{
    public function run(): void
    {
        $product = Product::query()->where('is_enabled', true)->orderBy('id')->first();

        $blocks = [
            [
                'type' => 'heading',
                'data' => ['text' => 'Merawat Tenun Warisan', 'level' => 'h2', 'align' => 'left'],
            ],
            [
                'type' => 'paragraph',
                'data' => ['content' => '<p>Setiap helai tenun Karima dibuat dengan tangan. <strong>Simpan dengan hati-hati</strong> agar warna tetap hidup.</p>'],
            ],
            [
                'type' => 'callout',
                'data' => ['variant' => 'tip', 'content' => "Cuci dengan tangan memakai air dingin.\nJangan gunakan pemutih.", 'source' => null],
            ],
            [
                'type' => 'spacer',
                'data' => ['size' => 'md', 'divider' => true],
            ],
            [
                'type' => 'two_columns',
                'data' => [
                    'ratio' => '50/50',
                    'left_type' => 'text',
                    'left_content' => '<p><strong>Penyimpanan.</strong> Lipat perlahan dan simpan di tempat kering.</p>',
                    'right_type' => 'text',
                    'right_content' => '<p><strong>Perawatan.</strong> Setrika dengan suhu rendah dan kain pelapis.</p>',
                ],
            ],
            [
                'type' => 'callout',
                'data' => ['variant' => 'quote', 'content' => 'Kain yang dirawat adalah cerita yang diteruskan.', 'source' => 'Tim Karima'],
            ],
        ];

        if ($product !== null) {
            $blocks[] = [
                'type' => 'product_card',
                'data' => [
                    'product_id' => $product->id,
                    'heading' => 'Pilih dari koleksi',
                    'cta_label' => 'Lihat Produk',
                ],
            ];
        }

        Article::query()->updateOrCreate(
            ['slug' => 'merawat-tenun-warisan'],
            [
                'title' => 'Merawat Tenun Warisan',
                'excerpt' => 'Panduan singkat merawat kain tenun agar awet lintas generasi.',
                'body' => '',
                'content' => $blocks,
                'is_published' => true,
                'published_at' => now(),
            ],
        );
    }
}
