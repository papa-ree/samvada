<?php

namespace Bale\Samvada\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class PublishMigrationCommand extends Command
{
    protected $signature = 'samvada:publish-migration';

    protected $description = 'Publish migration stub bale/samvada ke database/migrations aplikasi';

    public function handle(): int
    {
        $sourceDir = __DIR__.'/../../database/migrations';

        if (! is_dir($sourceDir)) {
            $this->error('Direktori migration package tidak ditemukan: '.$sourceDir);

            return self::FAILURE;
        }

        $published = $skipped = 0;

        foreach (File::files($sourceDir) as $file) {
            $filename = $file->getFilename();

            if (! str_ends_with($filename, '.php.stub')) {
                continue;
            }

            $target = self::existingTarget(self::logicalName($filename));

            if ($target !== null) {
                $skipped++;
                $this->line(sprintf('  - Lewati (sudah ada): %s', basename($target)));

                continue;
            }

            $new = database_path('migrations/'.basename($filename, '.php.stub').'.php');
            File::copy($file->getRealPath(), $new);
            $published++;
            $this->line(sprintf('  + Dipublish: %s', basename($new)));
        }

        $this->info(sprintf('Selesai. Dipublish: %d, dilewati: %d.', $published, $skipped));

        return self::SUCCESS;
    }

    public static function logicalName(string $filename): string
    {
        $name = basename($filename, '.php.stub');

        return preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $name) ?? $name;
    }

    public static function existingTarget(string $logical): ?string
    {
        $matches = glob(database_path('migrations/*_'.$logical.'.php'));

        if (is_array($matches) && $matches !== []) {
            return $matches[0];
        }

        $legacy = database_path('migrations/'.$logical.'.php');

        return file_exists($legacy) ? $legacy : null;
    }
}
