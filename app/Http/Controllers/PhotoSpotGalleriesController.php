<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PhotoSpotGalleries\SavePhotoSpotGalleriesRequest;
use App\Http\Resources\PhotoSpotGalleriesResource;
use App\Models\PhotoSpotGalleries;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class PhotoSpotGalleriesController extends Controller
{
    private const string IMAGE_DIRECTORY = 'photospots/galleries';

    /**
     * Store a newly created resource in storage.
     */
    public function store(SavePhotoSpotGalleriesRequest $request): JsonResponse
    {
        $gallery = new PhotoSpotGalleries;
        $this->saveWithPublicImage(
            $gallery,
            $request->photoSpotGalleriesAttributes(),
            $request->validated('image'),
            self::IMAGE_DIRECTORY,
        );

        return $this->successResponse(
            data: new PhotoSpotGalleriesResource($gallery),
            message: 'Galeri foto spot berhasil dibuat.',
            status: Response::HTTP_CREATED,
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(PhotoSpotGalleries $photoSpotGalleries): JsonResponse
    {
        $galleries = PhotoSpotGalleries::query()
            ->where('photo_spot_id', $photoSpotGalleries->photo_spot_id)
            ->get();

        return $this->successResponse(
            data: PhotoSpotGalleriesResource::collection($galleries),
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PhotoSpotGalleries $photoSpotGalleries): JsonResponse
    {
        $this->deleteWithPublicImage($photoSpotGalleries, self::IMAGE_DIRECTORY);

        return $this->successResponse(
            message: 'Galeri foto spot berhasil dihapus.'
        );
    }
}
