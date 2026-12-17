<?php

namespace App\Console\Commands;

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\UserAdministrationAuditAction;
use App\Enums\UserAdministrationAuditResult;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAdministrationAudit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Description('Create the first active DATAella employee and assign the Root role once.')]
class ProvisionRootCommand extends Command
{
    protected $signature = 'rbac:provision-root
        {--confirm : Explicitly confirm this one-time Root provisioning}';

    public function handle(): int
    {
        if (! $this->option('confirm')) {
            $this->error('Debes confirmar explícitamente la inicialización con --confirm.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Este comando requiere una terminal interactiva para solicitar la contraseña de forma segura.');

            return self::FAILURE;
        }

        $rootRole = Role::query()
            ->where('code', RoleCode::Root->value)
            ->where('status', RecordStatus::Active->value)
            ->first();

        if (! $rootRole) {
            $this->error('El rol Root no existe o está inactivo. Ejecuta primero el seeder RBAC.');

            return self::FAILURE;
        }

        if (User::query()->where('role_id', $rootRole->getKey())->exists()) {
            $this->error('Root ya está inicializado; no se creó ningún usuario.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nombre de la primera persona administradora'));
        $email = Str::lower(trim((string) $this->ask('Correo de la cuenta interna')));
        $operator = trim((string) $this->ask('Identificador de la persona operadora'));

        $validator = Validator::make(
            compact('name', 'email', 'operator'),
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email:rfc', 'max:255'],
                'operator' => ['required', 'string', 'max:255'],
            ],
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $password = $this->secret('Contraseña inicial (mínimo 12 caracteres)', false);
        $passwordConfirmation = $this->secret('Confirma la contraseña inicial', false);

        if (! is_string($password) || mb_strlen($password) < 12) {
            $this->error('La contraseña debe tener al menos 12 caracteres.');

            return self::FAILURE;
        }

        if (! is_string($passwordConfirmation) || ! hash_equals($password, $passwordConfirmation)) {
            $this->error('Las contraseñas no coinciden.');

            return self::FAILURE;
        }

        $result = DB::transaction(function () use ($name, $email, $operator, $password): ?string {
            $rootRole = Role::query()
                ->where('code', RoleCode::Root->value)
                ->where('status', RecordStatus::Active->value)
                ->lockForUpdate()
                ->first();

            if (! $rootRole) {
                return 'El rol Root no existe o está inactivo. Ejecuta primero el seeder RBAC.';
            }

            if (User::query()->where('role_id', $rootRole->getKey())->exists()) {
                return 'Root ya está inicializado; no se creó ningún usuario.';
            }

            if (User::query()
                ->where('email_scope', 0)
                ->where('email_normalized', $email)
                ->exists()) {
                return 'Ya existe una cuenta DATAella con ese correo.';
            }

            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'idEstado' => User::ACTIVE_STATE_ID,
                'identity_type' => IdentityType::DataellaEmployee,
                'company_id' => null,
                'role_id' => $rootRole->getKey(),
            ])->save();

            UserAdministrationAudit::query()->create([
                'actor_identifier' => $operator,
                'target_user_id' => $user->getKey(),
                'action' => UserAdministrationAuditAction::RootBootstrapped,
                'new_role_id' => $rootRole->getKey(),
                'new_identity_type' => IdentityType::DataellaEmployee->value,
                'result' => UserAdministrationAuditResult::Succeeded,
                'reason' => 'first_root_provisioned',
            ]);

            return null;
        });

        if ($result !== null) {
            $this->error($result);

            return self::FAILURE;
        }

        $this->info('La primera cuenta Root fue creada y el cambio quedó auditado.');

        return self::SUCCESS;
    }
}
