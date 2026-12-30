<?php

namespace ByLopez\VentasAsesor\Services\Finanzas;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use ByLopez\VentasAsesor\Exceptions\OperacionComisionInvalidaException;
use ByLopez\VentasAsesor\Models\Asesor;
use ByLopez\VentasAsesor\Models\AsesorEsquemaPago;
use ByLopez\VentasAsesor\Models\ComisionAcuerdo;
use ByLopez\VentasAsesor\Services\Comisiones\AcuerdosComisionService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
use ByLopez\VentasAsesor\Support\Finanzas\EntradaFinanzas;
use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * Doc. 38 — esquema de pago de cada asesora (lo configura SOLO el administrador autorizado, desde la ficha de la asesora).
 *
 * Reglas:
 *  - Una version rige desde un DIA; puede empezar desde el 1 del mes en curso (no se cambia el pago de meses anteriores).
 *  - Programar desde una fecha REEMPLAZA lo programado desde esa fecha en adelante (corrige errores sin borrar: lo reemplazado
 *    queda en el historial) y CIERRA la version anterior en esa fecha.
 *  - La comision (% sobre la ganancia de cada camiseta y camisetas del mes sin comision) se programa en su acuerdo de siempre
 *    (AcuerdosComisionService): «Solo basico» y «Sin pago» la dejan en 0 %. El acuerdo nunca es retroactivo: rige desde la fecha
 *    elegida o desde ahora, lo que sea posterior.
 */
class EsquemaPagoService
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected AcuerdosComisionService $acuerdos,
    ) {}

    /** Versiones activas que rigen algun dia del mes, en orden. @return Collection<int, AsesorEsquemaPago> */
    public function vigentesEnMes(int $asesorAdminId, MesFinanzas $mes): Collection
    {
        return AsesorEsquemaPago::query()->where('asesor_admin_id', $asesorAdminId)->where('activo', true)
            ->where('vigente_desde', '<', $mes->fin->toDateString())
            ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>', $mes->inicio->toDateString()))
            ->orderBy('vigente_desde')->get();
    }

    public function vigenteEn(int $asesorAdminId, CarbonImmutable $dia): ?AsesorEsquemaPago
    {
        $fecha = $dia->setTimezone(MesFinanzas::ZONA)->toDateString();

        return AsesorEsquemaPago::query()->where('asesor_admin_id', $asesorAdminId)->where('activo', true)
            ->where('vigente_desde', '<=', $fecha)
            ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>', $fecha))
            ->orderByDesc('vigente_desde')->first();
    }

    /** Proxima version programada (empieza despues de hoy). */
    public function programada(int $asesorAdminId): ?AsesorEsquemaPago
    {
        return AsesorEsquemaPago::query()->where('asesor_admin_id', $asesorAdminId)->where('activo', true)
            ->where('vigente_desde', '>', CarbonImmutable::now(MesFinanzas::ZONA)->toDateString())
            ->orderBy('vigente_desde')->first();
    }

    /** @return Collection<int, AsesorEsquemaPago> todas las versiones, la mas reciente primero */
    public function historial(int $asesorAdminId): Collection
    {
        return AsesorEsquemaPago::query()->where('asesor_admin_id', $asesorAdminId)->orderByDesc('version')->get();
    }

    /** Comision vigente (o la proxima programada) para mostrarla junto al esquema. */
    public function comisionVigente(int $asesorAdminId): ?ComisionAcuerdo
    {
        return $this->acuerdos->vigenteEn($asesorAdminId, now())
            ?? ComisionAcuerdo::query()->where('asesor_admin_id', $asesorAdminId)->where('activo', true)->where('vigente_desde', '>', now())
                ->orderBy('vigente_desde')->first();
    }

    /**
     * Asesoras activas (y las inactivas que aun tienen un esquema vigente o programado) con su esquema de hoy y el proximo.
     *
     * @return list<array{ficha: Asesor, vigente: ?AsesorEsquemaPago, programada: ?AsesorEsquemaPago, comision: ?ComisionAcuerdo}>
     */
    public function resumenAsesoras(): array
    {
        $hoy = CarbonImmutable::now(MesFinanzas::ZONA);

        return Asesor::query()->orderByDesc('activo')->orderBy('nombre')->get()
            ->map(fn (Asesor $a) => ['ficha' => $a, 'vigente' => $this->vigenteEn((int) $a->admin_id, $hoy), 'programada' => $this->programada((int) $a->admin_id),
                'comision' => $this->acuerdos->vigenteEn((int) $a->admin_id, now())])
            ->filter(fn (array $f) => $f['ficha']->activo || $f['vigente'] !== null || $f['programada'] !== null)
            ->values()->all();
    }

    /** Fecha sugerida para una version nueva: el 1 del mes en curso o el inicio del control, lo que sea posterior. */
    public function fechaSugerida(): string
    {
        $mesActual = CarbonImmutable::now(MesFinanzas::ZONA)->startOfMonth();
        $inicio = MesFinanzas::de(MesFinanzas::inicioControl())->inicio;

        return ($inicio->gt($mesActual) ? $inicio : $mesActual)->toDateString();
    }

    /**
     * @param  array<string, mixed>  $datos  tipo, basico_mensual, auxilio_transporte, carga_prestacional_pct, otros (lista nombre/valor),
     *                                       frecuencia_pago, comision_porcentaje, comision_umbral, vigente_desde, motivo
     * @return array{esquema: AsesorEsquemaPago, comision: ?string}
     */
    public function programar(?Admin $actor, int $asesorAdminId, array $datos): array
    {
        if (! $this->autorizacion->esAdministradorAutorizado($actor)) {
            throw new Invalida(Invalida::SIN_PERMISO, 'Solo el administrador configura el pago de las asesoras.');
        }

        if (! Asesor::query()->where('admin_id', $asesorAdminId)->exists()) {
            throw new Invalida(Invalida::NO_ENCONTRADO, 'La asesora no existe.');
        }

        $valores = $this->validar($datos);
        $desde = $valores['vigente_desde'];
        $motivo = $valores['motivo'];

        return DB::transaction(function () use ($actor, $asesorAdminId, $valores, $desde, $motivo) {
            $filas = AsesorEsquemaPago::query()->where('asesor_admin_id', $asesorAdminId)->lockForUpdate()->get();
            // Fechas comparadas como texto Y-m-d: no dependen de la zona horaria de la aplicacion.
            $dia = $desde->toDateString();

            // Lo programado desde esa fecha en adelante queda REEMPLAZADO (sigue en el historial).
            foreach ($filas->where('activo', true)->filter(fn (AsesorEsquemaPago $f) => $f->vigente_desde->toDateString() >= $dia) as $f) {
                $f->update(['activo' => false, 'reemplazado_por_admin_id' => $actor?->id]);
            }

            // La version que estaba rigiendo en esa fecha se cierra ahi.
            foreach ($filas->where('activo', true)->filter(fn (AsesorEsquemaPago $f) => $f->vigente_desde->toDateString() < $dia
                && ($f->vigente_hasta === null || $f->vigente_hasta->toDateString() > $dia)) as $f) {
                $f->update(['vigente_hasta' => $dia]);
            }

            $esquema = AsesorEsquemaPago::query()->create([
                'asesor_admin_id' => $asesorAdminId,
                'version' => (int) $filas->max('version') + 1,
                'tipo' => $valores['tipo'],
                'basico_mensual' => $valores['basico_mensual'],
                'auxilio_transporte' => $valores['auxilio_transporte'],
                'carga_prestacional_pct' => $valores['carga_prestacional_pct'],
                'otros_conceptos' => $valores['otros'] === [] ? null : $valores['otros'],
                'frecuencia_pago' => $valores['frecuencia_pago'],
                'vigente_desde' => $desde->toDateString(),
                'vigente_hasta' => null,
                'activo' => true,
                'motivo' => $motivo,
                'creado_por_admin_id' => $actor?->id,
                'creado_por_name_snapshot' => $actor ? mb_substr((string) $actor->name, 0, 191) : null,
            ]);

            return ['esquema' => $esquema, 'comision' => $this->sincronizarComision($actor, $asesorAdminId, $valores, $desde, $motivo)];
        });
    }

    /** @return array<string, mixed> */
    private function validar(array $datos): array
    {
        $tipo = EntradaFinanzas::opcion($datos['tipo'] ?? '', AsesorEsquemaPago::TIPOS, 'cómo se le paga');
        $conBasico = in_array($tipo, AsesorEsquemaPago::CON_BASICO, true);
        $conComision = in_array($tipo, AsesorEsquemaPago::CON_COMISION, true);
        $conPago = $tipo !== AsesorEsquemaPago::SIN_PAGO;

        $basico = $conBasico ? EntradaFinanzas::monto($datos['basico_mensual'] ?? '', 'el básico mensual') : 0.0;
        $auxilio = $conPago ? EntradaFinanzas::montoOpcional($datos['auxilio_transporte'] ?? '', 'El auxilio de transporte') : 0.0;
        $carga = $conBasico ? EntradaFinanzas::porcentaje($datos['carga_prestacional_pct'] ?? '', 'La carga prestacional') : '0';

        $otros = [];

        if ($conPago) {
            foreach (array_slice((array) ($datos['otros'] ?? []), 0, 5) as $o) {
                $nombre = EntradaFinanzas::texto($o['nombre'] ?? '', 'el nombre del pago fijo', 60);
                $valor = trim((string) ($o['valor'] ?? ''));

                if ($nombre === null && $valor === '') {
                    continue;
                }

                if ($nombre === null) {
                    throw new Invalida(Invalida::DATOS_INVALIDOS, 'Escribe el nombre de cada pago fijo adicional (por ejemplo «Plan de celular»).');
                }

                $otros[] = ['nombre' => $nombre, 'valor' => EntradaFinanzas::monto($valor, "el valor de «{$nombre}»")];
            }
        }

        $porcentaje = '0';
        $umbral = 0;

        if ($conComision) {
            $porcentaje = EntradaFinanzas::porcentaje($datos['comision_porcentaje'] ?? '', 'El porcentaje de comisión', 99.9999);

            if ((float) $porcentaje <= 0) {
                throw new Invalida(Invalida::DATOS_INVALIDOS, 'Escribe el porcentaje de comisión. Si no gana comisión, elige «Solo básico».');
            }

            $textoUmbral = trim((string) ($datos['comision_umbral'] ?? '0'));

            if (! ctype_digit($textoUmbral === '' ? '0' : $textoUmbral) || (int) $textoUmbral > 100000) {
                throw new Invalida(Invalida::DATOS_INVALIDOS, 'Las camisetas del mes sin comisión deben ser un número entero (0 o más).');
            }

            $umbral = (int) $textoUmbral;
        }

        $desde = EntradaFinanzas::fecha($datos['vigente_desde'] ?? '', 'La fecha desde la que rige', noFutura: false);
        $minimo = CarbonImmutable::now(MesFinanzas::ZONA)->startOfMonth();

        if ($desde->lt($minimo)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El pago se puede cambiar desde el 1 del mes en curso ('.$minimo->format('d/m/Y').'): los meses anteriores no se modifican.');
        }

        if ($desde->gt(CarbonImmutable::now(MesFinanzas::ZONA)->addYear())) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'La fecha desde la que rige no puede estar a más de un año.');
        }

        return [
            'tipo' => $tipo,
            'basico_mensual' => $basico,
            'auxilio_transporte' => $auxilio,
            'carga_prestacional_pct' => $carga,
            'otros' => $otros,
            'frecuencia_pago' => EntradaFinanzas::opcion($datos['frecuencia_pago'] ?? 'mensual', CatalogoFinanzas::FRECUENCIAS, 'cada cuánto se le paga'),
            'comision_porcentaje' => $porcentaje,
            'comision_umbral' => $umbral,
            'con_comision' => $conComision,
            'vigente_desde' => $desde,
            'motivo' => EntradaFinanzas::texto($datos['motivo'] ?? '', 'el motivo del cambio', 500, obligatorio: true, minimo: 5),
        ];
    }

    /**
     * Deja la comision acorde al esquema usando el acuerdo de siempre. Devuelve un texto para el aviso (o null si no cambio nada).
     *
     * El acuerdo no admite versiones encimadas ni reabrir una vigencia cerrada. Por eso:
     *  - un cambio de comision ya programado para DESPUES de la fecha elegida se rechaza con la fecha exacta (el pago se programa
     *    desde esa fecha o despues);
     *  - corregir una comision que todavia no rige y empieza ese MISMO dia la cancela (el acuerdo lo permite para lo que aun no
     *    rige) y programa la nueva; la anterior ya estaba cerrada en ese dia, asi que no quedan huecos ni encimadas.
     */
    private function sincronizarComision(?Admin $actor, int $asesorAdminId, array $valores, CarbonImmutable $desde, string $motivo): ?string
    {
        $ahora = CarbonImmutable::now();
        $efectiva = $desde->max($ahora->setTimezone(MesFinanzas::ZONA));
        $enApp = $efectiva->setTimezone((string) config('app.timezone'));

        $posterior = ComisionAcuerdo::query()->where('asesor_admin_id', $asesorAdminId)->where('activo', true)
            ->where('vigente_desde', '>', $enApp)->orderBy('vigente_desde')->first();

        if ($posterior !== null) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'Ya hay un cambio de comisión programado desde el '
                .$posterior->vigente_desde->setTimezone(MesFinanzas::ZONA)->format('d/m/Y').': programa este pago desde esa fecha o después.');
        }

        $actual = $this->acuerdos->vigenteEn($asesorAdminId, $enApp);
        $porcentaje = $valores['comision_porcentaje'];
        $umbral = $valores['comision_umbral'];

        if (! $valores['con_comision'] && ($actual === null || (float) $actual->porcentaje == 0.0)) {
            return null;
        }

        if ($valores['con_comision'] && $actual !== null && $actual->umbral_mensual_unidades !== null
            && abs((float) $actual->porcentaje - (float) $porcentaje) < 0.00005 && (int) $actual->umbral_mensual_unidades === $umbral) {
            return null;
        }

        if ($actual !== null && $actual->vigente_desde->gt($ahora) && $actual->vigente_desde->eq($enApp)) {
            $actual->update(['activo' => false]);
        }

        try {
            $this->acuerdos->programar($actor, $asesorAdminId, [
                'porcentaje' => $this->porcentajeAcuerdo($porcentaje),
                'umbral' => (string) $umbral,
                'vigente_desde' => $efectiva->gt($ahora->addMinute()) ? $enApp->format('Y-m-d H:i:s') : null,
                'motivo' => mb_substr('Esquema de pago: '.$motivo, 0, 500),
            ]);
        } catch (OperacionComisionInvalidaException $e) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'No se pudo programar la comisión: '.$e->getMessage().' (revísalo en Comisiones › Configuración).');
        }

        $cuando = $efectiva->gt($ahora->addMinute()) ? 'desde el '.$efectiva->format('d/m/Y') : 'desde hoy (no cambia ventas ya hechas)';

        return $valores['con_comision']
            ? 'Comisión de '.rtrim(rtrim(number_format((float) $porcentaje, 4, ',', '.'), '0'), ',').' % '.$cuando.'.'
            : 'Sin comisión '.$cuando.'.';
    }

    /** El acuerdo acepta hasta dos enteros y cuatro decimales con punto. */
    private function porcentajeAcuerdo(string $porcentaje): string
    {
        $numero = number_format((float) $porcentaje, 4, '.', '');

        return rtrim(rtrim($numero, '0'), '.') ?: '0';
    }
}
