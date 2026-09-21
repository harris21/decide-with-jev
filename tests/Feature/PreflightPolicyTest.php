<?php

use App\Services\CheckContent;
use App\Services\PreflightPolicy;
use Laravel\Ai\Classification;
use Laravel\Ai\Prompts\ClassificationPrompt;
use Laravel\Ai\Responses\ClassificationResponse;
use Laravel\Ai\Responses\Data\BooleanAnswer;
use Laravel\Ai\Responses\Data\ChoiceAnswer;
use Laravel\Ai\Responses\Data\ScoreAnswer;

it('uses explicit evidence for its recommendation', function ($yes, $score, $confidence, $expected) {
    Classification::fake([[
        'delivers' => new BooleanAnswer($yes),
        'format' => new ChoiceAnswer('tutorial', [
            'tutorial' => 1.0, 'announcement' => 0.0, 'opinion' => 0.0, 'other' => 0.0,
        ], 1.0),
        'actionability' => new ScoreAnswer(
            $score, [0 => 1 - $score / 2, 1 => 0.0, 2 => $score / 2],
            CheckContent::LEVELS, $confidence,
        ),
    ]])->preventStrayClassifications();
    $samples = require resource_path('preflight/samples.php');
    $response = app(CheckContent::class)->check($samples['brief'], $samples['complete']);
    expect(app(PreflightPolicy::class)->recommend($response))->toBe($expected);
    Classification::assertClassified(fn (ClassificationPrompt $prompt) => $prompt->asks('delivers')
        && $prompt->asks('format') && $prompt->asks('actionability')
        && $prompt->model === CheckContent::MODEL && $prompt->timeout === 15);
})->with([
    'ready' => [0.95, 2.0, 1.0, 'ready-for-editor'],
    'weak promise' => [0.10, 2.0, 1.0, 'revise'],
    'middle' => [0.50, 2.0, 1.0, 'needs-review'],
    'null confidence' => [0.95, 2.0, null, 'needs-review'],
]);

it('does not treat a missing answer as no', function () {
    Classification::fake()->preventStrayClassifications(false);
    $samples = require resource_path('preflight/samples.php');
    $generated = app(CheckContent::class)->check($samples['brief'], $samples['complete']);
    // Explicit empty response: an empty fake override would auto-fill answers.
    $missing = new ClassificationResponse([], $generated->usage, $generated->meta);
    expect(app(PreflightPolicy::class)->recommend($missing))->toBe('needs-review');
});
