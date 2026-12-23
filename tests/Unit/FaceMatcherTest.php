<?php

/*
 * Face matching and learning (App\Services\FaceMatcher).
 *
 * No database: employees are built in memory and never saved, and the
 * matcher's pure methods (identify, learnedViewsAfter) are called directly.
 * Faces are made-up 128-number descriptors placed at known distances.
 */

use App\Models\Employee;
use App\Services\FaceMatcher;

/** A random face, about 1.0 away from any other random face (like two different people). */
function fakeFace(int $seed): array
{
    mt_srand($seed);

    $face = [];

    for ($i = 0; $i < 128; $i++) {
        // Sum of uniforms: roughly normal, spread so two faces are ~1.0 apart.
        $face[] = (mt_rand() / mt_getrandmax() + mt_rand() / mt_getrandmax() + mt_rand() / mt_getrandmax() - 1.5) * 0.125;
    }

    return $face;
}

/** A random direction of length 1. */
function fakeDirection(int $seed): array
{
    $direction = fakeFace($seed);
    $length = sqrt(array_sum(array_map(fn ($v) => $v * $v, $direction)));

    return array_map(fn ($v) => $v / $length, $direction);
}

/** $face moved $distance along $direction. */
function moved(array $face, array $direction, float $distance): array
{
    return array_map(fn ($v, $d) => $v + $d * $distance, $face, $direction);
}

/** Three camera frames of the same face, each a little different. */
function framesOf(array $face, int $seed): array
{
    return [
        moved($face, fakeDirection($seed + 1), 0.04),
        moved($face, fakeDirection($seed + 2), 0.04),
        moved($face, fakeDirection($seed + 3), 0.04),
    ];
}

function fakeEmployee(int $id): Employee
{
    $employee = new Employee();
    $employee->id = $id;
    $employee->name = 'Employee ' . $id;

    return $employee;
}

beforeEach(function () {
    $this->matcher = new FaceMatcher();

    $this->anna = fakeFace(1);
    $this->ben = fakeFace(2);
});

it('recognises a registered face and says how sure it is', function () {
    $known = collect([
        FaceMatcher::known(fakeEmployee(1), $this->anna),
        FaceMatcher::known(fakeEmployee(2), $this->ben),
    ]);

    $match = $this->matcher->identify(framesOf($this->anna, 10), $known);

    expect($match)->not->toBeNull()
        ->and($match['employee']->id)->toBe(1)
        ->and($match['distance'])->toBeLessThan(0.1)
        ->and($match['margin'])->toBeGreaterThan(0.5);
});

it('does not recognise a face too far from every stored view', function () {
    $direction = fakeDirection(20);
    $known = collect([FaceMatcher::known(fakeEmployee(1), $this->anna)]);

    $frames = framesOf(moved($this->anna, $direction, 0.75), 21);

    expect($this->matcher->identify($frames, $known))->toBeNull();
});

it('recognises a face through a learned view the registered face alone would miss', function () {
    $direction = fakeDirection(20);
    $learned = moved($this->anna, $direction, 0.4);
    $frames = framesOf(moved($this->anna, $direction, 0.75), 21);

    $withLearned = collect([
        FaceMatcher::known(fakeEmployee(1), $this->anna, [$learned]),
        FaceMatcher::known(fakeEmployee(2), $this->ben),
    ]);

    $match = $this->matcher->identify($frames, $withLearned);

    expect($match)->not->toBeNull()
        ->and($match['employee']->id)->toBe(1);
});

it('learns a new view after a very sure recognition', function () {
    $known = collect([
        FaceMatcher::known(fakeEmployee(1), $this->anna),
        FaceMatcher::known(fakeEmployee(2), $this->ben),
    ]);

    // Evening light: 0.3 from the registered face (still a sure match).
    $frames = framesOf(moved($this->anna, fakeDirection(30), 0.3), 31);
    $match = $this->matcher->identify($frames, $known);

    $learned = $this->matcher->learnedViewsAfter($frames, $match, $known);

    expect($learned)->toHaveCount(1)
        ->and($this->matcher->distance($learned[0], $this->anna))->toBeGreaterThan(0.25)->toBeLessThan(0.35);
});

it('does not learn when the recognition was not sure enough', function () {
    $known = collect([FaceMatcher::known(fakeEmployee(1), $this->anna)]);
    $frames = framesOf(moved($this->anna, fakeDirection(30), 0.44), 31);

    $match = $this->matcher->identify($frames, $known);

    expect($match)->not->toBeNull()
        ->and($match['distance'])->toBeGreaterThan(FaceMatcher::LEARN_MEAN_MAX)
        ->and($this->matcher->learnedViewsAfter($frames, $match, $known))->toBeNull();
});

it('does not learn when the next person is too close', function () {
    $known = collect([FaceMatcher::known(fakeEmployee(1), $this->anna)]);
    $frames = framesOf(moved($this->anna, fakeDirection(30), 0.3), 31);
    $match = $this->matcher->identify($frames, $known);

    $match['margin'] = FaceMatcher::LEARN_MIN_MARGIN - 0.01;

    expect($this->matcher->learnedViewsAfter($frames, $match, $known))->toBeNull();
});

it('does not learn a view it already has', function () {
    $known = collect([FaceMatcher::known(fakeEmployee(1), $this->anna)]);
    $frames = framesOf($this->anna, 40);

    $match = $this->matcher->identify($frames, $known);

    expect($this->matcher->learnedViewsAfter($frames, $match, $known))->toBeNull();
});

it('never learns a view that drifts away from the registered face', function () {
    $direction = fakeDirection(50);

    // Matched through a learned view, but 0.6 from the registered face.
    $known = collect([
        FaceMatcher::known(fakeEmployee(1), $this->anna, [moved($this->anna, $direction, 0.45)]),
    ]);
    $frames = framesOf(moved($this->anna, $direction, 0.6), 51);

    $match = $this->matcher->identify($frames, $known);

    expect($match)->not->toBeNull()
        ->and($this->matcher->learnedViewsAfter($frames, $match, $known))->toBeNull();
});

it('never learns a view that looks like another employee', function () {
    // Ben is registered 0.75 from Anna; the new view sits between them.
    $towardsBen = fakeDirection(60);
    $ben = moved($this->anna, $towardsBen, 0.75);

    $known = collect([
        FaceMatcher::known(fakeEmployee(1), $this->anna),
        FaceMatcher::known(fakeEmployee(2), $ben),
    ]);
    $frames = framesOf(moved($this->anna, $towardsBen, 0.3), 61);

    $match = $this->matcher->identify($frames, $known);

    expect($match)->not->toBeNull()
        ->and($match['employee']->id)->toBe(1);

    // Pretend it was a very sure match: it must still not be learned (0.45 from Ben).
    $match['margin'] = 1.0;

    expect($this->matcher->learnedViewsAfter($frames, $match, $known))->toBeNull();
});

it('keeps only the newest learned views', function () {
    $learned = [];

    for ($i = 0; $i < FaceMatcher::LEARN_MAX; $i++) {
        $learned[] = moved($this->anna, fakeDirection(100 + $i), 0.3);
    }

    $known = collect([
        FaceMatcher::known(fakeEmployee(1), $this->anna, $learned),
        FaceMatcher::known(fakeEmployee(2), $this->ben),
    ]);
    $frames = framesOf(moved($this->anna, fakeDirection(200), 0.3), 201);

    $match = $this->matcher->identify($frames, $known);
    $result = $this->matcher->learnedViewsAfter($frames, $match, $known);

    expect($result)->toHaveCount(FaceMatcher::LEARN_MAX)
        ->and($result[0])->toEqual($learned[1])
        ->and($this->matcher->distance(end($result), moved($this->anna, fakeDirection(200), 0.3)))->toBeLessThan(0.05);
});
