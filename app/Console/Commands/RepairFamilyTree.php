<?php

namespace App\Console\Commands;

use App\Services\FamilyTreeRepairService;
use Illuminate\Console\Command;
use Throwable;

class RepairFamilyTree extends Command
{
    protected $signature = 'family-tree:repair
        {--apply : Apply the generated repair plan}
        {--force : Confirm that writes are explicitly authorized}';

    protected $description = 'Analyze or repair family-tree IDs and legacy relation caches from explicit relations';

    public function handle(FamilyTreeRepairService $repair): int
    {
        $apply = (bool) $this->option('apply');
        $force = (bool) $this->option('force');

        if ($apply && ! $force) {
            $this->error('Refusing to write without both --apply and --force.');

            return self::FAILURE;
        }

        if (! $apply && $force) {
            $this->warn('--force has no effect without --apply; running a dry-run.');
        }

        try {
            $report = $apply ? $repair->apply() : $repair->analyze();
        } catch (Throwable $exception) {
            $this->error('Family-tree repair failed and no changes were committed.');
            $this->line($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Metric', 'Value'],
            collect($report['stats'])
                ->map(fn ($value, $metric) => [$metric, $value])
                ->values()
                ->all()
        );

        foreach ($report['warnings'] as $warning) {
            $this->warn($warning);
        }

        if ($report['errors'] !== []) {
            $this->newLine();
            $this->error('Repair is blocked by structural errors:');
            foreach ($report['errors'] as $error) {
                $this->line(' - '.$error);
            }
            $this->line('No changes were applied.');

            return self::FAILURE;
        }

        if ($report['applied']) {
            $this->info('Family-tree repair completed inside one database transaction.');
        } else {
            $this->info('Dry-run completed. No database rows were changed.');
            $this->line('Run family-tree:repair --apply --force to apply this exact class of repair after review.');
        }

        return self::SUCCESS;
    }
}
