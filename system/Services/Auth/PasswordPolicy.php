<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;

/** Password rules for sign-up and resets: at least 10 characters, not a common password. */
final class PasswordPolicy
{
    /** Common passwords of 10+ characters (shorter ones fail the length rule anyway). */
    private const COMMON = [
        '1234567890', '0123456789', '12345678910', '1234567891', '0987654321', '1111111111',
        '0000000000', '123456789a', 'a123456789', '1q2w3e4r5t', '1qaz2wsx3edc', 'qwertyuiop',
        'qwerty1234', 'qwerty12345', 'qwertyuiop1', 'asdfghjkl1', 'zxcvbnm123', 'password12',
        'password123', 'password1234', 'password!1', 'passw0rd12', 'p@ssw0rd12', 'iloveyou12',
        'iloveyou123', 'princess12', 'sunshine12', 'football12', 'football123', 'baseball12',
        'basketball', 'superman12', 'starwars12', 'welcome123', 'welcome1234', 'letmein123',
        'abcdefghij', 'abcd123456', 'abc1234567', 'administrator', 'admin12345', 'admin123456',
        'changeme123', 'trustno1234', 'whatever12', 'qwerty123456', 'q1w2e3r4t5', 'q1w2e3r4t5y6',
        'aa12345678', 'zaq12wsxcde', 'monkey1234', 'dragon1234', 'master1234', 'shadow1234',
        'michael123', 'jennifer12', 'charlie123', 'computer12', 'internet12', 'christmas1',
        'aaaaaaaaaa', 'abcabcabc1', 'passwordpassword', '12345qwert', '123qweasdzxc',
        'kalimera123', 'agapi12345', 'ellada1234', 'hellas1234', 'olympiakos', 'panathinaikos',
        'olympiakos7', 'paokpaok12',
    ];

    /** Returns a translation key describing the problem, or null when the password is fine. */
    public static function check(string $password, string $email = ''): ?string
    {
        if (mb_strlen($password) < User::MIN_PASSWORD_LENGTH) {
            return 'validation.password_length';
        }
        $lower = mb_strtolower($password);
        if (in_array($lower, self::COMMON, true) || count(array_unique(mb_str_split($lower))) < 3) {
            return 'validation.password_common';
        }
        if ($email !== '' && ($lower === mb_strtolower($email) || $lower === mb_strtolower(strstr($email, '@', true) ?: ''))) {
            return 'validation.password_common';
        }
        return null;
    }
}
