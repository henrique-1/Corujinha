<?php

use App\Services\Programming\RandomInputGeneratorService;

it('generates programming inputs matching configured schemas', function () {
    $service = new RandomInputGeneratorService;

    $inputs = $service->generateProgrammingInputs([
        ['type' => 'int', 'min' => 10, 'max' => 20],
        ['type' => 'float', 'min' => 1.0, 'max' => 5.0, 'precision' => 2],
        ['type' => 'string', 'min_length' => 4, 'max_length' => 4, 'charset' => 'lower'],
    ], 5);

    expect($inputs)->toHaveCount(5);

    foreach ($inputs as $entry) {
        $lines = explode("\n", $entry);
        expect($lines)->toHaveCount(3);
        expect((int) $lines[0])->toBeGreaterThanOrEqual(10)->toBeLessThanOrEqual(20);
        expect((float) $lines[1])->toBeGreaterThanOrEqual(1.0)->toBeLessThanOrEqual(5.0);
        expect($lines[2])->toMatch('/^[a-z]{4}$/');
    }
});

it('generates automata strings using only alphabet symbols', function () {
    $service = new RandomInputGeneratorService;

    $strings = $service->generateAutomataStrings(['a', 'b'], 8, 1, 5);

    expect($strings)->not->toBeEmpty();
    foreach ($strings as $s) {
        expect($s)->toMatch('/^[ab]{1,5}$/');
    }
});
