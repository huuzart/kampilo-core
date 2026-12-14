<?php

namespace App\Console\Commands;

use App\Installation\BootstrapFailure;
use App\Installation\BootstrapFiles;
use App\Installation\InstallationService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class BootstrapInstall extends Command
{
    protected $signature = 'kampilo:bootstrap-install
        {--secret-file= : Absolute private file prepared locally}
        {--identity-file= : Absolute private JSON input; no secret arguments}
        {--verify-live-database : Read-only validation against the approved LIVE reference}
        {--readback-live-installation : Read-only installed marker and migration batches}';

    protected $description = 'Install Core using the same protected operation as the web installer';

    public function handle(InstallationService $installation, BootstrapFiles $files): int
    {
        if ($this->option('verify-live-database') === true || $this->option('readback-live-installation') === true) {
            try {
                $readback = $installation->verifyFirstInstallDatabase($this->option('readback-live-installation') !== true);
                $this->info(is_string($readback) ? 'FIRST_INSTALL_DATABASE_EMPTY: '.$readback : json_encode($readback, JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            } catch (BootstrapFailure $error) {
                $this->error('FIRST_INSTALL_DATABASE_REFUSED: '.$error->category);
            } catch (\Throwable) {
                $this->error('FIRST_INSTALL_DATABASE_UNAVAILABLE');
            }

            return self::FAILURE;
        }

        $file = $this->option('secret-file');
        $identityFile = $this->option('identity-file');
        if (! is_string($file) || $file === '') {
            $this->error('BOOTSTRAP_SECRET_FILE_REQUIRED');

            return self::FAILURE;
        }
        if ($identityFile === null && ! $this->input->isInteractive()) {
            $this->error('BOOTSTRAP_INTERACTIVE_INPUT_REQUIRED');

            return self::FAILURE;
        }
        try {
            if ($identityFile !== null) {
                if (! is_string($identityFile)) {
                    throw new \UnexpectedValueException;
                }
                if ($identityFile === '') {
                    throw new BootstrapFailure('invalid_identity_file');
                }
                $identity = $files->readIdentity($identityFile);
            } else {
                $identity = [];
                $identity['name'] = $this->ask('Achternaam van de installatiebeheerder');
                $identity['first_name'] = $this->ask('Voornaam van de installatiebeheerder');
                $identity['email'] = $this->ask('E-mailadres van de installatiebeheerder');
                $identity['address_street'] = $this->ask('Straat');
                $identity['address_number'] = $this->ask('Huisnummer');
                $identity['address_postal_code'] = $this->ask('Postcode');
                $identity['address_city'] = $this->ask('Plaats');
                $identity['address_country'] = $this->ask('Land');
                $identity['phone'] = $this->ask('Telefoonnummer');
                $identity['password'] = $this->secret('Nieuw wachtwoord (minimaal 12 tekens)', false);
                $identity['password_confirmation'] = $this->secret('Bevestig het nieuwe wachtwoord', false);
                if (count(array_filter($identity, 'is_string')) !== count($identity)) {
                    throw new BootstrapFailure('identity_input_required');
                }
            }
            $installation->installFromFile($file, $identity);
            $this->info('CORE_INSTALLED: verifieer het e-mailadres en stel MFA in. Er zijn geen tenantrechten toegekend.');

            return self::SUCCESS;
        } catch (BootstrapFailure $error) {
            $this->error('BOOTSTRAP_REFUSED: '.$error->category);
        } catch (ValidationException) {
            $this->error('BOOTSTRAP_REFUSED: identity_input_rejected');
        } catch (\Throwable) {
            $this->error('BOOTSTRAP_REFUSED: installation_input_or_environment');
        } finally {
            unset($identity);
        }

        return self::FAILURE;
    }
}
