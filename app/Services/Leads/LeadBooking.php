<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LeadBooking
{
    public function book(User $user, Lead $lead, string $bookedAt): Lead
    {
        return DB::transaction(function () use ($user, $lead, $bookedAt) {
            $locked = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($user)->authorize('book', $locked);

            if ($locked->booked_at) {
                throw ValidationException::withMessages([
                    'booked_at' => 'This lead is already marked as booked.',
                ]);
            }

            $locked->update(['booked_at' => $bookedAt, 'booked_by' => $user->id]);
            LeadActions::audit($user, 'lead_booked', $locked, ['booked_at' => $bookedAt]);

            return $locked;
        }, 3);
    }
}
