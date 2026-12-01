<?php

namespace App\Services\Ai;

final readonly class FaceAnalysisResult
{
    /**
     * @param  list<float>|null  $embedding
     */
    public function __construct(
        public bool $success,
        public bool $faceDetected,
        public int $faceCount,
        public ?array $embedding,
        public string $modelVersion,
        public ?float $qualityScore,
        public ?string $errorCode = null,
        public ?string $message = null,
    ) {}
}
