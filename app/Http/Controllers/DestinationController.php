<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Destination\CreateDestinationRequest;
use App\Http\Requests\Destination\ListDestinationRequest;
use App\Http\Requests\Destination\UpdateDestinationRequest;
use App\Http\Requests\Destination\UploadDestinationGalleryRequest;
use App\Http\Resources\DestinationResource;
use App\Models\Destination;
use App\Models\DestinationGallery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class DestinationController extends Controller
{
    private const IMAGE_DIRECTORY = 'destinations';

    private const GALLERY_DIRECTORY = 'destinations/galleries';

    public function index(ListDestinationRequest $request): JsonResponse
    {
        $paginator = $this->paginatedDestinations($request, searchDescription: true, eagerGalleries: true);

        return $this->successResponse(
            data: DestinationResource::collection($paginator->getCollection()),
            meta: $this->indexMeta($paginator),
        );
    }

    public function adminIndex(ListDestinationRequest $request): JsonResponse
    {
        $paginator = $this->paginatedDestinations($request, searchDescription: false, eagerGalleries: true);

        return $this->successResponse(
            data: DestinationResource::collection($paginator->getCollection()),
            meta: $this->indexMeta($paginator),
        );
    }

    public function show(Destination $destination): JsonResponse
    {
        $destination->load('galleries');

        return $this->successResponse(
            data: new DestinationResource($destination),
        );
    }

    public function adminShow(Destination $destination): JsonResponse
    {
        $destination->load('galleries');

        return $this->successResponse(
            data: new DestinationResource($destination),
        );
    }

    public function store(CreateDestinationRequest $request): JsonResponse
    {
        $attributes = $request->destinationAttributes();
        $slug = Str::slug($attributes['title']);

        if (Destination::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'title' => ['Nama destinasi sudah digunakan.'],
            ]);
        }

        $attributes['slug'] = $slug;
        $newFiles = [];

        try {
            $attributes['image'] = $this->storePublicUpload($request->file('image'), self::IMAGE_DIRECTORY, $newFiles);
            $galleryPaths = $this->storeGalleryUploads($request->galleryFiles(), $newFiles);

            $destination = DB::transaction(function () use ($attributes, $galleryPaths): Destination {
                $destination = Destination::query()->create($attributes);
                $this->createGalleryRows($destination, $galleryPaths);

                return $destination;
            });
        } catch (Throwable $exception) {
            $this->deleteNewFiles($newFiles);

            throw $exception;
        }

        $destination->load('galleries');

        return $this->successResponse(
            data: new DestinationResource($destination),
            message: 'Destinasi berhasil dibuat.',
            status: Response::HTTP_CREATED,
        );
    }

    public function update(UpdateDestinationRequest $request, Destination $destination): JsonResponse
    {
        $attributes = $request->destinationAttributes();
        $removedGalleryIds = $request->removedGalleryIds();
        $newFiles = [];

        try {
            if ($request->hasFile('image')) {
                $attributes['image'] = $this->storePublicUpload($request->file('image'), self::IMAGE_DIRECTORY, $newFiles);
            }

            $galleryPaths = $this->storeGalleryUploads($request->galleryFiles(), $newFiles);

            [$replacedImage, $removedGalleryPaths] = DB::transaction(
                function () use ($destination, $attributes, $removedGalleryIds, $galleryPaths): array {
                    $current = Destination::query()->lockForUpdate()->findOrFail($destination->getKey());
                    $destination->setRawAttributes($current->getAttributes(), sync: true);
                    $previousImage = $destination->image;

                    $destination->fill($attributes);

                    if (! $destination->save()) {
                        throw new RuntimeException('Could not save the destination.');
                    }

                    $removedGalleryPaths = $this->deleteGalleryRows($destination, $removedGalleryIds);
                    $this->createGalleryRows($destination, $galleryPaths);

                    return [
                        array_key_exists('image', $attributes) ? $previousImage : null,
                        $removedGalleryPaths,
                    ];
                },
            );
        } catch (Throwable $exception) {
            $this->deleteNewFiles($newFiles);

            throw $exception;
        }

        $this->deletePublicFile($replacedImage, self::IMAGE_DIRECTORY);

        foreach ($removedGalleryPaths as $path) {
            $this->deletePublicFile($path, self::GALLERY_DIRECTORY);
        }

        $destination->load('galleries');

        return $this->successResponse(
            data: new DestinationResource($destination),
            message: 'Destinasi berhasil diperbarui.',
        );
    }

    public function destroy(Destination $destination): JsonResponse
    {
        // Galleries and reviews are removed by their ON DELETE CASCADE foreign keys.
        [$image, $galleryPaths] = DB::transaction(function () use ($destination): array {
            $current = Destination::query()->lockForUpdate()->findOrFail($destination->getKey());
            $galleryPaths = DestinationGallery::query()
                ->where('destination_id', $current->id)
                ->lockForUpdate()
                ->pluck('image')
                ->all();

            return $current->delete() ? [$current->image, $galleryPaths] : [null, []];
        });

        $this->deletePublicFile($image, self::IMAGE_DIRECTORY);

        foreach ($galleryPaths as $path) {
            $this->deletePublicFile($path, self::GALLERY_DIRECTORY);
        }

        return $this->successResponse(
            message: 'Destinasi berhasil dihapus.',
        );
    }

    public function addGalleryImage(UploadDestinationGalleryRequest $request, Destination $destination): JsonResponse
    {
        $newFiles = [];

        try {
            $path = $this->storePublicUpload($request->file('image'), self::GALLERY_DIRECTORY, $newFiles);
            $sortOrder = $request->validated('sort_order') ?? $this->nextGallerySortOrder($destination);

            $gallery = $destination->galleries()->create([
                'image' => $path,
                'sort_order' => (int) $sortOrder,
            ]);
        } catch (Throwable $exception) {
            $this->deleteNewFiles($newFiles);

            throw $exception;
        }

        return $this->successResponse(
            data: [
                'id' => $gallery->id,
                'image' => $gallery->image,
                'sort_order' => $gallery->sort_order,
            ],
            message: 'Galeri destinasi berhasil ditambahkan.',
            status: Response::HTTP_CREATED,
        );
    }

    public function removeGalleryImage(DestinationGallery $gallery): JsonResponse
    {
        $this->deleteWithPublicImage($gallery, self::GALLERY_DIRECTORY);

        return $this->successResponse(
            message: 'Galeri destinasi berhasil dihapus.',
        );
    }

    private function nextGallerySortOrder(Destination $destination): int
    {
        return (int) $destination->galleries()->max('sort_order') + 1;
    }

    /**
     * Store an upload on the public disk and record it for cleanup.
     *
     * @param  list<array{0: string, 1: string}>  $newFiles
     */
    private function storePublicUpload(UploadedFile $file, string $directory, array &$newFiles): string
    {
        $path = $file->store($directory, 'public');

        if ($path === false) {
            throw new RuntimeException('Could not store the uploaded image.');
        }

        $newFiles[] = [$path, $directory];

        return $path;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  list<array{0: string, 1: string}>  $newFiles
     * @return list<string>
     */
    private function storeGalleryUploads(array $files, array &$newFiles): array
    {
        $paths = [];

        foreach ($files as $file) {
            $paths[] = $this->storePublicUpload($file, self::GALLERY_DIRECTORY, $newFiles);
        }

        return $paths;
    }

    /**
     * Delete files written by a request whose database changes failed.
     *
     * @param  list<array{0: string, 1: string}>  $newFiles
     */
    private function deleteNewFiles(array $newFiles): void
    {
        foreach ($newFiles as [$path, $directory]) {
            try {
                $this->deletePublicFile($path, $directory);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }
        }
    }

    /**
     * Create gallery rows after the destination's current last sort order.
     *
     * @param  list<string>  $paths
     */
    private function createGalleryRows(Destination $destination, array $paths): void
    {
        $nextSortOrder = $this->nextGallerySortOrder($destination);

        foreach ($paths as $index => $path) {
            DestinationGallery::query()->create([
                'destination_id' => $destination->id,
                'image' => $path,
                'sort_order' => $nextSortOrder + $index,
            ]);
        }
    }

    /**
     * Delete the destination's gallery rows by their IDs and return their image paths.
     *
     * @param  list<int>  $galleryIds
     * @return list<string>
     */
    private function deleteGalleryRows(Destination $destination, array $galleryIds): array
    {
        if ($galleryIds === []) {
            return [];
        }

        $galleries = DestinationGallery::query()
            ->where('destination_id', $destination->id)
            ->whereIn('id', $galleryIds)
            ->lockForUpdate()
            ->get();

        $paths = [];

        foreach ($galleries as $gallery) {
            if (! $gallery->delete()) {
                throw new RuntimeException('Could not delete the destination gallery.');
            }

            $paths[] = $gallery->image;
        }

        return $paths;
    }

    private function paginatedDestinations(ListDestinationRequest $request, bool $searchDescription, bool $eagerGalleries = false): LengthAwarePaginator
    {
        $query = Destination::query();
        $search = $request->search();
        $category = $request->category();

        if ($eagerGalleries) {
            $query->with('galleries');
        }

        if ($search !== null) {
            $query->where(function (Builder $query) use ($search, $searchDescription): void {
                $query->where('title', 'like', $this->likeContainsPattern($search));

                if ($searchDescription) {
                    $query->orWhere('description', 'like', $this->likeContainsPattern($search));
                }
            });
        }

        if ($category !== null) {
            $query->where('category', $category);
        }

        return $query
            ->orderBy('id', 'desc')
            ->paginate($request->perPage())
            ->withQueryString();
    }

    /**
     * @return array{
     *     pagination: array{
     *         current_page: int,
     *         per_page: int,
     *         last_page: int,
     *         total: int,
     *         from: int|null,
     *         to: int|null
     *     },
     *     filters: array{categories: list<string>}
     * }
     */
    private function indexMeta(LengthAwarePaginator $destinations): array
    {
        return [
            'pagination' => [
                'current_page' => $destinations->currentPage(),
                'per_page' => $destinations->perPage(),
                'last_page' => $destinations->lastPage(),
                'total' => $destinations->total(),
                'from' => $destinations->firstItem(),
                'to' => $destinations->lastItem(),
            ],
            'filters' => [
                'categories' => Destination::query()
                    ->select('category')
                    ->distinct()
                    ->orderBy('category')
                    ->pluck('category')
                    ->values()
                    ->all(),
            ],
        ];
    }
}
