<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemLogsTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = 'laravel-9999-12-31.log';

    private ?string $fixturePath = null;

    protected function tearDown(): void
    {
        if ($this->fixturePath && is_file($this->fixturePath)) {
            unlink($this->fixturePath);
        }

        parent::tearDown();
    }

    public function test_admin_can_filter_logs_and_view_redacted_error_details(): void
    {
        $this->writeFixture(implode(PHP_EOL, [
            '[2026-12-02 10:00:00] production.ERROR: App\\Exceptions\\DemoException: Failed at https://example.test/?token=link-secret',
            '#0 E:\\app\\app\\Http\\Controllers\\DemoController.php(42): run()',
            '{"password":"password-secret","api_key":"api-secret","request_url":"https://example.test/?token=url-secret","method":"POST","user_id":7}',
            '[2026-12-02 10:01:00] production.CRITICAL: Critical failure',
            '[2026-12-02 10:02:00] production.WARNING: Slow response',
            '[2026-12-02 10:03:00] production.INFO: Background task finished',
            '[2026-12-02 10:04:00] production.DEBUG: Debug details',
            '',
        ]));
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.system-logs.index', ['file' => self::FIXTURE]))
            ->assertOk()
            ->assertSee('System Monitoring')
            ->assertSee('Application Logs')
            ->assertSee('Line Number')
            ->assertSee('Slow response')
            ->assertDontSee('password-secret')
            ->assertDontSee('api-secret')
            ->assertDontSee('link-secret');

        $this->actingAs($admin)
            ->getJson(route('admin.system-logs.entries', [
                'file' => self::FIXTURE,
                'from' => '2026-12-02',
                'to' => '2026-12-02',
                'level' => 'error',
                'message' => 'Failed',
                'source_file' => 'DemoController.php',
            ]))
            ->assertOk()
            ->assertJsonPath('summary.total', 5)
            ->assertJsonPath('summary.errors', 1)
            ->assertJsonPath('summary.critical', 1)
            ->assertJsonPath('summary.warnings', 1)
            ->assertJsonPath('summary.latest_error', '2026-12-02 10:01:00')
            ->assertJsonPath('total', 1);

        $this->actingAs($admin)
            ->getJson(route('admin.system-logs.entry', ['file' => self::FIXTURE, 'offset' => 0]))
            ->assertOk()
            ->assertJsonPath('entry.exception_class', 'App\\Exceptions\\DemoException')
            ->assertJsonPath('entry.source_file', 'E:\\app\\app\\Http\\Controllers\\DemoController.php')
            ->assertJsonPath('entry.line_number', 42)
            ->assertJsonPath('entry.request_url', 'https://example.test/?token=[REDACTED]')
            ->assertJsonPath('entry.http_method', 'POST')
            ->assertJsonPath('entry.user_id', '7')
            ->assertJsonPath('entry.stack_trace', fn ($trace) => str_contains($trace, 'DemoController.php(42)'))
            ->assertJsonMissing(['password-secret'])
            ->assertJsonMissing(['api-secret'])
            ->assertJsonMissing(['link-secret'])
            ->assertJsonMissing(['url-secret']);
    }

    public function test_error_logs_and_pagination_only_return_matching_entries(): void
    {
        $lines = [];
        for ($index = 1; $index <= 30; $index++) {
            $level = $index % 2 === 0 ? 'ERROR' : 'INFO';
            $lines[] = sprintf('[2026-12-02 11:%02d:00] production.%s: Entry %d', $index, $level, $index);
        }
        $this->writeFixture(implode(PHP_EOL, $lines));
        $admin = User::factory()->create(['role' => 'admin']);

        $errorPage = $this->actingAs($admin)
            ->getJson(route('admin.system-logs.entries', ['file' => self::FIXTURE, 'scope' => 'errors', 'page' => 2]))
            ->assertOk()
            ->assertJsonPath('summary.total', 30)
            ->assertJsonPath('total', 15)
            ->assertJsonPath('pagination_html', fn ($html) => str_contains($html, 'Page 1 of 1'));
        self::assertStringContainsString('Entry 30', $errorPage->json('rows_html'));
        self::assertStringNotContainsString('Entry 29', $errorPage->json('rows_html'));

        $this->actingAs($admin)
            ->getJson(route('admin.system-logs.entries', ['file' => self::FIXTURE, 'scope' => 'application', 'page' => 2]))
            ->assertOk()
            ->assertJsonPath('total', 30)
            ->assertJsonPath('pagination_html', fn ($html) => str_contains($html, 'Page 2 of 2'));
    }

    public function test_only_admins_can_access_log_pages_and_endpoints(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $employee = User::factory()->create(['role' => 'employee']);

        foreach ([$owner, $employee] as $user) {
            $this->actingAs($user)->get(route('admin.system-logs.index'))->assertForbidden();
            $this->actingAs($user)->getJson(route('admin.system-logs.entries'))->assertForbidden();
            $this->actingAs($user)->getJson(route('admin.system-logs.entry'))->assertForbidden();
        }

        auth()->logout();
        $this->get(route('admin.system-logs.index'))->assertRedirect(route('login'));
    }

    public function test_log_file_selection_rejects_paths_outside_the_logs_directory(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->getJson(route('admin.system-logs.entry', ['file' => '../../.env', 'offset' => 0]))
            ->assertUnprocessable();
    }

    public function test_empty_log_file_has_an_empty_state(): void
    {
        $this->writeFixture('');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.system-logs.index', ['file' => self::FIXTURE]))
            ->assertOk()
            ->assertSee('No matching log entries');
    }

    private function writeFixture(string $contents): void
    {
        $directory = storage_path('logs');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $this->fixturePath = $directory.DIRECTORY_SEPARATOR.self::FIXTURE;
        self::assertFileDoesNotExist($this->fixturePath);
        self::assertNotFalse(file_put_contents($this->fixturePath, $contents));
    }
}
