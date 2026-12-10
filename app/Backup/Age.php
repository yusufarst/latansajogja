<?php

namespace App\Backup;

use App\Models\BackupRecipient;
use Closure;
use RuntimeException;

/**
 * The pinned `age` binary (docs/10 §8.1). Encryption needs only the public recipient. A private key is handled by
 * {@see self::authenticate()} and {@see self::decrypt()} alone, written to the child's standard input from memory and
 * never to a file, a log or the error output.
 */
final class Age
{
    /** The only identity form accepted: an X25519 secret key. Plugin identities and passphrases are never used. */
    private const IDENTITY = '/AGE-SECRET-KEY-1[QPZRY9X8GF2TVDW0S3JN54KHCE6MUA7L]{58}/';

    public static function bin(): string
    {
        return (string) config('ops.bin.age');
    }

    /** The first X25519 secret key found in a key file or pasted text, or null. Comments and other lines are ignored. */
    public static function extractIdentity(string $text): ?string
    {
        return preg_match(self::IDENTITY, strtoupper(substr($text, 0, 20000)), $m) === 1 ? $m[0] : null;
    }

    /** Whether `age` itself accepts the recipient (bech32 checksum included). */
    public static function recipientWorks(string $recipient): bool
    {
        if (! BackupRecipient::isWellFormed($recipient)) {
            return false;
        }
        $result = Proc::run([self::bin(), '-r', $recipient], ['stdin_data' => 'x', 'timeout' => 30]);

        return $result->ok();
    }

    /** Encrypts `$input` to `$recipient`, streaming file to file. The output file is created with mode 0600. */
    public static function encrypt(string $recipient, string $input, string $output, int $timeout): void
    {
        $result = Proc::run([self::bin(), '-r', $recipient], ['stdin_file' => $input, 'stdout_file' => $output, 'timeout' => $timeout]);
        if (! $result->ok()) {
            throw new RuntimeException('age could not encrypt the package: '.($result->timedOut ? 'time limit' : self::firstLine($result->stderr)));
        }
    }

    /** Reads the whole payload so every chunk is authenticated, keeping nothing (docs/10 §8, step 1). */
    public static function authenticate(string $file, string $identity, int $timeout): void
    {
        self::decrypt($file, $identity, function (ByteSource $source): void {
            while ($source->read(1_048_576) !== '') {
                // read and discard
            }
        }, $timeout);
    }

    /**
     * Decrypts `$file` and gives the plaintext stream to `$consume`. Every failure is a refusal with a contract code:
     * not an age file, a key that does not match, or a damaged or truncated file. The child's exit status always wins
     * over what the consumer saw, so a consumer never mistakes a cut stream for a complete one.
     *
     * @param  Closure(ByteSource): mixed  $consume
     */
    public static function decrypt(string $file, string $identity, Closure $consume, int $timeout): void
    {
        $failure = null;
        $result = Proc::stream([self::bin(), '-d', '-i', '-', $file], function (ByteSource $source) use ($consume, &$failure): void {
            try {
                $consume($source);
            } catch (Refusal $e) {
                // A structural refusal may only be a symptom of a cut stream; the exit status decides.
                $failure = $e;
            }
        }, ['stdin_data' => $identity."\n", 'timeout' => $timeout]);

        if ($result->timedOut) {
            throw new Refusal('STEP_TIMEOUT', [], 'age passed its time limit.');
        }
        if ($result->exit !== 0) {
            throw self::refusalFor($result->stderr);
        }
        if ($failure !== null) {
            throw $failure;
        }
    }

    private static function refusalFor(string $stderr): Refusal
    {
        $text = strtolower($stderr);
        $code = match (true) {
            str_contains($text, 'no identity matched') || str_contains($text, 'malformed secret key') || str_contains($text, 'unknown identity') => 'PACKAGE_WRONG_KEY',
            str_contains($text, 'unexpected intro') => 'PACKAGE_NOT_AGE',
            default => 'PACKAGE_CORRUPT',
        };

        return new Refusal($code, [], 'age: '.self::firstLine($stderr));
    }

    private static function firstLine(string $text): string
    {
        return mb_substr(trim(strtok($text, "\n") ?: ''), 0, 200);
    }
}
