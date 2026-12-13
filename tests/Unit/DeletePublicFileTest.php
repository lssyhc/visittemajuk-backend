<?php

declare(strict_types=1);

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->controller = new class extends Controller
    {
        public function remove(?string $path): void
        {
            $this->deletePublicFile($path, 'photospots');
        }
    };
});

it('deletes a file inside the requested directory', function () {
    $disk = Storage::fake('public');
    $disk->put('photospots/a.jpg', 'photo spot');

    $this->controller->remove('photospots/a.jpg');

    $disk->assertMissing('photospots/a.jpg');
});

it('ignores paths outside the requested directory and invalid stored values', function (?string $path) {
    Storage::shouldReceive('disk')->never();

    $this->controller->remove($path);
})->with([
    'another directory' => ['destinations/hero.jpg'],
    'parent path segment' => ['photospots/../destinations/hero.jpg'],
    'absolute path' => ['/photospots/a.jpg'],
    'backslash' => ['photospots\\a.jpg'],
    'backslash within the directory' => ['photospots/folder\\a.jpg'],
    'URL' => ['https://images.pexels.com/photos/a.jpg'],
    'URL marker within the directory' => ['photospots/https://example.test/a.jpg'],
    'empty string' => [''],
    'null value' => [null],
]);
