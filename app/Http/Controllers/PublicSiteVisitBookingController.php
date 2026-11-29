<?php

namespace App\Http\Controllers;

use App\Mail\SiteVisitBookingMail;
use App\Models\Service;
use App\Models\SiteVisitBooking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class PublicSiteVisitBookingController extends Controller
{
    public function store(Request $request, Service $service): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:254'],
            'visit_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'visit_time' => ['required', 'date_format:H:i'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $booking = SiteVisitBooking::create([
            'service_id' => $service->id,
            'service_title' => $service->title,
            ...$validated,
        ]);

        Mail::to(config('requests.md_email'))->send(new SiteVisitBookingMail($booking));

        return redirect()->route('services.show', $service)
            ->with('status', 'Your site visit request has been sent. The Managing Director will contact you to confirm the slot.')
            ->withFragment('site-visit-form');
    }
}
