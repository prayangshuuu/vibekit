<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditService;
use App\Support\PublicDemo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class ProvisionAdminCommand extends Command
{
    protected $signature = 'vibekit:provision-admin
                            {--email= : Email address for the initial admin}
                            {--name=Admin : Display name for the initial admin}
                            {--password= : Password (will prompt if omitted)}';

    protected $description = 'One-time restricted operator command to provision the initial admin account';

    public function handle(AuditService $audit): int
    {
        $email = $this->option('email');
        if (! is_string($email) || trim($email) === '') {
            $email = (string) $this->ask('Initial admin email');
        }
        $normalizedEmail = User::normalizeEmail($email);

        $name = (string) $this->option('name');
        $password = $this->option('password');
        if (! is_string($password) || $password === '') {
            $password = (string) $this->secret('Initial admin password (min 12 chars)');
        }

        $validator = Validator::make([
            'email' => $normalizedEmail,
            'name' => $name,
            'password' => $password,
        ], [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:12'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $provisioned = DB::transaction(function () use ($normalizedEmail, $name, $password, $audit): ?User {
            $existingAdmin = User::query()
                ->where('role', UserRole::Admin->value)
                ->where('status', 'active')
                ->whereNull('deleted_at')
                // Anyone can create the public demo admin, so it must not lock the owner out.
                ->when(PublicDemo::isEnabled(), fn ($query) => $query->where('email_normalized', '!=', config('vibekit.demo.admin_email')))
                ->lockForUpdate()
                ->exists();

            if ($existingAdmin) {
                $audit->record(
                    action: 'admin.provision_denied',
                    outcome: 'denied',
                    reason: 'Initial active admin already exists.',
                    metadata: ['email' => $normalizedEmail],
                );

                return null;
            }

            $user = User::query()->updateOrCreate(
                ['email_normalized' => $normalizedEmail],
                [
                    'name' => trim($name),
                    'email' => $normalizedEmail,
                    'password' => Hash::make($password),
                    'role' => UserRole::Admin->value,
                    'status' => 'active',
                    'email_verified_at' => now(),
                ],
            );

            $user->increment('auth_revision');

            $audit->record(
                action: 'admin.provisioned',
                outcome: 'success',
                subjectType: 'user',
                subjectId: (string) $user->id,
                reason: 'Initial operator bootstrap.',
                metadata: ['email' => $normalizedEmail],
            );

            return $user;
        });

        if (! $provisioned instanceof User) {
            $this->error('An active admin already exists. Initial provisioning is restricted to one-time bootstrap.');

            return self::FAILURE;
        }

        $this->info("Initial admin provisioned ({$provisioned->email}). Panel access remains locked until TOTP enrollment (Prompt 7).");

        return self::SUCCESS;
    }
}
