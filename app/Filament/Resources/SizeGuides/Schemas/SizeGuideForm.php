<?php

namespace App\Filament\Resources\SizeGuides\Schemas;

use App\Models\SizeGuide;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class SizeGuideForm
{
    /**
     * Upper bound for dynamic measurement columns to keep the storefront table usable.
     */
    public const int MAX_MEASUREMENT_COLUMNS = 8;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Template')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Template')
                            ->placeholder('Contoh: Gamis Regular Fit')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->columnSpanFull(),
                        Select::make('unit_default')
                            ->label('Satuan Default')
                            ->options([
                                'cm' => 'Sentimeter (cm)',
                                'in' => 'Inci (in)',
                            ])
                            ->default('cm')
                            ->required()
                            ->native(false),
                        TextInput::make('tolerance_note')
                            ->label('Catatan Toleransi Jahitan')
                            ->placeholder('Toleransi ukuran ± 1–2 cm karena produksi massal')
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->dehydrateStateUsing(static fn (?string $state): ?string => filled($state) ? trim($state) : null),
                    ]),

                Section::make('Dimensi Pengukuran')
                    ->description('Tambahkan kolom dimensi (mis. Lingkar Dada, Panjang Badan). Kolom "Size" selalu tersedia sebagai kolom pertama dan sticky di sisi kiri storefront.')
                    ->schema([
                        Repeater::make('measurement_columns')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah Kolom Dimensi')
                            ->default([
                                ['label' => 'Lingkar Dada'],
                                ['label' => 'Panjang Badan'],
                                ['label' => 'Lebar Bahu'],
                            ])
                            ->schema([
                                TextInput::make('label')
                                    ->label('Nama Kolom')
                                    ->placeholder('Lingkar Dada')
                                    ->required()
                                    ->distinct()
                                    ->maxLength(60),
                            ]),
                    ]),

                Section::make('Baris Ukuran')
                    ->description('Isi nilai per ukuran. Nilai numerik dikonversi otomatis (cm ⇄ in) di storefront.')
                    ->schema([
                        Repeater::make('measurement_rows')
                            ->hiddenLabel()
                            ->addActionLabel('Tambah Baris Ukuran')
                            ->default([
                                ['Size' => 'S'],
                                ['Size' => 'M'],
                                ['Size' => 'L'],
                                ['Size' => 'XL'],
                            ])
                            ->table(static fn (Get $get): array => self::resolveTableColumns($get))
                            ->schema(static fn (Get $get): array => self::resolveTableFields($get)),
                    ]),
            ]);
    }

    /**
     * Build the reactive table columns: a fixed sticky "Size" column followed by
     * one column per admin-defined measurement dimension.
     *
     * @return array<int, TableColumn>
     */
    public static function resolveTableColumns(Get $get): array
    {
        return [
            TableColumn::make('Size')->width('6rem'),
            ...array_map(
                static fn (string $label): TableColumn => TableColumn::make($label),
                self::measurementColumnLabels($get),
            ),
        ];
    }

    /**
     * Build the reactive table fields matching {@see resolveTableColumns()}.
     *
     * @return array<int, TextInput>
     */
    public static function resolveTableFields(Get $get): array
    {
        return [
            TextInput::make('Size')
                ->placeholder('M')
                ->required()
                ->maxLength(20)
                ->extraInputAttributes(['style' => 'min-width: 5rem;']),
            ...array_map(
                static fn (string $label): TextInput => TextInput::make(Str::slug($label, '_').'__'.$label)
                    ->label($label)
                    ->placeholder('100')
                    ->numeric()
                    ->extraInputAttributes(['style' => 'min-width: 7rem;']),
                self::measurementColumnLabels($get),
            ),
        ];
    }

    /**
     * @return list<string>
     */
    private static function measurementColumnLabels(Get $get): array
    {
        /** @var array<int, array<string, mixed>> $columns */
        $columns = is_array($get('measurement_columns')) ? $get('measurement_columns') : [];

        $labels = [];
        foreach ($columns as $column) {
            $label = trim((string) ($column['label'] ?? ''));
            if ($label !== '' && ! in_array($label, $labels, true)) {
                $labels[] = $label;
            }
        }

        return array_slice($labels, 0, self::MAX_MEASUREMENT_COLUMNS);
    }

    /**
     * Convert a persisted SizeGuide model into the builder's UI state.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function hydrateFromRecord(array $data): array
    {
        /** @var array<int, string> $columns */
        $columns = $data['columns'];
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $data['rows'];

        $dimensions = array_values(array_filter(
            array_map(static fn ($column): string => (string) $column, $columns),
            static fn (string $column): bool => $column !== 'Size',
        ));

        return [
            ...$data,
            'measurement_columns' => array_map(static fn (string $label): array => ['label' => $label], $dimensions),
            'measurement_rows' => array_map(static function (array $row) use ($dimensions): array {
                $mapped = ['Size' => (string) ($row['Size'] ?? '')];
                foreach ($dimensions as $label) {
                    $mapped[Str::slug($label, '_').'__'.$label] = isset($row[$label]) && $row[$label] !== '' ? (string) $row[$label] : null;
                }

                return $mapped;
            }, $rows),
        ];
    }

    /**
     * Convert the builder's UI state into the persisted columns/rows structure.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function dehydrateToRecord(array $data): array
    {
        /** @var array<int, array<string, mixed>> $columnsInput */
        $columnsInput = $data['measurement_columns'] ?? [];
        /** @var array<int, array<string, mixed>> $rowsInput */
        $rowsInput = $data['measurement_rows'] ?? [];

        $dimensions = [];
        foreach ($columnsInput as $column) {
            $label = trim((string) ($column['label'] ?? ''));
            if ($label !== '' && $label !== 'Size' && ! in_array($label, $dimensions, true)) {
                $dimensions[] = $label;
            }
        }
        $dimensions = array_slice($dimensions, 0, self::MAX_MEASUREMENT_COLUMNS);

        $rows = [];
        foreach ($rowsInput as $row) {
            $size = trim((string) ($row['Size'] ?? ''));
            if ($size === '') {
                continue;
            }

            $normalized = ['Size' => $size];
            foreach ($dimensions as $label) {
                $value = $row[Str::slug($label, '_').'__'.$label] ?? null;
                $normalized[$label] = is_numeric($value) ? (float) $value : null;
            }
            $rows[] = $normalized;
        }

        unset($data['measurement_columns'], $data['measurement_rows']);

        $data['columns'] = ['Size', ...$dimensions];
        $data['rows'] = $rows;
        $data['unit_default'] = in_array($data['unit_default'] ?? 'cm', ['cm', 'in'], true) ? $data['unit_default'] : 'cm';

        return $data;
    }

    /**
     * Prepare a record for duplication with a unique name so the admin can tweak it.
     */
    public static function replicate(SizeGuide $record): SizeGuide
    {
        /** @var SizeGuide $copy */
        $copy = $record->replicate();
        $copy->name = Str::limit($record->name, 240, '').' (Copy)';
        $copy->save();

        return $copy;
    }
}
