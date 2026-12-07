<?php

use App\Models\MenuItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            // "induk" = menu induk beserta jenisnya (Menu lengkap); "plating" = hidangan bergambar dari salah satu jenis.
            $table->string('kind', 10)->default('induk')->index()->after('id');
            $table->foreignId('parent_id')->nullable()->after('kind')->constrained('menu_items')->nullOnDelete();
            $table->string('variant_name')->nullable()->after('parent_id');
        });

        $norm = fn (?string $text): string => (string) Str::of((string) $text)->lower()->squish();
        $variantsOf = function ($row): array {
            $decoded = is_string($row->variants) ? json_decode($row->variants, true) : $row->variants;

            return is_array($decoded) ? $decoded : [];
        };

        $rows = DB::table('menu_items')->get();

        // Hidangan tunggal yang tampil sebagai kartu bergambar (tanpa varian) menjadi "plating".
        $platingIds = $rows
            ->filter(fn ($row) => $row->show_as_card && filled($row->image_path) && $variantsOf($row) === [])
            ->pluck('id');

        if ($platingIds->isNotEmpty()) {
            DB::table('menu_items')->whereIn('id', $platingIds)->update(['kind' => 'plating']);
        }

        // Hubungkan tiap plating ke jenis (varian) milik menu induknya bila namanya cocok.
        $parents = $rows->reject(fn ($row) => $platingIds->contains($row->id));

        foreach ($rows->whereIn('id', $platingIds) as $plating) {
            $name = $norm($plating->name);
            $match = null;

            foreach ($parents as $parent) {
                foreach ($variantsOf($parent) as $variant) {
                    $variantName = $norm($variant['name'] ?? '');

                    if ($variantName === '') {
                        continue;
                    }

                    if ($variantName === $name || $norm($parent->name . ' ' . $variantName) === $name) {
                        $match = [$parent->id, $variant['name']];
                        break 2;
                    }
                }
            }

            if ($match) {
                DB::table('menu_items')->where('id', $plating->id)->update(['parent_id' => $match[0], 'variant_name' => $match[1]]);
            }
        }

        // Nomor urutan dirapikan per daftar: induk, plating, dan andalan masing-masing mulai dari 1.
        MenuItem::normalizeOrder();
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['kind', 'variant_name']);
        });
    }
};
