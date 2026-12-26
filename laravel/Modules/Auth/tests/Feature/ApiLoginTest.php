<?php

namespace Modules\Auth\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApiLoginTest extends TestCase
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

            DB::statement('ALTER TABLE users AUTO_INCREMENT = '.($maxUserIdBefore + 1));
            DB::statement('ALTER TABLE personal_access_tokens AUTO_INCREMENT = '.($maxTokenIdBefore + 1));
            ChatTestSnapshot::restore($snapshot, 'api_login_test:snapshot', 'api-login-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    private function createTestUser(string $password = 'SecretPass123'): User
    {
        $suffix = uniqid();

        return User::create([
            'first_name' => 'Тест',
            'last_name' => 'Апи',
            'email' => "api_login_{$suffix}@example.test",
            'phone' => '77770001122',
            'blocked' => 0,
            'password' => $password,
        ]);
    }

    #[Test]
    public function login_passes_validation_with_valid_payload_without_device_name(): void
    {
        $this->withDatabaseRollback(function (): void {
            $password = 'SecretPass123';
            $user = $this->createTestUser($password);

            $response = $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => $password,
            ]);

            $this->assertNotSame(422, $response->getStatusCode());
            $response->assertJsonMissingPath('errors');
            $response->assertOk();
        });
    }

    #[Test]
    public function login_fails_validation_and_returns_422_json_errors(): void
    {
        $this->withDatabaseRollback(function (): void {
            $emptyResponse = $this->postJson('/api/login', []);

            $emptyResponse->assertStatus(422)
                ->assertJsonStructure([
                    'message',
                    'errors' => ['email', 'password'],
                ])
                ->assertJsonPath('errors.email.0', 'поле email обязательно к заполнению')
                ->assertJsonPath('errors.password.0', 'поле пароль обязательно к заполнению');

            $invalidResponse = $this->post('/api/login', [
                'email' => 'not-an-email',
                'password' => '123',
            ]);

            $invalidResponse->assertStatus(422)
                ->assertJsonStructure([
                    'message',
                    'errors' => ['email', 'password'],
                ])
                ->assertJsonPath('errors.email.0', 'Не правильный email')
                ->assertJsonPath('errors.password.0', 'пароль не менее 8 символов');
        });
    }

    #[Test]
    public function login_returns_user_and_token_when_credentials_are_valid(): void
    {
        $this->withDatabaseRollback(function (): void {
            $password = 'SecretPass123';
            $user = $this->createTestUser($password);

            $response = $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => $password,
            ]);

            $response->assertOk()
                ->assertJsonStructure([
                    'user' => ['id', 'email', 'first_name', 'last_name', 'roles', 'permissions'],
                    'token',
                ])
                ->assertJsonPath('user.id', $user->id)
                ->assertJsonPath('user.email', $user->email);

            $this->assertIsArray($response->json('user.roles'));
            $this->assertIsArray($response->json('user.permissions'));

            $token = $response->json('token');
            $this->assertIsString($token);
            $this->assertNotEmpty($token);

            $meResponse = $this->withHeader('Authorization', 'Bearer '.$token)
                ->getJson('/api/user');

            $meResponse->assertOk()
                ->assertJsonStructure(['id', 'email', 'first_name', 'last_name', 'roles', 'permissions'])
                ->assertJsonPath('id', $user->id)
                ->assertJsonPath('email', $user->email);
        });
    }

    #[Test]
    public function login_and_user_endpoint_return_roles_and_permissions(): void
    {
        $this->withDatabaseRollback(function (): void {
            $password = 'SecretPass123';
            $regularUser = $this->createTestUser($password);
            $regularUser->assignRole('user');

            $userLogin = $this->postJson('/api/login', [
                'email' => $regularUser->email,
                'password' => $password,
            ]);

            $userLogin->assertOk()
                ->assertJsonPath('user.roles', ['user'])
                ->assertJsonPath('user.permissions.advert', [
                    'view_advert',
                    'create_advert',
                    'update_advert',
                    'delete_advert',
                ])
                ->assertJsonPath('user.permissions.profile', [
                    'view_profile',
                    'update_profile',
                ])
                ->assertJsonMissingPath('user.permissions.role');

            $userMe = $this->withHeader('Authorization', 'Bearer '.$userLogin->json('token'))
                ->getJson('/api/user');

            $userMe->assertOk()
                ->assertJsonPath('roles', ['user'])
                ->assertJsonPath('permissions.profile', [
                    'view_profile',
                    'update_profile',
                ]);

            $adminUser = $this->createTestUser($password);
            $adminUser->assignRole('admin');

            $adminLogin = $this->postJson('/api/login', [
                'email' => $adminUser->email,
                'password' => $password,
            ]);

            $adminLogin->assertOk()
                ->assertJsonPath('user.roles', ['admin'])
                ->assertJsonPath('user.permissions.advert', [
                    'view_advert',
                    'create_advert',
                    'update_advert',
                    'delete_advert',
                ])
                ->assertJsonPath('user.permissions.profile', [
                    'view_profile',
                    'update_profile',
                ]);
            $this->assertContains('view_role', $adminLogin->json('user.permissions.role'));
            $this->assertContains('create_role', $adminLogin->json('user.permissions.role'));
        });
    }

    #[Test]
    public function login_returns_401_unauthorized_when_credentials_are_invalid(): void
    {
        $this->withDatabaseRollback(function (): void {
            $user = $this->createTestUser('SecretPass123');

            $wrongPasswordResponse = $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'WrongPass123',
            ]);

            $wrongPasswordResponse->assertStatus(401)
                ->assertExactJson(['message' => 'Unauthorized']);

            $unknownEmailResponse = $this->postJson('/api/login', [
                'email' => 'nonexistent_user@example.test',
                'password' => 'SecretPass123',
            ]);

            $unknownEmailResponse->assertStatus(401)
                ->assertExactJson(['message' => 'Unauthorized']);
        });
    }
}
