<?php

namespace Tests\Feature;

use App\Services\DatabaseTransferService;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DatabaseTransferTest extends TestCase
{
    private function fixture(string $name): Connection
    {
        config(['database.connections.'.$name => array_replace(config('database.connections.sqlite'), ['url' => null, 'database' => ':memory:'])]);
        $connection = DB::connection($name);
        $schema = $connection->getSchemaBuilder();
        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('password');
            $table->rememberToken();
        });
        $schema->create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        $schema->create('children', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->json('metadata')->nullable();
        });
        $schema->create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->text('payload');
        });

        return $connection;
    }

    public function test_copy_preserves_durable_data_and_hashes_but_excludes_sessions_and_login_tokens(): void
    {
        $source = $this->fixture('transfer_source_test');
        $target = $this->fixture('transfer_target_test');
        $password = Hash::make('Only-a-fixture-password');
        $source->table('users')->insert(['id' => 1, 'name' => 'Owner', 'password' => $password, 'remember_token' => 'old-login-token']);
        for ($i = 1; $i <= 13; $i++) {
            $source->table('roles')->insert(['id' => $i, 'name' => 'Role '.$i]);
        }
        $source->table('children')->insert(['id' => 1, 'user_id' => 1, 'metadata' => json_encode(['unicode' => 'Chennai', 'value' => 1])]);
        $source->table('sessions')->insert(['id' => 'session', 'payload' => 'must-not-migrate']);
        $target->table('roles')->insert(['id' => 100, 'name' => 'Migration default']);
        $report = app(DatabaseTransferService::class)->copy($source, $target);
        $this->assertSame(13, $report['roles']['rows']);
        $this->assertSame($password, $target->table('users')->value('password'));
        $this->assertNull($target->table('users')->value('remember_token'));
        $this->assertSame(0, $target->table('sessions')->count());
        $this->assertSame(1, $source->table('sessions')->count());
        $this->assertSame('old-login-token', $source->table('users')->value('remember_token'));
    }

    public function test_nonempty_destination_is_rejected_without_deleting_anything(): void
    {
        $source = $this->fixture('transfer_source_test');
        $target = $this->fixture('transfer_target_test');
        $target->table('users')->insert(['id' => 1, 'name' => 'Keep me', 'password' => 'hash']);
        try {
            app(DatabaseTransferService::class)->copy($source, $target);
            $this->fail('An existing business database must never be overwritten.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not empty', $e->getMessage());
        }
        $this->assertSame('Keep me', $target->table('users')->value('name'));
    }

    public function test_invalid_relationship_rolls_back_the_copy(): void
    {
        $source = $this->fixture('transfer_source_test');
        $target = $this->fixture('transfer_target_test');
        $source->getSchemaBuilder()->disableForeignKeyConstraints();
        $source->table('children')->insert(['id' => 1, 'user_id' => 999]);
        $source->getSchemaBuilder()->enableForeignKeyConstraints();
        $target->table('roles')->insert(['id' => 1, 'name' => 'Keep seed on failure']);
        try {
            app(DatabaseTransferService::class)->copy($source, $target);
            $this->fail('Broken relationships must not pass verification.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('foreign key', $e->getMessage());
        }
        $this->assertSame(0, $target->table('children')->count());
        $this->assertSame('Keep seed on failure', $target->table('roles')->value('name'));
    }
}
