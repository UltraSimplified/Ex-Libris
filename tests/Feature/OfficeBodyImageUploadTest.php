<?php

use App\Models\Feature as FeatureModel;
use App\Models\Listing as ListingModel;
use App\Models\Page as PageModel;
use App\Nova\Feature;
use App\Nova\Listing;
use App\Nova\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Http\Requests\NovaRequest;

beforeEach(function () {
    Storage::fake('do');
});

/**
 * Save an upload through an Office form's Flexible field, and return the
 * path the layout was given.
 */
function uploadedThroughLayout(string $resource, string $model, string $attribute, string $layout, UploadedFile $file): string
{
    $record = new $model;
    $key = 'c000000000000001';

    $request = NovaRequest::create('/nova-api/test', 'POST', [
        $attribute => [[
            'layout' => $layout,
            'key' => $key,
            'attributes' => [$key.'__image' => '___upload-'.$key.'__image'],
        ]],
        '___nova_flexible_content_fields' => json_encode([$attribute]),
    ], [], ['___upload-'.$key.'__image' => $file]);

    collect((new $resource($record))->fields($request))
        ->first(fn ($field): bool => ($field->attribute ?? null) === $attribute)
        ->fill($request, $record);

    return collect($record->{$attribute})->toArray()[0]['attributes']['image'];
}

test('a large upload is stored as a webp scaled down to 1600 pixels', function (string $resource, string $model, string $attribute, string $layout, string $folder) {
    $path = uploadedThroughLayout($resource, $model, $attribute, $layout, UploadedFile::fake()->image('camera.jpg', 3200, 2000));

    [$width, $height, $type] = getimagesizefromstring(Storage::disk('do')->get($path));

    expect($path)->toMatch('#^'.$folder.'[A-Za-z0-9]{40}\.webp$#')
        ->and([$width, $height, $type])->toBe([1600, 1000, IMAGETYPE_WEBP]);
})->with([
    'feature, full width' => [Feature::class, FeatureModel::class, 'body', 'imgfull', ''],
    'feature, left' => [Feature::class, FeatureModel::class, 'body', 'imgleft', ''],
    'feature, right' => [Feature::class, FeatureModel::class, 'body', 'imgright', ''],
    'page, full width' => [Page::class, PageModel::class, 'body', 'imgfull', ''],
    'page, left' => [Page::class, PageModel::class, 'body', 'imgleft', ''],
    'page, right' => [Page::class, PageModel::class, 'body', 'imgright', ''],
    'listing gallery' => [Listing::class, ListingModel::class, 'gallery', 'image', 'gallery/'],
]);

test('an animated gif is kept as it was uploaded', function () {
    // Two frames, two pixels square.
    $gif = base64_decode('R0lGODlhAgACAPAAAP8AAAAAACH/C05FVFNDQVBFMi4wAwEAAAAh+QQACgAAACwAAAAAAgACAAACAoRRACH5BAAKAAAALAAAAAACAAIAgAAA/wAAAAIChFEAOw==');

    $path = uploadedThroughLayout(Feature::class, FeatureModel::class, 'body', 'imgfull', UploadedFile::fake()->createWithContent('moving.gif', $gif));

    expect($path)->toEndWith('.gif')
        ->and(Storage::disk('do')->get($path))->toBe($gif);
});

test('an svg is kept as it was uploaded', function () {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>';

    $path = uploadedThroughLayout(Feature::class, FeatureModel::class, 'body', 'imgfull', UploadedFile::fake()->createWithContent('logo.svg', $svg));

    expect($path)->toEndWith('.svg')
        ->and(Storage::disk('do')->get($path))->toBe($svg);
});
