<?php

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhotoJob;
use App\Models\FaceEmbedding;
use App\Models\UserPhoto;
use App\Services\Payments\PaymentService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/*
 * Controlled background migration to a new embedding model: every processed
 * photo whose embedding was produced by another model version is queued again.
 * Old embeddings stay out of the search index (it only serves the configured
 * version) until their replacement is written.
 */
Artisan::command('facematch:reprocess-embeddings {--chunk=200 : Photos queued per batch}', function (): int {
    $version = (string) config('facematch.embedding.model_version');
    $queued = 0;

    UserPhoto::query()
        ->where('status', PhotoStatus::Processed)
        ->whereDoesntHave('embedding', fn ($query) => $query->where('model_version', $version))
        ->select('id')
        ->chunkById((int) $this->option('chunk'), function ($photos) use (&$queued): void {
            foreach ($photos as $photo) {
                $photo->newQuery()->whereKey($photo->id)->update(['status' => PhotoStatus::Pending]);
                ProcessPhotoJob::dispatch($photo->id);
                $queued++;
            }
        });

    FaceEmbedding::query()->where('model_version', '<>', $version)->update(['is_searchable' => false]);

    $this->info("Queued {$queued} photo(s) for re-processing with model [{$version}].");

    return 0;
})->purpose('Re-generate face embeddings after the embedding model version changes');

/*
 * Aggregate nearest-neighbour distance distribution, for calibrating the
 * similarity levels. Prints histogram counts only: no embeddings, no users.
 */
Artisan::command('facematch:similarity-report {--sample=500 : Users sampled}', function (): int {
    $version = (string) config('facematch.embedding.model_version');
    $buckets = array_fill_keys(array_map(fn (int $i): string => sprintf('%.2f-%.2f', $i / 20, ($i + 1) / 20), range(0, 39)), 0);

    $rows = DB::select(<<<'SQL'
        SELECT (SELECT min(o.embedding <=> s.embedding)
                FROM face_embeddings o
                WHERE o.is_searchable AND o.model_version = s.model_version AND o.user_id <> s.user_id) AS nearest
        FROM (SELECT * FROM face_embeddings WHERE is_searchable AND model_version = ? ORDER BY random() LIMIT ?) s
        SQL, [$version, (int) $this->option('sample')]);

    foreach ($rows as $row) {
        if ($row->nearest !== null) {
            $index = min(39, (int) floor(((float) $row->nearest) * 20));
            $buckets[array_keys($buckets)[$index]]++;
        }
    }

    $this->info("Nearest-neighbour cosine distance for {$version} (n=".count($rows).')');
    $this->table(['distance', 'users'], collect($buckets)->filter()->map(fn (int $count, string $range): array => [$range, $count])->values()->all());
    $this->line('Current upper bounds: '.json_encode(config('facematch.matching.levels')));

    return 0;
})->purpose('Show the nearest-match distance distribution to help calibrate similarity levels');

Artisan::command('facematch:expire-payments', function (PaymentService $payments): int {
    $this->info("Expired {$payments->expireStale()} stale payment(s).");

    return 0;
})->purpose('Verify and close checkouts that were never completed');

Artisan::command('facematch:requeue-stuck-photos', function (): int {
    $stuck = UserPhoto::query()
        ->whereIn('status', [PhotoStatus::Pending, PhotoStatus::Processing])
        ->where('updated_at', '<', now()->subMinutes(30))
        ->whereHas('user.activeBiometricConsent')
        ->pluck('id');

    $stuck->each(fn (string $photoId) => ProcessPhotoJob::dispatch($photoId));

    $this->info("Re-queued {$stuck->count()} stuck photo(s).");

    return 0;
})->purpose('Re-queue photos whose processing job was lost');

Schedule::command('facematch:expire-payments')->everyTenMinutes()->withoutOverlapping();
Schedule::command('facematch:requeue-stuck-photos')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('queue:prune-failed --hours=336')->daily();
Schedule::command('auth:clear-resets')->daily();
