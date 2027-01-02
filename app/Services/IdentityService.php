<?php

namespace App\Services;

use App\Exceptions\IdentityStateException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IdentityService
{
    public function save(User $user, string $type, string $number): void
    {
        $number = $this->normalize($number);

        DB::transaction(function () use ($user, $type, $number) {
            [$version, $keys] = $this->lockedKeys();
            $hashes = array_map(fn ($key) => $this->digest($number, $key), $keys);

            if (User::whereIn('identity_hash', array_values($hashes))->whereKeyNot($user->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'identity_number' => 'Không thể sử dụng số định danh này.',
                ]);
            }

            $user = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $changed = $user->identity_number === null
                || $this->normalize($user->identity_number) !== $number
                || $user->identity_type !== $type;

            $values = [
                'identity_type' => $type,
                'identity_number' => $number,
                'identity_hash' => $hashes[$version],
                'identity_pepper_version' => $version,
            ];
            if ($changed) {
                $values['is_of_age'] = false;
                $values['age_verified_at'] = null;
            }

            $user->forceFill($values)->save();
        });
    }

    public function rotateBatch(int $limit = 100): int
    {
        return DB::transaction(function () use ($limit) {
            [$version, $keys] = $this->lockedKeys();
            $users = User::whereNotNull('identity_hash')
                ->where('identity_pepper_version', '!=', $version)
                ->orderBy('id')->limit($limit)->lockForUpdate()->get();

            foreach ($users as $user) {
                $number = $this->normalize($user->identity_number);
                $oldKey = $keys[$user->identity_pepper_version];
                if (!hash_equals($user->identity_hash, $this->digest($number, $oldKey))) {
                    throw new IdentityStateException('Identity hash verification failed during pepper rotation.');
                }

                $user->forceFill([
                    'identity_hash' => $this->digest($number, $keys[$version]),
                    'identity_pepper_version' => $version,
                ])->save();
            }

            return $users->count();
        });
    }

    private function lockedKeys(): array
    {
        $currentVersion = $this->version(config('identity.current_version'));
        $keys = [$currentVersion => $this->decodeKey(config('identity.current_key'))];
        $previousVersion = config('identity.previous_version');
        $previousKey = config('identity.previous_key');

        if (($previousVersion !== null && $previousVersion !== '') || ($previousKey !== null && $previousKey !== '')) {
            $previousVersion = $this->version($previousVersion);
            if ($previousVersion >= $currentVersion) {
                throw new IdentityStateException('Previous identity pepper version must be older than the current version.');
            }
            $keys[$previousVersion] = $this->decodeKey($previousKey);
        }

        $state = DB::table('identity_pepper_state')->where('id', 1)->lockForUpdate()->first();
        if (!$state) {
            throw new IdentityStateException('Identity pepper state is missing.');
        }

        $verifier = $this->verifier($keys[$currentVersion]);
        if ($state->active_version === null) {
            if (User::whereNotNull('identity_hash')->exists()) {
                throw new IdentityStateException('Identity pepper state cannot be initialized with existing hashes.');
            }
        } elseif ((int) $state->active_version === $currentVersion) {
            if (!is_string($state->key_verifier) || !hash_equals($state->key_verifier, $verifier)) {
                throw new IdentityStateException('Current identity pepper does not match its stored version.');
            }
            if ($previousVersion !== null && $previousVersion !== '') {
                if ((int) $state->previous_version !== $previousVersion
                    || !is_string($state->previous_key_verifier)
                    || !hash_equals($state->previous_key_verifier, $this->verifier($keys[$previousVersion]))) {
                    throw new IdentityStateException('Previous identity pepper does not match its stored version.');
                }
            }
        } else {
            $activeVersion = (int) $state->active_version;
            if ($activeVersion >= $currentVersion || !isset($keys[$activeVersion])
                || !is_string($state->key_verifier)
                || !hash_equals($state->key_verifier, $this->verifier($keys[$activeVersion]))) {
                throw new IdentityStateException('Previous identity pepper is missing or does not match the active version.');
            }
            if (User::whereNotNull('identity_hash')->where('identity_pepper_version', '!=', $activeVersion)->exists()) {
                throw new IdentityStateException('Finish the existing identity pepper rotation before starting another.');
            }
        }

        if (User::where(function ($query) {
            $query->whereNotNull('identity_hash')->whereNull('identity_number');
        })->orWhere(function ($query) {
            $query->whereNull('identity_hash')->whereNotNull('identity_number');
        })->exists()) {
            throw new IdentityStateException('Identity records are incomplete and require manual recovery.');
        }
        if (User::whereNotNull('identity_hash')->whereNotIn('identity_pepper_version', array_keys($keys))->exists()) {
            throw new IdentityStateException('A required identity pepper version is missing.');
        }

        if ($state->active_version === null || (int) $state->active_version !== $currentVersion) {
            DB::table('identity_pepper_state')->where('id', 1)->update([
                'active_version' => $currentVersion,
                'key_verifier' => $verifier,
                'previous_version' => $state->active_version,
                'previous_key_verifier' => $state->key_verifier,
            ]);
        }

        return [$currentVersion, $keys];
    }

    private function version(mixed $value): int
    {
        $version = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 255]]);
        if ($version === false) {
            throw new IdentityStateException('Identity pepper version must be between 1 and 255.');
        }

        return $version;
    }

    private function decodeKey(mixed $value): string
    {
        $key = is_string($value) ? base64_decode($value, true) : false;
        if ($key === false || strlen($key) !== 32) {
            throw new IdentityStateException('Identity pepper must be a base64-encoded 32-byte key.');
        }

        return $key;
    }

    private function normalize(string $number): string
    {
        $normalized = preg_replace('/[\s-]+/u', '', $number);
        if ($normalized === null || $normalized === '') {
            throw ValidationException::withMessages([
                'identity_number' => 'Số định danh không hợp lệ.',
            ]);
        }

        return mb_strtoupper($normalized, 'UTF-8');
    }

    private function digest(string $number, string $key): string
    {
        return hash_hmac('sha256', $number, $key);
    }

    private function verifier(string $key): string
    {
        return hash_hmac('sha256', 'magic-hop-identity-pepper-verifier-v1', $key);
    }
}
