<?php

namespace ByLopez\VentasAsesor\Services\Finanzas;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use ByLopez\VentasAsesor\Models\FinCategoria;
use ByLopez\VentasAsesor\Models\FinGasto;
use ByLopez\VentasAsesor\Models\FinGastoFijo;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
use ByLopez\VentasAsesor\Support\Finanzas\EntradaFinanzas;
use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use Webkul\User\Contracts\Admin;

/**
 * Doc. 38 — GASTOS del negocio, todo configurable por el administrador autorizado:
 *  - Categorias (nombre, tipo, presupuesto mensual). El tipo de una categoria con movimientos no cambia (cambiaria meses pasados).
 *  - Gastos fijos (plantillas) que cada mes aparecen «sin registrar» hasta registrarlos, pagarlos o marcarlos «no aplica».
 *  - Gastos registrados: pendientes o pagados, con soporte; se anulan con motivo (nunca se editan ni se borran). El soporte pasa
 *    por el registro global de comprobantes (un archivo respalda un solo movimiento) y se libera al anular.
 *
 * Un gasto fijo «sin registrar» se cuenta con su VALOR ESTIMADO y queda marcado: la utilidad del mes se llama «estimada» hasta que
 * todos los gastos fijos del mes esten registrados.
 */
class GastosService
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected SoporteFinanzasService $soportes,
    ) {}

    // ---------------------------------------------------------------- Categorias

    /** @return Collection<int, FinCategoria> */
    public function categorias(bool $soloActivas = false): Collection
    {
        $orden = array_flip(array_keys(CatalogoFinanzas::TIPOS));

        return FinCategoria::query()->when($soloActivas, fn ($q) => $q->where('activo', true))->get()
            ->sortBy(fn (FinCategoria $c) => sprintf('%02d-%05d-%s', $orden[$c->tipo] ?? 99, $c->orden, mb_strtolower($c->nombre)))->values();
    }

    /** Ids de las categorías con gastos o gastos fijos: su tipo ya no se cambia. @return array<int, true> */
    public function categoriasEnUso(): array
    {
        return array_fill_keys(FinGasto::query()->distinct()->pluck('categoria_id')
            ->merge(FinGastoFijo::query()->distinct()->pluck('categoria_id'))->map(fn ($id) => (int) $id)->unique()->all(), true);
    }

    /** @param  array<string, mixed>  $datos  id?, nombre, tipo, descripcion, presupuesto_mensual, activo */
    public function guardarCategoria(?Admin $actor, array $datos): FinCategoria
    {
        $this->exigirAdministrador($actor);

        $id = (int) ($datos['id'] ?? 0);
        $nombre = EntradaFinanzas::texto($datos['nombre'] ?? '', 'el nombre de la categoría', 120, obligatorio: true, minimo: 3);
        $tipo = EntradaFinanzas::opcion($datos['tipo'] ?? '', CatalogoFinanzas::TIPOS, 'el tipo de la categoría');
        $presupuesto = trim((string) ($datos['presupuesto_mensual'] ?? '')) === '' ? null : EntradaFinanzas::monto($datos['presupuesto_mensual'], 'el presupuesto mensual', true);
        $valores = [
            'nombre' => $nombre,
            'tipo' => $tipo,
            'descripcion' => EntradaFinanzas::texto($datos['descripcion'] ?? '', 'la descripción', 255),
            'presupuesto_mensual' => $presupuesto,
            'activo' => filter_var($datos['activo'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];

        $repetida = FinCategoria::query()->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->when($id > 0, fn ($q) => $q->whereKeyNot($id))->exists();

        if ($repetida) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "Ya existe una categoría llamada «{$nombre}».");
        }

        return DB::transaction(function () use ($actor, $id, $valores) {
            if ($id <= 0) {
                return FinCategoria::query()->create($valores + [
                    'codigo' => $this->codigoNuevo($valores['nombre']),
                    'orden' => (int) FinCategoria::query()->max('orden') + 10,
                    'creado_por_admin_id' => $actor?->id,
                ]);
            }

            $categoria = FinCategoria::query()->lockForUpdate()->find($id) ?? throw new Invalida(Invalida::NO_ENCONTRADO, 'La categoría no existe.');

            if ($categoria->tipo !== $valores['tipo'] && $this->categoriaConMovimientos($categoria->id)) {
                throw new Invalida(Invalida::DATOS_INVALIDOS, 'Esta categoría ya tiene gastos: su tipo no se cambia porque cambiaría meses pasados. Crea otra categoría y desactiva esta.');
            }

            $categoria->update($valores);

            return $categoria;
        });
    }

    // ---------------------------------------------------------------- Gastos fijos (plantillas)

    /** @return Collection<int, FinGastoFijo> */
    public function gastosFijos(): Collection
    {
        return FinGastoFijo::query()->with('categoria')->orderByDesc('activo')->orderBy('dia_pago')->orderBy('nombre')->get();
    }

    /** @param  array<string, mixed>  $datos  id?, categoria_id, nombre, proveedor, valor_estimado, dia_pago, cada_meses, desde, hasta, nota, activo */
    public function guardarGastoFijo(?Admin $actor, array $datos): FinGastoFijo
    {
        $this->exigirAdministrador($actor);

        $id = (int) ($datos['id'] ?? 0);
        $categoria = FinCategoria::query()->find((int) ($datos['categoria_id'] ?? 0));

        if ($categoria === null || (! $categoria->activo && $id <= 0)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'Elige una categoría activa.');
        }

        $dia = (int) ($datos['dia_pago'] ?? 0);

        if ($dia < 1 || $dia > 31) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El día de pago debe estar entre 1 y 31.');
        }

        $cada = (int) ($datos['cada_meses'] ?? 1);

        if (! array_key_exists($cada, CatalogoFinanzas::CADA_MESES)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'Elige cada cuánto se paga.');
        }

        $desde = EntradaFinanzas::periodo($datos['desde'] ?? '', 'El mes desde el que aplica');
        $hasta = trim((string) ($datos['hasta'] ?? '')) === '' ? null : EntradaFinanzas::periodo($datos['hasta'], 'El último mes');

        if ($hasta !== null && $hasta < $desde) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El último mes no puede ser anterior al mes de inicio.');
        }

        $valores = [
            'categoria_id' => $categoria->id,
            'nombre' => EntradaFinanzas::texto($datos['nombre'] ?? '', 'el nombre del gasto fijo', 120, obligatorio: true, minimo: 3),
            'proveedor' => EntradaFinanzas::texto($datos['proveedor'] ?? '', 'el proveedor', 120),
            'valor_estimado' => EntradaFinanzas::monto($datos['valor_estimado'] ?? '', 'el valor mensual estimado'),
            'dia_pago' => $dia,
            'cada_meses' => $cada,
            'desde' => $desde,
            'hasta' => $hasta,
            'nota' => EntradaFinanzas::texto($datos['nota'] ?? '', 'la nota', 500),
            'activo' => filter_var($datos['activo'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];

        return DB::transaction(function () use ($actor, $id, $valores) {
            if ($id <= 0) {
                return FinGastoFijo::query()->create($valores + [
                    'creado_por_admin_id' => $actor?->id,
                    'creado_por_name_snapshot' => $actor ? mb_substr((string) $actor->name, 0, 191) : null,
                ]);
            }

            $fijo = FinGastoFijo::query()->lockForUpdate()->find($id) ?? throw new Invalida(Invalida::NO_ENCONTRADO, 'El gasto fijo no existe.');
            $fijo->update($valores);

            return $fijo;
        });
    }

    // ---------------------------------------------------------------- Gastos registrados

    /**
     * Registra un gasto (o el de un gasto fijo en un mes). Si viene `pagado`, queda pagado con su fecha y medio.
     *
     * @param  array<string, mixed>  $datos  clave, gasto_fijo_id?, categoria_id, periodo, descripcion, proveedor, valor, pagado, fecha_pago,
     *                                       medio, referencia, nota
     */
    public function registrar(?Admin $actor, array $datos, ?UploadedFile $soporte = null): FinGasto
    {
        $this->exigirAdministrador($actor);
        $clave = EntradaFinanzas::clave($datos['clave'] ?? '');

        if ($previo = FinGasto::query()->where('idempotency_key', $clave)->first()) {
            return $previo;
        }

        $periodo = EntradaFinanzas::periodoControlado($datos['periodo'] ?? '', 'El mes al que corresponde');
        $fijo = null;

        if ((int) ($datos['gasto_fijo_id'] ?? 0) > 0) {
            $fijo = FinGastoFijo::query()->find((int) $datos['gasto_fijo_id']) ?? throw new Invalida(Invalida::NO_ENCONTRADO, 'El gasto fijo no existe.');

            if (! $fijo->aplicaEn($periodo)) {
                throw new Invalida(Invalida::DATOS_INVALIDOS, "«{$fijo->nombre}» no aplica en ".MesFinanzas::de($periodo)->etiqueta().'.');
            }
        }

        $categoria = FinCategoria::query()->find($fijo?->categoria_id ?? (int) ($datos['categoria_id'] ?? 0));

        if ($categoria === null || (! $categoria->activo && $fijo === null)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'Elige la categoría del gasto.');
        }

        $pagado = filter_var($datos['pagado'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $valores = [
            'categoria_id' => $categoria->id,
            'gasto_fijo_id' => $fijo?->id,
            'clave_fijo' => $fijo ? FinGasto::claveFijo($fijo->id, $periodo) : null,
            'periodo' => $periodo,
            'descripcion' => EntradaFinanzas::texto($datos['descripcion'] ?? '', 'la descripción del gasto', 200, obligatorio: $fijo === null, minimo: 3) ?? $fijo?->nombre,
            'proveedor' => EntradaFinanzas::texto($datos['proveedor'] ?? '', 'el proveedor', 120) ?? $fijo?->proveedor,
            'valor' => EntradaFinanzas::monto($datos['valor'] ?? '', 'el valor del gasto'),
            'estado' => $pagado ? FinGasto::PAGADO : FinGasto::PENDIENTE,
            'nota' => EntradaFinanzas::texto($datos['nota'] ?? '', 'la nota', 500),
            'idempotency_key' => $clave,
            'registrado_por_admin_id' => $actor?->id,
            'registrado_por_name_snapshot' => $actor ? mb_substr((string) $actor->name, 0, 191) : null,
        ] + ($pagado ? $this->datosDePago($actor, $datos) : []);

        $sha = $this->soportes->huella($soporte);
        $archivo = $this->soportes->guardar($soporte, 'gastos');

        try {
            // Registro global: con el cerrojo del comprobante tomado, el archivo no puede respaldar otro movimiento de dinero.
            return $this->soportes->conComprobante($sha, fn () => DB::transaction(function () use ($actor, $valores, $archivo, $sha, $periodo) {
                $this->soportes->exigirLibre($sha, ComprobanteFinancieroService::FIN_GASTO, $actor, ['periodo' => $periodo]);
                $gasto = FinGasto::query()->create($valores + ($archivo ?? []));
                $this->soportes->registrarHuella($sha, ComprobanteFinancieroService::FIN_GASTO, (int) $gasto->id, $actor);

                return $gasto;
            }));
        } catch (Throwable $e) {
            $this->soportes->descartar($archivo);

            // Doble envio con la misma clave (tambien el que espero el cerrojo del mismo archivo): devuelve el que gano.
            if ($previo = FinGasto::query()->where('idempotency_key', $clave)->first()) {
                return $previo;
            }

            if ($fijo && $e instanceof QueryException) {
                throw new Invalida(Invalida::ESTADO_INVALIDO, "«{$fijo->nombre}» ya está registrado en ".MesFinanzas::de($periodo)->etiqueta().'. Si el valor está mal, anúlalo y regístralo de nuevo.');
            }

            throw $e;
        }
    }

    /** Pendiente → pagado. @param  array<string, mixed>  $datos  fecha_pago, medio, referencia */
    public function pagar(?Admin $actor, int $gastoId, array $datos, ?UploadedFile $soporte = null): FinGasto
    {
        $this->exigirAdministrador($actor);
        $pago = $this->datosDePago($actor, $datos);
        $sha = $this->soportes->huella($soporte);
        $archivo = $this->soportes->guardar($soporte, 'gastos');

        try {
            $gasto = $this->soportes->conComprobante($sha, fn () => DB::transaction(function () use ($actor, $gastoId, $pago, $archivo, $sha) {
                $gasto = FinGasto::query()->lockForUpdate()->find($gastoId) ?? throw new Invalida(Invalida::NO_ENCONTRADO, 'El gasto no existe.');

                if ($gasto->estado === FinGasto::PAGADO) {
                    return $gasto;
                }

                if ($gasto->estado !== FinGasto::PENDIENTE) {
                    throw new Invalida(Invalida::ESTADO_INVALIDO, 'Solo se paga un gasto pendiente.');
                }

                // Un gasto guarda un solo soporte: el comprobante se adjunta (y pasa por el registro global) solo si aun no tiene.
                $adjuntar = $archivo !== null && $gasto->soporte_ruta === null;

                if ($adjuntar) {
                    $this->soportes->exigirLibre($sha, ComprobanteFinancieroService::FIN_GASTO, $actor, ['gasto_id' => $gasto->id]);
                }

                $gasto->update($pago + ['estado' => FinGasto::PAGADO] + ($adjuntar ? $archivo : []));

                if ($adjuntar) {
                    $this->soportes->registrarHuella($sha, ComprobanteFinancieroService::FIN_GASTO, (int) $gasto->id, $actor);
                }

                return $gasto;
            }));
        } catch (Throwable $e) {
            $this->soportes->descartar($archivo);

            throw $e;
        }

        // El archivo que no se adjunto (el gasto ya tenia soporte o ya estaba pagado) no se deja huerfano en el disco.
        if ($archivo !== null && $gasto->soporte_ruta !== $archivo['soporte_ruta']) {
            $this->soportes->descartar($archivo);
        }

        return $gasto;
    }

    public function anular(?Admin $actor, int $gastoId, mixed $motivo): FinGasto
    {
        $this->exigirAdministrador($actor);
        $texto = EntradaFinanzas::texto($motivo, 'el motivo de la anulación', 500, obligatorio: true, minimo: 5);

        $gasto = DB::transaction(function () use ($actor, $gastoId, $texto) {
            $gasto = FinGasto::query()->lockForUpdate()->find($gastoId) ?? throw new Invalida(Invalida::NO_ENCONTRADO, 'El gasto no existe.');

            if ($gasto->estado === FinGasto::ANULADO) {
                return $gasto;
            }

            $gasto->update([
                'estado' => FinGasto::ANULADO,
                'clave_fijo' => null,
                'anulado_en' => now(),
                'anulado_por_admin_id' => $actor?->id,
                'anulado_por_name_snapshot' => $actor ? mb_substr((string) $actor->name, 0, 191) : null,
                'motivo_anulacion' => $texto,
            ]);

            return $gasto;
        });

        // Ya anulado (fuera de la transaccion): su comprobante queda libre para registrarlo de nuevo con los datos correctos.
        $this->soportes->liberarAlAnular($actor, ComprobanteFinancieroService::FIN_GASTO, (int) $gasto->id, $texto);

        return $gasto;
    }

    /** Un gasto fijo que este mes no se paga (por ejemplo, el agua bimestral que llego con el mes anterior). */
    public function noAplica(?Admin $actor, int $gastoFijoId, mixed $periodo, mixed $motivo, mixed $clave): FinGasto
    {
        $this->exigirAdministrador($actor);
        $clave = EntradaFinanzas::clave($clave);

        if ($previo = FinGasto::query()->where('idempotency_key', $clave)->first()) {
            return $previo;
        }

        $periodo = EntradaFinanzas::periodoControlado($periodo, 'El mes');
        $texto = EntradaFinanzas::texto($motivo, 'por qué no aplica este mes', 500, obligatorio: true, minimo: 5);
        $fijo = FinGastoFijo::query()->find($gastoFijoId) ?? throw new Invalida(Invalida::NO_ENCONTRADO, 'El gasto fijo no existe.');

        if (! $fijo->aplicaEn($periodo)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "«{$fijo->nombre}» no aplica en ".MesFinanzas::de($periodo)->etiqueta().'.');
        }

        try {
            return FinGasto::query()->create([
                'categoria_id' => $fijo->categoria_id,
                'gasto_fijo_id' => $fijo->id,
                'clave_fijo' => FinGasto::claveFijo($fijo->id, $periodo),
                'periodo' => $periodo,
                'descripcion' => $fijo->nombre,
                'proveedor' => $fijo->proveedor,
                'valor' => $fijo->valor_estimado,
                'estado' => FinGasto::NO_APLICA,
                'nota' => $texto,
                'idempotency_key' => $clave,
                'registrado_por_admin_id' => $actor?->id,
                'registrado_por_name_snapshot' => $actor ? mb_substr((string) $actor->name, 0, 191) : null,
            ]);
        } catch (QueryException) {
            throw new Invalida(Invalida::ESTADO_INVALIDO, "«{$fijo->nombre}» ya está registrado en ".MesFinanzas::de($periodo)->etiqueta().'.');
        }
    }

    // ---------------------------------------------------------------- Consultas del mes

    /**
     * Todo lo del mes para la pantalla «Gastos del mes».
     *
     * @return array<string, mixed>
     */
    public function mes(MesFinanzas $mes): array
    {
        $gastos = FinGasto::query()->with('categoria')->where('periodo', $mes->clave)->orderBy('id')->get();
        $vivosPorFijo = $gastos->whereNotNull('clave_fijo')->keyBy('gasto_fijo_id');

        $fijos = [];

        foreach (FinGastoFijo::query()->with('categoria')->orderBy('dia_pago')->orderBy('nombre')->get() as $f) {
            $registro = $vivosPorFijo->get($f->id);

            if ($registro === null && ! $f->aplicaEn($mes->clave)) {
                continue;
            }

            $fijos[] = [
                'plantilla' => $f,
                'gasto' => $registro,
                'estado' => $registro?->estado ?? 'sin_registrar',
                'valor' => (float) ($registro?->valor ?? $f->valor_estimado),
                'anulados' => $gastos->where('gasto_fijo_id', $f->id)->where('estado', FinGasto::ANULADO)->values(),
            ];
        }

        $otros = $gastos->whereNull('gasto_fijo_id')->values();
        $resumen = $this->resumenMes($mes, $gastos, $fijos);

        return ['fijos' => $fijos, 'otros' => $otros, 'resumen' => $resumen];
    }

    /**
     * Totales del mes para «Finanzas del mes» y «Gastos del mes».
     *
     * @param  ?Collection<int, FinGasto>  $gastos
     * @param  ?list<array<string, mixed>>  $fijos
     * @return array<string, mixed>
     */
    public function resumenMes(MesFinanzas $mes, ?Collection $gastos = null, ?array $fijos = null): array
    {
        if ($gastos === null || $fijos === null) {
            $datos = $this->mes($mes);

            return $datos['resumen'];
        }

        $porTipo = array_fill_keys(array_keys(CatalogoFinanzas::TIPOS), ['registrado' => 0.0, 'estimado' => 0.0, 'pagado' => 0.0, 'pendiente' => 0.0]);
        $porCategoria = [];
        $sinRegistrar = ['cantidad' => 0, 'valor' => 0.0];

        $sumar = function (FinCategoria $c, float $valor, string $clase) use (&$porTipo, &$porCategoria) {
            $porTipo[$c->tipo][$clase] += $valor;
            $porCategoria[$c->id] ??= ['categoria' => $c, 'registrado' => 0.0, 'estimado' => 0.0, 'pagado' => 0.0, 'pendiente' => 0.0];
            $porCategoria[$c->id][$clase] += $valor;
        };

        foreach ($gastos as $g) {
            if (! $g->vivo()) {
                continue;
            }

            $sumar($g->categoria, (float) $g->valor, 'registrado');

            // Una perdida sin pagar no es una deuda (un robo o un daño no se «pagan»): resta de la utilidad, pero no va a «por pagar».
            if ($g->estado === FinGasto::PAGADO || $g->categoria->tipo !== CatalogoFinanzas::PERDIDA) {
                $sumar($g->categoria, (float) $g->valor, $g->estado === FinGasto::PAGADO ? 'pagado' : 'pendiente');
            }
        }

        foreach ($fijos as $f) {
            if ($f['estado'] === 'sin_registrar') {
                $sumar($f['plantilla']->categoria, (float) $f['valor'], 'estimado');
                $sinRegistrar['cantidad']++;
                $sinRegistrar['valor'] += (float) $f['valor'];
            }
        }

        // Categorias con presupuesto aunque no tengan movimientos: para ver «sin gastar».
        foreach (FinCategoria::query()->where('activo', true)->whereNotNull('presupuesto_mensual')->get() as $c) {
            $porCategoria[$c->id] ??= ['categoria' => $c, 'registrado' => 0.0, 'estimado' => 0.0, 'pagado' => 0.0, 'pendiente' => 0.0];
        }

        $resultado = 0.0;
        $soloCaja = 0.0;

        foreach ($porTipo as $tipo => $t) {
            $total = $t['registrado'] + $t['estimado'];
            CatalogoFinanzas::afectaResultado($tipo) ? $resultado += $total : $soloCaja += $total;
        }

        // Pagado y por pagar solo de los gastos que restan de la utilidad: asi «Gastos del mes» = pagado + por pagar + estimado
        // + perdidas sin pagar. Lo de solo caja (compras, inversiones, retiros) va aparte.
        $suma = fn (array $tipos, string $clase) => round(array_sum(array_map(fn (string $t) => $porTipo[$t][$clase], $tipos)), 2);
        $orden = array_flip(array_keys(CatalogoFinanzas::TIPOS));
        uasort($porCategoria, fn ($a, $b) => [$orden[$a['categoria']->tipo] ?? 99, -($a['registrado'] + $a['estimado'])]
            <=> [$orden[$b['categoria']->tipo] ?? 99, -($b['registrado'] + $b['estimado'])]);

        return [
            'por_tipo' => array_map(fn ($t) => array_map(fn ($v) => round($v, 2), $t), $porTipo),
            'por_categoria' => array_values(array_map(fn ($c) => ['categoria' => $c['categoria']] + array_map(fn ($v) => round($v, 2), array_diff_key($c, ['categoria' => 1])), $porCategoria)),
            'resultado' => round($resultado, 2),
            'solo_caja' => round($soloCaja, 2),
            'pagado' => $suma(CatalogoFinanzas::DE_RESULTADO, 'pagado'),
            'pendiente' => $suma(CatalogoFinanzas::DE_RESULTADO, 'pendiente'),
            'solo_caja_pendiente' => $suma(CatalogoFinanzas::SOLO_CAJA, 'pendiente'),
            'sin_registrar' => ['cantidad' => $sinRegistrar['cantidad'], 'valor' => round($sinRegistrar['valor'], 2)],
            'perdidas_registradas' => $gastos->filter(fn (FinGasto $g) => $g->vivo() && $g->categoria->tipo === CatalogoFinanzas::PERDIDA)->values(),
        ];
    }

    /** Lo que salio de la caja por gastos pagados con fecha de pago en el mes (cualquier mes al que correspondan), por tipo. @return array<string, float> */
    public function pagadoEnCaja(MesFinanzas $mes): array
    {
        return DB::table('bylopez_va_fin_gastos as g')->join('bylopez_va_fin_categorias as c', 'c.id', '=', 'g.categoria_id')
            ->where('g.estado', FinGasto::PAGADO)->where('g.fecha_pago', '>=', $mes->inicio->toDateString())->where('g.fecha_pago', '<', $mes->fin->toDateString())
            ->groupBy('c.tipo')->selectRaw('c.tipo, SUM(g.valor) as total')->pluck('total', 'tipo')->map(fn ($v) => round((float) $v, 2))->all();
    }

    // ---------------------------------------------------------------- Internos

    /** @return array<string, mixed> */
    private function datosDePago(?Admin $actor, array $datos): array
    {
        return [
            'fecha_pago' => EntradaFinanzas::fecha($datos['fecha_pago'] ?? '', 'La fecha de pago')->toDateString(),
            'medio' => EntradaFinanzas::opcion($datos['medio'] ?? '', CatalogoFinanzas::MEDIOS, 'cómo se pagó'),
            'referencia' => EntradaFinanzas::texto($datos['referencia'] ?? '', 'la referencia', 120),
            'pagado_por_admin_id' => $actor?->id,
            'pagado_por_name_snapshot' => $actor ? mb_substr((string) $actor->name, 0, 191) : null,
        ];
    }

    private function categoriaConMovimientos(int $categoriaId): bool
    {
        return FinGasto::query()->where('categoria_id', $categoriaId)->exists()
            || FinGastoFijo::query()->where('categoria_id', $categoriaId)->exists();
    }

    private function codigoNuevo(string $nombre): string
    {
        $base = mb_substr(Str::slug($nombre, '_') ?: 'categoria', 0, 48);
        $codigo = $base;
        $n = 2;

        while (FinCategoria::query()->where('codigo', $codigo)->exists()) {
            $codigo = $base.'_'.$n++;
        }

        return $codigo;
    }

    private function exigirAdministrador(?Admin $actor): void
    {
        if (! $this->autorizacion->esAdministradorAutorizado($actor)) {
            throw new Invalida(Invalida::SIN_PERMISO, 'Solo el administrador gestiona los gastos.');
        }
    }
}
