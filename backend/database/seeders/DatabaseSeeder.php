<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database from database/seeder/seeder.sql.
     */
    public function run(): void
    {
        $seederPath = dirname(base_path()) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'seeder' . DIRECTORY_SEPARATOR . 'seeder.sql';

        if (! is_file($seederPath)) {
            throw new RuntimeException("SQL seeder file not found at: {$seederPath}");
        }

        $sql = file_get_contents($seederPath);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException("SQL seeder file is empty or unreadable: {$seederPath}");
        }

        DB::unprepared($sql);
    }
}
