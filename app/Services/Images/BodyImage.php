<?php

namespace App\Services\Images;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Format;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Laravel\Facades\Image;

/**
 * Stores a picture uploaded to a feature's or page's body, or a listing's
 * gallery, in the Office as a webp no bigger than a reader will see.
 */
final class BodyImage
{
    private const MAX_EDGE = 1600;

    private const QUALITY = 82;

    private const DISK = 'do';

    /**
     * What is converted. Anything else, such as an SVG, is kept as it is.
     *
     * @var list<string>
     */
    private const CONVERTED = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /**
     * Store the upload and return its path on the disk.
     */
    public function store(UploadedFile $file, string $directory = ''): string
    {
        $extension = $file->extension();

        if (! in_array($extension, self::CONVERTED, true)) {
            return $this->put((string) $file->get(), $extension, $directory);
        }

        $image = Image::decodePath($file->getPathname());

        // An animated GIF is meant to move, so it is not flattened.
        if ($image->isAnimated()) {
            return $this->put((string) $file->get(), $extension, $directory);
        }

        return $this->put($this->encode($image), 'webp', $directory);
    }

    /**
     * A picture already on the disk as the webp an upload would now become,
     * or null when that would be no smaller. Throws if the file cannot be
     * read as an image.
     */
    public function smallerCopy(string $path): ?string
    {
        $original = (string) Storage::disk(self::DISK)->get($path);
        $encoded = $this->encode(Image::decodeBinary($original));

        return strlen($encoded) < strlen($original) ? $encoded : null;
    }

    /**
     * Store the smaller copy of a picture beside it and return its path,
     * leaving the original where it is.
     *
     * The copy is named after the original because live and staging share
     * the bucket but not a database, so running against both lands on one
     * file rather than two.
     */
    public function putCopy(string $path, string $encoded): string
    {
        $directory = dirname($path);
        $copy = ($directory === '.' ? '' : $directory.'/').md5($path).'.webp';

        Storage::disk(self::DISK)->put($copy, $encoded);

        return $copy;
    }

    private function encode(ImageInterface $image): string
    {
        return (string) $image
            ->orient()
            ->scaleDown(self::MAX_EDGE, self::MAX_EDGE)
            ->encodeUsingFormat(Format::WEBP, quality: self::QUALITY);
    }

    private function put(string $contents, string $extension, string $directory): string
    {
        $path = ltrim($directory.'/'.Str::random(40).'.'.$extension, '/');

        Storage::disk(self::DISK)->put($path, $contents);

        return $path;
    }
}
