<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LookupIndexesTest extends TestCase
{
    use RefreshDatabase;

    public function test_lookup_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasIndex('v2_user', 'idx_user_token'));
        $this->assertTrue(Schema::hasIndex('v2_order', 'idx_order_user_status'));
        $this->assertTrue(Schema::hasIndex('v2_ticket', 'idx_ticket_user'));
        $this->assertTrue(Schema::hasIndex('v2_ticket_message', 'idx_ticket_message_ticket'));
        $this->assertTrue(Schema::hasIndex('v2_commission_log', 'idx_commission_log_invite_user'));
        $this->assertTrue(Schema::hasIndex('v2_invite_code', 'idx_invite_code_code'));
    }
}
