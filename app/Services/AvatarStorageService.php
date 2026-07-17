<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class AvatarStorageService
{
    public function validationRules(bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'image',
            'mimes:'.implode(',', config('family_tree.avatar.allowed_extensions')),
            'max:'.config('family_tree.avatar.max_kilobytes'),
        ];
    }

    public function store(UploadedFile $file): string
    {
        $path = $file->store(
            config('family_tree.avatar.directory'),
            config('family_tree.avatar.disk')
        );

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Foto profil gagal disimpan.');
        }

        return $path;
    }

    public function delete(?string $path): bool
    {
        if ($path === null || trim($path) === '') {
            return true;
        }

        if (preg_match('#^https?://#i', $path) === 1) {
            return true;
        }

        try {
            $disk = Storage::disk(config('family_tree.avatar.disk'));
            if (! $disk->exists($path)) {
                return true;
            }

            $deleted = $disk->delete($path);
            if (! $deleted) {
                report(new RuntimeException('File foto profil gagal dibersihkan dari storage.'));
            }

            return $deleted;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
