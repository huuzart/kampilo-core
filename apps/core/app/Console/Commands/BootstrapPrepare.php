<?php

namespace App\Console\Commands;

use App\Installation\BootstrapFailure;
use App\Installation\InstallationService;
use Illuminate\Console\Command;

final class BootstrapPrepare extends Command
{
    protected $signature = 'kampilo:bootstrap-prepare {--secret-file= : An existing private directory with a new absolute secret file path}';

    protected $description = 'Prepare one protected fresh Core installation without revealing its one-time secret';

    public function handle(InstallationService $installation): int
    {
        $file = $this->option('secret-file');
        if (! is_string($file) || $file === '') {
            $this->error('BOOTSTRAP_SECRET_FILE_REQUIRED');

            return self::FAILURE;
        }
        try {
            $installation->prepare($file);
            $this->info('BOOTSTRAP_PREPARED: het eenmalige geheim staat uitsluitend in het gekozen private bestand.');

            return self::SUCCESS;
        } catch (BootstrapFailure $error) {
            $this->error('BOOTSTRAP_REFUSED: '.$error->category);
        } catch (\Throwable) {
            $this->error('BOOTSTRAP_REFUSED: environment_unavailable');
        }

        return self::FAILURE;
    }
}
