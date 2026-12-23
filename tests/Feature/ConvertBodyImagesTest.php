<?php

use App\Models\Feature;
use App\Models\Listing;
use App\Models\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('do');
    Storage::fake('local');
});

/**
 * A picture on the disk, too big for the site, and layouts that show it.
 */
function layoutsShowingStoredPicture(string $path, string $layout = 'imgfull'): string
{
    Storage::disk('do')->put($path, UploadedFile::fake()->image(basename($path), 2400, 1200)->get());

    return (string) json_encode([
        ['layout' => 'copy', 'key' => 'cText00000000001', 'attributes' => ['text' => '<p>Café, 50% off.</p>']],
        ['layout' => $layout, 'key' => 'cImage0000000001', 'attributes' => ['image' => $path, 'caption' => null]],
    ]);
}

test('a dry run changes nothing', function () {
    $body = layoutsShowingStoredPicture('photo.jpg');
    $feature = Feature::factory()->create(['body' => $body]);

    $this->artisan('images:convert-bodies')
        ->expectsOutputToContain('Would convert 1 image(s)')
        ->assertSuccessful();

    expect($feature->refresh()->body)->toBe($body)
        ->and(Storage::disk('do')->allFiles())->toBe(['photo.jpg'])
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

test('each picture is replaced by a smaller webp, with the original and everything around it kept', function (string $model, string $column, string $path, string $copy) {
    $stored = layoutsShowingStoredPicture($path);
    $record = $model::factory()->create([$column => $stored]);
    $lastEdited = $record->refresh()->updated_at;

    $this->travel(1)->hour();
    $this->artisan('images:convert-bodies --commit')->assertSuccessful();

    $record->refresh();
    [$width, $height, $type] = getimagesizefromstring(Storage::disk('do')->get($copy));

    expect($record->{$column})->toBe(str_replace(json_encode($path), json_encode($copy), $stored))
        ->and($record->updated_at->equalTo($lastEdited))->toBeTrue()
        ->and([$width, $height, $type])->toBe([1600, 800, IMAGETYPE_WEBP]);
    Storage::disk('do')->assertExists($path);
})->with([
    'feature' => [Feature::class, 'body', 'photo.jpg', md5('photo.jpg').'.webp'],
    'page' => [Page::class, 'body', 'photo.png', md5('photo.png').'.webp'],
    'listing gallery' => [Listing::class, 'gallery', 'gallery/photo.jpg', 'gallery/'.md5('gallery/photo.jpg').'.webp'],
]);

test('each change is noted so that it can be undone', function () {
    $feature = Feature::factory()->create(['body' => layoutsShowingStoredPicture('photo.jpg')]);

    $this->artisan('images:convert-bodies --commit')->assertSuccessful();

    $note = json_decode(Storage::disk('local')->get(Storage::disk('local')->files()[0]), true);

    expect($note)->toBe(['model' => Feature::class, 'id' => $feature->id, 'changes' => ['photo.jpg' => md5('photo.jpg').'.webp']]);
});

test('running it twice changes nothing the second time', function () {
    $feature = Feature::factory()->create(['body' => layoutsShowingStoredPicture('photo.jpg')]);

    $this->artisan('images:convert-bodies --commit')->assertSuccessful();
    $body = $feature->refresh()->body;

    $this->artisan('images:convert-bodies --commit')
        ->expectsOutputToContain('Converted 0 image(s)')
        ->assertSuccessful();

    expect($feature->refresh()->body)->toBe($body);
});

test('a file that cannot be read is reported, left alone and does not stop the rest', function () {
    $missing = Feature::factory()->create(['body' => json_encode([
        ['layout' => 'imgfull', 'key' => 'cImage0000000001', 'attributes' => ['image' => 'gone.jpg']],
    ])]);
    $feature = Feature::factory()->create(['body' => layoutsShowingStoredPicture('photo.jpg')]);

    $this->artisan('images:convert-bodies --commit')
        ->expectsOutputToContain('gone.jpg')
        ->assertSuccessful();

    expect($missing->refresh()->body)->toContain('gone.jpg')
        ->and($feature->refresh()->body)->toContain(md5('photo.jpg').'.webp');
});

test('an older page of plain html is left alone', function () {
    $page = Page::factory()->create(['body' => '<p><img src="photo.jpg"></p>']);

    $this->artisan('images:convert-bodies --commit')->assertSuccessful();

    expect($page->refresh()->body)->toBe('<p><img src="photo.jpg"></p>');
});
