<?php

namespace ByLopez\Logistica\DataObjects;

use Illuminate\Http\Request;

/** Lo que pide «Cambiar envío» (los montos llegan como texto: el servicio los valida). */
final class SolicitudCambioEnvio
{
    public function __construct(
        public readonly int $guiaId,
        public readonly string $transportadora,
        public readonly ?string $numeroGuia,
        public readonly bool $guiaPendiente,
        public readonly ?string $valorFlete,
        public readonly ?string $cobroCliente,
        public readonly ?string $motivo,
        /** Puerta de Ventas Asesor: la guía debe ser de ESE pedido. */
        public readonly ?int $pedidoId = null,
    ) {}

    public static function desdeRequest(int $guiaId, Request $r, ?int $pedidoId = null): self
    {
        return new self(
            $guiaId,
            trim((string) $r->input('transportadora')),
            $r->input('numero_guia') === null ? null : (string) $r->input('numero_guia'),
            $r->boolean('guia_pendiente'),
            $r->input('valor_flete') === null ? null : (string) $r->input('valor_flete'),
            $r->input('cobro_cliente') === null ? null : (string) $r->input('cobro_cliente'),
            $r->input('motivo') === null ? null : (string) $r->input('motivo'),
            $pedidoId,
        );
    }
}
