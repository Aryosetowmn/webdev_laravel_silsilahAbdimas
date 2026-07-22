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

        if (($report['changes'] ?? []) !== []) {
            $this->newLine();
            $this->line('Planned structural changes (NIT is read-only):');
            $this->table(
                [
                    'user_id',
                    'NIT',
                    'old family_tree_id',
                    'expected family_tree_id',
                    'parent_id',
                    'marriage_id',
                    'marriage_order',
                    'type',
                    'lineage_order',
                    'child_order',
                    'reason',
                ],
                collect($report['changes'])
                    ->map(fn (array $change) => [
                        $change['user_id'],
                        $this->displayValue($change['nit']),
                        $this->displayValue($change['old_family_tree_id']),
                        $this->displayValue($change['expected_family_tree_id']),
                        $this->displayValue($change['parent_id']),
                        $this->displayValue($change['marriage_id']),
                        $this->displayValue($change['marriage_order']),
                        $this->displayValue($change['relationship_type']),
                        $this->displayValue($change['lineage_order']),
                        $this->displayValue($change['child_order']),
                        $change['reason'],
                    ])
                    ->all()
            );
        }

        if (($report['marriage_issues'] ?? []) !== []) {
            $this->newLine();
            $this->line('Marriage role and gender audit (manual curation only):');
            $this->table(
                [
                    'marriage_id',
                    'member',
                    'spouse',
                    'member gender/role',
                    'spouse gender/role',
                    'expected family head',
                    'severity',
                    'issue',
                    'recommended manual action',
                ],
                collect($report['marriage_issues'])
                    ->map(fn (array $issue) => [
                        $issue['marriage_id'],
                        $this->participantLabel($issue['member_id'], $issue['member_name']),
                        $this->participantLabel($issue['spouse_id'], $issue['spouse_name']),
                        $this->genderRoleLabel($issue['member_gender'], $issue['member_role']),
                        $this->genderRoleLabel($issue['spouse_gender'], $issue['spouse_role']),
                        $this->familyHeadLabel(
                            $issue['family_head_position'],
                            $issue['family_head_user_id']
                        ),
                        $issue['severity'],
                        $issue['issue'],
                        $issue['recommended_manual_action'],
                    ])
                    ->all()
            );
        }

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

    private function displayValue(mixed $value): string
    {
        return $value === null || $value === '' ? '-' : (string) $value;
    }

    private function participantLabel(mixed $userId, mixed $name): string
    {
        if ($userId === null) {
            return 'unknown';
        }

        return sprintf('%s: %s', $userId, $this->displayValue($name));
    }

    private function genderRoleLabel(mixed $gender, mixed $role): string
    {
        return sprintf(
            '%s / %s',
            $this->displayValue($gender),
            $this->displayValue($role)
        );
    }

    private function familyHeadLabel(mixed $position, mixed $userId): string
    {
        if ($position === null) {
            return '-';
        }

        return sprintf('%s: %s', $position, $this->displayValue($userId));
    }
}
