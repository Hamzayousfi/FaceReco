<?php

namespace Database\Seeders;

use App\Enums\PhotoVisibility;
use App\Models\FaceEmbedding;
use App\Models\MatchingPreference;
use App\Models\User;
use App\Models\UserConsent;
use App\Models\UserPhoto;
use App\Models\UserProfile;
use App\Services\Matching\MatchEligibility;
use App\Services\Matching\MatchingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Synthetic members for local UI development.
 *
 * The "photos" are generated abstract avatars (no faces) and the embeddings
 * are synthetic vectors clustered so that matches appear. None of this is
 * model output; real matching only happens for photos processed by the AI
 * service. Refuses to run outside the local environment.
 */
class DemoDataSeeder extends Seeder
{
    private const array COUNTRIES = ['DZ', 'FR', 'CA', 'DE', 'ES', 'GB', 'TN', 'US'];

    private const array INTERESTS = ['music', 'travel', 'cooking', 'football', 'photography', 'reading', 'hiking', 'cinema', 'chess', 'design'];

    private const array LANGUAGES = ['Arabic', 'French', 'English', 'Spanish', 'German', 'Tamazight'];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Demo data may only be seeded in the local environment.');
        }

        if (User::query()->where('email', 'demo@facematch.test')->exists()) {
            $this->command?->info('Demo data already present.');

            return;
        }

        $base = $this->randomUnitVector();
        $members = collect();

        foreach (range(1, 24) as $index) {
            $members->push($this->member($index, $this->near($base, 0.15 + ($index % 6) * 0.12)));
        }

        $demo = $this->member(0, $base, email: 'demo@facematch.test', name: 'Demo Member');

        foreach ([$demo, ...$members] as $user) {
            app(MatchEligibility::class)->sync($user);
        }

        app(MatchingService::class)->refreshFor($demo);

        $this->command?->info('Demo member: demo@facematch.test / password (synthetic data, local only).');
    }

    /**
     * @param  list<float>  $embedding
     */
    private function member(int $index, array $embedding, ?string $email = null, ?string $name = null): User
    {
        $name ??= fake()->firstName().' '.fake()->lastName();

        $user = User::factory()->create([
            'name' => $name,
            'email' => $email ?? 'member'.$index.'@facematch.test',
        ]);

        UserProfile::factory()->create([
            'user_id' => $user->id,
            'display_name' => Str::before($name, ' '),
            'username' => Str::slug(Str::before($name, ' '), '_').'_'.$index,
            'country' => self::COUNTRIES[$index % count(self::COUNTRIES)],
            'interests' => fake()->randomElements(self::INTERESTS, 3),
            'languages' => fake()->randomElements(self::LANGUAGES, 2),
            'photo_visibility' => $index % 3 === 0 ? PhotoVisibility::Unlocked : PhotoVisibility::Matches,
            'field_visibility' => ['age' => $index % 2 === 0 ? 'public' : 'unlocked'],
        ]);

        MatchingPreference::factory()->create(['user_id' => $user->id]);
        UserConsent::factory()->create(['user_id' => $user->id]);

        $photo = $this->avatarPhoto($user, $index);

        FaceEmbedding::query()->create([
            'user_id' => $user->id,
            'user_photo_id' => $photo->id,
            'embedding' => $embedding,
            'model_version' => config('facematch.embedding.model_version'),
            'quality_score' => 0.9,
        ]);

        return $user;
    }

    private function avatarPhoto(User $user, int $index): UserPhoto
    {
        $disk = (string) config('facematch.photos.disk');
        $name = (string) Str::uuid();
        $path = "photos/{$user->id}/{$name}.jpg";
        $thumbnail = "photos/{$user->id}/{$name}_thumb.jpg";
        $bytes = $this->abstractAvatar($index, 800);

        Storage::disk($disk)->put($path, $bytes);
        Storage::disk($disk)->put($thumbnail, $this->abstractAvatar($index, 480));

        return UserPhoto::factory()->primary()->create([
            'user_id' => $user->id,
            'disk' => $disk,
            'path' => $path,
            'thumbnail_path' => $thumbnail,
            'size_bytes' => strlen($bytes),
            'width' => 800,
            'height' => 800,
            'content_hash' => hash('sha256', $bytes.$user->id),
        ]);
    }

    /**
     * A soft two-colour gradient: clearly a placeholder, not a person.
     */
    /**
     * @param  int<1, max>  $size
     */
    private function abstractAvatar(int $seed, int $size): string
    {
        $image = imagecreatetruecolor($size, $size);
        $hue = ($seed * 47) % 360;

        for ($y = 0; $y < $size; $y++) {
            [$r, $g, $b] = $this->hsl(($hue + $y / $size * 60) % 360, 0.45, 0.55 + $y / $size * 0.2);
            imageline($image, 0, $y, $size, $y, (int) imagecolorallocate($image, $r, $g, $b));
        }

        imagefilledellipse($image, intdiv($size, 2), intdiv($size, 2), intdiv($size, 2), intdiv($size, 2), (int) imagecolorallocatealpha($image, 255, 255, 255, 80));

        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * @return array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>}
     */
    private function hsl(float $h, float $s, float $l): array
    {
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0], $h < 120 => [$x, $c, 0], $h < 180 => [0, $c, $x],
            $h < 240 => [0, $x, $c], $h < 300 => [$x, 0, $c], default => [$c, 0, $x],
        };

        $channel = fn (float $value): int => max(0, min(255, (int) (($value + $m) * 255)));

        return [$channel($r), $channel($g), $channel($b)];
    }

    /**
     * @return list<float>
     */
    private function randomUnitVector(): array
    {
        $vector = array_map(fn (): float => mt_rand() / mt_getrandmax() - 0.5, range(1, (int) config('facematch.embedding.dimensions')));

        return $this->normalize($vector);
    }

    /**
     * A unit vector roughly the given cosine distance away from the base.
     *
     * @param  list<float>  $base
     * @return list<float>
     */
    private function near(array $base, float $distance): array
    {
        $noise = $this->randomUnitVector();
        $weight = max(0.0, 1 - $distance);

        return $this->normalize(array_map(fn (float $a, float $b): float => $a * $weight + $b * (1 - $weight), $base, $noise));
    }

    /**
     * @param  list<float>  $vector
     * @return list<float>
     */
    private function normalize(array $vector): array
    {
        $norm = sqrt(array_sum(array_map(fn (float $v): float => $v * $v, $vector)));

        return array_map(fn (float $v): float => $v / $norm, $vector);
    }
}
