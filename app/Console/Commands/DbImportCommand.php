<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DbImportCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'db:import
                            {path=storage/app/db-export.json : Path file JSON hasil db:export}
                            {--no-truncate : Jangan kosongkan tabel sebelum import}';

    /**
     * The console command description.
     */
    protected $description = 'Import data tabel aplikasi dari file JSON hasil db:export';

    /**
     * Tables in dependency order.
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

        if (!is_file($fullPath)) {
            $this->error("File tidak ditemukan: {$fullPath}");
            return self::FAILURE;
        }

        $decoded = json_decode(file_get_contents($fullPath), true);
        if (!is_array($decoded) || !isset($decoded['tables']) || !is_array($decoded['tables'])) {
            $this->error('Format JSON tidak valid. Pastikan file berasal dari php artisan db:export.');
            return self::FAILURE;
        }

        $driver = DB::getDriverName();
        $truncate = !$this->option('no-truncate');

        try {
            $this->setForeignKeyChecks($driver, false);

            if ($truncate) {
                foreach (array_reverse($this->tables) as $table) {
                    if (isset($decoded['tables'][$table]) && Schema::hasTable($table)) {
                        DB::table($table)->truncate();
                    }
                }
            }

            foreach ($this->tables as $table) {
                $rows = $decoded['tables'][$table] ?? null;
                if ($rows === null || !Schema::hasTable($table)) {
                    continue;
                }

                if (count($rows) > 0) {
                    foreach (array_chunk($rows, 500) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }

                $this->line(" - {$table}: " . count($rows) . ' baris diimport');
            }
        } finally {
            $this->setForeignKeyChecks($driver, true);
        }

        $this->info('Import database selesai.');

        return self::SUCCESS;
    }

    protected function setForeignKeyChecks(string $driver, bool $enabled): void
    {
        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=' . ($enabled ? '1' : '0') . ';');
        } elseif ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ' . ($enabled ? 'ON' : 'OFF') . ';');
        }
    }
}
