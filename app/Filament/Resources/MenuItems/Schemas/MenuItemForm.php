<?php

namespace App\Filament\Resources\MenuItems\Schemas;

use App\Models\MenuItem;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class MenuItemForm
{
    public static function configure(Schema $schema): Schema
    {
        // Plating lama yang belum terhubung ke menu induk dibuka dengan form singkat untuk menghubungkannya.
        $isOrphan = fn ($record) => $record?->kind === MenuItem::KIND_PLATING;
        $isInduk = fn ($record) => $record?->kind !== MenuItem::KIND_PLATING;

        $labelOptions = ['Terlaris' => 'Terlaris', 'Baru' => 'Baru'];

        $imageUpload = fn (string $label, bool|\Closure $required, string $help) => FileUpload::make('image_path')
            ->label($label)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(11264)
            ->imageResizeMode('contain')
            ->imageResizeTargetWidth('1600')
            ->disk('public')
            ->directory('menu')
            ->visibility('public')
            ->required($required)
            ->saveUploadedFileUsing(\App\Support\ImageOptimizer::saver('menu', 1200))
            ->helperText($help);

        return $schema
            ->components([
                // Hanya tampil untuk plating lama yang belum punya menu induk.
                Section::make('Hubungkan ke menu induk')
                    ->description('Menu plating harus diambil dari salah satu jenis menu induk. Pilih menu induknya, lalu jenisnya.')
                    ->columns(2)
                    ->visible($isOrphan)
                    ->schema([
                        Select::make('parent_id')
                            ->label('Menu induk')
                            ->options(fn () => MenuItem::query()->induk()->orderBy('name')->pluck('name', 'id')->toArray())
                            ->searchable()
                            ->required($isOrphan)
                            ->live()
                            ->afterStateUpdated(fn ($set) => $set('variant_name', null)),
                        Select::make('variant_name')
                            ->label('Jenis menu')
                            ->options(function ($get) {
                                $parent = $get('parent_id') ? MenuItem::query()->find($get('parent_id')) : null;

                                return collect($parent?->variants ?? [])
                                    ->pluck('name')->filter()->unique()
                                    ->mapWithKeys(fn ($name) => [$name => $name])->all();
                            })
                            ->placeholder('Pilih menu induk dulu')
                            ->searchable()
                            ->required($isOrphan),
                    ]),

                Section::make('Informasi menu')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(fn ($record) => $record?->kind === MenuItem::KIND_PLATING ? 'Nama di kartu' : 'Nama menu induk')
                            ->placeholder('Daging sapi')
                            ->helperText(fn ($record) => $record?->kind === MenuItem::KIND_PLATING
                                ? 'Boleh diubah.'
                                : 'Nama kelompok menu, misalnya Gurame atau Daging sapi. Jenis-jenisnya diisi di bagian "Jenis-jenis menu".')
                            ->required()
                            ->maxLength(255),
                        Select::make('category')
                            ->label('Kategori')
                            ->options(fn () => config('muphus.menu_categories'))
                            ->required($isInduk)
                            ->visible($isInduk)
                            ->live(),
                        Select::make('subcategory')
                            ->label('Subkategori Seafood')
                            ->options(fn () => config('muphus.menu_subcategories'))
                            ->placeholder('Tanpa subkategori')
                            ->visible(fn ($record, $get) => $record?->kind !== MenuItem::KIND_PLATING && $get('category') === 'seafood'),
                        Textarea::make('description')
                            ->label('Deskripsi singkat')
                            ->helperText('Satu kalimat tentang rasa atau tekstur, maksimal 150 karakter. Boleh kosong.')
                            ->maxLength(150)
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('Harga')
                    ->description('Isi harga tunggal, atau rentang (terendah dan tertinggi). Kosongkan keduanya bila harga ditampilkan per jenis di bawah.')
                    ->columns(3)
                    ->visible($isInduk)
                    ->schema([
                        TextInput::make('price')
                            ->label('Harga (atau terendah)')
                            ->numeric()->minValue(0)->prefix('Rp'),
                        TextInput::make('price_max')
                            ->label('Harga tertinggi')
                            ->numeric()->minValue(0)->prefix('Rp'),
                        TextInput::make('price_note')
                            ->label('Satuan')
                            ->placeholder('ons')
                            ->helperText('Contoh: ons. Tampil sebagai "Rp 50.000 / ons".')
                            ->maxLength(30),
                    ]),

                Section::make('Jenis-jenis menu')
                    ->description('Contoh untuk Daging sapi: Daging sapi panggang, Daging sapi goreng, Rendang. Jenis di sini yang nanti bisa dijadikan menu plating. Harga per jenis boleh kosong.')
                    ->collapsible()
                    ->visible($isInduk)
                    ->schema([
                        Repeater::make('variants')
                            ->label('Daftar jenis')
                            ->addActionLabel('Tambah jenis')
                            ->reorderable()
                            ->collapsible()
                            ->defaultItems(0)
                            ->columns(4)
                            ->schema([
                                TextInput::make('name')->label('Nama jenis')->required()->maxLength(120)->columnSpan(2)
                                    ->live(onBlur: true),
                                TextInput::make('price')->label('Harga')->numeric()->minValue(0)->prefix('Rp'),
                                Toggle::make('spicy')->label('Pedas')->inline(false),
                                TextInput::make('note')->label('Catatan (opsional)')->maxLength(160)->columnSpanFull()
                                    ->helperText('Contoh: isi atau komposisi hidangan.'),
                            ])
                            ->columnSpanFull(),
                    ]),

                Section::make('Menu plating')
                    ->description('Tambahkan tampilan plating dari jenis di atas. Menu plating berlabel (Terlaris atau Baru) otomatis pindah ke "Menu andalan" dan tampil di Beranda. Jenis baru ditambahkan dulu di "Jenis-jenis menu".')
                    ->collapsible()
                    ->visible($isInduk)
                    ->schema([
                        Repeater::make('platings')
                            ->relationship('platings')
                            ->label('Daftar menu plating')
                            ->addActionLabel('Tambah menu plating')
                            ->collapsible()
                            ->defaultItems(0)
                            ->columns(2)
                            ->itemLabel(fn (array $state): ?string => $state['variant_name'] ?? null)
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => [...$data, 'kind' => MenuItem::KIND_PLATING])
                            ->schema([
                                Select::make('variant_name')
                                    ->label('Jenis menu')
                                    ->options(fn ($get) => collect($get('../../variants') ?? [])
                                        ->pluck('name')->filter()->unique()
                                        ->mapWithKeys(fn ($name) => [$name => $name])->all())
                                    ->placeholder('Pilih jenis')
                                    ->required()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                Select::make('badge')
                                    ->label('Label')
                                    ->options($labelOptions)
                                    ->placeholder('Tanpa label')
                                    ->helperText('Terlaris atau Baru: pindah ke Menu andalan dan Beranda.'),
                                $imageUpload('Foto plating', true, 'Taruh hidangan di tengah. JPG, PNG, atau WebP, maksimal 11 MB (otomatis dikompres ke WebP).')
                                    ->columnSpanFull(),
                                TextInput::make('name')
                                    ->label('Nama di kartu (opsional)')
                                    ->placeholder('Kosongkan agar mengikuti nama jenis')
                                    ->maxLength(255),
                                TextInput::make('sort_order')
                                    ->label('Urutan')
                                    ->helperText('Berlaku di daftarnya: Menu plating, atau Menu andalan bila berlabel. Nomor sama: yang lain bergeser otomatis. 0 = paling bawah.')
                                    ->numeric()->minValue(0)->default(0)->required(),
                                Toggle::make('is_active')->label('Aktif (tampil di website)')->default(true),
                            ])
                            ->columnSpanFull(),
                    ]),

                Section::make('Foto dan tampilan')
                    ->columns(2)
                    ->schema([
                        $imageUpload(
                            'Foto',
                            $isOrphan,
                            'Foto kecil di "Menu lengkap". Bila kosong, dipakai foto plating pertama dari jenis-jenisnya. JPG, PNG, atau WebP, maksimal 11 MB.',
                        )->columnSpanFull(),
                        Select::make('badge')
                            ->label('Label')
                            ->options($labelOptions)
                            ->placeholder('Tanpa label')
                            ->visible($isOrphan)
                            ->helperText('Terlaris atau Baru: pindah ke Menu andalan dan Beranda.'),
                        TextInput::make('sort_order')
                            ->label('Urutan')
                            ->helperText('Nomor urut di "Menu lengkap". Bila sama dengan menu lain, menu lain bergeser otomatis. 0 = paling bawah.')
                            ->numeric()->minValue(0)->default(0)->required(),
                        Toggle::make('is_active')->label('Aktif (tampil di website)')->default(true),
                    ]),
            ]);
    }
}
