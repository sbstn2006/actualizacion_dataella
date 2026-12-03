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
use Illuminate\Support\Str;

#[Description('Assign the first Root role to an explicitly identified active DATAella employee.')]
class BootstrapRootCommand extends Command
{
    protected $signature = 'rbac:bootstrap-root
        {email : Email of the existing active account to bootstrap}
        {operator : Authorized operator identifier for the audit trail}
        {--confirm : Explicitly confirm this one-time Root bootstrap}';

    public function handle(): int
    {
        if (! $this->option('confirm')) {
            $this->error('Debes confirmar explícitamente la inicialización con --confirm.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->argument('email')));
        $operator = trim((string) $this->argument('operator'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $operator === '') {
            $this->error('Indica un correo válido y un identificador de operador no vacío.');

            return self::FAILURE;
        }

        $failure = DB::transaction(function () use ($email, $operator): ?string {
            $rootRole = Role::query()
                ->where('code', RoleCode::Root->value)
                ->lockForUpdate()
                ->first();

            if (! $rootRole || $rootRole->status !== RecordStatus::Active) {
                return 'El rol Root no existe o está inactivo. Ejecuta primero el seeder RBAC.';
            }

            if (User::query()->where('role_id', $rootRole->getKey())->exists()) {
                return 'Root ya está inicializado; no se modificó ningún usuario.';
            }

            $user = User::query()
                ->where('email_scope', 0)
                ->where('email_normalized', $email)
                ->whereNull('company_id')
                ->where(function ($query): void {
                    $query->whereNull('identity_type')
                        ->orWhere('identity_type', IdentityType::DataellaEmployee->value);
                })
                ->lockForUpdate()
                ->first();

            if (! $user) {
                return 'No existe una cuenta con ese correo.';
            }

            if (! $user->isActive()) {
                return 'La cuenta seleccionada está inactiva.';
            }

            if ($user->role_id !== null) {
                return 'La cuenta seleccionada ya tiene un rol asignado.';
            }

            if ($user->company_id !== null) {
                return 'La cuenta seleccionada está asociada a una empresa y no puede inicializarse como Root.';
            }

            if ($user->identity_type !== null
                && $user->identity_type !== IdentityType::DataellaEmployee) {
                return 'La cuenta seleccionada ya está clasificada como una identidad no interna.';
            }

            $user->identity_type = IdentityType::DataellaEmployee;
            $user->role()->associate($rootRole);
            $user->save();

            UserAdministrationAudit::query()->create([
                'actor_identifier' => $operator,
                'target_user_id' => $user->getKey(),
                'action' => UserAdministrationAuditAction::RootBootstrapped,
                'new_role_id' => $rootRole->getKey(),
                'new_identity_type' => IdentityType::DataellaEmployee->value,
                'result' => UserAdministrationAuditResult::Succeeded,
                'reason' => 'first_root_bootstrapped',
            ]);

            return null;
        });

        if ($failure !== null) {
            $this->error($failure);

            return self::FAILURE;
        }

        $this->info('Root fue inicializado y el cambio quedó auditado.');

        return self::SUCCESS;
    }
}
