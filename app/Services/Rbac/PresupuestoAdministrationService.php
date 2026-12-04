<?php

namespace App\Services\Rbac;

use App\Models\Presupuesto;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PresupuestoAdministrationService
{
    public const DEFAULT_IVA_RATE = 0.19;

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, array<string, mixed>>  $items
     */
    public function createPresupuesto(User $actor, array $payload, array $items): Presupuesto
    {
        return DB::transaction(function () use ($actor, $payload, $items): Presupuesto {
            $computed = $this->calculateTotals(
                items: $items,
                globalDiscountPercent: (float) ($payload['descuento'] ?? 0),
                ivaRate: isset($payload['iva_rate']) ? (float) $payload['iva_rate'] : self::DEFAULT_IVA_RATE,
            );

            $presupuesto = Presupuesto::create([
                'nombre' => $payload['nombre'],
                'vigencia' => $payload['vigencia'] ?? null,
                'formaPago' => $payload['formaPago'] ?? 'N',
                'cantidadCuotas' => (int) ($payload['cantidadCuotas'] ?? 0),
                'descuento' => (float) ($payload['descuento'] ?? 0),
                'subtotal' => $computed['subtotal'],
                'valorDescuento' => $computed['valor_descuento'],
                'iva' => $computed['iva'],
                'total' => $computed['total'],
                'representante' => $payload['representante'] ?? $actor->name,
                'observacion' => $payload['observacion'] ?? null,
                'idEstado' => (int) ($payload['idEstado'] ?? 1),
                'idEmpresa' => (int) $payload['idEmpresa'],
                'idPresupuestoPrincipal' => isset($payload['idPresupuestoPrincipal'])
                    ? (int) $payload['idPresupuestoPrincipal']
                    : null,
                'correo' => $payload['correo'] ?? null,
                'crea_proyecto' => isset($payload['crea_proyecto']) ? (int) $payload['crea_proyecto'] : 0,
                'nombre_proyecto' => $payload['nombre_proyecto'] ?? null,
            ]);

            if (empty($presupuesto->idPresupuestoPrincipal)) {
                $presupuesto->update(['idPresupuestoPrincipal' => $presupuesto->id]);
            }

            foreach ($computed['items'] as $item) {
                $presupuesto->grupos()->create($item);
            }

            // Aquí puedes enganchar tu registro de auditoría del módulo de presupuestos
            return $presupuesto->fresh(['grupos', 'company']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, array<string, mixed>>  $items
     */
    public function updatePresupuesto(User $actor, Presupuesto $presupuesto, array $payload, array $items): Presupuesto
    {
        return DB::transaction(function () use ($actor, $presupuesto, $payload, $items): Presupuesto {
            $computed = $this->calculateTotals(
                items: $items,
                globalDiscountPercent: (float) ($payload['descuento'] ?? $presupuesto->descuento ?? 0),
                ivaRate: isset($payload['iva_rate']) ? (float) $payload['iva_rate'] : self::DEFAULT_IVA_RATE,
            );

            $presupuesto->update([
                'nombre' => $payload['nombre'] ?? $presupuesto->nombre,
                'vigencia' => $payload['vigencia'] ?? $presupuesto->vigencia,
                'formaPago' => $payload['formaPago'] ?? $presupuesto->formaPago,
                'cantidadCuotas' => array_key_exists('cantidadCuotas', $payload)
                    ? (int) $payload['cantidadCuotas']
                    : $presupuesto->cantidadCuotas,
                'descuento' => (float) ($payload['descuento'] ?? $presupuesto->descuento ?? 0),
                'subtotal' => $computed['subtotal'],
                'valorDescuento' => $computed['valor_descuento'],
                'iva' => $computed['iva'],
                'total' => $computed['total'],
                'representante' => $payload['representante'] ?? $presupuesto->representante,
                'observacion' => $payload['observacion'] ?? $presupuesto->observacion,
                'idEstado' => isset($payload['idEstado']) ? (int) $payload['idEstado'] : $presupuesto->idEstado,
                'idEmpresa' => isset($payload['idEmpresa']) ? (int) $payload['idEmpresa'] : $presupuesto->idEmpresa,
                'correo' => $payload['correo'] ?? $presupuesto->correo,
                'crea_proyecto' => isset($payload['crea_proyecto'])
                    ? (int) $payload['crea_proyecto']
                    : $presupuesto->crea_proyecto,
                'nombre_proyecto' => $payload['nombre_proyecto'] ?? $presupuesto->nombre_proyecto,
            ]);

            $presupuesto->grupos()->delete();

            foreach ($computed['items'] as $item) {
                $presupuesto->grupos()->create($item);
            }

            // Aquí puedes enganchar tu registro de auditoría de actualización
            return $presupuesto->fresh(['grupos', 'company']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     subtotal: float,
     *     valor_descuento: float,
     *     iva: float,
     *     total: float
     * }
     */
    public function calculateTotals(array $items, float $globalDiscountPercent = 0.0, float $ivaRate = self::DEFAULT_IVA_RATE): array
    {
        $normalizedItems = [];
        $subtotal = 0.0;

        foreach ($items as $item) {
            $cantidad = (float) ($item['cantidad'] ?? 0);
            $valorUnitario = (float) ($item['valor_unitario'] ?? 0);
            $itemDiscountPercent = (float) ($item['porcentajeDescuento'] ?? $item['descuento'] ?? 0);

            $grossLine = $cantidad * $valorUnitario;
            $itemDiscountValue = round($grossLine * ($itemDiscountPercent / 100), 2);
            $lineTotal = max(0.0, round($grossLine - $itemDiscountValue, 2));

            $subtotal += $lineTotal;

            $normalizedItems[] = [
                'creditos' => (float) ($item['creditos'] ?? 0),
                'cantidad' => $cantidad,
                'porcentajeDescuento' => $itemDiscountPercent,
                'valor_unitario' => $valorUnitario,
                'valor_descuento' => $itemDiscountValue,
                'valor_total' => $lineTotal,
                'idGrupo' => (int) ($item['idGrupo'] ?? 0),
                'tipo_presupuesto' => (string) ($item['tipo_presupuesto'] ?? 'U'),
                'descuento' => (float) ($item['descuento'] ?? $itemDiscountPercent),
                'cantidad_meses' => isset($item['cantidad_meses']) ? (int) $item['cantidad_meses'] : null,
                'observacion_edit' => $item['observacion_edit'] ?? null,
            ];
        }

        $subtotal = round($subtotal, 2);
        $valorDescuento = round($subtotal * ($globalDiscountPercent / 100), 2);
        $baseImponible = max(0.0, round($subtotal - $valorDescuento, 2));
        $iva = round($baseImponible * $ivaRate, 2);
        $total = round($baseImponible + $iva, 2);

        return [
            'items' => $normalizedItems,
            'subtotal' => $subtotal,
            'valor_descuento' => $valorDescuento,
            'iva' => $iva,
            'total' => $total,
        ];
    }
}