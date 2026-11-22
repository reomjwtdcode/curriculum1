<?php

namespace Tests\Feature;

use App\Models\Curriculum\ProgramAssignment;
use App\Models\User;
use App\Services\Curriculum\Access\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Cleanup Step 8 item 6: the PDF-extract and save limits count requests per signed-in user, not per IP.
 * On a campus network many Chairs share one IP, so one Chair's requests must not use up another's limit.
 */
class CurriculumRateLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_pdf_extract_limit_is_counted_per_user_not_per_ip(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/curricula/extract', [])->assertUnprocessable();
        }
        $this->postJson('/curricula/extract', [])->assertStatus(429);

        // Same IP (every test request comes from 127.0.0.1), different Chair: not blocked.
        $this->actingAs($this->secondChair());
        $this->postJson('/curricula/extract', [])->assertUnprocessable();
    }

    public function test_save_limit_is_counted_per_user_not_per_ip(): void
    {
        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->postJson('/curricula/manual', [])->assertUnprocessable();
        }
        $this->postJson('/curricula/manual', [])->assertStatus(429);

        $this->actingAs($this->secondChair());
        $this->postJson('/curricula/manual', [])->assertUnprocessable();
    }

    /**
     * Every throttled route is behind sign-in, so a guest never reaches these limiters through HTTP. The IP is
     * the safety net: without it, all guests would share one empty key.
     */
    public function test_a_request_without_a_signed_in_user_is_counted_by_ip(): void
    {
        $guest = Request::create('/curricula/extract', 'POST', server: ['REMOTE_ADDR' => '10.0.0.7']);

        foreach (['curriculum-extract', 'curriculum-save'] as $name) {
            $this->assertSame('10.0.0.7', RateLimiter::limiter($name)($guest)->key, $name);
        }
    }

    private function secondChair(): User
    {
        $chair = User::create(['name' => 'Second chair', 'email' => 'second@example.test', 'password' => 'unused-test-password']);
        $chair->assignRole(Roles::CHAIR);
        ProgramAssignment::create([
            'user_id' => $chair->id,
            'program_key' => 'bachelor-of-science-in-information-technology',
        ]);

        return $chair;
    }
}
