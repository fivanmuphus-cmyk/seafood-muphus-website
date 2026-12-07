<?php

namespace App\Filament\Resources\MenuItems\Tables;

use App\Filament\Resources\MenuItems\MenuItemResource;
use App\Models\MenuItem;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class MenuItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Yang belum terhubung ke menu induk (plating lama) di paling atas, lalu menu induk menurut nomor urutnya.
            ->modifyQueryUsing(fn ($query) => $query
                ->with('platings')
                ->withCount([
                    'platings',
                    'platings as andalan_count' => fn ($q) => $q->whereNotNull('badge')->where('badge', '!=', ''),
                ])
                ->orderByRaw("kind = 'plating' desc")
                ->orderBy('sort_order')
                ->orderBy('id'))
            ->columns([
                ImageColumn::make('image_path')->label('Foto')->disk('public')->square()
                    ->state(fn (MenuItem $record) => $record->thumbnailPath()),
                TextColumn::make('name')->label('Menu induk')->searchable()->sortable()
                    ->description(fn (MenuItem $record) => $record->isPlating() ? 'Belum terhubung: buka lalu pilih menu induknya' : null),
                TextColumn::make('category')->label('Kategori')
                    ->formatStateUsing(fn (?string $state) => config('muphus.menu_categories')[$state] ?? $state)
                    ->badge()->sortable(),
                TextColumn::make('variants')->label('Jenis')
                    ->state(fn (MenuItem $record) => count($record->variants ?? []) ?: null)
                    ->placeholder('-'),
                TextColumn::make('platings_count')->label('Plating')
                    ->badge()->color('warning')
                    ->formatStateUsing(fn ($state) => $state ?: '-'),
                TextColumn::make('andalan_count')->label('Andalan')
                    ->badge()->color('danger')
                    ->formatStateUsing(fn ($state) => $state ?: '-'),
                TextColumn::make('price')->label('Harga')
                    ->state(fn (MenuItem $record) => $record->priceLabel())
                    ->placeholder('-'),
                ToggleColumn::make('is_active')->label('Aktif'),
                TextColumn::make('sort_order')->label('Urutan')->sortable(),
            ])
            ->paginationPageOptions([25, 50, 100])
            ->filters([
                SelectFilter::make('category')->label('Kategori')->options(fn () => config('muphus.menu_categories')),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                ViewAction::make()->label('Detail')->iconButton()->tooltip('Detail'),
                EditAction::make()->label('Ubah')->iconButton()->tooltip('Ubah'),
                DeleteAction::make()->label('Hapus')->iconButton()->tooltip('Hapus')
                    ->modalDescription('Menu plating di dalam menu induk ini ikut terhapus. Tindakan ini tidak bisa dibatalkan.'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateIcon('heroicon-o-cake')
            ->emptyStateHeading('Belum ada menu')
            ->emptyStateDescription('Tambahkan menu induk dulu. Menu plating ditambahkan di dalam menu induknya.')
            ->emptyStateActions([
                Action::make('buat')
                    ->label('Tambah menu')
                    ->icon('heroicon-m-plus')
                    ->url(MenuItemResource::getUrl('create')),
            ]);
    }
}
