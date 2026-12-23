<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MariaDbParityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Applies to MariaDB only.');
        }
    }

    public function test_a_deleted_users_email_can_be_reused_but_an_active_one_cannot(): void
    {
        $first = User::factory()->create(['email' => 'reuse@example.com']);
        DB::table('users')->where('id', $first->id)->update(['deleted_at' => now()]);
        User::factory()->create(['email' => 'reuse@example.com']);

        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['email' => 'reuse@example.com']);
    }

    public function test_emails_that_differ_only_by_an_accent_are_different_accounts(): void
    {
        User::factory()->create(['email' => 'jose@example.com']);

        $this->assertFalse(User::query()->where('email_normalized', 'josé@example.com')->exists());
        $this->assertFalse(User::query()->where('email', 'josé@example.com')->exists());
        User::factory()->create(['email' => 'josé@example.com']);
    }

    public function test_only_one_global_notification_preference_per_user(): void
    {
        $user = User::factory()->create();
        DB::table('notification_preferences')->insert(['user_id' => $user->id, 'type' => null]);
        DB::table('notification_preferences')->insert(['user_id' => $user->id, 'type' => 'billing']);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('notification_preferences')->insert(['user_id' => $user->id, 'type' => null]);
    }

    public function test_helper_columns_stay_out_of_models(): void
    {
        $user = User::factory()->create()->refresh();

        $this->assertArrayNotHasKey('active_email', $user->getAttributes());
        $this->assertArrayNotHasKey('active_email_normalized', $user->getAttributes());
    }

    public function test_updates_count_matched_rows(): void
    {
        $user = User::factory()->create(['name' => 'Same']);

        $this->assertSame(1, DB::table('users')->where('id', $user->id)->update(['name' => 'Same']));
    }
}
