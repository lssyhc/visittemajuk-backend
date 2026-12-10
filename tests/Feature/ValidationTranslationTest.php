<?php

declare(strict_types=1);

use App\Models\Destination;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Translation\Translator;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Finder\Finder;

/**
 * @return array<string, string>
 */
function validationTranslationMessages(string $path): array
{
    /** @var array<string, mixed> $lines */
    $lines = require $path;

    return Arr::dot(Arr::except($lines, ['custom', 'attributes']));
}

function validationTranslationFrameworkPath(): string
{
    $translatorFile = (new ReflectionClass(Translator::class))->getFileName();

    return dirname((string) $translatorFile).'/lang/en/validation.php';
}

/**
 * @return list<string>
 */
function validationTranslationPlaceholders(string $message): array
{
    preg_match_all('/:([A-Za-z_]+)/', $message, $matches);

    $placeholders = array_values(array_unique(array_map('strtolower', $matches[1])));
    sort($placeholders);

    return $placeholders;
}

/**
 * @return array<string, list<string>>
 */
function validationTranslationRuleAttributes(): array
{
    $attributes = [];
    $requestsPath = app_path('Http/Requests');

    foreach (Finder::create()->files()->in($requestsPath)->name('*.php') as $file) {
        $class = 'App\\Http\\Requests\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

        if (! is_subclass_of($class, FormRequest::class) || (new ReflectionClass($class))->isAbstract()) {
            continue;
        }

        $request = $class::create('/', 'POST');
        $route = new Route('POST', '/', []);
        $route->bind($request);
        $route->setParameter('destination', (new Destination)->forceFill(['id' => 1]));
        $request->setRouteResolver(static fn (): Route => $route);

        foreach (array_keys($request->rules()) as $attribute) {
            $attributes[(string) $attribute][] = class_basename($class);
        }
    }

    ksort($attributes);

    return $attributes;
}

/**
 * @param  array<string, string>  $labels
 */
function validationTranslationHasLabel(string $attribute, array $labels): bool
{
    if (array_key_exists($attribute, $labels)) {
        return true;
    }

    $sampleAttributePath = str_replace('*', '0', $attribute);

    foreach (array_keys($labels) as $labelKey) {
        if (! str_contains($labelKey, '*')) {
            continue;
        }

        $pattern = '/^'.str_replace('\*', '[^.]*', preg_quote($labelKey, '/')).'$/';

        if (preg_match($pattern, $sampleAttributePath) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * @return list<string>
 */
function validationTranslationErrorMessages(TestResponse $response): array
{
    /** @var array<string, list<string>> $errors */
    $errors = $response->json('errors');

    return array_values(Arr::flatten($errors));
}

function validationTranslationAssertReadable(TestResponse $response): void
{
    foreach (validationTranslationErrorMessages($response) as $message) {
        expect($message)
            ->not->toContain('validation.')
            ->not->toMatch('/\b[A-Za-z_]+\.[A-Za-z_*0-9]+/');
    }
}

beforeEach(function () {
    app()->setLocale('id');
});

describe('lang/id/validation.php messages', function () {
    it('translates every framework validation message', function () {
        $english = validationTranslationMessages(validationTranslationFrameworkPath());
        $indonesian = validationTranslationMessages(lang_path('id/validation.php'));

        $missing = array_values(array_filter(
            array_keys($english),
            static fn (string $key): bool => ! is_string($indonesian[$key] ?? null) || trim($indonesian[$key]) === '',
        ));

        expect($missing)->toBe([]);
    });

    it('keeps the same placeholders as the framework messages', function () {
        $english = validationTranslationMessages(validationTranslationFrameworkPath());
        $indonesian = validationTranslationMessages(lang_path('id/validation.php'));

        $mismatched = [];

        foreach ($english as $key => $message) {
            if (! isset($indonesian[$key])) {
                continue;
            }

            if (validationTranslationPlaceholders($message) !== validationTranslationPlaceholders($indonesian[$key])) {
                $mismatched[] = $key;
            }
        }

        expect($mismatched)->toBe([]);
    });

    it('capitalizes attribute names that open a message', function () {
        $lowercaseStarts = array_keys(array_filter(
            validationTranslationMessages(lang_path('id/validation.php')),
            static fn (string $message): bool => str_starts_with($message, ':attribute'),
        ));

        expect($lowercaseStarts)->toBe([]);
    });
});

describe('lang/id/validation.php attributes', function () {
    it('labels every attribute used in form request rules', function () {
        /** @var array<string, string> $labels */
        $labels = trans('validation.attributes', [], 'id');

        $unlabeled = array_keys(array_filter(
            validationTranslationRuleAttributes(),
            static fn (string $attribute): bool => ! validationTranslationHasLabel($attribute, $labels),
            ARRAY_FILTER_USE_KEY,
        ));

        expect($unlabeled)->toBe([]);
    });

    it('writes labels in lowercase except abbreviations', function () {
        /** @var array<string, string> $labels */
        $labels = trans('validation.attributes', [], 'id');

        $capitalized = array_keys(array_filter(
            $labels,
            static function (string $label): bool {
                $withoutAbbreviations = (string) preg_replace('/\b[A-Z]{2,}\b/', '', $label);

                return $withoutAbbreviations !== mb_strtolower($withoutAbbreviations);
            },
        ));

        expect($capitalized)->toBe([]);
    });
});

describe('Indonesian validation responses', function () {
    it('names per_page in the public destination listing', function () {
        $response = $this->getJson('/api/destinations?per_page=999')
            ->assertUnprocessable()
            ->assertJsonPath('errors.per_page.0', 'Jumlah per halaman tidak boleh lebih dari 50.');

        validationTranslationAssertReadable($response);
    });

    it('names the accommodation category filter', function () {
        $response = $this->getJson('/api/accomodations?category=hotel')
            ->assertUnprocessable();

        expect($response->json('errors.category.0'))->toStartWith('Kategori');
        validationTranslationAssertReadable($response);
    });

    it('names the footer contact email in site settings', function () {
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $response = $this->putJson('/api/admin/site/settings', [
            'footer' => ['contact' => ['email' => 'bukan-email']],
        ])->assertUnprocessable();

        expect($response->json('errors')['footer.contact.email'][0])->toStartWith('Email');
        validationTranslationAssertReadable($response);
    });

    it('names oversized destination gallery files as gallery images', function () {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $response = $this->post('/api/admin/destinations', [
            'title' => 'Pantai Temajuk',
            'description' => 'Pantai eksotis dengan pasir putih.',
            'fullDescription' => 'Pantai Temajuk adalah pantai eksotis di ujung barat Indonesia.',
            'image' => UploadedFile::fake()->image('pantai.jpg'),
            'category' => 'Pantai',
            'price' => 'Rp 10.000',
            'location' => 'Desa Temajuk',
            'openHours' => '24 jam',
            'gallery' => [UploadedFile::fake()->image('galeri.jpg')->size(2048)],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        expect($response->json('errors')['gallery.0'][0])->toBe('Gambar galeri tidak boleh lebih dari 1024 KB.');
        validationTranslationAssertReadable($response);
    });

    it('names accommodation gallery uploads without the main image label', function () {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(), ['api:access']);

        $response = $this->post('/api/admin/accomodationGalleries', [
            'image' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
            'accomodation_id' => 'resort-baru',
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $message = $response->json('errors.image.0');

        expect($message)->toStartWith('Gambar')->not->toContain('utama');
        validationTranslationAssertReadable($response);
    });
});
