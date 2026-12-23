<?php

namespace Tests\Regression;

use App\Synchronization\Pmo\PmoClient;
use App\Synchronization\Pmo\PmoException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;

class PmoSafeErrorTest extends TestCase
{
    public static function failures(): array
    {
        $fatal = '<br />Fatal error: Uncaught mysqli_sql_exception: Operation not permitted in /home/private/db.php:16 Stack trace: mysqli_connect()';

        return [
            'HTML with status 200' => [$fatal, 200, 'PMO-DB-001'],
            'HTML with status 500' => [$fatal, 500, 'PMO-DB-001'],
            'HTTP' => [['message' => 'private'], 403, 'PMO-HTTP-403'],
            'invalid JSON' => ['<html>private</html>', 200, 'PMO-JSON-001'],
            'missing list' => [['error' => 'private'], 200, 'PMO-DATA-001'],
            'connection' => [null, null, 'PMO-NET-001'],
        ];
    }

    #[DataProvider('failures')]
    public function test_only_safe_details_reach_users_and_logs($body, ?int $status, string $code): void
    {
        Http::fake(['*' => $status === null ? Http::failedConnection('private') : Http::response($body, $status)]);
        Log::shouldReceive('warning')->once()->with('Permintaan PMO gagal', [
            'code' => $code,
            'http_status' => $code === 'PMO-DATA-001' ? null : $status,
        ]);

        try {
            (new PmoClient(['base_url' => 'https://private.test', 'api_key' => 'private']))
                ->fetchCollection('/getProducts');
            $this->fail('Expected a PMO failure');
        } catch (PmoException $e) {
            $this->assertStringEndsWith('Kode: '.$code, $e->getMessage());
            $this->assertDoesNotMatchRegularExpression('/private|mysqli|Stack trace|<|https|db\.php|Operation not permitted/i', $e->getMessage());
        }
    }

    public function test_valid_products_still_load(): void
    {
        $rows = [['product_id' => 1]];
        Http::fake(['*' => Http::response(['items' => $rows])]);
        $client = new PmoClient(['base_url' => 'https://private.test', 'api_key' => 'private']);
        $this->assertSame($rows, $client->fetchCollection('/getProducts')->rows);
    }
}
