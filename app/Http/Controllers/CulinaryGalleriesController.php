<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CulinaryGalleries\SaveCulinaryGalleriesRequest;
use App\Http\Resources\CulinaryGalleriesResource;
use App\Models\CulinaryGalleries;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class CulinaryGalleriesController extends Controller
{
    private const string IMAGE_DIRECTORY = 'culinaries/galleries';

    /**
     * Store a newly created resource in storage.
     */
    public function store(SaveCulinaryGalleriesRequest $request): JsonResponse
    {
        $culinary = new CulinaryGalleries;
        $this->saveWithPublicImage(
            $culinary,
            $request->culinaryGalleriesAttributes(),
            $request->validated('image'),
            self::IMAGE_DIRECTORY,
        );

        return $this->successResponse(
            data: new CulinaryGalleriesResource($culinary),
            message: 'Galeri kuliner berhasil dibuat.',
            status: Response::HTTP_CREATED,
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(CulinaryGalleries $culinaryGalleries)
    {
        $this->deleteWithPublicImage($culinaryGalleries, self::IMAGE_DIRECTORY);

        return $this->successResponse(
            message: 'Galeri kuliner berhasil dihapus.'
        );
    }
}
