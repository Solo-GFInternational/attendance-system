<?php

namespace App\Http\Controllers;

use App\Exceptions\AttendanceActionException;
use App\Models\Employee;
use App\Models\KioskOfflineEntry;
use App\Models\Site;
use App\Services\AttendanceActions;
use App\Services\FaceMatcher;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * Offline kiosk mode.
 *
 * A tablet that an admin has approved keeps a copy of its own site's
 * registered faces, so it can still recognise people when the Wi-Fi is
 * down. What they do is saved on the tablet and sent here when it is back
 * online. Each face is checked again here with the normal strict matching
 * before anything is recorded, so a tampered tablet cannot sign anyone in.
 */
class KioskOfflineController extends Controller
{
    /** Encrypted cookie on an approved tablet; holds its site id. */
    public const COOKIE = 'kiosk_offline';

    /** Offline entries older than this are not recorded automatically. */
    public const MAX_AGE_DAYS = 7;

    /** Allowance for a tablet clock that runs a little fast. */
    public const CLOCK_SKEW_SECONDS = 300;


    /*
    |--------------------------------------------------------------------------
    | TABLET: FACES FOR OFFLINE USE
    |--------------------------------------------------------------------------
    */

    public function faces(Request $request, FaceMatcher $matcher): JsonResponse
    {
        if (! $this->approved($request)) {
            return response()->json(['approved' => false], 403);
        }

        $siteId = (int) $request->session()->get('attendance_site_id');

        $employees = $matcher->knownFaces()
            ->filter(fn ($known) => (int) $known['employee']->site_id === $siteId)
            ->map(fn ($known) => [
                'id' => $known['employee']->id,
                'name' => $known['employee']->name,
                'employee_code' => $known['employee']->employee_code,
                'descriptor' => $known['descriptor'],
            ])
            ->values();

        return response()
            ->json([
                'approved' => true,
                'site_id' => $siteId,
                'generated_at' => now()->toIso8601String(),
                'employees' => $employees,
            ])
            ->header('Cache-Control', 'no-store');
    }


    /*
    |--------------------------------------------------------------------------
    | TABLET: FRESH SECURITY TOKEN
    |--------------------------------------------------------------------------
    | A page shown from the offline copy has an old token, so the tablet
    | asks for a new one before sending its saved entries.
    */

    public function token(Request $request): JsonResponse
    {
        return response()
            ->json(['token' => csrf_token()])
            ->header('Cache-Control', 'no-store');
    }


    /*
    |--------------------------------------------------------------------------
    | TABLET: SEND SAVED ENTRIES
    |--------------------------------------------------------------------------
    */

    public function sync(Request $request, FaceMatcher $matcher, AttendanceActions $actions): JsonResponse
    {
        if (! $this->approved($request)) {
            return response()->json(['approved' => false], 403);
        }

        $validated = $request->validate([
            'entries' => ['required', 'array', 'max:200'],
            'entries.*.uuid' => ['required', 'string', 'max:64'],
            'entries.*.employee_id' => ['required', 'integer'],
            'entries.*.action' => ['required', 'in:' . implode(',', KioskOfflineEntry::ACTIONS)],
            'entries.*.occurred_at' => ['required', 'integer', 'min:0'],
            'entries.*.reason' => ['nullable', 'string', 'max:255', 'required_if:entries.*.action,going_out'],
            'entries.*.face_descriptors' => ['required', 'array', 'min:1', 'max:5'],
            'entries.*.face_descriptors.*' => ['array', 'size:128'],
            'entries.*.face_descriptors.*.*' => ['numeric'],
        ]);

        $siteId = (int) $request->session()->get('attendance_site_id');
        $known = $matcher->knownFaces();

        // Oldest first, so e.g. a sign-in is recorded before its sign-out.
        $entries = collect($validated['entries'])->sortBy('occurred_at')->values();

        $results = $entries->map(
            fn (array $entry) => $this->record($entry, $siteId, $matcher, $known, $actions)
        );

        return response()->json(['results' => $results->values()]);
    }

    private function record(array $entry, int $siteId, FaceMatcher $matcher, $known, AttendanceActions $actions): array
    {
        $done = KioskOfflineEntry::where('uuid', $entry['uuid'])->first();

        if ($done) {
            return $this->result($done);
        }

        $at = Carbon::createFromTimestampMs((int) $entry['occurred_at'])
            ->setTimezone(config('app.timezone'));

        $log = [
            'uuid' => $entry['uuid'],
            'site_id' => $siteId,
            'claimed_employee_id' => (int) $entry['employee_id'],
            'employee_id' => null,
            'action' => $entry['action'],
            'reason' => $entry['reason'] ?? null,
            'occurred_at' => $at,
            'received_at' => now(),
        ];

        try {
            $employee = $this->confirmFace($entry, $siteId, $at, $matcher, $known);
            $log['employee_id'] = $employee->id;

            DB::transaction(function () use ($entry, $employee, $at, $actions, &$log) {
                $this->apply($actions, $entry, $employee, $at);

                $log['result'] = 'recorded';
                $log['message'] = 'Recorded from offline tablet.';

                KioskOfflineEntry::create($log);
            });
        } catch (AttendanceActionException $e) {
            $log['result'] = 'rejected';
            $log['message'] = $e->getMessage();

            try {
                KioskOfflineEntry::create($log);
            } catch (QueryException) {
                // Sent twice at the same moment: the other copy was saved.
            }
        } catch (QueryException) {
            // The same entry was recorded by a request running at the same time.
        }

        $saved = KioskOfflineEntry::where('uuid', $entry['uuid'])->first();

        return $saved
            ? $this->result($saved)
            : ['uuid' => $entry['uuid'], 'result' => 'error', 'message' => 'Could not save. Will try again.'];
    }

    /**
     * The tablet's match is only a suggestion: check the face again against
     * every registered face, exactly like an online scan.
     */
    private function confirmFace(array $entry, int $siteId, Carbon $at, FaceMatcher $matcher, $known): Employee
    {
        if ($at->gt(now()->addSeconds(self::CLOCK_SKEW_SECONDS))
            || $at->lt(now()->subDays(self::MAX_AGE_DAYS))) {
            throw new AttendanceActionException(
                'The time saved on the tablet (' . $at->format('d M Y h:i A') . ') looks wrong. Please check and enter it by hand.'
            );
        }

        $samples = FaceMatcher::samplesFromRequest(['face_descriptors' => $entry['face_descriptors']]);
        $match = $matcher->identify($samples, $known);

        if (! $match) {
            throw new AttendanceActionException('The face could not be confirmed.');
        }

        $employee = $match['employee'];

        if ((int) $employee->id !== (int) $entry['employee_id']) {
            throw new AttendanceActionException(
                'The tablet recognised a different person (' . $employee->name . '). Please check.'
            );
        }

        if ((int) $employee->site_id !== $siteId) {
            throw new AttendanceActionException($employee->name . ' is not registered at this site.');
        }

        return Employee::where('id', $employee->id)->where('status', 'Active')->first()
            ?? throw new AttendanceActionException($employee->name . ' is no longer active.');
    }

    private function apply(AttendanceActions $actions, array $entry, Employee $employee, Carbon $at): void
    {
        match ($entry['action']) {
            'sign_in' => $actions->signIn($employee, $at, 'Recorded offline on the kiosk tablet.'),
            'going_out' => $actions->goingOut($employee, $at, (string) $entry['reason']),
            'returning' => $actions->returning($employee, $at),
            'sign_out' => $actions->signOut($employee, $at),
        };
    }

    private function result(KioskOfflineEntry $entry): array
    {
        return [
            'uuid' => $entry->uuid,
            'result' => $entry->result,
            'message' => $entry->message,
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | ADMIN: APPROVE THIS TABLET, REVIEW OFFLINE ENTRIES
    |--------------------------------------------------------------------------
    */

    public function admin(Request $request)
    {
        $siteId = $request->session()->get('attendance_site_id');

        $entries = KioskOfflineEntry::query()
            ->with(['employee', 'site'])
            ->when($request->input('show') === 'rejected', fn ($q) => $q->where('result', 'rejected'))
            ->orderByDesc('occurred_at')
            ->limit(200)
            ->get();

        return view('admin.offline-kiosk', [
            'deviceSite' => $siteId ? Site::find($siteId) : null,
            'approved' => $this->approved($request),
            'entries' => $entries,
            'rejectedCount' => KioskOfflineEntry::where('result', 'rejected')->count(),
            'show' => $request->input('show') === 'rejected' ? 'rejected' : 'all',
        ]);
    }

    public function enable(Request $request)
    {
        $siteId = $request->session()->get('attendance_site_id');

        if (! $siteId) {
            return back()->with('error', 'This device is not set to a site. Open the site link on the tablet first.');
        }

        Cookie::queue(self::COOKIE, (string) $siteId, 400 * 24 * 60);

        return back()->with('success', 'Offline mode is on for this tablet. Open the kiosk once while online so it can save what it needs.');
    }

    public function disable(Request $request)
    {
        Cookie::queue(Cookie::forget(self::COOKIE));

        return back()->with('success', 'Offline mode is off for this device. Its saved face data is removed the next time the kiosk opens.');
    }

    private function approved(Request $request): bool
    {
        return self::isApprovedDevice($request);
    }

    /**
     * An admin approved this device for the site it is set to now.
     */
    public static function isApprovedDevice(Request $request): bool
    {
        $siteId = $request->session()->get('attendance_site_id');
        $cookie = $request->cookie(self::COOKIE);

        return $siteId && $cookie !== null && (int) $cookie === (int) $siteId;
    }

    /**
     * Mark a kiosk page as safe for an approved tablet to keep for offline
     * use: only when it shows no one-off message (e.g. "signed in at 8:02"),
     * which must not be shown again from the offline copy.
     */
    public static function markCacheable(Request $request, $response)
    {
        $session = $request->session();

        if (self::isApprovedDevice($request) && ! $session->has('success') && ! $session->has('error')) {
            $response->headers->set('X-Kiosk-Offline-Cacheable', '1');
        }

        return $response;
    }
}
