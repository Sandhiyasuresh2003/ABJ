<?php

namespace Tests\Feature;

use App\Mail\SiteVisitBookingMail;
use App\Models\Service;
use App\Models\SiteVisitBooking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_add_and_update_services_shown_on_the_homepage(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.services.store'), [
            'title' => 'Garden Planning',
            'description' => 'Planning and support for home gardens.',
            'image' => UploadedFile::fake()->image('garden.jpg'),
            'brochure' => UploadedFile::fake()->image('garden.jpg'),
            'land_layout' => UploadedFile::fake()->create('garden-layout.pdf', 200, 'application/pdf'),
            'land_details' => '20 cents with farmhouse access.',
            'location' => 'Kariapatti, Tamil Nadu',
            'price_details' => 'Starting from INR 6.25 lakhs.',
        ])->assertRedirect(route('admin.services.index'));

        $service = Service::query()->where('title', 'Garden Planning')->firstOrFail();
        Storage::disk('public')->assertExists($service->image_path);
        Storage::disk('public')->assertExists($service->brochure_path);
        Storage::disk('public')->assertExists($service->land_layout_path);
        $storedBrochurePath = $service->brochure_path;
        $storedLayoutPath = $service->land_layout_path;

        $this->put(route('admin.services.update', $service), [
            'title' => 'Garden Design',
            'description' => 'Custom garden design and support.',
            'land_details' => '25 cents with farmhouse access.',
            'location' => 'Virudhunagar, Tamil Nadu',
            'price_details' => 'Starting from INR 7 lakhs.',
        ])->assertRedirect(route('admin.services.index'));

        $service->refresh();
        $this->assertSame('Garden Design', $service->title);
        $this->assertSame('Custom garden design and support.', $service->description);
        $this->assertSame('25 cents with farmhouse access.', $service->land_details);
        $this->assertSame('Virudhunagar, Tamil Nadu', $service->location);
        $this->assertSame('Starting from INR 7 lakhs.', $service->price_details);
        $this->assertSame($storedBrochurePath, $service->brochure_path);
        $this->assertSame($storedLayoutPath, $service->land_layout_path);

        Auth::logout();
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Garden Design')
            ->assertSee('Custom garden design and support')
            ->assertSee(route('services.show', $service), false);
    }

    public function test_public_service_page_shows_its_own_details_and_emails_site_visit_requests_to_md(): void
    {
        Storage::fake('public');
        Mail::fake();
        config(['requests.md_email' => 'managing.director@example.test']);
        $brochurePath = 'service-brochures/garden.pdf';
        $landLayoutPath = 'service-layouts/garden-layout.pdf';
        Storage::disk('public')->put($brochurePath, 'brochure');
        Storage::disk('public')->put($landLayoutPath, 'land layout');
        $service = Service::query()->create([
            'title' => 'Garden Planning',
            'description' => 'Planning for home gardens.',
            'image_path' => 'templates/agropro/images/service1.jpg',
            'brochure_path' => $brochurePath,
            'land_layout_path' => $landLayoutPath,
            'land_details' => '20 cents with farmhouse access.',
            'location' => 'Kariapatti, Tamil Nadu',
            'price_details' => 'Starting from INR 6.25 lakhs.',
            'position' => 1,
        ]);

        $this->get(route('services.show', $service))
            ->assertOk()
            ->assertSee($service->title)
            ->assertSee('20 cents with farmhouse access.')
            ->assertSee('Kariapatti, Tamil Nadu')
            ->assertSee('Starting from INR 6.25 lakhs.')
            ->assertSee('Download brochure')
            ->assertSee('alt="Garden Planning brochure preview"', false)
            ->assertSee('aria-label="Download Garden Planning brochure"', false)
            ->assertSee('Download land layout')
            ->assertSee('aria-label="Download land layout for Garden Planning"', false)
            ->assertSee(asset('storage/'.$landLayoutPath), false);

        $this->from(route('services.show', $service))->post(route('services.site-visit.store', $service), [
            'name' => 'Alex Customer',
            'phone' => '+91 9876543210',
            'email' => 'alex@example.test',
            'visit_date' => now('Asia/Kolkata')->subDay()->toDateString(),
            'visit_time' => '10:30',
        ])->assertSessionHasErrors('visit_date');
        Mail::assertNothingSent();
        $this->assertDatabaseCount('site_visit_bookings', 0);

        $visitDate = now('Asia/Kolkata')->addDays(2)->toDateString();
        $this->post(route('services.site-visit.store', $service), [
            'name' => 'Alex Customer',
            'phone' => '+91 9876543210',
            'email' => 'alex@example.test',
            'visit_date' => $visitDate,
            'visit_time' => '10:30',
            'message' => 'Please call before visiting.',
        ])->assertRedirect(route('services.show', $service).'#site-visit-form')
            ->assertSessionHas('status');

        $booking = SiteVisitBooking::query()->firstOrFail();
        $this->assertSame($service->id, $booking->service_id);
        $this->assertSame($service->title, $booking->service_title);
        $this->assertSame($visitDate, $booking->visit_date->toDateString());
        Mail::assertSent(SiteVisitBookingMail::class, function (SiteVisitBookingMail $mail) use ($booking): bool {
            return $mail->hasTo('managing.director@example.test')
                && $mail->booking->is($booking);
        });
    }

    public function test_admin_accepts_jpg_and_png_brochures_and_rejects_pdf(): void
    {
        Storage::fake('public');
        $initialServiceCount = Service::query()->count();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.services.store'), [
            'title' => 'JPG Brochure',
            'description' => 'Planning and support for home gardens.',
            'image' => UploadedFile::fake()->image('service.jpg'),
            'brochure' => UploadedFile::fake()->image('garden.jpg'),
        ])->assertRedirect(route('admin.services.index'));

        $jpgService = Service::query()->where('title', 'JPG Brochure')->firstOrFail();
        $originalBrochurePath = $jpgService->brochure_path;
        $this->put(route('admin.services.update', $jpgService), [
            'title' => 'JPG Brochure',
            'description' => 'Planning and support for home gardens.',
            'brochure' => UploadedFile::fake()->image('replacement.png'),
        ])->assertRedirect(route('admin.services.index'));

        $jpgService->refresh();
        $this->assertNotSame($originalBrochurePath, $jpgService->brochure_path);
        Storage::disk('public')->assertExists($jpgService->brochure_path);

        $this->post(route('admin.services.store'), [
            'title' => 'PNG Brochure',
            'description' => 'Planning and support for home gardens.',
            'image' => UploadedFile::fake()->image('service.png'),
            'brochure' => UploadedFile::fake()->image('garden.png'),
        ])->assertRedirect(route('admin.services.index'));

        $this->post(route('admin.services.store'), [
            'title' => 'PDF Brochure',
            'description' => 'Planning and support for home gardens.',
            'image' => UploadedFile::fake()->image('service.png'),
            'brochure' => UploadedFile::fake()->create('garden.pdf', 200, 'application/pdf'),
        ])->assertSessionHasErrors('brochure');

        $this->assertDatabaseCount('services', $initialServiceCount + 2);
    }
}
