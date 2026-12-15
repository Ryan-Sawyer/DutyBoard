<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Behind a reverse proxy that handles HTTPS, the proxy talks to DutyBoard
 * over plain HTTP. DutyBoard must believe the proxy about the visitor's
 * https:// address, or every link and redirect would send people to http://.
 * It must believe nobody else, or anyone could fake those headers.
 */
class ReverseProxyTest extends TestCase
{
    private const PROXY = '10.108.0.2';

    private const FORWARDED_HTTPS = [
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'dutyboard.example.org',
        'X-Forwarded-Port' => '443',
        'X-Forwarded-For' => '198.51.100.7',
    ];

    public function test_links_use_https_when_a_trusted_proxy_says_the_visitor_used_it(): void
    {
        config(['trustedproxy.proxies' => [self::PROXY]]);

        $this->withServerVariables(['REMOTE_ADDR' => self::PROXY])
            ->withHeaders(self::FORWARDED_HTTPS)
            ->get('http://dutyboard.example.org/login')
            ->assertOk()
            ->assertSee('action="https://dutyboard.example.org/login"', false);
    }

    public function test_forwarded_headers_from_anyone_else_are_ignored(): void
    {
        config(['trustedproxy.proxies' => [self::PROXY]]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeaders(self::FORWARDED_HTTPS)
            ->get('http://dutyboard.example.org/login')
            ->assertOk()
            ->assertSee('action="http://dutyboard.example.org/login"', false);
    }

    public function test_no_proxy_is_trusted_on_an_ordinary_install(): void
    {
        $this->assertNull($this->trustedProxiesFrom(''));
    }

    public function test_the_setting_takes_several_addresses_separated_by_spaces(): void
    {
        $this->assertSame(
            ['10.108.0.2', '172.16.0.0/12'],
            $this->trustedProxiesFrom(' 10.108.0.2  172.16.0.0/12 '),
        );
    }

    /** Reads config/trustedproxy.php as it would be with this .env value. */
    private function trustedProxiesFrom(string $value): ?array
    {
        $before = getenv('DUTYBOARD_TRUSTED_PROXIES');
        putenv("DUTYBOARD_TRUSTED_PROXIES={$value}");

        try {
            return (require config_path('trustedproxy.php'))['proxies'];
        } finally {
            $before === false
                ? putenv('DUTYBOARD_TRUSTED_PROXIES')
                : putenv("DUTYBOARD_TRUSTED_PROXIES={$before}");
        }
    }
}
