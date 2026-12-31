<?php

namespace App\Console\Commands;

use App\Services\BusinessIntegrityQueryService;
use Illuminate\Console\Command;

class AuditBusinessIntegrity extends Command
{
    protected $signature = 'kesya:audit-integrity';

    protected $description = 'Read-only reconciliation of rental line pricing, payment ledger and audit references';

    public function handle(BusinessIntegrityQueryService $audit): int
    {
        $issues = $audit->discrepancies();
        $this->table(['Check', 'Discrepancies'], collect($issues)->map(fn ($count, $name) => [$name, $count])->values()->all());

        if (array_sum($issues) !== 0) {
            $this->error('Integrity discrepancies found. Investigate; no data was changed.');
            return self::FAILURE;
        }

        $this->info('No discrepancies found by these checks.');
        return self::SUCCESS;
    }
}
