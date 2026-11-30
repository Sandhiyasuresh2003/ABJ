<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeHomeNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_open_the_public_homepage_from_the_workspace_logo(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);

        $this->actingAs($employee)
            ->get(route('employee.workspace'))
            ->assertOk()
            ->assertSee('href="'.route('home').'"', false);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<h1>ABJ Builders</h1>', false)
            ->assertDontSee('Employee workspace');
    }
}
