<?php

namespace Tests\Feature;

use App\Models\LogWaGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WaGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Gunakan SQLite in-memory agar tidak menyentuh database utama
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');

        $migration = require database_path('migrations/2026_12_12_140000_create_log_wa_gateway_table.php');
        $migration->up();

        Config::set('services.fonnte.token', 'test-fonnte-token');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('log_wa_gateway');
        parent::tearDown();
    }

    public function test_send_wa_succeeds_without_logging_to_failed_table(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => true,
                'detail' => 'success! message in queue',
            ], 200),
        ]);

        $result = send_wa('081234567890', 'Halo test berhasil', 'UnitTest');

        $this->assertTrue($result['success']);
        $this->assertNull($result['log_id']);
        $this->assertDatabaseCount('log_wa_gateway', 0);
    }

    public function test_send_wa_logs_to_log_wa_gateway_when_api_returns_false_status(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => false,
                'reason' => 'device disconnected',
            ], 200),
        ]);

        $result = send_wa('081234567890', 'Halo test gagal', 'FormPermohonan');

        $this->assertFalse($result['success']);
        $this->assertNotNull($result['log_id']);
        $this->assertSame('device disconnected', $result['error']);

        $this->assertDatabaseHas('log_wa_gateway', [
            'id' => $result['log_id'],
            'target' => '081234567890',
            'message' => 'Halo test gagal',
            'status' => LogWaGateway::STATUS_FAILED,
            'error_message' => 'device disconnected',
            'source' => 'FormPermohonan',
            'retry_count' => 0,
        ]);
    }

    public function test_send_wa_logs_to_log_wa_gateway_when_connection_exception_occurs(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $result = send_wa('081234567891', 'Pesan timeout', 'Api\RequestController');

        $this->assertFalse($result['success']);
        $this->assertDatabaseHas('log_wa_gateway', [
            'target' => '081234567891',
            'status' => LogWaGateway::STATUS_FAILED,
            'error_message' => 'Connection timed out',
            'source' => 'Api\RequestController',
        ]);
    }

    public function test_resend_wa_updates_log_status_to_sent_when_retry_succeeds(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::sequence()
                ->push(['status' => false, 'reason' => 'invalid token'], 200)
                ->push(['status' => true, 'detail' => 'sent'], 200),
        ]);

        $firstResult = send_wa('081234567892', 'Pesan retry', 'EditVerification');
        $this->assertFalse($firstResult['success']);

        $retryResult = resend_wa($firstResult['log_id']);
        $this->assertTrue($retryResult['success']);

        $log = LogWaGateway::find($firstResult['log_id']);
        $this->assertSame(LogWaGateway::STATUS_SENT, $log->status);
        $this->assertSame(1, $log->retry_count);
        $this->assertNull($log->error_message);
        $this->assertNotNull($log->last_retry_at);
        $this->assertNotNull($log->sent_at);
    }

    public function test_artisan_command_resends_all_failed_wa_logs(): void
    {
        LogWaGateway::create([
            'target' => '081111111111',
            'message' => 'Pesan 1',
            'status' => LogWaGateway::STATUS_FAILED,
            'error_message' => 'timeout',
            'retry_count' => 0,
        ]);
        LogWaGateway::create([
            'target' => '082222222222',
            'message' => 'Pesan 2',
            'status' => LogWaGateway::STATUS_FAILED,
            'error_message' => 'timeout',
            'retry_count' => 3,
        ]);

        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('wa:resend-failed', ['--max-retry' => 3])
            ->expectsOutput('Total diproses: 1 | Berhasil: 1 | Gagal: 0')
            ->assertExitCode(0);

        $this->assertDatabaseHas('log_wa_gateway', [
            'target' => '081111111111',
            'status' => LogWaGateway::STATUS_SENT,
            'retry_count' => 1,
        ]);
        $this->assertDatabaseHas('log_wa_gateway', [
            'target' => '082222222222',
            'status' => LogWaGateway::STATUS_FAILED,
            'retry_count' => 3,
        ]);
    }
}
