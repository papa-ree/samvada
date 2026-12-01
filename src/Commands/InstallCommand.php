<?php

namespace Bale\Samvada\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

class InstallCommand extends Command
{
    protected $signature = 'samvada:install';

    protected $description = 'Install bale/samvada: seed permission, publish migration, lalu jalankan';

    /** @var list<string> */
    protected array $tables = [
        'samvada_conversations',
        'samvada_messages',
        'samvada_contexts',
    ];

    public function handle(): int
    {
        $this->info('Install bale/samvada');

        $this->seedPermissions();

        $missing = array_values(array_filter(
            $this->tables,
            fn (string $table) => ! Schema::hasTable($table),
        ));

        if ($missing !== []) {
            $this->line('Tabel yang belum ada: '.implode(', ', $missing));

            if ($this->call('samvada:publish-migration') !== self::SUCCESS) {
                $this->error('Publish migration gagal.');

                return self::FAILURE;
            }

            if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
                $this->error('Migration gagal dijalankan.');

                return self::FAILURE;
            }
        }

        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table)) {
                $this->error('Tabel masih belum ada: '.$table);

                return self::FAILURE;
            }
        }

        $this->info('bale/samvada terpasang.');

        return self::SUCCESS;
    }

    protected function seedPermissions(): void
    {
        $permissions = [
            'samvada.read' => 'Melihat inbox WhatsApp Samvada.',
            'samvada.reply' => 'Menulis balasan dan catatan internal pada percakapan Samvada.',
        ];

        $model = config('permission.models.permission', Permission::class);

        foreach ($permissions as $name => $label) {
            $model::firstOrCreate(['name' => $name], ['guard_name' => 'web']);

            $this->line(sprintf('  + Permission: %s', $name));
        }
    }
}
