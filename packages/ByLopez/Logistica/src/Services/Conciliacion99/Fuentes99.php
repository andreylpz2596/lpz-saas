<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Análisis (solo lectura) y registro idempotente de los archivos de 99 Envíos que cargan los tipos de Cargues (doc 21 §4):
 * extracto, cartera completa e historial de retiros. Los tipos de Cargues solo DELEGAN aquí: la regla vive en Logística.
 *
 * Identidad sin identificador externo estable: huella de los campos del hecho + ORDINAL (n-ésima línea idéntica dentro del archivo).
 * Así un archivo repetido o superpuesto no duplica, y dos líneas legítimamente iguales en el mismo archivo se conservan las dos.
 * Riesgo documentado: si 99 corrige el importe o la fecha de un movimiento ya cargado, aparece como movimiento NUEVO (no se adivina).
 */
class Fuentes99
{
    /**
     * Intentos por fila. Dos cargas del MISMO archivo a la vez bloquean el mismo hueco del índice único (guía o huella aún inexistente) y
     * MariaDB aborta una por interbloqueo (1213); al reintentar, esa fila ya está registrada y queda «sin cambio». Sin reintento la fila
     * quedaba rechazada con «Error de base de datos» aunque no hubiera nada que corregir (Log28 C99-K06).
     */
    public const INTENTOS_FILA = 3;

    /** Registra UNA fila del cargue en su propia transacción, reintentando un interbloqueo. */
    public function enTransaccionDeFila(Closure $registrar): mixed
    {
        return DB::transaction($registrar, self::INTENTOS_FILA);
    }

    public function sucursalPorDefecto(): ?string
    {
        $s = trim((string) config('logistica.conciliacion_99.sucursal'));

        return $s === '' ? null : $s;
    }

    // ------------------------------------------------------------------------------------------------------------------------------
    // Extracto
    // ------------------------------------------------------------------------------------------------------------------------------

    /**
     * @param  array<int, array<string,mixed>>  $filas  id => valores (fecha, tipo, concepto, numero_guia, valor[, sucursal])
     * @return array<int, array<string,mixed>> id => derivados
     */
    public function analizarExtracto(array $filas, ?string $sucursalArchivo): array
    {
        $out = [];
        $vistos = [];

        foreach ($filas as $id => $v) {
            $sucursal = Formato99::texto($v['sucursal'] ?? null, 40) ?? $sucursalArchivo ?? $this->sucursalPorDefecto();
            $fecha = Formato99::fecha($v['fecha'] ?? null);
            $tipo = Formato99::tipoMovimiento(Formato99::texto($v['tipo'] ?? null, 30));
            $concepto = Formato99::texto($v['concepto'] ?? null, 120);
            $centavos = Formato99::centavos($v['valor'] ?? null);
            $guia = Formato99::guia($v['numero_guia'] ?? null);
            $d = ['sucursal_norm' => $sucursal, 'fecha_norm' => $fecha?->format('Y-m-d H:i:s'), 'tipo_norm' => $tipo, 'concepto_norm' => Formato99::concepto($concepto),
                'guia_norm' => $guia, 'importe_norm' => Formato99::decimal($centavos === null ? null : abs($centavos)), 'ordinal' => null, 'huella' => null,
                'fila_plan' => null, 'bloqueo_codigo' => null, 'bloqueo_mensaje' => null];

            $bloqueo = match (true) {
                $fecha === null && $tipo === null && $centavos !== null => ['FILA_DE_TOTALES', 'Fila sin fecha ni tipo (pie de totales del archivo). No es un movimiento.'],
                $sucursal === null => ['SUCURSAL_DESCONOCIDA', 'No se pudo saber la sucursal: el archivo no la trae, su nombre no la indica y no hay sucursal configurada.'],
                $fecha === null => ['FECHA_INVALIDA', 'La fecha del movimiento no se pudo leer.'],
                $tipo === null => ['TIPO_INVALIDO', 'El tipo debe ser Entrada o Salida.'],
                $concepto === null => ['CONCEPTO_VACIO', 'El movimiento no tiene concepto.'],
                $centavos === null || $centavos === 0 => ['IMPORTE_INVALIDO', 'El valor del movimiento no se pudo leer o es cero.'],
                default => null,
            };

            if ($bloqueo !== null) {
                [$d['bloqueo_codigo'], $d['bloqueo_mensaje']] = $bloqueo;
                $out[$id] = $d;

                continue;
            }

            $base = implode('|', [Formato99::PROVEEDOR, $sucursal, $d['fecha_norm'], $tipo, Formato99::minusculas($concepto), $guia ?? '', $d['importe_norm']]);
            $d['ordinal'] = $vistos[$base] = ($vistos[$base] ?? 0) + 1;
            $d['huella'] = hash('sha256', $base.'|'.$d['ordinal']);
            $out[$id] = $d;
        }

        $existentes = $this->existentes('bylopez_lg_99_movimientos', array_filter(array_column($out, 'huella')));

        foreach ($out as $id => $d) {
            if ($d['huella'] !== null) {
                $out[$id]['fila_plan'] = isset($existentes[$d['huella']]) ? 'sin_cambio' : 'insertar';
            }
        }

        return $out;
    }

    /** @return 'aplicada'|'sin_cambio' */
    public function registrarMovimiento(object $f, int $cargaId): string
    {
        $n = DB::table('bylopez_lg_99_movimientos')->insertOrIgnore([
            'proveedor' => Formato99::PROVEEDOR, 'sucursal' => $f->sucursal_norm, 'fecha' => $f->fecha_norm, 'tipo' => $f->tipo_norm,
            'concepto' => mb_substr((string) $f->concepto, 0, 120), 'concepto_norm' => $f->concepto_norm, 'numero_guia' => $f->guia_norm,
            'importe' => $f->importe_norm, 'ordinal' => (int) $f->ordinal, 'huella' => $f->huella, 'primera_carga_id' => $cargaId,
            'ultima_carga_id' => $cargaId, 'fila_origen' => (int) $f->cg_fila_origen, 'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($n === 0) {
            DB::table('bylopez_lg_99_movimientos')->where('huella', $f->huella)->update(['ultima_carga_id' => $cargaId, 'updated_at' => now()]);

            return 'sin_cambio';
        }

        return 'aplicada';
    }

    // ------------------------------------------------------------------------------------------------------------------------------
    // Cartera completa
    // ------------------------------------------------------------------------------------------------------------------------------

    /**
     * @param  array<int, array<string,mixed>>  $filas  id => valores (sucursal, numero_guia, valor_comercial, flete, consignado, fecha_consignacion, estado_pago)
     * @return array<int, array<string,mixed>>
     */
    public function analizarCartera(array $filas): array
    {
        $out = [];
        $porGuia = [];

        foreach ($filas as $id => $v) {
            $sucursal = Formato99::texto($v['sucursal'] ?? null, 40) ?? $this->sucursalPorDefecto();
            $guia = Formato99::guia($v['numero_guia'] ?? null);
            $estado = Formato99::texto($v['estado_pago'] ?? null, 60);
            $vc = Formato99::centavos($v['valor_comercial'] ?? null);
            $flete = Formato99::centavos($v['flete'] ?? null);
            $cons = Formato99::centavos($v['consignado'] ?? null);
            $fecha = Formato99::fecha($v['fecha_consignacion'] ?? null);
            $d = ['sucursal_norm' => $sucursal, 'guia_norm' => $guia, 'estado_pago_norm' => Formato99::estadoPago($estado), 'vc_norm' => Formato99::decimal($vc),
                'flete_norm' => Formato99::decimal($flete), 'consignado_norm' => Formato99::decimal($cons), 'fecha_norm' => $fecha?->format('Y-m-d H:i:s'),
                'huella_fuente' => null, 'fila_plan' => null, 'bloqueo_codigo' => null, 'bloqueo_mensaje' => null];

            $bloqueo = match (true) {
                $guia === null => ['GUIA_VACIA', 'La fila no trae número de guía (puede ser el pie de totales).'],
                $sucursal === null => ['SUCURSAL_DESCONOCIDA', 'La fila no trae sucursal y no hay sucursal configurada.'],
                $estado === null => ['ESTADO_PAGO_VACIO', 'La fila no trae estado de pago.'],
                default => null,
            };

            if ($bloqueo !== null) {
                [$d['bloqueo_codigo'], $d['bloqueo_mensaje']] = $bloqueo;
            } else {
                // La huella incluye la interpretación normalizada: si se corrige una regla, la fila cuenta como cambio y se reprocesa.
                $d['huella_fuente'] = hash('sha256', implode('|', [$sucursal, $guia, Formato99::minusculas($estado), $d['estado_pago_norm'], $d['vc_norm'], $d['flete_norm'], $d['consignado_norm'], $d['fecha_norm']]));
                $porGuia[$sucursal.'|'.$guia][] = $id;
            }

            $out[$id] = $d;
        }

        // Una guía repetida en el mismo archivo con datos distintos es una contradicción: no se elige ninguna.
        foreach ($porGuia as $ids) {
            if (count($ids) > 1 && count(array_unique(array_map(fn ($i) => $out[$i]['huella_fuente'], $ids))) > 1) {
                foreach ($ids as $i) {
                    $out[$i]['bloqueo_codigo'] = 'GUIA_REPETIDA_CONTRADICTORIA';
                    $out[$i]['bloqueo_mensaje'] = 'La guía aparece varias veces en el archivo con datos distintos. No se tomó ninguna.';
                }
            }
        }

        $previas = DB::table('bylopez_lg_99_cartera')->where('proveedor', Formato99::PROVEEDOR)
            ->whereIn('numero_guia', array_values(array_unique(array_filter(array_column($out, 'guia_norm')))) ?: ['-'])
            ->get(['sucursal', 'numero_guia', 'huella_fuente'])->keyBy(fn ($r) => $r->sucursal.'|'.$r->numero_guia);

        foreach ($out as $id => $d) {
            if ($d['bloqueo_codigo'] === null) {
                $p = $previas->get($d['sucursal_norm'].'|'.$d['guia_norm']);
                $out[$id]['fila_plan'] = $p === null ? 'insertar' : ($p->huella_fuente === $d['huella_fuente'] ? 'sin_cambio' : 'actualizar');
            }
        }

        return $out;
    }

    /** Inserta o actualiza la fila de la cartera (solo los datos del proveedor; el vínculo y la propuesta los calcula el clasificador). */
    public function registrarCartera(object $f, int $cargaId): array
    {
        $clave = ['proveedor' => Formato99::PROVEEDOR, 'sucursal' => $f->sucursal_norm, 'numero_guia' => $f->guia_norm];
        $previa = DB::table('bylopez_lg_99_cartera')->where($clave)->lockForUpdate()->first(['id', 'huella_fuente']);
        $datos = [
            'estado_pago' => mb_substr((string) $f->estado_pago, 0, 60), 'estado_pago_norm' => $f->estado_pago_norm, 'valor_comercial' => $f->vc_norm,
            'flete' => $f->flete_norm, 'consignado' => $f->consignado_norm, 'fecha_consignacion' => $f->fecha_norm, 'huella_fuente' => $f->huella_fuente,
            'ultima_carga_id' => $cargaId, 'fila_origen' => (int) $f->cg_fila_origen, 'updated_at' => now(),
        ];

        if ($previa === null) {
            $id = DB::table('bylopez_lg_99_cartera')->insertGetId($clave + $datos + ['created_at' => now()]);

            return ['id' => (int) $id, 'estado' => 'aplicada'];
        }

        if ($previa->huella_fuente === $f->huella_fuente) {
            // Los datos del proveedor no cambiaron, pero la normalización se recalcula (una regla corregida se aplica a lo ya cargado).
            DB::table('bylopez_lg_99_cartera')->where('id', $previa->id)->update(['ultima_carga_id' => $cargaId, 'estado_pago_norm' => $f->estado_pago_norm]);

            return ['id' => (int) $previa->id, 'estado' => 'sin_cambio'];
        }

        DB::table('bylopez_lg_99_cartera')->where('id', $previa->id)->update($datos);

        return ['id' => (int) $previa->id, 'estado' => 'aplicada'];
    }

    // ------------------------------------------------------------------------------------------------------------------------------
    // Retiros
    // ------------------------------------------------------------------------------------------------------------------------------

    /**
     * @param  array<int, array<string,mixed>>  $filas  id => valores (fecha_solicitud, valor_solicitado, estado[, id_externo, fecha_proceso, comision, neto, referencia, cuenta])
     * @return array<int, array<string,mixed>>
     */
    public function analizarRetiros(array $filas, ?string $sucursalArchivo): array
    {
        $out = [];
        $vistos = [];

        foreach ($filas as $id => $v) {
            $sucursal = Formato99::texto($v['sucursal'] ?? null, 40) ?? $sucursalArchivo ?? $this->sucursalPorDefecto();
            $fecha = Formato99::fecha($v['fecha_solicitud'] ?? null);
            $solicitado = Formato99::centavos($v['valor_solicitado'] ?? null);
            $comision = Formato99::centavos($v['comision'] ?? null) ?? 0;
            $neto = Formato99::centavos($v['neto'] ?? null) ?? ($solicitado === null ? null : $solicitado - $comision);
            $estado = Formato99::texto($v['estado'] ?? null, 60);
            $externo = Formato99::texto($v['id_externo'] ?? null, 60);
            $cuenta = Formato99::texto($v['cuenta'] ?? null, 60);
            $d = ['sucursal_norm' => $sucursal, 'fecha_norm' => $fecha?->format('Y-m-d H:i:s'), 'fecha_proceso_norm' => Formato99::fecha($v['fecha_proceso'] ?? null)?->format('Y-m-d H:i:s'),
                'solicitado_norm' => Formato99::decimal($solicitado), 'comision_norm' => Formato99::decimal($comision), 'neto_norm' => Formato99::decimal($neto),
                'estado_norm' => Formato99::estadoRetiro($estado), 'externo_norm' => $externo,
                // Cuenta destino: solo los 4 últimos dígitos (nunca la cuenta completa).
                'cuenta_mask' => $cuenta === null ? null : '****'.substr(preg_replace('/\D/', '', $cuenta), -4),
                'huella' => null, 'fila_plan' => null, 'bloqueo_codigo' => null, 'bloqueo_mensaje' => null];

            $bloqueo = match (true) {
                $fecha === null && $solicitado !== null && $estado === null => ['FILA_DE_TOTALES', 'Fila sin fecha ni estado (pie de totales). No es un retiro.'],
                $sucursal === null => ['SUCURSAL_DESCONOCIDA', 'No hay sucursal en el archivo ni configurada.'],
                $fecha === null => ['FECHA_INVALIDA', 'La fecha de solicitud no se pudo leer.'],
                $solicitado === null || $solicitado <= 0 => ['IMPORTE_INVALIDO', 'El valor solicitado no se pudo leer o no es positivo.'],
                $estado === null => ['ESTADO_VACIO', 'El retiro no trae estado.'],
                $neto === null || $neto < 0 => ['NETO_INVALIDO', 'La comisión supera el valor solicitado.'],
                default => null,
            };

            if ($bloqueo !== null) {
                [$d['bloqueo_codigo'], $d['bloqueo_mensaje']] = $bloqueo;
                $out[$id] = $d;

                continue;
            }

            if ($externo !== null) {
                $d['huella'] = hash('sha256', implode('|', [Formato99::PROVEEDOR, $sucursal, 'id', $externo]));
            } else {
                $base = implode('|', [Formato99::PROVEEDOR, $sucursal, $d['fecha_norm'], $d['solicitado_norm']]);
                $d['huella'] = hash('sha256', $base.'|'.($vistos[$base] = ($vistos[$base] ?? 0) + 1));
            }

            $out[$id] = $d;
        }

        $previas = DB::table('bylopez_lg_99_retiros')->whereIn('huella', array_values(array_filter(array_column($out, 'huella'))) ?: ['-'])->get(['huella', 'estado_norm', 'estado_externo'])->keyBy('huella');

        foreach ($out as $id => $d) {
            if ($d['huella'] !== null) {
                $p = $previas->get($d['huella']);
                $out[$id]['fila_plan'] = $p === null ? 'insertar' : ($p->estado_norm === $d['estado_norm'] ? 'sin_cambio' : 'actualizar');
            }
        }

        return $out;
    }

    /** @return array{id:int, estado:string} */
    public function registrarRetiro(object $f, int $cargaId): array
    {
        $previo = DB::table('bylopez_lg_99_retiros')->where('huella', $f->huella)->lockForUpdate()->first();
        $datos = [
            'fecha_proceso' => $f->fecha_proceso_norm, 'estado_externo' => mb_substr((string) $f->estado, 0, 60), 'estado_norm' => $f->estado_norm,
            'referencia' => Formato99::texto($f->referencia ?? null, 120), 'cuenta_mask' => $f->cuenta_mask, 'ultima_carga_id' => $cargaId,
            'fila_origen' => (int) $f->cg_fila_origen, 'updated_at' => now(),
        ];

        if ($previo === null) {
            $id = (int) DB::table('bylopez_lg_99_retiros')->insertGetId([
                'proveedor' => Formato99::PROVEEDOR, 'sucursal' => $f->sucursal_norm, 'id_externo' => $f->externo_norm, 'huella' => $f->huella,
                'fecha_solicitud' => $f->fecha_norm, 'solicitado' => $f->solicitado_norm, 'comision' => $f->comision_norm, 'neto' => $f->neto_norm,
                'created_at' => now(),
            ] + $datos);
            $this->evento($id, 'registrado', null, ['estado' => $f->estado_norm, 'solicitado' => $f->solicitado_norm], null, null);
            $this->vincularSalida($id);

            return ['id' => $id, 'estado' => 'aplicada'];
        }

        if ($previo->estado_norm === $f->estado_norm) {
            DB::table('bylopez_lg_99_retiros')->where('id', $previo->id)->update(['ultima_carga_id' => $cargaId]);

            return ['id' => (int) $previo->id, 'estado' => 'sin_cambio'];
        }

        DB::table('bylopez_lg_99_retiros')->where('id', $previo->id)->update($datos);
        $this->evento((int) $previo->id, 'estado_externo', ['estado' => $previo->estado_norm, 'texto' => $previo->estado_externo], ['estado' => $f->estado_norm, 'texto' => $f->estado], null, 'Cargue #'.$cargaId);

        return ['id' => (int) $previo->id, 'estado' => 'aplicada'];
    }

    /**
     * Correspondencia INTERNA del proveedor (no es prueba bancaria): la salida «retiro» del extracto con el mismo importe solicitado, a ±1 día
     * (la auditoría halló desfases de un día en ambos sentidos), y SOLO si es única en ambos sentidos. Si hay dos candidatos, no se elige ninguno.
     */
    public function vincularSalida(int $retiroId): ?int
    {
        $r = DB::table('bylopez_lg_99_retiros')->where('id', $retiroId)->first(['id', 'sucursal', 'fecha_solicitud', 'solicitado', 'movimiento_id']);

        if ($r === null || $r->movimiento_id !== null) {
            return $r?->movimiento_id;
        }

        $dia = substr((string) $r->fecha_solicitud, 0, 10);
        $candidatos = DB::table('bylopez_lg_99_movimientos')->where('sucursal', $r->sucursal)->where('concepto_norm', 'retiro')->where('tipo', 'salida')
            ->whereNull('retiro_id')->where('importe', $r->solicitado)->whereRaw('DATE(fecha) BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND DATE_ADD(?, INTERVAL 1 DAY)', [$dia, $dia])->pluck('id');

        if ($candidatos->count() !== 1) {
            return null;
        }

        $rivales = DB::table('bylopez_lg_99_retiros')->where('sucursal', $r->sucursal)->whereNull('movimiento_id')->where('solicitado', $r->solicitado)
            ->where('id', '<>', $r->id)->whereRaw('DATE(fecha_solicitud) BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND DATE_ADD(?, INTERVAL 1 DAY)', [$dia, $dia])->exists();

        if ($rivales) {
            return null;
        }

        DB::table('bylopez_lg_99_movimientos')->where('id', $candidatos[0])->whereNull('retiro_id')->update(['retiro_id' => $r->id]);
        DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->update(['movimiento_id' => $candidatos[0]]);

        return (int) $candidatos[0];
    }

    public function evento(int $retiroId, string $tipo, ?array $antes, ?array $despues, ?int $actorId, ?string $motivo): void
    {
        DB::table('bylopez_lg_99_retiro_eventos')->insert([
            'retiro_id' => $retiroId, 'tipo' => $tipo, 'antes' => $antes === null ? null : json_encode($antes), 'despues' => $despues === null ? null : json_encode($despues),
            'motivo' => $motivo === null ? null : mb_substr($motivo, 0, 500), 'actor_admin_id' => $actorId, 'created_at' => now(),
        ]);
    }

    /** @return array<string, true> */
    protected function existentes(string $tabla, array $huellas): array
    {
        $out = [];

        foreach (array_chunk(array_values(array_unique($huellas)), 500) as $lote) {
            foreach (DB::table($tabla)->whereIn('huella', $lote)->pluck('huella') as $h) {
                $out[$h] = true;
            }
        }

        return $out;
    }
}
