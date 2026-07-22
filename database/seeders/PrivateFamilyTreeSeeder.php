<?php

namespace Database\Seeders;

use App\Services\FamilyTreeDatasetImporter;
use Illuminate\Database\Seeder;
use JsonException;
use RuntimeException;

class PrivateFamilyTreeSeeder extends Seeder
{
    private const MAX_PAYLOAD_BYTES = 5 * 1024 * 1024;

    public function run(FamilyTreeDatasetImporter $importer): void
    {
        if (strtolower(trim((string) config('family_tree.seed_mode', 'none'))) !== 'private') {
            throw new RuntimeException(
                'Private family seed hanya dapat dijalankan saat FAMILY_SEED_MODE=private.'
            );
        }

        if (! app()->environment('local')) {
            throw new RuntimeException(
                'Private family seed hanya boleh dijalankan pada APP_ENV=local.'
            );
        }

        $path = $this->resolvePayloadPath();
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException('Private family seed tidak dapat dibaca.');
        }

        try {
            $dataset = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'Private family seed bukan JSON yang valid: '.$exception->getMessage(),
                previous: $exception
            );
        }

        if (! is_array($dataset)) {
            throw new RuntimeException('Private family seed harus berupa JSON object.');
        }

        $result = $importer->import($dataset);

        foreach ($result['warnings'] ?? [] as $warning) {
            $this->command?->warn($warning);
        }

        $this->command?->info('Private family dataset berhasil diimpor.');
    }

    private function resolvePayloadPath(): string
    {
        $configuredPath = config('family_tree.private_seed.path');

        if (! is_string($configuredPath) || trim($configuredPath) === '') {
            throw new RuntimeException('FAMILY_PRIVATE_SEED_PATH belum dikonfigurasi.');
        }

        $configuredPath = trim($configuredPath);
        if ($this->isAbsolutePath($configuredPath)) {
            throw new RuntimeException(
                'FAMILY_PRIVATE_SEED_PATH harus relatif terhadap root project dan berada di private-data/.'
            );
        }

        $privateRoot = realpath(base_path('private-data'));
        $payloadPath = realpath(base_path($configuredPath));

        if ($privateRoot === false || $payloadPath === false || ! is_file($payloadPath)) {
            throw new RuntimeException(
                'File private family seed tidak ditemukan. Dapatkan payload melalui jalur internal tim.'
            );
        }

        $privatePrefix = rtrim($privateRoot, '\\/').DIRECTORY_SEPARATOR;
        $normalizedRoot = strtolower($privateRoot);
        $normalizedPayload = strtolower($payloadPath);

        if (
            $normalizedPayload !== $normalizedRoot
            && ! str_starts_with($normalizedPayload, strtolower($privatePrefix))
        ) {
            throw new RuntimeException('Private family seed wajib berada di dalam private-data/.');
        }

        if (! is_readable($payloadPath)) {
            throw new RuntimeException('File private family seed tidak dapat dibaca.');
        }

        $size = filesize($payloadPath);
        if ($size === false || $size > self::MAX_PAYLOAD_BYTES) {
            throw new RuntimeException('Ukuran private family seed melewati batas 5 MB.');
        }

        return $payloadPath;
    }

    private function isAbsolutePath(string $path): bool
    {
        return preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/]{1,2})/', $path) === 1;
    }
}
