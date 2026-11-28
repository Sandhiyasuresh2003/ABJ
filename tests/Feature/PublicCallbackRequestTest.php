<?php

namespace Tests\Feature;

use App\Mail\CallbackRequestMail;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicCallbackRequestTest extends TestCase
{
    public function test_callback_request_is_emailed_to_the_configured_md_address(): void
    {
        Mail::fake();
        config(['requests.md_email' => 'managing.director@example.test']);

        $this->from(route('home'))->post(route('callback-requests.store'), [
            'name' => 'Alex Customer',
            'phone' => '+1 555 0100',
            'email' => 'alex@example.test',
            'message' => 'Please call me about a project.',
        ])->assertRedirect(route('home'))
            ->assertSessionHas('status');

        Mail::assertSent(CallbackRequestMail::class, function (CallbackRequestMail $mail): bool {
            return $mail->hasTo('managing.director@example.test')
                && $mail->customerName === 'Alex Customer'
                && $mail->phoneNumber === '+1 555 0100'
                && $mail->customerEmail === 'alex@example.test'
                && $mail->requestMessage === 'Please call me about a project.';
        });
    }

    public function test_invalid_callback_requests_are_not_emailed(): void
    {
        Mail::fake();

        $this->from(route('home'))->post(route('callback-requests.store'), [
            'name' => '',
            'phone' => '',
            'email' => 'not-an-email',
            'message' => '',
        ])->assertRedirect(route('home'))
            ->assertSessionHasErrors(['name', 'phone', 'email', 'message']);

        Mail::assertNothingSent();
    }
}
