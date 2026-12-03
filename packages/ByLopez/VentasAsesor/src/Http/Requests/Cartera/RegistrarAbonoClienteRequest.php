<?php

namespace ByLopez\VentasAsesor\Http\Requests\Cartera;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Solo la FORMA de la solicitud de abono multipedido. Suma, saldos, alcance, medio y referencia los valida
 * RegistrarAbonoClienteService bajo bloqueo: el backend es la autoridad y la interfaz solo refleja las reglas.
 *
 * Dos formas: abono normal (un pago, con comprobante opcional) o COMBINADO (`partes`: varias transferencias, cada una con
 * su plataforma, monto, referencia y comprobante, que juntas pagan la distribucion entre pedidos).
 */
class RegistrarAbonoClienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function esCombinado(): bool
    {
        return $this->has('partes');
    }

    public function rules(): array
    {
        $distribucion = [
            'distribucion' => ['required', 'array', 'min:1', 'max:200'],
            'distribucion.*.pedido_id' => ['required', 'integer', 'min:1'],
            'distribucion.*.monto' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];

        if ($this->esCombinado()) {
            return [
                'partes' => ['required', 'array', 'min:2', 'max:6'],
                'partes.*.monto' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
                'partes.*.plataforma' => ['required', 'string', 'max:30'],
                'partes.*.comprobante' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
                'partes.*.referencia' => ['nullable', 'string', 'max:100'],
                'partes.*.hora_pago' => ['nullable', 'date_format:H:i'],
                'fecha_pago' => ['required', 'date_format:Y-m-d'],
                'observacion' => ['nullable', 'string', 'max:1000'],
                'idempotency_key' => ['required', 'string', 'min:16', 'max:90'],
            ] + $distribucion;
        }

        return [
            'monto' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'medio_cobro' => ['required', 'string', 'max:40'],
            'plataforma' => ['nullable', 'string', 'max:30'],
            'fecha_pago' => ['required', 'date_format:Y-m-d'],
            'hora_pago' => ['nullable', 'date_format:H:i'],
            'comprobante' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'referencia' => ['nullable', 'string', 'max:100'],
            'observacion' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ] + $distribucion;
    }
}
