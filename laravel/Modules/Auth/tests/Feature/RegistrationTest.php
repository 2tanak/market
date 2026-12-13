<?php

namespace Modules\Auth\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redis;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxUserIdBefore = (int) DB::table('users')->max('id');
        $maxTokenIdBefore = (int) DB::table('personal_access_tokens')->max('id');

        try {
            $callback();
        } finally {
            $createdIds = DB::table('users')
                ->where('id', '>', $maxUserIdBefore)
                ->pluck('id')
                ->all();

            if (! empty($createdIds)) {
                DB::table('model_has_roles')->whereIn('model_id', $createdIds)->delete();
                DB::table('model_has_permissions')->whereIn('model_id', $createdIds)->delete();
                DB::table('personal_access_tokens')->whereIn('tokenable_id', $createdIds)->delete();

                foreach ($createdIds as $userId) {
                    Redis::del("user:{$userId}:token");
                }

                DB::table('users')->whereIn('id', $createdIds)->delete();
            }

            DB::statement('ALTER TABLE users AUTO_INCREMENT = ' . ($maxUserIdBefore + 1));
            DB::statement('ALTER TABLE personal_access_tokens AUTO_INCREMENT = ' . ($maxTokenIdBefore + 1));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            ChatTestSnapshot::restore($snapshot, 'register_test:snapshot', 'register-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function login_page_has_registration_link_and_registration_form_renders(): void
    {
        $this->withDatabaseRollback(function (): void {
            $loginResponse = $this->get(route('login'));
            $loginResponse->assertOk();
            $loginResponse->assertSee(route('registration'), false);
            $loginResponse->assertSee('Зарегистрироваться');

            $registerResponse = $this->get(route('registration'));
            $registerResponse->assertOk();
            $registerResponse->assertSee(route('registration.store'), false);
            $registerResponse->assertSee('name="first_name"', false);
            $registerResponse->assertSee('name="last_name"', false);
            $registerResponse->assertSee('name="email"', false);
            $registerResponse->assertSee('name="phone"', false);
            $registerResponse->assertSee('name="password"', false);
            $registerResponse->assertSee('name="password_confirmation"', false);
        });
    }

    #[Test]
    public function registration_inserts_user_in_database_and_assigns_user_role(): void
    {
        $this->withDatabaseRollback(function (): void {
            $suffix = uniqid();
            $fakeEmail = "register_user_{$suffix}@example.test";
            $fakePassword = 'RegisterPass123';

            $response = $this->post(route('registration.store'), [
                'first_name' => 'Алексей',
                'last_name' => 'Новичков',
                'email' => $fakeEmail,
                'phone' => '+7 (777) 111-22-33',
                'password' => $fakePassword,
                'password_confirmation' => $fakePassword,
            ]);

            $response->assertRedirect(route('admin_index'));
            $response->assertSessionHasNoErrors();

            $created = User::where('email', $fakeEmail)->first();
            $this->assertNotNull($created, 'Зарегистрированный пользователь должен появиться в таблице users');
            $this->assertSame('Алексей', $created->first_name);
            $this->assertSame('Новичков', $created->last_name);
            $this->assertSame('77771112233', (string) $created->phone);
            $this->assertSame(0, (int) $created->blocked);
            $this->assertTrue(Hash::check($fakePassword, $created->password));
            $this->assertTrue(
                $created->hasRole('user'),
                'Сразу после регистрации пользователю должна присваиваться роль user'
            );
            $this->assertSame(['user'], $created->getRoleNames()->all());
        });
    }
}
