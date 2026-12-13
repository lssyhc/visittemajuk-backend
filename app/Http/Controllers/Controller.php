<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonSerializable;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

abstract class Controller
{
    protected function successResponse(
        JsonSerializable|stdClass|array|null $data = null,
        string $message = 'Berhasil.',
        int $status = Response::HTTP_OK,
        array $meta = [],
    ): JsonResponse {
        return ApiResponse::success($data, $message, $status, $meta);
    }

    protected function errorResponse(
        string $message = 'Terjadi kesalahan.',
        int $status = Response::HTTP_INTERNAL_SERVER_ERROR,
        ?array $errors = null,
        array $meta = [],
    ): JsonResponse {
        return ApiResponse::error($message, $status, $errors, $meta);
    }

    protected function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }

    protected function revokeCurrentBearerToken(Request $request): void
    {
        $plainTextToken = $request->bearerToken();

        if ($plainTextToken === null) {
            return;
        }

        PersonalAccessToken::findToken($plainTextToken)?->delete();
    }

    protected function slugForCreate(Model $model, string $title): string
    {
        $slug = Str::slug($title);

        if ($slug === '') {
            throw ValidationException::withMessages([
                'title' => ['Judul harus mengandung huruf latin atau angka.'],
            ]);
        }

        if ($model->newQuery()->where('slug', $slug)->exists()) {
            throw $this->slugConflictValidation();
        }

        return $slug;
    }

    protected function translateSlugConflict(Throwable $exception, Model $model): Throwable
    {
        if ($exception instanceof UniqueConstraintViolationException
            && $exception->index === $model->getTable().'_slug_unique'
        ) {
            return $this->slugConflictValidation();
        }

        return $exception;
    }

    private function slugConflictValidation(): ValidationException
    {
        return ValidationException::withMessages([
            'title' => ['Judul ini menghasilkan alamat halaman yang sudah dipakai data lain. Gunakan judul lain.'],
        ]);
    }

    /**
     * @param  array{title: string, ...}  $attributes
     */
    protected function createWithPublicImage(
        Model $model,
        array $attributes,
        UploadedFile $image,
        string $directory,
    ): void {
        $attributes['slug'] = $this->slugForCreate($model, $attributes['title']);

        try {
            $this->saveWithPublicImage($model, $attributes, $image, $directory);
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->translateSlugConflict($exception, $model);
        }
    }

    protected function saveWithPublicImage(
        Model $model,
        array $attributes,
        UploadedFile $image,
        string $directory,
    ): ?string {
        $path = $image->store($directory, 'public');

        if ($path === false) {
            throw new RuntimeException('Could not store the uploaded image.');
        }

        try {
            return $model->getConnection()->transaction(function () use ($model, $attributes, $path): ?string {
                if ($model->exists) {
                    $current = $model->newQuery()->lockForUpdate()->findOrFail($model->getKey());
                    $model->setRawAttributes($current->getAttributes(), sync: true);
                }

                $previousImage = $model->getAttribute('image');
                $model->fill($attributes);
                $model->setAttribute('image', $path);

                if (! $model->save()) {
                    throw new RuntimeException('Could not save the record for the uploaded image.');
                }

                return $previousImage;
            });
        } catch (Throwable $exception) {
            try {
                $this->deletePublicFile($path, $directory);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            throw $exception;
        }
    }

    protected function deleteWithPublicImage(Model $model, string $directory): void
    {
        $image = $model->getConnection()->transaction(function () use ($model): ?string {
            $image = $model->newQuery()
                ->whereKey($model->getKey())
                ->toBase()
                ->lockForUpdate()
                ->value('image');

            return $model->delete() ? $image : null;
        });

        $this->deletePublicFile($image, $directory);
    }

    protected function deletePublicFile(?string $path, string $directory): void
    {
        if ($path === null
            || ! str_starts_with($path, $directory.'/')
            || str_starts_with($path, '/')
            || str_contains($path, '://')
            || str_contains($path, '\\')
            || in_array('..', explode('/', $path), true)
            || preg_match('/\p{C}/u', $path) !== 0
            || dirname($path) !== $directory
        ) {
            return;
        }

        if (! Storage::disk('public')->delete($path)) {
            report(new RuntimeException('Could not delete the stored public image.'));
        }
    }

    /**
     * Build a "contains" LIKE pattern that matches the search term literally.
     */
    protected function likeContainsPattern(string $search): string
    {
        return '%'.addcslashes($search, '\\%_').'%';
    }
}
