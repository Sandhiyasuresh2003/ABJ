<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Services\Leads\LeadBooking;
use App\Services\Leads\LeadData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewBookings', Lead::class);

        return view('bookings.index', [
            'bookings' => Lead::query()
                ->whereNotNull('booked_at')
                ->with(['employee', 'bookedBy'])
                ->latest('booked_at')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function lookup(Request $request)
    {
        Gate::authorize('viewBookings', Lead::class);
        $phone = $this->validatedPhone($request);
        $lead = Lead::query()->where('normalized_mobile', $phone)->with('employee')->first();

        if (! $lead) {
            return response()->json(['message' => 'No lead was found for this phone number.'], 404);
        }

        return response()->json([
            'lead_name' => $lead->lead_name,
            'employee_name' => $lead->employee?->name ?? 'Unassigned',
            'lead_created_at' => $lead->created_at->toDateString(),
            'booked_at' => $lead->booked_at?->toDateString(),
            'already_booked' => (bool) $lead->booked_at,
        ]);
    }

    public function store(Request $request, LeadBooking $booking)
    {
        Gate::authorize('viewBookings', Lead::class);
        $phone = $this->validatedPhone($request);
        $lead = Lead::query()->where('normalized_mobile', $phone)->first();

        if (! $lead) {
            throw ValidationException::withMessages([
                'phone' => 'No lead was found for this phone number.',
            ]);
        }

        $data = $request->validate([
            'booked_at' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:'.today()->toDateString(),
                'after_or_equal:'.$lead->created_at->toDateString(),
            ],
        ]);

        $booking->book($request->user(), $lead, $data['booked_at']);

        return redirect()->route('bookings.index')->with('success', 'Booking saved.');
    }

    private function validatedPhone(Request $request): string
    {
        $value = $request->input('phone');
        if (is_string($value)) {
            $request->merge(['phone' => LeadData::normalizePhone($value)]);
        }

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:25'],
        ]);

        return LeadData::normalizePhone($data['phone']);
    }
}
