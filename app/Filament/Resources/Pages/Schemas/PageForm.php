<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Models\Page;
use Closure;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')
                ->label('Judul Halaman')
                ->required()
                ->maxLength(255)
                ->live(onBlur: true)
                ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                    if (filled($state) && blank($get('slug'))) {
                        $set('slug', Page::normalizeSlug($state));
                    }
                }),
            TextInput::make('slug')
                ->label('Slug URL')
                ->required()
                ->maxLength(255)
                ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                ->unique(ignoreRecord: true)
                ->live(onBlur: true)
                ->rules([
                    static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                        if (is_string($value) && Page::isReservedSlug($value)) {
                            $fail('Slug ini dicadangkan oleh rute sistem dan tidak dapat digunakan.');
                        }
                    },
                ])
                ->validationMessages([
                    'regex' => 'Slug hanya boleh berisi huruf kecil, angka, dan tanda hubung (-), tanpa spasi atau karakter khusus.',
                    'unique' => 'Slug ini sudah digunakan oleh halaman lain.',
                ])
                ->helperText(static function (Get $get): string {
                    $slug = Page::normalizeSlug((string) ($get('slug') ?? ''));

                    return $slug !== ''
                        ? "URL Storefront: /id/{$slug} (dan /en/{$slug})"
                        : 'Hanya huruf kecil, angka, dan tanda hubung (-). Otomatis dibuat dari judul jika dikosongkan.';
                }),
            RichEditor::make('body')
                ->label('Konten')
                ->required()
                ->columnSpanFull(),
            Toggle::make('is_published')
                ->label('Terbitkan')
                ->default(false)
                ->helperText('Aktifkan agar halaman dapat diakses publik di storefront. Halaman draft mengembalikan 404 bagi pengunjung.'),
        ]);
    }
}
