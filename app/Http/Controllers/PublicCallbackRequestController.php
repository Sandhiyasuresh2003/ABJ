<?php

namespace App\Http\Controllers;

use App\Mail\CallbackRequestMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class PublicCallbackRequestController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:254'],
            'message' => ['required', 'string', 'max:3000'],
        ]);

        Mail::to(config('requests.md_email'))->send(new CallbackRequestMail(
            customerName: $validated['name'],
            phoneNumber: $validated['phone'],
            customerEmail: $validated['email'] ?? null,
            requestMessage: $validated['message'],
        ));

        return back()->with('status', 'Your request has been sent. We will contact you soon.');
    }
}
