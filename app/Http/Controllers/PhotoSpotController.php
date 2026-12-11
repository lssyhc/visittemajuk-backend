<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PhotoSpot\ListPhotoSpotRequest;
use App\Http\Requests\PhotoSpot\SavePhotoSpotRequest;
use App\Http\Requests\PhotoSpot\UpdatePhotoSpotRequest;
use App\Http\Resources\PhotoSpotResource;
use App\Models\PhotoSpot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class PhotoSpotController extends Controller
{
    private const string IMAGE_DIRECTORY = 'photospots';

    /**
     * Display a listing of the resource.
     */
    public function index(ListPhotoSpotRequest $request): JsonResponse
    {
        $photoSpots = $this->paginatedPhotoSpots($request, searchDescription: true);

        return $this->successResponse(
            data: PhotoSpotResource::collection($photoSpots->getCollection()),
            meta: $this->indexMeta($photoSpots),
        );
    }

    public function adminIndex(ListPhotoSpotRequest $request): JsonResponse
    {
        $photoSpots = $this->paginatedPhotoSpots($request, searchDescription: false);

        return $this->successResponse(
            data: PhotoSpotResource::collection($photoSpots->getCollection()),
            meta: $this->indexMeta($photoSpots),
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(SavePhotoSpotRequest $request): JsonResponse
    {
        $attributes = $request->photoSpotAttributes();
        $attributes['slug'] = Str::slug($attributes['title']);

        $photoSpot = new PhotoSpot;
        $this->saveWithPublicImage($photoSpot, $attributes, $request->validated('image'), self::IMAGE_DIRECTORY);

        return $this->successResponse(
            data: new PhotoSpotResource($photoSpot),
            message: 'Foto spot berhasil dibuat.',
            status: Response::HTTP_CREATED,
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(PhotoSpot $photoSpot): JsonResponse
    {
        return $this->successResponse(
            data: new PhotoSpotResource($photoSpot),
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePhotoSpotRequest $request, PhotoSpot $photoSpot): JsonResponse
    {
        $attributes = $request->photoSpotAttributes();
        $attributes['slug'] = Str::slug($attributes['title']);
        $image = $request->validated('image');

        if ($image instanceof UploadedFile) {
            $previousImage = $this->saveWithPublicImage($photoSpot, $attributes, $image, self::IMAGE_DIRECTORY);
            $this->deletePublicFile($previousImage, self::IMAGE_DIRECTORY);
        } else {
            $photoSpot->update($attributes);
        }

        return $this->successResponse(
            data: new PhotoSpotResource($photoSpot),
            message: 'Foto spot berhasil diperbarui.',
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PhotoSpot $photoSpot): JsonResponse
    {
        $this->deleteWithPublicImage($photoSpot, self::IMAGE_DIRECTORY);

        return $this->successResponse(
            message: 'Foto spot berhasil dihapus.',
        );
    }

    private function paginatedPhotoSpots(ListPhotoSpotRequest $request, bool $searchDescription): LengthAwarePaginator
    {
        $query = PhotoSpot::query();
        $search = $request->search();
        $category = $request->category();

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
            ->with('photoSpotGalleries:id,image,photo_spot_id')
            ->paginate($request->perPage())
            ->withQueryString();
    }

    private function indexMeta(LengthAwarePaginator $photoSpot): array
    {
        return [
            'pagination' => [
                'current_page' => $photoSpot->currentPage(),
                'per_page' => $photoSpot->perPage(),
                'last_page' => $photoSpot->lastPage(),
                'total' => $photoSpot->total(),
                'from' => $photoSpot->firstItem(),
                'to' => $photoSpot->lastItem(),
            ],
            'filters' => [
                'categories' => PhotoSpot::query()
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
