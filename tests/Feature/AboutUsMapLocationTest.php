<?php

namespace Tests\Feature;

use App\Models\AboutUsPageSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AboutUsMapLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_and_save_about_us_when_its_settings_row_is_missing(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        AboutUsPageSetting::query()->whereKey(1)->delete();
        AboutUsPageSetting::create(['label' => 'Another settings row']);

        $this->get(route('admin.about-us.edit'))
            ->assertOk()
            ->assertSee('AGRICULTURE MARKET')
            ->assertSee('9.9229602,78.1490976');
        $this->assertDatabaseHas('about_us_page_settings', ['id' => 1, 'label' => 'About Us']);

        AboutUsPageSetting::query()->whereKey(1)->delete();
        $this->put(route('admin.about-us.update'), [
            'label' => 'About Our Team',
            'heading' => 'ABJ Builders',
            'description' => 'Building for the future.',
            'map_location' => '9.9229602,78.1490976',
        ])->assertRedirect(route('admin.about-us.edit'));
        $this->assertDatabaseHas('about_us_page_settings', ['id' => 1, 'label' => 'About Our Team']);
        $this->assertDatabaseHas('about_us_page_settings', ['label' => 'Another settings row']);
    }

    public function test_admin_can_change_the_map_location_shown_on_the_homepage(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $mapUrl = 'https://www.google.com/maps/search/ABJ+Builders/@9.8123,78.4567,16.73z?entry=ttu';

        $this->actingAs($admin)
            ->get(route('admin.about-us.edit'))
            ->assertOk()
            ->assertSee('name="map_location"', false);

        $this->put(route('admin.about-us.update'), [
            'label' => 'About Us',
            'heading' => 'ABJ Builders',
            'description' => 'Building for the future.',
            'map_location' => $mapUrl,
        ])->assertRedirect(route('admin.about-us.edit'));

        $this->assertDatabaseHas('about_us_page_settings', [
            'id' => 1,
            'map_location' => $mapUrl,
        ]);
        $this->assertSame(
            'https://www.google.com/maps?q=9.8123%2C78.4567&z=17&output=embed',
            AboutUsPageSetting::query()->findOrFail(1)->map_embed_url,
        );

        Auth::logout();
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Founder')
            ->assertSee('Managing Director')
            ->assertDontSee('templates/agropro/images/test.png')
            ->assertSee('https://www.google.com/maps?q=9.8123%2C78.4567&amp;z=17&amp;output=embed', false);
    }
}
