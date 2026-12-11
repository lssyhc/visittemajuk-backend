<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AccomodationGalleries\SaveAccomodationGalleriesRequest;
use App\Http\Resources\AccomodationGalleriesResource;
use App\Models\AccomodationGalleries;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AccomodationGalleriesController extends Controller
{
    private const string IMAGE_DIRECTORY = 'accomodations/galleries';

    /**
     * Store a newly created resource in storage.
     */
    public function store(SaveAccomodationGalleriesRequest $request): JsonResponse
    {
        $gallery = new AccomodationGalleries;
        $this->saveWithPublicImage(
            $gallery,
            $request->accomodationGalleriesAttributes(),
            $request->validated('image'),
            self::IMAGE_DIRECTORY,
        );

        return $this->successResponse(
            data: new AccomodationGalleriesResource($gallery),
            message: 'Galeri akomodasi berhasil dibuat.',
            status: Response::HTTP_CREATED,
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(AccomodationGalleries $accomodationGalleries): JsonResponse
    {
        $galleries = AccomodationGalleries::query()
            ->where('accomodation_id', $accomodationGalleries->accomodation_id)
            ->get();

        return $this->successResponse(
            data: AccomodationGalleriesResource::collection($galleries),
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(AccomodationGalleries $accomodationGalleries): JsonResponse
    {
        $this->deleteWithPublicImage($accomodationGalleries, self::IMAGE_DIRECTORY);

        return $this->successResponse(
            message: 'Galeri akomodasi berhasil dihapus.'
        );
    }
}
