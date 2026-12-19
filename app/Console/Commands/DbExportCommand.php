<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DbExportCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'db:export {path=storage/app/db-export.json : Path file output JSON}';

    /**
     * The console command description.
     */
    protected $description = 'Export seluruh data tabel aplikasi ke file JSON';

    /**
     * Tables to export in dependency order.
     *
     * @var array<int, string>
     */
    protected array $tables = [
        'users',
        'periodes',
        'kriterias',
        'sub_kriterias',
        'alternatifs',
        'nilais',
        'hasil_perhitungans',
    ];

    public function handle(): int
    {
        $path = $this->argument('path');
        $fullPath = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:\\\\/', $path)
            ? $path
            : base_path($path);

        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'tables' => [],
        ];

        foreach ($this->tables as $table) {
            if (!Schema::hasTable($table)) {
                $this->warn("Tabel '{$table}' tidak ditemukan, dilewati.");
                continue;
            }

            $rows = DB::table($table)
                ->get()
                ->map(fn ($row) => (array) $row)
                ->all();

            $payload['tables'][$table] = $rows;
            $this->line(" - {$table}: " . count($rows) . ' baris');
        }

        file_put_contents(
            $fullPath,
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );

        $this->info("Export selesai: {$fullPath}");

        return self::SUCCESS;
    }
}
