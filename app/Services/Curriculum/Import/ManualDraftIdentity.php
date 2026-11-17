<?php

namespace App\Services\Curriculum\Import;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;

class ManualDraftIdentity
{
    /** A new encrypted form identity, tied to this session, for a manual entry form. */
    public function create(string $owner): string
    {
        return Crypt::encryptString(json_encode([
            'token' => (string) Str::uuid(), 'owner' => $owner,
        ], JSON_THROW_ON_ERROR));
    }

    /** Reads a form identity back; refuses tampered ones or ones from another session. */
    public function resolve(string $draftToken, string $owner): string
    {
        try {
            $identity = json_decode(Crypt::decryptString($draftToken), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException $exception) {
            throw ValidationException::withMessages([
                'draftToken' => 'This form identity is invalid. Open a new manual entry form.',
            ]);
        }

        if (!is_array($identity) || !is_string($identity['owner'] ?? null)
            || !hash_equals($owner, $identity['owner'])
            || !is_string($identity['token'] ?? null) || !Str::isUuid($identity['token'])) {
            throw ValidationException::withMessages([
                'draftToken' => 'This form belongs to another session. Open a new manual entry form.',
            ]);
        }

        return $identity['token'];
    }
}
