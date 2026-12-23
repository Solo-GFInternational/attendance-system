<?php

namespace App\Services;

use App\Models\Employee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Face matching for the attendance kiosk.
 *
 * Descriptors are the 128-number face-api.js embeddings. Two faces are
 * compared by Euclidean distance: smaller = more alike. face-api's usual
 * cut-off is 0.6; the limits below are deliberately stricter, and a match
 * also has to be clearly better than the next-closest employee, so the
 * kiosk prefers "not recognised, try again" over picking the wrong person.
 */
class FaceMatcher
{
    /** Average distance across all samples must be at or below this. */
    public const MATCH_MEAN_MAX = 0.47;

    /** No single sample may be further than this from the matched face. */
    public const MATCH_SAMPLE_MAX = 0.52;

    /** Best match must beat the second-best employee by at least this much. */
    public const MATCH_MIN_MARGIN = 0.06;

    /** A new registration closer than this to another employee is refused. */
    public const DUPLICATE_MAX = 0.50;

    /** Registration samples must all be within this of their average. */
    public const REGISTRATION_SPREAD_MAX = 0.40;


    /*
    | Learning: after a very sure recognition the kiosk keeps that view of the
    | face (e.g. evening light, new glasses), so the person is recognised more
    | easily next time. The registered face stays the anchor: a learned view
    | must be close to it, so the stored face can never drift towards someone
    | else. Only the limits for a match are used to decide who someone is;
    | learning never loosens them.
    */

    /** Only learn from a recognition at least this sure (average distance). */
    public const LEARN_MEAN_MAX = 0.40;

    /** ...and at least this much better than the next employee. */
    public const LEARN_MIN_MARGIN = 0.10;

    /** A learned view must be this close to the registered face. */
    public const LEARN_ANCHOR_MAX = 0.42;

    /** Not worth keeping when already this close to a stored view. */
    public const LEARN_NOVELTY_MIN = 0.12;

    /** Learned views kept per employee (oldest dropped first). */
    public const LEARN_MAX = 6;


    /**
     * Read an employee's stored descriptor. Handles both storage styles
     * used in this app (array, or a JSON string inside the array cast).
     */
    public function descriptorOf(Employee $employee): ?array
    {
        $value = $employee->face_descriptor;

        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (! is_array($value) || count($value) !== 128) {
            return null;
        }

        return array_map('floatval', array_values($value));
    }


    /**
     * Views of an employee's face learned by the kiosk (see LEARN_*).
     *
     * @return array<int, array<int, float>>
     */
    public function learnedOf(Employee $employee): array
    {
        $value = $employee->face_samples;

        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (! is_array($value)) {
            return [];
        }

        $learned = [];

        foreach ($value as $sample) {
            if (is_array($sample) && count($sample) === 128) {
                $learned[] = array_map('floatval', array_values($sample));
            }
        }

        return $learned;
    }


    public function distance(array $a, array $b): float
    {
        $sum = 0.0;

        for ($i = 0; $i < 128; $i++) {
            $diff = $a[$i] - $b[$i];
            $sum += $diff * $diff;
        }

        return sqrt($sum);
    }


    /**
     * Active employees with a usable registered face.
     *
     * descriptor  the registered face
     * views       the registered face first, then any learned views
     *
     * @return Collection<int, array{employee: Employee, descriptor: array, views: array}>
     */
    public function knownFaces(?int $exceptEmployeeId = null): Collection
    {
        $columns = ['id', 'employee_code', 'name', 'site_id', 'face_descriptor'];

        if (self::canLearn()) {
            $columns[] = 'face_samples';
        }

        return Employee::query()
            ->whereNotNull('face_descriptor')
            ->whereRaw('LOWER(status) = ?', ['active'])
            ->when($exceptEmployeeId, fn ($q) => $q->where('id', '!=', $exceptEmployeeId))
            ->get($columns)
            ->map(fn (Employee $e) => self::known($e, $this->descriptorOf($e), $this->learnedOf($e)))
            ->filter(fn ($known) => $known['descriptor'] !== null)
            ->values();
    }

    private static ?bool $canLearn = null;

    /**
     * The employees.face_samples column exists. Until its migration has run
     * (e.g. code deployed first), recognition still works, just without
     * learned views, instead of failing with a database error.
     */
    public static function canLearn(): bool
    {
        return self::$canLearn ??= Schema::hasColumn('employees', 'face_samples');
    }

    /** One entry of knownFaces(). */
    public static function known(Employee $employee, ?array $descriptor, array $learned = []): array
    {
        return [
            'employee' => $employee,
            'descriptor' => $descriptor,
            'views' => $descriptor === null ? [] : array_merge([$descriptor], $learned),
        ];
    }

    /** Distance from a camera sample to the closest stored view of one employee. */
    private function distanceToKnown(array $sample, array $face): float
    {
        $closest = INF;

        foreach ($face['views'] ?? [$face['descriptor']] as $view) {
            $closest = min($closest, $this->distance($sample, $view));
        }

        return $closest;
    }


    /**
     * Identify one person from several camera samples of the same face.
     *
     * Returns ['employee' => Employee, 'distance' => float, 'margin' => float]
     * (margin: how much further the next employee is), or null when the
     * result is not certain enough.
     */
    public function identify(array $samples, Collection $known): ?array
    {
        if ($known->isEmpty() || $samples === []) {
            return null;
        }

        // distances[employeeIndex][sampleIndex], to that employee's closest stored view
        $distances = [];

        foreach ($known as $k => $face) {
            foreach ($samples as $s => $sample) {
                $distances[$k][$s] = $this->distanceToKnown($sample, $face);
            }
        }

        $means = array_map(fn ($d) => array_sum($d) / count($d), $distances);
        asort($means);
        $ranked = array_keys($means);

        $best = $ranked[0];
        $second = $ranked[1] ?? null;

        // 1. Close enough on average, and on every single sample.
        if ($means[$best] > self::MATCH_MEAN_MAX) {
            return null;
        }

        if (max($distances[$best]) > self::MATCH_SAMPLE_MAX) {
            return null;
        }

        // 2. Clearly better than the next most similar employee.
        if ($second !== null && ($means[$second] - $means[$best]) < self::MATCH_MIN_MARGIN) {
            return null;
        }

        // 3. Every sample on its own points to the same employee.
        foreach (array_keys($samples) as $s) {
            $column = array_column($distances, $s);
            if (array_keys($column, min($column))[0] !== $best) {
                return null;
            }
        }

        return [
            'employee' => $known[$best]['employee'],
            'distance' => $means[$best],
            'margin' => $second !== null ? $means[$second] - $means[$best] : INF,
        ];
    }


    /**
     * For the log when a face is not recognised: who was closest and by how
     * much, so a wrong limit or a poor registration can be spotted.
     */
    public function closest(array $samples, Collection $known): ?array
    {
        if ($known->isEmpty() || $samples === []) {
            return null;
        }

        $ranked = $known
            ->map(function ($face) use ($samples) {
                $distances = array_map(fn ($sample) => $this->distanceToKnown($sample, $face), $samples);

                return [
                    'employee_id' => $face['employee']->id,
                    'mean' => array_sum($distances) / count($distances),
                    'worst' => max($distances),
                ];
            })
            ->sortBy('mean')
            ->values();

        return [
            'employee_id' => $ranked[0]['employee_id'],
            'mean' => round($ranked[0]['mean'], 3),
            'worst' => round($ranked[0]['worst'], 3),
            'margin' => isset($ranked[1]) ? round($ranked[1]['mean'] - $ranked[0]['mean'], 3) : null,
        ];
    }


    /**
     * After a recognition: the learned views to store for the matched
     * employee, or null when there is nothing worth learning (not sure
     * enough, too far from the registered face, nothing new, or it looks
     * too much like someone else).
     *
     * @param  array  $match  result of identify()
     * @return array<int, array<int, float>>|null
     */
    public function learnedViewsAfter(array $samples, array $match, Collection $known): ?array
    {
        if ($match['distance'] > self::LEARN_MEAN_MAX || $match['margin'] < self::LEARN_MIN_MARGIN) {
            return null;
        }

        $view = $this->averageSamples($samples);

        if ($view === null) {
            return null;
        }

        $employeeId = (int) $match['employee']->id;
        $face = $known->first(fn ($k) => (int) $k['employee']->id === $employeeId);

        if (! $face || $this->distance($view, $face['descriptor']) > self::LEARN_ANCHOR_MAX) {
            return null;
        }

        if ($this->distanceToKnown($view, $face) < self::LEARN_NOVELTY_MIN) {
            return null;
        }

        foreach ($known as $other) {
            if ((int) $other['employee']->id !== $employeeId
                && $this->distanceToKnown($view, $other) <= self::DUPLICATE_MAX) {
                return null;
            }
        }

        $learned = array_slice($face['views'], 1);
        $learned[] = array_map(fn ($v) => round($v, 6), $view);

        return array_slice($learned, -self::LEARN_MAX);
    }


    /**
     * Learn from a recognition (see learnedViewsAfter). Never stops the
     * sign-in: a failure here only means nothing was learned this time.
     */
    public function learn(array $samples, array $match, Collection $known): bool
    {
        try {
            if (! self::canLearn()) {
                return false;
            }

            $learned = $this->learnedViewsAfter($samples, $match, $known);

            if ($learned === null) {
                return false;
            }

            Employee::whereKey($match['employee']->id)
                ->update(['face_samples' => json_encode($learned)]);

            return true;

        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }


    /**
     * Average several registration samples into one descriptor.
     * Returns null if the samples disagree (person moved / changed).
     */
    public function averageSamples(array $samples): ?array
    {
        $count = count($samples);

        if ($count === 0) {
            return null;
        }

        $average = array_fill(0, 128, 0.0);

        foreach ($samples as $sample) {
            for ($i = 0; $i < 128; $i++) {
                $average[$i] += $sample[$i] / $count;
            }
        }

        foreach ($samples as $sample) {
            if ($this->distance($sample, $average) > self::REGISTRATION_SPREAD_MAX) {
                return null;
            }
        }

        return $average;
    }


    /**
     * Another active employee whose registered face looks like this one.
     */
    public function findDuplicate(array $descriptor, ?int $exceptEmployeeId = null): ?Employee
    {
        $closest = null;
        $closestDistance = INF;

        foreach ($this->knownFaces($exceptEmployeeId) as $face) {
            $d = $this->distanceToKnown($descriptor, $face);

            if ($d < $closestDistance) {
                $closestDistance = $d;
                $closest = $face['employee'];
            }
        }

        return $closestDistance <= self::DUPLICATE_MAX ? $closest : null;
    }


    /**
     * Normalise request input: accepts either face_descriptors (list of
     * samples) or the older single face_descriptor.
     *
     * @return array<int, array<int, float>>
     */
    public static function samplesFromRequest(array $validated): array
    {
        $samples = $validated['face_descriptors'] ?? [$validated['face_descriptor']];

        return array_map(
            fn ($sample) => array_map('floatval', array_values($sample)),
            array_values($samples)
        );
    }


    /**
     * Validation rules for the two input shapes above.
     */
    public static function rules(int $maxSamples = 5): array
    {
        return [
            'face_descriptors' => ['required_without:face_descriptor', 'array', 'min:1', 'max:' . $maxSamples],
            'face_descriptors.*' => ['array', 'size:128'],
            'face_descriptors.*.*' => ['numeric'],
            'face_descriptor' => ['required_without:face_descriptors', 'array', 'size:128'],
            'face_descriptor.*' => ['numeric'],
        ];
    }
}
