<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Two-factor sign-in with an authenticator app (NFR-11): time-based one-time passwords as in RFC 6238
 * (SHA-1, 30 seconds, 6 digits), which every common authenticator app understands. No outside service is called.
 */
final class TwoFactor
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    /** Starts setup with a new secret. It changes nothing at sign-in until a code confirms it. */
    public function begin(User $user): void
    {
        $secret = '';
        foreach (range(1, 32) as $i) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
    }

    /** @return list<string>|null the recovery codes, shown once, or null when the code is wrong */
    public function confirm(User $user, string $code): ?array
    {
        if (! $user->two_factor_secret || ! $this->accepts($user, $code)) {
            return null;
        }
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => array_map(fn ($item) => hash('sha256', $item), $codes)])->save();
        AuditLog::record($user, 'account.two_factor_enabled', $user);

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        AuditLog::record($user, 'account.two_factor_disabled', $user);
    }

    /** A code from the app, or one recovery code (each works once). */
    public function verify(User $user, string $input): bool
    {
        $input = Str::lower(trim($input));
        if (preg_match('/^\d{3}\s?\d{3}$/', $input)) {
            return $this->accepts($user, preg_replace('/\s/', '', $input));
        }
        $hash = hash('sha256', $input);
        $codes = $user->two_factor_recovery_codes ?? [];
        if (! in_array($hash, $codes, true)) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => array_values(array_diff($codes, [$hash]))])->save();
        AuditLog::record($user, 'account.recovery_code_used', $user, ['left' => count($codes) - 1]);

        return true;
    }

    public function link(User $user): string
    {
        return 'otpauth://totp/Milestone:'.rawurlencode($user->email).'?secret='.$user->two_factor_secret.'&issuer=Milestone';
    }

    public function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $letter) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $letter)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(fn ($byte) => chr((int) bindec($byte)), array_filter(str_split($bits, 8), fn ($byte) => strlen($byte) === 8)));
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Accepts the current code and the one either side of it, and never the same code twice. */
    private function accepts(User $user, string $code): bool
    {
        $now = intdiv(now()->getTimestamp(), self::PERIOD);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if ($step > ($user->two_factor_last_step ?? 0) && hash_equals($this->code($user->two_factor_secret, $step), $code)) {
                $user->forceFill(['two_factor_last_step' => $step])->save();

                return true;
            }
        }

        return false;
    }
}
