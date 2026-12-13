<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class PasswordPolicy implements ValidationRule
{
    public const COMMON_PASSWORDS = [
        'password',
        'password1',
        'password123',
        'passw0rd',
        'p@ssw0rd',
        'p@ssword1',
        '12345678',
        '123456789',
        '1234567890',
        'qwerty123',
        'qwertyuiop',
        'admin123',
        'welcome123',
        'letmein123',
        'iloveyou',
        'abc12345',
        '1234qwer',
        'changeme',
        'default123',
        'monkey123',
        'dragon123',
        'salo1234',
        'salo@123',
    ];

    public function __construct(
        private readonly ?string $username = null,
        private readonly ?string $email = null,
    ) {}

    /**
     * @return list<string>
     */
    public static function check(string $password, ?string $username = null, ?string $email = null): array
    {
        $errors = [];
        $lower = mb_strtolower($password);

        if (mb_strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }
        if (preg_match('/[A-Z]/', $password) !== 1) {
            $errors[] = 'Password must contain at least one uppercase letter.';
        }
        if (preg_match('/[a-z]/', $password) !== 1) {
            $errors[] = 'Password must contain at least one lowercase letter.';
        }
        if (preg_match('/[0-9]/', $password) !== 1) {
            $errors[] = 'Password must contain at least one number.';
        }
        if (preg_match('/[^A-Za-z0-9]/', $password) !== 1) {
            $errors[] = 'Password must contain at least one special character.';
        }

        $cleanUsername = mb_strtolower(trim((string) $username));
        if (mb_strlen($cleanUsername) >= 3 && str_contains($lower, $cleanUsername)) {
            $errors[] = 'Password must not contain your username.';
        }

        $cleanEmail = mb_strtolower(trim((string) $email));
        $emailLocal = str_contains($cleanEmail, '@') ? explode('@', $cleanEmail, 2)[0] : '';
        if (
            (mb_strlen($cleanEmail) >= 5 && str_contains($lower, $cleanEmail))
            || (mb_strlen($emailLocal) >= 3 && str_contains($lower, $emailLocal))
        ) {
            $errors[] = 'Password must not contain your email address.';
        }

        if (in_array($lower, self::COMMON_PASSWORDS, true)) {
            $errors[] = 'Password is too common. Please choose a stronger password.';
        }

        return $errors;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $password = (string) $value;
        $errors = self::check($password, $this->username, $this->email);
        foreach ($errors as $error) {
            $fail($error);
        }
    }
}
