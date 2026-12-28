<?php

namespace Tests\Unit\Services;

use App\Services\ServerService;
use PHPUnit\Framework\TestCase;

class HostAliasTest extends TestCase
{
    public function test_alias_rewrites_host_and_keeps_real_host(): void
    {
        $servers = ServerService::applyHostAlias([
            ['id' => 1, 'host' => 'real-entrance.example.com', 'host_alias' => 'decoy.example.net'],
        ]);

        $this->assertSame('decoy.example.net', $servers[0]['host']);
        $this->assertSame('real-entrance.example.com', $servers[0]['real_host']);
    }

    public function test_no_alias_is_unchanged(): void
    {
        $input = [
            ['id' => 1, 'host' => 'a.example.com'],
            ['id' => 2, 'host' => 'b.example.com', 'host_alias' => null],
            ['id' => 3, 'host' => 'c.example.com', 'host_alias' => ''],
            ['id' => 4, 'host' => 'd.example.com', 'host_alias' => 'd.example.com'],
        ];

        $servers = ServerService::applyHostAlias($input);

        foreach ($servers as $i => $server) {
            $this->assertSame($input[$i]['host'], $server['host']);
            $this->assertArrayNotHasKey('real_host', $server);
            $this->assertArrayNotHasKey('host_alias', $server);
        }
    }

    public function test_resolve_ip_literal(): void
    {
        $this->assertSame(['203.0.113.7'], ServerService::resolveHostIps('203.0.113.7'));
        $this->assertSame(['2001:db8::1'], ServerService::resolveHostIps('[2001:db8::1]'));
        $this->assertSame([], ServerService::resolveHostIps(''));
    }
}
