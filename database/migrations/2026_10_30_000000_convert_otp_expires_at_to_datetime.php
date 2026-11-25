<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('otp_challenges') || ! Schema::hasColumn('otp_challenges', 'expires_at')) {
            throw new RuntimeException('La columna de expiración OTP no existe; ejecute primero su migración de creación.');
        }

        $column = collect(Schema::getColumns('otp_challenges'))
            ->firstWhere('name', 'expires_at');
        $type = strtolower((string) ($column['type_name'] ?? ''));

        if ($type === 'datetime') {
            return;
        }

        if ($type !== 'timestamp') {
            throw new RuntimeException(
                'Tipo inesperado para otp_challenges.expires_at: '.($type !== '' ? $type : 'desconocido').'. '.
                'La conversión se cancela sin modificar el esquema.',
            );
        }

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::table('otp_challenges', function (Blueprint $table): void {
            $table->dateTime('expires_at')->change();
        });
    }

    public function down(): void
    {
        throw new LogicException('La conversión de expires_at a DATETIME es una corrección permanente.');
    }
};
