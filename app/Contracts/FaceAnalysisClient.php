<?php

namespace App\Contracts;

use App\Exceptions\FaceAnalysisUnavailableException;
use App\Services\Ai\FaceAnalysisResult;

interface FaceAnalysisClient
{
    /**
     * Detect a face in the image and return its embedding.
     *
     * @throws FaceAnalysisUnavailableException
     */
    public function analyze(string $imageBytes): FaceAnalysisResult;
}
