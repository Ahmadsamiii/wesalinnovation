<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TotpTest extends TestCase
{
    /**
     * متجهات RFC 6238 (الملحق B) لخوارزمية SHA-1، مقصورة على آخر ستة أرقام.
     *
     * @return array<string, array{int, string}>
     */
    public static function rfcVectors(): array
    {
        return [
            '59' => [59, '287082'],
            '1111111109' => [1111111109, '081804'],
            '1111111111' => [1111111111, '050471'],
            '1234567890' => [1234567890, '005924'],
            '2000000000' => [2000000000, '279037'],
            '20000000000' => [20000000000, '353130'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function test_it_matches_the_rfc_vectors(int $time, string $code): void
    {
        $secret = Totp::base32Encode('12345678901234567890');

        $this->assertSame($code, Totp::codeAt($secret, intdiv($time, 30)));
    }

    public function test_it_allows_one_step_of_clock_drift_and_refuses_reuse(): void
    {
        $this->travelTo(now()->setTimestamp(1111111111));
        $secret = Totp::generateSecret();
        $step = intdiv(1111111111, 30);

        $this->assertSame($step - 1, Totp::matchingStep($secret, Totp::codeAt($secret, $step - 1)));
        $this->assertNull(Totp::matchingStep($secret, Totp::codeAt($secret, $step - 2)));
        $this->assertNull(Totp::matchingStep($secret, Totp::codeAt($secret, $step), $step));
    }

    public function test_a_new_secret_is_160_bits_of_base32(): void
    {
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::generateSecret());
    }
}
