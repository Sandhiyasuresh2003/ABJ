@extends('layouts.app')
@section('title', 'Bookings')
@section('heading', 'Bookings')
@section('breadcrumb', 'Bookings')
@section('content')
<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-soft">
    <h2 class="text-lg font-bold text-navy-950">Create a booking</h2>
    <p class="mt-1 text-sm text-slate-500">Enter the lead’s phone number to find the lead and its assigned employee automatically.</p>
    <form method="POST" action="{{ route('bookings.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
        @csrf
        <div>
            <label for="booking-phone" class="mb-1 block text-sm font-semibold">Lead phone number *</label>
            <input id="booking-phone" class="field" type="tel" name="phone" maxlength="25" inputmode="tel" autocomplete="tel" value="{{ old('phone') }}" required>
        </div>
        <div>
            <label for="booking-date" class="mb-1 block text-sm font-semibold">Booking date *</label>
            <input id="booking-date" class="field" type="date" name="booked_at" max="{{ today()->toDateString() }}" value="{{ old('booked_at', today()->toDateString()) }}" required>
        </div>
        <div id="booking-lead-summary" class="hidden rounded-xl border border-emerald-200 bg-emerald-50 p-4 sm:col-span-2" aria-live="polite">
            <p class="font-semibold text-emerald-900">Lead: <span id="booking-lead-name"></span></p>
            <p class="mt-1 text-sm text-emerald-900">Assigned employee: <span id="booking-employee-name"></span></p>
        </div>
        <p id="booking-lookup-message" class="text-sm text-slate-500 sm:col-span-2" role="status" aria-live="polite"></p>
        <button id="booking-submit" class="btn btn-primary justify-self-start" disabled>Save booking</button>
    </form>
</section>

<section class="overflow-hidden rounded-2xl border border-white/70 bg-white/70 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <div class="border-b border-slate-200 px-5 py-4">
        <h2 class="font-bold text-navy-950">All bookings</h2>
        <p class="mt-1 text-sm text-slate-500">{{ $bookings->total() }} bookings recorded</p>
    </div>
    <div class="overflow-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-emerald-950/90 text-xs uppercase tracking-wide text-emerald-50">
                <tr>
                    @foreach(['Lead', 'Phone', 'Assigned employee', 'Booking date', 'Recorded by'] as $label)
                        <th class="whitespace-nowrap px-4 py-3">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($bookings as $lead)
                    <tr>
                        <td class="px-4 py-4"><a class="font-semibold text-navy-950 underline" href="{{ route('leads.show', $lead) }}">{{ $lead->lead_name ?: 'Name not provided' }}</a></td>
                        <td class="whitespace-nowrap px-4 py-4">{{ $lead->displayMobile(auth()->user()) }}</td>
                        <td class="px-4 py-4">{{ $lead->employee?->name ?? 'Unassigned' }}</td>
                        <td class="whitespace-nowrap px-4 py-4">{{ $lead->booked_at->format('d M Y') }}</td>
                        <td class="px-4 py-4">{{ $lead->bookedBy?->name ?? 'Unknown user' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-12 text-center text-slate-600">No bookings have been recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-200 p-5">{{ $bookings->links() }}</div>
</section>

<script>
const phoneInput = document.getElementById('booking-phone');
const bookingDate = document.getElementById('booking-date');
const submitButton = document.getElementById('booking-submit');
const lookupMessage = document.getElementById('booking-lookup-message');
const leadSummary = document.getElementById('booking-lead-summary');
const lookupUrl = @json(route('bookings.lookup'));
let lookupTimer;
let lookupSequence = 0;

const lookupLead = async () => {
    const sequence = ++lookupSequence;
    submitButton.disabled = true;
    leadSummary.classList.add('hidden');

    try {
        const response = await fetch(`${lookupUrl}?phone=${encodeURIComponent(phoneInput.value)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin'
        });
        const result = await response.json();
        if (sequence !== lookupSequence) return;
        if (!response.ok) throw new Error(result.message || result.errors?.phone?.[0] || 'Unable to find the lead.');

        document.getElementById('booking-lead-name').textContent = result.lead_name || 'Name not provided';
        document.getElementById('booking-employee-name').textContent = result.employee_name;
        leadSummary.classList.remove('hidden');
        bookingDate.min = result.lead_created_at;
        if (result.already_booked) {
            lookupMessage.textContent = `This lead was already booked on ${result.booked_at}.`;
            lookupMessage.className = 'text-sm text-amber-700 sm:col-span-2';
            return;
        }

        lookupMessage.textContent = 'Lead found. Assigned employee is filled from the lead record.';
        lookupMessage.className = 'text-sm text-emerald-700 sm:col-span-2';
        submitButton.disabled = false;
    } catch (error) {
        if (sequence !== lookupSequence) return;
        lookupMessage.textContent = error.message;
        lookupMessage.className = 'text-sm text-rose-700 sm:col-span-2';
    }
};

phoneInput.addEventListener('input', () => {
    window.clearTimeout(lookupTimer);
    lookupSequence++;
    submitButton.disabled = true;
    leadSummary.classList.add('hidden');
    lookupMessage.textContent = '';
    if (!phoneInput.value.trim()) return;
    lookupTimer = window.setTimeout(lookupLead, 350);
});
phoneInput.addEventListener('change', lookupLead);
if (phoneInput.value.trim()) lookupLead();
</script>
@endsection
