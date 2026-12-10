<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CowrieActivityIndexesTest extends TestCase
{
    public function test_activity_indexes_can_be_added_and_rolled_back_without_removing_existing_indexes(): void
    {
        foreach ([
            '2026_05_05_000001_create_threat_ips_table.php',
            '2026_05_06_000001_create_cowrie_sessions_table.php',
            '2026_05_06_000002_create_cowrie_logins_table.php',
            '2026_05_06_000003_create_cowrie_commands_table.php',
            '2026_05_06_000004_create_cowrie_downloads_table.php',
            '2026_05_09_230244_add_is_interesting_to_cowrie_sessions_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        $migration = require glob(database_path('migrations/*_add_cowrie_activity_indexes.php'))[0];
        $migration->up();

        $this->assertTrue(Schema::hasIndex('cowrie_sessions', ['started_at']));
        $this->assertTrue(Schema::hasIndex('cowrie_sessions', ['is_interesting', 'started_at']));
        foreach (['cowrie_logins', 'cowrie_commands', 'cowrie_downloads'] as $table) {
            $this->assertTrue(Schema::hasIndex($table, ['timestamp']));
        }

        $migration->down();

        $this->assertFalse(Schema::hasIndex('cowrie_sessions', ['started_at']));
        $this->assertFalse(Schema::hasIndex('cowrie_sessions', ['is_interesting', 'started_at']));
        $this->assertTrue(Schema::hasIndex('cowrie_sessions', ['is_interesting']));
        $this->assertTrue(Schema::hasIndex('cowrie_sessions', ['ip_id']));
        foreach (['cowrie_logins', 'cowrie_commands', 'cowrie_downloads'] as $table) {
            $this->assertFalse(Schema::hasIndex($table, ['timestamp']));
        }
    }
}
