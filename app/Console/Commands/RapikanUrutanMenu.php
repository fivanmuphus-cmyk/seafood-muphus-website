<?php

namespace App\Console\Commands;

use App\Models\MenuItem;
use Illuminate\Console\Command;

class RapikanUrutanMenu extends Command
{
    protected $signature = 'muphus:rapikan-urutan-menu';

    protected $description = 'Merapikan nomor urutan menu per daftar (andalan, plating, induk) dan menampilkan hasilnya.';

    public function handle(): int
    {
        MenuItem::normalizeOrder();

        $items = MenuItem::query()->with('parent')->ordered()->get();

        $groups = [
            'Menu andalan (plating berlabel)' => fn (MenuItem $m) => $m->isPlating() && filled($m->badge),
            'Menu plating' => fn (MenuItem $m) => $m->isPlating() && blank($m->badge),
            'Menu induk (Menu lengkap)' => fn (MenuItem $m) => ! $m->isPlating(),
        ];

        foreach ($groups as $title => $filter) {
            $this->newLine();
            $this->info($title);

            $rows = $items->filter($filter);

            if ($rows->isEmpty()) {
                $this->line('  (kosong)');
            }

            foreach ($rows as $m) {
                $extra = $m->isPlating()
                    ? ($m->parent ? "  <- {$m->parent->name} > {$m->variant_name}" : '  <- BELUM TERHUBUNG ke menu induk')
                    : '';
                $label = $m->badge ? "  [{$m->badge}]" : '';

                $this->line(sprintf('  %3d. %s%s%s', $m->sort_order, $m->name, $label, $extra));
            }
        }

        $orphans = $items->filter(fn (MenuItem $m) => $m->isPlating() && ! $m->parent)->count();

        $this->newLine();
        $orphans > 0
            ? $this->warn("{$orphans} menu plating belum terhubung ke menu induk. Buka menunya di admin, pilih menu induk dan jenisnya.")
            : $this->info('Semua menu plating sudah terhubung ke menu induk.');

        return self::SUCCESS;
    }
}
