<?php

namespace App\Console\Commands;

use App\Models\Website;
use Illuminate\Console\Command;

class ImportWebsite extends Command
{
    protected $signature = 'monitor:import {file? : Path ke file JSON (default: storage/app/websites.json)}';
    protected $description = 'Impor atau perbarui daftar website monitoring dari file JSON';

    public function handle(): int
    {
        $path = $this->argument('file') ?? storage_path('app/websites.json');

        if (!file_exists($path)) {
            $this->error("File tidak ditemukan: {$path}");
            return self::FAILURE;
        }

        $items = json_decode(file_get_contents($path), true);

        if (!is_array($items)) {
            $this->error('Format JSON tidak valid. Pastikan berisi array objek website.');
            return self::FAILURE;
        }

        $created = 0;
        $updated = 0;
        $importedUrls = [];

        foreach ($items as $index => $item) {
            if (empty($item['name']) || empty($item['url'])) {
                $this->warn("Baris #{$index} dilewati: 'name' dan 'url' wajib diisi.");
                continue;
            }

            $normalizedUrl = rtrim(trim($item['url']), '/');
            $importedUrls[] = $normalizedUrl;

            $website = Website::updateOrCreate(
                ['url' => $normalizedUrl],
                [
                    'name' => trim($item['name']),
                    'keyword' => isset($item['keyword']) && trim($item['keyword']) !== ''
                        ? trim($item['keyword'])
                        : null,
                    'weight' => max(1, (int) ($item['weight'] ?? 1)),
                    'verify_ssl' => (bool) ($item['verify_ssl'] ?? true),
                    'is_active' => (bool) ($item['is_active'] ?? true),
                ]
            );

            $website->wasRecentlyCreated ? $created++ : $updated++;
        }

        if (empty($importedUrls)) {
            $this->error('Tidak ada data website valid yang dapat diimpor. Proses dibatalkan agar situs aktif tidak ikut nonaktif.');
            return self::FAILURE;
        }

        $deactivated = Website::whereNotIn('url', $importedUrls)
            ->where('is_active', true)
            ->update(['is_active' => false]);

        $this->info("Selesai! Ditambahkan: {$created}, Diperbarui: {$updated}, Dinonaktifkan: {$deactivated}.");

        return self::SUCCESS;
    }
}
