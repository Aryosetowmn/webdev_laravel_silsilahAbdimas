<?php

namespace Tests\Feature;

use App\Services\FamilyTreeDatasetImporter;
use App\Services\FamilyTreeRepairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatasetBuilderAndSqlExporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_build_and_export(): void
    {
        $dataset = $this->buildFullDataset();

        // Write to private-data/data-keseluruhan.json
        $privateDataDir = base_path('private-data');
        if (! is_dir($privateDataDir)) {
            mkdir($privateDataDir, 0755, true);
        }
        file_put_contents(
            $privateDataDir . '/data-keseluruhan.json',
            json_encode($dataset, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        // Import using FamilyTreeDatasetImporter
        $importer = app(FamilyTreeDatasetImporter::class);
        $result = $importer->import($dataset);

        $this->assertEmpty($result['warnings']);

        // Verify repair service
        $repair = app(FamilyTreeRepairService::class);
        $analyze = $repair->analyze();
        $this->assertEmpty($analyze['errors']);
        $this->assertSame(0, $analyze['stats']['id_changes']);
        $this->assertSame(0, $analyze['stats']['level_changes']);
        $this->assertSame(0, $analyze['stats']['renumbered_relations']);

        // Generate SQL dump for MySQL / phpMyAdmin
        $sql = $this->generateSqlDump();

        $sqlPath = base_path('silsilah_dzurriyah_ibrohim_ghozali.sql');
        file_put_contents($sqlPath, $sql);

        $this->assertFileExists($sqlPath);
    }

    private function generateSqlDump(): string
    {
        $out = [];
        $out[] = "-- Silsilah Dzurriyah Bani KH. Ibrohim Ghozali";
        $out[] = "-- Generated SQL Database Dump for phpMyAdmin / MySQL";
        $out[] = "-- Date: " . date('Y-m-d H:i:s');
        $out[] = "";
        $out[] = "SET FOREIGN_KEY_CHECKS=0;";
        $out[] = "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";";
        $out[] = "START TRANSACTION;";
        $out[] = "SET time_zone = \"+00:00\";";
        $out[] = "";

        // 1. users table
        $out[] = "-- --------------------------------------------------------";
        $out[] = "-- Table structure for table `users`";
        $out[] = "-- --------------------------------------------------------";
        $out[] = "DROP TABLE IF EXISTS `users`;";
        $out[] = "CREATE TABLE `users` (";
        $out[] = "  `user_id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,";
        $out[] = "  `family_tree_id` varchar(255) DEFAULT NULL,";
        $out[] = "  `parent_id` bigint(20) UNSIGNED DEFAULT NULL,";
        $out[] = "  `parent_marriage_id` bigint(20) UNSIGNED DEFAULT NULL,";
        $out[] = "  `child_order` smallint(5) UNSIGNED DEFAULT NULL,";
        $out[] = "  `level` smallint(5) UNSIGNED DEFAULT NULL,";
        $out[] = "  `is_family_member` tinyint(1) NOT NULL DEFAULT 1,";
        $out[] = "  `nit` varchar(255) DEFAULT NULL,";
        $out[] = "  `full_name` varchar(255) NOT NULL,";
        $out[] = "  `address` varchar(255) DEFAULT NULL,";
        $out[] = "  `birth_year` varchar(255) DEFAULT NULL,";
        $out[] = "  `gender` varchar(16) DEFAULT NULL,";
        $out[] = "  `avatar` varchar(255) DEFAULT NULL,";
        $out[] = "  `created_at` timestamp NULL DEFAULT NULL,";
        $out[] = "  `updated_at` timestamp NULL DEFAULT NULL,";
        $out[] = "  PRIMARY KEY (`user_id`),";
        $out[] = "  UNIQUE KEY `users_family_tree_id_unique` (`family_tree_id`),";
        $out[] = "  UNIQUE KEY `users_nit_unique` (`nit`),";
        $out[] = "  KEY `users_parent_id_foreign` (`parent_id`),";
        $out[] = "  KEY `users_parent_marriage_id_index` (`parent_marriage_id`),";
        $out[] = "  KEY `users_parent_id_child_order_index` (`parent_id`,`child_order`),";
        $out[] = "  KEY `users_is_family_member_index` (`is_family_member`)";
        $out[] = ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $out[] = "";

        // users insert
        $users = DB::table('users')->orderBy('user_id')->get();
        if ($users->isNotEmpty()) {
            $out[] = "-- Dumping data for table `users`";
            $out[] = "INSERT INTO `users` (`user_id`, `family_tree_id`, `parent_id`, `parent_marriage_id`, `child_order`, `level`, `is_family_member`, `nit`, `full_name`, `address`, `birth_year`, `gender`, `avatar`, `created_at`, `updated_at`) VALUES";
            $userRows = [];
            foreach ($users as $u) {
                $userRows[] = sprintf(
                    "(%d, %s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %s, %s, %s, %s)",
                    $u->user_id,
                    $this->sqlVal($u->family_tree_id),
                    $this->sqlVal($u->parent_id),
                    $this->sqlVal($u->parent_marriage_id),
                    $this->sqlVal($u->child_order),
                    $this->sqlVal($u->level),
                    $u->is_family_member ? 1 : 0,
                    $this->sqlVal($u->nit),
                    $this->sqlVal($u->full_name),
                    $this->sqlVal($u->address),
                    $this->sqlVal($u->birth_year),
                    $this->sqlVal($u->gender),
                    $this->sqlVal($u->avatar),
                    $this->sqlVal($u->created_at),
                    $this->sqlVal($u->updated_at)
                );
            }
            $out[] = implode(",\n", $userRows) . ";";
            $out[] = "";
        }

        // 2. marriages table
        $out[] = "-- --------------------------------------------------------";
        $out[] = "-- Table structure for table `marriages`";
        $out[] = "-- --------------------------------------------------------";
        $out[] = "DROP TABLE IF EXISTS `marriages`;";
        $out[] = "CREATE TABLE `marriages` (";
        $out[] = "  `marriage_id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,";
        $out[] = "  `member_id` bigint(20) UNSIGNED NOT NULL,";
        $out[] = "  `spouse_id` bigint(20) UNSIGNED DEFAULT NULL,";
        $out[] = "  `member_role` varchar(16) DEFAULT NULL,";
        $out[] = "  `spouse_role` varchar(16) DEFAULT NULL,";
        $out[] = "  `status` varchar(32) NOT NULL DEFAULT 'married',";
        $out[] = "  `marriage_order` smallint(5) UNSIGNED NOT NULL,";
        $out[] = "  `created_at` timestamp NULL DEFAULT NULL,";
        $out[] = "  `updated_at` timestamp NULL DEFAULT NULL,";
        $out[] = "  PRIMARY KEY (`marriage_id`),";
        $out[] = "  UNIQUE KEY `marriages_member_id_marriage_order_unique` (`member_id`,`marriage_order`),";
        $out[] = "  KEY `marriages_spouse_id_index` (`spouse_id`),";
        $out[] = "  KEY `marriages_member_id_member_role_index` (`member_id`,`member_role`),";
        $out[] = "  KEY `marriages_spouse_id_spouse_role_index` (`spouse_id`,`spouse_role`)";
        $out[] = ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $out[] = "";

        // marriages insert
        $marriages = DB::table('marriages')->orderBy('marriage_id')->get();
        if ($marriages->isNotEmpty()) {
            $out[] = "-- Dumping data for table `marriages`";
            $out[] = "INSERT INTO `marriages` (`marriage_id`, `member_id`, `spouse_id`, `member_role`, `spouse_role`, `status`, `marriage_order`, `created_at`, `updated_at`) VALUES";
            $marriageRows = [];
            foreach ($marriages as $m) {
                $marriageRows[] = sprintf(
                    "(%d, %d, %s, %s, %s, %s, %d, %s, %s)",
                    $m->marriage_id,
                    $m->member_id,
                    $this->sqlVal($m->spouse_id),
                    $this->sqlVal($m->member_role),
                    $this->sqlVal($m->spouse_role),
                    $this->sqlVal($m->status),
                    $m->marriage_order,
                    $this->sqlVal($m->created_at),
                    $this->sqlVal($m->updated_at)
                );
            }
            $out[] = implode(",\n", $marriageRows) . ";";
            $out[] = "";
        }

        // 3. parent_child_relations table
        $out[] = "-- --------------------------------------------------------";
        $out[] = "-- Table structure for table `parent_child_relations`";
        $out[] = "-- --------------------------------------------------------";
        $out[] = "DROP TABLE IF EXISTS `parent_child_relations`;";
        $out[] = "CREATE TABLE `parent_child_relations` (";
        $out[] = "  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,";
        $out[] = "  `parent_id` bigint(20) UNSIGNED NOT NULL,";
        $out[] = "  `child_id` bigint(20) UNSIGNED NOT NULL,";
        $out[] = "  `marriage_id` bigint(20) UNSIGNED DEFAULT NULL,";
        $out[] = "  `is_biological` tinyint(1) NOT NULL DEFAULT 1,";
        $out[] = "  `lineage_order` bigint(20) UNSIGNED NOT NULL,";
        $out[] = "  `child_order` smallint(5) UNSIGNED DEFAULT NULL,";
        $out[] = "  `created_at` timestamp NULL DEFAULT NULL,";
        $out[] = "  `updated_at` timestamp NULL DEFAULT NULL,";
        $out[] = "  PRIMARY KEY (`id`),";
        $out[] = "  UNIQUE KEY `parent_child_relations_child_id_unique` (`child_id`),";
        $out[] = "  UNIQUE KEY `parent_child_relations_marriage_id_child_order_unique` (`marriage_id`,`child_order`),";
        $out[] = "  KEY `parent_child_relations_parent_id_index` (`parent_id`)";
        $out[] = ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $out[] = "";

        // parent_child_relations insert
        $relations = DB::table('parent_child_relations')->orderBy('id')->get();
        if ($relations->isNotEmpty()) {
            $out[] = "-- Dumping data for table `parent_child_relations`";
            $out[] = "INSERT INTO `parent_child_relations` (`id`, `parent_id`, `child_id`, `marriage_id`, `is_biological`, `lineage_order`, `child_order`, `created_at`, `updated_at`) VALUES";
            $relationRows = [];
            foreach ($relations as $r) {
                $relationRows[] = sprintf(
                    "(%d, %d, %d, %s, %d, %d, %s, %s, %s)",
                    $r->id,
                    $r->parent_id,
                    $r->child_id,
                    $this->sqlVal($r->marriage_id),
                    $r->is_biological ? 1 : 0,
                    $r->lineage_order,
                    $this->sqlVal($r->child_order),
                    $this->sqlVal($r->created_at),
                    $this->sqlVal($r->updated_at)
                );
            }
            $out[] = implode(",\n", $relationRows) . ";";
            $out[] = "";
        }

        // 4. migrations table
        $out[] = "-- --------------------------------------------------------";
        $out[] = "-- Table structure for table `migrations`";
        $out[] = "-- --------------------------------------------------------";
        $out[] = "DROP TABLE IF EXISTS `migrations`;";
        $out[] = "CREATE TABLE `migrations` (";
        $out[] = "  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,";
        $out[] = "  `migration` varchar(255) NOT NULL,";
        $out[] = "  `batch` int(11) NOT NULL,";
        $out[] = "  PRIMARY KEY (`id`)";
        $out[] = ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $out[] = "";
        $out[] = "INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES";
        $out[] = "(1, '2014_10_12_000000_create_users_table', 1),";
        $out[] = "(2, '2026_07_14_000000_normalize_family_tree_schema', 1),";
        $out[] = "(3, '2026_07_16_000000_create_explicit_family_relations', 1),";
        $out[] = "(4, '2026_07_16_010000_backfill_family_tree_provenance', 1),";
        $out[] = "(5, '2026_07_16_015000_backfill_legacy_nit_safely', 1),";
        $out[] = "(6, '2026_07_16_030000_restrict_marriage_deletion', 1),";
        $out[] = "(7, '2026_07_16_040000_stage_unresolved_legacy_marriages', 1),";
        $out[] = "(8, '2026_07_16_050000_enforce_parent_child_invariants', 1),";
        $out[] = "(9, '2026_07_22_000000_add_parent_child_relationship_semantics', 1),";
        $out[] = "(10, '2026_07_22_020000_add_person_gender_and_marriage_roles', 1),";
        $out[] = "(11, '2026_07_29_000000_add_status_to_marriages_table', 1),";
        $out[] = "(12, '2026_08_05_000000_drop_admins_and_failed_jobs_tables', 1),";
        $out[] = "(13, '2026_08_05_010000_drop_family_nit_aliases_table', 1),";
        $out[] = "(14, '2026_08_05_020000_drop_password_reset_tokens_table', 1),";
        $out[] = "(15, '2026_08_05_030000_drop_personal_access_tokens_table', 1),";
        $out[] = "(16, '2026_08_05_040000_drop_spouses_table', 1),";
        $out[] = "(17, '2026_08_05_050000_rename_legacy_family_tree_id_to_nit_and_drop_source_columns', 1),";
        $out[] = "(18, '2026_08_05_060000_drop_verification_status_columns', 1),";
        $out[] = "(19, '2026_08_05_070000_replace_relationship_type_with_is_biological', 1),";
        $out[] = "(20, '2026_08_06_000000_convert_is_biological_to_boolean', 1);";
        $out[] = "";

        // Add constraints
        $out[] = "-- Constraints for dumped tables";
        $out[] = "ALTER TABLE `users`";
        $out[] = "  ADD CONSTRAINT `users_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,";
        $out[] = "  ADD CONSTRAINT `users_parent_marriage_id_foreign` FOREIGN KEY (`parent_marriage_id`) REFERENCES `marriages` (`marriage_id`) ON DELETE SET NULL;";
        $out[] = "";
        $out[] = "ALTER TABLE `marriages`";
        $out[] = "  ADD CONSTRAINT `marriages_member_id_foreign` FOREIGN KEY (`member_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,";
        $out[] = "  ADD CONSTRAINT `marriages_spouse_id_foreign` FOREIGN KEY (`spouse_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;";
        $out[] = "";
        $out[] = "ALTER TABLE `parent_child_relations`";
        $out[] = "  ADD CONSTRAINT `parent_child_relations_child_id_foreign` FOREIGN KEY (`child_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,";
        $out[] = "  ADD CONSTRAINT `parent_child_relations_marriage_id_foreign` FOREIGN KEY (`marriage_id`) REFERENCES `marriages` (`marriage_id`) ON DELETE RESTRICT,";
        $out[] = "  ADD CONSTRAINT `parent_child_relations_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;";
        $out[] = "";
        $out[] = "SET FOREIGN_KEY_CHECKS=1;";
        $out[] = "COMMIT;";

        return implode("\n", $out);
    }

    private function sqlVal(mixed $val): string
    {
        if ($val === null) {
            return 'NULL';
        }
        if (is_numeric($val) && ! is_string($val)) {
            return (string) $val;
        }
        return "'" . addslashes((string) $val) . "'";
    }

    private function buildFullDataset(): array
    {
        return include base_path('database/seeders/raw_dataset_builder.php');
    }
}
