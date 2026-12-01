@extends('layouts.app')
@section('title', 'My bookings')
@section('heading', 'My bookings')
@section('breadcrumb', 'Bookings')
@section('content')
<section class="overflow-hidden rounded-2xl border border-white/70 bg-white/70 shadow-xl shadow-slate-900/10 backdrop-blur-md">
    <div class="border-b border-slate-200 px-5 py-4">
        <h2 class="font-bold text-navy-950">Bookings for {{ $monthLabel }}</h2>
        <p class="mt-1 text-sm text-slate-500">Only bookings assigned to your employee account this month are shown.</p>
    </div>
    <div class="overflow-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-emerald-950/90 text-xs uppercase tracking-wide text-emerald-50">
                <tr>
                    @foreach(['Lead', 'Phone', 'Project category', 'Location', 'Booking date'] as $label)
                        <th class="whitespace-nowrap px-4 py-3">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($bookings as $lead)
                    <tr>
                        <td class="px-4 py-4"><a class="font-semibold text-navy-950 underline" href="{{ route('leads.show', $lead) }}">{{ $lead->lead_name ?: 'Name not provided' }}</a></td>
                        <td class="whitespace-nowrap px-4 py-4">{{ $lead->displayMobile(auth()->user()) }}</td>
                        <td class="px-4 py-4">{{ $lead->project_category }}</td>
                        <td class="px-4 py-4">{{ $lead->location }}</td>
                        <td class="whitespace-nowrap px-4 py-4">{{ $lead->booked_at->format('d M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-12 text-center text-slate-600">No bookings for you this month.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-200 p-5">{{ $bookings->links() }}</div>
</section>
@endsection
