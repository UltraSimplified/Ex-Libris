<?php

namespace App\Console\Commands;

use App\Models\Feature;
use App\Models\Listing;
use App\Models\Page;
use App\Services\Images\BodyImage;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Throwable;

/**
 * Converts the JPEGs and PNGs put in features, pages and listing galleries
 * before the Office converted them itself.
 *
 * Originals stay in the bucket: live and staging share it, so a file this
 * database has finished with may still be shown by the other one. Each
 * change is noted in storage/app as it is made, which is also the way back.
 *
 * Runs as a dry run unless --commit is passed, because the configured
 * database may be the live one.
 */
class ConvertBodyImages extends Command
{
    protected $signature = 'images:convert-bodies
        {--commit : Actually store the copies and update what shows them}';

    protected $description = 'Convert existing article, page and gallery images to webp, keeping the originals';

    /**
     * Which column of each model holds layouts with images in them.
     *
     * @var array<class-string<Model>, string>
     */
    private const COLUMNS = [
        Feature::class => 'body',
        Page::class => 'body',
        Listing::class => 'gallery',
    ];

    private int $converted = 0;

    private int $unchanged = 0;

    private int $saved = 0;

    /**
     * @var list<string>
     */
    private array $unreadable = [];

    public function handle(BodyImage $images): int
    {
        $this->converted = $this->unchanged = $this->saved = 0;
        $this->unreadable = [];

        $log = 'body-images-'.now()->format('Y-m-d-His').'.jsonl';

        foreach (self::COLUMNS as $model => $column) {
            $model::query()
                ->whereNotNull($column)
                ->lazyById()
                ->each(fn (Model $record) => $this->convertRecord($record, $column, $images, $log));
        }

        foreach ($this->unreadable as $line) {
            $this->warn('Left alone, could not be read. '.$line);
        }

        $tally = $this->converted.' image(s), saving '.Number::fileSize($this->saved, 1).'; '.$this->unchanged.' would be no smaller.';

        if (! $this->option('commit')) {
            $this->warn('Would convert '.$tally.' Re-run with --commit to convert.');

            return self::SUCCESS;
        }

        $this->info('Converted '.$tally);

        if ($this->converted > 0) {
            $this->info('Changes noted in '.Storage::disk('local')->path($log));
        }

        return self::SUCCESS;
    }

    private function convertRecord(Model $record, string $column, BodyImage $images, string $log): void
    {
        $stored = (string) $record->getRawOriginal($column);
        $changes = [];

        foreach ($this->unconverted($stored) as $path) {
            $copy = $this->convert($path, class_basename($record).' '.$record->getKey(), $images);

            if ($copy !== null) {
                $changes[$path] = $copy;
            }
        }

        if ($changes === [] || ! $this->option('commit')) {
            return;
        }

        $this->replace($record, $column, $stored, $changes);

        Storage::disk('local')->append($log, (string) json_encode([
            'model' => $record::class,
            'id' => $record->getKey(),
            'changes' => $changes,
        ]));
    }

    /**
     * The JPEGs and PNGs the layouts show.
     *
     * @return list<string>
     */
    private function unconverted(string $stored): array
    {
        $layouts = json_decode($stored, true);

        // An older page is a lump of HTML rather than layouts.
        if (! is_array($layouts)) {
            return [];
        }

        return collect($layouts)
            ->map(fn (mixed $layout): mixed => data_get($layout, 'attributes.image'))
            ->filter(fn (mixed $path): bool => is_string($path)
                && preg_match('/\.(jpe?g|png)$/i', $path) === 1
                && ! str_contains($path, '://')
                && ! str_contains($path, '..'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The path of the picture's webp copy, or null when it is left alone.
     * On a dry run nothing is stored, and the path is the original's.
     */
    private function convert(string $path, string $shownBy, BodyImage $images): ?string
    {
        try {
            $before = Storage::disk('do')->size($path);
            $encoded = $images->smallerCopy($path);

            if ($encoded === null) {
                $this->unchanged++;

                return null;
            }

            $copy = $this->option('commit') ? $images->putCopy($path, $encoded) : $path;
        } catch (Throwable $e) {
            // One bad file does not stop the run, but it is not waved
            // through either: the reason goes to the log, and its gist to
            // whoever is watching the command.
            report($e);

            $this->unreadable[] = $shownBy.': '.$path.' ('.$e->getMessage().')';

            return null;
        }

        $this->converted++;
        $this->saved += $before - strlen($encoded);
        $this->line($shownBy.': '.$path.' '.Number::fileSize($before, 1).' to '.Number::fileSize(strlen($encoded), 1));

        return $copy;
    }

    /**
     * Point the record at the copies, swapping each path in the stored JSON
     * so that everything around it stays exactly as it was. Quietly, and
     * without touching updated_at: nobody has edited it, and a feature's
     * save would delete the originals.
     *
     * @param  array<string, string>  $changes
     */
    private function replace(Model $record, string $column, string $stored, array $changes): void
    {
        foreach ($changes as $from => $to) {
            $stored = str_replace(
                [(string) json_encode($from), (string) json_encode($from, JSON_UNESCAPED_SLASHES)],
                (string) json_encode($to),
                $stored,
            );
        }

        $record->timestamps = false;
        $record->forceFill([$column => $stored])->saveQuietly();
    }
}
