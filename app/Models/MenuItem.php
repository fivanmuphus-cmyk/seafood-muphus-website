<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dua jenis data dalam satu tabel:
 * - kind "induk"   : menu induk beserta jenis-jenisnya (varian). Tampil di "Menu lengkap".
 * - kind "plating" : hidangan bergambar yang diambil dari salah satu jenis (varian) menu induk.
 *                    Tanpa label tampil di "Menu plating"; berlabel (Terlaris/Baru) tampil di "Menu andalan".
 */
class MenuItem extends Model
{
    public const KIND_INDUK = 'induk';

    public const KIND_PLATING = 'plating';

    protected $fillable = [
        'kind', 'parent_id', 'variant_name',
        'name', 'category', 'subcategory', 'description', 'variants',
        'price', 'price_max', 'price_note', 'image_path', 'badge',
        'show_on_home', 'show_as_card', 'show_in_list', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'price_max' => 'integer',
            'variants' => 'array',
            'show_on_home' => 'boolean',
            'show_as_card' => 'boolean',
            'show_in_list' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** Menu induk dari hidangan plating ini. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Hidangan plating yang diambil dari menu induk ini. */
    public function platings(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->where('kind', self::KIND_PLATING);
    }

    public function isPlating(): bool
    {
        return $this->kind === self::KIND_PLATING;
    }

    public function scopeInduk(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_INDUK);
    }

    public function scopePlating(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_PLATING);
    }

    /** Urutan tampil di dalam daftarnya sendiri (nomor kecil dulu). */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    protected static function booted(): void
    {
        static::saving(function (MenuItem $item) {
            // Yang punya menu induk pasti hidangan plating.
            if ($item->parent_id) {
                $item->kind = self::KIND_PLATING;
            }

            if ($item->kind === self::KIND_PLATING && $item->parent_id) {
                $parent = self::query()->find($item->parent_id);

                if ($parent) {
                    // Mengikuti kategori menu induknya (dipakai untuk saringan di halaman Menu).
                    $item->category = $parent->category;
                    $item->subcategory = $parent->subcategory;

                    // Nama kartu terisi otomatis dari jenis yang dipilih bila dikosongkan.
                    if (blank($item->name) && filled($item->variant_name)) {
                        $item->name = self::composeName($parent->name, $item->variant_name);
                    }
                }
            }
        });

        // Menghapus menu induk ikut menghapus menu plating di dalamnya.
        static::deleting(function (MenuItem $item) {
            if ($item->kind !== self::KIND_PLATING) {
                $item->platings()->get()->each->delete();
            }
        });

        // Nomor urutan dirapikan otomatis setiap menu disimpan atau dihapus.
        static::saved(fn (MenuItem $item) => static::normalizeOrder($item));
        static::deleted(fn () => static::normalizeOrder());
    }

    /** Nama kartu plating: nama jenis saja bila sudah memuat nama induknya, selain itu "Induk Jenis". */
    public static function composeName(string $parentName, string $variantName): string
    {
        return str_contains(mb_strtolower($variantName), mb_strtolower($parentName))
            ? $variantName
            : $parentName . ' ' . $variantName;
    }

    /** Daftar tempat menu ini tampil: induk (Menu lengkap), plating (Menu plating), atau andalan (Menu andalan). */
    public static function groupOf(?string $kind, ?string $badge): string
    {
        if ($kind !== self::KIND_PLATING) {
            return 'induk';
        }

        return filled($badge) ? 'andalan' : 'plating';
    }

    /**
     * Merapikan nomor urutan menjadi 1, 2, 3, dst. di dalam tiap daftar (induk, plating, andalan).
     * Setiap daftar punya nomor sendiri, jadi nomor yang sama di daftar berbeda tidak masalah.
     * - Di dalam satu daftar tidak ada nomor kembar.
     * - Menu yang baru disimpan menempati nomor yang dimintanya; menu lain bergeser otomatis.
     * - Menu baru bernomor 0, atau menu yang pindah daftar (misalnya diberi label) tanpa nomor baru,
     *   masuk paling bawah daftar tujuannya.
     */
    public static function normalizeOrder(?self $anchor = null): void
    {
        $moved = false;
        $movingDown = false;

        if ($anchor && ! $anchor->wasRecentlyCreated) {
            $before = self::groupOf($anchor->getOriginal('kind') ?? $anchor->kind, $anchor->getOriginal('badge'));
            $after = self::groupOf($anchor->kind, $anchor->badge);

            if ($before !== $after) {
                $moved = ! $anchor->wasChanged('sort_order');
            } elseif ($anchor->wasChanged('sort_order')) {
                $old = $anchor->getOriginal('sort_order');
                $movingDown = $old !== null && (int) $old < (int) $anchor->sort_order;
            }
        }

        $groups = static::query()->get()->groupBy(fn (self $item) => self::groupOf($item->kind, $item->badge));

        foreach ($groups as $items) {
            $sorted = $items->sortBy(function (self $item) use ($anchor, $moved, $movingDown) {
                $isAnchor = $anchor && $item->getKey() === $anchor->getKey();
                $order = (int) $item->sort_order;

                if ($isAnchor && ($moved || ($anchor->wasRecentlyCreated && $order <= 0))) {
                    $order = PHP_INT_MAX;
                }

                // Bila nomornya sama: menu yang baru disimpan menang (naik ke atas, atau turun bila memang digeser ke bawah).
                $tie = $isAnchor ? ($movingDown ? 2 : 0) : 1;

                return [$order, $tie, $item->getKey()];
            })->values();

            foreach ($sorted as $index => $item) {
                $number = $index + 1;

                if ((int) $item->sort_order !== $number) {
                    static::query()->whereKey($item->getKey())->toBase()->update(['sort_order' => $number]);
                }

                if ($anchor && $item->getKey() === $anchor->getKey()) {
                    $anchor->setAttribute('sort_order', $number);
                    $anchor->syncOriginalAttribute('sort_order');
                }
            }
        }
    }

    /** Di bagian mana saja menu ini tampil di website (sama dengan aturan di MenuController). */
    public function placements(): array
    {
        if (! $this->is_active) {
            return ['Tidak tampil'];
        }

        $places = [];

        if ($this->isPlating() && filled($this->badge)) {
            $places[] = 'Menu andalan';

            // Beranda memuat 4 menu andalan pertama menurut nomor urutnya.
            if ($this->sort_order >= 1 && $this->sort_order <= 4) {
                $places[] = 'Beranda';
            }
        } elseif ($this->isPlating()) {
            $places[] = 'Menu plating';
        } elseif (filled($this->category)) {
            $places[] = 'Menu lengkap';
        }

        return $places ?: ['Tidak tampil'];
    }

    /** Jenis (varian) di menu induk yang dipilih untuk hidangan plating ini. */
    public function sourceVariant(): ?array
    {
        if (! $this->isPlating() || blank($this->variant_name) || ! $this->parent) {
            return null;
        }

        return collect($this->parent->variants ?? [])
            ->first(fn ($variant) => ($variant['name'] ?? null) === $this->variant_name);
    }

    /** Foto kecil di Menu lengkap: foto milik menu induk, atau foto plating pertama dari jenis-jenisnya. */
    public function thumbnailPath(): ?string
    {
        if (filled($this->image_path)) {
            return $this->image_path;
        }

        return $this->platings
            ->first(fn (self $plating) => $plating->is_active && filled($plating->image_path))
            ?->image_path;
    }

    /** Deskripsi kartu: milik sendiri, atau catatan dari jenis menu induknya. */
    public function descriptionText(): ?string
    {
        return $this->description ?: ($this->sourceVariant()['note'] ?? null) ?: null;
    }

    public function categoryLabel(): string
    {
        return config('muphus.menu_categories')[$this->category] ?? 'Lainnya';
    }

    public function subcategoryLabel(): ?string
    {
        return $this->subcategory ? (config('muphus.menu_subcategories')[$this->subcategory] ?? null) : null;
    }

    /** [harga terendah, harga tertinggi]; dari kolom harga, dari jenis menu induk (plating), atau dari varian. */
    public function priceRange(): array
    {
        if ($this->isPlating() && ! $this->price) {
            $price = (int) ($this->sourceVariant()['price'] ?? 0);

            if ($price > 0) {
                return [$price, null];
            }
        }

        $prices = collect($this->variants ?? [])->pluck('price')->filter()->map(fn ($p) => (int) $p);

        $min = $this->price ?: $prices->min();
        $max = $this->price_max ?: $prices->max();

        return [$min ?: null, $max ?: null];
    }

    /** Contoh: "Rp 50.000 – 65.000", "Rp 188.000", "Rp 50.000 / ons". Null bila tidak ada harga. */
    public function priceLabel(): ?string
    {
        [$min, $max] = $this->priceRange();

        if (! $min) {
            return null;
        }

        $format = fn (int $n): string => number_format($n, 0, ',', '.');
        $label = ($max && $max > $min) ? 'Rp ' . $format($min) . ' – ' . $format($max) : 'Rp ' . $format($min);

        return $this->price_note ? $label . ' / ' . $this->price_note : $label;
    }

    /** Harga singkat seperti di menu cetak: 35000 menjadi "35K". */
    public static function shortPrice(?int $price): ?string
    {
        if (! $price) {
            return null;
        }

        return $price % 1000 === 0 ? ($price / 1000) . 'K' : number_format($price, 0, ',', '.');
    }
}
