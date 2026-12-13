<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

final readonly class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    private const int MIN_SUBMIT_SECONDS = 3;

    private const int MAX_SUBMIT_SECONDS = 7200;

    private const string BOT_ERROR_MESSAGE = 'No se pudo completar el registro. Intenta de nuevo.';

    private const string CLOSED_ERROR_MESSAGE = 'Registro cerrado.';

    public function __construct(
        private Encrypter $encrypter,
        private Repository $config,
    ) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        if (!User::isRegistrationOpen($this->config->integer('locha.max_users'))) {
            throw ValidationException::withMessages([
                'registration' => self::CLOSED_ERROR_MESSAGE,
            ]);
        }

        if (!$this->passesBotChecks($input)) {
            throw ValidationException::withMessages([
                'registration' => self::BOT_ERROR_MESSAGE,
            ]);
        }

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return User::query()->create([
            'name' => (string) $input['name'],
            'email' => (string) $input['email'],
            'password' => (string) $input['password'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function passesBotChecks(array $input): bool
    {
        $honeypot = $input['website'] ?? null;

        if ($honeypot !== null && $honeypot !== '') {
            return false;
        }

        $encryptedTimestamp = $input['form_timestamp'] ?? null;

        if (!is_string($encryptedTimestamp) || $encryptedTimestamp === '') {
            return false;
        }

        try {
            $decrypted = $this->encrypter->decryptString($encryptedTimestamp);
        } catch (DecryptException) {
            return false;
        }

        if (!ctype_digit($decrypted)) {
            return false;
        }

        $elapsedSeconds = now()->getTimestamp() - (int) $decrypted;

        return $elapsedSeconds >= self::MIN_SUBMIT_SECONDS
            && $elapsedSeconds <= self::MAX_SUBMIT_SECONDS;
    }
}
