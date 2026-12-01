<?php

namespace App\Services\Ai;

use App\Contracts\FaceAnalysisClient;
use App\Exceptions\FaceAnalysisUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the private FastAPI face-analysis service.
 */
class HttpFaceAnalysisClient implements FaceAnalysisClient
{
    public function analyze(string $imageBytes): FaceAnalysisResult
    {
        $token = (string) config('facematch.ai.token');

        if ($token === '') {
            throw new FaceAnalysisUnavailableException('AI_SERVICE_TOKEN is not configured.');
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->connectTimeout((int) config('facematch.ai.connect_timeout'))
                ->timeout((int) config('facematch.ai.timeout'))
                ->attach('image', $imageBytes, 'photo.jpg', ['Content-Type' => 'image/jpeg'])
                ->post(config('facematch.ai.url').'/v1/embeddings');
        } catch (ConnectionException $exception) {
            throw new FaceAnalysisUnavailableException('The AI service is unreachable.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new FaceAnalysisUnavailableException("The AI service responded with HTTP {$response->status()}.");
        }

        $data = $response->json();

        if (! is_array($data) || ! is_bool($data['success'] ?? null) || ! is_string($data['model_version'] ?? null)) {
            throw new FaceAnalysisUnavailableException('The AI service returned a malformed response.');
        }

        if ($data['success'] === false) {
            return new FaceAnalysisResult(
                success: false,
                faceDetected: (bool) ($data['face_detected'] ?? false),
                faceCount: (int) ($data['face_count'] ?? 0),
                embedding: null,
                modelVersion: $data['model_version'],
                qualityScore: isset($data['quality_score']) ? (float) $data['quality_score'] : null,
                errorCode: is_string($data['error_code'] ?? null) ? $data['error_code'] : 'unknown',
                message: is_string($data['message'] ?? null) ? $data['message'] : null,
            );
        }

        return new FaceAnalysisResult(
            success: true,
            faceDetected: true,
            faceCount: (int) ($data['face_count'] ?? 1),
            embedding: $this->validatedEmbedding($data['embedding'] ?? null),
            modelVersion: $data['model_version'],
            qualityScore: isset($data['quality_score']) ? (float) $data['quality_score'] : null,
        );
    }

    /**
     * Refuse anything that is not a well-formed, non-degenerate embedding.
     *
     * @return list<float>
     */
    private function validatedEmbedding(mixed $embedding): array
    {
        $dimensions = (int) config('facematch.embedding.dimensions');

        if (! is_array($embedding) || ! array_is_list($embedding) || count($embedding) !== $dimensions) {
            throw new FaceAnalysisUnavailableException('The AI service returned an embedding with unexpected dimensions.');
        }

        $squaredNorm = 0.0;

        foreach ($embedding as $component) {
            if ((! is_int($component) && ! is_float($component)) || ! is_finite((float) $component)) {
                throw new FaceAnalysisUnavailableException('The AI service returned a non-numeric embedding.');
            }

            $squaredNorm += $component ** 2;
        }

        if ($squaredNorm < 1e-12) {
            throw new FaceAnalysisUnavailableException('The AI service returned a zero embedding.');
        }

        return array_map(floatval(...), $embedding);
    }
}
