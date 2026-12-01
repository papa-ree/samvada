<?php

namespace Bale\Samvada\Commands;

use Bale\Samvada\Services\ContextRegistry;
use Bale\Samvada\Services\ConversationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class LinkContextsCommand extends Command
{
    protected $signature = 'samvada:link-contexts {--dry-run : Hitung tautan baru tanpa menyimpannya}';

    protected $description = 'Tautkan data package (aduan, pengajuan) ke percakapan Samvada yang sudah ada';

    public function handle(ContextRegistry $registry, ConversationService $conversations): int
    {
        if ($registry->all() === []) {
            $this->warn('Tidak ada provider konteks yang terdaftar.');

            return self::SUCCESS;
        }

        if (blank(config('samvada.index_key'))) {
            $this->error('SAMVADA_INDEX_KEY belum diisi.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            DB::beginTransaction();
        }

        $created = 0;
        $failed = 0;

        try {
            foreach ($registry->all() as $provider) {
                // Generator provider bisa gagal saat membaca data (mis. dekripsi),
                // jadi kegagalan per provider tidak menghentikan provider lain.
                try {
                    foreach ($provider->phoneLinks() as $id => $phone) {
                        try {
                            $context = $conversations->link($provider->type(), (string) $id, $phone);

                            if ($context?->wasRecentlyCreated) {
                                $created++;
                            }
                        } catch (Throwable $e) {
                            $failed++;
                            report($e);
                        }
                    }
                } catch (Throwable $e) {
                    $failed++;
                    report($e);
                }
            }
        } finally {
            if ($dryRun) {
                DB::rollBack();
            }
        }

        $this->info($dryRun
            ? sprintf('%d tautan akan dibuat (dry run).', $created)
            : sprintf('%d tautan dibuat.', $created));

        if ($failed > 0) {
            $this->warn(sprintf('%d data dilewati karena error.', $failed));
        }

        return self::SUCCESS;
    }
}
