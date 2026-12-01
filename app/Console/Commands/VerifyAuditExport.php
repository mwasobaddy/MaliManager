<?php

namespace App\Console\Commands;

use App\Actions\Audit\ExportAuditLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('audit:verify-export {file : Path to the exported CSV} {--signature= : Expected HMAC-SHA256 signature (else read from the X-Export-Signature companion .sig file)}')]
#[Description('Verify a signed audit export against its HMAC signature')]
class VerifyAuditExport extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        $expected = $this->option('signature');

        if ($expected === null && is_readable($path.'.sig')) {
            $expected = trim((string) file_get_contents($path.'.sig'));
        }

        if (! is_string($expected) || $expected === '') {
            $this->error('No signature supplied: pass --signature or place it in a .sig companion file.');

            return self::FAILURE;
        }

        $actual = ExportAuditLog::signature((string) file_get_contents($path));

        if (! hash_equals($expected, $actual)) {
            $this->error('INVALID: the file does not match its signature.');

            return self::FAILURE;
        }

        $this->info('VALID: the export matches its signature.');

        return self::SUCCESS;
    }
}
