<?php

namespace Tests\Feature;

use App\Http\Resources\Curriculum\CurriculumResponse;
use App\Services\Curriculum\Import\ManualDraftIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumStandardTest extends TestCase
{
    public function test_resource_preserves_success_and_error_envelopes_without_extra_wrapping(): void
    {
        $this->assertSame([
            'success' => true, 'message' => 'Saved.', 'data' => ['id' => 'record'], 'errors' => null,
        ], (new CurriculumResponse(['id' => 'record'], 'Saved.'))->response()->getData(true));
        $this->assertSame([
            'success' => false, 'message' => 'Check fields.', 'data' => null, 'errors' => ['rows' => ['Required']],
        ], (new CurriculumResponse(null, 'Check fields.', false, ['rows' => ['Required']]))
            ->response()->getData(true));
    }

    public function test_decrypted_but_malformed_manual_identity_returns_a_field_error(): void
    {
        $token = Crypt::encryptString(json_encode(['owner' => 'session-owner', 'token' => ['invalid']]));
        try {
            app(ManualDraftIdentity::class)->resolve($token, 'session-owner');
            $this->fail('A malformed identity must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('draftToken', $exception->errors());
        }
    }

    public function test_pages_select_the_matching_lazy_loaded_module(): void
    {
        foreach (['/' => 'explorer', '/curricula/create' => 'entry', '/curricula/import' => 'entry'] as $url => $screen) {
            $this->get($url)->assertOk()
                ->assertSee('data-curriculum-page="'.$screen.'"', false)
                ->assertSee('<script type="module" src="'.asset('js/app.js').'?v='.hash_file('sha256', public_path('js/app.js')).'">', false)
                ->assertDontSee('resources/js/app.js', false);
        }
    }
}
